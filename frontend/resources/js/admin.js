// ==========================================================================
// Vero Admin Panel Scripts (no dependencies)
// ==========================================================================

'use strict';

const body = document.body;


// ==========================================================================
// 1. Theme Toggle
// Shared with the storefront theme key so the choice persists across pages.
// ==========================================================================
if (localStorage.getItem('vero-theme') === 'dark') {
  body.classList.add('dark');
}

document.getElementById('admin-theme')?.addEventListener('click', () => {
  body.classList.toggle('dark');
  localStorage.setItem(
    'vero-theme',
    body.classList.contains('dark') ? 'dark' : 'light'
  );
});


// ==========================================================================
// 2. Mobile Sidebar Navigation
// Toggled via the menu button, closed via the scrim or Escape key.
// ==========================================================================
const shell = document.querySelector('.shell');

document.getElementById('admin-menu')?.addEventListener('click', () => {
  shell?.classList.toggle('nav-open');
});

document.querySelector('.scrim')?.addEventListener('click', () => {
  shell?.classList.remove('nav-open');
});

document.addEventListener('keydown', (e) => {
  if (e.key === 'Escape') {
    shell?.classList.remove('nav-open');
  }
});


// ==========================================================================
// 3. Confirm Before Destructive Actions
// Usage: <form data-confirm="message">
// ==========================================================================
document.addEventListener('submit', (e) => {
  const msg = e.target?.dataset?.confirm;

  if (msg && !window.confirm(msg)) {
    e.preventDefault();
  }
});


// ==========================================================================
// 4. Show / Hide Password
// Usage: <button data-toggle-pw="inputId">
// ==========================================================================
document.querySelectorAll('[data-toggle-pw]').forEach((btn) => {
  btn.addEventListener('click', () => {
    const input = document.getElementById(btn.dataset.togglePw);

    if (!input) return;

    const show = input.type === 'password';
    input.type = show ? 'text' : 'password';

    btn.querySelector('i')?.classList.toggle('fa-eye', !show);
    btn.querySelector('i')?.classList.toggle('fa-eye-slash', show);
  });
});


// ==========================================================================
// 5. Image Picker
// Upload from the device OR paste a link, with live preview.
// Only one source is kept: switching tabs clears the other.
// ==========================================================================
document.querySelectorAll('[data-imgpick]').forEach((root) => {
  const tabs    = root.querySelectorAll('[data-tab]');
  const panes   = root.querySelectorAll('[data-pane]');
  const file    = root.querySelector('input[type=file]');
  const url     = root.querySelector('input[name=image_url]');
  const preview = root.querySelector('.preview');

  // Update the preview image; hide it when there is no valid source.
  const show = (src) => {
    if (!preview) return;

    if (src) {
      preview.src = src;
      preview.hidden = false;
    } else {
      preview.hidden = true;
    }
  };

  // Activate the selected tab and pane, and clear the inactive source.
  const select = (name) => {
    tabs.forEach((t) => t.classList.toggle('on', t.dataset.tab === name));
    panes.forEach((p) => { p.hidden = p.dataset.pane !== name; });

    // Only one source is sent: switching tab clears the other one.
    if (name === 'upload' && url)  url.value = '';
    if (name === 'link'   && file) file.value = '';
  };

  tabs.forEach((t) => t.addEventListener('click', () => select(t.dataset.tab)));

  // Live preview from a chosen local file.
  file?.addEventListener('change', () => {
    const f = file.files?.[0];
    if (f) show(URL.createObjectURL(f));
  });

  // Live preview from a pasted HTTPS link, falling back to the current image.
  url?.addEventListener('input', () => {
    const v = url.value.trim();
    show(v.startsWith('https://') ? v : root.dataset.current || '');
  });

  // Hide the preview if the image fails to load.
  preview?.addEventListener('error', () => {
    preview.hidden = true;
  });
});


// ==========================================================================
// 6. Product Options Table (Variants)
// Adds new rows and removes existing ones.
// ==========================================================================
(function () {
  const table  = document.getElementById('variant-rows');
  const addBtn = document.getElementById('add-variant-row');

  if (!table || !addBtn) return;

  // Remove a variant row (ignored if it's the header row).
  // Removing a saved row deletes that option when the form is saved.
  table.addEventListener('click', function (e) {
    const btn = e.target.closest('[data-remove-row]');
    if (!btn) return;

    const row = btn.closest('.variant-row');
    if (row && !row.classList.contains('variant-head')) {
      row.remove();
    }
  });

  // Add a new variant row by cloning the last one.
  addBtn.addEventListener('click', function () {
    const rows = Array.from(table.querySelectorAll('.variant-row:not(.variant-head)'));
    const last = rows[rows.length - 1];

    if (!last) return;

    // Compute the next available variant index from existing inputs.
    const next = Math.max(0, ...rows.map(function (r) {
      const m = /variants\[(\d+)\]/.exec(r.querySelector('input').name || '');
      return m ? Number(m[1]) : 0;
    })) + 1;

    const clone = last.cloneNode(true);

    // Reset the cloned inputs so the row starts empty.
    clone.querySelectorAll('input').forEach(function (input) {
      input.name = input.name.replace(/variants\[\d+\]/, 'variants[' + next + ']');

      if (input.type === 'checkbox') {
        input.checked = true;
      } else if (input.name.endsWith('[id]')) {
        input.value = '';
      } else {
        input.value = '';
      }
    });

    table.appendChild(clone);
    clone.querySelector('input').focus();
  });
})();