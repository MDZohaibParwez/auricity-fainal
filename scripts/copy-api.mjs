// After `vite build`: copy the PHP API into dist/api so dist/ is the complete
// website for auricity.in (upload the contents of dist/ to the domain folder).
import fs from 'fs';
import path from 'path';

const src = path.resolve('api');
const dest = path.resolve('dist/api');
fs.rmSync(dest, { recursive: true, force: true });
fs.cpSync(src, dest, {
  recursive: true,
  filter: (file) => path.basename(file) !== 'config.php', // never ship real secrets
});
console.log('Copied PHP API to dist/api');
