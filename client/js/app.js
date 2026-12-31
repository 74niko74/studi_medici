/* Gestionale Studio Medico Polispecialistico — client AJAX */
'use strict';

const $ = (s, el = document) => el.querySelector(s);
const $$ = (s, el = document) => [...el.querySelectorAll(s)];
const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const eur = n => new Intl.NumberFormat('it-IT', { style: 'currency', currency: 'EUR' }).format(Number(n) || 0);
const fmtDate = iso => { const [y, m, d] = (iso || '').split('-'); return d ? `${d}/${m}/${y}` : ''; };

/* Date LOCALI: mai toISOString() per i giorni (shifta di un giorno con fusi tipo UTC+1) */
const ymd = dt => `${dt.getFullYear()}-${String(dt.getMonth() + 1).padStart(2, '0')}-${String(dt.getDate()).padStart(2, '0')}`;
const oggi = () => ymd(new Date());

/* Icone SVG (sprite in index.php) */
const ico = n => `<svg class="ic"><use href="#i-${n}"/></svg>`;

const state = {
  utente: null, csrfToken: '', specialita: [], medici: [], prodotti: [],
  calDate: null, calView: 'mese', calMedico: '', pazienteCorrente: null, payTab: 'insoluti'
};
state.calDate = oggi();
const isContabileRole = u => u && ['segreteria', 'superadmin'].includes(u.ruolo);

/* Palette colori per specialità (calendario, card, legenda) */
const ROOM_COLORS = {};
function specColor(spec) {
  if (!spec) return '#64748b';
  // palette ben distribuita: ogni specialità un colore proprio, distinguibile a colpo d'occhio
  const map = {
    'Neurologia':          '#0891b2',  // ciano
    'Cardiologia':         '#dc2626',  // rosso
    'Dermatologia':        '#9333ea',  // viola
    'Ginecologia':         '#db2777',  // rosa
    'Ortopedia':           '#2563eb',  // blu
    'Oculistica':          '#d97706',  // ambra
    'Pediatria':           '#16a34a',  // verde
    'Otorinolaringoiatria':'#c026d3',  // magenta
    'Medicina interna':    '#65a30d',  // lime
    'Endocrinologia':      '#0d9488',  // verde acqua
    'Urologia':            '#1d4ed8',  // blu scuro
    'Gastroenterologia':   '#ea580c',  // arancio
    'Psichiatria':         '#a21caf',  // fucsia
    'Pneumologia':         '#4f46e5',  // indaco
    'Reumatologia':        '#84cc16',  // verde lime
    'Chirurgia':           '#78716c',  // grigio caldo
    'Odontoiatria':        '#0ea5e9',  // azzurro
    'Medicina del lavoro': '#a16207',  // ocra
    // altre ambulatoriali richieste (elenco esteso in install.php)
    'Allergologia':        '#ca8a04',  // senape
    'Angiologia':          '#b91c1c',  // rosso scuro
    'Nefrologia':          '#0369a1',  // azzurro petrolio
    'Geriatria':           '#57534e',  // grigio pietra
    'Malattie infettive e tropicali': '#9a3412',  // ruggine
    'Medicina sportiva':   '#059669',  // smeraldo
    'Medicina fisica e riabilitativa': '#7c3aed',  // viola acceso
    'Neuropsichiatria infantile': '#e11d48'  // rosso lacca
  };
  if (!map[spec]) {
    // hue deterministico dal nome: stessa specialità → stesso colore, diverse → quasi mai uguali
    let h = 0;
    for (let i = 0; i < spec.length; i++) h = (h * 31 + spec.charCodeAt(i)) % 360;
    map[spec] = ROOM_COLORS[spec] = `hsl(${h} 60% 42%)`;
  }
  return map[spec];
}

/* Icone mediche per specialità */
const SPEC_ICONS = {
  Neurologia: 'brain', Cardiologia: 'heart', Dermatologia: 'hand',
  Ginecologia: 'baby', Oculistica: 'eye', Ortopedia: 'bone',
  Pediatria: 'baby', Otorinolaringoiatria: 'activity',
  'Medicina interna': 'activity', Endocrinologia: 'flask',
  Urologia: 'activity', Gastroenterologia: 'flask',
  Psichiatria: 'brain', Pneumologia: 'activity', Reumatologia: 'bone',
  Chirurgia: 'activity', Odontoiatria: 'pill',
  'Medicina del lavoro': 'card',
  // altre ambulatoriali richieste — icone scelte tra quelle dello sprite SVG
  'Allergologia': 'pill', 'Angiologia': 'heart',
  'Nefrologia': 'flask', 'Geriatria': 'users',
  'Malattie infettive e tropicali': 'alert', 'Medicina sportiva': 'activity',
  'Medicina fisica e riabilitativa': 'refresh', 'Neuropsichiatria infantile': 'baby'
};
function specIcon(spec) { return SPEC_ICONS[spec] || 'activity'; }

/* Chip specialità colorata con icona medica */
function chipSpec(spec) {
  if (!spec) return '';
  const c = specColor(spec);
  return `<span class="spec" style="background:${c}1a;color:${c}">${ico(specIcon(spec))}${esc(spec)}</span>`;
}

/* ---------- Autocompletamento ricerca pazienti ---------- */
const searchSuggestionTimers = {};

function attachPatientAutocomplete(inputId, suggestionsId, onSelect) {
  const input = $('#' + inputId);
  const box = $('#' + suggestionsId);
  if (!input || !box) return;
  let activeIndex = -1;

  async function loadSuggestions() {
    const q = input.value.trim();
    activeIndex = -1;
    if (q.length < 2) { box.innerHTML = ''; box.classList.add('hidden'); return; }
    try {
      const specSelectId = inputId === 'pz-search' ? 'pz-specialita'
        : inputId === 'rx-search' ? 'rx-specialita' : '';
      const spec = specSelectId ? ($('#' + specSelectId).value || '') : '';
      const r = await api(`pazienti.php?action=list&q=${encodeURIComponent(q)}${spec ? '&specialita_id=' + encodeURIComponent(spec) : ''}`);
      const pazienti = r.pazienti || [];
      box.innerHTML = pazienti.length ? pazienti.slice(0, 10).map((p, i) => `
        <button type="button" class="search-autocomplete-item" data-index="${i}" data-paziente-id="${p.id}" data-name="${esc(p.cognome + ' ' + p.nome)}">
          ${ico('users')}<span><b>${esc(p.cognome)} ${esc(p.nome)}</b><small>${esc(p.specialita)} · ${p.data_nascita ? fmtDate(p.data_nascita) : 'data di nascita non indicata'} · ${esc(p.telefono || 'telefono non disponibile')}</small></span>
        </button>`).join('') : '<div class="search-autocomplete-empty">Nessun paziente trovato.</div>';
      box.classList.remove('hidden');
      if (window.matchMedia('(max-width: 820px)').matches) {
        box.style.position = 'fixed';
        box.style.top = `${Math.round(input.getBoundingClientRect().bottom + 4)}px`;
        box.style.maxHeight = '34vh';
      } else {
        box.style.removeProperty('position');
        box.style.removeProperty('top');
        box.style.removeProperty('max-height');
      }
      $$('.search-autocomplete-item', box).forEach(item => item.addEventListener('mousedown', e => {
        e.preventDefault();
        selectSuggestion(item);
      }));
    } catch (err) {
      box.innerHTML = '<div class="search-autocomplete-empty">Ricerca non disponibile.</div>';
      box.classList.remove('hidden');
    }
  }

  function selectSuggestion(item) {
    input.value = item.dataset.name;
    box.classList.add('hidden');
    activeIndex = -1;
    if (onSelect) onSelect(item.dataset.pazienteId, item.dataset.name);
    input.dispatchEvent(new Event('input', { bubbles: true }));
  }

  input.addEventListener('input', () => {
    clearTimeout(searchSuggestionTimers[inputId]);
    searchSuggestionTimers[inputId] = setTimeout(loadSuggestions, 300);
  });
  input.addEventListener('keydown', e => {
    const items = $$('.search-autocomplete-item', box);
    if (!items.length) return;
    if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
      e.preventDefault();
      activeIndex = e.key === 'ArrowDown'
        ? Math.min(activeIndex + 1, items.length - 1)
        : Math.max(activeIndex - 1, 0);
      items.forEach((item, i) => item.classList.toggle('active', i === activeIndex));
      items[activeIndex]?.scrollIntoView({ block: 'nearest' });
    } else if (e.key === 'Enter' && activeIndex >= 0) {
      e.preventDefault();
      selectSuggestion(items[activeIndex]);
    } else if (e.key === 'Escape') {
      box.classList.add('hidden');
    }
  });
  input.addEventListener('blur', () => setTimeout(() => box.classList.add('hidden'), 150));
}

/* ---------- API ---------- */
async function api(path, opts = {}) {
  const init = { credentials: 'same-origin', ...opts };
  const method = (opts.json ? 'POST' : (opts.method || 'GET')).toUpperCase();
  if (method === 'POST' && state.csrfToken) {
    init.headers = { ...(init.headers || {}), 'X-CSRF-Token': state.csrfToken };
  }
  if (opts.json) { init.method = 'POST'; init.headers = { 'Content-Type': 'application/json', ...(init.headers || {}) }; init.body = JSON.stringify(opts.json); }
  let res, data;
  try {
    res = await fetch('api/' + path, init);
    data = await res.json();
  } catch (e) { throw { error: 'Errore di rete: controlla che Apache e MySQL siano attivi' }; }
  if (res.status === 401 && state.utente) { showLogin(); }
  if (!res.ok || data.ok === false) throw data;
  return data;
}

/* ---------- Login ---------- */
function showLogin() {
  state.utente = null;
  $('#view-app').classList.add('hidden');
  $('#view-login').classList.remove('hidden');
}
function showApp() {
  $('#view-login').classList.add('hidden');
  $('#view-app').classList.remove('hidden');
  const u = state.utente;
  const ruolo = u.ruolo === 'medico' ? u.specialita :
    u.ruolo === 'superadmin' ? 'Super amministratore' : 'Segreteria';
  const ini = u.nome_completo.trim().split(/\s+/).slice(0, 2).map(x => x[0].toUpperCase()).join('');
  $('#user-info').innerHTML = `<span class="userchip">
      <span class="avatar">${ini}</span>
      <span class="usermeta"><b>${esc(u.nome_completo)}</b><small>${esc(ruolo || '')}${stanzaPc() ? ` · Stanza ${stanzaPc()}` : ''}</small></span>
    </span>`;
  $$('[data-only="segreteria"]').forEach(el => el.classList.toggle('hidden', u.ruolo !== 'segreteria'));
  $$('[data-only="contabile"]').forEach(el => el.classList.toggle('hidden', !['segreteria', 'superadmin'].includes(u.ruolo)));
  $$('[data-only="superadmin"]').forEach(el => el.classList.toggle('hidden', u.ruolo !== 'superadmin'));
  $$('[data-only="operativo"]').forEach(el => el.classList.toggle('hidden', u.ruolo === 'superadmin'));
  $$('[data-only="medico"]').forEach(el => el.classList.toggle('hidden', u.ruolo !== 'medico'));
  $$('[data-only="clinico"]').forEach(el => el.classList.toggle('hidden', !['medico', 'superadmin'].includes(u.ruolo)));
  $$('.only-segreteria').forEach(el => el.classList.toggle('hidden', u.ruolo !== 'segreteria'));
  $$('.only-contabile').forEach(el => el.classList.toggle('hidden', !isContabileRole(u)));
  const calHint = $('#cal-hint');
  if (calHint) calHint.textContent = u.ruolo === 'medico'
    ? 'Clicca su uno slot libero per prenotare: vedrai solo le tue fasce orarie e potrai prenotare come te stesso.'
    : 'Clicca su uno slot libero per prenotare. Le stanze sono condivise fra tutti i medici: un doppio incasso nella stessa sala viene bloccato.';
  loadTabelle().then(() => {
  // ripristina la tab in cui si trovava l'utente prima del ricaricamento
  const salvata = location.hash.replace('#', '');
  const btn = $(`.tabs button[data-tab="${salvata}"]`);
  if (state.utente?.ruolo === 'superadmin') {
    const consentita = ['accordi', 'costi', 'pagamenti', 'report', 'prontuario'].includes(salvata) ? salvata : 'accordi';
    switchTab(consentita);
  } else {
    switchTab(btn && !btn.classList.contains('hidden') ? salvata : 'home');
  }
});
}

$('#form-login').addEventListener('submit', async e => {
  e.preventDefault();
  $('#login-error').classList.add('hidden');
  const f = new FormData(e.target);
  try {
    const r = await api('auth.php?action=login', { json: { username: f.get('username').trim(), password: f.get('password') } });
    state.utente = r.utente;
    state.csrfToken = r.csrf_token || '';
    showApp();
  } catch (err) {
    $('#login-error').textContent = err.error || 'Errore di accesso';
    $('#login-error').classList.remove('hidden');
  }
});
$('#btn-logout').addEventListener('click', async () => { await api('auth.php?action=logout', { method: 'POST' }); showLogin(); });

/* ---------- Tabelle di riferimento ---------- */
async function loadTabelle() {
  const [s, m, pr] = await Promise.all([
    api('tabelle.php?action=specialita'),
    api('tabelle.php?action=medici'),
    api('prodotti.php?limit=500')
  ]);
  state.specialita = s.specialita;
  state.medici = m.medici;
  state.prodotti = pr.prodotti;
  const dl = $('#prodotti-datalist') || (() => {
    const d = document.createElement('datalist'); d.id = 'prodotti-datalist'; document.body.appendChild(d); return d;
  })();
  dl.innerHTML = state.prodotti.map(p => `<option value="${esc(p.nome)}">${esc(p.principio_attivo)}</option>`).join('');
  // select specialità (ricerca + form paziente)
  const opts = state.specialita.map(sp => `<option value="${sp.id}">${esc(sp.nome)}</option>`).join('');
  $('#pz-specialita').innerHTML = '<option value="">Tutte le specialità</option>' + opts;
  $('#pzf-specialita').innerHTML = opts;
  const mieiMedici = state.utente?.ruolo === 'medico'
    ? state.medici.filter(mm => mm.id === state.utente.id)  // il medico vede solo i propri appuntamenti
    : state.medici;
  $('#cal-medico').innerHTML = '<option value="">' + (state.utente?.ruolo === 'medico' ? 'I miei appuntamenti' : 'Tutti i medici') + '</option>' +
    mieiMedici.map(mm => `<option value="${mm.id}">${esc(mm.nome_completo)} (${esc(mm.specialita)})</option>`).join('');
  fillMediciSelects();
}

/* Popola tutti i menu a tendina dei medici (dialog appuntamento, disponibilità, ricette…).
 * Se l'utente è un medico vede SOLO se stesso: il server comunque força il medico
 * all'utente loggato (appuntamenti e ricette), e così fasce e slot della scheda di
 * prenotazione vengono calcolati per il profilo giusto. */
function fillMediciSelects() {
  const medici = state.utente?.ruolo === 'medico'
    ? state.medici.filter(mm => mm.id === state.utente.id)
    : state.medici;
  const opz = medici.map(mm => `<option value="${mm.id}">${esc(mm.nome_completo)} — ${esc(mm.specialita)}</option>`).join('');
  $$('select[name="medico_id"]').forEach(sel => sel.innerHTML = opz);
}

/* ---------- Modal ---------- */
const DIALOG_ICONS = {
  'dlg-paziente': 'users', 'dlg-ric-elettronica': 'pill', 'dlg-ric-cartacea': 'scan',
  'dlg-ricetta': 'file', 'dlg-visita-saldi': 'euro', 'dlg-appuntamento': 'calendar',
  'dlg-consulta-appuntamento': 'calendar',
  'dlg-indisponibilita': 'alert', 'dlg-riprogramma': 'refresh', 'dlg-disponibilita': 'search',
  'dlg-pick-paziente': 'users', 'dlg-medico': 'user-plus', 'dlg-fascia': 'door',
  'dlg-costo-studio': 'card',
  'dlg-accordo': 'hand',
  'dlg-pagamento': 'euro'
};
function openDlg(id) {
  $('#modal-backdrop').classList.remove('hidden');
  const dialog = $(id);
  const title = dialog?.querySelector('h2');
  if (title && !title.querySelector('.ic')) {
    title.insertAdjacentHTML('afterbegin', `<span class="dlg-title-icon">${ico(DIALOG_ICONS[dialog.id] || 'clipboard')}</span>`);
  }
  dialog.showModal();
}
function closeDlg(id) { $(id).close(); if (!$$('dialog[open]').length) $('#modal-backdrop').classList.add('hidden'); }
$$('dialog.dialog').forEach(d => {
  d.addEventListener('click', e => { if (e.target.dataset.close !== undefined || e.target.closest('[data-close]')) closeDlg('#' + d.id); });
});

/* ---------- Tab ---------- */
function switchTab(name) {
  $$('.tabs button').forEach(b => b.classList.toggle('active', b.dataset.tab === name));
  $$('.tab-pane').forEach(p => p.classList.toggle('hidden', p.id !== 'tab-' + name));
  try { history.replaceState(null, '', '#' + name); } catch (e) {}
  if (name === 'pazienti') renderPazienti();
  if (name === 'prenota') renderPrenota();
  if (name === 'ricette') renderPrescrizioni();
  if (name === 'prontuario') { if (state.utente?.ruolo === 'segreteria') return switchTab('home'); renderProntuario(); }
  if (name === 'calendario') renderCalendario();
  if (name === 'moduli') renderModuli();
  if (name === 'pagamenti') renderPagamenti();
  if (name === 'studio') renderStudio();
  if (name === 'medici') renderMedici();
  if (name === 'report') renderReport();
  if (name === 'accordi') renderAccordi();
  if (name === 'costi') renderCostiStudio();
  if (name === 'home') renderDashboard();
}

/* ================= DASHBOARD «Oggi» ================= */
/* Promemoria visite del giorno successivo: banner in dashboard, con salto al
 * calendario del giorno indicato. Nascondibile per l'intera giornata (per ruolo:
 * il medico vede le sue visite, la segreteria tutte). */
function renderPromemoriaDomani(domani, apps) {
  const box = $('#dash-promemoria');
  if (!box) return;
  apps = apps.filter(a => a.stato !== 'annullato' && a.stato !== 'spostato');
  /* «OK» nasconde solo per la sessione corrente del browser: alla prossima
   * apertura/nuova sessione il promemoria torna, sempre aggiornato al giorno dopo. */
  const chiave = 'promemoria_visto_' + oggi();
  if (!apps.length || sessionStorage.getItem(chiave) === domani) { box.classList.add('hidden'); box.innerHTML = ''; return; }
  /* stessa impaginazione delle tessere di «Appuntamenti di oggi» */
  const elenco = apps.map(a => `
    <div class="card app-card" data-app="${a.id}" style="border-top:3px solid ${specColor(a.specialita)}" title="Apri i dettagli dell'appuntamento">
      <div class="app-ora-row">
        <b class="app-ora">${ico('clock')} ${a.ora.slice(0, 5)}</b>
        <span class="app-fine">– ${oraFine(a.ora, +a.durata_min || 30)}</span>
        <span class="app-stanza">${ico('door')} St. ${a.stanza}</span>
      </div>
      <h4>${esc((a.paz_cognome || '') + ' ' + (a.paz_nome || '')).trim() || '—'}</h4>
      ${chipSpec(a.specialita)}
      <div class="meta">${ico('user-plus')} ${esc(a.medico || '')}</div>
    </div>`).join('');
  box.classList.remove('hidden');
  box.innerHTML = `
    <div class="promemoria-head">
      <b>${ico('clock')} Promemoria — ${apps.length} visit${apps.length === 1 ? 'a' : 'e'} domani, ${
        new Date(domani + 'T12:00:00').toLocaleDateString('it-IT', { weekday: 'long', day: 'numeric', month: 'long' })}</b>
      <span class="promemoria-actions">
        <button type="button" class="btn" id="pr-vai-cal" style="padding:5px 12px"><svg class="ic"><use href="#i-calendar"/></svg>Apri il calendario</button>
        <button type="button" class="btn ghost" id="pr-ok" title="Non mostrare più oggi" style="padding:5px 12px">OK</button>
      </span>
    </div>
    ${elenco}`;
  $$('#dash-promemoria .app-card').forEach(el => el.addEventListener('click', () => openAppuntamento(+el.dataset.app)));
  $('#pr-vai-cal').addEventListener('click', () => {
    state.calDate = domani;
    switchTab('calendario');
  });
  $('#pr-ok').addEventListener('click', () => {
    sessionStorage.setItem(chiave, domani);
    box.classList.add('hidden');
  });
}

