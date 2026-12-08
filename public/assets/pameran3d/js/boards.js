// boards.js — tekstur papan 3D yang langsung menampilkan DATA ASLI sejak awal:
//   • coldPanelTexture()    panel digital kulkas (suhu + stok gudang)
//   • createBoothScreen()   layar tablet "Stok Booth" (bisa digilir antar lokasi)
//   • financeTotemTexture() totem laba/rugi (KPI + grafik 12 bulan)
//   • frostTexture()        embun di pintu kaca kulkas
import { renderer, requestRender } from './core.js';
import { cv, tex } from './textures.js';
import { KK, COLD_BOARD, BOOTH_BOARD, FINANCE_BOARD, LOCATION_BOARDS } from './config.js';

const FONT = '"Plus Jakarta Sans",sans-serif';
const MONO = '"JetBrains Mono",monospace';

const num = n => new Intl.NumberFormat('id-ID').format(Math.round(n || 0));

export function rupiahShort(n) {
  const a = Math.abs(n || 0), s = n < 0 ? '-' : '';
  if (a >= 1e9) return `${s}Rp ${(a / 1e9).toFixed(1).replace('.', ',')} M`;
  if (a >= 1e6) return `${s}Rp ${(a / 1e6).toFixed(1).replace('.', ',')} jt`;
  if (a >= 1e3) return `${s}Rp ${Math.round(a / 1e3)} rb`;
  return `${s}Rp ${Math.round(a)}`;
}

function fitText(ctx, text, maxW) {
  const s = String(text ?? '');
  if (ctx.measureText(s).width <= maxW) return s;
  let t = s;
  while (t.length > 1 && ctx.measureText(t + '…').width > maxW) t = t.slice(0, -1);
  return t + '…';
}
function rrect(ctx, x, y, w, h, r) { ctx.beginPath(); if (ctx.roundRect) ctx.roundRect(x, y, w, h, r); else ctx.rect(x, y, w, h); }

// Gambar ulang setelah font web selesai dimuat, supaya teks tidak jatuh ke font cadangan.
function liveTex(w, h, draw) {
  const [c, ctx] = cv(w, h);
  draw(ctx, w, h);
  const t = tex(c);
  t.anisotropy = Math.min(8, renderer.capabilities.getMaxAnisotropy());
  if (document.fonts && document.fonts.ready) {
    document.fonts.ready.then(() => { draw(ctx, w, h); t.needsUpdate = true; requestRender(); });
  }
  return t;
}

// Daftar produk + bar proporsional
function drawBars(ctx, items, x, y, w, rows, rowH, color) {
  ctx.textAlign = 'left';
  if (!items || !items.length) {
    ctx.fillStyle = '#6f8a84'; ctx.font = `600 22px ${FONT}`; ctx.fillText('Belum ada stok tercatat', x, y + 44);
    return;
  }
  const list = items.slice(0, rows), max = Math.max(...list.map(i => i.qty), 1);
  list.forEach((it, i) => {
    const ry = y + i * rowH;
    ctx.textAlign = 'left'; ctx.fillStyle = '#e8f1ef'; ctx.font = `700 20px ${FONT}`;
    ctx.fillText(fitText(ctx, it.name, w - 140), x, ry + 22);
    ctx.textAlign = 'right'; ctx.fillStyle = color; ctx.font = `800 20px ${MONO}`;
    ctx.fillText(`${num(it.qty)} ${it.unit || ''}`.trim(), x + w, ry + 22);
    ctx.fillStyle = 'rgba(255,255,255,.1)'; rrect(ctx, x, ry + 32, w, 12, 6); ctx.fill();
    ctx.fillStyle = color; rrect(ctx, x, ry + 32, Math.max(12, w * it.qty / max), 12, 6); ctx.fill();
  });
  ctx.textAlign = 'left';
}

