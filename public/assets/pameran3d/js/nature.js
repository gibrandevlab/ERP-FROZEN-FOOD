// nature.js — lantai, dinding lengkung, taman rumput, POHON, dan tanaman pot.
import * as THREE from 'three';
import { scene, add, dummy } from './core.js';
import { terrazzo, leaf } from './textures.js';

// Pusat "taman" (sama dengan pusat dinding lengkung: x=0, z=2)
const GARDEN_Z = 2;

export function buildGround() {
  const floor = new THREE.Mesh(new THREE.PlaneGeometry(66, 66), new THREE.MeshStandardMaterial({ map: terrazzo(), roughness: .22, metalness: .06 }));
  floor.rotation.x = -Math.PI / 2; floor.receiveShadow = true; scene.add(floor);

  add(new THREE.Mesh(
    new THREE.CylinderGeometry(22, 22, 9, 48, 1, true, Math.PI * .25, Math.PI * 1.5),
    new THREE.MeshStandardMaterial({ color: 0xf1f3ef, roughness: .86, side: THREE.BackSide })
  ), 0, 4.5, 2);

  // Cincin rumput di sekeliling booth (tempat pohon berdiri)
  const grass = new THREE.Mesh(
    new THREE.RingGeometry(8.3, 21.8, 72),
    new THREE.MeshStandardMaterial({ color: 0xa9c3a2, roughness: 1 })
  );
  grass.rotation.x = -Math.PI / 2; grass.position.set(0, .012, GARDEN_Z); grass.receiveShadow = true;
  scene.add(grass);
}

// RNG deterministik: posisi pohon sama setiap reload
function mulberry32(seed) {
  return function () {
    seed |= 0; seed = seed + 0x6D2B79F5 | 0;
    let t = Math.imul(seed ^ seed >>> 15, 1 | seed);
    t = t + Math.imul(t ^ t >>> 7, 61 | t) ^ t;
    return ((t ^ t >>> 14) >>> 0) / 4294967296;
  };
}

