<?php

namespace App\Exports;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class KerjasamaExport implements
    FromQuery,
    WithHeadings,
    WithMapping,
    WithEvents,
    WithColumnWidths
{
    use Exportable;

    protected Builder $query;

    protected bool $includeEvidence;

    public function __construct(Builder $query, bool $includeEvidence = false)
    {
        $this->query = $query;
        $this->includeEvidence = $includeEvidence;
    }

    public function query(): Builder
    {
        return $this->query->with([
            'mitra',
            'bidang',
            'prodis',
            'jurusans',
            'jenisDokumen',
        ]);
    }

    /**
     * Mapping data untuk setiap baris Excel.
     *
     * @param \App\Models\Kerjasama $item
     */
    public function map(mixed $item): array
    {
        /*
         * ============================================================
         * LINK DOKUMEN
         * ============================================================
         */

        $link = $this->resolveDocumentUrl($item->link_dokumen ?? null);

        /*
         * ============================================================
         * JENIS DOKUMEN
         * ============================================================
         */

        $jenisDokumen = strtoupper(
            trim((string) ($item->jenisDokumen?->nama ?? ''))
        );

        /*
         * ============================================================
         * PROGRAM STUDI & JURUSAN (DEDUPLIKASI)
         * ============================================================
         *
         * MoU:
         *   Tidak menggunakan Program Studi maupun Jurusan (-).
         *
         * PKS, MoA, IA, SPK, LoC, dll:
         *   Menggunakan Program Studi dan Jurusan (bebas duplikat).
         */

        $prodiText = '';
        $jurusanText = '';

        if ($jenisDokumen !== 'MOU') {
            $prodiText = $item->prodis
                ?->pluck('nama_prodi')
                ?->unique()
                ?->filter()
                ?->values()
                ?->implode(', ') ?? '';

            $jurusanText = $item->jurusans
                ?->pluck('nama_jurusan')
                ?->unique()
                ?->filter()
                ?->values()
                ?->implode(', ') ?? '';
        }

        /*
         * ============================================================
         * STANDAR KOLOM TETAP (ZERO SHIFTING)
         * ============================================================
         */

        $row = [
            $jenisDokumen !== '' ? $jenisDokumen : '-',
            $item->judul ?? '-',
            $item->mitra?->nama_mitra ?? '-',
            $item->jenis ?? '-',
            $prodiText !== '' ? $prodiText : '-',
            $jurusanText !== '' ? $jurusanText : '-',
            $item->bidang?->bidang_kerjasama ?? '-',
            $item->nomor_dokumen ?? '-',
            $item->tahun ?? '-',
            optional($item->tanggal_awal)->format('d/m/Y') ?? '-',
            optional($item->tanggal_akhir)->format('d/m/Y') ?? '-',
            $item->status ?? '-',
            $link,
        ];

        if ($this->includeEvidence) {
            $rawEvidence = trim((string) ($item->bukti_kegiatan ?: ($item->link_laporan_kegiatan ?? '')));
            $row[] = $this->resolveDocumentUrl($rawEvidence);
        }

        return $row;
    }

    /**
     * Resolve raw HTTP URL or Google Drive path into a clickable web URL.
     */
    protected function resolveDocumentUrl(?string $rawPath): string
    {
        $path = trim((string) ($rawPath ?? ''));
        if ($path === '' || $path === '-') {
            return '';
        }

        if (str_starts_with($path, 'http')) {
            return $path;
        }

        try {
            /** @var FilesystemAdapter $googleDisk */
            $googleDisk = Storage::disk('google');

            /** @var \Masbug\Flysystem\GoogleDriveAdapter $googleDriveAdapter */
            $googleDriveAdapter = $googleDisk->getAdapter();

            $driveUrl = (string) $googleDriveAdapter->getUrl($path);
            $queryString = parse_url($driveUrl, PHP_URL_QUERY);

            parse_str(is_string($queryString) ? $queryString : '', $query);

            if (! empty($query['id'])) {
                return "https://drive.google.com/file/d/{$query['id']}/view";
            }
        } catch (\Throwable $e) {
            return '';
        }

        return '';
    }

    /**
     * Heading Excel (13 Kolom Tetap, +1 Kolom Bukti Kegiatan khusus IA).
     */
    public function headings(): array
    {
        $headings = [
            'Jenis Dokumen',
            'Judul',
            'Nama Mitra',
            'Jenis Kerjasama',
            'Program Studi',
            'Jurusan',
            'Bidang',
            'Nomor Dokumen',
            'Tahun',
            'Tanggal Awal',
            'Tanggal Akhir',
            'Status',
            'Dokumen',
        ];

        if ($this->includeEvidence) {
            $headings[] = 'Bukti Kegiatan';
        }

        return $headings;
    }

    /**
     * Event setelah sheet selesai dibuat.
     */
    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();

                $highestRow = $sheet->getHighestRow();
                $highestColumn = $sheet->getHighestColumn();

                $this->applyHyperlinkColumn($sheet, 'Dokumen', $highestRow, 'Lihat PDF');

                if ($this->includeEvidence) {
                    $this->applyHyperlinkColumn($sheet, 'Bukti Kegiatan', $highestRow, 'Lihat Bukti');
                }

                $sheet
                    ->getStyle("A1:{$highestColumn}{$highestRow}")
                    ->getAlignment()
                    ->setWrapText(true);

                $sheet
                    ->getStyle("A1:{$highestColumn}{$highestRow}")
                    ->getAlignment()
                    ->setVertical(Alignment::VERTICAL_TOP);

                for ($row = 2; $row <= $highestRow; $row++) {
                    $sheet->getRowDimension($row)->setRowHeight(-1);
                }
            },
        ];
    }

    /**
     * Format URL values in a named column into clickable Excel hyperlinks.
     */
    protected function applyHyperlinkColumn(
        Worksheet $sheet,
        string $headingName,
        int $highestRow,
        string $linkLabel
    ): void {
        $highestColumn = $sheet->getHighestColumn();
        $targetColumn = null;

        foreach ($sheet->rangeToArray("A1:{$highestColumn}1", null, true, false)[0] as $index => $heading) {
            if ($heading === $headingName) {
                $targetColumn = Coordinate::stringFromColumnIndex($index + 1);
                break;
            }
        }

        if (! $targetColumn) {
            return;
        }

        for ($row = 2; $row <= $highestRow; $row++) {
            $url = $sheet->getCell("{$targetColumn}{$row}")->getValue();

            if (is_string($url) && str_starts_with($url, 'http')) {
                $sheet->setCellValue("{$targetColumn}{$row}", $linkLabel);
                $sheet->getCell("{$targetColumn}{$row}")->getHyperlink()->setUrl($url);
                $sheet->getStyle("{$targetColumn}{$row}")->getFont()->setUnderline(true);
                $sheet->getStyle("{$targetColumn}{$row}")->getFont()->getColor()->setARGB('FF0000FF');
            } elseif (empty($url) || $url === '-') {
                $sheet->setCellValue("{$targetColumn}{$row}", '-');
            }
        }
    }

    /**
     * Lebar kolom Excel.
     */
    public function columnWidths(): array
    {
        $widths = [
            'A' => 20, // Jenis Dokumen
            'B' => 50, // Judul
            'C' => 35, // Nama Mitra
            'D' => 18, // Jenis Kerjasama
            'E' => 30, // Program Studi
            'F' => 30, // Jurusan
            'G' => 25, // Bidang
            'H' => 35, // Nomor Dokumen
            'I' => 10, // Tahun
            'J' => 15, // Tanggal Awal
            'K' => 15, // Tanggal Akhir
            'L' => 15, // Status
            'M' => 15, // Dokumen
        ];

        if ($this->includeEvidence) {
            $widths['N'] = 25; // Bukti Kegiatan
        }

        return $widths;
    }
}