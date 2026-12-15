---
name: workflow-status
description: Say where this repository's workflow run is (which ticket, which phase, what each gate last answered), changing nothing. Use when asked how the run is going, what is blocking it, or what the last run did.
---

Read the run and report it. This changes nothing: no gate is run, no phase
moves.

```bash
workflow/bin/workflow status    # the ticket, each phase's state, what the phase waits on
workflow/bin/workflow report    # each phase and each gate's last verdict, with why
```

With no run open, `report` prints the last run that ended (completed or
given up), and `workflow/bin/workflow next` says what would start.

Tell the person, in this order: the ticket and the phase; whether it is
held for their yes; which gates block and what each names; what was skipped
or counted manual. A gate that is `skipped` or `did_not_run` is said as
that, never as passed.

To run the current phase's gates without moving on:
`workflow/bin/workflow gate`. That does run them, so it is `/workflow-continue`'s
business, not this skill's.
