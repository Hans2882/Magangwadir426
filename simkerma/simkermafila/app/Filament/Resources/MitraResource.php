<?php

namespace App\Filament\Resources;

use App\Filament\Resources\MitraResource\Pages;
use App\Filament\Resources\MitraResource\RelationManagers\KerjasamasRelationManager;
use App\Models\Mitra;
use Filament\Forms;
use Filament\Schemas\Schema;
use Filament\Infolists;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class MitraResource extends Resource
{
    protected static ?string $model = Mitra::class;

    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-building-office-2';

    protected static \UnitEnum|string|null $navigationGroup = 'Data Mitra';

    protected static ?string $navigationLabel = 'Data Mitra';

    protected static ?string $modelLabel = 'Mitra';

    protected static ?string $pluralModelLabel = 'Data Mitra';

    protected static ?int $navigationSort = 2;

    protected static function isReadOnlyRole(): bool
    {
        $user = \Illuminate\Support\Facades\Auth::user();

        return (bool) ($user?->isMahasiswa() || $user?->isDosen());
    }

    /**
     * Cek apakah user berhak melihat informasi kontak mitra (telepon/email/alamat)
     * sesuai pengaturan visibilitas per role di Landing Page.
     */
    public static function canViewContactForRecord(?Mitra $record = null): bool
    {
        $user = \Illuminate\Support\Facades\Auth::user();

        if ($user?->isMahasiswa()) {
            return $record
                ? (bool) $record->tampilkan_kontak_mahasiswa
                : Mitra::query()->where('tampilkan_kontak_mahasiswa', true)->exists();
        }

        if ($user?->isDosen()) {
            return $record
                ? (bool) $record->tampilkan_kontak_dosen
                : Mitra::query()->where('tampilkan_kontak_dosen', true)->exists();
        }

        return true;
    }

    public static function canViewAny(): bool
    {
        return parent::canViewAny();
    }

    public static function canView(\Illuminate\Database\Eloquent\Model $record): bool
    {
        $user = \Illuminate\Support\Facades\Auth::user();
        if ($user?->isMahasiswa()) {
            return false;
        }
        return parent::canView($record);
    }

    public static function canCreate(): bool
    {
        if (static::isReadOnlyRole()) {
            return false;
        }
        return parent::canCreate();
    }

    public static function canEdit(\Illuminate\Database\Eloquent\Model $record): bool
    {
        if (static::isReadOnlyRole()) {
            return false;
        }
        return parent::canEdit($record);
    }

    public static function canDelete(\Illuminate\Database\Eloquent\Model $record): bool
    {
        if (static::isReadOnlyRole()) {
            return false;
        }
        return parent::canDelete($record);
    }

    public static function canDeleteAny(): bool
    {
        if (static::isReadOnlyRole()) {
            return false;
        }
        return parent::canDeleteAny();
    }

    public static function getEloquentQuery(): \Illuminate\Database\Eloquent\Builder
    {
        $query = parent::getEloquentQuery();

        if (\Illuminate\Support\Facades\Auth::user()?->isMahasiswa()) {
            $query->whereHas('kerjasamas', function (\Illuminate\Database\Eloquent\Builder $k): void {
                $k->where(function (\Illuminate\Database\Eloquent\Builder $q): void {
                    $q->whereNull('tanggal_akhir')
                        ->orWhereDate('tanggal_akhir', '>=', now()->startOfDay());
                });
            });
        }

        return $query;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->schema([
            Forms\Components\TextInput::make('nama_mitra')
                ->label('Nama Mitra')
                ->required()
                ->unique(ignoreRecord: true)
                ->live(debounce: 500)
                ->helperText(function ($state, $record) {
                    if (!$state) return null;
                    $words = array_slice(explode(' ', $state), 0, 3);
                    if (count($words) === 0) return null;
                    $fuzzyPattern = '%' . implode('%', $words) . '%';
                    
                    $query = \App\Models\Mitra::query()
                        ->where('nama_mitra', 'like', $fuzzyPattern);
                        
                    if ($record) {
                        $query->where('id', '!=', $record->id);
                    }
                    
                    $similar = $query->first();
                    
                    if ($similar) {
                        return new \Illuminate\Support\HtmlString("<span class='text-danger-600 font-medium'>⚠️ Peringatan: Mitra dengan nama mirip sudah ada ({$similar->nama_mitra})</span>");
                    }
                    return null;
                })
                ->maxLength(255),
            Forms\Components\Select::make('negara_id')
                ->label('Negara')
                ->relationship('negara', 'nama_negara')
                ->searchable()
                ->preload()
                ->optionsLimit(200)
                ->hint('Kosongkan untuk Mitra Dalam Negeri (Indonesia)'),
            Forms\Components\Select::make('kategori_id')
                ->label('Kategori Perusahaan')
                ->relationship('kategori', 'kategori')
                ->searchable()
                ->preload(),
            Forms\Components\TextInput::make('telepon')
                ->label('Nomor Telepon')
                ->maxLength(50),
            Forms\Components\TextInput::make('email')
                ->label('Email')
                ->email()
                ->maxLength(255),
            Forms\Components\TextInput::make('qs_rank')
                ->label('QS Rank')
                ->maxLength(50)
                ->hint('Hanya untuk Mitra Luar Negeri'),
            Forms\Components\Textarea::make('alamat')
                ->label('Alamat')
                ->columnSpanFull(),
            Forms\Components\Select::make('provinsi_id')
                ->label('Provinsi')
                ->relationship('provinsiModel', 'nama_provinsi')
                ->searchable()
                ->preload()
                ->live()
                ->afterStateUpdated(fn (\Filament\Schemas\Components\Utilities\Set $set) => $set('kota_id', null)),
            Forms\Components\Select::make('kota_id')
                ->label('Kota')
                ->options(fn (\Filament\Schemas\Components\Utilities\Get $get): \Illuminate\Support\Collection => \App\Models\MasterKota::query()
                    ->where('provinsi_id', $get('provinsi_id'))
                    ->pluck('nama_kota', 'id'))
                ->searchable()
                ->preload(),
            \Filament\Schemas\Components\Section::make('Visibilitas Kontak di Landing Page')
                ->description('Pilih informasi kontak mitra yang akan ditampilkan kepada publik.')
                ->schema([
                    Forms\Components\Toggle::make('tampilkan_telepon')
                        ->label('Tampilkan nomor telepon')
                        ->default(true),
                    Forms\Components\Toggle::make('tampilkan_email')
                        ->label('Tampilkan email')
                        ->default(true),
                    Forms\Components\Toggle::make('tampilkan_alamat')
                        ->label('Tampilkan alamat')
                        ->default(true),
                ])
                ->columns(3)
                ->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->recordAction(null)
            ->recordUrl(fn ($record) => static::getUrl('view', ['record' => $record]))
            ->columns([
                Tables\Columns\TextColumn::make('nama_mitra')
                    ->label('Nama Mitra')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('kategori.kategori')
                    ->label('Kategori Perusahaan')
                    ->searchable()
                    ->sortable()
                    ->default('-')
                    ->badge()
                    ->color('primary'),
                Tables\Columns\TextColumn::make('telepon')
                    ->label('No. Telepon')
                    ->default('-')
                    ->visible(fn (): bool => static::canViewContactForRecord()),
                Tables\Columns\TextColumn::make('email')
                    ->label('Email')
                    ->default('-')
                    ->visible(fn (): bool => static::canViewContactForRecord()),
                Tables\Columns\TextColumn::make('alamat')
                    ->label('Alamat')
                    ->limit(40)
                    ->default('-')
                    ->visible(fn (): bool => static::canViewContactForRecord()),
            ])
            ->actions([
                \Filament\Actions\ViewAction::make(),
                \Filament\Actions\EditAction::make(),
                \Filament\Actions\DeleteAction::make()
                    ->before(function (\Filament\Actions\DeleteAction $action, Mitra $record) {
                        $details = $record->getRelatedDataSummary();
                        if (!empty($details)) {
                            \Filament\Notifications\Notification::make()
                                ->title('Tidak Dapat Menghapus Mitra')
                                ->body("Mitra '{$record->nama_mitra}' tidak dapat dihapus karena masih terikat dengan " . implode(', ', $details) . ". Silakan hapus atau alihkan data terkait terlebih dahulu.")
                                ->danger()
                                ->persistent()
                                ->send();

                            $action->halt();
                        }
                    }),
            ])
            ->paginated([10, 25, 50, 100])
            ->filters([
    Tables\Filters\SelectFilter::make('kategori_id')
        ->label('Kategori Perusahaan')
        ->relationship('kategori', 'kategori')
        ->searchable()
        ->preload(),
    Tables\Filters\SelectFilter::make('negara')
        ->label('Negara')
        ->relationship('negara', 'nama_negara')
        ->searchable()
        ->preload(),
])
            ->defaultSort('nama_mitra', 'asc')
            ->striped();
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->schema([
            \Filament\Schemas\Components\Section::make('Detail Mitra')->columnSpan('full')
                ->schema([
                    \Filament\Infolists\Components\TextEntry::make('nama_mitra')->label('Nama Mitra'),
                    \Filament\Infolists\Components\TextEntry::make('negara.nama_negara')
                        ->label('Negara')
                        ->default('Indonesia')
                        ->visible(fn ($record) => $record->negara_id >= 1),
                    \Filament\Infolists\Components\TextEntry::make('kategori.kategori')
                        ->label('Kategori Perusahaan')
                        ->default('-')
                        ->badge()
                        ->color('primary'),
                    \Filament\Infolists\Components\TextEntry::make('telepon')
                        ->label('No. Telepon')
                        ->default('-')
                        ->visible(fn (?Mitra $record): bool => static::canViewContactForRecord($record)),
                    \Filament\Infolists\Components\TextEntry::make('email')
                        ->label('Email')
                        ->default('-')
                        ->visible(fn (?Mitra $record): bool => static::canViewContactForRecord($record)),
                    \Filament\Infolists\Components\TextEntry::make('qs_rank')->label('QS Rank')->default('-')
                        ->visible(fn ($record) => $record->negara_id >= 1),
                    \Filament\Infolists\Components\TextEntry::make('alamat')
                        ->label('Alamat')
                        ->default('-')
                        ->columnSpanFull()
                        ->visible(fn (?Mitra $record): bool => static::canViewContactForRecord($record)),
                    \Filament\Infolists\Components\TextEntry::make('kotaModel.nama_kota')->label('Kota')->default('-'),
                    \Filament\Infolists\Components\TextEntry::make('provinsiModel.nama_provinsi')->label('Provinsi')->default('-'),
                ])
                ->columns(2),
        ]);
    }

    public static function getRelations(): array
    {
        return [
            KerjasamasRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListMitras::route('/'),
            'create' => Pages\CreateMitra::route('/create'),
            'view'  => Pages\ViewMitra::route('/{record}'),
            'edit'  => Pages\EditMitra::route('/{record}/edit'),
        ];
    }
}
