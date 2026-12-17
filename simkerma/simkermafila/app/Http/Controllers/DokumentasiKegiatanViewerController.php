<?php

namespace App\Http\Controllers;

use App\Models\Kerjasama;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

class DokumentasiKegiatanViewerController extends Controller
{
    public function show(int $id)
    {
        $record = $this->findPublicIaMagang($id);
        $rawPath = $this->extractPrimaryPath($record->link_dokumen);

        if ($rawPath === null) {
            abort(404, 'Dokumen tidak tersedia.');
        }

        $streamUrl = URL::temporarySignedRoute(
            'dokumentasi.stream',
            now()->addMinutes(10),
            ['id' => $record->id]
        );

        return view('landing.dokumentasi-viewer', [
            'record' => $record,
            'mitraName' => $record->public_mitra_name,
            'streamUrl' => $streamUrl,
        ]);
    }

    public function stream(Request $request, int $id): Response
    {
        $record = $this->findPublicIaMagang($id);
        $rawPath = $this->extractPrimaryPath($record->link_dokumen);

        if ($rawPath === null) {
            abort(404, 'Dokumen tidak tersedia.');
        }

        $tempId = (string) Str::uuid();
        $inputTemp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . "simkerma_ia_in_{$tempId}.pdf";
        $outputTemp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . "simkerma_ia_out_{$tempId}.pdf";

        try {
            $pdfBytes = $this->fetchOriginalPdfBytes($rawPath);
            if ($pdfBytes === '' || ! str_starts_with(ltrim($pdfBytes), '%PDF')) {
                abort(404, 'Berkas PDF tidak dapat dimuat.');
            }

            file_put_contents($inputTemp, $pdfBytes);

            $trimResult = $this->trimFirstPages($inputTemp, $outputTemp, 2);
            if (! ($trimResult['ok'] ?? false)) {
                Log::error('Dokumentasi IA PDF trim failed', [
                    'kerjasama_id' => $record->id,
                    'error' => $trimResult['error'] ?? 'Unknown trim error',
                ]);
                abort(500, 'Gagal memproses pratinjau dokumen.');
            }

            if ((int) ($trimResult['output_pages'] ?? 0) === 0) {
                return response('', 204, [
                    'X-Doc-Empty-After-Trim' => '1',
                    'Cache-Control' => 'no-store, no-cache, must-revalidate, private',
                    'Pragma' => 'no-cache',
                ]);
            }

            if (! is_file($outputTemp) || filesize($outputTemp) === 0) {
                abort(500, 'Berkas hasil pratinjau tidak valid.');
            }

            $trimmedBytes = file_get_contents($outputTemp);
            if ($trimmedBytes === false || $trimmedBytes === '') {
                abort(500, 'Gagal membaca berkas pratinjau.');
            }

            return response($trimmedBytes, 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="dokumentasi-ia.pdf"',
                'Cache-Control' => 'no-store, no-cache, must-revalidate, private',
                'Pragma' => 'no-cache',
                'X-Content-Type-Options' => 'nosniff',
                'X-Doc-Pages-Trimmed' => '1',
            ]);
        } finally {
            @unlink($inputTemp);
            @unlink($outputTemp);
        }
    }

    /**
     * Potong sejumlah halaman awal PDF secara fisik di server agar tidak pernah terkirim ke browser.
     *
     * @return array{ok: bool, original_pages?: int, output_pages?: int, error?: string}
     */
    public function trimFirstPages(string $inputPath, string $outputPath, int $skipPages = 2): array
    {
        $nodeBin = $this->resolveNodeBinary();
        $scriptPath = base_path('scripts/trim_pdf_pages.mjs');

        if ($nodeBin !== null && is_file($scriptPath)) {
            $process = new Process([$nodeBin, $scriptPath, $inputPath, $outputPath, (string) $skipPages], base_path());
            $process->setTimeout(30);
            $process->run();

            if ($process->isSuccessful()) {
                $decoded = json_decode(trim($process->getOutput()), true);
                if (is_array($decoded) && ($decoded['ok'] ?? false) === true) {
                    return $decoded;
                }
            }

            Log::warning('Node pdf-lib trim failed, checking CLI fallback', [
                'exit_code' => $process->getExitCode(),
                'stderr' => $process->getErrorOutput(),
            ]);
        }

        $qpdfBin = $this->resolveBinary('qpdf');
        if ($qpdfBin !== null) {
            $countProc = new Process([$qpdfBin, '--show-npages', $inputPath]);
            $countProc->setTimeout(15);
            $countProc->run();

            if ($countProc->isSuccessful()) {
                $totalPages = (int) trim($countProc->getOutput());
                if ($totalPages <= $skipPages) {
                    return ['ok' => true, 'original_pages' => $totalPages, 'output_pages' => 0];
                }

                $startPage = $skipPages + 1;
                $trimProc = new Process([$qpdfBin, $inputPath, '--pages', '.', "{$startPage}-z", '--', $outputPath]);
                $trimProc->setTimeout(30);
                $trimProc->run();

                if ($trimProc->isSuccessful() && is_file($outputPath)) {
                    return [
                        'ok' => true,
                        'original_pages' => $totalPages,
                        'output_pages' => $totalPages - $skipPages,
                    ];
                }
            }
        }

        return [
            'ok' => false,
            'error' => 'No PDF page trimmer available (node/pdf-lib or qpdf).',
        ];
    }

    protected function findPublicIaMagang(int $id): Kerjasama
    {
        return Kerjasama::query()
            ->with(['mitra', 'mitra.negara', 'bidang'])
            ->where('id', $id)
            ->where('jenis_dokumen_id', 4)
            ->where('status_workflow', 'Selesai')
            ->whereHas('bidang', fn ($q) => $q->whereRaw('LOWER(bidang_kerjasama) LIKE ?', ['%magang%']))
            ->firstOrFail();
    }

    protected function extractPrimaryPath(mixed $raw): ?string
    {
        $path = is_array($raw) ? (array_values($raw)[0] ?? null) : $raw;
        $path = trim((string) ($path ?? ''));

        if ($path === '' || $path === '-') {
            return null;
        }

        return $path;
    }

    protected function fetchOriginalPdfBytes(string $rawPath): string
    {
        if (str_starts_with($rawPath, 'http://') || str_starts_with($rawPath, 'https://')) {
            $parsedHost = parse_url($rawPath, PHP_URL_HOST);
            $allowedHosts = ['drive.google.com', 'docs.google.com', 'storage.googleapis.com'];
            if ($appHost = parse_url((string) config('app.url'), PHP_URL_HOST)) {
                $allowedHosts[] = $appHost;
            }

            $isAllowed = false;
            if ($parsedHost) {
                foreach ($allowedHosts as $allowedHost) {
                    if ($parsedHost === $allowedHost || str_ends_with($parsedHost, '.' . $allowedHost)) {
                        $isAllowed = true;
                        break;
                    }
                }
            }

            if (! $isAllowed) {
                abort(400, 'Tautan dokumen tidak diizinkan.');
            }

            $downloadUrl = $this->normalizeRemotePdfDownloadUrl($rawPath);
            $response = Http::timeout(25)->get($downloadUrl);
            if (! $response->successful()) {
                abort(404, 'Dokumen tidak dapat diambil.');
            }

            return $response->body();
        }

        try {
            $disk = Storage::disk('google');
            $candidates = array_values(array_unique([
                str_replace(['\\', '&'], ['/', '_'], $rawPath),
                str_replace('\\', '/', $rawPath),
                $rawPath,
            ]));

            foreach ($candidates as $candidate) {
                if ($disk->exists($candidate)) {
                    return (string) $disk->get($candidate);
                }
            }
        } catch (\Throwable $e) {
            Log::error('Google Drive Stream Error: ' . $e->getMessage(), ['path' => $rawPath]);
        }

        abort(404, 'Dokumen tidak ditemukan di penyimpanan.');
    }

    protected function normalizeRemotePdfDownloadUrl(string $url): string
    {
        if (preg_match('#drive\.google\.com/file/d/([^/]+)#', $url, $m)) {
            return "https://drive.google.com/uc?export=download&id={$m[1]}";
        }
        if (preg_match('#docs\.google\.com/document/d/([^/]+)#', $url, $m)) {
            return "https://docs.google.com/document/d/{$m[1]}/export?format=pdf";
        }

        return $url;
    }

    protected function resolveNodeBinary(): ?string
    {
        $candidates = [
            'node',
            'C:\\Program Files\\nodejs\\node.exe',
            '/usr/bin/node',
            '/usr/local/bin/node',
        ];

        foreach ($candidates as $candidate) {
            if ($candidate !== 'node' && is_file($candidate)) {
                return $candidate;
            }
        }

        return $this->resolveBinary('node');
    }

    protected function resolveBinary(string $name): ?string
    {
        $cmd = strtoupper(substr(PHP_OS, 0, 3)) === 'WIN' ? ['where', $name] : ['which', $name];
        $proc = new Process($cmd);
        $proc->setTimeout(5);
        $proc->run();

        if (! $proc->isSuccessful()) {
            return null;
        }

        $firstLine = trim(strtok($proc->getOutput(), "\r\n") ?: '');

        return $firstLine !== '' ? $firstLine : null;
    }
}
