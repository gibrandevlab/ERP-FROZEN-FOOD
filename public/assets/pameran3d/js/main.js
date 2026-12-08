// main.js — titik masuk. Hanya merakit modul & menjalankan loop render.
import * as THREE from 'three';
import { renderer, scene, camera, consumeRender, requestRender } from './core.js';
import { buildGround, buildTrees, buildPlants } from './nature.js';
import { buildBooth, startBoardRotation } from './booth.js';
import { buildPeople } from './people.js';
import { buildSpeaker } from './audio.js';
import { buildPlayer, updatePlayer } from './player.js';
import { initControls, updateControls, applyCamera } from './controls.js';
import { initUI, updateCrosshairHover } from './ui.js';
import { initCinematic, updateCinematic } from './cinematic.js';

// 1) Bangun dunia
buildGround();
buildBooth();
buildPlants();
buildTrees();
buildPeople();
buildSpeaker();
buildPlayer();
startBoardRotation(8000); // tablet "Stok Booth" & kotak kulkas bergilir tiap 8 detik

// 2) Kontrol & UI
initControls();
initUI();
initCinematic();
applyCamera(true);

let lastPortrait = innerHeight > innerWidth;
addEventListener('resize', () => {
  const p = innerHeight > innerWidth, changed = p !== lastPortrait;
  lastPortrait = p; applyCamera(changed);
});
document.addEventListener('visibilitychange', () => { if (!document.hidden) requestRender(); });
setTimeout(() => { document.getElementById('loaderOverlay').classList.add('hidden'); requestRender(); }, 240);

// 3) Loop
const clock = new THREE.Clock();
function animate() {
  requestAnimationFrame(animate);
  const dt = Math.min(clock.getDelta(), .05);
  if (document.hidden || document.querySelector('.modal.open')) return;
  const cinematicActive = updateCinematic(dt);
  const controlsMoved = cinematicActive ? false : updateControls(dt);
  const playerMoved = updatePlayer(dt);
  if (cinematicActive || controlsMoved || playerMoved) requestRender();
  if (consumeRender()) renderer.render(scene, camera);
  updateCrosshairHover(performance.now());
}
animate();
