// cinematic.js — "Putar Cerita": kamera first-person jalan pelan ke booth, lalu penjaga (patung)
// bercerita lewat bubble chat. Tiap bubble yang menunjuk elemen → kamera menoleh ke sana,
// lalu kembali menatap patung sebelum bubble berikutnya.
//
// Edit SCRIPT di bawah untuk mengubah dialog, urutan, atau target pandang.
import * as THREE from 'three';
import { requestRender } from './core.js';
import { state, setPose, getPose, lookAnglesFor, haltAutomation, unlock, lock } from './controls.js';
import { guide } from './people.js';

const $ = id => document.getElementById(id);

// ---------- Pengaturan ----------
const START = new THREE.Vector3(2.8, 1.62, 11.2);   // titik awal berjalan (tinggi mata)
const STAND = new THREE.Vector3(0.35, 1.62, 2.9);   // tempat berhenti, di depan counter
const WALK_DUR = 11;                                 // detik (≈0,8 m/s: pelan & natural)
const STEP_LEN = 0.65;                               // panjang langkah (meter) → ritme goyang kepala
const TYPE_CPS = 30;                                 // karakter/detik efek mengetik
const OPENING_FOCUS = new THREE.Vector3(0, 1.7, 0);  // pandangan awal: booth secara umum

// Titik pandang elemen (koordinat dunia)
const P = {
  katalog: [-2, 1.32, .78],      // tablet katalog
  produk:  [-1.2, 2.02, -1.9],   // 5 frame produk unggulan
  stok:    [1.52, 2.02, -1.9],   // board stok per lokasi
  booth:   [1.54, 1.32, .76],    // tablet stok booth
  cold:    [3.25, 1.75, -1.4],   // kulkas cold storage
  banner:  [3.65, 1.1, 1.35],    // x-banner
  speaker: [-2.64, 1.15, .78],   // speaker
  totem:   [-3.65, 1.1, -.35],   // totem laba/rugi
};

// say = isi bubble | look = titik yang ditunjuk (kosong = tetap menatap patung) | tag = label chip
const SCRIPT = [
  { say: 'Selamat datang di booth KULKAS! 👋' },
  { say: 'Aku penjaga booth ini. Yuk, kuajak keliling sebentar.' },
  { say: 'Pertama, tablet katalog ini. Ada 22 produk frozen food dalam 5 kategori.', look: P.katalog, tag: 'Katalog Produk' },
  { say: 'Di dinding belakang ada produk unggulan, lengkap dengan foto dan stok terbarunya.', look: P.produk, tag: 'Produk Unggulan' },
  { say: 'Papan ini menampilkan stok di tiap lokasi: gudang, freezer toko, dan booth.', look: P.stok, tag: 'Stok per Lokasi' },
  { say: 'Nah, tablet ini untuk stok booth. Dari sini transfer dan opname bisa dicek.', look: P.booth, tag: 'Stok Booth' },
  { say: 'Itu kulkas cold storage bersuhu -20°C. Isi gudang terpantau langsung.', look: P.cold, tag: 'Cold Storage' },
  { say: 'Ada X-banner dan flyer juga. Boleh diklik untuk dilihat lebih besar.', look: P.banner, tag: 'X-Banner & Flyer' },
  { say: 'Dari speaker kecil ini musik mengalun pelan. Makin dekat, makin jelas.', look: P.speaker, tag: 'Speaker' },
  { say: 'Terakhir, totem laba/rugi. Laporan keuangan per booth dan event ada di sini.', look: P.totem, tag: 'Laba / Rugi' },
  { say: 'Silakan jelajahi sendiri ya. Klik objek mana pun untuk melihat detailnya. Terima kasih sudah mampir!', final: true },
];

// ---------- State ----------
let active = false, phase = 'idle';   // walk | talk | back | end
let time = 0, walkT = 0, stepT = 0, backT = 0, backDur = 0.9, idx = 0, shown = -1, talkAmp = 0;
let chars = [];
let yaw = 0, pitch = 0;
const base = new THREE.Vector3(), head = new THREE.Vector3(), look = new THREE.Vector3();

const smooth = (a, b, x) => { const t = Math.min(1, Math.max(0, (x - a) / (b - a))); return t * t * (3 - 2 * t); };

function headPos(out) {
  if (guide.head) return guide.head.getWorldPosition(out);
  return out.set(-.2, 1.5, -.75);
}

function turnToward(target, dt, rate) {
  const a = lookAnglesFor(base, target);
  let dy = a.yaw - yaw; dy = Math.atan2(Math.sin(dy), Math.cos(dy));
  const k = 1 - Math.exp(-dt * rate);
  yaw += dy * k; pitch += (a.pitch - pitch) * k;
}

// ---------- Bubble ----------
function showBubble(step) {
  chars = Array.from(step.say); shown = -1;
  $('cineText').textContent = '';
  $('cineTag').textContent = step.tag ? '📍 ' + step.tag : '';
  $('cineTag').style.display = step.tag ? 'inline-flex' : 'none';
  $('cineEnd').style.display = 'none';
  $('cineBubble').classList.remove('hidden');
}
const hideBubble = () => $('cineBubble').classList.add('hidden');

