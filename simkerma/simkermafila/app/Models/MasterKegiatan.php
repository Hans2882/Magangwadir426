<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MasterKegiatan extends Model
{
    protected $table = 'master_kegiatan';
    protected $fillable = [
        'bidang_kerjasama',
        'bidang_unit',
        'jenis_dokumen',
    ];

    /**
     * Cache ID bidang kerjasama kategori Magang per-request.
     *
     * @var array<int>|null
     */
    protected static ?array $cachedMagangIds = null;

    /**
     * Ambil daftar ID bidang kerjasama yang termasuk kategori Magang.
     *
     * @return array<int>
     */
    public static function magangIds(): array
    {
        if (static::$cachedMagangIds !== null) {
            return static::$cachedMagangIds;
        }

        return static::$cachedMagangIds = static::query()
            ->whereRaw('LOWER(bidang_kerjasama) LIKE ?', ['%magang%'])
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }

    public static function isMagangId(mixed $bidangId): bool
    {
        if (empty($bidangId)) {
            return false;
        }

        return in_array((int) $bidangId, static::magangIds(), true);
    }
}
