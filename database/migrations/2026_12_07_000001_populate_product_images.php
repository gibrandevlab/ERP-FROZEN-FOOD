<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const PRODUCT_IMAGES = [
        'nugget-ayam-original-500g' => 'products/nugget-ayam-original-500g.jpg',
        'nugget-ayam-crispy-1kg' => 'products/nugget-ayam-crispy-1kg.jpg',
        'chicken-wings-frozen-1kg' => 'products/chicken-wings-frozen-1kg.jpg',
        'chicken-katsu-500g' => 'products/chicken-katsu-500g.jpg',
        'risoles-ragout-ayam-isi-10' => 'products/risoles-ragout-ayam-isi-10.webp',
        'sosis-sapi-500g' => 'products/sosis-sapi-500g.jpg',
        'sosis-ayam-jumbo-1kg' => 'products/sosis-ayam-jumbo-1kg.jpg',
        'bakso-sapi-halus-500g' => 'products/bakso-sapi-halus-500g.webp',
        'bakso-urat-500g' => 'products/bakso-urat-500g.jpg',
        'bakso-ikan-500g' => 'products/bakso-ikan-500g.jpg',
        'dimsum-ayam-isi-10' => 'products/dimsum-ayam-isi-10.webp',
        'dimsum-udang-isi-10' => 'products/dimsum-udang-isi-10.jpg',
        'siomay-ikan-isi-20' => 'products/siomay-ikan-isi-20.jpg',
        'otak-otak-ikan-isi-10' => 'products/otak-otak-ikan-isi-10.jpg',
        'udang-kupas-500g' => 'products/udang-kupas-500g.jpg',
        'tempura-udang-isi-10' => 'products/tempura-udang-isi-10.png',
        'kentang-goreng-shoestring-1kg' => 'products/kentang-goreng-shoestring-1kg.png',
        'kentang-wedges-1kg' => 'products/kentang-wedges-1kg.webp',
        'cireng-isi-ayam-pedas-isi-20' => 'products/cireng-isi-ayam-pedas-isi-20.jpg',
        'cheese-roll-isi-10' => 'products/cheese-roll-isi-10.jpg',
        'daging-sapi-slice-500g' => 'products/daging-sapi-slice-500g.jpg',
        'fillet-dada-ayam-1kg' => 'products/fillet-dada-ayam-1kg.jpg',
    ];

    public function up(): void
    {
        foreach (self::PRODUCT_IMAGES as $slug => $imagePath) {
            DB::table('products')
                ->where('slug', $slug)
                ->where(function ($query) {
                    $query->whereNull('image')->orWhere('image', '');
                })
                ->update(['image' => $imagePath]);
        }
    }

    public function down(): void
    {
        foreach (self::PRODUCT_IMAGES as $slug => $imagePath) {
            DB::table('products')
                ->where('slug', $slug)
                ->where('image', $imagePath)
                ->update(['image' => null]);
        }
    }
};
