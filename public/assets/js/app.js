document.querySelectorAll('.donut-wrap').forEach((wrap) => {
  wrap.querySelectorAll('.legend-pick').forEach((button) => {
    button.addEventListener('click', () => {
      button.classList.toggle('is-on');
      const slice = wrap.querySelector('.donut-slice[data-slice="' + button.dataset.slice + '"]');
      if (slice) slice.classList.toggle('is-on');
      wrap.classList.toggle('is-filtering', wrap.querySelector('.legend-pick.is-on') !== null);
    });
  });
});

document.querySelectorAll('[data-bar-legend]').forEach((legend) => {
  const bars = legend.parentElement.querySelector('.bars');
  if (!bars) return;
  legend.querySelectorAll('.legend-pick').forEach((button) => {
    button.addEventListener('click', () => {
      button.classList.toggle('is-on');
      bars.querySelectorAll('[data-series="' + button.dataset.series + '"]').forEach((bar) => {
        bar.classList.toggle('is-on');
      });
      const active = legend.querySelector('.legend-pick.is-on') !== null;
      legend.classList.toggle('is-filtering', active);
      bars.classList.toggle('is-filtering', active);
    });
  });
});

document.addEventListener('submit', (event) => {
  const form = event.target;
  if (!(form instanceof HTMLFormElement)) return;
  const submitter = event.submitter;
  const message = (submitter instanceof HTMLElement && submitter.dataset.confirm)
    || form.dataset.confirm
    || '';
  if (message !== '' && !window.confirm(message)) {
    event.preventDefault();
  }
});

const colorPreview = document.querySelector('[data-color-preview]');
if (colorPreview) {
  const colorMap = {
    color_primary: '--pine',
    color_button_text: '--btn-ink',
    color_accent: '--clay',
    color_bg: '--paper',
    color_ink: '--ink',
    color_muted: '--muted',
  };
  const paintPreview = () => {
    Object.entries(colorMap).forEach(([name, cssVar]) => {
      const input = document.querySelector('[name="' + name + '"]');
      if (input && input.value) colorPreview.style.setProperty(cssVar, input.value);
    });
  };
  document.querySelectorAll('input[type="color"]').forEach((input) => {
    input.addEventListener('input', paintPreview);
  });
}

const logoSize = document.querySelector('[name="logo_height"]');
if (logoSize) {
  const paintLogo = () => {
    document.documentElement.style.setProperty('--logo-height', logoSize.value + 'px');
    const label = document.querySelector('[data-logo-size]');
    if (label) label.textContent = logoSize.value + ' px';
  };
  logoSize.addEventListener('input', paintLogo);
}

const brandTitle = document.querySelector('[name="show_brand_title"]');
if (brandTitle) {
  const paintTitle = () => {
    const hide = !brandTitle.checked;
    document.querySelectorAll('.brand').forEach((brand) => {
      brand.classList.toggle('brand-logo-only', hide);
      const name = brand.querySelector('.brand-name');
      if (name) name.hidden = hide;
      if (hide) brand.setAttribute('aria-label', name ? name.textContent : 'Home');
      else brand.removeAttribute('aria-label');
    });
    const preview = document.querySelector('[data-brand-title]');
    if (preview) preview.hidden = hide;
  };
  brandTitle.addEventListener('change', paintTitle);
}

document.querySelectorAll('input[type="file"][data-preview]').forEach((input) => {
  input.addEventListener('change', () => {
    const file = input.files && input.files[0];
    const target = document.querySelector('[data-preview-target="' + input.dataset.preview + '"]');
    if (!file || !target) return;
    const url = URL.createObjectURL(file);
    if (target.tagName === 'IMG') {
      target.src = url;
      return;
    }
    const img = document.createElement('img');
    img.src = url;
    img.alt = '';
    target.replaceWith(img);
    img.dataset.previewTarget = input.dataset.preview;
  });
});

document.querySelectorAll('[data-copy]').forEach((el) => {
  el.addEventListener('click', async () => {
    const value = el.getAttribute('data-copy') || '';
    try {
      await navigator.clipboard.writeText(value);
      el.textContent = 'Copiato';
    } catch (e) {
      el.textContent = 'Copia non riuscita';
    }
  });
});

function setMenu(open) {
  document.body.classList.toggle('menu-open', open);
  document.querySelectorAll('.sidebar-backdrop').forEach((el) => {
    el.hidden = !open;
  });
  document.querySelectorAll('.bottom-more').forEach((el) => {
    el.classList.toggle('is-open', open);
  });
}

document.querySelectorAll('[data-menu-open]').forEach((el) => {
  el.addEventListener('click', () => {
    if (el.classList.contains('bottom-more') && document.body.classList.contains('menu-open')) {
      setMenu(false);
      return;
    }
    setMenu(true);
  });
});
document.querySelectorAll('[data-menu-close]').forEach((el) => {
  el.addEventListener('click', () => setMenu(false));
});
document.addEventListener('keydown', (event) => {
  if (event.key === 'Escape') {
    setMenu(false);
    closeDaySheet();
  }
});

const CAL_VISTA_KEY = 'bizplan.cal.vista';

function closeDaySheet() {
  const sheet = document.getElementById('day-sheet');
  if (!sheet) return;
  sheet.hidden = true;
  document.querySelectorAll('.cal-cell.is-selected, .cal-week-dayhead.is-selected').forEach((cell) => {
    cell.classList.remove('is-selected');
  });
}

function openDay(dayOrIso) {
  const sheet = document.getElementById('day-sheet');
  if (!sheet) return;
  const token = String(dayOrIso || '');
  const byDate = /^\d{4}-\d{2}-\d{2}$/.test(token);
  const details = sheet.querySelectorAll('.day-detail');
  let label = 'Giorno';
  let matched = null;
  details.forEach((detail) => {
    const match = byDate
      ? detail.dataset.date === token
      : detail.dataset.day === token;
    detail.hidden = !match;
    if (match) {
      label = detail.dataset.label || label;
      matched = detail;
    }
  });
  const title = document.getElementById('day-sheet-title');
  if (title) title.textContent = label;
  const form = document.getElementById('event-form');
  if (form) form.hidden = true;
  sheet.hidden = false;
  const iso = matched?.dataset.date || (byDate ? token : '');
  const day = matched?.dataset.day || (!byDate ? token : '');
  document.querySelectorAll('.cal-cell').forEach((cell) => {
    cell.classList.toggle('is-selected', !!day && cell.dataset.day === String(day));
  });
  document.querySelectorAll('.cal-week-dayhead').forEach((cell) => {
    const on = iso !== '' ? cell.dataset.date === iso : (!!day && cell.dataset.day === String(day));
    cell.classList.toggle('is-selected', on);
  });
  sheet.scrollIntoView({ behavior: 'smooth', block: 'start' });
}

function showEventForm(isoDate) {
  const form = document.getElementById('event-form');
  const sheet = document.getElementById('day-sheet');
  if (!form || !sheet) return;
  sheet.hidden = false;
  form.hidden = false;
  if (isoDate) {
    const start = form.querySelector('[name="start_at"]');
    const end = form.querySelector('[name="end_at"]');
    if (start) start.value = isoDate + 'T09:00';
    if (end) end.value = '';
  }
  form.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
}

document.querySelectorAll('.cal-chip').forEach((chip) => {
  chip.addEventListener('click', (event) => {
    event.stopPropagation();
    const day = chip.dataset.day || chip.closest('.cal-cell')?.dataset.day;
    const date = chip.dataset.date || chip.closest('.cal-cell')?.dataset.date;
    document.querySelectorAll('.cal-chip.is-open').forEach((el) => el.classList.remove('is-open'));
    chip.classList.add('is-open');
    if (date) openDay(date);
    else if (day) openDay(day);
  });
});

document.querySelectorAll('.cal-cell[data-day]').forEach((cell) => {
  cell.addEventListener('click', () => openDay(cell.dataset.date || cell.dataset.day));
});

document.querySelectorAll('.cal-week-dayhead[data-date], .cal-week-chip[data-date], .cal-week-block[data-date]').forEach((el) => {
  el.addEventListener('click', (event) => {
    event.stopPropagation();
    if (el.dataset.date) openDay(el.dataset.date);
  });
});

document.querySelectorAll('.cal-week-col[data-date]').forEach((col) => {
  col.addEventListener('click', (event) => {
    if (event.target !== col && !(event.target instanceof Element && event.target.classList.contains('cal-week-slot'))) {
      return;
    }
    if (col.dataset.date) openDay(col.dataset.date);
  });
});

document.querySelectorAll('[data-show-form]').forEach((button) => {
  button.addEventListener('click', () => showEventForm(button.dataset.date || ''));
});

const openNewEvent = () => {
  const sheet = document.getElementById('day-sheet');
  const today = sheet?.dataset.today || '';
  const todayIso = sheet?.dataset.todayIso || '';
  const selected = document.querySelector('.cal-cell.is-selected, .cal-week-dayhead.is-selected');
  const date = selected?.dataset.date || todayIso;
  const day = selected?.dataset.day || (today !== '0' ? today : '');
  if (date) {
    openDay(date);
    showEventForm(date);
    return;
  }
  if (day) {
    openDay(day);
    const detail = sheet?.querySelector('.day-detail[data-day="' + day + '"]');
    showEventForm(detail?.dataset.date || '');
    return;
  }
  document.querySelectorAll('.day-detail').forEach((detail) => { detail.hidden = true; });
  const title = document.getElementById('day-sheet-title');
  if (title) title.textContent = 'Nuovo evento';
  const now = new Date();
  const iso = now.getFullYear() + '-' + String(now.getMonth() + 1).padStart(2, '0') + '-' + String(now.getDate()).padStart(2, '0');
  showEventForm(iso);
};

document.querySelector('[data-new-event]')?.addEventListener('click', openNewEvent);

if (document.querySelector('[data-new-event]') && new URLSearchParams(window.location.search).get('nuovo') === '1') {
  openNewEvent();
  const url = new URL(window.location.href);
  url.searchParams.delete('nuovo');
  window.history.replaceState({}, '', url.pathname + url.search + url.hash);
}

document.querySelector('[data-close-day]')?.addEventListener('click', closeDaySheet);

(() => {
  const page = document.querySelector('[data-cal-page]');
  if (!(page instanceof HTMLElement)) return;
  const params = new URLSearchParams(window.location.search);
  const fromUrl = params.get('vista');
  const allowed = ['griglia', 'elenco', 'settimanale'];
  if (fromUrl && allowed.includes(fromUrl)) {
    try { localStorage.setItem(CAL_VISTA_KEY, fromUrl); } catch (_) {}
  } else {
    let saved = '';
    try { saved = localStorage.getItem(CAL_VISTA_KEY) || ''; } catch (_) {}
    if (saved === 'elenco' || saved === 'settimanale') {
      params.set('vista', saved);
      if (saved === 'settimanale' && !params.get('settimana')) {
        const week = page.getAttribute('data-cal-week');
        if (week) params.set('settimana', week);
      }
      window.location.replace(window.location.pathname + '?' + params.toString() + window.location.hash);
      return;
    }
  }
  document.querySelectorAll('[data-cal-vista-link]').forEach((link) => {
    link.addEventListener('click', () => {
      const vista = link.getAttribute('data-cal-vista-link');
      if (vista && allowed.includes(vista)) {
        try { localStorage.setItem(CAL_VISTA_KEY, vista); } catch (_) {}
      }
    });
  });
  const board = document.querySelector('[data-cal-week-board]');
  if (!(board instanceof HTMLElement)) return;
  const scroll = board.querySelector('.cal-week-scroll');
  if (!(scroll instanceof HTMLElement)) return;
  const hourHeight = Number(board.getAttribute('data-hour-height') || 48);
  const workStart = Number(board.getAttribute('data-work-start') || 8);
  const target = Math.max(0, (workStart * hourHeight) - 8);
  scroll.scrollTop = target;
  const showNow = board.getAttribute('data-show-now') === '1';
  const nowLine = board.querySelector('.cal-week-now');
  if (showNow && nowLine instanceof HTMLElement) {
    const syncNow = () => {
      const now = new Date();
      const minutes = now.getHours() * 60 + now.getMinutes();
      nowLine.style.top = ((minutes / 60) * hourHeight) + 'px';
    };
    syncNow();
    window.setInterval(syncNow, 60000);
  }
})();

const templateEditor = document.querySelector('[data-template-editor]');
if (templateEditor) {
  const htmlField = templateEditor.querySelector('[data-tpl-html]');
  const cssField = templateEditor.querySelector('[data-tpl-css]');
  const preview = templateEditor.querySelector('[data-tpl-preview]');
  const blockList = templateEditor.querySelector('[data-tpl-blocks]');
  const nameField = templateEditor.querySelector('[data-tpl-name]');
  const slugField = templateEditor.querySelector('[data-tpl-slug]');
  let slugTouched = slugField.value.trim() !== '';

  const esc = (value) => String(value ?? '').replace(/[&<>"']/g, (ch) => ({
    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
  }[ch]));
  const hrefOf = (value) => {
    const v = String(value || '').trim();
    if (v === '' || v.startsWith('/') || v.startsWith('#') || /^https?:\/\//i.test(v)) return v || '#';
    return '#';
  };
  const blank = (type) => {
    if (type === 'hero') return { type, b1: 'Inizia gratis', h1: '/register', b2: 'Ho già un account', h2: '/login' };
    if (type === 'text') return { type, heading: 'Titolo sezione', body: 'Scrivi qui il testo della sezione.' };
    if (type === 'quote') return { type, text: 'Una frase in evidenza.' };
    if (type === 'buttons') return { type, b1: 'Scopri', h1: '/register', b2: '', h2: '' };
    if (type === 'columns') return { type, h1: 'Prima colonna', t1: 'Testo della prima colonna.', h2: 'Seconda colonna', t2: 'Testo della seconda colonna.' };
    return { type: 'code', html: '' };
  };

  let blocks = [];
  const initial = htmlField.value.trim();
  if (initial !== '') blocks = [{ type: 'code', html: initial }];
  else blocks = [blank('hero')];

  const renderHtml = () => blocks.map((block) => {
    if (block.type === 'code') return block.html || '';
    if (block.type === 'hero') {
      return '<section class="hero"><div class="wrap hero-grid"><div><p class="eyebrow">{{site_name}}</p><h1>{{title}}</h1><p class="lede">{{excerpt}}</p><div class="hero-actions"><a class="btn btn-primary" href="' + esc(hrefOf(block.h1)) + '">' + esc(block.b1) + '</a>' + (block.b2 ? '<a class="btn btn-ghost" href="' + esc(hrefOf(block.h2)) + '">' + esc(block.b2) + '</a>' : '') + '</div></div><div class="hero-card">{{content}}</div></div></section>';
    }
    if (block.type === 'text') {
      return '<section class="page-simple"><div class="wrap prose"><h2>' + esc(block.heading) + '</h2><p>' + esc(block.body) + '</p></div></section>';
    }
    if (block.type === 'quote') {
      return '<section class="page-simple"><div class="wrap"><p class="lede">“' + esc(block.text) + '”</p></div></section>';
    }
    if (block.type === 'buttons') {
      return '<div class="wrap hero-actions"><a class="btn btn-primary" href="' + esc(hrefOf(block.h1)) + '">' + esc(block.b1) + '</a>' + (block.b2 ? '<a class="btn btn-ghost" href="' + esc(hrefOf(block.h2)) + '">' + esc(block.b2) + '</a>' : '') + '</div>';
    }
    return '<section class="page-simple"><div class="wrap grid-2"><div class="card"><h3>' + esc(block.h1) + '</h3><p>' + esc(block.t1) + '</p></div><div class="card"><h3>' + esc(block.h2) + '</h3><p>' + esc(block.t2) + '</p></div></div></section>';
  }).join('\n');

  const paintPreview = () => {
    const samples = {
      '{{title}}': 'La vita familiare, in un solo posto',
      '{{excerpt}}': 'Eventi, spese, budget e conti in un unico spazio.',
      '{{content}}': '<p>Testo di esempio della pagina. Qui compare il contenuto inserito in Pagine.</p>',
      '{{site_name}}': templateEditor.dataset.siteName || 'FamilyPlan',
      '{{site_tagline}}': templateEditor.dataset.siteTagline || '',
    };
    let body = renderHtml();
    Object.entries(samples).forEach(([token, value]) => {
      body = body.split(token).join(value);
    });
    body = body.replace(/<script[\s\S]*?>[\s\S]*?<\/script>/gi, '');
    const css = cssField.value.trim();
    preview.innerHTML = (css ? '<style>' + css.replace(/<\/style/gi, '') + '</style>' : '') + body;
  };

  const field = (label, value, attr) => '<label class="field"><span>' + label + '</span><input data-k="' + attr + '" value="' + esc(value) + '"></label>';
  const area = (label, value, attr) => '<label class="field"><span>' + label + '</span><textarea data-k="' + attr + '">' + esc(value) + '</textarea></label>';

  const draw = () => {
    blockList.innerHTML = '';
    blocks.forEach((block, index) => {
      const card = document.createElement('article');
      card.className = 'tpl-block';
      const titles = { hero: 'Intestazione', text: 'Testo', quote: 'Citazione', buttons: 'Pulsanti', columns: 'Due colonne', code: 'HTML esistente' };
      let fields = '';
      if (block.type === 'hero' || block.type === 'buttons') {
        fields = field('Pulsante primario', block.b1, 'b1') + field('Link', block.h1, 'h1') + field('Secondo pulsante', block.b2, 'b2') + field('Link', block.h2, 'h2');
      } else if (block.type === 'text') {
        fields = field('Titolo', block.heading, 'heading') + area('Testo', block.body, 'body');
      } else if (block.type === 'quote') {
        fields = area('Frase', block.text, 'text');
      } else if (block.type === 'columns') {
        fields = field('Titolo 1', block.h1, 'h1') + area('Testo 1', block.t1, 't1') + field('Titolo 2', block.h2, 'h2') + area('Testo 2', block.t2, 't2');
      } else {
        fields = '<details class="tpl-advanced"><summary>Apri HTML</summary><textarea class="tpl-code" data-k="html">' + esc(block.html) + '</textarea></details>';
      }
      card.innerHTML = '<div class="section-head"><h3>' + titles[block.type] + '</h3><div class="tpl-block-tools"><button class="btn btn-ghost btn-sm" type="button" data-move="-1">Su</button><button class="btn btn-ghost btn-sm" type="button" data-move="1">Giù</button><button class="btn btn-ghost btn-sm" type="button" data-remove>Elimina</button></div></div>' + fields;
      card.querySelectorAll('[data-k]').forEach((input) => {
        input.addEventListener('input', () => {
          block[input.dataset.k] = input.value;
          htmlField.value = renderHtml();
          paintPreview();
        });
      });
      card.querySelector('[data-remove]').addEventListener('click', () => {
        blocks.splice(index, 1);
        if (blocks.length === 0) blocks.push(blank('hero'));
        htmlField.value = renderHtml();
        draw();
      });
      card.querySelectorAll('[data-move]').forEach((button) => {
        button.addEventListener('click', () => {
          const next = index + Number(button.dataset.move);
          if (next < 0 || next >= blocks.length) return;
          const swapped = blocks[index];
          blocks[index] = blocks[next];
          blocks[next] = swapped;
          htmlField.value = renderHtml();
          draw();
        });
      });
      blockList.appendChild(card);
    });
    htmlField.value = renderHtml();
    paintPreview();
  };

  templateEditor.querySelectorAll('[data-add-block]').forEach((button) => {
    button.addEventListener('click', () => {
      blocks.push(blank(button.dataset.addBlock));
      draw();
    });
  });
  cssField.addEventListener('input', paintPreview);
  nameField.addEventListener('input', () => {
    if (slugTouched) return;
    slugField.value = nameField.value.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '');
  });
  slugField.addEventListener('input', () => { slugTouched = true; });
  preview.addEventListener('click', (event) => {
    if (event.target.closest('a')) event.preventDefault();
  });
  draw();
}