async function renderDashboard() {
  const oggiISO = oggi();
  const d = new Date(oggiISO + 'T12:00:00');
  const h = new Date().getHours();
  $('#dash-benvenuto').textContent =
    `${h < 12 ? 'Buongiorno' : h < 18 ? 'Buon pomeriggio' : 'Buonasera'}, ${state.utente.nome_completo}`;
  const ini = state.utente.nome_completo.trim().split(/\s+/).slice(0, 2).map(x => x[0].toUpperCase()).join('');
  $('#dash-avatar').textContent = ini;
  $('#dash-data').innerHTML = `${ico('calendar')} ${d.toLocaleDateString('it-IT', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' })}`;

  const domani = new Date(d.getTime() + 86400000).toISOString().slice(0, 10);
  const [rApp, rFasce, rDom] = await Promise.all([
    api(`appuntamenti.php?action=list&from=${oggiISO}&to=${oggiISO}`),
    api('studi.php?action=fasce'),
    api(`appuntamenti.php?action=list&from=${domani}&to=${domani}`)
  ]);
  const apps = rApp.appuntamenti;
  renderPromemoriaDomani(domani, rDom.appuntamenti || []);

  // statistiche del giorno — per il medico in chiave clinica (niente contabilità)
  const conf = apps.filter(a => a.stato === 'confermato').length;
  const daconf = apps.filter(a => a.stato === 'da_confermare').length;
  const ins = apps.filter(a => +a.importo > +(a.pagato || 0)).length;
  const oraAdesso = new Date().getHours() * 60 + new Date().getMinutes();
  const prossima = apps
    .filter(a => a.stato !== 'annullato' && a.stato !== 'spostato')
    .map(a => ({ a, m: (+a.ora.slice(0, 2)) * 60 + (+a.ora.slice(3, 5)) }))
    .filter(({ m }) => m >= oraAdesso)
    .sort((x, y) => x.m - y.m)[0]?.a;
  const stat = (v, l, ic, bg, col, cls) =>
    `<div class="dash-stat ${cls || ''}"><div class="sic" style="background:${bg};color:${col}">${ico(ic)}</div><div><div class="v">${v}</div><div class="l">${l}</div></div></div>`;
  const isMedico = state.utente.ruolo === 'medico';
  $('#dash-stats').innerHTML = isMedico ? (
    stat(apps.length, 'Visite tue oggi', 'calendar', '#e0f2fe', '#0369a1') +
    stat(prossima ? prossima.ora.slice(0, 5) : '—', prossima ? `Prossima visita · St. ${prossima.stanza}` : 'Nessuna visita a seguire', 'clock', '#dcfce7', '#15803d', 'ok')
  ) : (
    stat(apps.length, 'Visite oggi', 'calendar', '#e0f2fe', '#0369a1') +
    stat(conf, 'Confermate', 'check', '#dcfce7', '#15803d', 'ok') +
    stat(daconf, 'Da confermare', 'clock', '#fef3c7', '#b45309', 'warn') +
    stat(ins, 'Con saldo mancante', 'euro', '#fee2e2', '#b91c1c', 'bad')
  );
  $('#dash-slot-title').textContent = isMedico ? 'Le tue visite di oggi' : 'Appuntamenti di oggi';

  // appuntamenti del giorno come schede cliccabili (stile elenco pazienti)
  apps.sort((a, b) => a.ora.localeCompare(b.ora) || (+a.stanza) - (+b.stanza));
  $('#dash-slot').innerHTML = apps.map(a => `
    <div class="card app-card" data-app="${a.id}" style="border-top:3px solid ${specColor(a.specialita)}" title="Apri i dettagli dell'appuntamento">
      <div class="app-ora-row">
        <b class="app-ora">${ico('clock')} ${a.ora.slice(0, 5)}</b>
        <span class="app-fine">– ${oraFine(a.ora, +a.durata_min || 30)}</span>
        <span class="app-stanza">${ico('door')} St. ${a.stanza}</span>
      </div>
      <h4>${esc((a.paz_cognome || '') + ' ' + (a.paz_nome || '')).trim() || '—'}</h4>
      ${chipSpec(a.specialita)}
      <span class="badge ${statoClasse(a.stato)}">${statoLabel(a.stato)}</span>
      ${a.motivo ? `<div class="meta">${ico('clipboard')} ${esc(a.motivo)}</div>` : ''}
      <div class="meta">
        ${ico('user-plus')} ${esc(a.medico)}
        ${a.paz_telefono ? `<br>${ico('phone')} ${esc(a.paz_telefono)}` : ''}
      </div>
      <div class="app-pag">
        <span class="dash-imp">${eur(a.importo)}</span>
        ${+a.pagato > 0 ? `<span class="dash-inc">incassato ${eur(a.pagato)}</span>` : ''}
      </div>
    </div>`).join('') || `<p class="empty">${ico('calendar')} Nessun appuntamento in agenda per oggi.</p>`;
  $$('#dash-slot .app-card').forEach(el => el.addEventListener('click', () => openAppuntamento(+el.dataset.app)));
  $('#dash-btn-prenota').addEventListener('click', () => switchTab('prenota'));

  // fasce delle stanze nel giorno corrente (1 = lunedì … 7 = domenica)
  const wd = ((d.getDay() + 6) % 7) + 1;
  let fasceGiorno = rFasce.fasce.filter(f => +f.giorno_settimana === wd);
  // il medico vede solo le fasce che gli competono (sua specialità, generica o vincolata a lui)
  if (state.utente.ruolo === 'medico') {
    fasceGiorno = fasceGiorno.filter(f =>
      +f.specialita_id === +state.utente.specialita_id && (!f.medico_id || +f.medico_id === +state.utente.id));
  }
  $('#dash-fasce').innerHTML = [1, 2, 3].map(n => {
    const fs = fasceGiorno.filter(f => +f.stanza === n);
    if (!fs.length) return `<div class="dash-fascia-stanza"><h4>Stanza ${n}</h4><p class="muted" style="font-size:13px">Nessuna fascia programmata oggi.</p></div>`;
    const blocchi = fs.map(f => {
      const nVis = apps.filter(a => +a.stanza === n && a.ora >= f.ora_inizio && a.ora < f.ora_fine).length;
      const c = specColor(f.specialita);
      return `<div class="dash-fascia" style="border-left-color:${c}">
        <span class="dash-fascia-ora">${ico('clock')} ${f.ora_inizio.slice(0, 5)}–${f.ora_fine.slice(0, 5)}</span>
        <span class="spec" style="background:${c}1a;color:${c}">${ico(specIcon(f.specialita))}${esc(f.specialita)}</span>
        <span class="dash-fascia-med">${f.medico ? esc(f.medico) : 'tutti i medici'}</span>
        <span class="dash-fascia-n">${nVis ? `<b>${nVis}</b> ${nVis === 1 ? 'visita' : 'visite'}` : '<b>0</b> appuntamenti'}</span>
      </div>`;
    }).join('');
    return `<div class="dash-fascia-stanza"><h4>Stanza ${n}</h4>${blocchi}</div>`;
  }).join('') || `<p class="empty">${ico('door')} Nessuna fascia configurata per oggi.</p>`;
}

function oraFine(ora, durata) {
  const [hh, mm] = ora.split(':').map(Number);
  const t = new Date(2000, 0, 1, hh, mm + durata);
  return String(t.getHours()).padStart(2, '0') + ':' + String(t.getMinutes()).padStart(2, '0');
}
function statoClasse(stato) {
  return { confermato: 'saldato', da_confermare: 'cartacea', annullato: 'annullato', spostato: 'annullato' }[stato] || 'elettronica';
}
function statoLabel(stato) {
  return { confermato: 'Confermato', da_confermare: 'Da confermare', annullato: 'Annullato', spostato: 'Spostato', attesa: 'In attesa' }[stato] || stato;
}
$$('.tabs button').forEach(b => b.addEventListener('click', () => switchTab(b.dataset.tab)));

/* ================= MODULI preformati (medici) ================= */
async function renderModuli() {
  const r = await api('moduli.php?action=list');
  state.moduli = r.moduli;
  $('#mod-tbody').innerHTML = r.moduli.map(m => `
    <tr data-id="${m.id}">
      <td><b>${esc(m.nome)}</b></td>
      <td>${esc(m.luogo) || '—'}</td>
      <td style="max-width:260px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">${esc(m.diagnosi) || '—'}</td>
      <td>${m.n_farmaci}</td>
      <td style="max-width:220px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">${esc(m.esami) || '—'}</td>
      <td style="white-space:nowrap">
        <button class="btn small" data-edit-mod="${m.id}">${ico('edit')} Modifica</button>
        <button class="btn danger small" data-del-mod="${m.id}">${ico('trash')} Elimina</button>
      </td>
    </tr>`).join('') || '<tr><td colspan="6" class="muted">Nessun modulo: creane uno qui sotto.</td></tr>';
  $$('#mod-tbody [data-edit-mod]').forEach(b => b.addEventListener('click', async () => {
    const rr = await api(`moduli.php?action=get&id=${b.dataset.editMod}`);
    fillModuloForm(rr.modulo);
  }));
  $$('#mod-tbody [data-del-mod]').forEach(b => b.addEventListener('click', async () => {
    if (!confirm('Eliminare questo modulo?')) return;
    try { await api('moduli.php?action=delete', { json: { id: +b.dataset.delMod } }); renderModuli(); }
    catch (err) { alert(err.error); }
  }));
  // menu dei moduli nella finestra di ricetta elettronica
  $('#rx-modulo').innerHTML = '<option value="">— nessuno (modulo vuoto) —</option>' +
    r.moduli.map(m => `<option value="${m.id}">${esc(m.nome)}</option>`).join('');
}

function fillModuloForm(m) {
  const f = $('#form-modulo');
  $('#mod-form-title').textContent = 'Modifica modulo: ' + m.nome;
  f.id.value = m.id;
  f.nome.value = m.nome; f.luogo.value = m.luogo || '';
  f.diagnosi.value = m.diagnosi || ''; f.esami.value = m.esami || '';
  $('#mod-farmaci').innerHTML = '';
  (m.farmaci || []).forEach(fm => addFarmacoRow('#mod-farmaci', fm));
  if (!(m.farmaci || []).length) addFarmacoRow('#mod-farmaci');
}

$('#mod-reset').addEventListener('click', () => {
  const f = $('#form-modulo'); f.reset(); f.id.value = '';
  $('#mod-form-title').textContent = 'Nuovo modulo';
  $('#mod-farmaci').innerHTML = ''; addFarmacoRow('#mod-farmaci');
});

$('#mod-add').addEventListener('click', () => addFarmacoRow('#mod-farmaci'));

$('#form-modulo').addEventListener('submit', async e => {
  e.preventDefault();
  const f = e.target;
  const isEdit = !!f.id.value;
  try {
    await api('moduli.php?action=' + (isEdit ? 'update' : 'create'), {
      json: {
        id: f.id.value, nome: f.nome.value.trim(), luogo: f.luogo.value.trim(),
        diagnosi: f.diagnosi.value.trim(), esami: f.esami.value.trim(),
        farmaci: farmaciFromRows('#mod-farmaci')
      }
    });
    $('#mod-reset').click();
    renderModuli();
  } catch (err) { alert(err.error); }
});

/* Applica il modulo scelto alla ricetta elettronica in corso */
$('#rx-modulo') && $('#rx-modulo').addEventListener('change', async e => {
  const id = +e.target.value;
  const f = $('#form-ric-elettronica');
  if (!id) return;
  try {
    const r = await api(`moduli.php?action=get&id=${id}`);
    const m = r.modulo;
    f.luogo.value = m.luogo || '';
    f.diagnosi.value = m.diagnosi || '';
    f.esami.value = m.esami || '';
    $('#rx-farmaci').innerHTML = '';
    (m.farmaci || []).forEach(fm => addFarmacoRow('#rx-farmaci', fm));
    if (!(m.farmaci || []).length) addFarmacoRow('#rx-farmaci');
  } catch (err) { alert(err.error); }
});

/* ================= PAZIENTI ================= */
let pzSearchTimer = null;
attachPatientAutocomplete('pz-search', 'pz-search-suggestions', () => renderPazienti());
$('#pz-search').addEventListener('input', () => {
  clearTimeout(pzSearchTimer); pzSearchTimer = setTimeout(renderPazienti, 300);
});
$('#pz-specialita').addEventListener('change', () => {
  $('#pz-search-suggestions').classList.add('hidden');
  renderPazienti();
  if ($('#pz-search').value.trim().length >= 2) {
    $('#pz-search').dispatchEvent(new Event('input', { bubbles: true }));
  }
});

async function renderPazienti() {
  if (!$('#pz-detail').classList.contains('hidden')) return; // scheda aperta
  const q = encodeURIComponent($('#pz-search').value.trim());
  const spec = $('#pz-specialita').value;
  const r = await api(`pazienti.php?action=list&q=${q}&specialita_id=${spec}`);
  $('#pz-list').innerHTML = r.pazienti.map(p => {
    const specialtyColor = specColor(p.specialita);
    return `
    <div class="card patient-card" data-id="${p.id}" style="border-top:3px solid ${specialtyColor};box-shadow:inset 4px 0 0 ${specialtyColor}12">
      <div class="patient-card-main">
        <span class="patient-card-icon" style="background:${specialtyColor}1a;color:${specialtyColor}">${ico('users')}</span>
        <div>
          <h4>${esc(p.cognome)} ${esc(p.nome)}</h4>
          ${chipSpec(p.specialita)}
        </div>
      </div>
      <div class="meta patient-card-meta"><span>${ico('calendar')} ${p.data_nascita ? fmtDate(p.data_nascita) : 'n.d.'}</span>${p.medico_riferimento ? `<span>${ico('user-plus')} ${esc(p.medico_riferimento)}</span>` : ''}${p.affido_medico ? `<span>${ico('refresh')} affido: ${esc(p.affido_medico)}${p.affido_fine ? ' fino al ' + fmtDate(p.affido_fine) : ''}</span>` : ''}<span>${ico('pin')} ${esc(p.indirizzo) || 'Indirizzo non indicato'}</span><span>${ico('phone')} ${esc(p.telefono) || 'Telefono non disponibile'}</span></div>
    </div>`;
  }).join('') || `<p class="empty">${ico('users')} Nessun paziente trovato. Usa «Nuovo paziente» per iniziare.</p>`;
  $$('#pz-list .card').forEach(c => c.addEventListener('click', () => openPaziente(+c.dataset.id)));
}

$('#btn-new-pz').addEventListener('click', () => {
  $('#pz-dlg-title').textContent = 'Nuovo paziente';
  $('#form-paziente').reset();
  $('#form-paziente').dataset.id = '';
  if (state.utente.ruolo === 'medico') {
    // il medico inserisce SOLO nella sua specialità: select bloccata
    $('#pzf-specialita').value = state.utente.specialita_id;
    $('#pzf-specialita').disabled = true;
  } else {
    $('#pzf-specialita').disabled = false;
  }
  aggiornaPzfMedici();
  openDlg('#dlg-paziente');
});

/* Menu "Medico di riferimento": solo medici attivi della specialità selezionata.
 * Il paziente risultante sarà a carico di quel medico (o "da assegnare"). */
function aggiornaPzfMedici() {
  const specId = +$('#pzf-specialita').value || 0;
  const medici = state.medici.filter(m => +m.attivo && (!specId || +m.specialita_id === specId));
  const sel = $('#pzf-medico');
  const pre = sel.value;
  sel.innerHTML = '<option value="">— da assegnare —</option>' +
    medici.map(m => `<option value="${m.id}">${esc(m.nome_completo)} — ${esc(m.specialita)}</option>`).join('');
  if ([...sel.options].some(o => o.value === pre)) sel.value = pre;
  aggiornaPzfAffido();
}

/* Menu "Affido temporaneo": tutti i medici attivi (anche di altra specialità),
 * escluso il medico di riferimento — per coprire quando non c'è un medico
 * disponibile per la specialità del paziente. */
function aggiornaPzfAffido() {
  const rifId = +$('#pzf-medico').value || 0;
  const sel = $('#pzf-affido');
  const pre = sel.value;
  sel.innerHTML = '<option value="">— nessuno —</option>' +
    state.medici.filter(m => +m.attivo && +m.id !== rifId)
      .map(m => `<option value="${m.id}">${esc(m.nome_completo)} — ${esc(m.specialita)}</option>`).join('');
  if ([...sel.options].some(o => o.value === pre)) sel.value = pre;
}
$('#pzf-medico').addEventListener('change', aggiornaPzfAffido);
$('#pzf-specialita').addEventListener('change', aggiornaPzfMedici);

$('#form-paziente').addEventListener('submit', async e => {
  e.preventDefault();
  const f = new FormData(e.target);
  try {
    await api('pazienti.php?action=' + (e.target.dataset.id ? 'update' : 'create'), {
      json: {
        id: e.target.dataset.id, specialita_id: +$('#pzf-specialita').value,
        nome: f.get('nome'), cognome: f.get('cognome'), indirizzo: f.get('indirizzo'), telefono: f.get('telefono'),
        data_nascita: f.get('data_nascita') || '',
        medico_riferimento: $('#pzf-medico').value ? +$('#pzf-medico').value : null,
        affido_medico: $('#pzf-affido').value ? +$('#pzf-affido').value : null,
        affido_fine: f.get('affido_fine') || ''
      }
    });
    closeDlg('#dlg-paziente');
    if (state.pazienteCorrente) openPaziente(state.pazienteCorrente); else renderPazienti();
  } catch (err) { alert(err.error); }
});

async function openPaziente(id) {
  const r = await api(`pazienti.php?action=get&id=${id}`);
  const p = r.paziente;
  p.specialita = p.specialita || state.specialita.find(s => +s.id === +p.specialita_id)?.nome || 'Specialità non indicata';
  state.pazienteCorrente = id;
  $('#pz-list').classList.add('hidden');
  $('#pz-detail').classList.remove('hidden');
  $('#tab-pazienti > .toolbar').classList.add('hidden');
  const rg = await api(`gdpr.php?action=elenco&paziente_id=${id}`).catch(() => ({ moduli: [] }));
  const moduliGdpr = rg.moduli || [];
  $('#pz-detail-head').innerHTML = `
    <div class="pz-head" style="border-top:3px solid ${specColor(p.specialita)}">
      <span class="patient-card-icon patient-head-icon" style="background:${specColor(p.specialita)}1a;color:${specColor(p.specialita)}">${ico('users')}</span>
      <div class="patient-head-main">
        <h2>${esc(p.cognome)} ${esc(p.nome)}</h2>
        ${chipSpec(p.specialita)}
        <div class="meta patient-head-meta"><span>${ico('calendar')} ${p.data_nascita ? fmtDate(p.data_nascita) : 'Data di nascita non indicata'}</span>${p.medico_riferimento ? `<span>${ico('user-plus')} A carico di ${esc(p.medico_riferimento)}</span>` : ''}${p.affido_medico ? `<span>${ico('refresh')} In affido a ${esc(p.affido_medico)}${p.affido_fine ? ' fino al ' + fmtDate(p.affido_fine) : ''}</span>` : ''}<span>${ico('pin')} ${esc(p.indirizzo) || 'Indirizzo non indicato'}</span><span>${ico('phone')} ${esc(p.telefono) || 'Telefono non disponibile'}</span></div>
      </div>
      <div class="pz-actions">
        <button class="btn primary" id="btn-pz-visita">${ico('calendar')} Prenota visita</button>
        <button class="btn primary ghost-edit" id="btn-edit-pz">${ico('edit')} Modifica paziente</button>
        <button class="btn" id="btn-rx-elettronica">${ico('pill')} Prescrizione elettronica</button>
        <button class="btn" id="btn-rx-cartacea">${ico('scan')} Ricetta cartacea</button>
        <button class="btn" id="btn-gdpr">${ico('lock')} Modulo GDPR</button>
        <button class="btn primary" id="btn-gdpr-firma">${ico('edit')} Firma elettronica GDPR</button>
      </div>
    </div>`;
  $('#btn-pz-visita').addEventListener('click', () => newAppuntamento(1, '09:00', null, '', p.id));
  $('#btn-gdpr').addEventListener('click', async () => {
    try {
      const g = await api('gdpr.php?action=genera', { json: { paziente_id: id } });
      openPaziente(id);
      window.open(`api/gdpr.php?action=scarica&id=${g.id}`, '_blank');
    } catch (err) { alert(err.error); }
  });
  $('#btn-gdpr-firma').addEventListener('click', () => apriDialogFirmaGdpr(id, `${esc(p.nome)} ${esc(p.cognome)}`));
  $('#pz-detail-body').innerHTML = `
    <div class="panel">
      <h3>${ico('lock')} Modulo GDPR — consenso trattamento dati (${moduliGdpr.length})</h3>
      ${moduliGdpr.map(g => g.firma_file ? `
        <div class="ric-item">
          <span class="badge elettronica">${ico('check')} Firmato</span>
          <div><b>${fmtDate(g.firmato_at ? g.firmato_at.slice(0, 10) : g.created_at.slice(0, 10))}</b>
            <div class="muted" style="font-size:13px">Firma elettronica di ${esc(p.nome)} ${esc(p.cognome)} registrata il ${g.firmato_at ? fmtDate(g.firmato_at.slice(0,10)) + ' ' + g.firmato_at.slice(11,16) : '—'} · impronta ${esc((g.sha256 || '').slice(0, 12))}… · <a href="api/gdpr.php?action=scarica&id=${g.id}" target="_blank" class="pdf-link">${ico('file')} Apri/salva PDF firmato</a></div>
          </div>
        </div>` : `
        <div class="ric-item">
          <span class="badge elettronica">${ico('lock')} GDPR</span>
          <div><b>${fmtDate(g.created_at.slice(0, 10))}</b>
            <div class="muted" style="font-size:13px">Generato da ${esc(g.generato_da || '—')} · <a href="api/gdpr.php?action=scarica&id=${g.id}" target="_blank" class="pdf-link">${ico('file')} Apri/salva PDF</a> · oppure firmalo elettronicamente con «Firma elettronica GDPR»</div>
          </div>
        </div>`).join('') || '<p class="muted">Nessun modulo GDPR generato. Il bottone «Firma elettronica GDPR» apre la procedura completa (informativa + consensi + firma del paziente).</p>'}
    </div>
    <div class="panel">
      <h3>${ico('pill')} Storico prescrizioni (${r.ricette.length})</h3>
      ${r.ricette.map(rx => `
        <div class="ric-item" data-rx="${rx.id}">
          <span class="badge ${rx.tipo}">${rx.tipo === 'elettronica' ? 'Elettronica' : 'Cartacea + PDF'}</span>
          <div>
            <b>${fmtDate(rx.data)}</b> — ${esc(rx.diagnosi || '')}
            <div class="muted" style="font-size:13px">${esc(rx.medico)} · ${rx.n_farmaci} prodotti${rx.pdf_originale ? ` · ${ico('file')} ${esc(rx.pdf_originale)}` : ''}</div>
          </div>
        </div>`).join('') || '<p class="muted">Nessuna prescrizione.</p>'}
    </div>
    <div class="panel">
      <h3>${ico('calendar')} Visite del paziente (${r.appuntamenti.length})</h3>
      ${r.appuntamenti.map(a => `
        <div class="ric-item">
          <b>${fmtDate(a.data)} ${a.ora.slice(0, 5)}</b>
          <span class="muted">Stanza ${a.stanza} · ${esc(a.medico)} (${esc(a.specialita)}) · ${esc(a.motivo) || 'visita'}</span>
          <span class="grow"></span>
          ${+a.importo > 0 ? (+a.pagato >= +a.importo ? '<span class="badge saldato">saldato</span>' : `<span class="badge insoluto">insoluto ${eur(a.importo - a.pagato)}</span>`) : ''}
        </div>`).join('') || '<p class="muted">Nessuna visita.</p>'}
    </div>`;
  $('#btn-edit-pz').addEventListener('click', () => {
    $('#pz-dlg-title').textContent = 'Modifica paziente';
    const f = $('#form-paziente'); f.dataset.id = p.id;
    f.nome.value = p.nome; f.cognome.value = p.cognome; f.indirizzo.value = p.indirizzo; f.telefono.value = p.telefono; f.data_nascita.value = p.data_nascita || '';
    $('#pzf-specialita').value = p.specialita_id;
    $('#pzf-specialita').disabled = (state.utente.ruolo === 'medico');
    aggiornaPzfMedici();
    $('#pzf-medico').value = p.medico_id ? String(p.medico_id) : '';
    aggiornaPzfAffido();
    $('#pzf-affido').value = p.affido_medico_id ? String(p.affido_medico_id) : '';
    f.affido_fine.value = p.affido_fine || '';
    openDlg('#dlg-paziente');
  });
  $('#btn-rx-elettronica').addEventListener('click', () => {
    if (state.utente.ruolo !== 'medico') { alert('Le ricette elettroniche sono riservate ai medici.'); return; }
    const f = $('#form-ric-elettronica'); f.reset();
    f.dataset.paziente = id;
    $('#rx-farmaci').innerHTML = ''; addFarmacoRow('#rx-farmaci');
    openDlg('#dlg-ric-elettronica');
  });
  $('#btn-rx-cartacea').addEventListener('click', () => {
    const f = $('#form-ric-cartacea'); f.reset();
    f.dataset.paziente = id;
    f.data.value = oggi();
    $('#rxc-farmaci').innerHTML = ''; addFarmacoRow('#rxc-farmaci');
    openDlg('#dlg-ric-cartacea');
  });
  $$('#pz-detail .ric-item[data-rx]').forEach(el => el.addEventListener('click', () => openRicetta(+el.dataset.rx)));
  $('#pz-back').classList.remove('hidden');
}

