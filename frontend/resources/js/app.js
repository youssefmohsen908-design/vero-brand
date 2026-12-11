// ==========================================================================
// Vero — Storefront & Shared Scripts (no dependencies)
// ==========================================================================

import './bootstrap';


// ==========================================================================
// 1. Account Dropdown
// Closes when clicking outside the menu or pressing Escape.
// ==========================================================================
const accountMenu = document.getElementById('account-menu');

if (accountMenu) {
  document.addEventListener('click', (event) => {
    if (!accountMenu.contains(event.target)) {
      accountMenu.removeAttribute('open');
    }
  });

  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') {
      accountMenu.removeAttribute('open');
    }
  });
}


// ==========================================================================
// 2. Broken Image Handling
// Images that fail to load (broken or blocked link) are hidden so the
// VERO placeholder / dark banner shows instead.
// ==========================================================================
document.addEventListener('error', (event) => {
  if (event.target instanceof HTMLImageElement) {
    event.target.classList.add('img-failed');
  }
}, true);

// Also mark images that already failed before this script ran.
document.querySelectorAll('img').forEach((img) => {
  if (img.complete && img.naturalWidth === 0 && img.getAttribute('src')) {
    img.classList.add('img-failed');
  }
});


// ==========================================================================
// 3. Theme Toggle
// Stored per browser (localStorage is only used on the real website,
// not in artifacts).
// ==========================================================================
const themeButton = document.getElementById('theme-toggle');

if (localStorage.getItem('vero-theme') === 'dark') {
  document.body.classList.add('dark');
}

themeButton?.addEventListener('click', () => {
  document.body.classList.toggle('dark');
  localStorage.setItem(
    'vero-theme',
    document.body.classList.contains('dark') ? 'dark' : 'light'
  );
});


// ==========================================================================
// 4. Vero Assistant Panel
// Replies come from the local rules in AiStoreAssistant.php.
// ==========================================================================
const panel       = document.getElementById('assistant-panel');
const openButton  = document.getElementById('assistant-open');
const closeButton = document.getElementById('assistant-close');
const form        = document.getElementById('assistant-form');
const input       = document.getElementById('assistant-input');
const box         = document.getElementById('assistant-messages');
const isArabic    = document.documentElement.lang === 'ar';

if (panel && openButton) {
  openButton.addEventListener('click', () => {
    panel.hidden = false;
    input?.focus();
  });

  closeButton?.addEventListener('click', () => {
    panel.hidden = true;
    openButton.focus();
  });
}

// Append a message bubble and auto-scroll to it.
const addMessage = (text, cls = '') => {
  const p = document.createElement('p');
  if (cls) p.className = cls;
  p.textContent = text;
  box.appendChild(p);
  box.scrollTop = box.scrollHeight;
  return p;
};

form?.addEventListener('submit', async (event) => {
  event.preventDefault();

  const message = input.value.trim();
  if (!message) return;

  addMessage(message, 'user');
  input.value = '';

  const pending = addMessage('...', 'assistant-bot');

  try {
    const response = await fetch('/assistant/message', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'Accept': 'application/json',
        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
      },
      body: JSON.stringify({ message }),
    });

    if (!response.ok) throw new Error('bad status');

    const data = await response.json();

    pending.textContent = data.reply || (isArabic ? 'المساعد غير متاح حالياً.' : 'Assistant unavailable.');
    pending.className = '';

    // Optionally append a link to a matching section.
    if (typeof data.link === 'string' && data.link.startsWith('/') && !data.link.startsWith('//')) {
      const a = document.createElement('a');
      a.href = data.link;
      a.className = 'assistant-section-link';
      a.textContent = isArabic ? 'اضغط هنا لفتح القسم' : 'Tap here to open this section';
      box.appendChild(a);
    }
  } catch {
    pending.textContent = isArabic ? 'المساعد غير متاح حالياً.' : 'Assistant unavailable.';
    pending.className = '';
  }

  box.scrollTop = box.scrollHeight;
});


// ==========================================================================
// 5. Home Banner Slider
// Three slides rotate automatically every 3 seconds, with arrows and dots
// for manual control.
// ==========================================================================
const veroSlider = document.querySelector('[data-vero-slider]');

