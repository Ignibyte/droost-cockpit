// What git knows about the project: where a run began and what it changed.

import { Refusal, sh, under } from './util.mjs';

export function head(root) {
  const result = sh(root, 'git', ['rev-parse', 'HEAD']);
  if (result.status !== 0) {
    throw new Refusal('This is not a git checkout with a commit, and a run is measured from one.');
  }
  return result.out;
}

/**
 * The files with uncommitted work, apart from those under `apart`.
 */
export function uncommitted(root, apart = []) {
  const result = sh(root, 'git', ['status', '--porcelain', '--untracked-files=all']);
  return result.out.split('\n')
    .filter((line) => line !== '')
    .map((line) => line.replace(/^\s*\S{1,2}\s+/, '').split(' -> ').pop())
    .filter((file) => !under(file, apart));
}

/**
 * Every file that differs from the commit a run began at: committed since,
 * staged, edited, or new and not ignored.
 */
export function changedFiles(root, base) {
  const tracked = sh(root, 'git', ['diff', '--name-only', base]);
  if (tracked.status !== 0) {
    throw new Refusal(`git cannot compare with ${base}: ${tracked.err}`);
  }
  const fresh = sh(root, 'git', ['ls-files', '--others', '--exclude-standard']);
  return [...new Set([...tracked.out.split('\n'), ...fresh.out.split('\n')])].filter((file) => file !== '').sort();
}

export function userName(root) {
  return sh(root, 'git', ['config', 'user.name']).out || 'someone';
}
