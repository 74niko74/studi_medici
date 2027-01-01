/* Prontuario prodotti */
let prontuarioPage = 1;
let prontuarioSearchTimer = null;

async function reloadProntuario() {
  const q = ($('#prontuario-cerca')?.value || '').trim();
  const tipo = $('#prontuario-tipo')?.value || 'Tutti';
  const fascia = $('#prontuario-fascia')?.value || 'Tutti';
  const params = new URLSearchParams({ limit: '30', page: String(prontuarioPage) });
  if (q) params.set('q', q);
  if (tipo !== 'Tutti') params.set('tipo', tipo);
  if (fascia !== 'Tutti') params.set('fascia', fascia);
  const r = await api('prodotti.php?' + params.toString());
  state.prodotti = r.prodotti || [];
  state.prontuarioTotale = r.totale || 0;
  state.prontuarioPages = r.pages || 1;
  state.prontuarioPage = r.page || 1;
  prontuarioPage = state.prontuarioPage;
  renderProntuario();
}

async function renderProntuario() {
  await aggiornaSyncStatus(true);
  const prodotti = state.prodotti || [];
  const filtrati = prodotti;

  const tbody = $('#prontuario-body');
  if (!tbody) return;
  if (!filtrati.length) {
    tbody.innerHTML = '<tr><td colspan="7" class="muted">Nessun prodotto trovato.</td></tr>';
  } else {
    tbody.innerHTML = filtrati.map(p => `
      <tr class="prontuario-row">
        <td data-label="Nome" class="prontuario-nome"><b>${esc(p.nome)}</b></td>
        <td data-label="Principio attivo" class="prontuario-principio">${esc(p.principio_attivo || '—')}</td>
        <td data-label="Fascia" class="prontuario-fascia"><span class="prontuario-fascia-badge fascia-${esc(p.fascia || 'N')}">${esc(p.fascia || '—')}</span></td>
        <td data-label="Codice AIC" class="prontuario-aic"><span>${esc(p.codice_aic || '—')}</span></td>
        <td data-label="ATC" class="prontuario-atc">${(p.atc_anagrafica || []).map(a => `<b>${esc(a.codice)}</b><small>${esc(a.descrizione)}</small>`).join('') || `<span>${esc(p.atc || '—')}</span>`}</td>
        <td data-label="Tipo" class="prontuario-tipo"><span class="badge prodotto-${esc(p.tipo || 'Farmaco').replace(/[^a-z0-9]+/gi, '-').toLowerCase()}">${esc(p.tipo || 'Farmaco')}</span></td>
        <td data-label="Azioni" class="prontuario-actions">
          <button class="btn small" data-id="${p.id}" data-action="modifica">${ico('edit')} Modifica</button>
          <button class="btn small danger" data-id="${p.id}" data-action="elimina">${ico('trash')} Elimina</button>
        </td>
      </tr>
    `).join('');
  }
  const totale = state.prontuarioTotale || 0;
  const pages = state.prontuarioPages || 1;
  const page = state.prontuarioPage || 1;
  const start = totale ? ((page - 1) * 30) + 1 : 0;
  const end = totale ? Math.min(page * 30, totale) : 0;
  $('#prontuario-nota').textContent = totale
    ? `Prodotti ${start}-${end} di ${totale}`
    : 'Nessun prodotto trovato.';
  $('#prontuario-paginazione').innerHTML = `
    <button id="prontuario-prev" class="btn small" ${page <= 1 ? 'disabled' : ''}>Precedente</button>
    <span class="muted">Pagina ${page} di ${pages}</span>
    <button id="prontuario-next" class="btn small" ${page >= pages ? 'disabled' : ''}>Successiva</button>`;
  $('#prontuario-prev')?.addEventListener('click', () => {
    if (prontuarioPage > 1) { prontuarioPage--; reloadProntuario(); }
  });
  $('#prontuario-next')?.addEventListener('click', () => {
    if (prontuarioPage < pages) { prontuarioPage++; reloadProntuario(); }
  });

  $$('#prontuario-body button[data-action="modifica"]').forEach(b => {
    b.addEventListener('click', () => {
      const p = prodotti.find(x => +x.id === +b.dataset.id);
      if (!p) return;
      apriFormProdotto(p);
    });
  });

  $$('#prontuario-body button[data-action="elimina"]').forEach(b => {
    b.addEventListener('click', async () => {
      if (!confirm('Sei sicuro di voler eliminare questo prodotto?')) return;
      try {
        await api('prodotti.php', { json: { action: 'delete', id: +b.dataset.id } });
        await reloadProntuario();
      } catch (e) {
        alert(e.error || 'Errore durante l\'eliminazione');
      }
    });
  });
}

