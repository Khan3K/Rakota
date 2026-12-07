(function () {
  'use strict';
  var form = document.getElementById('timetable-form');
  var list = document.getElementById('slot-list');
  var template = document.getElementById('slot-template');
  var add = document.getElementById('add-slot');
  var editDialog = null;
  if (form) {
    form.addEventListener('input', function () { window.__ilmuDirty = true; });
    form.addEventListener('change', function () { window.__ilmuDirty = true; });
    form.addEventListener('submit', function () { window.__ilmuDirty = false; });
  }
  var editUid = null;
  var dragUid = null;
  var justDragged = false;

  function qs(s, r) { return (r || document).querySelector(s); }
  function qsa(s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); }
  function toast(msg, type) { if (window.ILMU) window.ILMU.toast(msg, { type: type || 'info' }); }

  function formRow(uid) {
    if (!form) return null;
    return qsa('.slot-row', form).filter(function (row) {
      var input = row.querySelector('input[name="slot_uid[]"]');
      return input && input.value === uid;
    })[0] || null;
  }
  function gridCard(uid) {
    return qsa('[data-grid-slot]').filter(function (card) { return card.getAttribute('data-uid') === uid; })[0] || null;
  }
  function dayCell(day) {
    return qs('.tt-day[data-day="' + day + '"]');
  }
  function gridRange() {
    var el = qs('.tt-sched');
    return {
      start: Number((el && el.getAttribute('data-grid-start')) || 480),
      end: Number((el && el.getAttribute('data-grid-end')) || 1200)
    };
  }
  function toMinutes(value) {
    var m = /^(\d{1,2}):(\d{2})$/.exec(value || '');
    return m ? (parseInt(m[1], 10) * 60 + parseInt(m[2], 10)) : null;
  }
  function toHHMM(mins) {
    mins = Math.max(0, Math.min(1439, Math.round(mins)));
    return String(Math.floor(mins / 60)).padStart(2, '0') + ':' + String(mins % 60).padStart(2, '0');
  }
  function durationLabel(mins) {
    var h = Math.round((mins / 60) * 10) / 10;
    return (Number.isInteger(h) ? h : h.toFixed(1)) + 'h';
  }
  function layoutDay(dayEl) {
    if (!dayEl) return;
    var range = gridRange();
    var items = qsa('[data-grid-slot]', dayEl).map(function (card) {
      var st = toMinutes(card.getAttribute('data-start')) || 540;
      var en = toMinutes(card.getAttribute('data-end')) || (st + 60);
      if (en <= st) en = st + 60;
      return { card: card, st: st, en: en };
    });
    items.sort(function (a, b) { return a.st - b.st || a.en - b.en; });
    var clusters = [], current = [], clusterEnd = -1;
    items.forEach(function (it) {
      if (current.length && it.st >= clusterEnd) {
        clusters.push(current);
        current = [];
        clusterEnd = -1;
      }
      current.push(it);
      clusterEnd = Math.max(clusterEnd, it.en);
    });
    if (current.length) clusters.push(current);
    clusters.forEach(function (cluster) {
      var laneEnds = [];
      cluster.forEach(function (it) {
        var lane = -1;
        for (var i = 0; i < laneEnds.length; i++) {
          if (laneEnds[i] <= it.st) { lane = i; break; }
        }
        if (lane < 0) { lane = laneEnds.length; laneEnds.push(it.en); }
        else laneEnds[lane] = it.en;
        it.lane = lane;
      });
      var lanes = Math.max(1, laneEnds.length);
      cluster.forEach(function (it) {
        var top = Math.max(0, it.st - range.start);
        var height = Math.max(24, Math.min(range.end, it.en) - Math.max(range.start, it.st));
        it.card.style.top = top + 'px';
        it.card.style.height = height + 'px';
        it.card.style.left = 'calc(' + ((it.lane / lanes) * 100).toFixed(3) + '% + 2px)';
        it.card.style.width = 'calc(' + (100 / lanes).toFixed(3) + '% - 4px)';
      });
    });
  }
  function updateCard(card, data) {
    if (!card) return;
    ['day', 'start', 'end', 'room'].forEach(function (k) { card.setAttribute('data-' + k, data[k] || ''); });
    card.setAttribute('data-weekday', data.day);
    var time = qs('.slot-time', card);
    if (time) time.textContent = data.start + '–' + data.end + (data.room ? ' · ' + data.room : '');
    var dur = qs('.tt-dur', card);
    var st = toMinutes(data.start), en = toMinutes(data.end);
    if (dur && st !== null && en !== null && en > st) dur.textContent = durationLabel(en - st);
    layoutDay(card.closest('.tt-day'));
  }

  function openEditor(card) {
    if (!card) return;
    editUid = card.getAttribute('data-uid');
    var row = formRow(editUid);
    if (!row) {
      toast('This class is not in the list below. Refresh and try again.', 'error');
      return;
    }
    if (!editDialog) editDialog = window.ILMU.dialog('slot-edit-dialog');
    qs('#edit-slot-name').textContent = card.getAttribute('data-name') + (card.getAttribute('data-code') ? ' · ' + card.getAttribute('data-code') : '');
    qs('#edit-slot-name').style.display = '';
    qs('#edit-slot-day').value = card.getAttribute('data-weekday') || '1';
    qs('#edit-slot-start').value = card.getAttribute('data-start') || '09:00';
    qs('#edit-slot-end').value = card.getAttribute('data-end') || '10:00';
    qs('#edit-slot-room').value = card.getAttribute('data-room') || '';
    qs('#edit-slot-error').hidden = true;
    editDialog.open();
  }

  function applyEditor() {
    var card = gridCard(editUid);
    var row = formRow(editUid);
    if (!card || !row) {
      toast('Could not find that class. Refresh and try again.', 'error');
      return;
    }
    var start = qs('#edit-slot-start').value;
    var end = qs('#edit-slot-end').value;
    var error = qs('#edit-slot-error');
    if (!start || !end || start >= end) {
      error.hidden = false;
      error.textContent = 'The end time must be after the start time.';
      return;
    }
    var day = qs('#edit-slot-day').value;
    var room = qs('#edit-slot-room').value.trim();
    var select = row.querySelector('select[name="weekday[]"]');
    var startInput = row.querySelector('input[name="start[]"]');
    var endInput = row.querySelector('input[name="end[]"]');
    var roomInput = row.querySelector('input[name="room[]"]');
    if (select) select.value = day;
    if (startInput) startInput.value = start;
    if (endInput) endInput.value = end;
    if (roomInput) roomInput.value = room;
    if (form) form.dispatchEvent(new Event('input', { bubbles: true }));
    var source = card.closest('.tt-day');
    var target = dayCell(day);
    if (target) target.appendChild(card);
    updateCard(card, { day: day, start: start, end: end, room: room });
    layoutDay(source);
    layoutDay(target);
    editDialog.close();
    toast('Class updated. Press Save timetable to keep it.');
  }

  function moveCard(uid, day) {
    var card = gridCard(uid);
    var row = formRow(uid);
    if (!card || !row) {
      toast('Could not move this class. Refresh and try again.', 'error');
      return;
    }
    var select = row.querySelector('select[name="weekday[]"]');
    if (select) select.value = day;
    if (form) form.dispatchEvent(new Event('input', { bubbles: true }));
    card.setAttribute('data-weekday', day);
    var source = card.closest('.tt-day');
    var target = dayCell(day);
    if (target) {
      target.appendChild(card);
      layoutDay(target);
      layoutDay(source);
    }
    toast('Class moved to ' + (qs('option[value="' + day + '"]', qs('#edit-slot-day') || document) ? qs('option[value="' + day + '"]', qs('#edit-slot-day') || document).textContent : 'another day') + '. Press Save timetable.');
  }

  function moveCardAt(uid, day, startMin) {
    var card = gridCard(uid);
    var row = formRow(uid);
    if (!card || !row) {
      toast('Could not move this class. Refresh and try again.', 'error');
      return;
    }
    var range = gridRange();
    var oldStart = toMinutes(card.getAttribute('data-start')) || 540;
    var oldEnd = toMinutes(card.getAttribute('data-end')) || (oldStart + 60);
    var duration = Math.max(15, oldEnd - oldStart);
    startMin = Math.round(startMin / 5) * 5;
    startMin = Math.max(range.start, Math.min(startMin, range.end - duration));
    var endMin = Math.min(range.end, startMin + duration);
    var start = toHHMM(startMin);
    var end = toHHMM(endMin);
    var select = row.querySelector('select[name="weekday[]"]');
    var startInput = row.querySelector('input[name="start[]"]');
    var endInput = row.querySelector('input[name="end[]"]');
    if (select) select.value = day;
    if (startInput) startInput.value = start;
    if (endInput) endInput.value = end;
    if (form) form.dispatchEvent(new Event('input', { bubbles: true }));
    var source = card.closest('.tt-day');
    var target = dayCell(day);
    if (target) target.appendChild(card);
    updateCard(card, { day: day, start: start, end: end, room: card.getAttribute('data-room') || '' });
    layoutDay(source);
    layoutDay(target);
    toast('Class moved to ' + start + '. Press Save timetable.');
  }

  var ttFile = qs('#tt-file');
  if (ttFile) {
    ttFile.addEventListener('change', function () {
      var label = qs('#tt-file-name');
      if (label) label.textContent = ttFile.files && ttFile.files.length ? ttFile.files[0].name : 'No file chosen';
    });
  }

  // Add/remove rows in the editor list.
  function bindRemove(scope) {
    qsa('[data-remove-slot]', scope).forEach(function (btn) {
      if (btn.dataset.bound) return;
      btn.dataset.bound = '1';
      btn.addEventListener('click', function () {
        var row = btn.closest('.slot-row');
        if (row && row.parentElement && row.parentElement.id === 'slot-list' && list.querySelectorAll('.slot-row').length === 1) {
          qsa('input', row).forEach(function (i) { i.value = ''; });
          qsa('select', row).forEach(function (s) { s.selectedIndex = 0; });
          return;
        }
        if (row) row.remove();
      });
    });
  }
  var quickForm = document.getElementById('quick-class-form');
  var quickDialog = null;
  function openQuick() {
    if (!quickForm) return false;
    if (!quickDialog) quickDialog = window.ILMU.dialog('quick-class-dialog');
    quickDialog.open();
    setTimeout(function () { var c = document.getElementById('qc-course'); if (c) c.focus(); }, 120);
    return true;
  }
  function appendSlot(values) {
    var fragment = template.content.cloneNode(true);
    var uid = 'new-' + Math.random().toString(16).slice(2, 10);
    var uidInput = qs('input[name="slot_uid[]"]', fragment);
    if (uidInput) uidInput.value = uid;
    if (values) {
      var set = function (name, val) {
        var el = qs('[name="' + name + '[]"]', fragment);
        if (el && val !== undefined && val !== null) el.value = val;
      };
      var course = String(values.course || '').trim();
      set('subject_name', course);
      set('weekday', values.day);
      set('start', values.start);
      set('end', values.end);
      set('room', values.room || '');
      var m = course.match(/\b([A-Za-z]{2,6})\s?-?\s?(\d{3,5})([A-Za-z]?)\b/);
      set('subject_code', m ? (m[1] + m[2] + (m[3] || '')).toUpperCase() : '');
      var type = 'lecture';
      if (/\blab(oratory)?\b/i.test(course)) type = 'lab';
      else if (/\btutorial\b/i.test(course)) type = 'tutorial';
      set('type', type);
    }
    list.appendChild(fragment);
    bindRemove(list);
    return list.querySelector('.slot-row:last-child');
  }
  if (add && template && list) {
    add.addEventListener('click', function (e) {
      if (quickForm && openQuick()) { e.preventDefault(); return; }
      var row = appendSlot(null);
      var input = row && row.querySelector('input[name="subject_name[]"]');
      if (input) input.focus();
    });
    bindRemove(list);
  }
  if (quickForm) {
    quickForm.addEventListener('submit', function (e) {
      e.preventDefault();
      var courseEl = document.getElementById('qc-course');
      var dayEl = document.getElementById('qc-day');
      var startEl = document.getElementById('qc-start');
      var endEl = document.getElementById('qc-end');
      var roomEl = document.getElementById('qc-room');
      var course = (courseEl && courseEl.value || '').trim();
      var day = dayEl && dayEl.value || '1';
      var start = startEl && startEl.value || '';
      var end = endEl && endEl.value || '';
      var room = roomEl && roomEl.value || '';
      if (!course) { toast('Enter a course name or code.'); if (courseEl) courseEl.focus(); return; }
      if (!start || !end || toMinutes(end) <= toMinutes(start)) { toast('End time must be after start time.'); return; }
      appendSlot({ course: course, day: day, start: start, end: end, room: room });
      if (quickDialog) quickDialog.close();
      if (courseEl) courseEl.value = '';
      if (startEl) startEl.value = '09:00';
      if (endEl) endEl.value = '11:00';
      if (roomEl) roomEl.value = '';
      toast('Class added. Press Save timetable.');
      window.__ilmuDirty = true;
    });
  }

  // One-off changes (cancel/move/extra). This button previously had no handler.
  var overrideList = document.getElementById('override-list');
  var overrideTemplate = document.getElementById('override-template');
  var addOverride = document.getElementById('add-override');
  if (overrideList && overrideTemplate && addOverride) {
    addOverride.addEventListener('click', function () {
      overrideList.appendChild(overrideTemplate.content.cloneNode(true));
      bindRemove(overrideList);
      var last = overrideList.querySelector('.slot-row:last-child input[name="override_date[]"]');
      if (last) last.focus();
    });
    bindRemove(overrideList);
  }

  // Drag and drop on desktop.
  var coarse = window.matchMedia && window.matchMedia('(pointer: coarse)').matches;
  qsa('[data-grid-slot]').forEach(function (card) {
    if (coarse) card.removeAttribute('draggable');
    card.addEventListener('dragstart', function (e) {
      dragUid = card.getAttribute('data-uid');
      card.classList.add('dragging');
      if (e.dataTransfer) {
        e.dataTransfer.effectAllowed = 'move';
        e.dataTransfer.setData('text/plain', dragUid || '');
      }
    });
    card.addEventListener('dragend', function () {
      card.classList.remove('dragging');
      dragUid = null;
      justDragged = true;
      setTimeout(function () { justDragged = false; }, 250);
    });
    card.addEventListener('click', function () {
      if (justDragged) return;
      openEditor(card);
    });
    card.addEventListener('keydown', function (e) {
      if (e.key === 'Enter' || e.key === ' ') {
        e.preventDefault();
        openEditor(card);
        return;
      }
      if (e.key === 'ArrowLeft' || e.key === 'ArrowRight') {
        e.preventDefault();
        var current = Number(card.getAttribute('data-weekday') || 0);
        var next = current + (e.key === 'ArrowRight' ? 1 : -1);
        if (next < 1) next = 7;
        if (next > 7) next = 1;
        moveCard(card.getAttribute('data-uid'), String(next));
        card.focus();
      }
    });
  });
  qsa('.tt-day[data-day]').forEach(function (td) {
    td.addEventListener('dragover', function (e) {
      if (!dragUid) return;
      e.preventDefault();
      if (e.dataTransfer) e.dataTransfer.dropEffect = 'move';
      td.classList.add('drop-target');
    });
    td.addEventListener('dragleave', function (e) {
      if (!td.contains(e.relatedTarget)) td.classList.remove('drop-target');
    });
    td.addEventListener('drop', function (e) {
      e.preventDefault();
      td.classList.remove('drop-target');
      if (!dragUid) return;
      var range = gridRange();
      var rect = td.getBoundingClientRect();
      var start = range.start + (e.clientY - rect.top);
      moveCardAt(dragUid, td.getAttribute('data-day'), start);
    });
  });
  qsa('.tt-day[data-day]').forEach(layoutDay);

  qsa('[data-open-classes]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      if (quickForm && openQuick()) return;
      var details = document.getElementById('classes');
      if (details) details.open = true;
      var addBtn = document.getElementById('add-slot');
      if (addBtn) addBtn.click();
    });
  });

  var saveEdit = qs('#edit-slot-save');
  if (saveEdit) saveEdit.addEventListener('click', applyEditor);
})();
