/* Optional helpers for the editor. Every page works without JavaScript. */
(function () {
  'use strict';
  var store = {
    get: function (k) { try { return localStorage.getItem(k); } catch (e) { return null; } },
    set: function (k, v) { try { localStorage.setItem(k, v); } catch (e) {} },
    del: function (k) { try { localStorage.removeItem(k); } catch (e) {} }
  };
  var PREFIX = 'weblog-draft:' + location.pathname + ':';

  // A successful save removes the local copy of what was just saved.
  var sent = store.get(PREFIX + 'sent');
  if (sent && document.querySelector('.notice.ok')) { store.del(PREFIX + sent); }
  store.del(PREFIX + 'sent');

  Array.prototype.forEach.call(document.querySelectorAll('textarea[data-md]'), function (area) {
    var labels = JSON.parse(area.getAttribute('data-labels'));
    var name = area.getAttribute('data-draft');
    var key = PREFIX + name;
    var form = area.form;
    var dirty = false;

    function button(text, fn) {
      var b = document.createElement('button');
      b.type = 'button';
      b.className = 'small ghost';
      b.textContent = text;
      b.addEventListener('click', fn);
      return b;
    }
    function changed() {
      dirty = true;
      store.set(key, area.value);
    }
    function wrap(before, after, linePrefix) {
      var s = area.selectionStart, e = area.selectionEnd, v = area.value;
      var picked = v.slice(s, e);
      if (linePrefix) {
        s = v.lastIndexOf('\n', s - 1) + 1;
        picked = v.slice(s, e).split('\n').map(function (l) { return linePrefix + l; }).join('\n');
      } else {
        picked = before + picked + after;
      }
      area.value = v.slice(0, s) + picked + v.slice(e);
      area.focus();
      area.selectionStart = area.selectionEnd = s + picked.length - (linePrefix ? 0 : after.length);
      changed();
    }

    var bar = document.createElement('div');
    bar.className = 'toolbar';
    [['bold', '**', '**'], ['italic', '*', '*'], ['heading', '', '', '## '], ['list', '', '', '- '],
      ['quote', '', '', '> '], ['code', '\n```\n', '\n```\n'], ['link', '[', '](https://)']
    ].forEach(function (t) {
      bar.appendChild(button(labels[t[0]], function () { wrap(t[1], t[2], t[3]); }));
    });
    area.parentNode.insertBefore(bar, area);

    var saved = store.get(key);
    if (saved !== null && saved.replace(/\r/g, '').trim() !== area.value.trim()) {
      var note = document.createElement('div');
      note.className = 'notice';
      note.appendChild(document.createTextNode(labels.found + ' '));
      note.appendChild(button(labels.restore, function () { area.value = saved; dirty = true; note.remove(); }));
      note.appendChild(button(labels.discard, function () { store.del(key); note.remove(); }));
      form.parentNode.insertBefore(note, form);
    }

    area.addEventListener('input', changed);
    form.addEventListener('input', function () { dirty = true; });
    form.addEventListener('submit', function (ev) {
      // A preview opens in a new tab: the editor stays open and unsaved.
      if (ev.submitter && ev.submitter.value === 'preview') { return; }
      dirty = false;
      store.set(PREFIX + 'sent', name);
    });
    window.addEventListener('beforeunload', function (ev) {
      if (dirty) { ev.preventDefault(); ev.returnValue = ''; }
    });
  });
})();
