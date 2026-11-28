import fs from 'node:fs';
import path from 'node:path';
import {fileURLToPath} from 'node:url';
import {releaseVersion,runtimeEntries,zipEntries} from './package-plugin.mjs';
const root=path.resolve(path.dirname(fileURLToPath(import.meta.url)),'..');
const pkg=JSON.parse(fs.readFileSync(path.join(root,'package.json'),'utf8'));
const version=releaseVersion(root);
zipEntries(runtimeEntries(root),path.join(root,'dist',`${pkg.name}-${version}.zip`));
