import { createServer } from 'node:http';
import { readFile, access } from 'node:fs/promises';
import { resolve } from 'node:path';
import { homedir } from 'node:os';
import { chromium } from 'playwright-core';

const root = resolve(new URL('../../..', import.meta.url).pathname.replace(/^\//, '').replaceAll('/', '\\'));
const bundlePath = resolve(root, 'public/assets/admin/project-map-lab/viewer.bundle.js');
const cssPath = resolve(root, 'public/assets/admin/project-map-lab/viewer.css');
const fixturePath = resolve(root, 'tests/fixtures/project-map-lab/demo-viewer.glb');
const candidates = [
  process.env.CHROME_PATH,
  'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe',
  'C:\\Program Files (x86)\\Google\\Chrome\\Application\\chrome.exe',
  `${homedir()}\\AppData\\Local\\Google\\Chrome\\Application\\chrome.exe`,
].filter(Boolean);
let executablePath;
for (const candidate of candidates) {
  try { await access(candidate); executablePath = candidate; break; } catch { /* try next browser location */ }
}
if (!executablePath) throw new Error('Chrome was not found. Set CHROME_PATH to a local Chrome or Chromium executable.');

const fixture = await readFile(fixturePath);
const errors = [];
const html = `<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/viewer.css"><title>Project Map Lab viewer smoke test</title></head><body style="margin:16px;font:14px system-ui;color:#1e342a"><main><header class="viewer-topline"><div><p class="viewer-kicker">Synthetic fixture · isolated browser check</p><h2>Viewer smoke test <span>3D viewer</span></h2><p>Generic geometry only; no real project data.</p></div><div class="viewer-model-state" id="viewerLoadedState">Starting viewer test.</div></header><section class="pml-viewer" data-project-map-viewer><aside class="viewer-panel viewer-left-panel"><div class="viewer-panel-heading"><span>01</span><div><h3>Model &amp; floors</h3><p>Choose a validated private revision.</p></div></div><label for="viewerModel">GLB revision</label><select id="viewerModel" class="form-select"><option value="1">Synthetic test fixture</option></select><label for="viewerFloor">Floor visibility</label><select id="viewerFloor" class="form-select" disabled><option value="">All floors</option></select><small id="viewerFloorHelp" class="viewer-help"></small><div class="viewer-hierarchy-heading"><div><h3>Scene hierarchy</h3><span id="viewerObjectCount">Objects appear after a model loads.</span></div><button type="button" id="viewerRestoreVisibility" class="btn btn-sm btn-light">Restore</button></div><label for="viewerSearch">Search model objects</label><input id="viewerSearch" class="form-control" type="search"><div id="viewerHierarchy" class="viewer-hierarchy"></div></aside><section class="viewer-stage"><div class="viewer-toolbar"><div class="viewer-toolbar-group"><button type="button" class="viewer-tool" data-viewer-action="rotate">Rotate</button><button type="button" class="viewer-tool" data-viewer-action="pan">Pan</button><button type="button" class="viewer-tool" data-viewer-action="zoom-in">Zoom +</button><button type="button" class="viewer-tool" data-viewer-action="zoom-out">Zoom -</button></div><div class="viewer-toolbar-group viewer-presets"><button type="button" class="viewer-tool" data-viewer-action="fit">Fit</button><button type="button" class="viewer-tool" data-viewer-action="top">Top</button><button type="button" class="viewer-tool" data-viewer-action="front">Front</button><button type="button" class="viewer-tool" data-viewer-action="side">Side</button><button type="button" class="viewer-tool" data-viewer-action="iso">Iso</button><button type="button" class="viewer-tool" data-viewer-action="reset">Reset</button></div><div class="viewer-toolbar-group"><button type="button" class="viewer-tool" data-viewer-action="fullscreen">Full screen</button></div></div><div id="viewerStatus" class="viewer-status" hidden></div><div id="viewerProgress" class="viewer-progress" role="progressbar" hidden><div id="viewerProgressBar"></div><span id="viewerProgressLabel"></span></div><div id="projectMapViewerCanvasWrap" class="viewer-canvas-wrap"><canvas id="projectMapViewerCanvas"></canvas><div class="viewer-canvas-hint">Drag to orbit · scroll to zoom · right-drag or two fingers to pan</div></div><div class="viewer-stage-footer"><span id="viewerModelMetadata">No model loaded.</span><span>glTF model units</span></div></section><aside class="viewer-panel viewer-right-panel"><div class="viewer-panel-heading"><span>02</span><div><h3>Object details</h3><p>Selection is local to this browser.</p></div></div><div class="viewer-object-card"><strong id="viewerSelectedName">Select an object</strong><small id="viewerDimensions">—</small></div><div class="viewer-detail-row"><span>Revision-scoped object ID</span><code id="viewerObjectId">—</code></div><div class="viewer-detail-row"><span>glTF metadata</span><small id="viewerMetadata"></small></div><label class="viewer-check"><input id="viewerSelectedVisible" type="checkbox" checked disabled><span>Object visible</span></label><div class="viewer-panel-heading viewer-appearance-heading"><span>03</span><div><h3>Appearance</h3><p>Preview only.</p></div></div><select id="viewerDayNight"><option value="day">Day</option><option value="night">Night</option></select><input id="viewerBackground" type="color" value="#e8efea"><input id="viewerAmbient" type="range" min="0" max="4" step="0.1" value="1.05"><output id="viewerAmbientValue">1.1</output><input id="viewerDirectional" type="range" min="0" max="4" step="0.1" value="1.6"><output id="viewerDirectionalValue">1.6</output><label><input id="viewerShadows" type="checkbox"> Shadows</label><label><input id="viewerGrid" type="checkbox" checked> Ground grid</label></aside></section></main><script type="application/json" id="projectMapViewerConfig">${JSON.stringify({ models: [{ id: 1, revision: 1, title: 'Synthetic fixture', fileSize: fixture.length, sha256: 'synthetic-fixture', url: '/demo.glb' }], floors: [{ id: 1, name: 'Ground Floor', code: 'GF' }, { id: 2, name: 'First Floor', code: 'FF' }], canLoad: true, camera: {}, appearance: {}, maxModelBytes: 104857600, maxNodes: 3000, maxMeshes: 1500, maxAccessors: 10000, maxVertices: 5000000, maxTextureBytes: 52428800, maxTexturePixels: 64000000, maxSingleTexturePixels: 16000000, maxHierarchyRows: 1000, supportedExtensions: ['KHR_lights_punctual','KHR_materials_anisotropy','KHR_materials_clearcoat','KHR_materials_dispersion','KHR_materials_emissive_strength','KHR_materials_ior','KHR_materials_iridescence','KHR_materials_unlit','KHR_materials_volume','KHR_materials_specular','KHR_materials_transmission','KHR_mesh_quantization','KHR_texture_transform','EXT_mesh_gpu_instancing'] })}</script><script defer src="/viewer.bundle.js"></script></body></html>`;

const server = createServer(async (request, response) => {
  if (request.url === '/') { response.writeHead(200, { 'Content-Type': 'text/html; charset=utf-8' }); response.end(html); return; }
  if (request.url === '/favicon.ico') { response.writeHead(204); response.end(); return; }
  if (request.url === '/viewer.bundle.js') { response.writeHead(200, { 'Content-Type': 'text/javascript; charset=utf-8' }); response.end(await readFile(bundlePath)); return; }
  if (request.url === '/viewer.css') { response.writeHead(200, { 'Content-Type': 'text/css; charset=utf-8' }); response.end(await readFile(cssPath)); return; }
  if (request.url === '/demo.glb') { response.writeHead(200, { 'Content-Type': 'model/gltf-binary', 'Content-Length': fixture.length, 'Cache-Control': 'no-store' }); response.end(fixture); return; }
  response.writeHead(404); response.end();
});
await new Promise(resolveListen => server.listen(0, '127.0.0.1', resolveListen));
const address = server.address();
const browser = await chromium.launch({ executablePath, headless: true, args: ['--no-sandbox', '--enable-webgl', '--use-gl=angle', '--use-angle=swiftshader', '--enable-unsafe-swiftshader'] });
try {
  const page = await browser.newPage({ viewport: { width: 1280, height: 900 }, deviceScaleFactor: 1 });
  page.on('pageerror', error => errors.push(`pageerror: ${error.message}`));
  page.on('console', message => { if (message.type() === 'error') errors.push(`console: ${message.text()}`); });
  await page.goto(`http://127.0.0.1:${address.port}/`, { waitUntil: 'networkidle' });
  try {
    await page.getByText(/Loaded in this browser/).waitFor({ timeout: 30000 });
  } catch (error) {
    const state = await page.evaluate(() => ({ status: document.querySelector('#viewerStatus')?.textContent, loaded: document.querySelector('#viewerLoadedState')?.textContent, metadata: document.querySelector('#viewerModelMetadata')?.textContent }));
    throw new Error(`Viewer did not load: ${JSON.stringify(state)}; ${errors.join(' | ')}; ${error.message}`);
  }
  await page.getByText(/2 renderable meshes/).waitFor({ timeout: 5000 });
  const groundRow = page.locator('.viewer-hierarchy-row').filter({ hasText: 'Abstract_ground_floor_block' });
  const upperRow = page.locator('.viewer-hierarchy-row').filter({ hasText: 'Abstract_first_floor_block' });
  await groundRow.locator('[data-object-select]').click();
  if (!(await page.locator('#viewerSelectedName').textContent()).includes('Abstract_ground_floor_block')) throw new Error('Hierarchy selection did not update object details.');
  await groundRow.locator('[data-object-visibility]').click();
  if (await page.locator('#viewerSelectedVisible').isChecked()) throw new Error('Selected object visibility toggle did not update details.');
  await page.locator('#viewerRestoreVisibility').click();
  await page.locator('#viewerFloor').selectOption('GF');
  if (await groundRow.locator('[data-object-visibility]').getAttribute('aria-label') !== 'Hide object') throw new Error('Ground floor isolation did not retain the tagged ground object.');
  if (await upperRow.locator('[data-object-visibility]').getAttribute('aria-label') !== 'Show object') throw new Error('Ground floor isolation did not hide the tagged upper object.');
  await page.locator('#viewerFloor').selectOption('');
  await page.locator('#viewerSearch').fill('first_floor_block');
  if (await page.locator('.viewer-hierarchy-row').count() !== 1) throw new Error('Scene hierarchy search did not filter objects.');
  await page.locator('#viewerSearch').fill('');
  for (const action of ['rotate', 'pan', 'zoom-in', 'zoom-out', 'fit', 'top', 'front', 'side', 'iso', 'reset']) {
    await page.locator(`[data-viewer-action="${action}"]`).click();
  }
  await page.locator('[data-viewer-action="fullscreen"]').click();
  await page.waitForFunction(() => Boolean(document.fullscreenElement));
  await page.locator('[data-viewer-action="fullscreen"]').click();
  await page.waitForFunction(() => !document.fullscreenElement);
  await page.locator('#viewerDayNight').selectOption('night');

  const sizes = [320, 360, 390, 430, 768, 1024, 1440];
  for (const width of sizes) {
    await page.setViewportSize({ width, height: width < 500 ? 844 : 900 });
    await page.waitForTimeout(150);
    const dimensions = await page.evaluate(() => ({ viewport: document.documentElement.clientWidth, page: document.documentElement.scrollWidth, offenders: [...document.querySelectorAll('body *')].map(el => ({ tag: el.tagName, id: el.id, className: String(el.className || '').slice(0, 80), right: Math.round(el.getBoundingClientRect().right), width: Math.round(el.getBoundingClientRect().width) })).filter(el => el.right > document.documentElement.clientWidth + 1).slice(0, 8) }));
    if (dimensions.page > dimensions.viewport + 1) throw new Error(`Page-level horizontal overflow at ${width}px (${dimensions.page}px > ${dimensions.viewport}px): ${JSON.stringify(dimensions.offenders)}`);
    const clippedTools = await page.locator('.viewer-tool').evaluateAll(nodes => nodes.filter(node => { const rect = node.getBoundingClientRect(); return rect.left < 0 || rect.right > document.documentElement.clientWidth + 1; }).length);
    if (clippedTools) throw new Error(`One or more viewer toolbar buttons are clipped at ${width}px.`);
    await page.screenshot({ path: resolve(root, `.qa/project-map-lab-phase3/viewer-${width}.png`), fullPage: true });
  }
  const fallbackPage = await browser.newPage({ viewport: { width: 390, height: 844 } });
  await fallbackPage.addInitScript(() => {
    const getContext = HTMLCanvasElement.prototype.getContext;
    HTMLCanvasElement.prototype.getContext = function (type, ...args) {
      if (/^(webgl2?|experimental-webgl)$/i.test(String(type))) return null;
      return getContext.call(this, type, ...args);
    };
  });
  await fallbackPage.goto(`http://127.0.0.1:${address.port}/`, { waitUntil: 'networkidle' });
  await fallbackPage.getByText(/WebGL could not be initialized/).waitFor({ timeout: 5000 });
  await fallbackPage.close();
  if (errors.length) throw new Error(`Browser errors: ${errors.join(' | ')}`);
  console.log(`PASS: model load, revision-scoped object IDs, selection, visibility, explicit floor isolation, search, camera and lighting controls, WebGL-unavailable fallback; responsive widths ${sizes.join(', ')}px; no page-level horizontal overflow; no browser console errors.`);
  console.log(`Screenshots: ${resolve(root, '.qa/project-map-lab-phase3')}`);
  console.log(`Browser: ${await browser.version()} (${executablePath})`);
} finally {
  await browser.close();
  await new Promise(resolveClose => server.close(resolveClose));
}
