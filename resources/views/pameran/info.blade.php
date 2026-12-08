@extends('layouts.pameran')

@section('title', 'Info Booth')
@section('heading', 'Info Booth & Kontak')
@section('subheading', 'KULKAS — ERP Operasional Frozen Food, Bekasi')

@section('content')
<div id="info" class="space-y-5">

    <div class="rounded-lg border border-[#dce1de]/80 bg-white p-5">
        <span class="inline-flex rounded-lg bg-[#e8efeb] px-2.5 py-0.5 text-[10px] font-extrabold uppercase tracking-wider text-[#17343d]">Tentang Karya</span>
        <h1 class="mt-1 text-xl font-extrabold tracking-tight text-[#172c35]">KULKAS — ERP Operasional Frozen Food</h1>
        <p class="mt-1 text-xs font-medium leading-relaxed text-[#52646a]">
            Sistem pencatatan stok multi-lokasi, transfer gudang → booth, penjualan, opname, dan laporan laba/rugi per booth/event.
            Program Studi Sistem Informasi · Universitas Bina Sarana Informatika · Kelompok Alphabet (19.7A.07).
        </p>
    </div>

    <div class="overflow-hidden rounded-lg border border-[#dce1de]/80 bg-white">
        <div class="border-b border-[#e6eae7] px-5 py-4">
            <h2 class="font-extrabold text-[#172c35]">Lokasi Penyimpanan</h2>
            <p class="mt-1 text-xs text-[#64747a]">Jumlah stok tersimpan di setiap lokasi aktif.</p>
        </div>
        <div class="divide-y divide-[#e6eae7]">
            @forelse($locations as $loc)
                @php $t = $totals[$loc->id] ?? null; @endphp
                <a href="{{ route('pameran.stok-lokasi', ['lokasi' => $loc->id]) }}" class="flex items-center justify-between gap-4 px-5 py-3.5 transition-colors hover:bg-[#f5f6f3]/60">
                    <div class="min-w-0">
                        <p class="truncate text-sm font-extrabold text-[#172c35]">{{ $loc->name }}</p>
                        @if($loc->description)
                            <p class="mt-0.5 text-xs text-[#71817f]">{{ $loc->description }}</p>
                        @endif
                    </div>
                    <p class="shrink-0 text-base font-extrabold text-[#315b50]">
                        {{ number_format((int) ($t->total ?? 0)) }} <span class="text-xs text-[#71817f]">unit · {{ (int) ($t->produk ?? 0) }} produk</span>
                    </p>
                </a>
            @empty
                <p class="px-5 py-8 text-center text-sm font-semibold text-[#71817f]">Belum ada lokasi aktif.</p>
            @endforelse
        </div>
    </div>

    <div class="rounded-lg border border-[#dce1de]/80 bg-white p-5">
        <h2 class="font-extrabold text-[#172c35]">Alur Operasional</h2>
        <ol class="mt-3 space-y-2 text-sm font-medium text-[#344950]">
            <li><span class="font-extrabold text-[#315b50]">1.</span> Transfer stok dari gudang ke booth</li>
            <li><span class="font-extrabold text-[#315b50]">2.</span> Catat penjualan di booth</li>
            <li><span class="font-extrabold text-[#315b50]">3.</span> Opname sisa stok</li>
            <li><span class="font-extrabold text-[#315b50]">4.</span> Tarik balik sisa ke gudang</li>
        </ol>
    </div>

    @if($wa)
        <a href="https://wa.me/{{ $wa }}?text={{ rawurlencode('Halo KULKAS, saya ingin tanya produk frozen food.') }}" target="_blank" rel="noopener"
           class="flex items-center justify-center rounded-lg border border-[#315b50] bg-[#315b50] px-5 py-4 text-sm font-extrabold text-white transition-colors hover:bg-[#244e49]">
            Hubungi via WhatsApp
        </a>
    @endif

</div>
@endsection
