// workflow ci: every gate the levers name, and versions_agree, with no run;
// and the CI file that runs it on every push.

import assert from 'node:assert/strict';
import { randomBytes } from 'node:crypto';
import fs from 'node:fs';
import path from 'node:path';
import { test } from 'node:test';
import { main } from '../lib/cli.mjs';
import { loadConfig } from '../lib/config.mjs';
import { advance, approve, begin, ci } from '../lib/engine.mjs';
import { cockpitEnv, context, project, SPEC, standIn, write } from './support.mjs';

const REPOSITORY = path.resolve(import.meta.dirname, '../..');
const CI_FILE = '.github/workflows/ci.yml';

/**
 * Runs the workflow's command as a person would, and answers its exit code
 * and what it printed. The environment is the one given, never the
 * process's: on GitHub a tag's push names its tag there.
 */
async function workflow(root, argv, env = {}) {
  const out = [];
  const err = [];
  const code = await main(argv, { root, env, out: (text) => out.push(text), err: (text) => err.push(text), progress: () => {} });
  return { code, out: out.join('\n'), err };
}

const verdicts = (report) => Object.fromEntries(report.gates.map((one) => [one.gate, one.verdict]));

/**
 * The levers with more gates, each a name and its command, and no `when`
 * unless the command says one.
 */
function withGates(gates) {
  return (text) => text.replace('  gates: {\n', `  gates: {\n${gates.map((line) => `    ${line},\n`).join('')}`);
}

/**
 * Every file under a folder and what it holds, byte for byte.
 */
function snapshot(root, dir) {
  const found = {};
  const walk = (at) => {
    for (const entry of fs.readdirSync(path.join(root, at), { withFileTypes: true })) {
      const file = path.join(at, entry.name);
      if (entry.isDirectory()) {
        walk(file);
      }
      else {
        found[file] = fs.readFileSync(path.join(root, file)).toString('base64');
      }
    }
  };
  walk(dir);
  return found;
}

test('ci runs every gate whatever changed, and records none skipped', async () => {
  const root = project({ levers: withGates(["ran: { run: 'touch ran.txt', when: ['nowhere/'] }"]) });
  const ctx = await context(root);

  const report = ci(ctx);
  assert.deepEqual(verdicts(report), { ran: 'passed', lint: 'passed', suite: 'passed', versions_agree: 'passed' });
  assert.ok(fs.existsSync(path.join(root, 'ran.txt')), 'the gate whose when saw no change was run');
  for (const one of report.gates.filter((gate) => gate.gate !== 'versions_agree')) {
    assert.match(one.why, /^exit 0 in \d+s$/);
  }
  assert.equal(report.advance, true);

  const { code, out } = await workflow(root, ['ci']);
  assert.equal(code, 0);
  assert.doesNotMatch(out, /skipped {5}/);
  assert.match(out, /ci: no gate blocks \(4 passed, 0 skipped\)\./);
});

test('ci exits 1 on a gate that failed or did not run, prints all it printed, and runs the gates after it', async () => {
  const root = project({
    levers: withGates([
      "loud: { run: 'for i in $(seq 1 40); do echo \"line $i of forty\"; done; exit 1', when: ['src/'] }",
      "missing: { run: './bin/no-such-tool' }",
      "after: { run: 'touch after.txt' }",
    ]),
  });

  const { code, out } = await workflow(root, ['ci']);
  assert.equal(code, 1);
  assert.match(out, /failed {6}loud {18}exit 1 in \d+s/);
  assert.match(out, /did_not_run missing {15}the command could not be run \(exit 127\)/);
  for (let line = 1; line <= 40; line++) {
    assert.ok(out.includes(`| line ${line} of forty\n`), `line ${line} of forty is printed`);
  }
  assert.match(out, /passed {6}after/);
  assert.ok(fs.existsSync(path.join(root, 'after.txt')), 'the gate after them ran');
  assert.match(out, /ci: loud failed, missing did_not_run\./);
});

test('ci exits 1 when the places the levers name do not say one version, and says which says which', async () => {
  const root = project();
  write(root, 'README.md', 'The app, version 1.2.4.\n');

  const { code, out } = await workflow(root, ['ci']);
  assert.equal(code, 1);
  assert.match(out, /failed {6}versions_agree {8}the version is not one number/);
  assert.match(out, /\| README\.md: 1\.2\.4/);
  assert.match(out, /\| src\/app\.txt: 1\.2\.3/);
  assert.match(out, /passed {6}lint/);
  assert.match(out, /passed {6}suite/);
});

