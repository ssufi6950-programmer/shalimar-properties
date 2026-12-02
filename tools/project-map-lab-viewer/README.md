# Project Map Lab Phase 3 viewer

This isolated toolchain builds the private, draft-only Three.js viewer used by
Project Map Lab. The browser bundle is served locally from SMP; it does not load
Three.js or model resources from a CDN.

## Local build

Requirements confirmed for this workspace: Node.js 26.14.0 and npm 11.21.3.

```powershell
cd F:\xampp\htdocs\shalimar-properties\tools\project-map-lab-viewer
npm ci
npm run build
```

The build writes `viewer.bundle.js`, `viewer.css`, and the Three.js license to
`public/assets/admin/project-map-lab/`. Node dependencies stay under this
tool directory and are ignored by Git.

## Isolated browser smoke test

Chrome is required. `CHROME_PATH` can point to a local Chrome/Chromium binary.
The smoke test serves a synthetic GLB from an ephemeral localhost HTTP server;
it does not connect to the application database or ERP and does not attach the
fixture to any map.

```powershell
npm run test:browser
```

Screenshots for 320, 360, 390, 430, 768, 1024, and 1440 pixel viewport widths
are written to the ignored `.qa/project-map-lab-phase3/` directory.

## Synthetic fixture

`tests/fixtures/project-map-lab/demo-viewer.glb` contains two abstract boxes
tagged with `extras.floorCode` values `GF` and `FF`. It is not a representation
of Organic Market, does not state real dimensions, and must not be uploaded to a
real project map. Regenerate it with:

```powershell
python tools/project-map-lab-viewer/scripts/create-demo-glb.py
```

## Runtime boundaries

- Viewer pages require the existing admin session and `project_map_lab.view`.
- Private model delivery additionally requires `project_map_lab.manage_assets`,
  a draft map, and an active same-map GLB revision whose stored size and SHA-256
  match its database metadata.
- Camera and appearance settings require `project_map_lab.edit` and create a
  new immutable draft snapshot.
- GLBs with external resource URIs or unsupported required extensions are
  rejected. The browser does not fetch external model resources.
- Floor isolation is enabled only for explicit GLB node metadata whose
  `extras.floorCode` exactly matches a configured map floor code.
- No public viewer, public asset route, ERP object mapping, inventory feed, or
  publishing workflow is introduced here.

The local `projectMapLab.enabled` feature flag remains controlled by the
existing environment setting and defaults to OFF in application config. This
phase does not execute SQL, migrations, or seeders and does not deploy files.