const pageEditor = document.querySelector('[data-page-editor]');
if (pageEditor) {
  const contentField = pageEditor.querySelector('[data-page-content]');
  const preview = pageEditor.querySelector('[data-page-preview]');
  const blockList = pageEditor.querySelector('[data-page-blocks]');
  const titleField = pageEditor.querySelector('[data-page-title]');
  const slugField = pageEditor.querySelector('[data-page-slug]');
  const excerptField = pageEditor.querySelector('[data-page-excerpt]');
  const templateField = pageEditor.querySelector('[data-page-template]');
  const modeSwitch = pageEditor.querySelector('[data-editor-modes]');
  const codeField = pageEditor.querySelector('[data-page-code]');
  const codeWrap = pageEditor.querySelector('[data-editor-code-wrap]');
  const hintBlocks = pageEditor.querySelector('[data-editor-hint-blocks]');
  const hintCode = pageEditor.querySelector('[data-editor-hint-code]');
  const templateNode = document.getElementById('fp-page-templates');
  const templates = templateNode ? JSON.parse(templateNode.textContent || '[]') : [];
  let slugTouched = !slugField || slugField.value.trim() !== '';
  let selected = 0;
  let openInsert = null;
  let dragFrom = null;
  let mode = 'blocks';

  const esc = (value) => String(value ?? '').replace(/[&<>"']/g, (ch) => ({
    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
  }[ch]));
  const hrefOf = (value) => {
    const v = String(value || '').trim();
    if (v === '' || v.startsWith('/') || v.startsWith('#') || /^https?:\/\//i.test(v)) return v || '#';
    return '#';
  };
  const svg = (path) => '<svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + path + '</svg>';
  const icons = {
    plus: svg('<path d="M12 5v14M5 12h14"/>'),
    up: svg('<path d="m6 14 6-6 6 6"/>'),
    down: svg('<path d="m6 10 6 6 6-6"/>'),
    trash: svg('<path d="M5 8h14"/><path d="M9 8V6.2A1.2 1.2 0 0 1 10.2 5h3.6A1.2 1.2 0 0 1 15 6.2V8"/><path d="M7.2 8 8 19h8l.8-11"/>'),
    copy: svg('<rect x="8" y="8" width="11" height="12" rx="2"/><path d="M6 16V6.5A1.5 1.5 0 0 1 7.5 5H15"/>'),
    bold: svg('<path d="M8 5h5.2a3.2 3.2 0 0 1 0 6.4H8zM8 11.4h6.2a3.3 3.3 0 0 1 0 6.6H8z"/>'),
    italic: svg('<path d="M14 5h-5M15 19H9M13 5 10 19"/>'),
    link: svg('<path d="M10 13a4 4 0 0 0 6 0l2-2a4 4 0 0 0-6-6l-1 1"/><path d="M14 11a4 4 0 0 0-6 0l-2 2a4 4 0 0 0 6 6l1-1"/>'),
    unlink: svg('<path d="M10 13a4 4 0 0 0 6 0l2-2a4 4 0 0 0-6-6"/><path d="m4 4 16 16"/>'),
    underline: svg('<path d="M7 4v7a5 5 0 0 0 10 0V4M6 20h12"/>'),
    strike: svg('<path d="M6 12h12M8 7.2A3.2 3.2 0 0 1 12 5c2 0 3.2 1 3.2 2.4M8.2 16.6C8.6 18 10 19 12.2 19c2.4 0 3.8-1.2 3.8-2.8"/>'),
    list: svg('<path d="M10 6h10M10 12h10M10 18h10"/><path d="M5 6h.01M5 12h.01M5 18h.01"/>'),
    numbers: svg('<path d="M10 6h11M10 12h11M10 18h11M4 6h1v4M4 10h2M6 18H4c0-1 2-2 2-3s-1-1.5-2-1"/>'),
    alignLeft: svg('<path d="M4 6h16M4 12h10M4 18h14"/>'),
    alignCenter: svg('<path d="M4 6h16M7 12h10M5 18h14"/>'),
    alignRight: svg('<path d="M4 6h16M10 12h10M6 18h14"/>'),
    drag: svg('<path d="M8 7h.01M8 12h.01M8 17h.01M14 7h.01M14 12h.01M14 17h.01"/>'),
  };
  const kinds = [
    ['heading', 'Titolo'],
    ['paragraph', 'Paragrafo'],
    ['list', 'Elenco'],
    ['quote', 'Citazione'],
    ['image', 'Immagine'],
    ['slider', 'Slide'],
    ['video', 'Video'],
    ['buttons', 'Pulsanti'],
    ['divider', 'Separatore'],
    ['html', 'HTML'],
  ];
  const names = { heading: 'Titolo', paragraph: 'Paragrafo', list: 'Elenco', quote: 'Citazione', image: 'Immagine', slider: 'Slide', video: 'Video', buttons: 'Pulsanti', divider: 'Separatore', html: 'HTML' };
  const blank = (type) => {
    if (type === 'heading') return { type, text: '', level: 'h2', align: 'left' };
    if (type === 'list') return { type, ordered: false, className: '', items: [''] };
    if (type === 'quote') return { type, text: '', align: 'left' };
    if (type === 'image') return { type, src: '', alt: '', caption: '', align: 'center' };
    if (type === 'slider') return { type, slides: [] };
    if (type === 'video') return { type, url: '', file: '', title: '' };
    if (type === 'buttons') return { type, items: [{ label: 'Scopri', href: '/register', style: 'primary' }] };
    if (type === 'divider') return { type };
    if (type === 'html') return { type, html: '' };
    return { type: 'paragraph', text: '', align: 'left' };
  };
  const alignOf = (el) => el.classList.contains('fp-align-center') ? 'center' : el.classList.contains('fp-align-right') ? 'right' : el.classList.contains('fp-align-wide') ? 'wide' : 'left';
  const localSrc = (value) => {
    const v = String(value || '').trim();
    return /^\/uploads\/[A-Za-z0-9._/-]+$/.test(v) && !v.includes('..') ? v : '';
  };
  const videoEmbed = (url) => {
    const v = String(url || '').trim();
    let match = v.match(/(?:youtube\.com\/(?:watch\?v=|embed\/)|youtu\.be\/|youtube-nocookie\.com\/embed\/)([\w-]{6,})/);
    if (match) return 'https://www.youtube-nocookie.com/embed/' + match[1];
    match = v.match(/vimeo\.com\/(?:video\/)?(\d+)/);
    if (match) return 'https://player.vimeo.com/video/' + match[1];
    return '';
  };
  const uploadFile = async (file, kind) => {
    const token = pageEditor.querySelector('[name="_csrf"]');
    const body = new FormData();
    if (token) body.append('_csrf', token.value);
    body.append('kind', kind);
    body.append('file', file);
    const response = await fetch('/admin/media', { method: 'POST', body, credentials: 'same-origin' });
    const data = await response.json().catch(() => ({}));
    if (!response.ok || !data.url) throw new Error(data.error || 'Caricamento non riuscito.');
    return data.url;
  };
  const inline = (html) => {
    const root = document.createElement('div');
    root.innerHTML = String(html || '');
    const clean = (node) => {
      let out = '';
      node.childNodes.forEach((child) => {
        if (child.nodeType === 3) { out += esc(child.textContent); return; }
        if (child.nodeType !== 1) return;
        const tag = child.tagName.toLowerCase();
        const inner = clean(child);
        if (tag === 'strong' || tag === 'b') out += '<strong>' + inner + '</strong>';
        else if (tag === 'em' || tag === 'i') out += '<em>' + inner + '</em>';
        else if (tag === 'u') out += '<u>' + inner + '</u>';
        else if (tag === 's' || tag === 'strike' || tag === 'del') out += '<s>' + inner + '</s>';
        else if (tag === 'br') out += '<br>';
        else if (tag === 'a') out += '<a href="' + esc(hrefOf(child.getAttribute('href'))) + '">' + inner + '</a>';
        else out += inner;
      });
      return out;
    };
    return clean(root);
  };
  const classOf = (value) => String(value || '').split(/\s+/).filter((token) => /^[A-Za-z0-9_-]+$/.test(token)).join(' ');
  const parseBlocks = (html) => {
    const doc = new DOMParser().parseFromString('<div id="fp-root">' + html + '</div>', 'text/html');
    const root = doc.getElementById('fp-root');
    const found = [];
    const consume = (el) => {
      const tag = el.tagName.toLowerCase();
      if (el.classList.contains('fp-slider')) {
        found.push({
          type: 'slider',
          slides: [...el.querySelectorAll('.fp-slide')].map((slide) => ({
            src: localSrc(slide.querySelector('img')?.getAttribute('src')),
            alt: slide.querySelector('img')?.getAttribute('alt') || '',
            caption: slide.querySelector('figcaption')?.textContent || '',
          })).filter((slide) => slide.src),
        });
        return;
      }
      if (tag === 'figure' && el.classList.contains('fp-video')) {
        const frame = el.querySelector('iframe');
        const file = el.querySelector('video');
        found.push({
          type: 'video',
          url: frame ? frame.getAttribute('src') || '' : '',
          file: localSrc(file?.getAttribute('src')),
          title: el.querySelector('figcaption')?.textContent || frame?.getAttribute('title') || '',
        });
        return;
      }
      if (tag === 'figure' && el.querySelector('img')) {
        const image = el.querySelector('img');
        found.push({
          type: 'image',
          src: localSrc(image.getAttribute('src')),
          alt: image.getAttribute('alt') || '',
          caption: el.querySelector('figcaption')?.textContent || '',
          align: alignOf(el),
        });
        return;
      }
      if (tag === 'h1' || tag === 'h2' || tag === 'h3') {
        found.push({ type: 'heading', level: tag === 'h3' ? 'h3' : 'h2', text: inline(el.innerHTML), align: alignOf(el) });
        return;
      }
      if (tag === 'p') {
        const kids = [...el.children];
        if (kids.length && kids.every((child) => child.tagName === 'A' && child.className.includes('btn'))) {
          found.push({
            type: 'buttons',
            items: kids.slice(0, 3).map((anchor) => ({
              label: anchor.textContent.trim() || 'Pulsante',
              href: anchor.getAttribute('href') || '/',
              style: anchor.classList.contains('btn-ghost') ? 'ghost' : 'primary',
            })),
          });
          return;
        }
        found.push({ type: 'paragraph', text: inline(el.innerHTML), align: alignOf(el) });
        return;
      }
      if (tag === 'ul' || tag === 'ol') {
        found.push({
          type: 'list',
          ordered: tag === 'ol',
          className: classOf(el.className),
          items: [...el.querySelectorAll(':scope > li')].map((item) => inline(item.innerHTML)),
        });
        return;
      }
      if (tag === 'blockquote') {
        found.push({ type: 'quote', text: inline(el.innerHTML), align: alignOf(el) });
        return;
      }
      if (tag === 'hr') { found.push({ type: 'divider' }); return; }
      if ((tag === 'div' || tag === 'section') && el.children.length) {
        const before = found.length;
        [...el.children].forEach(consume);
        if (found.length > before) return;
      }
      const raw = el.outerHTML.trim();
      if (raw) found.push({ type: 'html', html: raw });
    };
    [...root.childNodes].forEach((node) => {
      if (node.nodeType === 3) {
        if (node.textContent.trim()) found.push({ type: 'paragraph', text: esc(node.textContent.trim()) });
        return;
      }
      if (node.nodeType === 1) consume(node);
    });
    return found.length ? found : [blank('paragraph')];
  };

  let blocks = contentField.value.trim() === '' ? [blank('paragraph')] : parseBlocks(contentField.value);

  const renderHtml = () => blocks.map((block) => {
    if (block.type === 'html') return block.html || '';
    if (block.type === 'divider') return '<hr>';
    const alignAttr = (align) => (align === 'center' || align === 'right' || align === 'wide') ? ' class="fp-align-' + align + '"' : '';
    if (block.type === 'image' && localSrc(block.src)) {
      const figureAlign = block.align === 'left' || block.align === 'right' || block.align === 'wide' ? block.align : 'center';
      return '<figure class="fp-figure fp-align-' + figureAlign + '"><img src="' + esc(localSrc(block.src)) + '" alt="' + esc(block.alt || '') + '">' + (block.caption ? '<figcaption>' + esc(block.caption) + '</figcaption>' : '') + '</figure>';
    }
    if (block.type === 'slider') {
      const slides = (block.slides || []).filter((slide) => localSrc(slide.src));
      if (!slides.length) return '';
      return '<div class="fp-slider" data-slider><div class="fp-slider-track">' + slides.map((slide) => '<figure class="fp-slide"><img src="' + esc(localSrc(slide.src)) + '" alt="' + esc(slide.alt || '') + '">' + (slide.caption ? '<figcaption>' + esc(slide.caption) + '</figcaption>' : '') + '</figure>').join('') + '</div><button type="button" class="fp-slider-prev" data-prev aria-label="Slide precedente">‹</button><button type="button" class="fp-slider-next" data-next aria-label="Slide successiva">›</button></div>';
    }
    if (block.type === 'video') {
      const embed = videoEmbed(block.url);
      const file = localSrc(block.file);
      const title = esc(block.title || 'Video');
      const media = embed
        ? '<iframe src="' + esc(embed) + '" title="' + title + '" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture" allowfullscreen></iframe>'
        : (file ? '<video controls src="' + esc(file) + '"></video>' : '');
      if (!media) return '';
      return '<figure class="fp-video">' + media + (block.title ? '<figcaption>' + title + '</figcaption>' : '') + '</figure>';
    }
    if (block.type === 'heading') {
      const level = block.level === 'h3' ? 'h3' : 'h2';
      return '<' + level + alignAttr(block.align) + '>' + inline(block.text) + '</' + level + '>';
    }
    if (block.type === 'list') {
      const tag = block.ordered ? 'ol' : 'ul';
      const cls = classOf(block.className);
      const items = (block.items || []).filter((item) => String(item).replace(/<[^>]+>/g, '').trim() !== '');
      return '<' + tag + (cls ? ' class="' + esc(cls) + '"' : '') + '>' + items.map((item) => '<li>' + inline(item) + '</li>').join('') + '</' + tag + '>';
    }
    if (block.type === 'quote') return '<blockquote' + alignAttr(block.align) + '><p>' + inline(block.text) + '</p></blockquote>';
    if (block.type === 'buttons') {
      return '<p>' + (block.items || []).map((button) => {
        const style = button.style === 'ghost' ? 'btn btn-ghost' : 'btn btn-primary';
        return '<a class="' + style + '" href="' + esc(hrefOf(button.href)) + '">' + esc(button.label) + '</a>';
      }).join(' ') + '</p>';
    }
    return '<p' + alignAttr(block.align) + '>' + inline(block.text) + '</p>';
  }).join('\n');

  const currentHtml = () => {
    if (mode === 'code' && codeField) return codeField.value;
    return renderHtml();
  };
  const publish = () => {
    contentField.value = currentHtml();
    paintPreview();
  };
  const paintPreview = () => {
    if (!preview) return;
    if (mode === 'code') {
      const html = String(codeField ? codeField.value : contentField.value || '')
        .replace(/<script[\s\S]*?>[\s\S]*?<\/script>/gi, '');
      preview.innerHTML = html.trim() !== ''
        ? html
        : '<p class="muted">Incolla HTML per vedere l’anteprima.</p>';
      return;
    }
    const templateValue = templateField ? templateField.value : '';
    const selectedTpl = templates.find((tpl) => String(tpl.id) === String(templateValue)) || templates[0] || { html: '<article class="page-simple"><div class="wrap"><h1>{{title}}</h1><p class="lede">{{excerpt}}</p>{{content}}</div></article>', css: '' };
    const samples = {
      '{{title}}': esc(titleField ? titleField.value : 'Newsletter'),
      '{{excerpt}}': esc(excerptField ? excerptField.value : ''),
      '{{site_name}}': esc(pageEditor.dataset.siteName || 'FamilyPlan'),
      '{{site_tagline}}': esc(pageEditor.dataset.siteTagline || ''),
    };
    let body = selectedTpl.html || '';
    Object.entries(samples).forEach(([token, value]) => {
      body = body.split(token).join(value);
    });
    body = body.split('{{content}}').join(renderHtml());
    body = body.replace(/<script[\s\S]*?>[\s\S]*?<\/script>/gi, '');
    const css = String(selectedTpl.css || '').replace(/<\/style/gi, '');
    preview.innerHTML = (css ? '<style>' + css + '</style>' : '') + body;
    bindSliders(preview);
  };
  const setMode = (next) => {
    if (!modeSwitch || (next !== 'blocks' && next !== 'code') || next === mode) return;
    if (next === 'code') {
      if (codeField) codeField.value = contentField.value || renderHtml();
      mode = 'code';
      publish();
    } else {
      mode = 'blocks';
      blocks = parseBlocks((codeField && codeField.value.trim() !== '' ? codeField.value : contentField.value) || '');
      selected = 0;
      openInsert = null;
      draw();
    }
    if (blockList) blockList.hidden = mode === 'code';
    if (codeWrap) codeWrap.hidden = mode !== 'code';
    if (hintBlocks) hintBlocks.hidden = mode === 'code';
    if (hintCode) hintCode.hidden = mode !== 'code';
    modeSwitch.querySelectorAll('[data-editor-mode]').forEach((button) => {
      const on = button.dataset.editorMode === mode;
      button.classList.toggle('is-on', on);
      button.setAttribute('aria-selected', on ? 'true' : 'false');
    });
  };

  const ico = (name, attrs, label) => '<button class="wp-ico" type="button" ' + attrs + ' aria-label="' + label + '" title="' + label + '">' + icons[name] + '</button>';
  const bindRich = (node, apply) => {
    node.addEventListener('input', () => { apply(inline(node.innerHTML)); publish(); });
  };
  const format = (command) => {
    const zone = blockList.querySelector('.wp-block.is-on');
    const active = document.activeElement;
    const node = zone && zone.contains(active) && active.getAttribute('contenteditable') === 'true'
      ? active
      : zone?.querySelector('[contenteditable="true"]');
    if (!node) return;
    node.focus();
    if (command === 'link') {
      const url = window.prompt('Indirizzo del link', 'https://');
      if (!url) return;
      document.execCommand('createLink', false, hrefOf(url));
    } else {
      document.execCommand(command);
    }
    node.dispatchEvent(new Event('input', { bubbles: true }));
  };
  const fmtBtn = (attrs, label, inner, on) => '<button class="wp-fmt' + (on ? ' is-on' : '') + '" type="button" ' + attrs + ' aria-label="' + label + '" title="' + label + '">' + inner + '</button>';
  const bar = (block) => {
    let extra = '';
    if (block.type === 'heading') {
      extra = fmtBtn('data-level="h2"', 'Titolo grande', 'H2', block.level !== 'h3') + fmtBtn('data-level="h3"', 'Titolo piccolo', 'H3', block.level === 'h3');
    }
    if (block.type === 'list') {
      extra = fmtBtn('data-ordered="0"', 'Elenco puntato', icons.list, !block.ordered) + fmtBtn('data-ordered="1"', 'Elenco numerato', icons.numbers, block.ordered);
    }
    const rich = block.type === 'heading' || block.type === 'paragraph' || block.type === 'quote' || block.type === 'list';
    const alignable = block.type === 'heading' || block.type === 'paragraph' || block.type === 'quote';
    const align = block.align || 'left';
    const alignBtns = alignable
      ? fmtBtn('data-align="left"', 'Allinea a sinistra', icons.alignLeft, align === 'left')
        + fmtBtn('data-align="center"', 'Centra', icons.alignCenter, align === 'center')
        + fmtBtn('data-align="right"', 'Allinea a destra', icons.alignRight, align === 'right')
      : '';
    const styleBtns = rich
      ? fmtBtn('data-cmd="bold"', 'Grassetto', icons.bold, false)
        + fmtBtn('data-cmd="italic"', 'Corsivo', icons.italic, false)
        + fmtBtn('data-cmd="underline"', 'Sottolineato', icons.underline, false)
        + fmtBtn('data-cmd="strikeThrough"', 'Barrato', icons.strike, false)
      : '';
    const linkBtns = rich
      ? fmtBtn('data-cmd="link"', 'Link', icons.link, false) + fmtBtn('data-cmd="unlink"', 'Togli link', icons.unlink, false)
      : '';
    const group = (html) => (html ? '<span class="wp-group">' + html + '</span>' : '');
    return '<div class="wp-bar"><span class="wp-kind">' + names[block.type] + '</span>' + group(extra) + group(styleBtns) + group(linkBtns) + group(alignBtns) + '</div>';
  };
  const inserter = (at) => {
    const wrap = document.createElement('div');
    wrap.className = 'wp-insert' + (openInsert === at ? ' is-open' : '');
    wrap.innerHTML = '<button class="wp-plus" type="button" aria-label="Aggiungi blocco">' + icons.plus + '</button><div class="wp-pick"' + (openInsert === at ? '' : ' hidden') + '>' + kinds.map(([type, label]) => '<button type="button" data-type="' + type + '">' + label + '</button>').join('') + '</div>';
    wrap.querySelector('.wp-plus').addEventListener('click', () => {
      openInsert = openInsert === at ? null : at;
      draw();
    });
    wrap.querySelectorAll('[data-type]').forEach((button) => {
      button.addEventListener('click', () => {
        blocks.splice(at, 0, blank(button.dataset.type));
        selected = at;
        openInsert = null;
        draw();
        const focus = blockList.querySelector('.wp-block.is-on [contenteditable="true"], .wp-block.is-on textarea, .wp-block.is-on input');
        if (focus) focus.focus();
      });
    });
    return wrap;
  };

  const mountMedia = (surface, block) => {
    const box = document.createElement('div');
    box.className = 'wp-media';
    const showError = (message) => {
      const line = document.createElement('p');
      line.className = 'field-error';
      line.textContent = message;
      box.appendChild(line);
    };
    if (block.type === 'image') {
      if (localSrc(block.src)) {
        const img = document.createElement('img');
        img.src = localSrc(block.src);
        img.alt = '';
        box.appendChild(img);
      }
      const file = document.createElement('input');
      file.type = 'file';
      file.accept = 'image/png,image/jpeg,image/webp';
      file.addEventListener('change', async () => {
        const chosen = file.files && file.files[0];
        if (!chosen) return;
        try { block.src = await uploadFile(chosen, 'image'); draw(); }
        catch (error) { showError(error.message); }
      });
      const alt = document.createElement('input');
      alt.placeholder = 'Testo alternativo';
      alt.value = block.alt || '';
      alt.addEventListener('input', () => { block.alt = alt.value; publish(); });
      const caption = document.createElement('input');
      caption.placeholder = 'Didascalia';
      caption.value = block.caption || '';
      caption.addEventListener('input', () => { block.caption = caption.value; publish(); });
      const aligns = document.createElement('div');
      aligns.className = 'wp-btn-row';
      [['left', 'Sinistra'], ['center', 'Centro'], ['right', 'Destra'], ['wide', 'Larga']].forEach(([value, label]) => {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'btn btn-ghost btn-sm' + ((block.align || 'center') === value ? ' is-on' : '');
        button.textContent = label;
        button.addEventListener('click', () => { block.align = value; draw(); });
        aligns.appendChild(button);
      });
      box.append(file, alt, caption, aligns);
    } else if (block.type === 'slider') {
      (block.slides || []).forEach((slide, slideIndex) => {
        const row = document.createElement('div');
        row.className = 'wp-slide-row';
        if (localSrc(slide.src)) {
          const img = document.createElement('img');
          img.src = slide.src;
          row.appendChild(img);
        }
        const cap = document.createElement('input');
        cap.placeholder = 'Didascalia della slide';
        cap.value = slide.caption || '';
        cap.addEventListener('input', () => { slide.caption = cap.value; publish(); });
        const remove = document.createElement('button');
        remove.type = 'button';
        remove.className = 'btn btn-ghost btn-sm';
        remove.textContent = 'Togli';
        remove.addEventListener('click', () => { block.slides.splice(slideIndex, 1); draw(); });
        row.append(cap, remove);
        box.appendChild(row);
      });
      const file = document.createElement('input');
      file.type = 'file';
      file.accept = 'image/png,image/jpeg,image/webp';
      file.multiple = true;
      file.addEventListener('change', async () => {
        try {
          for (const chosen of [...(file.files || [])]) {
            block.slides.push({ src: await uploadFile(chosen, 'image'), alt: '', caption: '' });
          }
          draw();
        } catch (error) { showError(error.message); }
      });
      box.appendChild(file);
    } else {
      if (localSrc(block.file)) {
        const video = document.createElement('video');
        video.controls = true;
        video.src = block.file;
        box.appendChild(video);
      } else if (videoEmbed(block.url)) {
        const frame = document.createElement('iframe');
        frame.src = videoEmbed(block.url);
        frame.title = block.title || 'Video';
        frame.setAttribute('allowfullscreen', '');
        box.appendChild(frame);
      }
      const url = document.createElement('input');
      url.placeholder = 'Link YouTube o Vimeo';
      url.value = block.url || '';
      url.addEventListener('input', () => { block.url = url.value; block.file = ''; publish(); });
      url.addEventListener('change', () => { block.url = url.value; block.file = ''; draw(); });
      const title = document.createElement('input');
      title.placeholder = 'Titolo del video';
      title.value = block.title || '';
      title.addEventListener('input', () => { block.title = title.value; publish(); });
      const file = document.createElement('input');
      file.type = 'file';
      file.accept = 'video/mp4,video/webm';
      file.addEventListener('change', async () => {
        const chosen = file.files && file.files[0];
        if (!chosen) return;
        try { block.file = await uploadFile(chosen, 'video'); block.url = ''; draw(); }
        catch (error) { showError(error.message); }
      });
      const hint = document.createElement('p');
      hint.className = 'muted';
      hint.textContent = 'Link YouTube o Vimeo, oppure un file MP4 o WebM fino a 12 MB.';
      box.append(url, title, file, hint);
    }
    surface.appendChild(box);
  };

  const draw = () => {
    blockList.innerHTML = '';
    blockList.appendChild(inserter(0));
    blocks.forEach((block, index) => {
      const card = document.createElement('article');
      card.className = 'wp-block' + (selected === index ? ' is-on' : '');
      card.innerHTML = '<div class="wp-rail">' + ico('drag', 'draggable="true" data-drag', 'Trascina') + ico('up', 'data-move="-1"', 'Sposta su') + ico('down', 'data-move="1"', 'Sposta giù') + ico('copy', 'data-copy', 'Duplica') + ico('trash', 'data-remove', 'Elimina') + '</div>' + bar(block) + (block.className ? '<p class="wp-kind">Stile ' + esc(block.className) + '</p>' : '');
      const surface = document.createElement('div');
      surface.className = 'wp-surface';
      if (block.type === 'heading') {
        surface.innerHTML = '<' + (block.level === 'h3' ? 'h3' : 'h2') + ' contenteditable="true" class="wp-ph" data-placeholder="Titolo"></' + (block.level === 'h3' ? 'h3' : 'h2') + '>';
        const node = surface.firstElementChild;
        node.innerHTML = block.text || '';
        if (block.align === 'center' || block.align === 'right') node.classList.add('fp-align-' + block.align);
        bindRich(node, (value) => { block.text = value; });
      } else if (block.type === 'paragraph' || block.type === 'quote') {
        const tag = block.type === 'quote' ? 'blockquote' : 'p';
        surface.innerHTML = '<' + tag + ' contenteditable="true" class="wp-ph" data-placeholder="' + (block.type === 'quote' ? 'Citazione' : 'Scrivi il paragrafo') + '"></' + tag + '>';
        const node = surface.firstElementChild;
        node.innerHTML = block.text || '';
        if (block.align === 'center' || block.align === 'right') node.classList.add('fp-align-' + block.align);
        bindRich(node, (value) => { block.text = value; });
      } else if (block.type === 'list') {
        const list = document.createElement(block.ordered ? 'ol' : 'ul');
        if (block.className) list.className = classOf(block.className);
        (block.items || ['']).forEach((item, itemIndex) => {
          const row = document.createElement('li');
          row.className = 'wp-li';
          const text = document.createElement('span');
          text.contentEditable = 'true';
          text.className = 'wp-ph';
          text.dataset.placeholder = 'Voce';
          text.innerHTML = item || '';
          bindRich(text, (value) => { block.items[itemIndex] = value; });
          const remove = document.createElement('button');
          remove.type = 'button';
          remove.className = 'wp-ico';
          remove.innerHTML = icons.trash;
          remove.setAttribute('aria-label', 'Togli voce');
          remove.addEventListener('click', () => {
            block.items.splice(itemIndex, 1);
            if (block.items.length === 0) block.items.push('');
            draw();
          });
          row.append(text, remove);
          list.appendChild(row);
        });
        const add = document.createElement('button');
        add.type = 'button';
        add.className = 'btn btn-ghost btn-sm';
        add.textContent = 'Aggiungi voce';
        add.addEventListener('click', () => { block.items.push(''); draw(); });
        surface.append(list, add);
      } else if (block.type === 'buttons') {
        const rows = document.createElement('div');
        rows.className = 'wp-btn-row';
        (block.items || []).forEach((button, buttonIndex) => {
          const chip = document.createElement('span');
          chip.className = button.style === 'ghost' ? 'btn btn-ghost btn-sm' : 'btn btn-primary btn-sm';
          chip.textContent = button.label || 'Pulsante';
          rows.appendChild(chip);
        });
        surface.appendChild(rows);
        (block.items || []).forEach((button, buttonIndex) => {
          const line = document.createElement('div');
          line.className = 'grid-2';
          line.innerHTML = '<label class="field"><span>Etichetta</span><input data-label value="' + esc(button.label) + '"></label><label class="field"><span>Link</span><input data-href value="' + esc(button.href) + '"></label>';
          line.querySelector('[data-label]').addEventListener('input', (event) => {
            button.label = event.target.value;
            chip.textContent = event.target.value || 'Pulsante';
            publish();
          });
          line.querySelector('[data-href]').addEventListener('input', (event) => { button.href = event.target.value; publish(); });
          const style = document.createElement('button');
          style.type = 'button';
          style.className = 'btn btn-ghost btn-sm';
          style.textContent = button.style === 'ghost' ? 'Stile pieno' : 'Stile bordo';
          style.addEventListener('click', () => { button.style = button.style === 'ghost' ? 'primary' : 'ghost'; draw(); });
          surface.append(line, style);
        });
        if ((block.items || []).length < 3) {
          const add = document.createElement('button');
          add.type = 'button';
          add.className = 'btn btn-ghost btn-sm';
          add.textContent = 'Aggiungi pulsante';
          add.addEventListener('click', () => { block.items.push({ label: 'Altro', href: '/', style: 'ghost' }); draw(); });
          surface.appendChild(add);
        }
      } else if (block.type === 'image' || block.type === 'slider' || block.type === 'video') {
        mountMedia(surface, block);
      } else if (block.type === 'divider') {
        surface.innerHTML = '<hr>';
      } else {
        const area = document.createElement('textarea');
        area.className = 'tpl-code';
        area.value = block.html || '';
        area.addEventListener('input', () => { block.html = area.value; publish(); });
        surface.appendChild(area);
      }
      card.appendChild(surface);
      card.addEventListener('click', (event) => {
        if (selected === index) return;
        selected = index;
        blockList.querySelectorAll('.wp-block').forEach((el) => el.classList.remove('is-on'));
        card.classList.add('is-on');
        if (event.target.closest('input, textarea, [contenteditable="true"]')) return;
        openInsert = null;
        draw();
      });
      card.querySelector('[data-drag]').addEventListener('dragstart', (event) => {
        dragFrom = index;
        event.dataTransfer.effectAllowed = 'move';
      });
      card.addEventListener('dragover', (event) => event.preventDefault());
      card.addEventListener('drop', (event) => {
        event.preventDefault();
        if (dragFrom === null || dragFrom === index) return;
        const [moved] = blocks.splice(dragFrom, 1);
        blocks.splice(index, 0, moved);
        selected = index;
        dragFrom = null;
        draw();
      });
      card.querySelectorAll('[data-move]').forEach((button) => {
        button.addEventListener('click', (event) => {
          event.stopPropagation();
          const next = index + Number(button.dataset.move);
          if (next < 0 || next >= blocks.length) return;
          const swapped = blocks[index];
          blocks[index] = blocks[next];
          blocks[next] = swapped;
          selected = next;
          draw();
        });
      });
      card.querySelector('[data-copy]').addEventListener('click', (event) => {
        event.stopPropagation();
        blocks.splice(index + 1, 0, JSON.parse(JSON.stringify(block)));
        selected = index + 1;
        draw();
      });
      card.querySelector('[data-remove]').addEventListener('click', (event) => {
        event.stopPropagation();
        blocks.splice(index, 1);
        if (blocks.length === 0) blocks.push(blank('paragraph'));
        selected = Math.min(selected, blocks.length - 1);
        draw();
      });
      card.querySelectorAll('[data-cmd]').forEach((button) => {
        button.addEventListener('mousedown', (event) => event.preventDefault());
        button.addEventListener('click', (event) => { event.stopPropagation(); format(button.dataset.cmd); });
      });
      card.querySelectorAll('[data-align]').forEach((button) => {
        button.addEventListener('click', (event) => {
          event.stopPropagation();
          block.align = button.dataset.align;
          card.querySelectorAll('[data-align]').forEach((el) => el.classList.toggle('is-on', el.dataset.align === block.align));
          const node = surface.querySelector('[contenteditable="true"]');
          if (node) {
            node.classList.remove('fp-align-center', 'fp-align-right');
            if (block.align === 'center' || block.align === 'right') node.classList.add('fp-align-' + block.align);
          }
          publish();
        });
      });
      card.querySelectorAll('[data-level]').forEach((button) => {
        button.addEventListener('click', (event) => {
          event.stopPropagation();
          block.level = button.dataset.level;
          draw();
        });
      });
      card.querySelectorAll('[data-ordered]').forEach((button) => {
        button.addEventListener('click', (event) => {
          event.stopPropagation();
          block.ordered = button.dataset.ordered === '1';
          draw();
        });
      });
      blockList.appendChild(card);
      blockList.appendChild(inserter(index + 1));
    });
    publish();
  };

  if (titleField) {
    titleField.addEventListener('input', () => {
      if (slugField && !slugTouched) {
        slugField.value = titleField.value.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '');
      }
      paintPreview();
    });
  }
  if (slugField) slugField.addEventListener('input', () => { slugTouched = true; });
  if (excerptField) excerptField.addEventListener('input', paintPreview);
  if (templateField) templateField.addEventListener('change', paintPreview);
  if (codeField) {
    codeField.addEventListener('input', () => {
      if (mode !== 'code') return;
      contentField.value = codeField.value;
      paintPreview();
    });
  }
  if (modeSwitch) {
    modeSwitch.querySelectorAll('[data-editor-mode]').forEach((button) => {
      button.addEventListener('click', () => setMode(button.dataset.editorMode || 'blocks'));
    });
  }
  pageEditor.addEventListener('submit', () => {
    contentField.value = currentHtml();
  });
  if (preview) preview.addEventListener('click', (event) => {
    if (event.target.closest('a')) event.preventDefault();
  });
  document.addEventListener('click', (event) => {
    if (!openInsert && !event.target.closest('.wp-pick')) return;
    if (!event.target.closest('.wp-insert')) {
      openInsert = null;
      if (mode === 'blocks') draw();
    }
  });
  draw();
  if (modeSwitch && contentField.value.trim() !== '' && /<(?:html|body|table|style)\b/i.test(contentField.value)) {
    setMode('code');
  }
}