test('ci with a tag that is not the version exits 1, and says the tag and the version', async () => {
  const root = project();

  const { code, out } = await workflow(root, ['ci', '--tag=1.2.4']);
  assert.equal(code, 1);
  assert.match(out, /failed {6}versions_agree {8}the tag is not the version/);
  assert.match(out, /\| tag: 1\.2\.4/);
  assert.match(out, /\| version: 1\.2\.3/);
  assert.match(out, /ci: versions_agree failed\./);
  assert.match(out, /passed {6}suite/);
});

test('ci with the tag that is the version passes, and its line names the tag', async () => {
  const root = project();

  const { code, out } = await workflow(root, ['ci', '--tag=1.2.3']);
  assert.equal(code, 0);
  assert.match(out, /passed {6}versions_agree {8}1\.2\.3 in 2 place\(s\), and the tag 1\.2\.3/);
});

test('ci takes the tag GitHub names on a tag push, and judges none on a branch push or here', async () => {
  const root = project();

  let { code, out } = await workflow(root, ['ci'], { GITHUB_REF_TYPE: 'tag', GITHUB_REF_NAME: '1.3.0' });
  assert.equal(code, 1);
  assert.match(out, /\| tag: 1\.3\.0/);
  assert.match(out, /\| version: 1\.2\.3/);

  ({ code, out } = await workflow(root, ['ci'], { GITHUB_REF_TYPE: 'tag', GITHUB_REF_NAME: '1.2.3' }));
  assert.equal(code, 0);
  assert.match(out, /versions_agree {8}1\.2\.3 in 2 place\(s\), and the tag 1\.2\.3$/m);

  for (const env of [{ GITHUB_REF_TYPE: 'branch', GITHUB_REF_NAME: '1.3.0' }, {}]) {
    ({ code, out } = await workflow(root, ['ci'], env));
    assert.equal(code, 0, JSON.stringify(env));
    assert.match(out, /versions_agree {8}1\.2\.3 in 2 place\(s\)$/m, JSON.stringify(env));
  }

  ({ code, out } = await workflow(root, ['ci', '--tag=1.2.3'], { GITHUB_REF_TYPE: 'tag', GITHUB_REF_NAME: '1.3.0' }));
  assert.equal(code, 0, 'the flag is taken over what GitHub names');
});

test('ci refuses a tag with a v before the version, and a tag that is no version', async () => {
  const root = project();

  for (const tag of ['v1.2.3', 'nightly']) {
    const { code, out } = await workflow(root, ['ci', `--tag=${tag}`]);
    assert.equal(code, 1, tag);
    assert.match(out, /versions_agree {8}the tag is not the version/, tag);
    assert.match(out, new RegExp(`\\| tag: ${tag}\n.*\\| version: 1\\.2\\.3`), tag);
  }
});

test('ci needs no run and makes no state folder, and says it relays nothing when no cockpit is named', async () => {
  const root = project();

  const { code, out, err } = await workflow(root, ['ci']);
  assert.equal(code, 0);
  assert.equal(fs.existsSync(path.join(root, 'workflow/state')), false);
  const said = out.split('\n').filter((line) => /cockpit/.test(line));
  assert.deepEqual(said, ['No cockpit is named in workflow/state/cockpit.env, so nothing is relayed: workflow ci records no run.']);
  assert.deepEqual(err, []);
});

test('ci leaves an open run, its events, its relay and the tickets exactly as they were', async () => {
  const root = project();
  const ctx = await context(root);
  begin(ctx, 'TICKET-1');
  write(root, 'workflow/specs/TICKET-1.md', SPEC);
  assert.equal(advance(ctx).outcome, 'held');
  assert.equal(approve(ctx).next, 'code');
  const cockpit = await standIn();
  cockpitEnv(root, { DROOST_COCKPIT_URL: cockpit.url, DROOST_COCKPIT_TOKEN: randomBytes(16).toString('hex') });
  const state = snapshot(root, 'workflow/state');
  const tickets = snapshot(root, 'workflow/tickets');
  assert.ok('workflow/state/run.json' in state);
  assert.ok('workflow/state/events.jsonl' in state);

  const { code, out } = await workflow(root, ['ci']);
  assert.equal(code, 0);
  assert.deepEqual(snapshot(root, 'workflow/state'), state);
  assert.deepEqual(snapshot(root, 'workflow/tickets'), tickets);
  assert.equal(cockpit.requests.length, 0, 'nothing is sent to the cockpit');
  assert.match(out, new RegExp(`workflow ci records no run, so nothing goes to the cockpit at ${cockpit.url.replace(/\./g, '\\.')}\\.`));
  await cockpit.close();
});

