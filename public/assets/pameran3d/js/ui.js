// ui.js — modal, tombol HUD, hover/klik objek 3D, crosshair, overlay mulai.
// Fungsi yang dipanggil lewat onclick="..." di HTML didaftarkan ke window di initUI().
import * as THREE from 'three';
import { canvas, camera, interactive, requestRender } from './core.js';
import { DEMO_MODULES, YOUTUBE_DEMO_URL, PAM } from './config.js';
import { state, hooks, flyToPreset, flyToObject, toggleTour, setCameraMode, lock, unlock, toggleMode } from './controls.js';
import { startAudio, toggleMusic, audioHooks } from './audio.js';

const $ = id => document.getElementById(id);
const modalOpen = () => !!document.querySelector('.modal.open');

const MEDIA = {
  xbanner: { title: 'Standing X-Banner — KULKAS (Rasio 28,5:43)', src: `${PAM}xbanner-cimer.webp` },
  flyer:   { title: 'Flyer Promosi — KULKAS (Rasio 3:4)',         src: `${PAM}flyer-cimer-web.webp` },
};

// ---------- raycast ----------
const ray = new THREE.Raycaster(), ndc = new THREE.Vector2();
let hovered = null, focusedMedia = null, lastPick = 0;
const tip = $('hoverTooltip');

function pickNdc(nx, ny) {
  ndc.set(nx, ny); ray.setFromCamera(ndc, camera);
  const h = ray.intersectObjects(interactive, false);
  return h.length ? h[0].object : null;
}
const pickScreen = (x, y) => pickNdc(x / innerWidth * 2 - 1, -(y / innerHeight) * 2 + 1);

function setHover(n) {
  if (hovered === n) return;
  if (hovered) hovered.scale.set(1, 1, 1);
  hovered = n;
  if (n) n.scale.set(1.025, 1.025, 1);
  $('crosshair').classList.toggle('on', !!n);
  requestRender();
}
function showTip(x, y) {
  if (hovered) {
    canvas.classList.add('pointer'); tip.style.display = 'block';
    tip.style.left = x + 'px'; tip.style.top = y + 'px'; tip.textContent = hovered.userData.title;
  } else { canvas.classList.remove('pointer'); tip.style.display = 'none'; }
}

// Mode kamera: objek yang ditunjuk titik tengah layar. Dipanggil dari loop (throttle ~90ms).
export function updateCrosshairHover(now) {
  if (!state.locked || modalOpen() || now - lastPick < 90) return;
  lastPick = now;
  setHover(pickNdc(0, 0));
  showTip(innerWidth / 2, innerHeight / 2 + 20);
}

function activate(o) {
  const u = o.userData;
  if (u.action === 'preview') openMediaPreview(u.previewKey);
  else if (u.action === 'toggleMusic') toggleMusic();
  else if (u.focus && state.focusedObj !== o) {      // klik 1: dekati objek
    flyToObject(o, u.focusDistance || 2.4);
    focusedMedia = null; $('focusQuickZoom').classList.remove('show');
    document.querySelectorAll('.cam').forEach(b => b.classList.remove('active'));
  } else if (u.modKey) openModuleModal(u.modKey, u.title, u.customUrl); // klik 2 (atau objek biasa): buka modul
}

// ---------- modal ----------
function openMediaPreview(k) {
  const it = MEDIA[k] || MEDIA.xbanner; closeAuxModals(); unlock();
  $('mediaPreviewTitle').textContent = it.title; $('previewImg').src = it.src; $('mediaRawLink').href = it.src;
  $('previewStage').classList.remove('zoomed');
  $('btnSwitchXBanner').classList.toggle('active', k === 'xbanner'); $('btnSwitchFlyer').classList.toggle('active', k === 'flyer');
  $('mediaPreviewModal').classList.add('open');
}
function openModuleModal(k, title, url) {
  unlock();
  const cfg = DEMO_MODULES[k] || DEMO_MODULES.preorder, target = url || cfg.url;
  $('modalTitle').textContent = title || cfg.title;
  $('modalFrame').src = target; $('modalNewTab').href = target;
  document.querySelectorAll('.pill[data-g]').forEach(el => {
    el.style.display = cfg.group && el.dataset.g === cfg.group ? 'inline-flex' : 'none';
    el.classList.toggle('active', el.dataset.mod === k);
  });
  $('liveModal').classList.add('open');
}
function closeAuxModals() {
  document.querySelectorAll('.modal').forEach(m => m.classList.remove('open'));
  $('videoDemoContainer').innerHTML = ''; requestRender();
}
function closeLiveModal() { $('liveModal').classList.remove('open'); $('modalFrame').src = 'about:blank'; requestRender(); }

