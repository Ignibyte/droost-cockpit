// A small project of its own for each test: a git checkout with levers, a
// ready ticket, a source file, a test file and a document.

import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { loadConfig } from '../lib/config.mjs';
import { advance, approve, begin, reset } from '../lib/engine.mjs';
import { moveTicket } from '../lib/tickets.mjs';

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

/**
 * The levers with three more gates at code: `tool`, which cannot be run
 * until bin/tool is there, and `docs_lint`, which has nothing to judge.
 */
export function eventLevers(text) {
  return text
    .replace("code: ['criteria_as_approved', 'lint']", "code: ['criteria_as_approved', 'lint', 'tool', 'docs_lint']")
    .replace('  gates: {\n', "  gates: {\n    tool: { run: './bin/tool', when: ['src/'] },\n    docs_lint: { run: 'true', when: ['docs/'] },\n");
}

/**
 * Two runs in a project of their own, and answers its root. The first is
 * taken from plan to review through each kind of attempt: plan without a
 * spec, plan held and approved, code with a gate that failed, one that did
 * not run and one skipped, then code, test and document passing. The second
 * is begun on TICKET-2 and given up.
 */
export async function twoRuns() {
  const root = project({ levers: eventLevers });
  const ctx = await context(root);
  begin(ctx, 'TICKET-1');
  advance(ctx);
  write(root, 'workflow/specs/TICKET-1.md', SPEC);
  advance(ctx);
  approve(ctx, 'Pat Person');
  write(root, 'src/broken', 'x\n');
  advance(ctx);
  fs.rmSync(path.join(root, 'src/broken'));
  write(root, 'src/hello.txt', 'hello\n');
  write(root, 'bin/tool', '#!/bin/sh\nexit 0\n');
  fs.chmodSync(path.join(root, 'bin/tool'), 0o755);
  advance(ctx);
  write(root, 'tests/app.test', 'testHello\ntestSaysHello\n');
  verify(root, 'AC-1', '`tests/app.test::testSaysHello`');
  verify(root, 'AC-2', 'manual — how it looks is for a person');
  advance(ctx);
  write(root, 'README.md', 'The app, version 1.2.3. It says hello.\n');
  write(root, 'workflow/specs/TICKET-1.md', `${read(root, 'workflow/specs/TICKET-1.md')}\n## Realized\n\nIt says hello, from src/hello.txt.\n`);
  advance(ctx);
  moveTicket(ctx, 'TICKET-2', 'ready');
  begin(ctx, 'TICKET-2', { allowDirty: true });
  reset(ctx, { force: true });
  return root;
}

/**
 * The events of a log.
 */
export function events(root) {
  const file = path.join(root, 'workflow/state/events.jsonl');
  return fs.existsSync(file) ? fs.readFileSync(file, 'utf8').split('\n').filter((line) => line !== '').map((line) => JSON.parse(line)) : [];
}

/**
 * Events with what differs from one making to the next made constant: the
 * ids, the times (and how long a gate took) and the commit.
 */
export function constant(list) {
  const runs = [];
  const at = '2026-12-15T09:00:00+00:00';
  return list.map((event) => {
    if (!runs.includes(event.run_id)) {
      runs.push(event.run_id);
    }
    const payload = structuredClone(event.payload);
    if ('base_commit' in payload) {
      payload.base_commit = '0'.repeat(40);
    }
    if ('at' in payload) {
      payload.at = at;
    }
    if (payload.archived_run_id) {
      payload.archived_run_id = `run-${String(runs.indexOf(payload.archived_run_id) + 1).padStart(12, '0')}`;
    }
    for (const gate of payload.report?.gates ?? []) {
      gate.summary = gate.summary.replace(/ in \d+s$/, ' in 0s');
    }
    return {
      ...event,
      event_id: `evt-${String(event.seq).padStart(16, '0')}`,
      run_id: `run-${String(runs.indexOf(event.run_id) + 1).padStart(12, '0')}`,
      at,
      payload,
    };
  });
}

/**
 * The file both suites read: the events of twoRuns(), made constant.
 */
export const RUN_FIXTURE = path.resolve(import.meta.dirname, '../../droost-cockpit/tests/fixtures/workflow-run.jsonl');

/**
 * Writes cockpit.env.
 */
export function cockpitEnv(root, vars) {
  write(root, 'workflow/state/cockpit.env', Object.entries(vars).map(([name, value]) => `${name}=${value}\n`).join(''));
}

/**
 * The stand-in cockpits by their origin. The tests make no request outward:
 * `fetch` is answered here, and an origin no stand-in holds refuses the
 * connection, as an address nothing listens on does.
 */
const standIns = new Map();
let made = 0;

globalThis.fetch = async (resource, init = {}) => {
  const url = new URL(String(resource));
  const handle = standIns.get(url.origin);
  if (handle === undefined) {
    throw new TypeError('fetch failed', { cause: { code: 'ECONNREFUSED' } });
  }
  return handle(url, init);
};

/**
 * A stand-in cockpit at an address of its own. It keeps each request and
 * answers as `answer` says: `{status, body, headers}`, or 'hold' to answer
 * nothing until the caller gives up. By default it takes every event.
 */
export async function standIn(answer = (request) => ({ status: 200, body: { accepted: request.json?.events?.length ?? 0, duplicates: 0 } })) {
  const requests = [];
  const origin = `https://cockpit-${++made}.test`;
  standIns.set(origin, async (url, init) => {
    const body = typeof init.body === 'string' ? init.body : '';
    let json = null;
    try {
      json = JSON.parse(body);
    }
    catch {
      // Kept as text.
    }
    const headers = Object.fromEntries(Object.entries(init.headers ?? {}).map(([name, value]) => [name.toLowerCase(), value]));
    const request = { method: init.method ?? 'GET', url: url.pathname + url.search, headers, body, json };
    requests.push(request);
    const reply = answer(request);
    if (reply === 'hold') {
      // A held answer keeps the event loop alive as an open socket would,
      // until the caller gives up: Node 22 does not wait on the abort
      // signal's own timer.
      return new Promise((resolve, reject) => {
        const open = setInterval(() => {}, 1000);
        init.signal?.addEventListener('abort', () => {
          clearInterval(open);
          reject(init.signal.reason);
        }, { once: true });
      });
    }
    return new Response(reply.body === undefined ? '' : JSON.stringify(reply.body), {
      status: reply.status,
      headers: { 'content-type': 'application/json', ...(reply.headers ?? {}) },
    });
  });
  return {
    url: origin,
    requests,
    answer: (next) => {
      answer = next;
    },
    close: async () => {
      standIns.delete(origin);
    },
  };
}

/**
 * An address no stand-in holds: a request to it is refused.
 */
export async function nobodyThere() {
  return `https://nobody-${++made}.test`;
}
