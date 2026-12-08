@extends('layouts.pameran')

@section('title', 'Stok Menipis')
@section('heading', 'Stok Menipis & Rencana Restock')
@section('subheading', 'Prakiraan kebutuhan barang berdasarkan penjualan terakhir — data read-only')

@section('content')
<div class="space-y-5">

    {{-- KPI --}}
    <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
        <div class="rounded-lg border border-[#ead6d4]/80 bg-white p-5">
            <span class="text-xs font-bold text-[#64747a]">Kritis</span>
            <p class="mt-2 text-2xl font-extrabold tracking-tight text-[#9c5252] sm:text-3xl">{{ $summary['kritis'] }}</p>
            <p class="mt-2 border-t border-[#e6eae7] pt-2 text-[10px] font-semibold text-[#71817f]">Stok habis sebelum lead time</p>
        </div>
        <div class="rounded-lg border border-[#ddcba7]/80 bg-white p-5">
            <span class="text-xs font-bold text-[#64747a]">Perlu Restock</span>
            <p class="mt-2 text-2xl font-extrabold tracking-tight text-[#5e4820] sm:text-3xl">{{ $summary['perhatian'] }}</p>
            <p class="mt-2 border-t border-[#e6eae7] pt-2 text-[10px] font-semibold text-[#71817f]">Stok menyentuh reorder point</p>
        </div>
        <div class="rounded-lg border border-[#dce1de]/80 bg-white p-5">
            <span class="text-xs font-bold text-[#64747a]">Estimasi Biaya</span>
            <p class="mt-2 text-lg font-extrabold tracking-tight text-[#17343d] sm:text-2xl">Rp {{ number_format($summary['estimated_cost'], 0, ',', '.') }}</p>
            <p class="mt-2 border-t border-[#e6eae7] pt-2 text-[10px] font-semibold text-[#71817f]">Total saran beli × HPP</p>
        </div>
        <div class="rounded-lg border border-[#b7d4ce]/80 bg-white p-5">
            <span class="text-xs font-bold text-[#64747a]">Akurasi (MAPE)</span>
            <p class="mt-2 text-2xl font-extrabold tracking-tight text-[#2f6b5c] sm:text-3xl">
                {{ $summary['average_mape'] === null ? '—' : number_format($summary['average_mape'], 1, ',', '.') . '%' }}
            </p>
            <p class="mt-2 border-t border-[#e6eae7] pt-2 text-[10px] font-semibold text-[#71817f]">Rata-rata error peramalan</p>
        </div>
    </div>

    {{-- Tabel --}}
    <div class="overflow-hidden rounded-lg border border-[#dce1de] bg-white">
        <div class="border-b border-[#e6eae7] px-5 py-4">
            <h2 class="text-sm font-extrabold text-[#172c35]">Prakiraan per Produk</h2>
            <p class="text-[11px] font-medium text-[#64747a]">{{ $rows->count() }} produk ditampilkan · riwayat 90 hari · target stok 30 hari</p>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full min-w-[860px] text-left text-sm">
                <thead class="bg-[#f5f6f3] text-[10px] uppercase text-[#64747a]">
                    <tr>
                        <th class="px-3 py-3">Produk</th>
                        <th class="px-3 py-3 text-right">Stok</th>
                        <th class="px-3 py-3 text-right">Laju / hari</th>
                        <th class="px-3 py-3 text-right">Sisa Hari</th>
                        <th class="px-3 py-3 text-right">Saran Beli</th>
                        <th class="px-3 py-3 text-center">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#e6eae7]">
                    @forelse($rows as $row)
                        @php
                            $badge = match ($row['status']) {
                                'kritis'          => 'bg-[#f7eceb] text-[#9c5252]',
                                'perhatian'       => 'bg-[#f7f1e4] text-[#5e4820]',
                                'tanpa_penjualan' => 'bg-[#eef2ee] text-[#64747a]',
                                default           => 'bg-[#e8efeb] text-[#2f6b5c]',
                            };
                            $label = match ($row['status']) {
                                'kritis'          => 'Kritis',
                                'perhatian'       => 'Perlu Restock',
                                'tanpa_penjualan' => 'Tanpa Penjualan',
                                default           => 'Aman',
                            };
                        @endphp
                        <tr class="hover:bg-[#f5f6f3]/60 {{ $row['status'] === 'kritis' ? 'bg-[#f7eceb]/30' : '' }}">
                            <td class="px-3 py-3">
                                <div class="font-bold text-[#172c35]">{{ $row['name'] }}</div>
                                <div class="text-[11px] text-[#71817f]">
                                    {{ $row['category'] }}@if($row['sku']) · {{ $row['sku'] }} @endif
                                </div>
                            </td>
                            <td class="px-3 py-3 text-right font-semibold tabular-nums text-[#344950]">
                                {{ number_format($row['stock'], 0, ',', '.') }}
                                <div class="text-[10px] font-medium text-[#71817f]">min {{ $row['min_stock'] }}</div>
                            </td>
                            <td class="px-3 py-3 text-right tabular-nums text-[#344950]">{{ number_format($row['daily_rate'], 2, ',', '.') }}</td>
                            <td class="px-3 py-3 text-right tabular-nums font-semibold {{ $row['days_remaining'] !== null && $row['days_remaining'] <= $row['lead_time_used'] ? 'text-[#9c5252]' : 'text-[#344950]' }}">
                                {{ $row['days_remaining'] === null ? '—' : number_format($row['days_remaining'], 1, ',', '.') }}
                            </td>
                            <td class="px-3 py-3 text-right">
                                @if($row['recommended_qty'] > 0)
                                    <div class="font-extrabold tabular-nums text-[#17343d]">+{{ number_format($row['recommended_qty'], 0, ',', '.') }} {{ $row['unit'] }}</div>
                                    <div class="text-[10px] text-[#71817f]">Rp {{ number_format($row['estimated_cost'], 0, ',', '.') }}</div>
                                @else
                                    <span class="text-[#a9beb5]">—</span>
                                @endif
                            </td>
                            <td class="px-3 py-3 text-center">
                                <span class="inline-flex rounded-full px-2.5 py-1 text-[10px] font-extrabold uppercase tracking-wide {{ $badge }}">{{ $label }}</span>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-12 text-center text-sm text-[#71817f]">Belum ada data prakiraan.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

</div>
@endsection
