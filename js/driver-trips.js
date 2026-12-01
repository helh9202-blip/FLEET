(() => {
  const page = document.querySelector('.driver-trips-page');
  if (!page) return;
  const dialogs = [...page.querySelectorAll('.dt-dialog')];
  let editing = false;
  page.querySelectorAll('[data-trip-dialog]').forEach(button => {
    button.addEventListener('click', () => {
      const dialog = document.getElementById(button.dataset.tripDialog);
      if (!dialog || dialog.open) return;
      dialog.showModal();
      document.body.classList.add('dt-dialog-open');
    });
  });
  dialogs.forEach(dialog => {
    dialog.querySelectorAll('[data-close-dialog]').forEach(button => button.addEventListener('click', () => dialog.close()));
    dialog.addEventListener('close', () => {
      if (!dialogs.some(item => item.open)) document.body.classList.remove('dt-dialog-open');
    });
    dialog.addEventListener('click', event => {
      if (event.target !== dialog) return;
      const bounds = dialog.getBoundingClientRect();
      if (event.clientX < bounds.left || event.clientX > bounds.right || event.clientY < bounds.top || event.clientY > bounds.bottom) dialog.close();
    });
    dialog.querySelectorAll('input,select,textarea').forEach(field => field.addEventListener('input', () => { editing = true; }));
    dialog.querySelectorAll('form').forEach(form => {
      form.addEventListener('submit', event => {
        if (form.dataset.submitting) { event.preventDefault(); return; }
        if (!form.checkValidity()) return;
        form.dataset.submitting = 'true';
        const button = event.submitter;
        if (button) { button.disabled = true; button.setAttribute('aria-busy', 'true'); }
      });
    });
  });
  page.querySelectorAll('[data-completion-form]').forEach(form => {
    const issue = form.querySelector('[data-completion-issue]');
    const severity = issue.querySelector('[name="issue_priority"]');
    let lastDefault = '';
    const updateCondition = () => {
      const condition = form.querySelector('[name="vehicle_condition"]:checked').value;
      issue.hidden = condition === 'Good';
      issue.disabled = condition === 'Good';
      const defaultSeverity = condition === 'Defect Reported' ? 'Critical' : 'Medium';
      if (!lastDefault || severity.value === lastDefault) severity.value = defaultSeverity;
      lastDefault = defaultSeverity;
      issue.classList.toggle('is-defect', condition === 'Defect Reported');
    };
    form.querySelectorAll('[name="vehicle_condition"]').forEach(radio => radio.addEventListener('change', updateCondition));
    updateCondition();
  });
  const search = document.getElementById('driver-trips-search');
  const status = document.getElementById('driver-trips-status');
  const rows = [...page.querySelectorAll('[data-driver-trip]')];
  const filter = () => {
    const query = search.value.trim().toLowerCase();
    let visible = 0;
    rows.forEach(row => {
      row.hidden = !row.textContent.toLowerCase().includes(query) || (status.value !== '' && row.dataset.status !== status.value);
      if (!row.hidden) visible++;
    });
    document.getElementById('driver-trips-empty').hidden = visible > 0;
    document.getElementById('driver-trips-count').textContent = `Showing ${visible} trip${visible === 1 ? '' : 's'}${visible !== rows.length ? ` of ${rows.length}` : ''}`;
  };
  search.addEventListener('input', filter);
  status.addEventListener('change', filter);
  filter();
  const snapshot = Object.fromEntries(rows.filter(row => row.dataset.tripId).map(row => [row.dataset.tripId, row.dataset.status]));
  const refresh = async () => {
    if (document.hidden || editing || search.value || status.value || dialogs.some(dialog => dialog.open)) return;
    try {
      const response = await fetch(`${window.TC_BASE_URL}/actions/route-navigation-state.php`, {headers: {Accept: 'application/json'}});
      const data = await response.json();
      if (response.ok && data.ok && data.trips.some(trip => Object.hasOwn(snapshot, trip.id) && snapshot[trip.id] !== trip.status)) window.location.reload();
    } catch (_) { /* Keep the current view available while offline. */ }
  };
  window.setInterval(refresh, 5000);
  document.addEventListener('visibilitychange', refresh);
  window.addEventListener('pageshow', () => {
    dialogs.forEach(dialog => dialog.querySelectorAll('form[data-submitting]').forEach(form => {
      delete form.dataset.submitting;
      form.querySelectorAll('button[aria-busy]').forEach(button => { button.disabled = false; button.removeAttribute('aria-busy'); });
    }));
  });
})();
