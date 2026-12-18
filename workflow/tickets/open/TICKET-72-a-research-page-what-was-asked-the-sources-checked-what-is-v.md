---
title: A Research page: what was asked, the sources checked, what is verified and what is only inferred, written and revised through tools as a scratchpad is
status: review
ticket_number: 72
type: feature
created: 2026-12-17
---

# TICKET-72: A Research page: what was asked, the sources checked, what is verified and what is only inferred, written and revised through tools as a scratchpad is

## Summary

The owner said on 2026-12-17: "We should have a research area. This is similar to scratchpad but needs to be when asked to research". The cockpit gets a Research page: a place for what an agent found when it was asked to look into something, kept apart from the Scratchpad's working notes.

Made ready on 2026-12-17 on the owner's word: "i would like to finish off the remaining cockpit tickets".

A piece of research is shaped like a scratchpad (Markdown a seat writes and a person may edit on the page, held at a revision, with the same storage shape and the same editor where that fits) and carries what research needs and a scratchpad does not ask for: the question that was asked, the sources that were checked, what is verified and what is only inferred, how old the data is, and the decisions left open. It has its own page and its own list, is written and revised through tools as the Scratchpad is (`scratchpad_write`, `scratchpad_get` and `scratchpad_rewrite` are the model), and is a module that can be on or off.

## Why

A scratchpad holds anything, so a reader cannot tell a finding from a note, nor what in it was checked. Research is read later, by someone deciding something: they need the question, where the answer came from, how sure it is and how old it is, in the same place every time.

## Done when

- There is a Research page with a list of the pieces of research a person may see, newest first, and a page for each.
- Each piece shows the question asked, the sources checked, what is verified, what is only inferred, how old the data is, and the decisions left open, each under its own heading; one a piece does not have is said to be missing, not left out silently.
- A seat writes one, reads one and rewrites one through tools modelled on `scratchpad_write`, `scratchpad_get` and `scratchpad_rewrite`: a rewrite must name the revision it read, and is refused when a person has edited the piece since.
- A person can edit a piece on its page, with the Scratchpad's editor where that fits.
- No tool removes a piece of research.
- Research is a module: with it off there is no page, no link in the bar and no tool, and what was written is kept for when it is turned on again.
- The README's pages and tools tables and `docs/design.md` say what is so, including what Research holds that the Scratchpad does not.
