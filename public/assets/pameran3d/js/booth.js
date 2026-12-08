// booth.js — struktur booth Japandi: rangka, counter, tablet, frame produk, board stok, rak, totem, banner, flyer.
import * as THREE from 'three';
import { scene, add, box, dummy, interactive, requestRender, renderer } from './core.js';
import { KK, DEMO_MODULES, FEATURED, STOCK_MATRIX, PAM, COUNTER_Y as counterY, COUNTER_Z as counterZ, LOCATION_BOARDS, PRODUCT_GALLERY } from './config.js';
import { cv, tex, terrazzo, fascia, wrapLines } from './textures.js';
import { oakMat, brassMat, bronzeMat, brandMat, plasterMat, glowMat, marbleMat } from './materials.js';
import { coldPanelTexture, createBoothScreen, financeTotemTexture, frostTexture } from './boards.js';

// ===== State konten bergilir (tablet stok gudang + kotak kulkas) =====
const boothScreen = createBoothScreen();
const fridgeSlots = [];          // kotak di dalam kulkas (untuk foto produk)
const photoMats = new Map();     // cache material per URL foto produk

// Material foto produk (pakai gambar asli dari PRODUCT_GALLERY).
function productPhotoMat(product) {
  const key = product.image || product.name;
  if (photoMats.has(key)) return photoMats.get(key);

  const W = 256, H = 256;
  const [c, ctx] = cv(W, H);
  const t = tex(c);
  const draw = () => {
    ctx.fillStyle = '#eef4f1'; ctx.fillRect(0, 0, W, H);
    ctx.fillStyle = KK.dark; ctx.fillRect(0, 0, W, 46);
    ctx.textAlign = 'center'; ctx.fillStyle = KK.mint; ctx.font = '800 18px "Plus Jakarta Sans",sans-serif';
    ctx.fillText((product.category || 'PRODUK').toUpperCase().slice(0, 20), W / 2, 30);
    if (product.img) {
      const s = Math.min((W - 28) / product.img.width, 150 / product.img.height);
      const iw = product.img.width * s, ih = product.img.height * s;
      ctx.drawImage(product.img, (W - iw) / 2, 56 + (150 - ih) / 2, iw, ih);
    } else {
      ctx.fillStyle = '#a9beb5'; ctx.font = '700 15px monospace'; ctx.fillText('[ TANPA FOTO ]', W / 2, 132);
    }
    ctx.fillStyle = KK.dark; ctx.font = '800 17px "Plus Jakarta Sans",sans-serif';
    wrapLines(ctx, product.name || '', W - 26).slice(0, 2).forEach((ln, i) => ctx.fillText(ln, W / 2, 232 + i * 20));
  };
  draw();
  if (product.image) {
    const im = new Image(); im.crossOrigin = 'anonymous';
    im.onload = () => { product.img = im; draw(); t.needsUpdate = true; requestRender(); };
    im.src = product.image;
  }

  const mat = new THREE.MeshBasicMaterial({ map: t });
  photoMats.set(key, mat);
  return mat;
}

// Pasang foto produk ke tiap kotak kulkas, digeser sejauh `offset`.
function refreshFridge(offset) {
  if (!fridgeSlots.length || !PRODUCT_GALLERY.length) return;
  fridgeSlots.forEach((slot, i) => {
    const product = PRODUCT_GALLERY[(offset + i) % PRODUCT_GALLERY.length];
    slot.material[4] = productPhotoMat(product); // index 4 = muka depan (+Z)
  });
  requestRender();
}

/**
 * Mulai pergantian konten tiap `ms` milidetik:
 *  - tablet stok bergilir menampilkan lokasi gudang dari database;
 *  - kotak dalam kulkas bergilir menampilkan foto produk dari gudang.
 */
