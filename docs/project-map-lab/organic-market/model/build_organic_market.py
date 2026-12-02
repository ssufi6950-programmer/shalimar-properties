#!/usr/bin/env python3
"""Reproducible, procedural Organic Market concept model for Blender 5.x.

This is an approximate architectural reconstruction from the owner-provided
Organic Market SSC floor-plan book and four supplied exterior/courtyard renders.
It is not a construction drawing or an ERP/property mapping file.

Run from Blender:
  blender --background --python build_organic_market.py -- --output-dir <model-dir>

All geometry and materials are generated locally; no external textures/assets are
loaded. The GLB contains floor metadata on both selectable shop objects and
floor-specific common geometry.
"""
from __future__ import annotations

import argparse
import json
import math
import os
import sys
from pathlib import Path

import bpy
from mathutils import Matrix, Vector

FT = 0.3048
PI = math.pi


def arguments():
    parser = argparse.ArgumentParser()
    parser.add_argument('--output-dir', default=str(Path(__file__).resolve().parent))
    parser.add_argument('--render-scale', type=int, default=55)
    parser.add_argument('--skip-renders', action='store_true')
    argv = sys.argv[sys.argv.index('--') + 1:] if '--' in sys.argv else []
    return parser.parse_args(argv)


def reset_scene():
    bpy.ops.object.select_all(action='SELECT')
    bpy.ops.object.delete(use_global=False)
    for datablocks in (bpy.data.meshes, bpy.data.curves, bpy.data.materials, bpy.data.cameras, bpy.data.lights):
        for item in list(datablocks):
            if item.users == 0:
                datablocks.remove(item)
    for collection in list(bpy.data.collections):
        if collection.name != 'Collection':
            bpy.data.collections.remove(collection)
    base = bpy.data.collections.get('Collection')
    if base:
        base.name = 'OM | Context'
    return base or bpy.context.scene.collection


def collection(name):
    item = bpy.data.collections.get(name)
    if item is None:
        item = bpy.data.collections.new(name)
        bpy.context.scene.collection.children.link(item)
    return item


def material(name, color, roughness=0.65, metallic=0.0, emission=None, emission_strength=0.0, alpha=1.0):
    mat = bpy.data.materials.new(name)
    mat.diffuse_color = (*color, alpha)
    mat.use_nodes = True
    principled = mat.node_tree.nodes.get('Principled BSDF')
    principled.inputs['Base Color'].default_value = (*color, alpha)
    principled.inputs['Roughness'].default_value = roughness
    principled.inputs['Metallic'].default_value = metallic
    if emission:
        principled.inputs['Emission Color'].default_value = (*emission, 1.0)
        principled.inputs['Emission Strength'].default_value = emission_strength
    if alpha < 0.999:
        principled.inputs['Alpha'].default_value = alpha
        try:
            mat.surface_render_method = 'DITHERED'
        except Exception:
            pass
    return mat


M = {}


def make_materials():
    palette = {
        'limestone': ((0.70, 0.60, 0.48), .82, 0.0),
        'limestone_light': ((0.84, 0.76, 0.65), .78, 0.0),
        'stone_shadow': ((0.37, 0.32, 0.27), .82, 0.0),
        'concrete': ((0.62, 0.62, 0.56), .9, 0.0),
        'floor_tile': ((0.74, 0.71, 0.64), .72, 0.0),
        'dark_frame': ((0.055, 0.075, 0.078), .34, .45),
        'glass': ((0.28, 0.48, 0.54), .17, .32),
        'glass_light': ((0.52, 0.68, 0.67), .22, .18),
        'green': ((0.035, 0.24, 0.14), .54, .0),
        'green_light': ((0.15, 0.39, 0.24), .52, .0),
        'awning_cream': ((0.91, 0.86, 0.74), .7, .0),
        'sign_dark': ((0.025, 0.04, 0.04), .5, .0),
        'gold': ((0.75, 0.49, 0.17), .4, .2),
        'roof': ((0.12, 0.16, 0.17), .78, .0),
        'solar': ((0.055, 0.14, 0.24), .21, .35),
        'road': ((0.13, 0.15, 0.15), .95, .0),
        'road_mark': ((0.9, 0.83, 0.62), .8, .0),
        'paver': ((0.53, 0.52, 0.47), .9, .0),
        'paver_light': ((0.75, 0.70, 0.59), .88, .0),
        'soil': ((0.20, 0.17, 0.11), 1.0, .0),
        'grass': ((0.10, 0.24, 0.13), .98, .0),
        'leaf': ((0.13, 0.32, 0.14), .94, .0),
        'leaf_light': ((0.31, 0.43, 0.18), .93, .0),
        'trunk': ((0.31, 0.20, 0.11), .95, .0),
        'water': ((0.05, 0.32, 0.42), .16, .25),
        'metal': ((0.16, 0.18, 0.18), .32, .72),
        'seat_wood': ((0.34, 0.18, 0.09), .67, .0),
        'warm_light': ((0.93, 0.62, 0.25), .35, .0),
        'white': ((0.93, 0.91, 0.85), .55, .0),
    }
    for name, (color, rough, metallic) in palette.items():
        M[name] = material('OM | ' + name.replace('_', ' ').title(), color, rough, metallic,
                            emission=color if name == 'warm_light' else None,
                            emission_strength=0.55 if name == 'warm_light' else 0.0)


