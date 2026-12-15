// What talks to Codex for a supervised session: Codex's own app-server
// (`codex app-server`), a child process that speaks JSON-RPC over stdio, one
// JSON object per line.
//
// The app-server is the one way Codex lets a host answer for it: an approval
// of a command or a file change is the server's request to this client, and
// waits for the answer. A question reaches a person through a tool the
// supervisor gives the thread, named AskUserQuestion and taking Claude Code's
// input, so the cockpit raises it as any other question.
//
// Every request and notification here was checked against the protocol
// `codex app-server generate-ts --experimental` writes for codex-cli
// 0.154.0. Some of it is marked experimental: a Codex that changes it fails
// its sessions with an error that says what it refused.
import { spawn } from 'node:child_process';
import { createInterface } from 'node:readline';
import { clip, summarise } from './words.mjs';

export const VERSION = '0.4.0';

// What each of the cockpit's modes asks of Codex. acceptEdits has no match:
// in workspace-write Codex already changes files in its folder without
// asking.
export const POLICY = { auto: 'on-request', default: 'untrusted' };
export const NO_ACCEPT_EDITS = 'a Codex session runs in auto or default: acceptEdits has no match in Codex, whose sandbox already lets it change files in its folder without asking.';

// The tool a Codex thread asks a person through, with Claude Code's input.
export const ASK_TOOL = {
  type: 'function',
  name: 'AskUserQuestion',
  description: 'Ask the person supervising you, and wait for their answer. Use it whenever the work needs a decision, a credential or a step done by hand: it is the only way to reach them. Each question has its words, a short header, options each with a label and a description, and whether more than one may be chosen; the person may also answer in their own words. When the workflow gives you a question to ask, ask it exactly as the workflow wrote it.',
  inputSchema: {
    type: 'object',
    properties: {
      questions: {
        type: 'array',
        minItems: 1,
        maxItems: 4,
        items: {
          type: 'object',
          properties: {
            question: { type: 'string' },
            header: { type: 'string' },
            options: {
              type: 'array',
              items: {
                type: 'object',
                properties: { label: { type: 'string' }, description: { type: 'string' } },
                required: ['label'],
              },
            },
            multiSelect: { type: 'boolean' },
          },
          required: ['question', 'options'],
        },
      },
    },
    required: ['questions'],
  },
};

const lastLine = (text) => String(text ?? '').split('\n').map((line) => line.trim()).filter(Boolean).at(-1) ?? '';
const words = (text) => [{ type: 'text', text, text_elements: [] }];

// The app-server as a child process: requests out and their results back,
// the server's own requests answered, its notifications heard.
export class AppServer {
  constructor({ command, cwd, env = process.env, onRequest, onNotification, onExit, spawnFn = spawn }) {
    const [program, ...args] = command;
    this.onRequest = onRequest;
    this.onNotification = onNotification;
    this.nextId = 1;
    this.waiting = new Map();
    this.stderr = '';
    this.exited = false;
    this.child = spawnFn(program, [...args, 'app-server'], { cwd, env, stdio: ['pipe', 'pipe', 'pipe'] });
    this.ended = new Promise((resolve) => {
      const gone = (why) => {
        if (this.exited) return;
        this.exited = true;
        for (const { reject } of this.waiting.values()) reject(new Error(`codex app-server ended before it answered: ${why}`));
        this.waiting.clear();
        onExit?.(why);
        resolve();
      };
      this.child.on('exit', (code, signal) => gone(`${code === null ? `signal ${signal}` : `exit ${code}`}${lastLine(this.stderr) ? `, ${lastLine(this.stderr)}` : ''}`));
      this.child.on('error', (err) => gone(err.message));
    });
    this.child.stdin.on('error', () => {
      // A server that has gone: what was not written is lost with it.
    });
    this.child.stderr.on('data', (chunk) => {
      this.stderr = `${this.stderr}${chunk}`.slice(-4000);
    });
    createInterface({ input: this.child.stdout }).on('line', (line) => this.take(line));
  }

