// people.js — patung manekin low-poly penjaga booth (statis, tanpa animasi).
import * as THREE from 'three';
import { scene, add, box } from './core.js';
import { brassMat } from './materials.js';
import { KK } from './config.js';

const stoneMat = new THREE.MeshStandardMaterial({ color: 0xe9e6df, roughness: .55, metalness: .02 });

// Edit daftar ini untuk menambah / memindah patung.
//  pose: 'guard' (tangan turun) | 'welcome' (satu tangan terangkat menyambut)
//  rotY: positif = menghadap ke kanan (+x). plinth: false = berdiri langsung di lantai booth.
export const guide = {}; // diisi patung penyambut (dipakai cinematic.js)

const STATUES = [
  { x: -5.0, z: 2.8, rotY: .35,  pose: 'guard',   sash: KK.green },
  { x:  5.0, z: 2.8, rotY: -.35, pose: 'guard',   sash: KK.green },
  { x: -.2,  z: -.75, y: .09, rotY: 0, scale: .9, pose: 'welcome', sash: KK.mint, plinth: false },
];

function buildStatue({ x, z, y = 0, rotY = 0, scale = 1, pose = 'guard', sash = KK.green, plinth = true }) {
  const g = new THREE.Group(); g.position.set(x, y, z); g.rotation.y = rotY;

  if (plinth) {
    const base = add(box(.62, .12, .46, stoneMat), 0, .06, 0, g); base.castShadow = base.receiveShadow = true;
    add(box(.66, .025, .5, brassMat), 0, .0125, 0, g);
  }

  const body = new THREE.Group(); body.position.y = plinth ? .12 : 0; body.scale.setScalar(scale); g.add(body);
  const part = (geo, mat, px, py, pz, parent = body) => {
    const m = new THREE.Mesh(geo, mat); m.position.set(px, py, pz); m.castShadow = true; parent.add(m); return m;
  };
  const sashMat = new THREE.MeshStandardMaterial({ color: new THREE.Color(sash), roughness: .5 });

  // Kaki, badan, selempang, leher, kepala (total tinggi ≈ 1.7)
  [-.1, .1].forEach(sx => part(new THREE.CapsuleGeometry(.07, .66, 6, 12), stoneMat, sx, .4, 0));
  const torso = part(new THREE.CapsuleGeometry(.17, .34, 8, 16), stoneMat, 0, 1.1, 0); torso.scale.set(1.15, 1, .7);
  const belt = part(new THREE.TorusGeometry(.172, .028, 8, 28), sashMat, 0, 1.0, 0);
  belt.rotation.x = Math.PI / 2; belt.scale.set(1.18, .73, 1.6);
  part(new THREE.CylinderGeometry(.045, .05, .1, 12), stoneMat, 0, 1.47, 0);
  const head = part(new THREE.SphereGeometry(.115, 20, 16), stoneMat, 0, 1.58, 0);

  // Lengan: pivot di bahu, rotasi Z menggerakkan lengan
  const arm = (side, angle) => {
    const pivot = new THREE.Group(); pivot.position.set(side * .235, 1.38, 0); pivot.rotation.z = angle; body.add(pivot);
    part(new THREE.CapsuleGeometry(.048, .5, 6, 10), stoneMat, 0, -.3, 0, pivot);
    return pivot;
  };
  const rightArm = arm(1, pose === 'welcome' ? 1.9 : .1);
  arm(-1, -.1);

  if (pose === 'welcome') Object.assign(guide, { group: g, head, arm: rightArm, headY: 1.58, baseArm: 1.9 });

  scene.add(g);
}

export function buildPeople() { STATUES.forEach(buildStatue); }
