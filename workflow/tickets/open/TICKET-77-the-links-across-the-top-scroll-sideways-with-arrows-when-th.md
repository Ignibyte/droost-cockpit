---
title: The links across the top scroll sideways with arrows when they do not fit, and the cockpit's mark is the Droost symbol
status: review
ticket_number: 77
type: feature
created: 2026-12-17
---

# TICKET-77: The links across the top scroll sideways with arrows when they do not fit, and the cockpit's mark is the Droost symbol

## Summary

The owner said on 2026-12-17: "for navigation we should have an < and > in the top when the icons get small overflow. Have enough padding and the arrows only show up during hover maybe? also the icon should be droost symbol". He asked for this change by name, so the ticket was made ready on his word.

When a bar's row of links is wider than the room it has, the row is to stay one row and scroll sideways, with a "<" button at its start and a ">" at its end. An arrow shows only when there are more links in its direction, and only while the pointer is over the bar or the keyboard's focus is inside it. The cockpit's own mark, in the bar, on the sign-in page and as the tab's icon, is to be the Droost symbol: the one the Droost project already has, if its licence allows it here, and none drawn for the occasion.

This replaces, where the two conflict, what TICKET-70 built for a bar with more icons than fit: a list of links breaking across rows.

## Why

A bar of icons that does not fit takes a second and a third row today, and the rows push the page down. One row that scrolls keeps the bars the height they are, and the arrows say there is more and reach it without a drag. The mark in the bar is a gauge drawn for the cockpit, which is not the project's symbol.

## Done when

- A bar with more links than fit is one row at every width, with the links as icons and with their names on, and scrolls sideways; nothing wraps to another row inside a bar's row of links.
- A "<" and a ">" button stand at the row's two ends, outside the links, so that neither ever lies over a link. Each shows only when links lie past its edge, and only while the pointer is over the bar or the focus is inside it. A bar whose links fit has no arrows.
- The arrows are buttons with names a screen reader says, reached with Tab and worked with Enter and Space. A press moves the row by most of what is seen; with reduced motion asked for, it moves at once and does not glide.
- On a screen with no hover the row scrolls with a finger, and what the arrows do there is decided in the plan and written down.
- A link's name still shows under its icon on hover and on focus, and is not cut off by the row that now scrolls.
- The mark in the cockpit's bar, on the sign-in page and as the tab's icon is the Droost symbol, from the Droost project's own asset, with where it came from and its licence written down. If no such asset is found whose licence allows it, the mark stays as it is and the spec says so.
- `NavTest`'s tests that held a list of links breaking across rows are changed to hold one row that scrolls, and the spec's Realized says which.
- `docs/design.md`, the README, `docs/extending.md` where it speaks of the bars, and `public/styleguide.html` say what is so.
