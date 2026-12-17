<?php

namespace App\Livewire\Landing;

use Livewire\Component;
use App\Models\Kerjasama;
use App\Models\KuisionerKepuasan;
use App\Models\MasterJurusan;
use App\Models\MasterKegiatan;
use App\Models\MasterMitraIku;
use App\Models\MasterProgramStudi;
use App\Models\Mitra;
use App\Models\Negara;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Validate;
use Livewire\WithPagination;

#[Layout('components.layouts.landing')]
class LandingPage extends Component
{
    use WithPagination;

    public string $activeTab = 'caseStudies';
    public string $search = '';

    public string $mitraKategori = '';
    public string $mitraNegara = '';
    public string $mitraStatus = 'AKTIF';
    public string $mitraCakupan = '';
    public array $mitraJurusans = [];
    public array $mitraProdis = [];
    public string $mitraSortBy = 'nama_mitra';
    public string $mitraSortDir = 'asc';

    public ?string $caseStudyYear = '';
    public ?string $caseStudyDateFrom = '';
    public ?string $caseStudyDateTo = '';

    public ?string $pressReleaseYear = '';
    public ?string $pressReleaseDateFrom = '';
    public ?string $pressReleaseDateTo = '';

    /**
     * Toggle visibilitas kontak mitra — dipisah per role.
     * true  = kontak ditampilkan untuk role tersebut
     * false = kontak disembunyikan dari role tersebut
     */
    public bool $showContactForMahasiswa = false;
    public bool $showContactForDosen = false;

    public function mount(): void
    {
        // Inisialisasi state toggle berdasarkan data di DB.
        $this->showContactForMahasiswa = Mitra::query()
            ->where('tampilkan_kontak_mahasiswa', true)
            ->exists();

        $this->showContactForDosen = Mitra::query()
            ->where('tampilkan_kontak_dosen', true)
            ->exists();
    }

    /**
     * Cek apakah user yang login adalah Admin Panel.
     */
    private function isAdminPanelUser(): bool
    {
        return auth()->user()?->isAdmin() ?? false;
    }

    /**
     * Deteksi role user yang login: admin / dosen / mahasiswa / guest / user.
     * Sesuaikan dengan sistem role Anda bila berbeda (Spatie, custom, dll).
     */
    private function currentUserRole(): string
    {
        $user = auth()->user();
        if (! $user) return 'guest';
        if ($user->isAdmin()) return 'admin';

        if (method_exists($user, 'hasRole')) {
            if ($user->hasRole('dosen')) return 'dosen';
            if ($user->hasRole('mahasiswa')) return 'mahasiswa';
        }
        if (method_exists($user, 'isDosen') && $user->isDosen()) return 'dosen';
        if (method_exists($user, 'isMahasiswa') && $user->isMahasiswa()) return 'mahasiswa';

        $role = strtolower((string) ($user->role ?? ''));
        if (in_array($role, ['dosen', 'lecturer'], true)) return 'dosen';
        if (in_array($role, ['mahasiswa', 'student'], true)) return 'mahasiswa';

        return 'user';
    }

    /**
     * Dipanggil otomatis saat $showContactForMahasiswa berubah.
     */
    public function updatedShowContactForMahasiswa($value): void
    {
        abort_unless($this->isAdminPanelUser(), 403);

        Mitra::query()->update([
            'tampilkan_kontak_mahasiswa' => (bool) $value,
        ]);

        session()->flash('success', $value
            ? 'Kontak mitra ditampilkan untuk Mahasiswa.'
            : 'Kontak mitra disembunyikan dari Mahasiswa.');
    }

    /**
     * Dipanggil otomatis saat $showContactForDosen berubah.
     */
    public function updatedShowContactForDosen($value): void
    {
        abort_unless($this->isAdminPanelUser(), 403);

        Mitra::query()->update([
            'tampilkan_kontak_dosen' => (bool) $value,
        ]);

        session()->flash('success', $value
            ? 'Kontak mitra ditampilkan untuk Dosen.'
            : 'Kontak mitra disembunyikan dari Dosen.');
    }

    public function resetCaseStudyFilters(): void
    {
        $this->caseStudyYear = '';
        $this->caseStudyDateFrom = '';
        $this->caseStudyDateTo = '';
    }

