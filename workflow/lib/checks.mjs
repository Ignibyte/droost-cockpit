// The workflow's own checks: what it can decide from the spec, the ticket
// and the diff, with no command to run. Each answers a verdict and why.
//
//   passed   it holds
//   failed   it does not; the phase waits
//   skipped  it had nothing to judge; said so, and never called passed

import fs from 'node:fs';
import path from 'node:path';
import { citations, criteria, documentation, parseSpec, resolve, SECTIONS, table } from './spec.mjs';
import { under } from './util.mjs';

const passed = (why) => ({ verdict: 'passed', why });
const skipped = (why) => ({ verdict: 'skipped', why });
const failed = (why, detail = []) => ({ verdict: 'failed', why, detail });

const squeeze = (text) => text.replace(/\s+/g, ' ').trim();

/**
 * The run's spec, read now; null when it is not written yet.
 */
export function readSpec(ctx) {
  const file = path.join(ctx.root, ctx.run.spec);
  return fs.existsSync(file) ? parseSpec(fs.readFileSync(file, 'utf8')) : null;
}

// Words a manual Verified by uses to say nothing was seen: such a criterion is not met.
const NOT_SEEN = /\b(?:not seen|unseen|never seen|not looked at|not verified|unverified)\b/i;

const NO_SPEC = (ctx) => failed(`no spec at ${ctx.run.spec}: write it from workflow/templates/spec.md`);

