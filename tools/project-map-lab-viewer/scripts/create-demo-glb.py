"""Create a tiny, synthetic, self-contained GLB fixture for local viewer tests."""
import json
import struct
from pathlib import Path

ROOT = Path(__file__).resolve().parents[3]
OUTPUT = ROOT / "tests" / "fixtures" / "project-map-lab" / "demo-viewer.glb"

# An abstract cube only: no project measurements or property identity is implied.
positions = [
    (-1, -1, -1), (1, -1, -1), (1, 1, -1), (-1, 1, -1),
    (-1, -1, 1), (1, -1, 1), (1, 1, 1), (-1, 1, 1),
]
indices = [
    0, 2, 1, 0, 3, 2, 4, 5, 6, 4, 6, 7,
    0, 1, 5, 0, 5, 4, 2, 3, 7, 2, 7, 6,
    0, 4, 7, 0, 7, 3, 1, 2, 6, 1, 6, 5,
]
binary = b"".join(struct.pack("<3f", *point) for point in positions)
binary += struct.pack("<36H", *indices)

document = {
    "asset": {"version": "2.0", "generator": "SMP Project Map Lab synthetic test fixture"},
    "scene": 0,
    "scenes": [{"nodes": [0, 2]}],
    "nodes": [
        {"name": "Demo ground floor", "children": [1], "extras": {"floorCode": "GF"}},
        {"name": "Abstract ground floor block", "mesh": 0},
        {"name": "Demo first floor", "children": [3], "translation": [0, 3, 0], "extras": {"floorCode": "FF"}},
        {"name": "Abstract first floor block", "mesh": 0},
    ],
    "meshes": [{"name": "Synthetic box", "primitives": [{"attributes": {"POSITION": 0}, "indices": 1}]}],
    "buffers": [{"byteLength": len(binary)}],
    "bufferViews": [
        {"buffer": 0, "byteOffset": 0, "byteLength": 96, "target": 34962},
        {"buffer": 0, "byteOffset": 96, "byteLength": 72, "target": 34963},
    ],
    "accessors": [
        {"bufferView": 0, "componentType": 5126, "count": 8, "type": "VEC3", "min": [-1, -1, -1], "max": [1, 1, 1]},
        {"bufferView": 1, "componentType": 5123, "count": 36, "type": "SCALAR", "min": [0], "max": [7]},
    ],
}
json_chunk = json.dumps(document, separators=(",", ":")).encode("utf-8")
json_chunk += b" " * ((-len(json_chunk)) % 4)
binary += b"\0" * ((-len(binary)) % 4)
chunks = struct.pack("<II", len(json_chunk), 0x4E4F534A) + json_chunk
chunks += struct.pack("<II", len(binary), 0x004E4942) + binary
glb = b"glTF" + struct.pack("<II", 2, 12 + len(chunks)) + chunks
OUTPUT.parent.mkdir(parents=True, exist_ok=True)
OUTPUT.write_bytes(glb)
print(f"Wrote synthetic demo GLB: {OUTPUT} ({len(glb)} bytes)")