function bindSliders(root) {
  (root || document).querySelectorAll('[data-slider]').forEach((slider) => {
    if (slider.dataset.ready === '1') return;
    const track = slider.querySelector('.fp-slider-track');
    const slides = track ? [...track.children] : [];
    if (!track || slides.length < 2) return;
    slider.dataset.ready = '1';
    let index = 0;
    const go = (next) => {
      index = (next + slides.length) % slides.length;
      track.style.transform = 'translateX(' + (-index * 100) + '%)';
    };
    slider.querySelector('[data-prev]')?.addEventListener('click', () => go(index - 1));
    slider.querySelector('[data-next]')?.addEventListener('click', () => go(index + 1));
  });
}
bindSliders(document);

document.querySelectorAll('[data-cat-picker]').forEach((picker) => {
  const select = picker.querySelector('[data-cat-add]');
  const pills = picker.querySelector('[data-cat-pills]');
  if (!select || !pills) return;
  const field = select.getAttribute('name') || 'categorie[]';
  const hideOption = (name, hidden) => {
    [...select.options].forEach((option) => {
      if (option.value === name) {
        option.hidden = hidden;
        option.disabled = hidden;
      }
    });
  };
  select.addEventListener('change', () => {
    const name = select.value;
    if (!name) return;
    const already = [...pills.querySelectorAll('input[type="hidden"]')].some((input) => input.name === field && input.value === name);
    select.value = '';
    if (already) return;
    const pill = document.createElement('span');
    pill.className = 'pill is-on cat-pill';
    pill.append(document.createTextNode(name));
    const button = document.createElement('button');
    button.type = 'button';
    button.dataset.catRemove = '';
    button.setAttribute('aria-label', 'Rimuovi ' + name);
    button.textContent = '×';
    const input = document.createElement('input');
    input.type = 'hidden';
    input.name = field;
    input.value = name;
    pill.append(button, input);
    pills.append(pill);
    hideOption(name, true);
  });
  pills.addEventListener('click', (event) => {
    const button = event.target.closest('[data-cat-remove]');
    if (!button || !pills.contains(button)) return;
    const pill = button.closest('.cat-pill');
    const name = pill?.querySelector('input')?.value || '';
    pill?.remove();
    if (name) hideOption(name, false);
  });
});

