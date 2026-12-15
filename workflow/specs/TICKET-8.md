# TICKET-8: Other agents under the supervisor: Codex first

## Summary

A seat says which agent its supervisor starts, Claude Code or Codex, and a
supervisor in a Codex seat hosts each ticket's session with Codex's own
app-server (`codex app-server`, JSON-RPC over stdio) the way it hosts Claude
Code through the Agent SDK. Codex's approvals of a command or a file change,
and the questions it asks through a tool the supervisor gives it, go to a
person on the Questions page, and the answer goes back into the session.
Pause, hand back, stop, the journal, the diff and the stuck-session watch
work for it. Its cost does not: Codex reports tokens, not dollars, so a
Codex session is not counted against the cost limits, and its page says so.
Two more things do not hold for it, and its page says which and why: the
supervisor's refusal of a gate run with nothing changed, and a droost
human-led hold released by a click (droost takes that answer from Claude
Code's dialog only).

Left out: any agent but Codex and Claude Code; Codex's own
`request_user_input` tool, MCP elicitations and permission-profile requests
(the supervisor declines those and says so on the session's page); Codex's
"allow for the rest of the session" and rule amendments (each approval is one
step, as for Claude Code); a dollar figure from Codex's usage estimate; the
gate guard for Codex; droost taking a human-led hold's answer from a Codex
session (droost's to build); a live Codex session (no criterion here needs a
signed-in Codex; it is a ticket of its own); the runner, which is unchanged;
Codex as the manager's desktop app, which already works over MCP.

Before it can be built: TICKET-8 waits on TICKET-1, which is in review and
not done, and is itself in the backlog. `workflow run` refuses it until a
person makes it ready and either marks TICKET-1 done or takes it off
`waits_on` (Questions for the owner, 1).

Follow-up tickets the builder files:

- A live Codex session under the supervisor, one ticket to review in a throwaway copy, written into `docs/live-run.md`.
- droost/workflow takes a human-led hold's answer given through a Codex session (droost's; filed here as TICKET-41 and TICKET-42 were).
- A Codex session's cost in dollars, from Codex's own estimate (`account/usage/read` with the thread), where its sign-in gives one.
- The supervisor refuses a Codex gate run with nothing changed, through Codex's hooks or its approvals.

## What Codex lets a host answer

Found in the Codex installed on this machine, not from memory: the `codex`
on `PATH` (`/opt/homebrew/bin/codex`, npm `@openai/codex` 0.107.0) does not
run, its binary is missing; a working one is
`/Applications/ChatGPT.app/Contents/Resources/codex`, `codex-cli
0.154.0-alpha.6.2`. Its help was read and its protocol generated with
`codex app-server generate-ts` and `generate-json-schema` (with and without
`--experimental`). Nobody signed in and nothing was run against a project.
Codex's documentation (learn.chatgpt.com/docs/app-server, codex-sdk,
non-interactive-mode, agent-approvals-security, hooks, config-reference,
and the app-server and TypeScript SDK READMEs in github.com/openai/codex)
was read for the lead at plan; where it is silent, this says so.

- **`codex exec`** runs a turn with nobody to ask: approvals are a policy
  set up front (`--ask-for-approval on-request|never`), and the binary
  says "request_user_input is not supported in exec mode". Its sandbox is
  read-only unless told otherwise; `--approve-for-me` sends approvals to
  Codex's automatic review, which is a model, not a person. Nothing lets a
  person answer an approval there. That is why the runner cannot relay a
  question. The TypeScript SDK "spawns the CLI and exchanges JSONL events
  over stdin/stdout" and has no way to answer an approval or a question,
  only settings given up front.
- **`codex app-server`** (help: "[experimental] Run the app server") speaks
  JSON-RPC over stdio, one JSON object per line, with no `jsonrpc` field.
  The client sends `initialize` (with `capabilities.experimentalApi: true`
  for the experimental fields) and then `initialized`; `thread/start`
  (`cwd`, `model`, `approvalPolicy`, `approvalsReviewer`, `sandbox`,
  `developerInstructions`, and, experimental, `dynamicTools`);
  `turn/start` (`threadId`, `input: [{type: "text", text}]`, and per-turn
  overrides of `model` and `approvalPolicy`); `turn/steer`;
  `turn/interrupt`; `thread/resume` (`threadId`).
- **Approvals are the server's requests to the client**, answered with a
  result: `item/commandExecution/requestApproval` (`command`, `cwd`,
  `reason`) and `item/fileChange/requestApproval` (`reason`; the files are
  in the `fileChange` item already started), each answered
  `{decision: "accept" | "acceptForSession" | "decline" | "cancel"}`, a
  command's also with a rule amendment. The documentation does not say how
  `cancel` differs from `decline`, or whether either ends the turn.
  `item/permissions/requestApproval`
  (a feature under development) and `mcpServer/elicitation/request` are
  the other two that wait on a person.
- **Who reviews an approval** is `approvalsReviewer`: `user`, `auto_review`
  or `guardian_subagent` (the last two have a model decide).
