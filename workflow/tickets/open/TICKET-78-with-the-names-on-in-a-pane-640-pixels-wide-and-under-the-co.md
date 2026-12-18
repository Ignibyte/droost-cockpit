---
title: With the names on in a pane 640 pixels wide and under, the cockpit's row of names has 55 pixels between its arrows
status: review
ticket_number: 78
type: feature
created: 2026-12-18
---

# TICKET-78: With the names on in a pane 640 pixels wide and under, the cockpit's row of names has 55 pixels between its arrows

## Summary

Found while building TICKET-77 and not fixed there. With the links' names turned on, in a pane 640 pixels wide and under and with a mouse, the cockpit's row of names stays beside the brand and the tools, and the two arrows TICKET-77 added stand at its ends. At 375 pixels that leaves the row 55 pixels: one name, or part of one, is seen at a time. Before the arrows it had 107 pixels, which was already little. On a screen with no hover the arrows are not drawn and the row is as it was.

Made ready on 2026-12-17 on the owner's word: "i would like to finish off the remaining cockpit tickets".

## Why

A person who turns the names on in a narrow pane gets a row they must press through one name at a time. TICKET-77's approved criteria kept the names beside the brand and the tools there, so changing it is a decision of its own.

## Done when

- With the names on at 375 pixels wide and a mouse, the cockpit's row of names shows at least two whole names at a time, or the plan says why not.
- The plan chooses between giving the names a row of their own at 640 pixels and under, as the icons have, drawing no arrows there, and something else, and `docs/design.md` says which and what was turned down.
- With the names off nothing changes.
