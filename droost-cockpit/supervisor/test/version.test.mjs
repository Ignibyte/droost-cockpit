// The supervisor's version is one number: the one package.json says. The
// workflow's versions_agree reads package.json and the line supervisor.mjs
// says of itself; nothing but this reads the lock file and the version given
// to Codex. No model and no socket.
import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { VERSION } from '../lib/codex.mjs';

const root = path.dirname(path.dirname(fileURLToPath(import.meta.url)));
const read = (file) => fs.readFileSync(path.join(root, file), 'utf8');
const version = JSON.parse(read('package.json')).version;

test('package.json says a version of three numbers', () => {
  assert.match(version, /^\d+\.\d+\.\d+$/);
});

test("the version given to Codex is package.json's", () => {
  assert.equal(VERSION, version);
});

test("the lock file says package.json's version in both its places", () => {
  const lock = JSON.parse(read('package-lock.json'));
  assert.equal(lock.version, version);
  assert.equal(lock.packages[''].version, version);
});

test("the line the supervisor says of itself is package.json's version", () => {
  const said = /supervisor: '(\d+\.\d+\.\d+)'/.exec(read('bin/supervisor.mjs'));
  assert.ok(said, 'supervisor.mjs says a version');
  assert.equal(said[1], version);
});