- **Approval policy** is `untrusted`, `on-request`, `never` or a granular
  set; **sandbox** is `read-only`, `workspace-write` or
  `danger-full-access`, with network off in `workspace-write` unless the
  person's config turns it on.
- **Questions.** Codex's own `request_user_input`
  (`item/tool/requestUserInput`) is marked experimental. In Codex's default
  mode the model has it only behind the feature
  `default_mode_request_user_input` ("under development", off), and its
  built-in instructions say to use it "only for optional questions", never
  for permission, and otherwise "Ask the user directly with one concise
  plain-text question", which ends the turn. A **dynamic tool** the client
  declares on `thread/start` is called as the server request
  `item/tool/call` (`tool`, `arguments`, `callId`) and answered
  `{contentItems: [{type: "inputText", text}], success}`; Codex keeps a
  thread's dynamic tools with it (its state database has a
  `thread_dynamic_tools` table, and a stored session names `dynamic_tools`),
  so a resumed thread has them.
- **A turn's end** is the notification `turn/completed` with the turn's
  `status` (`completed`, `interrupted`, `failed`) and `error`. Steps arrive
  as `item/started` and `item/completed` (`agentMessage`,
  `commandExecution` with `command`, `exitCode`, `aggregatedOutput`;
  `fileChange` with `changes`).
- **Cost** is tokens only: `thread/tokenUsage/updated` gives
  `tokenUsage.total.totalTokens` and the rest. No dollar figure comes with a
  turn. `account/usage/read` with a `threadId` may give
  `estimatedUsageUsdMicros`, "when a thread was requested and its billing
  route is available"; the documentation says that call gives token
  activity, and names dollars only for an account's monthly spend
  (`rateLimits.individualLimit`).
- **Stability.** Some methods and fields are behind `experimentalApi`, and
  the documentation makes no promise about the protocol's versions.
- **Hooks.** Codex has a `PreToolUse` hook that can deny a shell command,
  a patch or an MCP call before it runs, configured in a `hooks.json`
  (`$CODEX_HOME`, `.codex/` or `/etc/codex/`) or `[[hooks.PreToolUse]]` in
  `config.toml`. It is the way to a gate guard for Codex (a follow-up).
- **The environment of its commands.** `shell_environment_policy`'s
  `ignore_default_excludes` defaults to true: "Keep variables containing
  KEY, SECRET, or TOKEN before other filters run". So by default the
  commands Codex runs see the variables of the process that started it,
  secrets among them, as Claude Code's do.
- **Working by hand**: `codex resume [SESSION_ID]` resumes a recorded
  session by its id in the interactive CLI.

## Grounding

| Asked | Found | Evidence |
|---|---|---|
| Does a seat already say what sits in it? | Yes, as free text set when it is made and shown on the Agents pages; nothing reads it, and setup writes `droost` for the agent seat. The supervisor's choice needs a fixed value of its own | `droost-cockpit/src/Entity/Seat.php::What sits in it: claude-desktop, codex, claude-code.` |
| What does setup call the agent seat's host? | droost | `droost-cockpit/src/Command/SetupCommand.php::Seat::AGENT, $project, 'droost'` |
| What does the supervisor learn of its seat? | Its name, role and project | `droost-cockpit/src/Controller/Api/WorkItemsController.php::'seat' => ['name' => $seat->name, 'role' => $seat->role, 'project' => $seat->project?->slug]` |
| Does the supervisor start anything but Claude Code? | No: it finds `claude` or refuses to start | `droost-cockpit/supervisor/bin/supervisor.mjs::const which = spawnSync('/bin/sh', ['-lc', 'command -v claude']);` |
| Does the add-on's command need `claude` too? | Yes, it refuses before the supervisor reads the seat | `commands/host/cockpit-supervisor::cockpit-supervisor runs sessions with the claude command, signed in as you` |
| How does a question or an approval reach the page today? | The Agent SDK's `canUseTool` raises a request and waits for the sync | `droost-cockpit/supervisor/lib/session.mjs::canUseTool = async (tool, input, options = {}) => {` |
| Does anything here speak to Codex's app-server? | Nothing | `none: app-server` |
| Does anything answer a Codex approval request? | Nothing | `none: requestApproval` |
| Which modes does the cockpit know? | Claude Code's three | `droost-cockpit/src/Domain/Sessions.php::public const MODES = ['default', 'acceptEdits', 'auto'];` |
| Does the session page offer accept edits? | Yes, to every session | `droost-cockpit/templates/session/show.html.twig::accept edits: file changes need no asking` |
| What does the watch count as one command over and over? | A Bash step only | `droost-cockpit/src/Domain/Sessions.php::str_starts_with($command, 'Bash ')` |
| How does the gate guard see a gate run? | A Bash step, before it runs, through the SDK's hook | `droost-cockpit/supervisor/lib/guard.mjs::GATE_RUN.test(command)` |
| Is a cost known for any session but Claude Code's? | No; the Queue page says so | `droost-cockpit/templates/queue/index.html.twig::What it costs is known for a supervised Claude session; a run started another way is not counted.` |
| What does a session's budget come from? | The queue's answer, per project | `docs/supervisor-api.md::is what the project lets one session cost` |
| What is the journal when the model call fails? | The agent's own last words | `droost-cockpit/supervisor/lib/narrator.mjs::export function fallbackEntries(batch) {` |
| Live run: which sync answers end a session? | Any 401, 403, 404 or 409 (TICKET-35) | `droost-cockpit/supervisor/lib/session.mjs::if ([401, 403, 404, 409].includes(err.status)) {` |
| Live run: what stopped attempt 3? | A 404 from ddev's router taken as the cockpit's | `docs/live-run.md::The supervisor takes any 404 as the cockpit ending` |
| Live run: why did droost not reach the cockpit from the host? | The supervisor passes neither variable (TICKET-34) | `docs/live-run.md::droost run by the agent on the host cannot reach the cockpit` |
| Live run: what does the diff leave out? | Files git does not track (TICKET-36) | `droost-cockpit/supervisor/lib/session.mjs::const diff = this.git(this.cwd, 'diff', '--no-color', '--no-ext-diff', base, '--');` |
| Live run: what does a stopped supervisor say? | That a session is being closed, with none open (TICKET-40) | `droost-cockpit/supervisor/bin/supervisor.mjs::Stopping: the session is being closed.` |
| How does droost take a human's answer? | From the session's dialog; it refuses one relayed for a human-led hold | `README.md::and droost refuses` |
| What does the README say is not built? | Other agents go through the runner | `README.md::others go through the runner, which cannot relay a question.` |
| How is removing a seat refused while it works? | With a sentence that says to stop the session first | `droost-cockpit/src/Domain/Seats.php::which is open: stop it on its page first.` |