$('#pz-back').addEventListener('click', () => {
  state.pazienteCorrente = null;
  $('#pz-detail').classList.add('hidden');
  $('#pz-list').classList.remove('hidden');
  $('#pz-back').classList.add('hidden');
  $('#tab-pazienti > .toolbar').classList.remove('hidden');
  renderPazienti();
});

/* ---------- Editor farmaci (condiviso) ---------- */
function addFarmacoRow(sel, val = {}) {
  const row = document.createElement('div');
  row.className = 'farmaco-row';
  row.innerHTML = `
    <label>Prodotto<input name="prodotto" list="prodotti-datalist" placeholder="es. Tachipirina"></label>
    <label>Dosaggio<input name="dosaggio" placeholder="500 mg"></label>
    <label>Quantità<input name="quantita" placeholder="1 confezione"></label>
    <label>Istruzioni<input name="istruzioni" placeholder="1 cp 3 volte al dì"></label>
    <button type="button" class="btn danger small icon-only" title="Rimuovi farmaco" aria-label="Rimuovi farmaco">${ico('x')}</button>`;
  row.querySelector('[name="prodotto"]').value = val.prodotto || '';
  row.querySelector('[name="dosaggio"]').value = val.dosaggio || '';
  row.querySelector('[name="quantita"]').value = val.quantita || '';
  row.querySelector('[name="istruzioni"]').value = val.istruzioni || '';
  row.querySelector('button').addEventListener('click', () => {
    const c = row.parentElement;
    row.remove();
    if (!c.children.length) addFarmacoRow(sel);
  });
  $(sel).appendChild(row);
  row.querySelector('input').focus();
}
$('#rx-add').addEventListener('click', () => addFarmacoRow('#rx-farmaci'));
$('#rxc-add').addEventListener('click', () => addFarmacoRow('#rxc-farmaci'));

function farmaciFromRows(sel) {
  return $$(sel + ' .farmaco-row').map(row => {
    const g = n => row.querySelector(`[name="${n}"]`).value.trim();
    return { prodotto: g('prodotto'), dosaggio: g('dosaggio'), quantita: g('quantita'), istruzioni: g('istruzioni') };
  }).filter(f => f.prodotto);
}

$('#form-ric-elettronica').addEventListener('submit', async e => {
  e.preventDefault();
  const f = new FormData(e.target);
  try {
    await api('ricette.php?action=create', {
      json: { paziente_id: +e.target.dataset.paziente, diagnosi: f.get('diagnosi'), luogo: f.get('luogo'), esami: f.get('esami'), note: f.get('note'), farmaci: farmaciFromRows('#rx-farmaci') }
    });
    closeDlg('#dlg-ric-elettronica');
    if (state.pazienteCorrente) openPaziente(state.pazienteCorrente); else renderPrescrizioni();
  } catch (err) { alert(err.error); }
});

$('#form-ric-cartacea').addEventListener('submit', async e => {
  e.preventDefault();
  const f = new FormData(e.target);
  const fd = new FormData();
  fd.append('action', 'cartacea');
  fd.append('paziente_id', e.target.dataset.paziente);
  fd.append('data', f.get('data') || oggi());
  fd.append('diagnosi', f.get('diagnosi'));
  fd.append('note', f.get('note'));
  fd.append('farmaci', JSON.stringify(farmaciFromRows('#rxc-farmaci')));
  if (state.utente.ruolo === 'segreteria') fd.append('medico_id', f.get('medico_id'));
  const pdfInput = e.target.querySelector('input[name="pdf"]');
  if (pdfInput.files[0]) fd.append('pdf', pdfInput.files[0]);
  try {
    await api('ricette.php?action=cartacea', { method: 'POST', body: fd });
    closeDlg('#dlg-ric-cartacea');
    if (state.pazienteCorrente) openPaziente(state.pazienteCorrente); else renderPrescrizioni();
  } catch (err) { alert(err.error); }
});

/* ---------- Dettaglio / stampa ricetta ---------- */
async function openRicetta(id) {
  const r = await api(`ricette.php?action=get&id=${id}`);
  const rx = r.ricetta;
  $('#ricetta-view').innerHTML = `
    <div class="ric-print">
      <div class="rx-head">
        <div><b>STUDIO MEDICO POLISPECIALISTICO</b><br><span class="muted">${esc(rx.specialita)} · ${esc(rx.medico)}</span></div>
        <div class="muted">${rx.tipo === 'elettronica' ? 'RICETTA ELETTRONICA' : 'COPIA RICETTA CARTACEA'}<br>${esc(rx.luogo) || ''}${rx.luogo ? ', ' : ''}${fmtDate(rx.data)}</div>
      </div>
      <p><b>Paziente:</b> ${esc(rx.paz_cognome)} ${esc(rx.paz_nome)} &nbsp;&nbsp; <b>Data:</b> ${fmtDate(rx.data)}</p>
      <div class="diag"><b>Diagnosi:</b> ${esc(rx.diagnosi)}</div>
      <h4 style="margin:12px 0 4px">Terapia assegnata</h4>
      <table><thead><tr><th>Prodotto</th><th>Dosaggio</th><th>Quantità</th><th>Istruzioni</th></tr></thead>
      <tbody>${rx.farmaci.map(f => `<tr><td>${esc(f.prodotto)}</td><td>${esc(f.dosaggio)}</td><td>${esc(f.quantita)}</td><td>${esc(f.istruzioni)}</td></tr>`).join('') || '<tr><td colspan="4">—</td></tr>'}</tbody></table>
      ${rx.esami ? `<div class="diag">${ico('flask')} <b>Esami clinici e/o diagnostici richiesti:</b> ${esc(rx.esami)}</div>` : ''}
      ${rx.pdf_originale ? `<p>${ico('file')} Copia scannerizzata: <a href="api/ricette.php?action=pdf&id=${rx.id}" target="_blank">${esc(rx.pdf_originale)}</a></p>` : ''}
      ${rx.note ? `<p><b>Note:</b> ${esc(rx.note)}</p>` : ''}
      <div class="sign">${esc(rx.luogo) || ''}${rx.luogo ? ', ' : ''}${fmtDate(rx.data)}<br><br>Timbro e firma del medico<br><br>______________________<br><span class="muted" style="font-size:12px">${esc(rx.medico)}</span></div>
    </div>`;
  openDlg('#dlg-ricetta');
}
$('#btn-print-ricetta').addEventListener('click', () => {
  const contenuto = $('#ricetta-view').innerHTML;
  if (!contenuto.trim()) { alert('Apri prima la ricetta da stampare.'); return; }
  const w = window.open('', '_blank', 'width=820,height=900');
  if (!w) { alert('Il browser ha bloccato la finestra di stampa: consenti i popup per questo sito e riprova.'); return; }
  /* CSS autosufficiente: il popup non eredita il foglio dell\'app (base = about:blank,
   * il <link> relativo non si caricava → pagina bianca). Riproduco qui gli stili di stampa
   * di style.css con colori fissi; le icone sprite (<use>) non esistono qui e vengono nascoste. */
  const css = `
    body { font-family: system-ui, sans-serif; color: #1e2a36; background: #fff; margin: 0; padding: 24px; }
    .ric-print { font-size: 14.5px; max-width: 720px; margin: 0 auto; }
    .ric-print .rx-head { display: flex; justify-content: space-between; gap: 16px; border-bottom: 2px solid #0b6e6e; padding-bottom: 8px; }
    .ric-print .rx-head b { color: #0a5a5a; }
    .ric-print table { width: 100%; border-collapse: collapse; margin: 10px 0; }
    .ric-print td, .ric-print th { border: 1px solid #ccd8e0; padding: 6px 8px; font-size: 13.5px; text-align: left; vertical-align: top; }
    .ric-print .diag { background: #f4f8fa; border: 1px solid #d8e4e8; border-radius: 8px; padding: 10px 12px; }
    .ric-print .sign { text-align: right; margin-top: 30px; font-style: italic; }
    .ric-print h4 { margin: 12px 0 4px; }
    .muted { color: #6b7f8c; }
    a { color: #0b6e6e; }
    .ic { display: none !important; }
    @media print { body { padding: 0; } .ric-print { max-width: none; } }
  `;
  w.document.write(`<!DOCTYPE html><html lang="it"><head><meta charset="utf-8"><title>Ricetta — Studio Medico</title>
    <base href="${esc(document.baseURI)}">
    <style>${css}</style></head><body>${contenuto}
    <script>window.addEventListener('load', () => setTimeout(() => window.print(), 120));<\/script>
    </body></html>`);
  w.document.close();
});

/* ================= CALENDARIO ================= */
const PX_PER_MIN = 1.4, CAL_START = 8 * 60, CAL_END = 20 * 60, SLOT = 30;

$('#cal-prev').addEventListener('click', () => shiftDay(-1));
$('#cal-next').addEventListener('click', () => shiftDay(1));
$('#cal-today').addEventListener('click', () => { state.calDate = oggi(); renderCalendario(); });
$('#cal-medico').addEventListener('change', () => { state.calMedico = $('#cal-medico').value; renderCalendario(); });
function shiftDay(d) {
  const dt = new Date(state.calDate + 'T12:00:00');
  if (state.calView === 'mese') dt.setMonth(dt.getMonth() + d);
  else dt.setDate(dt.getDate() + d);
  state.calDate = ymd(dt);
  renderCalendario();
}


async function renderCalendario() {
  if (state.calView === 'mese') return renderCalMese();
  return renderCalGiorno();
}