    public function resetPressReleaseFilters(): void
    {
        $this->pressReleaseYear = '';
        $this->pressReleaseDateFrom = '';
        $this->pressReleaseDateTo = '';
    }

    public function updatedSearch()
    {
        $this->resetPage();
    }

    public function updated($property): void
    {
        if (in_array($property, [
            'mitraKategori',
            'mitraNegara',
            'mitraStatus',
            'mitraCakupan',
            'mitraJurusans',
            'mitraProdis',
        ], true)) {
            $this->resetPage();
        }

        if ($property === 'mitraJurusans') {
            $this->mitraProdis = [];
        }

        if ($property === 'mitraCakupan' && $this->mitraCakupan === 'dalam_negeri') {
            $this->mitraNegara = '';
        }
    }

    public function resetMitraFilters(): void
    {
        $this->mitraKategori = '';
        $this->mitraNegara = '';
        $this->mitraStatus = 'AKTIF';
        $this->mitraCakupan = '';
        $this->mitraJurusans = [];
        $this->mitraProdis = [];
        $this->resetPage();
    }

    public function sortMitraBy(string $column): void
    {
        if (! in_array($column, ['nama_mitra', 'negara', 'qs_rank'], true)) {
            return;
        }

        if ($this->mitraSortBy === $column) {
            $this->mitraSortDir = $this->mitraSortDir === 'asc' ? 'desc' : 'asc';
        } else {
            $this->mitraSortBy = $column;
            $this->mitraSortDir = 'asc';
        }

        $this->resetPage();
    }

    // ========================= SURVEY =========================
    #[Validate('required')]
    public string $surveyNama = '';

    #[Validate('required')]
    public string $surveyJabatan = '';

    #[Validate('required')]
    public string $surveyInstansi = '';

    #[Validate('required|email')]
    public string $surveyEmail = '';

    #[Validate('required')]
    public string $surveyTelepon = '';

    #[Validate('required|string')]
    public string $surveyNomorDokumen = '';

    public ?int $matchedKerjasamaId = null;
    public ?string $matchedMitraName = null;
    public array $suggestions = [];

    #[Validate('required|integer|min:1|max:5')]
    public ?int $surveyKomunikasi = null;

    #[Validate('required|integer|min:1|max:5')]
    public ?int $surveyProses = null;

    #[Validate('required|integer|min:1|max:5')]
    public ?int $surveyBantuan = null;

    #[Validate('required|integer|min:1|max:5')]
    public ?int $surveySdmProfesionalisme = null;

    #[Validate('required|integer|min:1|max:5')]
    public ?int $surveyHarapan = null;

    #[Validate('required|integer|min:1|max:5')]
    public ?int $surveyManfaat = null;

    #[Validate('required|integer|min:1|max:5')]
    public ?int $surveyKembali = null;

    #[Validate('required|integer|min:1|max:5')]
    public ?int $surveyImplementasi = null;

    #[Validate('required|integer|min:1|max:5')]
    public ?int $surveyLaporan = null;

    #[Validate('required')]
    public string $surveyAlumniAda = '';

    #[Validate('required|integer|min:1|max:5')]
    public ?int $surveyEtika = null;

    #[Validate('required|integer|min:1|max:5')]
    public ?int $surveyKepemimpinan = null;

    #[Validate('required|integer|min:1|max:5')]
    public ?int $surveyEtosKerja = null;

    #[Validate('required|integer|min:1|max:5')]
    public ?int $surveyKomunikasiAlumni = null;

    #[Validate('required|integer|min:1|max:5')]
    public ?int $surveyKerjasamaTim = null;

    #[Validate('required|integer|min:1|max:5')]
    public ?int $surveyKeahlianBidangIlmu = null;

    #[Validate('required|integer|min:1|max:5')]
    public ?int $surveyKeahlianBidangIlmuTerapan = null;

    #[Validate('required|integer|min:1|max:5')]
    public ?int $surveyBahasaAsing = null;

    #[Validate('required|integer|min:1|max:5')]
    public ?int $surveyTeknologiInformasi = null;

    #[Validate('required|integer|min:1|max:5')]
    public ?int $surveyPengembanganDiri = null;

    #[Validate('required|string')]
    public string $surveySaranKerjasama = '';

    #[Validate('required|string')]
    public string $surveySaranAlumni = '';

    #[Validate('required|string')]
    public string $surveyProgramStudiAlumni = '';