class MeshBuilder:
    """Append simple, transformed solid geometry to a single export mesh."""
    def __init__(self, name, target_collection, floor_code=None):
        self.name = name
        self.collection = target_collection
        self.floor_code = floor_code
        self.vertices = []
        self.faces = []
        self.materials = []
        self.mat_index = {}
        self.origin = (0.0, 0.0)
        self.face_materials = []

    def _material_id(self, mat):
        key = mat.name
        if key not in self.mat_index:
            self.mat_index[key] = len(self.materials)
            self.materials.append(mat)
        return self.mat_index[key]

    def box(self, center, size, mat, basis=None):
        cx, cy, cz = center
        sx, sy, sz = (size[0] / 2, size[1] / 2, size[2] / 2)
        local = [(-sx,-sy,-sz),(sx,-sy,-sz),(sx,sy,-sz),(-sx,sy,-sz),
                 (-sx,-sy,sz),(sx,-sy,sz),(sx,sy,sz),(-sx,sy,sz)]
        verts = []
        for x,y,z in local:
            if basis:
                tx, ty, nx, ny = basis
                verts.append((self.origin[0] + cx + tx*x + nx*y, self.origin[1] + cy + ty*x + ny*y, cz + z))
            else:
                verts.append((self.origin[0]+cx+x,self.origin[1]+cy+y,cz+z))
        start = len(self.vertices)
        self.vertices.extend(verts)
        face_ids = [(0,3,2,1),(4,5,6,7),(0,1,5,4),(1,2,6,5),(2,3,7,6),(3,0,4,7)]
        mi = self._material_id(mat)
        for face in face_ids:
            self.faces.append(tuple(start+i for i in face))
        # Face material indices are kept parallel to faces.
        self.face_materials.extend([mi] * len(face_ids))

    def cylinder(self, center, radius, depth, mat, segments=12, basis=None, radius_y=None):
        cx, cy, cz = center
        ry = radius if radius_y is None else radius_y
        start = len(self.vertices)
        for z in (-depth/2, depth/2):
            for i in range(segments):
                a = 2*PI*i/segments
                x, y = radius*math.cos(a), ry*math.sin(a)
                if basis:
                    tx, ty, nx, ny = basis
                    self.vertices.append((self.origin[0]+cx+tx*x+nx*y,self.origin[1]+cy+ty*x+ny*y,cz+z))
                else:
                    self.vertices.append((cx+x,cy+y,cz+z))
        mi = self._material_id(mat)
        self.faces.append(tuple(start+i for i in reversed(range(segments))))
        self.face_materials.append(mi)
        self.faces.append(tuple(start+segments+i for i in range(segments)))
        self.face_materials.append(mi)
        for i in range(segments):
            j=(i+1)%segments
            self.faces.append((start+i,start+j,start+segments+j,start+segments+i))
            self.face_materials.append(mi)

    def sphere(self, center, scale, mat, segments=8, rings=5):
        cx,cy,cz=center; sx,sy,sz=scale; start=len(self.vertices)
        for r in range(rings+1):
            phi=-PI/2 + PI*r/rings
            for i in range(segments):
                theta=2*PI*i/segments
                self.vertices.append((cx+sx*math.cos(phi)*math.cos(theta),cy+sy*math.cos(phi)*math.sin(theta),cz+sz*math.sin(phi)))
        mi=self._material_id(mat)
        for r in range(rings):
            for i in range(segments):
                j=(i+1)%segments
                a=start+r*segments+i; b=start+r*segments+j; c=start+(r+1)*segments+j; d=start+(r+1)*segments+i
                self.faces.append((a,b,c,d)); self.face_materials.append(mi)

    def polygon_prism(self, points, z_bottom, z_top, mat):
        n=len(points); start=len(self.vertices)
        self.vertices.extend([(x,y,z_bottom) for x,y in points])
        self.vertices.extend([(x,y,z_top) for x,y in points])
        mi=self._material_id(mat)
        self.faces.append(tuple(start+i for i in reversed(range(n)))); self.face_materials.append(mi)
        self.faces.append(tuple(start+n+i for i in range(n))); self.face_materials.append(mi)
        for i in range(n):
            j=(i+1)%n
            self.faces.append((start+i,start+j,start+n+j,start+n+i)); self.face_materials.append(mi)

    def finish(self, name=None, custom=None):
        if not self.vertices or not self.faces:
            return None
        mesh=bpy.data.meshes.new((name or self.name)+' | Mesh')
        mesh.from_pydata(self.vertices,[],self.faces)
        mesh.materials.clear()
        for mat in self.materials: mesh.materials.append(mat)
        for poly,idx in zip(mesh.polygons,self.face_materials): poly.material_index=idx
        mesh.update()
        obj=bpy.data.objects.new(name or self.name,mesh)
        self.collection.objects.link(obj)
        obj['floorCode']=self.floor_code if self.floor_code else ''
        if custom:
            for key,value in custom.items(): obj[key]=value
        return obj


def basis(tangent, inward):
    return (tangent[0], tangent[1], inward[0], inward[1])


def world_point(center, tangent, inward, x, y, z):
    return (center[0]+tangent[0]*x+inward[0]*y,
            center[1]+tangent[1]*x+inward[1]*y,z)


