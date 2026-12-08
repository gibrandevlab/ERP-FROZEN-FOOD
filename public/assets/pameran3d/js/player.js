// player.js — karakter humanoid low-poly dan animasi langkah ringan.
import * as THREE from 'three';
import { scene } from './core.js';
import { getPlayerPosition, getPose, state } from './controls.js';
import { playFootstep } from './audio.js';

let player = null;
let leftLeg = null, rightLeg = null, leftKnee = null, rightKnee = null;
let leftArm = null, rightArm = null, torso = null, head = null, neck = null;
let lastX = 0, lastZ = 0, lastYaw = 0, gait = 0, distanceToStep = 0;

function part(parent, geometry, material, x, y, z) {
  const mesh = new THREE.Mesh(geometry, material);
  mesh.position.set(x, y, z);
  mesh.castShadow = false;
  mesh.receiveShadow = false;
  parent.add(mesh);
  return mesh;
}

function limb(parent, x, y, material, radius, length) {
  const pivot = new THREE.Group();
  pivot.position.set(x, y, 0);
  parent.add(pivot);
  part(pivot, new THREE.CapsuleGeometry(radius, length, 3, 6), material, 0, -length * .5, 0);
  return pivot;
}

export function buildPlayer() {
  const skin = new THREE.MeshStandardMaterial({ color: 0xb98261, roughness: .88 });
  const shirt = new THREE.MeshStandardMaterial({ color: 0x315b50, roughness: .9 });
  const pants = new THREE.MeshStandardMaterial({ color: 0x26373a, roughness: .92 });
  const shoes = new THREE.MeshStandardMaterial({ color: 0x202426, roughness: .8 });

  player = new THREE.Group();
  player.name = 'first-person-player';

  part(player, new THREE.BoxGeometry(.32, .2, .18), pants, 0, .91, 0);
  torso = part(player, new THREE.CapsuleGeometry(.2, .39, 4, 8), shirt, 0, 1.22, 0);
  torso.scale.set(1.05, 1, .72);
  neck = part(player, new THREE.CylinderGeometry(.055, .065, .12, 8), skin, 0, 1.51, 0);
  head = part(player, new THREE.SphereGeometry(.13, 10, 8), skin, 0, 1.7, 0);

  const buildLeg = x => {
    const upper = limb(player, x, .84, pants, .083, .34);
    const knee = new THREE.Group();
    knee.position.y = -.36;
    upper.add(knee);
    part(knee, new THREE.CapsuleGeometry(.068, .4, 3, 6), pants, 0, -.2, 0);
    part(knee, new THREE.BoxGeometry(.12, .08, .22), shoes, 0, -.44, -.035);
    return { upper, knee };
  };
  const left = buildLeg(-.105), right = buildLeg(.105);
  leftLeg = left.upper; leftKnee = left.knee;
  rightLeg = right.upper; rightKnee = right.knee;

  leftArm = limb(player, -.235, 1.37, shirt, .065, .32);
  rightArm = limb(player, .235, 1.37, shirt, .065, .32);
  part(leftArm, new THREE.SphereGeometry(.067, 6, 5), skin, 0, -.37, 0);
  part(rightArm, new THREE.SphereGeometry(.067, 6, 5), skin, 0, -.37, 0);

  scene.add(player);
  const position = getPlayerPosition();
  lastX = position.x; lastZ = position.z;
}

export function updatePlayer(dt) {
  if (!player) return false;

  const pose = getPose();
  const position = getPlayerPosition();
  const dx = position.x - lastX, dz = position.z - lastZ;
  const distance = Math.hypot(dx, dz);
  const yawChanged = Math.abs(Math.atan2(Math.sin(pose.yaw - lastYaw), Math.cos(pose.yaw - lastYaw))) > .0001;
  player.position.set(position.x, 0, position.z);
  player.rotation.y = pose.yaw;
  const headVisible = state.cameraMode === 'third-person';
  head.visible = neck.visible = headVisible;

  const walking = state.walking && distance > .0001;
  if (walking) {
    gait += distance * Math.PI / .9;
    distanceToStep += distance;
    while (distanceToStep >= .9) {
      distanceToStep -= .9;
      playFootstep();
    }

    leftLeg.rotation.x = Math.sin(gait) * .38;
    rightLeg.rotation.x = -Math.sin(gait) * .38;
    leftKnee.rotation.x = Math.max(0, Math.sin(gait)) * .42;
    rightKnee.rotation.x = Math.max(0, -Math.sin(gait)) * .42;
    leftArm.rotation.x = -Math.sin(gait) * .16;
    rightArm.rotation.x = Math.sin(gait) * .16;
    torso.position.y = 1.22 + (1 - Math.cos(gait * 2)) * .006;
  } else {
    const ease = 1 - Math.exp(-dt * 12);
    leftLeg.rotation.x += (0 - leftLeg.rotation.x) * ease;
    rightLeg.rotation.x += (0 - rightLeg.rotation.x) * ease;
    leftKnee.rotation.x += (0 - leftKnee.rotation.x) * ease;
    rightKnee.rotation.x += (0 - rightKnee.rotation.x) * ease;
    leftArm.rotation.x += (0 - leftArm.rotation.x) * ease;
    rightArm.rotation.x += (0 - rightArm.rotation.x) * ease;
    torso.position.y += (1.22 - torso.position.y) * ease;
    distanceToStep = 0;
  }

  lastX = position.x; lastZ = position.z; lastYaw = pose.yaw;
  return walking || distance > .0001 || yawChanged;
}