async function aggiornaSyncStatus(auto = false) {
  try {
    const r = await api('prontuario_sync.php?action=status');
    const s = r.sync || {};
    const el = $('#prontuario-sync-status');
    if (el) {
      if (!s.ultima_sync) el.textContent = 'Prontuario non ancora sincronizzato con i dati AIFA.';
      else el.textContent = `Ultima sincronizzazione AIFA: ${s.ultima_sync} · Stato: ${s.stato} · ${s.righe_farmaci || 0} farmaci, ${s.righe_atc || 0} voci ATC.`;
    }
    if (auto && (!s.ultima_sync || s.stato !== 'ok' || (Date.now() - new Date(s.ultima_sync.replace(' ', 'T')).getTime()) > 86400000)) {
      await sincronizzaAifa();
    }
  } catch (e) {
    const el = $('#prontuario-sync-status');
    if (el) el.textContent = 'Stato sincronizzazione AIFA non disponibile.';
  }
}

async function sincronizzaAifa() {
  const btn = $('#prontuario-sync-aifa');
  if (btn) { btn.disabled = true; btn.textContent = 'Sincronizzazione in corso…'; }
  try {
    const r = await api('prontuario_sync.php?action=sync', { json: { action: 'sync' } });
    await reloadProntuario();
    await aggiornaSyncStatus(false);
    alert(`Sincronizzazione completata: ${r.sync.righe_farmaci} farmaci, ${r.sync.righe_atc} voci ATC, ${r.sync.collegamenti_atc} collegamenti.`);
  } catch (e) {
    alert(e.error || 'Errore durante la sincronizzazione AIFA');
  } finally {
    if (btn) { btn.disabled = false; btn.textContent = 'Sincronizza AIFA'; }
  }
}

$('#prontuario-sync-aifa')?.addEventListener('click', sincronizzaAifa);

function aggiornaCampiProdotto() {
  const f = $('#form-prodotto');
  if (!f) return;
  const principio = f.elements.principio_attivo;
  const farmaco = f.elements.tipo.value === 'Farmaco';
  principio.required = farmaco;
  $('#prodotto-campi-farmaco').textContent = farmaco
    ? 'Principio attivo obbligatorio per i farmaci.'
    : 'Per integratori, parafarmaci, dermocosmesi e dispositivi medici i campi del farmaco sono facoltativi.';
}

function apriFormProdotto(p = null) {
  const f = $('#form-prodotto');
  f.reset();
  f.elements.id.value = p?.id || '';
  f.elements.nome.value = p?.nome || '';
  f.elements.tipo.value = p?.tipo || 'Farmaco';
  f.elements.principio_attivo.value = p?.principio_attivo || '';
  f.elements.codice_aic.value = p?.codice_aic || '';
  f.elements.fascia.value = p?.fascia || '';
  f.elements.atc.value = p?.atc || '';
  f.elements.forma.value = p?.forma || '';
  f.elements.confezione.value = p?.confezione || '';
  f.elements.ditta.value = p?.ditta || '';
  $('#prodotto-dlg-title').textContent = p ? 'Modifica prodotto' : 'Nuovo prodotto';
  aggiornaCampiProdotto();
  openDlg('#dlg-prodotto');
}

$('#form-prodotto')?.elements.tipo.addEventListener('change', aggiornaCampiProdotto);

$('#prontuario-aggiungi')?.addEventListener('click', () => apriFormProdotto());

