<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ReclassifyMitraCategories extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'mitra:reclassify-categories
        {--apply : Terapkan perubahan ke database (default hanya simulasi/dry-run)}
        {--only-category= : Hanya proses mitra yang saat ini berada di kategori_id tertentu}
        {--show-samples=10 : Jumlah contoh perubahan yang ditampilkan per pasangan perpindahan}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Merapikan pemetaan kategori mitra ke 5 kategori IKU baru berdasarkan nama dan cakupan negara (aman dijalankan dry-run terlebih dahulu)';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $apply = (bool) $this->option('apply');
        $onlyCategory = $this->option('only-category');
        $showSamples = max(0, (int) $this->option('show-samples'));

        $categories = DB::table('master_mitra_iku')
            ->orderBy('id')
            ->pluck('kategori', 'id')
            ->all();

        $requiredIds = [1, 2, 3, 4, 5];
        foreach ($requiredIds as $id) {
            if (! isset($categories[$id])) {
                $this->error("master_mitra_iku belum memiliki ID {$id}. Jalankan php artisan migrate terlebih dahulu.");
                return self::FAILURE;
            }
        }

        $query = DB::table('mitra')
            ->select('id', 'nama_mitra', 'kategori_id', 'negara_id')
            ->orderBy('nama_mitra');

        if ($onlyCategory !== null && $onlyCategory !== '') {
            if (strtolower($onlyCategory) === 'null') {
                $query->whereNull('kategori_id');
            } else {
                $query->where('kategori_id', (int) $onlyCategory);
            }
        }

        $mitras = $query->get();

        $updates = [];
        $transitions = [];
        $samples = [];
        $projectedCounts = [];
        $unchanged = 0;
        $skippedLowConfidence = 0;

        foreach ($mitras as $mitra) {
            $currentId = $mitra->kategori_id !== null ? (int) $mitra->kategori_id : null;
            [$targetId, $reason] = $this->classify((string) $mitra->nama_mitra, $mitra->negara_id !== null ? (int) $mitra->negara_id : null);

            // Jika tidak cukup yakin, pertahankan kategori sebelumnya (tidak menimpa menjadi NULL).
            if ($targetId === null) {
                $skippedLowConfidence++;
                $finalKey = $currentId ?? 'NULL';
                $projectedCounts[$finalKey] = ($projectedCounts[$finalKey] ?? 0) + 1;
                continue;
            }

            $projectedCounts[$targetId] = ($projectedCounts[$targetId] ?? 0) + 1;

            if ($currentId === $targetId) {
                $unchanged++;
                continue;
            }

            $updates[] = [
                'id' => $mitra->id,
                'target_id' => $targetId,
            ];

            $fromLabel = $currentId !== null ? "{$currentId} ({$categories[$currentId]})" : 'NULL (Kosong)';
            $toLabel = "{$targetId} ({$categories[$targetId]})";
            $pairKey = "{$fromLabel} -> {$toLabel}";
            $transitions[$pairKey] = ($transitions[$pairKey] ?? 0) + 1;

            if ($showSamples > 0 && count($samples[$pairKey] ?? []) < $showSamples) {
                $samples[$pairKey][] = "ID {$mitra->id}: {$mitra->nama_mitra} [{$reason}]";
            }
        }

        $this->info('Mode: ' . ($apply ? 'APPLY (mengubah database)' : 'DRY-RUN (simulasi saja, tidak mengubah database)'));
        $this->line('Total mitra diperiksa : ' . $mitras->count());
        $this->line('Akan diperbarui       : ' . count($updates));
        $this->line('Tetap (sudah sesuai)  : ' . $unchanged);
        $this->line('Dipertahankan (review): ' . $skippedLowConfidence);
        $this->newLine();

        $this->info('Proyeksi jumlah per kategori:');
        $summaryRows = [];
        foreach ([1, 2, 3, 4, 5, 'NULL'] as $k) {
            $name = $k === 'NULL' ? 'Kosong (NULL)' : ($categories[$k] ?? (string) $k);
            $summaryRows[] = [$k, $name, $projectedCounts[$k] ?? 0];
        }
        $this->table(['ID', 'Kategori', 'Jumlah Proyeksi'], $summaryRows);

        if (! empty($transitions)) {
            arsort($transitions);
            $this->info('Ringkasan perpindahan kategori:');
            $transitionRows = [];
            foreach ($transitions as $pair => $count) {
                $transitionRows[] = [$pair, $count];
            }
            $this->table(['Perpindahan', 'Jumlah'], $transitionRows);

            if ($showSamples > 0) {
                $this->info('Contoh mitra yang berpindah:');
                foreach ($samples as $pair => $items) {
                    $this->line("• {$pair}");
                    foreach ($items as $item) {
                        $this->line("   - {$item}");
                    }
                }
            }
        } else {
            $this->info('Tidak ada kategori mitra yang perlu diubah.');
        }

        if (! $apply) {
            $this->newLine();
            $this->comment('Untuk menerapkan perubahan ini ke database, jalankan: php artisan mitra:reclassify-categories --apply');
            return self::SUCCESS;
        }

        if (empty($updates)) {
            return self::SUCCESS;
        }

        DB::transaction(function () use ($updates): void {
            $grouped = [];
            foreach ($updates as $row) {
                $grouped[$row['target_id']][] = $row['id'];
            }

            foreach ($grouped as $targetId => $ids) {
                foreach (array_chunk($ids, 500) as $chunk) {
                    DB::table('mitra')
                        ->whereIn('id', $chunk)
                        ->update(['kategori_id' => $targetId]);
                }
            }
        });

        $this->newLine();
        $this->info('Selesai! Sebanyak ' . count($updates) . ' data mitra telah diperbarui.');

        return self::SUCCESS;
    }

    /**
     * Klasifikasi deterministik berbasis nama mitra dan negara_id.
     *
     * @return array{0: int|null, 1: string}
     */
    protected function classify(string $rawName, ?int $negaraId): array
    {
        $name = trim((string) preg_replace('/\s+/', ' ', $rawName));
        if ($name === '') {
            return [null, 'nama kosong'];
        }

        $isForeign = $negaraId !== null && $negaraId >= 1;

        $isCompany = (bool) preg_match('/(^|[\s(])(pt\.?|cv\.?|ud\.?|fa\.?|firma|tbk\.?|corp\.?|corporation|inc\.?|ltd\.?|llc\.?|gmbh|pte\.?\s*ltd|pty\.?\s*ltd|sdn\.?\s*bhd|co\.?,?\s*ltd|p\.?t\.?)([\s).,]|$)/i', $name)
            || (bool) preg_match('/\b(amazon\s+web\s+services|pci\s+limited|cype|covidence|regen\s+power|noble\s+solutions|hobart\s+technology|go\s+study|china\s+civil\s+engineering\s+construction|china\s+national\s+chemical\s+engineering|chengu\s+constroction|mcczo)\b/i', $name);

        $isBumnBumd = (bool) preg_match('/\b(persero|bumn|bumd|perum|perumda|pdam|pln\b|pertamina|pelindo|angkasapura|angkasa\s+pura|kai\b|kereta\s+api\s+indonesia|bank\s+mandiri|bank\s+rakyat\s+indonesia|bri\b|bank\s+negara\s+indonesia|bni\b|bank\s+tabungan\s+negara|btn\b|bank\s+syariah\s+indonesia|bsi\b|bank\s+jatim|semen\s+indonesia|telkom\s+indonesia|pegadaian|pos\s+indonesia|kimia\s+farma|wijaya\s+karya|waskita|adhikarya|adhi\s+karya|pp\s*\(persero\)|hutama\s+karya|brantas\s+abipraya|jasamarga|jasa\s+marga|garuda\s+indonesia|krakatau\s+steel|pupuk\s+indonesia|pal\s+indonesia|inka\b|len\s+industri|pindad|bulog|antam|bukit\s+asam|timah|injourney|taspen|asabri|bpjs)\b/i', $name);

        $isGov = (bool) preg_match('/\b(kementerian|kementrian|kementeian|direktorat(\s+jenderal)?|kemenag|kemendikbud\w*|kemenkes|kemenperin|kemenkumham|kemnaker|kemenkeu|kemenparekraf|kemenlh\w*|kominfo|dinas|pemerintah|pemkot|pemkab|pemprov|sekretariat\s+daerah|setda|dprd|bappeda|bpkp|bpk\b|bnn\b|kpu\b|bawaslu|ojk\b|kpp\b|bank\s+indonesia|pengadilan|kejaksaan|polres|polda|polsek|polri|kodim|kodam|lanud|korem|tni\b|kecamatan|kelurahan|badan\s+(?!usaha|pengurus)|puskesmas|rsud|balai|ll?dikti|kopertis|bptp|brin\b|lipi\b|bmkg|basarnas|bps\b)\b/i', $name)
            || ((bool) preg_match('/\bdesa\b/i', $name) && ! (bool) preg_match('/\b(umkm|kelompok|koperasi|toko|warung|usaha|binaan)\b/i', $name));

        $isStateSchoolOrUniv = (bool) preg_match('/\b(sman|smkn|man|smpn|sdn|sma\s+negeri|smk\s+negeri|ma\s+negeri|smp\s+negeri|sd\s+negeri|mtsn|mts\s+negeri|min\b|mi\s+negeri|slbn|slb\s+negeri|politeknik\s+negeri|poltek\s+negeri|universitas\s+negeri|uin\b|iain\b|stain\b|universitas\s+brawijaya|universitas\s+airlangga|universitas\s+indonesia|universitas\s+gadjah\s+mada|institut\s+teknologi\s+bandung|institut\s+teknologi\s+sepuluh\s+nopember|universitas\s+diponegoro|institut\s+pertanian\s+bogor|universitas\s+padjadjaran|universitas\s+sebelas\s+maret|universitas\s+pendidikan\s+indonesia|universitas\s+terbuka|universitas\s+hasanuddin|universitas\s+sumatera\s+utara|universitas\s+udayana|universitas\s+jember|universitas\s+trunojoyo|universitas\s+islam\s+negeri|upn\s+["\']?veteran)\b/i', $name);

        $isLembagaMasyarakat = (bool) preg_match('/\b(yayasan|dharma\s*wanita|asosiasi|association|ikatan|himpunan|perhimpunan|persatuan|afiliasi|forum|komunitas|organisasi|perkumpulan|paguyuban|federasi|aliansi|koalisi|lsm\b|ngo\b|koperasi|baznas|laz\b|mui\b|nahdlatul\s+ulama|muhammadiyah|gereja|masjid|kelenteng|vihara|karang\s+taruna|pkk\b|pramuka|pmi\b|lsp\b|lembaga\s+sertifikasi|lkp\b|lpk\b|pesantren|pondok|raudhatul|paud|tk\b|sd\b|sd\s+islam|smp|sma\b|smk\b|smai|smas|smks|mts|madrasah|ma\b|slb\b|kelompok\s+(tani|petani|usaha|masyarakat)|dewan|majelis|kadin|apindo|hipmi|phri|pwi\b|idi\b|pgri|pii\b|universitas|institut|sekolah\s+tinggi|stie|stmik|stai|akademi|akbid|akper|politeknik|poltek|college|school|lpjk|bebras|royal\s+english|english\s+course|course|kursus|bimbel|bimbingan\s+belajar|institute|academy|lembaga\s+pengembangan)\b/i', $name);

        $isCommercialPlace = (bool) preg_match('/\b(hotel|resort|resorts|villa|restaurant|restoran|resto|cafe|café|bakery|catering|umkm|bank\b|bpr\b|asuransi|insurance|finance|leasing|studio|printing|percetakan|toko|warung|apotek|klinik|rumah\s+sakit|hospital|bca\b|cimb|danamon|permata|panin|ocbc|maybank|muamalat|sinarmas|karya|solusi|digital|media|teknologi|technology|tech\b|network|networks|group|grup|consulting|consultant|konsultan|konstruksi|construction|kontraktor|contractor|architect|arsitek|trading|logistik|logistics|cargo|ekspedisi|travel|tour|tours|advertising|agency|entertainment|production|manufacturing|manufaktur|industri|industry|industries|energi|energy|mining|tambang|farmasi|pharma|agro|pangan|food|foods|beverage|textile|tekstil|garment|motor|motors|auto|automotive|otomotif|elektrik|elektronik|electronic|electronics|engineering|telecom|telekomunikasi)\b/i', $name);

        // 1. Mitra Luar Negeri
        if ($isForeign) {
            if ($isCompany && ! preg_match('/\b(university|universiti|universite|institute|institut|college|school|polytechnic|politeknik|society|council|foundation|project|department|secretary\s+of\s+state)\b/i', $name)) {
                return [1, 'perusahaan luar negeri'];
            }
            return [3, 'lembaga/kampus luar negeri'];
        }

        // 2. Yayasan / Dharma Wanita / Badan Pengurus organisasi (hindari salah klasifikasi ke pemerintah)
        if (preg_match('/^\s*(yayasan|dharma\s*wanita|badan\s+pengurus)\b/i', $name)) {
            return [2, 'yayasan/organisasi'];
        }

        // 3. Lembaga Pemerintah / BUMN / BUMD / Sekolah & Kampus Negeri (DN)
        if ($isGov || $isBumnBumd || $isStateSchoolOrUniv) {
            if ($isCompany && ! $isBumnBumd) {
                return [1, 'badan usaha swasta'];
            }
            return [4, 'pemerintah/BUMN/negeri'];
        }

        // 4. Perusahaan komersial jelas (PT / CV / UD / dsb.)
        if ($isCompany) {
            return [1, 'badan usaha swasta'];
        }

        // 5. Lembaga Masyarakat (yayasan, asosiasi, sekolah/kampus swasta, komunitas, kursus, LSP, dsb.)
        if ($isLembagaMasyarakat) {
            return [2, 'lembaga masyarakat/pendidikan swasta'];
        }

        // 6. Usaha komersial tanpa prefix PT/CV
        if ($isCommercialPlace) {
            return [1, 'usaha komersial'];
        }

        return [null, 'tidak cukup yakin'];
    }
}
