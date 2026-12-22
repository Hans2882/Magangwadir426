<?php

namespace App\Filament\Resources\IaResource\Pages;

use App\Filament\Resources\IaResource;
use Carbon\Carbon;
use Filament\Resources\Pages\EditRecord;
use Filament\Actions;

class EditIa extends EditRecord
{
    protected static string $resource = IaResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make(),
        ];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        if ((int) ($data['jenis_dokumen_id'] ?? $this->record->jenis_dokumen_id ?? 4) === 9) {
            $data['link_press_release'] = $data['link_dokumen'] ?? null;
        }

        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $jenisId = (int) ($this->record->jenis_dokumen_id ?? $data['jenis_dokumen_id'] ?? 4);
        $data['jenis_dokumen_id'] = $jenisId;

        if ($jenisId === 9) {
            $url = trim((string) ($data['link_press_release'] ?? $this->record->link_dokumen ?? ''));
            if ($url !== '' && ! str_starts_with($url, 'http://') && ! str_starts_with($url, 'https://')) {
                $url = 'https://' . $url;
            }
            $data['link_dokumen'] = $url !== '' ? $url : null;
            $data['tanggal_akhir'] = null;
            if (! empty($data['tanggal_awal'])) {
                try {
                    $data['tahun'] = Carbon::parse($data['tanggal_awal'])->year;
                } catch (\Throwable $e) {}
            }
        }
        unset($data['link_press_release']);

        return $data;
    }

    protected function getRedirectUrl(): string
    {
        return $this->previousUrl ?? $this->getResource()::getUrl('index');
    }

}
