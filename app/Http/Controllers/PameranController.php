<?php

namespace App\Http\Controllers;

use App\Models\Ledger;
use App\Models\LedgerItem;
use App\Models\Location;
use App\Models\Product;
use App\Models\Stock;
use App\Services\ForecastService;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * PameranController — sumber data READ-ONLY untuk halaman publik `/pameran`.
 *
 * Halaman `/pameran` (Virtual Space 3D) dapat diakses tanpa login, sehingga
 * semua modul yang di-iframe (Katalog, Info Booth, Stok per Lokasi, Riwayat
 * Transfer, Stok Menipis, Laba/Rugi, dan Detail Produk) tidak boleh memakai
 * middleware `auth`/RBAC.
 *
 * Karena itu controller ini SENGAJA:
 *   - tidak memakai middleware auth maupun otorisasi RBAC;
 *   - hanya menjalankan query baca (SELECT) — tidak ada aksi tulis;
 *   - hanya mengembalikan data yang aman ditampilkan ke publik.
 */
class PameranController extends Controller
{
    /**
     * Nomor WhatsApp booth untuk tombol di halaman Info (format internasional,
     * tanpa +, contoh: '6281234567890'). Kosongkan untuk menyembunyikan tombol.
     */
    private const WHATSAPP = '';

    /**
     * Daftar lokasi aktif (dipakai untuk tab/selector read-only).
     */
    private function activeLocations(): Collection
    {
        return Location::where('is_active', true)->orderBy('name')->get();
    }

    /**
     * Ubah parameter `?lokasi=` menjadi model Location.
     *
     * Mendukung beberapa bentuk agar tautan booth tetap hidup:
     *   - id numerik          → ?lokasi=3
     *   - tipe lokasi         → ?lokasi=booth (alias: gudang → warehouse, toko → store)
     *   - slug nama lokasi    → ?lokasi=booth-pameran
     *
     * Bila tidak ada yang cocok, default ke lokasi ber-tipe "booth",
     * lalu lokasi aktif pertama.
     */
    private function resolveLocation(?string $param, Collection $locations): ?Location
    {
        $param = trim((string) $param);

        if ($param !== '' && $locations->isNotEmpty()) {
            $alias = ['gudang' => 'warehouse', 'toko' => 'store'][$param] ?? $param;

            $found = $locations->firstWhere('id', (int) $param)
                ?? $locations->firstWhere('type', $alias)
                ?? $locations->first(fn (Location $loc) => Str::slug($loc->name) === Str::slug($param));

            if ($found) {
                return $found;
            }
        }

        return $locations->firstWhere('type', 'booth') ?? $locations->first();
    }

    /**
     * Katalog Produk — semua produk aktif, dikelompokkan per kategori.
     * Dipakai tablet "Katalog" di booth 3D.
     */
    public function katalog()
    {
        $stokPerProduk = Stock::selectRaw('product_id, SUM(quantity) as total')
            ->groupBy('product_id')
            ->pluck('total', 'product_id');

        $groups = Product::with('category')
            ->where('is_active', true)
            ->orderBy('name')
            ->get()
            ->groupBy(fn (Product $p) => $p->category?->name ?? 'Lainnya')
            ->sortKeys();

        return view('pameran.katalog', [
            'groups' => $groups,
            'stokPerProduk' => $stokPerProduk,
            'totalProduk' => $groups->sum(fn ($g) => $g->count()),
        ]);
    }

    /**
     * Info Booth & Kontak — dipakai standee "-20°C" di counter.
     */
    public function info()
    {
        $locations = $this->activeLocations();

        $totals = Stock::selectRaw('location_id, SUM(quantity) as total, COUNT(*) as produk')
            ->where('quantity', '>', 0)
            ->groupBy('location_id')
            ->get()
            ->keyBy('location_id');

        return view('pameran.info', [
            'locations' => $locations,
            'totals' => $totals,
            'wa' => preg_replace('/\D+/', '', self::WHATSAPP),
        ]);
    }

