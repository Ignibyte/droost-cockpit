---
title: The links across the top are icons at every width, not only on a wide screen
status: review
ticket_number: 70
type: feature
created: 2026-12-17
---

# TICKET-70: The links across the top are icons at every width, not only on a wide screen

## Summary

TICKET-69 made the links of the two bars across the top icons, but only on a screen wider than 1100 pixels: under that the bars are names with no icon, as they were. The owner reads the cockpit in a pane 827 pixels wide, so he sees names and no icons. On 2026-12-17 he said: "we didnt do the icons yet in the top which we should do". The two bars are to be icons at every width.

## Why

The cockpit is mostly read in a pane beside a conversation, which is narrower than 1100 pixels. The width the icons were built for is the one the cockpit is least read at.

## Done when

- At every width the links of both bars are their icons, unless a person has turned the names on. A link's name shows under its icon on hover and on keyboard focus, and is still the link's name for a screen reader.
- The count (open questions) is still a badge on the icon, and the page that is open is still marked, at every width.
- The button that turns the names on is there at every width. The browser still keeps the choice (`cockpit.links`), and with names on a narrow pane is as it is today: names with no icon, scrolling sideways and fading at the edge that has more.
- At 827, 640 and 375 pixels nothing is wider than the page and every link, the project's switch and the bar's tools can be reached.
- A link is no smaller to press than an icon link is today.
- A test holds that the icons' rules are not under a width, and fails against the stylesheet as it is.
- The documents that say "wider than 1100 pixels" say what is so.