document.querySelectorAll('[data-theme-toggle]').forEach((button) => {
  button.addEventListener('click', () => {
    const root = document.documentElement;
    const current = root.dataset.theme
      || (window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
    const next = current === 'dark' ? 'light' : 'dark';
    root.dataset.theme = next;
    const secure = location.protocol === 'https:' ? ';Secure' : '';
    document.cookie = 'fp_theme=' + next + ';path=/;max-age=31536000;SameSite=Lax' + secure;
    button.setAttribute('aria-label', next === 'dark' ? 'Passa al tema chiaro' : 'Passa al tema scuro');
  });
});

document.querySelectorAll('[data-transfer-form]').forEach((form) => {
  const typeField = form.querySelector('[name="type"]');
  const userField = form.querySelector('[data-transfer-user]');
  const accountField = form.querySelector('[data-transfer-account]');
  const cashField = form.querySelector('[data-withdrawal-destination]');
  const sourceAccount = form.querySelector('[data-account-field] [name="account_id"]');
  const accountLabel = form.querySelector('[data-account-label]');
  const selected = form.dataset.transferAccountSelected || '';
  const fillAccounts = () => {
    const userId = userField ? userField.value : '';
    const current = accountField.value || selected;
    let keep = '';
    [...accountField.options].forEach((option) => {
      if (option.value === '') {
        option.hidden = false;
        option.disabled = false;
        return;
      }
      const visible = option.dataset.user === String(userId);
      option.hidden = !visible;
      option.disabled = !visible;
      if (visible && option.value === String(current)) keep = option.value;
    });
    accountField.value = keep;
  };
  const paint = () => {
    const type = typeField.value;
    const transfer = type === 'transfer';
    const withdrawal = type === 'withdrawal';
    const cash = withdrawal && cashField && cashField.value === '1';
    form.querySelectorAll('[data-transfer-only]').forEach((node) => { node.hidden = !transfer; });
    form.querySelectorAll('[data-not-transfer]').forEach((node) => { node.hidden = transfer || withdrawal; });
    form.querySelectorAll('[data-payment-method]').forEach((node) => {
      node.hidden = transfer || withdrawal || type === 'savings';
    });
    form.querySelectorAll('[data-withdrawal-only]').forEach((node) => { node.hidden = !withdrawal; });
    form.querySelectorAll('[data-account-field]').forEach((node) => { node.hidden = cash; });
    if (sourceAccount) {
      sourceAccount.required = !cash;
      sourceAccount.disabled = cash;
    }
    if (accountLabel) {
      accountLabel.textContent = withdrawal ? 'Conto di destinazione' : (type === 'savings' ? 'Conto da cui esce' : 'Conto');
    }
  };
  typeField.addEventListener('change', paint);
  if (cashField) cashField.addEventListener('change', paint);
  if (userField) userField.addEventListener('change', fillAccounts);
  fillAccounts();
  paint();
});

(() => {
  const box = document.querySelector('[data-install-app]');
  const button = document.querySelector('[data-install-btn]');
  if (!box || !button) return;
  const help = box.querySelector('[data-install-help]');
  const installed = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
  if (installed) {
    box.hidden = true;
    return;
  }
  const ios = /iphone|ipad|ipod/i.test(navigator.userAgent)
    || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
  let promptEvent = null;
  const showHelp = (text) => {
    if (!help) return;
    help.hidden = false;
    help.textContent = text;
  };
  window.addEventListener('beforeinstallprompt', (event) => {
    event.preventDefault();
    promptEvent = event;
  });
  window.addEventListener('appinstalled', () => {
    box.hidden = true;
  });
  if ('serviceWorker' in navigator) {
    navigator.serviceWorker.register('/sw.js').catch(() => {});
  }
  button.addEventListener('click', async () => {
    if (promptEvent) {
      promptEvent.prompt();
      const choice = await promptEvent.userChoice;
      promptEvent = null;
      if (choice.outcome === 'accepted') box.hidden = true;
      return;
    }
    if (ios) {
      showHelp('Su iPhone e iPad tocca Condividi, poi Aggiungi a Home. L’icona resta tra le app.');
      return;
    }
    showHelp('Se non si apre la finestra di installazione, usa l’icona nella barra degli indirizzi oppure il menu del browser e scegli Installa app.');
  });
})();

document.querySelectorAll('form.filters input[name="periodo"]').forEach((input) => {
  input.addEventListener('change', () => {
    if (input instanceof HTMLInputElement && input.checked && input.form) {
      input.form.requestSubmit();
    }
  });
});

document.querySelectorAll('form.filters select[data-auto-submit], #cal-chi').forEach((select) => {
  select.addEventListener('change', () => {
    if (select instanceof HTMLSelectElement && select.form) {
      select.form.requestSubmit();
    }
  });
});

(function initListFilterEnter() {
  const isFilterForm = (form) => form instanceof HTMLFormElement
    && (form.getAttribute('method') || 'get').toLowerCase() === 'get'
    && form.matches('form.filters, form.contact-toolbar, form.inline[action="/app/budget"], form.admin-users-filters, form.visit-filters');

  const submitForm = (form) => {
    if (typeof form.requestSubmit === 'function') form.requestSubmit();
    else form.submit();
  };

  const isEnterSubmitInput = (el) => {
    if (!(el instanceof HTMLInputElement) || el.list) return false;
    const type = (el.getAttribute('type') || 'text').toLowerCase();
    return ['text', 'search', 'date', 'month', 'week', 'time', 'datetime-local', 'number'].includes(type);
  };

  document.addEventListener('keydown', (event) => {
    if (event.key !== 'Enter' || event.isComposing || event.repeat) return;
    if (event.altKey || event.ctrlKey || event.metaKey) return;
    const target = event.target;
    const form = (target instanceof HTMLInputElement || target instanceof HTMLSelectElement) ? target.form : null;
    if (!isFilterForm(form) || !form.contains(target)) return;

    if (target instanceof HTMLSelectElement) {
      // Chromium non emette keyup su Invio dentro un select: si invia dopo il default.
      window.setTimeout(() => {
        if (target.hasAttribute('data-cat-add') && target.value !== '') {
          target.dispatchEvent(new Event('change', { bubbles: true }));
        }
        submitForm(form);
      }, 0);
      return;
    }

    if (!isEnterSubmitInput(target)) return;
    event.preventDefault();
    submitForm(form);
  });
})();

document.querySelectorAll('[data-chart-visibility]').forEach((control) => {
  if (!(control instanceof HTMLElement)) return;
  const key = control.getAttribute('data-chart-key') || 'charts';
  const panel = control.closest('[data-chart-panel]');
  const body = panel instanceof HTMLElement ? panel.querySelector('[data-chart-body]') : null;
  const storageKey = 'bizplan-chart-' + key;
  const isButton = control instanceof HTMLButtonElement;
  const isSelect = control instanceof HTMLSelectElement;
  if (!isButton && !isSelect) return;

  const readSaved = () => {
    try {
      const saved = localStorage.getItem(storageKey);
      if (saved === 'hide' || saved === 'show') return saved;
    } catch (_) {}
    return 'show';
  };

  const apply = (mode) => {
    const hide = mode === 'hide';
    if (body instanceof HTMLElement) {
      body.hidden = hide;
    }
    if (panel instanceof HTMLElement) {
      panel.classList.toggle('is-collapsed', hide);
    }
    if (isButton) {
      control.setAttribute('aria-expanded', hide ? 'false' : 'true');
      control.classList.toggle('is-collapsed', hide);
      control.title = hide ? 'Mostra andamento' : 'Nascondi andamento';
      control.setAttribute('aria-label', hide ? 'Mostra andamento' : 'Nascondi andamento');
    } else if (isSelect) {
      control.value = hide ? 'hide' : 'show';
    }
    try {
      localStorage.setItem(storageKey, hide ? 'hide' : 'show');
    } catch (_) {}
  };

  apply(readSaved());

  if (isButton) {
    control.addEventListener('click', () => {
      const next = control.getAttribute('aria-expanded') === 'false' ? 'show' : 'hide';
      apply(next);
    });
  } else if (isSelect) {
    control.addEventListener('change', () => apply(control.value === 'hide' ? 'hide' : 'show'));
  }
});

document.querySelectorAll('[data-deadline-totale]').forEach((input) => {
  input.addEventListener('change', () => {
    if (!(input instanceof HTMLInputElement) || !input.form) return;
    if (!input.checked) {
      const mese = input.form.querySelector('select[name="mese"]');
      if (mese) mese.removeAttribute('name');
    }
    input.form.requestSubmit();
  });
});

document.querySelectorAll('[data-deadline-payer]').forEach((select) => {
  const sync = () => {
    if (!(select instanceof HTMLSelectElement)) return;
    const box = document.querySelector('[data-deadline-payer-other]');
    if (!(box instanceof HTMLElement)) return;
    const on = select.value === 'other';
    box.classList.toggle('is-hidden', !on);
    const field = box.querySelector('input[name="payer_other"]');
    if (field instanceof HTMLInputElement) {
      field.required = on;
      if (!on) field.value = '';
    }
  };
  select.addEventListener('change', sync);
  sync();
});

document.querySelectorAll('[data-deadline-recipient-type]').forEach((select) => {
  const sync = () => {
    if (!(select instanceof HTMLSelectElement)) return;
    const box = document.querySelector('[data-deadline-recipient-type-other]');
    if (!(box instanceof HTMLElement)) return;
    const on = select.value === 'altro';
    box.classList.toggle('is-hidden', !on);
    const field = box.querySelector('input[name="recipient_type_other"]');
    if (field instanceof HTMLInputElement) {
      field.required = on;
      if (!on) field.value = '';
    }
  };
  select.addEventListener('change', sync);
  sync();
});

document.querySelectorAll('[data-auto-submit-toggle]').forEach((input) => {
  input.addEventListener('change', () => {
    if (!(input instanceof HTMLInputElement) || !input.form) return;
    input.form.requestSubmit();
  });
});

document.querySelectorAll('[data-deadline-payment]').forEach((select) => {
  const sync = () => {
    if (!(select instanceof HTMLSelectElement)) return;
    const box = document.querySelector('[data-deadline-installments]');
    if (!(box instanceof HTMLElement)) return;
    const on = select.value === 'installments';
    box.classList.toggle('is-hidden', !on);
    box.querySelectorAll('input[name="installment_number"], input[name="installment_total"]').forEach((field) => {
      if (field instanceof HTMLInputElement) {
        field.required = on;
      }
    });
  };
  select.addEventListener('change', sync);
  sync();
});

const parseAmountIt = (raw) => {
  let value = String(raw ?? '').trim().replace(/\u00a0/g, '').replace(/\s/g, '').replace('€', '');
  if (value === '') return null;
  if (/^-?\d+$/.test(value)) return Math.abs(Number(value));
  if (value.includes(',')) {
    const normalized = value.replace(/\./g, '').replace(',', '.');
    if (Number.isNaN(Number(normalized))) return null;
    return Math.abs(Number(normalized));
  }
  if (/^-?\d{1,3}(\.\d{3})+$/.test(value)) {
    return Math.abs(Number(value.replace(/\./g, '')));
  }
  if (!Number.isNaN(Number(value))) return Math.abs(Number(value));
  return null;
};

const formatAmountIt = (value, withEuro = false) => {
  const n = Number(value);
  if (!Number.isFinite(n)) return '';
  const fixed = Math.abs(n).toFixed(2);
  const [intPart, dec] = fixed.split('.');
  const grouped = intPart.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
  const out = grouped + ',' + dec;
  return withEuro ? out + ' €' : out;
};

document.querySelectorAll('[data-amount-it]').forEach((input) => {
  if (!(input instanceof HTMLInputElement)) return;
  const sync = () => {
    const parsed = parseAmountIt(input.value);
    if (parsed === null) return;
    input.value = formatAmountIt(parsed);
  };
  input.addEventListener('blur', sync);
  input.addEventListener('change', sync);
  if (input.value.trim() !== '') sync();
});

const parseSignedAmountIt = (raw) => {
  let value = String(raw ?? '').trim().replace(/\u00a0/g, '').replace(/\s/g, '').replace('€', '').replace(/\u2212/g, '-');
  let sign = 1;
  if (value.startsWith('-')) {
    sign = -1;
    value = value.slice(1);
  } else if (value.startsWith('+')) {
    value = value.slice(1);
  }
  if (value === '' || /[-+]/.test(value)) return null;
  const parsed = parseAmountIt(value);
  return parsed === null ? null : sign * parsed;
};

const roundCents = (value) => Math.sign(value) * Math.round(Math.abs(value) * 100 + 1e-9) / 100;

const formatSignedAmountIt = (value, withEuro = false) => {
  const n = roundCents(Number(value));
  if (!Number.isFinite(n)) return '';
  return (n < 0 ? '-' : '') + formatAmountIt(n, withEuro);
};

document.querySelectorAll('[data-ledger-form]').forEach((form) => {
  if (!(form instanceof HTMLFormElement)) return;
  const input = (name) => {
    const el = form.querySelector('[name="' + name + '"]');
    return el instanceof HTMLInputElement ? el : null;
  };
  const amount = (name) => parseSignedAmountIt(input(name)?.value ?? '') ?? 0;
  const percent = (name) => Math.min(100, parseAmountIt(input(name)?.value ?? '') ?? 0);
  // Ordine di dipendenza: ogni importo si ricalcola quando cambia una delle sue fonti.
  const derived = [
    {
      name: 'pension_fund_amount',
      sources: ['taxable_amount', 'pension_fund_percent'],
      calc: (v) => roundCents(v.taxable_amount * percent('pension_fund_percent') / 100),
    },
    {
      name: 'vat_amount',
      sources: ['taxable_amount', 'pension_fund_amount', 'vat_percent'],
      calc: (v) => roundCents((v.taxable_amount + v.pension_fund_amount) * percent('vat_percent') / 100),
    },
    {
      name: 'total_amount',
      sources: ['taxable_amount', 'pension_fund_amount', 'vat_amount'],
      calc: (v) => roundCents(v.taxable_amount + v.pension_fund_amount + v.vat_amount),
    },
    {
      name: 'withholding_amount',
      sources: ['taxable_amount', 'withholding_percent'],
      calc: (v) => roundCents(v.taxable_amount * percent('withholding_percent') / 100),
    },
    {
      name: 'net_amount',
      sources: ['total_amount', 'withholding_amount'],
      calc: (v) => roundCents(v.total_amount - v.withholding_amount),
    },
  ];
  const derivedNames = derived.map((d) => d.name);
  const baseOut = form.querySelector('[data-ledger-vat-base]');
  const isManual = (name) => {
    const flag = form.querySelector('[data-ledger-manual="' + name + '"]');
    return flag instanceof HTMLInputElement && flag.value === '1';
  };
  const setManual = (name, on) => {
    const flag = form.querySelector('[data-ledger-manual="' + name + '"]');
    if (flag instanceof HTMLInputElement) flag.value = on ? '1' : '0';
    const box = form.querySelector('[data-ledger-derived="' + name + '"]');
    box?.classList.toggle('is-manual', on);
    const tag = box?.querySelector('[data-ledger-tag]');
    if (tag) tag.textContent = on ? 'manuale' : 'calcolato';
    const reset = box?.querySelector('[data-ledger-recalc]');
    if (reset instanceof HTMLElement) reset.hidden = !on;
  };
  const recompute = (changedName) => {
    const changed = new Set(changedName ? [changedName] : []);
    const values = { taxable_amount: amount('taxable_amount') };
    derived.forEach((d) => {
      const field = input(d.name);
      if (!field) return;
      if (d.sources.some((source) => changed.has(source))) setManual(d.name, false);
      if (isManual(d.name)) {
        values[d.name] = amount(d.name);
        return;
      }
      const next = d.calc(values);
      const formatted = formatSignedAmountIt(next);
      if (field.value !== formatted) {
        if (roundCents(amount(d.name)) !== next) changed.add(d.name);
        field.value = formatted;
      }
      values[d.name] = next;
    });
    if (baseOut) baseOut.textContent = formatSignedAmountIt(values.taxable_amount + (values.pension_fund_amount ?? 0), true);
  };
  form.querySelectorAll('input[name]').forEach((field) => {
    if (!(field instanceof HTMLInputElement) || field.type === 'hidden') return;
    const name = field.name;
    const tracked = name === 'taxable_amount' || name.endsWith('_percent') || derivedNames.includes(name);
    if (!tracked) return;
    field.addEventListener('input', () => {
      if (derivedNames.includes(name)) setManual(name, true);
      recompute(name);
    });
  });
  form.querySelectorAll('[data-ledger-signed]').forEach((field) => {
    if (!(field instanceof HTMLInputElement)) return;
    field.addEventListener('change', () => {
      const parsed = parseSignedAmountIt(field.value);
      if (parsed !== null) field.value = formatSignedAmountIt(parsed);
    });
  });
  form.querySelectorAll('[data-ledger-recalc]').forEach((button) => {
    button.addEventListener('click', () => {
      const name = button.getAttribute('data-ledger-recalc') || '';
      setManual(name, false);
      recompute(null);
      input(name)?.focus();
    });
  });
  recompute(null);
});

document.querySelectorAll('[data-ledger-select]').forEach((box) => {
  const picks = () => Array.from(box.querySelectorAll('[data-ledger-pick]')).filter((el) => el instanceof HTMLInputElement);
  const selectAll = box.querySelector('[data-ledger-select-all]');
  const sumOut = box.querySelector('[data-ledger-sum-out]');
  const hint = box.querySelector('[data-ledger-sum-hint]');
  const columns = [
    ['taxableAmount', 'Imponibile'],
    ['pensionFundAmount', 'Cassa'],
    ['vatAmount', 'IVA'],
    ['totalAmount', 'Totale'],
    ['withholdingAmount', 'Ritenuta'],
    ['netAmount', 'Netto'],
    ['debitAmount', 'Dare'],
    ['creditAmount', 'Avere'],
  ];
  const refresh = () => {
    const sums = Object.fromEntries(columns.map(([key]) => [key, 0]));
    let count = 0;
    picks().forEach((pick) => {
      pick.closest('tr')?.classList.toggle('is-picked', pick.checked);
      if (!pick.checked) return;
      count += 1;
      columns.forEach(([key]) => {
        const n = Number(pick.dataset[key] || '0');
        if (Number.isFinite(n)) sums[key] += n;
      });
    });
    if (selectAll instanceof HTMLInputElement) {
      const all = picks();
      selectAll.checked = all.length > 0 && count === all.length;
      selectAll.indeterminate = count > 0 && count < all.length;
    }
    if (hint instanceof HTMLElement) hint.hidden = count > 0;
    if (!(sumOut instanceof HTMLElement)) return;
    if (count === 0) {
      sumOut.hidden = true;
      sumOut.textContent = '';
      return;
    }
    const parts = columns.map(([key, label]) => label + ' ' + formatSignedAmountIt(sums[key], true));
    parts.push('Saldo ' + formatSignedAmountIt(sums.debitAmount - sums.creditAmount, true));
    sumOut.hidden = false;
    sumOut.textContent = 'Totale selezionate (' + count + (count === 1 ? ' voce' : ' voci') + '): ' + parts.join(' · ');
  };
  selectAll?.addEventListener('change', () => {
    if (!(selectAll instanceof HTMLInputElement)) return;
    picks().forEach((pick) => { pick.checked = selectAll.checked; });
    refresh();
  });
  picks().forEach((pick) => pick.addEventListener('change', refresh));
  refresh();
});

document.querySelectorAll('[data-board-bulk]').forEach((form) => {
  if (!(form instanceof HTMLFormElement)) return;
  const picks = () => Array.from(document.querySelectorAll('[data-board-pick]')).filter((el) => (
    el instanceof HTMLInputElement && el.getAttribute('form') === form.id
  ));
  const selectAll = form.querySelector('[data-board-select-all]');
  const countOut = form.querySelector('[data-board-bulk-count]');
  const hideBtn = form.querySelector('[data-board-bulk-hide]');
  const showBtn = form.querySelector('[data-board-bulk-show]');
  const deleteBtn = form.querySelector('[data-board-bulk-delete]');
  const refresh = () => {
    const all = picks();
    const selected = all.filter((pick) => pick.checked);
    const count = selected.length;
    all.forEach((pick) => {
      pick.closest('.board-note, .board-list-item')?.classList.toggle('is-picked', pick.checked);
    });
    if (selectAll instanceof HTMLInputElement) {
      selectAll.checked = all.length > 0 && count === all.length;
      selectAll.indeterminate = count > 0 && count < all.length;
    }
    if (countOut instanceof HTMLElement) {
      countOut.textContent = count === 0
        ? 'Nessun post-it selezionato'
        : (count === 1 ? '1 post-it selezionato' : count + ' post-it selezionati');
    }
    const none = 'Seleziona almeno un post-it.';
    if (hideBtn instanceof HTMLElement) {
      hideBtn.setAttribute('data-confirm', count === 0 ? none : (count === 1 ? 'Nascondere 1 post-it selezionato?' : 'Nascondere ' + count + ' post-it selezionati?'));
    }
    if (showBtn instanceof HTMLElement) {
      showBtn.setAttribute('data-confirm', count === 0 ? none : (count === 1 ? 'Mostrare 1 post-it selezionato?' : 'Mostrare ' + count + ' post-it selezionati?'));
    }
    if (deleteBtn instanceof HTMLElement) {
      deleteBtn.setAttribute('data-confirm', count === 0 ? none : (count === 1 ? 'Spostare nel cestino 1 post-it selezionato?' : 'Spostare nel cestino ' + count + ' post-it selezionati?'));
    }
  };
  selectAll?.addEventListener('change', () => {
    if (!(selectAll instanceof HTMLInputElement)) return;
    picks().forEach((pick) => { pick.checked = selectAll.checked; });
    refresh();
  });
  picks().forEach((pick) => pick.addEventListener('change', refresh));
  refresh();
});

document.querySelectorAll('[data-cal-bulk]').forEach((form) => {
  if (!(form instanceof HTMLFormElement)) return;
  const picks = () => Array.from(form.querySelectorAll('[data-cal-pick]')).filter((el) => el instanceof HTMLInputElement);
  const selectAll = form.querySelector('[data-cal-select-all]');
  const countOut = form.querySelector('[data-cal-bulk-count]');
  const deactivateBtn = form.querySelector('[data-cal-bulk-deactivate]');
  const deleteBtn = form.querySelector('[data-cal-bulk-delete]');
  const refresh = () => {
    const all = picks();
    const selected = all.filter((pick) => pick.checked);
    const count = selected.length;
    const deadlines = selected.filter((pick) => pick.getAttribute('data-cal-kind') === 'deadline').length;
    const events = count - deadlines;
    all.forEach((pick) => {
      pick.closest('.cal-list-item')?.classList.toggle('is-picked', pick.checked);
    });
    if (selectAll instanceof HTMLInputElement) {
      selectAll.checked = all.length > 0 && count === all.length;
      selectAll.indeterminate = count > 0 && count < all.length;
    }
    if (countOut instanceof HTMLElement) {
      countOut.textContent = count === 0
        ? 'Nessuna voce selezionata'
        : (count === 1 ? '1 voce selezionata' : count + ' voci selezionate');
    }
    const none = 'Seleziona almeno una voce.';
    if (deactivateBtn instanceof HTMLElement) {
      deactivateBtn.setAttribute('data-confirm', count === 0
        ? none
        : (count === 1 ? 'Disattivare 1 voce selezionata?' : 'Disattivare ' + count + ' voci selezionate?'));
    }
    if (deleteBtn instanceof HTMLElement) {
      deleteBtn.setAttribute('data-confirm', count === 0
        ? none
        : (count === 1 ? 'Spostare nel cestino 1 voce selezionata?' : 'Spostare nel cestino ' + count + ' voci selezionate?'));
    }
  };
  selectAll?.addEventListener('change', () => {
    if (!(selectAll instanceof HTMLInputElement)) return;
    picks().forEach((pick) => { pick.checked = selectAll.checked; });
    refresh();
  });
  picks().forEach((pick) => pick.addEventListener('change', refresh));
  refresh();
});

document.querySelectorAll('[data-tx-bulk]').forEach((form) => {
  if (!(form instanceof HTMLFormElement)) return;
  const picks = () => Array.from(form.querySelectorAll('[data-tx-pick]')).filter((el) => el instanceof HTMLInputElement);
  const selectAll = form.querySelector('[data-tx-select-all]');
  const countOut = form.querySelector('[data-tx-bulk-count]');
  const deleteBtn = form.querySelector('[data-tx-bulk-delete]');
  const refresh = () => {
    const all = picks();
    const selected = all.filter((pick) => pick.checked);
    const count = selected.length;
    all.forEach((pick) => {
      pick.closest('tr')?.classList.toggle('is-picked', pick.checked);
    });
    if (selectAll instanceof HTMLInputElement) {
      selectAll.checked = all.length > 0 && count === all.length;
      selectAll.indeterminate = count > 0 && count < all.length;
    }
    if (countOut instanceof HTMLElement) {
      countOut.textContent = count === 0
        ? 'Nessun movimento selezionato'
        : (count === 1 ? '1 movimento selezionato' : count + ' movimenti selezionati');
    }
    if (deleteBtn instanceof HTMLElement) {
      deleteBtn.setAttribute('data-confirm', count === 0
        ? 'Seleziona almeno un movimento.'
        : (count === 1 ? 'Spostare nel cestino 1 movimento selezionato?' : 'Spostare nel cestino ' + count + ' movimenti selezionati?'));
    }
  };
  selectAll?.addEventListener('change', () => {
    if (!(selectAll instanceof HTMLInputElement)) return;
    picks().forEach((pick) => { pick.checked = selectAll.checked; });
    refresh();
  });
  picks().forEach((pick) => pick.addEventListener('change', refresh));
  refresh();
});

document.querySelectorAll('[data-deadline-bulk]').forEach((form) => {
  if (!(form instanceof HTMLFormElement)) return;
  const picks = () => Array.from(form.querySelectorAll('[data-deadline-pick]')).filter((el) => el instanceof HTMLInputElement);
  const selectAll = form.querySelector('[data-deadline-select-all]');
  const sumOut = form.querySelector('[data-deadline-sum-out]');
  const deleteBtn = form.querySelector('[data-deadline-delete]');
  const archiveFolder = form.querySelector('[data-deadline-archive-folder]');
  const archiveNew = form.querySelector('[data-deadline-archive-new]');
  const syncArchiveFolder = () => {
    if (!(archiveFolder instanceof HTMLSelectElement) || !(archiveNew instanceof HTMLInputElement)) return;
    const isNew = archiveFolder.value === '__new__';
    archiveNew.classList.toggle('is-hidden', !isNew);
    if (!isNew) archiveNew.value = '';
    if (isNew) {
      archiveFolder.name = '';
      archiveNew.required = true;
    } else {
      archiveFolder.name = 'archive_folder_id';
      archiveNew.required = false;
    }
  };
  archiveFolder?.addEventListener('change', syncArchiveFolder);
  syncArchiveFolder();
  const refreshTotal = () => {
    let total = 0;
    let count = 0;
    let withAmount = 0;
    picks().forEach((pick) => {
      if (!(pick instanceof HTMLInputElement) || !pick.checked) return;
      count += 1;
      const raw = pick.getAttribute('data-amount') || '';
      if (raw !== '' && !Number.isNaN(Number(raw))) {
        total += Number(raw);
        withAmount += 1;
      }
    });
    if (deleteBtn instanceof HTMLElement) {
      if (count === 0) {
        deleteBtn.setAttribute('data-confirm', 'Seleziona almeno una scadenza da eliminare.');
      } else if (count === 1) {
        deleteBtn.setAttribute('data-confirm', 'Eliminare definitivamente 1 riga selezionata?');
      } else {
        deleteBtn.setAttribute('data-confirm', 'Eliminare definitivamente ' + count + ' righe selezionate?');
      }
    }
    if (!(sumOut instanceof HTMLElement)) return;
    if (count === 0) {
      sumOut.hidden = true;
      sumOut.textContent = '';
      return;
    }
    sumOut.hidden = false;
    sumOut.textContent = 'Totale selezionate: ' + formatAmountIt(total, true)
      + ' (' + count + (count === 1 ? ' voce' : ' voci')
      + (withAmount !== count ? ', ' + withAmount + ' con importo' : '') + ')';
  };
  selectAll?.addEventListener('change', () => {
    if (!(selectAll instanceof HTMLInputElement)) return;
    picks().forEach((pick) => { pick.checked = selectAll.checked; });
    refreshTotal();
  });
  picks().forEach((pick) => pick.addEventListener('change', refreshTotal));
  form.addEventListener('submit', (event) => {
    const submitter = event.submitter;
    if (!(submitter instanceof HTMLButtonElement) || submitter.name !== 'azione') return;
    if (submitter.value !== 'archivia') return;
    const selected = picks().filter((pick) => pick instanceof HTMLInputElement && pick.checked);
    if (selected.length === 0) {
      event.preventDefault();
      window.alert('Seleziona almeno una scadenza.');
      return;
    }
    if (!(archiveFolder instanceof HTMLSelectElement)) return;
    const isNew = archiveFolder.value === '__new__';
    const newName = archiveNew instanceof HTMLInputElement ? archiveNew.value.trim() : '';
    if (isNew) {
      if (newName === '') {
        event.preventDefault();
        window.alert('Indica il nome della nuova cartella di archivio.');
        return;
      }
      archiveFolder.value = '';
      archiveFolder.name = '';
    } else if (!archiveFolder.value || archiveFolder.value === '0') {
      event.preventDefault();
      window.alert('Scegli una cartella di archivio o creane una nuova.');
    }
  });
  refreshTotal();
});

(function initRemindField() {
  document.querySelectorAll('[data-remind-field]').forEach((root) => {
    if (!(root instanceof HTMLElement)) return;
    const rangeBox = root.querySelector('[data-remind-range]');
    const allDay = root.querySelector('[data-remind-all-day]');
    const fromTimeWrap = root.querySelector('[data-remind-from-time-wrap]');
    const toTimeWrap = root.querySelector('[data-remind-to-time-wrap]');
    const syncRange = () => {
      const checked = root.querySelector('input[name="remind_before_minutes"]:checked');
      const isRange = checked instanceof HTMLInputElement && checked.hasAttribute('data-remind-range-choice');
      if (rangeBox instanceof HTMLElement) {
        rangeBox.classList.toggle('is-hidden', !isRange);
      }
      root.querySelectorAll('[data-remind-from-date], [data-remind-to-date]').forEach((field) => {
        if (field instanceof HTMLInputElement) {
          field.required = isRange;
        }
      });
    };
    const syncAllDay = () => {
      const on = !(allDay instanceof HTMLInputElement) || allDay.checked;
      [fromTimeWrap, toTimeWrap].forEach((wrap) => {
        if (wrap instanceof HTMLElement) wrap.classList.toggle('is-hidden', on);
      });
      root.querySelectorAll('[data-remind-from-time], [data-remind-to-time]').forEach((field) => {
        if (!(field instanceof HTMLInputElement)) return;
        field.required = false;
        if (on) field.value = '';
      });
    };
    root.querySelectorAll('[data-remind-choice]').forEach((input) => {
      input.addEventListener('change', () => {
        syncRange();
        root.querySelectorAll('.remind-pill').forEach((pill) => {
          if (!(pill instanceof HTMLElement)) return;
          const radio = pill.querySelector('input[type="radio"]');
          pill.classList.toggle('is-on', radio instanceof HTMLInputElement && radio.checked);
        });
      });
    });
    allDay?.addEventListener('change', syncAllDay);
    syncRange();
    syncAllDay();
  });
})();

document.querySelectorAll('[data-deadline-status]').forEach((select) => {
  if (!(select instanceof HTMLSelectElement)) return;
  const form = select.form;
  const folderFilter = form?.querySelector('[data-deadline-archive-folder-filter]');
  const sync = () => {
    if (!(folderFilter instanceof HTMLElement)) return;
    folderFilter.classList.toggle('is-hidden', select.value !== 'archiviate');
    if (select.value !== 'archiviate') {
      const folderSelect = folderFilter.querySelector('select');
      if (folderSelect instanceof HTMLSelectElement) folderSelect.value = '';
    }
  };
  select.addEventListener('change', sync);
  sync();
});

document.querySelectorAll('[data-wipe-double-confirm]').forEach((form) => {
  if (!(form instanceof HTMLFormElement)) return;
  form.addEventListener('submit', (event) => {
    const first = form.getAttribute('data-wipe-confirm-1') || 'Eliminare tutti i dati aziendali? L\'account utente resta.';
    const second = form.getAttribute('data-wipe-confirm-2') || 'Confermi di nuovo? L\'operazione non si può annullare.';
    if (!window.confirm(first) || !window.confirm(second)) {
      event.preventDefault();
    }
  });
});

document.querySelectorAll('form.visit-filters').forEach((form) => {
  form.querySelectorAll('input[name="periodo"], select').forEach((input) => {
    input.addEventListener('change', () => {
      if (input instanceof HTMLInputElement && input.type === 'radio' && !input.checked) return;
      form.submit();
    });
  });
});

document.querySelectorAll('form.shop-share input[type="checkbox"]').forEach((input) => {
  input.addEventListener('change', () => {
    if (!(input instanceof HTMLInputElement) || !input.form) return;
    input.form.requestSubmit();
  });
});

(() => {
  const node = document.getElementById('fp-deadline-alerts');
  if (!node) return;
  let alerts = [];
  try {
    alerts = JSON.parse(node.textContent || '[]');
  } catch {
    alerts = [];
  }
  if (!Array.isArray(alerts) || alerts.length === 0) return;

  const SOUND_KEY = 'fp.deadline.sound';
  const DISMISS_KEY = 'fp.deadline.notify.dismiss';
  const INTERVAL_MS = 5 * 60 * 1000;
  const bar = document.querySelector('[data-deadline-notify]');
  let audioCtx = null;
  let timer = null;
  let started = false;

  const soundOn = () => localStorage.getItem(SOUND_KEY) !== '0';
  const setSound = (on) => localStorage.setItem(SOUND_KEY, on ? '1' : '0');
  const dismissed = () => {
    const raw = localStorage.getItem(DISMISS_KEY) || '';
    const stamp = alerts.map((row) => String(row.id)).sort().join(',');
    return raw === stamp;
  };
  const dismissBar = () => {
    const stamp = alerts.map((row) => String(row.id)).sort().join(',');
    localStorage.setItem(DISMISS_KEY, stamp);
    if (bar) bar.hidden = true;
  };

  const ensureAudio = async () => {
    const Ctx = window.AudioContext || window.webkitAudioContext;
    if (!Ctx) return null;
    if (!audioCtx) audioCtx = new Ctx();
    if (audioCtx.state === 'suspended') {
      try { await audioCtx.resume(); } catch { /* ignore */ }
    }
    return audioCtx;
  };

  const playBell = async () => {
    if (!soundOn()) return;
    const ctx = await ensureAudio();
    if (!ctx) return;
    const now = ctx.currentTime;
    [0, 0.14].forEach((delay, index) => {
      const osc = ctx.createOscillator();
      const gain = ctx.createGain();
      osc.type = 'sine';
      osc.frequency.setValueAtTime(index === 0 ? 1046.5 : 784, now + delay);
      gain.gain.setValueAtTime(0.0001, now + delay);
      gain.gain.exponentialRampToValueAtTime(0.22, now + delay + 0.02);
      gain.gain.exponentialRampToValueAtTime(0.0001, now + delay + 1.05);
      osc.connect(gain);
      gain.connect(ctx.destination);
      osc.start(now + delay);
      osc.stop(now + delay + 1.1);
    });
  };

  const dueLabel = (value) => {
    if (!/^\d{4}-\d{2}-\d{2}$/.test(String(value || ''))) return '';
    const [y, m, d] = String(value).split('-');
    return d + '/' + m + '/' + y;
  };

  const pushNotification = () => {
    if (!('Notification' in window) || Notification.permission !== 'granted') return;
    const first = alerts[0];
    const firstKind = first && first.kind === 'event' ? 'event' : 'deadline';
    const title = alerts.length === 1
      ? (firstKind === 'event' ? 'Avvenimento: ' : 'Scadenza: ') + (first.title || 'Promemoria')
      : alerts.length + ' promemoria da controllare';
    const body = alerts.slice(0, 3).map((row) => {
      const when = dueLabel(row.due_on);
      const fallback = row.kind === 'event' ? 'Avvenimento' : 'Scadenza';
      return (row.title || fallback) + (when ? ' · ' + when : '');
    }).join('\n');
    try {
      const note = new Notification(title, {
        body,
        tag: 'bizplan-deadlines',
        renotify: true,
        icon: '/icon/192.png',
        badge: '/icon/192.png',
      });
      note.onclick = () => {
        window.focus();
        note.close();
        const dest = firstKind === 'event' ? '/app/avvenimenti' : '/app/scadenze';
        if (window.location.pathname !== dest) {
          window.location.href = dest;
        }
      };
    } catch {
      /* ignore */
    }
  };

  const pulse = async () => {
    pushNotification();
    await playBell();
  };

  const startLoop = async () => {
    if (started) return;
    started = true;
    await pulse();
    timer = window.setInterval(() => { pulse(); }, INTERVAL_MS);
  };

  const showBarIfNeeded = () => {
    if (!bar) return;
    const needsPermission = 'Notification' in window && Notification.permission === 'default';
    if (needsPermission && !dismissed()) {
      bar.hidden = false;
    }
  };

  bar?.querySelector('[data-deadline-notify-enable]')?.addEventListener('click', async () => {
    setSound(true);
    if ('Notification' in window && Notification.permission === 'default') {
      try { await Notification.requestPermission(); } catch { /* ignore */ }
    }
    dismissBar();
    await startLoop();
  });
  bar?.querySelector('[data-deadline-sound-off]')?.addEventListener('click', async () => {
    setSound(false);
    if ('Notification' in window && Notification.permission === 'default') {
      try { await Notification.requestPermission(); } catch { /* ignore */ }
    }
    dismissBar();
    await startLoop();
  });
  bar?.querySelector('[data-deadline-notify-dismiss]')?.addEventListener('click', () => {
    dismissBar();
  });

  const unlockAudio = () => {
    if (soundOn()) ensureAudio();
  };

  const syncSoundButtons = () => {
    const on = soundOn();
    document.querySelectorAll('[data-deadline-sound-toggle]').forEach((button) => {
      if (!(button instanceof HTMLElement)) return;
      button.classList.toggle('is-on', on);
      button.setAttribute('aria-pressed', on ? 'true' : 'false');
      const label = on ? 'Disattiva suono campanellino' : 'Attiva suono campanellino';
      button.title = label;
      button.setAttribute('aria-label', label);
      const text = button.querySelector('.alert-sound-label');
      if (text) text.textContent = on ? 'Suono' : 'Muto';
    });
  };
  document.querySelectorAll('[data-deadline-sound-toggle]').forEach((button) => {
    button.addEventListener('click', async () => {
      setSound(!soundOn());
      syncSoundButtons();
      if (soundOn()) {
        await ensureAudio();
        await playBell();
      }
    });
  });
  syncSoundButtons();

  showBarIfNeeded();
  // Con allarmi attivi: notifica + campanellino subito e ogni 5 minuti.
  startLoop();

  ['pointerdown', 'keydown', 'touchstart'].forEach((eventName) => {
    window.addEventListener(eventName, unlockAudio, { once: true, passive: true });
  });

  window.addEventListener('beforeunload', () => {
    if (timer) window.clearInterval(timer);
  });
})();

(() => {
  const form = document.querySelector('[data-contact-form]');
  if (form) {
    const first = form.querySelector('[data-contact-first]');
    const last = form.querySelector('[data-contact-last]');
    const middle = form.querySelector('[data-contact-middle]');
    const title = form.querySelector('[data-contact-title]');
    const company = form.querySelector('[data-contact-company]');
    const display = form.querySelector('[data-contact-display]');
    const fileAsMode = form.querySelector('[data-contact-file-as-mode]');
    const fileAsValue = form.querySelector('[data-contact-file-as-value]');
    const nameTogetherEl = form.querySelector('[data-contact-name-together]');
    const emailSlot = form.querySelector('[data-contact-email-slot]');
    const emailVisible = form.querySelector('[data-contact-email-visible]');
    const email1 = form.querySelector('[data-contact-email-1]');
    const email2 = form.querySelector('[data-contact-email-2]');
    const email3 = form.querySelector('[data-contact-email-3]');
    const emailDisplay = form.querySelector('[data-contact-email-display]');
    const photoInput = form.querySelector('[data-contact-photo-input]');
    const photoPreview = form.querySelector('[data-contact-photo-preview]');
    const photoPlaceholder = form.querySelector('[data-contact-photo-placeholder]');

    const fullName = () => [title?.value, first?.value, middle?.value, last?.value]
      .map((v) => (v || '').trim())
      .filter(Boolean)
      .join(' ');

    const givenAndFamily = () => [(first?.value || '').trim(), (last?.value || '').trim()]
      .filter(Boolean)
      .join(' ');

    const computeFileAs = (mode, firstName, lastName, companyName, custom) => {
      const firstV = (firstName || '').trim();
      const lastV = (lastName || '').trim();
      const co = (companyName || '').trim();
      const nameComma = lastV && firstV ? lastV + ', ' + firstV : (lastV + ' ' + firstV).trim();
      const nameSpace = (firstV + ' ' + lastV).trim();
      if (mode === 'first_last') return nameSpace || co;
      if (mode === 'company') return co || nameSpace || nameComma;
      if (mode === 'last_first_company') return nameComma ? (co ? nameComma + ' (' + co + ')' : nameComma) : co;
      if (mode === 'company_last_first') return co ? (nameComma ? co + ' (' + nameComma + ')' : co) : nameComma;
      if (mode === 'custom') return (custom || '').trim() || nameSpace || co;
      return nameComma || nameSpace || co;
    };

    const syncFileAsOptions = () => {
      if (!(fileAsMode instanceof HTMLSelectElement)) return;
      Array.from(fileAsMode.options).forEach((opt) => {
        const base = opt.getAttribute('data-file-as-base') || opt.value;
        if (opt.value === 'custom') {
          opt.textContent = base;
          return;
        }
        const value = computeFileAs(opt.value, first?.value, last?.value, company?.value, '');
        opt.textContent = value ? base + ' — ' + value : base;
      });
    };

    const syncDisplay = () => {
      if (!(display instanceof HTMLInputElement)) return;
      const mode = fileAsMode instanceof HTMLSelectElement ? fileAsMode.value : 'last_first';
      display.readOnly = mode !== 'custom';
      if (mode !== 'custom') {
        display.value = computeFileAs(mode, first?.value, last?.value, company?.value, display.value);
      }
      const shown = (display.value || '').trim() || '—';
      if (fileAsValue instanceof HTMLElement) fileAsValue.textContent = shown;
      if (nameTogetherEl instanceof HTMLElement) {
        const together = givenAndFamily();
        nameTogetherEl.textContent = together ? ' · Nome e cognome: ' + together : '';
      }
      syncFileAsOptions();
    };

    [title, first, middle, last, company].forEach((el) => {
      el?.addEventListener('input', () => {
        syncDisplay();
        if (emailDisplay instanceof HTMLInputElement && !emailDisplay.dataset.touched) {
          emailDisplay.value = fullName() || display?.value || '';
        }
      });
    });
    title?.addEventListener('change', () => {
      syncDisplay();
      if (emailDisplay instanceof HTMLInputElement && !emailDisplay.dataset.touched) {
        emailDisplay.value = fullName() || display?.value || '';
      }
    });
    fileAsMode?.addEventListener('change', syncDisplay);
    display?.addEventListener('input', () => {
      if (fileAsMode instanceof HTMLSelectElement) fileAsMode.value = 'custom';
      if (display instanceof HTMLInputElement) display.readOnly = false;
      syncDisplay();
    });
    emailDisplay?.addEventListener('input', () => {
      if (emailDisplay instanceof HTMLInputElement) emailDisplay.dataset.touched = '1';
    });
    syncDisplay();

    const emailHiddenFor = (slot) => {
      if (slot === '2') return email2;
      if (slot === '3') return email3;
      return email1;
    };
    let activeEmailSlot = emailSlot instanceof HTMLSelectElement ? emailSlot.value : '1';
    const syncEmailVisibleFromHidden = () => {
      if (!(emailVisible instanceof HTMLInputElement)) return;
      const hidden = emailHiddenFor(activeEmailSlot);
      emailVisible.value = hidden instanceof HTMLInputElement ? hidden.value : '';
    };
    const syncEmailHiddenFromVisible = () => {
      if (!(emailVisible instanceof HTMLInputElement)) return;
      const hidden = emailHiddenFor(activeEmailSlot);
      if (hidden instanceof HTMLInputElement) hidden.value = emailVisible.value;
    };
    emailSlot?.addEventListener('change', () => {
      syncEmailHiddenFromVisible();
      activeEmailSlot = emailSlot instanceof HTMLSelectElement ? emailSlot.value : '1';
      syncEmailVisibleFromHidden();
    });
    emailVisible?.addEventListener('input', syncEmailHiddenFromVisible);
    form.addEventListener('submit', syncEmailHiddenFromVisible);

    photoInput?.addEventListener('change', () => {
      if (!(photoInput instanceof HTMLInputElement) || !photoInput.files || !photoInput.files[0]) return;
      const url = URL.createObjectURL(photoInput.files[0]);
      if (photoPreview instanceof HTMLImageElement) {
        photoPreview.src = url;
        photoPreview.hidden = false;
      }
      if (photoPlaceholder instanceof HTMLElement) photoPlaceholder.hidden = true;
    });
  }

  // Leaflet Icon.Default._getIconUrl always prepends imagePath to icon*Url.
  // Absolute URLs via mergeOptions therefore become a broken double path
  // (…/images//assets/vendor/leaflet/images/marker-icon.png). Use imagePath
  // for Default + L.icon() with same-origin absolute URLs for our markers.
  const LEAFLET_ICON_BASE = '/assets/vendor/leaflet/images/';
  const setupLeafletIcons = () => {
    if (!window.L) return null;
    window.L.Icon.Default.imagePath = LEAFLET_ICON_BASE;
    return window.L.icon({
      iconUrl: LEAFLET_ICON_BASE + 'marker-icon.png',
      iconRetinaUrl: LEAFLET_ICON_BASE + 'marker-icon-2x.png',
      shadowUrl: LEAFLET_ICON_BASE + 'marker-shadow.png',
      iconSize: [25, 41],
      iconAnchor: [12, 41],
      popupAnchor: [1, -34],
      tooltipAnchor: [16, -28],
      shadowSize: [41, 41],
    });
  };

  const viewMap = document.querySelector('[data-contact-map-view]');
  if (viewMap && window.L) {
    const markerIcon = setupLeafletIcons();
    const lat = parseFloat(viewMap.getAttribute('data-lat') || '');
    const lng = parseFloat(viewMap.getAttribute('data-lng') || '');
    if (!Number.isNaN(lat) && !Number.isNaN(lng)) {
      const map = window.L.map(viewMap).setView([lat, lng], 16);
      window.L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '&copy; OpenStreetMap',
      }).addTo(map);
      window.L.marker([lat, lng], markerIcon ? { icon: markerIcon } : undefined).addTo(map);
      setTimeout(() => map.invalidateSize(), 80);
    }
  }

  const streetInput = form?.querySelector('[data-contact-street]');
  const numberInput = form?.querySelector('[data-contact-number]');
  const capInput = form?.querySelector('[data-contact-cap]');
  const cityInput = form?.querySelector('[data-contact-city]');
  const provinceInput = form?.querySelector('[data-contact-province]');
  const addressHidden = form?.querySelector('[data-contact-address]');
  const geocodeStatus = form?.querySelector('[data-contact-geocode-status]');
  const geocodeBtn = form?.querySelector('[data-contact-geocode]');
  const mapStatus = form?.querySelector('[data-contact-map-status]');
  const mapCoords = form?.querySelector('[data-contact-map-coords]');

  const setGeocodeStatus = (message, isError) => {
    if (!(geocodeStatus instanceof HTMLElement)) return;
    geocodeStatus.textContent = message;
    geocodeStatus.classList.toggle('field-error', Boolean(isError));
    geocodeStatus.classList.toggle('muted', !isError);
  };

  const setMapStatus = (message, isError) => {
    if (!(mapStatus instanceof HTMLElement)) return;
    mapStatus.textContent = message;
    mapStatus.classList.toggle('field-error', Boolean(isError));
    mapStatus.classList.toggle('muted', !isError);
  };

  const formatCoord = (value) => {
    const n = Number(value);
    return Number.isFinite(n) ? n.toFixed(6) : '';
  };

  const composeContactAddress = () => {
    const street = (streetInput instanceof HTMLInputElement ? streetInput.value : '').trim();
    const number = (numberInput instanceof HTMLInputElement ? numberInput.value : '').trim();
    const cap = (capInput instanceof HTMLInputElement ? capInput.value : '').trim();
    const city = (cityInput instanceof HTMLInputElement ? cityInput.value : '').trim();
    const province = (provinceInput instanceof HTMLInputElement ? provinceInput.value : '').trim().toUpperCase();
    const line = [street, number].filter(Boolean).join(' ');
    const capCity = [cap, city].filter(Boolean).join(' ');
    const bits = [];
    if (line) bits.push(line);
    if (capCity) bits.push(capCity);
    if (province) bits.push('(' + province + ')');
    const value = bits.join(', ');
    if (addressHidden instanceof HTMLInputElement) addressHidden.value = value;
    return value;
  };

  const fillAddressParts = (parts, address) => {
    if (!(parts && typeof parts === 'object')) return;
    if (streetInput instanceof HTMLInputElement && parts.street != null) streetInput.value = String(parts.street);
    if (numberInput instanceof HTMLInputElement && parts.number != null) numberInput.value = String(parts.number);
    if (capInput instanceof HTMLInputElement && parts.postal_code != null) capInput.value = String(parts.postal_code);
    if (cityInput instanceof HTMLInputElement && parts.city != null) cityInput.value = String(parts.city);
    if (provinceInput instanceof HTMLInputElement && parts.province != null) provinceInput.value = String(parts.province);
    if (addressHidden instanceof HTMLInputElement) {
      addressHidden.value = address ? String(address) : composeContactAddress();
    }
  };

  [streetInput, numberInput, capInput, cityInput, provinceInput].forEach((el) => {
    el?.addEventListener('input', composeContactAddress);
  });

  geocodeBtn?.addEventListener('click', async () => {
    composeContactAddress();
    const params = new URLSearchParams();
    const street = (streetInput instanceof HTMLInputElement ? streetInput.value : '').trim();
    const number = (numberInput instanceof HTMLInputElement ? numberInput.value : '').trim();
    const cap = (capInput instanceof HTMLInputElement ? capInput.value : '').trim();
    const city = (cityInput instanceof HTMLInputElement ? cityInput.value : '').trim();
    const province = (provinceInput instanceof HTMLInputElement ? provinceInput.value : '').trim();
    const address = (addressHidden instanceof HTMLInputElement ? addressHidden.value : '').trim();
    if (!(street || city || cap || address)) {
      setGeocodeStatus('Compila almeno via e città (o un indirizzo), poi riprova. In alternativa tocca la mappa.', true);
      return;
    }
    if (street) params.set('street', street);
    if (number) params.set('number', number);
    if (cap) params.set('postal_code', cap);
    if (city) params.set('city', city);
    if (province) params.set('province', province);
    if (address) params.set('q', address);
    if (geocodeBtn instanceof HTMLButtonElement) geocodeBtn.disabled = true;
    setGeocodeStatus('Ricerca in corso…', false);
    try {
      const res = await fetch('/app/rubrica/geocode?' + params.toString(), {
        headers: { Accept: 'application/json' },
        credentials: 'same-origin',
      });
      const data = await res.json().catch(() => null);
      if (!data || typeof data !== 'object') {
        setGeocodeStatus('Risposta non valida dal server. Puoi inserire l’indirizzo a mano e toccare la mappa.', true);
        return;
      }
      if (data.parts) fillAddressParts(data.parts, data.address || '');
      else composeContactAddress();
      if (!data.ok || data.lat == null || data.lon == null) {
        setGeocodeStatus(
          String(data.message || 'Nessun risultato. Puoi lasciare i campi compilati e fissare il punto sulla mappa.'),
          true
        );
        return;
      }
      const lat = Number(data.lat);
      const lon = Number(data.lon);
      if (!Number.isFinite(lat) || !Number.isFinite(lon)) {
        setGeocodeStatus('Coordinate non valide. Prova a toccare la mappa.', true);
        return;
      }
      if (typeof window.__contactSetMapPoint === 'function') {
        window.__contactSetMapPoint(lat, lon, 16);
      }
      setGeocodeStatus(String(data.message || 'Indirizzo trovato.') + (data.display_name ? ' · ' + data.display_name : ''), false);
      setMapStatus(
        'Punto dalla ricerca indirizzo: ' + formatCoord(lat) + ', ' + formatCoord(lon)
          + '. Conferma con Salva posizione per memorizzarlo sul contatto.',
        false
      );
    } catch {
      setGeocodeStatus('Ricerca non riuscita (rete o timeout). Compila i campi e tocca la mappa per il punto.', true);
    } finally {
      if (geocodeBtn instanceof HTMLButtonElement) geocodeBtn.disabled = false;
    }
  });

  const picker = document.querySelector('[data-contact-map]');
  if (!(picker && window.L && form)) return;
  const markerIcon = setupLeafletIcons();
  const latInput = form.querySelector('[data-contact-lat]');
  const lngInput = form.querySelector('[data-contact-lng]');
  const clearBtn = form.querySelector('[data-contact-clear-map]');
  const restoreBtn = form.querySelector('[data-contact-restore-map]');
  const saveBtn = form.querySelector('[data-contact-save-position]');
  const locateMeBtn = form.querySelector('[data-contact-locate-me]');
  const useMapCenterBtn = form.querySelector('[data-contact-use-map-center]');
  let startLat = parseFloat(picker.getAttribute('data-lat') || '');
  let startLng = parseFloat(picker.getAttribute('data-lng') || '');
  const hasStart = !Number.isNaN(startLat) && !Number.isNaN(startLng);
  const savedLat = hasStart ? startLat : null;
  const savedLng = hasStart ? startLng : null;
  if (!hasStart) {
    startLat = 41.9028;
    startLng = 12.4964;
  }
  const map = window.L.map(picker).setView([startLat, startLng], hasStart ? 16 : 6);
  window.L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
    maxZoom: 19,
    attribution: '&copy; OpenStreetMap',
  }).addTo(map);
  let marker = null;
  let pendingLat = null;
  let pendingLng = null;
  let positionCommitted = hasStart;
  const markerOptions = () => (markerIcon ? { icon: markerIcon, draggable: true } : { draggable: true });

  const syncActionButtons = () => {
    const hasPending = pendingLat != null && pendingLng != null;
    const hasCommitted = latInput instanceof HTMLInputElement && lngInput instanceof HTMLInputElement
      && latInput.value.trim() !== '' && lngInput.value.trim() !== '';
    if (clearBtn instanceof HTMLButtonElement) {
      clearBtn.hidden = !(hasPending || hasCommitted);
    }
    if (restoreBtn instanceof HTMLButtonElement) {
      const canRestore = savedLat != null && savedLng != null && (
        !hasCommitted
        || Math.abs(Number(latInput.value) - savedLat) > 1e-7
        || Math.abs(Number(lngInput.value) - savedLng) > 1e-7
        || (hasPending && (Math.abs(pendingLat - savedLat) > 1e-7 || Math.abs(pendingLng - savedLng) > 1e-7))
      );
      restoreBtn.hidden = !canRestore;
    }
  };

  const updateCoordsLabel = (lat, lng, label) => {
    if (!(mapCoords instanceof HTMLElement)) return;
    if (lat == null || lng == null || !Number.isFinite(lat) || !Number.isFinite(lng)) {
      mapCoords.hidden = true;
      mapCoords.textContent = '';
      return;
    }
    mapCoords.hidden = false;
    mapCoords.textContent = (label || 'Coordinate') + ': ' + formatCoord(lat) + ', ' + formatCoord(lng);
  };

  const placeMarker = (lat, lng, zoom) => {
    if (marker) {
      marker.setLatLng([lat, lng]);
    } else {
      marker = window.L.marker([lat, lng], markerOptions()).addTo(map);
      marker.on('dragend', () => {
        const pos = marker.getLatLng();
        pendingLat = pos.lat;
        pendingLng = pos.lng;
        positionCommitted = false;
        updateCoordsLabel(pendingLat, pendingLng, 'Punto spostato (non ancora salvato)');
        setMapStatus(
          'Segnaposto spostato a ' + formatCoord(pendingLat) + ', ' + formatCoord(pendingLng)
            + '. Premi Salva posizione per memorizzarlo sul contatto.',
          false
        );
        syncActionButtons();
      });
    }
    pendingLat = lat;
    pendingLng = lng;
    if (zoom) map.setView([lat, lng], zoom);
    else map.panTo([lat, lng]);
    updateCoordsLabel(lat, lng, positionCommitted ? 'Posizione salvata sul contatto' : 'Punto sulla mappa');
    syncActionButtons();
  };

  const commitFields = (lat, lng) => {
    if (latInput instanceof HTMLInputElement) latInput.value = String(lat);
    if (lngInput instanceof HTMLInputElement) lngInput.value = String(lng);
    positionCommitted = true;
    pendingLat = lat;
    pendingLng = lng;
    updateCoordsLabel(lat, lng, 'Posizione salvata sul contatto');
    syncActionButtons();
  };

  const setPoint = (lat, lng, zoom, options) => {
    const opts = options && typeof options === 'object' ? options : {};
    placeMarker(lat, lng, zoom);
    if (opts.commit) {
      commitFields(lat, lng);
    } else {
      positionCommitted = false;
      if (latInput instanceof HTMLInputElement) latInput.value = String(lat);
      if (lngInput instanceof HTMLInputElement) lngInput.value = String(lng);
      // Keep fields in sync while editing so form submit still works if user forgets Salva.
      updateCoordsLabel(lat, lng, 'Punto sulla mappa');
      syncActionButtons();
    }
  };
  window.__contactSetMapPoint = (lat, lng, zoom) => setPoint(lat, lng, zoom, { commit: false });

  const reverseGeocode = async (lat, lng) => {
    const params = new URLSearchParams();
    params.set('lat', String(lat));
    params.set('lon', String(lng));
    const res = await fetch('/app/rubrica/geocode?' + params.toString(), {
      headers: { Accept: 'application/json' },
      credentials: 'same-origin',
    });
    return res.json().catch(() => null);
  };

  if (hasStart) {
    placeMarker(startLat, startLng);
    commitFields(startLat, startLng);
    setMapStatus(
      'Posizione memorizzata ripristinata: ' + formatCoord(startLat) + ', ' + formatCoord(startLng) + '.',
      false
    );
  } else {
    syncActionButtons();
  }

  map.on('click', (event) => {
    setPoint(event.latlng.lat, event.latlng.lng);
    setMapStatus(
      'Punto fissato a ' + formatCoord(event.latlng.lat) + ', ' + formatCoord(event.latlng.lng)
        + '. Premi Salva posizione per confermare.',
      false
    );
  });
  setTimeout(() => map.invalidateSize(), 80);

  clearBtn?.addEventListener('click', () => {
    if (marker) {
      map.removeLayer(marker);
      marker = null;
    }
    pendingLat = null;
    pendingLng = null;
    positionCommitted = false;
    if (latInput instanceof HTMLInputElement) latInput.value = '';
    if (lngInput instanceof HTMLInputElement) lngInput.value = '';
    updateCoordsLabel(null, null);
    setMapStatus(
      savedLat != null
        ? 'Posizione rimossa. Usa Ripristina per tornare a quella memorizzata, oppure scegli un nuovo punto.'
        : 'Posizione rimossa. Tocca la mappa o usa uno dei pulsanti per impostarne una nuova.',
      false
    );
    syncActionButtons();
  });

  restoreBtn?.addEventListener('click', () => {
    if (savedLat == null || savedLng == null) return;
    setPoint(savedLat, savedLng, 16, { commit: true });
    setMapStatus(
      'Posizione ripristinata: ' + formatCoord(savedLat) + ', ' + formatCoord(savedLng)
        + '. Verrà mantenuta al salvataggio del contatto.',
      false
    );
  });

  locateMeBtn?.addEventListener('click', () => {
    if (!navigator.geolocation) {
      setMapStatus('Geolocalizzazione non disponibile su questo dispositivo o browser.', true);
      return;
    }
    setMapStatus('Richiesta della tua posizione in corso…', false);
    if (locateMeBtn instanceof HTMLButtonElement) locateMeBtn.disabled = true;
    navigator.geolocation.getCurrentPosition(
      (pos) => {
        if (locateMeBtn instanceof HTMLButtonElement) locateMeBtn.disabled = false;
        setPoint(pos.coords.latitude, pos.coords.longitude, 16);
        setMapStatus(
          'Tua posizione (GPS/browser): ' + formatCoord(pos.coords.latitude) + ', ' + formatCoord(pos.coords.longitude)
            + '. Premi Salva posizione per memorizzarla sul contatto.',
          false
        );
      },
      (err) => {
        if (locateMeBtn instanceof HTMLButtonElement) locateMeBtn.disabled = false;
        const code = err && typeof err.code === 'number' ? err.code : 0;
        let message = 'Impossibile ottenere la tua posizione.';
        if (code === 1) {
          message = 'Permesso di geolocalizzazione negato. Abilitalo nelle impostazioni del browser, oppure usa «Usa posizione corrente sulla mappa».';
        } else if (code === 2) {
          message = 'Posizione non disponibile (segnale assente o errore del dispositivo). Prova «Usa posizione corrente sulla mappa».';
        } else if (code === 3) {
          message = 'Timeout nella geolocalizzazione. Riprova o usa la posizione corrente sulla mappa.';
        }
        setMapStatus(message, true);
      },
      { enableHighAccuracy: true, timeout: 12000, maximumAge: 0 }
    );
  });

  useMapCenterBtn?.addEventListener('click', () => {
    const center = map.getCenter();
    setPoint(center.lat, center.lng);
    setMapStatus(
      'Posizione corrente sulla mappa (centro): ' + formatCoord(center.lat) + ', ' + formatCoord(center.lng)
        + '. Premi Salva posizione per memorizzarla sul contatto.',
      false
    );
  });

  saveBtn?.addEventListener('click', async () => {
    let lat = pendingLat;
    let lng = pendingLng;
    if (lat == null || lng == null) {
      const center = map.getCenter();
      lat = center.lat;
      lng = center.lng;
      placeMarker(lat, lng);
    }
    if (!Number.isFinite(lat) || !Number.isFinite(lng)) {
      setMapStatus('Nessun punto valido da salvare. Sposta la mappa o tocca per fissare un pin.', true);
      return;
    }
    commitFields(lat, lng);
    if (saveBtn instanceof HTMLButtonElement) saveBtn.disabled = true;
    setMapStatus('Salvataggio posizione e ricerca indirizzo…', false);
    try {
      const data = await reverseGeocode(lat, lng);
      if (data && typeof data === 'object' && data.ok) {
        if (data.parts) fillAddressParts(data.parts, data.address || '');
        else composeContactAddress();
        const where = data.address || data.display_name || '';
        setMapStatus(
          'Posizione salvata sul contatto: ' + formatCoord(lat) + ', ' + formatCoord(lng)
            + (where ? ' · ' + where : '')
            + '. Conferma con Salva contatto/modifiche in fondo al modulo.',
          false
        );
      } else {
        composeContactAddress();
        setMapStatus(
          'Posizione salvata sul contatto: ' + formatCoord(lat) + ', ' + formatCoord(lng)
            + '. Indirizzo non ricavato automaticamente'
            + (data && data.message ? ' (' + data.message + ')' : '')
            + '. Puoi compilare i campi a mano. Conferma con Salva in fondo al modulo.',
          false
        );
      }
    } catch {
      composeContactAddress();
      setMapStatus(
        'Posizione salvata sul contatto: ' + formatCoord(lat) + ', ' + formatCoord(lng)
          + '. Reverse geocode non riuscito; i campi indirizzo restano come sono. Conferma con Salva in fondo al modulo.',
        false
      );
    } finally {
      if (saveBtn instanceof HTMLButtonElement) saveBtn.disabled = false;
      syncActionButtons();
    }
  });
})();

