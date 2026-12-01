// Generates PNG icons from icon-source/icon.svg (requires ImageMagick `convert`).
import { execFileSync } from 'node:child_process';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = join(dirname(fileURLToPath(import.meta.url)), '..');
const dir = join(root, 'public/icons');
const master = join(root, 'icon-source/icon.svg');
for (const size of [16, 32, 48, 128, 192, 512]) {
  execFileSync('convert', ['-background', 'none', '-density', '384', master, '-resize', `${size}x${size}`, join(dir, `icon${size}.png`)]);
}
console.log('icons generated');
