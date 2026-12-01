(() => {
  if (!document.body.classList.contains('driver-trip-monitoring-module')) return;

  const viewToggle = document.querySelector('.driver-view-toggle');
  if (viewToggle) {
    const table = document.getElementById('drivers-table-view');
    const cards = document.getElementById('drivers-grid-container');
    const buttons = [...viewToggle.querySelectorAll('[data-driver-view]')];
    const setView = (view, persist = false) => {
      if (!['table', 'cards'].includes(view)) view = 'table';
      table.hidden = view !== 'table';
      cards.hidden = view !== 'cards';
      buttons.forEach(button => button.setAttribute('aria-pressed', String(button.dataset.driverView === view)));
      if (persist) {
        try { localStorage.setItem(viewToggle.dataset.viewStorage, view); } catch (_) { /* Layout switching still works when storage is unavailable. */ }
      }
    };
    let savedView = 'table';
    try { savedView = localStorage.getItem(viewToggle.dataset.viewStorage) || 'table'; } catch (_) { /* Use the default table. */ }
    setView(savedView);
    buttons.forEach(button => button.addEventListener('click', () => setView(button.dataset.driverView, true)));
  }

  document.documentElement.classList.add('driver-trip-motion-enabled');

  if (document.body.classList.contains('trip-performance-page') && typeof Chart !== 'undefined') {
    const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    Chart.defaults.animation = {
      duration: reduceMotion ? 0 : 850,
      easing: 'easeOutQuart',
      delay: (context) => reduceMotion ? 0 : (context.type === 'data' ? context.dataIndex * 65 : 0),
    };
    Chart.defaults.interaction = { mode: 'nearest', intersect: false };
  }

  requestAnimationFrame(() => requestAnimationFrame(() => {
    document.body.classList.add('driver-trip-motion-ready');
  }));

  document.querySelectorAll('#drivers-grid-container .tc-card').forEach((card) => {
    card.addEventListener('pointerdown', () => card.classList.add('is-pressed'));
    ['pointerup', 'pointercancel', 'pointerleave'].forEach((eventName) => {
      card.addEventListener(eventName, () => card.classList.remove('is-pressed'));
    });
  });
})();
