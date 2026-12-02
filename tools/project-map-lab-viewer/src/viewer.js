import * as THREE from 'three';
import { GLTFLoader } from 'three/addons/loaders/GLTFLoader.js';
import { OrbitControls } from 'three/addons/controls/OrbitControls.js';

(() => {
  const root = document.querySelector('[data-project-map-viewer]');
  const configNode = document.getElementById('projectMapViewerConfig');
  if (!root || !configNode) return;
  const cfg = JSON.parse(configNode.textContent || '{}');
  const $ = (id) => document.getElementById(id);
  const canvas = $('projectMapViewerCanvas');
  const wrap = $('projectMapViewerCanvasWrap');
  const stage = document.querySelector('.viewer-stage');
  const status = $('viewerStatus');
  const progress = $('viewerProgress');
  const progressBar = $('viewerProgressBar');
  const progressLabel = $('viewerProgressLabel');
  const modelSelect = $('viewerModel');
  const floorSelect = $('viewerFloor');
  let renderer;
  try {
    renderer = new THREE.WebGLRenderer({ canvas, antialias: true, alpha: false, powerPreference: 'high-performance' });
  } catch (error) {
    $('viewerLoadedState').textContent = '3D preview is unavailable in this browser.';
    status.textContent = 'WebGL could not be initialized. Try an updated browser with hardware acceleration enabled.';
    status.dataset.state = 'error';
    status.hidden = false;
    return;
  }
  renderer.setPixelRatio(Math.min(devicePixelRatio || 1, 2));
  renderer.outputColorSpace = THREE.SRGBColorSpace;
  renderer.toneMapping = THREE.ACESFilmicToneMapping;
  renderer.toneMappingExposure = 1;
  renderer.shadowMap.enabled = false;
  renderer.shadowMap.type = THREE.PCFSoftShadowMap;
  const scene = new THREE.Scene();
  const camera = new THREE.PerspectiveCamera(45, 1, 0.1, 100000);
  const controls = new OrbitControls(camera, canvas);
  controls.enableDamping = true;
  controls.dampingFactor = 0.08;
  controls.screenSpacePanning = true;
  controls.minDistance = 0.1;
  controls.maxDistance = 100000;
  const ambient = new THREE.HemisphereLight(0xffffff, 0x87958b, 1.05);
  scene.add(ambient);
  const directional = new THREE.DirectionalLight(0xffffff, 1.6);
  directional.position.set(8, 14, 10);
  scene.add(directional);
  const grid = new THREE.GridHelper(100, 50, 0x91aa99, 0xcbd7cf);
  scene.add(grid);
  directional.castShadow = true;
  directional.shadow.mapSize.set(1024, 1024);
  directional.shadow.camera.near = 0.1;
  directional.shadow.camera.far = 1000;
  const modelGroup = new THREE.Group();
  scene.add(modelGroup);

  let gltfRoot = null;
  let selected = null;
  let selectedObjectId = '';
  let highlight = null;
  let activeModel = null;
  let loadAbort = null;
  let frame = 0;
  let originalVisibility = new Map();
  const hierarchyObjects = [];
  const maxNodes = Math.max(1, Number(cfg.maxNodes || 3000));
  const maxMeshes = Math.max(1, Number(cfg.maxMeshes || 1500));
  const maxAccessors = Math.max(1, Number(cfg.maxAccessors || 10000));
  const maxVertices = Math.max(1, Number(cfg.maxVertices || 5000000));
  const maxHierarchyRows = Math.max(1, Number(cfg.maxHierarchyRows || 1000));
  const supported = new Set(cfg.supportedExtensions || []);

  function setStatus(message, kind = 'info') {
    status.textContent = message;
    status.dataset.state = kind;
    status.hidden = !message;
  }
  function resize() {
    const rect = wrap.getBoundingClientRect();
    const width = Math.max(1, Math.floor(rect.width));
    const height = Math.max(1, Math.floor(rect.height));
    renderer.setSize(width, height, false);
    camera.aspect = width / height;
    camera.updateProjectionMatrix();
  }
  const observer = new ResizeObserver(resize);
  observer.observe(wrap);
  function animate() {
    frame = requestAnimationFrame(animate);
    controls.update();
    if (highlight) highlight.update();
    renderer.render(scene, camera);
  }
  resize();
  animate();

  function cleanModel() {
    if (loadAbort) loadAbort.abort();
    loadAbort = null;
    while (modelGroup.children.length) {
      const object = modelGroup.children[0];
      modelGroup.remove(object);
      object.traverse((node) => {
        node.geometry?.dispose();
        const mats = Array.isArray(node.material) ? node.material : [node.material];
        for (const material of mats) {
          if (!material) continue;
          for (const value of Object.values(material)) if (value?.isTexture) value.dispose();
          material.dispose();
        }
      });
    }
    gltfRoot = null;
    selected = null;
    if (highlight) {
      scene.remove(highlight);
      highlight.geometry.dispose();
      highlight = null;
    }
    selectedObjectId = '';
    activeModel = null;
    originalVisibility = new Map();
    hierarchyObjects.length = 0;
    $('viewerHierarchy').replaceChildren();
    $('viewerSelectedName').textContent = 'Select an object';
    $('viewerDimensions').textContent = '—';
    $('viewerObjectId').textContent = '—';
    $('viewerMetadata').textContent = 'Object metadata appears here.';
    $('viewerSelectedVisible').checked = true;
    $('viewerSelectedVisible').disabled = true;
  }
  function parseGlb(buffer) {
    if (buffer.byteLength < 20 || buffer.byteLength > Number(cfg.maxModelBytes || 104857600)) throw new Error('The GLB file size is outside the allowed limit.');
    const view = new DataView(buffer);
    if (view.getUint32(0, true) !== 0x46546c67 || view.getUint32(4, true) !== 2 || view.getUint32(8, true) !== buffer.byteLength) throw new Error('The model is not a valid GLB 2.0 file.');
    const jsonLength = view.getUint32(12, true);
    if (view.getUint32(16, true) !== 0x4e4f534a || jsonLength < 2 || jsonLength > buffer.byteLength - 20) throw new Error('The GLB model metadata is invalid.');
    const doc = JSON.parse(new TextDecoder().decode(new Uint8Array(buffer, 20, jsonLength)).replace(/\u0000+$/g, '').trim());
    if (doc.asset?.version !== '2.0') throw new Error('Only glTF 2.0 binary models are supported.');
    if ((doc.buffers || []).some((item) => item.uri) || (doc.images || []).some((item) => item.uri && !item.uri.startsWith('data:'))) throw new Error('External model resources are not allowed. Use a self-contained GLB.');
    const unsupported = (doc.extensionsRequired || []).filter((name) => !supported.has(name));
    if (unsupported.length) throw new Error(`This model requires unsupported glTF extensions: ${unsupported.join(', ')}.`);
    const nodes = doc.nodes || [];
    const meshes = doc.meshes || [];
    const accessors = doc.accessors || [];
    if (nodes.length > maxNodes || meshes.length > maxMeshes || accessors.length > maxAccessors) throw new Error('The model exceeds the configured scene complexity limit.');
    let vertices = 0;
    for (const accessor of accessors) {
      if (accessor.type === 'VEC3' && accessor.componentType === 5126) vertices += Number(accessor.count || 0);
      if (vertices > maxVertices) throw new Error('The model exceeds the configured vertex limit.');
    }
    return doc;
  }
  async function loadSelected() {
    const model = (cfg.models || []).find((item) => String(item.id) === String(modelSelect.value));
    cleanModel();
    floorSelect.disabled = true;
    floorSelect.replaceChildren(new Option('All floors', ''));
    $('viewerFloorHelp').textContent = 'Floor isolation requires explicit matching glTF extras.floorCode metadata.';
    if (!model || !cfg.canLoad) { setStatus('No authorized active GLB revision is available.', 'empty'); return; }
    activeModel = model;
    loadAbort = new AbortController();
    progress.hidden = false;
    progressBar.style.width = '0%';
    progressLabel.textContent = 'Downloading private model…';
    setStatus('Validating private model…');
    try {
      const response = await fetch(model.url, { credentials: 'same-origin', cache: 'no-store', signal: loadAbort.signal, headers: { Accept: 'model/gltf-binary, application/octet-stream' } });
      if (!response.ok) throw new Error(`Private model request failed (${response.status}).`);
      const total = Number(response.headers.get('Content-Length') || model.fileSize || 0);
      if (total > Number(cfg.maxModelBytes || 104857600)) throw new Error('The model exceeds the configured file size limit.');
      const buffer = await response.arrayBuffer();
      const documentJson = parseGlb(buffer);
      if (model.fileSize && buffer.byteLength !== Number(model.fileSize)) throw new Error('The downloaded model size does not match its saved revision.');
      progressBar.style.width = '65%';
      progressLabel.textContent = 'Loading model into this browser…';
      const loader = new GLTFLoader();
      loader.setCrossOrigin('anonymous');
      loader.register((parser) => ({ name: 'SmpSafeExtensions', beforeRoot: async () => {
        const required = parser.json.extensionsRequired || [];
        if (required.some((name) => !supported.has(name))) throw new Error('The model requires an unsupported extension.');
      } }));
      const blobUrl = URL.createObjectURL(new Blob([buffer], { type: 'model/gltf-binary' }));
      let result;
      try { result = await loader.loadAsync(blobUrl, (event) => { if (event.total) progressBar.style.width = `${65 + Math.round(event.loaded / event.total * 30)}%`; }); }
      finally { URL.revokeObjectURL(blobUrl); }
      gltfRoot = result.scene;
      modelGroup.add(gltfRoot);
      gltfRoot.updateMatrixWorld(true);
      gltfRoot.traverse((object) => { if (object.isMesh) { object.castShadow = true; object.receiveShadow = true; } });
      const bounds = new THREE.Box3().setFromObject(gltfRoot);
      if (bounds.isEmpty()) throw new Error('The model has no visible geometry.');
      const size = bounds.getSize(new THREE.Vector3());
      const center = bounds.getCenter(new THREE.Vector3());
      controls.target.copy(center);
      grid.position.y = bounds.min.y - Math.max(size.y * 0.002, 0.01);
      grid.scale.setScalar(Math.max(size.x, size.z, 1) / 100);
      grid.visible = $('viewerGrid').checked;
      frameCamera('iso', bounds);
      indexObjects(documentJson);
      populateHierarchy();
      populateFloors();
      $('viewerModelMetadata').textContent = `${size.x.toFixed(2)} × ${size.y.toFixed(2)} × ${size.z.toFixed(2)} model units · Rev ${model.revision} · ${model.sha256.slice(0, 12)}`;
      $('viewerLoadedState').textContent = 'Loaded in this browser session.';
      progressBar.style.width = '100%';
      progressLabel.textContent = `Loaded · ${hierarchyObjects.filter((item) => item.object.isMesh).length} renderable meshes`;
      setStatus('Private draft model loaded. No model data has been published.', 'empty');
      setTimeout(() => { progress.hidden = true; }, 900);
      applyAppearance();
    } catch (error) {
      if (error.name === 'AbortError') return;
      cleanModel();
      progress.hidden = true;
      $('viewerLoadedState').textContent = 'Model could not be loaded.';
      setStatus(error instanceof SyntaxError ? 'The GLB metadata could not be read.' : (error.message || 'The private model could not be loaded.'), 'error');
    }
  }
  function indexObjects(doc) {
    gltfRoot.traverse((object) => {
      if (object === gltfRoot) return;
      const name = object.name || object.type || 'Object';
      const index = hierarchyObjects.length;
      const identity = `${activeModel.id}:r${activeModel.revision}:${index}:${name}`;
      const ownFloorCode = String(object.userData?.floorCode || object.userData?.floor_code || object.userData?.extras?.floorCode || '').trim();
      const parentFloor = hierarchyObjects.find((item) => item.object === object.parent)?.floorCode || '';
      const floorCode = ownFloorCode || parentFloor;
      hierarchyObjects.push({ object, name, identity, index, floorCode, explicitFloorCode: ownFloorCode, depth: objectDepth(object) });
      originalVisibility.set(object, object.visible);
    });
  }
  function objectDepth(object) { let depth = 0; while (object.parent && object.parent !== gltfRoot) { depth++; object = object.parent; } return depth; }
  function populateFloors() {
    const map = new Map((cfg.floors || []).map((floor) => [String(floor.code).toLowerCase(), floor]));
    const tagged = new Set(hierarchyObjects.map((item) => item.floorCode.toLowerCase()).filter(Boolean));
    const available = [...tagged].filter((code) => map.has(code));
    if (!available.length) { floorSelect.disabled = true; $('viewerFloorHelp').textContent = 'This GLB has no explicit matching floor metadata; floor isolation is unavailable.'; return; }
    for (const code of available) { const floor = map.get(code); floorSelect.add(new Option(floor.name, floor.code)); }
    floorSelect.disabled = false;
    $('viewerFloorHelp').textContent = 'Only objects with explicit matching floor metadata are isolated.';
  }
  function populateHierarchy(filter = '') {
    const holder = $('viewerHierarchy');
    const query = filter.trim().toLowerCase();
    const matches = hierarchyObjects.filter((item) => !query || `${item.name} ${item.identity} ${item.floorCode}`.toLowerCase().includes(query));
    holder.replaceChildren();
    for (const item of matches.slice(0, maxHierarchyRows)) {
      const row = document.createElement('div');
      row.className = `viewer-hierarchy-row${selected === item.object ? ' is-selected' : ''}`;
      row.style.setProperty('--depth', Math.min(item.depth, 8));
      row.dataset.objectId = item.identity;
      const select = document.createElement('button');
      select.type = 'button'; select.className = 'viewer-hierarchy-select'; select.dataset.objectSelect = '';
      select.textContent = item.name; select.title = item.name; select.setAttribute('role', 'treeitem');
      select.addEventListener('click', () => selectObject(item));
      const eye = document.createElement('button');
      eye.type = 'button'; eye.className = 'viewer-object-eye'; eye.dataset.objectVisibility = '';
      eye.setAttribute('aria-label', item.object.visible ? 'Hide object' : 'Show object');
      eye.innerHTML = item.object.visible ? '<i class="bi bi-eye"></i>' : '<i class="bi bi-eye-slash"></i>';
      eye.addEventListener('click', () => { item.object.visible = !item.object.visible; eye.setAttribute('aria-label', item.object.visible ? 'Hide object' : 'Show object'); eye.innerHTML = item.object.visible ? '<i class="bi bi-eye"></i>' : '<i class="bi bi-eye-slash"></i>'; if (selected === item.object) $('viewerSelectedVisible').checked = item.object.visible; });
      row.append(select, eye); holder.append(row);
    }
    $('viewerObjectCount').textContent = `${matches.length} scene objects · ${hierarchyObjects.filter((item) => item.object.isMesh).length} meshes`;
    const limitNotice = $('viewerHierarchyLimit');
    if (limitNotice) limitNotice.hidden = matches.length <= maxHierarchyRows;
    if (!matches.length) holder.innerHTML = '<div class="viewer-hierarchy-empty">No scene objects match this search.</div>';
  }
  function selectObject(item) {
    selected = item.object; selectedObjectId = item.identity;
    if (highlight) { scene.remove(highlight); highlight.geometry.dispose(); }
    highlight = new THREE.BoxHelper(selected, 0xc99d55);
    highlight.material.depthTest = true;
    highlight.material.transparent = true;
    highlight.material.opacity = 0.95;
    scene.add(highlight);
    $('viewerSelectedName').textContent = item.name;
    $('viewerObjectId').textContent = selectedObjectId;
    $('viewerSelectedVisible').checked = item.object.visible;
    $('viewerSelectedVisible').disabled = false;
    const box = new THREE.Box3().setFromObject(item.object);
    const size = box.isEmpty() ? new THREE.Vector3() : box.getSize(new THREE.Vector3());
    $('viewerDimensions').textContent = box.isEmpty() ? 'No renderable bounds' : `${size.x.toFixed(2)} × ${size.y.toFixed(2)} × ${size.z.toFixed(2)} model units`;
    const meta = item.object.userData || {};
    $('viewerMetadata').textContent = Object.keys(meta).length ? JSON.stringify(meta).slice(0, 600) : 'No glTF extras on this object.';
    populateHierarchy($('viewerSearch').value);
  }
  function restoreVisibility() {
    for (const [object, visible] of originalVisibility) object.visible = visible;
    if (gltfRoot) applyFloorIsolation(floorSelect.value);
    populateHierarchy($('viewerSearch').value);
    if (selected) $('viewerSelectedVisible').checked = selected.visible;
  }
  function applyFloorIsolation(code) {
    if (!gltfRoot) return;
    if (!code) { restoreVisibilityOnly(); return; }
    const target = code.toLowerCase();
    for (const item of hierarchyObjects) {
      if (item.floorCode) item.object.visible = item.floorCode.toLowerCase() === target;
      else item.object.visible = originalVisibility.get(item.object) ?? true;
    }
  }
  function restoreVisibilityOnly() { for (const [object, visible] of originalVisibility) object.visible = visible; }
  function frameCamera(preset, bounds = new THREE.Box3().setFromObject(gltfRoot || modelGroup)) {
    if (bounds.isEmpty()) return;
    const center = bounds.getCenter(new THREE.Vector3());
    const size = bounds.getSize(new THREE.Vector3());
    const span = Math.max(size.x, size.y, size.z, 1);
    let direction = new THREE.Vector3(1, 0.8, 1);
    if (preset === 'top') direction.set(0, 1, 0.001);
    if (preset === 'front') direction.set(0, 0.2, 1);
    if (preset === 'side') direction.set(1, 0.2, 0);
    if (preset === 'iso') direction.set(1, 0.8, 1);
    const distance = span * (preset === 'fit' ? 1.9 : 1.8);
    camera.position.copy(center).add(direction.normalize().multiplyScalar(distance));
    camera.near = Math.max(span / 10000, 0.01); camera.far = span * 100; camera.updateProjectionMatrix();
    controls.target.copy(center); controls.update();
  }
  function applyAppearance() {
    const night = $('viewerDayNight').value === 'night';
    const color = night ? '#17251f' : $('viewerBackground').value;
    scene.background = new THREE.Color(color);
    wrap.style.background = color;
    ambient.intensity = Number($('viewerAmbient').value) * (night ? 0.55 : 1);
    directional.intensity = Number($('viewerDirectional').value) * (night ? 0.7 : 1);
    grid.visible = $('viewerGrid').checked;
    renderer.shadowMap.enabled = $('viewerShadows').checked;
    $('viewerAmbientValue').value = Number($('viewerAmbient').value).toFixed(1);
    $('viewerDirectionalValue').value = Number($('viewerDirectional').value).toFixed(1);
  }

  modelSelect?.addEventListener('change', loadSelected);
  $('viewerSearch')?.addEventListener('input', (event) => populateHierarchy(event.target.value));
  $('viewerRestoreVisibility')?.addEventListener('click', restoreVisibility);
  floorSelect?.addEventListener('change', () => { applyFloorIsolation(floorSelect.value); populateHierarchy($('viewerSearch').value); if (selected) $('viewerSelectedVisible').checked = selected.visible; });
  $('viewerSelectedVisible')?.addEventListener('change', (event) => { if (selected) { selected.visible = event.target.checked; populateHierarchy($('viewerSearch').value); } });
  const raycaster = new THREE.Raycaster();
  const pointer = new THREE.Vector2();
  let pointerStart = null;
  canvas.addEventListener('pointerdown', (event) => { pointerStart = { x: event.clientX, y: event.clientY }; });
  canvas.addEventListener('pointerup', (event) => {
    if (!pointerStart || Math.hypot(event.clientX - pointerStart.x, event.clientY - pointerStart.y) > 5 || !gltfRoot) { pointerStart = null; return; }
    pointerStart = null;
    const rect = canvas.getBoundingClientRect();
    pointer.set(((event.clientX - rect.left) / rect.width) * 2 - 1, -((event.clientY - rect.top) / rect.height) * 2 + 1);
    raycaster.setFromCamera(pointer, camera);
    const hits = raycaster.intersectObject(gltfRoot, true).filter((hit) => hit.object.visible);
    if (hits.length) {
      const item = hierarchyObjects.find((entry) => entry.object === hits[0].object);
      if (item) selectObject(item);
    }
  });
  for (const id of ['viewerDayNight', 'viewerBackground', 'viewerAmbient', 'viewerDirectional', 'viewerGrid', 'viewerShadows']) $(id)?.addEventListener('input', applyAppearance);
  $('viewerDayNight')?.addEventListener('change', applyAppearance);
  $('viewerGrid')?.addEventListener('change', applyAppearance);
  document.querySelectorAll('[data-viewer-action]').forEach((button) => button.addEventListener('click', async () => {
    const action = button.dataset.viewerAction;
    if (action === 'rotate') { controls.autoRotate = !controls.autoRotate; button.setAttribute('aria-pressed', String(controls.autoRotate)); }
    else if (action === 'pan') { controls.enablePan = !controls.enablePan; button.setAttribute('aria-pressed', String(controls.enablePan)); }
    else if (action === 'zoom-in') controls.dollyIn(1.2);
    else if (action === 'zoom-out') controls.dollyOut(1.2);
    else if (['fit', 'top', 'front', 'side', 'iso', 'reset'].includes(action)) frameCamera(action === 'reset' ? 'iso' : action);
    else if (action === 'fullscreen') { if (!document.fullscreenElement) await stage.requestFullscreen?.(); else await document.exitFullscreen?.(); setTimeout(resize, 50); }
  }));
  document.addEventListener('fullscreenchange', resize);
  const cameraInitial = cfg.camera || {};
  if (Array.isArray(cameraInitial.position) && cameraInitial.position.length === 3) camera.position.fromArray(cameraInitial.position);
  if (Array.isArray(cameraInitial.target) && cameraInitial.target.length === 3) controls.target.fromArray(cameraInitial.target);
  if (Number.isFinite(Number(cameraInitial.fov))) { camera.fov = Number(cameraInitial.fov); camera.updateProjectionMatrix(); }
  if (cfg.appearance) {
    const a = cfg.appearance;
    if (a.mode) $('viewerDayNight').value = a.mode;
    if (/^#[0-9a-f]{6}$/i.test(a.background || '')) $('viewerBackground').value = a.background;
    if (Number.isFinite(Number(a.ambient))) $('viewerAmbient').value = a.ambient;
    if (Number.isFinite(Number(a.directional))) $('viewerDirectional').value = a.directional;
    $('viewerShadows').checked = Boolean(a.shadows);
    $('viewerGrid').checked = a.grid !== false;
  }
  applyAppearance();
  $('viewerSaveSettings')?.addEventListener('submit', () => {
    $('viewerSaveSettings').querySelector('[name="camera_json"]').value = JSON.stringify({ position: camera.position.toArray(), target: controls.target.toArray(), fov: camera.fov });
    $('viewerSaveSettings').querySelector('[name="appearance_json"]').value = JSON.stringify({ mode: $('viewerDayNight').value, background: $('viewerBackground').value, ambient: Number($('viewerAmbient').value), directional: Number($('viewerDirectional').value), shadows: $('viewerShadows').checked, grid: $('viewerGrid').checked });
  });
  if (cfg.canLoad && cfg.models?.length) {
    if (cfg.selectedAssetId) modelSelect.value = String(cfg.selectedAssetId);
    loadSelected();
  } else {
    $('viewerLoadedState').textContent = 'No authorized active GLB revision is available.';
    setStatus('Upload a validated GLB revision and ensure you have asset access.', 'empty');
  }
  window.addEventListener('pagehide', () => {
    if (frame) cancelAnimationFrame(frame);
    observer.disconnect();
    cleanModel();
    controls.dispose();
    renderer.dispose();
    renderer.forceContextLoss();
  }, { once: true });
})();
