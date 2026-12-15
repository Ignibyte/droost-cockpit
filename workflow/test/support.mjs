// A small project of its own for each test: a git checkout with levers, a
// ready ticket, a source file, a test file and a document.

import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { loadConfig } from '../lib/config.mjs';

const LEVERS = `export default {
  mode: 'interactive',
  holds: ['plan'],
  tickets: { dir: 'workflow/tickets', prefix: 'TICKET' },
  specs: 'workflow/specs',
  state: 'workflow/state',
  phases: {
    plan: ['spec_shape', 'docs_declared', 'plan_grounded', 'plan_wrote_no_code'],
    code: ['criteria_as_approved', 'lint'],
    test: ['criteria_as_approved', 'suite', 'tests_changed', 'criteria_verified'],
    document: ['docs_changed', 'realized', 'versions_agree', 'criteria_verified', 'lint', 'suite'],
  },
  gates: {
    lint: { run: 'test ! -f src/broken', when: ['src/'] },
    suite: { run: 'test -f tests/app.test', when: ['src/', 'tests/'] },
  },
  tests: ['tests/'],
  pairs: [{ name: 'the app', source: ['src/'], tests: ['tests/'] }],
  versions: [
    { file: 'README.md', match: /version (\\d+\\.\\d+\\.\\d+)/ },
    { file: 'src/app.txt', match: /VERSION=(\\d+\\.\\d+\\.\\d+)/ },
  ],
};
`;

export const SPEC = `# TICKET-1: A thing

## Summary

A thing is wanted.

## Grounding

| Asked | Found | Evidence |
|---|---|---|
| where is the app? | one file | \`src/app.txt::VERSION\` |
| is there a widget already? | nothing | \`none: widgetry\` |

## Acceptance criteria

| ID | Criterion | Verified by |
|---|---|---|
| AC-1 | The app says hello | |
| AC-2 | The app looks right in a browser | |

## Test plan

One test in tests/app.test.

## Documentation

- \`README.md\`: says the app says hello
`;

export function git(root, ...args) {
  return execFileSync('git', args, { cwd: root, encoding: 'utf8' }).trim();
}

export function write(root, file, text) {
  fs.mkdirSync(path.dirname(path.join(root, file)), { recursive: true });
  fs.writeFileSync(path.join(root, file), text);
}

export function read(root, file) {
  return fs.readFileSync(path.join(root, file), 'utf8');
}

export function ticket(root, number, title, status, extra = '') {
  const slug = title.toLowerCase().replace(/[^a-z0-9]+/g, '-');
  write(root, `workflow/tickets/${status === 'done' ? 'closed' : 'open'}/TICKET-${number}-${slug}.md`,
    `---\ntitle: ${title}\nstatus: ${status}\nticket_number: ${number}\ntype: feature\n${extra}---\n\n# TICKET-${number}: ${title}\n`);
}

/**
 * Makes the project and answers its root. `levers` rewrites the levers'
 * text before the first commit.
 */
export function project({ levers = (text) => text } = {}) {
  const root = fs.realpathSync(fs.mkdtempSync(path.join(os.tmpdir(), 'workflow-test-')));
  git(root, 'init', '-q', '-b', 'main');
  git(root, 'config', 'user.name', 'Pat Person');
  git(root, 'config', 'user.email', 'pat@example.test');
  write(root, '.gitignore', 'workflow/state/\n');
  write(root, 'workflow/workflow.config.mjs', levers(LEVERS));
  write(root, 'README.md', 'The app, version 1.2.3.\n');
  write(root, 'src/app.txt', 'VERSION=1.2.3\n');
  write(root, 'tests/app.test', 'testHello\n');
  ticket(root, 1, 'A thing', 'ready');
  ticket(root, 2, 'Another thing', 'backlog');
  git(root, 'add', '-A');
  git(root, 'commit', '-q', '-m', 'the project');
  return root;
}

export async function context(root) {
  return { root, config: await loadConfig(root) };
}

/**
 * Rewrites the spec's Verified by cell for one criterion.
 */
export function verify(root, id, by) {
  const file = 'workflow/specs/TICKET-1.md';
  write(root, file, read(root, file).replace(new RegExp(`^(\\| ${id} \\|[^|]*\\|)[^|]*\\|$`, 'm'), `$1 ${by} |`));
}
