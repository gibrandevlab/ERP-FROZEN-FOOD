<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Jalankan migration.
     * Menambahkan kolom "type" pada tabel locations agar tipe lokasi stok
     * dapat dibedakan (gudang / toko / booth pameran).
     */
    public function up(): void
    {
        Schema::table('locations', function (Blueprint $table) {
            $table->string('type')->default('warehouse')->after('name')
                ->comment('Tipe lokasi: warehouse | store | booth');
        });
    }

    /**
     * Batalkan migration.
     */
    public function down(): void
    {
        Schema::table('locations', function (Blueprint $table) {
            $table->dropColumn('type');
        });
    }
};