export function initUI() {
  // ---- dipanggil dari atribut onclick di Blade ----
  window.flyTo = (k, btn) => {
    document.querySelectorAll('.cam').forEach(b => b.classList.remove('active'));
    if (btn) btn.classList.add('active');
    const r = flyToPreset(k); if (!r) return;
    focusedMedia = r.media ? k : null;
    if (r.media) $('focusQuickZoomLabel').textContent = k === 'xbanner' ? 'Zoom X-Banner Penuh' : 'Zoom Flyer Penuh';
    $('focusQuickZoom').classList.toggle('show', r.media);
  };
  window.triggerFocusedMediaZoom = () => { if (focusedMedia) openMediaPreview(focusedMedia); };
  window.toggleAutoOrbit = () => toggleTour();
  window.setCameraMode = mode => setCameraMode(mode);
  window.toggleGuide = e => {
    if (e) e.stopPropagation();
    const open = $('guidePopover').classList.toggle('open');
    $('guideBtn').setAttribute('aria-expanded', open);
  };
  window.toggleMode = () => toggleMode();
  window.toggleMusicBtn = () => toggleMusic();
  window.openMediaPreview = openMediaPreview;
  window.toggleMediaZoom = () => {
    const z = $('previewStage').classList.toggle('zoomed');
    $('btnToggleZoom').innerHTML = z ? '<i class="bi bi-zoom-out"></i> Reset 1x' : '<i class="bi bi-search"></i> Zoom 1.65x';
  };
  window.openInfoBoothModal = () => { closeAuxModals(); unlock(); $('infoBoothModal').classList.add('open'); };
  window.openVideoDemoModal = () => {
    closeAuxModals(); unlock();
    const m = String(YOUTUBE_DEMO_URL).match(/(?:youtube\.com\/(?:watch\?v=|embed\/|shorts\/)|youtu\.be\/)([A-Za-z0-9_-]{6,})/);
    $('videoDemoContainer').innerHTML = m
      ? `<iframe src="https://www.youtube.com/embed/${m[1]}?rel=0" title="Video Demo KULKAS ERP" allow="autoplay; encrypted-media; picture-in-picture" allowfullscreen></iframe>`
      : '<div style="padding:24px;text-align:center;color:#a1a1aa;font-size:.85rem">Isi konstanta YOUTUBE_DEMO_URL di js/config.js.</div>';
    $('videoDemoModal').classList.add('open');
  };
  window.switchModalModule = k => openModuleModal(k, (DEMO_MODULES[k] || DEMO_MODULES.preorder).title);
  window.closeAuxModals = closeAuxModals;
  window.closeLiveModal = closeLiveModal;
  window.enterExperience = (withLock = true) => {   // tombol di overlay awal (klik = gesture untuk audio & pointer lock)
    $('startOverlay').classList.add('hidden');
    startAudio();
    if (withLock) lock();
  };

  // ---- hook dari controls & audio ----
  hooks.onLockChange = locked => {
    $('crosshair').classList.toggle('show', locked);
    $('modeBadge').innerHTML = locked
      ? '<i class="bi bi-camera-video"></i> Mode Kamera &middot; <b>Ctrl+Shift</b> = kursor'
      : '<i class="bi bi-cursor"></i> Mode Kursor &middot; <b>Ctrl+Shift</b> = kamera';
    $('modeBadge').classList.toggle('cursor', !locked);
    if (!locked) { setHover(null); showTip(0, 0); }
  };
  hooks.onTourChange = on => $('tourBtn').classList.toggle('active', on);
  hooks.onCameraModeChange = mode => {
    const first = mode === 'first-person';
    $('firstPersonBtn').classList.toggle('active', first);
    $('thirdPersonBtn').classList.toggle('active', !first);
    $('firstPersonBtn').setAttribute('aria-pressed', first);
    $('thirdPersonBtn').setAttribute('aria-pressed', !first);
  };
  audioHooks.onChange = on => { $('soundIcon').className = on ? 'bi bi-volume-up' : 'bi bi-volume-mute'; };
  hooks.onLockChange(false);
  hooks.onCameraModeChange(state.cameraMode);

  // ---- hover (mode kursor) & klik ----
  addEventListener('pointermove', e => {
    if (e.pointerType === 'touch' || state.locked || modalOpen()) return;
    setHover(pickScreen(e.clientX, e.clientY));
    showTip(e.clientX, e.clientY);
  });
  canvas.addEventListener('click', e => {
    if (modalOpen() || state.touchDragged || state.cinematic) return;
    const o = state.locked ? (hovered || pickNdc(0, 0)) : pickScreen(e.clientX, e.clientY);
    if (o) activate(o);
  });

  // ---- misc ----
  document.addEventListener('click', e => {
    const p = $('guidePopover'), b = $('guideBtn');
    if (p.classList.contains('open') && !p.contains(e.target) && !b.contains(e.target)) { p.classList.remove('open'); b.setAttribute('aria-expanded', 'false'); }
  });
  document.querySelectorAll('.modal').forEach(m => m.addEventListener('click', e => { if (e.target === m) (m.id === 'liveModal' ? closeLiveModal : closeAuxModals)(); }));
  addEventListener('keydown', e => {
    if (e.code === 'Escape') { if ($('liveModal').classList.contains('open')) closeLiveModal(); if (modalOpen()) closeAuxModals(); }
  });
}