def add_shop(shop_id, floor_code, center, tangent, inward, base_z, width, depth, height, col):
    b=basis(tangent,inward); g=MeshBuilder('Shop '+shop_id,col,floor_code); g.origin=center
    half=width/2; dep=depth/2; z=base_z
    # Independent floor slab, rear/side returns, and structural facade piers.
    g.box((0,0,z+0.08),(width,depth,0.16),M['limestone_light'],b)
    wall=0.22
    # Storefronts are glazed on both the courtyard and exterior elevations.
    g.box((-half+wall/2,0,z+height/2),(wall,depth,height),M['limestone_light'],b)
    g.box((half-wall/2,0,z+height/2),(wall,depth,height),M['limestone_light'],b)
    front_y=dep-0.08
    back_y=-dep+0.08
    # Glazed shopfront with a central entry and dark mullions.
    glass_bottom=z+0.48; glass_top=z+2.82
    g.box((0,front_y,glass_bottom+(glass_top-glass_bottom)/2),(width-0.72,0.08,glass_top-glass_bottom),M['glass'],b)
    for x in (-half+0.35,-1.25,0.0,1.25,half-0.35):
        if abs(x)<half-0.3:
            g.box((x,front_y+0.05,(glass_bottom+glass_top)/2),(0.055,0.09,glass_top-glass_bottom),M['dark_frame'],b)
            g.box((x,back_y-0.05,(glass_bottom+glass_top)/2),(0.055,0.09,glass_top-glass_bottom),M['dark_frame'],b)
    g.box((0,back_y,glass_bottom+(glass_top-glass_bottom)/2),(width-0.72,0.08,glass_top-glass_bottom),M['glass'],b)
    g.box((0,back_y-0.10,z+1.55),(0.82,0.09,2.02),M['glass'],b)
    # Door leaf and threshold, deliberately generic rather than merchant-specific.
    g.box((0,front_y+0.12,z+1.55),(0.82,0.09,2.02),M['glass'],b)
    g.box((0,front_y+0.18,z+0.52),(0.12,0.035,0.07),M['dark_frame'],b)
    # Fascia band, parapet and slim stone course.
    g.box((0,front_y,z+3.12),(width-0.18,0.22,0.48),M['dark_frame'],b)
    g.box((0,back_y,z+3.12),(width-0.18,0.22,0.48),M['dark_frame'],b)
    g.box((0,front_y-0.01,z+3.43),(width+0.02,0.30,0.10),M['gold'],b)
    g.box((0,back_y+0.01,z+3.43),(width+0.02,0.30,0.10),M['gold'],b)
    g.box((0,front_y,z+3.77),(width,0.30,0.34),M['limestone_light'],b)
    # Flat canopy with alternating forest-green / warm-cream stripes and scalloped-looking fascia blocks.
    strip_count=10; stripe_w=(width+0.34)/strip_count
    awning_y=dep+0.50
    for i in range(strip_count):
        x=-width/2-0.17+stripe_w*(i+0.5)
        smat=M['green'] if i%2==0 else M['awning_cream']
        g.box((x,dep+0.15,z+2.88),(stripe_w+0.015,0.78,0.10),smat,b)
        g.box((x,awning_y,z+2.72),(stripe_w+0.015,0.10,0.25),smat,b)
    # Roof edge slab (first-floor shop roofs carry solar panels later).
    g.box((0,0,z+height-0.05),(width+0.26,depth+0.26,0.20),M['roof'],b)
    obj=g.finish('SHOP_'+shop_id,custom={'floorCode':floor_code,'shopId':shop_id,'selectable':True,'sourceLabel':'Floor-plan shop label'})
    # Embedded shop sign text is joined into the independently selectable shop mesh.
    text_curve=bpy.data.curves.new('tmp shop sign','FONT'); text_curve.body=shop_id; text_curve.size=0.36; text_curve.align_x='CENTER'; text_curve.align_y='CENTER'; text_curve.extrude=0.004
    text_obj=bpy.data.objects.new('tmp shop sign',text_curve); col.objects.link(text_obj)
    tx,ty=tangent; nx,ny=inward
    orient=Matrix(((tx,0,nx),(ty,0,ny),(0,1,0))).to_4x4()
    text_obj.matrix_world=orient
    text_obj.location=world_point(center,tangent,inward,0,front_y+0.13,z+3.12)
    text_obj.data.materials.append(M['awning_cream'])
    bpy.ops.object.select_all(action='DESELECT'); text_obj.select_set(True); bpy.context.view_layer.objects.active=text_obj
    bpy.ops.object.convert(target='MESH')
    text_mesh=bpy.context.object
    bpy.ops.object.select_all(action='DESELECT'); obj.select_set(True); text_mesh.select_set(True); bpy.context.view_layer.objects.active=obj
    bpy.ops.object.join()
    obj=bpy.context.object; obj.name='SHOP_'+shop_id; obj['floorCode']=floor_code; obj['shopId']=shop_id; obj['selectable']=True; obj['sourceLabel']='Floor-plan shop label'
    # Storey-level display counter / shelving reads through the glazing but remains low-poly.
    fixtures=MeshBuilder('Fixture '+shop_id,col,floor_code); fixtures.origin=center
    for x in (-1.3,1.3):
        fixtures.box((x,0.6,z+0.70),(0.42,2.2,1.10),M['seat_wood'],b)
        fixtures.box((x,0.6,z+1.32),(0.48,2.24,0.08),M['gold'],b)
    fixtures.box((0,-0.45,z+0.62),(2.0,0.65,0.95),M['seat_wood'],b)
    fixtures.finish('Retail_fixtures_'+shop_id,{'floorCode':floor_code,'shopId':shop_id,'decorative':True})
    return obj