## Acceptance criteria

| ID | Criterion | Verified by |
|---|---|---|
| AC-1 | An agent seat says which agent its supervisor starts, Claude Code or Codex. Every seat there was, and every seat made without saying, says Claude Code. An admin chooses it as a seat is made, on the Agents page or with `cockpit seat:add --agent=codex`, and changes it on the seat's page; the Agents page and the seat's page show it, and `GET /work-items/v1/seat` and a ticket given by `POST /queue/next` carry it as `agent` (`claude-code` or `codex`). | `droost-cockpit/tests/SeatAgentTest.php::testSeatSaysWhichAgentItsSupervisorStarts`, `droost-cockpit/tests/CliTest.php::testSeatIsAddedWithTheAgentItsSupervisorStarts` |
| AC-2 | Changing a seat's agent is refused, with a sentence that says why: to anyone who is not an admin (403), for a manager's seat (it hosts no agent), for any value but `claude-code` and `codex`, and while the seat has an open session or holds a ticket in progress (stop the session or move the ticket first). No MCP tool sets it. | `droost-cockpit/tests/SeatAgentTest.php::testChangingAgentIsRefusedWithWhy` |
| AC-3 | A supervisor in a Codex seat hosts each ticket's session with `codex app-server` in the folder it works in (the checkout, or the ticket's worktree with `--worktrees`), gives it the first words as its first turn, and the session's page and `session_get` say its agent is Codex; a supervisor in a Claude Code seat hosts Claude Code as before. Each needs only its own agent's command: in a Codex seat on a machine where `codex --version` does not succeed, the supervisor refuses to start with one line that says so, and it does not ask for `claude`. | `droost-cockpit/supervisor/test/codex.test.mjs::a Codex session runs codex app-server in its folder`, `droost-cockpit/supervisor/test/codex.test.mjs::Codex runs there and is told where it works`, `droost-cockpit/supervisor/test/dispatch.test.mjs::a Codex seat needs only codex`, `droost-cockpit/supervisor/test/dispatch.test.mjs::a Claude Code seat still needs claude`, `droost-cockpit/tests/SeatAgentTest.php::testCodexSessionsPageSaysWhatHoldsForIt` |
| AC-4 | A Codex session runs in Codex's `workspace-write` sandbox and asks a person for what goes beyond it: in `auto` (the default) whenever Codex asks (`on-request`), in `default` for every command Codex does not count safe (`untrusted`). Every approval goes to a person and none to Codex's own reviewer, and the supervisor never gives Codex a setting that turns approvals or the sandbox off. `acceptEdits` is refused for a Codex session, at the supervisor's start, on the session's page and by `session_command`, with a sentence that says why. | `droost-cockpit/supervisor/test/codex.test.mjs::the modes map onto Codex`, `droost-cockpit/supervisor/test/dispatch.test.mjs::a Codex seat refuses --mode=acceptEdits and --max-cost`, `droost-cockpit/tests/SeatAgentTest.php::testCodexSessionsPageSaysWhatHoldsForIt` |
| AC-5 | A question a Codex session asks with the `AskUserQuestion` tool the supervisor gives it reaches the Questions page with its words and option labels unchanged, and the person's answer reaches the session as that tool's result; an answer on record is given to it, and a near question is offered one, as for a Claude Code session. | `droost-cockpit/supervisor/test/codex.test.mjs::a question through the AskUserQuestion tool reaches the cockpit word for word`, `droost-cockpit/supervisor/test/codex.test.mjs::an answer from the record reaches a Codex session as any answer`, `droost-cockpit/tests/SeatAgentTest.php::testCodexSessionsQuestionMeetsTheRecord` |
| AC-6 | A command or a file change that a Codex session needs approval for is an approval on the Questions page that names the command, or the files the change touches, and never their content. Allowed, the step runs; denied, it does not run, and the person's words, when they gave any, reach the agent; one withdrawn by a pause or a stop is cancelled in Codex. | `droost-cockpit/supervisor/test/codex.test.mjs::a command and a file change that need approval name the command and the files`, `droost-cockpit/supervisor/test/codex.test.mjs::pause interrupts the turn, cancels what waited`, `droost-cockpit/supervisor/test/codex.test.mjs::stop ends the turn and the codex process, and cancels what waited` |
| AC-7 | *Pause* on a Codex session's page interrupts its turn and shows the command to work in it by hand, `cd <the folder> && codex resume <its thread id>`; *Hand it back* goes on in that same thread with what the person wrote, after what they did by hand; *Stop* ends the turn and the `codex` process. | `droost-cockpit/supervisor/test/codex.test.mjs::pause interrupts the turn, cancels what waited, ends the process and says how to work in the thread`, `droost-cockpit/supervisor/test/codex.test.mjs::stop ends the turn and the codex process` |
| AC-8 | A Codex session's page shows its steps as a Claude Code session's does: what the agent says, each command in one line (`Shell <command>`), each file change by the files it touches (`Edit <paths>`), and each command that failed; no command output, file content or environment variable is sent to the cockpit. Its turns are counted, its diff is sent as each turn ends, and its journal is written: by the small model call when the `claude` command is on the machine, and from the agent's own words when it is not. One `Shell` command five times in a row is *repeating*, and the cockpit pauses the session. | `droost-cockpit/supervisor/test/codex.test.mjs::steps are lines as a Claude Code session`, `droost-cockpit/supervisor/test/codex.test.mjs::journal is the small model call with claude on the machine`, `droost-cockpit/tests/WatchTest.php::testRepeatingShellCommandIsPaused` |
| AC-9 | A Codex session's cost is not known in dollars: its page says so and why (Codex reports tokens, not dollars), each turn's end line says the tokens used so far, it adds nothing to a day's cost, the Queue page says a Codex session's cost is not counted, a project's limit on one session's cost is said once in the session's events not to hold for it, and a supervisor in a Codex seat started with `--max-cost` refuses to start, saying why. | `droost-cockpit/supervisor/test/codex.test.mjs::sends no cost, says its tokens`, `droost-cockpit/supervisor/test/dispatch.test.mjs::a Codex seat refuses --mode=acceptEdits and --max-cost`, `droost-cockpit/tests/SeatAgentTest.php::testCodexSessionsPageSaysWhatHoldsForIt` |
| AC-10 | A Codex session's page says, in a line each, what does not hold for it and why: the supervisor's refusal of a gate run with nothing changed (it sees a Codex command only once it has run, unless Codex asks first), and a droost human-led hold released by a click (droost takes that answer from Claude Code's dialog or a person's terminal, not from Codex). A Claude Code session's page says neither. | `droost-cockpit/tests/SeatAgentTest.php::testCodexSessionsPageSaysWhatHoldsForIt`, `droost-cockpit/tests/SeatAgentTest.php::testClaudeCodeSessionsPageSaysNoneOfIt` |