// ---------- Kulkas: panel digital 864x336 (plane 1.08 x 0.42) ----------
export function coldPanelTexture() {
  const b = COLD_BOARD || {};
  return liveTex(864, 336, (ctx, W, H) => {
    const g = ctx.createLinearGradient(0, 0, W, H); g.addColorStop(0, '#0b1f26'); g.addColorStop(1, '#17343d');
    ctx.fillStyle = g; ctx.fillRect(0, 0, W, H);
    const r = ctx.createRadialGradient(150, 90, 10, 150, 90, 320);
    r.addColorStop(0, 'rgba(183,212,206,.30)'); r.addColorStop(1, 'rgba(183,212,206,0)');
    ctx.fillStyle = r; ctx.fillRect(0, 0, W, H);
    ctx.fillStyle = KK.mint; ctx.fillRect(0, 0, W, 6);

    ctx.textAlign = 'left';
    ctx.fillStyle = KK.mint; ctx.font = `700 22px ${FONT}`; ctx.fillText('COLD STORAGE', 32, 52);
    ctx.fillStyle = '#fff'; ctx.font = `800 118px ${FONT}`; ctx.fillText('-20°C', 28, 170);

    rrect(ctx, 32, 192, 150, 40, 20); ctx.fillStyle = 'rgba(34,197,94,.18)'; ctx.fill();
    ctx.strokeStyle = '#4ade80'; ctx.lineWidth = 2; ctx.stroke();
    ctx.fillStyle = '#4ade80'; ctx.beginPath(); ctx.arc(54, 212, 6, 0, Math.PI * 2); ctx.fill();
    ctx.font = `800 18px ${FONT}`; ctx.fillText('STABIL', 70, 219);

    ctx.fillStyle = '#a1b8b3'; ctx.font = `600 20px ${FONT}`; ctx.fillText(fitText(ctx, b.name || 'Gudang Utama', 270), 32, 268);
    ctx.fillStyle = '#fff'; ctx.font = `800 32px ${MONO}`; ctx.fillText(`${num(b.total)} unit`, 32, 312);

    ctx.fillStyle = 'rgba(183,212,206,.25)'; ctx.fillRect(330, 40, 2, 260);
    ctx.fillStyle = KK.mint; ctx.font = `700 20px ${FONT}`; ctx.fillText('STOK TERBANYAK', 360, 52);
    drawBars(ctx, b.items, 360, 72, 470, 4, 60, '#b7d4ce');
  });
}

// ---------- Embun pintu kaca ----------
export function frostTexture() {
  const [c, ctx] = cv(256, 512);
  const g = ctx.createLinearGradient(0, 0, 0, 512);
  g.addColorStop(0, 'rgba(255,255,255,.05)'); g.addColorStop(.6, 'rgba(235,248,250,.12)'); g.addColorStop(1, 'rgba(235,248,250,.42)');
  ctx.fillStyle = g; ctx.fillRect(0, 0, 256, 512);
  for (let i = 0; i < 260; i++) { // butiran es, posisi deterministik
    const x = ((Math.sin(i * 12.9898) * 43758.5453) % 1 + 1) % 1 * 256;
    const y = (1 - Math.pow(((Math.sin(i * 78.233) * 43758.5453) % 1 + 1) % 1, 2)) * 512;
    ctx.fillStyle = `rgba(255,255,255,${.12 + (i % 5) * .05})`;
    ctx.beginPath(); ctx.arc(x, y, .8 + (i % 3) * .7, 0, Math.PI * 2); ctx.fill();
  }
  return tex(c);
}

