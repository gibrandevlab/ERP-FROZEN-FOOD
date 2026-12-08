@extends('layouts.pameran')

@section('title', $product->name)
@section('heading', $product->name)
@section('subheading', 'Detail produk & sebaran stok per lokasi — data read-only')

@section('content')
<div class="space-y-5">

    <div class="grid grid-cols-1 gap-5 lg:grid-cols-3">

        {{-- Kolom kiri: gambar + total stok --}}
        <div class="space-y-5">
            <div class="overflow-hidden rounded-lg border border-[#dce1de]/80 bg-white p-2">
                @if($product->image)
                    <img src="{{ asset('storage/' . ltrim($product->image, '/')) }}" alt="{{ $product->name }}"
                         class="aspect-square w-full rounded-lg object-cover" />
                @else
                    <div class="flex aspect-square w-full flex-col items-center justify-center rounded-lg bg-[#f5f6f3] text-[#71817f]">
                        <svg class="mb-2 h-16 w-16 text-[#a9beb5]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                        <span class="text-xs font-semibold">Tidak ada foto produk</span>
                    </div>
                @endif
            </div>

            <div class="rounded-lg border border-[#dce1de]/80 bg-white p-6 text-center">
                <p class="mb-1 text-xs font-extrabold uppercase tracking-widest text-[#71817f]">Total Stok Tersedia</p>
                <div class="flex items-end justify-center gap-2">
                    <p class="text-5xl font-extrabold tracking-tight text-[#172c35] sm:text-6xl">{{ number_format($total) }}</p>
                    <p class="mb-1.5 text-base font-bold text-[#71817f]">{{ $product->unit }}</p>
                </div>
            </div>
        </div>

        {{-- Kolom kanan: informasi + sebaran stok --}}
        <div class="space-y-5 lg:col-span-2">

            {{-- Informasi produk --}}
            <div class="overflow-hidden rounded-lg border border-[#dce1de]/80 bg-white">
                <div class="flex items-center justify-between border-b border-[#dce1de]/80 bg-[#f5f6f3]/80 px-6 py-4">
                    <h2 class="text-xs font-extrabold uppercase tracking-wider text-[#64747a]">Informasi Produk</h2>
                    <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-[10px] font-extrabold uppercase tracking-wider
                                 {{ $product->is_active ? 'border border-[#b7d4ce] bg-[#e8efeb] text-[#2f6b5c]' : 'border border-[#dce1de] bg-[#eef2ee] text-[#71817f]' }}">
                        {{ $product->is_active ? 'Aktif' : 'Nonaktif' }}
                    </span>
                </div>
                <div class="p-6">
                    <dl class="grid grid-cols-1 gap-5 text-sm sm:grid-cols-2">
                        <div>
                            <dt class="mb-1 text-xs font-bold uppercase tracking-wider text-[#71817f]">SKU Produk</dt>
                            <dd class="font-mono font-bold text-[#344950]">{{ $product->sku ?? '—' }}</dd>
                        </div>
                        <div>
                            <dt class="mb-1 text-xs font-bold uppercase tracking-wider text-[#71817f]">Kategori</dt>
                            <dd class="font-bold text-[#344950]">
                                @if($product->category)
                                    <span class="rounded-lg border border-[#dce1de] bg-[#f5f6f3] px-2.5 py-1 text-xs text-[#315b50]">{{ $product->category->name }}</span>
                                @else
                                    —
                                @endif
                            </dd>
                        </div>
                        <div>
                            <dt class="mb-1 text-xs font-bold uppercase tracking-wider text-[#71817f]">Lead Time Supplier</dt>
                            <dd class="font-extrabold text-[#344950]">{{ $product->lead_time ?? 0 }} Hari</dd>
                        </div>
                        <div class="rounded-lg border border-[#dce1de]/80 bg-[#f5f6f3] p-4">
                            <dt class="mb-1 text-xs font-bold uppercase tracking-wider text-[#71817f]">Harga Jual</dt>
                            <dd class="text-xl font-extrabold text-[#2f6b5c]">Rp {{ number_format($product->price, 0, ',', '.') }}</dd>
                        </div>
                        @if($product->description)
                            <div class="sm:col-span-2">
                                <dt class="mb-1 text-xs font-bold uppercase tracking-wider text-[#71817f]">Deskripsi Produk</dt>
                                <dd class="rounded-lg border border-[#dce1de]/80 bg-[#f5f6f3] p-4 text-xs font-medium leading-relaxed text-[#52646a] sm:text-sm">{{ $product->description }}</dd>
                            </div>
                        @endif
                    </dl>
                </div>
            </div>

            {{-- Sebaran stok per lokasi --}}
            <div class="overflow-hidden rounded-lg border border-[#dce1de]/80 bg-white">
                <div class="border-b border-[#e6eae7] px-5 py-4">
                    <h2 class="font-extrabold text-[#172c35]">Sebaran Stok per Lokasi</h2>
                    <p class="mt-1 text-xs text-[#64747a]">Jumlah produk ini yang tersedia di setiap lokasi.</p>
                </div>
                <div class="divide-y divide-[#e6eae7]">
                    @forelse($stocks as $stock)
                        <div class="flex items-center justify-between gap-4 px-5 py-3.5">
                            <div class="min-w-0">
                                <p class="truncate text-sm font-extrabold text-[#172c35]">{{ $stock->location?->name ?? 'Tanpa lokasi' }}</p>
                                @if($stock->location?->description)
                                    <p class="mt-0.5 text-xs text-[#71817f]">{{ $stock->location->description }}</p>
                                @endif
                            </div>
                            <p class="shrink-0 text-base font-extrabold text-[#315b50]">
                                {{ number_format($stock->quantity) }} <span class="text-xs text-[#71817f]">{{ $product->unit }}</span>
                            </p>
                        </div>
                    @empty
                        <p class="px-5 py-8 text-center text-sm font-semibold text-[#71817f]">Belum ada stok tersedia untuk produk ini.</p>
                    @endforelse
                </div>
            </div>
        </div>
    </div>

</div>
@endsection
