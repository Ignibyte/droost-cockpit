---
title: A question says what it is about and gives links to read first, and a ticket's page lists the questions open on it
status: review
ticket_number: 71
type: feature
created: 2026-12-17
---

# TICKET-71: A question says what it is about and gives links to read first, and a ticket's page lists the questions open on it

## Summary

A question on the Questions page names its ticket by a bare key and offers "the run" or "<seat>'s session" with no word on what either opens, and a ticket's page says nothing of the questions open on it. On 2026-12-17, answering a plan's hold for a ticket there, the owner said: "its asking if it looks right which is great. it has a link to the ticket (which needs to read markdown that needs a fix. the acceptence criteria not great). We should probably include a better way to understand the link there. Bonus points if we can link the ticket itself to open questions at the bottom". Asked whether to file and build a ticket for clearer question links and open questions on the ticket's page, he answered: "Build it". (The Markdown fault was in an importer outside the cockpit and is fixed; it is not part of this.)

Wherever an open question is drawn, it is to say what it is about and give labelled links to what a person reads before answering: the ticket by its key and title, the spec when the cockpit holds one for that ticket, the run, the agent's session. A ticket's page is to list, at its bottom, the questions open on that ticket, each landing on its answer form.

## Why

A person asked "does this look right?" has to find what "this" is. A bare key and "the run" make them open each link to learn what it is, and from the ticket there is no way to the question at all.

## Done when

- An open question, on the Questions page, on a run's page and on a session's page, links to its ticket with the ticket's key and title. A key the cockpit holds no ticket for is shown as words, not as a link to a page that is not there.
- It has a labelled link to the spec only when the cockpit holds a spec for that ticket, to the run (its phases and gates), and to the agent's session where there is one. Nothing is linked that the cockpit does not hold.
- A ticket's page lists at its bottom the questions open on that ticket, from its sessions and from its runs: each one's first words, who asked and when, and a link that lands on that question's answer form on the Questions page. With none open it says so in one line.
- A person sees there only the questions of that ticket in that project, and the ticket's page of a project they are not in is still not found.
- The same hold shows twice for one ticket: once from the agent's session (its answer reaches the agent) and once from the run (droost's record of it). The run's one points to the session's and says which to answer. Folding the two into one is left out: the cockpit cannot tell that two questions are the same hold without comparing their words, and it does not guess.
- Tests fail against the cockpit as it is for each of these.
- The README's rows for Questions and Tickets, and the decision in `docs/design.md`, say what is so.