if (veroSlider) {
  const slides   = [...veroSlider.querySelectorAll('.vero-slide')];
  const dots     = [...veroSlider.querySelectorAll('[data-slider-dot]')];
  const previous = veroSlider.querySelector('[data-slider-prev]');
  const next     = veroSlider.querySelector('[data-slider-next]');

  let active = Math.max(0, slides.findIndex((slide) => slide.classList.contains('is-active')));
  let timer;

  // Switch to a specific slide, wrapping around at the ends.
  const showSlide = (index) => {
    active = (index + slides.length) % slides.length;

    slides.forEach((slide, i) => {
      const current = i === active;
      slide.classList.toggle('is-active', current);
      slide.setAttribute('aria-hidden', String(!current));
      slide.tabIndex = current ? 0 : -1;
    });

    dots.forEach((dot, i) => {
      const current = i === active;
      dot.classList.toggle('is-active', current);
      dot.setAttribute('aria-current', String(current));
    });
  };

  const stop = () => window.clearInterval(timer);

  const start = () => {
    stop();
    if (slides.length > 1 && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
      timer = window.setInterval(() => showSlide(active + 1), 3000);
    }
  };

  previous?.addEventListener('click', () => { showSlide(active - 1); start(); });
  next?.addEventListener('click', () => { showSlide(active + 1); start(); });

  dots.forEach((dot) => {
    dot.addEventListener('click', () => {
      showSlide(Number(dot.dataset.sliderDot));
      start();
    });
  });

  // Pause on hover / focus / hidden tab; resume afterwards.
  veroSlider.addEventListener('mouseenter', stop);
  veroSlider.addEventListener('mouseleave', start);
  veroSlider.addEventListener('focusin', stop);
  veroSlider.addEventListener('focusout', start);
  document.addEventListener('visibilitychange', () => document.hidden ? stop() : start());

  start();
}


// ==========================================================================
// 6. Product Detail Gallery
// Swap the large image when a thumbnail is selected.
// ==========================================================================
document.addEventListener('click', function (event) {
  const thumb = event.target.closest('[data-gallery-src]');
  if (!thumb) return;

  const main = document.getElementById('product-main-image');
  if (!main) return;

  main.src = thumb.dataset.gallerySrc;

  document.querySelectorAll('.pd-thumb').forEach((item) => {
    if (item === thumb) item.setAttribute('aria-current', 'true');
    else item.removeAttribute('aria-current');
  });
});


// ==========================================================================
// 7. Product Page — Zoom Dialog
// ==========================================================================
(function () {
  const trigger = document.getElementById('pd-zoom-trigger');
  const dialog  = document.getElementById('pd-zoom');
  const zoomImg = document.getElementById('pd-zoom-img');
  const main    = document.getElementById('product-main-image');

  if (!trigger || !dialog || !zoomImg || !main) return;

  // Open the dialog with the current main image.
  trigger.addEventListener('click', function () {
    zoomImg.src = main.src;
    zoomImg.alt = main.alt;
    zoomImg.classList.remove('zoomed');

    if (typeof dialog.showModal === 'function') dialog.showModal();
    else dialog.setAttribute('open', '');
  });

  // Click on the image to toggle between fit and zoomed.
  zoomImg.addEventListener('click', function () {
    zoomImg.classList.toggle('zoomed');
  });

  const close = dialog.querySelector('[data-zoom-close]');
  if (close) close.addEventListener('click', function () { dialog.close(); });

  // Close when clicking the backdrop.
  dialog.addEventListener('click', function (e) {
    if (e.target === dialog) dialog.close();
  });
})();


