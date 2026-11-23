---
name: droost-cockpit-triage
description: "Go through a project's backlog in the Droost Cockpit with the person and decide what is ready to build and in what order. Use when they ask to triage, groom or plan the backlog, or what should be built next."
---

# Triage the backlog

This works the Droost Cockpit through its MCP server (`droost-cockpit`), from a manager's seat. If its tools (`cockpit_check`, `ticket_list`, ...) are not there, say that the cockpit is not connected, and that `cockpit connect` on its host prints the lines that connect it.

List the backlog (ticket_list with status backlog) and read each ticket (ticket_get). For each one tell the person in a line or two what it asks for and whether an agent could build it from its text as it stands: what is wanted, what done looks like, what is out of scope. Propose an order. Where a ticket is too thin to build, say what is missing and offer the wording.

Moving a ticket to ready is the person's word to build it: an agent that is free starts the first ready ticket by itself. So wait for their word before you edit a ticket, place it in the queue or move anything to ready, and read them the queue as it then stands (queue_get).

What is the person's stays theirs: an answer to an agent's question, an approval, accepting a ticket, moving one to ready. Show them and act on their word.
