// Keeps an agent from spending a workflow's retries on nothing.
//
// A droost gate run has a small budget of attempts. Run again with nothing
// changed, it fails the same way and uses one up. This guard looks at what
// happened between two gate runs: when the files are the same and the agent
// did nothing that could change the outcome (no edit, no other workflow verb,
// no question answered, no other tool that acts), the second run is refused
// and the agent is told to read the failures first.
import fs from 'node:fs';
import path from 'node:path';
import crypto from 'node:crypto';
import { execFileSync } from 'node:child_process';

const GATE_RUN = /\bdroost(?:-workflow)?\s+(?:workflow:)?run\b/;
const WORKFLOW_VERB = /\bdroost(?:-workflow)?\s+workflow:([a-z-]+)/g;
// Verbs that only read: running one of these changes nothing a gate looks at.
const READS = new Set(['run', 'status', 'evidence', 'criteria', 'rules', 'events', 'specs', 'panel', 'help']);
const EDITS = new Set(['Edit', 'Write', 'MultiEdit', 'NotebookEdit']);
const ACTS = new Set(['Agent', 'Task', 'AskUserQuestion']);

function changesTheRun(command) {
  for (const match of command.matchAll(WORKFLOW_VERB)) {
    if (!READS.has(match[1])) return true;
  }
  return false;
}

// A fingerprint of the working tree: the commit it is at, and the content of
// every file that is changed, new or gone. null where there is no git: the
// guard then never refuses.
export function treeFingerprint(cwd) {
  const git = (...args) => execFileSync('git', args, { cwd, stdio: ['ignore', 'pipe', 'ignore'], maxBuffer: 64 * 1024 * 1024 });
  try {
    const hash = crypto.createHash('sha256');
    hash.update(git('rev-parse', 'HEAD'));
    const changed = git('ls-files', '--modified', '--others', '--deleted', '--exclude-standard', '-z').toString().split('\0').filter(Boolean).sort();
    for (const file of changed) {
      hash.update(`\0${file}\0`);
      try {
        hash.update(fs.readFileSync(path.join(cwd, file)));
      } catch {
        hash.update('gone');
      }
    }
    return hash.digest('hex');
  } catch {
    return null;
  }
}

export class GateGuard {
  constructor(cwd, { fingerprint = treeFingerprint } = {}) {
    this.cwd = cwd;
    this.fingerprint = fingerprint;
    this.lastTree = undefined; // the tree at the last gate run
    this.acted = false; // whether anything since could change its outcome
  }

  // Before a tool runs: null to let it, or the reason it is refused.
  check(tool, input) {
    const command = typeof input?.command === 'string' ? input.command : '';
    if (tool !== 'Bash' || !GATE_RUN.test(command) || changesTheRun(command)) return null;
    if (this.lastTree === undefined || this.acted) return null;
    const tree = this.fingerprint(this.cwd);
    if (tree === null || tree !== this.lastTree) return null;
    return 'Refused by the supervisor: nothing has changed since your last gate run (the same files, and no fix, no other workflow step and no answer in between), '
      + 'so it would fail the same way and spend another attempt. Read that run\'s report (droost workflow:status), fix every failing gate, then run it again.';
  }

  // After a tool ran: remember a gate run, and anything that could answer one.
  note(tool, input) {
    const command = typeof input?.command === 'string' ? input.command : '';
    if (tool === 'Bash' && GATE_RUN.test(command)) {
      this.lastTree = this.fingerprint(this.cwd);
      this.acted = false;
    } else if (EDITS.has(tool) || ACTS.has(tool) || String(tool).startsWith('mcp__') || (tool === 'Bash' && changesTheRun(command))) {
      this.acted = true;
    }
  }
}
