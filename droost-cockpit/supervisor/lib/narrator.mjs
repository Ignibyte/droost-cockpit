// The journal: what an agent is doing, in plain words for the person watching.
//
// A separate, small, tool-less model call writes it. It never touches the
// agent's own session, and when it fails the entry falls back to the agent's
// own last words, so a moment that needs a person is never lost.

import os from 'node:os';

export const KINDS = ['progress', 'problem', 'workaround', 'decision', 'needs-you', 'done'];

const ENTRIES = {
  type: 'object',
  properties: {
    entries: {
      type: 'array', minItems: 1, maxItems: 2,
      items: {
        type: 'object',
        properties: { kind: { type: 'string', enum: KINDS }, plain: { type: 'string' } },
        required: ['kind', 'plain'],
        additionalProperties: false,
      },
    },
  },
  required: ['entries'],
  additionalProperties: false,
};

const REPORT = {
  type: 'object',
  properties: {
    headline: { type: 'string' },
    what_happened: { type: 'string' },
    went_wrong: { type: 'array', items: { type: 'string' } },
    still_open: { type: 'array', items: { type: 'string' } },
  },
  required: ['headline', 'what_happened', 'went_wrong', 'still_open'],
  additionalProperties: false,
};

const VOICE = `You put what an AI coding agent is doing into plain words for the person supervising it.
Write as a colleague giving a quick status: short, concrete sentences. Call the AI "the agent". Never write "I" or "we". No words about the AI's machinery ("tool call", "invoked", "the model"). Leave out file paths, commands and stack traces unless the person needs them to act. Say what happened and why it matters.
Use only what the input shows. Do not guess at causes it does not show.`;

const ENTRY_RULES = `Answer 1 entry, or 2 only when a problem and the way round it both appear. Each "plain" is 2 or 3 sentences.
Every line marked FAILED must be told, even when it looks small: "workaround" when the agent then got past it another way, otherwise "problem".
Kinds: progress (work moving on: say which step), problem (something failed or is blocked: say what and what it holds up), workaround (the agent got round a problem: what failed, what it did instead), decision (a choice was made, by the agent or by a person's answer), needs-you (it waits on a person: say exactly what is asked and the choices), done (the work or the turn finished: say how it ended).`;

function lines(batch) {
  return batch.map((e) => {
    if (e.type === 'tool_error') return `FAILED ${e.summary}`;
    if (e.type === 'request') return `WAITING ON A PERSON: ${e.summary}`;
    if (e.type === 'answered') return `A PERSON ANSWERED: ${e.summary}`;
    return `${e.type}: ${e.summary}`;
  }).join('\n');
}

// One structured answer from a small model, with no tools and no saved session.
async function structured(queryFn, prompt, schema, { model, claudePath, timeoutMs = 60_000 }) {
  const abortController = new AbortController();
  const timer = setTimeout(() => abortController.abort(), timeoutMs);
  try {
    const q = queryFn({
      prompt,
      options: {
        model,
        tools: [],
        settingSources: [],
        persistSession: false,
        maxTurns: 3,
        cwd: os.tmpdir(),
        systemPrompt: VOICE,
        outputFormat: { type: 'json_schema', schema },
        pathToClaudeCodeExecutable: claudePath,
        abortController,
      },
    });
    for await (const message of q) {
      if (message.type !== 'result') continue;
      if (message.structured_output === undefined || message.structured_output === null) throw new Error(`the narrator answered nothing (${message.subtype})`);
      return { value: message.structured_output, costUsd: message.total_cost_usd ?? 0 };
    }
    throw new Error('the narrator ended without an answer');
  } finally {
    clearTimeout(timer);
  }
}

// What to write when the narrator cannot: the agent's own last words.
export function fallbackEntries(batch) {
  const waiting = [...batch].reverse().find((e) => e.type === 'request');
  if (waiting) return [{ kind: 'needs-you', plain: `Waiting on a person: ${waiting.summary}` }];
  const failed = batch.some((e) => e.type === 'tool_error' || e.type === 'error');
  const said = [...batch].reverse().find((e) => e.type === 'text');
  const plain = (said?.summary || `${batch.length} step(s) of work happened.`).slice(0, 600);
  return [{ kind: failed ? 'problem' : 'progress', plain }];
}

// Journal entries for a batch of events.
export async function narrate(batch, { queryFn, model = 'haiku', claudePath, title = '', recent = [] } = {}) {
  try {
    const prompt = `${ENTRY_RULES}\n\nThe work: ${title || 'a ticket'}\n`
      + (recent.length ? `What the journal last said:\n${recent.map((e) => `- [${e.kind}] ${e.plain}`).join('\n')}\n` : '')
      + `\nWhat just happened, in order:\n${lines(batch)}`;
    const { value, costUsd } = await structured(queryFn, prompt, ENTRIES, { model, claudePath });
    const entries = (value.entries || []).filter((e) => KINDS.includes(e.kind) && typeof e.plain === 'string' && e.plain.trim() !== '');
    if (!entries.length) throw new Error('the narrator answered no entry');
    return { entries, costUsd, fallback: false };
  } catch {
    return { entries: fallbackEntries(batch), costUsd: 0, fallback: true };
  }
}

// What the work cost, in a sentence. A cost of null is not known in dollars:
// Codex reports tokens.
function spent({ costUsd, tokens }) {
  if (costUsd !== null) return `The agent's work cost about $${Number(costUsd ?? 0).toFixed(2)}.`;
  const used = typeof tokens === 'number' ? `, and it used ${tokens.toLocaleString('en-US')}` : '';
  return `What the agent's work cost is not known in dollars: Codex reports tokens, not dollars${used}.`;
}

// The report a session ends with. What people did is taken from the record,
// never from the model.
export async function report(journal, facts, { queryFn, model = 'haiku', claudePath } = {}) {
  let written = null;
  let costUsd = 0;
  if (queryFn && journal.length) {
    try {
      const prompt = `Write the end-of-run report for the person who supervised this work. "headline" is one sentence on how it ended. "what_happened" is 3 to 5 sentences. "went_wrong" and "still_open" are short lists, empty when there is nothing.\n\nThe work: ${facts.title}\nHow it ended: ${facts.status}\n\nThe journal:\n${journal.map((e) => `- [${e.kind}] ${e.plain}`).join('\n')}`;
      const answer = await structured(queryFn, prompt, REPORT, { model, claudePath });
      written = answer.value;
      costUsd = answer.costUsd;
    } catch {
      written = null;
    }
  }
  const headline = (written?.headline || journal.at(-1)?.plain || `The session ended: ${facts.status}.`).slice(0, 480);
  const list = (items) => (items?.length ? items.map((i) => `- ${i}`).join('\n') : '- Nothing.');
  const markdown = [
    `# ${facts.title}`,
    '',
    `**${headline}**`,
    '',
    written ? written.what_happened : '_The report could not be written; the journal has the account._',
    '',
    '## What went wrong',
    list(written?.went_wrong),
    '',
    '## Where a person stepped in',
    list(facts.people),
    '',
    '## Still open',
    list(written?.still_open),
    '',
    `Ended ${facts.status} after ${facts.turns ?? 0} turn(s). ${spent(facts)}`,
  ].join('\n');
  return { headline, markdown, costUsd };
}