## Test plan

- **Supervisor (Node, `droost-cockpit/supervisor/test/`).** A new
  `codex.test.mjs` drives the Codex host against a stand-in app-server: a
  small Node script under `test/` that reads and writes JSON lines on stdio,
  plays a script each test gives it (send a server request, a notification,
  end a turn) and records what the supervisor sent. With the existing
  `FakeCockpit` it proves AC-3 (what `thread/start` and `turn/start` carry:
  `cwd`, the first words, `approvalsReviewer: "user"`, `sandbox:
  "workspace-write"`; the worktree's folder with `--worktrees`), AC-4 (the
  policy for each mode; nothing that turns approvals off is ever sent),
  AC-5 (a dynamic tool call raised as a question word for word and answered
  as the tool's result; a `from_record` answer told as the record's), AC-6
  (accept, decline with the words sent on, cancel on pause and stop; the
  request names the command or the paths and holds no content), AC-7
  (`turn/interrupt`, the break-glass line, a new process and
  `thread/resume` on hand back, the process ended on stop), AC-8 (the
  event lines, nothing of `aggregatedOutput` in any sync, the diff at
  `turn/completed`, the journal through the stand-in `queryFn` and its
  fallback without one) and AC-9 (the tokens in the turn's end line, no
  `cost_usd` above 0, the project's limit said once). `dispatch.test.mjs`
  gains the start refusals (AC-3's missing or broken `codex`, AC-4's
  `--mode=acceptEdits`, AC-9's `--max-cost`) through the supervisor's
  command, and that a Claude Code seat still needs `claude`.
- **Cockpit (PHPUnit, `droost-cockpit/tests/`).** AC-1 and AC-2 through
  `Seats`, the Agents pages (`PagesTest`), `cockpit seat:add` (`CliTest`),
  `GET /seat` and `POST /queue/next` (`WorkItemsApiTest`, `QueueTest`), and
  that no MCP tool takes `agent` (`McpTest`). AC-3's session record and
  AC-4's refusal of `acceptEdits` through `Sessions` and the session page
  (`SessionsTest`). AC-8's `Shell` repeat through `WatchTest`. AC-9's and
  AC-10's sentences on the session page and the Queue page, and their
  absence for a Claude Code session (`PagesTest`).
- **By hand.** The seat's page with its agent and the form to change it,
  and a Codex session's page (seeded through the API, no Codex running),
  in the light and dark themes and in a narrow pane.

## Documentation

- `README.md`: the Agents page's row (which agent a seat's supervisor starts); "Host an agent's session: the supervisor" (a Codex seat: `codex` on the PATH and signed in, what works and what does not, the network of Codex's sandbox, and which of the supervisor's variables its commands see and how to keep secrets from them); the queue's line on cost (a Codex session is not counted); the line for "Other agents under the supervisor" in "What is not built", now for agents other than Claude Code and Codex, and a line for a live Codex session not yet seen
- `docs/supervisor-api.md`: `agent` in `GET /seat`, `POST /queue/next` and a session; the `Shell` and `Edit` event lines; what the supervisor does for a Codex seat
- `docs/design.md`: why Codex is hosted through its app-server, why its questions come through a tool the supervisor gives it, how the modes map, and why its cost is not counted

## Decisions

- **Codex's app-server, not `codex exec` or an SDK.** The app-server is
  the one way Codex lets a host answer an approval: it asks the client and
  waits. `codex exec` sets a policy up front and asks nobody. Turned down:
  `@openai/codex-sdk`, which runs the CLI over JSONL and cannot answer an
  approval, and a package for JSON-RPC: the protocol
  is JSON lines over a child's stdio, a few hundred lines of Node, and the
  supervisor keeps its one package.
- **Codex asks a person through a tool the supervisor gives it, named
  `AskUserQuestion`, with Claude Code's input** (`questions`, each
  `question`, `header`, `options` with `label` and `description`,
  `multiSelect`). The cockpit's first words, the supervised note and
  droost's skills already say "ask with AskUserQuestion", and the request
  raised is the `question` it is today, so the record, offers and droost's
  word-for-word match carry over. Turned down: Codex's own
  `request_user_input`, which default mode has only behind a feature under
  development and which Codex's instructions keep to optional questions;
  reading a turn that ends with a question as a question, which is
  guessing (such a turn leaves the session idle, its last words on its
  page, and a message from the page answers it, as today); an MCP server of
  the supervisor's, a second protocol for one tool.
