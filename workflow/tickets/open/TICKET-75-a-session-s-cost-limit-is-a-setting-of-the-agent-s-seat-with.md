---
title: A session's cost limit is a setting of the agent's seat, with no limit unless one is set
status: review
ticket_number: 75
type: feature
created: 2026-12-17
---

# TICKET-75: A session's cost limit is a setting of the agent's seat, with no limit unless one is set

## Summary

The owner said on 2026-12-17: "we shouldnt concern ourselves with amount of tokens a run can use. But we should leave that as an agent settings". A limit on what one session may cost is to be a setting of the agent's seat, and there is none unless someone sets one.

Made ready on 2026-12-17 on the owner's word: "i would like to finish off the remaining cockpit tickets".

Today the supervisor takes `--max-cost`, and a project has a limit on one session's cost on its Queue page. This ticket asks for the limit to be set on the seat, where the other things about that agent are set, and for a seat with no limit set to run with none.

## Why

What a session may spend depends on the agent doing the work, not on the project the ticket is in, and a limit nobody chose stops work nobody meant to stop. As a setting of the seat it is there for whoever wants it and out of the way of everyone else.

## Done when

- An agent's seat has a setting for the most one session may cost. It is empty until a person sets it, and empty means no limit.
- A session of a seat with a limit is paused when it has cost that much, and says why in the words used today; a session of a seat with none is never paused for its cost.
- The setting can be read and changed on the seat's page and through a tool or a command, and both refuse a value that is not an amount of money.
- What becomes of `--max-cost` and of the project's limit on one session's cost is decided in the plan and written down: each is either removed, or kept and said to be overruled by, or to overrule, the seat's setting. No two of the three disagree silently.
- The limits on what a day may cost, per project and over all projects, are not part of this and stay as they are.
- A seat whose agent's cost is not known in dollars says that its limit cannot hold, as is said today.
- The README's section on limits and `docs/supervisor-api.md` say what is so.