(() => {
  const form = document.querySelector('[data-report-form]');
  if (!form) return;
  form.querySelectorAll('[data-add-row]').forEach((button) => {
    button.addEventListener('click', () => {
      const kind = button.getAttribute('data-add-row');
      const host = form.querySelector('[data-rows="' + kind + '"]');
      const tpl = document.getElementById('tpl-' + kind);
      if (!host || !(tpl instanceof HTMLTemplateElement)) return;
      host.appendChild(tpl.content.cloneNode(true));
    });
  });
  form.addEventListener('click', (event) => {
    const target = event.target instanceof Element ? event.target.closest('[data-remove-row]') : null;
    if (!target || !form.contains(target)) return;
    const row = target.closest('[data-row]');
    const host = row?.parentElement;
    if (!row || !host) return;
    if (host.querySelectorAll('[data-row]').length <= 1) {
      row.querySelectorAll('input, select').forEach((input) => {
        if (input instanceof HTMLSelectElement) {
          if (input.name === 'line_unit[]') input.value = 'Pz';
          return;
        }
        if (!(input instanceof HTMLInputElement)) return;
        if (input.name === 'line_qty[]') input.value = '1,00';
        else if (input.name === 'line_vat[]') input.value = '22,00';
        else if (input.name === 'line_product_id[]') input.value = '0';
        else if (input.hasAttribute('data-line-total')) input.value = '0,00';
        else input.value = '';
      });
      form.dispatchEvent(new Event('commercial-recalc'));
      return;
    }
    row.remove();
    form.dispatchEvent(new Event('commercial-recalc'));
  });
})();

(() => {
  const form = document.querySelector('[data-invoice-form]');
  if (!(form instanceof HTMLFormElement)) return;
  const typeSelect = form.querySelector('[data-invoice-type]');
  const numberInput = form.querySelector('[data-invoice-number]');
  if (!(typeSelect instanceof HTMLSelectElement) || !(numberInput instanceof HTMLInputElement)) return;
  const suggestions = {
    fiscale: form.getAttribute('data-suggest-fiscale') || '',
    proforma: form.getAttribute('data-suggest-proforma') || '',
  };
  let lastSuggested = numberInput.value;
  typeSelect.addEventListener('change', () => {
    const next = suggestions[typeSelect.value] || '';
    if (next !== '' && (numberInput.value === '' || numberInput.value === lastSuggested)) {
      numberInput.value = next;
      lastSuggested = next;
    }
    numberInput.placeholder = typeSelect.value === 'proforma' ? 'PF/2026/001' : 'FT/2026/001';
  });
})();

