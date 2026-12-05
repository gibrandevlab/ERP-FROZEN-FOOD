<?php

use App\Models\{User, TokenLimit, TokenUsage, Conversation};
use App\Services\UsdIdrExchangeRate;
use Illuminate\Support\Carbon;
use Livewire\Attributes\{Computed, Layout};
use Livewire\Volt\Component;
use Livewire\WithPagination;

new #[Layout('layouts.app')] class extends Component {
    use WithPagination;

    // ── Akses Guard ───────────────────────────────────────────
    public function mount(): void
    {
        abort_unless(
            auth()->user()->is_admin || auth()->user()->canDo('token_usage', 'view'),
            403,
            'Anda tidak memiliki akses ke halaman ini.'
        );

        $now = now();
        $this->monthFilter = $now->format('Y-m');
        $this->dateFrom = $now->copy()->startOfMonth()->toDateString();
        $this->dateTo = $now->toDateString();
        $this->activePeriodStart = $now->copy()->startOfMonth()->toDateString();
        $this->activePeriodEnd = $now->copy()->endOfMonth()->toDateString();
    }

    // ── State ─────────────────────────────────────────────────
    public string $search           = '';
    public string $sortBy           = 'name';
    public string $sortDir          = 'asc';
    public string $filterStatus     = 'all'; // all | enabled | disabled | over_daily | over_monthly
    public string $dateMode         = 'month';
    public string $monthFilter      = '';
    public string $dateFrom         = '';
    public string $dateTo           = '';
    public string $activePeriodStart = '';
    public string $activePeriodEnd   = '';
    public string $currency          = 'USD';

    // Modal Edit Limit
    public bool $showLimitModal     = false;
    public ?int $editingUserId      = null;
    public string $editingUserName  = '';
    public bool $limitEnabled       = true;
    public string $dailyLimit       = '0';
    public string $monthlyLimit     = '0';
    public string $limitNotes       = '';

    public function applyPeriodFilter(): void
    {
        $this->validate([
            'dateMode' => ['required', 'in:month,range'],
            'monthFilter' => ['required_if:dateMode,month', 'nullable', 'date_format:Y-m'],
            'dateFrom' => ['required_if:dateMode,range', 'nullable', 'date_format:Y-m-d'],
            'dateTo' => ['required_if:dateMode,range', 'nullable', 'date_format:Y-m-d', 'after_or_equal:dateFrom'],
        ], [
            'dateMode.in' => 'Pilih bulan atau rentang tanggal.',
            'monthFilter.required_if' => 'Pilih bulan yang ingin ditampilkan.',
            'monthFilter.date_format' => 'Format bulan tidak valid.',
            'dateFrom.required_if' => 'Pilih tanggal awal periode.',
            'dateFrom.date_format' => 'Format tanggal awal tidak valid.',
            'dateTo.required_if' => 'Pilih tanggal akhir periode.',
            'dateTo.date_format' => 'Format tanggal akhir tidak valid.',
            'dateTo.after_or_equal' => 'Tanggal akhir harus sama dengan atau setelah tanggal awal.',
        ]);

        if ($this->dateMode === 'month') {
            $periodStart = Carbon::parse($this->monthFilter)->startOfMonth();
            $periodEnd = $periodStart->copy()->endOfMonth();
        } else {
            $periodStart = Carbon::parse($this->dateFrom)->startOfDay();
            $periodEnd = Carbon::parse($this->dateTo)->endOfDay();
        }

        $this->activePeriodStart = $periodStart->toDateString();
        $this->activePeriodEnd = $periodEnd->toDateString();
        unset($this->globalStats);
    }

    public function toggleCurrency(): void
    {
        $this->currency = $this->currency === 'USD' ? 'IDR' : 'USD';
        unset($this->usdIdrRate);
    }

    #[Computed]
    public function usdIdrRate(): array
    {
        if ($this->currency !== 'IDR') {
            return ['rate' => null, 'date' => null];
        }

        return app(UsdIdrExchangeRate::class)->latest();
    }

    // ── Computed: ringkasan global ────────────────────────────
    #[Computed]
    public function globalStats(): array
    {
        $today = now()->toDateString();
        $periodStart = Carbon::parse($this->activePeriodStart)->startOfDay();
        $periodEnd = Carbon::parse($this->activePeriodEnd)->endOfDay();

        $totalTokensToday = TokenUsage::whereDate('created_at', $today)->sum('total_tokens');
        $periodQuery = TokenUsage::whereBetween('created_at', [$periodStart, $periodEnd]);
        $totalTokensPeriod = (clone $periodQuery)->sum('total_tokens');
        $totalCacheHit = (clone $periodQuery)->sum('cache_hit_tokens');
        $totalPrompt = (clone $periodQuery)->sum('prompt_tokens');
        $totalCompletion = (clone $periodQuery)->sum('completion_tokens');
        $hitRatio = $totalPrompt > 0 ? round($totalCacheHit / $totalPrompt * 100, 1) : 0;
        $costPeriod = (($totalPrompt - $totalCacheHit) * 0.14 + $totalCacheHit * 0.014 + $totalCompletion * 0.28) / 1_000_000;
        $savedPeriod = ($totalCacheHit * 0.126) / 1_000_000;
        $activeUsers = Conversation::distinct('user_id')->whereDate('updated_at', $today)->count('user_id');
        $disabledCount = TokenLimit::where('is_enabled', false)->count();
        $periodLabel = $periodStart->format('d/m/Y').' – '.$periodEnd->format('d/m/Y');

        return compact(
            'totalTokensToday', 'totalTokensPeriod', 'totalCacheHit',
            'totalPrompt', 'totalCompletion', 'hitRatio',
            'costPeriod', 'savedPeriod', 'activeUsers', 'disabledCount', 'periodLabel'
        );
    }

    // ── Computed: daftar user dengan token usage ──────────────
    #[Computed]
    public function usersWithUsage()
    {
        $today = now()->toDateString();
        $year  = now()->year;
        $month = now()->month;

        $query = User::query()
            ->with('tokenLimit')
            ->withSum(
                ['conversations as today_tokens' => fn($q) =>
                    $q->join('token_usages', 'conversations.id', '=', 'token_usages.conversation_id')
                      ->whereDate('token_usages.created_at', $today)
                      ->select(\DB::raw('SUM(token_usages.total_tokens)'))
                ],
                'token_usages.total_tokens'
            )
            ->withSum(
                ['conversations as month_tokens' => fn($q) =>
                    $q->join('token_usages', 'conversations.id', '=', 'token_usages.conversation_id')
                      ->whereYear('token_usages.created_at', $year)
                      ->whereMonth('token_usages.created_at', $month)
                      ->select(\DB::raw('SUM(token_usages.total_tokens)'))
                ],
                'token_usages.total_tokens'
            );

        if ($this->search) {
            $query->where(fn($q) => $q->where('name', 'like', "%{$this->search}%")->orWhere('email', 'like', "%{$this->search}%"));
        }

        $query->orderBy($this->sortBy === 'name' ? 'name' : 'id', $this->sortDir);

        return $query->paginate(12);
    }

    // ── Sort ─────────────────────────────────────────────────
    public function sort(string $col): void
    {
        if ($this->sortBy === $col) {
            $this->sortDir = $this->sortDir === 'asc' ? 'desc' : 'asc';
        } else {
            $this->sortBy  = $col;
            $this->sortDir = 'asc';
        }
        $this->resetPage();
    }

    // ── Modal: buka form edit limit ───────────────────────────
    public function openLimitModal(int $userId): void
    {
        abort_unless(auth()->user()->is_admin, 403);

        $user = User::findOrFail($userId);
        $limit = $user->tokenLimit ?? new TokenLimit(['user_id' => $userId, 'daily_token_limit' => 0, 'monthly_token_limit' => 0, 'is_enabled' => true]);

        $this->editingUserId   = $userId;
        $this->editingUserName = $user->name;
        $this->limitEnabled    = $limit->is_enabled;
        $this->dailyLimit      = (string) $limit->daily_token_limit;
        $this->monthlyLimit    = (string) $limit->monthly_token_limit;
        $this->limitNotes      = $limit->notes ?? '';
        $this->showLimitModal  = true;
    }

    // ── Modal: simpan ─────────────────────────────────────────
    public function saveLimitModal(): void
    {
        abort_unless(auth()->user()->is_admin, 403);

        $this->validate([
            'dailyLimit'   => 'required|integer|min:0',
            'monthlyLimit' => 'required|integer|min:0',
            'limitNotes'   => 'nullable|string|max:255',
        ]);

        TokenLimit::updateOrCreate(
            ['user_id' => $this->editingUserId],
            [
                'daily_token_limit'   => (int) $this->dailyLimit,
                'monthly_token_limit' => (int) $this->monthlyLimit,
                'is_enabled'          => $this->limitEnabled,
                'notes'               => $this->limitNotes ?: null,
            ]
        );

        $this->showLimitModal = false;
        $this->dispatch('notify', type: 'success', message: "Kuota untuk {$this->editingUserName} berhasil disimpan.");
        unset($this->usersWithUsage);
    }

    // ── Toggle enable/disable cepat ──────────────────────────
    public function toggleEnabled(int $userId): void
    {
        abort_unless(auth()->user()->is_admin, 403);
        $limit = TokenLimit::firstOrCreate(['user_id' => $userId], ['daily_token_limit' => 0, 'monthly_token_limit' => 0, 'is_enabled' => true]);
        $limit->update(['is_enabled' => ! $limit->is_enabled]);
        $state = $limit->is_enabled ? 'diaktifkan' : 'dinonaktifkan';
        $this->dispatch('notify', type: 'success', message: "Akses AI user telah {$state}.");
        unset($this->usersWithUsage);
    }

    // ── Reset kuota user ──────────────────────────────────────
    public function resetLimit(int $userId): void
    {
        abort_unless(auth()->user()->is_admin, 403);
        TokenLimit::where('user_id', $userId)->delete();
        $this->dispatch('notify', type: 'success', message: 'Kuota direset ke unlimited.');
        unset($this->usersWithUsage);
    }
}; ?>

