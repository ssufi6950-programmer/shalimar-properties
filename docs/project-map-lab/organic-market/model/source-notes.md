# Source review and architectural assumptions

## Source material inspected

The supplied local source files were reviewed directly:

- `Organic Market SSC (Floor Plan Book) Jaageer Marketing (1).pdf` — Ground Floor Plan on page 2, First Floor Plan on page 3, and shop-area schedule on page 4.
- `Ext 03 BirdEye.jpg.jpeg` — overall site/building massing, roads, landscape, parking, and fountain reference.
- `Ext 01-Evening.jpg.jpeg` — evening exterior lighting and façade reference.
- `Ext 07-Evening.jpg.jpeg` — courtyard-facing shopfront and balcony reference.
- `Ext 06-Evening.jpg.jpeg` — landscape, seating, and exterior approach reference.

The local Downloads folder and available private Map Lab asset storage were searched for editable `.skp`, `.max`, `.blend`, `.fbx`, `.glb`, or `.gltf` architectural models. No original editable model was found in those locations, so this draft was reconstructed procedurally in Blender.

## Plan-derived elements

- The two plans show 23 labeled ground-floor shops (`G-01` through `G-23`) and 23 first-floor shops (`F-01` through `F-23`). Each label is represented by its own selectable GLB object.
- The site plan depicts an open landscaped courtyard, three shop wings around the courtyard, internal passages, an entrance foyer, stairs, parking, and adjoining roads.
- Repeated plan labels show a nominal shop module around 15 ft 6 in by 25 ft. The shop-area schedule also contains different dimensions and does not map unambiguously to the floor-specific labels in the material available for this reconstruction. The model therefore uses a repeated nominal module for visual spacing and does not claim that every shop has the same surveyed dimensions.
- The 20 ft square courtyard monument and the road/passage labels are treated as scale references only. They are not used to certify a surveyed site boundary.

## Visual interpretations and limits

- Exterior images guide the cream/beige cladding, dark frames, glazed shopfronts, green-and-cream awnings, solar panels, palms, seating, water feature, and warm evening appearance.
- The images are architectural visualizations rather than measured elevations. Floor heights, wall thicknesses, glazing proportions, roof levels, structural details, stair geometry, landscape locations, and the exterior arrangement are approximated.
- The plan is represented as three straight faceted wings around the open courtyard. Curves and detailed facade articulation in the reference imagery are simplified.
- Shop IDs mirror the plan labels only. They are stable within this generated model; they do not identify ERP records, imply saleability, or establish a one-to-one relationship with ERP properties.
- `floorCode` values are explicitly stored as `GF` and `FF`. Every selectable shop carries `shopId`, `selectable`, and `floorCode` metadata. No ERP property IDs, booking IDs, mapping-verification flags, or live availability states are included.
- The GLB uses solid materials and no raster textures. The preview renders are generated review images and are not embedded as model textures.

## Review before any operational use

An architect or project owner should confirm the shop schedule-to-floor assignment, exact dimensions, site orientation, elevation, entrance geometry, and whether physical shop spaces correspond to saleable inventory. This Phase 4 draft is suitable for viewer and workflow review only.
