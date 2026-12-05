<?php

use App\Models\{Product, Ledger, PurchaseRequest};
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('layouts.app')] class extends Component {
    public int $totalProduk = 0;
    public int $stokMenipis = 0;
    public string $totalPemasukan = '0';
    public string $totalPengeluaran = '0';
    public string $labaKotor = '0';
    public bool $labaPositif = true;
    public string $sapaan = '';
    public string $search = '';

    // Data Baru
    public string $piutang = '0';
    public string $utang = '0';
    public int $prPending = 0;
    public array $chartData = [];
    public float $maxChartVal = 1;
    public array $lowStockProducts = [];
    public array $recentTransactions = [];

    public function mount(): void
    {
        $jam = now('Asia/Jakarta')->hour;
        $this->sapaan = match (true) {
            $jam < 11 => 'Selamat Pagi',
            $jam < 15 => 'Selamat Siang',
            $jam < 18 => 'Selamat Sore',
            default => 'Selamat Malam',
        };

        $bulanIni = now('Asia/Jakarta')->format('Y-m');

        // 1. KPI Stok
        $this->totalProduk = Product::where('is_active', true)->count();
        $spkResults = app(\App\Services\SpkService::class)->run()['results'] ?? [];
        $this->stokMenipis = collect($spkResults)
            ->where('priority', '!=', 'aman')
            ->count();

        // 2. KPI Keuangan Bulan Ini
        $pemasukan = Ledger::income()
            ->whereRaw("DATE_FORMAT(date, '%Y-%m') = ?", [$bulanIni])
            ->sum('amount');
        $pengeluaran = Ledger::expense()
            ->whereRaw("DATE_FORMAT(date, '%Y-%m') = ?", [$bulanIni])
            ->sum('amount');
        $laba = $pemasukan - $pengeluaran;

        $this->labaPositif = $laba >= 0;
        $this->totalPemasukan = number_format($pemasukan, 0, ',', '.');
        $this->totalPengeluaran = number_format($pengeluaran, 0, ',', '.');
        $this->labaKotor = number_format(abs($laba), 0, ',', '.');

        // 3. KPI Piutang & Utang (Semua yang belum lunas)
        $piutangAmount = Ledger::receivables()->sum('amount');
        $utangAmount = Ledger::payables()->sum('amount');
        $this->piutang = number_format($piutangAmount, 0, ',', '.');
        $this->utang = number_format($utangAmount, 0, ',', '.');

        // 4. KPI Purchase Request Pending
        $this->prPending = PurchaseRequest::pending()->count();

        // 5. Chart Arus Kas 6 Bulan Terakhir (1 query agregasi hemat)
        $sixMonthsAgo = now('Asia/Jakarta')->subMonths(5)->startOfMonth()->format('Y-m-d');
        $monthlyTotals = Ledger::where('payment_status', 'paid')
            ->whereDate('date', '>=', $sixMonthsAgo)
            ->selectRaw("DATE_FORMAT(date, '%Y-%m') as ym, type, SUM(amount) as total")
            ->groupBy('ym', 'type')
            ->get();

        $namaBulan = [1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agu', 9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des'];

        $this->chartData = collect(range(5, 0))->map(function ($i) use ($monthlyTotals, $namaBulan) {
            $dt = now('Asia/Jakarta')->subMonths($i);
            $ym = $dt->format('Y-m');
            $inc = (float) ($monthlyTotals->first(fn($r) => $r->ym === $ym && $r->type === 'income')?->total ?? 0);
            $exp = (float) ($monthlyTotals->first(fn($r) => $r->ym === $ym && $r->type === 'expense')?->total ?? 0);

            return [
                'ym'      => $ym,
                'label'   => $namaBulan[(int) $dt->format('n')],
                'income'  => $inc,
                'expense' => $exp,
            ];
        })->values()->toArray();

        // Cari nilai tertinggi untuk skala bar chart (minimal 1 agar tidak divide by zero)
        $maxVal = 0;
        foreach ($this->chartData as $cd) {
            if ($cd['income'] > $maxVal) $maxVal = $cd['income'];
            if ($cd['expense'] > $maxVal) $maxVal = $cd['expense'];
        }
        $this->maxChartVal = $maxVal > 0 ? (float) $maxVal : 1.0;

        // 6. Top 5 Stok Paling Kritis (Query langsung dengan limit 5)
        $this->lowStockProducts = Product::where('is_active', true)
            ->select(['id', 'name', 'slug', 'min_stock', 'unit'])
            ->withSum('stocks', 'quantity')
            ->orderBy('stocks_sum_quantity', 'asc')
            ->take(5)
            ->get()
            ->map(fn($p) => [
                'name'      => $p->name,
                'slug'      => $p->slug,
                'stok'      => (int) ($p->stocks_sum_quantity ?? 0),
                'min_stok'  => (int) ($p->min_stock ?? 10),
                'unit'      => $p->unit ?? 'pcs',
            ])
            ->toArray();

        // 7. 5 Transaksi Terakhir (Query 5 record terakhir)
        $this->recentTransactions = Ledger::latest('date')
            ->latest('id')
            ->take(5)
            ->get(['id', 'title', 'amount', 'type', 'date', 'slug'])
            ->map(fn($l) => [
                'title'  => $l->title,
                'amount' => number_format($l->amount, 0, ',', '.'),
                'type'   => $l->type,
                'date'   => $l->date ? $l->date->translatedFormat('d M Y') : '-',
                'slug'   => $l->slug,
            ])
            ->toArray();
    }
}; ?>