(() => {
  const form = document.querySelector('[data-commercial-form]');
  if (!(form instanceof HTMLFormElement)) return;
  const host = form.querySelector('[data-commercial-lines]');
  if (!(host instanceof HTMLElement)) return;

  const parseIt = (value) => {
    const raw = String(value || '').trim().replace(/\s/g, '').replace(/\./g, '').replace(',', '.');
    const n = Number(raw);
    return Number.isFinite(n) ? n : 0;
  };
  const formatIt = (value) => value.toLocaleString('it-IT', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  const moneyIt = (value) => formatIt(value) + ' €';

  const recalc = () => {
    let net = 0;
    let vat = 0;
    host.querySelectorAll('[data-row]').forEach((row) => {
      const qty = parseIt(row.querySelector('[data-line-qty]')?.value);
      const price = parseIt(row.querySelector('[data-line-price]')?.value);
      const rate = parseIt(row.querySelector('[data-line-vat]')?.value);
      const lineNet = Math.round(qty * price * 100) / 100;
      const lineVat = Math.round(lineNet * (rate / 100) * 100) / 100;
      const totalInput = row.querySelector('[data-line-total]');
      if (totalInput instanceof HTMLInputElement) totalInput.value = formatIt(lineNet);
      net += lineNet;
      vat += lineVat;
    });
    net = Math.round(net * 100) / 100;
    vat = Math.round(vat * 100) / 100;
    const gross = Math.round((net + vat) * 100) / 100;
    const set = (sel, value) => {
      const el = form.querySelector(sel);
      if (el) el.textContent = moneyIt(value);
    };
    set('[data-total-net]', net);
    set('[data-total-vat]', vat);
    set('[data-total-gross]', gross);
    const fundPct = parseIt(form.querySelector('[data-invoice-fund]')?.value);
    const withholdingPct = parseIt(form.querySelector('[data-invoice-withholding]')?.value);
    const fundAmount = form.querySelector('[data-invoice-fund-amount]');
    const withholdingAmount = form.querySelector('[data-invoice-withholding-amount]');
    if (fundAmount instanceof HTMLInputElement) {
      fundAmount.value = formatIt(Math.round(net * (fundPct / 100) * 100) / 100);
    }
    if (withholdingAmount instanceof HTMLInputElement) {
      withholdingAmount.value = formatIt(Math.round(net * (withholdingPct / 100) * 100) / 100);
    }
  };

  form.addEventListener('input', (event) => {
    const target = event.target;
    if (!(target instanceof HTMLElement)) return;
    if (target.matches('[data-line-qty], [data-line-price], [data-line-vat], [data-invoice-fund], [data-invoice-withholding]')) recalc();
  });
  form.addEventListener('commercial-recalc', recalc);
  form.querySelectorAll('[data-add-row]').forEach((button) => {
    button.addEventListener('click', () => setTimeout(recalc, 0));
  });

  const pick = form.querySelector('[data-warehouse-pick]');
  if (pick instanceof HTMLSelectElement) {
    pick.addEventListener('change', () => {
      const option = pick.selectedOptions[0];
      if (!option || !option.value) return;
      const addBtn = form.querySelector('[data-add-row="commercial-lines"]');
      if (addBtn instanceof HTMLElement) addBtn.click();
      const rows = host.querySelectorAll('[data-row]');
      const row = rows[rows.length - 1];
      if (!(row instanceof HTMLElement)) return;
      const desc = row.querySelector('[data-line-desc]');
      const unit = row.querySelector('[data-line-unit]');
      const price = row.querySelector('[data-line-price]');
      const product = row.querySelector('[data-line-product]');
      if (desc instanceof HTMLInputElement) desc.value = option.getAttribute('data-name') || option.textContent || '';
      if (unit instanceof HTMLSelectElement) unit.value = option.getAttribute('data-unit') || 'Pz';
      if (price instanceof HTMLInputElement) price.value = option.getAttribute('data-price') || '';
      if (product instanceof HTMLInputElement) product.value = option.value;
      pick.value = '';
      recalc();
    });
  }
  recalc();
})();

(() => {
  document.querySelectorAll('[data-email-doc]').forEach((button) => {
    button.addEventListener('click', () => {
      const action = button.getAttribute('data-email-action');
      if (!action) return;
      const email = window.prompt('Indirizzo email del destinatario:');
      if (email === null) return;
      const trimmed = String(email).trim();
      if (!trimmed) return;
      const form = document.createElement('form');
      form.method = 'post';
      form.action = action;
      const csrfTpl = document.getElementById('tpl-email-doc-csrf');
      if (csrfTpl instanceof HTMLTemplateElement) {
        form.appendChild(csrfTpl.content.cloneNode(true));
      }
      const input = document.createElement('input');
      input.type = 'hidden';
      input.name = 'email';
      input.value = trimmed;
      form.appendChild(input);
      document.body.appendChild(form);
      form.submit();
    });
  });
})();

(() => {
  document.querySelectorAll('[data-share-mode]').forEach((select) => {
    const root = select.closest('form') || select.parentElement;
    const picks = root?.querySelector('[data-share-picks]');
    if (!picks) return;
    const sync = () => {
      picks.hidden = select.value !== 'selected';
    };
    select.addEventListener('change', sync);
    sync();
  });

  document.querySelectorAll('[data-rich-editor]').forEach((editor) => {
    const surface = editor.querySelector('[data-rich-surface]');
    const input = editor.querySelector('[data-rich-input]');
    const form = editor.closest('form');
    if (!(surface instanceof HTMLElement) || !(input instanceof HTMLTextAreaElement || input instanceof HTMLInputElement)) {
      return;
    }
    const sync = () => {
      input.value = surface.innerHTML.trim() === '<br>' ? '' : surface.innerHTML;
    };
    editor.querySelectorAll('[data-rich-cmd]').forEach((btn) => {
      btn.addEventListener('mousedown', (event) => event.preventDefault());
      btn.addEventListener('click', () => {
        const cmd = btn.getAttribute('data-rich-cmd') || '';
        surface.focus();
        if (cmd === 'createLink') {
          const url = window.prompt('URL del link', 'https://');
          if (!url) return;
          document.execCommand('createLink', false, url);
        } else {
          document.execCommand(cmd, false);
        }
        sync();
      });
    });
    surface.addEventListener('input', sync);
    surface.addEventListener('blur', sync);
    form?.addEventListener('submit', sync);
    sync();
  });

  document.querySelectorAll('[data-upload-form]').forEach((form) => {
    const input = form.querySelector('[data-upload-input]');
    const panel = form.querySelector('[data-upload-panel]');
    const hint = form.querySelector('[data-upload-hint]');
    if (!(input instanceof HTMLInputElement) || !(panel instanceof HTMLElement)) return;
    const titleEl = panel.querySelector('strong');
    const emptyTitle = (titleEl instanceof HTMLElement ? titleEl.textContent.trim() : '')
      || 'Trascina qui o clicca per scegliere';
    const emptyHint = (hint instanceof HTMLElement && hint.getAttribute('data-upload-empty'))
      || (hint instanceof HTMLElement ? hint.textContent.trim() : '')
      || 'PDF, Office, immagini, testo o ZIP · max 20 MB';
    if (hint instanceof HTMLElement && !hint.getAttribute('data-upload-empty')) {
      hint.setAttribute('data-upload-empty', emptyHint);
    }

    let actions = form.querySelector('[data-upload-actions]');
    if (!(actions instanceof HTMLElement)) {
      actions = document.createElement('div');
      actions.className = 'upload-actions';
      actions.setAttribute('data-upload-actions', '');
      actions.hidden = true;
      actions.innerHTML = '<button type="button" class="btn btn-ghost btn-sm" data-upload-change>Cambia</button>'
        + '<button type="button" class="btn btn-ghost btn-sm" data-upload-clear>Rimuovi</button>';
      panel.insertAdjacentElement('afterend', actions);
    }
    const changeBtn = actions.querySelector('[data-upload-change]');
    const clearBtn = actions.querySelector('[data-upload-clear]');

    const clearSelection = () => {
      input.value = '';
      try {
        if (typeof DataTransfer !== 'undefined') {
          input.files = new DataTransfer().files;
        }
      } catch (_) {}
      setName();
    };

    const setName = () => {
      const files = input.files ? Array.from(input.files) : [];
      if (titleEl instanceof HTMLElement) {
        titleEl.textContent = files.length === 0
          ? emptyTitle
          : (files.length === 1 ? 'File selezionato' : 'File selezionati');
      }
      if (hint instanceof HTMLElement) {
        if (files.length === 0) {
          hint.textContent = emptyHint;
        } else if (files.length === 1) {
          hint.textContent = files[0].name + ' · ' + Math.max(1, Math.round(files[0].size / 1024)) + ' KB';
        } else {
          const totalKb = Math.max(1, Math.round(files.reduce((sum, file) => sum + file.size, 0) / 1024));
          hint.textContent = files.length + ' file · ' + totalKb + ' KB';
        }
      }
      panel.classList.toggle('has-file', files.length > 0);
      panel.classList.toggle('is-drag', false);
      actions.hidden = files.length === 0;
      if (clearBtn instanceof HTMLButtonElement) {
        clearBtn.textContent = files.length > 1 ? 'Rimuovi tutti' : 'Rimuovi';
      }
    };
    input.addEventListener('change', setName);
    if (changeBtn instanceof HTMLButtonElement) {
      changeBtn.addEventListener('click', (event) => {
        event.preventDefault();
        event.stopPropagation();
        input.click();
      });
    }
    if (clearBtn instanceof HTMLButtonElement) {
      clearBtn.addEventListener('click', (event) => {
        event.preventDefault();
        event.stopPropagation();
        clearSelection();
      });
    }

    ['dragenter', 'dragover'].forEach((type) => {
      panel.addEventListener(type, (event) => {
        event.preventDefault();
        panel.classList.add('is-drag');
      });
    });
    ['dragleave', 'drop'].forEach((type) => {
      panel.addEventListener(type, (event) => {
        event.preventDefault();
        if (type === 'drop' && event instanceof DragEvent && event.dataTransfer?.files?.length) {
          input.files = event.dataTransfer.files;
          setName();
        } else if (!input.files?.length) {
          panel.classList.remove('is-drag');
        } else {
          panel.classList.remove('is-drag');
          panel.classList.add('has-file');
        }
      });
    });
    setName();
  });
})();

(() => {
  const openPrintSheet = (url) => {
    // Apre l'anteprima (popup o stessa scheda). La stampa parte solo su conferma.
    let popup = null;
    try {
      popup = window.open(url, 'bizplan-print', 'width=980,height=720');
    } catch (_) {
      popup = null;
    }
    if (popup && !popup.closed) {
      try {
        popup.focus();
      } catch (_) {}
      return;
    }
    // Popup bloccato: anteprima a schermo intero nella scheda corrente (niente auto-print).
    window.location.assign(url);
  };

  const printUrlFromForm = (form, fallbackHref) => {
    const action = form.getAttribute('action') || window.location.pathname;
    const params = new URLSearchParams();
    const data = new FormData(form);
    data.forEach((value, key) => {
      if (key === 'stampa' || key === 'page' || key === 'per_page') return;
      const text = String(value ?? '').trim();
      if (text === '') return;
      params.append(key, text);
    });
    params.set('stampa', '1');
    const qs = params.toString();
    if (action.startsWith('http://') || action.startsWith('https://') || action.startsWith('/')) {
      return action + (qs ? '?' + qs : '?stampa=1');
    }
    return fallbackHref || (window.location.pathname + '?' + qs);
  };

  document.addEventListener('click', (event) => {
    const link = event.target instanceof Element
      ? event.target.closest('a[data-print-sheet]')
      : null;
    if (!(link instanceof HTMLAnchorElement)) return;
    const href = link.getAttribute('href');
    if (!href) return;
    event.preventDefault();
    let url = href;
    const formSel = link.getAttribute('data-print-form');
    let form = formSel ? document.querySelector(formSel) : null;
    if (!(form instanceof HTMLFormElement)) {
      form = link.closest('form[method="get"], form:not([method])');
    }
    if (form instanceof HTMLFormElement && (form.method || 'get').toLowerCase() === 'get') {
      url = printUrlFromForm(form, href);
    }
    openPrintSheet(url);
  });
})();

document.querySelectorAll('[data-check-all]').forEach((master) => {
  const form = master.closest('form');
  if (!(form instanceof HTMLFormElement) || !(master instanceof HTMLInputElement)) return;
  const boxes = () => [...form.querySelectorAll('input[type="checkbox"][name="sections[]"]')]
    .filter((box) => box instanceof HTMLInputElement && !box.disabled);
  const sync = () => {
    const all = boxes();
    master.checked = all.length > 0 && all.every((box) => box.checked);
    master.indeterminate = !master.checked && all.some((box) => box.checked);
  };
  master.addEventListener('change', () => {
    boxes().forEach((box) => {
      box.checked = master.checked;
    });
    master.indeterminate = false;
  });
  form.querySelectorAll('input[type="checkbox"][name="sections[]"]').forEach((box) => {
    box.addEventListener('change', sync);
  });
  sync();
});

(() => {
  const form = document.querySelector('[data-export-form]');
  if (!(form instanceof HTMLFormElement)) return;
  const flag = form.querySelector('[data-familyplan-compatible]');
  if (!(flag instanceof HTMLInputElement)) return;
  const sync = () => {
    form.querySelectorAll('[data-familyplan-skip]').forEach((el) => {
      if (!(el instanceof HTMLInputElement)) return;
      el.disabled = flag.checked;
      if (flag.checked) el.checked = false;
    });
    const master = form.querySelector('[data-check-all]');
    if (master instanceof HTMLInputElement) {
      const enabled = [...form.querySelectorAll('input[type="checkbox"][name="sections[]"]')]
        .filter((box) => box instanceof HTMLInputElement && !box.disabled);
      master.checked = enabled.length > 0 && enabled.every((box) => box.checked);
      master.indeterminate = !master.checked && enabled.some((box) => box.checked);
    }
  };
  flag.addEventListener('change', sync);
  sync();
})();

(() => {
  const dock = document.querySelector('[data-ai-dock]');
  const openBtn = document.querySelector('[data-ai-open]');
  const closeBtn = document.querySelector('[data-ai-close]');
  const panel = document.querySelector('[data-ai-panel]');
  const form = document.querySelector('[data-ai-form]');
  const chat = document.querySelector('[data-ai-chat]');
  const micBtn = document.querySelector('[data-ai-mic]');
  if (!(dock instanceof HTMLElement) || !(openBtn instanceof HTMLElement) || !(panel instanceof HTMLElement) || !(form instanceof HTMLFormElement) || !(chat instanceof HTMLElement)) {
    return;
  }

  const isOpen = () => !panel.hasAttribute('hidden');
  let listening = false;
  let wantListen = false;
  let micStarting = false;
  let recognition = null;
  let draftBase = '';
  let fatalMicError = false;
  let submitAfterStop = false;
  let restartTimer = 0;
  let emptyRestarts = 0;
  const defaultPlaceholder = 'Scrivi o parla…';
  const HISTORY_KEY = 'bizplan-ai-chat';
  const HISTORY_TTL_MS = 8 * 60 * 60 * 1000;

  const messageInput = () => {
    const input = form.querySelector('input[name="message"]');
    return input instanceof HTMLInputElement ? input : null;
  };

  const resetPlaceholder = () => {
    const input = messageInput();
    if (input) input.placeholder = defaultPlaceholder;
  };

  const setOpen = (open) => {
    if (open) {
      panel.removeAttribute('hidden');
      dock.classList.add('is-open');
      openBtn.setAttribute('aria-expanded', 'true');
      const input = messageInput();
      if (input) {
        window.setTimeout(() => input.focus(), 180);
      }
    } else {
      panel.setAttribute('hidden', '');
      dock.classList.remove('is-open');
      openBtn.setAttribute('aria-expanded', 'false');
      stopListening(true);
    }
  };

  const escapeHtml = (value) => String(value ?? '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#39;');

  const formatAiText = (text) => escapeHtml(text)
    .replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>');

  const persistChat = () => {
    try {
      const messages = Array.from(chat.querySelectorAll('.ai-bubble')).map((el) => ({
        who: el.classList.contains('is-user') ? 'user' : 'bot',
        text: el.dataset.raw || el.textContent || '',
      }));
      localStorage.setItem(HISTORY_KEY, JSON.stringify({
        savedAt: Date.now(),
        messages,
      }));
    } catch (_) {}
  };

  const append = (text, who, persist = true) => {
    const bubble = document.createElement('div');
    bubble.className = 'ai-bubble' + (who === 'user' ? ' is-user' : '');
    bubble.dataset.raw = String(text ?? '');
    if (who === 'user') {
      bubble.textContent = text;
    } else {
      bubble.innerHTML = formatAiText(text);
    }
    chat.appendChild(bubble);
    chat.scrollTop = chat.scrollHeight;
    if (persist) persistChat();
  };

  try {
    const raw = localStorage.getItem(HISTORY_KEY);
    if (raw) {
      const data = JSON.parse(raw);
      const savedAt = Number(data?.savedAt || 0);
      const messages = Array.isArray(data?.messages) ? data.messages : [];
      if (savedAt > 0 && (Date.now() - savedAt) <= HISTORY_TTL_MS && messages.length > 0) {
        chat.innerHTML = '';
        messages.forEach((row) => {
          const who = row && row.who === 'user' ? 'user' : 'bot';
          const text = String(row?.text ?? '').trim();
          if (text !== '') append(text, who, false);
        });
        persistChat();
      } else {
        localStorage.removeItem(HISTORY_KEY);
      }
    }
  } catch (_) {
    try { localStorage.removeItem(HISTORY_KEY); } catch (__) {}
  }

  // Keep welcome bubble marked for persistence if no history was restored.
  chat.querySelectorAll('.ai-bubble').forEach((el) => {
    if (!el.dataset.raw) el.dataset.raw = el.textContent || '';
  });

  const clearRestartTimer = () => {
    if (restartTimer) {
      window.clearTimeout(restartTimer);
      restartTimer = 0;
    }
  };

  const setMicErrorVisual = (on) => {
    if (!(micBtn instanceof HTMLElement)) return;
    micBtn.classList.toggle('is-error', !!on);
  };

  const setListening = (on) => {
    listening = on;
    if (!(micBtn instanceof HTMLElement)) return;
    micBtn.classList.toggle('is-listening', on);
    if (on) setMicErrorVisual(false);
    micBtn.setAttribute('aria-pressed', on ? 'true' : 'false');
    micBtn.title = on ? 'Ferma e invia' : 'Parla';
    micBtn.setAttribute('aria-label', on ? 'Interrompi dettatura' : 'Detta con la voce');
  };

  const micErrorMessage = (code) => {
    switch (code) {
      case 'not-allowed':
        return 'Permesso microfono negato. Ricarica la pagina, tocca di nuovo il microfono e scegli «Consenti». Se resta bloccato, nel lucchetto della barra indirizzi imposta Microfono su Consenti.';
      case 'service-not-allowed':
        return 'Il browser non consente il riconoscimento vocale su questo sito (permessi o policy). Verifica HTTPS e che il microfono non sia bloccato.';
      case 'audio-capture':
        return 'Nessun microfono disponibile su questo dispositivo.';
      case 'network':
        return 'Riconoscimento vocale non raggiungibile (serve connessione). Riprova tra poco.';
      case 'language-not-supported':
        return 'Questo browser non supporta l’italiano (it-IT) per la dettatura.';
      case 'no-speech':
        return 'Non ho sentito nulla. Parla più vicino al microfono e riprova.';
      default:
        return 'Non riesco ad ascoltare. Controlla il microfono e riprova.';
    }
  };

  const applyFieldText = (value) => {
    const input = messageInput();
    if (!input) return;
    input.value = value;
    input.dispatchEvent(new Event('input', { bubbles: true }));
  };

  const syncTranscript = (finalChunk, interimChunk) => {
    if (finalChunk) {
      const piece = finalChunk.trim();
      if (piece) {
        draftBase = draftBase ? (draftBase.replace(/\s+$/, '') + ' ' + piece) : piece;
      }
    }
    const interim = (interimChunk || '').trim();
    const shown = interim
      ? (draftBase ? (draftBase.replace(/\s+$/, '') + ' ' + interim) : interim)
      : draftBase;
    applyFieldText(shown);
  };

  const finishAfterStop = () => {
    setListening(false);
    micStarting = false;
    const input = messageInput();
    if (input) {
      if (draftBase.trim()) {
        applyFieldText(draftBase.trim());
        input.placeholder = defaultPlaceholder;
      } else if (!input.value.trim()) {
        resetPlaceholder();
      } else {
        input.placeholder = defaultPlaceholder;
      }
    }
    if (submitAfterStop) {
      submitAfterStop = false;
      const ready = messageInput();
      if (ready && ready.value.trim()) {
        window.setTimeout(() => form.requestSubmit(), 60);
      }
    }
  };

  const stopListening = (silent) => {
    wantListen = false;
    clearRestartTimer();
    micStarting = false;
    // Chiusura pannello / submit form: mai auto-inviare dalla dettatura.
    if (silent) submitAfterStop = false;
    if (recognition) {
      try { recognition.stop(); } catch (_) {
        try { recognition.abort(); } catch (__) {}
      }
    }
    if (!listening) {
      setListening(false);
      if (silent) resetPlaceholder();
      else finishAfterStop();
    }
  };

  const ensureMicPermission = async () => {
    if (!window.isSecureContext) {
      const err = new Error('insecure');
      err.name = 'InsecureContextError';
      throw err;
    }
    if (!navigator.mediaDevices || typeof navigator.mediaDevices.getUserMedia !== 'function') {
      return;
    }
    const stream = await navigator.mediaDevices.getUserMedia({ audio: true });
    stream.getTracks().forEach((track) => track.stop());
  };

  const startRecognitionSafe = () => {
    if (!recognition || !wantListen || fatalMicError) return;
    try {
      recognition.start();
    } catch (err) {
      const name = String(err?.name || '');
      // Already started: ignore. Otherwise surface.
      if (name !== 'InvalidStateError') {
        wantListen = false;
        micStarting = false;
        setListening(false);
        setMicErrorVisual(true);
        append('Non riesco ad avviare la dettatura. Riprova o digita il messaggio.', 'bot');
        resetPlaceholder();
      }
    }
  };

  const SpeechRecognitionAPI = window.SpeechRecognition || window.webkitSpeechRecognition;
  const isFirefox = /\b(Firefox|FxiOS)\b/i.test(navigator.userAgent || '');

  if (micBtn instanceof HTMLElement) {
    if (!window.isSecureContext) {
      micBtn.classList.add('is-unsupported');
      micBtn.title = 'La dettatura richiede HTTPS';
      micBtn.setAttribute('aria-disabled', 'true');
    } else if (!SpeechRecognitionAPI) {
      micBtn.classList.add('is-unsupported');
      micBtn.title = isFirefox
        ? 'Firefox non supporta la dettatura Web Speech: usa Chrome, Edge o Safari'
        : 'Dettatura non supportata in questo browser';
      micBtn.setAttribute('aria-disabled', 'true');
      micBtn.addEventListener('click', (event) => {
        event.preventDefault();
        event.stopPropagation();
        append(
          isFirefox
            ? 'Firefox non supporta l’API di riconoscimento vocale. Per dettare usa Chrome, Edge o Safari su HTTPS, con permesso microfono.'
            : 'Questo browser non supporta la dettatura vocale. Usa Chrome, Edge o Safari.',
          'bot'
        );
      });
    } else {
      recognition = new SpeechRecognitionAPI();
      recognition.lang = 'it-IT';
      recognition.interimResults = true;
      recognition.continuous = true;
      recognition.maxAlternatives = 1;

      recognition.addEventListener('start', () => {
        micStarting = false;
        fatalMicError = false;
        setListening(true);
        setMicErrorVisual(false);
        const input = messageInput();
        if (input) input.placeholder = 'Ti ascolto… parla pure (tocca di nuovo per inviare)';
      });

      recognition.addEventListener('result', (event) => {
        emptyRestarts = 0;
        let finalText = '';
        let interim = '';
        for (let i = event.resultIndex; i < event.results.length; i += 1) {
          const chunk = event.results[i][0]?.transcript || '';
          if (event.results[i].isFinal) finalText += chunk;
          else interim += chunk;
        }
        syncTranscript(finalText, interim);
      });

      recognition.addEventListener('error', (event) => {
        const code = String(event?.error || '');
        micStarting = false;
        clearRestartTimer();

        if (code === 'aborted') {
          return;
        }

        if (code === 'no-speech') {
          // With continuous mode the engine may end on silence; we restart via onend.
          // Soft notice only if we are not about to keep listening.
          if (!wantListen) {
            append(micErrorMessage('no-speech'), 'bot');
            setMicErrorVisual(true);
          }
          return;
        }

        // Fatal / user-facing errors: stop auto-restart.
        fatalMicError = true;
        wantListen = false;
        submitAfterStop = false;
        setListening(false);
        setMicErrorVisual(true);
        resetPlaceholder();
        append(micErrorMessage(code), 'bot');
      });

      recognition.addEventListener('end', () => {
        micStarting = false;
        clearRestartTimer();

        if (wantListen && !fatalMicError) {
          emptyRestarts += 1;
          if (emptyRestarts > 8) {
            wantListen = false;
            setMicErrorVisual(true);
            append(micErrorMessage('no-speech'), 'bot');
            finishAfterStop();
            return;
          }
          // Silence ended the session: restart, guarded against loops.
          restartTimer = window.setTimeout(() => {
            restartTimer = 0;
            if (!wantListen || fatalMicError) {
              finishAfterStop();
              return;
            }
            startRecognitionSafe();
          }, 260);
          return;
        }

        finishAfterStop();
      });

      micBtn.addEventListener('click', async (event) => {
        event.preventDefault();
        event.stopPropagation();

        if (listening || micStarting || wantListen) {
          // Secondo click: stop e invia il testo accumulato.
          submitAfterStop = true;
          wantListen = false;
          clearRestartTimer();
          try { recognition.stop(); } catch (_) {
            try { recognition.abort(); } catch (__) {}
            finishAfterStop();
          }
          return;
        }

        const input = messageInput();
        draftBase = input ? input.value.trim() : '';
        fatalMicError = false;
        emptyRestarts = 0;
        submitAfterStop = false;
        setMicErrorVisual(false);
        if (input) input.placeholder = 'Attendo il microfono…';
        micStarting = true;
        wantListen = true;

        try {
          await ensureMicPermission();
          startRecognitionSafe();
        } catch (err) {
          wantListen = false;
          micStarting = false;
          setListening(false);
          setMicErrorVisual(true);
          resetPlaceholder();
          const name = String(err?.name || '');
          if (name === 'InsecureContextError' || String(err?.message || '') === 'insecure') {
            append('La dettatura funziona solo su connessione sicura (HTTPS).', 'bot');
          } else if (name === 'NotAllowedError' || name === 'SecurityError') {
            append(micErrorMessage('not-allowed'), 'bot');
          } else if (name === 'NotFoundError' || name === 'OverconstrainedError') {
            append(micErrorMessage('audio-capture'), 'bot');
          } else {
            append('Microfono non disponibile. Riprova o digita il messaggio.', 'bot');
          }
        }
      });

      const teardownMic = () => {
        wantListen = false;
        submitAfterStop = false;
        clearRestartTimer();
        if (recognition) {
          try { recognition.abort(); } catch (_) {
            try { recognition.stop(); } catch (__) {}
          }
        }
        setListening(false);
      };

      window.addEventListener('pagehide', teardownMic);
      document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'hidden') teardownMic();
      });
    }
  }

  openBtn.addEventListener('click', () => setOpen(!isOpen()));
  if (closeBtn instanceof HTMLElement) {
    closeBtn.addEventListener('click', () => setOpen(false));
  }

  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && isOpen()) setOpen(false);
  });

  document.addEventListener('pointerdown', (event) => {
    if (!isOpen() || listening || micStarting || wantListen) return;
    const target = event.target;
    if (!(target instanceof Node)) return;
    if (dock.contains(target)) return;
    setOpen(false);
  });

  const historyPayload = () => {
    const bubbles = Array.from(chat.querySelectorAll('.ai-bubble'));
    // Exclude the message just appended (last user bubble): it goes in `message`.
    const prior = bubbles.slice(0, Math.max(0, bubbles.length - 1));
    const rows = [];
    prior.forEach((el) => {
      const text = String(el.dataset.raw || el.textContent || '').trim();
      if (!text) return;
      rows.push({
        role: el.classList.contains('is-user') ? 'user' : 'assistant',
        content: text.slice(0, 2000),
      });
    });
    return rows.slice(-12);
  };

  const clearConfirmBars = () => {
    chat.querySelectorAll('[data-ai-confirm]').forEach((el) => el.remove());
  };

  const showConfirmBar = (pendingActions) => {
    clearConfirmBars();
    if (!Array.isArray(pendingActions) || pendingActions.length === 0) return;
    const bar = document.createElement('div');
    bar.className = 'ai-confirm';
    bar.setAttribute('data-ai-confirm', '');
    const yes = document.createElement('button');
    yes.type = 'button';
    yes.className = 'btn btn-primary btn-sm';
    yes.textContent = 'Conferma';
    const no = document.createElement('button');
    no.type = 'button';
    no.className = 'btn btn-ghost btn-sm';
    no.textContent = 'Annulla';
    yes.addEventListener('click', async () => {
      clearConfirmBars();
      append('Confermo.', 'user');
      const token = form.querySelector('input[name="_csrf"]');
      const body = new FormData();
      body.set('confirm_actions', JSON.stringify(pendingActions));
      if (token instanceof HTMLInputElement) body.set('_csrf', token.value);
      try {
        const res = await fetch('/app/assistente', { method: 'POST', body, credentials: 'same-origin' });
        const data = await res.json();
        if (data && data.limit) {
          append((data.error) || 'Hai raggiunto il limite giornaliero. Riprova più tardi.', 'bot');
        } else {
          append((data && (data.reply || data.error)) || 'Nessuna risposta.', 'bot');
          if (data && data.ok && data.refresh) {
            window.setTimeout(() => { window.location.reload(); }, 700);
          }
        }
      } catch (_) {
        append('Connessione non riuscita. Riprova.', 'bot');
      }
    });
    no.addEventListener('click', () => {
      clearConfirmBars();
      append('Ok, non salvo nulla.', 'bot');
    });
    bar.appendChild(yes);
    bar.appendChild(no);
    chat.appendChild(bar);
    chat.scrollTop = chat.scrollHeight;
  };

  form.addEventListener('submit', async (event) => {
    event.preventDefault();
    stopListening(true);
    clearConfirmBars();
    const input = messageInput();
    if (!input) return;
    const message = input.value.trim();
    if (!message) return;
    append(message, 'user');
    input.value = '';
    input.placeholder = defaultPlaceholder;
    const token = form.querySelector('input[name="_csrf"]');
    const body = new FormData();
    body.set('message', message);
    body.set('history', JSON.stringify(historyPayload()));
    if (token instanceof HTMLInputElement) body.set('_csrf', token.value);
    try {
      const res = await fetch('/app/assistente', { method: 'POST', body, credentials: 'same-origin' });
      const data = await res.json();
      if (data && data.limit) {
        append((data.error) || 'Hai raggiunto il limite giornaliero. Riprova più tardi.', 'bot');
      } else {
        append((data && (data.reply || data.error)) || 'Nessuna risposta.', 'bot');
        if (data && data.needs_confirm && Array.isArray(data.pending_actions)) {
          showConfirmBar(data.pending_actions);
        }
        if (data && data.ok && data.refresh) {
          window.setTimeout(() => { window.location.reload(); }, 700);
        }
      }
    } catch (_) {
      append('Connessione non riuscita. Riprova.', 'bot');
    }
  });
})();

