import fs from 'node:fs';
import path from 'node:path';
import zlib from 'node:zlib';

const EPOCH_DOS_DATE = ((2020 - 1980) << 9) | (1 << 5) | 1;
const EPOCH_DOS_TIME = 0;
const TEXT_EXTENSION = /\.(?:php|js|mjs|ts|tsx|html|css|json|md|xml|svg|txt|yml|yaml|sql|dist)$/i;

export function walk(base, prefix = '', ignoredDirectories = new Set()) {
  if (!fs.existsSync(base)) throw new Error(`Required directory is missing: ${base}`);
  const result = [];
  for (const name of fs.readdirSync(base).sort()) {
    // Skip tool-generated directories before lstat(): npm executable links are symlinks.
    if (ignoredDirectories.has(name)) continue;
    const full = path.join(base, name);
    const relative = prefix ? `${prefix}/${name}` : name;
    const info = fs.lstatSync(full);
    if (info.isSymbolicLink()) throw new Error(`Release refuses symlink: ${relative}`);
    if (info.isDirectory()) result.push(...walk(full, relative, ignoredDirectories));
    else if (info.isFile()) result.push({ source: full, name: relative });
    else throw new Error(`Unsupported filesystem node: ${relative}`);
  }
  return result;
}

function validName(name) {
  if (name.startsWith('/') || name.includes('\\') || name.includes('\0') || name.split('/').includes('..') || name.split('/').includes('') || /^[a-z]:/i.test(name)) {
    throw new Error(`Unsafe ZIP entry: ${name}`);
  }
}

const crcTable = new Uint32Array(256);
for (let n = 0; n < 256; n++) {
  let c = n;
  for (let k = 0; k < 8; k++) c = c & 1 ? 0xedb88320 ^ (c >>> 1) : c >>> 1;
  crcTable[n] = c >>> 0;
}
export function crc32(data) {
  let crc = 0xffffffff;
  for (const byte of data) crc = crcTable[(crc ^ byte) & 0xff] ^ (crc >>> 8);
  return (crc ^ 0xffffffff) >>> 0;
}

function payload(entry) {
  if (entry.data !== undefined) return Buffer.isBuffer(entry.data) ? entry.data : Buffer.from(entry.data);
  if (!entry.source) throw new Error(`Missing file content: ${entry.name}`);
  const info = fs.lstatSync(entry.source);
  if (!info.isFile() || info.isSymbolicLink()) throw new Error(`ZIP source is not a regular file: ${entry.source}`);
  let data = fs.readFileSync(entry.source);
  if (TEXT_EXTENSION.test(entry.name)) data = Buffer.from(data.toString('utf8').replace(/\r\n/g, '\n'));
  return data;
}

export function zipEntries(entries, output) {
  const local = []; const central = [];
  let offset = 0;
  const names = new Set();
  for (const entry of [...entries].sort((a,b) => a.name.localeCompare(b.name, 'en'))) {
    validName(entry.name);
    if (names.has(entry.name)) throw new Error(`Duplicate ZIP entry ${entry.name}`);
    names.add(entry.name);
    const input = payload(entry);
    const compressed = zlib.deflateRawSync(input, { level: 9 });
    const name = Buffer.from(entry.name, 'utf8');
    const checksum = crc32(input);
    const header = Buffer.alloc(30);
    header.writeUInt32LE(0x04034b50,0);header.writeUInt16LE(20,4);header.writeUInt16LE(0x800,6);
    header.writeUInt16LE(8,8);header.writeUInt16LE(EPOCH_DOS_TIME,10);header.writeUInt16LE(EPOCH_DOS_DATE,12);
    header.writeUInt32LE(checksum,14);header.writeUInt32LE(compressed.length,18);header.writeUInt32LE(input.length,22);
    header.writeUInt16LE(name.length,26);
    local.push(header,name,compressed);
    const record = Buffer.alloc(46);
    record.writeUInt32LE(0x02014b50,0);record.writeUInt16LE(20,4);record.writeUInt16LE(20,6);
    record.writeUInt16LE(0x800,8);record.writeUInt16LE(8,10);
    record.writeUInt16LE(EPOCH_DOS_TIME,12);record.writeUInt16LE(EPOCH_DOS_DATE,14);
    record.writeUInt32LE(checksum,16);record.writeUInt32LE(compressed.length,20);record.writeUInt32LE(input.length,24);
    record.writeUInt16LE(name.length,28);record.writeUInt32LE(offset,42);
    central.push(record,name);
    offset += header.length + name.length + compressed.length;
  }
  const centralSize = central.reduce((sum,b) => sum+b.length,0);
  const footer = Buffer.alloc(22);
  footer.writeUInt32LE(0x06054b50,0);
  footer.writeUInt16LE(names.size,8);footer.writeUInt16LE(names.size,10);
  footer.writeUInt32LE(centralSize,12);footer.writeUInt32LE(offset,16);
  fs.mkdirSync(path.dirname(output), { recursive:true });
  fs.writeFileSync(output,Buffer.concat([...local,...central,footer]));
  console.log(`ZIP wrote ${output}: ${names.size} files`);
}

