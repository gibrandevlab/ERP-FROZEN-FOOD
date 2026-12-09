// textures.js — semua tekstur yang digambar lewat <canvas> (tanpa file gambar).
import * as THREE from 'three';
import { renderer, requestRender } from './core.js';
import { KK, PAM, LOGO_URL } from './config.js';

export function cv(w, h) { const c = document.createElement('canvas'); c.width = w; c.height = h; return [c, c.getContext('2d')]; }
export function tex(c) { const t = new THREE.CanvasTexture(c); t.colorSpace = THREE.SRGBColorSpace; return t; }

export function wrapLines(ctx, text, maxW) {
  const words = String(text || '').split(' '); const lines = []; let line = '';
  for (const w of words) {
    const test = line ? line + ' ' + w : w;
    if (ctx.measureText(test).width > maxW && line) { lines.push(line); line = w; } else line = test;
  }
  if (line) lines.push(line);
  return lines;
}

export function terrazzo() {
  const [c, ctx] = cv(384, 384);
  ctx.fillStyle = '#ece8e0'; ctx.fillRect(0, 0, 384, 384);
  const chips = ['#dcd6ca', '#c4cfcb', '#f5f6f3', '#b8b2a3', '#e3dfd3'];
  for (let i = 0; i < 420; i++) {
    ctx.fillStyle = chips[i % 5];
    const x = ((Math.sin(i * 19.13) * 43758.54) % 1 + 1) % 1 * 384;
    const y = ((Math.sin(i * 71.77) * 43758.54) % 1 + 1) % 1 * 384;
    ctx.beginPath(); ctx.arc(x, y, 1.1 + (i % 3), 0, Math.PI * 2); ctx.fill();
  }
  const t = tex(c); t.wrapS = t.wrapT = THREE.RepeatWrapping; t.repeat.set(16, 16); return t;
}

export function marble() {
  const [c, ctx] = cv(512, 256);
  ctx.fillStyle = '#fafbf9'; ctx.fillRect(0, 0, 512, 256);
  ctx.strokeStyle = 'rgba(140,160,155,.22)'; ctx.lineWidth = 2.5;
  for (let v = 0; v < 9; v++) {
    ctx.beginPath(); let x = v * 60; ctx.moveTo(x, 0);
    for (let s = 1; s <= 5; s++) { x += Math.sin(v * 1.9 + s) * 20; ctx.lineTo(x, s / 5 * 256); }
    ctx.stroke();
  }
  return tex(c);
}

export function oak() {
  const [c, ctx] = cv(256, 256);
  ctx.fillStyle = '#cfa273'; ctx.fillRect(0, 0, 256, 256);
  for (let i = 0; i < 60; i++) { ctx.fillStyle = i % 2 ? 'rgba(235,208,174,.14)' : 'rgba(154,104,54,.14)'; ctx.fillRect(0, i * 4.3, 256, 2); }
  const t = tex(c); t.wrapS = t.wrapT = THREE.RepeatWrapping; return t;
}

export function leaf() {
  const [c, ctx] = cv(192, 192);
  const g = ctx.createLinearGradient(96, 12, 96, 180);
  g.addColorStop(0, '#4d7c0f'); g.addColorStop(.55, '#15803d'); g.addColorStop(1, '#14532d');
  ctx.fillStyle = g; ctx.beginPath(); ctx.moveTo(96, 12);
  ctx.bezierCurveTo(160, 42, 164, 134, 96, 178); ctx.bezierCurveTo(28, 134, 32, 42, 96, 12); ctx.fill();
  ctx.strokeStyle = 'rgba(217,249,157,.32)'; ctx.lineWidth = 2.5; ctx.beginPath(); ctx.moveTo(96, 20); ctx.lineTo(96, 178); ctx.stroke();
  return tex(c);
}

// Papan nama (fascia) di atas booth, logo dimuat async
export function fascia() {
  const W = 3772, H = 180;
  const [c, ctx] = cv(W, H);
  const imgs = {};
  function draw() {
    const g = ctx.createLinearGradient(0, 0, W, 0);
    g.addColorStop(0, KK.deep); g.addColorStop(.5, KK.mid); g.addColorStop(1, KK.deep);
    ctx.fillStyle = g; ctx.fillRect(0, 0, W, H);
    ctx.fillStyle = KK.mint; ctx.fillRect(0, 0, W, 5); ctx.fillRect(0, 175, W, 5);
    ctx.save(); ctx.beginPath(); ctx.arc(760, 90, 56, 0, Math.PI * 2); ctx.fillStyle = KK.mint; ctx.fill(); ctx.clip();
    if (imgs.brand) ctx.drawImage(imgs.brand, 704, 34, 112, 112);
    else { ctx.fillStyle = KK.dark; ctx.font = '800 56px "Plus Jakarta Sans",sans-serif'; ctx.textAlign = 'center'; ctx.fillText('K', 760, 110); }
    ctx.restore();
    ctx.strokeStyle = '#fff'; ctx.lineWidth = 4; ctx.beginPath(); ctx.arc(760, 90, 56, 0, Math.PI * 2); ctx.stroke();
    ctx.fillStyle = 'rgba(183,212,206,.6)'; ctx.fillRect(848, 38, 4, 104);
    ctx.fillStyle = '#fff'; ctx.font = '800 66px "Plus Jakarta Sans",sans-serif'; ctx.textAlign = 'left';
    ctx.fillText('KULKAS - ERP', 886, 94);
    ctx.fillStyle = KK.mint; ctx.font = '700 28px "Plus Jakarta Sans",sans-serif';
    ctx.fillText('PAMERAN KARYA DIGITAL KREATIF 2026 • KELOMPOK ALPHABET (19.7A.07)', 886, 138);
    ctx.fillStyle = '#faf7f0'; ctx.beginPath();
    if (ctx.roundRect) ctx.roundRect(2920, 20, 796, 140, 20); else ctx.rect(2920, 20, 796, 140);
    ctx.fill();
    const fit = (im, label, x, y, w, h) => {
      if (im) {
        const s = Math.min(w / im.width, h / im.height);
        ctx.drawImage(im, x + (w - im.width * s) / 2, y + (h - im.height * s) / 2, im.width * s, im.height * s);
        return;
      }

      ctx.fillStyle = KK.dark; ctx.textAlign = 'center'; ctx.textBaseline = 'middle';
      ctx.font = `700 ${Math.min(24, h * .2)}px "Plus Jakarta Sans",sans-serif`;
      ctx.fillText(label, x + w / 2, y + h / 2, w - 12);
    };
    fit(imgs.ubsi, 'UBSI', 2948, 32, 152, 116);
    fit(imgs.unggul, 'AKREDITASI UNGGUL', 3132, 32, 156, 116);
    fit(imgs.digital, 'KAMPUS DIGITAL KREATIF', 3318, 32, 370, 116);
  }
  draw();
  const t = tex(c); t.anisotropy = Math.min(8, renderer.capabilities.getMaxAnisotropy());
  const load = (k, src) => {
    const im = new Image();
    im.crossOrigin = 'anonymous';
    im.onload = () => { imgs[k] = im; draw(); t.needsUpdate = true; requestRender(); };
    im.onerror = () => console.error(`Gagal memuat aset booth: ${src}`);
    im.src = src;
  };
  load('brand', LOGO_URL);
  load('ubsi', `${PAM}logo-ubsi.png`);
  load('unggul', `${PAM}logo-akreditasi-unggul.png`);
  load('digital', `${PAM}logo-kampus-digital-kreatif.png`);
  return t;
}