    /**
     * Stok per Lokasi — isi lokasi + mutasi terbaru di lokasi tersebut.
     * Dipakai modul: "Stok Lokasi", "Stok Booth", "Cold Storage (Kulkas)".
     */
    public function stokLokasi(Request $request)
    {
        $locations = $this->activeLocations();
        $selected = $this->resolveLocation($request->query('lokasi'), $locations);

        $stocks = collect();
        $movements = collect();

        if ($selected) {
            $stocks = Stock::with('product.category')
                ->where('location_id', $selected->id)
                ->where('quantity', '>', 0)
                ->orderBy('product_id')
                ->get();

            $movements = LedgerItem::with(['ledger', 'product'])
                ->where('location_id', $selected->id)
                ->whereHas('ledger', fn ($query) => $query->whereNull('deleted_at'))
                ->latest('id')
                ->limit(30)
                ->get();
        }

        return view('pameran.stok-lokasi', [
            'locations' => $locations,
            'selected' => $selected,
            'stocks' => $stocks,
            'movements' => $movements,
        ]);
    }

    /**
     * Riwayat Transfer / Mutasi Stok (masuk & keluar) — gabungan ledger lama
     * dan ledger_items baru, read-only.
     */
    public function riwayatTransfer()
    {
        $movements = Ledger::with(['product', 'location', 'items.location'])
            ->where(fn ($query) => $query->whereNotNull('stock_movement')->orWhereHas('items'))
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        $totalMasuk = (int) Ledger::where('stock_movement', 'in')->sum('quantity')
            + (int) LedgerItem::whereHas('ledger', fn ($query) => $query->where('type', 'expense'))->sum('quantity');

        $totalKeluar = (int) Ledger::where('stock_movement', 'out')->sum('quantity')
            + (int) LedgerItem::whereHas('ledger', fn ($query) => $query->where('type', 'income'))->sum('quantity');

        return view('pameran.riwayat-transfer', compact('movements', 'totalMasuk', 'totalKeluar'));
    }

    /**
     * Stok Menipis — hasil peramalan ForecastService (read-only), diurutkan
     * dari status paling mendesak.
     */
    public function stokMenipis()
    {
        $forecast = (new ForecastService)->run(30, 90);

        $rows = collect($forecast['results'])
            ->sortBy(fn (array $row) => match ($row['status']) {
                'kritis' => 0,
                'perhatian' => 1,
                'aman' => 2,
                default => 3,
            })
            ->take(50)
            ->values();

        return view('pameran.stok-menipis', [
            'rows' => $rows,
            'summary' => $forecast['summary'],
        ]);
    }

    /**
     * Laba / Rugi — rekapitulasi arus kas masuk, keluar, dan laba bersih per
     * bulan untuk satu tahun anggaran.
     */
    public function labaRugi(Request $request)
    {
        $tahun = (int) ($request->query('tahun') ?: now()->year);
        $tahun = max(now()->year - 5, min(now()->year, $tahun));

        $namaBulan = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

        $rows = [];
        $totalIncome = 0.0;
        $totalExpense = 0.0;

        for ($m = 1; $m <= 12; $m++) {
            $bulan = sprintf('%04d-%02d', $tahun, $m);

            $income = (float) Ledger::income()->whereRaw("DATE_FORMAT(date, '%Y-%m') = ?", [$bulan])->sum('amount');
            $expense = (float) Ledger::expense()->whereRaw("DATE_FORMAT(date, '%Y-%m') = ?", [$bulan])->sum('amount');

            $totalIncome += $income;
            $totalExpense += $expense;

            $rows[] = [
                'bulan' => $namaBulan[$m - 1],
                'income' => $income,
                'expense' => $expense,
                'laba' => $income - $expense,
            ];
        }

        return view('pameran.laba-rugi', [
            'tahun' => $tahun,
            'rows' => $rows,
            'totalIncome' => $totalIncome,
            'totalExpense' => $totalExpense,
            'totalLaba' => $totalIncome - $totalExpense,
            'tahunTersedia' => range(now()->year, now()->year - 5),
        ]);
    }

    /**
     * Detail Produk (read-only) — dipakai frame produk unggulan di booth 3D.
     * Informasi modal/HPP tidak ditampilkan (bersifat internal).
     */
    public function produk(string $slug)
    {
        $product = Product::with('category')->where('slug', $slug)->firstOrFail();

        $stocks = Stock::with('location')
            ->where('product_id', $product->id)
            ->where('quantity', '>', 0)
            ->orderByDesc('quantity')
            ->get();

        return view('pameran.produk', [
            'product' => $product,
            'stocks' => $stocks,
            'total' => (int) $stocks->sum('quantity'),
        ]);
    }
}