export function releaseVersion(root) {
  const pkg = JSON.parse(fs.readFileSync(path.join(root,'package.json'),'utf8'));
  const lock = JSON.parse(fs.readFileSync(path.join(root,'package-lock.json'),'utf8'));
  if (!/^[a-z0-9-]+$/.test(pkg.name) || !/^\d+\.\d+\.\d+$/.test(pkg.version) || pkg.version !== lock.version || pkg.name !== lock.name || pkg.name !== 'veratag-kirby-plugin') {
    throw new Error('package.json name/version differ from the plugin identity or committed lockfile.');
  }
  const composer = JSON.parse(fs.readFileSync(path.join(root,'composer.json'),'utf8'));
  if (Object.hasOwn(composer,'version') || composer.name !== 'kladero/veratag-kirby-plugin' || composer.require.php !== '>=8.4.0 <8.5.0' || composer.require['getkirby/cms'] !== '5.6.2') {
    throw new Error('Root Composer manifest does not match pinned Kirby and PHP metadata.');
  }
  return pkg.version;
}

export function runtimeEntries(root, development = false) {
  const entries = [];
  for (const file of ['index.php','index.js','composer.json','LICENSE','TRADEMARKS.md','THIRD_PARTY_NOTICES.txt']) {
    const source = path.join(root,file);
    if (!fs.existsSync(source)) throw new Error(`Runtime file is missing: ${file}`);
    entries.push({ name: `veratag/${file}`, source });
  }
  for (const dir of ['assets','src/php','bin']) {
    entries.push(...walk(path.join(root,dir)).map(entry => ({ ...entry, name: `veratag/${dir}/${entry.name}` })));
  }
  if (development) {
    entries.push(...walk(path.join(root, 'development/mock-data')).map(entry => ({ ...entry, name: `veratag/development/mock-data/${entry.name}` })));
  }
  return entries;
}

/** Read the ZIP central directory independently of the deterministic serializer. */
export function zipManifest(file) {
  const bytes = fs.readFileSync(file);
  if (bytes.length < 22) throw new Error(`ZIP is too short: ${file}`);
  const footer = bytes.length - 22;
  if (bytes.readUInt32LE(footer) !== 0x06054b50 || bytes.readUInt16LE(footer + 20) !== 0) {
    throw new Error(`ZIP end record is invalid: ${file}`);
  }
  if (bytes.readUInt16LE(footer + 4) !== 0 || bytes.readUInt16LE(footer + 6) !== 0) {
    throw new Error(`Multi-disk ZIP is unsupported: ${file}`);
  }
  const count = bytes.readUInt16LE(footer + 10);
  if (count !== bytes.readUInt16LE(footer + 8)) {
    throw new Error(`ZIP entry count mismatch: ${file}`);
  }
  const start = bytes.readUInt32LE(footer + 16);
  const size = bytes.readUInt32LE(footer + 12);
  if (start + size !== footer) throw new Error(`ZIP central directory bounds mismatch: ${file}`);
  const entries = new Map();
  let offset = start;
  for (let i = 0; i < count; i++) {
    if (offset + 46 > footer || bytes.readUInt32LE(offset) !== 0x02014b50) {
      throw new Error(`Invalid ZIP central entry: ${file}`);
    }
    const length = bytes.readUInt16LE(offset + 28);
    const extra = bytes.readUInt16LE(offset + 30);
    const comment = bytes.readUInt16LE(offset + 32);
    const end = offset + 46 + length + extra + comment;
    if (end > footer) throw new Error(`Truncated ZIP central entry: ${file}`);
    const name = bytes.subarray(offset + 46, offset + 46 + length).toString('utf8');
    validName(name);
    if (!name.startsWith('veratag/') || entries.has(name)) {
      throw new Error(`Unexpected or duplicate ZIP member: ${name}`);
    }
    entries.set(name, [
      bytes.readUInt32LE(offset + 16),
      bytes.readUInt32LE(offset + 24),
      bytes.readUInt32LE(offset + 20),
    ]);
    offset = end;
  }
  if (offset !== footer) throw new Error(`ZIP has trailing central-directory data: ${file}`);
  return entries;
}
