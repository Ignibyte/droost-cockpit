# TOAST UI Editor 3.2.2

The Markdown editor on the Scratchpad's New and Edit forms. MIT licensed, as each file's own
header says (`@license MIT`, NHN Cloud FE Development Lab).
Project: https://github.com/nhn/tui.editor

## Where these files came from (2026-11-13)

| File | Source | sha256 |
|---|---|---|
| `toastui-editor-all.min.js` | `https://uicdn.toast.com/editor/3.2.2/toastui-editor-all.min.js` (the maker's own ready-to-run build; the npm package's script needs eight ProseMirror packages beside it) | `f50e1b7c0fc4e5d9a1ccd0d8be78cb3a950ccb3bf676fbf1627810c76aeaedd8` |
| `toastui-editor.css` | `dist/toastui-editor.css` in `@toast-ui/editor` 3.2.2 from registry.npmjs.org (tarball checked against npm's sha512) | `c0ceb967b8c97038dccaa2a35c2222ec35b53a0022febbb6a22715c23ead9211` |
| `toastui-editor-dark.css` | `dist/theme/toastui-editor-dark.css` in the same tarball | `ed442a29f63a60567231efb1d17293e2b1e0ba8bdf8bc5176f9b55e01ad22001` |

Unchanged from the source. Never loaded from a CDN.

## One thing to know

By default the script reports that it is in use to Google Analytics (one
request, at most weekly). The Scratchpad's forms turn that off
(`usageStatistics: false` in `public/scratchpad-editor.js`), and every page
of the cockpit is sent a Content-Security-Policy that allows scripts, styles
and images from the cockpit alone, so the request could not leave even if
the option were dropped. `tests/ScratchpadTest.php` checks both.

## The MIT License

Permission is hereby granted, free of charge, to any person obtaining a copy
of this software and associated documentation files (the "Software"), to deal
in the Software without restriction, including without limitation the rights
to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
copies of the Software, and to permit persons to whom the Software is
furnished to do so, subject to the following conditions:

The above copyright notice and this permission notice shall be included in
all copies or substantial portions of the Software.

THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN
THE SOFTWARE.
