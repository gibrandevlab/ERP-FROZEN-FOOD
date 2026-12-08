@extends('layouts.pameran')

@section('title', 'Stok per Lokasi')
@section('heading', 'Stok per Lokasi')
@section('subheading', 'Isi lokasi, mutasi terbaru, dan detail pembelian — data read-only')

@section('content')
<div class="space-y-5">

    {{-- Tab lokasi (read-only, tautan GET) --}}
    <div class="flex flex-wrap gap-2">
        @foreach($locations as $loc)
            <a href="{{ route('pameran.stok-lokasi', ['lokasi' => $loc->id]) }}"
               class="inline-flex items-center gap-2 rounded-lg border px-3.5 py-2 text-xs font-extrabold transition-colors
                      {{ $selected && $selected->id === $loc->id
                            ? 'border-[#315b50] bg-[#315b50] text-white'
                            : 'border-[#dce1de] bg-white text-[#52646a] hover:border-[#c9dad3] hover:text-[#315b50]' }}">
                <span class="h-1.5 w-1.5 rounded-full {{ $loc->is_active ? 'bg-[#22c55e]' : 'bg-[#cbd3d0]' }}"></span>
                {{ $loc->name }}
            </a>
        @endforeach
    </div>

    @if($selected)
        {{-- Ringkasan lokasi terpilih --}}
        <div class="rounded-lg border border-[#dce1de]/80 bg-white p-5">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <span class="inline-flex rounded-lg bg-[#e8efeb] px-2.5 py-0.5 text-[10px] font-extrabold uppercase tracking-wider text-[#17343d]">Lokasi Aktif</span>
                    <h1 class="mt-1 text-xl font-extrabold tracking-tight text-[#172c35]">{{ $selected->name }}</h1>
                    @if($selected->description)
                        <p class="mt-0.5 text-xs font-medium text-[#52646a]">{{ $selected->description }}</p>
                    @endif
                </div>
                <div class="flex gap-2">
                    <div class="rounded-lg border border-[#dce1de]/80 bg-[#f5f6f3] px-4 py-2 text-center">
                        <p class="text-[10px] font-bold uppercase tracking-wider text-[#71817f]">Produk</p>
                        <p class="text-lg font-extrabold text-[#172c35]">{{ $stocks->count() }}</p>
                    </div>
                    <div class="rounded-lg border border-[#dce1de]/80 bg-[#f5f6f3] px-4 py-2 text-center">
                        <p class="text-[10px] font-bold uppercase tracking-wider text-[#71817f]">Total Unit</p>
                        <p class="text-lg font-extrabold text-[#315b50]">{{ number_format($stocks->sum('quantity')) }}</p>
                    </div>
                </div>
            </div>
        </div>

        <div class="grid grid-cols-1 gap-5 lg:grid-cols-2">

            {{-- Daftar stok --}}
            <section class="overflow-hidden rounded-lg border border-[#dce1de]/80 bg-white">
                <div class="border-b border-[#e6eae7] px-5 py-4">
                    <h2 class="font-extrabold text-[#172c35]">Isi Lokasi</h2>
                    <p class="mt-1 text-xs text-[#64747a]">Daftar produk yang tersimpan di lokasi ini.</p>
                </div>
                <div class="divide-y divide-[#e6eae7]">
                    @forelse($stocks as $stock)
                        <div class="flex items-center justify-between gap-4 px-5 py-3.5">
                            <div class="min-w-0">
                                <p class="truncate text-sm font-extrabold text-[#172c35]">{{ $stock->product->name }}</p>
                                <p class="mt-0.5 text-xs text-[#71817f]">
                                    {{ $stock->product->category?->name ?? 'Tanpa kategori' }}
                                    @if($stock->product->sku) · {{ $stock->product->sku }} @endif
                                </p>
                            </div>
                            <p class="shrink-0 text-base font-extrabold text-[#315b50]">
                                {{ number_format($stock->quantity) }} <span class="text-xs text-[#71817f]">{{ $stock->product->unit }}</span>
                            </p>
                        </div>
                    @empty
                        <p class="px-5 py-8 text-center text-sm font-semibold text-[#71817f]">Belum ada stok di lokasi ini.</p>
                    @endforelse
                </div>
            </section>

            {{-- Mutasi terbaru --}}
            <section class="overflow-hidden rounded-lg border border-[#dce1de]/80 bg-white">
                <div class="border-b border-[#e6eae7] px-5 py-4">
                    <h2 class="font-extrabold text-[#172c35]">Mutasi Terbaru</h2>
                    <p class="mt-1 text-xs text-[#64747a]">Transaksi terakhir yang mengubah stok di lokasi ini.</p>
                </div>
                <div class="divide-y divide-[#e6eae7]">
                    @forelse($movements as $item)
                        <div class="px-5 py-3.5">
                            <div class="flex items-start justify-between gap-4">
                                <div class="min-w-0">
                                    <p class="truncate text-sm font-extrabold text-[#172c35]">{{ $item->product_name }}</p>
                                    <p class="mt-0.5 text-xs text-[#64747a]">
                                        {{ $item->ledger?->title }} · {{ $item->ledger?->date?->format('d M Y') }}
                                    </p>
                                </div>
                                <p class="shrink-0 text-sm font-extrabold {{ $item->ledger?->type === 'expense' ? 'text-[#315b50]' : 'text-[#8a6a2f]' }}">
                                    {{ $item->ledger?->type === 'expense' ? '+' : '-' }}{{ number_format($item->quantity) }} {{ $item->product?->unit ?? 'unit' }}
                                </p>
                            </div>
                        </div>
                    @empty
                        <p class="px-5 py-8 text-center text-sm font-semibold text-[#71817f]">Belum ada mutasi stok untuk lokasi ini.</p>
                    @endforelse
                </div>
            </section>
        </div>
    @else
        <div class="rounded-lg border border-dashed border-[#cbd3d0] bg-white p-8 text-center">
            <p class="font-bold text-[#344950]">Belum ada lokasi aktif yang dapat ditampilkan.</p>
        </div>
    @endif

</div>
@endsection
