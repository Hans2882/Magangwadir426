<?php

namespace App\Filament\Resources\MitraResource\Pages;

use App\Exports\MitraExport;
use App\Filament\Resources\MitraResource;
use App\Models\Mitra;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Maatwebsite\Excel\Facades\Excel;

class ListMitras extends ListRecords
{
    protected static string $resource = MitraResource::class;

    protected ?bool $cachedRoleContactsVisible = null;

    public function isMahasiswaUser(): bool
    {
        return (bool) Auth::user()?->isMahasiswa();
    }

    public function isDosenUser(): bool
    {
        return (bool) Auth::user()?->isDosen();
    }

    public function canManageOrExport(): bool
    {
        return ! $this->isMahasiswaUser() && ! $this->isDosenUser();
    }

    public function canViewContactsForCurrentRole(): bool
    {
        if ($this->cachedRoleContactsVisible !== null) {
            return $this->cachedRoleContactsVisible;
        }

        return $this->cachedRoleContactsVisible = MitraResource::canViewContactForRecord();
    }

    public function isContactColumnVisible(): bool
    {
        if ($this->isMahasiswaUser()) {
            return $this->canViewContactsForCurrentRole();
        }

        return $this->activeTab !== 'luar_negeri' && $this->canViewContactsForCurrentRole();
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('api')
                ->label('Lihat API')
                ->icon('heroicon-o-code-bracket')
                ->visible(fn (): bool => $this->canManageOrExport())
                ->modalHeading('API Data Mitra')
                ->modalSubmitAction(false)
                ->modalCancelActionLabel('Tutup')
                ->modalContent(function () {
    $tableFilters = $this->tableFilters ?? [];

    return view('api.mitra', [
        'filters' => [
            'kategori_id' => [
                'value' => $tableFilters['kategori_id']['value'] ?? null,
            ],

            'negara_id' => [
                'value' => $tableFilters['negara']['value'] ?? $tableFilters['negara_id']['value'] ?? null,
            ],

            'status_kerjasama' => [
                'value' => $tableFilters['status_kerjasama']['value'] ?? null,
            ],

            'jenis_dokumen' => [
                'values' => $tableFilters['jenis_dokumen']['values'] ?? [],
            ],
        ],

        'activeTab' => $this->activeTab ?? 'dalam_negeri',
    ]);
}),

            Actions\Action::make('export')
                ->label('Export Excel')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('success')
                ->visible(fn (): bool => $this->canManageOrExport())
                ->action(function () {
                    $query = $this->getFilteredTableQuery();
                    $suffix = $this->activeTab === 'luar_negeri' ? 'Luar_Negeri' : 'Dalam_Negeri';

                    return Excel::download(
                        new MitraExport($query),
                        "Data_Mitra_{$suffix}.xlsx"
                    );
                }),

            Actions\CreateAction::make()
                ->label('Tambah Mitra')
                ->icon('heroicon-o-plus')
                ->visible(fn (): bool => $this->canManageOrExport()),
        ];
    }

    protected function getFilteredBaseQuery(): Builder
    {
        $query = static::getResource()::getEloquentQuery();
        $this->applyFiltersToTableQuery($query);
        $this->applySearchToTableQuery($query);

        return $query;
    }

    public function getTabs(): array
    {
        return [
            'dalam_negeri' => Tab::make('Dalam Negeri')
                ->icon('heroicon-o-building-office-2')
                ->badge(fn () => $this->getFilteredBaseQuery()
                    ->where(function ($query) {
                        $query->whereNull('negara_id')
                            ->orWhere('negara_id', '<', 1);
                    })
                    ->count()
                ),

            'luar_negeri' => Tab::make('Luar Negeri')
                ->icon('heroicon-o-globe-alt')
                ->badge(fn () => $this->getFilteredBaseQuery()
                    ->where('negara_id', '>=', 1)
                    ->count()
                ),
        ];
    }

    public function getDefaultActiveTab(): string|int|null
    {
        return 'dalam_negeri';
    }

    public function updatedActiveTab(): void
    {
        parent::updatedActiveTab();

        if ($this->activeTab !== 'luar_negeri') {
            $this->tableFilters['negara'] = ['value' => null];
            $this->tableDeferredFilters['negara'] = ['value' => null];
        } else {
            $this->tableFilters['negara'] ??= ['value' => null];
            $this->tableDeferredFilters['negara'] ??= ['value' => null];
        }

        unset($this->cachedSchemas['tableFiltersForm']);
        $this->cacheSchema('tableFiltersForm');
    }

    protected function getTableQuery(): Builder
    {
        $query = static::getResource()::getEloquentQuery();

        if ($this->activeTab === 'luar_negeri') {
            return $query->where('negara_id', '>=', 1);
        }

        return $query->where(function ($subQuery) {
            $subQuery->whereNull('negara_id')
                ->orWhere('negara_id', '<', 1);
        });
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordAction(null)
            ->recordUrl(
                fn ($record) => $this->isMahasiswaUser()
                    ? null
                    : MitraResource::getUrl('view', ['record' => $record])
            )

            ->columns([
                Tables\Columns\TextColumn::make('nama_mitra')
                    ->label('Nama Mitra')
                    ->searchable()
                    ->sortable(),

                Tables\Columns\TextColumn::make('kategori.kategori')
                    ->label('Kategori Perusahaan')
                    ->badge()
                    ->searchable()
                    ->sortable()
                    ->default('-'),

                Tables\Columns\TextColumn::make('negara.nama_negara')
                    ->label('Negara')
                    ->searchable()
                    ->sortable()
                    ->default('-')
                    ->visible(
                        fn ($livewire) =>
                            $livewire->activeTab === 'luar_negeri'
                    ),

                Tables\Columns\TextColumn::make('qs_rank')
                    ->label('QS Rank')
                    ->formatStateUsing(fn ($state) => $state ? '#' . $state : '-')
                    ->default('-')
                    ->sortable()
                    ->visible(
                        fn ($livewire) =>
                            $livewire->isMahasiswaUser() && $livewire->activeTab === 'luar_negeri'
                    ),

                Tables\Columns\TextColumn::make('telepon')
                    ->label('No. Telepon')
                    ->default('-')
                    ->visible(fn ($livewire): bool => $livewire->isContactColumnVisible()),

                Tables\Columns\TextColumn::make('email')
                    ->label('Email')
                    ->default('-')
                    ->visible(fn ($livewire): bool => $livewire->isContactColumnVisible()),

                Tables\Columns\TextColumn::make('alamat')
                    ->label('Alamat')
                    ->limit(40)
                    ->default('-')
                    ->visible(fn ($livewire): bool => $livewire->isContactColumnVisible()),
            ])

            ->actions([
                \Filament\Actions\ViewAction::make()
                    ->visible(fn (): bool => ! $this->isMahasiswaUser()),
                \Filament\Actions\EditAction::make()
                    ->visible(fn (): bool => $this->canManageOrExport()),
                \Filament\Actions\DeleteAction::make()
                    ->visible(fn (): bool => $this->canManageOrExport()),
            ])

            ->paginated([10, 25, 50, 100])

            ->filters([
                Tables\Filters\SelectFilter::make('status_mitra')
                    ->label('Status')
                    ->options([
                        'AKTIF' => 'Aktif',
                        'AKAN BERAKHIR' => 'Akan Berakhir',
                        'BERAKHIR' => 'Berakhir',
                    ])
                    ->default(fn (): ?string => $this->isMahasiswaUser() ? null : 'AKTIF')
                    ->visible(fn (): bool => ! $this->isMahasiswaUser())
                    ->query(function (Builder $query, array $data): Builder {
                        $status = $data['value'] ?? null;

                        if (!$status || $this->isMahasiswaUser()) {
                            return $query;
                        }

                        return match ($status) {
                            'AKTIF' => $query->whereHas(
                                'kerjasamas',
                                function (Builder $mouQuery) {
                                    $mouQuery->where('jenis_dokumen_id', 1)
                                        ->where(function (Builder $dateQuery) {
                                            $dateQuery->whereNull('tanggal_akhir')
                                                ->orWhereDate('tanggal_akhir', '>', now()->addMonth());
                                        });
                                }
                            ),

                            'AKAN BERAKHIR' => $query->whereHas(
                                'kerjasamas',
                                function (Builder $mouQuery) {
                                    $mouQuery->where('jenis_dokumen_id', 1)
                                        ->whereNotNull('tanggal_akhir')
                                        ->whereDate('tanggal_akhir', '>=', now())
                                        ->whereDate('tanggal_akhir', '<=', now()->addMonth());
                                }
                            ),

                            'BERAKHIR' => $query->whereHas(
                                'kerjasamas',
                                function (Builder $mouQuery) {
                                    $mouQuery->where('jenis_dokumen_id', 1)
                                        ->whereDate('tanggal_akhir', '<', now());
                                }
                            ),

                            default => $query,
                        };
                    }),

                /*
                |--------------------------------------------------------------------------
                | KATEGORI PERUSAHAAN
                |--------------------------------------------------------------------------
                */
                Tables\Filters\SelectFilter::make('kategori_id')
                    ->label('Kategori Perusahaan')
                    ->relationship('kategori', 'kategori')
                    ->searchable()
                    ->preload(),

                /*
                |--------------------------------------------------------------------------
                | NEGARA
                |--------------------------------------------------------------------------
                */
                Tables\Filters\SelectFilter::make('negara')
                    ->label('Negara')
                    ->relationship('negara', 'nama_negara')
                    ->searchable()
                    ->preload()
                    ->optionsLimit(300)
                    ->modifyFormFieldUsing(
                        fn ($field) => $field->visible(
                            fn ($livewire) => $livewire->activeTab === 'luar_negeri'
                        )
                    ),

                /*
                |--------------------------------------------------------------------------
                | STATUS KERJASAMA
                |--------------------------------------------------------------------------
                */
                Tables\Filters\SelectFilter::make('status_kerjasama')
                    ->label('Status Kerjasama')
                    ->visible(fn (): bool => ! $this->isMahasiswaUser())
                    ->options([
                        'none' => 'Belum Ada Kerjasama',
                        'active' => 'Aktif',
                        'expiring' => 'Akan Berakhir',
                        'expired' => 'Berakhir',
                    ])
                    ->query(function (
                        Builder $query,
                        array $data
                    ): Builder {
                        $status = $data['value'] ?? null;

                        if (!$status) {
                            return $query;
                        }

                        return match ($status) {

                            'none' => $query->whereDoesntHave(
                                'kerjasamas'
                            ),

                            'active' => $query->whereHas(
                                'kerjasamas',
                                function (Builder $k) {
                                    $k->where(function (Builder $q) {
                                        $q->whereNull('tanggal_akhir')
                                            ->orWhereDate(
                                                'tanggal_akhir',
                                                '>',
                                                now()->addMonth()
                                            );
                                    });
                                }
                            ),

                            'expiring' => $query->whereHas(
                                'kerjasamas',
                                function (Builder $k) {
                                    $k->whereNotNull('tanggal_akhir')
                                        ->whereDate(
                                            'tanggal_akhir',
                                            '>=',
                                            now()
                                        )
                                        ->whereDate(
                                            'tanggal_akhir',
                                            '<=',
                                            now()->addMonth()
                                        );
                                }
                            ),

                            'expired' => $query
                                ->whereHas('kerjasamas')
                                ->whereDoesntHave(
                                    'kerjasamas',
                                    function (Builder $k) {
                                        $k->whereNull('tanggal_akhir')
                                            ->orWhereDate(
                                                'tanggal_akhir',
                                                '>=',
                                                now()
                                            );
                                    }
                                ),

                            default => $query,
                        };
                    }),

                /*
                |--------------------------------------------------------------------------
                | JENIS DOKUMEN
                |--------------------------------------------------------------------------
                */
                Tables\Filters\SelectFilter::make('jenis_dokumen')
                    ->label('Jenis Dokumen')
                    ->multiple()
                    ->options([
                        1 => 'MoU',
                        2 => 'MoA',
                        3 => 'PKS',
                        4 => 'IA',
                        5 => 'SPK',
                        6 => 'LoC',
                        7 => 'LoI',
                    ])
                    ->query(function (
                        Builder $query,
                        array $data
                    ): Builder {
                        $jenisDokumen = $data['values'] ?? [];

                        if (empty($jenisDokumen)) {
                            return $query;
                        }

                        return $query->whereHas(
                            'kerjasamas',
                            function (Builder $k) use ($jenisDokumen) {
                                $k->whereIn(
                                    'jenis_dokumen_id',
                                    $jenisDokumen
                                );
                            }
                        );
                    }),

                /*
                |--------------------------------------------------------------------------
                | JURUSAN & PROGRAM STUDI (BERDASARKAN PKS / IA / MoA / SPK / LoC)
                |--------------------------------------------------------------------------
                */
                Tables\Filters\Filter::make('jurusan_prodi')
                    ->label('Jurusan & Program Studi')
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
                                if (! empty($jurusans)) {
                                    return \App\Models\MasterProgramStudi::whereIn('jurusan_id', $jurusans)
                                        ->pluck('nama_prodi', 'id');
                                }

                                return \App\Models\MasterProgramStudi::pluck('nama_prodi', 'id');
                            })
                            ->multiple()
                            ->searchable()
                            ->preload(),

                        \Filament\Forms\Components\Checkbox::make('sertakan_mou')
                            ->label('Sertakan mitra yang memiliki MoU')
                            ->helperText('MoU berlaku tingkat institusi sehingga tetap ditampilkan meskipun tidak terikat ke jurusan/prodi tertentu.')
                            ->default(true),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        $jurusans = array_values(array_filter((array) ($data['jurusans'] ?? [])));
                        $prodis = array_values(array_filter((array) ($data['prodis'] ?? [])));
                        $sertakanMou = (bool) ($data['sertakan_mou'] ?? true);

                        if (empty($jurusans) && empty($prodis)) {
                            return $query;
                        }

                        return $query->where(function (Builder $outer) use ($jurusans, $prodis, $sertakanMou) {
                            $onlyActiveForMahasiswa = $this->isMahasiswaUser();

                            $outer->whereHas('kerjasamas', function (Builder $k) use ($jurusans, $prodis, $onlyActiveForMahasiswa) {
                                $k->whereIn('jenis_dokumen_id', [2, 3, 4, 5, 6])
                                    ->when($onlyActiveForMahasiswa, function (Builder $activeQ): void {
                                        $activeQ->where(function (Builder $dateQ): void {
                                            $dateQ->whereNull('tanggal_akhir')
                                                ->orWhereDate('tanggal_akhir', '>=', now()->startOfDay());
                                        });
                                    })
                                    ->when(! empty($jurusans), function (Builder $jq) use ($jurusans) {
                                        $jq->where(function (Builder $sub) use ($jurusans) {
                                            $sub->whereHas('jurusans', fn ($q) => $q->whereIn('master_jurusans.id', $jurusans))
                                                ->orWhereHas('prodis', fn ($q) => $q->whereIn('master_program_studi.jurusan_id', $jurusans));
                                        });
                                    })
                                    ->when(! empty($prodis), function (Builder $pq) use ($prodis) {
                                        $pq->whereHas('prodis', fn ($q) => $q->whereIn('master_program_studi.id', $prodis));
                                    });
                            });

                            if ($sertakanMou) {
                                $outer->orWhereHas('kerjasamas', function (Builder $mou) use ($onlyActiveForMahasiswa) {
                                    $mou->whereIn('jenis_dokumen_id', [1, 7])
                                        ->when($onlyActiveForMahasiswa, function (Builder $activeQ): void {
                                            $activeQ->where(function (Builder $dateQ): void {
                                                $dateQ->whereNull('tanggal_akhir')
                                                    ->orWhereDate('tanggal_akhir', '>=', now()->startOfDay());
                                            });
                                        });
                                });
                            }
                        });
                    })
                    ->indicateUsing(function (array $data): array {
                        $indicators = [];
                        $jurusans = array_values(array_filter((array) ($data['jurusans'] ?? [])));
                        $prodis = array_values(array_filter((array) ($data['prodis'] ?? [])));

                        if (empty($jurusans) && empty($prodis)) {
                            return [];
                        }

                        if (! empty($jurusans)) {
                            $names = \App\Models\MasterJurusan::whereIn('id', $jurusans)->pluck('nama_jurusan')->implode(', ');
                            $indicators[] = 'Jurusan: ' . $names;
                        }

                        if (! empty($prodis)) {
                            $names = \App\Models\MasterProgramStudi::whereIn('id', $prodis)->pluck('nama_prodi')->implode(', ');
                            $indicators[] = 'Prodi: ' . $names;
                        }

                        if ($data['sertakan_mou'] ?? true) {
                            $indicators[] = 'Termasuk Mitra ber-MoU';
                        }

                        return $indicators;
                    }),
            ])

            ->defaultSort('nama_mitra', 'asc')
            ->striped();
    }
}