<?php

namespace App\Services;

use App\Models\Kerjasama;
use App\Models\MasterJurusan;
use App\Models\MasterKegiatan;
use App\Models\MasterKota;
use App\Models\MasterMitraIku;
use App\Models\MasterProgramStudi;
use App\Models\MasterProvinsi;
use App\Models\Mitra;
use App\Models\Negara;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class GeminiPressReleaseService
{
    /**
     * Fetches and sanitizes article text from a public web URL.
     */
    public function fetchArticleFromUrl(string $url): array
    {
        if (!filter_var($url, FILTER_VALIDATE_URL)) {
            return [
                'success' => false,
                'error' => 'Format URL tidak valid. Pastikan diawali dengan http:// atau https://',
            ];
        }

        try {
            $response = Http::withHeaders([
                'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36',
                'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
                'Accept-Language' => 'id-ID,id;q=0.9,en-US;q=0.8,en;q=0.7',
            ])
            ->timeout(20)
            ->get($url);

            if (!$response->successful()) {
                return [
                    'success' => false,
                    'error' => "Gagal mengakses link berita (HTTP status {$response->status()}). Silakan gunakan opsi tempel teks artikel secara manual.",
                ];
            }

            $html = $response->body();

            // Extract page title hint
            $titleHint = '';
            if (preg_match('/<meta\s+property=["\']og:title["\']\s+content=["\'](.*?)["\']/i', $html, $matches)) {
                $titleHint = trim(html_entity_decode($matches[1]));
            } elseif (preg_match('/<title\b[^>]*>(.*?)<\/title>/is', $html, $matches)) {
                $titleHint = trim(html_entity_decode($matches[1]));
            }

            // Remove scripts, styles, and navigational elements
            $cleanedHtml = preg_replace([
                '/<script\b[^>]*>(.*?)<\/script>/is',
                '/<style\b[^>]*>(.*?)<\/style>/is',
                '/<noscript\b[^>]*>(.*?)<\/noscript>/is',
                '/<nav\b[^>]*>(.*?)<\/nav>/is',
                '/<header\b[^>]*>(.*?)<\/header>/is',
                '/<footer\b[^>]*>(.*?)<\/footer>/is',
                '/<svg\b[^>]*>(.*?)<\/svg>/is',
                '/<iframe\b[^>]*>(.*?)<\/iframe>/is',
            ], ' ', $html);

            $cleanText = strip_tags($cleanedHtml);
            $cleanText = html_entity_decode($cleanText, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $cleanText = preg_replace('/\s+/', ' ', $cleanText);
            $cleanText = trim($cleanText);

            if (empty($cleanText) || strlen($cleanText) < 50) {
                return [
                    'success' => false,
                    'error' => 'Konten teks dari tautan terlalu pendek atau tidak dapat dibaca. Silakan tempel teks berita secara manual.',
                ];
            }

            // Keep up to 15,000 characters for optimal AI prompt processing
            $cleanText = mb_substr($cleanText, 0, 15000);

            return [
                'success' => true,
                'text' => $cleanText,
                'title_hint' => $titleHint,
            ];
        } catch (\Illuminate\Http\Client\ConnectionException $e) {
            Log::error("Press Release Scraping Connection Error: {$e->getMessage()}");
            return [
                'success' => false,
                'error' => 'Koneksi ke website berita timeout atau gagal. Silakan gunakan opsi tempel teks artikel berita secara manual.',
            ];
        } catch (\Exception $e) {
            Log::error("Press Release Scraping Exception: {$e->getMessage()}");
            return [
                'success' => false,
                'error' => 'Gagal membaca tautan berita: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Extracts structured information from news article text using Google Gemini 3.6 Flash.
     */
    public function extractFromText(string $articleText, string $titleHint = ''): array
    {
        if (empty($articleText)) {
            return ['success' => false, 'error' => 'Teks artikel berita kosong.'];
        }

        $formatMap = function (array $items): string {
            $parts = [];
            foreach ($items as $id => $label) {
                $clean = trim((string) $label);
                if ($clean !== '') {
                    $parts[] = "{$id}:{$clean}";
                }
            }
            return implode('|', $parts);
        };

        $kategoriMap = $formatMap(MasterMitraIku::pluck('kategori', 'id')->toArray());
        $bidangMap = $formatMap(MasterKegiatan::pluck('bidang_kerjasama', 'id')->toArray());

        $isQwen = QwenOcrClient::shouldUseQwen();

        if ($isQwen) {
            $prompt = "Extract Polinema Indonesian news/press release into JSON (null if absent). Use exact separate keys:\n"
                . "- judul: string or null (concise event/news headline)\n"
                . "- tanggal_awal: YYYY-MM-DD or null (event/publication date)\n"
                . "- tanggal_akhir: YYYY-MM-DD or null (if multi-day/duration stated, else null)\n"
                . "- nama_mitra: string or null (external partner organization collaborating with Polinema, NOT person name; null if purely internal)\n"
                . "- alamat_mitra: string or null\n"
                . "- nama_provinsi: string or null\n"
                . "- nama_kota: string or null (city or kabupaten)\n"
                . "- nama_negara: string or null (default 'Indonesia')\n"
                . "- kategori_id: integer or null from [{$kategoriMap}] (null if no external partner; 1=Industri: PT/CV/UMKM/swasta non-IT, 2=Lembaga Masyarakat: yayasan/asosiasi/komunitas/LSP/kursus/sekolah atau kampus swasta DN, 3=Lembaga Internasional: kampus atau lembaga luar negeri/multilateral, 4=Lembaga Pemerintah: kementerian/dinas/pemda/BUMN/BUMD/RSUD/SMA-SMK-PTN negeri DN, 5=Start-up: perusahaan IT/software/digital/startup)\n"
                . "- bidang_id: integer or null from [{$bidangMap}] (15=training from industry/company partner to Polinema; 16=training from Polinema to partner; 28=competency certification exam; 29=explicitly titled 'Short Course' or brief standalone academic course)\n"
                . "- jenis: 'Dalam Negeri' or 'Luar Negeri' (based on partner location, NOT words like 'Internasional')\n"
                . "- prodis: array of strings (Prodi names only, D-IV/D4->'Sarjana Terapan', D-III->'D3', S-I->'S1')\n"
                . "- jurusans: array of strings (Jurusan names if mentioned, else [])\n";

            if ($titleHint !== '') {
                $prompt .= "Title hint: '{$titleHint}'.\n";
            }

            $cleanArticle = trim((string) preg_replace('/\s+/u', ' ', $articleText));

            return (new QwenOcrClient())->requestJson($prompt . "\nARTICLE:\n" . $cleanArticle);
        }

        if (config('services.qwen.strict', true)) {
            return QwenOcrClient::strictCloudBlockError();
        }

        $apiKey = config('services.gemini.api_key');
        if (empty($apiKey)) {
            Log::error('Gemini API Key is missing.');
            return ['success' => false, 'error' => 'API Key Gemini belum diatur di server (.env).'];
        }

        $prompt = "Extract Polinema Indonesian news/press release into JSON (null if absent). Keys:\n"
            . "- judul: str (concise event/news headline)\n"
            . "- tanggal_awal: YYYY-MM-DD (event/publication date)\n"
            . "- tanggal_akhir: YYYY-MM-DD (if multi-day/duration stated, else null)\n"
            . "- nama_mitra: str (external partner collaborating with Polinema; null if purely internal)\n"
            . "- alamat_mitra,nama_provinsi,nama_kota: str (from text or known location)\n"
            . "- nama_negara: str (default 'Indonesia')\n"
            . "- kategori_id: int from [{$kategoriMap}] (null if no external partner; 1=Industri: PT/CV/UMKM/swasta non-IT, 2=Lembaga Masyarakat: yayasan/asosiasi/komunitas/LSP/kursus/sekolah atau kampus swasta DN, 3=Lembaga Internasional: kampus atau lembaga luar negeri/multilateral, 4=Lembaga Pemerintah: kementerian/dinas/pemda/BUMN/BUMD/RSUD/SMA-SMK-PTN negeri DN, 5=Start-up: perusahaan IT/software/digital/startup)\n"
            . "- bidang_id: int from [{$bidangMap}] (15=training from industry/company partner to Polinema; 16=training from Polinema to partner; 28=competency certification exam; 29=explicitly titled 'Short Course' or brief standalone academic course)\n"
            . "- jenis: 'Dalam Negeri'|'Luar Negeri'\n"
            . "- prodis: str[] (Prodi names only, D-IV/D4->'Sarjana Terapan', D-III->'D3', S-I->'S1')\n"
            . "- jurusans: str[] (Jurusan names if mentioned)\n";

        if ($titleHint !== '') {
            $prompt .= "Title hint: '{$titleHint}'.\n";
        }

        $cleanArticle = trim((string) preg_replace('/\s+/u', ' ', $articleText));

        $payload = [
            'contents' => [
                [
                    'parts' => [
                        [
                            'text' => $prompt . "\nARTICLE:\n" . $cleanArticle,
                        ],
                    ],
                ],
            ],
            'generationConfig' => [
                'temperature' => 0.1,
                'response_mime_type' => 'application/json',
                'thinkingConfig' => [
                    'thinkingLevel' => 'LOW',
                ],
            ],
        ];

        try {
            $response = Http::withHeaders([
                'Content-Type' => 'application/json',
            ])
            ->timeout(60)
            ->post("https://generativelanguage.googleapis.com/v1beta/models/gemini-3.6-flash:generateContent?key={$apiKey}", $payload);

            if ($response->successful()) {
                $data = $response->json();
                $text = $data['candidates'][0]['content']['parts'][0]['text'] ?? '';

                $start = strpos($text, '{');
                $end = strrpos($text, '}');
                if ($start !== false && $end !== false && $end >= $start) {
                    $text = substr($text, $start, $end - $start + 1);
                }

                $extracted = json_decode(trim($text), true);
                if (json_last_error() === JSON_ERROR_NONE) {
                    return ['success' => true, 'data' => $extracted];
                }

                Log::error('Failed to parse Gemini JSON output for Press Release: ' . json_last_error_msg(), ['output' => $text]);
                return ['success' => false, 'error' => 'Gagal memproses JSON dari Google Gemini.'];
            }

            $body = $response->json();
            $errorMsg = 'API Error: ' . ($body['error']['message'] ?? 'Unknown error');
            if ($response->status() == 503) {
                $errorMsg = 'Google Gemini sedang sibuk/overload (503). Silakan coba lagi beberapa saat.';
            }
            Log::error('Gemini API Error (Press Release): ' . $response->body());
            return ['success' => false, 'error' => $errorMsg];
        } catch (\Illuminate\Http\Client\ConnectionException $e) {
            Log::error('Gemini Press Release Timeout: ' . $e->getMessage());
            return ['success' => false, 'error' => 'Koneksi ke Google Gemini Timeout (terlalu lama).'];
        } catch (\Exception $e) {
            Log::error('Gemini Press Release Exception: ' . $e->getMessage());
            return ['success' => false, 'error' => 'Terjadi kesalahan sistem: ' . $e->getMessage()];
        }
    }

    /**
     * Returns a Filament Form Action for Auto-Fill Press Release via AI.
     */
    public static function getAutoFillAction(): Action
    {
        return Action::make('autofill_press_release')
            ->label('Ambil dari Tautan')
            ->icon('heroicon-m-link')
            ->modalHeading('Ambil Data dari Tautan Berita')
            ->modalDescription('Membaca halaman berita untuk mengisi judul, tanggal terbit, mitra, dan unit terkait.')
            ->modalSubmitActionLabel('Ambil Data')
            ->form([
                Forms\Components\Textarea::make('manual_text')
                    ->label('Tempel Teks Berita (Opsional)')
                    ->placeholder('Gunakan kolom ini jika tautan tidak dapat diakses langsung...')
                    ->rows(6)
                    ->helperText('Biarkan kosong jika ingin membaca langsung dari Link Press Release.'),
            ])
            ->action(function ($get, $set, array $data) {
                $manualText = trim($data['manual_text'] ?? '');
                $url = trim($get('link_press_release') ?? '');

                if (empty($manualText) && empty($url)) {
                    Notification::make()
                        ->title('Input Belum Diisi')
                        ->body('Silakan isi kolom Link Press Release terlebih dahulu atau tempel teks artikel berita pada jendela ini.')
                        ->danger()
                        ->send();
                    return;
                }

                $service = new self();
                $articleText = '';
                $titleHint = '';

                if (!empty($manualText)) {
                    $articleText = $manualText;
                    $titleHint = 'Manual Pasted Article';
                } else {
                    Notification::make()
                        ->title('Membaca halaman berita...')
                        ->info()
                        ->send();

                    $scrapeResult = $service->fetchArticleFromUrl($url);
                    if (!$scrapeResult['success']) {
                        Notification::make()
                            ->title('Gagal Membaca Link Berita')
                            ->body($scrapeResult['error'])
                            ->danger()
                            ->persistent()
                            ->send();
                        return;
                    }

                    $articleText = $scrapeResult['text'];
                    $titleHint = $scrapeResult['title_hint'] ?? '';
                }

                Notification::make()
                    ->title('Memproses isi berita...')
                    ->info()
                    ->send();

                $aiResult = $service->extractFromText($articleText, $titleHint);

                if (!$aiResult['success']) {
                    Notification::make()
                        ->title('Ekstraksi Gagal')
                        ->body($aiResult['error'])
                        ->danger()
                        ->persistent()
                        ->send();
                    return;
                }

                $extracted = $aiResult['data'];

                // 1. Judul & Tanggal
                if (!empty($extracted['judul'])) {
                    $set('judul', $extracted['judul']);
                }
                if (!empty($extracted['tanggal_awal'])) {
                    $set('tanggal_awal', $extracted['tanggal_awal']);
                }
                if (!empty($extracted['bidang_id'])) {
                    $set('bidang_id', $extracted['bidang_id']);
                }
                if (!empty($extracted['jenis'])) {
                    $set('jenis', $extracted['jenis']);
                }

                // 2. Resolusi Lokasi (Negara, Provinsi, Kota)
                $extractedNegaraId = null;
                $extractedProvinsiId = null;
                $extractedKotaId = null;

                if (!empty($extracted['nama_negara'])) {
                    $searchNegara = $extracted['nama_negara'];
                    $aliases = [
                        'china' => 'cina',
                        'prc' => 'cina',
                        'usa' => 'amerika serikat',
                        'united states' => 'amerika serikat',
                        'uk' => 'inggris',
                        'united kingdom' => 'inggris',
                    ];
                    $lower = strtolower(trim($searchNegara));
                    if (isset($aliases[$lower])) {
                        $searchNegara = $aliases[$lower];
                    }

                    $negara = Negara::query()
                        ->where('nama_negara', 'like', '%' . $searchNegara . '%')
                        ->orWhere('nama_negara', 'like', '%' . $extracted['nama_negara'] . '%')
                        ->first();

                    if ($negara) {
                        $extractedNegaraId = $negara->id;
                    }
                }

                if (!empty($extracted['nama_provinsi'])) {
                    $provinsi = MasterProvinsi::query()
                        ->where('nama_provinsi', 'like', '%' . $extracted['nama_provinsi'] . '%')
                        ->first();
                    if ($provinsi) {
                        $extractedProvinsiId = $provinsi->id;
                        $set('provinsi_id', $provinsi->id);

                        if (!empty($extracted['nama_kota'])) {
                            $kota = MasterKota::query()
                                ->where('provinsi_id', $provinsi->id)
                                ->where('nama_kota', 'like', '%' . $extracted['nama_kota'] . '%')
                                ->first();
                            if ($kota) {
                                $extractedKotaId = $kota->id;
                                $set('kota_id', $kota->id);
                            }
                        }
                    }
                } elseif (!empty($extracted['nama_kota'])) {
                    $kota = MasterKota::query()
                        ->where('nama_kota', 'like', '%' . $extracted['nama_kota'] . '%')
                        ->first();
                    if ($kota) {
                        $extractedKotaId = $kota->id;
                        $set('kota_id', $kota->id);
                        if ($kota->provinsi_id) {
                            $extractedProvinsiId = $kota->provinsi_id;
                            $set('provinsi_id', $kota->provinsi_id);
                        }
                    }
                }

                // 3. Mitra Matching (Direct -> Fuzzy -> Auto-Create)
                if (!empty($extracted['nama_mitra'])) {
                    $mitraName = trim($extracted['nama_mitra']);
                    $mitra = Mitra::query()->where('nama_mitra', 'like', '%' . $mitraName . '%')->first();

                    if (!$mitra) {
                        $allMitras = Mitra::select('id', 'nama_mitra')->get();
                        $bestMatch = null;
                        $highestSimilarity = 0;

                        $cleanInput = preg_replace('/[^a-z0-9]/', '', strtolower(str_ireplace([' & ', ' dan ', 'pt ', 'cv ', 'universitas ', 'institut ', 'politeknik '], '', $mitraName)));

                        if (strlen($cleanInput) > 3) {
                            foreach ($allMitras as $m) {
                                $cleanDb = preg_replace('/[^a-z0-9]/', '', strtolower(str_ireplace([' & ', ' dan ', 'pt ', 'cv ', 'universitas ', 'institut ', 'politeknik '], '', $m->nama_mitra)));

                                if (strlen($cleanDb) > 3) {
                                    preg_match_all('/\d+/', $cleanInput, $inputNums);
                                    preg_match_all('/\d+/', $cleanDb, $dbNums);

                                    if (!empty($inputNums[0]) || !empty($dbNums[0])) {
                                        if ($inputNums[0] !== $dbNums[0]) {
                                            continue;
                                        }
                                    }

                                    similar_text($cleanInput, $cleanDb, $percent);
                                    if ($percent > $highestSimilarity) {
                                        $highestSimilarity = $percent;
                                        $bestMatch = $m;
                                    }
                                }
                            }

                            if ($highestSimilarity >= 85 && $bestMatch) {
                                $mitra = Mitra::find($bestMatch->id);
                            }
                        }
                    }

                    // Auto-create new Mitra if external partner name detected
                    if (!$mitra && strlen($mitraName) > 2) {
                        $mitra = Mitra::create([
                            'nama_mitra' => $mitraName,
                            'alamat' => $extracted['alamat_mitra'] ?? null,
                            'negara_id' => $extractedNegaraId,
                            'provinsi_id' => $extractedProvinsiId,
                            'kota_id' => $extractedKotaId,
                            'kategori_id' => $extracted['kategori_id'] ?? null,
                        ]);
                    }

                    if ($mitra) {
                        $set('mitra_id', $mitra->id);

                        // Auto-select latest parent agreement (MoU/PKS/IA)
                        $parentDoc = Kerjasama::query()
                            ->where('mitra_id', $mitra->id)
                            ->whereIn('jenis_dokumen_id', [1, 3, 4])
                            ->latest()
                            ->first();

                        if ($parentDoc) {
                            $set('parent_id', $parentDoc->id);
                        }
                    }
                }

                // 4. Resolusi Jurusan & Program Studi
                $jurusanIds = [];
                if (!empty($extracted['jurusans']) && is_array($extracted['jurusans'])) {
                    foreach ($extracted['jurusans'] as $jurusanName) {
                        $j = MasterJurusan::query()
                            ->where('nama_jurusan', 'like', '%' . trim($jurusanName) . '%')
                            ->first();
                        if ($j && !in_array($j->id, $jurusanIds)) {
                            $jurusanIds[] = $j->id;
                        }
                    }
                }

                if (!empty($extracted['prodis']) && is_array($extracted['prodis'])) {
                    $prodiIds = [];
                    foreach ($extracted['prodis'] as $prodiName) {
                        $searchName = trim(str_ireplace(['Program Studi', 'Prodi'], '', $prodiName));
                        $searchName = str_replace(
                            ['D-IV', 'D4', 'D-III', 'D-II', 'D-I', 'S-I', 'S-II', 'S-III'],
                            ['Sarjana Terapan', 'Sarjana Terapan', 'D3', 'D2', 'D1', 'S1', 'S2', 'S3'],
                            $searchName
                        );

                        $p = MasterProgramStudi::query()
                            ->where('nama_prodi', 'like', '%' . $searchName . '%')
                            ->first();
                        if ($p) {
                            $prodiIds[] = $p->id;
                            if ($p->jurusan_id && !in_array($p->jurusan_id, $jurusanIds)) {
                                $jurusanIds[] = $p->jurusan_id;
                            }
                        }
                    }
                    if (!empty($prodiIds)) {
                        $set('prodis', $prodiIds);
                    }
                }

                if (!empty($jurusanIds)) {
                    $set('jurusans', $jurusanIds);
                }

                Notification::make()
                    ->title('Auto-Fill Berita Berhasil!')
                    ->body('Data artikel berita berhasil diekstrak dan formulir telah terisi otomatis.')
                    ->success()
                    ->send();
            });
    }
}