def add_beam(builder, p1, p2, radius, mat, segments=8):
    a=Vector(p1); b=Vector(p2); d=b-a
    if d.length < 1e-5: return
    # Use a short oriented box for reliable GLB interoperability and lower polygon count.
    mid=(a+b)*0.5
    direction=d.normalized()
    # Generic vertical / horizontal beam using cylinder aligned through mesh vertices.
    q=direction.to_track_quat('Z','Y')
    g=builder
    # Axis-aligned special cases use a slim box to avoid bevel modifiers.
    if abs(direction.z) > .98:
        g.cylinder(tuple(mid),radius,d.length,mat,segments)
    elif abs(direction.x) > .98:
        g.box(tuple(mid),(d.length,radius*2,radius*2),mat)
    elif abs(direction.y) > .98:
        g.box(tuple(mid),(radius*2,d.length,radius*2),mat)
    else:
        # Diagonal supports as rotated box verts.
        side=Vector((-direction.y,direction.x,0)).normalized()*radius
        up=Vector((0,0,radius))
        pts=[a-side-up,a+side-up,b+side+up,b-side+up]
        start=len(g.vertices);g.vertices.extend([tuple(p) for p in pts]);mi=g._material_id(mat);g.faces.append((start,start+1,start+2,start+3));g.face_materials.append(mi)


def add_palm(builder, x, y, ground=0.0, height=5.0, seed=0):
    # Layered faceted trunk and radial fronds; intentionally lightweight.
    builder.cylinder((x,y,ground+height*0.32),0.20,height*0.66,M['trunk'],9)
    top=ground+height*0.67
    for ring in range(3):
        z=top+ring*0.10
        for j in range(9):
            angle=2*PI*j/9 + ring*0.20 + seed*0.73
            length=height*(0.33 if j%3 else 0.40)
            p0=Vector((x,y,z)); p1=Vector((x+math.cos(angle)*length,y+math.sin(angle)*length,top+height*(0.04 if j%2 else -0.09)))
            side=Vector((-math.sin(angle),math.cos(angle),0))*0.10
            mid=(p0+p1)*0.5
            # Broad tapered spear-shaped leaf blade.
            start=len(builder.vertices);builder.vertices.extend([tuple(p0),tuple(mid+side),tuple(p1),tuple(mid-side)])
            mi=builder._material_id(M['leaf_light'] if (j+ring)%4==0 else M['leaf'])
            builder.faces.append((start,start+1,start+2));builder.face_materials.append(mi)
            builder.faces.append((start,start+2,start+3));builder.face_materials.append(mi)


def add_bench(builder, center, angle=0):
    x,y=center; b=(math.cos(angle),math.sin(angle),-math.sin(angle),math.cos(angle))
    builder.box((x,y,0.48),(1.75,0.48,0.12),M['seat_wood'],b)
    builder.box((x,y-0.30,0.79),(1.75,0.10,0.60),M['seat_wood'],b)
    for dx in (-0.65,0.65): builder.box((x+math.cos(angle)*dx,y+math.sin(angle)*dx,0.24),(0.10,0.10,0.48),M['metal'],b)


def add_car(builder, x, y, angle=0.0, color='dark_frame'):
    b=(math.cos(angle),math.sin(angle),-math.sin(angle),math.cos(angle));
    builder.box((x,y,0.48),(3.9,1.78,0.78),M['metal'],b)
    builder.box((x,y,0.91),(2.25,1.48,0.70),M['glass'],b)
    builder.box((x,y,0.50),(3.95,1.83,0.16),M[color],b)
    for dx in (-1.25,1.25):
        for dy in (-0.82,0.82): builder.cylinder((x+math.cos(angle)*dx-math.sin(angle)*dy,y+math.sin(angle)*dx+math.cos(angle)*dy,0.26),0.29,0.15,M['sign_dark'],10,b)


def add_stairs(builder, x, y, heading=0.0, floor_code='GF'):
    b=(math.cos(heading),math.sin(heading),-math.sin(heading),math.cos(heading))
    for i in range(13):
        h=0.24*(i+1); yy=(i-6)*0.37
        builder.box((x,y+math.sin(heading)*yy,0.12+h/2),(2.8,0.42,h),M['concrete'],b)
    add_beam(builder,(x-1.3,y-2.45,2.8),(x-1.3,y+2.45,0.8),0.055,M['metal'])
    add_beam(builder,(x+1.3,y-2.45,2.8),(x+1.3,y+2.45,0.8),0.055,M['metal'])


