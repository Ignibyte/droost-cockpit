---
title: A person may let one answer on record be given by itself to near questions
status: backlog
ticket_number: 23
type: feature
created: 2026-12-15
---

# TICKET-23: A person may let one answer on record be given by itself to near questions

## Summary

Today an answer on record is only offered to a question whose words are near to its own; a person gives it each time. A person may turn on, for one answer on record, that it is given by itself to near questions, and turn it off again.

## Why

TICKET-10 kept a count, for each answer on record, of how often its offer was taken, turned down, and taken and later found wrong. Where those counts show an answer is always right for near wordings, offering it each time costs the person a click for nothing.

## Done when

- A person can turn giving-by-itself on and off for one answer on record, on the Answers on record page, and the page shows which are on.
- A near question to such an answer is answered without a person, the session's events say so and who turned it on, and "That answer was wrong" counts and retires as for the same words.
- A question the workflow asked, or one near to it, is never given an answer this way. 
