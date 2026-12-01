(() => {
  const modal = document.getElementById('modal-trip-performance');
  if (!modal) return;
  // Keep the shared fixed modal outside animated page containers.
  document.body.appendChild(modal);
  // Presentation only: keep original submit controls associated with their form.
  const footer = modal.querySelector('.tc-card-footer');
  const evaluationActions = modal.querySelector('.performance-submit-actions');
  if (footer && evaluationActions) footer.appendChild(evaluationActions);
  modal.querySelector('[data-evidence-jump]')?.addEventListener('click', () => {
    const section = modal.querySelector('.performance-evidence-section');
    const add = Array.from(section.querySelectorAll('details')).find(el => el.querySelector('summary')?.textContent.trim() === 'Add Trip Evidence');
    if (add) add.open = true;
    section.scrollIntoView({block: 'start', behavior: 'smooth'});
  });
  // Build a separate description and criteria selector for every selected file.
  const uploadForm = modal.querySelector('.performance-upload-form');
  if (uploadForm) {
    const input = uploadForm.querySelector('input[type="file"]');
    const filesPanel = uploadForm.querySelector('.performance-selected-files');
    const message = uploadForm.querySelector('.performance-upload-message');
    const submit = uploadForm.querySelector('[data-upload-submit]');
    const urls = [];
    const renderFiles = () => {
      urls.splice(0).forEach(url => URL.revokeObjectURL(url));
      filesPanel.replaceChildren(); message.textContent = ''; submit.hidden = true;
      const files = Array.from(input.files || []), limit = Number(uploadForm.dataset.uploadLimit);
      if (files.length > limit) { message.textContent = `Only ${limit} upload slot(s) remain. Choose fewer files.`; return; }
      if (files.some(file => !file.size || file.size > 5 * 1024 * 1024 || !/\.(pdf|jpe?g|png)$/i.test(file.name))) {
        message.textContent = 'Choose PDF, JPG or PNG files no larger than 5 MB each.'; return;
      }
      files.forEach((file, index) => {
        const card = modal.querySelector('#performance-upload-template').content.cloneNode(true);
        card.querySelector('[data-file-name]').textContent = file.name;
        card.querySelector('[data-file-size]').textContent = `${(file.size / 1024).toFixed(1)} KB`;
        card.querySelectorAll('[data-field]').forEach(el => {
          const field = el.dataset.field;
          el.name = `uploads[${index}][${field}]${field === 'criteria' ? '[]' : ''}`;
        });
        if (file.type.startsWith('image/')) {
          const img = document.createElement('img'); const url = URL.createObjectURL(file); urls.push(url);
          img.src = url; img.alt = `Preview of ${file.name}`;
          card.querySelector('.performance-file-icon').replaceChildren(img);
        }
        filesPanel.appendChild(card);
      });
      submit.hidden = !files.length;
    };
    input.addEventListener('change', renderFiles);
    const dropzone = uploadForm.querySelector('.performance-upload-dropzone');
    dropzone.addEventListener('dragover', event => { event.preventDefault(); });
    dropzone.addEventListener('drop', event => {
      event.preventDefault(); if (input.disabled) return;
      input.files = event.dataTransfer.files; renderFiles();
    });
    uploadForm.addEventListener('submit', event => {
      if (!input.files?.length || submit.hidden) { event.preventDefault(); message.textContent ||= 'Choose supporting files first.'; return; }
      for (const card of filesPanel.querySelectorAll('.performance-upload-card')) {
        if (!card.querySelector('[data-field="criteria"]:checked')) {
          event.preventDefault(); message.textContent = 'Select at least one supported question for each file.';
          card.querySelector('[data-field="criteria"]')?.focus(); break;
        }
      }
    });
  }
  const form = modal.querySelector('#performance-evaluation-form');
  if (form) {
    const summary = document.createElement('div');
    summary.className = 'performance-validation-summary alert alert-warning';
    summary.setAttribute('role', 'alert'); summary.hidden = true; form.prepend(summary);
    const draftKey = `trip-questionnaire:v1:${modal.dataset.evaluationActor}:${modal.dataset.tripId}:${form.elements.revision.value}`;
    const fields = () => Array.from(form.elements).filter(el => /^(scores\[|delay_cause$|delay_notes$|change_reason$|remarks$)/.test(el.name));
    try {
      const draft = JSON.parse(sessionStorage.getItem(draftKey) || 'null');
      if (draft) fields().forEach(el => {
        if (!Object.hasOwn(draft, el.name) || el.disabled) return;
        if (['checkbox', 'radio'].includes(el.type)) el.checked = draft[el.name].includes(el.value);
        else el.value = draft[el.name][0] ?? '';
      });
    } catch (_) {}
    const saveDraft = () => {
      const data = {};
      fields().forEach(el => {
        if (el.disabled) return; data[el.name] ||= [];
        if (!['checkbox', 'radio'].includes(el.type) || el.checked) data[el.name].push(el.value);
      });
      try { sessionStorage.setItem(draftKey, JSON.stringify(data)); return true; } catch (_) { return false; }
    };
    const rows = Array.from(form.querySelectorAll('[data-criterion]'));
    const inspect = (row, finalize = false) => {
      if (row.dataset.excludedCriterion === 'true') return {excluded: true, issues: [], score: null, answered: false};
      const key = row.dataset.criterion, label = row.dataset.criterionLabel;
      const answer = row.querySelector('input[type="radio"]:checked');
      const score = answer && answer.dataset.score !== '' ? Number(answer.dataset.score) : null;
      const notes = form.elements[`scores[${key}][notes]`];
      const issues = []; const add = (el, text) => issues.push({el, message: `${label}: ${text}`});
      if (score === null) {
        if (finalize && Number(row.dataset.weight) > 0) add(answer || row.querySelector('input[type="radio"]'), 'choose a supported answer before final approval.');
        return {issues, score, answered: false};
      }
      if (!notes.value.trim()) add(notes, 'explain the answer and reference its evidence.');
      const chosen = Array.from(row.querySelectorAll('input[type="checkbox"]:checked:not(:disabled)'));
      const kinds = chosen.flatMap(el => el.dataset.evidenceKind === 'Supporting Document' && el.dataset.includesPod === '1' ? ['Supporting Document', 'POD'] : [el.dataset.evidenceKind]);
      if (!chosen.length) add(answer, 'select verified evidence; uploading alone is insufficient.');
      if (key === 'completion' && (!kinds.includes('Delivery Verification') || !kinds.includes('POD'))) add(answer, 'select both Delivery Verification and POD evidence.');
      if (key === 'fuel') {
        if (!kinds.includes('Fuel') || !(Number(form.dataset.distanceKm) > 0) || (!chosen.some(el => el.dataset.sourceTable === 'route_history' && el.dataset.evidenceKind === 'Fuel') && !kinds.includes('Supporting Document'))) add(answer, 'recorded distance and actual consumption evidence are required; purchased liters alone are insufficient.');
        if (answer.value !== 'legacy') {
          const target = form.elements['scores[fuel][target_liters]'], actual = form.elements['scores[fuel][actual_liters]'];
          if (!(Number(target.value) > 0) || !(Number(actual.value) > 0)) add(target, 'enter the documented positive target and actual consumption in liters.');
          else {
            const ratio = Number(actual.value) / Number(target.value);
            const expected = ratio <= 1.00000001 ? '4' : ratio <= 1.10000001 ? '3' : ratio <= 1.20000001 ? '2' : ratio <= 1.30000001 ? '1' : '0';
            if (answer.value !== expected) add(answer, 'the answer must match actual consumption compared with the target.');
          }
        }
      }
      if (key === 'on_time') {
        const cause = form.elements.delay_cause, timed = form.dataset.deliveryVariance !== '', variance = Number(form.dataset.deliveryVariance);
        const legacyOutcome = row.dataset.legacyOutcome;
        const late = answer.value === 'legacy' ? (legacyOutcome ? legacyOutcome === 'late' : timed && variance > 0) : answer.value !== '4';
        if (answer.value !== 'legacy' && timed && ((answer.value === '4' && variance > 0) || (answer.value !== '4' && variance <= 0))) add(answer, 'the answer conflicts with the recorded arrival time. Resolve the arrival record first.');
        if (['3','2','1','0'].includes(answer.value) && cause.value !== 'Driver') add(cause, 'driver-caused delay requires reviewed Driver responsibility.');
        if (answer.value === 'external' && cause.value !== 'External') add(cause, 'select External responsibility and document the reason.');
        if (late && ['Unknown','None'].includes(cause.value)) add(cause, 'review delay responsibility or leave the answer Not Evaluated.');
        if (late && cause.value === 'External' && score < 100) add(answer, 'external delays cannot penalize the driver.');
        if ((!timed || late || (answer.value === 'legacy' && legacyOutcome)) && !kinds.includes('Supporting Document')) add(answer, 'select a verified receiving / delay supporting document.');
        if (timed && !late && !(answer.value === 'legacy' && legacyOutcome) && !kinds.includes('Arrival')) add(answer, 'select verified Arrival evidence.');
        if (timed && ['3','2','1'].includes(answer.value)) {
          const expected = variance <= 15 ? '3' : variance <= 60 ? '2' : '1';
          if (answer.value !== expected) add(answer, 'choose the delay band matching the recorded minutes.');
        }
      }
      return {issues, score, answered: true};
    };
    const update = () => {
      let total = 0, applicable = 0, answered = 0, supported = 0, complete = true; const parts = [];
      rows.forEach(row => {
        const result = inspect(row), max = Number(row.dataset.weight);
        if (result.excluded) return;
        applicable += max;
        if (result.answered) answered++;
        if (result.score !== null && !result.issues.length) {
          supported++; const earned = result.score * max / 100; total += earned; parts.push(earned.toFixed(2));
        } else if (max > 0) complete = false;
      });
      form.querySelector('[data-performance-total]').textContent = complete && applicable > 0 ? `${(total * 100 / applicable).toFixed(2)}%` : 'Not Evaluated';
      form.querySelector('[data-performance-calculation]').textContent = complete && applicable > 0 ? `${parts.join(' + ')} = ${total.toFixed(2)} / ${applicable}%${applicable !== 100 ? ' (normalized to 100%)' : ''}` : 'Complete the applicable questions with verified evidence and explanations.';
      form.querySelector('[data-performance-progress]').textContent = `${answered} of ${rows.length} answered · ${supported} supported`;
    };
    const validate = finalize => {
      const issues = rows.flatMap(row => inspect(row, finalize).issues);
      if (form.dataset.deliveryVariance !== '' && Number(form.dataset.deliveryVariance) > 0 && form.elements.delay_cause.value !== 'Unknown' && !form.elements.delay_notes.value.trim()) issues.push({el: form.elements.delay_notes, message: 'Delay Explanation: explain the reviewed cause of delay.'});
      form.querySelectorAll('[aria-invalid]').forEach(el => el.removeAttribute('aria-invalid'));
      summary.replaceChildren(); summary.hidden = !issues.length;
      if (issues.length) {
        const title = document.createElement('strong'); title.textContent = 'Review these items before submitting:'; summary.appendChild(title);
        const list = document.createElement('ul');
        issues.forEach(({el, message}) => {
          el?.setAttribute('aria-invalid', 'true');
          const item = document.createElement('li'), link = document.createElement('button'); link.type = 'button'; link.className = 'performance-validation-link'; link.textContent = message;
          link.addEventListener('click', () => { el?.focus(); el?.scrollIntoView({block: 'center'}); }); item.appendChild(link); list.appendChild(item);
        }); summary.appendChild(list);
      }
      return issues;
    };
    let attempted = false, finalize = false;
    form.addEventListener('input', () => { saveDraft(); update(); if (attempted) validate(finalize); });
    form.addEventListener('change', () => { saveDraft(); update(); if (attempted) validate(finalize); });
    modal.querySelector('[data-performance-draft]')?.addEventListener('click', () => {
      form.querySelector('[data-draft-status]').textContent = saveDraft() ? 'Draft saved in this browser tab. It has not been submitted.' : 'Browser storage is unavailable. Keep this form open to retain your answers.';
    });
    form.addEventListener('submit', event => {
      attempted = true; finalize = event.submitter?.value === 'finalize'; saveDraft();
      if (validate(finalize).length) { event.preventDefault(); summary.scrollIntoView({block: 'start', behavior: 'smooth'}); }
    });
    update();
  }
  const priorOverflow = document.body.style.overflow;
  document.body.style.overflow = 'hidden';
  const closeButtons = Array.from(modal.querySelectorAll('[data-performance-close]'));
  const close = () => {
    modal.classList.remove('show');
    document.body.style.overflow = priorOverflow;
    const url = new URL(window.location.href);
    url.searchParams.delete('trip');
    window.history.replaceState(null, '', url);
    const link = Array.from(document.querySelectorAll('[aria-haspopup="dialog"]')).find(item => new URL(item.href).searchParams.get('trip') === modal.dataset.tripId);
    link?.focus();
  };
  closeButtons.forEach(button => button.addEventListener('click', close));
  modal.addEventListener('click', event => { if (event.target === modal) close(); });
  document.addEventListener('keydown', event => {
    if (!modal.classList.contains('show')) return;
    if (event.key === 'Escape') { event.preventDefault(); close(); return; }
    if (event.key !== 'Tab') return;
    const controls = Array.from(modal.querySelectorAll('a[href],button,input,textarea,select,summary,[tabindex="0"]')).filter(item => !item.disabled && item.getClientRects().length);
    const first = controls[0], last = controls[controls.length - 1];
    if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last?.focus(); }
    else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first?.focus(); }
  });
  closeButtons[0]?.focus();
})();
