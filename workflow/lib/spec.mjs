// A run's spec: its sections, its tables, and what its citations name.

import fs from 'node:fs';
import path from 'node:path';
import { sh } from './util.mjs';

export const SECTIONS = ['summary', 'grounding', 'acceptance criteria', 'test plan', 'documentation'];

/**
 * The spec's `## ` sections by name, lower case. A heading inside a code
 * fence is not a heading.
 */
export function parseSpec(text) {
  const sections = {};
  let name = null;
  let fenced = false;
  for (const line of text.split('\n')) {
    if (/^\s*```/.test(line)) {
      fenced = !fenced;
    }
    const heading = fenced ? null : /^##\s+(.+?)\s*$/.exec(line);
    if (heading) {
      name = heading[1].toLowerCase();
      sections[name] = [];
    }
    else if (name !== null) {
      sections[name].push(line);
    }
  }
  for (const key of Object.keys(sections)) {
    sections[key] = sections[key].join('\n').trim();
  }
  return sections;
}

/**
 * The rows of the first Markdown table in a section, keyed by its header
 * row in lower case. A cell cannot hold a `|`.
 */
export function table(body) {
  const rows = (body ?? '').split('\n')
    .filter((line) => /^\s*\|/.test(line))
    .map((line) => line.trim().replace(/^\|/, '').replace(/\|$/, '').split('|').map((cell) => cell.trim()));
  if (rows.length < 2) {
    return [];
  }
  const head = rows[0].map((cell) => cell.toLowerCase());
  return rows.slice(1)
    .filter((row) => !row.every((cell) => /^:?-+:?$/.test(cell)))
    .map((row) => Object.fromEntries(head.map((column, at) => [column, row[at] ?? ''])));
}

/**
 * What a cell cites: each `backticked` text in it.
 */
export function citations(cell) {
  return [...(cell ?? '').matchAll(/`([^`]+)`/g)].map((match) => match[1].trim());
}

/**
 * The acceptance criteria: id, the criterion's words, and what verifies it.
 */
export function criteria(sections) {
  return table(sections['acceptance criteria'])
    .map((row) => ({ id: row.id ?? '', text: row.criterion ?? '', verified: row['verified by'] ?? '' }))
    .filter((row) => row.id !== '');
}

/**
 * The documents the spec says the run changes, or why it changes none.
 */
export function documentation(sections) {
  const items = [];
  for (const line of (sections.documentation ?? '').split('\n')) {
    const item = /^\s*[-*]\s+(.+)$/.exec(line);
    if (!item) {
      continue;
    }
    const none = /^none\s*[:—–-]\s*(.*)$/i.exec(item[1]);
    if (none) {
      items.push({ none: none[1].trim() });
      continue;
    }
    const [file] = citations(item[1]);
    items.push({ file: file ?? null, line: item[1] });
  }
  return items;
}

/**
 * Says whether the project holds what a citation names.
 *
 * Two forms. A file, with or without `:line` or `::words the file holds`:
 * `droost-cockpit/src/Domain/Queue.php::next`. And a negative claim,
 * `none: words`: nothing the project tracks outside `exclude` holds the
 * words. A folder is never a citation.
 */
export function resolve(root, cite, exclude = []) {
  const none = /^none:\s*(.+)$/i.exec(cite);
  if (none) {
    const found = sh(root, 'git', [
      'grep', '-I', '-i', '-l', '-F', '-e', none[1], '--', '.',
      ...exclude.map((one) => `:(exclude)${one}`),
    ]);
    if (found.status === 1) {
      return { ok: true, kind: 'none' };
    }
    return { ok: false, kind: 'none', why: `"${none[1]}" is in ${found.out.split('\n')[0] || 'the project'}` };
  }
  const [named, words] = cite.split('::');
  const file = named.replace(/:\d+(-\d+)?$/, '').trim();
  const absolute = path.resolve(root, file);
  if (!absolute.startsWith(path.resolve(root) + path.sep)) {
    return { ok: false, kind: 'file', why: `${file} is outside the project` };
  }
  if (!fs.existsSync(absolute) || !fs.statSync(absolute).isFile()) {
    return { ok: false, kind: 'file', why: `no file ${file}` };
  }
  if (words !== undefined && !fs.readFileSync(absolute, 'utf8').includes(words.trim())) {
    return { ok: false, kind: 'file', why: `${file} does not hold "${words.trim()}"` };
  }
  return { ok: true, kind: 'file', file };
}