// ---------- Tablet Stok Booth: 660x400 (plane .56 x .34) ----------
// Kembalikan { texture, set(board) } supaya isinya bisa digilir antar lokasi.
export function createBoothScreen() {
  let board = (LOCATION_BOARDS && LOCATION_BOARDS[0]) || BOOTH_BOARD || {};
  const [c, ctx] = cv(660, 400);
  const t = tex(c);
  t.anisotropy = Math.min(8, renderer.capabilities.getMaxAnisotropy());

  const draw = () => {
    const W = 660, H = 400, b = board || {};
    const g = ctx.createLinearGradient(0, 0, 0, H); g.addColorStop(0, '#102830'); g.addColorStop(1, '#17343d');
    ctx.fillStyle = g; ctx.fillRect(0, 0, W, H);
    ctx.fillStyle = 'rgba(255,255,255,.06)'; ctx.fillRect(0, 0, W, 64);
    ctx.textAlign = 'left'; ctx.fillStyle = '#fff'; ctx.font = `800 28px ${FONT}`; ctx.fillText('STOK BOOTH', 28, 42);
    rrect(ctx, W - 118, 16, 94, 34, 17); ctx.fillStyle = 'rgba(183,212,206,.18)'; ctx.fill();
    ctx.fillStyle = '#4ade80'; ctx.beginPath(); ctx.arc(W - 98, 33, 5, 0, Math.PI * 2); ctx.fill();
    ctx.fillStyle = KK.mint; ctx.font = `800 16px ${FONT}`; ctx.fillText('LIVE', W - 84, 39);

    ctx.fillStyle = '#fff'; ctx.font = `800 92px ${FONT}`; ctx.fillText(num(b.total), 28, 170);
    ctx.fillStyle = KK.mint; ctx.font = `700 20px ${FONT}`; ctx.fillText('unit tersedia', 30, 204);
    ctx.fillStyle = '#a1b8b3'; ctx.font = `600 18px ${FONT}`;
    ctx.fillText(fitText(ctx, b.name || 'Booth Pameran', 240), 30, 234);
    ctx.fillText(`${num(b.productCount)} produk`, 30, 260);

    ctx.fillStyle = 'rgba(183,212,206,.25)'; ctx.fillRect(284, 90, 2, 210);
    drawBars(ctx, b.items, 306, 92, 326, 3, 70, '#b7d4ce');

    ctx.fillStyle = 'rgba(255,255,255,.06)'; ctx.fillRect(0, 332, W, 68);
    ctx.textAlign = 'center'; ctx.fillStyle = KK.mint; ctx.font = `600 18px ${MONO}`;
    ctx.fillText('[ KLIK UNTUK BUKA • TRANSFER & OPNAME ]', W / 2, 374);
  };

  const render = () => { draw(); t.needsUpdate = true; requestRender(); };
  render();
  if (document.fonts && document.fonts.ready) document.fonts.ready.then(render);

  return { texture: t, set: (next) => { board = next || {}; render(); } };
}