def create_site_and_common(shop_rows):
    context=collection('Organic Market | Site, courtyard and approach')
    site=MeshBuilder('Site and landscape',context)
    site.box((0,0,-0.40),(100,82,0.50),M['grass'])
    # Access roads and painted lane markings around the shopping centre.
    site.box((0,31,-0.06),(84,13,0.12),M['road'])
    site.box((36,-2,-0.05),(12,67,0.12),M['road'])
    for x in range(-39,40,8): site.box((x,31,0.02),(3.0,0.12,0.02),M['road_mark'])
    for y in range(-30,29,8): site.box((36,y,0.02),(0.12,3.0,0.02),M['road_mark'])
    # North visitor parking row and access apron.
    site.box((0,23.6,0.02),(49,7.0,0.10),M['paver'])
    for i in range(18):
        x=-21.5+i*2.55
        site.box((x,23.6,0.09),(0.035,6.2,0.015),M['white'])
    # Building frontage promenade and courtyard are distinct from the selectable units.
    site.box((0,8.2,0.14),(36,5.0,0.22),M['paver_light'])
    site.box((16.5,-5.6,0.14),(5.2,34.0,0.22),M['paver_light'])
    # Triangular pedestrian courtyard paved polygon and surrounding landscape beds.
    courtyard=[(-14.0,7.7),(11.8,7.7),(11.8,-18.6),(-2.8,-10.8)]
    site.polygon_prism(courtyard,0.08,0.18,M['paver_light'])
    # Pebble / paver inlay bands (simple long strips, not a texture).
    for i in range(11):
        yy=-8.0+i*1.45
        site.box((-0.7,yy,0.20),(20.5,0.045,0.02),M['paver'],(0.96,0.28,-0.28,0.96))
    # Courtyard planted islands, bench and community seating.
    beds=[((-5.0,2.0),2.3),((2.5,2.0),2.0),((-2.5,-5.4),2.0),((6.8,-5.0),1.7),((-8.2,-5.8),1.6)]
    for (x,y),r in beds:
        site.cylinder((x,y,0.26),r,0.38,M['limestone_light'],12)
        site.cylinder((x,y,0.47),r-0.22,0.08,M['soil'],12)
        for k in range(3):
            a=2*PI*k/3
            site.sphere((x+math.cos(a)*r*0.36,y+math.sin(a)*r*0.36,0.95),(0.55,0.55,0.95),M['leaf'],8,5)
    for x,y,angle in [(-10,4,0.1),(-2,5,-0.1),(5,4,0.2),(-7,-8,0.8),(5,-10,0.4)]: add_bench(site,(x,y),angle)
    # Plan monument (20 ft square = approx. 6.1 m) interpreted as a sculptural plinth.
    site.box((1.5,-1.4,0.46),(6.1,6.1,0.52),M['limestone'],None)
    site.box((1.5,-1.4,0.88),(3.2,3.2,0.32),M['green'])
    site.box((1.5,-1.4,2.25),(0.95,0.95,2.45),M['gold'])
    site.sphere((1.5,-1.4,3.75),(0.72,0.72,0.72),M['limestone_light'],12,7)
    # Main entrance arch on the east side; four piers and curved masonry ring.
    for yy in (-4.0,2.2): site.box((24.1,yy,2.3),(0.70,0.85,4.6),M['limestone_light'])
    site.box((24.1,-0.9,4.3),(0.82,7.6,0.50),M['limestone'])
    site.box((24.1,-0.9,4.62),(0.92,7.6,0.14),M['gold'])
    # Arch sweep is a faceted extruded semicircle through the entrance face.
    pts=[]
    for i in range(17):
        a=PI*i/16
        pts.append((-0.9+3.0*math.cos(a),4.55+2.65*math.sin(a)))
    for p0,p1 in zip(pts,pts[1:]):
        add_beam(site,(24.15,p0[0],p0[1]),(24.15,p1[0],p1[1]),0.16,M['limestone_light'])
    # Organic Market portal sign, inset on the outward-facing east elevation.
    site.box((24.56,-0.9,3.65),(0.08,4.3,0.62),M['green'])
    # Small reflecting fountain outside, visible in the aerial source render.
    site.cylinder((31.5,-29.0,0.24),3.8,0.38,M['limestone_light'],24)
    site.cylinder((31.5,-29.0,0.48),3.35,0.08,M['water'],24)
    for a in (0,2*PI/3,4*PI/3):
        site.cylinder((31.5+math.cos(a)*1.0,-29+math.sin(a)*1.0,0.95),0.055,1.0,M['water'],8)
    # Palm groves, planter edging, street lights, and conceptual context only.
    for i,(x,y) in enumerate([(-25,25),(-18,25),(-9,25),(0,25),(9,25),(18,25),(28,20),(31,11),(31,2),(31,-10),(27,-22),(-23,14),(-25,4),(-21,-8),(-13,-20),(2,12),(10,2),(8,-12)]):
        add_palm(site,x,y,0.0,4.8+(i%3)*0.45,i)
    for x,y in [(-29,27),(-17,27),(-5,27),(7,27),(19,27),(30,17),(30,5),(30,-8),(25,-21),(-23,-16)]:
        site.box((x,y,0.12),(0.42,0.42,0.24),M['stone_shadow'])
        site.cylinder((x,y,2.4),0.06,4.2,M['metal'],8)
        site.sphere((x,y,4.56),(0.20,0.20,0.16),M['warm_light'],8,4)
    # Light site context, no dense crowd/vehicle meshes.
    for x,y,ang in [(-16,27,0),(-8,27,0),(0,27,0),(8,27,0),(30,12,PI/2),(30,-16,PI/2)]:
        add_car(site,x,y,ang,'dark_frame')
    # One accessibility/entrance canopy and small landscaped borders.
    site.box((21.4,-0.9,2.95),(5.0,6.8,0.18),M['roof'])
    site.finish('Site_context_and_courtyard')

    # Storey-specific structure: shared arcades, balcony walkways and balustrades.
    for floor,z,code in [('Ground',0.02,'GF'),('First',4.52,'FF')]:
        c=collection('Organic Market | '+floor+' floor common architecture')
        common=MeshBuilder(floor+' floor common architecture',c,code)
        # Courtyard and wing promenade edges, aligned to main plan bands.
        common.box((0,10.15,z+0.14),(38.8,3.0,0.24),M['paver_light'])
        common.box((14.0,-5.2,z+0.14),(3.1,31.0,0.24),M['paver_light'])
        # First-floor balcony railings along all three wings.
        if code=='FF':
            for x in range(-19,17,2):
                add_beam(common,(x,8.72,z+0.25),(x,8.72,z+1.2),0.045,M['metal'])
            add_beam(common,(-20,8.72,z+1.2),(17,8.72,z+1.2),0.055,M['metal'])
            for y in range(-19,9,2):
                add_beam(common,(12.25,y,z+0.25),(12.25,y,z+1.2),0.045,M['metal'])
            add_beam(common,(12.25,-20,z+1.2),(12.25,10,z+1.2),0.055,M['metal'])
            # Diagonal balcony edge.
            for i in range(15):
                t=i/14; x=-14.0+12.0*t; y=-13.0+20.0*t
                add_beam(common,(x,y,z+0.2),(x,y,z+1.15),0.04,M['metal'])
            add_beam(common,(-14,-13,z+1.15),(-2,7,z+1.15),0.055,M['metal'])
        common.finish(f'{floor}_floor_promende_and_railings',{'floorCode':code,'architecturalCommonArea':True})
    # Stair flights are exposed to the courtyard, following source plan stair marks.
    stairs=MeshBuilder('Courtyard stairs',collection('Organic Market | Ground floor common architecture'),'GF')
    add_stairs(stairs,-12.0,4.0,0.0)
    add_stairs(stairs,10.7,-12.0,PI/2)
    stairs.finish('Courtyard_stairs',{'floorCode':'GF','architecturalCommonArea':True})


