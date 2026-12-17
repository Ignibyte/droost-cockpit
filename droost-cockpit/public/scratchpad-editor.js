/**
 * The Scratchpad's editor.
 *
 * The New and Edit forms work without this file: a box of Markdown and a
 * button. With it, TOAST UI Editor (public/toastui-editor/, MIT) takes the
 * box's place: a toolbar, the Markdown, and a preview beside it that
 * follows what is typed. Whatever the editor holds is copied back into the
 * box, and the box is what the form posts.
 *
 * If the editor's script is missing or fails, the plain box stays.
 */
(function () {
  'use strict';

  var box = document.querySelector('textarea[data-scratchpad-editor]');
  if (!box || !box.form || !window.toastui || !window.toastui.Editor) { return; }

  var root = document.documentElement;

  // The cockpit's theme: light, dark, or the system's when it says auto.
  function dark() {
    var theme = root.getAttribute('data-theme');
    if (theme === 'dark') { return true; }
    if (theme === 'light') { return false; }
    return !!(window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches);
  }

  var host = document.createElement('div');
  host.className = 'scratchpad-editor';
  box.parentNode.insertBefore(host, box);

  var editor;
  try {
    editor = new window.toastui.Editor({
      el: host,
      initialValue: box.value,
      // It opens as Markdown, so the text is not rewritten by being opened.
      initialEditType: 'markdown',
      previewStyle: 'vertical',
      height: '640px',
      theme: dark() ? 'dark' : 'light',
      autofocus: false,
      // No report to the editor's maker that it is in use: the page calls
      // no other site.
      usageStatistics: false,
      // No image button: a picked file would be pasted in whole as text.
      toolbarItems: [
        ['heading', 'bold', 'italic', 'strike'],
        ['hr', 'quote'],
        ['ul', 'ol', 'task', 'indent', 'outdent'],
        ['table', 'link'],
        ['code', 'codeblock']
      ]
    });
  }
  catch (error) {
    if (host.parentNode) { host.parentNode.removeChild(host); }
    return;
  }

  function copy() { box.value = editor.getMarkdown(); }
  editor.on('change', copy);
  box.form.addEventListener('submit', copy);
  box.hidden = true;

  // The editor follows the theme when the person switches it.
  function follow() {
    var ui = host.querySelector('.toastui-editor-defaultUI');
    if (ui) { ui.classList.toggle('toastui-editor-dark', dark()); }
  }
  if (window.MutationObserver) {
    new MutationObserver(follow).observe(root, { attributes: true, attributeFilter: ['data-theme'] });
  }
  if (window.matchMedia) {
    var system = window.matchMedia('(prefers-color-scheme: dark)');
    if (system.addEventListener) { system.addEventListener('change', follow); }
  }
}());
