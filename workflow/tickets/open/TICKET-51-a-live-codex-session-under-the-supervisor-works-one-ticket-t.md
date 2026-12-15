---
title: A live Codex session under the supervisor works one ticket to review in a throwaway copy
status: backlog
ticket_number: 51
type: feature
created: 2026-12-15
---

# TICKET-51: A live Codex session under the supervisor works one ticket to review in a throwaway copy

## Summary

A supervisor in a Codex seat, with a signed-in Codex, works one ready ticket of a throwaway copy of a project to review, and what was seen is written into `docs/live-run.md`.

## Why

TICKET-8 built the Codex host against a stand-in for `codex app-server` that speaks the protocol codex-cli 0.154.0 generates; no Codex was signed in and none ran against a project. The app-server and its dynamic tools are marked experimental, so only a live session shows whether a real Codex starts the thread, calls AskUserQuestion, asks for approvals and resumes a thread as the stand-in does. A live Codex run waits on what a second live Claude Code run waits on: TICKET-34, TICKET-35, TICKET-41 and TICKET-42.

## Done when

- A Codex seat's supervisor, started with a signed-in `codex` on the PATH, works one ticket in a throwaway copy until the ticket is in review, or `docs/live-run.md` says what stopped it and a ticket is filed for each thing.
- `docs/live-run.md` says, for that session: the thread started in the checkout, a question asked with AskUserQuestion reached the Questions page and its answer reached Codex, an approval of a command reached the page and its answer reached Codex, pause showed `codex resume <thread>` and hand back went on in the same thread, and each turn's end line said the tokens.
- The README's line on a live Codex session says what was seen.