<div class="min-h-screen bg-[#f5f6f3]">

    {{-- ── Notify Toast ─────────────────────────────────────── --}}
    <div
        x-data="{ show: false, type: 'success', message: '' }"
        @notify.window="show = true; type = $event.detail[0].type; message = $event.detail[0].message; setTimeout(() => show = false, 4000)"
        x-show="show"
        x-transition:enter="transition ease-out duration-300"
        x-transition:enter-start="opacity-0 translate-y-2"
        x-transition:enter-end="opacity-100 translate-y-0"
        x-transition:leave="transition ease-in duration-200"
        x-transition:leave-end="opacity-0"
        class="fixed top-5 right-5 z-[999] max-w-sm w-full shadow-none rounded-lg px-4 py-3 flex items-center gap-3"
        :class="type === 'success' ? 'bg-[#e8efeb] border border-[#b7d4ce] text-[#2f6b5c]' : 'bg-[#f7eceb] border border-[#ead6d4] text-[#9c5252]'"
        style="display:none"
    >
        <span x-show="type==='success'">✅</span>
        <span x-show="type==='error'">❌</span>
        <p class="text-sm font-semibold" x-text="message"></p>
    </div>

    {{-- ── Page Header ──────────────────────────────────────── --}}
    <div class="bg-white border-b border-[#dce1de] sticky top-0 z-20">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-4 flex flex-col sm:flex-row sm:items-center gap-3 sm:justify-between">
            <div class="flex items-center gap-3">
                <div class="p-2.5 rounded-lg bg-[#315b50] text-white shadow-none ">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/></svg>
                </div>
                <div>
                    <h1 class="text-lg font-extrabold text-[#172c35] leading-tight">Manajemen Token AI</h1>
                    <p class="text-xs text-[#64747a]">Monitor penggunaan & atur kuota per pengguna</p>
                </div>
            </div>
            <a href="{{ route('dashboard') }}" wire:navigate
               class="inline-flex items-center gap-2 px-4 py-2 rounded-lg bg-[#eef2ee] hover:bg-[#e6eae7] text-[#344950] text-sm font-semibold transition-colors">
                ← Dashboard
            </a>
        </div>
    </div>

    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6">

        <section class="bg-white rounded-lg border border-[#dce1de] p-4 sm:p-5 space-y-3" aria-label="Filter periode penggunaan token">
            <div class="flex flex-col lg:flex-row lg:items-end gap-3">
                <div class="w-full lg:w-44">
                    <label for="date-mode" class="block text-[10px] font-bold text-[#64747a] uppercase tracking-wider mb-1.5">Tampilkan berdasarkan</label>
                    <select id="date-mode" wire:model.live="dateMode"
                            class="w-full px-3 py-2.5 rounded-lg border border-[#cbd3d0] text-sm text-[#344950] focus:outline-none focus:ring-2 focus:ring-[#527c70]/30 focus:border-[#527c70] bg-white">
                        <option value="month">Bulan</option>
                        <option value="range">Rentang tanggal</option>
                    </select>
                </div>

                @if($dateMode === 'month')
                    <div class="w-full sm:w-56">
                        <label for="month-filter" class="block text-[10px] font-bold text-[#64747a] uppercase tracking-wider mb-1.5">Pilih bulan</label>
                        <input id="month-filter" type="month" wire:model="monthFilter"
                               class="w-full px-3 py-2.5 rounded-lg border border-[#cbd3d0] text-sm text-[#344950] focus:outline-none focus:ring-2 focus:ring-[#527c70]/30 focus:border-[#527c70] bg-white">
                        @error('monthFilter') <p class="mt-1 text-xs text-[#9c5252]" role="alert">{{ $message }}</p> @enderror
                    </div>
                @else
                    <div class="w-full sm:w-52">
                        <label for="date-from" class="block text-[10px] font-bold text-[#64747a] uppercase tracking-wider mb-1.5">Dari tanggal</label>
                        <input id="date-from" type="date" wire:model="dateFrom"
                               class="w-full px-3 py-2.5 rounded-lg border border-[#cbd3d0] text-sm text-[#344950] focus:outline-none focus:ring-2 focus:ring-[#527c70]/30 focus:border-[#527c70] bg-white">
                        @error('dateFrom') <p class="mt-1 text-xs text-[#9c5252]" role="alert">{{ $message }}</p> @enderror
                    </div>
                    <div class="w-full sm:w-52">
                        <label for="date-to" class="block text-[10px] font-bold text-[#64747a] uppercase tracking-wider mb-1.5">Sampai tanggal</label>
                        <input id="date-to" type="date" wire:model="dateTo"
                               class="w-full px-3 py-2.5 rounded-lg border border-[#cbd3d0] text-sm text-[#344950] focus:outline-none focus:ring-2 focus:ring-[#527c70]/30 focus:border-[#527c70] bg-white">
                        @error('dateTo') <p class="mt-1 text-xs text-[#9c5252]" role="alert">{{ $message }}</p> @enderror
                    </div>
                @endif

                <button type="button" wire:click="applyPeriodFilter" wire:loading.attr="disabled" wire:target="applyPeriodFilter"
                        class="inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-lg bg-[#315b50] hover:bg-[#284b42] disabled:opacity-60 text-white text-sm font-semibold transition-colors">
                    <span wire:loading.remove wire:target="applyPeriodFilter">Terapkan filter</span>
                    <span wire:loading wire:target="applyPeriodFilter">Memuat...</span>
                </button>
            </div>
            <p class="text-xs text-[#71817f]">
                Ringkasan token dan estimasi biaya mengikuti periode yang diterapkan. Tabel kuota tetap menunjukkan pemakaian hari ini dan bulan berjalan.
            </p>
        </section>

        {{-- ── Global Stats Cards ───────────────────────────── --}}
        @php
            $gs = $this->globalStats;
            $currencyRate = $currency === 'IDR' ? $this->usdIdrRate : ['rate' => null, 'date' => null];
        @endphp
        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-3">

            {{-- Token Hari Ini --}}
            <div class="col-span-1 bg-white rounded-lg border border-[#dce1de] p-4 shadow-none space-y-1">
                <p class="text-[10px] font-bold text-[#64747a] uppercase tracking-wider">Token Hari Ini</p>
                <p class="text-2xl font-extrabold text-[#172c35]">{{ number_format($gs['totalTokensToday']) }}</p>
                <p class="text-[10px] text-[#71817f]">Seluruh pengguna aktif</p>
            </div>

            {{-- Token Periode --}}
            <div class="col-span-1 bg-white rounded-lg border border-[#dce1de] p-4 shadow-none space-y-1">
                <p class="text-[10px] font-bold text-[#64747a] uppercase tracking-wider">Token Periode</p>
                <p class="text-2xl font-extrabold text-[#172c35]">{{ number_format($gs['totalTokensPeriod']) }}</p>
                <p class="text-[10px] text-[#71817f]">{{ $gs['periodLabel'] }}</p>
            </div>

            {{-- Cache Hit Ratio --}}
            <div class="col-span-1 bg-white rounded-lg border border-{{ $gs['hitRatio'] >= 50 ? 'emerald' : ($gs['hitRatio'] >= 25 ? 'amber' : 'red') }}-200 p-4 shadow-none space-y-1">
                <p class="text-[10px] font-bold text-[#64747a] uppercase tracking-wider">Cache Hit</p>
                <p class="text-2xl font-extrabold text-{{ $gs['hitRatio'] >= 50 ? 'emerald' : ($gs['hitRatio'] >= 25 ? 'amber' : 'red') }}-600">{{ $gs['hitRatio'] }}%</p>
                <p class="text-[10px] text-[#71817f]">Hemat:
                    <span class="font-bold text-[#2f6b5c]">
                        @if($currency === 'USD')
                            ${{ number_format($gs['savedPeriod'], 4) }}
                        @elseif($currencyRate['rate'] !== null)
                            Rp {{ number_format($gs['savedPeriod'] * $currencyRate['rate'], 0, ',', '.') }}
                        @else
                            Tidak tersedia
                        @endif
                    </span>
                </p>
            </div>

            {{-- Estimasi Biaya --}}
            <div class="col-span-1 bg-white rounded-lg border border-[#dce1de] p-4 shadow-none space-y-1">
                <div class="flex items-center justify-between gap-2">
                    <p class="text-[10px] font-bold text-[#64747a] uppercase tracking-wider">Est. Biaya</p>
                    <button type="button" wire:click="toggleCurrency" wire:loading.attr="disabled" wire:target="toggleCurrency"
                            aria-label="Tukar mata uang USD dan IDR" title="Tukar ke {{ $currency === 'USD' ? 'IDR' : 'USD' }}"
                            class="inline-flex items-center gap-1 px-2 py-1 rounded-md bg-[#eef2ee] hover:bg-[#e1e9e3] disabled:opacity-60 text-[#315b50] text-[10px] font-bold transition-colors">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h11l-3-3m3 3-3 3M17 17H6l3 3m-3-3 3-3"/></svg>
                        <span>{{ $currency === 'USD' ? 'IDR' : 'USD' }}</span>
                    </button>
                </div>
                <p class="text-xl sm:text-2xl font-extrabold text-[#172c35]">
                    @if($currency === 'USD')
                        ${{ number_format($gs['costPeriod'], 4) }}
                    @elseif($currencyRate['rate'] !== null)
                        Rp {{ number_format($gs['costPeriod'] * $currencyRate['rate'], 0, ',', '.') }}
                    @else
                        Tidak tersedia
                    @endif
                </p>
                @if($currency === 'USD')
                    <p class="text-[10px] text-[#71817f]">USD · {{ $gs['periodLabel'] }}</p>
                @elseif($currencyRate['rate'] !== null)
                    <p class="text-[10px] text-[#71817f]">Kurs referensi: 1 USD = Rp {{ number_format($currencyRate['rate'], 0, ',', '.') }} · {{ $currencyRate['date'] }}</p>
                @else
                    <p class="text-[10px] text-[#9c5252]" role="status">Kurs IDR belum tersedia. Coba lagi nanti.</p>
                @endif
            </div>

            {{-- User Aktif & Diblokir --}}
            <div class="col-span-2 sm:col-span-3 lg:col-span-1 bg-white rounded-lg border border-[#dce1de] p-4 shadow-none flex flex-row lg:flex-col gap-4 lg:gap-1">
                <div class="flex-1 space-y-0.5">
                    <p class="text-[10px] font-bold text-[#64747a] uppercase tracking-wider">User Aktif</p>
                    <p class="text-2xl font-extrabold text-[#172c35]">{{ $gs['activeUsers'] }}</p>
                    <p class="text-[10px] text-[#71817f]">Hari ini</p>
                </div>
                @if(auth()->user()->is_admin && $gs['disabledCount'] > 0)
                    <div class="flex-1 space-y-0.5">
                        <p class="text-[10px] font-bold text-[#9c5252] uppercase tracking-wider">Diblokir</p>
                        <p class="text-2xl font-extrabold text-[#9c5252]">{{ $gs['disabledCount'] }}</p>
                        <p class="text-[10px] text-[#71817f]">Akses nonaktif</p>
                    </div>
                @endif
            </div>
        </div>

        {{-- ── Filter & Search ──────────────────────────────── --}}
        <div class="flex flex-col sm:flex-row gap-3">
            <div class="relative flex-1">
                <svg class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-[#71817f]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                <input
                    type="text"
                    wire:model.live.debounce.300ms="search"
                    placeholder="Cari nama atau email pengguna..."
                    class="w-full pl-9 pr-4 py-2.5 rounded-lg border border-[#cbd3d0] text-sm focus:outline-none focus:ring-2 focus:ring-[#527c70]/30 focus:border-[#527c70] bg-white"
                />
            </div>
            <div class="flex items-center gap-2">
                <button wire:click="sort('name')" class="flex items-center gap-1.5 px-3 py-2.5 rounded-lg border text-sm font-semibold {{ $sortBy === 'name' ? 'bg-[#315b50] text-white border-[#527c70]' : 'bg-white text-[#344950] border-[#cbd3d0] hover:bg-[#f5f6f3]' }} transition-colors">
                    A–Z
                    @if($sortBy === 'name')
                        <span>{{ $sortDir === 'asc' ? '↑' : '↓' }}</span>
                    @endif
                </button>
            </div>
        </div>

        {{-- ── User Token Table / Cards ──────────────────────── --}}
        <div class="bg-white rounded-lg border border-[#dce1de] shadow-none overflow-hidden">

            {{-- Desktop Table Header --}}
            <div class="hidden lg:grid grid-cols-12 gap-4 px-6 py-3 bg-[#f5f6f3] border-b border-[#dce1de] text-[11px] font-bold text-[#64747a] uppercase tracking-wider">
                <div class="col-span-3">Pengguna</div>
                <div class="col-span-2 text-right">Token Hari Ini</div>
                <div class="col-span-2 text-right">Token Bulan Ini</div>
                <div class="col-span-2 text-center">Kuota Harian</div>
                <div class="col-span-2 text-center">Kuota Bulanan</div>
                @if(auth()->user()->is_admin)
                    <div class="col-span-1 text-center">Aksi</div>
                @endif
            </div>

            @forelse($this->usersWithUsage as $user)
                @php
                    $limit        = $user->tokenLimit;
                    $isEnabled    = $limit ? $limit->is_enabled : true;
                    $dailyLimit   = $limit?->daily_token_limit ?? 0;
                    $monthlyLimit = $limit?->monthly_token_limit ?? 0;
                    $todayTok     = (int) $user->today_tokens;
                    $monthTok     = (int) $user->month_tokens;

                    // Progress daily
                    $dailyPct     = ($dailyLimit > 0) ? min(100, round($todayTok / $dailyLimit * 100)) : null;
                    $dailyOver    = $dailyLimit > 0 && $todayTok >= $dailyLimit;
                    $monthlyPct   = ($monthlyLimit > 0) ? min(100, round($monthTok / $monthlyLimit * 100)) : null;
                    $monthlyOver  = $monthlyLimit > 0 && $monthTok >= $monthlyLimit;
                @endphp

                {{-- ── Mobile Card ───────────────────────── --}}
                <div class="lg:hidden border-b border-[#e6eae7] last:border-0 p-4 space-y-3">
                    <div class="flex items-start justify-between gap-3">
                        <div class="flex items-center gap-3 min-w-0">
                            <div class="w-9 h-9 rounded-lg {{ $user->is_admin ? 'bg-[#315b50]' : 'bg-[#244e49]' }} text-white flex items-center justify-center text-sm font-extrabold shrink-0">
                                {{ strtoupper(substr($user->name, 0, 1)) }}
                            </div>
                            <div class="min-w-0">
                                <p class="font-bold text-[#172c35] text-sm truncate">{{ $user->name }}</p>
                                <p class="text-xs text-[#71817f] truncate">{{ $user->email }}</p>
                                @if($user->is_admin)
                                    <span class="inline-block mt-0.5 text-[9px] font-bold text-[#315b50] bg-[#e8efeb] px-1.5 py-0.5 rounded-full">ADMIN</span>
                                @endif
                            </div>
                        </div>
                        <div class="flex items-center gap-1.5 shrink-0">
                            <span class="inline-flex items-center gap-1 text-[10px] font-bold px-2 py-1 rounded-full {{ $isEnabled ? 'bg-[#e8efeb] text-[#2f6b5c]' : 'bg-[#f7eceb] text-[#9c5252]' }}">
                                <span class="w-1.5 h-1.5 rounded-full {{ $isEnabled ? 'bg-[#527c70]' : 'bg-[#9c5252]' }}"></span>
                                {{ $isEnabled ? 'Aktif' : 'Diblokir' }}
                            </span>
                        </div>
                    </div>

                    {{-- Token Usage Bars --}}
                    <div class="grid grid-cols-2 gap-3">
                        <div class="space-y-1">
                            <div class="flex justify-between text-[10px]">
                                <span class="text-[#64747a] font-medium">Hari Ini</span>
                                <span class="font-bold {{ $dailyOver ? 'text-[#9c5252]' : 'text-[#344950]' }}">{{ number_format($todayTok) }}</span>
                            </div>
                            @if($dailyLimit > 0)
                                <div class="w-full h-1.5 bg-[#eef2ee] rounded-full overflow-hidden">
                                    <div class="h-1.5 rounded-full {{ $dailyOver ? 'bg-[#9c5252]' : ($dailyPct >= 80 ? 'bg-[#ddcba7]' : 'bg-[#527c70]') }}" style="width:{{ $dailyPct }}%"></div>
                                </div>
                                <p class="text-[9px] text-[#71817f]">Limit: {{ number_format($dailyLimit) }}</p>
                            @else
                                <p class="text-[9px] text-[#71817f] italic">Unlimited</p>
                            @endif
                        </div>
                        <div class="space-y-1">
                            <div class="flex justify-between text-[10px]">
                                <span class="text-[#64747a] font-medium">Bulan Ini</span>
                                <span class="font-bold {{ $monthlyOver ? 'text-[#9c5252]' : 'text-[#344950]' }}">{{ number_format($monthTok) }}</span>
                            </div>
                            @if($monthlyLimit > 0)
                                <div class="w-full h-1.5 bg-[#eef2ee] rounded-full overflow-hidden">
                                    <div class="h-1.5 rounded-full {{ $monthlyOver ? 'bg-[#9c5252]' : ($monthlyPct >= 80 ? 'bg-[#ddcba7]' : 'bg-[#315b50]') }}" style="width:{{ $monthlyPct }}%"></div>
                                </div>
                                <p class="text-[9px] text-[#71817f]">Limit: {{ number_format($monthlyLimit) }}</p>
                            @else
                                <p class="text-[9px] text-[#71817f] italic">Unlimited</p>
                            @endif
                        </div>
                    </div>

                    @if(auth()->user()->is_admin)
                        <div class="flex items-center gap-2 pt-1 border-t border-[#e6eae7]">
                            <button wire:click="openLimitModal({{ $user->id }})" class="flex-1 py-1.5 rounded-lg bg-[#e8efeb] border border-[#b7d4ce] text-[#315b50] text-xs font-bold hover:bg-[#e8efeb] transition-colors">
                                ✏ Atur Kuota
                            </button>
                            <button wire:click="toggleEnabled({{ $user->id }})" class="flex-1 py-1.5 rounded-lg {{ $isEnabled ? 'bg-[#f7eceb] border border-[#ead6d4] text-[#9c5252] hover:bg-[#f7eceb]' : 'bg-[#e8efeb] border border-[#b7d4ce] text-[#2f6b5c] hover:bg-[#e8efeb]' }} text-xs font-bold transition-colors">
                                {{ $isEnabled ? '🚫 Blokir' : '✅ Aktifkan' }}
                            </button>
                            @if($limit)
                                <button wire:click="resetLimit({{ $user->id }})" class="py-1.5 px-2.5 rounded-lg bg-[#eef2ee] border border-[#dce1de] text-[#52646a] text-xs font-bold hover:bg-[#e6eae7] transition-colors" title="Reset ke unlimited">
                                    ↺
                                </button>
                            @endif
                        </div>
                    @endif
                </div>

                {{-- ── Desktop Row ─────────────────────────── --}}
                <div class="hidden lg:grid grid-cols-12 gap-4 items-center px-6 py-4 border-b border-[#e6eae7] last:border-0 hover:bg-[#f5f6f3]/50 transition-colors">

                    {{-- User Info --}}
                    <div class="col-span-3 flex items-center gap-3 min-w-0">
                        <div class="w-9 h-9 rounded-lg {{ $user->is_admin ? 'bg-[#315b50]' : 'bg-[#244e49]' }} text-white flex items-center justify-center text-sm font-extrabold shrink-0">
                            {{ strtoupper(substr($user->name, 0, 1)) }}
                        </div>
                        <div class="min-w-0">
                            <div class="flex items-center gap-2">
                                <p class="font-bold text-[#172c35] text-sm truncate">{{ $user->name }}</p>
                                @if($user->is_admin)
                                    <span class="text-[9px] font-bold text-[#315b50] bg-[#e8efeb] px-1.5 py-0.5 rounded-full shrink-0">ADMIN</span>
                                @endif
                            </div>
                            <p class="text-xs text-[#71817f] truncate">{{ $user->email }}</p>
                        </div>
                    </div>

                    {{-- Today Tokens --}}
                    <div class="col-span-2 text-right">
                        <p class="font-bold text-sm {{ $dailyOver ? 'text-[#9c5252]' : 'text-[#172c35]' }}">{{ number_format($todayTok) }}</p>
                        <p class="text-[10px] text-[#71817f]">token</p>
                    </div>

                    {{-- Month Tokens --}}
                    <div class="col-span-2 text-right">
                        <p class="font-bold text-sm {{ $monthlyOver ? 'text-[#9c5252]' : 'text-[#172c35]' }}">{{ number_format($monthTok) }}</p>
                        <p class="text-[10px] text-[#71817f]">token</p>
                    </div>

                    {{-- Daily Quota --}}
                    <div class="col-span-2 space-y-1.5 text-center">
                        @if($dailyLimit > 0)
                            <div class="flex justify-between text-[10px] text-[#64747a]">
                                <span>{{ number_format($todayTok) }}</span>
                                <span>{{ number_format($dailyLimit) }}</span>
                            </div>
                            <div class="w-full h-2 bg-[#eef2ee] rounded-full overflow-hidden">
                                <div class="h-2 rounded-full {{ $dailyOver ? 'bg-[#9c5252]' : ($dailyPct >= 80 ? 'bg-[#ddcba7]' : 'bg-[#527c70]') }}" style="width:{{ $dailyPct }}%"></div>
                            </div>
                            <p class="text-[10px] font-bold {{ $dailyOver ? 'text-[#9c5252]' : 'text-[#52646a]' }}">{{ $dailyPct }}%</p>
                        @else
                            <span class="text-xs text-[#71817f] italic">Unlimited</span>
                        @endif
                    </div>

                    {{-- Monthly Quota --}}
                    <div class="col-span-2 space-y-1.5 text-center">
                        @if($monthlyLimit > 0)
                            <div class="flex justify-between text-[10px] text-[#64747a]">
                                <span>{{ number_format($monthTok) }}</span>
                                <span>{{ number_format($monthlyLimit) }}</span>
                            </div>
                            <div class="w-full h-2 bg-[#eef2ee] rounded-full overflow-hidden">
                                <div class="h-2 rounded-full {{ $monthlyOver ? 'bg-[#9c5252]' : ($monthlyPct >= 80 ? 'bg-[#ddcba7]' : 'bg-[#315b50]') }}" style="width:{{ $monthlyPct }}%"></div>
                            </div>
                            <p class="text-[10px] font-bold {{ $monthlyOver ? 'text-[#9c5252]' : 'text-[#52646a]' }}">{{ $monthlyPct }}%</p>
                        @else
                            <span class="text-xs text-[#71817f] italic">Unlimited</span>
                        @endif
                    </div>

                    {{-- Aksi (admin only) --}}
                    @if(auth()->user()->is_admin)
                        <div class="col-span-1 flex items-center justify-center gap-1">
                            {{-- Status Badge --}}
                            <span class="inline-block w-2 h-2 rounded-full {{ $isEnabled ? 'bg-[#527c70]' : 'bg-[#9c5252]' }}" title="{{ $isEnabled ? 'Aktif' : 'Diblokir' }}"></span>

                            {{-- Menu Dropdown --}}
                            <div x-data="{ open: false }" class="relative">
                                <button @click="open = !open" class="p-1.5 rounded-lg hover:bg-[#eef2ee] text-[#64747a] hover:text-[#344950] transition-colors">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 5v.01M12 12v.01M12 19v.01M12 6a1 1 0 110-2 1 1 0 010 2zm0 7a1 1 0 110-2 1 1 0 010 2zm0 7a1 1 0 110-2 1 1 0 010 2z"/></svg>
                                </button>
                                <div
                                    x-show="open" @click.outside="open = false"
                                    x-transition:enter="transition ease-out duration-100" x-transition:enter-start="opacity-0 scale-95" x-transition:enter-end="opacity-100 scale-100"
                                    class="absolute right-0 top-full mt-1 w-44 bg-white rounded-lg border border-[#dce1de] shadow-none z-30 py-1 text-sm"
                                    style="display:none"
                                >
                                    <button @click="open=false" wire:click="openLimitModal({{ $user->id }})"
                                        class="w-full text-left px-3 py-2 hover:bg-[#e8efeb] text-[#315b50] font-semibold flex items-center gap-2">
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                                        Atur Kuota
                                    </button>
                                    <button @click="open=false" wire:click="toggleEnabled({{ $user->id }})"
                                        class="w-full text-left px-3 py-2 hover:bg-[#f5f6f3] {{ $isEnabled ? 'text-[#9c5252]' : 'text-[#2f6b5c]' }} font-semibold flex items-center gap-2">
                                        @if($isEnabled)
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636"/></svg>
                                            Blokir Akses
                                        @else
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                            Aktifkan Akses
                                        @endif
                                    </button>
                                    @if($limit)
                                        <hr class="my-1 border-[#e6eae7]">
                                        <button @click="open=false" wire:click="resetLimit({{ $user->id }})"
                                            class="w-full text-left px-3 py-2 hover:bg-[#f5f6f3] text-[#52646a] font-semibold flex items-center gap-2">
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                                            Reset Unlimited
                                        </button>
                                    @endif
                                </div>
                            </div>
                        </div>
                    @endif
                </div>
            @empty
                <div class="py-16 text-center space-y-2">
                    <p class="text-4xl">🔍</p>
                    <p class="font-semibold text-[#344950]">Tidak ada pengguna ditemukan</p>
                    <p class="text-sm text-[#71817f]">Coba ubah kata kunci pencarian</p>
                </div>
            @endforelse

        </div>

        {{-- Pagination --}}
        <div class="pb-2">
            {{ $this->usersWithUsage->links() }}
        </div>

    </div>{{-- end max-w --}}

    {{-- ══════════════════════════════════════════════════════ --}}
    {{-- MODAL: Edit Kuota Token                               --}}
    {{-- ══════════════════════════════════════════════════════ --}}
    @if($showLimitModal)
        <div class="fixed inset-0 z-50 flex items-end sm:items-center justify-center p-0 sm:p-4 bg-[#17343d]/60 backdrop-blur-sm" x-data x-on:keydown.escape.window="$wire.set('showLimitModal', false)">
            <div class="w-full sm:max-w-md bg-white sm:rounded-lg rounded-t-3xl shadow-none border border-[#e6eae7] overflow-hidden">

                {{-- Modal Header --}}
                <div class="px-6 pt-6 pb-4 border-b border-[#e6eae7] flex items-center justify-between">
                    <div class="flex items-center gap-3">
                        <div class="p-2 rounded-lg bg-[#e8efeb]">
                            <svg class="w-5 h-5 text-[#315b50]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
                        </div>
                        <div>
                            <h3 class="font-extrabold text-[#172c35] text-base">Atur Kuota Token</h3>
                            <p class="text-xs text-[#64747a]">{{ $editingUserName }}</p>
                        </div>
                    </div>
                    <button wire:click="$set('showLimitModal', false)" class="p-2 rounded-lg hover:bg-[#eef2ee] text-[#71817f] hover:text-[#344950] transition-colors">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                {{-- Modal Body --}}
                <div class="px-6 py-5 space-y-5">

                    {{-- Enable / Disable toggle --}}
                    <div class="flex items-center justify-between p-4 rounded-lg {{ $limitEnabled ? 'bg-[#e8efeb] border border-[#b7d4ce]' : 'bg-[#f7eceb] border border-[#ead6d4]' }}">
                        <div>
                            <p class="font-bold text-sm {{ $limitEnabled ? 'text-[#2f6b5c]' : 'text-[#9c5252]' }}">Akses AI Chat</p>
                            <p class="text-xs {{ $limitEnabled ? 'text-[#2f6b5c]' : 'text-[#9c5252]' }}">{{ $limitEnabled ? 'User dapat menggunakan AI' : 'Akses AI diblokir total' }}</p>
                        </div>
                        <button wire:click="$set('limitEnabled', !$limitEnabled)"
                            class="relative inline-flex h-7 w-12 items-center rounded-full transition-colors {{ $limitEnabled ? 'bg-[#527c70]' : 'bg-[#9c5252]' }}">
                            <span class="inline-block h-5 w-5 transform rounded-full bg-white shadow-none transition-transform {{ $limitEnabled ? 'translate-x-6' : 'translate-x-1' }}"></span>
                        </button>
                    </div>

                    {{-- Daily Limit --}}
                    <div class="space-y-1.5">
                        <label class="block text-sm font-bold text-[#344950]">
                            Kuota Harian (token)
                            <span class="font-normal text-[#71817f] text-xs ml-1">0 = unlimited</span>
                        </label>
                        <div class="relative">
                            <input
                                type="number" min="0" step="1000"
                                wire:model="dailyLimit"
                                class="w-full px-4 py-3 rounded-lg border border-[#cbd3d0] focus:outline-none focus:ring-2 focus:ring-[#527c70]/30 focus:border-[#527c70] text-sm font-semibold"
                                placeholder="Contoh: 50000"
                            />
                            @if((int)$dailyLimit > 0)
                                <span class="absolute right-3 top-1/2 -translate-y-1/2 text-xs text-[#71817f] font-medium">
                                    ≈ ${{ number_format((int)$dailyLimit * 0.14 / 1_000_000, 5) }}/hari
                                </span>
                            @endif
                        </div>
                        <p class="text-[11px] text-[#71817f]">Contoh preset: 10K=hemat, 50K=normal, 200K=intensif</p>
                    </div>

                    {{-- Monthly Limit --}}
                    <div class="space-y-1.5">
                        <label class="block text-sm font-bold text-[#344950]">
                            Kuota Bulanan (token)
                            <span class="font-normal text-[#71817f] text-xs ml-1">0 = unlimited</span>
                        </label>
                        <div class="relative">
                            <input
                                type="number" min="0" step="10000"
                                wire:model="monthlyLimit"
                                class="w-full px-4 py-3 rounded-lg border border-[#cbd3d0] focus:outline-none focus:ring-2 focus:ring-[#527c70]/30 focus:border-[#527c70] text-sm font-semibold"
                                placeholder="Contoh: 1000000"
                            />
                            @if((int)$monthlyLimit > 0)
                                <span class="absolute right-3 top-1/2 -translate-y-1/2 text-xs text-[#71817f] font-medium">
                                    ≈ ${{ number_format((int)$monthlyLimit * 0.14 / 1_000_000, 4) }}/bln
                                </span>
                            @endif
                        </div>
                    </div>

                    {{-- Notes --}}
                    <div class="space-y-1.5">
                        <label class="block text-sm font-bold text-[#344950]">Catatan Admin <span class="font-normal text-[#71817f]">(opsional)</span></label>
                        <input
                            type="text" wire:model="limitNotes"
                            placeholder="Mis: paket premium, trial 30 hari..."
                            class="w-full px-4 py-2.5 rounded-lg border border-[#cbd3d0] focus:outline-none focus:ring-2 focus:ring-[#527c70]/30 focus:border-[#527c70] text-sm"
                        />
                    </div>

                    {{-- Preset Buttons --}}
                    <div class="space-y-1.5">
                        <p class="text-xs font-bold text-[#64747a] uppercase tracking-wider">Preset Cepat</p>
                        <div class="flex flex-wrap gap-2">
                            <button type="button" wire:click="$set('dailyLimit', '10000')" class="px-3 py-1.5 rounded-lg bg-[#eef2ee] text-[#344950] text-xs font-semibold hover:bg-[#e6eae7] transition-colors">10K/hari</button>
                            <button type="button" wire:click="$set('dailyLimit', '50000')" class="px-3 py-1.5 rounded-lg bg-[#eef2ee] text-[#344950] text-xs font-semibold hover:bg-[#e6eae7] transition-colors">50K/hari</button>
                            <button type="button" wire:click="$set('dailyLimit', '100000')" class="px-3 py-1.5 rounded-lg bg-[#eef2ee] text-[#344950] text-xs font-semibold hover:bg-[#e6eae7] transition-colors">100K/hari</button>
                            <button type="button" wire:click="$set('monthlyLimit', '500000')" class="px-3 py-1.5 rounded-lg bg-[#f5f6f3] text-[#17343d] text-xs font-semibold hover:bg-[#e8efeb] transition-colors">500K/bln</button>
                            <button type="button" wire:click="$set('monthlyLimit', '1000000')" class="px-3 py-1.5 rounded-lg bg-[#f5f6f3] text-[#17343d] text-xs font-semibold hover:bg-[#e8efeb] transition-colors">1M/bln</button>
                        </div>
                    </div>
                </div>

                {{-- Modal Footer --}}
                <div class="px-6 pb-6 flex gap-3">
                    <button wire:click="$set('showLimitModal', false)"
                        class="flex-1 py-3 rounded-lg border border-[#cbd3d0] text-[#344950] font-bold text-sm hover:bg-[#f5f6f3] transition-colors">
                        Batal
                    </button>
                    <button wire:click="saveLimitModal"
                        class="flex-1 py-3 rounded-lg bg-[#315b50] text-white font-bold text-sm hover:bg-[#315b50] transition-colors shadow-none ">
                        <span wire:loading.remove wire:target="saveLimitModal">Simpan Kuota</span>
                        <span wire:loading wire:target="saveLimitModal">Menyimpan...</span>
                    </button>
                </div>
            </div>
        </div>
    @endif

</div>
