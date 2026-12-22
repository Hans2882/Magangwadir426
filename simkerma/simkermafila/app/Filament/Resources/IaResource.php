<?php

namespace App\Filament\Resources;

use App\Filament\Resources\IaResource\Pages;
use App\Filament\Resources\Traits\HasMitraFormSchema;
use App\Models\Kerjasama;
use Filament\Forms;
use Filament\Schemas\Schema;
use Filament\Infolists;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Fieldset;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\RepeatableEntry;
use App\Filament\Resources\MouResource;
use App\Filament\Resources\PksSpkResource;
use App\Filament\Resources\PelaporanKegiatanResource;

class IaResource extends Resource
{
    use \App\Filament\Resources\Traits\HasAcademicUnitTableColumns;
    use \App\Filament\Resources\Traits\HasKerjasamaLocationFormSchema;
    use HasMitraFormSchema;
    protected static ?string $model = Kerjasama::class;

    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-document-text';

    protected static \UnitEnum|string|null $navigationGroup = 'Data Kerjasama';

    protected static ?string $navigationLabel = 'Data IA / Laporan Kegiatan';

    protected static ?string $modelLabel = 'Data IA / Laporan Kegiatan';

    protected static ?string $pluralModelLabel = 'Data IA / Laporan Kegiatan';

    protected static ?string $slug = 'data-ia';

    protected static ?int $navigationSort = 4;

    public static function canViewAny(): bool
    {
        $user = \Illuminate\Support\Facades\Auth::user();
        if ($user?->isMahasiswa()) {
            return false;
        }
        if ($user?->isDosen() || $user?->isKoorMagang()) {
            return true;
        }
        return parent::canViewAny();
    }

    public static function canCreate(): bool
    {
        $user = \Illuminate\Support\Facades\Auth::user();
        if ($user?->isMahasiswa()) {
            return false;
        }
        if ($user?->isDosen() || $user?->isKoorMagang()) {
            return true;
        }
        return parent::canCreate();
    }

    public static function canEdit(Model $record): bool
    {
        $user = \Illuminate\Support\Facades\Auth::user();
        if ($user?->isMahasiswa()) {
            return false;
        }
        if ($user?->isDosen() || $user?->isKoorMagang()) {
            return (int) $record->user_id === (int) $user->id;
        }
        return parent::canEdit($record);
    }

    public static function canDelete(Model $record): bool
    {
        $user = \Illuminate\Support\Facades\Auth::user();
        if ($user?->isMahasiswa()) {
            return false;
        }
        if ($user?->isDosen() || $user?->isKoorMagang()) {
            return (int) $record->user_id === (int) $user->id;
        }
        return parent::canDelete($record);
    }

    public static function canDeleteAny(): bool
    {
        $user = \Illuminate\Support\Facades\Auth::user();
        if ($user?->isMahasiswa() || $user?->isDosen() || $user?->isKoorMagang()) {
            return false;
        }
        return parent::canDeleteAny();
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with(['mitra', 'provinsi', 'kota', 'prodis.jurusan', 'jurusans', 'jenisDokumen'])
            ->whereIn('jenis_dokumen_id', [4, 9]); // 4 = IA, 9 = Press Release
    }