$('#form-prodotto')?.addEventListener('submit', async e => {
  e.preventDefault();
  const f = e.currentTarget;
  const payload = {
    action: f.elements.id.value ? 'update' : 'create',
    id: f.elements.id.value ? +f.elements.id.value : 0,
    nome: f.elements.nome.value.trim(),
    tipo: f.elements.tipo.value,
    principio_attivo: f.elements.principio_attivo.value.trim(),
    codice_aic: f.elements.codice_aic.value.trim(),
    fascia: f.elements.fascia.value.trim(),
    atc: f.elements.atc.value.trim(),
    forma: f.elements.forma.value.trim(),
    confezione: f.elements.confezione.value.trim(),
    ditta: f.elements.ditta.value.trim(),
    dati_origine: {
      nome: f.elements.nome.value.trim(),
      tipo: f.elements.tipo.value,
      principio_attivo: f.elements.principio_attivo.value.trim(),
      codice_aic: f.elements.codice_aic.value.trim(),
      fascia: f.elements.fascia.value.trim(),
      atc: f.elements.atc.value.trim(),
      forma: f.elements.forma.value.trim(),
      confezione: f.elements.confezione.value.trim(),
      ditta: f.elements.ditta.value.trim()
    }
  };
  try {
    await api('prodotti.php', { json: payload });
    closeDlg('#dlg-prodotto');
    await reloadProntuario();
  } catch (err) {
    alert(err.error || 'Errore durante il salvataggio del prodotto');
  }
});

function parseCsv(text) {
  text = text.replace(/^\uFEFF/, '').replace(/\r\n/g, '\n').replace(/\r/g, '\n');
  const firstLines = text.split('\n').slice(0, 5).join('\n');
  const separators = [';', '\t', ','];
  const separator = separators.sort((a, b) =>
    (firstLines.split(b).length - 1) - (firstLines.split(a).length - 1))[0];
  const rows = [];
  let row = [], value = '', quoted = false;
  for (let i = 0; i < text.length; i++) {
    const char = text[i];
    if (char === '"') {
      if (quoted && text[i + 1] === '"') { value += '"'; i++; }
      else quoted = !quoted;
    } else if (char === separator && !quoted) {
      row.push(value); value = '';
    } else if (char === '\n' && !quoted) {
      row.push(value); if (row.some(v => v.trim())) rows.push(row); row = []; value = '';
    } else {
      value += char;
    }
  }
  if (value || row.length) { row.push(value); if (row.some(v => v.trim())) rows.push(row); }
  if (!rows.length) return null;
  const header = rows.shift().map(v => v.trim());
  return rows.map(values => ({ header, values }));
}

$('#prontuario-fascia')?.addEventListener('change', () => { prontuarioPage = 1; reloadProntuario(); });
$('#prontuario-tipo')?.addEventListener('change', () => { prontuarioPage = 1; reloadProntuario(); });
$('#prontuario-cerca')?.addEventListener('input', () => {
  clearTimeout(prontuarioSearchTimer);
  prontuarioSearchTimer = setTimeout(() => { prontuarioPage = 1; reloadProntuario(); }, 300);
});

$('#prontuario-importa-atc')?.addEventListener('click', () => {
  const input = document.createElement('input');
  input.type = 'file';
  input.accept = '.csv,text/csv';
  input.addEventListener('change', async () => {
    const file = input.files?.[0];
    if (!file) return;
    try {
      const text = await file.text();
      const rows = parseCsv(text);
      if (!rows) throw new Error('Il file ATC non contiene righe leggibili');
      const r = await api('atc.php?action=import', { json: { rows } });
      await reloadProntuario();
      alert(`Importate ${r.importati} voci ATC, ${r.collegamenti} correlazioni create`);
    } catch (e) {
      alert(e.error || e.message || 'Errore durante l\'importazione ATC');
    }
  });
  input.click();
});

$('#prontuario-correlazione-atc')?.addEventListener('click', async () => {
  try {
    const r = await api('atc.php?action=correlate', { json: {} });
    await reloadProntuario();
    alert(`Correlazioni ATC create: ${r.collegamenti}`);
  } catch (e) {
    alert(e.error || 'Errore durante la correlazione ATC');
  }
});

$('#prontuario-importa')?.addEventListener('click', () => {
  const input = document.createElement('input');
  input.type = 'file';
  input.accept = '.csv,.txt,.tsv,text/csv,text/plain';
  input.addEventListener('change', async () => {
    const file = input.files?.[0];
    if (!file) return;
    try {
      const text = await file.text();
      const rows = parseCsv(text);
      if (!rows) throw new Error('Il file non contiene righe leggibili');
      const r = await api('prodotti.php', { json: { action: 'import', rows } });
      await reloadProntuario();
      alert(`Importati/aggiornati ${r.importati} prodotti dal dataset`);
    } catch (e) {
      alert(e.error || e.message || 'Errore durante l\'importazione');
    }
  });
  input.click();
});
