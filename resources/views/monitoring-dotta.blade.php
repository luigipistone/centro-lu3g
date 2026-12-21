@php
    $aiConnection = $aiConnection ?? null;
    $moduleLabels = ['clients'=>'Clienti','projects'=>'Progetti','tasks'=>'Task','calendar'=>'Calendario','closures'=>'Chiusure aziendali','attendance_reports'=>'Report presenze e ferie (ore)','holidays'=>'Festività','availability'=>'Disponibilità','requests'=>'Richieste clienti','inventory'=>'Inventario','comments'=>'Commenti','notifications'=>'Notifiche','services'=>'Servizi','documents'=>'Documenti','airmail'=>'Airmail','video'=>'Conversioni video','smtp'=>'SMTP','smtp_tests'=>'Test SMTP','testing_sites'=>'Siti di test','ai_agency'=>'Agenzia AI','backups'=>'Backup','report_sync'=>'Sincronizzazione report','editorial'=>'Editoriale','licenses'=>'Licenze','password_summary'=>'Riepilogo password','wordpress'=>'WordPress','figma'=>'Figma','project_files'=>'Documenti di progetto','client_contacts'=>'Contatti clienti','project_sections'=>'Fasi di progetto','team_directory'=>'Rubrica aziendale','ongoing'=>'Continuative senza progetto','subtasks'=>'Sottoattività aggiuntive','unlinked_requests'=>'Richieste da associare','drive'=>'Allegati Drive'];
    $portalTitle = $aiConnection ? 'Centro AI' : 'Centro · Dotta';
    $portalIndex = $aiConnection ? route('monitoring.ai.portal', $aiConnection) : route('monitoring.dotta.index');
    $portalLogin = $aiConnection ? route('monitoring.ai.login', $aiConnection) : route('monitoring.dotta.login');
    $portalLogout = $aiConnection ? route('monitoring.ai.logout', $aiConnection) : route('monitoring.dotta.logout');
