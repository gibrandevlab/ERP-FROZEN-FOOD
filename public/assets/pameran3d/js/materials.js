// materials.js — material bersama (dipakai booth, patung, speaker).
import * as THREE from 'three';
import { oak, marble } from './textures.js';

export const oakMat = new THREE.MeshStandardMaterial({ map: oak(), roughness: .48, metalness: .04 });
export const brassMat = new THREE.MeshStandardMaterial({ color: 0xb7d4ce, metalness: .6, roughness: .28 });
export const bronzeMat = new THREE.MeshStandardMaterial({ color: 0x2c3a3e, metalness: .65, roughness: .34 });
export const brandMat = new THREE.MeshStandardMaterial({ color: 0x17343d, roughness: .38, metalness: .08 });
export const plasterMat = new THREE.MeshStandardMaterial({ color: 0xf6f7f3, roughness: .78 });
export const glowMat = new THREE.MeshStandardMaterial({ color: 0xf0fbf9, emissive: 0xb7d4ce, emissiveIntensity: 1.5 });
export const marbleMat = new THREE.MeshStandardMaterial({ map: marble(), roughness: .16, metalness: .05 });