  take(line) {
    let message;
    try {
      message = JSON.parse(line);
    } catch {
      return;
    }
    if (message === null || typeof message !== 'object') return;
    if (message.id !== undefined && typeof message.method === 'string') {
      Promise.resolve()
        .then(() => this.onRequest(message.method, message.params ?? {}, message.id))
        .then(
          (result) => this.write({ id: message.id, result }),
          (err) => this.write({ id: message.id, error: { code: err.code ?? -32603, message: err.message } }),
        );
    } else if (message.id !== undefined) {
      const waiting = this.waiting.get(message.id);
      if (!waiting) return;
      this.waiting.delete(message.id);
      if (message.error) waiting.reject(new Error(`Codex refused ${waiting.method}: ${message.error.message ?? 'no reason given'}`));
      else waiting.resolve(message.result ?? {});
    } else if (typeof message.method === 'string') {
      this.onNotification(message.method, message.params ?? {});
    }
  }

  write(message) {
    if (this.exited || !this.child.stdin.writable) return;
    this.child.stdin.write(`${JSON.stringify(message)}\n`);
  }

  request(method, params) {
    if (this.exited) return Promise.reject(new Error(`codex app-server has ended, so ${method} was not sent`));
    const id = this.nextId++;
    return new Promise((resolve, reject) => {
      this.waiting.set(id, { resolve, reject, method });
      this.write({ id, method, params });
    });
  }

  notify(method, params) {
    this.write(params === undefined ? { method } : { method, params });
  }

  // Ends the process: its input closed, then a signal if it lingers.
  async close(graceMs = 2000) {
    if (this.exited) return;
    this.child.stdin.end();
    const lingering = setTimeout(() => this.child.kill('SIGTERM'), graceMs);
    const killing = setTimeout(() => this.child.kill('SIGKILL'), graceMs * 2);
    await this.ended;
    clearTimeout(lingering);
    clearTimeout(killing);
  }
}

export class CodexDriver {
  constructor(session, { command = ['codex'], settleMs = 5000, spawnFn } = {}) {
    this.s = session;
    this.command = command;
    this.settleMs = settleMs;
    this.spawnFn = spawnFn;
    this.server = null;
    this.turnActive = false;
    this.turnId = null;
    this.turnDone = Promise.resolve();
    this.items = new Map();
    this.told = new Set();
    this.tokens = null;
    this.asking = new Map(); // the server's request id -> its AbortController
  }

  policy() {
    return POLICY[this.s.mode];
  }

  // The command a person runs to work in the thread by hand.
  breakGlass() {
    const s = this.s;
    return s.sessionId ? `cd ${JSON.stringify(s.cwd)} && codex resume ${s.sessionId}` : '';
  }

  async interrupt() {
    const s = this.s;
    if (!this.server || !this.turnActive || !this.turnId) return;
    await Promise.race([
      this.server.request('turn/interrupt', { threadId: s.sessionId, turnId: this.turnId }).catch(() => {}),
      new Promise((resolve) => { setTimeout(resolve, this.settleMs).unref?.(); }),
    ]);
  }

  // A mode or a model holds from the next turn.
  async setMode(mode) {
    if (!POLICY[mode]) throw new Error(NO_ACCEPT_EDITS);
  }

  async setModel() {}

  // ---- what Codex asks of the supervisor ----------------------------------
  async answer(method, params, id) {
    const s = this.s;
    if (method === 'item/commandExecution/requestApproval') {
      const command = params.command ?? this.items.get(params.itemId)?.command ?? '';
      return { decision: await this.approve('Shell', clip(`Shell ${command}`, 500), 'Run a command', params, id) };
    }
    if (method === 'item/fileChange/requestApproval') {
      const paths = (this.items.get(params.itemId)?.changes || []).map((change) => change.path);
      return { decision: await this.approve('Edit', clip(`Edit ${paths.join(', ')}`, 500), 'Change files', params, id) };
    }
    if (method === 'item/tool/call') return this.call(params, id);
    if (method === 'item/tool/requestUserInput') {
      s.event('error', 'Codex asked through its own request_user_input, which the supervisor does not relay: it was declined. A question reaches a person through AskUserQuestion.');
      return { answers: {} };
    }
    if (method === 'item/permissions/requestApproval') {
      s.event('error', `Codex asked for more permissions than its sandbox gives (${clip(params.reason || 'no reason given', 200)}): a permission-profile request, which the supervisor declines.`);
      return { permissions: {}, scope: 'turn' };
    }
    if (method === 'mcpServer/elicitation/request') {
      s.event('error', `The MCP server ${clip(params.serverName, 100)} asked for input through Codex: an MCP elicitation, which the supervisor declines.`);
      return { action: 'decline', content: null, _meta: null };
    }
    throw Object.assign(new Error(`the supervisor does not answer ${method}`), { code: -32601 });
  }

