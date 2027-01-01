<?php header('Cache-Control: no-store, max-age=0'); ?>
<!DOCTYPE html>
<html lang="it">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Gestionale Studio Medico Polispecialistico</title>
<link rel="stylesheet" href="client/css/style.css?v=<?= filemtime(__DIR__.'/client/css/style.css') ?>">
</head>
<body>

<!-- ===== SPRITE ICONE (SVG inline, nessuna dipendenza esterna) ===== -->
<svg xmlns="http://www.w3.org/2000/svg" style="display:none" aria-hidden="true">
  <symbol id="i-users" viewBox="0 0 24 24"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></symbol>
  <symbol id="i-calendar" viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4"/><path d="M8 2v4"/><path d="M3 10h18"/></symbol>
  <symbol id="i-euro" viewBox="0 0 24 24"><path d="M4 10h12"/><path d="M4 14h9"/><path d="M19 6a7.7 7.7 0 0 0-5.2-2A7.9 7.9 0 0 0 6 12c0 4.4 3.5 8 7.8 8 2 0 3.8-.8 5.2-2"/></symbol>
  <symbol id="i-clipboard" viewBox="0 0 24 24"><rect x="8" y="2" width="8" height="4" rx="1"/><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/><path d="M12 11h4"/><path d="M12 16h4"/><path d="M8 11h.01"/><path d="M8 16h.01"/></symbol>
  <symbol id="i-door" viewBox="0 0 24 24"><rect x="3" y="3" width="18" height="18" rx="2"/><path d="M12 3v18"/></symbol>
  <symbol id="i-user-plus" viewBox="0 0 24 24"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M19 8v6"/><path d="M22 11h-6"/></symbol>
  <symbol id="i-chart" viewBox="0 0 24 24"><path d="M3 3v18h18"/><path d="M8 17V9"/><path d="M13 17V5"/><path d="M18 17v-3"/></symbol>
  <symbol id="i-search" viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></symbol>
  <symbol id="i-plus" viewBox="0 0 24 24"><path d="M5 12h14"/><path d="M12 5v14"/></symbol>
  <symbol id="i-check" viewBox="0 0 24 24"><path d="M20 6 9 17l-5-5"/></symbol>
  <symbol id="i-x" viewBox="0 0 24 24"><path d="M18 6 6 18"/><path d="M6 6l12 12"/></symbol>
  <symbol id="i-phone" viewBox="0 0 24 24"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6A19.79 19.79 0 0 1 2.12 4.18 2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.13.96.36 1.9.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.91.34 1.85.57 2.81.7A2 2 0 0 1 22 16.92z"/></symbol>
  <symbol id="i-pin" viewBox="0 0 24 24"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0Z"/><circle cx="12" cy="10" r="3"/></symbol>
  <symbol id="i-file" viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/><path d="M16 13H8"/><path d="M16 17H8"/></symbol>
  <symbol id="i-scan" viewBox="0 0 24 24"><path d="M3 7V5a2 2 0 0 1 2-2h2"/><path d="M17 3h2a2 2 0 0 1 2 2v2"/><path d="M21 17v2a2 2 0 0 1-2 2h-2"/><path d="M7 21H5a2 2 0 0 1-2-2v-2"/><path d="M7 12h10"/></symbol>
  <symbol id="i-mail" viewBox="0 0 24 24"><rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-10 6L2 7"/></symbol>
  <symbol id="i-edit" viewBox="0 0 24 24"><path d="M17 3a2.83 2.83 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5Z"/></symbol>
  <symbol id="i-trash" viewBox="0 0 24 24"><path d="M3 6h18"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6"/><path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></symbol>
  <symbol id="i-print" viewBox="0 0 24 24"><path d="M6 9V2h12v7"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></symbol>
  <symbol id="i-alert" viewBox="0 0 24 24"><path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0Z"/><path d="M12 9v4"/><path d="M12 17h.01"/></symbol>
  <symbol id="i-clock" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/></symbol>
  <symbol id="i-logout" viewBox="0 0 24 24"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="m16 17 5-5-5-5"/><path d="M21 12H9"/></symbol>
  <symbol id="i-back" viewBox="0 0 24 24"><path d="M19 12H5"/><path d="m12 19-7-7 7-7"/></symbol>
  <symbol id="i-lock" viewBox="0 0 24 24"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></symbol>
  <symbol id="i-chev-l" viewBox="0 0 24 24"><path d="m15 18-6-6 6-6"/></symbol>
  <symbol id="i-chev-r" viewBox="0 0 24 24"><path d="m9 18 6-6-6-6"/></symbol>
  <symbol id="i-pill" viewBox="0 0 24 24"><path d="M10.5 20.5 3.5 13.5a4.95 4.95 0 1 1 7-7l7 7a4.95 4.95 0 1 1-7 7Z"/><path d="m8.5 8.5 7 7"/></symbol>
  <symbol id="i-flask" viewBox="0 0 24 24"><path d="M10 2v7.5L4.5 19a2 2 0 0 0 1.8 3h11.4a2 2 0 0 0 1.8-3L14 9.5V2"/><path d="M8.5 2h7"/></symbol>
  <symbol id="i-refresh" viewBox="0 0 24 24"><path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/><path d="M3 3v5h5"/></symbol>
  <symbol id="i-card" viewBox="0 0 24 24"><rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/></symbol>
  <symbol id="i-home" viewBox="0 0 24 24"><path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V21h14V9.5"/><path d="M10 21v-6h4v6"/></symbol>
  <symbol id="i-brain" viewBox="0 0 24 24"><path d="M12 5a3 3 0 1 0-5.997.125 4 4 0 0 0-2.526 5.77 4 4 0 0 0 .556 6.588A4 4 0 1 0 12 18Z"/><path d="M12 5a3 3 0 1 1 5.997.125 4 4 0 0 1 2.526 5.77 4 4 0 0 1-.556 6.588A4 4 0 1 1 12 18Z"/></symbol>
  <symbol id="i-heart" viewBox="0 0 24 24"><path d="M19 14c1.49-1.46 3-3.21 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.76 0-3 .5-4.5 2-1.5-1.5-2.74-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4.05 3 5.5l7 7Z"/><path d="M3.22 12H9.5l.5-1 2 4.5 2-7 1.5 3.5h5.27"/></symbol>
  <symbol id="i-hand" viewBox="0 0 24 24"><path d="M18 11V6a2 2 0 0 0-2-2v0a2 2 0 0 0-2 2"/><path d="M14 10V4a2 2 0 0 0-2-2v0a2 2 0 0 0-2 2v2"/><path d="M10 10.5V6a2 2 0 0 0-2-2v0a2 2 0 0 0-2 2v8"/><path d="M18 8a2 2 0 1 1 4 0v6a8 8 0 0 1-8 8h-2c-2.8 0-4.5-.86-5.99-2.34l-3.6-3.6a2 2 0 0 1 2.83-2.82L7 15"/></symbol>
  <symbol id="i-baby" viewBox="0 0 24 24"><path d="M9 12h.01"/><path d="M15 12h.01"/><path d="M10 16c.5.3 1.2.5 2 .5s1.5-.2 2-.5"/><path d="M19 6.3a9 9 0 0 1 1.8 3.9 2 2 0 0 1 0 3.6 9 9 0 0 1-17.6 0 2 2 0 0 1 0-3.6A9 9 0 0 1 12 3c2 0 3.5 1.1 3.5 2.5s-.9 2.5-2 2.5c-.8 0-1.5-.4-1.5-1"/></symbol>
  <symbol id="i-eye" viewBox="0 0 24 24"><path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></symbol>
  <symbol id="i-bone" viewBox="0 0 24 24"><path d="M17 10c.7-.7 1.69 0 2.5 0a2.5 2.5 0 1 0 0-5 .5.5 0 0 1-.5-.5 2.5 2.5 0 1 0-5 0c0 .81.7 1.8 0 2.5l-7 7c-.7.7-1.69 0-2.5 0a2.5 2.5 0 0 0 0 5c.28 0 .5.22.5.5a2.5 2.5 0 1 0 5 0c0-.81-.7-1.8 0-2.5Z"/></symbol>
  <symbol id="i-activity" viewBox="0 0 24 24"><path d="M22 12h-4l-3 9L9 3l-3 9H2"/></symbol>
