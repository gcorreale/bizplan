(() => {
  const params = new URLSearchParams(window.location.search);
  const auto = params.get('auto') !== '0';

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
    try {
      window.focus();
    } catch (_) {}
    window.print();
  };

  document.addEventListener('DOMContentLoaded', () => {
    document.querySelector('[data-print-action="print"]')?.addEventListener('click', printSheet);
    document.querySelector('[data-print-action="close"]')?.addEventListener('click', closePrint);
  });

  window.addEventListener('afterprint', () => {
    if (window.name === 'bizplan-print') {
      closePrint();
    }
  });

  window.addEventListener('load', () => {
    if (!auto) return;
    window.setTimeout(printSheet, 50);
  });
})();
