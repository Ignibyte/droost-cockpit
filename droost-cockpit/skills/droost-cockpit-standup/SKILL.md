---
name: droost-cockpit-standup
description: "Report where the Droost Cockpit's projects and agents stand. Use when the person asks for an update, a status, how things are going, what the agents are doing, what is waiting on them or what happens next."
---

# Where things stand

This works the Droost Cockpit through its MCP server (`droost-cockpit`), from a manager's seat. If its tools (`cockpit_check`, `ticket_list`, ...) are not there, say that the cockpit is not connected, and that `cockpit connect` on its host prints the lines that connect it.

Call cockpit_check and tell the person where things stand, what waits on them first: each question or approval an agent's session asks (with its options, and the agent's recommendation when it gave one), any session that is paused or that the cockpit thinks is stuck and why, any agent whose checkout is blocked, any ready ticket that may not start and what it is missing, and the tickets in review. Then, shorter: what each agent is doing and what it has cost so far, and for each project what its queue does next. Say plainly when nothing waits on them.

Keep the `as_of` the look gives, for the next one. Then stop and ask what they want done. Do not move, assign, hand back or answer anything yet.

What is the person's stays theirs: an answer to an agent's question, an approval, accepting a ticket, moving one to ready. Show them and act on their word.