export const checks = {

  // The spec is there and has the shape the later phases read.
  spec_shape(ctx) {
    const spec = readSpec(ctx);
    if (!spec) {
      return NO_SPEC(ctx);
    }
    const missing = SECTIONS.filter((name) => (spec[name] ?? '') === '');
    if (missing.length > 0) {
      return failed('the spec is missing a section, or one is empty', missing.map((name) => `## ${name}`));
    }
    const rows = criteria(spec);
    if (rows.length === 0) {
      return failed('## Acceptance criteria has no row: a table of ID, Criterion, Verified by');
    }
    const wrong = [];
    const seen = new Set();
    for (const row of rows) {
      if (!/^AC-\d+$/.test(row.id)) {
        wrong.push(`${row.id}: an id is AC-<n>`);
      }
      if (seen.has(row.id)) {
        wrong.push(`${row.id}: named twice`);
      }
      if (row.text === '') {
        wrong.push(`${row.id}: says nothing`);
      }
      seen.add(row.id);
    }
    return wrong.length > 0 ? failed('the acceptance criteria do not read', wrong) : passed(`${rows.length} criteria`);
  },

  // The plan looked before it proposed: every row of ## Grounding cites
  // something, every citation names what the project holds, and at least
  // one names a file (a table of `none:` claims is true of any project).
  plan_grounded(ctx) {
    const spec = readSpec(ctx);
    if (!spec) {
      return NO_SPEC(ctx);
    }
    const rows = table(spec.grounding);
    if (rows.length === 0) {
      return failed('## Grounding has no row: a table of Asked, Found, Evidence');
    }
    const apart = ['workflow/'];
    const wrong = [];
    let files = 0;
    rows.forEach((row, at) => {
      const cited = citations(row.evidence);
      if (cited.length === 0) {
        wrong.push(`row ${at + 1} cites nothing: Evidence is a \`file\`, a \`file::words\` or a \`none: words\``);
      }
      for (const cite of cited) {
        const answer = resolve(ctx.root, cite, apart);
        if (!answer.ok) {
          wrong.push(`\`${cite}\`: ${answer.why}`);
        }
        else if (answer.kind === 'file' && under(answer.file, [`${ctx.config.specs}/`])) {
          wrong.push(`\`${cite}\`: a spec is not evidence of what the project holds`);
        }
        else if (answer.kind === 'file') {
          files++;
        }
      }
    });
    if (wrong.length > 0) {
      return failed('a citation names nothing the project holds', wrong);
    }
    if (files === 0) {
      return failed('no citation names a file: `none:` claims alone are true of any project');
    }
    return passed(`${rows.length} lookup(s), ${files} file(s) cited`);
  },

  // Plan writes the spec and nothing else: the code waits for the person's
  // yes to the plan.
  plan_wrote_no_code(ctx) {
    const allowed = [`${ctx.config.tickets.dir}/`, `${ctx.config.specs}/`];
    const early = ctx.changed.filter((file) => !under(file, allowed));
    return early.length > 0
      ? failed('files outside the spec and the ticket changed during plan', early)
      : passed('only the spec and the ticket changed');
  },

  // What is built is what was approved: the criteria's words are those the
  // run left plan with. Verified by, and the rest of the spec, may change.
  criteria_as_approved(ctx) {
    const approved = ctx.run.approved_criteria;
    if (!approved) {
      return skipped('this run has not left its first phase, so nothing is approved yet');
    }
    const spec = readSpec(ctx);
    if (!spec) {
      return NO_SPEC(ctx);
    }
    const current = new Map(criteria(spec).map((row) => [row.id, squeeze(row.text)]));
    const wrong = [];
    for (const [id, text] of Object.entries(approved)) {
      if (!current.has(id)) {
        wrong.push(`${id} was approved and is gone`);
      }
      else if (current.get(id) !== text) {
        wrong.push(`${id} was approved as "${text}" and now reads "${current.get(id)}"`);
      }
    }
    for (const id of current.keys()) {
      if (!(id in approved)) {
        wrong.push(`${id} was added after the plan was approved`);
      }
    }
    return wrong.length > 0
      ? failed('the criteria are not those the plan was approved with', wrong)
      : passed(`${current.size} criteria, as approved`);
  },

  // Every criterion names the test that proves it, or says why none can.
  criteria_verified(ctx) {
    const spec = readSpec(ctx);
    if (!spec) {
      return NO_SPEC(ctx);
    }
    const wrong = [];
    let tests = 0;
    let manual = 0;
    for (const row of criteria(spec)) {
      if (row.verified === '') {
        wrong.push(`${row.id}: Verified by is empty`);
        continue;
      }
      if (/^manual\b/i.test(row.verified)) {
        const unseen = NOT_SEEN.exec(row.verified.replace(/^manual\s*[:—–-]?/i, ''));
        if (!/^manual\s*[:—–-]\s*\S/i.test(row.verified)) {
          wrong.push(`${row.id}: manual needs its reason: manual — why no test can`);
        }
        else if (unseen) {
          wrong.push(`${row.id}: manual says it was not seen ("${unseen[0]}"): a criterion not seen is not met`);
        }
        else {
          manual++;
        }
        continue;
      }
      const cited = citations(row.verified);
      for (const cite of cited.length > 0 ? cited : [row.verified]) {
        const answer = /^none:/i.test(cite) ? { ok: false, why: 'a test, not a claim' } : resolve(ctx.root, cite);
        if (!answer.ok) {
          wrong.push(`${row.id}: \`${cite}\`: ${answer.why}`);
        }
        else if (!under(answer.file, ctx.config.tests ?? [])) {
          wrong.push(`${row.id}: \`${cite}\` is not among the tests (${(ctx.config.tests ?? []).join(', ')})`);
        }
      }
      tests++;
    }
    if (wrong.length > 0) {
      return failed('a criterion has nothing that proves it', wrong);
    }
    return passed(`${tests} by a test, ${manual} manual`);
  },

  // Code that changed has a test that changed with it.
  tests_changed(ctx) {
    const wrong = [];
    let judged = 0;
    for (const pair of ctx.config.pairs ?? []) {
      if (!ctx.changed.some((file) => under(file, pair.source))) {
        continue;
      }
      judged++;
      if (!ctx.changed.some((file) => under(file, pair.tests))) {
        wrong.push(`${pair.name}: its code changed and nothing under ${pair.tests.join(', ')} did`);
      }
    }
    if (wrong.length > 0) {
      return failed('code changed without a test', wrong);
    }
    return judged === 0 ? skipped('no code changed') : passed(`${judged} part(s) changed, each with a test`);
  },

  // The spec says which documents the run changes, or why it changes none.
  docs_declared(ctx) {
    const spec = readSpec(ctx);
    if (!spec) {
      return NO_SPEC(ctx);
    }
    const items = documentation(spec);
    if (items.length === 0) {
      return failed('## Documentation lists nothing: a `file` and what changes in it, or none: why');
    }
    const wrong = [];
    const none = items.filter((item) => 'none' in item);
    for (const item of none) {
      if (item.none === '') {
        wrong.push('none needs its reason: none: why no document changes');
      }
    }
    if (none.length > 0 && none.length < items.length) {
      wrong.push('none stands alone: a spec that names a document does not also say none');
    }
    for (const item of items.filter((one) => !('none' in one))) {
      if (item.file === null) {
        wrong.push(`"${item.line}" names no \`file\``);
      }
    }
    if (wrong.length > 0) {
      return failed('the documentation is not declared', wrong);
    }
    return passed(none.length > 0 ? `none: ${none[0].none}` : `${items.length} document(s)`);
  },

  // Each document the spec named did change.
  docs_changed(ctx) {
    const spec = readSpec(ctx);
    if (!spec) {
      return NO_SPEC(ctx);
    }
    const items = documentation(spec);
    const none = items.find((item) => 'none' in item);
    if (none) {
      return skipped(`the spec says none: ${none.none}`);
    }
    const files = items.map((item) => item.file).filter((file) => file !== null);
    const untouched = files.filter((file) => !ctx.changed.includes(file));
    if (files.length === 0 || untouched.length > 0) {
      return failed('a document the spec named has not changed', untouched);
    }
    return passed(`${files.length} document(s) changed`);
  },

  // The spec ends with what was built: why, what, and how to check it.
  realized(ctx) {
    const spec = readSpec(ctx);
    if (!spec) {
      return NO_SPEC(ctx);
    }
    return (spec.realized ?? '') === ''
      ? failed('the spec has no ## Realized: why it was built this way, what was built, how to check it')
      : passed('## Realized is written');
  },

  // The version is one number, wherever it is written.
  versions_agree(ctx) {
    const places = ctx.config.versions ?? [];
    if (places.length === 0) {
      return skipped('the levers name no place a version is written');
    }
    const found = [];
    const wrong = [];
    for (const place of places) {
      const file = path.join(ctx.root, place.file);
      const match = fs.existsSync(file) ? place.match.exec(fs.readFileSync(file, 'utf8')) : null;
      if (!match) {
        wrong.push(`${place.file}: no version found`);
      }
      else {
        found.push({ file: place.file, version: match[1] });
      }
    }
    if (new Set(found.map((one) => one.version)).size > 1) {
      wrong.push(...found.map((one) => `${one.file}: ${one.version}`));
    }
    if (wrong.length > 0) {
      return failed('the version is not one number', wrong);
    }
    // A push of a tag (workflow ci): the tag is the version, exactly.
    const tag = ctx.tag ?? null;
    if (tag !== null && tag !== found[0].version) {
      return failed('the tag is not the version', [`tag: ${tag}`, `version: ${found[0].version}`]);
    }
    return passed(`${found[0].version} in ${found.length} place(s)${tag !== null ? `, and the tag ${tag}` : ''}`);
  },

};
