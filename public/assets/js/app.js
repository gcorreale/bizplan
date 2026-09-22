document.addEventListener('submit', (event) => {
  const form = event.target;
  if (!(form instanceof HTMLFormElement)) return;
  if (form.dataset.confirm && !window.confirm(form.dataset.confirm)) {
    event.preventDefault();
  }
});

const colorPreview = document.querySelector('[data-color-preview]');
if (colorPreview) {
  const colorMap = {
    color_primary: '--pine',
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
  el.addEventListener('click', () => setMenu(true));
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

function closeDaySheet() {
  const sheet = document.getElementById('day-sheet');
  if (!sheet) return;
  sheet.hidden = true;
  document.querySelectorAll('.cal-cell.is-selected').forEach((cell) => cell.classList.remove('is-selected'));
}

function openDay(day) {
  const sheet = document.getElementById('day-sheet');
  if (!sheet) return;
  const details = sheet.querySelectorAll('.day-detail');
  let label = 'Giorno';
  details.forEach((detail) => {
    const match = detail.dataset.day === String(day);
    detail.hidden = !match;
    if (match) label = detail.dataset.label || label;
  });
  const title = document.getElementById('day-sheet-title');
  if (title) title.textContent = label;
  const form = document.getElementById('event-form');
  if (form) form.hidden = true;
  sheet.hidden = false;
  document.querySelectorAll('.cal-cell').forEach((cell) => {
    cell.classList.toggle('is-selected', cell.dataset.day === String(day));
  });
  sheet.scrollIntoView({ block: 'nearest' });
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

document.querySelectorAll('.cal-cell[data-day]').forEach((cell) => {
  cell.addEventListener('click', () => openDay(cell.dataset.day));
});

document.querySelectorAll('[data-show-form]').forEach((button) => {
  button.addEventListener('click', () => showEventForm(button.dataset.date || ''));
});

document.querySelector('[data-new-event]')?.addEventListener('click', () => {
  const sheet = document.getElementById('day-sheet');
  const today = sheet?.dataset.today || '';
  const selected = document.querySelector('.cal-cell.is-selected');
  const day = selected?.dataset.day || (today !== '0' ? today : '');
  if (day) {
    openDay(day);
    const detail = sheet.querySelector('.day-detail[data-day="' + day + '"]');
    showEventForm(detail?.dataset.date || '');
    return;
  }
  document.querySelectorAll('.day-detail').forEach((detail) => { detail.hidden = true; });
  const title = document.getElementById('day-sheet-title');
  if (title) title.textContent = 'Nuovo avvenimento';
  const now = new Date();
  const iso = now.getFullYear() + '-' + String(now.getMonth() + 1).padStart(2, '0') + '-' + String(now.getDate()).padStart(2, '0');
  showEventForm(iso);
});

document.querySelector('[data-close-day]')?.addEventListener('click', closeDaySheet);

const movementForm = document.getElementById('movement-form');
document.querySelector('[data-new-movement]')?.addEventListener('click', () => {
  if (!movementForm) return;
  movementForm.hidden = false;
  movementForm.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
  movementForm.querySelector('[name="amount"]')?.focus();
});
document.querySelector('[data-close-movement]')?.addEventListener('click', () => {
  if (movementForm) movementForm.hidden = true;
});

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
  const templateNode = document.getElementById('fp-page-templates');
  const templates = templateNode ? JSON.parse(templateNode.textContent || '[]') : [];
  let slugTouched = slugField.value.trim() !== '';
  let selected = 0;
  let openInsert = null;
  let dragFrom = null;

  const esc = (value) => String(value ?? '').replace(/[&<>"']/g, (ch) => ({
    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
  }[ch]));
  const hrefOf = (value) => {
    const v = String(value || '').trim();
    if (v === '' || v.startsWith('/') || v.startsWith('#') || /^https?:\/\//i.test(v)) return v || '#';
    return '#';
  };
  const svg = (path) => '<svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + path + '</svg>';
  const icons = {
    plus: svg('<path d="M12 5v14M5 12h14"/>'),
    up: svg('<path d="m6 14 6-6 6 6"/>'),
    down: svg('<path d="m6 10 6 6 6-6"/>'),
    trash: svg('<path d="M5 8h14"/><path d="M9 8V6.2A1.2 1.2 0 0 1 10.2 5h3.6A1.2 1.2 0 0 1 15 6.2V8"/><path d="M7.2 8 8 19h8l.8-11"/>'),
    copy: svg('<rect x="8" y="8" width="11" height="12" rx="2"/><path d="M6 16V6.5A1.5 1.5 0 0 1 7.5 5H15"/>'),
    bold: svg('<path d="M8 5h5.2a3.2 3.2 0 0 1 0 6.4H8zM8 11.4h6.2a3.3 3.3 0 0 1 0 6.6H8z"/>'),
    italic: svg('<path d="M14 5h-5M15 19H9M13 5 10 19"/>'),
    link: svg('<path d="M10 13a4 4 0 0 0 6 0l2-2a4 4 0 0 0-6-6l-1 1"/><path d="M14 11a4 4 0 0 0-6 0l-2 2a4 4 0 0 0 6 6l1-1"/>'),
    drag: svg('<path d="M8 7h.01M8 12h.01M8 17h.01M14 7h.01M14 12h.01M14 17h.01"/>'),
  };
  const kinds = [
    ['heading', 'Titolo'],
    ['paragraph', 'Paragrafo'],
    ['list', 'Elenco'],
    ['quote', 'Citazione'],
    ['buttons', 'Pulsanti'],
    ['divider', 'Separatore'],
    ['html', 'HTML'],
  ];
  const names = { heading: 'Titolo', paragraph: 'Paragrafo', list: 'Elenco', quote: 'Citazione', buttons: 'Pulsanti', divider: 'Separatore', html: 'HTML' };
  const blank = (type) => {
    if (type === 'heading') return { type, text: '', level: 'h2' };
    if (type === 'list') return { type, ordered: false, className: '', items: [''] };
    if (type === 'quote') return { type, text: '' };
    if (type === 'buttons') return { type, items: [{ label: 'Scopri', href: '/register', style: 'primary' }] };
    if (type === 'divider') return { type };
    if (type === 'html') return { type, html: '' };
    return { type: 'paragraph', text: '' };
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
      if (tag === 'h1' || tag === 'h2' || tag === 'h3') {
        found.push({ type: 'heading', level: tag === 'h3' ? 'h3' : 'h2', text: inline(el.innerHTML) });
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
        found.push({ type: 'paragraph', text: inline(el.innerHTML) });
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
        found.push({ type: 'quote', text: inline(el.innerHTML) });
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
    if (block.type === 'heading') {
      const level = block.level === 'h3' ? 'h3' : 'h2';
      return '<' + level + '>' + inline(block.text) + '</' + level + '>';
    }
    if (block.type === 'list') {
      const tag = block.ordered ? 'ol' : 'ul';
      const cls = classOf(block.className);
      const items = (block.items || []).filter((item) => String(item).replace(/<[^>]+>/g, '').trim() !== '');
      return '<' + tag + (cls ? ' class="' + esc(cls) + '"' : '') + '>' + items.map((item) => '<li>' + inline(item) + '</li>').join('') + '</' + tag + '>';
    }
    if (block.type === 'quote') return '<blockquote><p>' + inline(block.text) + '</p></blockquote>';
    if (block.type === 'buttons') {
      return '<p>' + (block.items || []).map((button) => {
        const style = button.style === 'ghost' ? 'btn btn-ghost' : 'btn btn-primary';
        return '<a class="' + style + '" href="' + esc(hrefOf(button.href)) + '">' + esc(button.label) + '</a>';
      }).join(' ') + '</p>';
    }
    return '<p>' + inline(block.text) + '</p>';
  }).join('\n');

  const publish = () => {
    contentField.value = renderHtml();
    paintPreview();
  };
  const paintPreview = () => {
    const selectedTpl = templates.find((tpl) => String(tpl.id) === String(templateField.value)) || templates[0] || { html: '<article class="page-simple"><div class="wrap"><h1>{{title}}</h1><p class="lede">{{excerpt}}</p>{{content}}</div></article>', css: '' };
    const samples = {
      '{{title}}': esc(titleField.value || 'Titolo pagina'),
      '{{excerpt}}': esc(excerptField.value || ''),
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
  const bar = (block) => {
    let extra = '';
    if (block.type === 'heading') {
      extra = '<button class="wp-fmt' + (block.level !== 'h3' ? ' is-on' : '') + '" type="button" data-level="h2">H2</button><button class="wp-fmt' + (block.level === 'h3' ? ' is-on' : '') + '" type="button" data-level="h3">H3</button>';
    }
    if (block.type === 'list') {
      extra = '<button class="wp-fmt' + (!block.ordered ? ' is-on' : '') + '" type="button" data-ordered="0">Punti</button><button class="wp-fmt' + (block.ordered ? ' is-on' : '') + '" type="button" data-ordered="1">Numeri</button>';
    }
    const rich = block.type === 'heading' || block.type === 'paragraph' || block.type === 'quote' || block.type === 'list';
    return '<div class="wp-bar"><span class="wp-kind">' + names[block.type] + '</span>' + extra + (rich ? '<button class="wp-fmt" type="button" data-cmd="bold" aria-label="Grassetto">' + icons.bold + '</button><button class="wp-fmt" type="button" data-cmd="italic" aria-label="Corsivo">' + icons.italic + '</button><button class="wp-fmt" type="button" data-cmd="link" aria-label="Link">' + icons.link + '</button>' : '') + '</div>';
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
        bindRich(node, (value) => { block.text = value; });
      } else if (block.type === 'paragraph' || block.type === 'quote') {
        const tag = block.type === 'quote' ? 'blockquote' : 'p';
        surface.innerHTML = '<' + tag + ' contenteditable="true" class="wp-ph" data-placeholder="' + (block.type === 'quote' ? 'Citazione' : 'Scrivi il paragrafo') + '"></' + tag + '>';
        const node = surface.firstElementChild;
        node.innerHTML = block.text || '';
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

  titleField.addEventListener('input', () => {
    if (!slugTouched) {
      slugField.value = titleField.value.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '');
    }
    paintPreview();
  });
  slugField.addEventListener('input', () => { slugTouched = true; });
  excerptField.addEventListener('input', paintPreview);
  templateField.addEventListener('change', paintPreview);
  preview.addEventListener('click', (event) => {
    if (event.target.closest('a')) event.preventDefault();
  });
  document.addEventListener('click', (event) => {
    if (!openInsert && !event.target.closest('.wp-pick')) return;
    if (!event.target.closest('.wp-insert')) {
      openInsert = null;
      draw();
    }
  });
  draw();
}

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