<div x-data="{ loaded: false }" x-init="setTimeout(() => loaded = true, 120)" class="space-y-7">

    {{-- ── Wave Animation Style ────────────────────────────────────────── --}}
    <style>
        @keyframes wave {
            0%, 100% { transform: rotate(0deg); }
            20% { transform: rotate(14deg); }
            40% { transform: rotate(-8deg); }
            60% { transform: rotate(14deg); }
            80% { transform: rotate(-4deg); }
        }
        .animate-wave {
            display: inline-block;
            transform-origin: 70% 70%;
            animation: wave 2.2s infinite;
        }
    </style>

    {{-- ── HEADER & SEARCH BAR (FIXED FLEX CONTAINER) ───────────────────── --}}
    <div class="relative overflow-hidden rounded-lg border border-[#17343d] bg-gradient-to-r from-[#17343d] via-[#1d3d45] to-[#244e49] px-5 py-5 sm:px-7 sm:py-6 shadow-none flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">

        {{-- Greeting & Name --}}
        <div>
            <p class="text-[11px] font-extrabold text-[#b7d4ce] uppercase tracking-[0.18em]">{{ $sapaan }},</p>
            <h1 class="flex flex-wrap items-center gap-2 text-2xl sm:text-3xl font-extrabold text-white tracking-tight mt-1">
                <span>{{ auth()->user()->name ?? 'Pengguna' }}</span>
                <span class="animate-wave text-2xl">👋</span>
            </h1>
            <p class="text-xs sm:text-sm font-medium text-white/65 mt-1 max-w-xl">Berikut adalah ringkasan data inventaris Anda hari ini.</p>
        </div>

        {{-- Search Bar & Date Indicator --}}
        <div class="flex items-center gap-3 w-full lg:w-auto">
            {{-- Global Search Bar --}}
            <div class="relative flex-1 lg:w-72">
                <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-[#71817f]">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                    </svg>
                </div>
                <input type="text" wire:model.live="search" placeholder="Cari menu, produk, atau informasi..."
                       class="w-full pl-10 pr-4 py-2.5 bg-white border border-[#dce1de] rounded-lg text-xs font-medium focus:ring-2 focus:ring-[#527c70]/25 focus:border-[#527c70] transition-all shadow-none placeholder:text-[#71817f]">
            </div>

            {{-- Date Card --}}
            <div class="hidden sm:flex items-center gap-3 rounded-md bg-white/10 px-4 py-2 border border-white/15 shadow-none shrink-0">
                <div class="flex h-9 w-9 items-center justify-center rounded-md bg-white/10 text-[#b7d4ce]">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 002-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                    </svg>
                </div>
                <div class="text-right sm:text-left">
                    <p class="text-xs font-bold text-white">{{ now('Asia/Jakarta')->isoFormat('D MMMM Y') }}</p>
                    <p class="text-[10px] font-semibold text-white/60">Ringkasan bulan ini</p>
                </div>
            </div>
        </div>
    </div>

    {{-- ── SKELETON LOADING STATE ─────────────────────────────────────── --}}
    <div x-show="!loaded" class="space-y-6" x-cloak>
        {{-- Row 1 & 2 Skeleton --}}
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
            @for ($i = 0; $i < 8; $i++)
                <div class="bg-white rounded-lg p-5 shadow-none border border-[#e6eae7] animate-pulse">
                    <div class="flex items-center justify-between mb-3">
                        <div class="h-3 bg-[#dce1de] rounded w-24"></div>
                        <div class="w-9 h-9 bg-[#e6eae7] rounded-md"></div>
                    </div>
                    <div class="h-7 bg-[#dce1de] rounded-lg w-20 mb-2"></div>
                    <div class="h-4 bg-[#e6eae7] rounded-full w-full mt-3"></div>
                </div>
            @endfor
        </div>

        {{-- Chart & Stok Kritis Skeleton --}}
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
            <div class="lg:col-span-7 bg-white rounded-lg p-5 border border-[#e6eae7] animate-pulse h-64 flex flex-col justify-between">
                <div class="h-4 bg-[#dce1de] rounded w-44"></div>
                <div class="h-36 bg-[#f0f3f1] rounded-md w-full"></div>
            </div>
            <div class="lg:col-span-5 bg-white rounded-lg p-5 border border-[#e6eae7] animate-pulse h-64 flex flex-col justify-between">
                <div class="h-4 bg-[#dce1de] rounded w-36"></div>
                <div class="space-y-2">
                    <div class="h-8 bg-[#f0f3f1] rounded w-full"></div>
                    <div class="h-8 bg-[#f0f3f1] rounded w-full"></div>
                    <div class="h-8 bg-[#f0f3f1] rounded w-full"></div>
                </div>
            </div>
        </div>
    </div>

    {{-- ── ACTUAL CONTENT ─────────────────────────────────────────────── --}}
    <div x-show="loaded" x-transition:enter="transition ease-out duration-300" x-transition:enter-start="opacity-0 translate-y-1" x-transition:enter-end="opacity-100 translate-y-0" class="space-y-7">

        {{-- ── KPI STATISTIC CARDS (ROW 1: Stok & Arus Kas Bulan Ini) ─────── --}}
        <div class="grid grid-cols-2 xl:grid-cols-4 gap-3.5 sm:gap-4">

            {{-- 1. Produk Aktif --}}
            <a href="{{ route('stok.index') }}" wire:navigate @click="playClick()"
               class="bg-white rounded-lg border border-[#dce1de]/80 p-4 sm:p-5 shadow-none hover:shadow-none hover:border-[#c8d0cc] transition-all group flex flex-col justify-between relative overflow-hidden">
                <div class="flex items-start justify-between gap-2">
                    <div>
                        <span class="text-xs font-bold text-[#64747a]">Produk Aktif</span>
                        <div class="mt-2 flex items-baseline gap-1">
                            <span class="text-2xl sm:text-3xl font-extrabold text-[#344950] tracking-tight">{{ $totalProduk }}</span>
                            <svg class="w-4 h-4 text-[#527c70] opacity-0 group-hover:opacity-100 group-hover:translate-x-1 transition-all" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M14 5l7 7m0 0l-7 7m7-7H3"/></svg>
                        </div>
                    </div>
                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-md bg-[#e8efeb] text-[#315b50] group-hover:bg-[#244e49] group-hover:text-white transition-colors">
                        <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/></svg>
                    </div>
                </div>
                {{-- Sparkline Chart --}}
                <div class="mt-3 pt-2 border-t border-[#e6eae7] flex items-center justify-between">
                    <span class="text-[10px] font-semibold text-[#71817f]">Total terdaftar</span>
                    <svg class="w-16 h-5 text-[#527c70]" fill="none" stroke="currentColor" viewBox="0 0 100 30">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M0 25 Q25 10 50 20 T100 5"/>
                    </svg>
                </div>
            </a>

            {{-- 2. Stok Menipis --}}
            <a href="{{ route('stok.index') }}" wire:navigate @click="playClick()"
               class="bg-white rounded-lg border p-4 sm:p-5 shadow-none hover:shadow-none transition-all group flex flex-col justify-between relative overflow-hidden {{ $stokMenipis > 0 ? 'border-[#cdb78c] bg-[#f7f1e4]/20 hover:border-[#b99f6e]' : 'border-[#dce1de]/80 hover:border-[#ddcba7]' }}">
                <div class="flex items-start justify-between gap-2">
                    <div>
                        <span class="text-xs font-bold {{ $stokMenipis > 0 ? 'text-[#6f5526]' : 'text-[#64747a]' }}">Stok Menipis</span>
                        <div class="mt-2 flex items-baseline gap-2">
                            <span class="text-2xl sm:text-3xl font-extrabold tracking-tight {{ $stokMenipis > 0 ? 'text-[#8a6a2f]' : 'text-[#344950]' }}">{{ $stokMenipis }}</span>
                            <svg class="w-4 h-4 text-[#a3854f] opacity-0 group-hover:opacity-100 group-hover:translate-x-1 transition-all" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M14 5l7 7m0 0l-7 7m7-7H3"/></svg>
                        </div>
                    </div>
                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-md {{ $stokMenipis > 0 ? 'bg-[#ebdfc6] text-[#8a6a2f]' : 'bg-[#e6eae7] text-[#71817f]' }} group-hover:bg-[#a3854f] group-hover:text-white transition-colors">
                        <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                    </div>
                </div>
                {{-- Sparkline Chart --}}
                <div class="mt-3 pt-2 border-t border-[#e6eae7] flex items-center justify-between">
                    <span class="text-[10px] font-semibold {{ $stokMenipis > 0 ? 'text-[#8a6a2f]' : 'text-[#71817f]' }}">{{ $stokMenipis > 0 ? 'Perlu Restock • Cek Prioritas' : 'Stok Aman' }}</span>
                    <svg class="w-16 h-5 text-[#a3854f]" fill="none" stroke="currentColor" viewBox="0 0 100 30">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M0 20 Q30 5 60 25 T100 15"/>
                    </svg>
                </div>
            </a>

            {{-- 3. Pemasukan --}}
            <a href="{{ route('pembukuan.index') }}" wire:navigate @click="playClick()"
               class="bg-white rounded-lg border border-[#dce1de]/80 p-4 sm:p-5 shadow-none hover:shadow-none hover:border-[#c9dad3] transition-all group flex flex-col justify-between relative overflow-hidden">
                <div class="flex items-start justify-between gap-2">
                    <div>
                        <span class="text-xs font-bold text-[#64747a]">Pemasukan Bulan Ini</span>
                        <div class="mt-2 flex items-baseline gap-1">
                            <span class="text-xl sm:text-2xl font-extrabold text-[#2f6b5c] tracking-tight">Rp {{ $totalPemasukan }}</span>
                        </div>
                    </div>
                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-md bg-[#e8efeb] text-[#2f6b5c] group-hover:bg-[#2f6b5c] group-hover:text-white transition-colors">
                        <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 10l7-7m0 0l7 7m-7-7v18"/></svg>
                    </div>
                </div>
                {{-- Sparkline Chart --}}
                <div class="mt-3 pt-2 border-t border-[#e6eae7] flex items-center justify-between">
                    <span class="text-[10px] font-semibold text-[#2f6b5c]">Arus Kas Masuk</span>
                    <svg class="w-16 h-5 text-[#527c70]" fill="none" stroke="currentColor" viewBox="0 0 100 30">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M0 28 L20 18 L40 22 L70 8 L100 3"/>
                    </svg>
                </div>
            </a>

            {{-- 4. Laba Kotor --}}
            <a href="{{ route('pembukuan.ringkasan') }}" wire:navigate @click="playClick()"
               class="bg-white rounded-lg border border-[#dce1de]/80 p-4 sm:p-5 shadow-none hover:shadow-none hover:border-[#d5dce1] transition-all group flex flex-col justify-between relative overflow-hidden">
                <div class="flex items-start justify-between gap-2">
                    <div>
                        <span class="text-xs font-bold text-[#64747a]">Laba Kotor Bulan Ini</span>
                        <div class="mt-2 flex items-baseline gap-1">
                            <span class="text-xl sm:text-2xl font-extrabold tracking-tight {{ $labaPositif ? 'text-[#3f4c59]' : 'text-[#8f4a4a]' }}">
                                {{ $labaPositif ? '' : '-' }}Rp {{ $labaKotor }}
                            </span>
                        </div>
                    </div>
                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-md {{ $labaPositif ? 'bg-[#edf0f2] text-[#4b5b6b]' : 'bg-[#f7eceb] text-[#8f4a4a]' }} group-hover:bg-[#4b5b6b] group-hover:text-white transition-colors">
                        <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/></svg>
                    </div>
                </div>
                {{-- Sparkline Chart --}}
                <div class="mt-3 pt-2 border-t border-[#e6eae7] flex items-center justify-between">
                    <span class="text-[10px] font-semibold text-[#4b5b6b]">Estimasi Keuntungan</span>
                    <svg class="w-16 h-5 text-[#5d6b79]" fill="none" stroke="currentColor" viewBox="0 0 100 30">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M0 25 C30 25, 40 10, 70 15 T100 2"/>
                    </svg>
                </div>
            </a>

        </div>

        {{-- ── KPI STATISTIC CARDS (ROW 2: Pengeluaran, Piutang, Utang, PR) ── --}}
        <div class="grid grid-cols-2 xl:grid-cols-4 gap-3.5 sm:gap-4">

            {{-- 5. Pengeluaran Bulan Ini --}}
            <a href="{{ route('pembukuan.index') }}" wire:navigate @click="playClick()"
               class="bg-white rounded-lg border border-[#dce1de]/80 p-4 sm:p-5 shadow-none hover:shadow-none hover:border-[#e8bebe] transition-all group flex flex-col justify-between relative overflow-hidden">
                <div class="flex items-start justify-between gap-2">
                    <div>
                        <span class="text-xs font-bold text-[#64747a]">Pengeluaran Bulan Ini</span>
                        <div class="mt-2 flex items-baseline gap-1">
                            <span class="text-xl sm:text-2xl font-extrabold text-[#b85d5d] tracking-tight">Rp {{ $totalPengeluaran }}</span>
                        </div>
                    </div>
                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-md bg-[#fbeeed] text-[#b85d5d] group-hover:bg-[#b85d5d] group-hover:text-white transition-colors">
                        <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 14l-7 7m0 0l-7-7m7 7V3"/></svg>
                    </div>
                </div>
                <div class="mt-3 pt-2 border-t border-[#e6eae7] flex items-center justify-between">
                    <span class="text-[10px] font-semibold text-[#b85d5d]">Arus Kas Keluar</span>
                    <svg class="w-16 h-5 text-[#b85d5d]" fill="none" stroke="currentColor" viewBox="0 0 100 30">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M0 10 L30 20 L60 15 L100 28"/>
                    </svg>
                </div>
            </a>

            {{-- 6. Piutang (Tagihan ke Pelanggan) --}}
            <a href="{{ route('pembukuan.index') }}" wire:navigate @click="playClick()"
               class="bg-white rounded-lg border border-[#dce1de]/80 p-4 sm:p-5 shadow-none hover:shadow-none hover:border-[#b8d2db] transition-all group flex flex-col justify-between relative overflow-hidden">
                <div class="flex items-start justify-between gap-2">
                    <div>
                        <span class="text-xs font-bold text-[#64747a]">Piutang Belum Lunas</span>
                        <div class="mt-2 flex items-baseline gap-1">
                            <span class="text-xl sm:text-2xl font-extrabold text-[#285866] tracking-tight">Rp {{ $piutang }}</span>
                        </div>
                    </div>
                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-md bg-[#e6eff2] text-[#285866] group-hover:bg-[#285866] group-hover:text-white transition-colors">
                        <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                    </div>
                </div>
                <div class="mt-3 pt-2 border-t border-[#e6eae7] flex items-center justify-between">
                    <span class="text-[10px] font-semibold text-[#285866]">Tagihan ke Pelanggan</span>
                    <span class="text-[10px] font-bold text-[#71817f]">Unpaid Income</span>
                </div>
            </a>

            {{-- 7. Utang (Kewajiban ke Supplier) --}}
            <a href="{{ route('pembukuan.index') }}" wire:navigate @click="playClick()"
               class="bg-white rounded-lg border border-[#dce1de]/80 p-4 sm:p-5 shadow-none hover:shadow-none hover:border-[#e6d6b8] transition-all group flex flex-col justify-between relative overflow-hidden">
                <div class="flex items-start justify-between gap-2">
                    <div>
                        <span class="text-xs font-bold text-[#64747a]">Utang Belum Lunas</span>
                        <div class="mt-2 flex items-baseline gap-1">
                            <span class="text-xl sm:text-2xl font-extrabold text-[#8a6a2f] tracking-tight">Rp {{ $utang }}</span>
                        </div>
                    </div>
                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-md bg-[#fbf4e8] text-[#8a6a2f] group-hover:bg-[#8a6a2f] group-hover:text-white transition-colors">
                        <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    </div>
                </div>
                <div class="mt-3 pt-2 border-t border-[#e6eae7] flex items-center justify-between">
                    <span class="text-[10px] font-semibold text-[#8a6a2f]">Kewajiban ke Supplier</span>
                    <span class="text-[10px] font-bold text-[#71817f]">Unpaid Expense</span>
                </div>
            </a>

            {{-- 8. PR Menunggu Review --}}
            @php
                $prRoute = auth()->user()->canDo('purchase_approval', 'view') ? route('purchase-approval.index') : (auth()->user()->canDo('purchase_request', 'view') ? route('purchase-request.index') : '#');
            @endphp
            <a href="{{ $prRoute }}" wire:navigate @click="playClick()"
               class="bg-white rounded-lg border border-[#dce1de]/80 p-4 sm:p-5 shadow-none hover:shadow-none hover:border-[#a9beb5] transition-all group flex flex-col justify-between relative overflow-hidden">
                <div class="flex items-start justify-between gap-2">
                    <div>
                        <span class="text-xs font-bold text-[#64747a]">PR Menunggu Review</span>
                        <div class="mt-2 flex items-baseline gap-1">
                            <span class="text-2xl sm:text-3xl font-extrabold text-[#344950] tracking-tight">{{ $prPending }}</span>
                            <span class="text-xs text-[#71817f] font-medium ml-1">berkas</span>
                        </div>
                    </div>
                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-md {{ $prPending > 0 ? 'bg-[#ebdfc6] text-[#8a6a2f]' : 'bg-[#e8efeb] text-[#315b50]' }} group-hover:bg-[#315b50] group-hover:text-white transition-colors">
                        <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"/></svg>
                    </div>
                </div>
                <div class="mt-3 pt-2 border-t border-[#e6eae7] flex items-center justify-between">
                    <span class="text-[10px] font-semibold {{ $prPending > 0 ? 'text-[#8a6a2f]' : 'text-[#315b50]' }}">{{ $prPending > 0 ? 'Perlu Diproses' : 'Semua Beres' }}</span>
                    <span class="text-[10px] font-bold text-[#71817f]">Purchase Request</span>
                </div>
            </a>

        </div>

        {{-- ── MIDDLE SECTION: ARUS KAS 6 BULAN & TOP STOK KRITIS ──────────── --}}
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">

            {{-- 1. Chart Arus Kas 6 Bulan (HTML/CSS Flex Bars Responsive & Ringan) --}}
            <div x-data="{
                    chartData: @js($chartData),
                    hoveredIndex: null,
                    get activeItem() {
                        if (this.hoveredIndex !== null && this.chartData[this.hoveredIndex]) {
                            return this.chartData[this.hoveredIndex];
                        }
                        return this.chartData.length ? this.chartData[this.chartData.length - 1] : null;
                    },
                    formatRp(val) {
                        return 'Rp ' + new Intl.NumberFormat('id-ID').format(val || 0);
                    }
                }"
                class="lg:col-span-7 bg-white rounded-lg border border-[#dce1de]/80 p-5 shadow-none flex flex-col justify-between">
                <div>
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 mb-4 pb-3 border-b border-[#e6eae7]">
                        <div>
                            <h3 class="text-sm font-bold text-[#172c35] flex items-center gap-2">
                                <svg class="w-4 h-4 text-[#315b50]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/>
                                </svg>
                                Arus Kas 6 Bulan Terakhir
                            </h3>
                            <p class="text-[11px] text-[#71817f] mt-0.5">Tren pemasukan vs pengeluaran operasional</p>
                        </div>
                        <div class="flex items-center gap-4 text-xs shrink-0">
                            <div class="flex items-center gap-1.5 font-medium text-[#2f6b5c]">
                                <span class="w-2.5 h-2.5 rounded-sm bg-[#2f6b5c] inline-block"></span>
                                <span>Pemasukan</span>
                            </div>
                            <div class="flex items-center gap-1.5 font-medium text-[#b85d5d]">
                                <span class="w-2.5 h-2.5 rounded-sm bg-[#b85d5d] inline-block"></span>
                                <span>Pengeluaran</span>
                            </div>
                        </div>
                    </div>

                    {{-- Chart Flex Bars Container --}}
                    <div class="relative w-full pt-4">
                        {{-- Background Guide Lines --}}
                        <div class="absolute inset-x-0 top-10 border-b border-dashed border-[#e6eae7] pointer-events-none"></div>
                        <div class="absolute inset-x-0 top-28 border-b border-dashed border-[#e6eae7] pointer-events-none"></div>

                        {{-- Flex Columns per Month --}}
                        <div class="flex items-end justify-between gap-2 sm:gap-4 h-44 pb-2 px-1 border-b border-[#e6eae7]">
                            @foreach($chartData as $idx => $item)
                                @php
                                    $incPct = max(4, min(100, round(($item['income'] / $maxChartVal) * 100)));
                                    $expPct = max(4, min(100, round(($item['expense'] / $maxChartVal) * 100)));
                                @endphp
                                <div class="flex-1 flex flex-col items-center h-full justify-end group cursor-pointer transition-all duration-200"
                                     :class="hoveredIndex !== null && hoveredIndex !== {{ $idx }} ? 'opacity-40' : 'opacity-100'"
                                     @mouseenter="hoveredIndex = {{ $idx }}"
                                     @mouseleave="hoveredIndex = null">

                                    {{-- Pair of Bars --}}
                                    <div class="w-full flex items-end justify-center gap-1 sm:gap-2 h-36">
                                        {{-- Income Bar --}}
                                        <div class="w-3.5 sm:w-5 bg-[#2f6b5c] rounded-t transition-all duration-300 hover:brightness-110"
                                             style="height: {{ $incPct }}%"
                                             title="Pemasukan: Rp {{ number_format($item['income'], 0, ',', '.') }}">
                                        </div>

                                        {{-- Expense Bar --}}
                                        <div class="w-3.5 sm:w-5 bg-[#b85d5d] rounded-t transition-all duration-300 hover:brightness-110"
                                             style="height: {{ $expPct }}%"
                                             title="Pengeluaran: Rp {{ number_format($item['expense'], 0, ',', '.') }}">
                                        </div>
                                    </div>

                                    {{-- Month Label --}}
                                    <span class="mt-2 text-xs font-bold transition-colors"
                                          :class="hoveredIndex === {{ $idx }} ? 'text-[#172c35] font-extrabold' : 'text-[#64747a]'">
                                        {{ $item['label'] }}
                                    </span>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>

                {{-- Interactive Tooltip Box --}}
                <div class="mt-4 pt-2.5 border-t border-[#e6eae7] flex flex-wrap items-center justify-between text-xs min-h-[34px] bg-[#f8faf9] px-3 py-1.5 rounded-md">
                    <template x-if="activeItem">
                        <div class="flex items-center justify-between w-full">
                            <span class="font-bold text-[#172c35]" x-text="'Bulan: ' + activeItem.label"></span>
                            <div class="flex items-center gap-4">
                                <span class="text-[#2f6b5c] font-bold" x-text="'Masuk: ' + formatRp(activeItem.income)"></span>
                                <span class="text-[#b85d5d] font-bold" x-text="'Keluar: ' + formatRp(activeItem.expense)"></span>
                            </div>
                        </div>
                    </template>
                </div>
            </div>

            {{-- 2. Top 5 Stok Paling Kritis --}}
            <div class="lg:col-span-5 bg-white rounded-lg border border-[#dce1de]/80 p-5 shadow-none flex flex-col justify-between">
                <div>
                    <div class="flex items-center justify-between mb-3 pb-3 border-b border-[#e6eae7]">
                        <div>
                            <h3 class="text-sm font-bold text-[#172c35] flex items-center gap-2">
                                <svg class="w-4 h-4 text-[#8a6a2f]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                                </svg>
                                Stok Paling Kritis
                            </h3>
                            <p class="text-[11px] text-[#71817f] mt-0.5">Top 5 produk dengan stok terendah</p>
                        </div>
                        <a href="{{ route('stok.index') }}" wire:navigate class="text-xs font-bold text-[#315b50] hover:underline flex items-center gap-1">
                            Semua Stok
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                        </a>
                    </div>

                    <div class="divide-y divide-[#e6eae7]">
                        @forelse($lowStockProducts as $prod)
                            @php
                                $isCritical = $prod['stok'] <= $prod['min_stok'];
                                $pct = $prod['min_stok'] > 0 ? min(100, round(($prod['stok'] / $prod['min_stok']) * 100)) : 100;
                            @endphp
                            <a href="{{ route('stok.detail', $prod['slug']) }}" wire:navigate
                               class="py-2.5 flex items-center justify-between gap-3 group hover:bg-[#f6f8f7] -mx-2 px-2 rounded-md transition-colors">
                                <div class="min-w-0 flex-1">
                                    <p class="text-xs font-bold text-[#344950] group-hover:text-[#315b50] transition-colors truncate">
                                        {{ $prod['name'] }}
                                    </p>
                                    <div class="mt-1 flex items-center gap-2">
                                        <div class="w-24 bg-[#e6eae7] rounded-full h-1.5 overflow-hidden">
                                            <div class="h-1.5 rounded-full {{ $isCritical ? 'bg-[#b85d5d]' : 'bg-[#d19c3d]' }}" style="width: {{ $pct }}%"></div>
                                        </div>
                                        <span class="text-[10px] text-[#71817f]">Min: {{ $prod['min_stok'] }} {{ $prod['unit'] }}</span>
                                    </div>
                                </div>
                                <div class="text-right shrink-0">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-extrabold {{ $isCritical ? 'bg-[#fbeeed] text-[#b85d5d]' : 'bg-[#fbf4e8] text-[#8a6a2f]' }}">
                                        {{ $prod['stok'] }} {{ $prod['unit'] }}
                                    </span>
                                </div>
                            </a>
                        @empty
                            <div class="py-6 text-center text-xs text-[#71817f]">Semua produk dalam batas aman 👍</div>
                        @endforelse
                    </div>
                </div>

                <div class="mt-3 pt-2.5 border-t border-[#e6eae7] text-right">
                    <span class="text-[11px] text-[#71817f]">Otomatis diurutkan dari stok paling sedikit</span>
                </div>
            </div>

        </div>

        {{-- ── SECTION 3: TRANSAKSI TERAKHIR (FULL WIDTH) ──────────────────── --}}
        <div class="bg-white rounded-lg border border-[#dce1de]/80 p-5 shadow-none">
            <div class="flex items-center justify-between mb-4 pb-3 border-b border-[#e6eae7]">
                <div>
                    <h3 class="text-sm font-bold text-[#172c35] flex items-center gap-2">
                        <svg class="w-4 h-4 text-[#315b50]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01"/>
                        </svg>
                        Transaksi Terakhir
                    </h3>
                    <p class="text-[11px] text-[#71817f] mt-0.5">Catatan kas masuk dan keluar paling mutakhir</p>
                </div>
                <a href="{{ route('pembukuan.index') }}" wire:navigate class="text-xs font-bold text-[#315b50] hover:underline flex items-center gap-1">
                    Lihat Semua
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                </a>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="text-[11px] font-bold text-[#71817f] uppercase border-b border-[#e6eae7]">
                            <th class="pb-2.5 pl-1 font-semibold">Transaksi</th>
                            <th class="pb-2.5 font-semibold">Tanggal</th>
                            <th class="pb-2.5 font-semibold">Tipe</th>
                            <th class="pb-2.5 pr-1 text-right font-semibold">Nominal</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#e6eae7] text-xs">
                        @forelse($recentTransactions as $tx)
                            <tr class="hover:bg-[#f8faf9] transition-colors">
                                <td class="py-2.5 pl-1 font-medium text-[#344950] max-w-xs truncate">
                                    <a href="{{ route('pembukuan.edit', $tx['slug']) }}" wire:navigate class="hover:text-[#315b50] hover:underline font-semibold">
                                        {{ $tx['title'] }}
                                    </a>
                                </td>
                                <td class="py-2.5 text-[#71817f] whitespace-nowrap">
                                    {{ $tx['date'] }}
                                </td>
                                <td class="py-2.5 whitespace-nowrap">
                                    @if($tx['type'] === 'income')
                                        <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-extrabold bg-[#e8efeb] text-[#2f6b5c]">
                                            Pemasukan
                                        </span>
                                    @else
                                        <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-extrabold bg-[#fbeeed] text-[#b85d5d]">
                                            Pengeluaran
                                        </span>
                                    @endif
                                </td>
                                <td class="py-2.5 pr-1 text-right font-bold whitespace-nowrap {{ $tx['type'] === 'income' ? 'text-[#2f6b5c]' : 'text-[#b85d5d]' }}">
                                    {{ $tx['type'] === 'income' ? '+' : '-' }}Rp {{ $tx['amount'] }}
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="py-6 text-center text-xs text-[#71817f]">Belum ada catatan transaksi</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

    </div>
</div>