export function startBoardRotation(ms = 8000) {
  const boards = LOCATION_BOARDS.length ? LOCATION_BOARDS : null;
  let locIndex = 0, prodOffset = 0;

  refreshFridge(prodOffset);
  if (!boards && !PRODUCT_GALLERY.length) return;

  setInterval(() => {
    if (document.hidden) return;
    if (boards && boards.length > 1) {
      locIndex = (locIndex + 1) % boards.length;
      boothScreen.set(boards[locIndex]);
    }
    if (PRODUCT_GALLERY.length) {
      prodOffset = (prodOffset + fridgeSlots.length) % PRODUCT_GALLERY.length;
      refreshFridge(prodOffset);
    }
  }, ms);
}

function tabletTex(title, sub, bg) {
  const [c, ctx] = cv(512, 320);
  ctx.fillStyle = bg; ctx.fillRect(0, 0, 512, 320);
  ctx.strokeStyle = 'rgba(255,255,255,.22)'; ctx.lineWidth = 6; ctx.strokeRect(10, 10, 492, 300);
  ctx.textAlign = 'center'; ctx.fillStyle = '#fff'; ctx.font = '800 44px "Plus Jakarta Sans",sans-serif'; ctx.fillText(title, 256, 150);
  ctx.fillStyle = KK.mint; ctx.font = '600 22px "Plus Jakarta Sans",sans-serif'; ctx.fillText(sub, 256, 205);
  ctx.fillStyle = 'rgba(255,255,255,.7)'; ctx.font = '600 16px monospace'; ctx.fillText('[ KLIK UNTUK BUKA ]', 256, 260);
  return tex(c);
}

function counterTablet(x, z, rotY, modKey, map, scale = 1.2) {
  const g = new THREE.Group(); g.position.set(x, counterY, z); g.rotation.y = rotY; g.scale.setScalar(scale);
  add(box(.24, .025, .2, bronzeMat), 0, .012, 0, g);
  const neck = add(box(.06, .16, .04, bronzeMat), 0, .09, -.02, g); neck.rotation.x = .22;
  const bz = add(box(.62, .4, .03, new THREE.MeshStandardMaterial({ color: 0x18181b, roughness: .3 })), 0, .24, .02, g); bz.rotation.x = -.32; bz.castShadow = true;
  const sc = add(new THREE.Mesh(new THREE.PlaneGeometry(.56, .34), new THREE.MeshBasicMaterial({ map })), 0, .24, .038, g);
  sc.rotation.x = -.32; sc.userData = { modKey, title: DEMO_MODULES[modKey].title };
  interactive.push(sc); scene.add(g);
}

function productMat(p) {
  const W = 360, H = 440;
  const [c, ctx] = cv(W, H);
  const t = tex(c);
  const draw = () => {
    ctx.fillStyle = '#fbfcfa'; ctx.fillRect(0, 0, W, H);
    ctx.fillStyle = KK.dark; ctx.fillRect(0, 0, W, 54);
    ctx.fillStyle = KK.mint; ctx.textAlign = 'center';
    ctx.font = '800 20px "Plus Jakarta Sans",sans-serif';
    ctx.fillText((p.category || 'PRODUK').toUpperCase(), W / 2, 35);
    ctx.fillStyle = '#eef2ee'; ctx.fillRect(16, 68, W - 32, 252);
    if (p.img) {
      const s = Math.min((W - 44) / p.img.width, 236 / p.img.height);
      const iw = p.img.width * s, ih = p.img.height * s;
      ctx.drawImage(p.img, 16 + (W - 32 - iw) / 2, 68 + (252 - ih) / 2, iw, ih);
    } else {
      ctx.fillStyle = '#a9beb5'; ctx.font = '700 18px monospace';
      ctx.fillText('[ TANPA FOTO ]', W / 2, 200);
    }
    ctx.fillStyle = KK.dark; ctx.font = '800 21px "Plus Jakarta Sans",sans-serif';
    wrapLines(ctx, p.name, W - 40).slice(0, 2).forEach((ln, i) => ctx.fillText(ln, W / 2, 356 + i * 26));
    ctx.fillStyle = KK.green; ctx.fillRect(16, 404, W - 32, 28);
    ctx.fillStyle = '#fff'; ctx.font = '800 17px "Plus Jakarta Sans",sans-serif';
    ctx.fillText(`STOK ${p.stock ?? 0} ${p.unit || ''}`.trim(), W / 2, 424);
  };
  draw();
  if (p.image) {
    const im = new Image(); im.crossOrigin = 'anonymous';
    im.onload = () => { p.img = im; draw(); t.needsUpdate = true; requestRender(); };
    im.src = p.image;
  }
  return new THREE.MeshBasicMaterial({ map: t });
}

