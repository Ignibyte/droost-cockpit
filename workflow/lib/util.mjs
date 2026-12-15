// Small things every part of the workflow uses.

import { spawnSync } from 'node:child_process';
import crypto from 'node:crypto';
import fs from 'node:fs';
import path from 'node:path';

/**
 * Something the workflow will not do, and why. The command exits 2.
 */
export class Refusal extends Error {}

/**
 * Runs a program with its arguments (no shell) in the project.
 */
export function sh(root, command, args = []) {
  const result = spawnSync(command, args, { cwd: root, encoding: 'utf8' });
  return {
    status: result.status,
    out: (result.stdout ?? '').trim(),
    err: (result.stderr ?? '').trim(),
  };
}

/**
 * Writes through a temporary file and a rename, so a write that dies leaves
 * what was there before.
 */
export function writeAtomic(file, text) {
  fs.mkdirSync(path.dirname(file), { recursive: true });
  const temporary = `${file}.${process.pid}.tmp`;
  fs.writeFileSync(temporary, text);
  fs.renameSync(temporary, file);
}

export function sha256(text) {
  return crypto.createHash('sha256').update(text).digest('hex');
}

/**
 * Whether a file is one of the paths, or under one that ends with a slash.
 */
export function under(file, paths) {
  return paths.some((one) => file === one || (one.endsWith('/') && file.startsWith(one)));
}

export function now() {
  return new Date().toISOString().replace(/\.\d+Z$/, '+00:00');
}

export function today() {
  return new Date().toISOString().slice(0, 10);
}