(function initAssetListPanels() {
  const openDetails = (selector, focusSelector) => {
    const details = document.querySelector(selector);
    if (!(details instanceof HTMLDetailsElement)) return;
    details.open = true;
    details.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    if (!focusSelector) return;
    const focusEl = details.querySelector(focusSelector);
    if (focusEl instanceof HTMLElement) focusEl.focus();
  };

  document.querySelectorAll('[data-asset-toggle]').forEach((btn) => {
    btn.addEventListener('click', () => {
      const id = btn.getAttribute('data-asset-toggle');
      if (!id) return;
      openDetails('[data-asset-details="' + id + '"]', 'input[name="title"], select[name="share_mode"]');
    });
  });

  document.querySelectorAll('[data-asset-move-toggle]').forEach((btn) => {
    btn.addEventListener('click', () => {
      const id = btn.getAttribute('data-asset-move-toggle');
      if (!id) return;
      openDetails('[data-asset-move="' + id + '"]', 'select[name="folder_id"]');
    });
  });

  document.querySelectorAll('[data-asset-move-cancel]').forEach((btn) => {
    btn.addEventListener('click', () => {
      const id = btn.getAttribute('data-asset-move-cancel');
      if (!id) return;
      const details = document.querySelector('[data-asset-move="' + id + '"]');
      if (details instanceof HTMLDetailsElement) details.open = false;
    });
  });

  document.querySelectorAll('[data-folder-toggle]').forEach((btn) => {
    btn.addEventListener('click', () => {
      const id = btn.getAttribute('data-folder-toggle');
      if (!id) return;
      openDetails('[data-folder-details="' + id + '"]', 'input[name="name"]');
    });
  });
})();

(function initAssetBulkSelection() {
  document.querySelectorAll('[data-asset-bulk]').forEach((form) => {
    if (!(form instanceof HTMLFormElement)) return;
    const formId = form.id || '';
    const picks = () => Array.from(document.querySelectorAll('[data-asset-pick]')).filter((el) => (
      el instanceof HTMLInputElement && (formId === '' || el.getAttribute('form') === formId)
    ));
    const toolbar = form.querySelector('.asset-bulk-toolbar');
    const bar = form.querySelector('[data-asset-bulk-bar]');
    const selectAll = form.querySelector('[data-asset-select-all]');
    const countOut = form.querySelector('[data-asset-bulk-count]');
    const deleteBtn = form.querySelector('[data-asset-bulk-delete]');
    const moveBtn = form.querySelector('[data-asset-bulk-move]');
    const clearBtn = form.querySelector('[data-asset-bulk-clear]');
    const deleteOne = form.getAttribute('data-asset-bulk-delete-one') || 'Eliminare 1 elemento selezionato?';
    const deleteManyPrefix = form.getAttribute('data-asset-bulk-delete-many-prefix') || 'Eliminare ';
    const deleteManySuffix = form.getAttribute('data-asset-bulk-delete-many-suffix') || ' elementi selezionati?';

    const refresh = () => {
      const all = picks();
      const selected = all.filter((pick) => pick.checked);
      const count = selected.length;
      if (toolbar instanceof HTMLElement) {
        toolbar.hidden = all.length === 0;
      }
      if (bar instanceof HTMLElement) {
        bar.hidden = count === 0;
      }
      if (countOut instanceof HTMLElement) {
        countOut.textContent = count === 1 ? '1 selezionato' : (count + ' selezionati');
      }
      if (selectAll instanceof HTMLInputElement) {
        selectAll.checked = all.length > 0 && selected.length === all.length;
        selectAll.indeterminate = selected.length > 0 && selected.length < all.length;
        selectAll.disabled = all.length === 0;
      }
      if (deleteBtn instanceof HTMLButtonElement) {
        deleteBtn.disabled = count === 0;
        if (count === 0) {
          deleteBtn.setAttribute('data-confirm', 'Seleziona almeno un elemento da eliminare.');
        } else if (count === 1) {
          deleteBtn.setAttribute('data-confirm', deleteOne);
        } else {
          deleteBtn.setAttribute('data-confirm', deleteManyPrefix + count + deleteManySuffix);
        }
      }
      if (moveBtn instanceof HTMLButtonElement) {
        moveBtn.disabled = count === 0;
      }
    };

    selectAll?.addEventListener('click', (event) => {
      // Evita che il click sul label/checkbox venga intercettato dal form in modi strani.
      event.stopPropagation();
    });
    selectAll?.addEventListener('change', () => {
      if (!(selectAll instanceof HTMLInputElement)) return;
      const checked = selectAll.checked;
      picks().forEach((pick) => {
        pick.checked = checked;
      });
      refresh();
    });
    clearBtn?.addEventListener('click', () => {
      picks().forEach((pick) => {
        pick.checked = false;
      });
      refresh();
    });
    picks().forEach((pick) => pick.addEventListener('change', refresh));
    form.addEventListener('submit', (event) => {
      const submitter = event.submitter;
      if (!(submitter instanceof HTMLButtonElement)) return;
      if (submitter.name !== 'azione') return;
      const selected = picks().filter((pick) => pick.checked);
      if (selected.length === 0) {
        event.preventDefault();
        window.alert('Seleziona almeno un elemento.');
        return;
      }
      if (submitter.value === 'sposta') {
        const folder = form.querySelector('[data-asset-bulk-folder]');
        const label = folder instanceof HTMLSelectElement
          ? (folder.options[folder.selectedIndex]?.text || 'Radice')
          : 'Radice';
        if (!window.confirm('Spostare ' + selected.length + (selected.length === 1 ? ' elemento' : ' elementi') + ' in «' + label + '»?')) {
          event.preventDefault();
        }
      }
    });
    refresh();
  });
})();

(function initAssetFolderJump() {
  document.querySelectorAll('[data-asset-folder-jump]').forEach((select) => {
    if (!(select instanceof HTMLSelectElement)) return;
    select.addEventListener('change', () => {
      const form = select.form;
      if (form instanceof HTMLFormElement) form.submit();
    });
  });
})();

(function initAssetDestBanner() {
  const labelEl = document.querySelector('[data-asset-dest-label]');
  const sync = (select) => {
    if (!(select instanceof HTMLSelectElement) || !(labelEl instanceof HTMLElement)) return;
    const option = select.options[select.selectedIndex];
    const label = option ? String(option.textContent || '').replace(/^[—\-\s]+/, '').trim() : 'Radice';
    labelEl.textContent = label !== '' ? label : 'Radice';
  };
  const folderSelect = document.querySelector('#asset-folder, #folder-parent');
  if (folderSelect instanceof HTMLSelectElement) {
    folderSelect.addEventListener('change', () => sync(folderSelect));
  }
})();

(function initBizHeroMeta() {
  const root = document.querySelector('[data-biz-hero-meta]');
  if (!(root instanceof HTMLElement)) return;

  const clockEl = root.querySelector('[data-biz-clock]');
  const dateEl = root.querySelector('[data-biz-date]');
  const placeEl = root.querySelector('[data-biz-place]');
  const weatherWrap = root.querySelector('[data-biz-weather]');
  const weatherIconEl = root.querySelector('[data-biz-weather-icon]');
  const weatherTempEl = root.querySelector('[data-biz-weather-temp]');
  const weatherToggle = root.querySelector('[data-biz-weather-toggle]');
  const weatherPanel = root.querySelector('[data-biz-weather-panel]');
  const weatherPanelBody = root.querySelector('[data-biz-weather-panel-body]');

  const CACHE_KEY = 'bizplan.hero.local.v1';
  const CACHE_TTL_MS = 20 * 60 * 1000;
  const UNAVAILABLE = 'Posizione non disponibile';
  const FORECAST_UNAVAILABLE = 'Previsioni non disponibili';
  const WEEKDAY_IT = ['Dom', 'Lun', 'Mar', 'Mer', 'Gio', 'Ven', 'Sab'];
  const HOURLY_LIMIT = 12;
  const DAILY_LIMIT = 7;

  let latestWeather = null;
  let lastCoords = null;
  let panelOpen = false;

  const weatherIcons = {
    sun: '<svg class="biz-weather-icon" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="4.1" fill="#ffc44d" stroke="#f08a1a" stroke-width="1.2"/><g stroke="#f5a524" stroke-width="1.85" stroke-linecap="round"><path d="M12 2.6v2.4M12 19v2.4M2.6 12h2.4M19 12h2.4M5.2 5.2l1.7 1.7M17.1 17.1l1.7 1.7M18.8 5.2l-1.7 1.7M6.9 17.1l-1.7 1.7"/></g></svg>',
    moon: '<svg class="biz-weather-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M15.8 3.8a7.4 7.4 0 1 0 4.4 12.8A6.3 6.3 0 0 1 15.8 3.8z" fill="#ffe9a8" stroke="#e6c46a" stroke-width="1.15" stroke-linejoin="round"/></svg>',
    cloud: '<svg class="biz-weather-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M7.2 17.6h10.6a3.5 3.5 0 0 0 .35-6.95 5.15 5.15 0 0 0-9.8-1.35A3.75 3.75 0 0 0 7.2 17.6z" fill="#b9cce3" stroke="#5f7c9b" stroke-width="1.25" stroke-linejoin="round"/></svg>',
    'cloud-sun': '<svg class="biz-weather-icon" viewBox="0 0 24 24" aria-hidden="true"><circle cx="8" cy="7.6" r="2.55" fill="#ffc44d" stroke="#f08a1a" stroke-width="1"/><g stroke="#f5a524" stroke-width="1.55" stroke-linecap="round"><path d="M8 3.4v1.35M8 10.45v1.35M3.4 7.6h1.35M11.25 7.6h1.35M4.85 4.45l.95.95M10.2 9.8l.95.95M11.15 4.45l-.95.95M5.8 9.8l-.95.95"/></g><path d="M8.9 18h9.2a3.05 3.05 0 0 0 .3-6.05 4.35 4.35 0 0 0-8.2-1.05A3.25 3.25 0 0 0 8.9 18z" fill="#c4d6ec" stroke="#5f7c9b" stroke-width="1.2" stroke-linejoin="round"/></svg>',
    'cloud-moon': '<svg class="biz-weather-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M10.4 4.2a4.4 4.4 0 1 0 2.5 7.6A3.7 3.7 0 0 1 10.4 4.2z" fill="#ffe9a8" stroke="#e6c46a" stroke-width="1" stroke-linejoin="round"/><path d="M8.9 18.2h9.2a3.05 3.05 0 0 0 .3-6.05 4.35 4.35 0 0 0-8.2-1.05A3.25 3.25 0 0 0 8.9 18.2z" fill="#c4d6ec" stroke="#5f7c9b" stroke-width="1.2" stroke-linejoin="round"/></svg>',
    'cloud-rain': '<svg class="biz-weather-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M7.2 14.2h10.6a3.5 3.5 0 0 0 .35-6.95 5.15 5.15 0 0 0-9.8-1.35A3.75 3.75 0 0 0 7.2 14.2z" fill="#a9c0dc" stroke="#4f6f91" stroke-width="1.2" stroke-linejoin="round"/><g stroke="#2f7fd4" stroke-width="1.95" stroke-linecap="round"><path d="M9.1 16.6 8.1 19.4M12.2 16.6 11.2 19.4M15.3 16.6 14.3 19.4"/></g></svg>',
    'cloud-snow': '<svg class="biz-weather-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M7.2 14h10.6a3.5 3.5 0 0 0 .35-6.95 5.15 5.15 0 0 0-9.8-1.35A3.75 3.75 0 0 0 7.2 14z" fill="#cfe6fa" stroke="#6a9ec4" stroke-width="1.2" stroke-linejoin="round"/><g fill="#7ebce8"><circle cx="9.2" cy="17" r="1.05"/><circle cx="12.2" cy="18.35" r="1.05"/><circle cx="15.1" cy="17" r="1.05"/><circle cx="10.7" cy="20.2" r="0.85"/><circle cx="13.8" cy="20.35" r="0.85"/></g></svg>',
    'cloud-fog': '<svg class="biz-weather-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M7.2 13.2h10.6a3.5 3.5 0 0 0 .35-6.95 5.15 5.15 0 0 0-9.8-1.35A3.75 3.75 0 0 0 7.2 13.2z" fill="#c4c9cf" stroke="#7e8791" stroke-width="1.2" stroke-linejoin="round"/><g stroke="#8f98a1" stroke-width="1.75" stroke-linecap="round"><path d="M6.2 16.1h11.6M7.6 18.7h9"/></g></svg>',
    'cloud-bolt': '<svg class="biz-weather-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M7.2 13.8h10.6a3.5 3.5 0 0 0 .35-6.95 5.15 5.15 0 0 0-9.8-1.35A3.75 3.75 0 0 0 7.2 13.8z" fill="#9aadc4" stroke="#4a607a" stroke-width="1.2" stroke-linejoin="round"/><path d="m12.3 12.6-2.55 4.9h2.85L11.1 21.2z" fill="#ffd24a" stroke="#e09a12" stroke-width="0.9" stroke-linejoin="round"/></svg>',
  };

  const pad2 = (n) => String(n).padStart(2, '0');

  const tickClock = () => {
    const now = new Date();
    const hhmmss = pad2(now.getHours()) + ':' + pad2(now.getMinutes()) + ':' + pad2(now.getSeconds());
    if (clockEl instanceof HTMLElement) {
      clockEl.textContent = hhmmss;
      if (clockEl instanceof HTMLTimeElement) {
        clockEl.dateTime = now.toISOString();
      }
    }
    if (dateEl instanceof HTMLElement) {
      dateEl.textContent = now.toLocaleDateString('it-IT', {
        weekday: 'short',
        day: 'numeric',
        month: 'short',
      });
    }
  };
  tickClock();
  window.setInterval(tickClock, 1000);

  const setPlace = (text, loading) => {
    if (!(placeEl instanceof HTMLElement)) return;
    placeEl.textContent = text;
    placeEl.classList.toggle('is-loading', !!loading);
  };

  const weatherIconForCode = (code, isNight) => {
    const n = Number(code);
    if (!Number.isFinite(n)) return isNight ? 'moon' : 'cloud';
    if (n === 0) return isNight ? 'moon' : 'sun';
    if (n >= 1 && n <= 3) return isNight ? 'cloud-moon' : 'cloud-sun';
    if (n === 45 || n === 48) return 'cloud-fog';
    if ((n >= 51 && n <= 67) || (n >= 80 && n <= 82)) return 'cloud-rain';
    if ((n >= 71 && n <= 77) || (n >= 85 && n <= 86)) return 'cloud-snow';
    if (n >= 95) return 'cloud-bolt';
    return isNight ? 'cloud-moon' : 'cloud';
  };

  const iconHtml = (code, isNight) => weatherIcons[weatherIconForCode(code, isNight)] || weatherIcons.cloud;

  const formatTemp = (value) => {
    const n = Number(value);
    if (!Number.isFinite(n)) return '—°';
    return Math.round(n) + '°';
  };

  const formatPrecip = (value) => {
    const n = Number(value);
    if (!Number.isFinite(n)) return '—';
    return Math.round(n) + '%';
  };

  const weekdayLabel = (isoDate) => {
    const d = new Date(String(isoDate) + 'T12:00:00');
    if (Number.isNaN(d.getTime())) return '—';
    return WEEKDAY_IT[d.getDay()] || '—';
  };

  const hourLabel = (iso) => {
    const d = new Date(iso);
    if (Number.isNaN(d.getTime())) return '--:--';
    return pad2(d.getHours()) + ':00';
  };

  const normalizeDaily = (daily) => {
    if (!daily || !Array.isArray(daily.time)) return [];
    const out = [];
    const len = Math.min(DAILY_LIMIT, daily.time.length);
    for (let i = 0; i < len; i += 1) {
      out.push({
        date: String(daily.time[i] || ''),
        code: Number(daily.weather_code && daily.weather_code[i]),
        tMax: Number(daily.temperature_2m_max && daily.temperature_2m_max[i]),
        tMin: Number(daily.temperature_2m_min && daily.temperature_2m_min[i]),
        precip: Number(daily.precipitation_probability_max && daily.precipitation_probability_max[i]),
      });
    }
    return out;
  };

  const normalizeHourly = (hourly) => {
    if (!hourly || !Array.isArray(hourly.time)) return [];
    const now = Date.now() - 30 * 60 * 1000;
    const out = [];
    for (let i = 0; i < hourly.time.length && out.length < HOURLY_LIMIT; i += 1) {
      const time = String(hourly.time[i] || '');
      const ts = new Date(time).getTime();
      if (!Number.isFinite(ts) || ts < now) continue;
      out.push({
        time,
        temp: Number(hourly.temperature_2m && hourly.temperature_2m[i]),
        code: Number(hourly.weather_code && hourly.weather_code[i]),
        precip: Number(hourly.precipitation_probability && hourly.precipitation_probability[i]),
        isNight: Number(hourly.is_day && hourly.is_day[i]) === 0,
      });
    }
    return out;
  };

  const setPanelOpen = (open) => {
    panelOpen = !!open;
    if (!(weatherPanel instanceof HTMLElement) || !(weatherToggle instanceof HTMLElement)) return;
    if (panelOpen) {
      weatherPanel.removeAttribute('hidden');
      weatherToggle.setAttribute('aria-expanded', 'true');
      weatherWrap && weatherWrap.classList.add('is-panel-open');
    } else {
      weatherPanel.setAttribute('hidden', '');
      weatherToggle.setAttribute('aria-expanded', 'false');
      weatherWrap && weatherWrap.classList.remove('is-panel-open');
    }
  };

  const renderPanelStatus = (message) => {
    if (!(weatherPanelBody instanceof HTMLElement)) return;
    weatherPanelBody.innerHTML = '<p class="biz-weather-panel-status">' + message + '</p>';
  };

  const renderForecastPanel = (payload) => {
    if (!(weatherPanelBody instanceof HTMLElement)) return;
    if (!payload || typeof payload.temp !== 'number' || !Number.isFinite(payload.temp)) {
      renderPanelStatus(FORECAST_UNAVAILABLE);
      return;
    }
    const daily = Array.isArray(payload.daily) ? payload.daily : [];
    const hourly = Array.isArray(payload.hourly) ? payload.hourly : [];
    if (daily.length === 0 && hourly.length === 0) {
      renderPanelStatus(FORECAST_UNAVAILABLE + '. Riprova più tardi.');
      return;
    }

    let html = '<div class="biz-weather-panel-now">';
    html += '<div class="biz-weather-panel-now-ico" aria-hidden="true">' + iconHtml(payload.code, !!payload.isNight) + '</div>';
    html += '<div class="biz-weather-panel-now-copy">';
    html += '<p class="biz-weather-panel-now-temp">' + formatTemp(payload.temp) + '</p>';
    html += '<p class="biz-weather-panel-now-label">Ora</p>';
    html += '</div></div>';

    if (hourly.length > 0) {
      html += '<div class="biz-weather-panel-section">';
      html += '<p class="biz-weather-panel-heading">Prossime ore</p>';
      html += '<ul class="biz-weather-hourly" role="list">';
      hourly.forEach((row) => {
        html += '<li class="biz-weather-hourly-item">';
        html += '<span class="biz-weather-hourly-time">' + hourLabel(row.time) + '</span>';
        html += '<span class="biz-weather-hourly-ico" aria-hidden="true">' + iconHtml(row.code, !!row.isNight) + '</span>';
        html += '<span class="biz-weather-hourly-temp">' + formatTemp(row.temp) + '</span>';
        html += '<span class="biz-weather-hourly-precip">' + formatPrecip(row.precip) + '</span>';
        html += '</li>';
      });
      html += '</ul></div>';
    }

    if (daily.length > 0) {
      html += '<div class="biz-weather-panel-section">';
      html += '<p class="biz-weather-panel-heading">Prossimi giorni</p>';
      html += '<ul class="biz-weather-daily" role="list">';
      daily.forEach((row, index) => {
        const dayName = index === 0 ? 'Oggi' : weekdayLabel(row.date);
        html += '<li class="biz-weather-daily-item">';
        html += '<span class="biz-weather-daily-day">' + dayName + '</span>';
        html += '<span class="biz-weather-daily-ico" aria-hidden="true">' + iconHtml(row.code, false) + '</span>';
        html += '<span class="biz-weather-daily-temps"><span class="biz-weather-daily-max">' + formatTemp(row.tMax) + '</span> <span class="biz-weather-daily-min">' + formatTemp(row.tMin) + '</span></span>';
        html += '<span class="biz-weather-daily-precip" title="Probabilità precipitazioni">' + formatPrecip(row.precip) + '</span>';
        html += '</li>';
      });
      html += '</ul></div>';
    }

    weatherPanelBody.innerHTML = html;
  };

  const applyWeather = (payload) => {
    if (!(weatherWrap instanceof HTMLElement) || !(weatherTempEl instanceof HTMLElement) || !(weatherIconEl instanceof HTMLElement)) {
      return;
    }
    if (!payload || typeof payload.temp !== 'number' || !Number.isFinite(payload.temp)) {
      weatherWrap.classList.add('is-empty');
      weatherWrap.setAttribute('aria-hidden', 'true');
      weatherTempEl.textContent = '—°';
      latestWeather = null;
      if (weatherToggle instanceof HTMLButtonElement) {
        weatherToggle.disabled = true;
      }
      setPanelOpen(false);
      return;
    }
    latestWeather = payload;
    const iconKey = weatherIconForCode(payload.code, !!payload.isNight);
    weatherIconEl.innerHTML = weatherIcons[iconKey] || weatherIcons.cloud;
    weatherTempEl.textContent = Math.round(payload.temp) + '°';
    weatherWrap.classList.remove('is-empty');
    weatherWrap.removeAttribute('aria-hidden');
    if (weatherToggle instanceof HTMLButtonElement) {
      weatherToggle.disabled = false;
    }
    if (panelOpen) {
      renderForecastPanel(payload);
    }
  };

  const readCache = () => {
    try {
      const raw = window.localStorage.getItem(CACHE_KEY);
      if (!raw) return null;
      const parsed = JSON.parse(raw);
      if (!parsed || typeof parsed !== 'object') return null;
      if (typeof parsed.savedAt !== 'number' || (Date.now() - parsed.savedAt) > CACHE_TTL_MS) return null;
      return parsed;
    } catch (err) {
      return null;
    }
  };

  const writeCache = (data) => {
    try {
      window.localStorage.setItem(CACHE_KEY, JSON.stringify({
        savedAt: Date.now(),
        city: data.city || '',
        temp: data.temp,
        code: data.code,
        isNight: !!data.isNight,
        lat: data.lat,
        lon: data.lon,
        daily: Array.isArray(data.daily) ? data.daily : [],
        hourly: Array.isArray(data.hourly) ? data.hourly : [],
      }));
    } catch (err) {
      // ignore quota / private mode
    }
  };

  const fetchJson = async (url) => {
    const res = await fetch(url, { credentials: 'omit', cache: 'no-store' });
    if (!res.ok) throw new Error('http ' + res.status);
    return res.json();
  };

  const cityFromBigData = (data) => {
    if (!data || typeof data !== 'object') return '';
    return String(data.city || data.locality || data.principalSubdivision || '').trim();
  };

  const loadWeather = async (lat, lon) => {
    const url = 'https://api.open-meteo.com/v1/forecast?latitude=' + encodeURIComponent(String(lat))
      + '&longitude=' + encodeURIComponent(String(lon))
      + '&current=temperature_2m,weather_code,is_day'
      + '&hourly=temperature_2m,weather_code,precipitation_probability,is_day'
      + '&daily=weather_code,temperature_2m_max,temperature_2m_min,precipitation_probability_max'
      + '&forecast_days=' + DAILY_LIMIT
      + '&timezone=auto';
    const data = await fetchJson(url);
    const current = data && data.current ? data.current : null;
    if (!current) return null;
    const temp = Number(current.temperature_2m);
    const code = Number(current.weather_code);
    const isNight = Number(current.is_day) === 0;
    if (!Number.isFinite(temp)) return null;
    return {
      temp,
      code,
      isNight,
      lat: Number(lat),
      lon: Number(lon),
      daily: normalizeDaily(data.daily),
      hourly: normalizeHourly(data.hourly),
    };
  };

  const reverseCity = async (lat, lon) => {
    try {
      const url = 'https://api.bigdatacloud.net/data/reverse-geocode-client?latitude='
        + encodeURIComponent(String(lat))
        + '&longitude=' + encodeURIComponent(String(lon))
        + '&localityLanguage=it';
      return cityFromBigData(await fetchJson(url));
    } catch (err) {
      try {
        const url = 'https://nominatim.openstreetmap.org/reverse?format=jsonv2&lat='
          + encodeURIComponent(String(lat))
          + '&lon=' + encodeURIComponent(String(lon))
          + '&accept-language=it';
        const data = await fetchJson(url);
        const addr = data && data.address ? data.address : {};
        return String(addr.city || addr.town || addr.village || addr.municipality || addr.county || '').trim();
      } catch (err2) {
        return '';
      }
    }
  };

  const fromIpFallback = async () => {
    const data = await fetchJson('https://api.bigdatacloud.net/data/reverse-geocode-client?localityLanguage=it');
    const city = cityFromBigData(data);
    const lat = Number(data.latitude);
    const lon = Number(data.longitude);
    let weather = null;
    if (Number.isFinite(lat) && Number.isFinite(lon)) {
      weather = await loadWeather(lat, lon);
    }
    return { city, weather, lat, lon };
  };

  const getBrowserPosition = () => new Promise((resolve, reject) => {
    if (!navigator.geolocation) {
      reject(new Error('unsupported'));
      return;
    }
    navigator.geolocation.getCurrentPosition(resolve, reject, {
      enableHighAccuracy: false,
      timeout: 8000,
      maximumAge: 10 * 60 * 1000,
    });
  });

  const openForecastPanel = async () => {
    if (!(weatherPanel instanceof HTMLElement)) return;
    setPanelOpen(true);
    if (latestWeather && (latestWeather.daily || []).length > 0) {
      renderForecastPanel(latestWeather);
      return;
    }
    renderPanelStatus('Caricamento previsioni…');
    const coords = lastCoords
      || (latestWeather && Number.isFinite(latestWeather.lat) && Number.isFinite(latestWeather.lon)
        ? { lat: latestWeather.lat, lon: latestWeather.lon }
        : null);
    if (!coords || !navigator.onLine) {
      renderPanelStatus(navigator.onLine ? FORECAST_UNAVAILABLE : 'Sei offline. ' + FORECAST_UNAVAILABLE + '.');
      return;
    }
    try {
      const weather = await loadWeather(coords.lat, coords.lon);
      if (weather) {
        applyWeather(weather);
        renderForecastPanel(weather);
        const cachedCity = (placeEl instanceof HTMLElement) ? placeEl.textContent : '';
        writeCache({
          city: cachedCity && cachedCity !== UNAVAILABLE ? cachedCity : '',
          temp: weather.temp,
          code: weather.code,
          isNight: weather.isNight,
          lat: weather.lat,
          lon: weather.lon,
          daily: weather.daily,
          hourly: weather.hourly,
        });
      } else {
        renderPanelStatus(FORECAST_UNAVAILABLE);
      }
    } catch (err) {
      renderPanelStatus(FORECAST_UNAVAILABLE + '. Controlla la connessione.');
    }
  };

  if (weatherToggle instanceof HTMLElement) {
    weatherToggle.addEventListener('click', (event) => {
      event.preventDefault();
      event.stopPropagation();
      if (panelOpen) {
        setPanelOpen(false);
        return;
      }
      openForecastPanel();
    });
  }

  document.addEventListener('pointerdown', (event) => {
    if (!panelOpen || !(weatherWrap instanceof HTMLElement)) return;
    const target = event.target;
    if (target instanceof Node && weatherWrap.contains(target)) return;
    setPanelOpen(false);
  });

  document.addEventListener('keydown', (event) => {
    if (!panelOpen) return;
    if (event.key === 'Escape') {
      event.preventDefault();
      setPanelOpen(false);
      if (weatherToggle instanceof HTMLElement) weatherToggle.focus();
    }
  });

  const cached = readCache();
  if (cached) {
    if (cached.city) setPlace(cached.city, false);
    else setPlace(UNAVAILABLE, false);
    if (Number.isFinite(Number(cached.lat)) && Number.isFinite(Number(cached.lon))) {
      lastCoords = { lat: Number(cached.lat), lon: Number(cached.lon) };
    }
    applyWeather({
      temp: cached.temp,
      code: cached.code,
      isNight: !!cached.isNight,
      lat: cached.lat,
      lon: cached.lon,
      daily: Array.isArray(cached.daily) ? cached.daily : [],
      hourly: Array.isArray(cached.hourly) ? cached.hourly : [],
    });
  }

  (async () => {
    try {
      let city = '';
      let weather = null;
      let lat = null;
      let lon = null;
      try {
        const pos = await getBrowserPosition();
        lat = pos.coords.latitude;
        lon = pos.coords.longitude;
        lastCoords = { lat, lon };
        city = await reverseCity(lat, lon);
        weather = await loadWeather(lat, lon);
      } catch (geoErr) {
        const fallback = await fromIpFallback();
        city = fallback.city || '';
        weather = fallback.weather;
        if (Number.isFinite(fallback.lat) && Number.isFinite(fallback.lon)) {
          lastCoords = { lat: fallback.lat, lon: fallback.lon };
          lat = fallback.lat;
          lon = fallback.lon;
        }
      }
      if (city) setPlace(city, false);
      else setPlace(UNAVAILABLE, false);
      if (weather) applyWeather(weather);
      else if (!cached) applyWeather(null);
      writeCache({
        city,
        temp: weather ? weather.temp : (cached && typeof cached.temp === 'number' ? cached.temp : null),
        code: weather ? weather.code : (cached ? cached.code : null),
        isNight: weather ? weather.isNight : !!(cached && cached.isNight),
        lat: weather && Number.isFinite(weather.lat) ? weather.lat : lat,
        lon: weather && Number.isFinite(weather.lon) ? weather.lon : lon,
        daily: weather ? weather.daily : (cached && Array.isArray(cached.daily) ? cached.daily : []),
        hourly: weather ? weather.hourly : (cached && Array.isArray(cached.hourly) ? cached.hourly : []),
      });
    } catch (err) {
      if (!cached || !cached.city) setPlace(UNAVAILABLE, false);
      if (!cached) applyWeather(null);
    }
  })();
})();

