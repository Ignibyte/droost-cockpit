---
title: An answer on record is given to a question that means the same, not only one worded the same
status: backlog
ticket_number: 10
type: feature
priority: 100
created: 2026-12-14
---

# TICKET-10: An answer on record is given to a question that means the same, not only one worded the same

## Summary

Let an answer on record reach a question worded otherwise, without a model deciding by itself what a person would have said.

## Why

An answer on record is given to the same words only. An agent rarely words a question twice the same way, so the record saves less than it could. The design turned down a model that classes questions and answers the facts itself; whatever is built here has to keep a person in charge in the same way.

## Done when

- A question near to one on record is shown to the person with that answer offered, one click to give it.
- Nothing is answered for the person that they did not put on record for those words, unless they turned that on for the answer.
- A wrong answer is overruled and counted as today.

## Notes

This is the one the owner should talk through before it is ready: docs/design.md, "Answers on record", says why no model classes anything today.
