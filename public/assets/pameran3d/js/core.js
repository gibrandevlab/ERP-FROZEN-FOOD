// core.js — renderer, scene, camera, lampu, + helper kecil yang dipakai semua modul.
import * as THREE from 'three';
import { RoomEnvironment } from 'three/addons/environments/RoomEnvironment.js';

export const canvas = document.getElementById('canvas3d');
export const renderer = new THREE.WebGLRenderer({ canvas, antialias: true, powerPreference: 'high-performance' });
renderer.setPixelRatio(Math.min(devicePixelRatio || 1, 1.5));
renderer.setSize(innerWidth, innerHeight);
renderer.shadowMap.enabled = true;
renderer.shadowMap.type = THREE.PCFSoftShadowMap;
renderer.toneMapping = THREE.ACESFilmicToneMapping;
renderer.toneMappingExposure = 1.05;
canvas.addEventListener('webglcontextlost', e => e.preventDefault());

export const scene = new THREE.Scene();
scene.background = new THREE.Color(0xf5f6f3);
scene.fog = new THREE.Fog(0xf5f6f3, 22, 50);
const pmrem = new THREE.PMREMGenerator(renderer);
scene.environment = pmrem.fromScene(new RoomEnvironment(), 0.04).texture;

export const camera = new THREE.PerspectiveCamera(36, innerWidth / innerHeight, 0.1, 100);
camera.rotation.order = 'YXZ'; // yaw dulu, baru pitch (wajib untuk kamera first-person)
camera.position.set(2.9, 1.62, 10.6);

// Render hanya kalau perlu (hemat baterai)
let needsRender = true;
export const requestRender = () => { needsRender = true; };
export const consumeRender = () => { const n = needsRender; needsRender = false; return n; };

// Lampu
scene.add(new THREE.HemisphereLight(0xfffdf8, 0xd9d2c5, 0.85));
const key = new THREE.DirectionalLight(0xfff6e8, 1.35);
key.position.set(-5.5, 9.5, 7.5); key.castShadow = true;
key.shadow.mapSize.set(1024, 1024);
Object.assign(key.shadow.camera, { near: 1, far: 26, left: -7.5, right: 7.5, top: 6.5, bottom: -4.5 });
key.shadow.bias = -0.0005;
scene.add(key);
const glow = new THREE.PointLight(0xe8f6f4, 1.2, 9); glow.position.set(0, 2.5, 0.45); scene.add(glow);

// Daftar objek yang bisa diklik / di-hover
export const interactive = [];

// Helper
export const dummy = new THREE.Object3D();
export const add = (m, x, y, z, parent = scene) => { m.position.set(x, y, z); parent.add(m); return m; };
export const box = (w, h, d, mat) => new THREE.Mesh(new THREE.BoxGeometry(w, h, d), mat);
