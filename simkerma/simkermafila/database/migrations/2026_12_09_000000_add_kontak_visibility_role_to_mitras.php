<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mitra', function (Blueprint $table) {
            $table->boolean('tampilkan_kontak_mahasiswa')->default(true)->after('tampilkan_alamat');
            $table->boolean('tampilkan_kontak_dosen')->default(true)->after('tampilkan_kontak_mahasiswa');
        });
    }

    public function down(): void
    {
        Schema::table('mitra', function (Blueprint $table) {
            $table->dropColumn(['tampilkan_kontak_mahasiswa', 'tampilkan_kontak_dosen']);
        });
    }
};