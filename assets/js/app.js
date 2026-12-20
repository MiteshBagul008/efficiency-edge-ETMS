// Efficiency Edge - small helpers (no external libraries)
(function () {
  'use strict';

  // Mobile sidebar toggle
  var btn = document.getElementById('menuBtn');
  var sidebar = document.getElementById('sidebar');
  if (btn && sidebar) {
    btn.addEventListener('click', function () { sidebar.classList.toggle('open'); });
    document.addEventListener('click', function (e) {
      if (sidebar.classList.contains('open') && !sidebar.contains(e.target) && !btn.contains(e.target)) {
        sidebar.classList.remove('open');
      }
    });
  }

  // Confirmation dialogs: <form data-confirm="Are you sure?">
  document.addEventListener('submit', function (e) {
    var msg = e.target.getAttribute && e.target.getAttribute('data-confirm');
    if (msg && !window.confirm(msg)) { e.preventDefault(); }
  });

  // Prevent double submits
  document.addEventListener('submit', function (e) {
    if (e.defaultPrevented) return;
    var f = e.target;
    if (f.tagName !== 'FORM' || f.method.toLowerCase() !== 'post') return;
    var b = f.querySelector('button[type=submit]:not([data-multi])');
    if (b) { setTimeout(function () { b.disabled = true; }, 0); }
  });

  // Task form: show only the members of the chosen project in the "Assign to" list
  var proj = document.getElementById('project_id');
  var assignee = document.getElementById('assigned_to');
  var dataEl = document.getElementById('project-members-data');
  if (proj && assignee && dataEl) {
    var members = {};
    try { members = JSON.parse(dataEl.textContent || '{}'); } catch (err) { members = {}; }
    var selected = assignee.getAttribute('data-selected') || '';
    var fill = function () {
      var list = members[proj.value] || [];
      assignee.innerHTML = '';
      var first = document.createElement('option');
      first.value = ''; first.textContent = list.length ? '-- Select employee --' : '-- This project has no members --';
      assignee.appendChild(first);
      list.forEach(function (m) {
        var o = document.createElement('option');
        o.value = m.id; o.textContent = m.name + ' (' + m.role + ')';
        if (String(m.id) === String(selected)) o.selected = true;
        assignee.appendChild(o);
      });
    };
    proj.addEventListener('change', function () { selected = ''; fill(); });
    fill();
  }
})();