def create_roof_and_solar():
    col=collection('Organic Market | Roof and solar')
    roof=MeshBuilder('Roof and solar arrays',col,'FF')
    # Continuous cap strips align the separate upper-floor shops into one readable roofscape.
    roof.box((-1.5,16.55,9.0),(44,0.45,0.42),M['limestone_light'])
    roof.box((24.05,-5.3,9.0),(0.45,39,0.42),M['limestone_light'])
    # Per-unit compact rooftop PV panels, consistent with the supplied exterior renders.
    for i in range(14):
        x=-19.0+i*2.85
        roof.box((x,17.2,9.24),(2.3,1.35,0.10),M['solar'],(1,0,0,1))
        # Subtle grid cell mullions, not a fine texture.
        for dx in (-0.55,0,0.55): roof.box((x+dx,17.2,9.30),(0.018,1.27,0.018),M['metal'])
        roof.box((x,17.2,9.30),(2.25,0.018,0.018),M['metal'])
    for i in range(8):
        y=13.0-i*4.0
        roof.box((25.1,y,9.24),(1.3,2.0,0.10),M['solar'])
    roof.finish('Upper_roof_caps_and_solar_panels',{'floorCode':'FF','architecturalCommonArea':True})


def build_shops():
    rows=[]
    ground_col=collection('Organic Market | Ground floor selectable shops')
    first_col=collection('Organic Market | First floor selectable shops')
    width=15.5*FT; depth=25*FT
    for floor,code,z,height,target in [('Ground','GF',0.02,4.25,ground_col),('First','FF',4.52,4.20,first_col)]:
        entries=[]
        # G/F-01 through -08: north wing, all fronting the internal promenade.
        for i in range(8):
            center=(-18.0+i*4.75,16.3); tangent=(1.0,0.0); inward=(0.0,-1.0)
            entries.append((i+1,center,tangent,inward))
        # G/F-09 through -11 before the entrance foyer, and -12 through -16 after it.
        vertical_y=[11.5,6.75,2.0,-5.2,-9.95,-14.7,-19.45,-24.2]
        for j,y in enumerate(vertical_y):
            entries.append((9+j,(20.0,y),(0.0,-1.0),(-1.0,0.0)))
        # G/F-17 through -23 on the angled southwest wing, numbering from the low end.
        tx,ty=(-0.49,0.872); nx,ny=(0.872,0.49)
        for j in range(7):
            center=(-5.4-4.7*j*0.49,-17.0+4.7*j*0.872)
            entries.append((17+j,center,(tx,ty),(nx,ny)))
        assert len(entries)==23
        for n,center,tangent,inward in entries:
            shop_id=f'{"G" if code=="GF" else "F"}-{n:02d}'
            obj=add_shop(shop_id,code,center,tangent,inward,z,width,depth,height,target)
            rows.append({'shop_id':shop_id,'floor_code':code,'floor_name':floor+' Floor','object_name':obj.name,
                         'typical_plan_frontage_ft':15.5,'typical_plan_depth_ft':25.0,
                         'dimensions_status':'nominal plan label; verify unit schedule association before engineering use'})
    return rows


def configure_scene(render_scale):
    scene=bpy.context.scene
    scene.render.engine='CYCLES'
    scene.cycles.samples=20
    scene.cycles.use_denoising=True
    scene.render.resolution_x=1600
    scene.render.resolution_y=1050
    scene.render.resolution_percentage=render_scale
    scene.render.image_settings.file_format='PNG'
    scene.render.image_settings.color_mode='RGBA'
    scene.view_settings.view_transform='AgX'
    scene.world.color=(0.20,0.23,0.24)
    scene.world.use_nodes=True
    background=scene.world.node_tree.nodes.get('Background')
    background.inputs['Color'].default_value=(0.52,0.61,0.66,1.0)
    background.inputs['Strength'].default_value=0.65
    scene.view_settings.exposure=0.5
    scene.render.film_transparent=False
    scene.camera=None


