'use strict';

const $ = (s, el = document) => el.querySelector(s);
const $$ = (s, el = document) => [...el.querySelectorAll(s)];
const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const eur = n => new Intl.NumberFormat('it-IT', { style: 'currency', currency: 'EUR' }).format(Number(n) || 0);
const fmtDate = iso => { const [y, m, d] = (iso || '').split('-'); return d ? `${d}/${m}/${y}` : ''; };

const ymd = dt => `${dt.getFullYear()}-${String(dt.getMonth() + 1).padStart(2, '0')}-${String(dt.getDate()).padStart(2, '0')}`;
const oggi = () => ymd(new Date());
const ico = n => `<svg class="ic"><use href="#i-${n}"/></svg>`;

const state = {
  utente: null, csrfToken: '', specialita: [], medici: [], prodotti: [],
  calDate: null, calView: 'mese', calMedico: '', pazienteCorrente: null, payTab: 'insoluti'
};
state.calDate = oggi();
const isContabileRole = u => u && ['segreteria', 'superadmin'].includes(u.ruolo);

const ROOM_COLORS = {};
function specColor(spec) {
  if (!spec) return '#64748b';
  const map = {
    'Neurologia':'#0891b2', 'Cardiologia':'#dc2626', 'Dermatologia':'#9333ea',
    'Ginecologia':'#db2777', 'Ortopedia':'#2563eb', 'Oculistica':'#d97706',
    'Pediatria':'#16a34a', 'Otorinolaringoiatria':'#c026d3', 'Medicina interna':'#65a30d',
    'Endocrinologia':'#0d9488', 'Urologia':'#1d4ed8', 'Gastroenterologia':'#ea580c',
    'Psichiatria':'#a21caf', 'Pneumologia':'#4f46e5', 'Reumatologia':'#84cc16',
    'Chirurgia':'#78716c', 'Odontoiatria':'#0ea5e9', 'Medicina del lavoro':'#a16207',
    'Allergologia':'#ca8a04', 'Angiologia':'#b91c1c', 'Nefrologia':'#0369a1',
    'Geriatria':'#57534e', 'Malattie infettive e tropicali':'#9a3412',
    'Medicina sportiva':'#059669', 'Medicina fisica e riabilitativa':'#7c3aed',
    'Neuropsichiatria infantile':'#e11d48'
  };
  if (!map[spec]) {
    let h = 0;
    for (let i = 0; i < spec.length; i++) h = (h * 31 + spec.charCodeAt(i)) % 360;
    map[spec] = ROOM_COLORS[spec] = `hsl(${h} 60% 42%)`;
  }
  return map[spec];
}

const SPEC_ICONS = {
  Neurologia:'brain', Cardiologia:'heart', Dermatologia:'hand', Ginecologia:'baby',
  Oculistica:'eye', Ortopedia:'bone', Pediatria:'baby', Otorinolaringoiatria:'activity',
  'Medicina interna':'activity', Endocrinologia:'flask', Urologia:'activity',
  Gastroenterologia:'flask', Psichiatria:'brain', Pneumologia:'activity', Reumatologia:'bone',
  Chirurgia:'activity', Odontoiatria:'pill', 'Medicina del lavoro':'card',
  Allergologia:'pill', Angiologia:'heart', Nefrologia:'flask', Geriatria:'users',
  'Malattie infettive e tropicali':'alert', 'Medicina sportiva':'activity',
  'Medicina fisica e riabilitativa':'refresh', 'Neuropsichiatria infantile':'baby'
};
function specIcon(spec) { return SPEC_ICONS[spec] || 'activity'; }
function chipSpec(spec) {
  if (!spec) return '';
  const c = specColor(spec);
  return `<span class="spec" style="background:${c}1a;color:${c}">${ico(specIcon(spec))}${esc(spec)}</span>`;
}

async function api(path, opts = {}) {
  const init = { credentials: 'same-origin', ...opts };
  const method = (opts.json ? 'POST' : (opts.method || 'GET')).toUpperCase();
  if (method === 'POST' && state.csrfToken) {
    init.headers = { ...(init.headers || {}), 'X-CSRF-Token': state.csrfToken };
  }
  if (opts.json) {
    init.method = 'POST';
    init.headers = { 'Content-Type':'application/json', ...(init.headers || {}) };
    init.body = JSON.stringify(opts.json);
  }
  let res, data;
  try { res = await fetch('api/' + path, init); data = await res.json(); }
  catch (e) { throw { error:'Errore di rete: controlla che Apache e MySQL siano attivi' }; }
  if (res.status === 401 && state.utente) showLogin();
  if (!res.ok || data.ok === false) throw data;
  return data;
}
