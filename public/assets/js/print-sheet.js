(() => {
  const params = new URLSearchParams(window.location.search);
  // Anteprima sempre: stampa solo su conferma. auto=1 resta per debug/legacy.
  const auto = params.get('auto') === '1';
  let printed = false;

  const pageRule = document.getElementById('print-page-rule');
  const orientSelect = document.querySelector('[data-print-orientation]');

  const applyOrientation = (value) => {
    const landscape = value === 'landscape';
    document.body.classList.toggle('print-landscape', landscape);
    if (pageRule instanceof HTMLStyleElement) {
      pageRule.textContent = landscape
        ? '@page { size: A4 landscape; }'
        : '@page { size: A4 portrait; }';
    }
  };

  const closePrint = () => {
    const openedForPrint = window.name === 'bizplan-print';
    if (openedForPrint) {
      try {
        window.close();
      } catch (_) {}
    }
    window.setTimeout(() => {
      if (openedForPrint) {
        try {
          if (window.closed) return;
        } catch (_) {}
      }
      if (window.history.length > 1) {
        window.history.back();
        return;
      }
      const fallback = new URL(window.location.href);
      fallback.searchParams.delete('stampa');
      fallback.searchParams.delete('auto');
      window.location.assign(fallback.pathname + (fallback.search ? fallback.search : ''));
    }, openedForPrint ? 150 : 0);
  };

  const printSheet = () => {
    if (printed) return;
    printed = true;
    try {
      window.focus();
    } catch (_) {}
    try {
      window.print();
    } catch (_) {
      printed = false;
    }
  };

  document.addEventListener('DOMContentLoaded', () => {
    if (orientSelect instanceof HTMLSelectElement) {
      applyOrientation(orientSelect.value);
      orientSelect.addEventListener('change', () => {
        applyOrientation(orientSelect.value);
      });
    }

    document.querySelector('[data-print-action="print"]')?.addEventListener('click', () => {
      printed = false;
      printSheet();
    });
    document.querySelector('[data-print-action="close"]')?.addEventListener('click', closePrint);
  });

  // Non chiudere l'anteprima al termine/annullo della dialog di sistema:
  // resta aperta finché l'utente non preme Chiudi.

  window.addEventListener('load', () => {
    if (!auto) return;
    window.requestAnimationFrame(() => {
      window.setTimeout(printSheet, 250);
    });
  });
})();
