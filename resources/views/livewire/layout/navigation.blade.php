@php
    $navigationGroups = [
        'Utama' => [
            ['label' => 'Dashboard', 'route' => 'dashboard', 'icon' => 'home', 'active' => ['dashboard']],
            ['label' => 'Asisten AI', 'route' => 'chat.index', 'icon' => 'sparkles', 'active' => ['chat.*']],
        ],
        'Akses Cepat' => [
            ['label' => 'Tambah Produk', 'route' => 'stok.tambah', 'icon' => 'plus', 'active' => ['stok.tambah']],
            ['label' => 'Catat Transaksi', 'route' => 'pembukuan.tambah', 'icon' => 'pencil-square', 'active' => ['pembukuan.tambah']],
        ],
        'Stok & Inventaris' => [
            ['label' => 'Stok Produk', 'route' => 'stok.index', 'icon' => 'cube', 'active' => ['stok.index', 'stok.detail', 'stok.edit']],
            ['label' => 'Stok per Lokasi', 'route' => 'stok.lokasi', 'icon' => 'map-pin', 'active' => ['stok.lokasi']],
            ['label' => 'Mutasi Stok', 'route' => 'stok.histori', 'icon' => 'arrows-right-left', 'active' => ['stok.histori']],
            ['label' => 'Kategori', 'route' => 'kategori.index', 'icon' => 'tag', 'active' => ['kategori.*']],
            ['label' => 'Lokasi Stok', 'route' => 'lokasi.index', 'icon' => 'map-pin', 'active' => ['lokasi.*']],
        ],
        'Relasi Bisnis' => [
            ['label' => 'Pelanggan', 'route' => 'pelanggan.index', 'icon' => 'users', 'active' => ['pelanggan.*']],
            ['label' => 'Supplier', 'route' => 'supplier.index', 'icon' => 'building-storefront', 'active' => ['supplier.*']],
        ],
        'Pembelian' => [
            ['label' => 'Permintaan Pembelian', 'route' => 'purchase-request.index', 'icon' => 'document-text', 'active' => ['purchase-request.*']],
            ['label' => 'Persetujuan PR', 'route' => 'purchase-approval.index', 'icon' => 'clipboard-check', 'active' => ['purchase-approval.*']],
        ],
        'Perencanaan Restock' => [
            ['label' => 'Forecast Restock', 'route' => 'forecast.index', 'icon' => 'chart-bar', 'active' => ['forecast.*']],
            ['label' => 'SPK Restock', 'route' => 'spk.index', 'icon' => 'light-bulb', 'active' => ['spk.*']],
        ],
        'Keuangan' => [
            ['label' => 'Transaksi', 'route' => 'pembukuan.index', 'icon' => 'banknotes', 'active' => ['pembukuan.index', 'pembukuan.edit']],
            ['label' => 'Histori Transaksi', 'route' => 'pembukuan.histori', 'icon' => 'clock', 'active' => ['pembukuan.histori']],
            ['label' => 'Ringkasan', 'route' => 'pembukuan.ringkasan', 'icon' => 'chart-pie', 'active' => ['pembukuan.ringkasan']],
        ],
        'Administrasi' => [
            ['label' => 'Pengguna & Hak Akses', 'route' => 'admin.pengguna.index', 'icon' => 'user-group', 'active' => ['admin.pengguna.*']],
            ['label' => 'Penggunaan Token AI', 'route' => 'admin.token-usage.index', 'icon' => 'circle-stack', 'active' => ['admin.token-usage.*']],
            ['label' => 'Riwayat Aktivitas', 'route' => 'admin.audit-log.index', 'icon' => 'clipboard-document-list', 'active' => ['admin.audit-log.*']],
        ],
    ];
@endphp

