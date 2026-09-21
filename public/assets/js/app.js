document.addEventListener('submit', (event) => {
  const form = event.target;
  if (!(form instanceof HTMLFormElement)) return;
  if (form.dataset.confirm && !window.confirm(form.dataset.confirm)) {
    event.preventDefault();
  }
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
