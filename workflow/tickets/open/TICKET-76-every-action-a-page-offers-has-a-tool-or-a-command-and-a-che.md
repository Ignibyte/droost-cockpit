---
title: Every action a page offers has a tool or a command, and a check fails when one does not
status: review
ticket_number: 76
type: feature
created: 2026-12-17
---

# TICKET-76: Every action a page offers has a tool or a command, and a check fails when one does not

## Summary

The owner said on 2026-12-17: "everything in the control plane should be controlled by you" and "the control plane is less about the user browsing themselves and more about you driving it so the user can have better insight into whats going on". Whatever a person can do on a page of the cockpit, an agent is to be able to do through an MCP tool or a command, and a check is to say when that is not so.

Made ready on 2026-12-17 on the owner's word: "i would like to finish off the remaining cockpit tickets".

The check, a test or a gate, lists each action a page offers (each form and each button that changes something) and fails when no MCP tool or command does the same. Three things stay a person's alone and are named in the check as exceptions, each with its reason: the Vault; answering a question as the person; and approving a plan or marking a ticket done.

## Why

The cockpit is driven by an agent on a person's behalf more than it is browsed, and the pages are where the person sees what was done. An action that exists only as a button is one the agent cannot take, so the person has to stop and click. Nobody notices such a gap when a page is added: only a check that fails does.

## Done when

- A check lists every action the pages offer: each form that changes something, by its route.
- For each, it names the MCP tool or the command that does the same, and fails when there is none, with the action's page and route in its message.
- The three exceptions are written in the check itself, each with the reason it is a person's alone: the Vault, answering a question as the person, and approving a plan or marking a ticket done. An exception that matches no action fails the check too, so the list cannot go stale.
- A new page with an action and no tool fails the check until a tool is written or the action is named as an exception in a commit a reviewer sees.
- The actions that have no tool today are found by the check and each gets a tool or a command, or a ticket of its own that the check's list names.
- An extension's pages are held to the same check, or `docs/extending.md` says why they are not.
- The README says that every action has a tool, names the exceptions, and names the check.