  // An approval of one step, raised in the cockpit. Allowed is accept and
  // denied is decline, as the page's two buttons say; withdrawn by a pause
  // or a stop is cancel. Nothing for the rest of the session, and no rule.
  async approve(tool, line, title, params, id) {
    const s = this.s;
    const answer = await s.ask(
      { kind: 'approval', tool, title, reason: clip(params.reason || '', 1900), summary: line },
      `approval for ${line}`,
      this.signal(id),
    );
    if (answer?.decision === 'allow') {
      s.people.push(`${answer.by || 'A person'} approved ${clip(line, 160)}`);
      return 'accept';
    }
    if (!answer) return 'cancel';
    s.people.push(`${answer.by || 'A person'} denied ${clip(line, 160)}${answer.message ? ` (${clip(answer.message, 160)})` : ''}`);
    // Codex's decline carries no words: the person's go to the agent in the
    // turn, once the decline is sent.
    if (answer.message) setImmediate(() => this.tell(`The person supervising you declined ${line}: ${answer.message}`, params.turnId));
    return 'decline';
  }

  // A call of the tool the supervisor gave the thread.
  async call(params, id) {
    const s = this.s;
    if (params.tool !== 'AskUserQuestion') {
      return { contentItems: [{ type: 'inputText', text: `There is no tool named ${clip(params.tool, 100)} here.` }], success: false };
    }
    let input = params.arguments;
    if (typeof input === 'string') {
      try {
        input = JSON.parse(input);
      } catch {
        input = {};
      }
    }
    const answers = await s.questions(input?.questions, this.signal(id));
    if (!answers) {
      return { contentItems: [{ type: 'inputText', text: 'The supervisor paused or stopped before a person answered.' }], success: false };
    }
    // The answer is a person's words, handed on as data and nothing else.
    return { contentItems: [{ type: 'inputText', text: JSON.stringify({ answers }) }], success: true };
  }

  // A request Codex withdraws itself (a turn it ended) is withdrawn in the
  // cockpit too.
  signal(id) {
    const controller = new AbortController();
    this.asking.set(id, controller);
    controller.signal.addEventListener('abort', () => this.asking.delete(id), { once: true });
    return controller.signal;
  }

  tell(text, turnId) {
    const s = this.s;
    const steering = this.server && this.turnActive && turnId
      ? this.server.request('turn/steer', { threadId: s.sessionId, input: words(text), expectedTurnId: turnId })
      : Promise.reject(new Error('no turn'));
    // The turn has ended: the words are the next turn's.
    steering.catch(() => s.push(text));
  }

  // ---- what Codex says it did ---------------------------------------------
  heard(method, params) {
    const s = this.s;
    if (method === 'turn/started') {
      if (this.turnActive && params.turn?.id) this.turnId = params.turn.id;
    } else if (method === 'item/started' || method === 'item/completed') {
      if (params.item?.id) this.items.set(params.item.id, params.item);
      this.step(params.item, method === 'item/completed');
    } else if (method === 'thread/tokenUsage/updated') {
      const total = params.tokenUsage?.total?.totalTokens;
      if (typeof total === 'number') this.tokens = total;
    } else if (method === 'turn/completed') {
      this.turnDone = this.ended(params.turn ?? {}).catch((err) => s.log(`after a turn: ${err.message}`));
    } else if (method === 'serverRequest/resolved') {
      this.asking.get(params.requestId)?.abort();
    } else if (method === 'error' && params.willRetry !== true) {
      s.event('error', `Codex: ${params.error?.message || 'an error it did not name'}`);
    }
  }

  // One step in a line: what the agent says, each command, the files each
  // change touches, and what failed. Never a command's output, a change's
  // content or the environment.
  step(item, completed) {
    const s = this.s;
    if (!item) return;
    const once = (line) => {
      if (this.told.has(item.id)) return;
      this.told.add(item.id);
      s.event('tool', line);
    };
    if (item.type === 'agentMessage') {
      if (completed && item.text?.trim()) {
        s.lastText = clip(item.text, 3900);
        s.event('text', item.text);
      }
    } else if (item.type === 'commandExecution') {
      const line = clip(`Shell ${item.command ?? ''}`, 500);
      once(line);
      if (completed && (item.status === 'failed' || (typeof item.exitCode === 'number' && item.exitCode !== 0))) {
        s.event('tool_error', `${line} failed${typeof item.exitCode === 'number' ? `: it ended ${item.exitCode}` : ''}`);
      }
    } else if (item.type === 'fileChange') {
      const line = clip(`Edit ${(item.changes || []).map((change) => change.path).join(', ')}`, 500);
      once(line);
      if (completed && item.status === 'failed') s.event('tool_error', `${line} failed`);
    } else if (item.type === 'mcpToolCall') {
      once(clip(`mcp__${item.server}__${item.tool}`, 500));
    } else if (item.type === 'dynamicToolCall') {
      once(summarise(item.tool, typeof item.arguments === 'object' ? item.arguments : {}));
    }
  }

