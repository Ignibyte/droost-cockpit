---
name: workflow-next
description: Say what to build next in this repository and why, and keep the backlog true. Use when asked what is next, what is left, what to work on, or to file, order or review tickets.
---

```bash
workflow/bin/workflow next           # one line: what starts next and why, or why nothing does; then the tickets
workflow/bin/workflow ticket show <id>
```

## Answering "what next"

Give a recommendation, not the list read aloud.

1. A run that is open comes first. A ticket in review is waiting on the
   person: say so.
2. If a ticket is ready, that is the person's answer already: name it.
3. If none is ready, recommend one or two from the backlog and say why
   those before the others: what later tickets rest on it, what it would
   find out, what it costs to leave. Then ask which they make ready. The
   order in the backlog (`priority:`, lower first) is a proposal until they
   agree.

**Ready is the person's word.** You may file, write and order tickets in
the backlog. Moving one to ready, or to done, is theirs, unless they just
told you to.

## Keeping the backlog true

The tickets came from two places, and both move:

- `README.md`, "What is not built": each line there should be a ticket, or
  say why it will not be built.
- `docs/design.md`, "The owner's to decide": a question still open there is
  not a ticket yet. It is a question to put to them.

When asked to review the backlog: read those two, the tickets
(`workflow ticket list`), and `git log` since the oldest open ticket. Then
say which tickets are now done or out of date, what is missing, and what
you would reorder. File what is missing:

```bash
workflow/bin/workflow ticket new "<what is wanted, as a sentence>" --type=feature --priority=45
```

A ticket says what is wanted (Summary), why it matters now (Why), and what
a person could check to call it done (Done when). How to build it is the
plan's business, not the ticket's. Something found during a run that the
run will not fix is filed the same way.

## The cockpit's copy

When `workflow/state/cockpit.env` is there, a cockpit holds a copy of these
tickets (the project `droost-cockpit` on the development cockpit). After
you file a ticket, change one's words or order, or move one on the person's
word, bring the cockpit's copy up to date:

```bash
ddev exec 'cd droost-cockpit && php bin/cockpit ticket:import droost-cockpit /var/www/html/workflow/tickets --update'
```

The files are the truth: this puts the cockpit right, and never the other
way round. If the cockpit is not running, say so and go on; nothing in the
workflow waits on it.
