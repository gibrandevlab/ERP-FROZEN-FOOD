<?php

namespace Database\Seeders;

use App\Models\Location;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Menambahkan lokasi bertipe "booth" (Booth Pameran) untuk ERP KULKAS.
 *
 * Jalankan: php artisan db:seed --class=LocationBoothSeeder
 *
 * Aman dijalankan berulang: memakai updateOrCreate berdasarkan nama,
 * sehingga tidak menggandakan baris yang sama.
 */
class LocationBoothSeeder extends Seeder
{
    public function run(): void
    {
        $adminId = User::query()->orderBy('id')->value('id');

        Location::updateOrCreate(
            ['name' => 'Booth Pameran'],
            [
                'type' => 'booth',
                'description' => 'Booth pameran / event untuk penjualan di lokasi acara',
                'is_active' => true,
                'user_id' => $adminId,
            ]
        );

        // Lengkapi tipe lokasi bawaan agar kolom "type" konsisten.
        Location::where('name', 'Gudang Utama')->whereNull('type')->update(['type' => 'warehouse']);
        Location::where('name', 'Freezer Toko')->whereNull('type')->update(['type' => 'store']);
        Location::where('name', 'Cold Storage Cadangan')->whereNull('type')->update(['type' => 'warehouse']);
    }
}