    public static function form(Schema $schema): Schema
    {
        $isPressRelease = fn ($get, ?Model $record = null): bool => (int) ($get('jenis_dokumen_id') ?? $record?->jenis_dokumen_id ?? 4) === 9;

        return $schema->schema([
            Section::make('Informasi Utama')
                ->schema([
                    Forms\Components\TextInput::make('link_press_release')
                        ->label('Link Press Release')
                        ->placeholder('https://polinema.ac.id/berita/...')
                        ->url()
                        ->maxLength(500)
                        ->hintAction(\App\Services\GeminiPressReleaseService::getAutoFillAction())
                        ->required(fn ($get, ?Model $record): bool => $isPressRelease($get, $record))
                        ->visible(fn ($get, ?Model $record): bool => $isPressRelease($get, $record))
                        ->dehydrated(fn ($get, ?Model $record): bool => $isPressRelease($get, $record))
                        ->afterStateHydrated(function (Forms\Components\TextInput $component, ?Model $record): void {
                            if ($record && (int) $record->jenis_dokumen_id === 9) {
                                $component->state($record->link_dokumen);
                            }
                        })
                        ->helperText('Tempel URL berita, lalu klik Ambil dari Tautan jika ingin mengisi otomatis.')
                        ->columnSpanFull(),
                    Forms\Components\FileUpload::make('link_dokumen')
                        ->label('Berkas IA')
                        ->required(fn ($get, ?Model $record): bool => ! $isPressRelease($get, $record))
                        ->visible(fn ($get, ?Model $record): bool => ! $isPressRelease($get, $record))
                        ->dehydrated(fn ($get, ?Model $record): bool => ! $isPressRelease($get, $record))
                        ->hintAction(\App\Services\GeminiOcrService::getAutoFillAction('IA'))
                        ->disk('google')
                        ->directory(function (callable $get) {
                            $base = $get('jenis') === 'Luar Negeri' ? 'IA LN' : 'IA';
                            return $base . '/' . date('Y/m/d');
                        })
                        ->visibility('private')
                        ->acceptedFileTypes(['application/pdf'])
                        ->maxSize(25600)
                        ->helperText('Ukuran maksimal berkas: 25 MB (format PDF).')
                        ->getUploadedFileNameForStorageUsing(function (\Livewire\Features\SupportFileUploads\TemporaryUploadedFile $file, callable $get): string {
                            $base = $get('jenis') === 'Luar Negeri' ? 'IA LN' : 'IA';
                            $dir = $base . '/' . date('Y/m/d');
                            try {
                                $existingFiles = \Illuminate\Support\Facades\Storage::disk('google')->files($dir);
                                $count = count($existingFiles) + 1;
                            } catch (\Exception $e) {
                                $count = 1;
                            }
                            $sequence = sprintf('%03d', $count);
                            $type = 'IA';
                            $originalName = str_replace('&', '_', $file->getClientOriginalName());
                            return "{$sequence}_{$type}_{$originalName}";
                        })
                        ->columnSpanFull(),
                    Forms\Components\Hidden::make('ai_detected_category')->dehydrated(),
                    Forms\Components\Hidden::make('ai_detected_reason')->dehydrated(),
                    Forms\Components\TextInput::make('judul')->label('Judul')->maxLength(255)->required()->columnSpanFull(),
                    Forms\Components\Select::make('parent_id')
                        ->label(fn ($get, ?Model $record): string => $isPressRelease($get, $record) ? 'Dokumen Rujukan (Opsional)' : 'Referensi MoU')
                        ->options(function (\Filament\Schemas\Components\Utilities\Get $get, ?Model $record) use ($isPressRelease) {
                            $mitraId = $get('mitra_id');
                            if (! $mitraId) return [];
                            if ($isPressRelease($get, $record)) {
                                return \App\Models\Kerjasama::query()
                                    ->where('mitra_id', '=', $mitraId, 'and')
                                    ->whereIn('jenis_dokumen_id', [1, 2, 3, 4, 5, 6])
                                    ->with('jenisDokumen')
                                    ->whereNotNull('judul')
                                    ->where('judul', '!=', '')
                                    ->get()
                                    ->mapWithKeys(function ($item) {
                                        $tipe = $item->jenisDokumen?->nama ?? 'Dokumen';
                                        return [$item->id => "{$tipe} - {$item->judul}"];
                                    })
                                    ->all();
                            }
                            return \App\Models\Kerjasama::query()
                                ->where('mitra_id', '=', $mitraId, 'and')
                                ->where('jenis_dokumen_id', '=', 1, 'and') // MoU
                                ->whereNotNull('judul')
                                ->where('judul', '!=', '')
                                ->pluck('judul', 'id')
                                ->map(fn ($judul): string => (string) $judul)
                                ->all();
                        })
                        ->searchable()
                        ->preload(),
                    Forms\Components\Select::make('pks_id')
                        ->label('Referensi PKS')
                        ->visible(fn ($get, ?Model $record): bool => ! $isPressRelease($get, $record))
                        ->options(function (\Filament\Schemas\Components\Utilities\Get $get) {
                            $mitraId = $get('mitra_id');
                            if (! $mitraId) return [];
                            return \App\Models\Kerjasama::query()
                                ->where('mitra_id', '=', $mitraId, 'and')
                                ->where('jenis_dokumen_id', '=', 3, 'and') // PKS
                                ->whereNotNull('judul')
                                ->where('judul', '!=', '')
                                ->pluck('judul', 'id')
                                ->map(fn ($judul): string => (string) $judul)
                                ->all();
                        })
                        ->searchable()
                        ->preload(),
                ])
                ->columns(2),

            Section::make('Detail Kemitraan')
                ->schema([
                    Forms\Components\Select::make('mitra_id')
                        ->label(fn ($get, ?Model $record): string => $isPressRelease($get, $record) ? 'Nama Mitra (Opsional)' : 'Nama Mitra')
                        ->relationship('mitra', 'nama_mitra')
                        ->searchable()
                        ->preload()
                        ->live()
                        ->createOptionForm(static::getMitraCreateFormSchema())
                        ->createOptionUsing(function (array $data) {
                            return \App\Models\Mitra::query()->create($data)->getKey();
                        })
                        ->required(fn ($get, ?Model $record): bool => ! $isPressRelease($get, $record)),
                    Forms\Components\Toggle::make('is_mitra_anonim')
                        ->label('Sembunyikan Nama Mitra untuk Publik (Anonymize)')
                        ->visible(fn ($get, ?Model $record): bool => $isPressRelease($get, $record) && ! empty($get('mitra_id')))
                        ->columnSpanFull(),
                    Forms\Components\Select::make('jenis')
                        ->label('Cakupan (DN/LN)')
                        ->options([
                            'Dalam Negeri' => 'Dalam Negeri',
                            'Luar Negeri' => 'Luar Negeri',
                        ])
                        ->required()
                        ->default('Dalam Negeri'),
                    ...static::getKerjasamaLocationFormSchema(),
                    Forms\Components\Select::make('bidang_id')
                        ->label('Bidang Kerjasama')
                        ->relationship('bidang', 'bidang_kerjasama')
                        ->searchable()
                        ->preload()
                        ->live()
                        ->required(fn ($get, ?Model $record): bool => ! $isPressRelease($get, $record)),
                    Forms\Components\Toggle::make('tampilkan_di_landing_page')
                        ->label('Tampilkan untuk umum')
                        ->default(true)
                        ->helperText('Jika dimatikan, IA Magang ini tidak ditampilkan kepada publik.')
                        ->visible(fn ($get, ?Model $record): bool => ! $isPressRelease($get, $record) && \App\Models\MasterKegiatan::isMagangId($get('bidang_id')))
                        ->dehydrated()
                        ->columnSpanFull(),
                ])
                ->columns(2),

            Section::make('Administrasi Dokumen')
                ->schema([
                    Forms\Components\TextInput::make('nomor_dokumen_polinema')
                        ->label(fn ($get, ?Model $record): string => $isPressRelease($get, $record) ? 'Nomor Surat Tugas / Referensi (Opsional)' : 'Nomor IA Polinema')
                        ->required(fn ($get, ?Model $record): bool => ! $isPressRelease($get, $record))
                        ->maxLength(100)
                        ->dehydrated(false)
                        ->afterStateHydrated(function (Forms\Components\TextInput $component, ?Model $record) {
                            if ($record && $record->nomor_dokumen) {
                                if ((int) $record->jenis_dokumen_id === 9) {
                                    $component->state(trim($record->nomor_dokumen));
                                    return;
                                }
                                $parts = explode("\n", str_replace("\r", "", $record->nomor_dokumen));
                                if (count($parts) === 1 && strpos($record->nomor_dokumen, ' ') !== false) {
                                    $parts = explode(' ', $record->nomor_dokumen, 2);
                                }
                                $component->state(trim($parts[0] ?? ''));
                            }
                        })
                        ->rule(function (?Model $record, $get) use ($isPressRelease) {
                            return function ($attribute, $value, $fail) use ($record, $get, $isPressRelease) {
                                if ($isPressRelease($get, $record) || blank($value)) {
                                    return;
                                }
                                $query = \App\Models\Kerjasama::query()
                                    ->where(function ($q) use ($value) {
                                        $q->where('nomor_dokumen', $value)
                                            ->orWhere('nomor_dokumen', 'like', $value . "\n%")
                                            ->orWhere('nomor_dokumen', 'like', $value . " %");
                                    })
                                    ->when($record, fn ($q) => $q->where('id', '!=', $record->id));

                                if ($query->exists()) {
                                    $fail('Nomor IA Polinema sudah digunakan.');
                                }
                            };
                        }),
                    Forms\Components\TextInput::make('nomor_dokumen_mitra')
                        ->label('Nomor IA Mitra')
                        ->visible(fn ($get, ?Model $record): bool => ! $isPressRelease($get, $record))
                        ->maxLength(100)
                        ->dehydrated(false)
                        ->afterStateHydrated(function (Forms\Components\TextInput $component, ?Model $record) {
                            if ($record && $record->nomor_dokumen && (int) $record->jenis_dokumen_id !== 9) {
                                $parts = explode("\n", str_replace("\r", "", $record->nomor_dokumen));
                                if (count($parts) === 1 && strpos($record->nomor_dokumen, ' ') !== false) {
                                    $parts = explode(' ', $record->nomor_dokumen, 2);
                                }
                                $component->state(trim($parts[1] ?? ''));
                            }
                        }),
                    Forms\Components\Hidden::make('nomor_dokumen')
                        ->dehydrateStateUsing(function (\Filament\Schemas\Components\Utilities\Get $get, ?Model $record) use ($isPressRelease) {
                            $pol = trim($get('nomor_dokumen_polinema') ?? '');
                            if ($isPressRelease($get, $record)) {
                                return $pol !== '' ? $pol : null;
                            }
                            $mit = trim($get('nomor_dokumen_mitra') ?? '');
                            if (empty($pol) && empty($mit)) {
                                return null;
                            }
                            if (empty($pol)) {
                                return $mit;
                            }
                            if (empty($mit)) {
                                return $pol;
                            }
                            return $pol . "\n" . $mit;
                        }),
                    Forms\Components\DatePicker::make('tanggal_awal')
                        ->label(fn ($get, ?Model $record): string => $isPressRelease($get, $record) ? 'Tanggal Terbit Berita' : 'Tanggal Berlaku')
                        ->required()
                        ->live()
                        ->afterStateUpdated(function ($state, callable $set, callable $get, ?Model $record) use ($isPressRelease) {
                            if (! $isPressRelease($get, $record) && !empty($state) && empty($get('tanggal_akhir'))) {
                                try {
                                    $raw = trim((string) $state);
                                    if (preg_match('/^(\d{1,2})[\/\-\.](\d{1,2})[\/\-\.](\d{4})$/', $raw, $m)) {
                                        $c = \Carbon\Carbon::createFromDate((int)$m[3], (int)$m[2], (int)$m[1]);
                                    } elseif (preg_match('/^(\d{4})[\/\-\.](\d{1,2})[\/\-\.](\d{1,2})$/', $raw, $m)) {
                                        $c = \Carbon\Carbon::createFromDate((int)$m[1], (int)$m[2], (int)$m[3]);
                                    } else {
                                        $c = \Carbon\Carbon::parse($raw);
                                    }
                                    $set('tanggal_akhir', $c->addYear()->format('Y-m-d'));
                                } catch (\Throwable $e) {}
                            }
                        }),
                    Forms\Components\DatePicker::make('tanggal_akhir')
                        ->label('Tanggal Akhir')
                        ->visible(fn ($get, ?Model $record): bool => ! $isPressRelease($get, $record))
                        ->required(fn ($get, ?Model $record): bool => ! $isPressRelease($get, $record))
                        ->helperText('Diutamakan sesuai yang tertera di dokumen. Jika tidak disebutkan di dokumen IA, otomatis berlaku 1 tahun.'),
                ])
                ->columns(2),

            Section::make('Klasifikasi & Tambahan')
                ->schema([
                    Forms\Components\Select::make('jurusans')
                        ->label('Jurusan')
                        ->relationship('jurusans', 'nama_jurusan')
                        ->default(function () {
                            $user = \Illuminate\Support\Facades\Auth::user();
                            if ($user?->isDosen() && $jurusanId = $user->getJurusanId()) {
                                return [$jurusanId];
                            }
                            return [];
                        })
                        ->multiple()
                        ->preload()
                        ->searchable()
                        ->live()
                        ->afterStateUpdated(fn (callable $set) => $set('prodis', [])),
                    Forms\Components\Select::make('prodis')
                        ->label('Program Studi')
                        ->relationship('prodis', 'nama_prodi', function ($query, callable $get) {
                            $jurusans = $get('jurusans');
                            if (!empty($jurusans)) {
                                $query->whereIn('jurusan_id', $jurusans);
                            }
                        })
                        ->default(function () {
                            $user = \Illuminate\Support\Facades\Auth::user();
                            if ($user?->isDosen()) {
                                return $user->getProdiIds();
                            }
                            return [];
                        })
                        ->multiple()
                        ->preload()
                        ->searchable(),
                    Forms\Components\Select::make('jenis_pengajuan')
                        ->label('Jenis Pengajuan')
                        ->options([
                            'Baru' => 'Dokumen Baru',
                            'Perpanjangan' => 'Perpanjangan (Extension)',
                        ])
                        ->default('Baru')
                        ->visible(fn ($get, ?Model $record): bool => ! $isPressRelease($get, $record))
                        ->required(fn ($get, ?Model $record): bool => ! $isPressRelease($get, $record)),
                    Forms\Components\Select::make('status_workflow')
                        ->label('Status Verifikasi')
                        ->options([
                            'Proses' => 'Proses',
                            'Selesai' => 'Selesai',
                            'Ditolak' => 'Ditolak',
                        ])
                        ->visible(fn ($get, ?Model $record): bool => $isPressRelease($get, $record) && ! (\Illuminate\Support\Facades\Auth::user()?->isDosen() || \Illuminate\Support\Facades\Auth::user()?->isKoorMagang()))
                        ->dehydrated(fn ($get, ?Model $record): bool => $isPressRelease($get, $record) && ! (\Illuminate\Support\Facades\Auth::user()?->isDosen() || \Illuminate\Support\Facades\Auth::user()?->isKoorMagang())),
                    Forms\Components\Hidden::make('jenis_dokumen_id')->default(4),
                    Forms\Components\TextInput::make('link_perbaikan')
                        ->label('Link Perbaikan')
                        ->url()
                        ->maxLength(500)
                        ->visible(fn ($get, ?Model $record): bool => ! $isPressRelease($get, $record)),
                    Forms\Components\TextInput::make('bukti_kegiatan')->label('Bukti Kegiatan')->url()->maxLength(500)->hidden()->dehydrated(false)->columnSpanFull(),
                    Forms\Components\Textarea::make('feedback')
                        ->label('Catatan Verifikasi / Evaluasi')
                        ->rows(3)
                        ->visible(fn ($get, ?Model $record): bool => $isPressRelease($get, $record) && ! (\Illuminate\Support\Facades\Auth::user()?->isDosen() || \Illuminate\Support\Facades\Auth::user()?->isKoorMagang()))
                        ->hiddenOn('create')
                        ->columnSpanFull(),
                ])
                ->columns(2),
        ]);
    }
    public static function table(Table $table): Table
    {
        return $table
            ->recordAction(null)
            ->recordUrl(fn ($record) => static::getUrl('view', ['record' => $record]))
            ->columns([
            Tables\Columns\TextColumn::make('judul')
                ->label('Judul')
                ->searchable()
                ->sortable()
                ->limit(50)
                ->tooltip(fn ($record) => $record->judul),

            Tables\Columns\TextColumn::make('jenisDokumen.nama')
                ->label('Jenis')
                ->badge()
                ->formatStateUsing(fn (?string $state, Model $record): string => (int) $record->jenis_dokumen_id === 9 ? 'Press Release' : ($state ?: 'IA'))
                ->color(fn (Model $record): string => (int) $record->jenis_dokumen_id === 9 ? 'success' : 'primary')
                ->sortable(),

            Tables\Columns\TextColumn::make('mitra.nama_mitra')
                ->label('Nama Mitra')
                ->searchable()
                ->sortable()
                ->limit(50)
                ->tooltip(fn ($record) => $record->mitra?->nama_mitra)
                ->default('-'),

            Tables\Columns\TextColumn::make('link_dokumen')
                ->label('Dokumen / Berita')
                ->formatStateUsing(function ($state, Model $record) {
                    if (! $state || $state === '-') {
                        return '-';
                    }
                    return (int) $record->jenis_dokumen_id === 9 ? 'Buka Berita' : 'Lihat';
                })
                ->url(function ($state, Model $record) {
                    if (! $state || $state === '-') {
                        return null;
                    }
                    return (int) $record->jenis_dokumen_id === 9
                        ? $state
                        : route('view-dokumen', ['path' => $state]);
                })
                ->openUrlInNewTab()
                ->badge()
                ->icon(function ($state, Model $record) {
                    if (! $state || $state === '-') {
                        return null;
                    }
                    return (int) $record->jenis_dokumen_id === 9
                        ? 'heroicon-o-arrow-top-right-on-square'
                        : 'heroicon-o-eye';
                })
                ->color(function ($state, Model $record) {
                    if (! $state || $state === '-') {
                        return 'gray';
                    }
                    return (int) $record->jenis_dokumen_id === 9 ? 'success' : 'primary';
                })
                ->extraAttributes(fn ($state) => $state && $state !== '-' ? [
                    'style' => 'cursor: pointer; transition: opacity 0.2s;',
                    'onmouseover' => "this.style.opacity='0.6'",
                    'onmouseout' => "this.style.opacity='1'",
                ] : [])
                ->default('-'),

            static::getProdisTableColumn(),

            static::getJurusansTableColumn(),

            Tables\Columns\TextColumn::make('nomor_dokumen')
                ->label('Nomor Dokumen')
                ->searchable()
                ->default('-'),

            Tables\Columns\TextColumn::make('tahun')
                ->label('Tahun')
                ->sortable()
                ->default('-')
                ->alignCenter(),

            Tables\Columns\TextColumn::make('tanggal_awal')
                ->label('Tgl. Awal')
                ->date('d/m/Y')
                ->sortable(),

            Tables\Columns\TextColumn::make('tanggal_akhir')
                ->label('Tgl. Akhir')
                ->date('d/m/Y')
                ->sortable(),

            Tables\Columns\BadgeColumn::make('status')
                ->label('Status')
                ->getStateUsing(fn (Model $record) => (int) $record->jenis_dokumen_id === 9 ? '-' : $record->status)
                ->colors([
                    'success' => 'AKTIF',
                    'danger'  => 'BERAKHIR',
                    'warning' => fn ($state) => ! in_array($state, ['AKTIF', 'BERAKHIR', '-']),
                    'gray'    => '-',
                ]),

            Tables\Columns\TextColumn::make('status_workflow')
                ->label('Verifikasi')
                ->badge()
                ->default('-')
                ->color(fn (?string $state): string => match ($state) {
                    'Proses' => 'warning',
                    'Selesai' => 'success',
                    'Ditolak' => 'danger',
                    default => 'gray',
                })
                ->toggleable(),

            Tables\Columns\TextColumn::make('tampilkan_di_landing_page')
                ->label('Tampil Umum')
                ->badge()
                ->getStateUsing(fn (Model $record): string => (int) $record->jenis_dokumen_id === 4 && \App\Models\MasterKegiatan::isMagangId($record->bidang_id)
                    ? ($record->tampilkan_di_landing_page ? 'Tampil' : 'Disembunyikan')
                    : '-')
                ->color(fn (string $state): string => match ($state) {
                    'Tampil' => 'success',
                    'Disembunyikan' => 'gray',
                    default => 'gray',
                })
                ->toggleable(),
        ])
        ->paginated([10, 25, 50, 100])
        ->filters([
    Tables\Filters\SelectFilter::make('jenis_dokumen_id')
        ->label('Jenis Dokumen')
        ->options([
            4 => 'IA',
            9 => 'Press Release',
        ]),

    Tables\Filters\SelectFilter::make('status_workflow')
        ->label('Status Verifikasi')
        ->options([
            'Proses' => 'Proses',
            'Selesai' => 'Selesai',
            'Ditolak' => 'Ditolak',
        ]),

    Tables\Filters\Filter::make('jurusan_prodi')
        ->form([
            \Filament\Forms\Components\Select::make('jurusans')
                ->label('Jurusan')
                ->options(\App\Models\MasterJurusan::pluck('nama_jurusan', 'id'))
                ->multiple()
                ->searchable()
                ->preload()
                ->live()
                ->afterStateUpdated(fn (callable $set) => $set('prodis', [])),
                
            \Filament\Forms\Components\Select::make('prodis')
                ->label('Program Studi')
                ->options(function (callable $get) {
                    $jurusans = $get('jurusans');
                    if (!empty($jurusans)) {
                        return \App\Models\MasterProgramStudi::whereIn('jurusan_id', $jurusans)->pluck('nama_prodi', 'id');
                    }
                    return \App\Models\MasterProgramStudi::pluck('nama_prodi', 'id');
                })
                ->multiple()
                ->searchable()
                ->preload(),
        ])
        ->query(function (\Illuminate\Database\Eloquent\Builder $query, array $data): \Illuminate\Database\Eloquent\Builder {
            return $query
                ->when(
                    $data['jurusans'] ?? null,
                    fn (\Illuminate\Database\Eloquent\Builder $query, $jurusans) => $query->whereHas('jurusans', fn ($query) => $query->whereIn('master_jurusans.id', $jurusans))
                )
                ->when(
                    $data['prodis'] ?? null,
                    fn (\Illuminate\Database\Eloquent\Builder $query, $prodis) => $query->whereHas('prodis', fn ($query) => $query->whereIn('master_program_studis.id', $prodis))
                );
        }),
        
    Tables\Filters\SelectFilter::make('bidang')
        ->label('Bidang Kerjasama')
        ->relationship('bidang', 'bidang_kerjasama')
        ->searchable()
        ->preload(),

    Tables\Filters\SelectFilter::make('negara')
        ->label('Negara')
        ->relationship('mitra.negara', 'nama_negara')
        ->searchable()
        ->preload(),

    Tables\Filters\SelectFilter::make('status')
        ->label('Status')
        ->options([
            'AKTIF' => 'Aktif',
            'AKAN BERAKHIR' => 'Akan Berakhir',
            'BERAKHIR' => 'Berakhir',
        ])
        ->default('AKTIF')
        ->query(function (Builder $query, array $data): Builder {

            return match ($data['value'] ?? null) {

                'AKTIF' => $query->where(function ($q) {
                    $q->whereNull('tanggal_akhir')
                      ->orWhereDate('tanggal_akhir', '>', today()->addMonth());
                }),

                'AKAN BERAKHIR' => $query
                    ->whereDate('tanggal_akhir', '>=', now())
                    ->whereDate('tanggal_akhir', '<=', now()->addMonth()),

                'BERAKHIR' => $query
                    ->whereDate('tanggal_akhir', '<', now()),

                default => $query,
            };
        }),
])
        ->actions([
            \Filament\Actions\Action::make('toggleLandingVisibility')
                ->label(fn (Kerjasama $record): string => $record->tampilkan_di_landing_page ? 'Sembunyikan dari umum' : 'Tampilkan untuk umum')
                ->icon(fn (Kerjasama $record): string => $record->tampilkan_di_landing_page ? 'heroicon-o-eye-slash' : 'heroicon-o-eye')
                ->color(fn (Kerjasama $record): string => $record->tampilkan_di_landing_page ? 'warning' : 'success')
                ->visible(fn (Kerjasama $record): bool => (int) $record->jenis_dokumen_id === 4 && static::canEdit($record) && \App\Models\MasterKegiatan::isMagangId($record->bidang_id))
                ->action(function (Kerjasama $record): void {
                    abort_unless((int) $record->jenis_dokumen_id === 4 && static::canEdit($record) && \App\Models\MasterKegiatan::isMagangId($record->bidang_id), 403);
                    $next = ! (bool) $record->tampilkan_di_landing_page;
                    $record->update(['tampilkan_di_landing_page' => $next]);

                    \Filament\Notifications\Notification::make()
                        ->title($next ? 'IA ditampilkan untuk umum' : 'IA disembunyikan dari umum')
                        ->success()
                        ->send();
                }),
            \Filament\Actions\ViewAction::make(),
            \Filament\Actions\EditAction::make(),
            \Filament\Actions\DeleteAction::make(),
        ])
        ->bulkActions([
            \Filament\Actions\BulkActionGroup::make([
                \Filament\Actions\BulkAction::make('hideFromLanding')
                    ->label('Sembunyikan dari umum')
                    ->icon('heroicon-o-eye-slash')
                    ->color('warning')
                    ->deselectRecordsAfterCompletion()
                    ->action(function (\Illuminate\Database\Eloquent\Collection $records): void {
                        foreach ($records as $record) {
                            if ((int) $record->jenis_dokumen_id === 4 && static::canEdit($record) && \App\Models\MasterKegiatan::isMagangId($record->bidang_id)) {
                                $record->update(['tampilkan_di_landing_page' => false]);
                            }
                        }
                    }),
                \Filament\Actions\BulkAction::make('showOnLanding')
                    ->label('Tampilkan untuk umum')
                    ->icon('heroicon-o-eye')
                    ->color('success')
                    ->deselectRecordsAfterCompletion()
                    ->action(function (\Illuminate\Database\Eloquent\Collection $records): void {
                        foreach ($records as $record) {
                            if ((int) $record->jenis_dokumen_id === 4 && static::canEdit($record) && \App\Models\MasterKegiatan::isMagangId($record->bidang_id)) {
                                $record->update(['tampilkan_di_landing_page' => true]);
                            }
                        }
                    }),
            ]),
        ])
        ->defaultSort('created_at', 'desc')
        ->striped();
}

