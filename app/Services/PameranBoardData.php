<?php

namespace App\Services;

use App\Models\Ledger;
use App\Models\Location;
use App\Models\Product;
use App\Models\Stock;
use Throwable;

/**
 * Data ringkas (READ-ONLY) untuk papan-papan di booth 3D:
 * kulkas (gudang), tablet stok booth, dan totem laba/rugi.
 * Jika query gagal, mengembalikan data kosong supaya halaman 3D tetap tampil.
 */
class PameranBoardData
{
    public function all(): array
    {
        return [
            'coldBoard' => $this->locationBoard('warehouse', 'Gudang Utama'),
            'boothBoard' => $this->locationBoard('booth', 'Booth Pameran'),
            'financeBoard' => $this->finance(),
            'locationBoards' => $this->locationBoards(),
            'productGallery' => $this->productGallery(),
        ];
    }

    private function locationBoard(string $type, string $fallbackName): array
    {
        $empty = ['name' => $fallbackName, 'total' => 0, 'productCount' => 0, 'items' => []];

        try {
            $location = Location::where('is_active', true)->where('type', $type)->orderBy('id')->first();
            if (! $location) {
                return $empty;
            }

            return $this->boardForLocation($location);
        } catch (Throwable $e) {
            report($e);

            return $empty;
        }
    }

    /**
     * Ringkasan stok satu lokasi (dipakai board tunggal maupun daftar bergilir).
     */
    private function boardForLocation(Location $location): array
    {
        $stocks = Stock::with('product')
            ->where('location_id', $location->id)
            ->where('quantity', '>', 0)
            ->orderByDesc('quantity')
            ->get();

        return [
            'name' => $location->name,
            'total' => (int) $stocks->sum('quantity'),
            'productCount' => $stocks->count(),
            'items' => $stocks->take(6)->map(fn ($s) => [
                'name' => $s->product?->name ?? '—',
                'qty' => (int) $s->quantity,
                'unit' => $s->product?->unit ?? '',
            ])->values()->all(),
        ];
    }

    /**
     * Daftar ringkasan stok untuk SEMUA lokasi aktif — dipakai tablet "Stok Booth"
     * yang bergilir menampilkan tiap lokasi beberapa detik sekali.
     */
    private function locationBoards(): array
    {
        try {
            return Location::where('is_active', true)->orderBy('id')->get()
                ->map(fn (Location $loc) => $this->boardForLocation($loc))
                ->values()->all();
        } catch (Throwable $e) {
            report($e);

            return [];
        }
    }

    /**
     * Galeri foto produk untuk kotak-kotak di dalam kulkas 3D.
     * Diambil dari produk yang punya stok di lokasi bertipe "warehouse".
     */
    private function productGallery(int $limit = 18): array
    {
        try {
            $warehouseIds = Location::where('type', 'warehouse')->pluck('id');

            $productIds = Stock::whereIn('location_id', $warehouseIds)
                ->where('quantity', '>', 0)
                ->distinct()
                ->pluck('product_id');

            $totals = Stock::whereIn('product_id', $productIds)
                ->selectRaw('product_id, SUM(quantity) as total')
                ->groupBy('product_id')
                ->pluck('total', 'product_id');

            return Product::with('category')
                ->whereIn('id', $productIds)
                ->whereNotNull('image')
                ->orderBy('name')
                ->limit($limit)
                ->get()
                ->map(fn (Product $p) => [
                    'name' => $p->name,
                    'category' => $p->category?->name,
                    'image' => asset('storage/'.ltrim($p->image, '/')),
                    'qty' => (int) ($totals[$p->id] ?? 0),
                    'unit' => $p->unit,
                ])
                ->values()->all();
        } catch (Throwable $e) {
            report($e);

            return [];
        }
    }

    private function finance(): array
    {
        $year = now()->year;
        $income = array_fill(1, 12, 0.0);
        $expense = array_fill(1, 12, 0.0);

        try {
            $in = Ledger::income()->whereYear('date', $year)
                ->selectRaw('MONTH(date) as m, SUM(amount) as total')->groupBy('m')->get();
            foreach ($in as $row) {
                $income[(int) $row->m] = (float) $row->total;
            }

            $out = Ledger::expense()->whereYear('date', $year)
                ->selectRaw('MONTH(date) as m, SUM(amount) as total')->groupBy('m')->get();
            foreach ($out as $row) {
                $expense[(int) $row->m] = (float) $row->total;
            }
        } catch (Throwable $e) {
            report($e);
        }

        $months = [];
        for ($m = 1; $m <= 12; $m++) {
            $months[] = ['income' => $income[$m], 'expense' => $expense[$m]];
        }

        $totalIncome = array_sum($income);
        $totalExpense = array_sum($expense);

        return [
            'year' => $year,
            'income' => $totalIncome,
            'expense' => $totalExpense,
            'net' => $totalIncome - $totalExpense,
            'months' => $months,
        ];
    }
}
