<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('kerjasama', 'link_laporan_kegiatan')) {
            return;
        }

        if (Schema::hasColumn('kerjasama', 'bukti_kegiatan')) {
            DB::table('kerjasama')
                ->whereNotNull('link_laporan_kegiatan')
                ->whereRaw("TRIM(link_laporan_kegiatan) <> ''")
                ->where(function ($query): void {
                    $query->whereNull('bukti_kegiatan')
                        ->orWhereRaw("TRIM(bukti_kegiatan) = ''");
                })
                ->update([
                    'bukti_kegiatan' => DB::raw('link_laporan_kegiatan'),
                ]);
        }

        Schema::table('kerjasama', function (Blueprint $table): void {
            $table->dropColumn('link_laporan_kegiatan');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('kerjasama', 'link_laporan_kegiatan')) {
            Schema::table('kerjasama', function (Blueprint $table): void {
                $table->string('link_laporan_kegiatan', 500)->nullable()->after('bukti_kegiatan');
            });
        }
    }
};