    protected $messages = [
        'required' => 'This field is required.',
        'email' => 'Email tidak valid.',
        'integer' => 'Pilih angka 1 sampai 5.',
    ];

    public function submitSurvey()
    {
        $this->validate();

        $kerjasama = $this->findKerjasamaByDocument($this->surveyNomorDokumen);
        if (!$kerjasama) {
            $this->addError('surveyNomorDokumen', 'Document not found.');
            return;
        }

        KuisionerKepuasan::create([
            'nama' => $this->surveyNama,
            'jabatan' => $this->surveyJabatan,
            'instansi' => $this->surveyInstansi,
            'email' => $this->surveyEmail,
            'telepon' => $this->surveyTelepon,
            'nomor_dokumen' => $kerjasama->nomor_dokumen,
            'komunikasi' => $this->surveyKomunikasi,
            'proses' => $this->surveyProses,
            'bantuan' => $this->surveyBantuan,
            'sdm_profesionalisme' => $this->surveySdmProfesionalisme,
            'harapan' => $this->surveyHarapan,
            'manfaat' => $this->surveyManfaat,
            'kembali' => $this->surveyKembali,
            'implementasi' => $this->surveyImplementasi,
            'laporan' => $this->surveyLaporan,
            'alumni_ada' => $this->surveyAlumniAda,
            'etika' => $this->surveyEtika,
            'kepemimpinan' => $this->surveyKepemimpinan,
            'etos_kerja' => $this->surveyEtosKerja,
            'komunikasi_alumni' => $this->surveyKomunikasiAlumni,
            'kerjasama_tim' => $this->surveyKerjasamaTim,
            'keahlian_bidang_ilmu' => $this->surveyKeahlianBidangIlmu,
            'keahlian_bidang_ilmu_terapan' => $this->surveyKeahlianBidangIlmuTerapan,
            'bahasa_asing' => $this->surveyBahasaAsing,
            'teknologi_informasi' => $this->surveyTeknologiInformasi,
            'pengembangan_diri' => $this->surveyPengembanganDiri,
            'saran_kerjasama' => $this->surveySaranKerjasama,
            'saran_alumni' => $this->surveySaranAlumni,
            'program_studi_alumni' => $this->surveyProgramStudiAlumni,
        ]);

        session()->flash('success', 'Kuisioner berhasil dikirim. Terima kasih atas partisipasi Anda!');

        $this->reset([
            'surveyNama', 'surveyJabatan', 'surveyInstansi', 'surveyEmail', 'surveyTelepon', 'surveyNomorDokumen',
            'surveyKomunikasi', 'surveyProses', 'surveyBantuan', 'surveySdmProfesionalisme',
            'surveyHarapan', 'surveyManfaat', 'surveyKembali', 'surveyImplementasi', 'surveyLaporan',
            'surveyAlumniAda', 'surveyEtika', 'surveyKepemimpinan', 'surveyEtosKerja',
            'surveyKomunikasiAlumni', 'surveyKerjasamaTim', 'surveyKeahlianBidangIlmu',
            'surveyKeahlianBidangIlmuTerapan', 'surveyBahasaAsing', 'surveyTeknologiInformasi',
            'surveyPengembanganDiri', 'surveySaranKerjasama', 'surveySaranAlumni', 'surveyProgramStudiAlumni'
        ]);

        $this->matchedKerjasamaId = null;
        $this->matchedMitraName = null;
    }

    public function updatedSurveyNomorDokumen()
    {
        $this->resetErrorBag('surveyNomorDokumen');

        $input = trim($this->surveyNomorDokumen);
        $this->matchedKerjasamaId = null;
        $this->suggestions = [];

        if ($input === '') {
            $this->matchedMitraName = null;
            return;
        }

        $matches = $this->findKerjasamaMatches($input);
        if ($matches->isEmpty()) {
            $this->matchedKerjasamaId = null;
            $this->matchedMitraName = null;
            $this->suggestions = [];
            return;
        }

        $first = $matches->first();
        $this->matchedKerjasamaId = $first->id;
        $this->matchedMitraName = $first->mitra?->nama_mitra;
        if ($first->mitra?->nama_mitra) {
            $this->surveyInstansi = $first->mitra->nama_mitra;
        }

        $this->suggestions = $matches->map(function ($item) {
            return [
                'id' => $item->id,
                'nomor' => $item->nomor_dokumen,
                'mitra' => $item->mitra?->nama_mitra,
            ];
        })->take(6)->toArray();
    }

