@php
    $aiConnection = $aiConnection ?? null;
    $portalTitle = $aiConnection ? 'Centro AI Monitoring' : 'Centro · Dotta';
    $portalIndex = $aiConnection ? route('monitoring.ai.portal', $aiConnection) : route('monitoring.dotta.index');
    $portalLogin = $aiConnection ? route('monitoring.ai.login', $aiConnection) : route('monitoring.dotta.login');
    $portalLogout = $aiConnection ? route('monitoring.ai.logout', $aiConnection) : route('monitoring.dotta.logout');
@endphp
<!doctype html>
<html lang="it">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow,noarchive">
    <title>{{ $portalTitle }}</title>
    <style>
        :root{color-scheme:light;--ink:#182738;--muted:#64748b;--line:#d9e2ea;--accent:#096c72;--surface:#fff}
        *{box-sizing:border-box}body{margin:0;background:#f0f5f6;color:var(--ink);font:15px/1.5 system-ui,sans-serif}
        header{background:#132d36;color:#fff;padding:20px max(20px,calc((100vw - 1200px)/2));display:flex;justify-content:space-between;align-items:center;gap:16px}
        header strong{font-size:19px}header small{display:block;color:#b8d9db}main{max-width:1200px;margin:32px auto;padding:0 20px}
        .card{background:var(--surface);border:1px solid var(--line);border-radius:14px;padding:24px;margin-bottom:18px;box-shadow:0 6px 24px #22334409}
        .narrow{max-width:490px;margin:45px auto}h1,h2{margin:0 0 12px;line-height:1.2}p{margin:0 0 16px;color:var(--muted)}
        label{display:grid;gap:6px;font-size:13px;font-weight:650}input,select,button{font:inherit;border:1px solid var(--line);border-radius:8px;padding:10px 12px;min-width:0;background:white;color:var(--ink)}
        button{cursor:pointer;font-weight:650}button.primary{background:var(--accent);color:#fff;border-color:var(--accent)}button:disabled{opacity:.45;cursor:not-allowed}button:focus-visible,input:focus-visible,select:focus-visible{outline:3px solid #54abb0;outline-offset:2px}
        .stack{display:grid;gap:14px}.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:12px}.actions,.tabs{display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin-top:18px}.tabs{margin-top:0;margin-bottom:20px}.tabs button[aria-selected=true]{background:#d7efec;border-color:#81b9b6;color:#075c60}
        .badge{display:inline-flex;border:1px solid #9dd4ce;padding:4px 9px;border-radius:99px;color:#d6f6f1;background:#1a454c;font-size:12px}.notice{background:#eff8f7;padding:13px;border-radius:9px;margin-bottom:16px;color:#164d52}
        .error{background:#fff0ec;color:#9b3521}.row{display:flex;justify-content:space-between;gap:12px;align-items:center;flex-wrap:wrap}
        pre{white-space:pre-wrap;overflow-wrap:anywhere;background:#10232d;color:#d8edf2;padding:18px;border-radius:10px;font:13px/1.6 ui-monospace,monospace;max-height:65vh;overflow:auto;margin:16px 0 0}
        .table-wrap{overflow:auto}table{width:100%;border-collapse:collapse}td,th{text-align:left;padding:10px;border-bottom:1px solid var(--line);vertical-align:top}th{color:var(--muted);font-size:12px}td button{padding:5px 9px;font-size:12px}
        [hidden]{display:none!important}footer{color:var(--muted);font-size:12px;text-align:center;margin:24px 0}
        @media(max-width:600px){main{margin:20px auto;padding:0 12px}.card{padding:16px}header{padding:14px}pre{font-size:12px}}
    </style>
</head>
<body>
<header><div><strong>{{ $portalTitle }}</strong><small>Monitoraggio operativo riservato</small></div>
@if($mode === 'dashboard')
<form method="post" action="{{ $portalLogout }}">@csrf<button type="submit">Esci</button></form>
@else <span class="badge">Sola lettura</span> @endif
</header>
<main>
@if($mode === 'login')
<section class="card narrow">
<h1>Accesso privato</h1><p>Utilizza esclusivamente la password dedicata alla connessione. Non occorrono credenziali di Centro o token API.</p>
@if(isset($message))<div class="notice error" role="alert">{{ $message }}</div>@endif
<form method="post" action="{{ $portalLogin }}" class="stack">
@csrf
<label>Password agente<input name="password" type="password" required maxlength="72" autocomplete="current-password" autofocus></label>
<button type="submit" class="primary">Accedi al monitoraggio</button>
</form>
</section>
@elseif($mode === 'setup')
<section class="card narrow">
<h1>Gestione accesso Dotta</h1><p>Riservato al proprietario della connessione definitiva. Impostare o cambiare la password invalida tutte le sessioni Dotta precedenti.</p>
<div class="notice">Stato: {{ $configured ? 'Accesso configurato' : 'Accesso non configurato' }}</div>
@if(isset($message))<div class="notice" role="status">{{ $message }}</div>@endif
<form method="post" action="{{ route('monitoring.dotta.configure') }}" class="stack">
@csrf
<label>Password attuale Centro<input name="current_password" type="password" required autocomplete="current-password"></label>
<label>Nuova password Dotta (20–72 byte)<input type="password" name="password" minlength="20" maxlength="72" autocomplete="new-password"></label>
<label>Conferma password Dotta<input type="password" name="password_confirmation" minlength="20" maxlength="72" autocomplete="new-password"></label>
<button type="submit" name="action" value="configure" class="primary">Imposta / cambia password</button>
@if($configured)<button type="submit" name="action" value="revoke">Revoca accesso Dotta</button>@endif
</form>
</section>
@else
<section class="card">
<div class="row"><div><h1>{{ $aiConnection ? "Centro AI Monitoring" : "Monitoring Dotta" }}</h1><p>Consulta i dati autorizzati e il registro incrementale. Nessuna operazione di modifica.</p></div><span class="badge">Sola lettura · 5 min</span></div>
<nav class="tabs" aria-label="Tipo di consultazione">
<button type="button" data-kind="snapshot" aria-selected="true">Snapshot</button>
<button type="button" data-kind="events" aria-selected="false">Eventi</button>
<button type="button" data-kind="health" aria-selected="false">Health</button>
<button type="button" data-kind="items" aria-selected="false">Dettagli</button>
</nav>
<form id="filters">
<div class="grid">
<label id="module-label">Modulo<select id="module"><option value="">Tutti i moduli autorizzati</option>@foreach($modules as $module)<option value="{{ $module }}">{{ $module }}</option>@endforeach</select></label>
<label data-for="snapshot events">Record per pagina<select id="limit"><option>25</option><option>50</option><option selected>100</option></select></label>
<label data-for="snapshot">Stato<input id="status" maxlength="40" placeholder="es. in_progress"></label>
<label data-for="snapshot">Priorità<input id="priority" maxlength="40"></label>
<label data-for="snapshot">Dal<input id="from" type="date"></label>
<label data-for="snapshot">Al<input id="to" type="date"></label>
<label data-for="snapshot">Aggiornati da<input id="updated_since" type="date"></label>
<label data-for="snapshot">ID cliente<input id="client_id" maxlength="36"></label>
<label data-for="snapshot">ID progetto<input id="project_id" maxlength="36"></label>
<label data-for="snapshot">Assegnati a me<select id="assigned_to_me"><option value="">Tutti</option><option value="1">Sì</option><option value="0">No</option></select></label>
<label data-for="snapshot">Seguiti da me<select id="followed_by_me"><option value="">Tutti</option><option value="1">Sì</option><option value="0">No</option></select></label>
<label data-for="items">ID record<input id="entity_id" maxlength="36" placeholder="UUID"></label>
</div>
<div class="actions"><button type="submit" class="primary">Consulta</button><button type="button" id="next" disabled>Pagina successiva</button><button type="button" id="resume" hidden>Nuovi eventi</button><button type="button" id="baseline" hidden>Eventi da questo snapshot</button><button type="button" id="restart">Ricomincia</button></div>
</form>
</section>
<section class="card">
<div class="row"><h2>Risultato</h2><span id="summary" role="status" aria-live="polite">Caricamento…</span></div>
<p id="hint">Le pagine contengono al massimo 100 record. Usa i dettagli per approfondire un record.</p>
<div class="table-wrap"><table id="table" hidden><thead><tr><th>Modulo</th><th>Record</th><th>Stato / evento</th><th>Dettagli</th></tr></thead><tbody id="rows"></tbody></table></div>
<pre id="json" tabindex="0" aria-label="Risposta JSON"></pre>
</section>
@endif
<footer>Dati riservati · Non condividere la password o la sessione · Nessun invio email</footer>
</main>
@if($mode === 'dashboard')
<script nonce="{{ $nonce }}">
'use strict';
const base = @json($portalIndex);
const modules = @json($modules);
const el = id => document.getElementById(id);
let kind = 'snapshot', last = null, lastQuery = null, loading = false;
const cursors = new Map(), baselines = new Map();
const fields = ['status','priority','from','to','updated_since','client_id','project_id','assigned_to_me','followed_by_me'];
const moduleKey = () => el('module').value || '*';
function setKind(value) {
    kind = value; last = null; lastQuery = null;
    document.querySelectorAll('[data-kind]').forEach(btn => btn.setAttribute('aria-selected', String(btn.dataset.kind === kind)));
    document.querySelectorAll('[data-for]').forEach(node => node.hidden = !node.dataset.for.split(' ').includes(kind));
    el('next').disabled = true; el('resume').hidden = kind !== 'events';
    el('baseline').hidden = kind !== 'events';
    el('table').hidden = true; el('json').textContent = ''; el('summary').textContent = 'Pronto';
}
function query() {
    const p = {};
    if (el('module').value) p.modules = el('module').value;
    if (kind === 'snapshot' || kind === 'events') p.limit = el('limit').value;
    if (kind === 'snapshot') for (const field of fields) if (el(field).value) p[field] = el(field).value;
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
    const data = await res.json();
    if (!res.ok) throw new Error(data.error || 'Richiesta non riuscita.');
    return data;
}
function render(data) {
    el('json').textContent = JSON.stringify(data, null, 2);
    el('summary').textContent = (data.data?.length || 0) + ' record' + (data.has_more ? ' · altre pagine disponibili' : ' · fine pagina');
    const body = el('rows'); body.replaceChildren();
    for (const item of data.data || []) {
        if (!item.entity_type || !item.entity_id) continue;
        const tr = document.createElement('tr');
        for (const value of [item.entity_type,item.title || item.entity_id,item.event_type || item.status || '—']) {
            const td = document.createElement('td'); td.textContent = value; tr.append(td);
        }
        const td = document.createElement('td'), b = document.createElement('button');
        b.type = 'button'; b.textContent = 'Apri';
        b.addEventListener('click', () => { setKind('items'); el('module').value = item.entity_type; el('entity_id').value = item.entity_id; load(); });
        td.append(b); tr.append(td); body.append(tr);
    }
    el('table').hidden = !body.children.length;
}
async function load(cursor = null, continuation = false) {
    if (loading) return;
    loading = true; el('summary').textContent = 'Caricamento…'; el('next').disabled = true;
    const active = kind, p = continuation && lastQuery ? {...lastQuery} : query(), key = p.modules || '*';
    if (cursor) p.cursor = cursor;
    try {
        const result = await request(active, active === 'items' ? {} : p, el('module').value, el('entity_id').value.trim());
        if (active !== kind) return;
        last = result; lastQuery = {...p}; delete lastQuery.cursor;
        if (active === 'snapshot' && result.events_cursor) baselines.set(key, result.events_cursor);
        if (active === 'events' && result.next_cursor) cursors.set(key, result.next_cursor);
        render(result); el('next').disabled = !result.has_more || !result.next_cursor;
    } catch (err) { el('summary').textContent = err.message; el('json').textContent = ''; el('table').hidden = true; }
    finally { loading = false; }
}
document.querySelectorAll('[data-kind]').forEach(btn => btn.addEventListener('click', () => { if (!loading) setKind(btn.dataset.kind); }));
el('filters').addEventListener('submit', e => { e.preventDefault(); load(kind === 'events' ? cursors.get(moduleKey()) : null); });
el('next').addEventListener('click', () => { if (last?.next_cursor) load(last.next_cursor,true); });
el('resume').addEventListener('click', () => load(cursors.get(moduleKey()) || null));
el('baseline').addEventListener('click', () => { const cursor = baselines.get(moduleKey()); if (cursor) load(cursor); else el('summary').textContent = 'Consulta prima uno snapshot dello stesso modulo.'; });
el('restart').addEventListener('click', () => { if (kind === 'events') cursors.delete(moduleKey()); load(); });
el('module').addEventListener('change', () => {last=null;lastQuery=null;el('next').disabled=true;});
setKind('snapshot'); load();
// Optional browser-native WebMCP; no external server or bearer, no writes.
if (navigator.modelContext && typeof navigator.modelContext.registerTool === 'function') {
    const textResult = data => ({content:[{type:'text',text:JSON.stringify(data)}]});
    const moduleSchema = {type:'string',description:'Modulo autorizzato o elenco separato da virgole'};
    const pageSchema = {type:'integer',minimum:1,maximum:100};
    const cursorSchema = {type:'string',description:'Cursore restituito dalla richiesta precedente'};
    const register = (name,description,properties,execute,required=[]) => navigator.modelContext.registerTool({name,description,inputSchema:{type:'object',properties,required,additionalProperties:false},execute:async args=>textResult(await execute(args || {}))});
    try {
        register('centro_monitoring_snapshot','Leggi una pagina dello snapshot autorizzato',{modules:moduleSchema,limit:pageSchema,cursor:cursorSchema,status:{type:'string'},priority:{type:'string'},client_id:{type:'string'},project_id:{type:'string'},from:{type:'string'},to:{type:'string'},updated_since:{type:'string'},assigned_to_me:{type:'boolean'},followed_by_me:{type:'boolean'}},args=>{const p={...args};for(const field of ['assigned_to_me','followed_by_me'])if(typeof p[field]==='boolean')p[field]=p[field]?1:0;return request('snapshot',p);});
        register('centro_monitoring_events','Leggi eventi incrementali autorizzati',{modules:moduleSchema,limit:pageSchema,cursor:cursorSchema},args=>request('events',args));
        register('centro_monitoring_health','Leggi lo stato delle fonti autorizzate',{modules:moduleSchema},args=>request('health',args));
        register('centro_monitoring_item','Leggi un singolo record autorizzato',{type:{type:'string',enum:modules},id:{type:'string'}},args=>request('items',{},args.type,args.id),['type','id']);
    } catch (_) { /* Browser without compatible WebMCP: the page still works. */ }
}
</script>
@endif
</body>
</html>
