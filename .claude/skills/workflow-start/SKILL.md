---
name: workflow-start
description: Begin a NEW run of this repository's workflow (plan → code → test → document) on a ticket. REQUIRED before changing the cockpit, the supervisor, the add-on or the workflow itself. Opens the run, writes the spec, and stops at plan's hold for the person's yes; workflow-continue takes it from there.
---

Begin a **new** run. A run is where every change to this repository starts:
the moment intent turns from talking about a change to making it, this is the
first move, and never a write to the code. `/workflow-continue` works the run
already open; `/workflow-status` reads it without changing anything.

The command is `workflow/bin/workflow` (below, `workflow`). The reference is
`workflow/README.md`.

## First, do not start a second run

```bash
workflow/bin/workflow status
```

If a run is open, go on with it (`/workflow-continue`). Giving one up is the
person's call: `workflow reset --force`.

## Which ticket

A run is on a ticket, and the ticket must be `ready`.

- The person named one: `workflow ticket show <id>`.
- They asked what is next: `workflow next`.
- They asked for something no ticket holds: file it,
  `workflow ticket new "<what is wanted>"`, and write its Summary, Why and
  Done when in their words.

**Ready is the person's word to build it.** When they asked for this change
in the conversation, that is their word: `workflow ticket move <id> ready`,
and say that you did. Never make ready a ticket nobody asked for, and never
make one ready to get past a refusal.

## Open the run, then plan

1. **Open it.** `workflow run --ticket=<id>`. It wants a clean checkout, so
   that what the run changed is the run's own: if it refuses over
   uncommitted work, tell the person what is there and let them decide
   (commit, stash, or `--allow-dirty`). Do not stash or discard their work
   yourself.
2. **Show where the run is.** If you hold task tools, create one task per
   phase now (plan, code, test, document) and keep them current as the run
   moves. The phases are the spine; your own steps do not go beside them.
3. **Look first, propose second.** The most expensive mistake here is
   planning against a cockpit that does not exist: a rule already in a
   domain service, a page that already shows it, a tool that already does
   it. Read before writing:
   - `README.md` (the pages, the tools, "What is not built") and
     `docs/design.md` (why it is built this way, what the owner decided);
   - the code the ticket touches: the rules are in
     `droost-cockpit/src/Domain/`, the pages in `src/Controller/` and
     `templates/`, the MCP tools in `src/Mcp/`, the API in
     `src/Controller/`, the supervisor in `droost-cockpit/supervisor/`;
   - the tests of that part, in `droost-cockpit/tests/`: they say what is
     promised today.
4. **Write the spec** at the path `run` printed, from
   `workflow/templates/spec.md`. During plan, write the spec and the ticket
   and nothing else: `plan_wrote_no_code` holds the phase otherwise.
   - **Grounding**: one row per thing you looked up, with what you found
     and a citation the project can confirm: `` `file` ``,
     `` `file::words it holds` ``, or `` `none: words` `` for something
     you looked for and did not find. They are checked.
   - **Acceptance criteria**: `AC-1`, `AC-2`, … Each observable: if you
     cannot say how it would be checked, rewrite it. Include the refusals
     (what must not happen, and what the cockpit says when asked). Leave
     Verified by empty.
   - **Documentation**: each document the change makes untrue, and what
     changes in it. Most changes touch `README.md`; a new decision goes in
     `docs/design.md`. `- none: why` only when no reader could tell.
5. **Gate it.** `workflow advance`. Fix what a gate names and run it again.

## The hold

When plan's gates pass the run is **held**. Show the person the spec: the
summary, the criteria one by one, what you left out, and any question that
is theirs to answer. Ask for their yes (with AskUserQuestion if you hold
it).

- **Yes**: `workflow approve --by="<their name>"`. The approval is theirs.
  Never approve a plan they have not seen, and never on a guess that they
  would agree.
- **Changes**: edit the spec, show them what changed, and approve on their
  yes. `approve` runs plan's gates again on the spec as it stands.

From here the criteria's words are fixed: `criteria_as_approved` holds the
run if one is reworded, added or removed. Then switch to
`/workflow-continue`.