- **The seat holds the choice, in a column of its own** (`agent`:
  `claude-code` or `codex`). The free-text `host` describes a seat for a
  person and says `droost` for every seat setup made; reading it would
  start whatever someone once typed. An admin sets it, as an admin makes
  seats; a change waits until the seat holds no open session and no ticket
  in progress, as removing a seat does. The supervisor reads it from the
  queue's answer when it is given a ticket, so a change between tickets
  holds from the next one. There is no `--agent` flag: a flag that
  disagreed with the seat would make the cockpit's page wrong. A session
  keeps the agent it was opened with.
- **The modes map onto Codex's, and none skips anything.** The supervisor
  always passes `sandbox: workspace-write` and `approvalsReviewer: user`,
  whatever the person's Codex config says, so a config with
  `danger-full-access` or `auto_review` does not reach a hosted session.
  `auto` is `on-request`, `default` is `untrusted`. `acceptEdits` has no
  match: in `workspace-write` Codex already makes file changes inside the
  folder without asking, so it is refused for a Codex session rather than
  given a meaning it does not have.
- **One step at a time.** An allowed approval is `accept` and a denied one
  `decline`, as the page's two buttons say; one withdrawn is `cancel`.
  `acceptForSession` and rule amendments are never sent: the person
  approved one step. Codex's `decline` carries no words, so the person's
  words go to the agent with `turn/steer`. What `cancel` does beyond
  refusing the step is not documented; the supervisor has already
  interrupted the turn on a pause or a stop, so it relies on nothing more.
  A permission-profile request
  and an MCP elicitation are declined at once with an `error` event on the
  session's page that names them.
