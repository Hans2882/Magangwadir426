<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class GeminiOcrService
{
    /**
     * Determine whether the active OCR AI driver is local/API Qwen rather than Gemini.
     */
    public function isUsingQwen(): bool
    {
        return QwenOcrClient::shouldUseQwen();
    }

    /**
     * Extracts structured information from a PDF file using the configured AI driver (Qwen images or Gemini PDF).
     *
     * @param string $pdfContent The raw binary content of the PDF file.
     * @param string $filename The filename of the PDF (optional, used as a hint).
     * @param array<int, array{mime_type: string, data: string}> $fallbackImages Pre-rendered page image(s) from client/caller.
     * @return array Returns an associative array of extracted data or error.
     */
    public function extractFromPdfContent(string $pdfContent, string $filename = '', array $fallbackImages = []): array
    {
        if (empty($pdfContent)) {
            Log::error("PDF content is empty.");
            return ['success' => false, 'error' => 'Konten PDF kosong atau gagal terbaca.'];
        }

        $prompt = $this->buildExtractionPrompt($filename);

        if ($this->isUsingQwen()) {
            $images = (new TesseractOcrService())->extractPageImages($pdfContent, $filename, 2);
            if (empty($images) && !empty($fallbackImages)) {
                $images = $fallbackImages;
            }
            if (empty($images)) {
                return ['success' => false, 'error' => 'Berkas PDF tidak memiliki teks maupun halaman citra yang dapat dibaca Qwen VM.'];
            }

            return (new QwenOcrClient())->requestJson($prompt, $images);
        }

        $apiKey = config('services.gemini.api_key');
        if (empty($apiKey)) {
            Log::error('Gemini API Key is missing.');
            return ['success' => false, 'error' => 'API Key Gemini belum diatur di server (.env).'];
        }

        $payload = [
            'contents' => [
                [
                    'parts' => [
                        ['text' => $prompt],
                        [
                            'inline_data' => [
                                'mime_type' => 'application/pdf',
                                'data' => base64_encode($pdfContent),
                            ],
                        ],
                    ],
                ],
            ],
            'generationConfig' => $this->defaultGenerationConfig(),
        ];

        return $this->executeGeminiRequest($payload, $apiKey);
    }

    /**
     * Extracts structured information from raw OCR text using the configured AI driver.
     *
     * @param string $rawText The raw text extracted locally by Tesseract / pdftotext.
     * @param string $filename Optional filename for hint.
     * @param string $sourceHint Optional note about the local extractor.
     * @return array
     */
    public function extractFromRawText(string $rawText, string $filename = '', string $sourceHint = ''): array
    {
        $maxChars = $this->isUsingQwen() ? 9000 : 12000;
        $cleanText = $this->compactOcrText($rawText, $maxChars);
        if ($cleanText === '') {
            return ['success' => false, 'error' => 'Teks mentah hasil OCR kosong.'];
        }

        $basePrompt = $this->buildExtractionPrompt($filename);
        $fullPrompt = $basePrompt . "\n\nDOC TEXT ({$sourceHint}):\n" . $cleanText;

        if ($this->isUsingQwen()) {
            return (new QwenOcrClient())->requestJson($fullPrompt);
        }

        $apiKey = config('services.gemini.api_key');
        if (empty($apiKey)) {
            Log::error('Gemini API Key is missing.');
            return ['success' => false, 'error' => 'API Key Gemini belum diatur di server (.env).'];
        }

        $payload = [
            'contents' => [
                [
                    'parts' => [
                        ['text' => $fullPrompt],
                    ],
                ],
            ],
            'generationConfig' => $this->defaultGenerationConfig(),
        ];

        return $this->executeGeminiRequest($payload, $apiKey);
    }

    /**
     * Extracts structured document data using cleaned OCR text plus ONLY the Page-1 top crop image.
     */
    public function extractFromRawTextWithPageOneImage(
        string $rawText,
        string $imageBytes,
        string $mimeType = 'image/jpeg',
        string $filename = '',
        string $sourceHint = ''
    ): array {
        $cleanText = $this->compactOcrText($rawText, $this->isUsingQwen() ? 9000 : 12000);
        if ($cleanText === '' || $imageBytes === '') {
            return ['success' => false, 'error' => 'Konten OCR atau gambar halaman 1 kosong.'];
        }

        $cropped = $this->cropTopImageRegion($imageBytes, $mimeType);

        $basePrompt = $this->buildExtractionPrompt($filename);
        $fullPrompt = $basePrompt
            . "\nNOTE: Document number near the top may be handwritten/garbled in OCR text; inspect the attached page-1 image carefully for accurate nomor_dokumen_polinema and nomor_dokumen_mitra."
            . "\n\nDOC TEXT ({$sourceHint}):\n"
            . $cleanText;

        if ($this->isUsingQwen()) {
            return (new QwenOcrClient())->requestJson($fullPrompt, [$cropped]);
        }

        $apiKey = config('services.gemini.api_key');
        if (empty($apiKey)) {
            Log::error('Gemini API Key is missing.');
            return ['success' => false, 'error' => 'API Key Gemini belum diatur di server (.env).'];
        }

        $payload = [
            'contents' => [
                [
                    'parts' => [
                        ['text' => $fullPrompt],
                        [
                            'inline_data' => [
                                'mime_type' => $cropped['mime_type'],
                                'data' => base64_encode($cropped['data']),
                            ],
                        ],
                    ],
                ],
            ],
            'generationConfig' => $this->defaultGenerationConfig(),
        ];

        return $this->executeGeminiRequest($payload, $apiKey);
    }

    /**
     * Targeted micro-repair call using only the cropped top 40% Page-1 image to read document numbers.
     */
    public function repairDocNumbersFromImage(string $imageBytes, string $mimeType = 'image/jpeg'): array
    {
        if ($imageBytes === '') {
            return ['success' => false, 'error' => 'Gambar halaman 1 tidak tersedia.'];
        }

        $cropped = $this->cropTopImageRegion($imageBytes, $mimeType);
        $repairPrompt = $this->isUsingQwen()
            ? "Read BOTH handwritten or printed document numbers near the top of this cropped page-1 image carefully (note: handwritten '/' before the year like '/2025' is a slash, not digit '1'):\n"
                . "1. nomor_dokumen_polinema (1st Nomor line, usually contains /PL2...)\n"
                . "2. nomor_dokumen_mitra (2nd Nomor line below it, null if absent)\n"
                . 'Return strict JSON only: {"nomor_dokumen_polinema": str|null, "nomor_dokumen_mitra": str|null}'
            : 'Read the handwritten or printed document number(s) near the top of page 1. Return JSON: {"nomor_dokumen_polinema": str|null, "nomor_dokumen_mitra": str|null}';

        if ($this->isUsingQwen()) {
            return (new QwenOcrClient())->requestJson($repairPrompt, [$cropped]);
        }

        $apiKey = config('services.gemini.api_key');
        if (empty($apiKey)) {
            return ['success' => false, 'error' => 'Konfigurasi API atau gambar tidak tersedia.'];
        }

        $payload = [
            'contents' => [
                [
                    'parts' => [
                        ['text' => $repairPrompt],
                        [
                            'inline_data' => [
                                'mime_type' => $cropped['mime_type'],
                                'data' => base64_encode($cropped['data']),
                            ],
                        ],
                    ],
                ],
            ],
            'generationConfig' => $this->defaultGenerationConfig(),
        ];

        return $this->executeGeminiRequest($payload, $apiKey);
    }

    /**
     * Crop the top region of the Page-1 image and cap width to minimize vision tokens
     * while preserving handwritten document numbers near the header.
     *
     * @return array{data: string, mime_type: string}
     */
    public function cropTopImageRegion(
        string $imageBytes,
        string $mimeType = 'image/jpeg',
        float $topRatio = 0.40,
        int $maxWidth = 1200
    ): array {
        if ($imageBytes === '' || !function_exists('imagecreatefromstring')) {
            return ['data' => $imageBytes, 'mime_type' => $mimeType];
        }

        $srcImage = @imagecreatefromstring($imageBytes);
        if (!$srcImage) {
            return ['data' => $imageBytes, 'mime_type' => $mimeType];
        }

        $origWidth = imagesx($srcImage);
        $origHeight = imagesy($srcImage);
        if ($origWidth <= 0 || $origHeight <= 0) {
            return ['data' => $imageBytes, 'mime_type' => $mimeType];
        }

        $ratio = max(0.15, min(1.0, $topRatio));
        $cropHeight = max(1, (int) round($origHeight * $ratio));

        $cropped = @imagecrop($srcImage, [
            'x' => 0,
            'y' => 0,
            'width' => $origWidth,
            'height' => $cropHeight,
        ]);

        if (!$cropped) {
            return ['data' => $imageBytes, 'mime_type' => $mimeType];
        }

        $targetImage = $cropped;
        if ($maxWidth > 0 && $origWidth > $maxWidth) {
            $scaled = @imagescale($cropped, $maxWidth, -1, IMG_BICUBIC);
            if ($scaled) {
                $targetImage = $scaled;
            }
        }

        ob_start();
        $encoded = imagejpeg($targetImage, null, 85);
        $jpegBytes = ob_get_clean();

        if (!$encoded || !is_string($jpegBytes) || $jpegBytes === '') {
            return ['data' => $imageBytes, 'mime_type' => $mimeType];
        }

        return [
            'data' => $jpegBytes,
            'mime_type' => 'image/jpeg',
        ];
    }

    /**
     * Detect if local OCR text shows signs of a handwritten or garbled document number.
     */
    public function hasSuspectedHandwrittenNumber(string $rawText): bool
    {
        foreach (preg_split('/\R/u', $rawText) as $line) {
            if (preg_match('/([^\r\n]*)\/PL2\b/i', $line, $m)) {
                $beforePl2 = trim((string) $m[1]);
                $prefix = trim((string) preg_replace('/^(no(\.|mor)?\s*:?\s*)/i', '', $beforePl2));

                if (
                    $prefix === ''
                    || preg_match('/[#?~*^\$@\[\]{}|_]/', $prefix)
                    || str_contains($prefix, '..')
                    || !preg_match('/\d/', $prefix)
                ) {
                    return true;
                }

                if (preg_match('/^[A-Za-z]+\d+|\d+[A-Za-z]+$/', $prefix) && strlen($prefix) <= 6) {
                    return true;
                }
            }

            if (preg_match('/^\s*no(?:mor)?\.?\s*:\s*([^\r\n]*)$/i', $line, $m)) {
                $afterColon = trim((string) $m[1]);
                if ($afterColon === '' || preg_match('/^[\.\s_~\-#?*]+$/', $afterColon)) {
                    return true;
                }

                // Unbalanced parentheses (e.g. "(PC2-4 [Hie (292"), OCR brackets/symbols, commas inside numeric codes, or mangled PL2 without "/"
                if (
                    preg_match('/[#?~*^\$@\[\]{}|_]/', $afterColon)
                    || substr_count($afterColon, '(') !== substr_count($afterColon, ')')
                    || preg_match('/\d,\d/', $afterColon)
                    || (!str_contains($afterColon, '/') && preg_match('/P[LC1I][2Z][\.\-]/i', $afterColon))
                ) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Check whether the extracted Polinema document number looks missing, truncated, or corrupted.
     */
    public function isExtractedDocNumberMalformed(?string $polNumber): bool
    {
        $num = trim((string) ($polNumber ?? ''));
        if ($num === '') {
            return true;
        }

        if (
            preg_match('/^[^a-zA-Z0-9]/', $num)
            || preg_match('/[#?~*^\$@\[\]{}|_()]/', $num)
            || str_contains($num, '..')
            || !str_contains($num, '/')
        ) {
            return true;
        }

        if (preg_match('/\/PL2\b/i', $num) && !preg_match('/\d+[^\/\r\n]*\/PL2\b/i', $num)) {
            return true;
        }

        return false;
    }

    /**
     * Remove stray OCR spaces inside Polinema document numbers (e.g. "H K.01.01" -> "HK.01.01").
     */
    public function normalizePolinemaDocNumber(?string $polNumber): ?string
    {
        if ($polNumber === null) {
            return null;
        }

        $clean = trim($polNumber);
        if ($clean === '') {
            return null;
        }

        $clean = preg_replace('/\s*\/\s*/', '/', $clean);
        $clean = preg_replace('/(?<=\b[A-Z])\s+(?=[A-Z0-9])/u', '', (string) $clean);

        return trim((string) $clean);
    }

    /**
     * Calculate end date (YYYY-MM-DD) deterministically from Indonesian duration clauses
     * such as "jangka waktu 5 (lima) tahun" or "berlaku selama 6 (enam) bulan" when AI returns null.
     */
    public function computeEndDateFromDurationText(string $rawText, \Carbon\Carbon|string $startDate): ?string
    {
        try {
            $base = $startDate instanceof \Carbon\Carbon
                ? $startDate->copy()
                : \Carbon\Carbon::parse((string) $startDate);
        } catch (\Throwable $e) {
            return null;
        }

        $normalized = preg_replace('/\s+/u', ' ', trim($rawText));
        if (!is_string($normalized) || $normalized === '') {
            return null;
        }

        $wordToNum = [
            'satu' => 1, 'dua' => 2, 'tiga' => 3, 'empat' => 4, 'lima' => 5,
            'enam' => 6, 'tujuh' => 7, 'delapan' => 8, 'sembilan' => 9, 'sepuluh' => 10,
            'sebelas' => 11, 'dua belas' => 12,
        ];

        $qty = null;
        $unit = null;

        // 1. Numeric duration after duration keywords: "jangka waktu 5 (lima) tahun", "berlaku selama 3 tahun"
        if (preg_match('/(?:jangka\s+waktu|masa\s+berlaku|berlaku|selama)\s+(?:(?!(?:tahun|bulan|hari)\b)\S+\s+){0,5}?(\d{1,3})\s*(?:\([^)]{1,30}\)\s*)?(tahun|bulan|hari)\b/iu', $normalized, $m)) {
            $qty = (int) $m[1];
            $unit = strtolower($m[2]);
        } elseif (preg_match('/(?:jangka\s+waktu|masa\s+berlaku|berlaku|selama)\s+(?:(?!(?:tahun|bulan|hari)\b)\S+\s+){0,5}?(dua\s+belas|satu|dua|tiga|empat|lima|enam|tujuh|delapan|sembilan|sepuluh|sebelas)\s+(tahun|bulan|hari)\b/iu', $normalized, $m)) {
            // 2. Spelled-out number without digits: "berlaku selama lima tahun"
            $wordKey = strtolower((string) preg_replace('/\s+/', ' ', trim($m[1])));
            $qty = $wordToNum[$wordKey] ?? null;
            $unit = strtolower($m[2]);
        }

        if ($qty === null || $qty <= 0 || $unit === null) {
            return null;
        }

        return match ($unit) {
            'tahun' => $qty <= 25 ? $base->addYears($qty)->format('Y-m-d') : null,
            'bulan' => $qty <= 120 ? $base->addMonths($qty)->format('Y-m-d') : null,
            'hari' => $qty <= 1095 ? $base->addDays($qty)->format('Y-m-d') : null,
            default => null,
        };
    }

    /**
     * Resolve cooperation scope ('Dalam Negeri' vs 'Luar Negeri') from matched Indonesian
     * province/city or explicit country metadata so domestic titles with "Internasional" aren't misclassified.
     */
    public function resolveDocumentScope(
        ?string $aiJenis,
        ?int $provinsiId,
        ?int $kotaId,
        ?string $namaNegara = null
    ): string {
        $country = strtolower(trim((string) ($namaNegara ?? '')));
        $isIndonesia = $country === '' || str_contains($country, 'indonesia');

        if (($provinsiId !== null || $kotaId !== null) && $isIndonesia) {
            return 'Dalam Negeri';
        }

        if ($country !== '' && !$isIndonesia) {
            return 'Luar Negeri';
        }

        return in_array($aiJenis, ['Dalam Negeri', 'Luar Negeri'], true)
            ? $aiJenis
            : 'Dalam Negeri';
    }

    /**
     * Builds a token-efficient JSON extraction prompt tailored to the active AI driver (Qwen vs Gemini).
     */
    protected function buildExtractionPrompt(string $filename = ''): string
    {
        $kategoriMap = $this->formatCompactMap(\App\Models\MasterMitraIku::pluck('kategori', 'id')->toArray());
        $bidangMap = $this->formatCompactMap(\App\Models\MasterKegiatan::pluck('bidang_kerjasama', 'id')->toArray());

        if ($this->isUsingQwen()) {
            $prompt = "Extract Indonesian cooperation document (MoU/MoA/PKS/SPK/LoC/LoI/IA/Report) to JSON (null if absent). Use exact separate keys:\n"
                . "- nomor_dokumen_polinema: string or null (1st doc number at top, usually contains PL2, or Surat Tugas)\n"
                . "- nomor_dokumen_mitra: string or null (2nd doc number for partner; null for reports)\n"
                . "- tanggal_awal: YYYY-MM-DD or null (start/signing/activity date)\n"
                . "- tanggal_akhir: YYYY-MM-DD or null (explicit end date or calculated from duration clause e.g. 'selama 5 tahun'; if none: IA=+1 year, MoU=+5 years from tanggal_awal, others=null)\n"
                . "- judul: string or null (subject after 'TENTANG', or activity title)\n"
                . "- nama_mitra: string or null (official partner entity name from header 'ANTARA ... DAN ...' without extra city suffix, NOT Politeknik Negeri Malang, NOT person/signatory/ketua name)\n"
                . "- alamat_mitra: string or null (partner address)\n"
                . "- nama_kota: string or null (partner city or kabupaten e.g. 'Kabupaten Malang' or 'Surabaya', NOT kecamatan)\n"
                . "- nama_provinsi: string or null (partner province)\n"
                . "- nama_negara: string or null\n"
                . "- email_mitra: string or null (partner/PIHAK KEDUA email ONLY, NOT @polinema.ac.id)\n"
                . "- telepon_mitra: string or null (partner/PIHAK KEDUA phone ONLY, NOT Polinema phone)\n"
                . "- bukti_kegiatan: string or null (URL from 'TAUTAN/LINK DOKUMENTASI KEGIATAN', 'Link Dokumentasi', or 'Link Bukti Kegiatan' e.g. https://poline.ma/... or https://drive.google.com/...)\n"
                . "- kategori_id: integer from [{$kategoriMap}] (1=Industri: PT/CV/UMKM/swasta non-IT, 2=Lembaga Masyarakat: yayasan/asosiasi/komunitas/LSP/kursus/sekolah atau kampus swasta DN, 3=Lembaga Internasional: kampus atau lembaga luar negeri/multilateral, 4=Lembaga Pemerintah: kementerian/dinas/pemda/BUMN/BUMD/RSUD/SMA-SMK-PTN negeri DN, 5=Start-up: perusahaan IT/software/digital/startup)\n"
                . "- bidang_id: integer from [{$bidangMap}] (distinguish overlapping training types: 15=Pelatihan dari Dunia Kerja when an industry/company partner delivers a Training Program/vocational skills training to Polinema students/staff; 16=Pelatihan Kepada dunia Kerja when Polinema delivers training to partner; 28=Sertifikat Kompetensi when main scope is competency assessment/certification exam; 29=Short Course only when explicitly titled 'Short Course' or a brief standalone non-company academic course)\n"
                . "- jenis_dokumen_id: integer (1:MoU/Nota Kesepahaman, 2:MoA, 3:PKS/Perjanjian Kerja Sama/Kerjasama, 4:IA/Implementation Arrangement, 5:SPK/Surat Perjanjian Kerja, 6:LoC/Letter of Collaboration, 7:LoI/Letter of Intent)\n"
                . "- jenis: 'Dalam Negeri' or 'Luar Negeri' (based on partner physical location/country, NOT words like 'Internasional' in title)\n"
                . "- prodis: array of strings (Program Studi names only; translate English program names to official Indonesian Polinema names e.g. 'Informatics Technology'->'Teknik Informatika', 'Industrial Chemical Engineering'->'Teknologi Kimia Industri', 'Management Accounting'->'Akuntansi Manajemen'; preserve D3 vs D4/Sarjana Terapan and campus suffix e.g. Kediri/Lumajang/Pamekasan; normalize D-IV/D4->'Sarjana Terapan', D-III->'D3')\n"
                . "- jurusans: array of strings (Jurusan names only if explicitly stated, else [])\n";

            if ($filename !== '') {
                $prompt .= "Filename hint: '{$filename}' (verify acronyms e.g. SMA vs SMK).";
            }

            return $prompt;
        }

        $prompt = "Extract Indonesian cooperation document (MoU/MoA/PKS/SPK/LoC/LoI/IA/Report) to JSON (null if absent). Keys:\n"
            . "- nomor_dokumen_polinema: str (1st doc number at top, usually has PL2, or Surat Tugas)\n"
            . "- nomor_dokumen_mitra: str (2nd doc number for partner; null for reports)\n"
            . "- tanggal_awal: YYYY-MM-DD (start/signing/activity date)\n"
            . "- tanggal_akhir: YYYY-MM-DD (find explicit end date or calculate from duration clause e.g. 'selama 5 tahun' from tanggal_awal; if none: IA=+1 year, MoU=+5 years, others=null)\n"
            . "- judul: str (subject after 'TENTANG', or activity title)\n"
            . "- nama_mitra: str (partner org name)\n"
            . "- alamat_mitra,nama_kota,nama_provinsi,nama_negara: str (from doc, else official HQ knowledge)\n"
            . "- email_mitra,telepon_mitra: str\n"
            . "- bukti_kegiatan: str (URL from 'TAUTAN/LINK DOKUMENTASI KEGIATAN' or 'Link Bukti Kegiatan')\n"
            . "- kategori_id: int from [{$kategoriMap}] (1=Industri: PT/CV/UMKM/swasta non-IT, 2=Lembaga Masyarakat: yayasan/asosiasi/komunitas/LSP/kursus/sekolah atau kampus swasta DN, 3=Lembaga Internasional: kampus atau lembaga luar negeri/multilateral, 4=Lembaga Pemerintah: kementerian/dinas/pemda/BUMN/BUMD/RSUD/SMA-SMK-PTN negeri DN, 5=Start-up: perusahaan IT/software/digital/startup)\n"
            . "- bidang_id: int from [{$bidangMap}] (15=Training Program/vocational training from industry/company partner to Polinema; 16=training from Polinema to partner; 28=competency certification exam; 29=explicitly titled 'Short Course' or brief standalone academic course)\n"
            . "- jenis_dokumen_id: int (1:MoU/Nota Kesepahaman, 2:MoA, 3:PKS/Perjanjian Kerja Sama/Kerjasama, 4:IA/Implementation Arrangement, 5:SPK/Surat Perjanjian Kerja, 6:LoC/Letter of Collaboration, 7:LoI/Letter of Intent)\n"
            . "- jenis: 'Dalam Negeri'|'Luar Negeri'\n"
            . "- prodis: str[] (Program Studi names only; translate English names to Indonesian Polinema names; keep campus suffix e.g. Kediri/Lumajang/Pamekasan if written; normalize D-IV/D4->'Sarjana Terapan', D-III->'D3')\n"
            . "- jurusans: str[] (Jurusan names if explicitly stated)\n";

        if ($filename !== '') {
            $prompt .= "Filename hint: '{$filename}' (verify acronyms e.g. SMA vs SMK).";
        }

        return $prompt;
    }

    /**
     * Shared generation configuration with low thinking level to cut thoughtsTokenCount.
     */
    protected function defaultGenerationConfig(): array
    {
        return [
            'temperature' => 0.1,
            'response_mime_type' => 'application/json',
            'thinkingConfig' => [
                'thinkingLevel' => 'LOW',
            ],
        ];
    }

    /**
     * Format id => label map compactly as id:label|id:label to minimize JSON punctuation tokens.
     */
    protected function formatCompactMap(array $items): string
    {
        $parts = [];
        foreach ($items as $id => $label) {
            $cleanLabel = trim((string) $label);
            if ($cleanLabel !== '') {
                $parts[] = "{$id}:{$cleanLabel}";
            }
        }

        return implode('|', $parts);
    }

    /**
     * Strip page footers, decorative lines, and excessive whitespace from local OCR text,
     * preserving high-value middle sections (e.g. Korespondensi / Jangka Waktu) when truncated.
     */
    public function compactOcrText(string $rawText, int $maxChars = 12000): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $rawText);
        $text = preg_replace('/^\s*Hal\.?\s*\d+\s*dari\s*\d+(\s*lembar)?\s*$/im', '', $text);
        $text = preg_replace('/^\s*Paraf\b.*$/im', '', (string) $text);
        $text = preg_replace('/^\s*Pihak\s*I\s*\|?\s*Pihak\s*II\s*$/im', '', (string) $text);
        $text = preg_replace('/^[\s=\-_.*|]{4,}$/m', '', (string) $text);
        $text = preg_replace('/[ \t]{2,}/', ' ', (string) $text);
        $text = preg_replace('/\n{2,}/', "\n", (string) $text);
        $text = trim((string) $text);

        if (strlen($text) <= $maxChars) {
            return $text;
        }

        $headLen = (int) floor($maxChars * 0.50);
        $tailLen = (int) floor($maxChars * 0.20);
        $middleBudget = max(0, $maxChars - $headLen - $tailLen - 10);

        $middleRaw = substr($text, $headLen, max(0, strlen($text) - $headLen - $tailLen));
        $middleKeyText = $this->extractKeyMiddleLines($middleRaw, $middleBudget);

        if ($middleKeyText === '') {
            $headLen = (int) floor($maxChars * 0.65);
            $tailLen = $maxChars - $headLen;
            return substr($text, 0, $headLen) . "\n...\n" . substr($text, -$tailLen);
        }

        return substr($text, 0, $headLen)
            . "\n...\n"
            . $middleKeyText
            . "\n...\n"
            . substr($text, -$tailLen);
    }

    /**
     * Extract important blocks (Korespondensi, Jangka Waktu, Prodi, Jurusan, contact lines) from truncated middle OCR text.
     */
    private function extractKeyMiddleLines(string $middleText, int $budgetChars): string
    {
        if ($budgetChars <= 50 || trim($middleText) === '') {
            return '';
        }

        $lines = preg_split('/\R/u', $middleText) ?: [];
        $keepIndices = [];
        $lineCount = count($lines);

        for ($i = 0; $i < $lineCount; $i++) {
            $line = $lines[$i];
            if (preg_match('/\b(korespondensi)\b/i', $line)) {
                $start = $i;
                $end = min($lineCount - 1, $i + 14);
            } elseif (preg_match('/\b(e[\-\s]?mail|telepon|telp)\b|@/i', $line)) {
                $start = max(0, $i - 2);
                $end = min($lineCount - 1, $i + 1);
            } elseif (preg_match('/\b(jangka\s+waktu|masa\s+berlaku)\b/i', $line)) {
                $start = $i;
                $end = min($lineCount - 1, $i + 3);
            } elseif (preg_match('/\b(program\s+studi|prodi|jurusan)\b/i', $line)) {
                $start = $i;
                $end = min($lineCount - 1, $i + 1);
            } elseif (preg_match('/\b(tautan|dokumentasi\s+kegiatan|bukti\s+kegiatan|laporan\s+kegiatan)\b|https?:\/\//i', $line)) {
                $start = max(0, $i - 1);
                $end = min($lineCount - 1, $i + 2);
            } else {
                continue;
            }

            for ($j = $start; $j <= $end; $j++) {
                $keepIndices[$j] = true;
            }
        }

        if (empty($keepIndices)) {
            return '';
        }

        ksort($keepIndices);
        $selected = [];
        $used = 0;

        foreach (array_keys($keepIndices) as $idx) {
            $line = trim((string) $lines[$idx]);
            if ($line === '') {
                continue;
            }
            $nextLen = strlen($line) + 1;
            if ($used + $nextLen > $budgetChars) {
                break;
            }
            $selected[] = $line;
            $used += $nextLen;
        }

        return implode("\n", $selected);
    }

    /**
     * Deterministically refine overlapping training bidang_id when smaller models
     * (e.g. Qwen 9B) mislabel a Training Program as Short Course (29).
     */
    public function resolveBidangId(?int $aiBidangId, ?string $judul, string $rawOcrText = ''): ?int
    {
        if ($aiBidangId === 29) {
            $combined = trim((string) ($judul ?? '') . "\n" . $rawOcrText);
            $hasExplicitShortCourse = (bool) preg_match('/\bshort\s+courses?\b/i', $combined);
            $hasTrainingProgram = (bool) preg_match(
                '/\b(training\s+program|skills?\s+training|vocational\s+skills?\s+training|pelatihan\s+(kerja|keterampilan|vokasi|industri))\b/i',
                $combined
            );

            if (! $hasExplicitShortCourse && $hasTrainingProgram) {
                return 15; // Pelatihan dari Dunia Kerja
            }
        }

        return $aiBidangId;
    }

    /**
     * Resolve and normalize an activity documentation/evidence URL from AI output or raw OCR text.
     */
    public function resolveActivityProofLink(?string $aiUrl, string $rawOcrText = ''): ?string
    {
        $fromAi = $this->normalizeActivityUrl((string) ($aiUrl ?? ''));
        if ($fromAi !== null) {
            return $fromAi;
        }

        if (trim($rawOcrText) === '') {
            return null;
        }

        $lines = preg_split('/\R/u', str_replace(["\r\n", "\r"], "\n", $rawOcrText)) ?: [];
        $lineCount = count($lines);

        // 1. Prioritize lines labeled as TAUTAN / DOKUMENTASI KEGIATAN / BUKTI KEGIATAN
        for ($i = 0; $i < $lineCount; $i++) {
            if (! preg_match('/\b(tautan|link\s+dokumentasi|dokumentasi\s+kegiatan|bukti\s+kegiatan|laporan\s+kegiatan)\b/i', $lines[$i])) {
                continue;
            }

            $window = trim($lines[$i] . ' ' . ($lines[$i + 1] ?? '') . ' ' . ($lines[$i + 2] ?? ''));
            $found = $this->extractFirstActivityUrlFromSnippet($window);
            if ($found !== null) {
                return $found;
            }
        }

        // 2. Fallback across entire OCR text for explicit URLs or known shortlinks
        return $this->extractFirstActivityUrlFromSnippet($rawOcrText);
    }

    private function extractFirstActivityUrlFromSnippet(string $snippet): ?string
    {
        $prepared = preg_replace('/(https?)\s*:\s*\/\s*\/\s*/i', '$1://', $snippet) ?? $snippet;
        $prepared = preg_replace('/(https?:\/\/[^\s\/]+)\s*\/\s*/i', '$1/', $prepared) ?? $prepared;

        if (preg_match_all(
            '/\b((?:https?:\/\/|www\.)[^\s<>"\']+|(?:poline\.ma|drive\.google\.com|docs\.google\.com|bit\.ly|s\.id|linktr\.ee)\/[^\s<>"\']+)/i',
            $prepared,
            $matches
        )) {
            foreach ($matches[1] as $rawMatch) {
                $normalized = $this->normalizeActivityUrl($rawMatch);
                if ($normalized !== null) {
                    return $normalized;
                }
            }
        }

        return null;
    }

    private function normalizeActivityUrl(string $candidate): ?string
    {
        $clean = trim($candidate);
        if ($clean === '' || str_contains($clean, '@')) {
            return null;
        }

        $clean = preg_replace('/(https?)\s*:\s*\/\s*\/\s*/i', '$1://', $clean) ?? $clean;
        $clean = preg_replace('/\s+/', '', $clean) ?? $clean;
        $clean = rtrim($clean, ".,;)>]}\"'");

        if ($clean === '') {
            return null;
        }

        if (! preg_match('#^https?://#i', $clean)) {
            if (preg_match('#^(?:www\.|(?:poline\.ma|drive\.google\.com|docs\.google\.com|bit\.ly|s\.id|linktr\.ee)/)#i', $clean)) {
                $clean = 'https://' . $clean;
            } else {
                return null;
            }
        }

        if (filter_var($clean, FILTER_VALIDATE_URL) === false) {
            return null;
        }

        $host = strtolower((string) parse_url($clean, PHP_URL_HOST));
        $path = trim((string) parse_url($clean, PHP_URL_PATH), '/');
        if ($host === '' || ! str_contains($host, '.')) {
            return null;
        }

        // Ignore bare institutional landing domain without any activity path
        if (in_array($host, ['polinema.ac.id', 'www.polinema.ac.id'], true) && $path === '') {
            return null;
        }

        return $clean;
    }

    /**
     * Generate a concise Indonesian detection reason locally without consuming AI output tokens.
     */
    public function buildDetectedReason(?int $docId, string $category, ?string $title = null): string
    {
        $docLabel = match ($docId) {
            1 => 'MoU (Nota Kesepahaman)',
            7 => 'LoI (Letter of Intent)',
            2 => 'MoA (Memorandum of Agreement)',
            3 => 'PKS (Perjanjian Kerja Sama)',
            5 => 'SPK (Surat Perjanjian Kerja)',
            6 => 'LoC (Letter of Collaboration)',
            4 => 'IA (Implementation Arrangement)',
            default => $category,
        };

        $shortTitle = trim((string) $title);
        if ($shortTitle !== '') {
            if (mb_strlen($shortTitle) > 90) {
                $shortTitle = mb_substr($shortTitle, 0, 87) . '...';
            }

            return "Teridentifikasi sebagai {$docLabel} berdasarkan isi/judul dokumen (\"{$shortTitle}\").";
        }

        return "Teridentifikasi sebagai {$docLabel} berdasarkan struktur dan isi dokumen.";
    }

    /**
     * Executes the Gemini API call and returns the parsed JSON array.
     */
    protected function executeGeminiRequest(array $payload, string $apiKey): array
    {
        if ($this->isUsingQwen()) {
            return QwenOcrClient::strictCloudBlockError();
        }

        try {
            $response = Http::withHeaders([
                'Content-Type' => 'application/json',
            ])
            ->retry(2, 1000, function ($exception, $request) {
                // Hanya retry jika errornya bukan timeout koneksi (agar total waktu tidak melebihi batas 100s server)
                return !($exception instanceof \Illuminate\Http\Client\ConnectionException);
            }, throw: false)
            ->timeout(75)
            ->post("https://generativelanguage.googleapis.com/v1beta/models/gemini-3.6-flash:generateContent?key={$apiKey}", $payload);

            if ($response->successful()) {
                $data = $response->json();
                $text = $data['candidates'][0]['content']['parts'][0]['text'] ?? '';
                
                // Extract just the JSON object from the response string
                $start = strpos($text, '{');
                $end = strrpos($text, '}');
                if ($start !== false && $end !== false && $end >= $start) {
                    $text = substr($text, $start, $end - $start + 1);
                }
                
                // Parse the JSON block
                $extracted = json_decode(trim($text), true);
                if (json_last_error() === JSON_ERROR_NONE) {
                    return ['success' => true, 'data' => $extracted];
                } else {
                    $errorMsg = "Gagal memproses JSON dari Gemini.";
                    Log::error("Failed to parse Gemini JSON output: " . json_last_error_msg(), ['output' => $text]);
                    return ['success' => false, 'error' => $errorMsg];
                }
            } else {
                $body = $response->json();
                $errorMsg = "API Error: " . ($body['error']['message'] ?? 'Unknown error');
                if ($response->status() == 503) {
                    $errorMsg = "Google Gemini sedang sibuk/overload (503). Silakan coba lagi beberapa saat.";
                }
                Log::error("Gemini API Error: " . $response->body());
                return ['success' => false, 'error' => $errorMsg];
            }
        } catch (\Illuminate\Http\Client\ConnectionException $e) {
            Log::error("Gemini OCR Timeout: " . $e->getMessage());
            return ['success' => false, 'error' => 'Koneksi ke Google Gemini Timeout (terlalu lama).'];
        } catch (\Exception $e) {
            Log::error("Gemini OCR Exception: " . $e->getMessage());
            return ['success' => false, 'error' => 'Terjadi kesalahan sistem: ' . $e->getMessage()];
        }
    }

    public static function buildClientOcrCacheKey(int|string $userId, string $filename): string
    {
        $normalized = mb_strtolower(trim($filename));

        return 'client_ocr:user:' . $userId . ':' . md5($normalized);
    }

    public static function consumeClientOcrResult(
        int|string $userId,
        string $filename,
        TesseractOcrService $tesseractService
    ): ?array {
        $cached = \Illuminate\Support\Facades\Cache::pull(self::buildClientOcrCacheKey($userId, $filename));
        if (! is_array($cached)) {
            return null;
        }

        $text = trim((string) ($cached['text'] ?? ''));
        $source = (string) ($cached['source'] ?? 'tesseract_js_client');
        $quality = $tesseractService->evaluateQuality($text);

        $firstPageImage = null;
        $rawImage = $cached['first_page_image'] ?? null;
        if (is_array($rawImage) && ! empty($rawImage['data_base64'])) {
            $decoded = base64_decode((string) $rawImage['data_base64'], true);
            if ($decoded !== false && $decoded !== '') {
                $firstPageImage = [
                    'mime_type' => (string) ($rawImage['mime_type'] ?? 'image/jpeg'),
                    'data' => $decoded,
                ];
            }
        }

        return [
            'success' => $text !== '',
            'text' => $text,
            'is_struggling' => $quality['is_struggling'],
            'reason' => $quality['reason'],
            'source' => $source,
            'first_page_image' => $firstPageImage,
            'from_client' => true,
        ];
    }

    /**
     * Returns a Filament Form Action for Auto-Fill via AI with Hybrid Pipeline.
     */
    public static function getAutoFillAction(?string $documentType = null): \Filament\Actions\Action
    {
        return \Filament\Actions\Action::make('autofill')
            ->label('Isi Otomatis')
            ->icon('heroicon-m-document-text')
            ->requiresConfirmation()
            ->modalHeading('Baca Dokumen Otomatis')
            ->modalDescription('Sistem akan membaca isi berkas yang diunggah dan mengisi kolom formulir secara otomatis.')
            ->modalSubmitActionLabel('Mulai Baca Berkas')
            ->action(function ($get, $set, $livewire = null) use ($documentType) {
                $service = new self();
                $isQwen = $service->isUsingQwen();
                $driverLabel = $isQwen ? 'Qwen' : 'Gemini';
                @set_time_limit($isQwen ? 240 : 100);

                $state = $get('link_dokumen');
                if (!$state) {
                    \Filament\Notifications\Notification::make()->title('Upload file terlebih dahulu')->danger()->send();
                    return;
                }
                
                $file = is_array($state) ? array_values($state)[0] : $state;
                
                try {
                    if ($file instanceof \Livewire\Features\SupportFileUploads\TemporaryUploadedFile) {
                        $content = file_get_contents($file->getRealPath());
                    } else if (is_string($file)) {
                        $content = \Illuminate\Support\Facades\Storage::disk('google')->get($file);
                    } else {
                        \Filament\Notifications\Notification::make()->title('Format file tidak didukung')->danger()->send();
                        return;
                    }
                } catch (\Exception $e) {
                    \Filament\Notifications\Notification::make()->title('Gagal membaca file')->danger()->send();
                    return;
                }
                
                \Filament\Notifications\Notification::make()->title('Memproses dokumen...')->info()->send();
                
                $filenameForHint = '';
                if ($file instanceof \Livewire\Features\SupportFileUploads\TemporaryUploadedFile) {
                    $filenameForHint = $file->getClientOriginalName();
                } else if (is_string($file)) {
                    $filenameForHint = basename($file);
                }
                
                // 1. TAHAP 1: Prioritaskan hasil OCR Client-Side (PDF.js / Tesseract.js), fallback opsional ke server
                $tesseractService = new \App\Services\TesseractOcrService();
                $userId = \Illuminate\Support\Facades\Auth::id();
                $localResult = ($userId !== null && $filenameForHint !== '')
                    ? self::consumeClientOcrResult($userId, $filenameForHint, $tesseractService)
                    : null;

                if ($localResult !== null) {
                    Log::info("Hybrid OCR: Menggunakan hasil OCR client-side [{$localResult['source']}], is_struggling=" . ($localResult['is_struggling'] ? 'true' : 'false'));
                } else {
                    $localResult = $tesseractService->process($content, $filenameForHint);
                }

                $result = null;
                $methodUsed = '';
                $fallbackImages = !empty($localResult['first_page_image']) ? [$localResult['first_page_image']] : [];

                if ($localResult['success'] && !$localResult['is_struggling'] && !empty($localResult['text'])) {
                    $firstPageImage = $localResult['first_page_image'] ?? null;
                    $needsHandwrittenRepair = $service->hasSuspectedHandwrittenNumber($localResult['text']);

                    // Gemini akurat dalam 1-call multimodal, sedangkan Qwen 9B jauh lebih akurat via 2-tahap (Text-Only + Vision Crop 40% terpisah)
                    if (!$isQwen && $needsHandwrittenRepair) {
                        $firstPageImage = $firstPageImage ?? $tesseractService->extractFirstPageImage($content, $filenameForHint);
                        if ($firstPageImage) {
                            Log::info("Hybrid OCR: Terindikasi nomor tulisan tangan/rusak di [{$localResult['source']}]. Mengirim teks + gambar halaman 1 ke Gemini Vision.");
                            $result = $service->extractFromRawTextWithPageOneImage(
                                $localResult['text'],
                                $firstPageImage['data'],
                                $firstPageImage['mime_type'],
                                $filenameForHint,
                                $localResult['source']
                            );
                            if ($result['success']) {
                                $methodUsed = 'hybrid_page1_vision';
                            } else {
                                Log::warning("Hybrid OCR: Vision halaman 1 gagal, mencoba text-prompt atau multimodal fallback.");
                            }
                        }
                    }

                    if (!$result || !$result['success']) {
                        Log::info("Hybrid OCR: Teks berhasil diekstrak lokal via [{$localResult['source']}]. Meneruskan teks ke {$driverLabel} text-prompt.");
                        $result = $service->extractFromRawText($localResult['text'], $filenameForHint, $localResult['source']);

                        if ($result['success']) {
                            $methodUsed = 'hybrid';

                            // Jalankan Vision micro-repair (hanya crop 40% halaman 1 tanpa teks OCR rusak) bila nomor dicurigai tulisan tangan/rusak
                            if ($needsHandwrittenRepair || $service->isExtractedDocNumberMalformed($result['data']['nomor_dokumen_polinema'] ?? null)) {
                                $firstPageImage = $firstPageImage ?? $tesseractService->extractFirstPageImage($content, $filenameForHint);
                                if ($firstPageImage) {
                                    Log::info("Hybrid OCR: Menjalankan {$driverLabel} Vision micro-repair pada crop 40% halaman 1.");
                                    $repaired = $service->repairDocNumbersFromImage($firstPageImage['data'], $firstPageImage['mime_type']);
                                    if ($repaired['success'] && !empty($repaired['data']['nomor_dokumen_polinema'])) {
                                        $result['data']['nomor_dokumen_polinema'] = $repaired['data']['nomor_dokumen_polinema'];
                                        $methodUsed = 'hybrid_page1_repair';
                                    }
                                    $existingMitraNum = (string) ($result['data']['nomor_dokumen_mitra'] ?? '');
                                    $mitraNumCorrupted = $existingMitraNum === ''
                                        || preg_match('/\d,\d|[#?~*^\$@\[\]{}|]/', $existingMitraNum);
                                    if ($repaired['success'] && $mitraNumCorrupted && !empty($repaired['data']['nomor_dokumen_mitra'])) {
                                        $result['data']['nomor_dokumen_mitra'] = $repaired['data']['nomor_dokumen_mitra'];
                                    }
                                } else {
                                    Log::info("Hybrid OCR: Nomor Polinema rusak dan gambar halaman 1 tidak tersedia, fallback ke {$driverLabel} Multimodal.");
                                    $pdfFallback = $service->extractFromPdfContent($content, $filenameForHint, $fallbackImages);
                                    if ($pdfFallback['success']) {
                                        $result = $pdfFallback;
                                        $methodUsed = 'multimodal_fallback';
                                    }
                                }
                            }
                        } else {
                            Log::warning("Hybrid OCR: {$driverLabel} gagal memetakan teks lokal, beralih ke {$driverLabel} Multimodal.");
                        }
                    }
                } else {
                    Log::info("Hybrid OCR: Tesseract kesusahan atau nonaktif (" . ($localResult['reason'] ?? 'Tidak ada teks') . "). Beralih ke {$driverLabel} Multimodal.");
                }

                // 2. TAHAP 2: Fallback ke Multimodal jika tahap lokal tidak digunakan atau gagal
                if (!$result || !$result['success']) {
                    $result = $service->extractFromPdfContent($content, $filenameForHint, $fallbackImages);
                    if ($result['success']) {
                        $methodUsed = 'multimodal_fallback';
                    }
                }
                
                if ($result && $result['success']) {
                    $data = $result['data'];

                    // Konteks form: apakah form secara spesifik khusus untuk IA (misal IaResource)
                    $isIaContext = ($documentType !== null && strtoupper($documentType) === 'IA');
                    if (!$isIaContext && $livewire && str_contains(get_class($livewire), 'IaResource')) {
                        $isIaContext = true;
                    }

                    // Deteksi dari hasil ekstraksi Gemini
                    $detectedDocId = !empty($data['jenis_dokumen_id']) ? (int) $data['jenis_dokumen_id'] : null;
                    $detectedCategory = !empty($data['detected_category']) ? trim((string) $data['detected_category']) : null;
                    $isDetectedAsIa = ($detectedDocId === 4) || (strtoupper((string) $detectedCategory) === 'IA');
                    $isDetectedAsMou = ($detectedDocId === 1) || (strtoupper((string) $detectedCategory) === 'MOU');

                    $normalizedPolNum = $service->normalizePolinemaDocNumber($data['nomor_dokumen_polinema'] ?? null);
                    if (!empty($normalizedPolNum)) $set('nomor_dokumen_polinema', $normalizedPolNum);
                    if (!empty($data['nomor_dokumen_mitra'])) $set('nomor_dokumen_mitra', $data['nomor_dokumen_mitra']);

                    // Pemetaan Tanggal Awal & Tanggal Akhir
                    $parsedAwal = null;
                    if (!empty($data['tanggal_awal'])) {
                        try {
                            $rawAwal = trim((string) $data['tanggal_awal']);
                            if (preg_match('/^(\d{1,2})[\/\-\.](\d{1,2})[\/\-\.](\d{4})$/', $rawAwal, $m)) {
                                $parsedAwal = \Carbon\Carbon::createFromDate((int)$m[3], (int)$m[2], (int)$m[1]);
                            } elseif (preg_match('/^(\d{4})[\/\-\.](\d{1,2})[\/\-\.](\d{1,2})$/', $rawAwal, $m)) {
                                $parsedAwal = \Carbon\Carbon::createFromDate((int)$m[1], (int)$m[2], (int)$m[3]);
                            } else {
                                $parsedAwal = \Carbon\Carbon::parse($rawAwal);
                            }
                            $set('tanggal_awal', $parsedAwal->format('Y-m-d'));
                        } catch (\Throwable $e) {
                            $set('tanggal_awal', $data['tanggal_awal']);
                        }
                    }

                    // Tanggal Akhir: Prioritaskan tanggal eksplisit AI -> hitung dari klausul durasi OCR -> fallback 1 tahun IA
                    $computedEndFromDuration = (empty($data['tanggal_akhir']) && !empty($localResult['text']) && ($parsedAwal || !empty($data['tanggal_awal'])))
                        ? $service->computeEndDateFromDurationText((string) $localResult['text'], $parsedAwal ?? $data['tanggal_awal'])
                        : null;

                    if (!empty($data['tanggal_akhir'])) {
                        try {
                            $rawAkhir = trim((string) $data['tanggal_akhir']);
                            if (preg_match('/^(\d{1,2})[\/\-\.](\d{1,2})[\/\-\.](\d{4})$/', $rawAkhir, $m)) {
                                $parsedAkhir = \Carbon\Carbon::createFromDate((int)$m[3], (int)$m[2], (int)$m[1]);
                            } elseif (preg_match('/^(\d{4})[\/\-\.](\d{1,2})[\/\-\.](\d{1,2})$/', $rawAkhir, $m)) {
                                $parsedAkhir = \Carbon\Carbon::createFromDate((int)$m[1], (int)$m[2], (int)$m[3]);
                            } else {
                                $parsedAkhir = \Carbon\Carbon::parse($rawAkhir);
                            }
                            $set('tanggal_akhir', $parsedAkhir->format('Y-m-d'));
                        } catch (\Throwable $e) {
                            $set('tanggal_akhir', $data['tanggal_akhir']);
                        }
                    } elseif ($computedEndFromDuration !== null) {
                        $set('tanggal_akhir', $computedEndFromDuration);
                    } elseif (($isDetectedAsIa || $isDetectedAsMou) && !empty($data['tanggal_awal'])) {
                        // Fallback standar bila tidak ada tanggal akhir maupun durasi tertulis: IA +1 tahun, MoU +5 tahun
                        $fallbackYears = $isDetectedAsMou ? 5 : 1;
                        if ($parsedAwal) {
                            $set('tanggal_akhir', $parsedAwal->copy()->addYears($fallbackYears)->format('Y-m-d'));
                        } else {
                            try {
                                $set('tanggal_akhir', \Carbon\Carbon::parse($data['tanggal_awal'])->addYears($fallbackYears)->format('Y-m-d'));
                            } catch (\Throwable $e) {}
                        }
                    }

                    if (!empty($data['judul'])) $set('judul', $data['judul']);
                    // Input bukti_kegiatan sementara dinonaktifkan sehingga tidak di-autofill ke form.
                    $rawTextForBidang = (string) ($localResult['text'] ?? '');
                    $resolvedBidangId = $service->resolveBidangId(
                        !empty($data['bidang_id']) ? (int) $data['bidang_id'] : null,
                        $data['judul'] ?? null,
                        $rawTextForBidang
                    );
                    if (!empty($resolvedBidangId)) $set('bidang_id', $resolvedBidangId);

                    $user = \Illuminate\Support\Facades\Auth::user();
                    $isDosenUser = (bool) $user?->isDosen();

                    // Tetapkan ai_detected_category dan ai_detected_reason secara lokal (hemat output token)
                    $actualDetectedCategory = $detectedCategory ?? match ($detectedDocId) {
                        1, 7 => 'MoU',
                        2, 3, 5, 6 => 'PKS',
                        4 => 'IA',
                        default => ($isDetectedAsIa ? 'IA' : 'Dokumen'),
                    };
                    $set('ai_detected_category', $actualDetectedCategory);

                    $detectedReason = !empty($data['detected_reason'])
                        ? (string) $data['detected_reason']
                        : $service->buildDetectedReason($detectedDocId, $actualDetectedCategory, $data['judul'] ?? null);
                    $set('ai_detected_reason', $detectedReason);

                    // Tentukan nilai field jenis_dokumen_id pada formulir
                    if ($isIaContext || $isDosenUser) {
                        // Form IA atau role Dosen: opsi formulir dikunci pada IA (4)
                        $set('jenis_dokumen_id', 4);
                    } elseif ($detectedDocId) {
                        // Form umum: sesuaikan jenis_dokumen_id dengan hasil deteksi berkas
                        $set('jenis_dokumen_id', $detectedDocId);
                    }

                    $extractedNegaraId = null;
                    $extractedProvinsiId = null;
                    $extractedKotaId = null;

                    if (!empty($data['nama_negara'])) {
                        $searchNegara = $data['nama_negara'];
                        
                        // Map common English country names to Indonesian to match database records
                        $aliases = [
                            'china' => 'cina',
                            'prc' => 'cina',
                            'usa' => 'amerika serikat',
                            'united states' => 'amerika serikat',
                            'uk' => 'inggris',
                            'united kingdom' => 'inggris'
                        ];
                        
                        $lowerSearch = strtolower(trim($searchNegara));
                        if (isset($aliases[$lowerSearch])) {
                            $searchNegara = $aliases[$lowerSearch];
                        }

                        $negara = \App\Models\Negara::query()
                            ->where('nama_negara', 'like', '%' . $searchNegara . '%')
                            ->orWhere('nama_negara', 'like', '%' . $data['nama_negara'] . '%')
                            ->first();
                            
                        if ($negara) {
                            $extractedNegaraId = $negara->id;
                            try { $set('usulan_negara_id', $negara->id); } catch (\Exception $e) {}
                        }
                    }

                    if (!empty($data['nama_provinsi'])) {
                        $provinsi = \App\Models\MasterProvinsi::query()->where('nama_provinsi', 'like', '%' . $data['nama_provinsi'] . '%')->first();
                        if ($provinsi) {
                            $extractedProvinsiId = $provinsi->id;
                            $set('provinsi_id', $provinsi->id);
                            
                            if (!empty($data['nama_kota'])) {
                                $kota = \App\Models\MasterKota::query()->where('provinsi_id', $provinsi->id)
                                    ->where('nama_kota', 'like', '%' . $data['nama_kota'] . '%')
                                    ->first();
                                if ($kota) {
                                    $extractedKotaId = $kota->id;
                                    $set('kota_id', $kota->id);
                                }
                            }
                        }
                    } elseif (!empty($data['nama_kota'])) {
                        $kota = \App\Models\MasterKota::query()->where('nama_kota', 'like', '%' . $data['nama_kota'] . '%')->first();
                        if ($kota) {
                            $extractedKotaId = $kota->id;
                            $set('kota_id', $kota->id);
                            if ($kota->provinsi_id) {
                                $extractedProvinsiId = $kota->provinsi_id;
                                $set('provinsi_id', $kota->provinsi_id);
                            }
                        }
                    }

                    $resolvedScope = $service->resolveDocumentScope(
                        $data['jenis'] ?? null,
                        $extractedProvinsiId,
                        $extractedKotaId,
                        $data['nama_negara'] ?? null
                    );
                    $set('jenis', $resolvedScope);

                    if (!empty($data['nama_mitra'])) {
                        $mitra = $service->findMatchingMitra(
                            (string) $data['nama_mitra'],
                            !empty($data['nama_kota']) ? (string) $data['nama_kota'] : null
                        );

                        if ($mitra) {
                            $updatedFields = $service->fillMissingMitraFields(
                                $mitra,
                                $data,
                                $extractedNegaraId,
                                $extractedProvinsiId,
                                $extractedKotaId
                            );
                            if (!empty($updatedFields)) {
                                \Filament\Notifications\Notification::make()
                                    ->title('Data kontak mitra dilengkapi otomatis: ' . implode(', ', $updatedFields))
                                    ->info()
                                    ->send();
                            }
                        } else {
                            $mitra = \App\Models\Mitra::create([
                                'nama_mitra' => $data['nama_mitra'],
                                'alamat' => $data['alamat_mitra'] ?? null,
                                'email' => $data['email_mitra'] ?? null,
                                'telepon' => $data['telepon_mitra'] ?? null,
                                'negara_id' => $extractedNegaraId,
                                'provinsi_id' => $extractedProvinsiId,
                                'kota_id' => $extractedKotaId,
                                'kategori_id' => $data['kategori_id'] ?? null,
                            ]);
                            \Filament\Notifications\Notification::make()->title('Mitra baru ditambahkan secara otomatis: ' . $mitra->nama_mitra)->success()->send();
                        }

                        if ($mitra) {
                            $set('mitra_id', $mitra->id);
                            
                            $resolvedDocId = ($isIaContext || $isDosenUser)
                            ? 4
                            : ($detectedDocId ?? (int) ($get('jenis_dokumen_id') ?? 1));

                            // Jika PKS/MoA/SPK/LoC (2,3,5,6) atau IA (4), cari referensi MoU aktif mitra tersebut
                            if (in_array($resolvedDocId, [2, 3, 4, 5, 6])) {
                                $latestMou = \App\Models\Kerjasama::query()
                                    ->where('mitra_id', $mitra->id)
                                    ->whereIn('jenis_dokumen_id', [1, 7])
                                    ->latest('tanggal_awal')
                                    ->first();
                                    
                                if ($latestMou) {
                                    $set('parent_id', $latestMou->id);
                                }
                            }

                            // Jika IA (4), cari juga referensi PKS aktif mitra tersebut
                            if ($resolvedDocId === 4) {
                                $latestPks = \App\Models\Kerjasama::query()
                                    ->where('mitra_id', $mitra->id)
                                    ->whereIn('jenis_dokumen_id', [2, 3, 5, 6])
                                    ->latest('tanggal_awal')
                                    ->first();

                                if ($latestPks) {
                                    $set('pks_id', $latestPks->id);
                                }
                            }
                        }
                    }

                    $resolvedUnits = $service->resolveJurusanAndProdiIds($data);
                    $jurusanIds = $resolvedUnits['jurusan_ids'];
                    $prodiIds = $resolvedUnits['prodi_ids'];

                    // Set jurusans terlebih dahulu agar filter opsi relasi prodis sudah sinkron
                    if (!empty($jurusanIds)) {
                        $set('jurusans', $jurusanIds);
                    }
                    if (!empty($prodiIds)) {
                        $set('prodis', $prodiIds);
                    }

                    // Tampilkan notifikasi keberhasilan atau peringatan jika Dosen/Form IA mengunggah selain IA
                    if ($isDosenUser && !$isDetectedAsIa) {
                        \Filament\Notifications\Notification::make()
                            ->title('Perhatian: Berkas Terdeteksi ' . $actualDetectedCategory)
                            ->body("Berkas yang Anda unggah terdeteksi sebagai dokumen {$actualDetectedCategory}. Role Dosen hanya dapat mengunggah dokumen Implementation Arrangement (IA).")
                            ->warning()
                            ->persistent()
                            ->send();
                    } elseif ($isIaContext && !$isDetectedAsIa) {
                        \Filament\Notifications\Notification::make()
                            ->title('Perhatian: Berkas Terdeteksi ' . $actualDetectedCategory)
                            ->body("Formulir ini khusus untuk dokumen IA, namun berkas yang diunggah terdeteksi sebagai dokumen {$actualDetectedCategory}.")
                            ->warning()
                            ->persistent()
                            ->send();
                    } else {
                        \Filament\Notifications\Notification::make()
                            ->title('Data Dokumen Berhasil Dibaca')
                            ->body('Informasi dokumen telah berhasil dimasukkan ke dalam formulir.')
                            ->success()
                            ->send();
                    }
                } else {
                    \Filament\Notifications\Notification::make()->title('Gagal mengekstrak data')->body($result['error'] ?? 'Terjadi kesalahan')->danger()->send();
                }
            });
    }

    /**
     * Resolve MasterJurusan and MasterProgramStudi IDs from Gemini extraction payload.
     *
     * Handles campus naming variations (e.g. "Kampus Kediri" -> "Kediri"), degree aliases
     * (D-IV/D4 -> Sarjana Terapan, D-III -> D3), and automatically derives jurusan_id from prodis.
     *
     * @return array{jurusan_ids: array<int, int>, prodi_ids: array<int, int>}
     */
    public function resolveJurusanAndProdiIds(array $data): array
    {
        $allJurusans = \App\Models\MasterJurusan::all();
        $allProdis = \App\Models\MasterProgramStudi::all();

        $jurusanById = $allJurusans->keyBy('id');
        $prodiById = $allProdis->keyBy('id');

        $jurusanIds = [];
        $prodiIds = [];

        // 1. Direct prodi_ids from Gemini
        if (!empty($data['prodi_ids']) && is_array($data['prodi_ids'])) {
            foreach ($data['prodi_ids'] as $rawId) {
                $id = (int) $rawId;
                if ($prodi = $prodiById->get($id)) {
                    $prodiIds[] = $prodi->id;
                    if ($prodi->jurusan_id) {
                        $jurusanIds[] = (int) $prodi->jurusan_id;
                    }
                }
            }
        }

        // 2. Fallback string matching on prodis (supports Kampus/PSDKU suffixes & degree normalization)
        if (!empty($data['prodis']) && is_array($data['prodis'])) {
            foreach ($data['prodis'] as $rawProdiName) {
                $matched = $this->matchProgramStudi((string) $rawProdiName, $allProdis);
                if ($matched) {
                    $prodiIds[] = (int) $matched->id;
                    if ($matched->jurusan_id) {
                        $jurusanIds[] = (int) $matched->jurusan_id;
                    }
                }
            }
        }

        // 3. Direct jurusan_ids from Gemini
        if (!empty($data['jurusan_ids']) && is_array($data['jurusan_ids'])) {
            foreach ($data['jurusan_ids'] as $rawId) {
                $id = (int) $rawId;
                if ($jurusanById->has($id)) {
                    $jurusanIds[] = $id;
                }
            }
        }

        // 4. Fallback string matching on jurusans
        if (!empty($data['jurusans']) && is_array($data['jurusans'])) {
            foreach ($data['jurusans'] as $rawJurusanName) {
                $matched = $this->matchJurusan((string) $rawJurusanName, $allJurusans);
                if ($matched) {
                    $jurusanIds[] = (int) $matched->id;
                }
            }
        }

        return [
            'jurusan_ids' => array_values(array_unique(array_map('intval', $jurusanIds))),
            'prodi_ids' => array_values(array_unique(array_map('intval', $prodiIds))),
        ];
    }

    /**
     * Match an extracted study program string against MasterProgramStudi records.
     */
    private function matchProgramStudi(string $rawName, \Illuminate\Support\Collection $allProdis): ?\App\Models\MasterProgramStudi
    {
        $normInput = $this->translateEnglishProdiName($this->normalizeAcademicUnitName($rawName));
        if ($normInput === '') {
            return null;
        }

        $inputCampus = $this->detectBranchCampus($normInput);
        $inputDegree = $this->detectDegreePrefix($normInput);

        $candidates = $allProdis->filter(function ($prodi) use ($inputCampus) {
            $normDb = $this->normalizeAcademicUnitName((string) $prodi->nama_prodi);
            $dbCampus = $this->detectBranchCampus($normDb);

            // Prevent cross-matching main campus with branch campus (e.g. Kediri/Lumajang/Pamekasan)
            return $inputCampus === $dbCampus;
        });

        if ($candidates->isEmpty()) {
            $candidates = $allProdis;
        }

        // Narrow by degree prefix when both input and at least one candidate specify the same degree
        if ($inputDegree !== null) {
            $sameDegree = $candidates->filter(
                fn ($p) => $this->detectDegreePrefix($this->normalizeAcademicUnitName((string) $p->nama_prodi)) === $inputDegree
            );
            if ($sameDegree->isNotEmpty()) {
                $candidates = $sameDegree;
            }
        }

        // Exact normalized match
        foreach ($candidates as $prodi) {
            if ($this->normalizeAcademicUnitName((string) $prodi->nama_prodi) === $normInput) {
                return $prodi;
            }
        }

        // Best containment or fuzzy match
        $bestMatch = null;
        $bestScore = 0.0;

        foreach ($candidates as $prodi) {
            $normDb = $this->normalizeAcademicUnitName((string) $prodi->nama_prodi);
            if ($normDb === '') {
                continue;
            }

            if (str_contains($normDb, $normInput) || str_contains($normInput, $normDb)) {
                $score = 90.0 + (min(strlen($normInput), strlen($normDb)) / max(strlen($normInput), strlen($normDb))) * 10.0;
            } else {
                similar_text($normInput, $normDb, $score);
            }

            if ($score > $bestScore) {
                $bestScore = $score;
                $bestMatch = $prodi;
            }
        }

        return $bestScore >= 78.0 ? $bestMatch : null;
    }

    /**
     * Match an extracted department string against MasterJurusan records.
     */
    private function matchJurusan(string $rawName, \Illuminate\Support\Collection $allJurusans): ?\App\Models\MasterJurusan
    {
        $normInput = $this->normalizeAcademicUnitName($rawName, stripJurusanWord: true);
        if ($normInput === '') {
            return null;
        }

        $bestMatch = null;
        $bestScore = 0.0;

        foreach ($allJurusans as $jurusan) {
            $normDb = $this->normalizeAcademicUnitName((string) $jurusan->nama_jurusan, stripJurusanWord: true);
            if ($normDb === $normInput) {
                return $jurusan;
            }

            if (str_contains($normDb, $normInput) || str_contains($normInput, $normDb)) {
                $score = 92.0;
            } else {
                similar_text($normInput, $normDb, $score);
            }

            if ($score > $bestScore) {
                $bestScore = $score;
                $bestMatch = $jurusan;
            }
        }

        return $bestScore >= 80.0 ? $bestMatch : null;
    }

    /**
     * Normalize Indonesian academic unit / program names for consistent lookup.
     */
    private function normalizeAcademicUnitName(string $name, bool $stripJurusanWord = false): string
    {
        $text = strtolower(trim($name));

        $noisePhrases = [
            'program studi',
            'prodi',
            'kampus utama',
            'kampus cabang',
            'kampus',
            'psdku',
            'pdd',
            'cabang',
            'politeknik negeri malang',
            'polinema',
        ];
        if ($stripJurusanWord) {
            $noisePhrases[] = 'jurusan';
        }

        foreach ($noisePhrases as $phrase) {
            $text = preg_replace('/\b' . preg_quote($phrase, '/') . '\b/u', ' ', $text);
        }

        $replacements = [
            '/\bdiploma\s*(iv|4)\b/u' => 'sarjana terapan',
            '/\bd[\s\-]*(iv|4)\b/u' => 'sarjana terapan',
            '/\bs[\.\s]*tr\.?\b/u' => 'sarjana terapan',
            '/\bdiploma\s*(iii|3)\b/u' => 'd3',
            '/\bd[\s\-]*(iii|3)\b/u' => 'd3',
            '/\bdiploma\s*(ii|2)\b/u' => 'd2',
            '/\bd[\s\-]*(ii|2)\b/u' => 'd2',
            '/\bdiploma\s*(i|1)\b/u' => 'd1',
            '/\bd[\s\-]*(i|1)\b/u' => 'd1',
            '/\bs[\s\-]*(iii|3)\b/u' => 's3',
            '/\bs[\s\-]*(ii|2)\b/u' => 's2',
            '/\bs[\s\-]*(i|1)\b/u' => 's1',
            '/&/u' => ' dan ',
        ];

        foreach ($replacements as $pattern => $replacement) {
            $text = preg_replace($pattern, $replacement, $text);
        }

        $text = preg_replace('/[^a-z0-9\s]/u', ' ', $text);
        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    /**
     * Translate common English Polinema study program names into normalized Indonesian equivalents.
     */
    private function translateEnglishProdiName(string $normalizedName): string
    {
        if ($normalizedName === '') {
            return '';
        }

        // Longest phrases first to avoid partial shadowing (e.g. "management accounting" before "accounting")
        $aliases = [
            '/\benglish for professional business communication\b/u' => 'bahasa inggris untuk komunikasi bisnis dan profesional',
            '/\benglish for business and professional communication\b/u' => 'bahasa inggris untuk komunikasi bisnis dan profesional',
            '/\benglish for business communication\b/u' => 'bahasa inggris untuk komunikasi bisnis dan profesional',
            '/\benglish for tourism industry\b/u' => 'bahasa inggris untuk industri pariwisata',
            '/\bproduction and maintenance mechanical engineering\b/u' => 'teknik mesin produksi dan perawatan',
            '/\bmechanical engineering production and maintenance\b/u' => 'teknik mesin produksi dan perawatan',
            '/\bapplied manufacturing engineering technology\b/u' => 'terapan rekayasa teknologi manufaktur',
            '/\broad and bridge construction engineering technology\b/u' => 'teknologi rekayasa konstruksi jalan dan jembatan',
            '/\bconstruction engineering management\b/u' => 'manajemen rekayasa konstruksi',
            '/\bdigital telecommunication networks? engineering\b/u' => 'teknik jaringan telekomunikasi digital',
            '/\bdigital telecommunication networks?\b/u' => 'teknik jaringan telekomunikasi digital',
            '/\barchives and information records management\b/u' => 'pengelolaan arsip dan rekaman informasi',
            '/\bapplied accounting information systems?\b/u' => 'terapan sistem informasi akuntansi',
            '/\bapplied information technology engineering\b/u' => 'terapan rekayasa teknologi informasi',
            '/\bapplied chemical engineering optimization\b/u' => 'terapan optimasi rekayasa kimia',
            '/\bapplied electrical engineering\b/u' => 'terapan teknik elektro',
            '/\bindustrial chemical engineering\b/u' => 'teknologi kimia industri',
            '/\bchemical industry technology\b/u' => 'teknologi kimia industri',
            '/\bautomotive electronics? engineering\b/u' => 'teknik otomotif elektronik',
            '/\bautomotive engineering technology\b/u' => 'teknologi rekayasa otomotif',
            '/\baircraft maintenance technology\b/u' => 'teknologi pemeliharaan pesawat udara',
            '/\btelecommunication engineering\b/u' => 'teknik telekomunikasi',
            '/\belectrical power systems?\b/u' => 'sistem kelistrikan',
            '/\bbusiness information systems?\b/u' => 'sistem informasi bisnis',
            '/\btourism travel business\b/u' => 'usaha perjalanan wisata',
            '/\binformatics technology\b/u' => 'teknik informatika',
            '/\binformatics engineering\b/u' => 'teknik informatika',
            '/\binformation technology\b/u' => 'teknik informatika',
            '/\binformatics management\b/u' => 'manajemen informatika',
            '/\bmanagement accounting\b/u' => 'akuntansi manajemen',
            '/\bmarketing management\b/u' => 'manajemen pemasaran',
            '/\bbusiness administration\b/u' => 'administrasi bisnis',
            '/\bmechanical engineering\b/u' => 'teknik mesin',
            '/\belectronics? engineering\b/u' => 'teknik elektronika',
            '/\belectrical engineering\b/u' => 'teknik listrik',
            '/\bchemical engineering\b/u' => 'teknik kimia',
            '/\bcivil engineering\b/u' => 'teknik sipil',
            '/\bmining technology\b/u' => 'teknologi pertambangan',
            '/\bfinancial management\b/u' => 'keuangan',
            '/\bfinance\b/u' => 'keuangan',
            '/\baccounting\b/u' => 'akuntansi',
        ];

        $translated = $normalizedName;
        foreach ($aliases as $pattern => $replacement) {
            $translated = (string) preg_replace($pattern, $replacement, $translated);
        }

        // Preserve D3 Informatics Technology -> D3 Teknologi Informasi when campus is Lumajang
        if (str_contains($translated, 'd3') && str_contains($translated, 'lumajang') && str_contains($translated, 'teknik informatika')) {
            $translated = str_replace('teknik informatika', 'teknologi informasi', $translated);
        }

        // Preserve D3 Electrical Engineering vs D4 Sistem Kelistrikan vs S2 Applied Electrical Engineering
        if (str_contains($translated, 's2') && str_contains($translated, 'teknik listrik')) {
            $translated = str_replace('teknik listrik', 'terapan teknik elektro', $translated);
        } elseif (str_contains($translated, 'sarjana terapan') && str_contains($translated, 'teknik listrik')) {
            $translated = str_replace('teknik listrik', 'sistem kelistrikan', $translated);
        }

        return trim((string) preg_replace('/\s+/u', ' ', $translated));
    }

    private function detectBranchCampus(string $normalizedName): ?string
    {
        foreach (['kediri', 'lumajang', 'pamekasan'] as $campus) {
            if (preg_match('/\b' . $campus . '\b/u', $normalizedName)) {
                return $campus;
            }
        }

        return null;
    }

    private function detectDegreePrefix(string $normalizedName): ?string
    {
        foreach (['sarjana terapan', 'd3', 'd2', 'd1', 's3', 's2', 's1'] as $degree) {
            if (preg_match('/\b' . preg_quote($degree, '/') . '\b/u', $normalizedName)) {
                return $degree;
            }
        }

        return null;
    }

    /**
     * Find an existing Mitra using exact/LIKE lookup, city-suffix stripping,
     * bidirectional prefix containment, and fuzzy similarity (>= 85%).
     */
    public function findMatchingMitra(string $rawName, ?string $cityHint = null): ?\App\Models\Mitra
    {
        $rawName = trim($rawName);
        if ($rawName === '') {
            return null;
        }

        $withoutCity = $this->stripTrailingCityFromMitra($rawName, $cityHint);
        $candidates = array_values(array_unique(array_filter([$rawName, $withoutCity])));

        foreach ($candidates as $candidate) {
            $direct = \App\Models\Mitra::query()
                ->where('nama_mitra', 'like', '%' . $candidate . '%')
                ->orderByRaw('LENGTH(nama_mitra) ASC')
                ->first();

            if ($direct) {
                return $direct;
            }
        }

        $normVariants = array_values(array_unique(array_filter(
            array_map(fn (string $name): string => $this->normalizeMitraName($name), $candidates),
            fn (string $norm): bool => strlen($norm) > 3
        )));

        if (empty($normVariants)) {
            return null;
        }

        $allMitras = \App\Models\Mitra::select('id', 'nama_mitra')->get();
        $bestMatch = null;
        $highestScore = 0.0;

        foreach ($allMitras as $m) {
            $cleanDb = $this->normalizeMitraName((string) $m->nama_mitra);
            if (strlen($cleanDb) <= 3) {
                continue;
            }

            preg_match_all('/\d+/', $cleanDb, $dbNums);

            foreach ($normVariants as $cleanInput) {
                preg_match_all('/\d+/', $cleanInput, $inputNums);
                if (!empty($inputNums[0]) || !empty($dbNums[0])) {
                    if ($inputNums[0] !== $dbNums[0]) {
                        continue;
                    }
                }

                if ($cleanInput === $cleanDb) {
                    return \App\Models\Mitra::find($m->id);
                }

                // Bidirectional prefix match (e.g. "bimbinganbelajarhimalaya" vs "bimbinganbelajarhimalayamojokerto")
                $minLen = min(strlen($cleanInput), strlen($cleanDb));
                if ($minLen >= 10 && (str_starts_with($cleanInput, $cleanDb) || str_starts_with($cleanDb, $cleanInput))) {
                    $score = 95.0;
                } else {
                    similar_text($cleanInput, $cleanDb, $score);
                }

                if ($score > $highestScore) {
                    $highestScore = (float) $score;
                    $bestMatch = $m;
                }
            }
        }

        return ($highestScore >= 85.0 && $bestMatch)
            ? \App\Models\Mitra::find($bestMatch->id)
            : null;
    }

    /**
     * Enrich only empty/missing contact and location attributes on an existing Mitra.
     *
     * @return array<int, string> List of field labels that were populated.
     */
    public function fillMissingMitraFields(
        \App\Models\Mitra $mitra,
        array $data,
        ?int $negaraId,
        ?int $provinsiId,
        ?int $kotaId
    ): array {
        $isEmpty = static fn ($val): bool => $val === null || trim((string) $val) === '' || trim((string) $val) === '-';

        $candidates = [
            'alamat' => ['value' => $data['alamat_mitra'] ?? null, 'label' => 'alamat'],
            'email' => ['value' => $data['email_mitra'] ?? null, 'label' => 'email'],
            'telepon' => ['value' => $data['telepon_mitra'] ?? null, 'label' => 'telepon'],
            'negara_id' => ['value' => $negaraId, 'label' => 'negara'],
            'provinsi_id' => ['value' => $provinsiId, 'label' => 'provinsi'],
            'kota_id' => ['value' => $kotaId, 'label' => 'kota'],
            'kategori_id' => ['value' => $data['kategori_id'] ?? null, 'label' => 'kategori'],
        ];

        $updatedLabels = [];
        foreach ($candidates as $column => $spec) {
            if ($isEmpty($mitra->{$column}) && !$isEmpty($spec['value'])) {
                $mitra->{$column} = $spec['value'];
                $updatedLabels[] = $spec['label'];
            }
        }

        if (!empty($updatedLabels)) {
            $mitra->save();
        }

        return $updatedLabels;
    }

    private function stripTrailingCityFromMitra(string $name, ?string $cityHint): string
    {
        $trimmed = trim($name);
        if ($cityHint === null || trim($cityHint) === '') {
            return $trimmed;
        }

        $cityCore = trim((string) preg_replace('/^(kota|kabupaten|kab\.?)\s+/i', '', trim($cityHint)));
        if ($cityCore === '') {
            return $trimmed;
        }

        $stripped = preg_replace('/[\s,\-]+(?:(?:kota|kabupaten|kab\.?|cabang)\s+)?' . preg_quote($cityCore, '/') . '$/iu', '', $trimmed);
        return trim((string) $stripped);
    }

    private function normalizeMitraName(string $name): string
    {
        $stripped = str_ireplace(
            [' & ', ' dan ', 'pt ', 'cv ', 'ud ', 'universitas ', 'institut ', 'politeknik '],
            ' ',
            ' ' . $name . ' '
        );

        return (string) preg_replace('/[^a-z0-9]/', '', strtolower($stripped));
    }
}
