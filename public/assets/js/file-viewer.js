(function initFileViewer() {
  const dialog = document.getElementById('file-viewer');
  if (!(dialog instanceof HTMLDialogElement)) return;

  const titleEl = document.getElementById('file-viewer-title');
  const typeEl = dialog.querySelector('[data-file-viewer-type]');
  const bodyEl = dialog.querySelector('[data-file-viewer-body]');
  const statusEl = dialog.querySelector('[data-file-viewer-status]');
  const toolsEl = dialog.querySelector('[data-file-viewer-tools]');
  const sheetsEl = dialog.querySelector('[data-file-viewer-sheets]');
  const downloadEl = dialog.querySelector('[data-file-viewer-download]');
  const extractEl = dialog.querySelector('[data-file-viewer-extract]');
  const pdfBtn = dialog.querySelector('[data-file-viewer-pdf]');
  const closeBtn = dialog.querySelector('[data-file-viewer-close]');
  const searchInput = dialog.querySelector('[data-fv-search]');
  const searchGo = dialog.querySelector('[data-fv-search-go]');
  const pageLabel = dialog.querySelector('[data-fv-page]');
  const prevBtn = dialog.querySelector('[data-fv-prev]');
  const nextBtn = dialog.querySelector('[data-fv-next]');
  const zoomInBtn = dialog.querySelector('[data-fv-zoom-in]');
  const zoomOutBtn = dialog.querySelector('[data-fv-zoom-out]');

  const state = {
    meta: null,
    blob: null,
    objectUrl: null,
    pdfDoc: null,
    pdfPage: 1,
    pdfScale: 1.1,
    pdfText: '',
    workbook: null,
    sheetNames: [],
    activeSheet: '',
    htmlForPdf: '',
  };

  const csrfToken = () => {
    const input = document.querySelector('input[name="_csrf"]');
    if (input instanceof HTMLInputElement && input.value) return input.value;
    const json = document.getElementById('file-viewer-csrf');
    if (json) {
      try {
        const data = JSON.parse(json.textContent || '{}');
        if (data && data.token) return String(data.token);
      } catch (_) { /* ignore */ }
    }
    return '';
  };

  const setStatus = (text, isError) => {
    if (!(statusEl instanceof HTMLElement)) return;
    statusEl.hidden = !text;
    statusEl.textContent = text || '';
    statusEl.classList.toggle('is-error', !!isError);
  };

  const clearBody = () => {
    if (!(bodyEl instanceof HTMLElement)) return;
    bodyEl.querySelectorAll('[data-fv-content]').forEach((node) => node.remove());
  };

  const revokeUrl = () => {
    if (state.objectUrl) {
      URL.revokeObjectURL(state.objectUrl);
      state.objectUrl = null;
    }
  };

  const resetState = () => {
    revokeUrl();
    state.meta = null;
    state.blob = null;
    state.pdfDoc = null;
    state.pdfPage = 1;
    state.pdfScale = 1.1;
    state.pdfText = '';
    state.workbook = null;
    state.sheetNames = [];
    state.activeSheet = '';
    state.htmlForPdf = '';
    if (toolsEl instanceof HTMLElement) toolsEl.hidden = true;
    if (sheetsEl instanceof HTMLElement) {
      sheetsEl.hidden = true;
      sheetsEl.innerHTML = '';
    }
    if (extractEl instanceof HTMLElement) extractEl.hidden = true;
    clearBody();
    setStatus('Caricamento…', false);
  };

  const loadScript = (src) => new Promise((resolve, reject) => {
    const existing = document.querySelector('script[data-fv-src="' + src + '"]');
    if (existing) {
      if (existing.dataset.loaded === '1') resolve();
      else existing.addEventListener('load', () => resolve(), { once: true });
      return;
    }
    const script = document.createElement('script');
    script.src = src;
    script.async = true;
    script.dataset.fvSrc = src;
    script.addEventListener('load', () => {
      script.dataset.loaded = '1';
      resolve();
    }, { once: true });
    script.addEventListener('error', () => reject(new Error('Impossibile caricare ' + src)), { once: true });
    document.head.appendChild(script);
  });

  const sanitizeHtml = (html) => {
    const template = document.createElement('template');
    template.innerHTML = String(html || '');
    template.content.querySelectorAll('script,iframe,object,embed,link,meta').forEach((el) => el.remove());
    template.content.querySelectorAll('*').forEach((el) => {
      [...el.attributes].forEach((attr) => {
        const name = attr.name.toLowerCase();
        const value = String(attr.value || '');
        if (name.startsWith('on') || name === 'srcdoc' || /javascript:/i.test(value)) {
          el.removeAttribute(attr.name);
        }
      });
    });
    return template.innerHTML;
  };

  const viewerLabel = (viewer) => ({
    pdf: 'PDF',
    docx: 'DOCX',
    doc: 'DOC (legacy)',
    xlsx: 'XLSX',
    image: 'Immagine',
    text: 'Testo',
    p7m: 'P7M',
    unsupported: 'Non supportato',
  }[viewer] || viewer || '');

  const appendContent = (node) => {
    if (!(bodyEl instanceof HTMLElement) || !(node instanceof Node)) return;
    if (node instanceof HTMLElement) node.dataset.fvContent = '1';
    bodyEl.appendChild(node);
  };

  const fetchMeta = async (id, kind) => {
    const base = kind === 'document' ? '/app/documenti/' : '/app/file/';
    const res = await fetch(base + id + '/anteprima', {
      headers: { Accept: 'application/json' },
      credentials: 'same-origin',
    });
    const raw = await res.text();
    let data = {};
    try {
      data = raw ? JSON.parse(raw) : {};
    } catch (_) {
      data = {};
    }
    if (!res.ok) {
      throw new Error((data && data.error) || ('Anteprima non disponibile (HTTP ' + res.status + ').'));
    }
    return data;
  };

  const fetchBlob = async (url) => {
    const res = await fetch(url, { credentials: 'same-origin' });
    if (!res.ok) {
      let message = 'Download contenuto fallito (HTTP ' + res.status + ').';
      try {
        const data = await res.clone().json();
        if (data && data.error) message = data.error;
      } catch (_) { /* binary / html */ }
      throw new Error(message);
    }
    const type = (res.headers.get('Content-Type') || '').toLowerCase();
    if (type.includes('text/html') || type.includes('application/json')) {
      // Il server ha restituito un errore strutturato invece del file.
      try {
        const data = await res.clone().json();
        if (data && data.error) throw new Error(data.error);
      } catch (err) {
        if (err && err.message && !String(err.message).includes('JSON')) throw err;
      }
    }
    return res.blob();
  };

  const guessViewerFromName = (name) => {
    const ext = String(name || '').split('.').pop().toLowerCase();
    if (ext === 'pdf') return 'pdf';
    if (ext === 'docx') return 'docx';
    if (ext === 'doc') return 'doc';
    if (ext === 'xlsx') return 'xlsx';
    if (['png', 'jpg', 'jpeg', 'webp', 'gif'].includes(ext)) return 'image';
    if (['txt', 'csv', 'json', 'xml', 'md', 'log'].includes(ext)) return 'text';
    if (ext === 'p7m' || ext === 'p7s') return 'p7m';
    return 'unsupported';
  };

  const paintPdfPage = async () => {
    if (!state.pdfDoc || !(bodyEl instanceof HTMLElement)) return;
    clearBody();
    const page = await state.pdfDoc.getPage(state.pdfPage);
    const viewport = page.getViewport({ scale: state.pdfScale });
    const canvas = document.createElement('canvas');
    canvas.className = 'file-viewer-canvas';
    canvas.width = viewport.width;
    canvas.height = viewport.height;
    const ctx = canvas.getContext('2d');
    await page.render({ canvasContext: ctx, viewport }).promise;
    appendContent(canvas);

    const textContent = await page.getTextContent();
    state.pdfText = textContent.items.map((item) => item.str || '').join(' ');
    if (pageLabel instanceof HTMLElement) {
      pageLabel.textContent = state.pdfPage + ' / ' + state.pdfDoc.numPages;
    }
  };

  const renderDocx = async (blob) => {
    await loadScript('/assets/vendor/mammoth/mammoth.browser.min.js');
    if (!window.mammoth) throw new Error('mammoth.js non disponibile.');
    const arrayBuffer = await blob.arrayBuffer();
    const result = await window.mammoth.convertToHtml({ arrayBuffer });
    const wrap = document.createElement('div');
    wrap.className = 'file-viewer-docx';
    wrap.innerHTML = sanitizeHtml(result.value || '<p class="muted">Documento vuoto.</p>');
    state.htmlForPdf = wrap.innerHTML;
    clearBody();
    appendContent(wrap);
  };

  const renderSheet = (name) => {
    if (!state.workbook || !window.XLSX) return;
    const sheet = state.workbook.Sheets[name];
    if (!sheet) return;
    const html = window.XLSX.utils.sheet_to_html(sheet, { editable: false });
    const wrap = document.createElement('div');
    wrap.className = 'file-viewer-xlsx';
    wrap.innerHTML = sanitizeHtml(html);
    wrap.querySelectorAll('table').forEach((table) => table.classList.add('file-viewer-table'));
    state.htmlForPdf = wrap.innerHTML;
    state.activeSheet = name;
    clearBody();
    appendContent(wrap);
    if (sheetsEl instanceof HTMLElement) {
      sheetsEl.querySelectorAll('button').forEach((btn) => {
        btn.classList.toggle('is-active', btn.dataset.sheet === name);
      });
    }
  };

  const renderXlsx = async (blob) => {
    await loadScript('/assets/vendor/xlsx/xlsx.full.min.js');
    if (!window.XLSX) throw new Error('SheetJS non disponibile.');
    const data = new Uint8Array(await blob.arrayBuffer());
    state.workbook = window.XLSX.read(data, { type: 'array', cellDates: true });
    state.sheetNames = state.workbook.SheetNames || [];
    if (sheetsEl instanceof HTMLElement) {
      sheetsEl.hidden = state.sheetNames.length === 0;
      sheetsEl.innerHTML = '';
      state.sheetNames.forEach((name, index) => {
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'btn btn-ghost btn-sm' + (index === 0 ? ' is-active' : '');
        btn.dataset.sheet = name;
        btn.textContent = name;
        btn.addEventListener('click', () => renderSheet(name));
        sheetsEl.appendChild(btn);
      });
    }
    renderSheet(state.sheetNames[0] || '');
  };

  const renderImage = (blob) => {
    revokeUrl();
    state.objectUrl = URL.createObjectURL(blob);
    const img = document.createElement('img');
    img.className = 'file-viewer-image';
    img.alt = (state.meta && state.meta.name) || 'Anteprima';
    img.src = state.objectUrl;
    clearBody();
    appendContent(img);
  };

  const renderText = async (blob) => {
    const text = await blob.text();
    const pre = document.createElement('pre');
    pre.className = 'file-viewer-text';
    pre.textContent = text;
    state.htmlForPdf = '<pre>' + text.replace(/[&<>]/g, (ch) => ({
      '&': '&amp;', '<': '&lt;', '>': '&gt;',
    }[ch])) + '</pre>';
    clearBody();
    appendContent(pre);
  };

  const openWithMeta = async (meta, blob) => {
    state.meta = meta;
    state.blob = blob;
    if (titleEl) titleEl.textContent = meta.title || meta.extracted_name || meta.name || 'Anteprima';
    if (typeEl instanceof HTMLElement) {
      const bits = [viewerLabel(meta.viewer || meta.extracted_viewer)];
      if (meta.extracted) bits.push('da P7M');
      if (meta.extracted_name) bits.push(meta.extracted_name);
      typeEl.textContent = bits.filter(Boolean).join(' · ');
    }
    if (downloadEl instanceof HTMLAnchorElement) {
      downloadEl.href = meta.download_url || '#';
      downloadEl.download = meta.name || '';
    }
    if (extractEl instanceof HTMLAnchorElement) {
      if (meta.download_extracted_url) {
        extractEl.hidden = false;
        extractEl.href = meta.download_extracted_url;
        extractEl.download = meta.extracted_name || 'estratto.bin';
      } else {
        extractEl.hidden = true;
      }
    }
    if (meta.error) {
      setStatus(meta.error, true);
      if (toolsEl instanceof HTMLElement) toolsEl.hidden = true;
      return;
    }
    setStatus('');
    const viewer = meta.viewer || 'unsupported';
    if (viewer === 'pdf') await renderPdfPageFromBlob(blob);
    else if (viewer === 'docx') await renderDocx(blob);
    else if (viewer === 'xlsx') await renderXlsx(blob);
    else if (viewer === 'image') renderImage(blob);
    else if (viewer === 'text') await renderText(blob);
    else if (viewer === 'doc') {
      setStatus('Il formato Word legacy (.doc) non è supportato in anteprima. Scarica il file.', true);
    } else setStatus('Formato non supportato per l’anteprima.', true);
  };

  const renderPdfPageFromBlob = async (blob) => {
    const pdfjs = await import('/assets/vendor/pdfjs/build/pdf.mjs');
    pdfjs.GlobalWorkerOptions.workerSrc = '/assets/vendor/pdfjs/build/pdf.worker.mjs';
    const data = new Uint8Array(await blob.arrayBuffer());
    state.pdfDoc = await pdfjs.getDocument({
      data,
      cMapUrl: '/assets/vendor/pdfjs/web/cmaps/',
      cMapPacked: true,
      standardFontDataUrl: '/assets/vendor/pdfjs/web/standard_fonts/',
    }).promise;
    if (toolsEl instanceof HTMLElement) toolsEl.hidden = false;
    state.pdfPage = 1;
    await paintPdfPage();
  };

  const openPreview = async (trigger) => {
    resetState();
    if (typeof dialog.showModal === 'function') dialog.showModal();
    else dialog.setAttribute('open', 'open');

    const id = Number(trigger.getAttribute('data-preview-id') || '0');
    const kind = trigger.getAttribute('data-preview-kind') === 'document' ? 'document' : 'file';
    const name = trigger.getAttribute('data-preview-name') || 'file';
    const title = trigger.getAttribute('data-preview-title') || name;
    const path = trigger.getAttribute('data-preview-path') || '';
    const downloadUrl = trigger.getAttribute('data-download-url') || path;

    try {
      let meta;
      let blob;
      if (id > 0) {
        meta = await fetchMeta(id, kind);
        meta.title = meta.title || title;
        meta.download_url = meta.download_url || downloadUrl;
        // Mostra subito barra/download anche se poi il contenuto fallisce.
        if (titleEl) titleEl.textContent = meta.title || meta.extracted_name || meta.name || title;
        if (typeEl instanceof HTMLElement) {
          const bits = [viewerLabel(meta.viewer || meta.extracted_viewer)];
          if (meta.extracted) bits.push('da P7M');
          if (meta.extracted_name) bits.push(meta.extracted_name);
          typeEl.textContent = bits.filter(Boolean).join(' · ');
        }
        if (downloadEl instanceof HTMLAnchorElement) {
          downloadEl.href = meta.download_url || '#';
        }
        if (extractEl instanceof HTMLAnchorElement && meta.download_extracted_url) {
          extractEl.hidden = false;
          extractEl.href = meta.download_extracted_url;
          extractEl.download = meta.extracted_name || 'estratto.bin';
        }
        if (meta.error) {
          setStatus(meta.error, true);
          return;
        }
        if (!meta.content_url) {
          setStatus('URL contenuto mancante.', true);
          return;
        }
        blob = await fetchBlob(meta.content_url);
      } else {
        const viewer = guessViewerFromName(name);
        if (viewer === 'p7m') {
          setStatus('Per i P7M usa un file gestito in Files/Documenti (estrazione sul server).', true);
          return;
        }
        meta = {
          name,
          title,
          viewer,
          download_url: downloadUrl,
          content_url: path,
          save_pdf: { mode: viewer === 'pdf' ? 'original' : 'client', server_available: false },
        };
        blob = await fetchBlob(path);
      }
      await openWithMeta(meta, blob);
    } catch (err) {
      setStatus(err && err.message ? err.message : 'Anteprima non disponibile.', true);
    }
  };

  const closeViewer = () => {
    if (typeof dialog.close === 'function') dialog.close();
    else dialog.removeAttribute('open');
    resetState();
  };

  const saveAsPdf = async () => {
    const meta = state.meta || {};
    const viewer = meta.viewer || '';
    if (viewer === 'pdf' && state.blob) {
      const a = document.createElement('a');
      const url = URL.createObjectURL(state.blob);
      a.href = url;
      a.download = (meta.extracted_name || meta.name || 'documento').replace(/\.p7m$/i, '') || 'documento.pdf';
      if (!/\.pdf$/i.test(a.download)) a.download += '.pdf';
      document.body.appendChild(a);
      a.click();
      a.remove();
      setTimeout(() => URL.revokeObjectURL(url), 1000);
      return;
    }

    // Optional server LibreOffice path
    if (meta.save_pdf && meta.save_pdf.server_available && meta.save_pdf.url && meta.id) {
      try {
        const body = new URLSearchParams();
        body.set('_csrf', csrfToken());
        if (meta.extracted) body.set('extract', '1');
        const res = await fetch(meta.save_pdf.url, {
          method: 'POST',
          credentials: 'same-origin',
          headers: { Accept: 'application/pdf, application/json' },
          body,
        });
        const type = res.headers.get('Content-Type') || '';
        if (res.ok && type.includes('pdf')) {
          const blob = await res.blob();
          const a = document.createElement('a');
          const url = URL.createObjectURL(blob);
          a.href = url;
          a.download = ((meta.extracted_name || meta.name || 'documento').replace(/\.[^.]+$/, '')) + '.pdf';
          document.body.appendChild(a);
          a.click();
          a.remove();
          setTimeout(() => URL.revokeObjectURL(url), 1000);
          return;
        }
      } catch (_) {
        // fallback client
      }
    }

    // Client-side: print-optimized window (robust, no external service)
    const sourceHtml = state.htmlForPdf || (bodyEl ? bodyEl.innerHTML : '');
    if (!sourceHtml || !sourceHtml.trim()) {
      window.alert('Nessun contenuto convertibile in PDF.');
      return;
    }
    try {
      await loadScript('/assets/vendor/html2pdf/html2pdf.bundle.min.js');
    } catch (_) {
      // continue with print fallback
    }
    const filename = ((meta.extracted_name || meta.name || 'documento').replace(/\.[^.]+$/, '')) + '.pdf';
    if (window.html2pdf) {
      const node = document.createElement('div');
      node.className = 'file-viewer-print-root';
      node.innerHTML = sourceHtml;
      document.body.appendChild(node);
      try {
        await window.html2pdf().set({
          margin: 10,
          filename,
          image: { type: 'jpeg', quality: 0.95 },
          html2canvas: { scale: 2, useCORS: false },
          jsPDF: { unit: 'mm', format: 'a4', orientation: 'portrait' },
        }).from(node).save();
      } finally {
        node.remove();
      }
      return;
    }
    const win = window.open('', '_blank');
    if (!win) {
      window.alert('Consenti i popup per salvare in PDF, oppure usa la stampa del browser.');
      return;
    }
    win.document.write('<!doctype html><html><head><title>Anteprima · ' + filename + '</title>');
    win.document.write('<link rel="stylesheet" href="/assets/css/print-sheet.css?v=1">');
    win.document.write('<style id="print-page-rule">@page { size: A4 portrait; }</style>');
    win.document.write('</head><body>');
    win.document.write('<div class="actions" role="toolbar" aria-label="Anteprima di stampa">');
    win.document.write('<span class="actions-label">Anteprima di stampa</span>');
    win.document.write('<label class="orient">Orientamento <select data-print-orientation aria-label="Orientamento pagina">');
    win.document.write('<option value="portrait" selected>Verticale</option>');
    win.document.write('<option value="landscape">Orizzontale</option></select></label>');
    win.document.write('<button class="primary" type="button" data-print-action="print">Stampa</button>');
    win.document.write('<button type="button" data-print-action="close">Chiudi</button></div>');
    win.document.write('<article class="sheet" data-print-preview-sheet>');
    win.document.write(sourceHtml);
    win.document.write('</article></body></html>');
    win.document.close();
    win.focus();
    const pageRule = win.document.getElementById('print-page-rule');
    const orient = win.document.querySelector('[data-print-orientation]');
    const applyOrient = (value) => {
      const landscape = value === 'landscape';
      win.document.body.classList.toggle('print-landscape', landscape);
      if (pageRule) {
        pageRule.textContent = landscape
          ? '@page { size: A4 landscape; }'
          : '@page { size: A4 portrait; }';
      }
    };
    orient?.addEventListener('change', () => applyOrient(orient.value));
    win.document.querySelector('[data-print-action="print"]')?.addEventListener('click', () => {
      try { win.focus(); } catch (_) {}
      win.print();
    });
    win.document.querySelector('[data-print-action="close"]')?.addEventListener('click', () => {
      try { win.close(); } catch (_) {}
    });
  };

  document.querySelectorAll('[data-file-preview]').forEach((btn) => {
    btn.addEventListener('click', (event) => {
      event.preventDefault();
      openPreview(btn);
    });
  });

  closeBtn?.addEventListener('click', closeViewer);
  dialog.addEventListener('cancel', (event) => {
    event.preventDefault();
    closeViewer();
  });

  prevBtn?.addEventListener('click', async () => {
    if (!state.pdfDoc || state.pdfPage <= 1) return;
    state.pdfPage -= 1;
    await paintPdfPage();
  });
  nextBtn?.addEventListener('click', async () => {
    if (!state.pdfDoc || state.pdfPage >= state.pdfDoc.numPages) return;
    state.pdfPage += 1;
    await paintPdfPage();
  });
  zoomInBtn?.addEventListener('click', async () => {
    state.pdfScale = Math.min(3, state.pdfScale + 0.15);
    await paintPdfPage();
  });
  zoomOutBtn?.addEventListener('click', async () => {
    state.pdfScale = Math.max(0.5, state.pdfScale - 0.15);
    await paintPdfPage();
  });

  const runSearch = () => {
    if (!(searchInput instanceof HTMLInputElement)) return;
    const q = searchInput.value.trim().toLowerCase();
    if (!q) return;
    if (state.pdfDoc) {
      if (state.pdfText.toLowerCase().includes(q)) {
        setStatus('Trovato nella pagina corrente.', false);
      } else {
        setStatus('Nessuna occorrenza in questa pagina. Prova le altre pagine.', true);
      }
      return;
    }
    const root = bodyEl;
    if (!(root instanceof HTMLElement)) return;
    const text = root.innerText || '';
    if (text.toLowerCase().includes(q)) setStatus('Trovato nel documento.', false);
    else setStatus('Nessuna occorrenza trovata.', true);
  };
  searchGo?.addEventListener('click', runSearch);
  searchInput?.addEventListener('keydown', (event) => {
    if (event.key === 'Enter') {
      event.preventDefault();
      runSearch();
    }
  });

  pdfBtn?.addEventListener('click', () => {
    saveAsPdf().catch((err) => {
      window.alert(err && err.message ? err.message : 'Salvataggio PDF non riuscito.');
    });
  });
})();