- **Pause ends the `codex` process; hand back starts a new one.** A person
  works by hand with `codex resume <thread id>`, in another process, and
  the thread the app-server held in memory would not have their turns; a
  new process and `thread/resume` read the thread as it now is, its
  `AskUserQuestion` tool included.
- **Steps are named for what they are.** A Codex command is `Shell
  <command>`, not `Bash`, since Codex runs it in the person's shell; a file
  change is `Edit <paths>`. The cockpit's watch counts `Shell` as it counts
  `Bash`. A command's output and a change's content stay on the machine,
  as a tool's input does today.
- **Cost: tokens, said; nothing counted.** The supervisor sends no
  `cost_usd`, puts the tokens in each turn's end line, refuses
  `--max-cost` for a Codex seat (a limit it cannot keep), and says once in
  the session's events that the project's limit for one session does not
  hold. As with the runner, the day's cost does not count the session.
  Turned down for now: Codex's `estimatedUsageUsdMicros`, given only on
  some sign-ins and not seen at plan (a follow-up ticket).
- **The journal stays Claude's small model call** when `claude` is on the
  machine, and is the agent's own words when it is not, through the
  fallback the narrator already has. Turned down: writing it with Codex,
  a second paid call nobody counts.
- **The environment and the network are the person's Codex config.** The
  supervisor sets no `shell_environment_policy` and no network access.
  By Codex's default the commands it runs see the supervisor's whole
  environment, names with TOKEN included, as Claude Code's do: so
  `DROOST_COCKPIT_URL` and `DROOST_COCKPIT_TOKEN`, exported where the
  supervisor starts (the README's way round TICKET-34), reach droost run
  by a Codex agent, and so does every other secret in that shell, as for
  Claude Code. The seat's token is the one droost needs to reach the
  cockpit, and it is an agent seat's, which cannot move a ticket or answer
  a question. A person who keeps other secrets from the agent sets
  `ignore_default_excludes = false` or an exclude in their Codex config,
  and lets the two through with `shell_environment_policy.set` or
  `include_only`; the README says so. Turned down: the supervisor setting
  the policy itself, which would differ from what the person's own Codex
  does and from Claude Code. Codex's `workspace-write` sandbox has no
  network unless the person's config turns it on, so droost reaching the
  cockpit, composer and `ddev` each ask for approval otherwise; the README
  says how to let them through. TICKET-34's fix (the address and token in
  the session's environment) should name Codex sessions too.
- **One cockpit side, two agents.** The sync, requests, commands, pause
  loop, diff and report stay one class; what talks to the agent is a
  driver, Claude Code's or Codex's. So the fixes of TICKET-35, TICKET-36
  and TICKET-40 hold for both.

## The live run's findings, for a Codex session

| Ticket | Does a Codex session meet it? | TICKET-8 |
|---|---|---|
| TICKET-34, droost on the host cannot reach the cockpit | Yes: it runs on the host too, and Codex's sandbox and environment policy stand between its commands and the cockpit as well | works round it as the README does today (export both variables in the shell that starts the supervisor; let the network through in Codex's config); does not wait |
| TICKET-35, a router's 404 ends a session | Yes: the sync is shared | builds on it: its fix to the shared sync covers Codex; does not wait |
| TICKET-36, the diff leaves out new files | Yes: the diff is shared | builds on it; does not wait |
| TICKET-37, the run page names gates that were off | Yes: it is the cockpit's page | unrelated to the agent |
| TICKET-38, a blocked seat stays blocked | Yes: the look for work is shared | unrelated to the agent |
| TICKET-39, two full stops | Yes | unrelated to the agent |
| TICKET-40, a stopped supervisor waits | Yes: the loop is shared | builds on it; does not wait |
| TICKET-41, droost in the container has no `.git` | Yes, if the agent runs droost there | works round it as the README does (droost on the host) |
| TICKET-42, the run project's gates | Yes: it is the project's | unrelated to the agent |
| TICKET-43, TICKET-44, TICKET-45 | They are live runs and an update still to be seen | a live Codex run is a follow-up of its own |

None is needed for a criterion here. A live Codex run would wait on
TICKET-34, TICKET-35, TICKET-41 and TICKET-42, as a second live Claude Code
run does.

## Questions for the owner

1. **TICKET-8 waits on TICKET-1, which is in review and not done.** The
   live run found what it was asked to find, and it is written in
   `docs/live-run.md` and TICKET-34 to TICKET-45; it did not reach a
   ticket's end. Recommended: build TICKET-8 now. It needs TICKET-1's
   findings, not a finished droost run. You make TICKET-8 ready and take
   TICKET-1 off its `waits_on` (or mark TICKET-1 done, if you judge it
   done).
2. **A Codex session's cost is not counted.** Codex reports tokens, not
   dollars, so a project's "a day may cost" and "one session may cost" do
   not hold for it. Recommended: give a Codex seat tickets as any other
   seat, with the session's page and the Queue page saying its cost is not
   counted, as the runner's is not today. The other answer: a project with
   a cost limit gives no ticket to a Codex seat.
