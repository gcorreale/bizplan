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

  const esc = (value) => String(value ?? '').replace(/[&<>"']/g, (ch) => ({
    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
  }[ch]));
  const hrefOf = (value) => {
    const v = String(value || '').trim();
    if (v === '' || v.startsWith('/') || v.startsWith('#') || /^https?:\/\//i.test(v)) return v || '#';
    return '#';
  };
  const blank = (type) => {
    if (type === 'heading') return { type, text: 'Titolo sezione', level: 'h2' };
    if (type === 'list') return { type, items: 'Prima voce\nSeconda voce' };
    if (type === 'quote') return { type, text: 'Una frase in evidenza.' };
    if (type === 'buttons') return { type, label: 'Scopri', href: '/register' };
    if (type === 'html') return { type, html: '' };
    return { type: 'paragraph', text: 'Scrivi qui il paragrafo.' };
  };

  let blocks = [];
  const initial = contentField.value.trim();
  if (initial !== '') blocks = [{ type: 'html', html: initial }];
  else blocks = [blank('paragraph')];

  const renderHtml = () => blocks.map((block) => {
    if (block.type === 'html') return block.html || '';
    if (block.type === 'heading') {
      const level = block.level === 'h3' ? 'h3' : 'h2';
      return '<' + level + '>' + esc(block.text) + '</' + level + '>';
    }
    if (block.type === 'list') {
      const items = String(block.items || '').split('\n').map((line) => line.trim()).filter(Boolean);
      return '<ul>' + items.map((item) => '<li>' + esc(item) + '</li>').join('') + '</ul>';
    }
    if (block.type === 'quote') return '<blockquote><p>' + esc(block.text) + '</p></blockquote>';
    if (block.type === 'buttons') {
      return '<p><a class="btn btn-primary" href="' + esc(hrefOf(block.href)) + '">' + esc(block.label) + '</a></p>';
    }
    return '<p>' + esc(block.text) + '</p>';
  }).join('\n');

  const paintPreview = () => {
    const selected = templates.find((tpl) => String(tpl.id) === String(templateField.value)) || templates[0] || { html: '<article class="page-simple"><div class="wrap"><h1>{{title}}</h1><p class="lede">{{excerpt}}</p>{{content}}</div></article>', css: '' };
    const samples = {
      '{{title}}': esc(titleField.value || 'Titolo pagina'),
      '{{excerpt}}': esc(excerptField.value || ''),
      '{{site_name}}': esc(pageEditor.dataset.siteName || 'FamilyPlan'),
      '{{site_tagline}}': esc(pageEditor.dataset.siteTagline || ''),
    };
    let body = selected.html || '';
    Object.entries(samples).forEach(([token, value]) => {
      body = body.split(token).join(value);
    });
    body = body.split('{{content}}').join(renderHtml());
    body = body.replace(/<script[\s\S]*?>[\s\S]*?<\/script>/gi, '');
    const css = String(selected.css || '').replace(/<\/style/gi, '');
    preview.innerHTML = (css ? '<style>' + css + '</style>' : '') + body;
  };

  const field = (label, value, attr) => '<label class="field"><span>' + label + '</span><input data-k="' + attr + '" value="' + esc(value) + '"></label>';
  const area = (label, value, attr) => '<label class="field"><span>' + label + '</span><textarea data-k="' + attr + '">' + esc(value) + '</textarea></label>';

  const draw = () => {
    blockList.innerHTML = '';
    blocks.forEach((block, index) => {
      const card = document.createElement('article');
      card.className = 'tpl-block';
      const titles = { heading: 'Titolo', paragraph: 'Paragrafo', list: 'Elenco', quote: 'Citazione', buttons: 'Pulsante', html: 'HTML esistente' };
      let fields = '';
      if (block.type === 'heading') {
        fields = '<label class="field"><span>Livello</span><select data-k="level"><option value="h2"' + (block.level === 'h2' ? ' selected' : '') + '>Titolo</option><option value="h3"' + (block.level === 'h3' ? ' selected' : '') + '>Sottotitolo</option></select></label>' + field('Testo', block.text, 'text');
      } else if (block.type === 'paragraph') {
        fields = area('Testo', block.text, 'text');
      } else if (block.type === 'list') {
        fields = area('Voci, una per riga', block.items, 'items');
      } else if (block.type === 'quote') {
        fields = area('Frase', block.text, 'text');
      } else if (block.type === 'buttons') {
        fields = field('Etichetta', block.label, 'label') + field('Link', block.href, 'href');
      } else {
        fields = '<details class="tpl-advanced" open><summary>Apri HTML</summary><textarea class="tpl-code" data-k="html">' + esc(block.html) + '</textarea></details>';
      }
      card.innerHTML = '<div class="section-head"><h3>' + titles[block.type] + '</h3><div class="tpl-block-tools"><button class="btn btn-ghost btn-sm" type="button" data-move="-1">Su</button><button class="btn btn-ghost btn-sm" type="button" data-move="1">Giù</button><button class="btn btn-ghost btn-sm" type="button" data-remove>Elimina</button></div></div>' + fields;
      card.querySelectorAll('[data-k]').forEach((input) => {
        input.addEventListener('input', () => {
          block[input.dataset.k] = input.value;
          contentField.value = renderHtml();
          paintPreview();
        });
        input.addEventListener('change', () => {
          block[input.dataset.k] = input.value;
          contentField.value = renderHtml();
          paintPreview();
        });
      });
      card.querySelector('[data-remove]').addEventListener('click', () => {
        blocks.splice(index, 1);
        if (blocks.length === 0) blocks.push(blank('paragraph'));
        contentField.value = renderHtml();
        draw();
      });
      card.querySelectorAll('[data-move]').forEach((button) => {
        button.addEventListener('click', () => {
          const next = index + Number(button.dataset.move);
          if (next < 0 || next >= blocks.length) return;
          const swapped = blocks[index];
          blocks[index] = blocks[next];
          blocks[next] = swapped;
          contentField.value = renderHtml();
          draw();
        });
      });
      blockList.appendChild(card);
    });
    contentField.value = renderHtml();
    paintPreview();
  };

  pageEditor.querySelectorAll('[data-add-block]').forEach((button) => {
    button.addEventListener('click', () => {
      blocks.push(blank(button.dataset.addBlock));
      draw();
    });
  });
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
