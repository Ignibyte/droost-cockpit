---
title: An answer on record keeps the options it was asked with, so that the same options count toward nearness
status: backlog
ticket_number: 24
type: feature
created: 2026-12-15
---

# TICKET-24: An answer on record keeps the options it was asked with, so that the same options count toward nearness

## Summary

An answer on record keeps the options the question was asked with, and two questions that offer the same options count that toward nearness.

## Why

Today the record does not keep the options, so they are a guard only: an answer is offered only when it is among the options. Two questions with the same specific options are more likely the same question than their words alone say.

## Done when

- An answer put on record keeps the option labels it was asked with.
- The rule for nearness says, in the code and in docs/design.md, how shared options count, and options every question has (Yes / No) count for nothing. 