3. **Building on what Codex marks experimental.** The app-server ("[experimental]"
   in Codex's own help) and its dynamic tools (an experimental field) are
   the only way Codex lets a host answer for it. A Codex update may change
   them, and a Codex seat would then fail its sessions with an error that
   says so, until the supervisor is changed. Recommended: build on them,
   and the supervisor prints the Codex version it found as it starts.

## Approach

- **The seat's agent.** A migration adds `seats.agent` and
  `agent_sessions.agent`, each `VARCHAR(16) NOT NULL DEFAULT
  'claude-code'`. `Seat::AGENTS = ['claude-code', 'codex']`.
  `Domain\Seats::create()` takes the agent; a new `Seats::setAgent()` holds
  AC-2's refusals (admin only, agent seats only, the two values, not at
  work: reuse the open-session and in-progress checks that removing a seat
  makes in `Seats`).
  `WorkItemsController::seat()` adds `agent`; `Queue::next()` adds `agent`
  to its answer; `Sessions::open()` copies the seat's agent onto the
  session and `shape()` returns it. `cockpit seat:add --agent=…`;
  `seat:list` shows it. Pages: a select on `templates/agent/form.html.twig`,
  the agent on `agent/show.html.twig` and the Agents list, and a small form
  on the seat's page posting to a new `POST /agents/{name}/agent` in
  `AgentController`, with its own CSRF token.
- **The session page** (`templates/session/show.html.twig`): an *Agent*
  row; for Codex, the cost row says it is not known and why, the mode
  select offers `auto` and `default` only, and two lines say what does not
  hold (AC-10). `Sessions::command()` refuses `acceptEdits` for a Codex
  session; `sync()` ignores it. `Sessions::repeat()` counts `Shell ` as
  `Bash `. The Queue page's sentence on cost names Codex.
- **The supervisor.** `lib/session.mjs` keeps `SupervisedSession` (sync,
  `ask`, commands, the pause loop, diff, report) and calls a driver for
  the agent. Claude Code's driver is what `stretch()`, `take()`,
  `canUseTool` and `hooks()` do now, moved to `lib/claude.mjs`. A new
  `lib/codex.mjs` spawns `codex app-server` in the session's folder,
  writes and reads JSON lines, `initialize`s with `experimentalApi: true`,
  starts the thread (`cwd`, `model`, `approvalPolicy`, `approvalsReviewer:
  "user"`, `sandbox: "workspace-write"`, `developerInstructions`: the
  supervised note and, in a worktree, `worktreeNote()`, and
  `dynamicTools: [AskUserQuestion]`), and turns the server's requests into
  `ask()` calls and its notifications into events: `agentMessage` as
  `text`, `commandExecution` as `tool` (`Shell <command>`) and, with a
  non-zero `exitCode`, `tool_error` naming the command and the exit code,
  never the output; `fileChange` as `tool` (`Edit <paths>`);
  `turn/completed` as the turn's end (count it, send the diff, go idle);
  `thread/tokenUsage/updated` for the end line. The session id the cockpit
  keeps is the thread id. A `mode` command changes `approvalPolicy` on the
  next `turn/start`; a `model` command its `model`. Pause:
  `turn/interrupt`, end the process, break glass
  `cd "<cwd>" && codex resume <thread id>`; hand back: a new process,
  `thread/resume`, `turn/start` with the person's words. Stop:
  `turn/interrupt` and end the process. Check every request and
  notification against the schema `codex app-server generate-ts
  --experimental --out <dir>` writes for the installed Codex.
