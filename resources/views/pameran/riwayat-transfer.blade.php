@extends('layouts.pameran')

@section('title', 'Riwayat Transfer Stok')
@section('heading', 'Riwayat Transfer Stok')
@section('subheading', 'Pergerakan stok masuk & keluar antar lokasi — data read-only')

@section('content')
<div class="space-y-5">

    {{-- Ringkasan --}}
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <div class="rounded-lg border border-[#dce1de]/80 bg-white p-5">
            <span class="block text-xs font-bold uppercase tracking-wider text-[#71817f]">Total Masuk</span>
            <p class="mt-1 text-2xl font-extrabold text-[#315b50]">{{ number_format($totalMasuk) }} <span class="text-sm text-[#71817f]">unit</span></p>
        </div>
        <div class="rounded-lg border border-[#dce1de]/80 bg-white p-5">
            <span class="block text-xs font-bold uppercase tracking-wider text-[#71817f]">Total Keluar</span>
            <p class="mt-1 text-2xl font-extrabold text-[#8a6a2f]">{{ number_format($totalKeluar) }} <span class="text-sm text-[#71817f]">unit</span></p>
        </div>
        <div class="rounded-lg border border-[#dce1de]/80 bg-white p-5">
            <span class="block text-xs font-bold uppercase tracking-wider text-[#71817f]">Mutasi Ditampilkan</span>
            <p class="mt-1 text-2xl font-extrabold text-[#17343d]">{{ number_format($movements->count()) }}</p>
        </div>
    </div>

    {{-- Tabel mutasi --}}
    <div class="overflow-hidden rounded-lg border border-[#dce1de]/80 bg-white">
        <div class="border-b border-[#e6eae7] px-5 py-4">
            <h2 class="font-extrabold text-[#172c35]">50 Mutasi Terbaru</h2>
            <p class="mt-1 text-xs text-[#64747a]">Gabungan catatan transfer gudang → booth dan transaksi penjualan.</p>
        </div>

        {{-- Mobile cards --}}
        <div class="divide-y divide-[#e6eae7] sm:hidden">
            @forelse($movements as $m)
                <div class="px-5 py-4">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="truncate text-sm font-extrabold text-[#172c35]">
                                {{ $m->product?->name ?? ($m->items->first()?->product_name ?? $m->title) }}
                            </p>
                            <p class="mt-0.5 text-[11px] font-medium text-[#71817f]">{{ $m->date?->format('d M Y') }}</p>
                        </div>
                        @if($m->items->isNotEmpty())
                            <span class="shrink-0 rounded-full px-2.5 py-1 text-xs font-extrabold {{ $m->type === 'expense' ? 'border border-[#dce1de] bg-[#f5f6f3] text-[#315b50]' : 'border border-[#ddcba7] bg-[#f7f1e4] text-[#5e4820]' }}">
                                {{ $m->type === 'expense' ? '+' : '-' }}{{ number_format($m->items->sum('quantity')) }} unit
                            </span>
                        @else
                            <span class="shrink-0 rounded-full px-2.5 py-1 text-xs font-extrabold {{ $m->stock_movement === 'in' ? 'border border-[#dce1de] bg-[#f5f6f3] text-[#315b50]' : 'border border-[#ddcba7] bg-[#f7f1e4] text-[#5e4820]' }}">
                                {{ $m->stock_movement === 'in' ? '+' : '-' }}{{ number_format($m->quantity) }} unit
                            </span>
                        @endif
                    </div>
                    @if($m->items->isNotEmpty())
                        <div class="mt-1.5 space-y-0.5">
                            @foreach($m->items as $item)
                                <p class="text-xs text-[#64747a]">{{ $item->product_name }} × {{ $item->quantity }} · {{ $item->location_name }}</p>
                            @endforeach
                        </div>
                    @elseif($m->location)
                        <p class="mt-1.5 text-xs font-medium text-[#64747a]">{{ $m->location->name }}</p>
                    @endif
                </div>
            @empty
                <p class="px-5 py-10 text-center text-sm font-semibold text-[#71817f]">Belum ada mutasi stok.</p>
            @endforelse
        </div>

        {{-- Desktop table --}}
        <div class="hidden overflow-x-auto sm:block">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="border-b border-[#dce1de]/80 bg-[#f5f6f3]/80 text-[11px] font-extrabold uppercase tracking-wider text-[#64747a]">
                        <th class="px-6 py-4">Tanggal</th>
                        <th class="px-6 py-4">Produk</th>
                        <th class="px-6 py-4">Lokasi</th>
                        <th class="px-6 py-4 text-center">Arah</th>
                        <th class="px-6 py-4 text-right">Qty</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#e6eae7] text-xs font-medium text-[#344950] sm:text-sm">
                    @forelse($movements as $m)
                        @php
                            $masuk = $m->items->isNotEmpty() ? $m->type === 'expense' : $m->stock_movement === 'in';
                        @endphp
                        <tr class="transition-colors hover:bg-[#f5f6f3]/30">
                            <td class="whitespace-nowrap px-6 py-4 text-xs font-semibold text-[#71817f]">{{ $m->date?->format('d M Y') }}</td>
                            <td class="px-6 py-4">
                                <p class="font-extrabold text-[#172c35]">
                                    @if($m->items->isNotEmpty())
                                        @foreach($m->items as $item)
                                            {{ $item->product_name }} × {{ $item->quantity }}@if(! $loop->last); @endif
                                        @endforeach
                                    @else
                                        {{ $m->product?->name ?? $m->title }}
                                    @endif
                                </p>
                                <p class="mt-0.5 text-xs font-medium text-[#71817f]">{{ $m->title }}</p>
                            </td>
                            <td class="px-6 py-4 text-xs font-medium text-[#64747a]">
                                @if($m->items->isNotEmpty())
                                    @foreach($m->items as $item)
                                        <p>{{ $item->location_name }}</p>
                                    @endforeach
                                @else
                                    {{ $m->location?->name ?? '—' }}
                                @endif
                            </td>
                            <td class="px-6 py-4 text-center">
                                <span class="inline-flex rounded-full px-2.5 py-1 text-[10px] font-extrabold uppercase tracking-wider {{ $masuk ? 'border border-[#dce1de] bg-[#f5f6f3] text-[#315b50]' : 'border border-[#ddcba7] bg-[#f7f1e4] text-[#5e4820]' }}">
                                    {{ $masuk ? 'Masuk' : 'Keluar' }}
                                </span>
                            </td>
                            <td class="px-6 py-4 text-right font-extrabold {{ $masuk ? 'text-[#315b50]' : 'text-[#5e4820]' }}">
                                @if($m->items->isNotEmpty())
                                    @foreach($m->items as $item)
                                        <p>{{ $m->type === 'expense' ? '+' : '-' }}{{ number_format($item->quantity) }}</p>
                                    @endforeach
                                @else
                                    {{ $m->stock_movement === 'in' ? '+' : '-' }}{{ number_format($m->quantity) }}
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-6 py-12 text-center text-sm font-semibold text-[#71817f]">Belum ada mutasi stok.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

</div>
@endsection