@endphp
@extends('layouts.monitoring', ['monitoringOwner' => $mode === 'setup', 'monitoringDashboard' => $mode === 'dashboard', 'monitoringTitle' => $portalTitle])
@section('subtitle', 'Monitoraggio operativo riservato · sola lettura')
@section('header-actions')
@if($mode === 'dashboard')
<form method="post" action="{{ $portalLogout }}">@csrf<button class="btn btn-outline" type="submit">Esci</button></form>
@endif
@endsection
@section('content')
@if($mode === 'login')
<section class="surface monitoring-card">
<h1 class="mb-2 text-2xl font-bold text-gray-950">Accesso privato</h1><p class="monitoring-muted mb-3 text-sm">Utilizza esclusivamente la password dedicata alla connessione. Non occorrono credenziali di Centro o token API.</p>
@if(isset($message))<div class="rounded-xl border border-red-200 bg-red-50 p-3 text-sm text-red-700" role="alert">{{ $message }}</div>@endif
<form method="post" action="{{ $portalLogin }}" class="monitoring-stack">
@csrf
<label class="monitoring-label">Password agente<input class="form-control" name="password" type="password" required maxlength="72" autocomplete="current-password" autofocus></label>
<label class="monitoring-check"><input type="checkbox" name="remember_agent" value="1"> <span><strong>Ricorda agente fino a revoca</strong><span class="block monitoring-muted text-xs">Rinnovo automatico della sessione breve fino alla revoca o alla scadenza della connessione. Usa solo su un browser fidato.</span></span></label>
<button type="submit" class="btn btn-primary">Accedi al monitoraggio</button>
</form>
</section>
@elseif($mode === 'setup')
<section class="surface monitoring-card">
<h1 class="mb-2 text-2xl font-bold text-gray-950">Gestione accesso Dotta</h1><p class="monitoring-muted mb-3 text-sm">Riservato al proprietario della connessione definitiva. Impostare o cambiare la password invalida tutte le sessioni Dotta precedenti.</p>
<div class="monitoring-panel text-sm">Stato: {{ $configured ? 'Accesso configurato' : 'Accesso non configurato' }}</div>
@if(isset($message))<div class="monitoring-panel text-sm" role="status">{{ $message }}</div>@endif
<form method="post" action="{{ route('monitoring.dotta.configure') }}" class="monitoring-stack">
@csrf
<label class="monitoring-label">Password attuale Centro<input class="form-control" name="current_password" type="password" required autocomplete="current-password"></label>
<label class="monitoring-label">Nuova password Dotta (20–72 byte)<input class="form-control" type="password" name="password" minlength="20" maxlength="72" autocomplete="new-password"></label>
<label class="monitoring-label">Conferma password Dotta<input class="form-control" type="password" name="password_confirmation" minlength="20" maxlength="72" autocomplete="new-password"></label>
<button type="submit" name="action" value="configure" class="btn btn-primary">Imposta / cambia password</button>
@if($configured)<button class="btn btn-outline text-red-600" type="submit" name="action" value="revoke">Revoca accesso Dotta</button>@endif
</form>
</section>
@else
<section class="surface monitoring-card">
<div class="monitoring-row"><div><h1 class="text-xl font-bold text-gray-950">{{ $aiConnection ? "Centro AI" : "Monitoring Dotta" }}</h1><p class="monitoring-muted mb-3 text-sm">Consulta i dati autorizzati e il registro incrementale. Nessuna operazione di modifica.</p></div><span class="monitoring-pill">Sola lettura · 5 min</span></div>
<nav class="monitoring-tabs" aria-label="Tipo di consultazione">
<button class="btn btn-outline" type="button" data-kind="snapshot" aria-selected="true">Ricerca</button>
<button class="btn btn-outline" type="button" data-kind="events" aria-selected="false">Eventi</button>
<button class="btn btn-outline" type="button" data-kind="health" aria-selected="false">Health</button>
<button class="btn btn-outline" type="button" data-kind="items" aria-selected="false">Dettagli</button>
</nav>
<form id="filters">
<div class="monitoring-grid">
<label class="monitoring-label" data-for="snapshot">Cerca per nome o identificativo<input class="form-control" id="q" minlength="2" maxlength="120" type="search"></label>
<label class="monitoring-label" id="module-label">Modulo<select class="form-control" id="module"><option value="">Tutti i moduli autorizzati</option>@foreach($modules as $module)<option value="{{ $module }}">{{ $moduleLabels[$module] ?? $module }}</option>@endforeach</select></label>
<label class="monitoring-label" data-for="snapshot events">Record per pagina<select class="form-control" id="limit"><option>25</option><option>50</option><option selected>100</option></select></label>
<label class="monitoring-label" data-for="snapshot">Stato<input class="form-control" id="status" maxlength="40" placeholder="es. in_progress"></label>
<label class="monitoring-label" data-for="snapshot">Priorità<input class="form-control" id="priority" maxlength="40"></label>
<label class="monitoring-label" data-for="snapshot">Persona assegnata<input class="form-control" id="person" minlength="2" maxlength="120" placeholder="Nome o identificativo"></label>
<label class="monitoring-label" data-for="snapshot">Ricorrenza<select id="recurring" class="form-control"><option value="">Tutte</option><option value="1">Ricorrenti già create</option><option value="0">Non ricorrenti</option></select></label>
<label class="monitoring-label" data-for="snapshot">Periodo delle attività<select id="period" class="form-control"><option value="due">In scadenza</option><option value="active">In corso nel periodo</option></select></label>
<label class="monitoring-label" data-for="snapshot">Dal<input class="form-control" id="from" type="date"></label>
<label class="monitoring-label" data-for="snapshot">Al<input class="form-control" id="to" type="date"></label>
<label class="monitoring-label" data-for="snapshot">Aggiornati da<input class="form-control" id="updated_since" type="date"></label>
@if(in_array('clients', $modules, true))
<label class="monitoring-label" data-for="snapshot">Cliente<input class="form-control" id="client_id_name" list="client_id_options" autocomplete="off" placeholder="Digita almeno due caratteri"><datalist id="client_id_options"></datalist><input type="hidden" id="client_id"></label>
@endif
@if(in_array('projects', $modules, true))
<label class="monitoring-label" data-for="snapshot">Progetto<input class="form-control" id="project_id_name" list="project_id_options" autocomplete="off" placeholder="Digita almeno due caratteri"><datalist id="project_id_options"></datalist><input type="hidden" id="project_id"></label>
@endif
<label class="monitoring-label" data-for="snapshot">Assegnati a me<select class="form-control" id="assigned_to_me"><option value="">Tutti</option><option value="1">Sì</option><option value="0">No</option></select></label>
<label class="monitoring-label" data-for="snapshot">Seguiti da me<select class="form-control" id="followed_by_me"><option value="">Tutti</option><option value="1">Sì</option><option value="0">No</option></select></label>
<label class="monitoring-label" data-for="items">ID record<input class="form-control" id="entity_id" maxlength="36" placeholder="UUID"></label>
</div>
<div class="monitoring-actions"><button type="submit" class="btn btn-primary">Consulta</button><button class="btn btn-outline" type="button" id="next" disabled>Pagina successiva</button><button class="btn btn-outline" type="button" id="resume" hidden>Nuovi eventi</button><button class="btn btn-outline" type="button" id="baseline" hidden>Eventi da questo snapshot</button><button class="btn btn-outline" type="button" id="restart">Ricomincia</button></div>
</form>
</section>
<section class="surface monitoring-card">
<div class="monitoring-row"><h2 class="text-lg font-bold text-gray-950">Risultato</h2><span id="summary" role="status" aria-live="polite">Caricamento…</span></div>
<p class="monitoring-muted mt-2 text-sm" id="hint">Il periodo filtra le attività pianificate o in scadenza, l’intervallo di festività e indisponibilità e la data di aggiornamento degli altri record.</p>
<div class="monitoring-table-wrap"><table class="monitoring-table" id="table" hidden><thead><tr><th>Modulo</th><th>Record</th><th>Stato / evento</th><th>Dettagli</th></tr></thead><tbody id="rows"></tbody></table></div>
<article id="record-detail" class="monitoring-stack" hidden></article>
<details id="json-panel"><summary>Risposta JSON</summary><pre class="monitoring-json mt-4" id="json" tabindex="0"></pre></details>
</section>
@endif
<footer class="monitoring-footer">Dati riservati · Non condividere la password o la sessione · Nessun invio email</footer>
@endsection
@section('scripts')
@if($mode === 'dashboard')
<script nonce="{{ $nonce }}">
'use strict';
const base = @json($portalIndex);
const modules = @json($modules);
const moduleLabels = @json($moduleLabels);
const el = id => document.getElementById(id);
let kind = 'snapshot', last = null, lastQuery = null, loading = false;
const cursors = new Map(), baselines = new Map();
const cursorKey = key => 'centro.monitoring.events:' + new URL(base).pathname + ':' + key;
function eventCursor(key) {
    if (cursors.has(key)) return cursors.get(key);
    try { return sessionStorage.getItem(cursorKey(key)); } catch (_) { return null; }
}
function saveEventCursor(key, cursor) {
    if (cursor) cursors.set(key, cursor); else cursors.delete(key);
    try {
        if (cursor) sessionStorage.setItem(cursorKey(key), cursor);
        else sessionStorage.removeItem(cursorKey(key));
    } catch (_) { /* Cursor remains available in this page. */ }
}
const fields = ['recurring','q','person','status','priority','from','to','updated_since','client_id','project_id','assigned_to_me','followed_by_me'];
const moduleKey = () => el('module').value || '*';
function setKind(value) {
    kind = value; last = null; lastQuery = null;
    document.querySelectorAll('[data-kind]').forEach(btn => {btn.setAttribute('aria-selected', String(btn.dataset.kind === kind)); if(btn.classList.contains('nav-link'))btn.classList.toggle('nav-link-active',btn.dataset.kind===kind);});
    document.querySelectorAll('[data-for]').forEach(node => node.hidden = !node.dataset.for.split(' ').includes(kind));
    el('next').disabled = true; el('resume').hidden = kind !== 'events';
    el('baseline').hidden = kind !== 'events';
    el('table').hidden = true; el('record-detail').hidden = true; el('json').textContent = ''; el('summary').textContent = 'Pronto';
}
function query() {
    const p = {};
    if (el('module').value) p.modules = el('module').value;
    if (kind === 'snapshot' || kind === 'events') p.limit = el('limit').value;
    if (kind === 'snapshot') for (const field of fields) if (el(field)?.value) p[field] = el(field).value;
    if (p.from || p.to) p.period = el('period').value;
    return p;
}
async function request(endpoint, params = {}, type = '', id = '') {
    const url = new URL(base.replace(/\/$/, '') + '/data/' + endpoint);
    if (endpoint === 'items') {
        if (!modules.includes(type) || !/^[0-9a-f-]{36}$/i.test(id)) throw new Error('Seleziona un modulo e un ID valido.');
        url.pathname += '/' + encodeURIComponent(type) + '/' + encodeURIComponent(id);
    }
    for (const [key, val] of Object.entries(params)) if (val !== undefined && val !== null && val !== '') url.searchParams.set(key, String(val));
    const res = await fetch(url, {credentials:'same-origin',cache:'no-store',headers:{Accept:'application/json'},redirect:'error'});
    if (res.status === 401) { location.replace(base); throw new Error('Sessione scaduta.'); }
    if (res.status === 403) throw new Error('Modulo non autorizzato.');
    if (res.status === 404) throw new Error('Record assente o fuori ambito.');
    if (res.status === 503) throw new Error('Fonte non ancora disponibile in Monitoring.');
    const data = await res.json();
    if (!res.ok) throw new Error(data.error || 'Richiesta non riuscita.');
    return data;
}
function openRecord(type, id) {
    setKind('items');
    el('module').value = type;
    el('entity_id').value = id;
    load();
}
function related(module, filters) {
    setKind('snapshot');
    el('filters').reset();
    el('module').value = module;
    load(null, false, {modules:module, limit:el('limit').value, ...filters});
}
function action(label, run) {
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'btn btn-outline';
    button.textContent = label;
    button.addEventListener('click', run);
    return button;
}
const detailLabels = {
    section_name:'Fase',document_year:'Anno',file_mime:'Formato',file_size:'Dimensione (byte)',starts_at:'Inizio riunione',ends_at:'Fine riunione',source:'Origine',
    last_activity_at:'Ultimo aggiornamento', task_type:'Tipo attività', recurring_enabled:'Ricorrente',
    recurring_mode:'Regola', recurring_interval_unit:'Unità', recurring_interval_value:'Intervallo',
    recurring_weekday:'Giorno della settimana', recurring_month_day:'Giorno del mese',
    occurrences:'Occorrenze',last_task_title:'Ultimo task completato',last_task_updated_at:'Aggiornato il',cadence:'Cadenza', service:'Servizio', responsible:'Responsabile',
    legal_name:'Ragione sociale',vat_number:'Partita IVA',business_sector:'Settore',country:'Paese',street:'Via',street_number:'Numero',postal_code:'CAP',city:'Città',province:'Provincia',website:'Sito web',email:'Email',phone:'Telefono',tax_code:'Codice fiscale',created_at:'Creato il',start_date:'Inizio',due_date:'Scadenza',due_time:'Ora',assignees_names:'Assegnatari',followers_names:'Follower',blocked:'Bloccato',blocker_reason:'Motivo del blocco',status:'Stato',priority:'Priorità',kind:'Tipo',size:'Dimensione (byte)',category:'Categoria',role:'Ruolo',position:'Posizione',job_title:'Funzione',department:'Reparto',team_division:'Divisione',company_phone:'Telefono aziendale',brand:'Marca',model:'Modello',model_year:'Anno',license_type:'Tipo di licenza',capacity_total:'Capacità',used_count:'Utilizzate'};
