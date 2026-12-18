<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('kerjasama', 'tampilkan_di_landing_page')) {
            Schema::table('kerjasama', function (Blueprint $table): void {
                $table->boolean('tampilkan_di_landing_page')
                    ->default(true)
                    ->after('status_workflow');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('kerjasama', 'tampilkan_di_landing_page')) {
            Schema::table('kerjasama', function (Blueprint $table): void {
                $table->dropColumn('tampilkan_di_landing_page');
            });
        }
    }
};