// ---------- Totem Laba/Rugi: 380x1050 (plane .68 x 1.88) ----------
export function financeTotemTexture() {
  const f = FINANCE_BOARD || { year: new Date().getFullYear(), income: 0, expense: 0, net: 0, months: [] };
  return liveTex(380, 1050, (ctx, W, H) => {
    const g = ctx.createLinearGradient(0, 0, 0, H); g.addColorStop(0, '#0f252c'); g.addColorStop(1, '#17343d');
    ctx.fillStyle = g; ctx.fillRect(0, 0, W, H);
    ctx.fillStyle = KK.mint; ctx.fillRect(0, 0, W, 8);
    ctx.textAlign = 'center';

    ctx.fillStyle = KK.mint; ctx.font = `700 20px ${FONT}`; ctx.fillText('LAPORAN LABA / RUGI', W / 2, 62);
    ctx.fillStyle = '#fff'; ctx.font = `800 58px ${FONT}`; ctx.fillText(String(f.year), W / 2, 128);

    // Kartu KPI
    rrect(ctx, 24, 160, W - 48, 200, 20); ctx.fillStyle = 'rgba(255,255,255,.06)'; ctx.fill();
    ctx.strokeStyle = 'rgba(183,212,206,.28)'; ctx.lineWidth = 2; ctx.stroke();
    ctx.fillStyle = '#a1b8b3'; ctx.font = `700 18px ${FONT}`; ctx.fillText('LABA BERSIH', W / 2, 196);
    const net = f.net || 0, up = net >= 0;
    ctx.fillStyle = up ? '#6ee7b7' : '#fca5a5';
    let size = 56; const label = rupiahShort(net);
    do { ctx.font = `800 ${size}px ${FONT}`; size -= 2; } while (ctx.measureText(label).width > W - 76 && size > 26);
    ctx.fillText(label, W / 2, 262);
    ctx.font = `700 20px ${FONT}`; ctx.fillText(up ? '▲ Untung' : '▼ Rugi', W / 2, 300);
    ctx.fillStyle = '#a1b8b3'; ctx.font = `600 15px ${FONT}`;
    ctx.fillText(fitText(ctx, `Masuk ${rupiahShort(f.income)}  •  Keluar ${rupiahShort(f.expense)}`, W - 64), W / 2, 338);

    // Grafik batang 12 bulan
    const months = (f.months && f.months.length === 12) ? f.months : Array.from({ length: 12 }, () => ({ income: 0, expense: 0 }));
    const cx = 34, cw = W - 68, base = 760, chH = 330, gw = cw / 12, bw = (gw - 6) / 2;
    const max = Math.max(1, ...months.map(m => Math.max(m.income, m.expense)));
    ctx.strokeStyle = 'rgba(255,255,255,.08)'; ctx.lineWidth = 1;
    for (let k = 0; k <= 3; k++) { const y = base - chH * k / 3; ctx.beginPath(); ctx.moveTo(cx, y); ctx.lineTo(cx + cw, y); ctx.stroke(); }
    const labels = ['J', 'F', 'M', 'A', 'M', 'J', 'J', 'A', 'S', 'O', 'N', 'D'];
    months.forEach((m, i) => {
      const x = cx + i * gw + 3;
      const hi = m.income > 0 ? Math.max(3, m.income / max * chH) : 0;
      const he = m.expense > 0 ? Math.max(3, m.expense / max * chH) : 0;
      ctx.fillStyle = '#b7d4ce'; ctx.fillRect(x, base - hi, bw, hi);
      ctx.fillStyle = '#f0a35e'; ctx.fillRect(x + bw, base - he, bw, he);
      ctx.fillStyle = '#8fa8a2'; ctx.font = `600 14px ${MONO}`; ctx.textAlign = 'center';
      ctx.fillText(labels[i], x + bw, base + 26);
    });
    if (!months.some(m => m.income > 0 || m.expense > 0)) {
      ctx.fillStyle = '#6f8a84'; ctx.font = `600 20px ${FONT}`; ctx.fillText('Belum ada transaksi', W / 2, base - chH / 2);
    }

    // Legenda
    ctx.textAlign = 'left'; ctx.font = `700 16px ${FONT}`;
    ctx.fillStyle = '#b7d4ce'; ctx.fillRect(52, 828, 16, 16); ctx.fillStyle = '#e8f1ef'; ctx.fillText('Pemasukan', 76, 842);
    ctx.fillStyle = '#f0a35e'; ctx.fillRect(204, 828, 16, 16); ctx.fillStyle = '#e8f1ef'; ctx.fillText('Pengeluaran', 228, 842);

    ctx.textAlign = 'center';
    ctx.fillStyle = '#fff'; ctx.font = `700 26px ${FONT}`; ctx.fillText('Per Booth / Event', W / 2, 930);
    rrect(ctx, 50, 960, W - 100, 56, 28); ctx.fillStyle = 'rgba(183,212,206,.14)'; ctx.fill();
    ctx.strokeStyle = 'rgba(183,212,206,.5)'; ctx.lineWidth = 2; ctx.stroke();
    ctx.fillStyle = KK.mint; ctx.font = `600 19px ${MONO}`; ctx.fillText('[ KLIK UNTUK BUKA ]', W / 2, 996);
  });
}