<div class="flex h-full min-h-0 flex-col">
    <div class="flex items-center justify-between px-4 pb-2 pt-4">
        <p x-show="isMobile || !sidebarCollapsed" x-cloak class="text-[10px] font-extrabold uppercase tracking-[0.18em] text-[#71817f]">Menu Aplikasi</p>
        <button type="button" class="ml-auto rounded-lg p-2 text-[#71817f] transition hover:bg-[#f5f6f3] hover:text-[#344950] md:hidden"
                @click="sidebarOpen = false" aria-label="Tutup menu">
            <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
        </button>
    </div>

    <nav data-sidebar-navigation class="scrollbar-thin min-h-0 flex-1 overflow-y-auto overscroll-y-contain px-3 pb-4">
        @foreach ($navigationGroups as $group => $items)
            @php($isActiveGroup = collect($items)->contains(fn ($item) => request()->routeIs(...$item['active'])))
            <div class="mb-3" data-nav-group="{{ $group }}" @if ($isActiveGroup) data-active-nav-group="{{ $group }}" @endif>
                <button type="button"
                        x-show="isMobile || !sidebarCollapsed" x-cloak
                        @click="toggleGroup(@js($group))"
                        :aria-expanded="openGroups.includes(@js($group))"
                        class="mb-1 flex w-full items-center justify-between rounded-md px-2 py-1.5 text-left text-[10px] font-extrabold uppercase tracking-[0.12em] transition hover:bg-[#eef2ee] {{ $isActiveGroup ? 'text-[#315b50]' : 'text-[#71817f]' }}">
                    <span>{{ $group }}</span>
                    <svg class="h-3.5 w-3.5 transition-transform" :class="openGroups.includes(@js($group)) ? 'rotate-180' : ''" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="m6 9 6 6 6-6"/></svg>
                </button>
                @foreach ($items as $item)
                    @php($active = request()->routeIs(...$item['active']))
                    <div x-show="openGroups.includes(@js($group)) || sidebarCollapsed" x-cloak>
                        <a href="{{ route($item['route']) }}" wire:navigate
                           @click="playClick(); if (isMobile) sidebarOpen = false"
                           title="{{ $item['label'] }}"
                           aria-current="{{ $active ? 'page' : 'false' }}"
                           :class="sidebarCollapsed && !isMobile ? 'justify-center px-0' : ''"
                           class="btn-sound mb-0.5 flex items-center gap-3 rounded-lg border px-3 py-2.5 text-sm font-semibold transition-all
                                  {{ $active ? 'border-[#dce1de]/60 bg-[#e8efeb] text-[#315b50]' : 'border-transparent text-[#52646a] hover:bg-[#eef2ee] hover:text-[#244e49]' }}">
                            <span class="flex h-5 w-5 shrink-0 items-center justify-center text-[#647b73] {{ $active ? 'text-[#315b50]' : '' }}">
                            @switch($item['icon'])
                                @case('home')
                                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="m3 10 9-7 9 7M5 9v11h14V9M9 20v-6h6v6"/></svg>
                                    @break
                                @case('sparkles')
                                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="m12 3 1.8 5.2L19 10l-5.2 1.8L12 17l-1.8-5.2L5 10l5.2-1.8L12 3ZM19 16l1 2.5 2.5 1-2.5 1-1 2.5-1-2.5-2.5-1 2.5-1 1-2.5Z"/></svg>
                                    @break
                                @case('plus')
                                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 5v14m7-7H5"/></svg>
                                    @break
                                @case('pencil-square')
                                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="m16.5 3.5 4 4M4 20l4.5-1 11-11a2.1 2.1 0 0 0-3-3l-11 11L4 20ZM13 5H6a2 2 0 0 0-2 2v11a2 2 0 0 0 2 2h11a2 2 0 0 0 2-2v-7"/></svg>
                                    @break
                                @case('cube')
                                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="m12 3 9 4.5v9L12 21l-9-4.5v-9L12 3Zm0 0v9m9-4.5-9 4.5-9-4.5m9 4.5V21"/></svg>
                                    @break
                                @case('arrows-right-left')
                                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M7 7h14m0 0-4-4m4 4-4 4M17 17H3m0 0 4 4m-4-4 4-4"/></svg>
                                    @break
                                @case('tag')
                                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="m20 13-7 7-10-10V3h7l10 10ZM7 7h.01"/></svg>
                                    @break
                                @case('map-pin')
                                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M20 10c0 5-8 11-8 11S4 15 4 10a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="2.5" stroke-width="1.8"/></svg>
                                    @break
                                @case('users')
                                @case('user-group')
                                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M16 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2m6-10a4 4 0 1 0 0-8 4 4 0 0 0 0 8Zm10 10v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                                    @break
                                @case('building-storefront')
                                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M3 10h18l-1.5-6h-15L3 10Zm2 0v10h14V10M9 20v-6h6v6M3 10a3 3 0 0 0 6 0 3 3 0 0 0 6 0 3 3 0 0 0 6 0"/></svg>
                                    @break
                                @case('document-text')
                                @case('clipboard-document-list')
                                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M8 4H5a2 2 0 0 0-2 2v14h15a2 2 0 0 0 2-2v-3M8 4a2 2 0 0 0 2 2h4a2 2 0 0 0 2-2m-8 0a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2m4 1v7m-3.5-3.5h7M7 11h6M7 15h5"/></svg>
                                    @break
                                @case('clipboard-check')
                                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M8 4H5a2 2 0 0 0-2 2v14h15a2 2 0 0 0 2-2v-3M8 4a2 2 0 0 0 2 2h4a2 2 0 0 0 2-2m-8 0a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2m1 6 2 2 4-4"/></svg>
                                    @break
                                @case('chart-bar')
                                @case('chart-pie')
                                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M4 19V9h4v10H4Zm6 0V5h4v14h-4Zm6 0v-7h4v7h-4Z"/></svg>
                                    @break
                                @case('light-bulb')
                                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 18h6m-5 3h4m-2-19a7 7 0 0 0-4 12.75c.6.4 1 1.1 1 1.75h6c0-.65.4-1.35 1-1.75A7 7 0 0 0 12 2Z"/></svg>
                                    @break
                                @case('banknotes')
                                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M3 6h18v13H3zM7 6V4h14v13h-3m-6-2a3 3 0 1 0 0-6 3 3 0 0 0 0 6ZM6 10v1m12 3v1"/></svg>
                                    @break
                                @case('clock')
                                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><circle cx="12" cy="12" r="9" stroke-width="1.8"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 7v5l3 2"/></svg>
                                    @break
                                @case('circle-stack')
                                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><ellipse cx="12" cy="5" rx="8" ry="3" stroke-width="1.8"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M4 5v14c0 1.66 3.58 3 8 3s8-1.34 8-3V5M4 12c0 1.66 3.58 3 8 3s8-1.34 8-3"/></svg>
                                    @break
                                @case('user')
                                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><circle cx="12" cy="8" r="4" stroke-width="1.8"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M4 21a8 8 0 0 1 16 0"/></svg>
                                    @break
                                @case('logout')
                                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M10 17l5-5-5-5m5 5H3m9-9h6a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-6"/></svg>
                                    @break
                            @endswitch
                            </span>
                            <span x-show="isMobile || !sidebarCollapsed" x-cloak class="min-w-0 flex-1 truncate">{{ $item['label'] }}</span>
                            @if ($active)
                                <span x-show="isMobile || !sidebarCollapsed" x-cloak class="ml-auto h-1.5 w-1.5 shrink-0 rounded-full bg-[#315b50]"></span>
                            @endif
                        </a>
                    </div>
                @endforeach
            </div>
        @endforeach
    </nav>

    <div class="border-t border-[#dce1de]/70 p-3">
        <a href="{{ route('profile') }}" wire:navigate
           @click="playClick(); if (isMobile) sidebarOpen = false"
           title="Profil"
           :class="sidebarCollapsed && !isMobile ? 'justify-center px-0' : ''"
           class="mb-1 flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-semibold transition
                  {{ request()->routeIs('profile') ? 'bg-[#e8efeb] text-[#315b50]' : 'text-[#52646a] hover:bg-[#f5f6f3] hover:text-[#344950]' }}">
            <span class="flex h-5 w-5 shrink-0 items-center justify-center text-[#647b73]">
                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><circle cx="12" cy="8" r="4" stroke-width="1.8"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M4 21a8 8 0 0 1 16 0"/></svg>
            </span>
            <span x-show="isMobile || !sidebarCollapsed" x-cloak>Profil</span>
        </a>
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit" title="Keluar" :class="sidebarCollapsed && !isMobile ? 'justify-center px-0' : ''"
                    class="flex w-full items-center gap-3 rounded-lg px-3 py-2.5 text-left text-sm font-semibold text-[#71817f] transition hover:bg-[#f7eceb] hover:text-[#9c5252]">
                <span class="flex h-5 w-5 shrink-0 items-center justify-center">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M10 17l5-5-5-5m5 5H3m9-9h6a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-6"/></svg>
                </span>
                <span x-show="isMobile || !sidebarCollapsed" x-cloak>Keluar</span>
            </button>
        </form>
    </div>
</div>
