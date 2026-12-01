(() => {
  if (!document.body.classList.contains('fleet-vehicles-module')) return;

  document.documentElement.classList.add('fleet-vehicles-motion-enabled');
  requestAnimationFrame(() => requestAnimationFrame(() => {
    document.body.classList.add('fleet-vehicles-motion-ready');
  }));

  document.querySelectorAll('.fleet-vehicles-page-shell tbody tr').forEach((row) => {
    row.addEventListener('pointerdown', () => row.classList.add('is-pressed'));
    ['pointerup', 'pointercancel', 'pointerleave'].forEach((eventName) => {
      row.addEventListener(eventName, () => row.classList.remove('is-pressed'));
    });
  });

  document.querySelectorAll('.fleet-vehicles-page-shell form:not(#vehicle-registration-form), .fleet-vehicles-module .tc-modal form').forEach((form) => {
    form.addEventListener('submit', (event) => {
      if (event.defaultPrevented || form.id === 'vehicle-registration-form') return;
      requestAnimationFrame(() => {
        if (event.defaultPrevented) return;
        const button = event.submitter || form.querySelector('button[type="submit"]');
        if (!button || button.classList.contains('va-unassign')) return;
        button.dataset.fvOriginalHtml = button.innerHTML;
        button.classList.add('is-loading');
        button.setAttribute('aria-busy', 'true');
        const label = button.textContent.trim();
        button.innerHTML = `<i class="bi bi-arrow-repeat" aria-hidden="true"></i><span>${label}</span>`;
      });
    });
  });

  const assignmentForm = document.getElementById('va-form');
  const maintenanceSearch = document.getElementById('maintenance-search');
  const maintenanceStatus = document.getElementById('maintenance-status');
  if (maintenanceSearch && maintenanceStatus) {
    const rows = [...document.querySelectorAll('[data-maintenance-record]')];
    const searchableRows = rows.map(row => ({row, text: row.textContent.toLowerCase()}));
    const filterMaintenance = () => {
      const query = maintenanceSearch.value.trim().toLowerCase();
      const status = maintenanceStatus.value;
      let visible = 0;
      searchableRows.forEach(({row, text}) => {
        row.hidden = !text.includes(query) || (status !== '' && row.dataset.status !== status);
        if (!row.hidden) visible++;
      });
      document.getElementById('maintenance-empty').hidden = visible > 0;
      document.getElementById('maintenance-record-count').textContent = `Showing ${visible} work order${visible === 1 ? '' : 's'}${visible !== rows.length ? ` of ${rows.length}` : ''}`;
    };
    maintenanceSearch.addEventListener('input', filterMaintenance);
    maintenanceStatus.addEventListener('change', filterMaintenance);
    filterMaintenance();
  }
  const selection = document.querySelector('.va-selection');
  if (assignmentForm && selection) {
    assignmentForm.addEventListener('change', (event) => {
      if (!event.target.matches('[name="vehicle_id"], #va-driver')) return;
      selection.classList.add('is-updating');
      requestAnimationFrame(() => requestAnimationFrame(() => selection.classList.remove('is-updating')));
    });
  }

  window.addEventListener('pageshow', () => {
    document.querySelectorAll('.fleet-vehicles-module .tc-btn.is-loading').forEach((button) => {
      if (button.dataset.fvOriginalHtml) button.innerHTML = button.dataset.fvOriginalHtml;
      delete button.dataset.fvOriginalHtml;
      button.classList.remove('is-loading');
      button.removeAttribute('aria-busy');
    });
  });
})();
