// audio.js — speaker kecil di counter + musik 3D (makin jauh makin pelan, hilang di jarak maxDistance).
import * as THREE from 'three';
import { scene, camera, add, box, interactive } from './core.js';
import { bronzeMat, brassMat, glowMat } from './materials.js';
import { MUSIC_URL, COUNTER_Y, COUNTER_Z } from './config.js';

// ===== Atur karakter suara di sini =====
export const AUDIO = {
  refDistance: 1.5,   // dalam jarak ini volume penuh (satuan = meter di scene)
  maxDistance: 16,    // di jarak ini volume = 0 (hilang)
  rolloff: 1,         // 1 = turun linear mulus dari refDistance ke maxDistance
  volume: 0.9,
};

export const audioHooks = { onChange: () => {} };

let listener = null, sound = null, footstep = null, bufferReady = false, started = false, enabled = true;

export function buildSpeaker() {
  // --- Model speaker (di ujung kiri counter) ---
  const g = new THREE.Group(); g.position.set(-2.64, COUNTER_Y, COUNTER_Z + .06); g.rotation.y = .22;
  const shell = new THREE.MeshStandardMaterial({ color: 0x1c1c1f, roughness: .45 });
  const body = add(box(.16, .26, .14, shell), 0, .13, 0, g); body.castShadow = true;
  const woofer = add(new THREE.Mesh(new THREE.CylinderGeometry(.052, .052, .012, 24), new THREE.MeshStandardMaterial({ color: 0x0c0c0e, roughness: .6 })), 0, .09, .072, g);
  woofer.rotation.x = Math.PI / 2;
  add(new THREE.Mesh(new THREE.TorusGeometry(.058, .005, 8, 28), brassMat), 0, .09, .074, g);
  const tweeter = add(new THREE.Mesh(new THREE.CylinderGeometry(.02, .02, .01, 16), bronzeMat), 0, .2, .072, g);
  tweeter.rotation.x = Math.PI / 2;
  add(new THREE.Mesh(new THREE.SphereGeometry(.007, 10, 10), glowMat), 0, .245, .072, g);
  body.userData = { action: 'toggleMusic', title: 'Speaker — klik untuk nyalakan / matikan musik' };
  interactive.push(body);
  scene.add(g);

  // --- Audio posisional ---
  listener = new THREE.AudioListener();
  camera.add(listener); // telinga = kamera, ikut gerak & arah pandang

  sound = new THREE.PositionalAudio(listener);
  sound.setDistanceModel('linear'); // linear → benar-benar 0 di maxDistance
  sound.setRefDistance(AUDIO.refDistance);
  sound.setMaxDistance(AUDIO.maxDistance);
  sound.setRolloffFactor(AUDIO.rolloff);
  sound.setVolume(AUDIO.volume);
  sound.setLoop(true);
  sound.position.set(0, .13, .05);
  g.add(sound);

  footstep = new THREE.Audio(listener);
  footstep.setBuffer(makeFootstepBuffer(listener.context));
  footstep.setVolume(.12);
  footstep.setLoop(false);

  const ready = buf => { sound.setBuffer(buf); bufferReady = true; if (started && enabled && !sound.isPlaying) sound.play(); };
  if (MUSIC_URL) {
    new THREE.AudioLoader().load(
      MUSIC_URL, ready, undefined,
      () => { console.info('[audio] file musik tidak ditemukan, pakai loop bawaan.'); ready(makeFallbackBuffer(listener.context)); }
    );
  } else {
    ready(makeFallbackBuffer(listener.context));
  }
}

export function playFootstep() {
  if (!started || !enabled || !footstep || footstep.isPlaying) return;
  footstep.play();
}

// Dipanggil dari klik pertama user (browser mewajibkan gesture sebelum audio boleh bunyi)
export function startAudio() {
  if (!listener) return;
  if (listener.context.state === 'suspended') listener.context.resume();
  started = true;
  if (bufferReady && enabled && sound && !sound.isPlaying) sound.play();
}

export function toggleMusic() {
  if (!listener) return enabled;
  enabled = !enabled;
  listener.setMasterVolume(enabled ? 1 : 0);
  if (enabled) startAudio();
  audioHooks.onChange(enabled);
  return enabled;
}

function makeFootstepBuffer(ctx) {
  const length = Math.floor(ctx.sampleRate * .11);
  const buffer = ctx.createBuffer(1, length, ctx.sampleRate);
  const data = buffer.getChannelData(0);
  let low = 0;
  for (let i = 0; i < length; i++) {
    const noise = Math.random() * 2 - 1;
    low += (noise - low) * .16;
    const envelope = Math.exp(-i / (ctx.sampleRate * .025));
    data[i] = (low * .65 + Math.sin(i / ctx.sampleRate * Math.PI * 2 * 82) * .35) * envelope * .18;
  }
  return buffer;
}

// Loop lo-fi 8 bar (≈23 dtk) yang dibuat lewat kode — cadangan kalau MP3 belum ada.
function makeFallbackBuffer(ctx) {
  const sr = ctx.sampleRate, beat = 60 / 84, bars = 8, len = Math.floor(sr * bars * 4 * beat);
  const buf = ctx.createBuffer(2, len, sr);
  const chords = [[57, 60, 64, 67], [53, 57, 60, 64], [48, 52, 55, 59], [55, 59, 62, 64]]; // Am7 Fmaj7 Cmaj7 G6
  const hz = m => 440 * Math.pow(2, (m - 69) / 12);
  const order = [0, 1, 2, 3, 2, 1, 3, 2];
  let peak = 0;
  for (let ch = 0; ch < 2; ch++) {
    const d = buf.getChannelData(ch), lag = ch * Math.floor(sr * .004);
    for (let bar = 0; bar < bars; bar++) {
      const chord = chords[bar % 4], barStart = Math.floor(bar * 4 * beat * sr), barLen = Math.floor(4 * beat * sr);
      chord.forEach(m => { // pad panjang, envelope sin² → sambungan loop mulus
        const w = 2 * Math.PI * hz(m - 12) / sr;
        for (let i = 0; i < barLen; i++) { const idx = barStart + i + lag; if (idx >= len) break; d[idx] += Math.sin(w * i) * Math.pow(Math.sin(Math.PI * i / barLen), 2) * .045; }
      });
      for (let s = 0; s < 8; s++) { // arpeggio pluck
        const w = 2 * Math.PI * hz(chord[order[s]] + 12) / sr, st = barStart + Math.floor(s * beat / 2 * sr), nl = Math.floor(beat * .8 * sr);
        for (let i = 0; i < nl; i++) { const idx = st + i + lag; if (idx >= len) break; d[idx] += Math.sin(w * i) * Math.exp(-i / sr * 6) * Math.min(1, i / (sr * .004)) * .09; }
      }
    }
    const f = Math.floor(sr * .03); // fade 30 ms di ujung loop
    for (let i = 0; i < f; i++) { d[i] *= i / f; d[len - 1 - i] *= i / f; }
    for (let i = 0; i < len; i++) peak = Math.max(peak, Math.abs(d[i]));
  }
  const k = peak > 0 ? .6 / peak : 1;
  for (let ch = 0; ch < 2; ch++) { const d = buf.getChannelData(ch); for (let i = 0; i < len; i++) d[i] *= k; }
  return buf;
}
