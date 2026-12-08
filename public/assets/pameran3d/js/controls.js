// controls.js — kontrol first-person:
//  • gerakkan mouse = nengok (Pointer Lock), tanpa drag
//  • WASD / panah = berjalan mendatar mengikuti arah hadap; kamera tetap setinggi mata
//  • Ctrl+Shift = toggle mode kamera <-> mode kursor
//  • preset kamera, fokus ke objek, dan tur 360°
//  • layar sentuh: geser 1 jari untuk nengok (fallback HP)
import * as THREE from 'three';
import { camera, canvas, renderer, requestRender } from './core.js';

export const hooks = { onLockChange: () => {}, onTourChange: () => {}, onCameraModeChange: () => {} };
export const state = { locked: false, tour: false, touchDragged: false, focusedObj: null, activePreset: 'overview', cinematic: false, walking: false, cameraMode: 'first-person' };

const isTouch = matchMedia('(pointer:coarse)').matches;
const SENS = 0.0022;                 // sensitivitas mouse
const SPEED = 2.8;                   // meter/detik
const LIMIT = Math.PI / 2 - 0.01;    // batas pitch (hampir tegak lurus)
const BOUND = 32, EYE_HEIGHT = 1.62;
const THIRD_DISTANCE = 3.3, THIRD_MIN_PITCH = -.8, THIRD_MAX_PITCH = .2;

let yaw = 0, pitch = 0, anim = null;
let savedFirstPitch = 0;
const playerPosition = new THREE.Vector3(2.9, EYE_HEIGHT, 10.6);
const keys = {};
const fwd = new THREE.Vector3(), right = new THREE.Vector3(), mv = new THREE.Vector3(), tmpPos = new THREE.Vector3();
const tourCenter = new THREE.Vector3(0, 1.5, -.4);
let tourAngle = 0, tourRadius = 8, tourY = 1.8;
const clamp = THREE.MathUtils.clamp;

export const presets = {
  overview: { pos: [2.9, EYE_HEIGHT, 10.6], target: [0, 1.6, -.4] },
  customer: { pos: [-1.8, EYE_HEIGHT, 3.1], target: [-1.75, 1.25, .75] },
  pos:      { pos: [1.65, EYE_HEIGHT, 3.1], target: [1.65, 1.25, .75] },
  kds:      { pos: [1.52, EYE_HEIGHT, 1.2], target: [1.52, 2.02, -1.9] },
  bom:      { pos: [2.9, EYE_HEIGHT, 1.5], target: [3.25, 1.45, -1.65] },
  totem:    { pos: [-2.4, EYE_HEIGHT, 2.2], target: [-3.65, 1.15, -.35] },
  xbanner:  { pos: [2.6, EYE_HEIGHT, 3.55], target: [3.65, 1.02, 1.35] },
  flyer:    { pos: [2.16, EYE_HEIGHT, 1.85], target: [2.52, 1.26, .74] },
};

// ---------- util kamera ----------
function applyRotation() { camera.rotation.set(pitch, yaw, 0, 'YXZ'); }
function updateCameraProjection() {
  const aspect = innerWidth / Math.max(1, innerHeight);
  camera.fov = state.cameraMode === 'third-person' ? (aspect < .85 ? 54 : 50) : (aspect < .85 ? 42 : 36);
  camera.updateProjectionMatrix();
}
function syncPlayerPosition(pos = camera.position) {
  playerPosition.set(pos.x, EYE_HEIGHT, pos.z);
}
function applyThirdPersonCamera() {
  const targetY = playerPosition.y - .42;
  camera.position.set(
    playerPosition.x + Math.sin(yaw) * THIRD_DISTANCE,
    targetY - Math.tan(pitch) * THIRD_DISTANCE,
    playerPosition.z + Math.cos(yaw) * THIRD_DISTANCE
  );
  camera.lookAt(playerPosition.x, targetY, playerPosition.z);
}
function applyViewRotation() {
  if (state.cameraMode === 'third-person') applyThirdPersonCamera();
  else applyRotation();
}
function lookAngles(pos, target) {
  const dx = target.x - pos.x, dy = target.y - pos.y, dz = target.z - pos.z;
  return { yaw: Math.atan2(-dx, -dz), pitch: Math.atan2(dy, Math.hypot(dx, dz)) };
}
function setLookAt(pos, target) {
  camera.position.copy(pos);
  const a = lookAngles(pos, target);
  yaw = a.yaw; pitch = clamp(a.pitch, -LIMIT, LIMIT);
  applyRotation();
  if (state.cameraMode === 'first-person') syncPlayerPosition(pos);
}
function fitted(k) {
  const b = presets[k] || presets.overview, aspect = innerWidth / Math.max(1, innerHeight);
  const target = new THREE.Vector3(...b.target), pos = new THREE.Vector3(...b.pos);
  if (aspect < 1) { // layar portrait: mundurkan kamera
    pos.sub(target).multiplyScalar(Math.min(1.68, 1.04 / Math.max(.48, aspect))).add(target);
    pos.y = EYE_HEIGHT;
  }
  return { pos, target };
}