export function buildTrees() {
  const rand = mulberry32(20260);
  const pick = arr => arr[Math.floor(rand() * arr.length)];

  // 1) Tentukan titik pohon: melingkar radius 9.5–18, koridor depan booth dikosongkan
  const spots = [];
  for (let tries = 0; tries < 500 && spots.length < 30; tries++) {
    const a = rand() * Math.PI * 2, r = 9.5 + rand() * 8.5;
    const x = Math.sin(a) * r, z = GARDEN_Z + Math.cos(a) * r;
    if (z > GARDEN_Z && Math.abs(x) < 8) continue;                        // jangan tutupi pandangan ke booth
    if (spots.some(s => Math.hypot(s.x - x, s.z - z) < 2.6)) continue;     // jangan terlalu rapat
    spots.push({ x, z, type: rand() < .62 ? 'round' : 'pine', s: 1.25 + rand() * .75, rot: rand() * Math.PI * 2 });
  }
  const rounds = spots.filter(s => s.type === 'round');
  const pines = spots.filter(s => s.type === 'pine');

  // 2) Geometri & material (InstancedMesh = 1 draw call per jenis bagian)
  const trunkGeo = new THREE.CylinderGeometry(.09, .14, 1, 7); trunkGeo.translate(0, .5, 0);
  const blobGeo = new THREE.IcosahedronGeometry(1, 1);
  const coneGeo = new THREE.ConeGeometry(1, 1, 8); coneGeo.translate(0, .5, 0);
  const trunkMat = new THREE.MeshStandardMaterial({ color: 0x7a5c43, roughness: .9 });
  const leafMat = new THREE.MeshStandardMaterial({ color: 0xffffff, roughness: .8, flatShading: true }); // warna dari instanceColor

  const trunks = new THREE.InstancedMesh(trunkGeo, trunkMat, Math.max(1, spots.length));
  const blobs = new THREE.InstancedMesh(blobGeo, leafMat, Math.max(1, rounds.length * 4));
  const cones = new THREE.InstancedMesh(coneGeo, leafMat, Math.max(1, pines.length * 3));

  const roundCols = ['#6f9f7a', '#7fae82', '#5f8f6a', '#8bb68c'];
  const pineCols = ['#3f6b55', '#386250', '#47795f'];
  const col = new THREE.Color();
  let ti = 0, bi = 0, ci = 0;

  spots.forEach(s => {
    const h = s.type === 'round' ? 1.3 : 1.1; // tinggi batang (sebelum diskala)
    dummy.position.set(s.x, 0, s.z); dummy.rotation.set(0, s.rot, 0); dummy.scale.set(s.s, h * s.s, s.s);
    dummy.updateMatrix(); trunks.setMatrixAt(ti++, dummy.matrix);

    if (s.type === 'round') {
      // [offsetX, offsetY, offsetZ, ukuran] — 4 gumpalan daun
      [[0, h + .75, 0, 1.15], [.55, h + .45, .2, .8], [-.5, h + .5, -.25, .85], [.1, h + 1.35, -.1, .75]].forEach(([ox, oy, oz, sc]) => {
        dummy.position.set(s.x + ox * s.s, oy * s.s, s.z + oz * s.s);
        dummy.rotation.set(rand() * 3, rand() * 3, rand() * 3);
        dummy.scale.setScalar(sc * s.s); dummy.updateMatrix();
        blobs.setMatrixAt(bi, dummy.matrix); blobs.setColorAt(bi, col.set(pick(roundCols))); bi++;
      });
    } else {
      // [tinggi dasar, tinggi kerucut, radius] — 3 tingkat pinus
      [[.6, 1.55, .95], [1.25, 1.25, .74], [1.8, 1.0, .52]].forEach(([by, ch, cr]) => {
        dummy.position.set(s.x, by * s.s, s.z); dummy.rotation.set(0, s.rot, 0);
        dummy.scale.set(cr * s.s, ch * s.s, cr * s.s); dummy.updateMatrix();
        cones.setMatrixAt(ci, dummy.matrix); cones.setColorAt(ci, col.set(pick(pineCols))); ci++;
      });
    }
  });

  trunks.count = ti; blobs.count = bi; cones.count = ci;
  [trunks, blobs, cones].forEach(m => {
    m.instanceMatrix.needsUpdate = true;
    if (m.instanceColor) m.instanceColor.needsUpdate = true;
    m.frustumCulled = false;
    scene.add(m);
  });
}

// Tanaman pot di kiri & kanan booth
export function buildPlants() {
  const leafInst = new THREE.InstancedMesh(new THREE.PlaneGeometry(.38, .5), new THREE.MeshStandardMaterial({ map: leaf(), alphaTest: .42, side: THREE.DoubleSide, roughness: .55 }), 24);
  const stemInst = new THREE.InstancedMesh(new THREE.CylinderGeometry(.008, .011, .42, 6), new THREE.MeshStandardMaterial({ color: 0x3f6212, roughness: .7 }), 24);
  let ii = 0;
  [-5.25, 5.25].forEach(px => {
    add(new THREE.Mesh(new THREE.CylinderGeometry(.3, .24, .52, 20), new THREE.MeshStandardMaterial({ color: 0xdcd6cb, roughness: .65 })), px, .26, -.5).castShadow = true;
    for (let i = 0; i < 12; i++) {
      const a = i / 12 * Math.PI * 2 + (i % 3) * .2, h = .62 + (i % 4) * .13, r = .14 + (i % 3) * .07;
      dummy.position.set(px + Math.cos(a) * r * .4, .48 + (h - .42) * .45, -.5 + Math.sin(a) * r * .4);
      dummy.rotation.set(Math.sin(a) * .3, 0, -Math.cos(a) * .3); dummy.scale.set(1, (h - .42) / .42, 1); dummy.updateMatrix(); stemInst.setMatrixAt(ii, dummy.matrix);
      dummy.position.set(px + Math.cos(a) * (r + .1), h, -.5 + Math.sin(a) * (r + .1));
      dummy.rotation.set(-.55 - (i % 3) * .16, -a + Math.PI / 2, 0); dummy.scale.set(1, 1, 1); dummy.updateMatrix(); leafInst.setMatrixAt(ii, dummy.matrix);
      ii++;
    }
  });
  scene.add(stemInst, leafInst);
}
