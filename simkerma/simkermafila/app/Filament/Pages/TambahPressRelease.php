<?php

namespace App\Filament\Pages;

use App\Filament\Resources\IaResource;
use App\Filament\Resources\Traits\HasKerjasamaLocationFormSchema;
use App\Filament\Resources\Traits\HasMitraFormSchema;
use App\Models\Kerjasama;
use App\Models\MasterJurusan;
use App\Models\MasterProgramStudi;
use App\Models\Mitra;
use App\Services\GeminiPressReleaseService;
use Carbon\Carbon;
use Filament\Forms;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Facades\FilamentView;
use Illuminate\Support\Facades\Auth;

class TambahPressRelease extends Page implements HasForms
{
    use InteractsWithForms;
    use HasMitraFormSchema;
    use HasKerjasamaLocationFormSchema;

    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-newspaper';

    protected static \UnitEnum|string|null $navigationGroup = 'Data Kerjasama';

    protected static ?string $navigationLabel = 'Tambah Press Release';

    protected static ?string $title = 'Tambah Press Release';

    protected static ?string $slug = 'tambah-press-release';

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.pages.tambah-press-release';

    public ?array $data = [];

    public bool $isCreating = false;

    public static function canAccess(): bool
    {
        $user = Auth::user();

        if ($user?->isMahasiswa()) {
            return false;
        }

        return true;
    }

    public function getSubheading(): ?string
    {
        return 'Input tautan berita kerja sama tanpa unggah PDF.';
    }

    public function mount(): void
    {
        $user = Auth::user();
        $isDosenOrKoor = (bool) ($user?->isDosen() || $user?->isKoorMagang());

        $this->form->fill($this->getDefaultFormState($isDosenOrKoor ? $user : null));
    }

    protected function getDefaultFormState(?\App\Models\User $user = null): array
    {
        return [
            'jenis' => 'Dalam Negeri',
            'is_mitra_anonim' => false,
            'jurusans' => ($user && ($jurusanId = $user->getJurusanId())) ? [$jurusanId] : [],
            'prodis' => $user ? $user->getProdiIds() : [],
        ];
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->model(Kerjasama::class)
            ->schema([
                Section::make('Data Berita')
                    ->schema([
                        Forms\Components\TextInput::make('link_press_release')
                            ->label('Link Press Release')
                            ->placeholder('https://polinema.ac.id/berita/...')
                            ->url()
                            ->required()
                            ->maxLength(500)
                            ->hintAction(GeminiPressReleaseService::getAutoFillAction())
                            ->validationMessages([
                                'required' => 'Link Press Release wajib diisi.',
                                'url' => 'Format tautan tidak valid (harus diawali http:// atau https://).',
                            ])
                            ->helperText('Tempel URL berita, lalu klik Ambil dari Tautan jika ingin mengisi otomatis.')
                            ->columnSpanFull(),

                        Forms\Components\TextInput::make('judul')
                            ->label('Judul Berita / Press Release')
                            ->maxLength(255)
                            ->required()
                            ->columnSpanFull(),

                        Forms\Components\DatePicker::make('tanggal_awal')
                            ->label('Tanggal Terbit Berita')
                            ->required(),

                        Forms\Components\TextInput::make('nomor_dokumen_polinema')
                            ->label('Nomor Surat Tugas / Referensi (Opsional)')
                            ->maxLength(100),

                        Forms\Components\Hidden::make('bidang_id'),
                    ])
                    ->columns(2),

                Section::make('Mitra & Rujukan')
                    ->schema([
                        Forms\Components\Select::make('mitra_id')
                            ->label('Nama Mitra (Opsional)')
                            ->relationship('mitra', 'nama_mitra')
                            ->searchable()
                            ->preload()
                            ->live()
                            ->createOptionForm(static::getMitraCreateFormSchema())
                            ->createOptionUsing(function (array $data) {
                                return Mitra::query()->create($data)->getKey();
                            })
                            ->afterStateUpdated(fn ($set) => $set('parent_id', null)),

                        Forms\Components\Select::make('parent_id')
                            ->label('Dokumen Rujukan (Opsional)')
                            ->options(function (Get $get) {
                                $mitraId = $get('mitra_id');
                                if (! $mitraId) {
                                    return [];
                                }

                                return Kerjasama::query()
                                    ->where('mitra_id', $mitraId)
                                    ->whereIn('jenis_dokumen_id', [1, 2, 3, 4, 5, 6])
                                    ->with('jenisDokumen')
                                    ->get()
                                    ->mapWithKeys(function ($item) {
                                        $tipe = $item->jenisDokumen?->nama ?? 'Dokumen';
                                        return [$item->id => "{$tipe} - {$item->judul}"];
                                    })
                                    ->all();
                            })
                            ->searchable()
                            ->preload()
                            ->helperText('Pilih mitra terlebih dahulu untuk memilih dokumen MoU/PKS/IA terkait.'),

                        Forms\Components\Toggle::make('is_mitra_anonim')
                            ->label('Sembunyikan Nama Mitra untuk Publik (Anonymize)')
                            ->visible(fn (Get $get): bool => ! empty($get('mitra_id')))
                            ->columnSpanFull(),

                        Forms\Components\Select::make('jenis')
                            ->label('Cakupan (DN/LN)')
                            ->options([
                                'Dalam Negeri' => 'Dalam Negeri',
                                'Luar Negeri' => 'Luar Negeri',
                            ])
                            ->default('Dalam Negeri')
                            ->required(),

                        ...static::getKerjasamaLocationFormSchema(),
                    ])
                    ->columns(2),

                Section::make('Jurusan & Program Studi')
                    ->schema([
                        Forms\Components\Select::make('jurusans')
                            ->label('Jurusan')
                            ->relationship('jurusans', 'nama_jurusan')
                            ->options(fn () => MasterJurusan::query()->orderBy('nama_jurusan')->pluck('nama_jurusan', 'id')->all())
                            ->multiple()
                            ->preload()
                            ->searchable()
                            ->live()
                            ->afterStateUpdated(fn (callable $set) => $set('prodis', [])),

                        Forms\Components\Select::make('prodis')
                            ->label('Program Studi')
                            ->relationship('prodis', 'nama_prodi', function ($query, callable $get) {
                                $jurusans = $get('jurusans');
                                if (! empty($jurusans)) {
                                    $query->whereIn('jurusan_id', $jurusans);
                                }
                            })
                            ->options(function (callable $get) {
                                $jurusans = $get('jurusans');
                                if (! empty($jurusans)) {
                                    return MasterProgramStudi::query()
                                        ->whereIn('jurusan_id', $jurusans)
                                        ->orderBy('nama_prodi')
                                        ->pluck('nama_prodi', 'id')
                                        ->all();
                                }

                                return MasterProgramStudi::query()
                                    ->orderBy('nama_prodi')
                                    ->pluck('nama_prodi', 'id')
                                    ->all();
                            })
                            ->multiple()
                            ->preload()
                            ->searchable(),
                    ])
                    ->columns(2),
            ])
            ->statePath('data');
    }