- **Starting.** `bin/supervisor.mjs` reads the seat's agent from `GET
  /seat` as it starts and checks only that agent's command (`codex
  --version` must succeed, and its version is printed); `--mode=acceptEdits`
  and `--max-cost` are refused for a Codex seat; `claude`, when found, is
  used for the journal. It takes each session's agent from the queue's
  answer, and when that is an agent whose command it did not find, ends
  the queue's session as an error that says so and lets go of the ticket,
  as `work()` does for a worktree that cannot be made.
  `commands/host/cockpit-supervisor` no longer refuses without `claude`
  (the supervisor says what is missing for the seat it sits in) and its
  description names Codex.
- **On this machine** the `codex` on the PATH does not run (npm 0.107.0,
  its binary missing); `/Applications/ChatGPT.app/Contents/Resources/codex`
  does. The tests use the stand-in app-server and never a real Codex.
- **From earlier tickets:** the queue opens the session with the ticket
  (TICKET-9's lock), the worktree and `worktreeNote()` (TICKET-11), the
  live pages' `SessionChanged` (TICKET-5), offers of answers on record
  (TICKET-10), and the per-project rule `mayUse()` (TICKET-3), none of
  which changes.

## Realized

### Why

- **The Claude Code side moved, unchanged, into a driver.** `canUseTool`,
  the SDK's messages, the hooks and the SDK's query are in
  `supervisor/lib/claude.mjs`; the session keeps the sync, the requests,
  the commands, the pause loop, the diff and the report, and asks its
  driver for the rest (`stretch`, `interrupt`, `setMode`, `setModel`,
  `breakGlass`). The 39 tests the supervisor had pass as they were.
- **A question raised by either agent is one method of the session**
  (`questions()`), so a Codex question meets the record, its offers and the
  report as a Claude Code one does.
- **The cockpit enforces what does not hold, not only the supervisor.** A
  Codex session's `cost_usd` is not kept, a Codex session is left out of a
  day's cost (`Queue::spentToday`), its `budget_usd` is null, and
  `acceptEdits` is refused at `Sessions::open`, `command` and `sync`, so a
  supervisor that sends otherwise changes nothing.
- **A denied approval's words go to the agent after the decline**, with
  `turn/steer`; when the turn has ended by then they are the next turn's
  first words.
- **A request Codex withdraws itself** (`serverRequest/resolved`) is
  withdrawn in the cockpit too; a pause or a stop cancels in Codex what
  waited.
- **A turn interrupted by a pause or a stop is let end** (up to five
  seconds) before the process is ended, so its diff is sent and it is
  counted.
- **A supervisor checks the agents' commands once, as it starts**: `claude`
  and `codex --version`, both through a login shell as `claude` was found
  before. A ticket whose session runs an agent whose command was not found
  then ends the queue's session as an error and lets go of the ticket, as a
  worktree that cannot be made does.
- **A manager's seat is made with Claude Code only** and its agent is not
  changed; `GET /seat` says `claude-code` for it, and the pages show no
  agent for it.
- Not in the spec, decided here: a Codex approval's `title` is "Run a
  command" or "Change files"; Codex's `item/tool/requestUserInput` is
  answered with no answers, a permission-profile request with an empty grant
  for the turn, an MCP elicitation with `decline`, and a request the
  supervisor has no answer for with a JSON-RPC error; a Codex agent's
  `dynamicToolCall` and `mcpToolCall` are lines of their own on the page.

### What

- The cockpit: `seats.agent` and `agent_sessions.agent`
  (`migrations/Version20261215131900.php`, default `claude-code`);
  `Seat::AGENTS`; `Seats::create()` takes the agent and `Seats::setAgent()`
  holds AC-2's refusals, sharing `refuseAtWork()` with removing a seat;
  `agent` in `GET /seat`, in `POST /queue/next`'s answer and in a session's
  shape; `Sessions::modes()`, `CODEX_MODES` and `NO_ACCEPT_EDITS`; `Shell`
  counted by the repeat watch; `cockpit seat:add --agent`, and `seat:list`
  shows it. Pages: the agent on the new-seat form, a column on the Agents
  page, a row and an admin's form on the seat's page (`POST
  /agents/{name}/agent`, `AgentController::agent()`), and on a Codex
  session's page its agent, its cost not known, its two modes and the card
  *What does not hold for Codex*; the Queue page's sentence on cost.
- The supervisor: `lib/codex.mjs` (the app-server as a child process and
  the Codex driver), `lib/claude.mjs`, `lib/words.mjs` (the supervised note
  and a step's line); `lib/session.mjs` picks the driver by `agent`;
  `lib/dispatch.mjs`'s `work()` takes `cannot`; `bin/supervisor.mjs` reads
  the seat's agent, checks its command and refuses `--mode=acceptEdits` and
  `--max-cost` for Codex; `lib/narrator.mjs`'s report says a cost in tokens.
  `commands/host/cockpit-supervisor` no longer refuses without `claude`.
- Tests: `supervisor/test/codex.test.mjs` against
  `supervisor/test/codex-stand-in.mjs`, a stand-in app-server that plays
  `supervisor/test/codex-plays.mjs` and records what it was sent;
  `dispatch.test.mjs` starts the supervisor's own command against a
  stand-in cockpit on 127.0.0.1 and a stand-in `codex`;
  `tests/SeatAgentTest.php`, and a test each in `CliTest` and `WatchTest`.
- Filed: TICKET-51 (a live Codex session), TICKET-52 (droost takes a hold's
  answer through Codex), TICKET-53 (a Codex session's cost in dollars),
  TICKET-54 (the gate guard for Codex).

### How to check it

```bash
npm test --prefix droost-cockpit/supervisor
ddev exec 'cd droost-cockpit && vendor/bin/phpunit --filter "SeatAgentTest|testSeatIsAddedWithTheAgent|testRepeatingShellCommandIsPaused"'
```

By hand: `ddev exec 'cd droost-cockpit && php bin/console cockpit:seat:add
try-codex --role=agent --project=harbour --agent=codex'`, then open
`/agents/try-codex` signed in as `chad`: it says its supervisor starts
Codex, with a form to change it. Open a session with that token (`POST
/work-items/v1/sessions`) and its page says Codex, its cost not known, two
modes and what does not hold. Started in that seat on a machine without a
working `codex`, `node droost-cockpit/supervisor/bin/supervisor.mjs
--url=… --token-file=…` refuses in one line. Remove the seat afterwards.
