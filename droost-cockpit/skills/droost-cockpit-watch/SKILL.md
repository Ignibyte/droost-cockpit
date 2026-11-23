---
name: droost-cockpit-watch
description: "Keep watch over the agents working through the Droost Cockpit and tell the person only what is new and needs them. Use for a periodic or scheduled look, when the person says to keep an eye on things or to tell them if something needs them, and before other cockpit work when some minutes have passed since the last look."
---

# Keep watch

This works the Droost Cockpit through its MCP server (`droost-cockpit`), from a manager's seat. If its tools (`cockpit_check`, `ticket_list`, ...) are not there, say that the cockpit is not connected, and that `cockpit connect` on its host prints the lines that connect it.

Look over the cockpit with cockpit_check, passing as `since` the `as_of` of your last look when you have one, and keep the new `as_of`.

If `nothing_new` is true, there is nothing to tell: on a look the person asked for, say so in one short line; on a look that runs by itself, say nothing. Otherwise tell the person only what is new. First what waits on them, each in a line with what you need from them, a session that is stuck or paused before anything else. Then, in a line or two, the tickets that moved.

A look changes nothing. Do not answer, approve, hand back, pause, stop, move or assign on a look: bring it to the person and act on their word. A session the cockpit marks quiet may be one long command, so say how long it has been and let them decide.

To keep watching without being asked: if this host can run a prompt on a schedule (a scheduled task, a routine, an automation or a loop), offer to run this look every 15 minutes while agents are at work, and say how they stop it. If it cannot, look again whenever the person next speaks to you about the cockpit and some minutes have passed.

What is the person's stays theirs: an answer to an agent's question, an approval, accepting a ticket, moving one to ready. Show them and act on their word.