(function initEverythingSearch() {
  const roots = document.querySelectorAll('[data-everything-search]');
  if (!roots.length) return;

  const isTypingTarget = (el) => {
    if (!(el instanceof Element)) return false;
    const tag = el.tagName;
    if (tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT') return true;
    return el.isContentEditable;
  };

  roots.forEach((root) => {
    if (!(root instanceof HTMLElement)) return;
    const toggle = root.querySelector('[data-everything-toggle]');
    const panel = root.querySelector('[data-everything-panel]');
    const input = root.querySelector('[data-everything-input]');
    if (!(toggle instanceof HTMLElement) || !(panel instanceof HTMLElement)) return;

    let open = false;

    const setOpen = (next) => {
      open = !!next;
      if (open) {
        panel.removeAttribute('hidden');
        root.classList.add('is-open');
        toggle.setAttribute('aria-expanded', 'true');
        window.setTimeout(() => {
          if (input instanceof HTMLInputElement) {
            input.focus();
            input.select();
          }
        }, 0);
      } else {
        panel.setAttribute('hidden', '');
        root.classList.remove('is-open');
        toggle.setAttribute('aria-expanded', 'false');
      }
    };

    toggle.addEventListener('click', (event) => {
      event.preventDefault();
      setOpen(!open);
    });

    document.addEventListener('click', (event) => {
      if (!open) return;
      const target = event.target;
      if (target instanceof Node && root.contains(target)) return;
      setOpen(false);
    });

    document.addEventListener('keydown', (event) => {
      if (!open) return;
      if (event.key === 'Escape') {
        event.preventDefault();
        setOpen(false);
        toggle.focus();
      }
    });
  });

  document.addEventListener('keydown', (event) => {
    if (event.key !== '/' || event.ctrlKey || event.metaKey || event.altKey) return;
    if (isTypingTarget(event.target)) return;
    const root = document.querySelector('[data-everything-search]');
    if (!(root instanceof HTMLElement)) return;
    const toggle = root.querySelector('[data-everything-toggle]');
    const panel = root.querySelector('[data-everything-panel]');
    if (!(toggle instanceof HTMLElement) || !(panel instanceof HTMLElement)) return;
    event.preventDefault();
    panel.removeAttribute('hidden');
    root.classList.add('is-open');
    toggle.setAttribute('aria-expanded', 'true');
    const input = root.querySelector('[data-everything-input]');
    if (input instanceof HTMLInputElement) {
      input.focus();
      input.select();
    }
  });
})();

(function initShiftColleagueDialog() {
  const dialog = document.getElementById('shift-colleague-dialog');
  if (!(dialog instanceof HTMLDialogElement)) return;
  const form = document.getElementById('shift-colleague-form');
  if (!(form instanceof HTMLFormElement)) return;
  const titleEl = document.getElementById('shift-colleague-dialog-title');
  const dateInput = document.getElementById('shift-dialog-date');
  const startInput = document.getElementById('shift-dialog-start');
  const endInput = document.getElementById('shift-dialog-end');
  const labelInput = document.getElementById('shift-dialog-label');
  const absentInput = document.getElementById('shift-dialog-absent');
  const timeFields = form.querySelectorAll('[data-shift-time-fields]');

  const syncAbsent = () => {
    const on = absentInput instanceof HTMLInputElement && absentInput.checked;
    timeFields.forEach((field) => {
      if (!(field instanceof HTMLElement)) return;
      field.hidden = on;
      field.querySelectorAll('input').forEach((input) => {
        if (input instanceof HTMLInputElement) input.disabled = on;
      });
    });
  };

  const openDialog = (payload) => {
    const isNew = !payload || payload.mode === 'new';
    if (titleEl) titleEl.textContent = isNew ? 'Aggiungi turno' : 'Modifica turno';
    if (dateInput instanceof HTMLInputElement) {
      dateInput.value = (payload && payload.date) || dateInput.value || '';
      if (isNew && !(payload && payload.date)) {
        const monthEl = document.getElementById('shifts-mese');
        const month = monthEl instanceof HTMLInputElement ? monthEl.value : '';
        if (/^\d{4}-\d{2}$/.test(month)) dateInput.value = month + '-01';
      }
    }
    if (startInput instanceof HTMLInputElement) {
      startInput.value = (payload && payload.start) || '09:00';
      startInput.disabled = false;
    }
    if (endInput instanceof HTMLInputElement) {
      endInput.value = (payload && payload.end) || '18:00';
      endInput.disabled = false;
    }
    if (labelInput instanceof HTMLInputElement) {
      labelInput.value = (payload && payload.label) || '';
    }
    if (absentInput instanceof HTMLInputElement) {
      const hasStart = !!(payload && payload.start);
      absentInput.checked = !!(payload && payload.absent) && !hasStart;
    }
    syncAbsent();
    if (typeof dialog.showModal === 'function') dialog.showModal();
    else dialog.setAttribute('open', '');
  };

  const closeDialog = () => {
    if (typeof dialog.close === 'function') dialog.close();
    else dialog.removeAttribute('open');
  };

  if (absentInput instanceof HTMLInputElement) {
    absentInput.addEventListener('change', syncAbsent);
  }

  document.querySelectorAll('[data-shift-close]').forEach((btn) => {
    btn.addEventListener('click', (event) => {
      event.preventDefault();
      closeDialog();
    });
  });

  document.querySelectorAll('[data-shift-open="new"]').forEach((btn) => {
    btn.addEventListener('click', (event) => {
      event.preventDefault();
      openDialog({ mode: 'new', absent: false });
    });
  });

  const openFromRow = (row) => {
    if (!(row instanceof HTMLElement)) return;
    openDialog({
      mode: 'edit',
      date: row.dataset.date || '',
      start: row.dataset.start || '',
      end: row.dataset.end || '',
      label: row.dataset.label || '',
      absent: row.dataset.absent === '1',
    });
  };

  document.querySelectorAll('tr[data-shift-edit]').forEach((row) => {
    row.addEventListener('click', (event) => {
      const target = event.target;
      if (target instanceof Element && target.closest('a, button, input, select, label')) {
        if (target.closest('[data-shift-edit-btn]')) {
          event.preventDefault();
          openFromRow(row);
        }
        return;
      }
      openFromRow(row);
    });
    row.addEventListener('keydown', (event) => {
      if (event.key !== 'Enter' && event.key !== ' ') return;
      event.preventDefault();
      openFromRow(row);
    });
  });
})();

(function initRecordDetailDialog() {
  const dialog = document.getElementById('record-detail-dialog');
  if (!(dialog instanceof HTMLDialogElement)) return;
  const titleEl = document.getElementById('record-detail-dialog-title');
  const bodyEl = dialog.querySelector('[data-record-detail-body]');
  if (!(bodyEl instanceof HTMLElement)) return;
  let loadToken = 0;
  let abortCtrl = null;

  const setBodyMessage = (text) => {
    bodyEl.replaceChildren();
    const p = document.createElement('p');
    p.className = 'muted';
    p.textContent = text;
    bodyEl.appendChild(p);
  };

  const closeDialog = () => {
    if (abortCtrl) abortCtrl.abort();
    abortCtrl = null;
    if (typeof dialog.close === 'function') dialog.close();
    else dialog.removeAttribute('open');
  };

  const openDialog = () => {
    if (typeof dialog.showModal === 'function') dialog.showModal();
    else dialog.setAttribute('open', '');
    const closeBtn = dialog.querySelector('[data-record-detail-close]');
    if (closeBtn instanceof HTMLElement) closeBtn.focus();
  };

  dialog.querySelectorAll('[data-record-detail-close]').forEach((btn) => {
    btn.addEventListener('click', (event) => {
      event.preventDefault();
      closeDialog();
    });
  });

  dialog.addEventListener('cancel', (event) => {
    event.preventDefault();
    closeDialog();
  });

  document.addEventListener('click', (event) => {
    const target = event.target;
    if (!(target instanceof Element)) return;
    const btn = target.closest('[data-record-view]');
    if (!(btn instanceof HTMLElement)) return;
    const url = btn.getAttribute('data-record-url') || '';
    if (url === '') return;
    event.preventDefault();
    const token = ++loadToken;
    if (abortCtrl) abortCtrl.abort();
    abortCtrl = new AbortController();
    if (titleEl) titleEl.textContent = 'Dettaglio';
    setBodyMessage('Caricamento…');
    openDialog();
    fetch(url, {
      credentials: 'same-origin',
      headers: { Accept: 'text/html' },
      signal: abortCtrl.signal,
    }).then((response) => {
      if (token !== loadToken) return null;
      if (!response.ok) {
        throw new Error('detail-failed');
      }
      return response.text();
    }).then((html) => {
      if (html === null || token !== loadToken) return;
      bodyEl.innerHTML = html;
      const heading = bodyEl.querySelector('[data-record-detail-heading]');
      if (titleEl && heading && heading.textContent) {
        titleEl.textContent = heading.textContent.trim();
      }
    }).catch((error) => {
      if (error && error.name === 'AbortError') return;
      if (token !== loadToken) return;
      setBodyMessage('Impossibile caricare i dettagli.');
    });
  });
})();

(() => {
  const form = document.querySelector('[data-signature-form]');
  const canvas = document.querySelector('[data-signature-pad]');
  if (!(form instanceof HTMLFormElement) || !(canvas instanceof HTMLCanvasElement)) return;
  const ctx = canvas.getContext('2d');
  const hidden = form.querySelector('[data-signature-data]');
  if (!ctx || !(hidden instanceof HTMLInputElement)) return;
  ctx.strokeStyle = '#1F5C45';
  ctx.lineWidth = 2;
  ctx.lineCap = 'round';
  let drawing = false;
  const point = (event) => {
    const rect = canvas.getBoundingClientRect();
    const src = event.touches && event.touches[0] ? event.touches[0] : event;
    return {
      x: (src.clientX - rect.left) * (canvas.width / rect.width),
      y: (src.clientY - rect.top) * (canvas.height / rect.height),
    };
  };
  const start = (event) => {
    drawing = true;
    const p = point(event);
    ctx.beginPath();
    ctx.moveTo(p.x, p.y);
    event.preventDefault();
  };
  const move = (event) => {
    if (!drawing) return;
    const p = point(event);
    ctx.lineTo(p.x, p.y);
    ctx.stroke();
    event.preventDefault();
  };
  const end = () => {
    drawing = false;
  };
  canvas.addEventListener('mousedown', start);
  canvas.addEventListener('mousemove', move);
  window.addEventListener('mouseup', end);
  canvas.addEventListener('touchstart', start, { passive: false });
  canvas.addEventListener('touchmove', move, { passive: false });
  canvas.addEventListener('touchend', end);
  const clearBtn = form.querySelector('[data-signature-clear]');
  if (clearBtn) {
    clearBtn.addEventListener('click', () => {
      ctx.clearRect(0, 0, canvas.width, canvas.height);
      hidden.value = '';
    });
  }
  form.addEventListener('submit', () => {
    hidden.value = canvas.toDataURL('image/png');
  });
})();

(function initMenuCustomize() {
  const dialog = document.getElementById('menu-customize-dialog');
  if (!(dialog instanceof HTMLDialogElement)) return;
  const form = dialog.querySelector('[data-menu-customize-form]');
  if (!(form instanceof HTMLFormElement)) return;
  let snapshot = form.innerHTML;

  const open = () => {
    snapshot = form.innerHTML;
    if (typeof dialog.showModal === 'function') dialog.showModal();
    else dialog.setAttribute('open', '');
  };
  const close = (restore) => {
    if (restore) form.innerHTML = snapshot;
    if (typeof dialog.close === 'function') dialog.close();
    else dialog.removeAttribute('open');
  };

  document.querySelectorAll('[data-menu-customize-open]').forEach((btn) => {
    btn.addEventListener('click', open);
  });
  dialog.querySelectorAll('[data-menu-customize-cancel]').forEach((btn) => {
    btn.addEventListener('click', () => close(true));
  });
  dialog.addEventListener('cancel', (event) => {
    event.preventDefault();
    close(true);
  });

  const moveNode = (node, dir) => {
    const parent = node.parentElement;
    if (!parent) return;
    if (dir === 'up' && node.previousElementSibling) {
      parent.insertBefore(node, node.previousElementSibling);
    } else if (dir === 'down' && node.nextElementSibling) {
      parent.insertBefore(node.nextElementSibling, node);
    }
    const focusBtn = node.querySelector('[data-menu-move="' + dir + '"]');
    if (focusBtn instanceof HTMLElement) focusBtn.focus();
  };

  dialog.addEventListener('click', (event) => {
    const btn = event.target instanceof Element ? event.target.closest('[data-menu-move]') : null;
    if (!(btn instanceof HTMLElement) || !dialog.contains(btn)) return;
    const item = btn.closest('.menu-customize-item, .menu-customize-group');
    if (!(item instanceof HTMLElement)) return;
    moveNode(item, btn.getAttribute('data-menu-move') || '');
  });

  dialog.addEventListener('keydown', (event) => {
    if (event.key !== 'ArrowUp' && event.key !== 'ArrowDown') return;
    const item = event.target instanceof Element
      ? event.target.closest('.menu-customize-item, .menu-customize-group')
      : null;
    if (!(item instanceof HTMLElement) || !dialog.contains(item)) return;
    if (event.target instanceof HTMLInputElement) return;
    event.preventDefault();
    moveNode(item, event.key === 'ArrowUp' ? 'up' : 'down');
  });

  let dragEl = null;
  const clearDrop = () => {
    dialog.querySelectorAll('.is-drop-target, .is-dragging').forEach((el) => {
      el.classList.remove('is-drop-target', 'is-dragging');
    });
  };
  const sortableFrom = (el) => el.closest('.menu-customize-item, .menu-customize-group');

  dialog.addEventListener('dragstart', (event) => {
    const item = event.target instanceof Element ? sortableFrom(event.target) : null;
    if (!(item instanceof HTMLElement) || !dialog.contains(item)) return;
    if (event.target instanceof Element && event.target.closest('button, input, label')) {
      event.preventDefault();
      return;
    }
    dragEl = item;
    item.classList.add('is-dragging');
    if (event.dataTransfer) {
      event.dataTransfer.effectAllowed = 'move';
      event.dataTransfer.setData('text/plain', item.getAttribute('data-menu-key') || item.getAttribute('data-menu-group') || '');
    }
  });
  dialog.addEventListener('dragend', () => {
    dragEl = null;
    clearDrop();
  });
  dialog.addEventListener('dragover', (event) => {
    const over = event.target instanceof Element ? sortableFrom(event.target) : null;
    if (!(over instanceof HTMLElement) || !(dragEl instanceof HTMLElement) || over === dragEl) return;
    if (over.parentElement !== dragEl.parentElement) return;
    event.preventDefault();
    over.classList.add('is-drop-target');
    const rect = over.getBoundingClientRect();
    const before = event.clientY < rect.top + rect.height / 2;
    over.parentElement.insertBefore(dragEl, before ? over : over.nextElementSibling);
  });
  dialog.addEventListener('drop', (event) => {
    event.preventDefault();
    clearDrop();
  });

  let pointerId = null;
  dialog.addEventListener('pointerdown', (event) => {
    if (event.pointerType === 'mouse' && event.button !== 0) return;
    const handle = event.target instanceof Element ? event.target.closest('.menu-customize-handle') : null;
    if (!(handle instanceof HTMLElement)) return;
    const item = sortableFrom(handle);
    if (!(item instanceof HTMLElement)) return;
    dragEl = item;
    pointerId = event.pointerId;
    item.classList.add('is-dragging');
    handle.setPointerCapture(event.pointerId);
  });
  dialog.addEventListener('pointermove', (event) => {
    if (pointerId === null || event.pointerId !== pointerId || !(dragEl instanceof HTMLElement)) return;
    const overEl = document.elementFromPoint(event.clientX, event.clientY);
    const over = overEl instanceof Element ? sortableFrom(overEl) : null;
    if (!(over instanceof HTMLElement) || over === dragEl) return;
    if (over.parentElement !== dragEl.parentElement) return;
    const rect = over.getBoundingClientRect();
    const before = event.clientY < rect.top + rect.height / 2;
    over.parentElement.insertBefore(dragEl, before ? over : over.nextElementSibling);
  });
  const endPointer = (event) => {
    if (pointerId === null || event.pointerId !== pointerId) return;
    pointerId = null;
    dragEl = null;
    clearDrop();
  };
  dialog.addEventListener('pointerup', endPointer);
  dialog.addEventListener('pointercancel', endPointer);
})();

(() => {
  const loadScript = (src) => new Promise((resolve, reject) => {
    const existing = document.querySelector('script[src="' + src + '"]');
    if (existing) {
      if (window.html2pdf) {
        resolve();
        return;
      }
      existing.addEventListener('load', () => resolve(), { once: true });
      existing.addEventListener('error', () => reject(new Error('script')), { once: true });
      return;
    }
    const script = document.createElement('script');
    script.src = src;
    script.onload = () => resolve();
    script.onerror = () => reject(new Error('script'));
    document.head.appendChild(script);
  });

  const loadCss = (href) => new Promise((resolve, reject) => {
    if (document.querySelector('link[href="' + href + '"]')) {
      resolve();
      return;
    }
    const link = document.createElement('link');
    link.rel = 'stylesheet';
    link.href = href;
    link.onload = () => resolve();
    link.onerror = () => reject(new Error('css'));
    document.head.appendChild(link);
  });

  const waitImages = (root) => Promise.all([...root.querySelectorAll('img')].map((img) => {
    if (img.complete) return Promise.resolve();
    return new Promise((resolve) => {
      img.addEventListener('load', () => resolve(), { once: true });
      img.addEventListener('error', () => resolve(), { once: true });
    });
  }));

  const downloadFile = (file) => {
    const url = URL.createObjectURL(file);
    const link = document.createElement('a');
    link.href = url;
    link.download = file.name;
    document.body.appendChild(link);
    link.click();
    link.remove();
    window.setTimeout(() => URL.revokeObjectURL(url), 1500);
  };

  const buildSheetPdf = async (printUrl, filename) => {
    const response = await fetch(printUrl, {
      credentials: 'same-origin',
      headers: { Accept: 'text/html' },
    });
    if (!response.ok) {
      throw new Error('print');
    }
    const html = await response.text();
    const parsed = new DOMParser().parseFromString(html, 'text/html');
    const sheet = parsed.querySelector('[data-print-preview-sheet]');
    if (!(sheet instanceof HTMLElement)) {
      throw new Error('sheet');
    }
    await loadCss('/assets/css/sheet-pdf.css?v=4');
    await loadScript('/assets/vendor/html2pdf/html2pdf.bundle.min.js');
    if (!window.html2pdf) {
      throw new Error('pdf');
    }
    const host = document.createElement('div');
    host.className = 'sheet-pdf-host';
    host.appendChild(document.importNode(sheet, true));
    document.body.appendChild(host);
    try {
      await waitImages(host);
      const blob = await window.html2pdf().set({
        margin: 10,
        filename,
        image: { type: 'jpeg', quality: 0.95 },
        html2canvas: { scale: 2, useCORS: false, backgroundColor: '#ffffff' },
        jsPDF: { unit: 'mm', format: 'a4', orientation: 'portrait' },
      }).from(host).outputPdf('blob');
      return new File([blob], filename, { type: 'application/pdf' });
    } finally {
      host.remove();
    }
  };

  const sharePdf = async (channel, file, title) => {
    if (navigator.canShare && navigator.canShare({ files: [file] })) {
      try {
        await navigator.share({ files: [file], title, text: title });
        return;
      } catch (error) {
        if (error && error.name === 'AbortError') return;
      }
    }
    downloadFile(file);
    const note = title + '\nPDF: ' + file.name;
    if (channel === 'whatsapp') {
      window.open('https://wa.me/?text=' + encodeURIComponent(note), '_blank', 'noopener,noreferrer');
      return;
    }
    window.location.href = 'mailto:?subject=' + encodeURIComponent(title) + '&body=' + encodeURIComponent(note);
  };

  document.addEventListener('click', (event) => {
    const target = event.target;
    if (!(target instanceof Element)) return;
    const button = target.closest('[data-share-pdf]');
    if (!(button instanceof HTMLElement)) return;
    event.preventDefault();
    const channel = button.getAttribute('data-share-pdf') || 'email';
    const printUrl = button.getAttribute('data-share-url') || '';
    const filename = button.getAttribute('data-share-filename') || 'scheda.pdf';
    const title = button.getAttribute('data-share-title') || 'Scheda';
    if (printUrl === '') return;
    const menu = button.closest('details.share-menu');
    if (menu instanceof HTMLDetailsElement) menu.open = false;
    button.setAttribute('aria-busy', 'true');
    buildSheetPdf(printUrl, filename).then((file) => sharePdf(channel, file, title)).catch(() => {
      window.alert('Impossibile preparare il PDF della scheda.');
    }).finally(() => {
      button.removeAttribute('aria-busy');
    });
  });
})();
