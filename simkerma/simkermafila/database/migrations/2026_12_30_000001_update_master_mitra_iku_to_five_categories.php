<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::table('master_mitra_iku')->where('id', 1)->update(['kategori' => 'Industri']);
        DB::table('master_mitra_iku')->where('id', 2)->update(['kategori' => 'Lembaga Masyarakat']);
        DB::table('master_mitra_iku')->where('id', 3)->update(['kategori' => 'Lembaga Internasional']);
        DB::table('master_mitra_iku')->where('id', 4)->update(['kategori' => 'Lembaga Pemerintah']);

        DB::table('master_mitra_iku')->updateOrInsert(
            ['id' => 5],
            ['kategori' => 'Start-up', 'bobot' => 1.00]
        );
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('master_mitra_iku')->where('id', 1)->update(['kategori' => 'perusahaan swasta']);
        DB::table('master_mitra_iku')->where('id', 2)->update(['kategori' => 'lembaga/organisasi nirlaba']);
        DB::table('master_mitra_iku')->where('id', 3)->update(['kategori' => 'institusi/organisasi multilateral']);
        DB::table('master_mitra_iku')->where('id', 4)->update(['kategori' => 'instansi Pemerintah, BUMN, atau BUMD.']);

        $isReferenced = DB::table('mitra')->where('kategori_id', 5)->exists()
            || DB::table('permintaan_kerjasamas')->where('kategori_id', 5)->exists()
            || DB::table('usulan_kerjasamas')->where('usulan_kategori_id', 5)->exists();

        if (! $isReferenced) {
            DB::table('master_mitra_iku')->where('id', 5)->delete();
        }
    }
};