function renderDetail(item) {
    const panel = el('record-detail');
    panel.replaceChildren();
    panel.hidden = !item;
    if (!item) return;
    const title = document.createElement('h3');
    title.className = 'text-lg font-bold';
    title.textContent = item.title || moduleLabels[item.entity_type] || item.entity_type;
    const list = document.createElement('dl');
    list.className = 'monitoring-grid';
    for (const [key,label] of Object.entries(detailLabels)) {
        const value = item.details?.[key] ?? item[key];
        if ((value == null && !Object.hasOwn(item.details || {},key) && key !== 'last_activity_at') || (Array.isArray(value) && !value.length)) continue;
        const group = document.createElement('div'), term = document.createElement('dt'), definition = document.createElement('dd');
        term.className = 'monitoring-muted';
        term.textContent = label;
        definition.textContent = value == null || value === '' ? 'Dato assente' : typeof value === 'boolean' ? (value ? 'Sì' : 'No') : (Array.isArray(value) ? value.join(', ') : value);
        group.append(term, definition);
        list.append(group);
    }
    const counts = item.details?.task_counts;
    if (counts) {
        const label = document.createElement('dt'), value = document.createElement('dd');
        label.textContent = 'Attività visibili';
        value.textContent = counts.open + ' aperte · ' + counts.completed + ' completate · ' + counts.overdue + ' scadute';
        list.append(label, value);
    }
    const links = document.createElement('div');
    links.className = 'monitoring-actions';
    for (const {modules: target, ...filters} of item.details?.related || []) {
        if (!modules.includes(target)) continue;
        const label = filters.parent_client_id ? 'Filiali' : (filters.parent_id ? 'Figlie · ' : '') + (moduleLabels[target] || target);
        links.append(action(label, () => related(target, filters)));
    }
    if (item.details?.parent_client_id) links.append(action('Apri cliente principale', () => openRecord('clients',item.details.parent_client_id)));
    if (item.details?.section_id) links.append(action('Apri fase', () => openRecord('project_sections',item.details.section_id)));
    for (const [module,id,label] of [['clients',item.client_id,'Apri cliente'],['projects',item.project_id,'Apri progetto']]) {
        if (id && modules.includes(module)) links.append(action(label, () => openRecord(module,id)));
    }
    if (['tasks','ongoing','subtasks'].includes(item.entity_type)) {
        const parentType = item.project_id ? 'tasks' : 'ongoing';
        if (item.details.parent_task_id && modules.includes(parentType)) links.append(action('Attività principale', () => openRecord(parentType,item.details.parent_task_id)));
    }
    if (modules.includes('tasks')) {
        if (item.details?.last_task_id) links.append(action('Apri ultimo task', () => openRecord('tasks',item.details.last_task_id)));
        for (const [index,id] of (item.details?.dependency_ids || []).entries()) {
            links.append(action('Apri dipendenza ' + (index + 1), () => openRecord('tasks',id)));
        }
    }
    if (item.details?.task_id && modules.includes('tasks') && item.entity_type !== 'drive') {
        links.append(action('Apri attività', () => openRecord('tasks',item.details.task_id)));
    }
    panel.append(title, list, links);
}
function render(data) {
    el('json').textContent = JSON.stringify(data, null, 2);
    el('summary').textContent = (data.data?.length || 0) + ' record' + (data.has_more ? ' · altre pagine disponibili' : ' · fine pagina');
    const sources = data.sources || data.data?.[0]?.sources || [];
    for (const source of sources) {
        const name = moduleLabels[source.module] || source.module;
        if (source.content_access === 'metadata_only') el('summary').textContent += ' · ' + name + ' solo metadati';
        if (['not_configured','error','stale'].includes(source.status)) {
            el('summary').textContent += ' · ' + name + (source.status === 'stale' ? ' non aggiornato' : ' fonte non disponibile');
        }
    }
    const body = el('rows'); body.replaceChildren();
    renderDetail(kind === 'items' ? data.data?.[0] : null);
    if (kind === 'items') { el('table').hidden = true; return; }
    for (const item of data.data || []) {
        if (!item.entity_type || !item.entity_id) continue;
        const tr = document.createElement('tr');
        for (const value of [moduleLabels[item.entity_type] || item.entity_type,item.title || item.entity_id,[item.event_type || item.status, item.due_at ? 'Scadenza ' + item.due_at.slice(0,10) : null, item.blocked === true ? 'Bloccato' : null].filter(Boolean).join(' · ') || '—']) {
            const td = document.createElement('td'); td.textContent = value; tr.append(td);
        }
        const td = document.createElement('td'), b = document.createElement('button');
        b.type = 'button'; b.className = 'btn btn-outline'; b.textContent = 'Apri';
        b.addEventListener('click', () => openRecord(item.entity_type, item.entity_id));
        td.append(b); tr.append(td); body.append(tr);
    }
    el('table').hidden = !body.children.length;
}
async function load(cursor = null, continuation = false, override = null) {
    if (loading) return;
    loading = true; el('summary').textContent = 'Caricamento…'; el('next').disabled = true;
    const active = kind, p = continuation && lastQuery ? {...lastQuery} : (override || query()), key = p.modules || '*';
    if (cursor) p.cursor = cursor;
    try {
        const result = await request(active, active === 'items' ? {} : p, el('module').value, el('entity_id').value.trim());
        if (active !== kind) return;
        last = result; lastQuery = {...p}; delete lastQuery.cursor;
        if (active === 'snapshot' && result.events_cursor) baselines.set(key, result.events_cursor);
        if (active === 'events' && result.next_cursor) saveEventCursor(key, result.next_cursor);
        render(result); el('next').disabled = !result.has_more || !result.next_cursor;
    } catch (err) { renderDetail(null); el('summary').textContent = err.message; el('json').textContent = ''; el('table').hidden = true; }
    finally { loading = false; }
}
document.querySelectorAll('[data-kind]').forEach(btn => btn.addEventListener('click', () => { if (!loading) setKind(btn.dataset.kind); }));
el('filters').addEventListener('submit', e => { e.preventDefault();
    if (kind === 'snapshot' && ['client_id','project_id'].some(key => el(key+'_name')?.value && !el(key).value)) {
        el('summary').textContent = 'Scegli il cliente o il progetto dai suggerimenti.';
        return;
    }
    load(kind === 'events' ? eventCursor(moduleKey()) : null); });
