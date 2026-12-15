// What the stand-in app-server does in a turn, by name: each play is given
// the server (notify, ask, item, tokens), the turn/start's params and the
// turn's number in this process, and answers how the turn ended.

const now = () => Date.now();
const said = (text) => ({ type: 'agentMessage', id: `msg-${now()}-${Math.random()}`, text, phase: null, memoryCitation: null, delivery: null, questions: null });
const shell = (id, command, rest = {}) => ({
  type: 'commandExecution', id, pluginId: null, scriptPath: null, command, cwd: '.', processId: null, source: 'agent', status: 'inProgress', commandActions: [], aggregatedOutput: null, exitCode: null, durationMs: null, ...rest,
});
const edit = (id, changes) => ({ type: 'fileChange', id, changes, status: 'inProgress' });
const first = (params) => params.input?.[0]?.text ?? '';

export const PLAYS = {
  // Says something and ends the turn: what it says is the first words when
  // asked to, and the tokens grow with each turn.
  talk: {
    async turn(srv, params, n) {
      srv.item(said(srv.args.echo ? `heard: ${first(params)}` : `Turn ${n} is done.`));
      srv.tokens(1200 * n);
      return { status: 'completed' };
    },
  },

  // A command that fails, a change to two files, and words: what the page
  // shows. The command's output and the change's content hold a secret.
  work: {
    async turn(srv) {
      const { secret } = srv.args;
      srv.item(said('Running the tests.'));
      srv.item(shell('c1', 'npm test'), { status: 'failed', exitCode: 1, aggregatedOutput: `FAIL ${secret}`, durationMs: 40 });
      srv.item(shell('c2', 'git status'), { status: 'completed', exitCode: 0, aggregatedOutput: `clean ${secret}` });
      srv.item(edit('f1', [
        { path: 'src/Footer.php', kind: { type: 'update', move_path: null }, diff: `+ $password = '${secret}';` },
        { path: 'src/footer.css', kind: { type: 'add' }, diff: '+ footer {}' },
      ]), { status: 'completed' });
      srv.tokens(4321);
      return { status: 'completed' };
    },
  },

  // One command and one file change that need approval, one after the other.
  approvals: {
    async turn(srv) {
      const { secret } = srv.args;
      const ids = () => ({ threadId: srv.threadId, turnId: srv.turnId, startedAtMs: now() });
      srv.notify('item/started', { threadId: srv.threadId, turnId: srv.turnId, item: shell('c1', 'ddev drush cr'), startedAtMs: now() });
      await srv.ask('item/commandExecution/requestApproval', { ...ids(), kind: 'command', itemId: 'c1', environmentId: null, command: 'ddev drush cr', cwd: '.', reason: 'It needs the network.' });
      srv.notify('item/started', { threadId: srv.threadId, turnId: srv.turnId, item: edit('f1', [{ path: '../shared/settings.php', kind: { type: 'update', move_path: null }, diff: `+ $token = '${secret}';` }]), startedAtMs: now() });
      await srv.ask('item/fileChange/requestApproval', { ...ids(), itemId: 'f1', reason: 'It writes outside the folder.' });
      srv.tokens(900);
      return { status: 'completed' };
    },
  },

  // A question through the tool the supervisor gave, then a tool it did not.
  asks: {
    async turn(srv) {
      const base = { threadId: srv.threadId, turnId: srv.turnId, namespace: null };
      await srv.ask('item/tool/call', { ...base, callId: 'call-1', tool: 'AskUserQuestion', arguments: { questions: srv.args.questions } });
      await srv.ask('item/tool/call', { ...base, callId: 'call-2', tool: 'Teleport', arguments: {} });
      return { status: 'completed' };
    },
  },

  // Waits on an approval in its first turn; resumed, says what it was told.
  waits: {
    async turn(srv, params) {
      if (/^Build/.test(first(params))) {
        srv.notify('item/started', { threadId: srv.threadId, turnId: srv.turnId, item: shell('c1', 'ddev drush sql-drop -y'), startedAtMs: now() });
        await srv.ask('item/commandExecution/requestApproval', { threadId: srv.threadId, turnId: srv.turnId, startedAtMs: now(), kind: 'command', itemId: 'c1', environmentId: null, command: 'ddev drush sql-drop -y', cwd: '.' });
        if (srv.over) return null;
        return { status: 'completed' };
      }
      srv.item(said(`resumed with: ${first(params)}`));
      srv.tokens(2000);
      return { status: 'completed' };
    },
  },

  // What the supervisor declines: Codex's own question, more permissions,
  // an MCP server's form, and a request it has no answer for.
  declines: {
    async turn(srv) {
      const base = { threadId: srv.threadId, turnId: srv.turnId };
      await srv.ask('item/tool/requestUserInput', { ...base, itemId: 'q1', questions: [{ id: 'q', header: 'Theme', question: 'Which theme?', isOther: true, isSecret: false, options: null }], isBlocking: true, autoResolutionMs: null });
      await srv.ask('item/permissions/requestApproval', { ...base, itemId: 'p1', environmentId: null, startedAtMs: now(), cwd: '.', reason: 'It wants the network.', permissions: { network: { enabled: true } } });
      await srv.ask('mcpServer/elicitation/request', { ...base, serverName: 'figma', mode: 'form', _meta: null, message: 'Pick a frame', requestedSchema: { type: 'object', properties: {} } });
      await srv.ask('account/chatgptAuthTokens/refresh', {});
      return { status: 'completed' };
    },
  },

  // The process ends in the middle of a turn.
  dies: {
    async turn() {
      process.stderr.write('panicked: the stand-in fell over\n');
      process.exit(3);
    },
  },
};