function calLabel() {
  const d = new Date(state.calDate + 'T12:00:00');
  const label = state.calView === 'mese'
    ? d.toLocaleDateString('it-IT', { month: 'long', year: 'numeric' })
    : d.toLocaleDateString('it-IT', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
  $('#cal-date-label').textContent = label.charAt(0).toUpperCase() + label.slice(1);
}

function calRange() {
  const d = new Date(state.calDate + 'T12:00:00');
  if (state.calView === 'mese') {
    const from = ymd(new Date(d.getFullYear(), d.getMonth(), 1));
    const to = ymd(new Date(d.getFullYear(), d.getMonth() + 1, 0));
    return { from, to };
  }
  return { from: state.calDate, to: state.calDate };
}

async function loadCalAppuntamenti() {
  const { from, to } = calRange();
  const r = await api(`appuntamenti.php?action=list&from=${from}&to=${to}&medico_id=${state.calMedico}`);
  return r.appuntamenti;
}

/* ---- vista giornaliera: 3 colonne stanza ---- */
/* True se il medico è attivo: tollerante al campo mancante (liste medici senza la colonna). */
function medicoAttivo(m) { return m.attivo === undefined || +m.attivo; }
/* Disponibilità settimanali del medico selezionato nel filtro calendario:
 * le sue fasce dirette o quelle della sua specialità non vincolate ad altri medici. */
function fasceDelMedico(tutte) {
  if (!state.calMedico) return [];
  const med = state.medici.find(m => String(m.id) === String(state.calMedico));
  return tutte.filter(f => String(f.medico_id || '') === String(state.calMedico)
    || (!f.medico_id && med && +f.specialita_id === +med.specialita_id));
}

async function renderCalGiorno() {
  calLabel();
  $('#cal-grid').classList.remove('cal-mese');
  const [apps, tutteFasce] = await Promise.all([
    loadCalAppuntamenti(),
    state.calMedico ? api('studi.php?action=fasce').then(r => r.fasce) : Promise.resolve([])
  ]);
  const fasceMedico = fasceDelMedico(tutteFasce);
  // giorno della settimana (1=lun … 7=dom) della data visualizzata
  const wd = (new Date(state.calDate + 'T12:00:00').getDay() + 6) % 7 + 1;
  const fasciaBand = (f, room) => {
    if (+f.stanza !== room || +f.giorno_settimana !== wd) return '';
    const inizio = Math.max(CAL_START, (+f.ora_inizio.slice(0, 2)) * 60 + (+f.ora_inizio.slice(3, 5)));
    const fine = Math.min(CAL_END, (+f.ora_fine.slice(0, 2)) * 60 + (+f.ora_fine.slice(3, 5)));
    if (fine <= inizio) return '';
    return `<div class="cal-fascia-band" style="top:${(inizio - CAL_START) * PX_PER_MIN}px;height:${(fine - inizio) * PX_PER_MIN}px">
      <span class="cal-fascia-label">${f.ora_inizio.slice(0, 5)}–${f.ora_fine.slice(0, 5)}${f.specialita ? ' · ' + esc(f.specialita) : ''}</span>
    </div>`;
  };
  const inFascia = (room, minuti) => fasceMedico.some(f => +f.stanza === room && +f.giorno_settimana === wd
    && minuti >= Math.max(CAL_START, (+f.ora_inizio.slice(0, 2)) * 60 + (+f.ora_inizio.slice(3, 5)))
    && minuti < Math.min(CAL_END, (+f.ora_fine.slice(0, 2)) * 60 + (+f.ora_fine.slice(3, 5))));


  const oggiISO = oggi();
  let html = `<div class="cal-head"></div>` + [1, 2, 3].map(n =>
    `<div class="cal-head ${state.calDate === oggiISO ? 'oggi' : ''}">${ico('door')} Stanza ${n}<span class="cal-room-note">sala visite</span></div>`).join('');
  // colonna orari
  html += `<div class="cal-col" style="border-left:0">`;
  for (let m = CAL_START; m < CAL_END; m += SLOT) {
    if (m % 60 === 0) html += `<div class="cal-time" style="position:absolute;top:${(m - CAL_START) * PX_PER_MIN}px;width:100%">${String(m / 60).padStart(2, '0')}:00</div>`;
  }
  html += `</div>`;
  // colonne stanze
  for (let room = 1; room <= 3; room++) {
    html += `<div class="cal-col" data-room="${room}" style="height:${(CAL_END - CAL_START) * PX_PER_MIN}px">`;
    // bande verdi tenue: disponibilità settimanali del medico selezionato
    if (fasceMedico.length) html += fasceMedico.map(f => fasciaBand(f, room)).join('');
    for (let m = CAL_START; m < CAL_END; m += SLOT) {
      const hh = String(Math.floor(m / 60)).padStart(2, '0'), mm = String(m % 60).padStart(2, '0');
      html += `<div class="cal-slot ${fasceMedico.length && inFascia(room, m) ? 'in-fascia' : ''}" data-room="${room}" data-ora="${hh}:${mm}" style="top:${(m - CAL_START) * PX_PER_MIN}px;height:${SLOT * PX_PER_MIN}px"></div>`;
    }
    apps.filter(a => a.stanza == room).forEach(a => {
      const start = (+a.ora.slice(0, 2)) * 60 + (+a.ora.slice(3, 5));
      const top = (start - CAL_START) * PX_PER_MIN, h = a.durata_min * PX_PER_MIN - 3;
      const insoluto = +a.importo > +a.pagato;
      const badgeStato = a.stato === 'da_confermare' ? '<span class="paywarn" style="background:#fff;color:var(--warn)">da confermare</span>' : '';
      html += `
        <div class="cal-ev ${a.stato === 'annullato' ? 'annullato' : ''} ${a.stato === 'da_confermare' ? 'da-confermare' : ''}" data-id="${a.id}"
             style="top:${top}px;height:${h}px;background:${specColor(a.specialita)}">
          <b>${ico(specIcon(a.specialita))} ${a.ora.slice(0, 5)} ${esc(a.paz_cognome ? a.paz_cognome + ' ' + a.paz_nome : '—')}</b>
          <span class="evmeta">${esc(a.medico)}${a.motivo ? ' · ' + esc(a.motivo) : ''}${badgeStato}${insoluto ? `<span class="paywarn">insoluto</span>` : ''}</span>
        </div>`;
    });
    html += `</div>`;
  }
  $('#cal-grid').innerHTML = html;
  /* Calendario in SOLO VISUALIZZAZIONE: gli slot non sono più cliccabili per
   * prenotare — l'inserimento è nel tab «Prenota». Le tessere aprono i dettagli. */
  // legenda colori specialità
  const legenda = [...new Set(apps.map(a => a.specialita))];
  $('#cal-legend').innerHTML = (legenda.length
    ? 'Colori: ' + legenda.map(sp => `<span class="leg"><span class="dot" style="background:${specColor(sp)}"></span>${esc(sp)}</span>`).join(' ')
    : '')
    + '<span class="leg">Clic su una tessera per i dettagli · per prenotare usa il tab «Prenota»</span>'
    + (fasceMedico.length
      ? '<span class="leg"><span class="dot" style="background:rgba(72,187,120,.35)"></span>verde tenue = disponibilità settimanali del medico selezionato (fascia oraria · stanza)</span>'
      : '');
  $$('#cal-grid .cal-ev').forEach(ev => ev.addEventListener('click', e => { e.stopPropagation(); openAppuntamento(+ev.dataset.id); }));
}

$('#btn-new-app').addEventListener('click', () => { switchTab('prenota'); });

/* ================= PRENOTA (front desk: Data → Medico → Slot → Paziente) ================= */
let _prTok = 0;

async function renderPrenota() {
  const f = $('#form-prenota');
  if (!f) return;
  if (!f.data.value) f.data.value = state.calDate || oggi();
  const r = await api('tabelle.php?action=medici');
  state.medici = r.medici;
  renderPrenotaAgenda();
  await refreshPrenotaMedici();
  await refreshPrenotaSlot();
}

/* Medici disponibili nel giorno scelto (fasce dirette o della loro specialità non vincolate ad altri) */
async function refreshPrenotaMedici() {
  const tok = ++_prTok;
  const f = $('#form-prenota');
  const data = f.data.value;
  if (!data) return;
  const rf = await api('studi.php?action=fasce');
  if (tok !== _prTok) return;
  const wd = (((new Date(data + 'T12:00:00')).getDay() + 6) % 7) + 1;
  const fasceGiorno = rf.fasce.filter(x => +x.giorno_settimana === wd);
  const base = state.utente?.ruolo === 'medico'
    ? state.medici.filter(m => m.id === state.utente.id)
    : state.medici.filter(m => medicoAttivo(m));
  const compatibili = m => fasceGiorno.filter(x => (!x.specialita_id || +x.specialita_id === +m.specialita_id) && (!x.medico_id || +x.medico_id === +m.id));
  const disponibili = fasceGiorno.length ? base.filter(m => compatibili(m).length) : base;
  const sel = f.medico_id;
  const medPre = sel.value;
  if (state.utente?.ruolo === 'medico') {
    sel.innerHTML = `<option value="${state.utente.id}">Io — ${esc(state.utente.nome_completo || '')}</option>`;
  } else if (!disponibili.length) {
    sel.innerHTML = `<option value="">Nessun medico disponibile il ${fmtDate(data)}</option>`;
  } else {
    sel.innerHTML = `<option value="">— seleziona un medico (${disponibili.length} disponibil${disponibili.length === 1 ? 'e' : 'i'}) —</option>` +
      disponibili.map(mm => `<option value="${mm.id}">${esc(mm.nome_completo)} — ${esc(mm.specialita || 'specialità non indicata')} · ${
        compatibili(mm).map(x => `St.${x.stanza} ${x.ora_inizio.slice(0, 5)}–${x.ora_fine.slice(0, 5)}`).join(', ')}</option>`).join('');
  }
  if (medPre && [...sel.options].some(o => o.value === medPre)) sel.value = medPre;
  else f.slot.value = '';
}

/* Slot veramente liberi del medico scelto in quella data (API disponibilità: fasce + conflitti) */
async function refreshPrenotaSlot() {
  const f = $('#form-prenota');
  const grid = $('#pr-slots');
  const nascondiBanner = () => { const b = $('#pr-stanza-banner'); if (b) b.classList.add('hidden'); };
  if (!f.data.value) { grid.innerHTML = '<span class="hint">Scegli una data.</span>'; nascondiBanner(); return updateRiepilogoPrenota(); }
  if (!f.medico_id.value) {
    grid.innerHTML = '<span class="hint">Seleziona prima il medico: mostro solo gli slot veramente liberi.</span>';
    nascondiBanner();
    return updateRiepilogoPrenota();
  }
  const dur = +(f.durata_min.value || 30);
  const r = await api(`appuntamenti.php?action=disponibilita&from=${f.data.value}&giorni=1&durata_min=${dur}&medico_id=${f.medico_id.value}`);
  const slots = r.giorni?.[0]?.slots || [];
  const selKey = f.slot.value;
  if (!slots.length) {
    grid.innerHTML = `<span class="hint">Nessuno slot libero il ${fmtDate(f.data.value)} per questo medico${state.calDate && f.data.value < oggi() ? ' (data passata)' : ''}.</span>`;
    nascondiBanner();
  } else {
    // un solo riquadro grande sopra la riga degli slot: stanza/e, colore della specialità del medico scelto
    const med = state.medici.find(m => String(m.id) === f.medico_id.value);
    const col = med ? specColor(med.specialita || '') : '#64748b';
    const stanze = [...new Set(slots.map(s => +s.stanza))].sort((a, b) => a - b);
    const banner = $('#pr-stanza-banner');
    if (banner) {
      banner.innerHTML = stanze.length === 1
        ? `Stanza ${stanze[0]}`
        : stanze.map(s => `Stanza ${s}`).join('  ·  ');
      banner.classList.toggle('hidden', !stanze.length);
      banner.style.background = col;
    }
    grid.innerHTML = slots.map(s => {
      const key = `${s.ora}|${s.stanza}`;
      return `<button type="button" class="slot-btn${key === selKey ? ' sel' : ''}" data-key="${key}">${s.ora}</button>`;
    }).join('');
  }
  updateRiepilogoPrenota();
}

function updateRiepilogoPrenota() {
  const f = $('#form-prenota');
  const [ora, stanza] = (f.slot.value || '|').split('|');
  const med = state.medici.find(m => String(m.id) === f.medico_id.value);
  const pz = f.paziente_cerca.dataset.scelto || '';
  const pezzi = [];
  if (f.data.value) pezzi.push(fmtDate(f.data.value));
  if (med) pezzi.push(esc(med.nome_completo));
  if (ora) pezzi.push(`ore ${ora} · St.${stanza}`);
  if (pz) pezzi.push(`paz. ${esc(pz)}`);
  $('#pr-riepilogo').innerHTML = pezzi.length ? `${ico('check')} ${pezzi.join(' — ')}` : '';
}

async function renderPrenotaAgenda() {
  const el = $('#pr-agenda');
  const f = $('#form-prenota');
  const data = f.data.value || oggi();
  const r = await api(`appuntamenti.php?action=list&from=${data}&to=${data}`);
  const apps = r.appuntamenti || [];
  if (!apps.length) { el.innerHTML = `<p class="hint">Nessun appuntamento il ${fmtDate(data)}.</p>`; return; }
  el.innerHTML = [1, 2, 3].map(room => {
    const n = apps.filter(a => +a.stanza === room);
    return `<div class="pr-stanza"><b>Stanza ${room}</b>${n.length ? n.map(a => `
      <div class="pr-ev${a.stato === 'annullato' ? ' annullato' : ''}" style="border-left-color:${specColor(a.specialita)}">
        <b>${a.ora.slice(0, 5)}</b> ${esc(a.paz_cognome || '—')} · ${esc(a.medico || '')}
      </div>`).join('') : '<span class="hint">libera</span>'}</div>`;
  }).join('');
}

/* cambi data/medico/durata → ricalcolo a cascata */
$('#form-prenota').addEventListener('change', e => {
  if (e.target.name === 'data') {
    $('#form-prenota').slot.value = '';
    refreshPrenotaMedici().then(refreshPrenotaSlot);
    renderPrenotaAgenda();
  } else if (['medico_id', 'durata_min'].includes(e.target.name)) {
    $('#form-prenota').slot.value = '';
    refreshPrenotaSlot();
  }
});

/* selezione slot (delegata: la griglia si rigenera) */
$('#pr-slots').addEventListener('click', e => {
  const b = e.target.closest('.slot-btn');
  if (!b) return;
  $$('#pr-slots .slot-btn').forEach(x => x.classList.toggle('sel', x === b));
  $('#form-prenota').slot.value = b.dataset.key;
  updateRiepilogoPrenota();
});

attachPatientAutocomplete('pr-paziente-cerca', 'pr-paziente-suggestions', (id, name) => {
  const inp = $('#pr-paziente-cerca');
  inp.dataset.scelto = name;
  $('#form-prenota').paziente_id.value = id;
  updateRiepilogoPrenota();
});
$('#pr-paziente-cerca').addEventListener('input', () => {
  const inp = $('#pr-paziente-cerca');
  if (!inp.value.trim()) { delete inp.dataset.scelto; $('#form-prenota').paziente_id.value = ''; updateRiepilogoPrenota(); }
});

$('#form-prenota').addEventListener('submit', async e => {
  e.preventDefault();
  const f = e.target;
  const err = $('#pr-err');
  err.style.color = '';
  err.textContent = '';
  const [ora, stanza] = (f.slot.value || '|').split('|');
  if (!f.medico_id.value) return prErr('Seleziona il medico.');
  if (!ora) return prErr('Seleziona uno slot libero.');
  if (!f.paziente_id.value) return prErr('Seleziona il paziente (scrivi nome o telefono e scegli dal suggerimento).');
  try {
    await api('appuntamenti.php?action=create', { json: {
      medico_id: +f.medico_id.value, stanza: +stanza, data: f.data.value, ora,
      durata_min: +(f.durata_min.value || 30), motivo: f.motivo.value,
      importo: +(f.importo?.value || 0), paziente_id: +f.paziente_id.value, stato: 'confermato'
    }});
    err.style.color = '#2f855a';
    err.textContent = 'Prenotazione registrata ✓';
    f.paziente_id.value = ''; f.paziente_cerca.value = ''; delete f.paziente_cerca.dataset.scelto;
    f.slot.value = '';
    setTimeout(() => { err.textContent = ''; err.style.color = ''; }, 3000);
    renderPrenotaAgenda();
    refreshPrenotaSlot();
  } catch (ex) {
    err.style.color = '#c0392b';
    err.textContent = ex.error || 'Errore di salvataggio';
  }
});
function prErr(msg) { const e = $('#pr-err'); e.style.color = '#c0392b'; e.textContent = msg; }
/* ================= FINE PRENOTA ================= */

/* Selettore vista Giorno / Mese */
$('#cal-view-giorno').addEventListener('click', () => setCalView('giorno'));
$('#cal-view-mese').addEventListener('click', () => setCalView('mese'));
function setCalView(v) {
  state.calView = v;
  $('#cal-view-giorno').classList.toggle('active', v === 'giorno');
  $('#cal-view-mese').classList.toggle('active', v === 'mese');
  $('#btn-new-app').classList.toggle('hidden', v === 'mese');
  renderCalendario();
}

/* ---- vista mensile stile Google Calendar: griglia con chip appuntamenti ---- */
async function renderCalMese() {
  calLabel();
  $('#cal-grid').classList.remove('cal-lista');
  $('#cal-grid').classList.add('cal-mese');
  const apps = await loadCalAppuntamenti();
  const perGiorno = {};
  apps.forEach(a => { (perGiorno[a.data] ??= []).push(a); });

  const d = new Date(state.calDate + 'T12:00:00');
  const year = d.getFullYear(), month = d.getMonth();
  const primo = new Date(year, month, 1);
  const offsetLun = (primo.getDay() + 6) % 7; // lunedì = 0
  const giorniNelMese = new Date(year, month + 1, 0).getDate();
  const nRighe = Math.ceil((offsetLun + giorniNelMese) / 7);
  const nCelle = nRighe * 7;
  const giornoOggi = oggi();

  let html = ['Lun', 'Mar', 'Mer', 'Gio', 'Ven', 'Sab', 'Dom']
    .map(g => `<div class="cal-mese-head">${g}</div>`).join('');

  for (let i = 0; i < nCelle; i++) {
    const dd = new Date(year, month, i + 1 - offsetLun);
    const iso = ymd(dd);
    const fuoriMese = dd.getMonth() !== month;
    const evs = perGiorno[iso] || [];
    const nAltri = Math.max(0, evs.length - 3);
    html += `
      <div class="cal-mese-giorno ${iso === giornoOggi ? 'oggi' : ''} ${fuoriMese ? 'fuori' : ''} ${evs.length ? 'ha-visite' : ''}" data-giorno="${iso}"
           title="Apri la vista giornaliera del ${dd.toLocaleDateString('it-IT')}">
        <div class="giorno-num">${dd.getDate()}</div>
        ${evs.slice(0, 3).map(a => `
          <div class="cal-mese-ev ${a.stato === 'annullato' ? 'annullato' : ''}" data-id="${a.id}"
               style="background:${specColor(a.specialita)}" title="Stanza ${a.stanza} · ${esc(a.medico)} · ${a.ora.slice(0,5)}">
            ${a.ora.slice(0, 5)} ${esc(a.paz_cognome || '—')}${+a.importo > +a.pagato ? ' €' : ''}
          </div>`).join('')}
        ${nAltri ? `<div class="cal-mese-altro">+${nAltri} altre</div>` : ''}
      </div>`;
  }
  $('#cal-grid').innerHTML = html;
  $('#cal-legend').innerHTML = 'Stile calendario: ogni appuntamento è una tessera colorata della sua specialità — clic sulla tessera per i dettagli, sulla data per la vista giornaliera';
  $$('#cal-grid .cal-mese-ev').forEach(ev => ev.addEventListener('click', e => {
    e.stopPropagation();
    openAppuntamento(+ev.dataset.id);
  }));
  $$('#cal-grid .cal-mese-giorno').forEach(cell => cell.addEventListener('click', () => {
    state.calDate = cell.dataset.giorno;
    setCalView('giorno');
  }));
}

/* Orari e stanze del dialog appuntamento: solo fasce del medico scelto per quel giorno */
let _appOrariTok = 0;
async function refreshAppOrari(prefer = {}) {
  const tok = ++_appOrariTok;
  const f = $('#form-appuntamento');
  const note = $('#app-fasce-note');
  const data = f.data.value;
  if (!data) { note.innerHTML = ''; return; }
  const wd = (((new Date(data + 'T12:00:00')).getDay() + 6) % 7) + 1;
  const r = await api('studi.php?action=fasce');
  if (tok !== _appOrariTok) return;

  /* Regola: stanza + data + orario determinano la branca. Se lo slot corrente cade
   * dentro una fascia di una specialità unica, il menu medico elenca SOLO gli
   * specialisti di quella branca (il medico loggato resta se stesso: il server lo forza
   * comunque; e se la fascia è vincolata a un medico specifico, solo lui può prenotare). */
  const oraSel = prefer.ora || f.ora.value;
  const dur = +(f.durata_min.value || 30);
  const stanzaPre = +(prefer.stanza || f.stanza.value) || 0;

  /* Branca di riferimento: se l'ora è già selezionata → le fasce che coprono lo slot;
   * altrimenti (medico ancora da scegliere) → tutte le fasce della stanza quel giorno. */
  let fasceRif = r.fasce.filter(x => +x.giorno_settimana === wd && +x.stanza === stanzaPre);
  if (oraSel) {
    const coprenti = fasceRif.filter(x => hm2min(x.ora_inizio) <= hm2min(oraSel) && hm2min(x.ora_fine) >= hm2min(oraSel) + dur);
    if (coprenti.length) fasceRif = coprenti;
  }
  const specSet = [...new Set(fasceRif.map(x => +x.specialita_id))];
  const specBound = fasceRif.length && specSet.length === 1 && specSet[0] ? specSet[0] : 0;
  /* slot affidato "solo per il medico": tutte le fasce di riferimento puntano allo stesso
   * medico → il menu mostra solo lui (evita scelte che il server bloccherebbe) */
  const medSet = [...new Set(fasceRif.map(x => +x.medico_id || 0))];
  const medBound = fasceRif.length && medSet.length === 1 && medSet[0] ? medSet[0] : 0;

  /* Menu medico guidato dalla DATA: elenca SOLO i medici con fascia in questo
   * giorno, ciascuno con specialità, stanza e orari nell'etichetta; dopo la scelta
   * la stanza si imposta da sola. Con un orario già selezionato valgono le
   * restrizioni di branca/medico della fascia che copre lo slot. */
  const selM = f.medico_id;
  const medPre = String(selM.value || '');
  const perMedico = new Map();
  for (const m of state.medici.filter(m => medicoAttivo(m))) {
    const sueM = r.fasce.filter(x => (!x.specialita_id || +x.specialita_id === +m.specialita_id) && (!x.medico_id || +x.medico_id === +m.id));
    const oggiSue = sueM.filter(x => +x.giorno_settimana === wd);
    if (oggiSue.length) perMedico.set(+m.id, oggiSue);
  }
  const fasceGiorno = r.fasce.filter(x => +x.giorno_settimana === wd);
  // senza fasce nel giorno la stanza resta libera a tutti i medici
  let disponibili = fasceGiorno.length
    ? state.medici.filter(m => medicoAttivo(m) && perMedico.has(+m.id))
    : state.medici.filter(m => medicoAttivo(m));
  const coprentiSlot = oraSel && fasceGiorno.length
    ? fasceGiorno.filter(x => +x.stanza === stanzaPre && hm2min(x.ora_inizio) <= hm2min(oraSel) && hm2min(x.ora_fine) >= hm2min(oraSel) + dur)
    : [];
  if (coprentiSlot.length) {
    const specIds = [...new Set(coprentiSlot.map(x => +x.specialita_id || 0))];
    const medIds = [...new Set(coprentiSlot.map(x => +x.medico_id || 0))];
    disponibili = disponibili.filter(m =>
      (specIds.length === 1 && specIds[0] ? +m.specialita_id === specIds[0] : true)
      && (medIds.length === 1 && medIds[0] ? +m.id === medIds[0] : true));
  }
  // in modifica il medico dell'appuntamento resta sempre selezionabile, anche senza fascia
  const editMed = f.dataset.editId ? (+medPre || 0) : 0;
  if (editMed && !disponibili.some(m => +m.id === editMed)) {
    const mm = state.medici.find(m => +m.id === editMed);
    if (mm && medicoAttivo(mm)) disponibili.push(mm);
  }

  if (state.utente?.ruolo !== 'medico') {
    if (!disponibili.length) {
      selM.innerHTML = coprentiSlot.length || (oraSel && fasceGiorno.length)
        ? '<option value="">Nessun medico compatibile con questo slot</option>'
        : '<option value="">Nessun medico disponibile in questa data</option>';
    } else {
      const lblFasce = mm => (perMedico.get(+mm.id) || [])
        .map(x => `St.${x.stanza} ${x.ora_inizio.slice(0, 5)}–${x.ora_fine.slice(0, 5)}`).join(', ')
        || (fasceGiorno.length ? 'nessuna fascia in questa data' : 'stanza libera (nessuna limitazione)');
      selM.innerHTML = `<option value="">— seleziona un medico (${disponibili.length} disponibil${disponibili.length === 1 ? 'e' : 'i'}) —</option>` +
        disponibili.map(mm => `<option value="${mm.id}">${esc(mm.nome_completo)} — ${esc(mm.specialita || 'specialità non indicata')} · ${lblFasce(mm)}</option>`).join('');
    }
  }
  if (medPre && [...selM.options].some(o => o.value === medPre)) selM.value = medPre;

  const medico = state.medici.find(m => m.id === +selM.value);
  if (!medico) {
    if (prefer.ora) {
      // slot scelto dal calendario: NON lo ripulisco, dico a che fascia appartiene
      f.ora.innerHTML = `<option value="${prefer.ora}">${prefer.ora} · slot selezionato</option>`;
      f.ora.value = prefer.ora;
      if (!fasceGiorno.length) {
        note.innerHTML = `${ico('clock')} Il ${fmtDate(data)} non ci sono fasce configurate: stanza libera a tutti i medici.`;
      } else if (!coprentiSlot.length) {
        note.innerHTML = `${ico('alert')} Slot ${prefer.ora} · St.${stanzaPre || '?'} fuori fascia. Fasce di oggi: ${
          fasceGiorno.map(x => `St.${x.stanza} ${x.ora_inizio.slice(0, 5)}–${x.ora_fine.slice(0, 5)}`).join(', ')}. Cambia ora o stanza.`;
      } else {
        note.innerHTML = `${ico('clock')} Slot ${prefer.ora} · St.${stanzaPre} nella fascia ${
          coprentiSlot.map(x => `${x.ora_inizio.slice(0, 5)}–${x.ora_fine.slice(0, 5)}${x.specialita ? ' (' + esc(x.specialita) + ')' : ''}`).join(', ')}. Seleziona il medico${
          coprentiSlot.every(x => x.medico_id) ? ' indicato' : coprentiSlot.every(x => x.specialita_id) ? ' di quella specialità' : ''} sopra.`;
      }
    } else {
      f.ora.innerHTML = '<option value="">— seleziona prima il medico —</option>';
      note.innerHTML = disponibili.length
        ? `${ico('clock')} Il ${fmtDate(data)}: ${disponibili.length} medici disponibil${disponibili.length === 1 ? 'e' : 'i'} (fascia e stanza indicati nel menu) — poi scelgo l'orario.`
        : `${ico('alert')} Il ${fmtDate(data)} non ci sono fasce configurate.`;
    }
    return;
  }

  // allineato a fascia_conflitto(): una fascia senza specialità vale per chiunque
  const sue = r.fasce.filter(x => (!x.specialita_id || +x.specialita_id === +medico.specialita_id) && (!x.medico_id || +x.medico_id === +medico.id));
  const fasce = sue.filter(x => +x.giorno_settimana === wd);

  if (!fasce.length) {
    note.innerHTML = `<span style="color:var(--danger);font-weight:600">${ico('alert')} Il medico non fa studio in questa data.</span>` +
      (sue.length ? ` Fasce di ${esc(medico.nome_completo)}: ` + sue.map(x =>
        `${GIORNI[x.giorno_settimana]} ${x.ora_inizio.slice(0, 5)}–${x.ora_fine.slice(0, 5)} (st. ${x.stanza})`).join(' · ')
        : ' Nessuna fascia configurata per questo medico.');
    f.stanza.innerHTML = '<option value="1">Stanza 1</option><option value="2">Stanza 2</option><option value="3">Stanza 3</option>';
    if (f.dataset.editId) {
      if (prefer.stanza) f.stanza.value = String(prefer.stanza);
      f.ora.innerHTML = prefer.ora
        ? `<option value="${esc(prefer.ora)}">${esc(prefer.ora)} · orario attuale</option>`
        : '<option value="">— nessuno slot disponibile —</option>';
      if (prefer.ora) f.ora.value = prefer.ora;
    } else {
      f.ora.innerHTML = '<option value="">— nessuno slot disponibile —</option>';
    }
    return;
  }
  note.innerHTML = (medBound
    ? `${ico('alert')} Slot riservato a <b>${esc((state.medici.find(m => +m.id === medBound) || {}).nome_completo || '')}</b>. `
    : specBound
      ? `${ico('alert')} Slot nella fascia di <b>${esc((state.specialita.find(s => +s.id === specBound) || {}).nome || '')}</b>: menu medico limitato a quella branca. `
      : '') + `${ico('clock')} Fasce del medico in questa data: ` + fasce.map(x =>
    `St. ${x.stanza} ${x.ora_inizio.slice(0, 5)}–${x.ora_fine.slice(0, 5)}`).join(' · ');

  // stanze ammissibili = dove il medico ha fascia quel giorno
  const stanze = [...new Set(fasce.map(x => +x.stanza))];
  f.stanza.innerHTML = stanze.map(n => `<option value="${n}">Stanza ${n}</option>`).join('');
  const stanzaScelta = (prefer.stanza && stanze.includes(+prefer.stanza)) ? +prefer.stanza
    : (stanze.includes(+f.stanza.value) ? +f.stanza.value : stanze[0]);
  f.stanza.value = stanzaScelta;

  // orari: solo slot liberi dentro le sue fasce, nella stanza scelta
  const rd = await api(`appuntamenti.php?action=disponibilita&from=${data}&giorni=1&durata_min=${f.durata_min.value || 30}&specialita_id=${medico.specialita_id}&medico_id=${medico.id}`);
  if (tok !== _appOrariTok) return;
  const slots = (rd.giorni?.[0]?.slots || []).filter(s => +s.stanza === stanzaScelta);
  const curOra = prefer.ora || f.ora.value;
  f.ora.innerHTML = slots.length
    ? slots.map(s => `<option value="${s.ora}">${s.ora}</option>`).join('')
    : '<option value="">— nessuno slot libero —</option>';
  if (curOra && slots.some(s => s.ora === curOra)) f.ora.value = curOra;
  else if (slots.length) f.ora.value = slots[0].ora;
  // in modifica l'orario attuale può non essere "libero": lo mantengo come opzione
  if (f.dataset.editId && curOra && !slots.some(s => s.ora === curOra)) {
    f.ora.insertAdjacentHTML('beforeend', `<option value="${curOra}">${curOra} · orario attuale</option>`);
    f.ora.value = curOra;
  }
}

async function newAppuntamento(room, ora, data = null, medicoId = '', pazienteId = '') {
  const f = $('#form-appuntamento');
  f.reset();
  $('#app-dlg-title').textContent = 'Nuovo appuntamento';
  $('#app-delete').hidden = true;
  f.id.value = '';
  f.data.value = data || state.calDate || oggi();
  f.ora.value = ora;
  f.stanza.value = room || stanzaPc() || 1;
  $('#app-pagamenti').innerHTML = '';
  $('#app-warn').style.display = 'none';
  await api('tabelle.php?action=medici').then(r => { state.medici = r.medici; });
  // paziente via ricerca AJAX: campi puliti all'apertura; se arrivo dalla scheda
  // paziente (o dai risultati di ricerca) precompilo nome e id
  f.paziente_id.value = '';
  f.paziente_cerca.value = '';
  delete f.paziente_cerca.dataset.scelto;
  if (pazienteId) {
    try {
      const pr = await api(`pazienti.php?action=get&id=${pazienteId}`);
      f.paziente_id.value = pazienteId;
      f.paziente_cerca.value = `${pr.paziente.cognome} ${pr.paziente.nome}`;
      f.paziente_cerca.dataset.scelto = f.paziente_cerca.value;
    } catch (e) { /* paziente non più presente: resta da cercare */ }
  }
  fillMediciSelects();
  // il medico loggato prenota SEMPRE come se stesso; per la segreteria la scheda
  // parte SENZA scelta: l'utente seleziona il medico e solo allora si applica
  // la logica fasce/branca (refreshAppOrari)
  if (state.utente?.ruolo === 'medico') {
    f.medico_id.value = String(state.utente.id);
  } else {
    if (![...f.medico_id.options].some(o => o.value === '')) {
      f.medico_id.insertAdjacentHTML('afterbegin', '<option value="">— seleziona un medico —</option>');
    }
    f.medico_id.value = medicoId ? String(medicoId) : '';
  }
  if (pazienteId) f.paziente_id.value = pazienteId;
  f.dataset.editId = '';
  openDlg('#dlg-appuntamento');
  checkSlotLive();
  refreshAppOrari({ ora, stanza: room || f.stanza.value });
}

async function openAppuntamento(id) {
  const r = await api(`appuntamenti.php?action=get&id=${id}`);
  const a = r.appuntamento;

  $('#consulta-app-title').textContent = `Appuntamento del ${fmtDate(a.data)} alle ${a.ora.slice(0, 5)}`;
  const residuo = Math.round((+(a.importo || 0) - +(a.pagato || 0)) * 100) / 100;
  $('#consulta-app-content').innerHTML = `
    <div class="visita-detail-grid">
      <div class="visita-detail-block"><span>Paziente</span><div class="visita-patient-name"><span class="pay-card-patient-icon" style="background:${specColor(a.specialita)}1a;color:${specColor(a.specialita)}">${ico('users')}</span><b>${esc(a.paz_cognome)} ${esc(a.paz_nome)}</b></div><small>${a.paz_telefono ? `${ico('phone')} ${esc(a.paz_telefono)}` : 'Telefono non disponibile'}</small></div>
      <div class="visita-detail-block"><span>Medico e specialità</span><b>${esc(a.medico)}</b><small>${chipSpec(a.specialita)}</small></div>
      <div class="visita-detail-block"><span>Orario e stanza</span><b>Stanza ${esc(a.stanza)} · ${esc(a.ora.slice(0, 5))}</b><small>${+a.durata_min || 30} minuti</small></div>
      <div class="visita-detail-block"><span>Stato</span><b><span class="badge ${statoClasse(a.stato)}">${esc(statoLabel(a.stato))}</span></b><small>${esc(a.motivo || 'Motivo non indicato')}</small></div>
    </div>
    <div class="visita-amounts">
      <div><span>Importo</span><b>${eur(a.importo)}</b></div>
      <div><span>Pagato</span><b class="ok-text">${eur(a.pagato)}</b></div>
      <div><span>Residuo</span><b class="ins">${eur(residuo)}</b></div>
    </div>
    <div class="visita-payment-history">
      <h4>Storia incassi</h4>
      ${(r.pagamenti || []).length ? r.pagamenti.map(pg => `<div class="pay-row"><span>${fmtDate(pg.data.slice(0, 10))} ${pg.data.slice(11, 16)}${pg.inserito_da ? ' · ' + esc(pg.inserito_da) : ''}</span><b>${eur(pg.importo)}</b></div>`).join('') : '<p class="muted">Nessun incasso registrato.</p>'}
    </div>`;

  $('#consulta-app-modifica').hidden = state.utente.ruolo !== 'segreteria' && state.utente.id !== a.medico_id;
  /* azione rapida per il medico: dalla visita alla ricetta elettronica già collegata al paziente */
  const btnRx = $('#consulta-app-ricetta');
  btnRx.hidden = !(state.utente.ruolo === 'medico' && a.paziente_id);
  btnRx.onclick = btnRx.hidden ? null : () => {
    const f = $('#form-ric-elettronica'); f.reset();
    f.dataset.paziente = a.paziente_id;
    $('#rx-farmaci').innerHTML = ''; addFarmacoRow('#rx-farmaci');
    closeDlg('#dlg-consulta-appuntamento');
    openDlg('#dlg-ric-elettronica');
  };
  $('#consulta-app-modifica').onclick = () => {
    closeDlg('#dlg-consulta-appuntamento');
    openAppuntamentoEdit(id, r);
  };
  $('#consulta-app-sposta').onclick = () => {
    closeDlg('#dlg-consulta-appuntamento');
    openDisponibilita(id, a.medico_id);
  };
  openDlg('#dlg-consulta-appuntamento');
}

async function openAppuntamentoEdit(id, preloaded = null) {
  const r = preloaded || await api(`appuntamenti.php?action=get&id=${id}`);
  const a = r.appuntamento;
  const f = $('#form-appuntamento');
  $('#app-dlg-title').textContent = 'Modifica appuntamento — ' + fmtDate(a.data);
  f.id.value = a.id;
  f.data.value = a.data; f.ora.value = a.ora; f.durata_min.value = a.durata_min;
  f.stanza.value = a.stanza; f.medico_id.value = a.medico_id;
  f.motivo.value = a.motivo; f.stato.value = a.stato; f.importo.value = a.importo;
  await api('tabelle.php?action=medici').then(r => { state.medici = r.medici; fillMediciSelects(); });
  f.medico_id.value = a.medico_id;
  f.paziente_id.value = a.paziente_id || '';
  f.paziente_cerca.value = a.paziente_id ? `${a.paz_cognome || ''} ${a.paz_nome || ''}`.trim() : '';
  f.paziente_cerca.dataset.scelto = f.paziente_cerca.value;
  f.dataset.editId = a.id;
  refreshAppOrari({ ora: a.ora.slice(0, 5), stanza: a.stanza });
  $('#app-delete').hidden = (state.utente.ruolo !== 'segreteria' && state.utente.id != a.medico_id);

  // Verifica live della disponibilità dello slot (allerte immediate in fase di inserimento)
  checkSlotLive();

  // Info di riprogrammazione e pulsante "Sposta"
  const rim = $('#app-rimandato');
  if (a.rimandato_a) { rim.style.display = ''; rim.innerHTML = `♻️ Appuntamento riprogrammato: spostato al <b>${esc(a.rimandato_a)}</b>`; }
  else rim.style.display = 'none';
  $('#app-sposta').onclick = () => {
    closeDlg('#dlg-appuntamento');
    openDisponibilita(a.id, a.medico_id);
  };

  // Pagamenti (solo segreteria può registrare)
  const res = +(a.importo) - +(a.pagato);
  $('#app-pagamenti').innerHTML = `
    <h4 style="margin:12px 0 4px">Importi e incassi</h4>
    <div class="pay-row"><span>Importo visita:</span><b>${eur(a.importo)}</b></div>
    <div class="pay-row"><span>Pagato:</span><b>${eur(a.pagato)}</b></div>
    <div class="pay-row"><span>Residuo:</span><b style="color:${res > 0 ? 'var(--danger)' : 'var(--ok)'}">${eur(res)}</b></div>
    ${r.pagamenti.map(pg => `<div class="pay-row muted"><span>· ${fmtDate(pg.data.slice(0, 10))}</span><span>${eur(pg.importo)}</span></div>`).join('')}
    ${state.utente.ruolo === 'segreteria' ? `
      <div class="app-pag-actions">
        <input type="number" id="quick-pay" min="0.01" step="0.01" placeholder="Importo (€)" style="width:140px">
        <button class="btn primary small" id="btn-quick-pay">Registra pagamento</button>
        ${res > 0 ? '<button class="btn small" id="btn-salda">Salda residuo</button>' : ''}
      </div>` : ''}`;
  const qp = $('#quick-pay');
  if (qp) {
    $('#btn-quick-pay').addEventListener('click', () => payAppuntamento(a.id, qp.value));
    if ($('#btn-salda')) $('#btn-salda').addEventListener('click', () => payAppuntamento(a.id, res));
  }
  openDlg('#dlg-appuntamento');
}

async function payAppuntamento(id, importo) {
  try {
    await api('appuntamenti.php?action=pay', { json: { id, importo: parseFloat(importo) } });
    openAppuntamentoEdit(id);
    renderCalendario();
  } catch (err) { alert(err.error); }
}

$('#form-appuntamento').addEventListener('submit', async e => {
  e.preventDefault();
  const f = e.target;
  const isNew = !f.id.value;
  const json = {
    id: f.id.value, data: f.data.value, ora: f.ora.value, durata_min: +f.durata_min.value,
    stanza: +f.stanza.value, medico_id: +f.medico_id.value, paziente_id: f.paziente_id.value ? +f.paziente_id.value : null,
    motivo: f.motivo.value, stato: f.stato.value, importo: +f.importo.value || 0
  };
  try {
    await api('appuntamenti.php?action=' + (isNew ? 'create' : 'update'), { json });
    closeDlg('#dlg-appuntamento');
    state.calDate = json.data;
    renderCalendario();
  } catch (err) { alert(err.error); }
});

/* ---------- Indisponibilità medico e riprogrammazione ---------- */
$('#btn-indisponibilita').addEventListener('click', () => openIndisponibilita());

async function openIndisponibilita() {
  const f = $('#form-indisponibilita');
  f.reset();
  f.data_inizio.value = oggi();
  f.data_fine.value = oggi();
  f.medico_id.innerHTML = state.medici.map(mm => `<option value="${mm.id}">${esc(mm.nome_completo)} — ${esc(mm.specialita)}</option>`).join('');
  await renderIndisponibilita();
  openDlg('#dlg-indisponibilita');
}

async function renderIndisponibilita() {
  const r = await api('indisponibilita.php?action=list');
  $('#indispo-list').innerHTML = r.indisponibilita.map(i => `
    <div class="ric-item">
      <div>
        <b>${esc(i.medico)}</b> <span class="badge elettronica">${esc(i.specialita) || ''}</span>
        <div class="muted" style="font-size:13px">${fmtDate(i.data_inizio)} → ${fmtDate(i.data_fine)}${i.motivo ? ' · ' + esc(i.motivo) : ''}</div>
      </div>
      <span class="grow"></span>
      ${+i.n_da_riprogrammare > 0 ? `<button class="btn small" data-ripr="${i.id}">Riprogramma (${i.n_da_riprogrammare})</button>` : '<span class="badge saldato">nessun appuntamento</span>'}
      <button class="btn danger small icon-only" data-del-unav="${i.id}" title="Elimina indisponibilità" aria-label="Elimina indisponibilità">${ico('x')}</button>
    </div>`).join('') || '<p class="muted">Nessuna indisponibilità registrata.</p>';
  $$('#indispo-list [data-del-unav]').forEach(b => b.addEventListener('click', async () => {
    if (!confirm('Eliminare questa indisponibilità?')) return;
    try { await api('indisponibilita.php?action=delete', { json: { id: +b.dataset.delUnav } }); renderIndisponibilita(); }
    catch (err) { alert(err.error); }
  }));
  $$('#indispo-list [data-ripr]').forEach(b => b.addEventListener('click', () => openRiprogramma(+b.dataset.ripr)));
}

async function openRiprogramma(unavId) {
  const r = await api(`indisponibilita.php?action=toccati&id=${unavId}`);
  const i = r.indisponibilita;
  $('#ripr-title').textContent = `Da riprogrammare: ${i.medico}, ${fmtDate(i.data_inizio)}–${fmtDate(i.data_fine)}`;
  $('#ripr-list').innerHTML = r.toccati.map(a => `
    <div class="ric-item">
      <b>${fmtDate(a.data)} ${a.ora.slice(0, 5)}</b>
      <span>${esc(a.paz_cognome)} ${esc(a.paz_nome)} <span class="muted" style="font-size:12px">(${esc(a.specialita)}, St.${a.stanza}${+a.importo > +a.pagato ? ' · insoluto' : ''})</span></span>
      <span class="grow"></span>
      <button class="btn primary small" data-sposta="${a.id}" data-medico="${a.medico_id}">Sposta…</button>
    </div>`).join('') || '<p class="muted">Nessun appuntamento da riprogrammare 🎉</p>';
  $$('#ripr-list [data-sposta]').forEach(b => b.addEventListener('click', async () => {
    closeDlg('#dlg-riprogramma');
    closeDlg('#dlg-indisponibilita');
    // escludi tutti gli appuntamenti toccati: i loro vecchi slot contano come liberati
    const ids = r.toccati.map(x => x.id).join(',');
    openDisponibilita(+b.dataset.sposta, b.dataset.medico, ids);
  }));
  openDlg('#dlg-riprogramma');
}

/* ---------- Ricerca disponibilità (e flusso "Sposta") ---------- */
let dispSpostaId = null;
let dispEscludi = '';

$('#btn-disponibilita').addEventListener('click', () => openDisponibilita());

async function openDisponibilita(spostaId = null, medicoPre = '', escludi = '') {
  if (!state.medici.length) {
    const r = await api('tabelle.php?action=medici');
    state.medici = r.medici;
  }
  dispSpostaId = spostaId;
  dispEscludi = escludi;
  $('#disp-title').textContent = spostaId
    ? 'Sposta appuntamento: scegli la nuova data/ora'
    : 'Cerca disponibilità per il paziente';
  const f = $('#form-disponibilita');
  f.specialita_id.innerHTML = '<option value="">Tutte le specialità</option>' +
    state.specialita.map(sp => `<option value="${sp.id}">${esc(sp.nome)}</option>`).join('');
  f.medico_id.innerHTML = '<option value="">Qualsiasi medico</option>' +
    state.medici.map(mm => `<option value="${mm.id}">${esc(mm.nome_completo)} — ${esc(mm.specialita)}</option>`).join('');
  if (medicoPre) {
    const medico = state.medici.find(mm => +mm.id === +medicoPre);
    f.medico_id.value = medicoPre;
    if (medico?.specialita_id) {
      f.specialita_id.value = String(medico.specialita_id);
    } else if (medico?.specialita) {
      const specialita = state.specialita.find(sp => sp.nome === medico.specialita);
      if (specialita) f.specialita_id.value = String(specialita.id);
    }
  }
  f.from.value = spostaId ? oggi() : state.calDate;
  f.giorni.value = 7;
  $('#disp-risultati').innerHTML = '<p class="muted">Imposta i filtri e premi «Cerca».</p>';
  openDlg('#dlg-disponibilita');
}

$('#form-disponibilita').specialita_id.addEventListener('change', e => {
  const f = $('#form-disponibilita');
  if (!e.target.value) {
    f.medico_id.innerHTML = '<option value="">Qualsiasi medico</option>' +
      state.medici.map(mm => `<option value="${mm.id}">${esc(mm.nome_completo)} — ${esc(mm.specialita)}</option>`).join('');
    return;
  }
  const mediciSpecialita = state.medici.filter(mm => +mm.specialita_id === +e.target.value);
  f.medico_id.innerHTML = '<option value="">Qualsiasi medico</option>' +
    mediciSpecialita.map(mm => `<option value="${mm.id}">${esc(mm.nome_completo)} — ${esc(mm.specialita)}</option>`).join('');
});

$('#form-disponibilita').medico_id.addEventListener('change', e => {
  if (!e.target.value) return;
  const medico = state.medici.find(mm => +mm.id === +e.target.value);
  if (medico?.specialita_id) $('#form-disponibilita').specialita_id.value = String(medico.specialita_id);
});

$('#form-disponibilita').addEventListener('submit', async e => {
  e.preventDefault();
  const f = e.target;
  const box = $('#disp-risultati');
  box.innerHTML = '<p class="muted">Ricerca in corso…</p>';
  try {
    const r = await api(`appuntamenti.php?action=disponibilita&from=${f.from.value}&giorni=${f.giorni.value}&durata_min=${f.durata_min.value}&specialita_id=${f.specialita_id.value}&medico_id=${f.medico_id.value}&escludi=${dispEscludi}`);
    const con = r.giorni.filter(g => g.slots.length);
    if (!con.length) {
      box.innerHTML = '<p class="muted">Nessuno slot libero nei giorni cercati con questi filtri. Prova ad ampliare il periodo o cambiare specialità/medico.</p>';
      return;
    }
    box.innerHTML = con.map(g => `
      <div class="disp-giorno">
        <h4>${fmtDate(g.data)} <span class="muted" style="font-size:12px">(${new Date(g.data + 'T12:00:00').toLocaleDateString('it-IT', { weekday: 'long' })})</span></h4>
        <div class="disp-chips">
          ${g.slots.map(s => `
            <button type="button" class="btn small disp-chip" data-data="${g.data}" data-ora="${s.ora}"
                    data-stanza="${s.stanza}" data-medico="${s.medico_id}" title="${esc(s.medico)} · stanza ${s.stanza} · fino alle ${s.fine}">
              ${ico('clock')} ${s.ora} <span class="muted">St.${s.stanza}</span>${dispSpostaId ? '' : ` · ${esc(s.medico)}`}
            </button>`).join('')}
        </div>
      </div>`).join('');
    $$('#disp-risultati .disp-chip').forEach(b => b.addEventListener('click', () => scegliSlot(b.dataset)));
  } catch (err) { box.innerHTML = `<p class="error">${esc(err.error || 'Errore di ricerca')}</p>`; }
});

async function scegliSlot(d) {
  if (dispSpostaId) {
    try {
      const r = await api('appuntamenti.php?action=sposta', {
        json: { id: dispSpostaId, data: d.data, ora: d.ora, stanza: +d.stanza }
      });
      dispSpostaId = null; dispEscludi = '';
      closeDlg('#dlg-disponibilita');
      alert('Appuntamento spostato a ' + r.rimandato);
      state.calDate = d.data;
      renderCalendario();
    } catch (err) { alert(err.error); }
    return;
  }
  dispSpostaId = null; dispEscludi = '';
  closeDlg('#dlg-disponibilita');
  newAppuntamento(+d.stanza, d.ora, d.data, +d.medico);
}

/* ---------- Avviso live compatibilità giorno/fascia/stanza ---------- */
let appWarnTimer = null;
['input', 'change'].forEach(ev => $('#form-appuntamento').addEventListener(ev, e => {
  if (['data', 'medico_id', 'durata_min', 'stanza'].includes(e.target.name)) refreshAppOrari();
  if (['data', 'ora', 'durata_min', 'stanza', 'medico_id'].includes(e.target.name)) {
    clearTimeout(appWarnTimer);
    appWarnTimer = setTimeout(checkSlotLive, 350);
  }
}));

async function checkSlotLive() {
  const f = $('#form-appuntamento');
  const warn = $('#app-warn');
  if (!$('#dlg-appuntamento').open) return;
  if (!f.data.value || !f.ora.value || !f.medico_id.value) { warn.style.display = 'none'; return; }
  warn.style.display = '';
  warn.className = 'app-warn pending';
  warn.textContent = 'Verifica disponibilità dello slot…';
  const p = new URLSearchParams({
    action: 'check_slot', data: f.data.value, ora: f.ora.value, durata_min: f.durata_min.value,
    stanza: f.stanza.value, medico_id: f.medico_id.value, id: f.id.value || ''
  });
  try {
    const r = await api('appuntamenti.php?' + p.toString());
    if (r.stato === 'libero') { warn.className = 'app-warn ok'; warn.textContent = '✓ ' + r.messaggio; }
    else if (r.stato === 'bloccato' || r.stato === 'occupata') { warn.className = 'app-warn red'; warn.textContent = '⚠ ' + r.messaggio; }
    else warn.style.display = 'none';
  } catch (e) {
    warn.className = 'app-warn red';
    warn.textContent = '⚠ ' + (e.error || 'Verifica non riuscita');
  }
}

$('#app-delete').addEventListener('click', async () => {
  if (!confirm('Eliminare questo appuntamento?')) return;
  try { await api('appuntamenti.php?action=delete', { json: { id: $('#form-appuntamento').id.value } }); closeDlg('#dlg-appuntamento'); renderCalendario(); }
  catch (err) { alert(err.error); }
});

/* ================= MEDICI (anagrafica) ================= */
let _mediciCache = [];
async function renderMedici() {
  const m = await api('studi.php?action=medici');
  _mediciCache = m.medici;
  $('#form-medico [name="specialita_id"]').innerHTML =
    state.specialita.map(sp => `<option value="${sp.id}">${esc(sp.nome)}</option>`).join('');
  $('#md-specialita').innerHTML = '<option value="">Tutte le specialità</option>' +
    state.specialita.map(sp => `<option value="${sp.id}">${esc(sp.nome)}</option>`).join('');
  if (!$('#md-detail').classList.contains('hidden')) return; // scheda aperta: si aggiorna al salvataggio
  renderMediciList();
}

/* elenco card, impaginazione identica ai pazienti */
function renderMediciList() {
  const q = $('#md-search').value.trim().toLowerCase();
  const spec = $('#md-specialita').value;
  const rows = _mediciCache.filter(mm =>
    (!spec || +mm.specialita_id === +spec) &&
    (!q || (mm.nome_completo || '').toLowerCase().includes(q) || (mm.username || '').toLowerCase().includes(q)));
  $('#medici-list').innerHTML = rows.map(mm => {
    const c = mm.specialita ? specColor(mm.specialita) : '#94a3b8';
    const ini = (mm.nome_completo || '?').trim().split(/\s+/).slice(0, 2).map(x => x[0].toUpperCase()).join('');
    return `
    <div class="card patient-card" data-id="${mm.id}" style="border-top:3px solid ${c};box-shadow:inset 4px 0 0 ${c}12" title="Apri la scheda del medico">
      <div class="patient-card-main">
        <span class="patient-card-icon" style="background:${c}1a;color:${c}">${ini}</span>
        <div>
          <h4>${esc(mm.nome_completo)}</h4>
          ${chipSpec(mm.specialita) || '<span class="badge annullato">senza specialità</span>'}
        </div>
      </div>
      <div class="meta patient-card-meta">
        <span>${ico('user-plus')} ${esc(mm.username)}</span>
        ${mm.telefono ? `<span>${ico('phone')} ${esc(mm.telefono)}</span>` : ''}
        ${mm.email ? `<span>${ico('mail')} ${esc(mm.email)}</span>` : ''}
        <span>${ico('clipboard')} ${mm.n_appuntamenti} visit${mm.n_appuntamenti == 1 ? 'a' : 'e'}${+mm.n_insoluti > 0 ? ` · <b class="ins">${mm.n_insoluti} ins.</b>` : ''}</span>
        ${+mm.attivo ? '<span class="badge saldato">attivo</span>' : '<span class="badge annullato">disattivato</span>'}
      </div>
    </div>`;
  }).join('') || `<p class="empty">${ico('user-plus')} Nessun medico trovato.</p>`;
  $$('#medici-list .card').forEach(c => c.addEventListener('click', () => openSchedaMedico(+c.dataset.id)));
}

/* scheda del medico: dati utente, statistiche e azioni */
function openSchedaMedico(id) {
  const mm = _mediciCache.find(x => +x.id === id);
  if (!mm) return;
  const c = mm.specialita ? specColor(mm.specialita) : '#94a3b8';
  const ini = (mm.nome_completo || '?').trim().split(/\s+/).slice(0, 2).map(x => x[0].toUpperCase()).join('');
  $('#md-scheda').innerHTML = `
    <div class="card patient-card" style="border-top:3px solid ${c}">
      <div class="patient-card-main">
        <span class="patient-card-icon" style="background:${c}1a;color:${c}">${ini}</span>
        <div>
          <h4>${esc(mm.nome_completo)}</h4>
          ${chipSpec(mm.specialita) || '<span class="badge annullato">senza specialità</span>'}
        </div>
      </div>
      <div class="meta patient-card-meta">
        <span>${ico('user-plus')} Username: <b>${esc(mm.username)}</b></span>
        <span>${ico('lock')} Password: •••••••• <small class="muted">(nascosta per sicurezza — «Modifica scheda» per reimpostarla)</small></span>
        <span>${ico('phone')} ${esc(mm.telefono) || 'Telefono non indicato'}</span>
        <span>${ico('mail')} ${esc(mm.email) || 'Email non indicata'}</span>
        <span>${ico('clipboard')} ${mm.n_appuntamenti} visit${mm.n_appuntamenti == 1 ? 'a' : 'e'} assegnate${+mm.n_insoluti > 0 ? ` · <b class="ins">${mm.n_insoluti} con residuo</b>` : ''}</span>
        ${+mm.attivo ? '<span class="badge saldato">attivo</span>' : '<span class="badge annullato">disattivato</span>'}
      </div>
      <div class="dlg-actions" style="margin-top:10px">
        <button class="btn primary" id="md-modifica">${ico('edit')} Modifica scheda</button>
        <button class="btn" id="md-toggle" data-attivo="${mm.attivo}">${+mm.attivo ? 'Disattiva' : 'Riattiva'}</button>
      </div>
    </div>`;
  $('#md-list-toolbar').classList.add('hidden');
  $('#medici-list').classList.add('hidden');
  $('#md-detail').classList.remove('hidden');
  $('#md-modifica').addEventListener('click', () => {
    const form = $('#form-medico');
    $('#medici-form-title').textContent = 'Modifica medico — ' + mm.nome_completo;
    form.id.value = mm.id;
    form.username.value = mm.username; form.username.disabled = true;
    form.nome_completo.value = mm.nome_completo;
    form.specialita_id.value = mm.specialita_id;
    form.telefono.value = mm.telefono || '';
    form.email.value = mm.email || '';
    form.password.value = ''; form.password.placeholder = 'vuoto = invariata';
    medicoErr('');
    openDlg('#dlg-medico');
  });
  $('#md-toggle').addEventListener('click', async () => {
    try {
      await api('studi.php?action=medico_update', { json: { id: mm.id, attivo: +mm.attivo ? 0 : 1 } });
      await renderMedici();
      openSchedaMedico(mm.id);
    } catch (err) { alert(err.error); }
  });
}

$('#md-search').addEventListener('input', () => renderMediciList());
$('#md-specialita').addEventListener('change', () => renderMediciList());
$('#md-back').addEventListener('click', () => {
  $('#md-detail').classList.add('hidden');
  $('#medici-list').classList.remove('hidden');
  $('#md-list-toolbar').classList.remove('hidden');
});

$('#btn-nuovo-medico').addEventListener('click', () => {
  $('#medico-reset').click();
  $('#medici-form-title').textContent = 'Aggiungi medico';
  openDlg('#dlg-medico');
});

function medicoErr(msg) {
  const el = $('#medico-err');
  if (!msg) { el.style.display = 'none'; return; }
  el.innerHTML = `${ico('alert')} ${esc(msg)}`;
  el.style.display = 'block';
  alert('Errore nel salvataggio del medico:\n\n' + msg); // allerte esplicito, impossibile non vederlo
}
$('#medico-reset').addEventListener('click', () => {
  medicoErr('');
  const f = $('#form-medico'); f.reset(); f.id.value = '';
  f.username.disabled = false;
  f.password.placeholder = 'minimo 6 caratteri (vuoto = invariata)';
  $('#medici-form-title').textContent = 'Aggiungi medico';
  if ($('#dlg-medico').open) closeDlg('#dlg-medico');
});

$('#form-medico').addEventListener('submit', async e => {
  e.preventDefault();
  const f = e.target;
  const isEdit = !!f.id.value;
  const json = {
    id: f.id.value, username: f.username.value.trim(), nome_completo: f.nome_completo.value.trim(),
    specialita_id: +f.specialita_id.value, password: f.password.value,
    telefono: f.telefono.value.trim(), email: f.email.value.trim()
  };
  if (!isEdit && !json.password) { medicoErr('Password obbligatoria per il nuovo medico (minimo 6 caratteri)'); return; }
  try {
    await api('studi.php?action=' + (isEdit ? 'medico_update' : 'medico_create'), { json });
    closeDlg('#dlg-medico');
    await loadTabelle();
    await renderMedici();
    // scheda aperta: aggiornala coi dati appena salvati
    if (!$('#md-detail').classList.contains('hidden') && f.id.value) openSchedaMedico(+f.id.value);
  } catch (err) { medicoErr(err.error || 'Errore di salvataggio'); }
});

/* ================= STANZE (fasce orarie) ================= */
const GIORNI = ['', 'Lunedì', 'Martedì', 'Mercoledì', 'Giovedì', 'Venerdì', 'Sabato', 'Domenica'];

async function renderStudio() {
  const [f, m] = await Promise.all([
    api('studi.php?action=fasce'),
    api('studi.php?action=medici')
  ]);
  const specOpts = state.specialita.map(sp => `<option value="${sp.id}">${esc(sp.nome)}</option>`).join('');
  const mediciAttivi = m.medici.filter(mm => +mm.attivo);
  $('#form-fascia [name="specialita_id"]').innerHTML = specOpts;
  $('#form-fascia [name="medico_id"]').innerHTML = '<option value="">— tutti i medici della specialità —</option>' +
    mediciAttivi.map(mm => `<option value="${mm.id}">${esc(mm.nome_completo)} (${esc(mm.specialita)})</option>`).join('');
  _fasceCache = f.fasce;
  _mediciFasceCache = m.medici;

  /* Filtro "Disponibilità del medico": selezionando un medico l'orario mostra
   * solo i giorni e le fasce a lui compatibili (sue fasce dirette o della sua
   * specialità non vincolate ad altri) — utilità per dire alla segreteria
   * quando un medico è disponibile per gli appuntamenti. */
  const filtroSel = $('#filtro-medico-studio');
  if (filtroSel) {
    const filtroPre = filtroSel.value;
    filtroSel.innerHTML = '<option value="">Tutti i medici e tutte le fasce</option>' +
      mediciAttivi.map(mm => `<option value="${mm.id}">${esc(mm.nome_completo)} (${esc(mm.specialita)})</option>`).join('');
    if ([...filtroSel.options].some(o => o.value === filtroPre)) filtroSel.value = filtroPre;
  }
  const filtroId = filtroSel ? (+filtroSel.value || 0) : 0;
  let fasceVista = f.fasce;
  if (filtroId) {
    const med = m.medici.find(mm => +mm.id === filtroId);
    fasceVista = f.fasce.filter(x => +x.medico_id === filtroId ||
      (!x.medico_id && x.specialita_id && med && +x.specialita_id === +med.specialita_id));
  }

  // Orario settimanale: una riga per giorno (separati, non consecutivi), tre colonne stanze.
  // In ogni cella le fasce di quel giorno per quella stanza: si vede a colpo d'occhio
  // quali stanze e quali orari sono dedicati agli specialisti.
  const perGiornoStanza = {};
  fasceVista.forEach(x => {
    (perGiornoStanza[x.giorno_settimana] ||= {});
    (perGiornoStanza[x.giorno_settimana][x.stanza] ||= []).push(x);
  });
  /* senza filtro: tutti i 7 giorni (i giorni liberi attenuati);
   * con filtro: solo i giorni in cui il medico scelto ha disponibilità */
  const giorniVista = filtroId
    ? [1, 2, 3, 4, 5, 6, 7].filter(g => Object.keys(perGiornoStanza[g] || {}).length)
    : [1, 2, 3, 4, 5, 6, 7];
  $('#fasce-list').innerHTML = giorniVista.map(g => {
    const giorno = perGiornoStanza[g] || {};
    const haFasce = Object.keys(giorno).length > 0;
    return `
    <div class="giorno-riga${haFasce ? '' : ' giorno-libero'}">
      <h4 class="giorno-titolo">${GIORNI[g]}</h4>
      <div class="giorno-colonne">
        ${[1, 2, 3].map(st => {
          const fasceG = (giorno[st] || []).slice().sort((a, b) => a.ora_inizio.localeCompare(b.ora_inizio));
          return `
          <div class="stanza-col" data-stanza="${st}">
            <div class="stanza-col-tit"><span class="stanza-num">${st}</span> Stanza ${st}</div>
            ${fasceG.map(x => {
              const c = x.specialita ? specColor(x.specialita) : '#64748b';
              return `
              <div class="fascia-riga" style="border-left-color:${c}">
                <div class="fascia-testata">
                  <span class="fascia-ora">${ico('clock')} ${x.ora_inizio.slice(0, 5)}–${x.ora_fine.slice(0, 5)}</span>
                  <span class="grow"></span>
                  <button class="btn small icon-only" data-edit="${x.id}" title="Modifica fascia" aria-label="Modifica fascia">${ico('edit')}</button>
                  <button class="btn danger small icon-only" data-del="${x.id}" title="Elimina fascia" aria-label="Elimina fascia">${ico('x')}</button>
                </div>
                <div class="fascia-dettaglio">
                  <span class="spec" style="background:${c}1a;color:${c}">${x.specialita ? ico(specIcon(x.specialita)) : ''}${x.specialita ? esc(x.specialita) : 'qualsiasi specialità'}</span>
                </div>
                <div class="fascia-med">${ico(x.medico ? 'user-plus' : 'users')} ${x.medico ? esc(x.medico) : 'tutti i medici della specialità'}</div>
              </div>`;
            }).join('') || '<p class="fascia-vuota">libera</p>'}
          </div>`;
        }).join('')}
      </div>
    </div>`;
  }).join('') || `<p class="fascia-vuota">Nessuna disponibilità configurata per questo medico: aggiungi una fascia oraria con la sua specialità.</p>`;
  $$('#fasce-list [data-del]').forEach(b => b.addEventListener('click', async () => {
    if (!confirm('Eliminare questa fascia oraria?')) return;
    try { await api('studi.php?action=fascia_delete', { json: { id: +b.dataset.del } }); renderStudio(); }
    catch (err) { alert(err.error); }
  }));
  $$('#fasce-list [data-edit]').forEach(b => b.addEventListener('click', () => apriModificaFascia(+b.dataset.edit)));
}

/* Cache delle fasce correnti, per prefillare il dialog di modifica */
let _fasceCache = [];
let _mediciFasceCache = [];
const FASCIA_G_MIN = 7 * 60, FASCIA_G_MAX = 21 * 60, FASCIA_STEP = 30;
const hm2min = hm => { const [h, m] = String(hm).split(':').map(Number); return (h || 0) * 60 + (m || 0); };
const min2hm = t => `${String(Math.floor(t / 60)).padStart(2, '0')}:${String(t % 60).padStart(2, '0')}`;

/* Finestre libere (minuti da mezzanotte) per stanza+giorno, escludendo la fascia in modifica.
 * Il server blocca QUALSIASI sovrapposizione, quindi occupate = tutte le fasce di quel giorno. */
function fasciaLibere(stanza, giorno) {
  const editId = +$('#form-fascia').dataset.id || 0;
  const occ = _fasceCache
    .filter(x => +x.id !== editId && +x.stanza === stanza && +x.giorno_settimana === giorno)
    .map(x => [hm2min(x.ora_inizio), hm2min(x.ora_fine)])
    .filter(([a, b]) => b > a)
    .sort((p, q) => p[0] - q[0]);
  const libere = [];
  let cursore = FASCIA_G_MIN;
  for (const [a, b] of occ) {
    if (a > cursore) libere.push([cursore, Math.min(a, FASCIA_G_MAX)]);
    cursore = Math.max(cursore, b);
  }
  if (cursore < FASCIA_G_MAX) libere.push([cursore, FASCIA_G_MAX]);
  return libere.filter(([a, b]) => b - a >= FASCIA_STEP);
}

/* Filtri a cascata del dialog fascia: medici←specialità, giorni←stanza, stanze←giorno,
 * orari←finestre libere. Chiamata a ogni apertura e a ogni cambio di campo. */
function fasciaSlotAggiorna() {
  const f = $('#form-fascia');
  const specId = +f.specialita_id.value || 0;

  // medici: solo quelli attivi della specialità indicata
  const medPre = f.medico_id.value;
  const mediciOk = _mediciFasceCache.filter(m => +m.attivo && (!specId || +m.specialita_id === specId));
  f.medico_id.innerHTML = '<option value="">— tutti i medici della specialità —</option>' +
    mediciOk.map(mm => `<option value="${mm.id}">${esc(mm.nome_completo)} (${esc(mm.specialita)})</option>`).join('');
  if ([...f.medico_id.options].some(o => o.value === medPre)) f.medico_id.value = medPre;

  // giorni con almeno una finestra libera: nella stanza già scelta, se selezionata, altrimenti in qualche stanza
  const stPre = +f.stanza.value || 0;
  const giorniOk = [];
  for (let g = 1; g <= 7; g++) {
    const dove = stPre ? [stPre] : [1, 2, 3];
    if (dove.some(st => fasciaLibere(st, g).length)) giorniOk.push(g);
  }
  if (!giorniOk.length) {
    const note = $('#fascia-slot-note');
    if (note) note.innerHTML = `${ico('alert')} Nessuna finestra libera in nessuna stanza: elimina o modifica una fascia esistente.`;
    return;
  }
  const giornoSel = giorniOk.includes(+f.giorno_settimana.value) ? +f.giorno_settimana.value : giorniOk[0];
  f.giorno_settimana.innerHTML = giorniOk.map(g => `<option value="${g}">${GIORNI[g]}</option>`).join('');
  f.giorno_settimana.value = String(giornoSel);

  // stanze con finestre libere nel giorno scelto
  const stanzeOk = [1, 2, 3].filter(st => fasciaLibere(st, giornoSel).length);
  const stanzaSel = stanzeOk.includes(stPre) ? stPre : stanzeOk[0];
  f.stanza.innerHTML = stanzeOk.map(st => `<option value="${st}">Stanza ${st}</option>`).join('');
  f.stanza.value = String(stanzaSel);

  // orari: candidati = griglia 30' + bordi esatti delle fasce esistenti, filtrati sulle finestre libere
  const libere = fasciaLibere(stanzaSel, giornoSel);
  const cand = new Set();
  for (let t = FASCIA_G_MIN; t <= FASCIA_G_MAX; t += FASCIA_STEP) cand.add(t);
  _fasceCache.filter(x => +x.id !== (+f.dataset.id || 0) && +x.stanza === stanzaSel && +x.giorno_settimana === giornoSel)
    .forEach(x => { cand.add(hm2min(x.ora_inizio)); cand.add(hm2min(x.ora_fine)); });
  const orari = [...cand].filter(t => t >= FASCIA_G_MIN && t <= FASCIA_G_MAX).sort((a, b) => a - b);
  const inOk = t => libere.some(([a, b]) => t >= a && t + FASCIA_STEP <= b);
  const inizioOpts = orari.filter(inOk);

  const inizioPre = f.ora_inizio.value;
  f.ora_inizio.innerHTML = inizioOpts.map(t => `<option value="${min2hm(t)}">${min2hm(t)}</option>`).join('');
  if (inizioPre && inizioOpts.includes(hm2min(inizioPre))) f.ora_inizio.value = inizioPre;

  const s = hm2min(f.ora_inizio.value);
  const fineOpts = orari.filter(t => t >= s + FASCIA_STEP && libere.some(([a, b]) => s >= a && t <= b));
  const finePre = f.ora_fine.value;
  f.ora_fine.innerHTML = fineOpts.map(t => `<option value="${min2hm(t)}">${min2hm(t)}</option>`).join('');
  if (finePre && fineOpts.includes(hm2min(finePre))) f.ora_fine.value = finePre;

  // nota informativa
  const note = $('#fascia-slot-note');
  if (note) note.innerHTML = libere.length
    ? `${ico('clock')} Libere in Stanza ${stanzaSel}, ${GIORNI[giornoSel]}: ${libere.map(([a, b]) => `${min2hm(a)}–${min2hm(b)}`).join(' · ')}`
    : `${ico('alert')} Nessuna finestra libera in questa combinazione: cambia stanza o giorno.`;
}

/* cascata: il medico porta con sé la sua specialità; ogni cambio ricalcola stanza/giorno/orari.
 * Include ora_inizio: cambiando l'inizio, le opzioni di "Ora fine" devono ripartire
 * dalla nuova finestra libera (evita di poter scegliere una fine <= inizio). */
$('#form-fascia').addEventListener('change', e => {
  if (!['stanza', 'giorno_settimana', 'specialita_id', 'medico_id', 'ora_inizio'].includes(e.target.name)) return;
  const f = $('#form-fascia');
  if (e.target.name === 'medico_id' && e.target.value) {
    const med = _mediciFasceCache.find(m => +m.id === +e.target.value);
    if (med) f.specialita_id.value = String(med.specialita_id);
  }
  fasciaSlotAggiorna();
});

function apriModificaFascia(id) {
  const x = _fasceCache.find(v => +v.id === +id);
  if (!x) return;
  const f = $('#form-fascia');
  f.dataset.id = x.id;
  f.specialita_id.value = x.specialita_id ? String(x.specialita_id) : f.specialita_id.value;
  f.stanza.value = String(x.stanza);
  f.giorno_settimana.value = String(x.giorno_settimana);
  f.medico_id.value = x.medico_id ? String(x.medico_id) : '';
  $('#fascia-err').style.display = 'none';
  $('#fascia-dlg-title').textContent = 'Modifica fascia oraria';
  $('#fascia-submit').textContent = 'Salva modifiche';
  fasciaSlotAggiorna();
  /* gli orari attuali restano selezionabili anche se fuori griglia di 30' */
  [['ora_inizio', x.ora_inizio], ['ora_fine', x.ora_fine]].forEach(([n, v]) => {
    const val = v.slice(0, 5);
    if (![...f[n].options].some(o => o.value === val)) {
      f[n].insertAdjacentHTML('beforeend', `<option value="${val}">${val} · orario attuale</option>`);
    }
    f[n].value = val;
  });
  openDlg('#dlg-fascia');
}

$('#form-fascia').addEventListener('submit', async e => {
  e.preventDefault();
  const f = e.target;
  const isEdit = !!f.dataset.id;
  const json = {
    stanza: +f.stanza.value, giorno_settimana: +f.giorno_settimana.value,
    ora_inizio: f.ora_inizio.value, ora_fine: f.ora_fine.value,
    specialita_id: +f.specialita_id.value,
    medico_id: f.medico_id.value ? +f.medico_id.value : null
  };
  if (isEdit) json.id = +f.dataset.id;
  try {
    await api('studi.php?action=' + (isEdit ? 'fascia_update' : 'fascia_create'), { json });
    closeDlg('#dlg-fascia');
    renderStudio();
  } catch (err) {
    const el = $('#fascia-err');
    el.innerHTML = `${ico('alert')} ${esc(err.error || 'Errore')}`;
    el.style.display = 'block';
    alert('Errore nel salvataggio della fascia:\n\n' + (err.error || 'Errore'));
  }
});

/* apertura dialog nuova fascia */
$('#btn-nuova-fascia').addEventListener('click', () => {
  const f = $('#form-fascia');
  f.reset();
  delete f.dataset.id;
  $('#fascia-err').style.display = 'none';
  $('#fascia-dlg-title').textContent = 'Nuova fascia oraria';
  $('#fascia-submit').textContent = 'Aggiungi fascia';
  fasciaSlotAggiorna();
  openDlg('#dlg-fascia');
});

/* filtro disponibilità medico: ricarica l'orario settimanale filtrato */
$('#filtro-medico-studio').addEventListener('change', () => renderStudio());

/* ================= ACCORDI COMMERCIALI ================= */
let accordiMedici = [];
let accordiRows = [];

async function renderAccordi() {
  if (!isContabileRole(state.utente) && state.utente?.ruolo !== 'superadmin') return;
  const [mediciRes, accordiRes] = await Promise.all([
    api('accordi.php?action=medici'),
    api('accordi.php?action=list&medico_id=' + ($('#accordi-filter-medico').value || ''))
  ]);
  accordiMedici = mediciRes.medici;
  accordiRows = accordiRes.accordi;
  const cur = $('#accordi-filter-medico').value;
  $('#accordi-filter-medico').innerHTML = '<option value="">Tutti i medici</option>' +
    accordiMedici.map(mm => `<option value="${mm.id}">${esc(mm.nome_completo)} — ${esc(mm.specialita)}</option>`).join('');
  $('#accordi-filter-medico').value = cur;
  const curReportMedico = $('#report-medico').value;
  $('#report-medico').innerHTML = '<option value="">Seleziona il medico</option>' +
    accordiMedici.map(mm => `<option value="${mm.id}">${esc(mm.nome_completo)} — ${esc(mm.specialita)}</option>`).join('');
  if (curReportMedico) $('#report-medico').value = curReportMedico;
  $('#form-accordo [name="medico_id"]').innerHTML =
    accordiMedici.map(mm => `<option value="${mm.id}">${esc(mm.nome_completo)} — ${esc(mm.specialita)}</option>`).join('');

  $('#accordi-tbody').innerHTML = accordiRows.map(a => {
    const c = specColor(a.specialita);
    const periodo = `${fmtDate(a.data_inizio)}${a.data_fine ? ' → ' + fmtDate(a.data_fine) : ' → senza fine'}`;
    return `<tr>
      <td><div class="med-cell"><span class="patient-card-icon" style="width:34px;height:34px;flex-basis:34px;background:${c}1a;color:${c}">${ico('user-plus')}</span><b>${esc(a.medico)}</b></div></td>
      <td>${esc(a.tipo)}</td>
      <td class="num">${(+a.percentuale).toFixed(2).replace('.', ',')}%</td>
      <td class="num">${eur(a.importo_fisso)}</td>
      <td>${periodo}</td>
      <td>${+a.attivo ? '<span class="badge saldato">attivo</span>' : '<span class="badge annullato">disattivato</span>'}</td>
      <td style="white-space:nowrap">
        <button class="btn small" data-edit-accordo="${a.id}">${ico('edit')} Modifica</button>
        <button class="btn small danger" data-delete-accordo="${a.id}">${ico('trash')} Elimina</button>
      </td>
    </tr>`;
  }).join('') || '<tr><td colspan="7"><span class="empty-inline">Nessun accordo registrato.</span></td></tr>';

  $$('#accordi-tbody [data-edit-accordo]').forEach(b => b.addEventListener('click', () => {
    const a = accordiRows.find(x => +x.id === +b.dataset.editAccordo);
    if (!a) return;
    const f = $('#form-accordo');
    $('#accordo-dlg-title').textContent = 'Modifica accordo commerciale';
    f.reset(); f.id.value = a.id;
    f.medico_id.value = a.medico_id; f.tipo.value = a.tipo;
    f.percentuale.value = a.percentuale; f.importo_fisso.value = a.importo_fisso;
    f.data_inizio.value = a.data_inizio; f.data_fine.value = a.data_fine || '';
    f.note.value = a.note || ''; f.attivo.checked = +a.attivo === 1;
    openDlg('#dlg-accordo');
  }));
  $$('#accordi-tbody [data-delete-accordo]').forEach(b => b.addEventListener('click', async () => {
    if (!confirm('Eliminare definitivamente questo accordo commerciale?')) return;
    try { await api('accordi.php?action=delete', { json: { id: +b.dataset.deleteAccordo } }); renderAccordi(); }
    catch (err) { alert(err.error); }
  }));
}

$('#accordi-filter-medico').addEventListener('change', renderAccordi);
$('#btn-nuovo-accordo').addEventListener('click', () => {
  const f = $('#form-accordo');
  f.reset(); f.id.value = ''; f.data_inizio.value = oggi(); f.attivo.checked = true;
  $('#accordo-dlg-title').textContent = 'Nuovo accordo commerciale';
  openDlg('#dlg-accordo');
});

$('#form-accordo').addEventListener('submit', async e => {
  e.preventDefault();
  const f = e.target;
  const action = f.id.value ? 'update' : 'create';
  try {
    await api(`accordi.php?action=${action}`, { json: {
      id: f.id.value ? +f.id.value : 0,
      medico_id: +f.medico_id.value,
      tipo: f.tipo.value,
      percentuale: +f.percentuale.value,
      importo_fisso: +f.importo_fisso.value,
      data_inizio: f.data_inizio.value,
      data_fine: f.data_fine.value || null,
      note: f.note.value,
      attivo: f.attivo.checked ? 1 : 0
    } });
    closeDlg('#dlg-accordo');
    renderAccordi();
  } catch (err) { alert(err.error); }
});

/* ================= COSTI STUDIO ================= */
async function renderCostiStudio() {
  const da = $('#costi-filter-da').value;
  const a = $('#costi-filter-a').value;
  const params = new URLSearchParams({ action: 'list' });
  if (da) params.set('da', da);
  if (a) params.set('a', a);
  try {
    const r = await api('costi_studio.php?' + params.toString());
    const costi = r.costi || [];
    $('#costi-tbody').innerHTML = costi.map(c => `
      <tr>
        <td><span class="badge elettronica">${esc(c.categoria)}</span></td>
        <td class="num"><b>${eur(c.importo)}</b></td>
        <td>${fmtDate(c.data_inizio)} → ${fmtDate(c.data_fine)}</td>
        <td>${esc(c.note || '—')}</td>
        <td style="white-space:nowrap">
          <button class="btn small" data-edit-costo="${c.id}">${ico('edit')} Modifica</button>
          <button class="btn small danger" data-delete-costo="${c.id}">${ico('trash')} Elimina</button>
        </td>
      </tr>`).join('') || '<tr><td colspan="5"><span class="empty-inline">Nessun costo registrato nel periodo.</span></td></tr>';

    const totale = costi.reduce((sum, c) => sum + +c.importo, 0);
    const perCategoria = {};
    costi.forEach(c => perCategoria[c.categoria] = (perCategoria[c.categoria] || 0) + +c.importo);
    $('#costi-riepilogo').innerHTML = `<b>Totale registrato:</b> ${eur(totale)} · ` +
      Object.entries(perCategoria).map(([cat, val]) => `${esc(cat)}: <b>${eur(val)}</b>`).join(' · ');

    $$('#costi-tbody [data-edit-costo]').forEach(b => b.addEventListener('click', () => {
      const c = costi.find(x => +x.id === +b.dataset.editCosto);
      if (!c) return;
      const f = $('#form-costo-studio'); f.reset(); f.id.value = c.id;
      f.categoria.value = c.categoria; f.importo.value = c.importo;
      f.data_inizio.value = c.data_inizio; f.data_fine.value = c.data_fine; f.note.value = c.note || '';
      $('#costo-dlg-title').textContent = 'Modifica costo studio';
      openDlg('#dlg-costo-studio');
    }));
    $$('#costi-tbody [data-delete-costo]').forEach(b => b.addEventListener('click', async () => {
      if (!confirm('Eliminare questo costo dello studio?')) return;
      try { await api('costi_studio.php?action=delete', { json: { id: +b.dataset.deleteCosto } }); renderCostiStudio(); }
      catch (err) { alert(err.error); }
    }));
  } catch (err) { alert(err.error || 'Impossibile leggere i costi dello studio'); }
}

$('#costi-filter-da').value = oggi().slice(0, 8) + '01';
$('#costi-filter-a').value = oggi();
$('#btn-cerca-costi').addEventListener('click', renderCostiStudio);
$('#btn-nuovo-costo').addEventListener('click', () => {
  const f = $('#form-costo-studio'); f.reset(); f.id.value = '';
  f.data_inizio.value = oggi().slice(0, 8) + '01'; f.data_fine.value = oggi();
  $('#costo-dlg-title').textContent = 'Nuovo costo studio';
  openDlg('#dlg-costo-studio');
});
$('#form-costo-studio').addEventListener('submit', async e => {
  e.preventDefault();
  const f = e.target;
  try {
    await api(`costi_studio.php?action=${f.id.value ? 'update' : 'create'}`, { json: {
      id: f.id.value ? +f.id.value : 0, categoria: f.categoria.value,
      importo: +f.importo.value, data_inizio: f.data_inizio.value,
      data_fine: f.data_fine.value, note: f.note.value
    } });
    closeDlg('#dlg-costo-studio');
    renderCostiStudio();
  } catch (err) { alert(err.error); }
});

/* ================= REPORT COMMERCIALE MEDICO ================= */
$('#report-medico-da').value = oggi().slice(0, 8) + '01';
$('#report-medico-a').value = oggi();

async function renderReportMedico() {
  const medicoId = +$('#report-medico').value;
  const da = $('#report-medico-da').value;
  const a = $('#report-medico-a').value;
  if (!medicoId) { alert('Seleziona il medico'); return; }
  if (!da || !a) { alert('Seleziona entrambe le date'); return; }
  if (a < da) { alert('La data finale precede la data iniziale'); return; }
  try {
    const r = await api('report_medico.php?action=generate', { json: {
      medico_id: medicoId, da, a
    } });
    const x = r.report;
    const t = x.totali;
    const stat = (v, l, ic, bg, col) =>
      `<div class="dash-stat"><div class="sic" style="background:${bg};color:${col}">${ico(ic)}</div><div><div class="v">${v}</div><div class="l">${l}</div></div></div>`;
    $('#report-medico-summary').classList.remove('hidden');
    $('#report-medico-summary').innerHTML =
      stat(eur(t.fatturato), 'Fatturato', 'euro', '#e0f2fe', '#0369a1') +
      stat(eur(t.incassato), 'Incassato', 'check', '#dcfce7', '#15803d') +
      stat(eur(t.insoluto), 'Insoluto', 'alert', '#fee2e2', '#b91c1c') +
      stat(eur(t.quota_medico_incassi), 'Quota medico', 'user-plus', '#fef3c7', '#b45309') +
      stat(eur(t.spese_gestione), 'Spese studio', 'card', '#e2e8f0', '#475569') +
      stat(eur(t.margine_studio), 'Margine studio', 'chart', t.margine_studio >= 0 ? '#dcfce7' : '#fee2e2', t.margine_studio >= 0 ? '#15803d' : '#b91c1c');

    $('#report-medico-details').innerHTML = `<div class="summary" style="margin-bottom:10px">
      <b>${esc(x.medico.nome_completo)}</b> · ${esc(x.medico.specialita || 'Specialità non indicata')} · ${esc(x.periodo.da)} / ${esc(x.periodo.a)}<br>
      Fatturato: <b>${eur(t.fatturato)}</b> · Incassato: <b>${eur(t.incassato)}</b> · Insoluto: <b class="ins">${eur(t.insoluto)}</b><br>
      Quota medico su incassi: <b>${eur(t.quota_medico_incassi)}</b> · Spese: <b>${eur(t.spese_gestione)}</b> · Margine studio: <b>${eur(t.margine_studio)}</b>
    </div>`;

    $('#report-medico-results').hidden = false;
    $('#report-medico-tbody').innerHTML = x.appuntamenti.map(a => `
      <tr>
        <td>${fmtDate(a.data)} ${a.ora.slice(0,5)}</td>
        <td>${esc(a.paziente || '—')}</td>
        <td>Stanza ${a.stanza}</td>
        <td><span class="badge ${statoClasse(a.stato)}">${esc(statoLabel(a.stato))}</span></td>
        <td class="num">${eur(a.importo)}</td>
        <td class="num">${eur(a.pagato)}</td>
        <td class="num ins">${eur(a.residuo)}</td>
        <td class="num">${eur(a.quota_medico_incassi)}<br><small class="muted">${esc(a.accordo_tipo)} ${+a.percentuale ? a.percentuale + '%' : ''}</small></td>
      </tr>`).join('') || '<tr><td colspan="8"><span class="empty-inline">Nessun appuntamento nel periodo.</span></td></tr>';
  } catch (err) { alert(err.error || 'Impossibile generare il report'); }
}

$('#btn-genera-report-medico').addEventListener('click', renderReportMedico);

/* ================= PAGAMENTI ================= */
function switchPaySection(name) {
  $$('#tab-pagamenti .pay-subnav [data-pay-section]').forEach(b => b.classList.toggle('active', b.dataset.paySection === name));
  $$('#tab-pagamenti > .panel[data-pay-section]').forEach(p => p.classList.toggle('active', p.dataset.paySection === name));
}
$$('#tab-pagamenti .pay-subnav [data-pay-section]').forEach(b => b.addEventListener('click', () => switchPaySection(b.dataset.paySection)));
switchPaySection('visite');

attachPatientAutocomplete('pay-search', 'pay-search-suggestions', renderPagamenti);
$('#pay-filter').addEventListener('change', renderPagamenti);
$('#pay-search').addEventListener('input', () => { clearTimeout(window._payT); window._payT = setTimeout(renderPagamenti, 300); });

let rxTimer = null;
attachPatientAutocomplete('rx-search', 'rx-search-suggestions', renderPrescrizioni);
['input', 'change'].forEach(ev => ['rx-search', 'rx-tipo', 'rx-specialita', 'rx-da', 'rx-a'].forEach(id => {
  $(id ? '#' + id : null) && $('#' + id).addEventListener(ev, () => {
    if (id === 'rx-specialita') {
      $('#rx-search-suggestions').classList.add('hidden');
      if ($('#rx-search').value.trim().length >= 2) {
        $('#rx-search').dispatchEvent(new Event('input', { bubbles: true }));
      }
    }
    clearTimeout(rxTimer); rxTimer = setTimeout(renderPrescrizioni, 300);
  });
}));

async function renderPrescrizioni() {
  const p = new URLSearchParams({
    action: 'elenco', q: $('#rx-search').value.trim(), tipo: $('#rx-tipo').value,
    specialita_id: $('#rx-specialita').value, da: $('#rx-da').value, a: $('#rx-a').value
  });
  const r = await api('ricette.php?' + p.toString());
  const rows = r.ricette;
  const nEl = rows.filter(x => x.tipo === 'elettronica').length;
  const nCa = rows.filter(x => x.tipo === 'cartacea').length;
  $('#rx-summary').innerHTML = `Prescrizioni elencate: <b>${rows.length}</b> · Elettroniche: <b>${nEl}</b> · Cartacee con PDF: <b>${nCa}</b>`;
  $('#rx-tbody').innerHTML = rows.map(rx => `
    <tr data-rx="${rx.id}">
      <td>${fmtDate(rx.data)}</td>
      <td><span class="badge ${rx.tipo}">${rx.tipo === 'elettronica' ? 'Elettronica' : 'Cartacea'}</span></td>
      <td>${esc(rx.paz_cognome)} ${esc(rx.paz_nome)}</td>
      <td>${chipSpec(rx.specialita)}</td>
      <td>${esc(rx.medico)}</td>
      <td style="max-width:240px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">${esc(rx.diagnosi)}</td>
      <td>${rx.n_farmaci}</td>
      <td>${rx.pdf_originale ? `<a href="api/ricette.php?action=pdf&id=${rx.id}" target="_blank" title="${esc(rx.pdf_originale)}" class="pdf-link">${ico('file')} PDF</a>` : '—'}</td>
      <td><button class="btn small" data-fissa="${rx.id}" data-pz="${rx.paziente_id}" title="Prenota la visita e fissa l'importo">${ico('calendar')} Fissa visita</button></td>
    </tr>`).join('') || `<tr><td colspan="8"><span class="empty-inline">${ico('pill')} Nessuna prescrizione corrispondente.</span></td></tr>`;
  $$('#rx-tbody tr[data-rx]').forEach(tr => tr.addEventListener('click', e => {
    if (e.target.tagName === 'A') return;
    if (e.target.closest('[data-fissa]')) return;
    openRicetta(+tr.dataset.rx);
  }));
  $$('#rx-tbody [data-fissa]').forEach(b => b.addEventListener('click', () =>
    newAppuntamento(1, '09:00', null, '', +b.dataset.pz)));
}

/* Selettore paziente per registrare una ricetta dalla Contabilità */
let pickTimer = null, pickTarget = null;
attachPatientAutocomplete('pick-search', 'pick-search-suggestions', (_id, name) => renderPickList(name));
/* Scheda appuntamento: ricerca paziente AJAX (come pagina pazienti), id nel campo nascosto.
 * Se il testo viene riscritto a mano e non corrisponde più al paziente selezionato, l'id si azzera. */
attachPatientAutocomplete('app-paziente-cerca', 'app-paziente-suggestions', (id, name) => {
  const inp = $('#app-paziente-cerca');
  inp.dataset.scelto = name;
  $('#form-appuntamento').paziente_id.value = id;
});
$('#app-paziente-cerca').addEventListener('input', () => {
  const inp = $('#app-paziente-cerca');
  const f = $('#form-appuntamento');
  if (f.paziente_id.value && inp.value.trim() !== (inp.dataset.scelto || '')) f.paziente_id.value = '';
});
$('#btn-rx-cartacea-nuova').addEventListener('click', () => openPickPaziente());

function openPickPaziente() {
  pickTarget = 'cartacea';
  $('#pick-search').value = '';
  renderPickList('');
  openDlg('#dlg-pick-paziente');
  $('#pick-search').focus();
}

async function renderPickList(q) {
  const r = await api(`pazienti.php?action=list&q=${encodeURIComponent(q)}`);
  $('#pick-list').innerHTML = r.pazienti.map(pz => `
    <div class="ric-item" data-pid="${pz.id}">
      <b>${esc(pz.cognome)} ${esc(pz.nome)}</b>
      <span class="muted" style="font-size:13px">${esc(pz.specialita)} · 📞 ${esc(pz.telefono) || '—'}</span>
    </div>`).join('') || '<p class="muted">Nessun paziente trovato.</p>';
  $$('#pick-list .ric-item').forEach(el => el.addEventListener('click', () => {
    closeDlg('#dlg-pick-paziente');
    const pid = +el.dataset.pid;
    if (pickTarget === 'cartacea') {
      const f = $('#form-ric-cartacea');
      f.reset();
      f.dataset.paziente = pid;
      f.data.value = oggi();
      $('#rxc-farmaci').innerHTML = ''; addFarmacoRow('#rxc-farmaci');
      openDlg('#dlg-ric-cartacea');
    }
  }));
}
$('#pick-search').addEventListener('input', () => { clearTimeout(pickTimer); pickTimer = setTimeout(() => renderPickList($('#pick-search').value.trim()), 300); });

async function renderGiornale() {
  // menù dei medici per il filtro: sempre aggiornato, mantiene la scelta corrente
  const sel = $('#gi-medico');
  const val = sel.value;
  sel.innerHTML = '<option value="">Tutti i medici</option>' +
    state.medici.map(mm => `<option value="${mm.id}">${esc(mm.nome_completo)} — ${esc(mm.specialita)}</option>`).join('');
  sel.value = val;
  const r = await api(`report.php?action=ultimi_pagamenti&da=${$('#gi-da').value}&a=${$('#gi-a').value}&per=${$('#gi-per').value}&medico_id=${sel.value}`);
  $('#gi-totale').innerHTML = `Incassi nel periodo: <b>${eur(r.totale)}</b> · Righe elencate: <b>${r.pagamenti.length}</b>`;
  $('#pay-recenti').innerHTML = r.pagamenti.map(pg => `
    <tr>
      <td>${fmtDate(pg.data.slice(0, 10))} ${pg.data.slice(11, 16)}</td>
      <td>${fmtDate(pg.visita_data)} ${pg.ora.slice(0, 5)}</td>
      <td>${esc(pg.paz_cognome)} ${esc(pg.paz_nome)}</td>
      <td>${chipSpec(pg.specialita)}</td>
      <td>${esc(pg.medico)}</td>
      <td class="num">${eur(pg.importo)}</td>
    </tr>`).join('') || `<tr><td colspan="6"><span class="empty-inline">${ico('card')} Nessun pagamento registrato nel periodo.</span></td></tr>`;
}
$('#gi-load').addEventListener('click', renderGiornale);
// aggiornamento automatico al cambio di qualunque filtro (medico, date)
$('#gi-medico').addEventListener('change', renderGiornale);
$('#gi-per').addEventListener('change', renderGiornale);
$('#gi-da').addEventListener('change', renderGiornale);
$('#gi-a').addEventListener('change', renderGiornale);

async function renderPagamenti() {
  const q = encodeURIComponent($('#pay-search').value.trim());
  const r = await api(`report.php?action=visite&stato=${state.payTab = $('#pay-filter').value}&q=${q}`);
  const rows = r.visite;
  const totIns = rows.reduce((s, v) => s + Math.max(0, +v.importo - +v.pagato), 0);
  const totFat = rows.reduce((s, v) => s + +v.importo, 0);
  $('#pay-summary').innerHTML = `Visite elencate: <b>${rows.length}</b> · Fatturato: <b>${eur(totFat)}</b> · Insoluto: <b class="ins">${eur(totIns)}</b>`;
  $('#pay-table tbody').innerHTML = rows.map(v => {
    const specialtyColor = specColor(v.specialita);
    return `
    <tr data-id="${v.id}" style="box-shadow: inset 4px 0 0 ${specialtyColor}">
      <td><span class="pay-card-icon">${ico('calendar')}</span><span class="pay-card-date">${fmtDate(v.data)} ${v.ora.slice(0, 5)}</span></td>
      <td><span class="pay-card-patient-icon" style="background:${specialtyColor}1a;color:${specialtyColor}">${ico('users')}</span><b>${esc(v.paz_cognome)} ${esc(v.paz_nome)}</b><br><span class="muted pay-card-phone">${ico('phone')} ${esc(v.telefono) || ''}</span></td>
      <td><span class="pay-card-label">${ico('activity')} Specialità</span>${chipSpec(v.specialita)}</td>
      <td><span class="pay-card-label">${ico('user-plus')} Medico</span>${esc(v.medico)}</td>
      <td class="num">${eur(v.importo)}</td>
      <td class="num">${eur(v.pagato)}</td>
      <td class="num" style="color:${+v.importo - +v.pagato > 0 ? 'var(--danger)' : 'var(--ok)'}"><span class="pay-card-label">${ico('euro')} Residuo</span>${eur(+v.importo - +v.pagato)}</td>
      <td><button class="btn small ${isContabileRole(state.utente) ? '' : 'hidden'}" data-pay="${v.id}">${ico('euro')} Incassa</button></td>
    </tr>`;
  }).join('') || `<tr><td colspan="8"><span class="empty-inline">${ico('calendar')} Nessuna visita corrispondente.</span></td></tr>`;
  $$('#pay-table [data-pay]').forEach(b => b.addEventListener('click', e => {
    e.stopPropagation();
    openPagamento(+b.dataset.pay);
  }));
  $$('#pay-table tbody tr[data-id]').forEach(tr => {
    tr.setAttribute('tabindex', '0');
    tr.setAttribute('role', 'button');
    tr.setAttribute('aria-label', 'Apri dettaglio della visita');
    tr.addEventListener('click', e => {
      if (e.target.closest('[data-pay]')) return;
      openVisitaSaldi(+tr.dataset.id);
    });
    tr.addEventListener('keydown', e => {
      if (e.key === 'Enter' || e.key === ' ') {
        e.preventDefault();
        openVisitaSaldi(+tr.dataset.id);
      }
    });
  });
  renderPayForm(rows);
  renderGiornale();
}

$('#rx-specialita').innerHTML = '<option value="">Tutte</option>' +
  state.specialita.map(sp => `<option value="${sp.id}">${esc(sp.nome)}</option>`).join('');

/* ---------- Sezione "Registra pagamento" ---------- */
let payScelte = {};
function renderPayForm(rows) {
  payScelte = {};
  const sel = $('#pay-visita');
  const insoluti = rows.filter(v => +v.importo - +v.pagato > 0);
  sel.innerHTML = insoluti.map(v => {
    payScelte[v.id] = { residuo: Math.round((+v.importo - +v.pagato) * 100) / 100, visita_data: v.data };
    return `<option value="${v.id}">${fmtDate(v.data)} ${v.ora.slice(0, 5)} — ${esc(v.paz_cognome)} ${esc(v.paz_nome)} (${esc(v.medico)}) — residuo ${eur(v.importo - v.pagato)}</option>`;
  }).join('');
  const hint = $('#pay-form-hint');
  if (!insoluti.length) {
    sel.innerHTML = '<option value="">— nessuna visita insoluta —</option>';
    $('#pay-importo').value = '';
    $('#pay-importo').disabled = true;
    $$('#form-paga-visita button').forEach(b => b.disabled = true);
    hint.innerHTML = 'Tutte le visite sono saldate 🎉 — passa al filtro «Tutte le visite» per vedere lo storico.';
  } else {
    $('#pay-importo').disabled = false;
    $$('#form-paga-visita button').forEach(b => b.disabled = false);
    const v = insoluti[0];
    $('#pay-importo').value = payScelte[v.id].residuo;
    hint.innerHTML = `Seleziona la visita e inserisci l'importo incassato (anche parziale). Residuo della visita selezionata: <b>${eur(payScelte[sel.value].residuo)}</b>.`;
  }
}
$('#pay-visita').addEventListener('change', () => {
  const s = payScelte[$('#pay-visita').value];
  if (s) $('#pay-importo').value = s.residuo;
  $('#pay-form-hint').innerHTML = `Residuo della visita selezionata: <b>${eur(s?.residuo || 0)}</b>.`;
  if (s) $('#pay-data').value = s.visita_data; // default: data della visita
});

$('#form-paga-visita').addEventListener('submit', async e => {
  e.preventDefault();
  const id = +$('#pay-visita').value;
  if (!id) return;
  try {
    await api('appuntamenti.php?action=pay', { json: { id, importo: parseFloat($('#pay-importo').value), data: $('#pay-data').value } });
    renderPagamenti();
  } catch (err) { alert(err.error); }
});

$('#btn-salda-full').addEventListener('click', () => {
  const s = payScelte[$('#pay-visita').value];
  if (s) { $('#pay-importo').value = s.residuo; $('#form-paga-visita').requestSubmit(); }
});


async function openVisitaSaldi(id) {
  try {
    const r = await api(`appuntamenti.php?action=get&id=${id}`);
    const a = r.appuntamento;
    const pagamenti = r.pagamenti || [];
    const pagato = +(a.pagato || 0);
    const residuo = Math.round((+(a.importo || 0) - pagato) * 100) / 100;

    $('#visita-dlg-title').textContent = `Visita del ${fmtDate(a.data)} alle ${a.ora.slice(0, 5)}`;
    $('#visita-dlg-content').innerHTML = `
      <div class="visita-detail-grid">
        <div class="visita-detail-block"><span>Paziente</span><div class="visita-patient-name"><span class="pay-card-patient-icon" style="background:${specColor(a.specialita)}1a;color:${specColor(a.specialita)}">${ico('users')}</span><b>${esc(a.paz_cognome)} ${esc(a.paz_nome)}</b></div><small>${a.paz_telefono ? `${ico('phone')} ${esc(a.paz_telefono)}` : 'Telefono non disponibile'}</small></div>
        <div class="visita-detail-block"><span>Medico e specialità</span><b>${esc(a.medico)}</b><small>${chipSpec(a.specialita)}</small></div>
        <div class="visita-detail-block"><span>Appuntamento</span><b>Stanza ${esc(a.stanza)} · ${+a.durata_min || 30} minuti</b><small>${esc(a.motivo || 'Motivo non indicato')}</small></div>
        <div class="visita-detail-block"><span>Stato</span><b><span class="badge ${statoClasse(a.stato)}">${esc(statoLabel(a.stato))}</span></b></div>
      </div>
      <div class="visita-amounts">
        <div><span>Importo</span><b>${eur(a.importo)}</b></div>
        <div><span>Pagato</span><b class="ok-text">${eur(pagato)}</b></div>
        <div><span>Residuo</span><b class="ins">${eur(residuo)}</b></div>
      </div>
      <div class="visita-payment-history">
        <h4>Cronologia incassi</h4>
        ${pagamenti.length ? pagamenti.map(pg => `
          <div class="pay-row"><span>${fmtDate(pg.data.slice(0, 10))} ${pg.data.slice(11, 16)}${pg.inserito_da ? ' · ' + esc(pg.inserito_da) : ''}</span><b>${eur(pg.importo)}</b></div>`).join('') : '<p class="muted">Nessun incasso registrato.</p>'}
      </div>`;

    $('#visita-dlg-incassa').hidden = residuo <= 0 || !isContabileRole(state.utente);
    $('#visita-dlg-incassa').onclick = () => {
      closeDlg('#dlg-visita-saldi');
      openPagamento(id);
    };
    $('#visita-dlg-modifica').hidden = state.utente.ruolo === 'superadmin';
    $('#visita-dlg-modifica').onclick = () => {
      closeDlg('#dlg-visita-saldi');
      openAppuntamento(id);
    };
    openDlg('#dlg-visita-saldi');
  } catch (err) {
    alert(err.error || 'Impossibile aprire il dettaglio della visita');
  }
}

async function openPagamento(id) {
  const r = await api(`appuntamenti.php?action=get&id=${id}`);
  const a = r.appuntamento;
  const residuo = Math.round((+a.importo - +a.pagato) * 100) / 100;
  $('#pay-pz').textContent = `${a.paz_cognome} ${a.paz_nome} — ${fmtDate(a.data)} ${a.ora.slice(0, 5)} — ${a.medico}`;
  $('#pay-residuo').innerHTML = `Importo: <b>${eur(a.importo)}</b> · Pagato: <b>${eur(a.pagato)}</b> · Residuo: <b class="ins">${eur(residuo)}</b>`;
  const f = $('#form-pagamento');
  f.reset(); f.id.value = id;
  f.importo.value = residuo > 0 ? residuo : '';
  f.data.value = a.data; // l'incasso si fa alla visita (modificabile se arriva dopo)
  openDlg('#dlg-pagamento');
}

$('#form-pagamento').addEventListener('submit', async e => {
  e.preventDefault();
  const f = new FormData(e.target);
  try {
    await api('appuntamenti.php?action=pay', { json: { id: +f.get('id'), importo: parseFloat(f.get('importo')), data: f.get('data') } });
    closeDlg('#dlg-pagamento');
    renderPagamenti();
  } catch (err) { alert(err.error); }
});

/* ================= REPORT ================= */
$('#rep-load').addEventListener('click', renderReport);
$('#rep-filtro-medico').addEventListener('change', renderReport);
$('#rep-filtro-spec').addEventListener('change', renderReport);

async function renderReport() {
  const da = $('#rep-da').value, a = $('#rep-a').value;
  // filtri per medico e per specialità (solo segreteria)
  const selM = $('#rep-filtro-medico'), selS = $('#rep-filtro-spec');
  const curM = selM.value, curS = selS.value;
  selM.innerHTML = '<option value="">Tutti i medici</option>' +
    state.medici.map(mm => `<option value="${mm.id}">${esc(mm.nome_completo)} — ${esc(mm.specialita)}</option>`).join('');
  selS.innerHTML = '<option value="">Tutte le specialità</option>' +
    state.specialita.map(sp => `<option value="${sp.id}">${esc(sp.nome)}</option>`).join('');
  selM.value = curM || '';
  selS.value = curS || '';
  const r = await api(`report.php?da=${da}&a=${a}&medico_id=${selM.value}&specialita_id=${selS.value}`);
  const t = r.totali;
  // statistiche nello stile della home (card con icona colorata)
  const stat = (v, l, ic, bg, col, cls) =>
    `<div class="dash-stat ${cls || ''}"><div class="sic" style="background:${bg};color:${col}">${ico(ic)}</div><div><div class="v">${v}</div><div class="l">${l}</div></div></div>`;
  $('#rep-cards').innerHTML =
    stat(t.visite_totali, 'Visite', 'calendar', '#e0f2fe', '#0369a1') +
    stat(eur(t.fatturato), 'Fatturato', 'euro', '#fef3c7', '#b45309') +
    stat(eur(t.incassato), 'Incassato', 'check', '#dcfce7', '#15803d', 'ok') +
    stat(eur(t.insoluti), 'Insoluti', 'alert', '#fee2e2', '#b91c1c', 'bad');

  const maxV = Math.max(1, ...r.visite_specialita.map(x => +x.visite));
  $('#rep-specialita').innerHTML = r.visite_specialita.map(x => {
    const c = specColor(x.specialita);
    return `
    <div class="bar-row">
      <div class="lbl"><span class="bar-name"><span class="bar-spec-icon" style="background:${c}1a;color:${c}">${ico(specIcon(x.specialita))}</span>${esc(x.specialita)}</span><span><b>${x.visite}</b> visite</span></div>
      <div class="bar-track"><div class="bar-fill" style="width:${(+x.visite / maxV) * 100}%;background:${c}"></div></div>
    </div>`;
  }).join('') || '<p class="muted">Nessun dato nel periodo.</p>';

  const maxP = Math.max(1, ...r.top_prodotti.map(x => +x.n_prescrizioni));
  $('#rep-prodotti').innerHTML = r.top_prodotti.map(x => `
    <div class="bar-row">
      <div class="lbl"><span>${esc(x.prodotto)}</span><span><b>${x.n_prescrizioni}</b></span></div>
      <div class="bar-track"><div class="bar-fill blue" style="width:${(+x.n_prescrizioni / maxP) * 100}%"></div></div>
    </div>`).join('') || '<p class="muted">Nessuna prescrizione nel periodo.</p>';

  const meseLabel = ym => { const [y, m] = String(ym).split('-'); return new Date(+y, +m - 1, 1).toLocaleDateString('it-IT', { month: 'short', year: 'numeric' }); };
  $('#rep-mensile').innerHTML = `<table class="table"><thead><tr>
      <th>Mese</th><th class="num">Visite</th><th class="num">Fatturato</th><th class="num">Incassato</th><th class="num">Insoluto</th></tr></thead>
    <tbody>${r.mensile.map(m => `<tr><td>${meseLabel(m.mese)}</td><td class="num">${m.visite}</td><td class="num">${eur(m.fatturato)}</td><td class="num">${eur(m.incassato)}</td><td class="num">${eur(+m.fatturato - +m.incassato)}</td></tr>`).join('') || '<tr><td colspan="5" class="muted">Nessun dato.</td></tr>'}</tbody></table>`;

  $('#rep-insoluti').innerHTML = r.insoluti.map(v => `<tr>
      <td>${fmtDate(v.data)}</td>
      <td>${esc(v.paz_cognome)} ${esc(v.paz_nome)}${v.telefono ? `<br><span class="muted" style="font-size:12px">${ico('phone')} ${esc(v.telefono)}</span>` : ''}</td>
      <td>${chipSpec(v.specialita)}</td>
      <td>${esc(v.medico)}</td>
      <td class="num">${eur(v.importo)}</td><td class="num">${eur(v.pagato)}</td><td class="num" style="color:var(--danger)">${eur(v.residuo)}</td></tr>`).join('') || '<tr><td colspan="7" class="muted">Nessun insoluto 🎉</td></tr>';
}

/* ---------- Configurazione client per stanza (installer) ---------- */
/* L'installer apre il client con #stanza=N: memorizza la stanza del computer in localStorage.
   Nei nuovi appuntamenti la stanza viene precompilata; nel topbar compare l'indicazione. */
function configurastanza() {
  const m = location.hash.match(/stanza=([1-3])/);
  if (m) {
    localStorage.setItem('stanza_default', m[1]);
    history.replaceState(null, '', location.pathname + location.search);
  }
}
const stanzaPc = () => +(localStorage.getItem('stanza_default') || 0);

/* ---------- Avvio ---------- */
(async () => {
  configurastanza();
  try {
    const r = await api('auth.php?action=me');
    state.utente = r.utente;
    state.csrfToken = r.csrf_token || '';
    showApp();
  } catch (e) { showLogin(); }
})();

/* ---------- Firma elettronica modulo GDPR (gratuita, interna al gestionale) ---------- */
let gdfCtx = null, gdfSigned = false;

function apriDialogFirmaGdpr(pazienteId, nomeCompleto) {
  $('#gdf-paziente').innerHTML = `${ico('users')} Paziente: <b>${nomeCompleto}</b> — il consenso 1 è prerequisito per firmare`;
  $('#gdf-luogo').value = 'Napoli';
  $('#gdf-c3').checked = true; $('#gdf-c2').checked = false; $('#gdf-c4').checked = false;
  const canvas = $('#gdf-canvas');
  gdfCtx = canvas.getContext('2d');
  gdfCtx.clearRect(0, 0, canvas.width, canvas.height);
  gdfCtx.lineWidth = 3.5; gdfCtx.lineCap = 'round'; gdfCtx.lineJoin = 'round'; gdfCtx.strokeStyle = '#111827';
  gdfSigned = false;
  $('#gdf-canvas-hint').textContent = 'Firma nel riquadro bianco qui sopra';
  $('#gdf-submit').disabled = true;
  $('#form-gdpr-firma').dataset.paziente = pazienteId;
  openDlg('#dlg-gdpr-firma');
  $('#gdf-c1').checked = true;
}

function gdfPos(e, canvas) {
  const r = canvas.getBoundingClientRect();
  return [(e.clientX - r.left) * canvas.width / r.width, (e.clientY - r.top) * canvas.height / r.height];
}
function gdfInitPad() {
  const canvas = $('#gdf-canvas');
  let drawing = false, last = null;
  const start = e => { drawing = true; last = gdfPos(e, canvas); e.preventDefault(); };
  const move = e => {
    if (!drawing) return;
    const [x, y] = gdfPos(e, canvas);
    gdfCtx.beginPath(); gdfCtx.moveTo(last[0], last[1]); gdfCtx.lineTo(x, y); gdfCtx.stroke();
    last = [x, y];
    if (!gdfSigned) { gdfSigned = true; $('#gdf-submit').disabled = false; $('#gdf-canvas-hint').textContent = 'Firma acquisita: premi «Firma e genera PDF»'; }
    e.preventDefault();
  };
  const end = () => { drawing = false; };
  canvas.addEventListener('pointerdown', start);
  canvas.addEventListener('pointermove', move);
  canvas.addEventListener('pointerup', end);
  canvas.addEventListener('pointerleave', end);
  canvas.addEventListener('touchstart', start, { passive: false });
  canvas.addEventListener('touchmove', move, { passive: false });
  $('#gdf-clear').addEventListener('click', () => {
    gdfCtx.clearRect(0, 0, canvas.width, canvas.height);
    gdfSigned = false; $('#gdf-submit').disabled = true;
    $('#gdf-canvas-hint').textContent = 'Firma nel riquadro bianco qui sopra';
  });
}

/* ================= PRONTUARIO PRODOTTI ================= */
function renderProntuario() {
  // Carica tutti i prodotti dallo stato globale
  const prodotti = state.prodotti || [];
  
  // Filtra per tipo
  const tipoFiltro = $('#prontuario-tipo') ? $('#prontuario-tipo').value : 'Tutti';
  
  // Filtra per ricerca
  const cercaTesto = $('#prontuario-cerca') ? $('#prontuario-cerca').value.trim().toLowerCase() : '';
  
  let filtrati = prodotti;
  
  if (tipoFiltro !== 'Tutti') {
    filtrati = filtrati.filter(p => p.tipo === tipoFiltro);
  }
  
  if (cercaTesto) {
    filtrati = filtrati.filter(p =>
      p.nome.toLowerCase().includes(cercaTesto) ||
      (p.principio_attivo && p.principio_attivo.toLowerCase().includes(cercaTesto))
    );
  }
  
  // Renderizza la tabella
  const tbody = $('#prontuario-body');
  if (!tbody) return;
  
  if (filtrati.length === 0) {
    tbody.innerHTML = `<tr><td colspan="4" class="muted">Nessun prodotto trovato.</td></tr>`;
    $('#prontuario-nota').textContent = 'Nessun prodotto corrisponde ai filtri';
    return;
  }
  
  tbody.innerHTML = filtrati.map(p => `
    <tr>
      <td>${esc(p.nome)}</td>
      <td>${esc(p.principio_attivo || '')}</td>
      <td><span class="badge ${p.tipo}">${esc(p.tipo)}</span></td>
      <td>
        <button class="btn small" data-id="${p.id}" data-action="modifica">Modifica</button>
        <button class="btn small danger" data-id="${p.id}" data-action="elimina">Elimina</button>
      </td>
    </tr>
  `).join('');
  
  // Nota informativa
  $('#prontuario-nota').textContent = `${filtrati.length} prodotto${filtrati.length !== 1 ? 'i' : ''} ${tipoFiltro !== 'Tutti' ? 'del tipo ' + tipoFiltro : ''} ${cercaTesto ? 'che contengono \"' + cercaTesto + '\"' : ''}`;
  
  // Event listeners per modifica/elimina
  $$('#prontuario-body button[data-action="modifica"]').forEach(b => {
    b.addEventListener('click', () => {
      const p = prodotti.find(x => +x.id === +b.dataset.id);
      if (p) {
        $('#prontuario-tipo').value = p.tipo;
        $('#prontuario-cerca').value = p.nome;
        renderProntuario(); // Ricarica con i nuovi filtri
      }
    });
  });
  
  $$('#prontuario-body button[data-action="elimina"]').forEach(b => {
    b.addEventListener('click', () => {
      if (confirm('Sei sicuro di voler eliminare questo prodotto?')) {
        // TODO: chiamare API per eliminare
        alert('Funzionalità di eliminazione da implementare');
        renderProntuario();
      }
    });
  });
  
  // Importa CSV
  $('#prontuario-importa').addEventListener('click', () => {
    const input = document.createElement('input');
    input.type = 'file';
    input.accept = '.csv';
    input.click();
    input.addEventListener('change', async e => {
      const file = e.target.files[0];
      if (!file) return;
      const formData = new FormData();
      formData.append('csv', file);
      try {
        const r = await api('prodotti.php?action=importa', { body: formData, headers: { 'Content-Type': 'multipart/form-data' } });
        alert('Importato ' + r.importati + ' prodotti, ' + r.errore + ' errori');
        renderProntuario();
      } catch (err) {
        alert(err.error || 'Errore durante l\'importazione');
      }
    });
  });
}

/* ================= FINE PRONTUARIO ================= */

gdfInitPad();

$('#form-gdpr-firma').addEventListener('submit', async e => {
  e.preventDefault();
  const id = +$('#form-gdpr-firma').dataset.paziente;
  if (!gdfSigned) { alert('Chiedi al paziente di firmare nel riquadro.'); return; }
  const canvas = $('#gdf-canvas');
  // JPEG: prima fondo bianco (la firma trasparente verrebbe resa nera in PDF)
  const tmp = document.createElement('canvas');
  tmp.width = canvas.width; tmp.height = canvas.height;
  const tc = tmp.getContext('2d');
  tc.fillStyle = '#ffffff'; tc.fillRect(0, 0, tmp.width, tmp.height);
  tc.drawImage(canvas, 0, 0);
  const consensi = ['#gdf-c1', '#gdf-c2', '#gdf-c3', '#gdf-c4'].map(s => $(s).checked);
  const btn = $('#gdf-submit');
  btn.disabled = true;
  try {
    const g = await api('gdpr.php?action=firma', {
      json: { paziente_id: id, consensi, luogo: $('#gdf-luogo').value.trim() || 'Napoli', firma: tmp.toDataURL('image/jpeg', 0.85) }
    });
    closeDlg('#dlg-gdpr-firma');
    openPaziente(id);
    window.open(`api/gdpr.php?action=scarica&id=${g.id}`, '_blank');
  } catch (err) {
    alert(err.error || 'Errore durante la firma');
    btn.disabled = false;
  }
});
