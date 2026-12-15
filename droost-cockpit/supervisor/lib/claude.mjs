// What talks to Claude Code for a supervised session: its session through
// the Agent SDK, kept open across turns.
//
// A question the agent asks with AskUserQuestion, and each step that needs
// approval, reach the SDK's canUseTool and are raised in the cockpit by the
// session. The gate guard sees each Bash step before it runs, through the
// SDK's hook.
import { clip, summarise } from './words.mjs';

export class ClaudeDriver {
  constructor(session) {
    this.s = session;
    this.q = null;
    this.toolNames = new Map();
  }

  // The command a person runs to work in the session by hand.
  breakGlass() {
    const s = this.s;
    return s.sessionId ? `cd ${JSON.stringify(s.cwd)} && claude --resume ${s.sessionId}` : '';
  }

  async interrupt() {
    await this.q?.interrupt();
  }

  async setMode(mode) {
    await this.q?.setPermissionMode(mode);
  }

  async setModel(model) {
    await this.q?.setModel(model);
  }

  canUseTool = async (tool, input, options = {}) => {
    const s = this.s;
    if (tool === 'AskUserQuestion') {
      const answers = await s.questions(input?.questions, options.signal);
      if (!answers) {
        return { behavior: 'deny', message: 'The supervisor paused or stopped before a person answered.', interrupt: true };
      }
      s.guard.note('AskUserQuestion', {});
      return { behavior: 'allow', updatedInput: { ...input, answers } };
    }
    const line = summarise(tool, input);
    const answer = await s.ask(
      { kind: 'approval', tool, title: clip(options.title || '', 250), reason: clip(options.decisionReason || '', 1900), summary: line },
      `approval for ${line}`,
      options.signal,
    );
    if (answer?.decision === 'allow') {
      s.people.push(`${answer.by || 'A person'} approved ${clip(line, 160)}`);
      return { behavior: 'allow', updatedInput: input };
    }
    if (answer) s.people.push(`${answer.by || 'A person'} denied ${clip(line, 160)}${answer.message ? ` (${clip(answer.message, 160)})` : ''}`);
    return { behavior: 'deny', message: answer?.message || (answer ? 'Denied by the person supervising.' : 'The supervisor paused or stopped before a person answered.'), interrupt: !answer };
  };

  // One of the agent's own messages. Answers true when it ends a turn.
  take(message) {
    const s = this.s;
    if (message.type === 'system' && message.subtype === 'init') {
      s.sessionId = message.session_id;
      if (message.model) s.model = message.model;
    } else if (message.type === 'assistant') {
      for (const block of message.message?.content || []) {
        if (block.type === 'text' && block.text?.trim()) {
          s.lastText = clip(block.text, 3900);
          s.event('text', block.text);
        } else if (block.type === 'tool_use') {
          this.toolNames.set(block.id, block.name);
          s.event('tool', summarise(block.name, block.input));
        }
      }
    } else if (message.type === 'user' && Array.isArray(message.message?.content)) {
      for (const block of message.message.content) {
        if (block.type !== 'tool_result' || !block.is_error) continue;
        const text = typeof block.content === 'string' ? block.content : (block.content || []).map((c) => c.text || '').join(' ');
        s.event('tool_error', `${this.toolNames.get(block.tool_use_id) || 'a step'} failed: ${text}`);
      }
    } else if (message.type === 'result') {
      if (typeof message.total_cost_usd === 'number') s.costUsd = message.total_cost_usd;
      if (typeof message.num_turns === 'number') s.turns = message.num_turns;
      s.event('result', `a turn ended (${message.subtype})${message.result ? `: ${message.result}` : ''}`);
      if (s.maxCostUsd && s.costUsd >= s.maxCostUsd && !s.ending) {
        // Over what a person said it may cost: paused for them, never left
        // running and never quietly ended.
        s.event('error', `the work has cost $${s.costUsd.toFixed(2)}, over the $${s.maxCostUsd.toFixed(2)} it was given: paused for a person to decide`);
        s.overBudget = true;
        s.end('pause');
      }
      return true;
    }
    return false;
  }

  hooks() {
    const s = this.s;
    return {
      PreToolUse: [{ hooks: [async (input) => {
        const reason = s.guard.check(input.tool_name, input.tool_input);
        if (!reason) return {};
        s.event('guard', `refused a gate run with nothing changed: ${summarise(input.tool_name, input.tool_input)}`);
        return { hookSpecificOutput: { hookEventName: 'PreToolUse', permissionDecision: 'deny', permissionDecisionReason: reason } };
      }] }],
      PostToolUse: [{ hooks: [async (input) => {
        s.guard.note(input.tool_name, input.tool_input);
        return {};
      }] }],
    };
  }

  // One stretch of the agent working, from the first message in the
  // session's input to its end.
  async stretch() {
    const s = this.s;
    this.q = s.queryFn({
      prompt: s.input(),
      options: {
        cwd: s.cwd,
        resume: s.sessionId || undefined,
        settingSources: ['user', 'project', 'local'],
        systemPrompt: { type: 'preset', preset: 'claude_code', append: s.instructions() },
        permissionMode: s.mode,
        model: s.model,
        canUseTool: this.canUseTool,
        hooks: this.hooks(),
        pathToClaudeCodeExecutable: s.claudePath,
      },
    });
    try {
      for await (const message of this.q) {
        s.stillWorking();
        if (this.take(message)) await s.turnEnded();
      }
    } catch (err) {
      if (!s.ending) {
        s.ending = 'error';
        s.event('error', err?.message || String(err));
      }
    } finally {
      s.stillWorking();
      this.q = null;
    }
  }
}