    private function findKerjasamaByDocument(string $input): ?Kerjasama
    {
        $clean = strtolower(trim(preg_replace('/\s+/', ' ', $input)));

        return Kerjasama::with('mitra')
            ->whereIn('jenis_dokumen_id', [1, 3, 4])
            ->whereRaw('LOWER(REPLACE(REPLACE(REPLACE(nomor_dokumen, "\n", " "), "\r", " "), "  ", " ")) = ?', [$clean])
            ->orWhere(function ($query) use ($clean) {
                $query->whereIn('jenis_dokumen_id', [1, 3, 4])
                    ->whereRaw('LOWER(REPLACE(REPLACE(REPLACE(nomor_dokumen, "\n", " "), "\r", " "), "  ", " ")) like ?', ['%' . $clean . '%']);
            })
            ->first();
    }

    private function findKerjasamaMatches(string $input)
    {
        $clean = strtolower(trim(preg_replace('/\s+/', ' ', $input)));

        return Kerjasama::with('mitra')
            ->whereIn('jenis_dokumen_id', [1, 3, 4])
            ->whereRaw('LOWER(REPLACE(REPLACE(REPLACE(nomor_dokumen, "\n", " "), "\r", " "), "  ", " ")) like ?', [$clean . '%'])
            ->orWhere(function ($query) use ($clean) {
                $query->whereIn('jenis_dokumen_id', [1, 3, 4])
                    ->whereRaw('LOWER(REPLACE(REPLACE(REPLACE(nomor_dokumen, "\n", " "), "\r", " "), "  ", " ")) like ?', ['%' . $clean . '%']);
            })
            ->orderByDesc('tanggal_awal')
            ->limit(6)
            ->get();
    }

    public function selectSuggestion(string $nomor)
    {
        $kerjasama = $this->findKerjasamaByDocument($nomor);
        if (!$kerjasama) return;

        $this->surveyNomorDokumen = $kerjasama->nomor_dokumen;
        $this->matchedKerjasamaId = $kerjasama->id;
        $this->matchedMitraName = $kerjasama->mitra?->nama_mitra;
        if ($kerjasama->mitra?->nama_mitra) {
            $this->surveyInstansi = $kerjasama->mitra->nama_mitra;
        }
        $this->suggestions = [];
    }

