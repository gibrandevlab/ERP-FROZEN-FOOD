@extends('layouts.pameran')

@section('title', 'Laba / Rugi')
@section('heading', 'Laporan Laba / Rugi')
@section('subheading', 'Rekapitulasi pemasukan, pengeluaran, dan laba bersih per bulan — data read-only')

@section('content')
<div class="space-y-5">

    {{-- Pemilih tahun (tautan GET, read-only) --}}
    <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-[#dce1de]/80 bg-white px-5 py-4">
        <div>
            <span class="inline-flex rounded-lg bg-[#e8efeb] px-2.5 py-0.5 text-[10px] font-extrabold uppercase tracking-wider text-[#17343d]">Laporan Tahunan</span>
            <p class="mt-1 text-sm font-extrabold text-[#172c35]">Tahun Anggaran {{ $tahun }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
            @foreach($tahunTersedia as $y)
                <a href="{{ route('pameran.laba-rugi', ['tahun' => $y]) }}"
                   class="inline-flex items-center rounded-lg border px-3.5 py-2 text-xs font-extrabold transition-colors
                          {{ $y === $tahun
                                ? 'border-[#315b50] bg-[#315b50] text-white'
                                : 'border-[#dce1de] bg-white text-[#52646a] hover:border-[#c9dad3] hover:text-[#315b50]' }}">
                    {{ $y }}
                </a>
            @endforeach
        </div>
    </div>

    {{-- KPI tahunan --}}
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <div class="rounded-lg border border-[#b7d4ce]/80 bg-white p-5">
            <span class="block text-xs font-bold uppercase tracking-wider text-[#71817f]">Total Pemasukan</span>
            <p class="mt-1 text-2xl font-extrabold text-[#2f6b5c]">Rp {{ number_format($totalIncome, 0, ',', '.') }}</p>
        </div>
        <div class="rounded-lg border border-[#ead6d4]/80 bg-white p-5">
            <span class="block text-xs font-bold uppercase tracking-wider text-[#71817f]">Total Pengeluaran</span>
            <p class="mt-1 text-2xl font-extrabold text-[#9c5252]">Rp {{ number_format($totalExpense, 0, ',', '.') }}</p>
        </div>
        <div class="rounded-lg border border-[#dce1de]/80 bg-white p-5">
            <span class="block text-xs font-bold uppercase tracking-wider {{ $totalLaba >= 0 ? 'text-[#315b50]' : 'text-[#9c5252]' }}">Laba / Rugi Bersih</span>
            <p class="mt-1 text-2xl font-extrabold {{ $totalLaba >= 0 ? 'text-[#315b50]' : 'text-[#9c5252]' }}">
                {{ $totalLaba < 0 ? '-Rp ' . number_format(abs($totalLaba), 0, ',', '.') : 'Rp ' . number_format($totalLaba, 0, ',', '.') }}
            </p>
        </div>
    </div>

    {{-- Tabel per bulan --}}
    <div class="overflow-hidden rounded-lg border border-[#dce1de]/80 bg-white">
        <div class="border-b border-[#e6eae7] px-5 py-4">
            <h2 class="font-extrabold text-[#172c35]">Rincian per Bulan</h2>
            <p class="mt-1 text-xs text-[#64747a]">Nilai berdasarkan transaksi berstatus terbayar pada tahun {{ $tahun }}.</p>
        </div>

        {{-- Mobile cards --}}
        <div class="divide-y divide-[#e6eae7] sm:hidden">
            @foreach($rows as $row)
                <div class="px-5 py-4">
                    <div class="flex items-center justify-between gap-3">
                        <p class="text-sm font-extrabold text-[#172c35]">{{ $row['bulan'] }}</p>
                        <p class="text-sm font-extrabold {{ $row['laba'] > 0 ? 'text-[#315b50]' : ($row['laba'] < 0 ? 'text-[#9c5252]' : 'text-[#71817f]') }}">
                            @if($row['income'] == 0 && $row['expense'] == 0) —
                            @elseif($row['laba'] >= 0) Rp {{ number_format($row['laba'], 0, ',', '.') }}
                            @else -Rp {{ number_format(abs($row['laba']), 0, ',', '.') }}
                            @endif
                        </p>
                    </div>
                    <div class="mt-2 flex gap-4 text-[11px] font-semibold text-[#64747a]">
                        <span>Masuk: <span class="text-[#2f6b5c]">{{ $row['income'] > 0 ? 'Rp ' . number_format($row['income'], 0, ',', '.') : '—' }}</span></span>
                        <span>Keluar: <span class="text-[#9c5252]">{{ $row['expense'] > 0 ? 'Rp ' . number_format($row['expense'], 0, ',', '.') : '—' }}</span></span>
                    </div>
                </div>
            @endforeach
        </div>

        {{-- Desktop table --}}
        <div class="hidden overflow-x-auto sm:block">
            <table class="w-full border-collapse text-left">
                <thead>
                    <tr class="border-b border-[#dce1de]/80 bg-[#f5f6f3]/80 text-[11px] font-extrabold uppercase tracking-wider text-[#64747a]">
                        <th class="px-6 py-4">Bulan</th>
                        <th class="px-6 py-4 text-right">Pemasukan</th>
                        <th class="px-6 py-4 text-right">Pengeluaran</th>
                        <th class="px-6 py-4 text-right">Laba Bersih</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#e6eae7] text-xs font-medium text-[#344950] sm:text-sm">
                    @foreach($rows as $row)
                        <tr class="{{ $row['income'] == 0 && $row['expense'] == 0 ? 'bg-[#f5f6f3]/30 text-[#71817f]' : 'transition-colors hover:bg-[#f5f6f3]/30' }}">
                            <td class="px-6 py-4 font-extrabold text-[#172c35]">{{ $row['bulan'] }}</td>
                            <td class="px-6 py-4 text-right font-bold {{ $row['income'] > 0 ? 'text-[#2f6b5c]' : 'text-[#71817f]' }}">
                                {{ $row['income'] > 0 ? 'Rp ' . number_format($row['income'], 0, ',', '.') : '—' }}
                            </td>
                            <td class="px-6 py-4 text-right font-bold {{ $row['expense'] > 0 ? 'text-[#9c5252]' : 'text-[#71817f]' }}">
                                {{ $row['expense'] > 0 ? 'Rp ' . number_format($row['expense'], 0, ',', '.') : '—' }}
                            </td>
                            <td class="px-6 py-4 text-right font-extrabold {{ $row['laba'] > 0 ? 'text-[#315b50]' : ($row['laba'] < 0 ? 'text-[#9c5252]' : 'text-[#71817f]') }}">
                                @if($row['income'] == 0 && $row['expense'] == 0) —
                                @elseif($row['laba'] >= 0) Rp {{ number_format($row['laba'], 0, ',', '.') }}
                                @else -Rp {{ number_format(abs($row['laba']), 0, ',', '.') }}
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

</div>
@endsection
