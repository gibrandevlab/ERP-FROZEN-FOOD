// config.js — konstanta bersama. Data dinamis dari Laravel masuk lewat window.KULKAS_CONFIG
// (diisi di resources/views/pameran.blade.php), jadi file JS ini tidak butuh sintaks Blade.
const CFG = window.KULKAS_CONFIG || {};
const R = CFG.routes || {};

export const KK = { dark: '#17343d', deep: '#102830', mid: '#1f4650', green: '#315b50', mint: '#b7d4ce', bg: '#f5f6f3' };
export const YOUTUBE_DEMO_URL = 'https://youtu.be/VynwmswQNlo';

export const LIVE_ORIGIN = CFG.origin || '';
export const PAM = (CFG.pameranAssets || '') + '/';
export const LOGO_URL = CFG.logoUrl || '';
export const MUSIC_URL = CFG.musicUrl || '';

export const FEATURED = CFG.featured || [];
export const STOCK_MATRIX = CFG.stockMatrix || [];

// Data papan 3D (dari App\Services\PameranBoardData)
export const COLD_BOARD = CFG.coldBoard || null;       // { name, total, productCount, items:[{name,qty,unit}] }
export const BOOTH_BOARD = CFG.boothBoard || null;     // sama
export const FINANCE_BOARD = CFG.financeBoard || null; // { year, income, expense, net, months:[{income,expense}x12] }

// Tablet "Stok Booth" bergilir menampilkan tiap lokasi aktif (board yang sama bentuknya).
export const LOCATION_BOARDS = CFG.locationBoards || [];

// Galeri foto produk untuk kotak di dalam kulkas 3D: [{ name, category, image, qty, unit }]
export const PRODUCT_GALLERY = CFG.productGallery || [];

// Tinggi & posisi meja counter (dipakai booth + speaker)
export const COUNTER_Y = 1.02;
export const COUNTER_Z = 0.72;

// Semua URL modul = halaman PUBLIK read-only (route pameran.*), bukan halaman 3D itu sendiri.
export const DEMO_MODULES = {
  preorder:  { title: 'Katalog Produk — 22 Produk, 5 Kategori',   url: R.katalog,                              group: 'customer_group' },
  qris:      { title: 'Info Booth & Kontak WhatsApp',             url: R.info,                                 group: 'customer_group' },
  track:     { title: 'Stok per Lokasi',                          url: R.stokLokasi,                           group: 'customer_group' },
  pos:       { title: 'Stok Booth Pameran',                       url: (R.stokLokasi || '') + '?lokasi=booth', group: 'pos_group' },
  history:   { title: 'Riwayat Transfer Gudang → Booth',          url: R.stokHistori,                          group: 'pos_group' },
  kds:       { title: 'Stok per Lokasi (Gudang, Freezer, Booth)', url: R.stokLokasi,                           group: null },
  inventory: { title: 'Cold Storage Utama (-20°C)',               url: (R.stokLokasi || '') + '?lokasi=gudang', group: null },
  forecast:  { title: 'Stok Menipis (Min Stok)',                  url: R.forecast,                             group: 'pylon_group' },
  finance:   { title: 'Laporan Laba/Rugi per Booth/Event',        url: R.pembukuan,                            group: 'pylon_group' },
};