/**
 * The lines under a top-level key of a YAML file, without comments and
 * blank lines; null when the key is not there.
 */
function block(text, key) {
  const lines = text.split('\n').filter((line) => line.trim() !== '' && !line.trim().startsWith('#'));
  const at = lines.indexOf(`${key}:`);
  if (at === -1) {
    return null;
  }
  const under = [];
  for (const line of lines.slice(at + 1)) {
    if (!line.startsWith(' ')) {
      break;
    }
    under.push(line);
  }
  return under;
}

test('the CI file starts on every push and pull request, and runs the gates by workflow ci alone', async () => {
  const text = fs.readFileSync(path.join(REPOSITORY, CI_FILE), 'utf8');
  const levers = await loadConfig(REPOSITORY);

  assert.deepEqual(block(text, 'on'), ['  push:', '  pull_request:'], 'no filter of branches, tags or paths');
  const runs = text.split('\n').map((line) => /^\s*-?\s*run:\s*(.+)$/.exec(line)?.[1]).filter(Boolean);
  assert.equal(runs.at(-1), 'workflow/bin/workflow ci');
  assert.equal(runs.filter((one) => /workflow ci/.test(one)).length, 1);
  assert.ok(Object.keys(levers.gates).length >= 5);
  for (const [name, gate] of Object.entries(levers.gates)) {
    assert.ok(!text.includes(gate.run), `the CI file writes the ${name} gate's command itself`);
  }
});

test('the CI file asks for read access to the contents alone, and names no secret', () => {
  const text = fs.readFileSync(path.join(REPOSITORY, CI_FILE), 'utf8');

  assert.deepEqual(block(text, 'permissions'), ['  contents: read']);
  assert.equal(text.match(/^\s*permissions:/gm).length, 1, 'no job asks for permissions of its own');
  assert.doesNotMatch(text, /secrets\./);
  assert.doesNotMatch(text, /GITHUB_TOKEN|github\.token/);
});

test('the install workflow starts on every push and pull request, reads the contents alone, and installs from the checkout and the latest release', () => {
  const text = fs.readFileSync(path.join(REPOSITORY, '.github/workflows/install.yml'), 'utf8');
  const bats = fs.readFileSync(path.join(REPOSITORY, 'tests/test.bats'), 'utf8');

  assert.deepEqual(block(text, 'on'), ['  push:', '  pull_request:'], 'no filter of branches, tags or paths');
  assert.deepEqual(block(text, 'permissions'), ['  contents: read']);
  assert.equal(text.match(/^\s*permissions:/gm).length, 1, 'no job asks for permissions of its own');
  assert.match(text, /uses: ddev\/github-action-add-on-test@v\d+$/m);
  assert.match(text, /test_command: bats tests$/m, 'the release is installed on a push too');
  assert.doesNotMatch(text, /!release/);

  assert.match(bats, /^ {2}export GITHUB_REPO=Ignibyte\/droost-cockpit$/m);
  assert.match(bats, /@test "install from the checkout" \{[^]*?ddev add-on get "\$\{DIR\}"[^]*?ddev restart -y[^]*?health_checks "\$\{version\}"/);
  assert.match(bats, /@test "install from the latest release" \{[^]*?ddev add-on get "\$\{GITHUB_REPO\}"[^]*?ddev restart -y[^]*?health_checks "\$\{version\}"/);
  assert.match(bats, /local url="https:\/\/\$\{PROJNAME\}\.ddev\.site:8787\/health"/);
  assert.match(bats, /assert_output --partial '"ok":true'/);
  assert.match(bats, /assert_output --partial "\\"cockpit\\":\\"\$\{version\}\\""/);
});