    public function create(): void
    {
        $this->savePressRelease(another: false);
    }

    public function createAnother(): void
    {
        $this->savePressRelease(another: true);
    }

    protected function savePressRelease(bool $another = false): void
    {
        if ($this->isCreating) {
            return;
        }

        $this->isCreating = true;

        try {
            $data = $this->form->getState();
            $user = Auth::user();

            $url = trim((string) ($data['link_press_release'] ?? ''));
            if ($url !== '' && ! str_starts_with($url, 'http://') && ! str_starts_with($url, 'https://')) {
                $url = 'https://' . $url;
            }

            $nomor = trim((string) ($data['nomor_dokumen_polinema'] ?? ''));
            $tahun = null;
            if (! empty($data['tanggal_awal'])) {
                try {
                    $tahun = Carbon::parse($data['tanggal_awal'])->year;
                } catch (\Throwable $e) {
                    $tahun = null;
                }
            }

            $record = Kerjasama::create([
                'jenis_dokumen_id' => 9,
                'link_dokumen' => $url !== '' ? $url : null,
                'judul' => $data['judul'],
                'mitra_id' => $data['mitra_id'] ?? null,
                'parent_id' => $data['parent_id'] ?? null,
                'is_mitra_anonim' => ! empty($data['mitra_id']) ? (bool) ($data['is_mitra_anonim'] ?? false) : false,
                'jenis' => $data['jenis'] ?? 'Dalam Negeri',
                'provinsi_id' => $data['provinsi_id'] ?? null,
                'kota_id' => $data['kota_id'] ?? null,
                'bidang_id' => $data['bidang_id'] ?: null,
                'nomor_dokumen' => $nomor !== '' ? $nomor : null,
                'tanggal_awal' => $data['tanggal_awal'],
                'tanggal_akhir' => null,
                'tahun' => $tahun,
                'jenis_pengajuan' => 'Baru',
                'status_workflow' => $user?->isDosen() ? 'Proses' : 'Selesai',
                'user_id' => $user?->id,
            ]);

            $this->form->model($record)->saveRelationships();

            if ($user?->isDosen() || $user?->isKoorMagang()) {
                if ($record->prodis()->count() === 0 && ($prodiId = $user->getProdiId())) {
                    $record->prodis()->attach($prodiId);
                }
                if ($record->jurusans()->count() === 0 && ($jurusanId = $user->getJurusanId())) {
                    $record->jurusans()->attach($jurusanId);
                }
            }

            if ($another) {
                $this->isCreating = false;

                Notification::make()
                    ->title('Press Release tersimpan')
                    ->body("'{$record->judul}' berhasil dicatat. Silakan input berita berikutnya.")
                    ->success()
                    ->send();

                $isDosenOrKoor = (bool) ($user?->isDosen() || $user?->isKoorMagang());
                $this->form->model(Kerjasama::class)->fill($this->getDefaultFormState($isDosenOrKoor ? $user : null));
            } else {
                Notification::make()
                    ->title('Press Release tersimpan')
                    ->body("'{$record->judul}' ditambahkan ke Data IA / Laporan Kegiatan.")
                    ->success()
                    ->send();

                $redirectUrl = IaResource::getUrl('index');
                $this->redirect($redirectUrl, navigate: FilamentView::hasSpaMode($redirectUrl));
            }
        } catch (\Throwable $e) {
            $this->isCreating = false;
            $this->dispatch('document-save-failed');
            throw $e;
        }
    }
}