// ==========================================================================
// 8. Product Page — Size / Color Picker
// Only in-stock combinations can be chosen.
// ==========================================================================
(function () {
  const dataEl = document.getElementById('pd-variant-data');
  const form   = document.getElementById('pd-form');

  if (!dataEl || !form) return;

  const variants     = JSON.parse(dataEl.textContent || '[]');
  const idInput      = document.getElementById('pd-variant-id');
  const stockEl      = document.getElementById('pd-stock');
  const alertEl      = document.getElementById('pd-alert');
  const submit       = form.querySelector('button[type="submit"]');
  const qty          = form.querySelector('input[name="quantity"]');
  const colorRadios  = Array.from(form.querySelectorAll('input[name="pd_color"]'));
  const sizeRadios   = Array.from(form.querySelectorAll('input[name="pd_size"]'));

  // Localized strings for Arabic / English UI.
  const isAr = document.documentElement.lang === 'ar';
  const T = isAr
    ? {
        choose: 'اختر المقاس واللون',
        out: 'غير متوفر لهذا الاختيار',
        ok: 'متوفر',
        left: function (n) { return 'متبقي ' + n + ' قطع فقط'; },
        pick: 'اختر خياراً متوفراً قبل الإضافة للسلة.',
      }
    : {
        choose: 'Choose a size and colour',
        out: 'Not available for this choice',
        ok: 'In stock',
        left: function (n) { return 'Only ' + n + ' left'; },
        pick: 'Choose an available option before adding to the cart.',
      };

  // A variant is buyable when it's available and its stock isn't zero.
  const buyable = function (v) {
    return v.available && (v.stock === null || v.stock > 0);
  };

  const needColor = colorRadios.length > 0;
  const needSize  = sizeRadios.length > 0;

  // Read the currently selected color and size.
  function current() {
    const c = colorRadios.find(function (r) { return r.checked; });
    const s = sizeRadios.find(function (r) { return r.checked; });
    return { color: c ? c.value : null, size: s ? s.value : null };
  }

  // Find the exact buyable variant for a color + size combination.
  function exact(color, size) {
    return variants.find(function (v) {
      return buyable(v)
        && (!needColor || v.color === color)
        && (!needSize  || v.size  === size);
    }) || null;
  }

  // Disable unavailable options and update stock / submit state.
  function refresh() {
    const sel = current();

    // Size options: enabled if any buyable variant matches the current color.
    sizeRadios.forEach(function (r) {
      const ok = variants.some(function (v) {
        return buyable(v)
          && v.size === r.value
          && (!needColor || !sel.color || v.color === sel.color);
      });
      r.disabled = !ok;
      r.closest('label').classList.toggle('is-disabled', !ok);
    });

    // Color options: enabled if any buyable variant matches the current size.
    colorRadios.forEach(function (r) {
      const ok = variants.some(function (v) {
        return buyable(v)
          && v.color === r.value
          && (!needSize || !sel.size || v.size === sel.size);
      });
      r.disabled = !ok;
      r.closest('label').classList.toggle('is-disabled', !ok);
    });

    // Both selections required (if the option exists) before a variant can match.
    const ready = (!needColor || sel.color) && (!needSize || sel.size);
    const v = ready ? exact(sel.color, sel.size) : null;

    idInput.value = v ? String(v.id) : '';
    if (submit) submit.disabled = !v;
    if (qty)    qty.disabled    = !v;

    // Update the visible label text for the selected options.
    const colorLabel = document.getElementById('pd-color-label');
    const sizeLabel  = document.getElementById('pd-size-label');
    if (colorLabel) colorLabel.textContent = sel.color || '';
    if (sizeLabel)  sizeLabel.textContent  = sel.size  || '';

    // Stock hint text.
    if (!ready)                             stockEl.textContent = T.choose;
    else if (!v)                            stockEl.textContent = T.out;
    else if (v.stock === null || v.stock > 5) stockEl.textContent = T.ok;
    else                                    stockEl.textContent = T.left(v.stock);

    if (alertEl) alertEl.hidden = true;
  }

  // Start on the first combination that is in stock.
  const first = variants.find(buyable);
  if (first) {
    if (needColor) {
      const r = colorRadios.find(function (x) { return x.value === first.color; });
      if (r) r.checked = true;
    }
    if (needSize) {
      const r = sizeRadios.find(function (x) { return x.value === first.size; });
      if (r) r.checked = true;
    }
  }

  // Re-check availability whenever a color or size is changed.
  colorRadios.concat(sizeRadios).forEach(function (r) {
    r.addEventListener('change', refresh);
  });

  // Block submission when no valid variant is selected.
  form.addEventListener('submit', function (e) {
    if (!idInput.value) {
      e.preventDefault();
      if (alertEl) {
        alertEl.textContent = T.pick;
        alertEl.hidden = false;
      }
    }
  });

  refresh();
})();