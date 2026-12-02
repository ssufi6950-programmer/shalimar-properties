# Organic Market Phase 4 model package

This folder contains a reproducible, approximate 3D reconstruction for review in the private Project Map Lab viewer. It is a visual draft, not an engineering, construction, inventory, or ERP mapping model.

## Files

- `build_organic_market.py` — Blender 5.x generation and export script.
- `organic-market.blend` — editable Blender source scene.
- `organic-market.glb` — self-contained model intended for a manual private Map Lab upload.
- `shop-object-manifest.json` — selectable shop IDs and nominal plan-module notes.
- `floor-metadata.json` — viewer floor-code contract.
- `source-notes.md` — inspected source material and modeling assumptions.
- `build-metrics.json` — exported model size and geometry metrics.
- `previews/` — seven review images.

## Rebuild

From the repository root in PowerShell:

```powershell
& 'E:\blender.exe' --background --python docs/project-map-lab/organic-market/model/build_organic_market.py -- --output-dir docs/project-map-lab/organic-market/model --render-scale 45
```

The script creates all geometry and solid PBR materials locally. It does not load external textures or overwrite any SMP application, ERP, database, or project-map records.

## Manual private viewer upload

If you choose to review the model in Map Lab, use the existing map's **Assets** tab and select:

- Asset role: **Realistic model (GLB)**
- File: `organic-market.glb`
- Floor metadata codes: `GF` and `FF`

The map must have active floors whose codes exactly match `GF` and `FF` for viewer floor isolation. Uploading only stores a private asset revision. It does not map shops to ERP properties, assign availability, publish the model, or make it public. Do not attach this draft to a live map until the plan labels and dimensions have been reviewed by the project/architectural owner.

The GLB is below the application's configured 100 MiB limit, but the host's PHP upload and post-size limits can still reject it. The model contains no embedded image textures, so no external asset files need uploading.

## Validation performed

- Rebuilt with Blender 5.3.0.
- Inspected the final GLB with `ProjectMapGlbPolicy`.
- Loaded the actual GLB in the isolated Phase 3 viewer harness and exercised shop selection, visibility, floor isolation, search, camera controls, appearance controls, and 320–1440 px viewport widths.
- No SQL, migration, seeder, ERP request, project-map upload, mapping, publication, deployment, or Git operation was performed.

See `build-metrics.json` and the final task report for measured counts and test outcomes.
