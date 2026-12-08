@extends('layouts.pameran')

@section('title', 'Katalog Produk')
@section('heading', 'Katalog Produk')
@section('subheading', $totalProduk . ' produk dalam ' . $groups->count() . ' kategori — data read-only')

@section('content')
<div class="space-y-6">

    {{-- Ringkasan kategori --}}
    <div class="flex flex-wrap gap-2">
        @foreach($groups as $kategori => $items)
            <a href="#kat-{{ \Illuminate\Support\Str::slug($kategori) }}"
               class="inline-flex items-center gap-2 rounded-lg border border-[#dce1de] bg-white px-3.5 py-2 text-xs font-extrabold text-[#52646a] transition-colors hover:border-[#c9dad3] hover:text-[#315b50]">
                {{ $kategori }}
                <span class="rounded-full bg-[#e8efeb] px-2 py-0.5 text-[10px] text-[#315b50]">{{ $items->count() }}</span>
            </a>
        @endforeach
    </div>

    @forelse($groups as $kategori => $items)
        <section id="kat-{{ \Illuminate\Support\Str::slug($kategori) }}" class="overflow-hidden rounded-lg border border-[#dce1de]/80 bg-white">
            <div class="flex items-center justify-between border-b border-[#e6eae7] px-5 py-4">
                <h2 class="font-extrabold text-[#172c35]">{{ $kategori }}</h2>
                <span class="inline-flex rounded-lg bg-[#e8efeb] px-2.5 py-0.5 text-[10px] font-extrabold uppercase tracking-wider text-[#17343d]">{{ $items->count() }} produk</span>
            </div>

            <div class="grid grid-cols-2 gap-4 p-4 lg:grid-cols-4">
                @foreach($items as $p)
                    @php $stok = (int) ($stokPerProduk[$p->id] ?? 0); @endphp
                    <a href="{{ route('pameran.produk', $p->slug) }}"
                       class="group overflow-hidden rounded-lg border border-[#dce1de]/80 bg-white transition-colors hover:border-[#c9dad3]">
                        @if($p->image)
                            <img src="{{ asset('storage/' . ltrim($p->image, '/')) }}" alt="{{ $p->name }}" loading="lazy"
                                 class="aspect-square w-full object-cover" />
                        @else
                            <div class="flex aspect-square w-full items-center justify-center bg-[#f5f6f3] text-xs font-semibold text-[#71817f]">Tanpa foto</div>
                        @endif
                        <div class="p-3">
                            <p class="truncate text-sm font-extrabold text-[#172c35]">{{ $p->name }}</p>
                            <p class="mt-1 text-sm font-extrabold text-[#2f6b5c]">Rp {{ number_format($p->price, 0, ',', '.') }}</p>
                            <p class="mt-1 text-xs font-semibold {{ $stok > 0 ? 'text-[#315b50]' : 'text-[#9c5252]' }}">
                                {{ $stok > 0 ? 'Stok ' . number_format($stok) . ' ' . $p->unit : 'Stok habis' }}
                            </p>
                        </div>
                    </a>
                @endforeach
            </div>
        </section>
    @empty
        <div class="rounded-lg border border-dashed border-[#cbd3d0] bg-white p-8 text-center">
            <p class="font-bold text-[#344950]">Belum ada produk aktif yang dapat ditampilkan.</p>
        </div>
    @endforelse

</div>
@endsection