el('next').addEventListener('click', () => { if (last?.next_cursor) load(last.next_cursor,true); });
el('resume').addEventListener('click', () => load(eventCursor(moduleKey()) || null));
el('baseline').addEventListener('click', () => { const cursor = baselines.get(moduleKey()); if (cursor) load(cursor); else el('summary').textContent = 'Consulta prima uno snapshot dello stesso modulo.'; });
el('restart').addEventListener('click', () => { if (kind === 'events') saveEventCursor(moduleKey(), null); load(); });
el('module').addEventListener('change', () => {last=null;lastQuery=null;el('next').disabled=true;});
for (const [key,module] of [['client_id','clients'],['project_id','projects']]) {
    const input = el(key+'_name');
    if (!input) continue;
    const options = el(key+'_options'), selection = new Map();
    let timer;
    input.addEventListener('input', () => {
        clearTimeout(timer);
        const value = input.value.trim();
        el(key).value = selection.get(value) || '';
        if (el(key).value || value.length < 2) return;
        timer = setTimeout(async () => {
            try {
                const suggestions = await request('snapshot', {modules:module,q:value,limit:12});
                if (input.value.trim() !== value) return;
                selection.clear();
                options.replaceChildren();
                for (const item of suggestions.data) {
                    const option = document.createElement('option');
                    option.value = item.title + ' · ' + item.entity_id.slice(0,8);
                    selection.set(option.value,item.entity_id);
                    options.append(option);
                }
            } catch (_) { el('summary').textContent = 'Suggerimenti non disponibili.'; }
        }, 250);
    });
}
setKind('snapshot');
// Optional browser-native WebMCP; no external server or bearer, no writes.
if (navigator.modelContext && typeof navigator.modelContext.registerTool === 'function') {
    const textResult = data => ({content:[{type:'text',text:JSON.stringify(data)}]});
    const moduleSchema = {type:'string',description:'Modulo autorizzato o elenco separato da virgole'};
    const pageSchema = {type:'integer',minimum:1,maximum:100};
    const cursorSchema = {type:'string',description:'Cursore restituito dalla richiesta precedente'};
    const register = (name,description,properties,execute,required=[]) => navigator.modelContext.registerTool({name,description,inputSchema:{type:'object',properties,required,additionalProperties:false},execute:async args=>textResult(await execute(args || {}))});
    try {
        register('centro_monitoring_snapshot','Leggi una pagina dello snapshot autorizzato',{section_id:{type:'string'},parent_client_id:{type:'string'},service_id:{type:'string'},recurring:{type:'boolean'},person:{type:'string'},period:{type:'string',enum:['active','due']},task_id:{type:'string'},parent_id:{type:'string'},q:{type:'string'},modules:moduleSchema,limit:pageSchema,cursor:cursorSchema,status:{type:'string'},priority:{type:'string'},client_id:{type:'string'},project_id:{type:'string'},from:{type:'string'},to:{type:'string'},updated_since:{type:'string'},assigned_to_me:{type:'boolean'},followed_by_me:{type:'boolean'}},args=>{const p={...args};for(const field of ['assigned_to_me','followed_by_me','recurring'])if(typeof p[field]==='boolean')p[field]=p[field]?1:0;return request('snapshot',p);});
        register('centro_monitoring_events','Leggi eventi incrementali autorizzati',{modules:moduleSchema,limit:pageSchema,cursor:cursorSchema},args=>request('events',args));
        register('centro_monitoring_health','Leggi lo stato delle fonti autorizzate',{modules:moduleSchema},args=>request('health',args));
        register('centro_monitoring_item','Leggi un singolo record autorizzato',{type:{type:'string',enum:modules},id:{type:'string'}},args=>request('items',{},args.type,args.id),['type','id']);
    } catch (_) { /* Browser without compatible WebMCP: the page still works. */ }
}
</script>
@endif
@endsection
