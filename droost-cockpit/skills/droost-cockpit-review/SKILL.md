---
name: droost-cockpit-review
description: "Walk the person through finished work in the Droost Cockpit: the tickets in review, what each run did and whether to accept it. Use when they ask to review finished work, what is ready for review, or whether a ticket can be accepted."
---

# Review finished work

This works the Droost Cockpit through its MCP server (`droost-cockpit`), from a manager's seat. If its tools (`cockpit_check`, `ticket_list`, ...) are not there, say that the cockpit is not connected, and that `cockpit connect` on its host prints the lines that connect it.

List the tickets in review (ticket_list with status review). For each, read the ticket and its latest run (ticket_get, then run_get): tell the person what was asked, how many attempts each phase took, which gates failed along the way and how they ended, how large the change is (ticket_diff), any follow-up the run filed, and any comment the agent left. Say plainly what the run's record does not show.

Then ask them, ticket by ticket, whether to accept it (done) or send it back (in_progress) and with what note. Move nothing until they say.

What is the person's stays theirs: an answer to an agent's question, an approval, accepting a ticket, moving one to ready. Show them and act on their word.