  // A turn's end: counted, its tokens said, its change sent.
  async ended(turn) {
    const s = this.s;
    this.turnActive = false;
    this.turnId = null;
    s.turns += 1;
    const status = turn.status === 'failed' && turn.error?.message ? `failed: ${turn.error.message}` : (turn.status || 'completed');
    const used = this.tokens === null ? 'the tokens used are not known yet' : `${this.tokens.toLocaleString('en-US')} tokens used so far`;
    s.tokens = this.tokens;
    s.event('result', `a turn ended (${status}); ${used}`);
    await s.turnEnded();
    s.wake?.();
  }

  // The server ended. Unasked, that ends the session as an error.
  gone(why) {
    const s = this.s;
    for (const controller of [...this.asking.values()]) controller.abort();
    this.turnActive = false;
    if (!this.closing && !s.ending) {
      s.ending = 'error';
      s.event('error', `codex app-server ended (${why})`);
    }
    s.wake?.();
  }

  // ---- one stretch of work: a process, a thread, turn after turn ------------
  async open() {
    const s = this.s;
    this.closing = false;
    this.server = new AppServer({
      command: this.command,
      cwd: s.cwd,
      onRequest: (method, params, id) => this.answer(method, params, id),
      onNotification: (method, params) => this.heard(method, params),
      onExit: (why) => this.gone(why),
      ...(this.spawnFn ? { spawnFn: this.spawnFn } : {}),
    });
    await this.server.request('initialize', {
      clientInfo: { name: 'droost-cockpit-supervisor', title: 'Droost Cockpit supervisor', version: VERSION },
      capabilities: { experimentalApi: true, requestAttestation: false },
    });
    this.server.notify('initialized');
    // Whatever the person's own Codex config says: the sandbox stays on, and
    // a person, not Codex's reviewer, answers each approval.
    const settings = {
      cwd: s.cwd,
      model: s.model,
      approvalPolicy: this.policy(),
      approvalsReviewer: 'user',
      sandbox: 'workspace-write',
      developerInstructions: s.instructions(),
    };
    const opened = s.sessionId
      ? await this.server.request('thread/resume', { threadId: s.sessionId, ...settings })
      : await this.server.request('thread/start', { ...settings, dynamicTools: [ASK_TOOL] });
    if (!opened?.thread?.id) throw new Error('Codex answered no thread');
    s.sessionId = opened.thread.id;
    if (opened.model) s.model = opened.model;
  }

  async startTurn(text) {
    const s = this.s;
    s.stillWorking();
    s.status = 'running';
    this.turnActive = true;
    this.turnId = null;
    const started = await this.server.request('turn/start', {
      threadId: s.sessionId,
      input: words(text),
      approvalPolicy: this.policy(),
      approvalsReviewer: 'user',
      model: s.model,
    });
    if (this.turnActive && !this.turnId && started?.turn?.id) this.turnId = started.turn.id;
  }

  async stretch() {
    const s = this.s;
    try {
      await this.open();
      while (!s.ending) {
        if (!this.turnActive && s.queue.length) {
          await this.startTurn(s.queue.shift().message.content);
          continue;
        }
        await new Promise((resolve) => { s.wake = resolve; });
        s.wake = null;
      }
      // A turn interrupted by a pause or a stop ends first, so its change
      // is sent.
      const until = Date.now() + this.settleMs;
      while (this.turnActive && !this.server.exited && Date.now() < until) await new Promise((resolve) => { setTimeout(resolve, 20); });
      await this.turnDone;
    } catch (err) {
      if (!s.ending) {
        s.ending = 'error';
        s.event('error', err?.message || String(err));
      }
    } finally {
      s.stillWorking();
      this.closing = true;
      await this.server?.close();
      this.server = null;
      this.turnActive = false;
      this.turnId = null;
    }
  }
}