export function applyCamera(snap) {
  const a = innerWidth / Math.max(1, innerHeight);
  camera.aspect = a; updateCameraProjection();
  renderer.setSize(innerWidth, innerHeight);
  if (snap) {
    if (state.cameraMode === 'third-person') applyThirdPersonCamera();
    else { const f = fitted(state.activePreset || 'overview'); setLookAt(f.pos, f.target); }
  }
  requestRender();
}

export function setCameraMode(mode) {
  if (state.cinematic || (mode !== 'first-person' && mode !== 'third-person') || state.cameraMode === mode) return;

  if (state.cameraMode === 'first-person') {
    syncPlayerPosition();
    savedFirstPitch = pitch;
  }

  anim = null;
  stopTour();
  clearKeys();
  state.cameraMode = mode;

  if (mode === 'third-person') {
    pitch = -.22;
    applyThirdPersonCamera();
  } else {
    pitch = savedFirstPitch;
    camera.position.copy(playerPosition);
    applyRotation();
  }

  updateCameraProjection();
  hooks.onCameraModeChange(mode);
  requestRender();
}

export function getPlayerPosition() { return playerPosition; }

// ---------- animasi terbang & tur ----------
function startFly(pos, target) {
  stopTour();
  const a = lookAngles(pos, target);
  let dy = a.yaw - yaw; dy = Math.atan2(Math.sin(dy), Math.cos(dy)); // jalur putar terpendek
  anim = { t: 0, sp: camera.position.clone(), ep: pos.clone(), sy: yaw, dy, sp2: pitch, ep2: clamp(a.pitch, -LIMIT, LIMIT) };
  requestRender();
}

export function flyToPreset(k) {
  if (!presets[k]) return null;
  if (state.cameraMode === 'third-person') setCameraMode('first-person');
  state.activePreset = k; state.focusedObj = null;
  const f = fitted(k); startFly(f.pos, f.target);
  return { media: k === 'xbanner' || k === 'flyer' };
}

export function flyToObject(obj, distance = 2.4) {
  if (state.cameraMode === 'third-person') setCameraMode('first-person');
  state.focusedObj = obj; state.activePreset = null;
  const target = obj.position.clone();
  startFly(new THREE.Vector3(target.x, EYE_HEIGHT, target.z + distance), target);
}

function stopTour() { if (state.tour) { state.tour = false; hooks.onTourChange(false); } }
export function toggleTour() {
  if (state.tour) { stopTour(); return false; }
  if (state.cameraMode === 'third-person') setCameraMode('first-person');
  anim = null; state.tour = true;
  const p = camera.position;
  tourRadius = clamp(Math.hypot(p.x - tourCenter.x, p.z - tourCenter.z), 5, 16);
  tourAngle = Math.atan2(p.x - tourCenter.x, p.z - tourCenter.z);
  tourY = EYE_HEIGHT;
  hooks.onTourChange(true);
  return true;
}

// ---------- pointer lock / mode ----------
export function lock() {
  if (isTouch || document.pointerLockElement === canvas) return;
  try { const p = canvas.requestPointerLock(); if (p && p.catch) p.catch(() => {}); } catch (e) { /* diabaikan */ }
}
export function clearKeys() { for (const k in keys) keys[k] = false; }
export function unlock() { clearKeys(); if (document.pointerLockElement) document.exitPointerLock(); }
export function toggleMode() {
  if (state.cinematic || document.querySelector('.modal.open, #startOverlay:not(.hidden)')) return;
  if (state.locked) unlock(); else lock();
}

