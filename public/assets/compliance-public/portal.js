(() => {
let opener = null;
const modal = document.getElementById('sessionModal');
const close = modal.querySelector('.smodal-close');

function openSessionModal(data) {
  // ── Header ──────────────────────────────────────────────────
  const typeIcon  = data.type === 'afternoon' ? '🌤' : '🌅';
  const typeLabel = data.type === 'afternoon' ? 'SAP Session — Afternoon' : 'Compliance Session — Morning';
  document.getElementById('sm-date-type').innerHTML = typeIcon + ' &nbsp;' + typeLabel;
  document.getElementById('sm-title').textContent = data.title;

  const badge = document.getElementById('sm-status');
  badge.textContent = data.status.toUpperCase();
  badge.className = 'smodal-badge ' + data.status;

  // ── Meta grid ───────────────────────────────────────────────
  const metas = [];
  metas.push({ icon:'📅', label:'Date',       val: data.date      || '—' });
  metas.push({ icon:'🕐', label:'Time',       val: data.time      || '—' });
  metas.push({ icon:'⏱',  label:'Duration',   val: (data.duration || '30') + ' minutes' });
  if (data.facilitator) metas.push({ icon:'👤', label:'Facilitator', val: data.facilitator });
  if (data.location)    metas.push({ icon:'📍', label:'Location',    val: data.location });

  const grid = document.getElementById('sm-meta-grid');
  grid.innerHTML = metas.map(m => `
    <div class="smodal-meta-item">
      <span class="mi-icon">${m.icon}</span>
      <div><span class="mi-label">${m.label}</span><span class="mi-val">${escHtml(m.val)}</span></div>
    </div>`).join('');

  // ── Description ─────────────────────────────────────────────
  document.getElementById('sm-desc').textContent = data.description || 'No description available.';

  // ── Notes ───────────────────────────────────────────────────
  const notesWrap = document.getElementById('sm-notes-wrap');
  if (data.notes) {
    document.getElementById('sm-notes').textContent = data.notes;
    notesWrap.style.display = '';
  } else {
    notesWrap.style.display = 'none';
  }

  // ── Links ───────────────────────────────────────────────────
  const linksContainer = document.getElementById('sm-links');
  linksContainer.innerHTML = '';

  if (data.meeting_url) {
    linksContainer.innerHTML += `
      <a href="${escAttr(data.meeting_url)}" target="_blank" rel="noopener" class="smodal-link-btn meeting">
        <span class="slb-icon">🎥</span>
        <span class="slb-text">
          <span class="slb-title">Join Meeting</span>
          <span class="slb-sub">Click to open meeting link</span>
        </span>
        <span class="slb-arrow">↗</span>
      </a>`;
  }

  if (data.recording_url) {
    linksContainer.innerHTML += `
      <a href="${escAttr(data.recording_url)}" target="_blank" rel="noopener" class="smodal-link-btn recording">
        <span class="slb-icon">▶️</span>
        <span class="slb-text">
          <span class="slb-title">Watch Recording</span>
          <span class="slb-sub">Session recording available</span>
        </span>
        <span class="slb-arrow">↗</span>
      </a>`;
  }

  if (data.material_url) {
    linksContainer.innerHTML += `
      <a href="${escAttr(data.material_url)}" target="_blank" rel="noopener" class="smodal-link-btn material">
        <span class="slb-icon">🎥</span>
        <span class="slb-text">
          <span class="slb-title">Join Online</span>
          <span class="slb-sub">Online Compliance Training</span>
        </span>
        <span class="slb-arrow">↗</span>
      </a>`;
  }

  // Jika tidak ada link sama sekali
  if (!data.meeting_url && !data.recording_url && !data.material_url) {
    const statusMsg = data.status === 'upcoming'
      ? '🔗 Meeting link will be shared before the session.'
      : '⏳ Recording not yet available for this session.';
    linksContainer.innerHTML = `<div class="smodal-no-link">${statusMsg}</div>`;
  }

  // ── Open modal ──────────────────────────────────────────────
  document.getElementById('sessionModal').classList.add('open');
  document.body.style.overflow = 'hidden';
  close.focus();
}

function closeSessionModal() {
  document.getElementById('sessionModal').classList.remove('open');
  document.body.style.overflow = '';
  opener?.focus();
  opener = null;
}

function handleBackdropClick(e) {
  if (e.target === document.getElementById('sessionModal')) closeSessionModal();
}

// Escape helpers
function escHtml(s) {
  return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}
function escAttr(s) {
  return String(s).replace(/"/g,'&quot;').replace(/'/g,'&#39;');
}

function openFrom(card) {
  opener = card;
  openSessionModal(JSON.parse(card.dataset.session));
}
document.querySelectorAll('[data-session]').forEach(card => {
  card.addEventListener('click', () => openFrom(card));
  card.addEventListener('keydown', event => {
    if (event.key === 'Enter' || event.key === ' ') {
      event.preventDefault();
      openFrom(card);
    }
  });
});
close.addEventListener('click', closeSessionModal);
modal.addEventListener('click', handleBackdropClick);
document.addEventListener('keydown', event => {
  if (!modal.classList.contains('open')) return;
  if (event.key === 'Escape') closeSessionModal();
  if (event.key === 'Tab') {
    const controls = [...modal.querySelectorAll('button, a[href]')];
    if ((event.shiftKey && document.activeElement === controls[0]) || (!event.shiftKey && document.activeElement === controls.at(-1))) {
      event.preventDefault();
      (event.shiftKey ? controls.at(-1) : controls[0]).focus();
    }
  }
});
})();
