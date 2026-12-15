---
title: The journal says who said what: a person's words in an answer are not told as the agent's
status: backlog
ticket_number: 59
type: bug
created: 2026-12-15
---

# TICKET-59: The journal says who said what: a person's words in an answer are not told as the agent's

## Summary

The supervisor's journal tells a person's words in an answer as the person's, never as the agent's.

## Why

In attempt 4 of TICKET-1's live run `live-run` answered in their own words, "I will not waive the gate from a terminal". The journal's next line said "the agent will not waive the gate from the terminal": the narrator gave the person's refusal to the agent. A person reading the journal to see what happened is told something that did not.

## Done when

- The narrator's prompt is given the answer as the person's, and a test with a stand-in model checks the words it is given.