function graphicTex(url, cw, ch, label) {
  const [c, ctx] = cv(cw, ch);
  ctx.fillStyle = '#fbfcfa'; ctx.fillRect(0, 0, cw, ch);
  ctx.fillStyle = KK.dark; ctx.fillRect(0, 0, cw, Math.round(ch * .08));
  ctx.textAlign = 'center'; ctx.font = `800 ${Math.round(cw * .1)}px "Plus Jakarta Sans",sans-serif`; ctx.fillText('KULKAS ERP', cw / 2, ch * .44);
  ctx.fillStyle = '#334155'; ctx.font = `600 ${Math.round(cw * .055)}px "Plus Jakarta Sans",sans-serif`; ctx.fillText(label, cw / 2, ch * .54);
  const t = tex(c); t.anisotropy = Math.min(4, renderer.capabilities.getMaxAnisotropy());
  const im = new Image(); im.crossOrigin = 'anonymous';
  im.onload = () => { ctx.drawImage(im, 0, 0, cw, ch); t.needsUpdate = true; requestRender(); };
  im.src = url; return t;
}

export function buildBooth() {
  // ===== Rangka & dinding belakang =====
  const plinth = add(box(8.9, .09, 4.7, new THREE.MeshStandardMaterial({ map: terrazzo(), roughness: .26 })), 0, .045, 0); plinth.receiveShadow = true;
  add(box(8.96, .05, 4.76, brassMat), 0, .025, 0);
  const back = add(box(8.6, 3.25, .26, plasterMat), 0, 1.71, -2.08); back.castShadow = back.receiveShadow = true;
  add(box(8.4, .04, .04, glowMat), 0, 3.18, -1.93);

  [[-4.3, 2.05], [4.3, 2.05], [-4.3, -2.05], [4.3, -2.05]].forEach(([x, z]) => { add(box(.18, 3.36, .18, oakMat), x, 1.77, z).castShadow = true; });
  add(box(8.84, .14, .22, oakMat), 0, 3.42, 2.05).castShadow = true;
  add(box(8.84, .14, .22, oakMat), 0, 3.42, -2.05);
  [-4.3, 4.3].forEach(x => add(box(.2, .14, 4.28, oakMat), x, 3.42, 0));

  add(box(8.42, .42, .12, brandMat), 0, 3.16, 2.04).castShadow = true;
  add(new THREE.Mesh(new THREE.PlaneGeometry(8.38, .4), new THREE.MeshBasicMaterial({ map: fascia() })), 0, 3.16, 2.105);

  const ribs = new THREE.InstancedMesh(new THREE.BoxGeometry(.06, .1, 4.02), oakMat, 28);
  for (let i = 0; i < 28; i++) { dummy.position.set(-4.05 + i * .3, 3.32, 0); dummy.rotation.set(0, 0, 0); dummy.scale.set(1, 1, 1); dummy.updateMatrix(); ribs.setMatrixAt(i, dummy.matrix); }
  scene.add(ribs);

  [-2, -.35, 1.3].forEach(lx => {
    add(new THREE.Mesh(new THREE.CylinderGeometry(.05, .05, .03, 14), brassMat), lx, 3.26, .45);
    add(new THREE.Mesh(new THREE.CylinderGeometry(.012, .012, .56, 8), brassMat), lx, 2.98, .45);
    add(new THREE.Mesh(new THREE.SphereGeometry(.16, 20, 12, 0, Math.PI * 2, 0, Math.PI * .55), brassMat), lx, 2.63, .45);
    add(new THREE.Mesh(new THREE.SphereGeometry(.055, 12, 12), glowMat), lx, 2.64, .45);
  });

  // ===== Counter =====
  const cb = add(box(4.6, .9, .92, oakMat), 0, .54, counterZ); cb.castShadow = cb.receiveShadow = true;
  [-2.3, 2.3].forEach(x => add(new THREE.Mesh(new THREE.CylinderGeometry(.46, .46, .9, 22), oakMat), x, .54, counterZ).castShadow = true);
  const slats = new THREE.InstancedMesh(new THREE.BoxGeometry(.045, .88, .035), oakMat, 54);
  for (let i = 0; i < 54; i++) { dummy.position.set(-2.26 + i * .085, .54, counterZ + .465); dummy.rotation.set(0, 0, 0); dummy.scale.set(1, 1, 1); dummy.updateMatrix(); slats.setMatrixAt(i, dummy.matrix); }
  scene.add(slats);
  add(box(4.65, .055, .94, glowMat), 0, .115, counterZ);
  add(box(4.72, .06, 1.06, marbleMat), 0, counterY - .03, counterZ).castShadow = true;
  [-2.36, 2.36].forEach(x => add(new THREE.Mesh(new THREE.CylinderGeometry(.53, .53, .06, 22), marbleMat), x, counterY - .03, counterZ));

  // ===== Bangku =====
  [-1.78, -.88].forEach(sx => {
    const g = new THREE.Group(); g.position.set(sx, .09, 1.62);
    [[-.16, -.16], [.16, -.16], [-.16, .16], [.16, .16]].forEach(([x, z]) => add(new THREE.Mesh(new THREE.CylinderGeometry(.014, .012, .68, 8), bronzeMat), x, .34, z, g));
    const ring = add(new THREE.Mesh(new THREE.TorusGeometry(.18, .011, 8, 20), bronzeMat), 0, .24, 0, g); ring.rotation.x = Math.PI / 2;
    add(new THREE.Mesh(new THREE.CylinderGeometry(.2, .19, .07, 20), new THREE.MeshStandardMaterial({ color: 0xdfe6e3, roughness: .65 })), 0, .7, 0, g).castShadow = true;
    add(new THREE.Mesh(new THREE.CylinderGeometry(.22, .22, .15, 20, 1, true, Math.PI * .65, Math.PI * .7), new THREE.MeshStandardMaterial({ map: oakMat.map, roughness: .48, side: THREE.DoubleSide })), 0, .85, .02, g);
    scene.add(g);
  });

  // ===== Freezer showcase =====
  add(new THREE.Mesh(new THREE.BoxGeometry(1.88, .26, .54), new THREE.MeshStandardMaterial({ color: 0xdff3f5, transparent: true, opacity: .22, roughness: .06, metalness: .18, depthWrite: false })), -.08, counterY + .13, counterZ - .02);
  add(box(1.9, .015, .56, brassMat), -.08, counterY + .26, counterZ - .02);
  [-.64, -.08, .48].forEach((tx, idx) => {
    const colors = [0xf5f6f3, 0xb7d4ce, 0xf59e0b];
    for (let p = 0; p < 4; p++) {
      add(box(.15, .06, .1, new THREE.MeshStandardMaterial({ color: colors[idx], roughness: .4 })), tx + (p % 2 ? .09 : -.09), counterY + .04 + (p > 1 ? .065 : 0), counterZ - .02);
    }
  });

  // ===== Tablet, standee, printer =====
  counterTablet(-2, counterZ + .06, .14, 'preorder', tabletTex('Katalog', '22 Produk • 5 Kategori', KK.dark));
  counterTablet(1.54, counterZ + .04, -.12, 'pos', boothScreen.texture);

  const qg = new THREE.Group(); qg.position.set(-1.32, counterY, counterZ + .1); qg.rotation.y = .06;
  const qs = add(box(.24, .32, .025, new THREE.MeshStandardMaterial({ color: 0xffffff, roughness: .2 })), 0, .16, 0, qg); qs.rotation.x = -.18;
  const [qc, qx] = cv(256, 340);
  qx.fillStyle = '#fff'; qx.fillRect(0, 0, 256, 340); qx.textAlign = 'center';
  qx.fillStyle = KK.dark; qx.font = '800 44px sans-serif'; qx.fillText('KULKAS', 128, 66);
  qx.fillStyle = KK.mint; qx.fillRect(40, 90, 176, 150);
  qx.fillStyle = KK.dark; qx.font = '800 64px sans-serif'; qx.fillText('-20°C', 128, 186);
  qx.fillStyle = KK.green; qx.font = '700 22px sans-serif'; qx.fillText('FROZEN FOOD', 128, 294);
  const qf = add(new THREE.Mesh(new THREE.PlaneGeometry(.21, .29), new THREE.MeshBasicMaterial({ map: tex(qc) })), 0, .16, .015, qg);
  qf.rotation.x = -.18; qf.userData = { modKey: 'qris', title: DEMO_MODULES.qris.title };
  interactive.push(qf); scene.add(qg);

  add(box(.2, .18, .24, new THREE.MeshStandardMaterial({ color: 0x18181b, roughness: .35 })), 2.11, counterY + .09, counterZ + .05).castShadow = true;
  const paper = add(new THREE.Mesh(new THREE.PlaneGeometry(.093, .15), new THREE.MeshBasicMaterial({ color: 0xffffff, side: THREE.DoubleSide })), 2.11, counterY + .22, counterZ + .02); paper.rotation.x = -.25;

  // ===== Frame produk unggulan (data dari DB) =====
  FEATURED.forEach((p, i) => {
    const px = -2.54 + i * .67;
    add(box(.58, .69, .045, brassMat), px, 2.02, -1.94);
    const art = add(new THREE.Mesh(new THREE.PlaneGeometry(.54, .65), productMat(p)), px, 2.02, -1.912);
    art.userData = { modKey: 'preorder', title: p.name, customUrl: p.detail_url, focus: true, focusDistance: 2.3 };
    interactive.push(art);
  });

  // ===== Board "Stok per Lokasi" =====
  add(box(1.3, .77, .06, new THREE.MeshStandardMaterial({ color: 0x18181b, roughness: .25, metalness: .5 })), 1.52, 2.02, -1.93);
  const [kc, kx] = cv(768, 432);
  kx.fillStyle = '#0f172a'; kx.fillRect(0, 0, 768, 432);
  kx.fillStyle = '#1e293b'; kx.fillRect(0, 0, 768, 56);
  kx.fillStyle = '#fff'; kx.font = '800 26px "Plus Jakarta Sans",sans-serif'; kx.textAlign = 'center'; kx.fillText('Stok per Lokasi', 384, 38);
  const margin = 18, gap = 10;
  const colWidth = STOCK_MATRIX.length
    ? (768 - margin * 2 - gap * (STOCK_MATRIX.length - 1)) / STOCK_MATRIX.length
    : 0;
  const fitColumnText = (value, maxWidth) => {
    const original = String(value ?? '');
    let text = original;
    while (text.length && kx.measureText(text).width > maxWidth) text = text.slice(0, -1);
    if (text.length < original.length) {
      while (text.length && kx.measureText(`${text}…`).width > maxWidth) text = text.slice(0, -1);
      return `${text}…`;
    }
    return text;
  };

  if (!STOCK_MATRIX.length) {
    kx.fillStyle = '#94a3b8'; kx.font = '600 18px sans-serif'; kx.textAlign = 'center';
    kx.fillText('Belum ada lokasi gudang', 384, 240);
  }

  STOCK_MATRIX.forEach((col, i) => {
    const x = margin + i * (colWidth + gap);
    const color = col.active ? col.color : '#94a3b8';
    kx.fillStyle = '#18181b'; kx.fillRect(x, 72, colWidth, 340);
    kx.fillStyle = color; kx.fillRect(x, 72, colWidth, 34);
    kx.fillStyle = '#09090b'; kx.font = '800 15px sans-serif'; kx.textAlign = 'center';
    kx.fillText(fitColumnText(col.name, colWidth - 12), x + colWidth / 2, 94);
    if (!col.items || col.items.length === 0) {
      kx.fillStyle = '#64748b'; kx.font = '600 13px monospace'; kx.fillText('(kosong)', x + colWidth / 2, 142);
    } else {
      col.items.slice(0, 7).forEach((it, r) => {
        const y = 136 + r * 38;
        kx.font = '700 13px monospace'; kx.textAlign = 'left'; kx.fillStyle = '#e2e8f0';
        kx.fillText(fitColumnText(it.name, Math.max(20, colWidth - 82)), x + 10, y);
        kx.fillStyle = color; kx.textAlign = 'right'; kx.font = '800 13px monospace';
        kx.fillText(`${it.qty} ${it.unit}`.trim(), x + colWidth - 10, y);
      });
    }
  });
  const kds = add(new THREE.Mesh(new THREE.PlaneGeometry(1.22, .69), new THREE.MeshBasicMaterial({ map: tex(kc) })), 1.52, 2.02, -1.896);
  kds.userData = { modKey: 'kds', title: DEMO_MODULES.kds.title, focus: true, focusDistance: 2.8 };
  interactive.push(kds);

  // ===== Rak cold storage =====
  const bom = new THREE.Group(); bom.position.set(3.25, .09, -1.65);
  add(box(1.18, 2.55, .56, oakMat), 0, 1.275, 0, bom).castShadow = true;
  add(new THREE.Mesh(new THREE.PlaneGeometry(1.06, 1.85), plasterMat), 0, 1.38, .285, bom);
  // Panel digital: suhu + stok gudang (data DB)
  add(box(1.12, .46, .02, brassMat), 0, 2.32, .29, bom);
  const bh = add(new THREE.Mesh(new THREE.PlaneGeometry(1.08, .42), new THREE.MeshBasicMaterial({ map: coldPanelTexture() })), 0, 2.32, .302, bom);
  bh.userData = { modKey: 'inventory', title: 'Cold Storage — klik untuk lihat stok gudang' };
  interactive.push(bh);
  add(box(1.0, .02, .03, glowMat), 0, 2.04, .28, bom); // lampu LED dalam kulkas
  // Kotak produk dalam kulkas: muka depan menampilkan FOTO PRODUK (bergilir tiap beberapa detik).
  const packSideMat = new THREE.MeshStandardMaterial({ color: 0xe7efeb, roughness: .5 });
  [.62, 1.18, 1.74].forEach((sy) => {
    add(box(1.08, .04, .42, oakMat), 0, sy, .1, bom);
    for (let col = 0; col < 3; col++) {
      const front = new THREE.MeshBasicMaterial({ color: 0xdfe7e4 });
      const mats = [packSideMat, packSideMat, packSideMat, packSideMat, front, packSideMat];
      const pk = add(box(.26, .24, .3, mats), -.32 + col * .32, sy + .14, .14, bom);
      pk.userData = { modKey: 'inventory', title: DEMO_MODULES.inventory.title };
      interactive.push(pk);
      fridgeSlots.push(pk);
    }
  });
  // Pintu kaca beku + embun + handle
  add(box(1.1, 1.7, .02, new THREE.MeshStandardMaterial({ color: 0xdff3f5, transparent: true, opacity: .16, roughness: .05, metalness: .2, depthWrite: false })), 0, 1.23, .335, bom);
  add(new THREE.Mesh(new THREE.PlaneGeometry(1.06, 1.66), new THREE.MeshBasicMaterial({ map: frostTexture(), transparent: true, depthWrite: false })), 0, 1.23, .347, bom);
  [.865, -.865].forEach(dy => add(box(1.12, .03, .03, brassMat), 0, 1.23 + dy, .335, bom));
  [.555, -.555].forEach(dx => add(box(.03, 1.76, .03, brassMat), dx, 1.23, .335, bom));
  add(new THREE.Mesh(new THREE.CylinderGeometry(.014, .014, .5, 10), brassMat), .46, 1.23, .37, bom);
  scene.add(bom);

  // ===== Totem laba/rugi =====
  const pg = new THREE.Group(); pg.position.set(-3.65, .09, -.35); pg.rotation.y = .28;
  add(box(.86, .07, .34, brassMat), 0, .035, 0, pg);
  add(box(.76, 1.98, .1, brassMat), 0, 1.06, 0, pg).castShadow = true;
  const ps = add(new THREE.Mesh(new THREE.PlaneGeometry(.68, 1.88), new THREE.MeshBasicMaterial({ map: financeTotemTexture() })), 0, 1.06, .055, pg);
  ps.userData = { modKey: 'finance', title: 'Laba / Rugi — klik untuk laporan lengkap' };
  [-.355, .355].forEach(lx => add(box(.012, 1.86, .012, glowMat), lx, 1.06, .058, pg));
  interactive.push(ps); scene.add(pg);

  // ===== X-Banner & flyer =====
  const xb = new THREE.Group(); xb.position.set(3.65, .09, 1.35); xb.rotation.y = -.34;
  const xbf = add(new THREE.Mesh(new THREE.PlaneGeometry(.95, 1.43), new THREE.MeshBasicMaterial({ map: graphicTex(`${PAM}xbanner-cimer.webp`, 760, 1146, 'Standing X-Banner') })), 0, .98, .015, xb);
  xbf.rotation.x = -.07; xbf.userData = { action: 'preview', previewKey: 'xbanner', title: 'Standing X-Banner KULKAS — Klik untuk Zoom' };
  interactive.push(xbf);
  const xbb = add(new THREE.Mesh(new THREE.PlaneGeometry(.95, 1.43), new THREE.MeshStandardMaterial({ color: 0xf4f4f0, roughness: .75 })), 0, .98, .008, xb);
  xbb.rotation.set(-.07, Math.PI, 0);
  const alu = new THREE.MeshStandardMaterial({ color: 0x27272a, metalness: .75, roughness: .35 });
  [.54, -.54].forEach(rz => { const d = add(new THREE.Mesh(new THREE.CylinderGeometry(.01, .01, 1.66, 8), alu), 0, .98, -.02, xb); d.rotation.set(-.07, 0, rz); });
  const leg = add(new THREE.Mesh(new THREE.CylinderGeometry(.012, .012, 1.12, 8), alu), 0, .52, -.24, xb); leg.rotation.x = .38;
  scene.add(xb);

  const fl = new THREE.Group(); fl.position.set(2.54, counterY, counterZ + .02); fl.rotation.y = -.22;
  add(box(.45, .024, .16, brassMat), 0, .012, 0, fl);
  const fb = add(box(.45, .555, .018, brassMat), 0, .29, -.02, fl); fb.rotation.x = -.18; fb.castShadow = true;
  const ff = add(new THREE.Mesh(new THREE.PlaneGeometry(.394, .525), new THREE.MeshBasicMaterial({ map: graphicTex(`${PAM}flyer-cimer-web.webp`, 768, 1024, 'Flyer KULKAS') })), 0, .29, -.005, fl);
  ff.rotation.x = -.18; ff.userData = { action: 'preview', previewKey: 'flyer', title: 'Flyer Promosi KULKAS — Klik untuk Zoom' };
  interactive.push(ff); scene.add(fl);
}
