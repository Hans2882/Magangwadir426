<?php

namespace App\Filament\Resources\IaResource\Pages;

use App\Exports\KerjasamaExport;
use App\Filament\Resources\IaResource;
use Filament\Actions;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Facades\Excel;

class ListIAs extends ListRecords
{
    protected static string $resource = IaResource::class;

    protected function getHeaderActions(): array
    {
        return [
            /*
            |--------------------------------------------------------------------------
            | API ACTION
            |--------------------------------------------------------------------------
            */

            Action::make('api')
                ->label('Lihat API')
                ->icon('heroicon-o-code-bracket')
                ->visible(fn () => ! \Illuminate\Support\Facades\Auth::user()?->isDosen())
                ->modalHeading('API Data IA / Laporan Kegiatan')
                ->modalSubmitAction(false)
                ->modalCancelActionLabel('Tutup')
                ->modalContent(function () {

                    $filters = $this->tableFilters ?? [];

                    $activeTab = $this->activeTab ?? 'All';

                    return view('api.kerjasama', [
                        'endpoint' => url('/api/ia'),

                        'label' => 'IA',

                        'filters' => array_filter([
                            'jenis' => $activeTab !== 'All'
                                ? $activeTab
                                : null,

                            'prodi_id' => $filters['prodis']['values']
                                ?? $filters['prodis']['value']
                                ?? [],

                            'bidang_id' => $filters['bidang']['value']
                                ?? null,

                            'negara_id' => $filters['negara']['value']
                                ?? null,

                            'status' => $filters['status']['value']
                                ?? null,
                        ], function ($value) {
                            return $value !== null
                                && $value !== ''
                                && $value !== [];
                        }),
                    ]);
                }),

            /*
            |--------------------------------------------------------------------------
            | EXPORT EXCEL
            |--------------------------------------------------------------------------
            */

            Action::make('export')
                ->label('Export Excel')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('success')
                ->action(function () {

                    $query = $this->getFilteredTableQuery()
                        ->with([
                            'mitra',
                            'bidang',
                            'prodis',
                            'jenisDokumen',
                        ]);

                    return Excel::download(
                        new KerjasamaExport($query, includeEvidence: true),
                        'Data_IA.xlsx'
                    );
                }),

            /*
            |--------------------------------------------------------------------------
            | CREATE
            |--------------------------------------------------------------------------
            */

            Action::make('tambah_terpadu')
                ->label('Tambah Dokumen Baru')
                ->icon('heroicon-o-document-plus')
                ->color('primary')
                ->url(fn (): string => \App\Filament\Pages\TambahDokumenBaru::getUrl()),

            Action::make('tambah_press_release')
                ->label('Tambah Press Release')
                ->icon('heroicon-o-newspaper')
                ->color('info')
                ->url(fn (): string => \App\Filament\Pages\TambahPressRelease::getUrl()),

            Actions\CreateAction::make()
                ->label('Tambah Manual IA')
                ->color('gray')
                ->icon('heroicon-o-plus'),
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | TABS
    |--------------------------------------------------------------------------
    */

    public function getTabs(): array
    {
        return [
            'Dalam Negeri' => Tab::make()
                ->icon('heroicon-o-building-office-2')
                ->modifyQueryUsing(
                    fn (Builder $query) =>
                        $query->where('jenis', 'Dalam Negeri')
                ),

            'Luar Negeri' => Tab::make()
                ->icon('heroicon-o-globe-americas')
                ->modifyQueryUsing(
                    fn (Builder $query) =>
                        $query->where('jenis', 'Luar Negeri')
                ),

            'All' => Tab::make()
                ->icon('heroicon-o-list-bullet'),
        ];
    }

    protected function getHeaderWidgets(): array
    {
        return [
            IaResource\Widgets\IaJurusanOverview::class,
        ];
    }
}