def look_at(obj, target):
    direction=Vector(target)-obj.location
    obj.rotation_euler=direction.to_track_quat('-Z','Y').to_euler()


def camera(name, location, target, lens=45):
    data=bpy.data.cameras.new(name); obj=bpy.data.objects.new(name,data); collection('OM | Render rigs').objects.link(obj)
    obj.location=location; look_at(obj,target); data.lens=lens; return obj


def add_render_lights(evening=False):
    col=collection('OM | Render rigs')
    def area(name,loc,target,power,size,color):
        data=bpy.data.lights.new(name,'AREA');data.energy=power;data.shape='DISK';data.size=size;data.color=color
        obj=bpy.data.objects.new(name,data);col.objects.link(obj);obj.location=loc;look_at(obj,target);return obj
    area('Key | warm sunset',(8,-34,48),(0,0,0),4200,32,(1.0,.78,.55) if evening else (1.0,.91,.78))
    area('Fill | sky',(-32,8,38),(0,0,2),3000,30,(.60,.75,1.0))
    area('Rim | courtyard',(12,20,28),(0,0,0),2300,22,(1.0,.80,.57) if evening else (.78,.88,1.0))
    sun_data=bpy.data.lights.new('Sun | broad daylight','SUN');sun_data.energy=2.0;sun_data.angle=math.radians(18)
    sun_obj=bpy.data.objects.new('Sun | broad daylight',sun_data);col.objects.link(sun_obj);sun_obj.location=(35,-40,55);look_at(sun_obj,(0,0,0))
    if evening:
        for x in (-12,-5,2,9,16):
            data=bpy.data.lights.new('Shopfront glow','AREA');data.energy=180;data.shape='RECTANGLE';data.size=5;data.size_y=2;data.color=(1.0,.55,.25)
            obj=bpy.data.objects.new('Shopfront glow',data);col.objects.link(obj);obj.location=(x,8.0,3.0);look_at(obj,(x,12,2.0))


def render_previews(output, render_scale):
    scene=bpy.context.scene
    configure_scene(render_scale)
    for obj in list(bpy.data.objects):
        if obj.type in {'CAMERA','LIGHT'}:
            bpy.data.objects.remove(obj,do_unlink=True)
    renders=output/'previews';renders.mkdir(parents=True,exist_ok=True)
    rigs=[
        ('01-birds-eye.png',(44,-45,62),(0,0,2.4),52,None),
        ('02-front-exterior.png',(4,-10,15),(0,11,4.4),48,None),
        ('03-side-exterior.png',(-32,-24,14),(-12,-12,4.4),49,None),
        ('04-interior-courtyard.png',(18,-26,19),(0,-2,2.4),42,None),
    ]
    # Floor-isolation renders hide the opposite shop collection and its tagged common geometry.
    floor_collections={c.name:c for c in bpy.data.collections if c.name in ('Organic Market | Ground floor selectable shops','Organic Market | First floor selectable shops')}
    for filename,loc,target,lens,only_floor in rigs:
        for c in floor_collections.values(): c.hide_render=False
        scene.camera=camera('Preview camera',loc,target,lens)
        scene.render.filepath=str(renders/filename)
        bpy.ops.render.render(write_still=True)
        # Remove camera to keep source scene free of duplicate rigs.
        bpy.data.objects.remove(scene.camera,do_unlink=True); scene.camera=None
    for code,filename in [('GF','05-ground-floor-isolated.png'),('FF','06-first-floor-isolated.png')]:
        ground=floor_collections['Organic Market | Ground floor selectable shops']
        first=floor_collections['Organic Market | First floor selectable shops']
        ground.hide_render=(code!='GF');first.hide_render=(code!='FF')
        for c in bpy.data.collections:
            if 'Ground floor common architecture' in c.name: c.hide_render=(code!='GF')
            if 'First floor common architecture' in c.name or 'Roof and solar' in c.name: c.hide_render=(code!='FF')
        scene.camera=camera('Floor isolated camera',(39,-36,48),(0,0,2),52)
        scene.render.filepath=str(renders/filename);bpy.ops.render.render(write_still=True)
        bpy.data.objects.remove(scene.camera,do_unlink=True);scene.camera=None
    # Restore all visibility; evening preview adds warm local lighting without changing GLB materials.
    for c in bpy.data.collections: c.hide_render=False
    add_render_lights(True)
    scene.world.color=(0.055,0.065,0.09)
    scene.camera=camera('Evening preview camera',(4,-10,15),(0,11,4.4),46)
    scene.render.filepath=str(renders/'07-evening-appearance.png');bpy.ops.render.render(write_still=True)
    bpy.data.objects.remove(scene.camera,do_unlink=True);scene.camera=None
    for obj in list(bpy.data.objects):
        if obj.name.startswith(('Key |','Fill |','Rim |','Shopfront glow')):
            bpy.data.objects.remove(obj,do_unlink=True)
    # Avoid saving preview-only lighting/camera into the editable asset.
    for c in bpy.data.collections:
        for obj in list(c.objects):
            if obj.type in {'CAMERA','LIGHT'}: bpy.data.objects.remove(obj,do_unlink=True)
    return renders