export function initControls() {
  document.addEventListener('pointerlockchange', () => {
    state.locked = document.pointerLockElement === canvas;
    if (!state.locked) clearKeys();
    hooks.onLockChange(state.locked); requestRender();
  });

  // Nengok: cukup gerakkan mouse saat pointer terkunci
  document.addEventListener('mousemove', e => {
    if (!state.locked || anim || state.cinematic) return;
    stopTour();
    yaw -= e.movementX * SENS;
    pitch = state.cameraMode === 'third-person'
      ? clamp(pitch - e.movementY * SENS, THIRD_MIN_PITCH, THIRD_MAX_PITCH)
      : clamp(pitch - e.movementY * SENS, -LIMIT, LIMIT);
    applyViewRotation(); requestRender();
  });

  // Keyboard
  addEventListener('keydown', e => {
    keys[e.code] = true;
    if (!e.repeat && ((e.key === 'Shift' && e.ctrlKey) || (e.key === 'Control' && e.shiftKey))) { e.preventDefault(); toggleMode(); }
  });
  addEventListener('keyup', e => { keys[e.code] = false; });
  addEventListener('blur', clearKeys);

  // Fallback sentuh: geser 1 jari = nengok
  let tid = null, tx = 0, ty = 0, dragSum = 0;
  canvas.addEventListener('pointerdown', e => {
    if (e.pointerType !== 'touch') return;
    tid = e.pointerId; tx = e.clientX; ty = e.clientY; dragSum = 0; state.touchDragged = false;
    try { canvas.setPointerCapture(tid); } catch (err) { /* diabaikan */ }
  });
  canvas.addEventListener('pointermove', e => {
    if (e.pointerId !== tid || anim || state.cinematic) return;
    const dx = e.clientX - tx, dy = e.clientY - ty; tx = e.clientX; ty = e.clientY;
    dragSum += Math.abs(dx) + Math.abs(dy);
    if (dragSum > 10) { state.touchDragged = true; stopTour(); }
    yaw -= dx * SENS * 1.5;
    pitch = state.cameraMode === 'third-person'
      ? clamp(pitch - dy * SENS * 1.5, THIRD_MIN_PITCH, THIRD_MAX_PITCH)
      : clamp(pitch - dy * SENS * 1.5, -LIMIT, LIMIT);
    applyViewRotation(); requestRender();
  });
  const endTouch = e => { if (e.pointerId === tid) tid = null; };
  canvas.addEventListener('pointerup', endTouch);
  canvas.addEventListener('pointercancel', endTouch);
}

// ---------- dipanggil tiap frame; return true kalau kamera bergerak ----------
export function updateControls(dt) {
  let moved = false;
  state.walking = false;

  if (anim) {
    anim.t = Math.min(1, anim.t + dt / .6);
    const e = 1 - Math.pow(1 - anim.t, 3);
    camera.position.lerpVectors(anim.sp, anim.ep, e);
    yaw = anim.sy + anim.dy * e; pitch = anim.sp2 + (anim.ep2 - anim.sp2) * e;
    applyRotation();
    if (anim.t >= 1) {
      anim = null;
      syncPlayerPosition();
    } else {
      syncPlayerPosition();
    }
    moved = true;
  } else if (state.tour) {
    tourAngle += dt * .45;
    tmpPos.set(tourCenter.x + Math.sin(tourAngle) * tourRadius, tourY, tourCenter.z + Math.cos(tourAngle) * tourRadius);
    setLookAt(tmpPos, tourCenter);
    moved = true;
  }

  const f = keys.KeyW || keys.ArrowUp, b = keys.KeyS || keys.ArrowDown;
  const l = keys.KeyA || keys.ArrowLeft, r = keys.KeyD || keys.ArrowRight;
  if (f || b || l || r) {
    anim = null; stopTour(); state.focusedObj = null;
    fwd.set(-Math.sin(yaw), 0, -Math.cos(yaw));
    right.set(Math.cos(yaw), 0, -Math.sin(yaw));
    mv.set(0, 0, 0).addScaledVector(fwd, (f ? 1 : 0) - (b ? 1 : 0)).addScaledVector(right, (r ? 1 : 0) - (l ? 1 : 0));
    if (mv.lengthSq() > 0) {
      mv.normalize().multiplyScalar(SPEED * dt);
      const p = state.cameraMode === 'third-person' ? playerPosition : camera.position;
      const startX = p.x, startZ = p.z;
      const blocked = (x, z) => x > -4.8 && x < 4.8 && z > -2.65 && z < 2.65;
      const nextX = clamp(p.x + mv.x, -BOUND, BOUND);
      const nextZ = clamp(p.z + mv.z, -BOUND, BOUND);

      if (!blocked(nextX, nextZ)) {
        p.x = nextX; p.z = nextZ;
      } else {
        if (!blocked(nextX, p.z)) p.x = nextX;
        if (!blocked(p.x, nextZ)) p.z = nextZ;
      }

      const walked = p.x !== startX || p.z !== startZ;
      moved = moved || walked;
      p.y = EYE_HEIGHT;
      state.walking = walked;
    }
  }
  if (state.cameraMode === 'third-person') applyThirdPersonCamera();
  else syncPlayerPosition();
  return moved;
}

// ---------- API untuk cinematic.js ----------
export function getPose() { return { yaw, pitch }; }
export function setPose(x, y, z, newYaw, newPitch, roll = 0) {
  camera.position.set(x, y, z);
  yaw = newYaw; pitch = clamp(newPitch, -LIMIT, LIMIT);
  camera.rotation.set(pitch, yaw, roll, 'YXZ');
  if (state.cameraMode === 'first-person') syncPlayerPosition(camera.position);
}
export function lookAnglesFor(pos, target) { return lookAngles(pos, target); }
export function haltAutomation() { anim = null; stopTour(); state.focusedObj = null; clearKeys(); }
