import { mkdir, copyFile } from 'node:fs/promises';
import { existsSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const here = dirname(fileURLToPath(import.meta.url));
const root = resolve(here, '../../..');
const output = resolve(root, 'public/assets/admin/project-map-lab');
if (!process.env.ESBUILD_BINARY_PATH && process.platform === 'win32') {
  const binaries = [
    resolve(here, '../node_modules/@esbuild/win32-x64/bin/esbuild.exe'),
    resolve(here, '../node_modules/@esbuild/win32-x64/esbuild.exe'),
  ];
  const installedBinary = binaries.find((candidate) => existsSync(candidate));
  if (installedBinary) process.env.ESBUILD_BINARY_PATH = installedBinary;
}
const { build } = await import('esbuild');
await mkdir(output, { recursive: true });
await build({
  entryPoints: [resolve(here, '../src/viewer.js')],
  outfile: resolve(output, 'viewer.bundle.js'),
  bundle: true,
  minify: true,
  legalComments: 'none',
  target: ['es2020'],
  format: 'iife',
});
await copyFile(resolve(here, '../src/viewer.css'), resolve(output, 'viewer.css'));
await copyFile(resolve(here, '../node_modules/three/LICENSE'), resolve(output, 'THREE-LICENSE.txt'));
console.log(`Built local Project Map Lab viewer assets in ${output}`);