function startStep(i) {
  idx = i; stepT = 0; phase = 'talk';
  showBubble(SCRIPT[i]);
}

// ---------- Patung bicara ----------
function animateGuide(dt, talking) {
  if (!guide.group) return;
  const g = guide.group;
  const target = Math.atan2(STAND.x - g.position.x, STAND.z - g.position.z); // hadap ke penonton
  let d = target - g.rotation.y; d = Math.atan2(Math.sin(d), Math.cos(d));
  g.rotation.y += d * (1 - Math.exp(-dt * 2.5));
  talkAmp += ((talking ? 1 : 0) - talkAmp) * (1 - Math.exp(-dt * 8));
  guide.head.position.y = guide.headY + Math.sin(time * 9) * .006 * talkAmp;
  guide.head.rotation.x = Math.sin(time * 6.5) * .05 * talkAmp;
  guide.arm.rotation.z = guide.baseArm + Math.sin(time * 4.5) * .12 * talkAmp;
}
function resetGuide() {
  if (!guide.group) return;
  guide.head.position.y = guide.headY; guide.head.rotation.x = 0; guide.arm.rotation.z = guide.baseArm;
}

// ---------- Kontrol ----------
export function playCinematic() {
  if (active) return;
  unlock(); haltAutomation();
  state.cinematic = true; active = true; phase = 'walk';
  time = 0; walkT = 0; talkAmp = 0; idx = 0;
  base.copy(START);
  const a = lookAnglesFor(base, OPENING_FOCUS); yaw = a.yaw; pitch = a.pitch;
  setPose(base.x, base.y, base.z, yaw, pitch, 0);
  hideBubble();
  document.body.classList.add('cinema');
  const f = $('cineFade'); f.classList.add('on');            // fade-in dari hitam
  requestAnimationFrame(() => requestAnimationFrame(() => f.classList.remove('on')));
  requestRender();
}

export function stopCinematic() {
  if (!active) return;
  active = false; phase = 'idle'; state.cinematic = false;
  document.body.classList.remove('cinema');
  hideBubble(); resetGuide();
  setPose(base.x, base.y, base.z, yaw, pitch, 0);
  requestRender();
}

export function finishCinematic() { stopCinematic(); lock(); } // tombol "Jelajahi sekarang" = klik user → boleh lock

export function initCinematic() {
  window.playCinematic = playCinematic;
  window.stopCinematic = stopCinematic;
  window.finishCinematic = finishCinematic;
  addEventListener('keydown', e => { if (active && e.code === 'Escape') stopCinematic(); });
}

// ---------- Dipanggil tiap frame; true bila sedang aktif (mengambil alih kamera) ----------
export function updateCinematic(dt) {
  if (!active) return false;
  time += dt;
  headPos(head);
  let talking = false, amp = 0, ph = 0;

  if (phase === 'walk') {
    walkT = Math.min(1, walkT + dt / WALK_DUR);
    const s = .5 - .5 * Math.cos(Math.PI * walkT);            // mulai & berhenti pelan
    base.set(
      START.x + (STAND.x - START.x) * s - Math.sin(Math.PI * s) * .9,   // lintasan sedikit melengkung
      STAND.y,
      START.z + (STAND.z - START.z) * s
    );
    look.copy(OPENING_FOCUS).lerp(head, smooth(.15, .85, walkT));
    turnToward(look, dt, 2.5);
    amp = Math.min(1, Math.sin(Math.PI * walkT) * 2.2);       // goyangan mengecil saat mulai/berhenti
    ph = s * START.distanceTo(STAND) / STEP_LEN * Math.PI;    // 1 siklus |sin| = 1 langkah
    if (walkT >= 1) startStep(0);
  } else if (phase === 'talk') {
    const step = SCRIPT[idx];
    stepT += dt;
    const n = Math.min(chars.length, Math.floor(stepT * TYPE_CPS));
    if (n !== shown) { shown = n; $('cineText').textContent = chars.slice(0, n).join(''); }
    const typeDur = chars.length / TYPE_CPS;
    talking = stepT < typeDur;
    look.set(...(step.look || [head.x, head.y, head.z]));
    turnToward(look, dt, 3.2);
    if (step.final) {
      if (stepT >= typeDur + .4 && $('cineEnd').style.display === 'none') $('cineEnd').style.display = 'inline-flex';
    } else if (stepT >= typeDur + 1.8 + (step.look ? .4 : 0)) {
      hideBubble();
      backDur = step.look ? .9 : .3;   // setelah menunjuk elemen: tatap patung dulu sebelum bicara lagi
      backT = 0; phase = 'back';
    }
  } else if (phase === 'back') {
    backT += dt;
    turnToward(head, dt, 3.2);
    if (backT >= backDur) startStep(idx + 1);
  }

  // Goyangan langkah / napas halus
  const bobY = amp > 0 ? (Math.abs(Math.sin(ph)) * .04 - .02) * amp : Math.sin(time * 1.6) * .004;
  const roll = amp > 0 ? Math.sin(ph) * .004 * amp : 0;
  const pBob = amp > 0 ? Math.cos(ph * 2) * .004 * amp : 0;
  setPose(base.x, base.y + bobY, base.z, yaw, pitch + pBob, roll);

  animateGuide(dt, talking);
  return true;
}