    public static function infolist(Schema $schema): Schema
    {
        return $schema->schema([
            \Filament\Schemas\Components\Section::make(fn (?Model $record): string => (int) ($record?->jenis_dokumen_id ?? 4) === 9 ? 'Detail Press Release' : 'Detail IA')->columnSpan('full')
                ->schema([
                    \Filament\Infolists\Components\TextEntry::make('jenisDokumen.nama')
                        ->label('Jenis Dokumen')
                        ->badge()
                        ->formatStateUsing(fn (?string $state, Model $record): string => (int) $record->jenis_dokumen_id === 9 ? 'Press Release' : ($state ?: 'IA'))
                        ->color(fn (Model $record): string => (int) $record->jenis_dokumen_id === 9 ? 'success' : 'primary'),
                    \Filament\Infolists\Components\TextEntry::make('status_workflow')
                        ->label('Status Verifikasi')
                        ->badge()
                        ->default('-')
                        ->color(fn (?string $state): string => match ($state) {
                            'Proses' => 'warning',
                            'Selesai' => 'success',
                            'Ditolak' => 'danger',
                            default => 'gray',
                        }),
                    \Filament\Infolists\Components\TextEntry::make('jenis')
                        ->label('Cakupan (DN/LN)')
                        ->default('-')
                        ->badge()
                        ->color(fn (?string $state): string => match ($state) {
                            'Dalam Negeri' => 'success',
                            'Luar Negeri' => 'warning',
                            default => 'gray',
                        })
                        ->icon(fn (?string $state): string => match ($state) {
                            'Dalam Negeri' => 'heroicon-o-building-office-2',
                            'Luar Negeri' => 'heroicon-o-globe-americas',
                            default => 'heroicon-o-question-mark-circle',
                        }),
                    \Filament\Infolists\Components\TextEntry::make('judul')->label('Judul')->columnSpanFull(),
                    \Filament\Infolists\Components\TextEntry::make('mitra.nama_mitra')
    ->label('Nama Mitra')
    ->default('-')
    ->color('primary')
    ->url(fn ($record) => $record->mitra
        ? \App\Filament\Resources\MitraResource::getUrl('view', [
            'record' => $record->mitra,
        ])
        : null
    )
    ->openUrlInNewTab(),

\Filament\Infolists\Components\TextEntry::make('provinsi.nama_provinsi')
    ->label('Provinsi')
    ->default('-'),

\Filament\Infolists\Components\TextEntry::make('kota.nama_kota')
    ->label('Kota')
    ->default('-'),
                    \Filament\Infolists\Components\TextEntry::make('bidang.bidang_kerjasama')
                        ->label('Bidang Kerjasama')
                        ->badge()
                        ->default('-')
                        ->columnSpanFull(),
                    \Filament\Infolists\Components\TextEntry::make('prodis.nama_prodi')
                        ->label('Program Studi')
                        ->badge()
                        ->getStateUsing(fn ($record) => $record->prodis->pluck('nama_prodi')->unique()->all())
                        ->default('-')
                        ->columnSpanFull(),
                    \Filament\Infolists\Components\TextEntry::make('jurusans')
                        ->label('Jurusan')
                        ->badge()
                        ->getStateUsing(fn ($record) => $record->jurusans->pluck('nama_jurusan')->unique()->all())
                        ->default('-')
                        ->columnSpanFull(),
                    \Filament\Infolists\Components\TextEntry::make('nomor_polinema')
    ->label(fn (Model $record): string => (int) $record->jenis_dokumen_id === 9 ? 'Nomor Surat Tugas / Referensi' : 'Nomor Polinema')
    ->getStateUsing(function ($record) {
        if (!$record->nomor_dokumen) return null;
        if ((int) $record->jenis_dokumen_id === 9) {
            return trim($record->nomor_dokumen);
        }
        $parts = explode("\n", str_replace("\r", "", $record->nomor_dokumen));
        if (count($parts) === 1 && strpos($record->nomor_dokumen, ' ') !== false) {
            $parts = explode(' ', $record->nomor_dokumen, 2);
        }
        return trim($parts[0] ?? '-');
    })->default('-'),

\Filament\Infolists\Components\TextEntry::make('nomor_mitra')
    ->label('Nomor Mitra')
    ->visible(fn (Model $record): bool => (int) $record->jenis_dokumen_id !== 9)
    ->getStateUsing(function ($record) {
        if (!$record->nomor_dokumen) return null;
        $parts = explode("\n", str_replace("\r", "", $record->nomor_dokumen));
        if (count($parts) === 1 && strpos($record->nomor_dokumen, ' ') !== false) {
            $parts = explode(' ', $record->nomor_dokumen, 2);
        }
        return trim($parts[1] ?? '-');
    })->default('-'),
                    \Filament\Infolists\Components\TextEntry::make('tahun')->label('Tahun')->default('-'),
                    \Filament\Infolists\Components\TextEntry::make('tanggal_awal')
                        ->label(fn (Model $record): string => (int) $record->jenis_dokumen_id === 9 ? 'Tanggal Terbit Berita' : 'Tgl. Berlaku')
                        ->date('d/m/Y'),
                    \Filament\Infolists\Components\TextEntry::make('tanggal_akhir')
                        ->label('Tgl. Berakhir')
                        ->date('d/m/Y')
                        ->visible(fn (Model $record): bool => (int) $record->jenis_dokumen_id !== 9),
                    \Filament\Infolists\Components\TextEntry::make('status')->label('Status')->badge()
                        ->visible(fn (Model $record): bool => (int) $record->jenis_dokumen_id !== 9)
                        ->getStateUsing(fn (Model $record) => $record->status)
                        ->colors([
                            'AKTIF' => 'success',
                            'BERAKHIR' => 'danger',
                            'AKAN BERAKHIR' => 'warning',
                        ]),
                    \Filament\Infolists\Components\TextEntry::make('tampilkan_di_landing_page')
                        ->label('Tampilkan untuk umum')
                        ->badge()
                        ->visible(fn (Model $record): bool => (int) $record->jenis_dokumen_id === 4 && \App\Models\MasterKegiatan::isMagangId($record->bidang_id))
                        ->getStateUsing(fn (Model $record): string => $record->tampilkan_di_landing_page ? 'Ditampilkan' : 'Disembunyikan')
                        ->color(fn (string $state): string => $state === 'Ditampilkan' ? 'success' : 'gray'),
                    \Filament\Infolists\Components\TextEntry::make('link_dokumen')
                        ->label(fn (Model $record): string => (int) $record->jenis_dokumen_id === 9 ? 'Tautan Berita' : 'Link Dokumen')
                        ->formatStateUsing(fn ($state, Model $record): string => ($state && $state !== '-')
                            ? ((int) $record->jenis_dokumen_id === 9 ? 'Buka Tautan Berita' : $state)
                            : '-')
                        ->url(fn ($state, Model $record) => $state && $state !== '-'
                            ? ((int) $record->jenis_dokumen_id === 9 ? $state : route('view-dokumen', ['path' => $state]))
                            : null)
                        ->openUrlInNewTab()
                        ->icon(fn ($state, Model $record) => ($state && $state !== '-' && (int) $record->jenis_dokumen_id === 9) ? 'heroicon-o-arrow-top-right-on-square' : null)
                        ->color(fn ($state, Model $record) => ($state && $state !== '-') ? ((int) $record->jenis_dokumen_id === 9 ? 'success' : 'primary') : 'gray')
                        ->default('-')
                        ->columnSpanFull(),
                    \Filament\Infolists\Components\TextEntry::make('link_perbaikan')
                        ->label('Link Perbaikan')
                        ->visible(fn (Model $record): bool => (int) $record->jenis_dokumen_id !== 9)
                        ->url(fn($state) => $state !== '-' ? $state : null)
                        ->default('-')
                        ->columnSpanFull(),
                    \Filament\Infolists\Components\TextEntry::make('bukti_kegiatan')
                        ->label('Bukti Kegiatan')
                        ->visible(fn (Model $record): bool => (int) $record->jenis_dokumen_id !== 9)
                        ->url(fn($state) => $state !== '-' ? $state : null)
                        ->default('-')
                        ->columnSpanFull(),
                    \Filament\Infolists\Components\TextEntry::make('feedback')
                        ->label('Catatan Verifikasi / Evaluasi')
                        ->visible(fn (Model $record): bool => (int) $record->jenis_dokumen_id === 9 && filled($record->feedback))
                        ->color(fn (Model $record): string => $record->status_workflow === 'Ditolak' ? 'danger' : 'gray')
                        ->columnSpanFull(),
                ])
                ->columns(2),

            Section::make('Hubungan Dokumen')
                ->schema([
                    Fieldset::make('Dokumen Induk / Referensi')
                        ->schema([
                            TextEntry::make('mou_referensi')
                                ->label('Referensi MoU / MoA')
                                ->state(function ($record) {
                                    $mou = ($record->parent && in_array($record->parent->jenis_dokumen_id, [1, 2]))
                                        ? $record->parent
                                        : ($record->pks && $record->pks->parent && in_array($record->pks->parent->jenis_dokumen_id, [1, 2]) ? $record->pks->parent : null);
                                    return $mou?->judul ?? '-';
                                })
                                ->url(function ($record) {
                                    $mou = ($record->parent && in_array($record->parent->jenis_dokumen_id, [1, 2]))
                                        ? $record->parent
                                        : ($record->pks && $record->pks->parent && in_array($record->pks->parent->jenis_dokumen_id, [1, 2]) ? $record->pks->parent : null);
                                    return $mou ? MouResource::getUrl('view', ['record' => $mou]) : null;
                                })
                                ->openUrlInNewTab(false)
                                ->color('primary'),

                            TextEntry::make('pks_referensi')
                                ->label('Referensi PKS / SPK')
                                ->state(function ($record) {
                                    $pks = $record->pks ?? (($record->parent && in_array($record->parent->jenis_dokumen_id, [3, 5, 6])) ? $record->parent : null);
                                    return $pks?->judul ?? '-';
                                })
                                ->url(function ($record) {
                                    $pks = $record->pks ?? (($record->parent && in_array($record->parent->jenis_dokumen_id, [3, 5, 6])) ? $record->parent : null);
                                    return $pks ? PksSpkResource::getUrl('view', ['record' => $pks]) : null;
                                })
                                ->openUrlInNewTab(false)
                                ->color('primary'),
                        ])
                        ->columns(2),

                    RepeatableEntry::make('children_case_study')
                        ->label('Pelaporan Kegiatan Terkait')
                        ->state(fn ($record) => $record->children
                            ->whereIn('jenis_dokumen_id', [8, 9])
                            ->values())
                        ->placeholder('-')
                        ->contained()
                        ->grid(3)
                        ->schema([
                            TextEntry::make('judul')
                                ->label('Judul Kegiatan')
                                ->url(function ($record) {
                                    if ((int) $record->jenis_dokumen_id === 9) {
                                        return static::getUrl('view', ['record' => $record]);
                                    }
                                    return PelaporanKegiatanResource::getUrl(
                                        'view',
                                        ['record' => $record]
                                    );
                                })
                                ->color('primary'),

                            TextEntry::make('nomor_dokumen')
                                ->label('No. Surat Tugas')
                                ->default('-'),

                            TextEntry::make('status_workflow')
                                ->label('Status')
                                ->badge()
                                ->colors([
                                    'warning' => 'Proses',
                                    'success' => 'Selesai',
                                    'danger'  => 'Ditolak',
                                ]),
                        ]),
                ]),
        ]);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getWidgets(): array
    {
        return [
            IaResource\Widgets\IaJurusanOverview::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListIas::route('/'),
            'create' => Pages\CreateIa::route('/create'),
            'view'  => Pages\ViewIa::route('/{record}'),
            'edit'  => Pages\EditIa::route('/{record}/edit'),
        ];
    }
}