</svg>

<!-- ===== LOGIN ===== -->
<div id="view-login" class="login-wrap hidden">
  <form id="form-login" class="login-card">
    <div class="login-logo">⚕</div>
    <h1>Studio Medico Polispecialistico</h1>
    <p class="muted">Accedi con le tue credenziali</p>
    <label>Username
      <input name="username" autocomplete="username" required>
    </label>
    <label>Password
      <input type="password" name="password" autocomplete="current-password" required>
    </label>
    <div id="login-error" class="error hidden"></div>
    <button class="btn primary wide" type="submit">Accedi</button>
  </form>
</div>

<!-- ===== APP ===== -->
<div id="view-app" class="hidden">
  <header class="topbar">
    <div class="brand">⚕ Studio Medico</div>
    <nav class="tabs">
      <button data-tab="home" class="active" data-only="operativo"><svg class="ic"><use href="#i-home"/></svg>Oggi</button>
      <button data-tab="prenota" data-only="operativo"><svg class="ic"><use href="#i-plus"/></svg>Prenota</button>
      <button data-tab="ricette" data-only="operativo"><svg class="ic"><use href="#i-pill"/></svg>Ricette</button>
      <button data-tab="pazienti" data-only="operativo"><svg class="ic"><use href="#i-users"/></svg>Pazienti</button>
      <button data-tab="calendario"><svg class="ic"><use href="#i-calendar"/></svg>Calendario</button>
      <button data-tab="moduli" data-only="medico"><svg class="ic"><use href="#i-clipboard"/></svg>Moduli</button>
      <button data-tab="pagamenti" data-only="contabile"><svg class="ic"><use href="#i-card"/></svg>Contabilità</button>
      <button data-tab="accordi" data-only="superadmin"><svg class="ic"><use href="#i-hand"/></svg>Accordi</button>
      <button data-tab="costi" data-only="superadmin"><svg class="ic"><use href="#i-card"/></svg>Costi studio</button>
      <button data-tab="studio" data-only="segreteria"><svg class="ic"><use href="#i-door"/></svg>Stanze</button>
      <button data-tab="medici" data-only="segreteria"><svg class="ic"><use href="#i-user-plus"/></svg>Medici</button>
      <button data-tab="report"><svg class="ic"><use href="#i-chart"/></svg>Report</button>
      <button data-tab="prontuario" data-only="clinico"><svg class="ic"><use href="#i-pill"/></svg>Prontuario</button>
    </nav>
    <div class="userbox">
      <span id="user-info"></span>
      <button id="btn-logout" class="btn danger small" title="Chiudi la sessione"><svg class="ic"><use href="#i-logout"/></svg>Esci</button>
    </div>
  </header>

  <main>
    <!-- ===== TAB OGGI (dashboard) ===== -->
    <section id="tab-home" class="tab-pane hidden">
      <div class="dash-hero">
        <div class="dash-hero-main">
          <div class="dash-avatar" id="dash-avatar"></div>
          <div>
            <h2 id="dash-benvenuto"></h2>
            <p id="dash-data" class="dash-data"></p>
          </div>
        </div>
        <div id="dash-stats" class="dash-stats"></div>
      </div>
      <div class="dash-grid">
        <div class="panel">
          <h3 style="display:flex;justify-content:space-between;align-items:center"><span><svg class="ic"><use href="#i-calendar"/></svg> <span id="dash-slot-title">Appuntamenti di oggi</span></span>
            <button class="btn primary" data-only="segreteria" id="dash-btn-prenota" style="padding:6px 12px"><svg class="ic"><use href="#i-plus"/></svg>Prenota</button>
          </h3>
          <div id="dash-slot"></div>
          <div id="dash-promemoria" class="promemoria hidden"></div>
        </div>
        <div class="panel">
          <h3><svg class="ic"><use href="#i-door"/></svg> Fasce occupate nelle stanze</h3>
          <div id="dash-fasce"></div>
        </div>
      </div>
    </section>

    <!-- ===== TAB PAZIENTI ===== -->
    <section id="tab-pazienti" class="tab-pane">
      <div class="toolbar">
        <div class="search-autocomplete-wrap"><input id="pz-search" placeholder="Cerca nome, cognome o telefono…" autocomplete="off"><div id="pz-search-suggestions" class="search-autocomplete-list hidden"></div></div>
        <select id="pz-specialita" data-only="segreteria"><option value="">Tutte le specialità</option></select>
        <button id="btn-new-pz" class="btn primary"><svg class="ic"><use href="#i-plus"/></svg>Nuovo paziente</button>
      </div>
      <div id="pz-list" class="cards"></div>

      <!-- Scheda paziente -->
      <div id="pz-detail" class="hidden">
        <button id="pz-back" class="btn ghost"><svg class="ic"><use href="#i-back"/></svg>Torna all'elenco</button>
        <div id="pz-detail-head"></div>
        <div id="pz-detail-body"></div>
      </div>
    </section>

    <!-- ===== TAB PRENOTA (front desk, guida a passi) ===== -->
    <section id="tab-prenota" class="tab-pane hidden">
      <div class="prenota-grid">
        <div class="panel">
          <h3><svg class="ic"><use href="#i-plus"/></svg> Nuova prenotazione</h3>
          <form id="form-prenota">
            <input type="hidden" name="slot">
            <input type="hidden" name="stanza">
            <div class="row2">
              <label>Data <input type="date" name="data" required></label>
              <label>Durata (min)
                <select name="durata_min">
                  <option>15</option><option selected>30</option><option>45</option><option>60</option><option>90</option><option>120</option>
                </select>
              </label>
            </div>
            <label>Medico <small>(solo i disponibili nel giorno scelto, con stanza e fascia)</small>
              <select name="medico_id" required></select>
            </label>
            <label>Orario — scegli uno slot libero
              <div id="pr-stanza-banner" class="st-banner hidden"></div>
              <div id="pr-slots" class="slot-grid"></div>
            </label>
            <label>Paziente (scrivi nome, cognome o telefono)
              <div class="search-autocomplete-wrap">
                <input id="pr-paziente-cerca" name="paziente_cerca" placeholder="Es. Rossi Maria — oppure 081…" autocomplete="off">
                <div id="pr-paziente-suggestions" class="search-autocomplete-list hidden"></div>
              </div>
            </label>
            <input type="hidden" name="paziente_id">
            <label>Motivo <input name="motivo" placeholder="Es. prima visita, controllo…"></label>
            <label id="pr-importo-wrap" class="only-segreteria">Importo visita (€) <input type="number" name="importo" min="0" step="0.01" value="0"></label>
            <div id="pr-riepilogo" class="hint"></div>
            <p id="pr-err" class="hint"></p>
            <div class="dlg-actions">
              <button class="btn primary" type="submit"><svg class="ic"><use href="#i-plus"/></svg>Conferma prenotazione</button>
            </div>
          </form>
        </div>
        <div class="panel">
          <h3><svg class="ic"><use href="#i-calendar"/></svg> Agenda del giorno</h3>
          <div id="pr-agenda"></div>
        </div>
      </div>
    </section>

    <!-- ===== TAB CALENDARIO ===== -->
    <section id="tab-calendario" class="tab-pane hidden">
      <div class="toolbar">
        <button id="cal-prev" class="btn ghost icon-only" title="Giorno precedente"><svg class="ic"><use href="#i-chev-l"/></svg></button>
        <button id="cal-today" class="btn ghost">Oggi</button>
        <button id="cal-next" class="btn ghost icon-only" title="Giorno successivo"><svg class="ic"><use href="#i-chev-r"/></svg></button>
        <strong id="cal-date-label"></strong>
        <div class="seg">
          <button id="cal-view-giorno" class="active">Giorno</button>
          <button id="cal-view-mese">Mese</button>
        </div>
        <select id="cal-medico"></select>
        <span class="grow"></span>
        <button id="btn-disponibilita" class="btn" data-only="segreteria"><svg class="ic"><use href="#i-search"/></svg>Cerca disponibilità</button>
        <button id="btn-indisponibilita" class="btn" data-only="segreteria"><svg class="ic" style="color:var(--danger)"><use href="#i-alert"/></svg>Indisponibilità medico</button>
        <button id="btn-new-app" class="btn primary" data-only="operativo"><svg class="ic"><use href="#i-plus"/></svg>Nuovo appuntamento</button>
      </div>
      <div id="cal-legend" class="cal-legend"></div>
      <div id="cal-grid" class="cal-grid"></div>
      <p id="cal-hint" class="hint">Clicca su uno slot libero per prenotare. Le stanze sono condivise fra tutti i medici: un doppio incasso nella stessa sala viene bloccato.</p>
    </section>

    <!-- ===== TAB MODULI (medici) ===== -->
    <section id="tab-moduli" class="tab-pane hidden">
      <div class="panel">
        <h3><svg class="ic"><use href="#i-clipboard"/></svg> I miei moduli di prescrizione preformati</h3>
        <p class="hint">Crea i tuoi modelli con diagnosi, terapia abituale, esami clinici e/o diagnostici e luogo: li troverai poi pronti quando emetti una ricetta elettronica.</p>
        <table class="table"><thead><tr>
          <th>Nome modulo</th><th>Luogo</th><th>Diagnosi</th><th>Farmaci</th><th>Esami</th><th></th>
        </tr></thead><tbody id="mod-tbody"></tbody></table>
      </div>
      <div class="panel">
        <h3 id="mod-form-title">Nuovo modulo</h3>
        <form id="form-modulo">
          <input type="hidden" name="id">
          <div class="row2">
            <label>Nome modulo <input name="nome" placeholder="es. Visita cefalea" required></label>
            <label>Luogo (precompilato nella ricetta) <input name="luogo" placeholder="es. Napoli"></label>
          </div>
          <label>Diagnosi precompilata <textarea name="diagnosi" rows="2" placeholder="es. cefalea tensiva"></textarea></label>
          <label>Esami clinici e/o diagnostici da richiedere <textarea name="esami" rows="2" placeholder="es. emocromo, Rx torace, TC encefalo"></textarea></label>
          <div class="farmaci-editor">
            <h4>Terapia abituale del modulo</h4>
            <div id="mod-farmaci"></div>
            <button type="button" id="mod-add" class="btn ghost small"><svg class="ic"><use href="#i-plus"/></svg>Aggiungi medicinale al modulo</button>
          </div>
          <div class="dlg-actions">
            <button type="button" class="btn ghost" id="mod-reset">Annulla</button>
            <button class="btn primary" type="submit">Salva modulo</button>
          </div>
        </form>
      </div>
    </section>

    <!-- ===== TAB CONTABILITÀ ===== -->
    <!-- ===== TAB RICETTE (prescrizioni cliniche) ===== -->
    <section id="tab-ricette" class="tab-pane hidden">
      <div class="panel">
        <h3><svg class="ic"><use href="#i-pill"/></svg> Ricette — elettroniche dei medici e cartacee scansionate</h3>
        <div class="toolbar">
          <div class="search-autocomplete-wrap"><input id="rx-search" placeholder="Cerca paziente…" class="rx-search" autocomplete="off"><div id="rx-search-suggestions" class="search-autocomplete-list hidden"></div></div>
          <select id="rx-tipo">
            <option value="">Tutte</option>
            <option value="elettronica">Elettroniche</option>
            <option value="cartacea">Cartacee + PDF</option>
          </select>
          <select id="rx-specialita"></select>
          <label class="toolbar-label">Da <input type="date" id="rx-da"></label>
          <label class="toolbar-label">A <input type="date" id="rx-a"></label>
          <span class="grow"></span>
          <button id="btn-rx-cartacea-nuova" class="btn primary"><svg class="ic"><use href="#i-scan"/></svg>Registra ricetta cartacea (PDF)</button>
        </div>
        <div id="rx-summary" class="summary" style="margin-bottom:8px"></div>
        <table class="table"><thead><tr>
          <th>Data</th><th>Tipo</th><th>Paziente</th><th>Specialità</th><th>Medico</th><th>Diagnosi</th><th>Farmaci</th><th>PDF</th><th>Visita</th>
        </tr></thead><tbody id="rx-tbody"></tbody></table>
      </div>
    </section>

    <section id="tab-pagamenti" class="tab-pane hidden">
      <nav class="pay-subnav" aria-label="Sezioni contabilità">
        <button type="button" data-pay-section="incassi"><svg class="ic"><use href="#i-euro"/></svg>Registra incasso</button>
        <button type="button" class="active" data-pay-section="visite"><svg class="ic"><use href="#i-file"/></svg>Visite e saldi</button>
        <button type="button" data-pay-section="giornale"><svg class="ic"><use href="#i-card"/></svg>Giornale incassi</button>
      </nav>
      <div class="panel" id="pay-form-panel" data-pay-section="incassi">
        <h3><svg class="ic"><use href="#i-euro"/></svg> Registra pagamento di una visita</h3>
        <form id="form-paga-visita" class="pay-inline">
          <label>Visita
            <select id="pay-visita"></select>
          </label>
          <label>Importo (€)
            <input type="number" id="pay-importo" min="0.01" step="0.01" required>
          </label>
          <label>Data pagamento
            <input type="date" id="pay-data" required>
          </label>
          <button class="btn primary" type="submit">Registra pagamento</button>
          <button class="btn" type="button" id="btn-salda-full">Salda tutto</button>
        </form>
        <p id="pay-form-hint" class="hint"></p>
      </div>
      <div class="panel active" data-pay-section="visite">
        <h3><svg class="ic"><use href="#i-euro"/></svg> Visite e saldi</h3>
        <div class="toolbar pay-section-toolbar">
          <span class="grow"></span>
          <div id="pay-summary" class="summary"></div>
        </div>
        <div class="toolbar">
          <select id="pay-filter">
            <option value="insoluti">Solo insoluti</option>
            <option value="tutte">Tutte le visite</option>
            <option value="saldati">Solo saldate</option>
          </select>
          <div class="search-autocomplete-wrap"><input id="pay-search" placeholder="Cerca paziente…" autocomplete="off"><div id="pay-search-suggestions" class="search-autocomplete-list hidden"></div></div>
        </div>
        <table class="table" id="pay-table">
          <thead><tr>
            <th>Data</th><th>Paziente</th><th>Specialità</th><th>Medico</th>
            <th class="num">Importo</th><th class="num">Pagato</th><th class="num">Residuo</th><th></th>
          </tr></thead>
          <tbody></tbody>
        </table>
        <p class="hint" style="margin:8px 2px 0">L'importo della visita si imposta sull'appuntamento (Calendario → clic sull'appuntamento). Il residuo si azzera registrando i pagamenti fino a saldo.</p>
      </div>
      <div class="panel" data-pay-section="giornale">
        <h3><svg class="ic"><use href="#i-card"/></svg> Giornale incassi</h3>
        <div class="toolbar pay-section-toolbar">
          <span class="grow"></span>
          <label class="toolbar-label">Da <input type="date" id="gi-da"></label>
          <label class="toolbar-label">A <input type="date" id="gi-a"></label>
          <label class="toolbar-label">Filtra per <select id="gi-per"><option value="incasso">Data incasso</option><option value="visita">Data visita</option></select></label>
          <label class="toolbar-label">Medico <select id="gi-medico"><option value="">Tutti i medici</option></select></label>
          <button id="gi-load" class="btn">Aggiorna</button>
        </div>
        <div id="gi-totale" class="summary" style="margin:8px 0"></div>
        <table class="table"><thead><tr>
          <th>Data/ora incasso</th><th>Visita</th><th>Paziente</th><th>Specialità</th><th>Medico</th><th class="num">Importo</th>
        </tr></thead><tbody id="pay-recenti"></tbody></table>
      </div>
    </section>

    <!-- ===== TAB ACCORDI COMMERCIALI (superamministratore) ===== -->
    <section id="tab-accordi" class="tab-pane hidden">
      <div class="panel">
        <h3><svg class="ic"><use href="#i-hand"/></svg> Accordi commerciali con i medici</h3>
        <div class="toolbar">
          <select id="accordi-filter-medico"><option value="">Tutti i medici</option></select>
          <span class="grow"></span>
          <button id="btn-nuovo-accordo" class="btn primary"><svg class="ic"><use href="#i-plus"/></svg>Nuovo accordo</button>
        </div>
        <table class="table"><thead><tr>
          <th>Medico</th><th>Tipo</th><th>Percentuale</th><th>Importo fisso</th><th>Validità</th><th>Stato</th><th></th>
        </tr></thead><tbody id="accordi-tbody"></tbody></table>
      </div>
      <div class="panel">
        <h3><svg class="ic"><use href="#i-chart"/></svg> Report mensile per medico</h3>
        <div class="report-filter-row report-medico-filter">
          <label class="toolbar-label">Medico <select id="report-medico"></select></label>
          <label class="toolbar-label">Data iniziale <input type="date" id="report-medico-da"></label>
          <label class="toolbar-label">Data finale <input type="date" id="report-medico-a"></label>
        </div>
        <div class="report-actions">
          <button id="btn-genera-report-medico" class="btn primary"><svg class="ic"><use href="#i-chart"/></svg>Genera report</button>
        </div>
      </div>
      <div id="report-medico-summary" class="dash-stats hidden" style="margin-bottom:16px"></div>
      <div class="panel" id="report-medico-results" hidden>
        <h3><svg class="ic"><use href="#i-file"/></svg> Dettaglio appuntamenti</h3>
        <div id="report-medico-details"></div>
        <table class="table"><thead><tr>
          <th>Data</th><th>Paziente</th><th>Stanza</th><th>Stato</th><th class="num">Fatturato</th><th class="num">Incassato</th><th class="num">Insoluto</th><th class="num">Quota medico</th>
        </tr></thead><tbody id="report-medico-tbody"></tbody></table>
      </div>
    </section>

    <!-- ===== TAB COSTI STUDIO (superamministratore) ===== -->
    <section id="tab-costi" class="tab-pane hidden">
      <div class="panel">
        <h3><svg class="ic"><use href="#i-card"/></svg> Costi vivi dello studio</h3>
        <div class="toolbar">
          <label class="toolbar-label">Da <input type="date" id="costi-filter-da"></label>
          <label class="toolbar-label">A <input type="date" id="costi-filter-a"></label>
          <button id="btn-cerca-costi" class="btn">Cerca</button>
          <span class="grow"></span>
          <button id="btn-nuovo-costo" class="btn primary"><svg class="ic"><use href="#i-plus"/></svg>Nuovo costo</button>
        </div>
        <table class="table"><thead><tr>
          <th>Categoria</th><th class="num">Importo</th><th>Periodo</th><th>Note</th><th></th>
        </tr></thead><tbody id="costi-tbody"></tbody></table>
      </div>
      <div class="panel">
        <h3><svg class="ic"><use href="#i-clock"/></svg> Ripartizione in base alle ore</h3>
        <p class="hint">Il costo dello studio viene ripartito proporzionalmente alle ore di appuntamento prenotate da ciascun medico nell'intervallo selezionato nel report.</p>
        <div id="costi-riepilogo" class="summary"></div>
      </div>
    </section>

    <!-- ===== TAB MEDICI (anagrafica) ===== -->
    <section id="tab-medici" class="tab-pane hidden">
      <div class="toolbar" id="md-list-toolbar">
        <input id="md-search" placeholder="Cerca nome, cognome o username…" autocomplete="off">
        <select id="md-specialita"><option value="">Tutte le specialità</option></select>
        <button id="btn-nuovo-medico" class="btn primary"><svg class="ic"><use href="#i-plus"/></svg>Aggiungi medico</button>
      </div>
      <div id="medici-list" class="cards"></div>

      <!-- Scheda medico -->
      <div id="md-detail" class="hidden">
        <button id="md-back" class="btn ghost"><svg class="ic"><use href="#i-back"/></svg>Torna all'elenco</button>
        <div id="md-scheda"></div>
      </div>
    </section>

    <!-- ===== TAB STANZE (fasce orarie) ===== -->
    <section id="tab-studio" class="tab-pane hidden">
      <div class="panel">
        <h3 class="toolbar-title studio-head"><svg class="ic"><use href="#i-door"/></svg> Le tre stanze dello studio</h3>
        <div class="studio-toolbar">
          <label class="studio-filter">Disponibilità del medico
            <select id="filtro-medico-studio"></select>
          </label>
          <button id="btn-nuova-fascia" class="btn primary"><svg class="ic"><use href="#i-plus"/></svg>Inserisci fascia oraria</button>
        </div>
        <div id="fasce-list"></div>
      </div>
      <p class="hint">Se per una stanza e un giorno esistono fasce configurate, ogni prenotazione deve rientrarne in una compatibile con la specialità del medico (e con il singolo medico, se la fascia lo vincola). Dove non ci sono fasce la stanza resta libera a tutti.</p>
    </section>

    <!-- ===== TAB REPORT ===== -->
    <section id="tab-report" class="tab-pane hidden">
      <div class="panel report-filter-panel">
        <h3><svg class="ic"><use href="#i-chart"/></svg> Statistiche dello studio</h3>
        <div class="report-filter-row">
          <label class="toolbar-label">Da <input type="date" id="rep-da"></label>
          <label class="toolbar-label">A <input type="date" id="rep-a"></label>
          <label class="toolbar-label only-contabile">Medico <select id="rep-filtro-medico"></select></label>
          <label class="toolbar-label only-contabile">Specialità <select id="rep-filtro-spec"></select></label>
        </div>
        <div class="report-actions">
          <button id="rep-load" class="btn primary"><svg class="ic"><use href="#i-refresh"/></svg>Aggiorna</button>
        </div>
      </div>
      <div id="rep-cards" class="dash-stats" style="margin-bottom:16px"></div>
      <div class="report-cols">
        <div class="panel">
          <h3><svg class="ic"><use href="#i-chart"/></svg> Visite per specialità</h3>
          <div id="rep-specialita"></div>
        </div>
        <div class="panel">
          <h3><svg class="ic"><use href="#i-pill"/></svg> Prodotti più prescritti</h3>
          <div id="rep-prodotti"></div>
        </div>
      </div>
      <div class="panel">
        <h3><svg class="ic"><use href="#i-chart"/></svg> Andamento mensile (fatturato / incassato)</h3>
        <div id="rep-mensile"></div>
      </div>
      <div class="panel">
        <h3><svg class="ic"><use href="#i-alert"/></svg> Insoluti aperti</h3>
        <table class="table"><thead><tr>
          <th>Data</th><th>Paziente</th><th>Specialità</th><th>Medico</th><th class="num">Importo</th><th class="num">Pagato</th><th class="num">Residuo</th>
        </tr></thead><tbody id="rep-insoluti"></tbody></table>
      </div>
    </section>
    <section id="tab-prontuario" class="tab-pane hidden">
      <div class="panel">
        <h3><svg class="ic"><use href="#i-pill"/></svg> Prontuario prodotti</h3>
        <div class="prontuario-container">
          <div class="filtri-prontuario">
            <label>Tipo <select id="prontuario-tipo"><option value="Tutti" selected>Tutti</option><option value="Farmaco">Farmaco</option><option value="Dispositivo medico">Dispositivo medico</option><option value="Parafarmaco">Parafarmaco</option><option value="Integratore">Integratore</option><option value="Dermocosmesi">Dermocosmesi</option></select></label>
            <label>Fascia <select id="prontuario-fascia"><option value="Tutti" selected>Tutte</option><option value="A">Fascia A</option><option value="C">Fascia C</option></select></label>
            <label>Cerca <input type="text" id="prontuario-cerca" placeholder="Nome o principio attivo…"></label>
            <button id="prontuario-importa" class="btn small">Importa CSV Ministero/AIFA</button>
            <button id="prontuario-importa-atc" class="btn small">Importa anagrafica ATC</button>
            <button id="prontuario-correlazione-atc" class="btn small">Correla ATC ai prodotti</button>
            <button id="prontuario-sync-aifa" class="btn small">Sincronizza AIFA</button>
            <button id="prontuario-aggiungi" class="btn small">Aggiungi prodotto</button>
          </div>
          <p class="hint">Scarica dal sito istituzionale AIFA il dataset dei farmaci, esportalo in formato CSV con le intestazioni originali e selezionalo qui sopra. La procedura conserva gli dati originali e separa automaticamente le fasce A/C e i codici AIC.</p>
          <div class="table-prontuario">
            <table>
              <thead>
                <tr>
                  <th>Nome</th>
                  <th>Principio attivo</th>
                  <th>Fascia</th>
                  <th>Codice AIC</th>
                  <th>ATC</th>
                  <th>Tipo</th>
                  <th></th>
                </tr>
              </thead>
              <tbody id="prontuario-body"></tbody>
            </table>
          </div>
          <div id="prontuario-nota" class="muted"></div>
          <div id="prontuario-paginazione" class="toolbar"></div>
          <div id="prontuario-sync-status" class="hint"></div>
        </div>
      </div>
    </section>
  </main>
</div>

<!-- ===== MODALI ===== -->
<div id="modal-backdrop" class="modal-backdrop hidden"></div>

<!-- Paziente -->
<dialog id="dlg-paziente" class="dialog">
  <h2 id="pz-dlg-title">Nuovo paziente</h2>
  <form id="form-paziente">
    <label>Specialità <select id="pzf-specialita" required></select></label>
    <label class="only-segreteria">Medico di riferimento
      <select id="pzf-medico"><option value="">— da assegnare —</option></select>
    </label>
    <div class="row2 only-segreteria">
      <label>Affido temporaneo a <select id="pzf-affido"><option value="">— nessuno —</option></select></label>
      <label>Fine affido (opzionale) <input type="date" name="affido_fine" title="Scadenza dell'affido; vuoto = fino a revoca"></label>
    </div>
    <div class="row2">
      <label>Nome <input name="nome" required></label>
      <label>Cognome <input name="cognome" required></label>
    </div>
    <div class="row2">
      <label>Data di nascita <input type="date" name="data_nascita" title="Distoglie le omonimie tra pazienti"></label>
      <label>Telefono <input name="telefono"></label>
    </div>
    <label>Indirizzo <input name="indirizzo"></label>
    <div class="dlg-actions">
      <button type="button" class="btn ghost" data-close>Annulla</button>
      <button class="btn primary" type="submit">Salva</button>
    </div>
  </form>
</dialog>

<!-- Ricetta elettronica -->
<dialog id="dlg-ric-elettronica" class="dialog wide">
  <h2>Nuova ricetta elettronica</h2>
  <form id="form-ric-elettronica">
    <div class="row2">
      <label>Usa modulo preformato
        <select name="modulo_id" id="rx-modulo"><option value="">— nessuno (modulo vuoto) —</option></select>
      </label>
      <label>Luogo <input name="luogo" placeholder="es. Napoli"></label>
    </div>
    <label>Diagnosi <textarea name="diagnosi" rows="2" required placeholder="Es. cefalea tensiva"></textarea></label>
    <div class="farmaci-editor">
      <h4>Medicinali da prescrivere</h4>
      <div id="rx-farmaci"></div>
      <button type="button" id="rx-add" class="btn ghost small"><svg class="ic"><use href="#i-plus"/></svg>Aggiungi medicinale</button>
    </div>
    <label>Esami clinici e/o diagnostici richiesti <textarea name="esami" rows="2" placeholder="es. emocromo completo, Rx torace"></textarea></label>
    <label>Note <textarea name="note" rows="2"></textarea></label>
    <div class="dlg-actions">
      <button type="button" class="btn ghost" data-close>Annulla</button>
      <button class="btn primary" type="submit">Emetti ricetta</button>
    </div>
  </form>
</dialog>

<!-- Ricetta cartacea (scan) -->
<dialog id="dlg-ric-cartacea" class="dialog wide">
  <h2>Registra ricetta cartacea (a penna)</h2>
  <p class="hint">Copia della ricetta firmata dal medico: carica il PDF scansionato e inserisci prodotti e diagnosi.</p>
  <form id="form-ric-cartacea">
    <div class="row2">
      <label>Data ricetta <input type="date" name="data"></label>
      <label class="only-segreteria">Medico firmatario <select name="medico_id"></select></label>
    </div>
    <label>Diagnosi <textarea name="diagnosi" rows="2" required></textarea></label>
    <div class="farmaci-editor">
      <h4>Prodotti consigliati (riportati sulla ricetta)</h4>
      <div id="rxc-farmaci"></div>
      <button type="button" id="rxc-add" class="btn ghost small"><svg class="ic"><use href="#i-plus"/></svg>Aggiungi prodotto</button>
    </div>
    <label>PDF scansionato <input type="file" name="pdf" accept="application/pdf" required></label>
    <div class="dlg-actions">
      <button type="button" class="btn ghost" data-close>Annulla</button>
      <button class="btn primary" type="submit">Registra copia</button>
    </div>
  </form>
</dialog>

<!-- Dettaglio ricetta -->
<dialog id="dlg-ricetta" class="dialog wide">
  <div id="ricetta-view"></div>
  <div class="dlg-actions">
    <button type="button" class="btn ghost" data-close>Chiudi</button>
    <button type="button" id="btn-print-ricetta" class="btn"><svg class="ic"><use href="#i-print"/></svg>Stampa</button>
  </div>
</dialog>

<!-- Dettaglio visita / contabilità -->
<dialog id="dlg-visita-saldi" class="dialog wide">
  <h2 id="visita-dlg-title">Dettaglio visita</h2>
  <div id="visita-dlg-content"></div>
  <div class="dlg-actions">
    <button type="button" class="btn ghost" data-close>Chiudi</button>
    <button type="button" class="btn" id="visita-dlg-incassa"><svg class="ic"><use href="#i-euro"/></svg>Registra incasso</button>
    <button type="button" class="btn primary" id="visita-dlg-modifica"><svg class="ic"><use href="#i-edit"/></svg>Modifica visita</button>
  </div>
</dialog>

<!-- Consultazione appuntamento -->
<dialog id="dlg-consulta-appuntamento" class="dialog wide">
  <h2 id="consulta-app-title">Dettaglio appuntamento</h2>
  <div id="consulta-app-content"></div>
  <div class="dlg-actions">
    <button type="button" class="btn ghost" data-close>Chiudi</button>
    <button type="button" class="btn" id="consulta-app-ricetta" hidden><svg class="ic"><use href="#i-pill"/></svg>Ricetta elettronica</button>
    <button type="button" class="btn" id="consulta-app-sposta">Sposta appuntamento</button>
    <button type="button" class="btn primary" id="consulta-app-modifica">Modifica appuntamento</button>
  </div>
</dialog>

<!-- Appuntamento -->
<dialog id="dlg-appuntamento" class="dialog wide">
  <h2 id="app-dlg-title">Nuovo appuntamento</h2>
  <form id="form-appuntamento">
    <input type="hidden" name="id">
    <div class="row3">
      <label>Data <input type="date" name="data" required></label>
      <label>Ora (slot liberi della fascia) <select name="ora" required></select></label>
      <label>Durata (min)
        <select name="durata_min">
          <option>15</option><option selected>30</option><option>45</option><option>60</option><option>90</option><option>120</option>
        </select>
      </label>
    </div>
    <div class="row2">
      <label>Medico <small>(solo quelli disponibili in data)</small>
        <select name="medico_id" required></select>
      </label>
      <label>Stanza <small>(automatica dal medico)</small>
        <select name="stanza">
          <option value="1">Stanza 1</option>
          <option value="2">Stanza 2</option>
          <option value="3">Stanza 3</option>
        </select>
      </label>
    </div>
    <p id="app-fasce-note" class="hint" style="margin:2px 0 0"></p>
    <label>Paziente (scrivi nome, cognome o telefono)
      <div class="search-autocomplete-wrap">
        <input id="app-paziente-cerca" name="paziente_cerca" placeholder="Es. Rossi Maria — oppure 081…" autocomplete="off">
        <div id="app-paziente-suggestions" class="search-autocomplete-list hidden"></div>
      </div>
    </label>
    <input type="hidden" name="paziente_id">
    <label>Motivo <input name="motivo" placeholder="Es. prima visita, controllo…"></label>
    <label class="only-segreteria">Importo visita (€) <input type="number" name="importo" min="0" step="0.01" value="0"></label>
    <label>Stato
      <select name="stato">
        <option value="da_confermare">Da confermare (attesa paziente)</option>
        <option value="confermato">Confermato</option>
        <option value="completato">Completato</option>
        <option value="annullato">Annullato</option>
      </select>
    </label>
    <div id="app-rimandato" class="hint" style="display:none"></div>
    <div id="app-warn" class="app-warn" style="display:none"></div>
    <div id="app-pagamenti" class="app-pagamenti"></div>
    <div class="dlg-actions">
      <button type="button" class="btn" id="app-sposta">Sposta ad altra data…</button>
      <button type="button" class="btn danger" id="app-delete" hidden>Elimina</button>
      <button type="button" class="btn ghost" data-close>Chiudi</button>
      <button class="btn primary" type="submit">Salva</button>
    </div>
  </form>
</dialog>

<!-- Indisponibilità medico -->
<dialog id="dlg-indisponibilita" class="dialog wide">
  <h2><svg class="ic"><use href="#i-alert"/></svg> Indisponibilità del medico (ferie, formazione…)</h2>
  <form id="form-indisponibilita">
    <div class="row3">
      <label>Medico <select name="medico_id" required></select></label>
      <label>Dal <input type="date" name="data_inizio" required></label>
      <label>Al <input type="date" name="data_fine" required></label>
    </div>
    <label>Motivo <input name="motivo" placeholder="es. ferie, congresso…"></label>
    <div class="dlg-actions"><button class="btn primary" type="submit">Registra indisponibilità</button></div>
  </form>
  <div id="indispo-list"></div>
  <div class="dlg-actions"><button type="button" class="btn ghost" data-close>Chiudi</button></div>
</dialog>

<!-- Riprogrammazione appuntamenti toccati -->
<dialog id="dlg-riprogramma" class="dialog wide">
  <h2 id="ripr-title">Appuntamenti da riprogrammare</h2>
  <p class="hint">Per ogni paziente: contattalo, poi scegli «Sposta…» per proporgli una nuova data tra gli slot disponibili. Se il paziente non è d'accordo, scegli un altro slot.</p>
  <div id="ripr-list"></div>
  <div class="dlg-actions"><button type="button" class="btn ghost" data-close>Chiudi</button></div>
</dialog>

<!-- Ricerca disponibilità -->
<dialog id="dlg-disponibilita" class="dialog wide">
  <h2 id="disp-title">Cerca disponibilità per il paziente</h2>
  <form id="form-disponibilita">
    <div class="row2">
      <label>Specialità <select name="specialita_id"></select></label>
      <label>Medico <select name="medico_id"></select></label>
    </div>
    <div class="row3">
      <label>Da <input type="date" name="from"></label>
      <label>Entro (giorni) <input type="number" name="giorni" value="7" min="1" max="14"></label>
      <label>Durata visita
        <select name="durata_min">
          <option value="30" selected>30 min</option><option value="45">45 min</option>
          <option value="60">1 ora</option><option value="90">1h 30</option><option value="120">2 ore</option>
        </select>
      </label>
    </div>
    <div class="dlg-actions"><button class="btn primary" type="submit">Cerca</button></div>
  </form>
  <div id="disp-risultati"><p class="muted">Imposta i filtri e premi «Cerca».</p></div>
  <div class="dlg-actions">
    <button type="button" class="btn ghost" data-close>Chiudi</button>
  </div>
</dialog>

<!-- Selettore paziente per nuove ricette dalla Contabilità -->
<dialog id="dlg-pick-paziente" class="dialog">
  <h2>Seleziona il paziente</h2>
  <input id="pick-search" placeholder="Cerca cognome o nome…" class="grow">
  <div id="pick-list" style="margin-top:10px; max-height:340px; overflow:auto"></div>
  <div class="dlg-actions"><button type="button" class="btn ghost" data-close>Annulla</button></div>
</dialog>

<!-- Registrazione pagamento -->
<dialog id="dlg-medico" class="dialog wide">
  <h2 id="medici-form-title">Aggiungi medico</h2>
  <p id="medico-err" class="hint" style="color:var(--danger);font-weight:600;display:none"></p>
  <form id="form-medico">
    <input type="hidden" name="id">
    <div class="row3">
      <label>Username (accesso) <input name="username" placeholder="es. dr.neri"></label>
      <label>Specialità <select name="specialita_id" required></select></label>
      <label>Nome completo <input name="nome_completo" placeholder="es. Dr. Carlo Neri"></label>
    </div>
    <div class="row3">
      <label>Telefono <input name="telefono" placeholder="es. 081 1234567"></label>
      <label>Email <input type="email" name="email" placeholder="es. dr.neri@studiomedico.it"></label>
      <label>Password <input type="password" name="password" placeholder="minimo 6 caratteri (vuoto = invariata)"></label>
    </div>
    <div class="dlg-actions">
      <button type="button" class="btn ghost" id="medico-reset">Annulla</button>
      <button class="btn primary" type="submit">Salva medico</button>
    </div>
  </form>
</dialog>

<dialog id="dlg-fascia" class="dialog">
  <h2 id="fascia-dlg-title">Nuova fascia oraria</h2>
  <p id="fascia-err" class="hint" style="color:var(--danger);font-weight:600;display:none"></p>
  <form id="form-fascia">
    <div class="row2">
      <label>Stanza
        <select name="stanza">
          <option value="1">Stanza 1</option><option value="2">Stanza 2</option><option value="3">Stanza 3</option>
        </select>
      </label>
      <label>Giorno
        <select name="giorno_settimana">
          <option value="1">Lunedì</option><option value="2">Martedì</option><option value="3">Mercoledì</option>
          <option value="4">Giovedì</option><option value="5">Venerdì</option><option value="6">Sabato</option><option value="7">Domenica</option>
        </select>
      </label>
    </div>
    <div class="row2">
      <label>Ora inizio <select name="ora_inizio" required></select></label>
      <label>Ora fine <select name="ora_fine" required></select></label>
    </div>
    <p id="fascia-slot-note" class="hint" style="margin-top:6px"></p>
    <div class="row2">
      <label>Specialità assegnata <select name="specialita_id" required></select></label>
      <label>Solo per il medico (opzionale) <select name="medico_id"></select></label>
    </div>
    <div class="dlg-actions">
      <button type="button" class="btn ghost" data-close>Annulla</button>
      <button class="btn primary" type="submit" id="fascia-submit">Aggiungi fascia</button>
    </div>
  </form>
</dialog>

<dialog id="dlg-accordo" class="dialog wide">
  <h2 id="accordo-dlg-title">Nuovo accordo commerciale</h2>
  <form id="form-accordo">
    <input type="hidden" name="id">
    <div class="row2">
      <label>Medico <select name="medico_id" required></select></label>
      <label>Tipo accordo
        <select name="tipo">
          <option value="percentuale">Percentuale sul fatturato</option>
          <option value="fisso">Compenso fisso</option>
          <option value="misto">Percentuale + fisso</option>
        </select>
      </label>
    </div>
    <div class="row2">
      <label>Percentuale (%) <input type="number" name="percentuale" min="0" max="100" step="0.01" value="0"></label>
      <label>Importo fisso (€) <input type="number" name="importo_fisso" min="0" step="0.01" value="0"></label>
    </div>
    <div class="row2">
      <label>Valido dal <input type="date" name="data_inizio" required></label>
      <label>Valido fino al <input type="date" name="data_fine"></label>
    </div>
    <label>Note commerciali <textarea name="note" rows="3" placeholder="Condizioni, eccezioni, modalità pagamento…"></textarea></label>
    <label><input type="checkbox" name="attivo" checked> Accordo attivo</label>
    <div class="dlg-actions">
      <button type="button" class="btn ghost" data-close>Annulla</button>
      <button class="btn primary" type="submit">Salva accordo</button>
    </div>
  </form>
</dialog>

<dialog id="dlg-prodotto" class="dialog wide">
  <h2 id="prodotto-dlg-title">Nuovo prodotto</h2>
  <form id="form-prodotto">
    <input type="hidden" name="id">
    <div class="row2">
      <label>Nome prodotto <input name="nome" required maxlength="150"></label>
      <label>Tipo
        <select name="tipo" required>
          <option>Farmaco</option>
          <option>Dispositivo medico</option>
          <option>Parafarmaco</option>
          <option>Integratore</option>
          <option>Dermocosmesi</option>
        </select>
      </label>
    </div>
    <div class="row2">
      <label>Principio attivo <input name="principio_attivo" maxlength="150"></label>
      <label>Codice AIC <input name="codice_aic" maxlength="20"></label>
    </div>
    <div class="row2">
      <label>Fascia <select name="fascia"><option value="">Non classificato</option><option value="A">Fascia A</option><option value="C">Fascia C</option><option value="H">Fascia H</option></select></label>
      <label>Codice ATC <input name="atc" maxlength="20"></label>
    </div>
    <div class="row2">
      <label>Forma farmaceutica <input name="forma" maxlength="100"></label>
      <label>Confezione <input name="confezione" maxlength="150"></label>
    </div>
    <label>Ditta / titolare AIC <input name="ditta" maxlength="150"></label>
    <p class="hint" id="prodotto-campi-farmaco">Per i farmaci sono consigliati principio attivo, AIC, fascia, forma, confezione e ATC.</p>
    <div class="dlg-actions">
      <button type="button" class="btn ghost" data-close>Annulla</button>
      <button class="btn primary" type="submit">Salva prodotto</button>
    </div>
  </form>
</dialog>

<dialog id="dlg-costo-studio" class="dialog wide">
  <h2 id="costo-dlg-title">Nuovo costo studio</h2>
  <form id="form-costo-studio">
    <input type="hidden" name="id">
    <div class="row2">
      <label>Categoria
        <select name="categoria" required>
          <option>Affitto</option><option>Luce</option><option>Gas</option><option>Acqua</option>
          <option>Internet</option><option>Pulizia</option><option>Personale</option>
          <option>Assicurazione</option><option>Attrezzature</option><option>Altro</option>
        </select>
      </label>
      <label>Importo (€) <input type="number" name="importo" min="0.01" step="0.01" required></label>
    </div>
    <div class="row2">
      <label>Valido dal <input type="date" name="data_inizio" required></label>
      <label>Valido fino al <input type="date" name="data_fine" required></label>
    </div>
    <label>Note <textarea name="note" rows="3" placeholder="Fornitore, bolletta, dettaglio costo…"></textarea></label>
    <div class="dlg-actions">
      <button type="button" class="btn ghost" data-close>Annulla</button>
      <button class="btn primary" type="submit">Salva costo</button>
    </div>
  </form>
</dialog>

<dialog id="dlg-pagamento" class="dialog">
  <h2>Registra pagamento</h2>
  <p id="pay-pz" class="muted"></p>
  <p id="pay-residuo" class="summary"></p>
  <form id="form-pagamento">
    <input type="hidden" name="id">
    <label>Importo (€) <input type="number" name="importo" min="0.01" step="0.01" required></label>
    <label>Data pagamento <input type="date" name="data" required></label>
    <p class="hint">Preimpostata alla data della visita: l'incasso si fa alla visita; se arriva dopo, modifica la data.</p>
    <div class="dlg-actions">
      <button type="button" class="btn ghost" data-close>Annulla</button>
      <button class="btn primary" type="submit">Registra</button>
    </div>
  </form>
</dialog>

<dialog id="dlg-gdpr-firma" class="dialog wide">
  <h2>Firma elettronica del modulo GDPR</h2>
  <p id="gdf-paziente" class="muted"></p>
  <form id="form-gdpr-firma">
    <p class="hint">Leggi al paziente l'informativa indicata nel modulo, poi chiedigli di barrare i consensi e firmare qui sotto (mouse, dito o penna sul dispositivo).</p>
    <div class="check-list" id="gdf-consensi">
      <label class="check"><input type="checkbox" id="gdf-c1" checked disabled><span><b>1. Trattamento dati per le finalità sanitarie (obbligatorio)</b> — percepito dal paziente dopo la lettura dell'informativa.</span></label>
      <label class="check"><input type="checkbox" id="gdf-c2"><span>2. Comunicazione dati al SSN / altre strutture / assicurazioni per rimborsi e certificazioni (facoltativo)</span></label>
      <label class="check"><input type="checkbox" id="gdf-c3" checked><span>3. Promemoria delle visite via telefono, SMS o e-mail (facoltativo)</span></label>
      <label class="check"><input type="checkbox" id="gdf-c4"><span>4. Marketing, sponsorizzazioni o promozioni commerciali (facoltativo)</span></label>
    </div>
    <label>Luogo e data <input type="text" id="gdf-luogo" value="Napoli" maxlength="80"></label>
    <div class="form-row">
      <div class="form-field" style="flex:1">
        <label>Firma del paziente</label>
        <canvas id="gdf-canvas" class="sig-pad" width="900" height="260"></canvas>
        <p class="hint" id="gdf-canvas-hint">Firma nel riquadro bianco qui sopra</p>
      </div>
    </div>
    <div class="dlg-actions">
      <button type="button" class="btn ghost" id="gdf-clear">Cancella firma</button>
      <button type="button" class="btn ghost" data-close>Annulla</button>
      <button class="btn primary" type="submit" id="gdf-submit" disabled>Firma e genera PDF</button>
    </div>
    <p class="hint">Il PDF firmato riporterà data, ora, l'operatore che ha raccolto la firma e un'impronta SHA-256 di verifica. Copia digitale conservata nella cartella GDPR dello studio.</p>
  </form>
</dialog>

<script src="client/js/core.js?v=<?= filemtime(__DIR__.'/client/js/core.js') ?>-<?= crc32(file_get_contents(__DIR__.'/client/js/core.js')) ?>"></script>
<script src="client/js/app.js?v=<?= filemtime(__DIR__.'/client/js/app.js') ?>-<?= crc32(file_get_contents(__DIR__.'/client/js/app.js')) ?>"></script>
<script src="client/js/prontuario.js?v=<?= filemtime(__DIR__.'/client/js/prontuario.js') ?>-<?= crc32(file_get_contents(__DIR__.'/client/js/prontuario.js')) ?>"></script>
</body>
</html>