    public function render()
    {
        // Dokumentasi Kegiatan: IA (jenis_dokumen_id = 4), status = Selesai, bidang kerjasama Magang
        $magangBidangIds = MasterKegiatan::query()
            ->whereRaw('LOWER(bidang_kerjasama) LIKE ?', ['%magang%'])
            ->pluck('id')
            ->toArray();

        $caseStudyQuery = Kerjasama::query()
            ->where('jenis_dokumen_id', 4)
            ->where('status_workflow', 'Selesai')
            ->when(
                ! empty($magangBidangIds),
                fn ($q) => $q->whereIn('bidang_id', $magangBidangIds),
                fn ($q) => $q->whereRaw('1 = 0')
            )
            ->when($this->caseStudyYear, function ($q) {
                $q->where(function ($sub) {
                    $sub->where('tahun', $this->caseStudyYear)
                        ->orWhereYear('tanggal_awal', $this->caseStudyYear);
                });
            })
            ->when($this->caseStudyDateFrom, function ($q) {
                $q->whereDate('tanggal_awal', '>=', $this->caseStudyDateFrom);
            })
            ->when($this->caseStudyDateTo, function ($q) {
                $q->whereDate('tanggal_awal', '<=', $this->caseStudyDateTo);
            });

        $caseStudyCount = (clone $caseStudyQuery)->count();

        $caseStudies = $caseStudyQuery
            ->with(['mitra', 'mitra.negara'])
            ->latest('tanggal_awal')
            ->get();

        $caseStudyYears = Kerjasama::query()
            ->where('jenis_dokumen_id', 4)
            ->where('status_workflow', 'Selesai')
            ->when(
                ! empty($magangBidangIds),
                fn ($q) => $q->whereIn('bidang_id', $magangBidangIds),
                fn ($q) => $q->whereRaw('1 = 0')
            )
            ->whereNotNull('tanggal_awal')
            ->selectRaw('DISTINCT YEAR(tanggal_awal) as year')
            ->orderByDesc('year')
            ->pluck('year')
            ->toArray();

        // Press Release: jenis_dokumen_id = 9, status = Selesai
        $pressReleaseQuery = Kerjasama::query()
            ->where('jenis_dokumen_id', 9)
            ->where('status_workflow', 'Selesai')
            ->when($this->pressReleaseYear, function ($q) {
                $q->where(function ($sub) {
                    $sub->where('tahun', $this->pressReleaseYear)
                        ->orWhereYear('tanggal_awal', $this->pressReleaseYear);
                });
            })
            ->when($this->pressReleaseDateFrom, function ($q) {
                $q->whereDate('tanggal_awal', '>=', $this->pressReleaseDateFrom);
            })
            ->when($this->pressReleaseDateTo, function ($q) {
                $q->whereDate('tanggal_awal', '<=', $this->pressReleaseDateTo);
            });

        $pressReleaseCount = (clone $pressReleaseQuery)->count();

        $pressReleases = $pressReleaseQuery
            ->with(['mitra', 'mitra.negara'])
            ->latest('tanggal_awal')
            ->get();

        $pressReleaseYears = Kerjasama::query()
            ->where('jenis_dokumen_id', 9)
            ->where('status_workflow', 'Selesai')
            ->whereNotNull('tanggal_awal')
            ->selectRaw('DISTINCT YEAR(tanggal_awal) as year')
            ->orderByDesc('year')
            ->pluck('year')
            ->toArray();

        $programStudiOptions = MasterProgramStudi::orderBy('nama_prodi', 'asc')
            ->pluck('nama_prodi', 'id')
            ->toArray();

        $mitraKategoriOptions = MasterMitraIku::orderBy('kategori')
            ->pluck('kategori', 'id')
            ->toArray();

        $mitraNegaraOptions = Negara::orderBy('nama_negara')
            ->pluck('nama_negara', 'id')
            ->toArray();

        $mitraJurusanOptions = MasterJurusan::orderBy('nama_jurusan')
            ->pluck('nama_jurusan', 'id')
            ->toArray();

        $mitraProdiQuery = MasterProgramStudi::query()->orderBy('nama_prodi');
        if ($this->mitraJurusans !== []) {
            $mitraProdiQuery->whereIn('jurusan_id', $this->mitraJurusans);
        }
        $mitraProdiOptions = $mitraProdiQuery->pluck('nama_prodi', 'id')->toArray();

        $mitras = Mitra::with(['negara', 'kategori'])
            ->when($this->search, function ($query) {
                $query->where('nama_mitra', 'like', '%' . $this->search . '%');
            })
            ->whereHas('kerjasamas', function ($query) {
                $query->where('jenis_dokumen_id', 1)
                    ->when($this->mitraStatus === 'AKTIF', function ($statusQuery) {
                        $statusQuery->where(function ($dates) {
                            $dates->whereNull('tanggal_akhir')
                                ->orWhereDate('tanggal_akhir', '>=', now());
                        });
                    })
                    ->when($this->mitraStatus === 'BERAKHIR', function ($statusQuery) {
                        $statusQuery->whereDate('tanggal_akhir', '<', now());
                    });
            })
            ->when($this->mitraCakupan === 'dalam_negeri', function ($query) {
                $query->where(function ($countryQuery) {
                    $countryQuery->whereNull('negara_id')
                        ->orWhere('negara_id', '<', 1);
                });
            })
            ->when($this->mitraCakupan === 'luar_negeri', fn ($query) => $query->where('negara_id', '>=', 1))
            ->when($this->mitraKategori !== '', fn ($query) => $query->where('kategori_id', $this->mitraKategori))
            ->when($this->mitraNegara !== '' && $this->mitraCakupan !== 'dalam_negeri', fn ($query) => $query->where('negara_id', $this->mitraNegara))
            ->when($this->mitraJurusans !== [] || $this->mitraProdis !== [], function ($query) {
                $jurusans = $this->mitraJurusans;
                $prodis = $this->mitraProdis;

                $query->where(function ($departmentQuery) use ($jurusans, $prodis) {
                    $departmentQuery->whereHas('kerjasamas', function ($kerjasamaQuery) use ($jurusans, $prodis) {
                        $kerjasamaQuery->whereIn('jenis_dokumen_id', [2, 3, 4, 5, 6])
                            ->when($this->mitraStatus === 'AKTIF', function ($statusQuery) {
                                $statusQuery->where(function ($dates) {
                                    $dates->whereNull('tanggal_akhir')
                                        ->orWhereDate('tanggal_akhir', '>=', now());
                                });
                            })
                            ->when($this->mitraStatus === 'BERAKHIR', fn ($statusQuery) => $statusQuery->whereDate('tanggal_akhir', '<', now()))
                            ->where(function ($scopeQuery) use ($jurusans, $prodis) {
                                if ($jurusans !== []) {
                                    $scopeQuery->whereHas('jurusans', fn ($relationQuery) => $relationQuery->whereIn('master_jurusans.id', $jurusans))
                                        ->orWhereHas('prodis', fn ($relationQuery) => $relationQuery->whereIn('master_program_studi.jurusan_id', $jurusans));
                                }

                                if ($prodis !== []) {
                                    if ($jurusans !== []) {
                                        $scopeQuery->orWhereHas('prodis', fn ($relationQuery) => $relationQuery->whereIn('master_program_studi.id', $prodis));
                                    } else {
                                        $scopeQuery->whereHas('prodis', fn ($relationQuery) => $relationQuery->whereIn('master_program_studi.id', $prodis));
                                    }
                                }
                            });
                    })->orWhereHas('kerjasamas', function ($institutionQuery) {
                        $institutionQuery->whereIn('jenis_dokumen_id', [1, 7])
                            ->when($this->mitraStatus === 'AKTIF', function ($statusQuery) {
                                $statusQuery->where(function ($dates) {
                                    $dates->whereNull('tanggal_akhir')
                                        ->orWhereDate('tanggal_akhir', '>=', now());
                                });
                            })
                            ->when($this->mitraStatus === 'BERAKHIR', fn ($statusQuery) => $statusQuery->whereDate('tanggal_akhir', '<', now()));
                    });
                });
            })
            ->when($this->mitraSortBy === 'negara', function ($query) {
                $direction = $this->mitraSortDir === 'desc' ? 'desc' : 'asc';
                $query->orderByRaw("COALESCE((SELECT nama_negara FROM master_negara WHERE master_negara.id = mitra.negara_id), 'Indonesia') {$direction}")
                    ->orderBy('nama_mitra', 'asc');
            })
            ->when($this->mitraSortBy === 'qs_rank', function ($query) {
                $direction = $this->mitraSortDir === 'desc' ? 'desc' : 'asc';
                $query->orderByRaw('CASE WHEN qs_rank IS NULL OR qs_rank <= 0 THEN 1 ELSE 0 END ASC')
                    ->orderBy('qs_rank', $direction)
                    ->orderBy('nama_mitra', 'asc');
            })
            ->when(! in_array($this->mitraSortBy, ['negara', 'qs_rank'], true), function ($query) {
                $direction = $this->mitraSortDir === 'desc' ? 'desc' : 'asc';
                $query->orderBy('nama_mitra', $direction);
            })
            ->paginate(10);

        // ====== Tentukan visibilitas kolom kontak berdasarkan role ======
        $isAdminPanel = $this->isAdminPanelUser();
        $role = $this->currentUserRole();

        $showContactColumns = match ($role) {
            'admin'     => true,                              // admin selalu lihat
            'dosen'     => $this->showContactForDosen,        // dosen sesuai toggle
            'mahasiswa' => $this->showContactForMahasiswa,    // mahasiswa sesuai toggle
            default     => false,                             // guest / user lain: sembunyikan
        };

        return view('livewire.landing.landing-page', [
            'caseStudies' => $caseStudies,
            'caseStudyCount' => $caseStudyCount,
            'caseStudyYears' => $caseStudyYears,
            'pressReleases' => $pressReleases,
            'pressReleaseCount' => $pressReleaseCount,
            'pressReleaseYears' => $pressReleaseYears,
            'programStudiOptions' => $programStudiOptions,
            'mitraKategoriOptions' => $mitraKategoriOptions,
            'mitraNegaraOptions' => $mitraNegaraOptions,
            'mitraJurusanOptions' => $mitraJurusanOptions,
            'mitraProdiOptions' => $mitraProdiOptions,
            'mitras' => $mitras,
            'isAdminPanel' => $isAdminPanel,
            'showContactColumns' => $showContactColumns,
        ]);
    }
}