def export_glb(path):
    bpy.ops.object.select_all(action='SELECT')
    # Render cameras/lights are removed before export; all geometry is self-contained.
    bpy.ops.export_scene.gltf(filepath=str(path),export_format='GLB',use_selection=True,
        export_apply=True,export_yup=True,export_extras=True,export_cameras=False,export_lights=False,
        export_materials='EXPORT',export_image_format='AUTO',export_keep_originals=False,
        export_draco_mesh_compression_enable=False,
        export_nla_strips=False,export_animations=False)


def gltf_metrics(path):
    with path.open('rb') as handle:
        header=handle.read(12)
        if len(header)!=12 or header[:4]!=b'glTF': raise RuntimeError('Exported GLB header is invalid.')
        json_length=int.from_bytes(handle.read(4),'little')
        json_type=int.from_bytes(handle.read(4),'little')
        if json_type!=0x4E4F534A: raise RuntimeError('Exported GLB JSON chunk is missing.')
        document=json.loads(handle.read(json_length).decode('utf-8').rstrip(' \t\r\n\0'))
    accessors=document.get('accessors',[])
    primitives=[primitive for mesh in document.get('meshes',[]) for primitive in mesh.get('primitives',[])]
    triangles=0
    for primitive in primitives:
        accessor_index=primitive.get('indices')
        if accessor_index is not None:
            triangles+=int(accessors[accessor_index].get('count',0))//3
        else:
            position=primitive.get('attributes',{}).get('POSITION')
            if position is not None: triangles+=int(accessors[position].get('count',0))//3
    return {'gltf_nodes':len(document.get('nodes',[])),'gltf_meshes':len(document.get('meshes',[])),
            'gltf_primitives':len(primitives),'estimated_draw_calls':len(primitives),
            'material_count':len(document.get('materials',[])),'triangle_count':triangles,
            'embedded_image_count':len(document.get('images',[])),'external_resource_uris':sum(
                1 for image in document.get('images',[]) if image.get('uri','').startswith(('http:','https:')))}


def manifest(shop_rows, output):
    by_floor={code:[row for row in shop_rows if row['floor_code']==code] for code in ('GF','FF')}
    docs={
        'project':'Organic Market, Shalimar Smart City',
        'model_status':'Phase 4 draft; approximate visual reconstruction, not a measured survey or construction model',
        'units':'Blender meters; nominal 1 Blender unit = 1 meter',
        'floors':[{'code':'GF','name':'Ground Floor','shop_count':len(by_floor['GF'])},{'code':'FF','name':'First Floor','shop_count':len(by_floor['FF'])}],
        'selectable_object_count':len(shop_rows),
        'shops':shop_rows,
        'shop_id_note':'IDs follow the plan labels G-01..G-23 and F-01..F-23. IDs are stable within this generated asset. They do not assert an ERP property relationship or that a physical space is separately saleable.',
    }
    (output/'shop-object-manifest.json').write_text(json.dumps(docs,indent=2),encoding='utf-8')
    (output/'floor-metadata.json').write_text(json.dumps({'floors':docs['floors'],'gltf_extras_contract':{'custom_property':'floorCode','codes':['GF','FF'],'selectable_shop_properties':['shopId','selectable']},'floor_isolation_note':'Every shop and every floor-specific common element has explicit floorCode metadata. Site landscaping and shared entrance context are intentionally untagged and remain visible.'},indent=2),encoding='utf-8')


def main():
    args=arguments(); output=Path(args.output_dir).resolve();output.mkdir(parents=True,exist_ok=True)
    reset_scene();make_materials()
    rows=build_shops()
    create_site_and_common(rows)
    create_roof_and_solar()
    configure_scene(args.render_scale)
    add_render_lights(False)
    scene=bpy.context.scene
    scene.camera=camera('Model review camera',(44,-45,62),(0,0,2.4),52)
    # Stable project-level glTF metadata without ERP identity.
    scene['project']='Organic Market'
    scene['phase']='4-draft'
    scene['erpMapping']='not_assigned'
    manifest(rows,output)
    blend_path=output/'organic-market.blend'
    bpy.ops.wm.save_as_mainfile(filepath=str(blend_path))
    glb_path=output/'organic-market.glb'
    export_glb(glb_path)
    if not args.skip_renders:
        render_previews(output,args.render_scale)
        # Reopen the authoritative model and save again; preview operations cannot alter its output.
        bpy.ops.wm.open_mainfile(filepath=str(blend_path))
    geometry=[obj.data for obj in bpy.data.objects if obj.type=='MESH']
    glb_stats=gltf_metrics(glb_path)
    metrics={'blend_bytes':blend_path.stat().st_size,'glb_bytes':glb_path.stat().st_size,
             'shop_objects':len(rows),'floors':{'GF':23,'FF':23},
             'blender':bpy.app.version_string,'blender_mesh_object_count':len(geometry),
             'polygon_count':sum(len(mesh.polygons) for mesh in geometry),
             'triangles_in_editable_blend':sum(max(0,len(poly.vertices)-2) for mesh in geometry for poly in mesh.polygons),
             'texture_bytes':0 if glb_stats['embedded_image_count']==0 else None,
             **glb_stats}
    (output/'build-metrics.json').write_text(json.dumps(metrics,indent=2),encoding='utf-8')
    print('ORGANIC_MARKET_BUILD_METRICS='+json.dumps(metrics))


if __name__=='__main__':
    main()
