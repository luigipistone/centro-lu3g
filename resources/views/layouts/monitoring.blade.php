@php
    $monitoringOwner = $monitoringOwner ?? false;
    $monitoringDashboard = $monitoringDashboard ?? false;
    $monitoringTitle = $monitoringTitle ?? 'Centro AI';
    $eventTheme = $monitoringOwner ? app(\App\Services\EventThemeService::class)->forUser(auth()->id()) : app(\App\Services\EventThemeService::class)->current();
    $manifestPath = public_path('build/manifest.json');
    $manifest = is_file($manifestPath) ? json_decode(file_get_contents($manifestPath), true) : [];
    $styles = $manifest['resources/js/app.js']['css'] ?? [];
    // Reuse Centro's existing permission and section rules for owner navigation only.
    $ownerNav = [];
    if ($monitoringOwner && auth()->id()) {
        $role = \App\Services\MonitoringAccess::role(auth()->id());
        $permissions = app(\App\Services\RolePermissionService::class);
        $sections = app(\App\Services\SectionAvailabilityService::class)->statuses();
        $ownerNav = [
            'Menu' => [
                ['dashboard','Dashboard','dashboard.view',null,'dashboard'],
                ['clients.index','Clienti','clients.view','clients','users'],
                ['projects.index','Progetti','projects.view','projects','briefcase'],
                ['tasks.index','Task','tasks.view','tasks','check'],
                ['requests.index','Richieste clienti','requests.manage','requests','mail'],
                ['calendar.index','Calendario','calendar.view','calendar','calendar'],
                ['documents.index','Documenti','documents.view','documents','file'],
                ['passwords.index','Password','passwords.view','passwords','key'],
                ['favorites.index','Preferiti','favorites.view','favorites','bookmark'],
                ['tools.index','Strumenti','tools.view','tools','tool'],
                ['absences.index','Assenze','absences.manage','absences','calendar'],
                ['monitoring.ai.manage','Centro AI',null,null,'monitor'],
            ],
            'Aggiornamenti' => [
                ['updates.social','Social','updates.view','social','monitor'],
                ['updates.newsletter','Newsletter','updates.view','newsletter','mail'],
                ['updates.seo','SEO','updates.view','seo','monitor'],
                ['updates.adv','ADV','updates.view','adv','monitor'],
            ],
            'Amministrazione' => [
                ['notifications.index','Notifiche',null,null,'bell'],
                ['users.index','Utenti','users.view','users','users'],
                ['ai-agency.index','Agenzia AI','ai_agency.view','ai_agency','monitor'],
                ['inventory.index','Inventario','inventory.view','inventory','briefcase'],
                ['settings.index','Impostazioni','settings.manage',null,'settings'],
            ],
        ];
        if ($role && !$permissions->allows($role,'ai_agency.view') && $permissions->allows($role,'modules.view')) {
            $ownerNav['Amministrazione'][2]=['modules.index','Agenzia AI','modules.view','modules','monitor'];
        }
        foreach($ownerNav as $group=>&$links){
            $links=array_values(array_filter($links,fn($link)=>$role && (!$link[2]||$permissions->allows($role,$link[2])) && (in_array($role,['admin','superadmin'],true)||!$link[3]||($sections[$link[3]]??true)) && \Illuminate\Support\Facades\Route::has($link[0])));
        }
        unset($links);
    }
@endphp
<!doctype html>
<html lang="it" data-event-theme="{{ $eventTheme }}">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow,noarchive">
    <title>{{ $monitoringTitle }} · Il Centro</title>
    <link rel="icon" href="{{ asset('brand/logo-gestionale-webapp.svg') }}" type="image/svg+xml">
    @foreach($styles as $style)<link rel="stylesheet" href="{{ asset('build/'.$style) }}">@endforeach
    <style>
        [hidden]{display:none!important}
        .monitoring-shell{min-height:100vh;display:grid;grid-template-columns:256px minmax(0,1fr)}
        .monitoring-sidebar{position:sticky;top:0;height:100vh;display:flex;flex-direction:column;background:hsl(var(--sidebar-bg,0 0% 100%)/.9);border-right:1px solid hsl(var(--border-soft,220 18% 88%));overflow:auto}
        .monitoring-sidebar .nav-link{width:100%;text-align:left}
        .monitoring-main{min-width:0}
        .monitoring-header{border-bottom:1px solid hsl(var(--border-soft,220 18% 88%));background:hsl(var(--glass,0 0% 100%)/.72);padding:24px 32px}
        .monitoring-content{padding:24px 32px;max-width:1600px;margin:auto}
        .monitoring-login{min-height:100vh;display:grid;place-items:center;padding:24px}
        .monitoring-login-inner{width:min(100%,460px)}
        .monitoring-card{padding:24px;margin-bottom:16px}
        .monitoring-muted{color:hsl(var(--muted-foreground,220 10% 46%))}
        .monitoring-label{display:block;font-size:.8125rem;font-weight:600}
        .monitoring-grid{display:grid;gap:14px;grid-template-columns:repeat(auto-fit,minmax(min(100%,180px),1fr))}
        .monitoring-stack{display:grid;gap:16px}
        .monitoring-actions{display:flex;align-items:center;flex-wrap:wrap;gap:8px;margin-top:16px}
        .monitoring-row{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap}
        .monitoring-pill{display:inline-flex;align-items:center;gap:6px;font-size:.75rem;font-weight:600;border-radius:999px;padding:5px 10px;background:hsl(var(--primary-app,213 100% 50%)/.13);color:hsl(var(--foreground,220 25% 12%));border:1px solid hsl(var(--primary-app,213 100% 50%)/.24)}
        .monitoring-panel{border:1px solid hsl(var(--border-soft,220 18% 88%));border-radius:var(--radius-sm,.875rem);padding:16px;min-width:0}
        .monitoring-check{display:flex;align-items:center;gap:8px;font-size:.875rem;line-height:1.4}
        .monitoring-check input{accent-color:hsl(var(--primary-app,213 100% 50%));flex-shrink:0}
        .monitoring-table{width:100%;border-collapse:collapse;font-size:.875rem}
        .monitoring-table th,.monitoring-table td{text-align:left;vertical-align:top;padding:12px 14px;border-bottom:1px solid hsl(var(--border-soft,220 18% 88%))}
        .monitoring-table th{font-size:.75rem;color:hsl(var(--muted-foreground,220 10% 46%));font-weight:600}
        .monitoring-table-wrap{overflow-x:auto}
        .monitoring-json{white-space:pre-wrap;overflow-wrap:anywhere;max-height:60vh;overflow:auto;background:hsl(var(--muted,220 18% 95%));color:hsl(var(--foreground,220 25% 12%));border:1px solid hsl(var(--border-soft,220 18% 88%));border-radius:var(--radius-sm,.875rem);padding:16px;font-size:12px;line-height:1.6}
        .monitoring-tabs{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:16px}
        .monitoring-tabs button[aria-selected=true]{background:hsl(var(--primary-app,213 100% 50%))!important;color:white!important}
        .monitoring-disclosure>summary{cursor:pointer;list-style:none}.monitoring-disclosure>summary::-webkit-details-marker{display:none}
        .monitoring-disclosure>summary:after{content:'⌄';margin-left:auto;font-size:1.25rem}
        .monitoring-disclosure[open]>summary:after{transform:rotate(180deg)}
        .monitoring-footer{font-size:.75rem;text-align:center;color:hsl(var(--muted-foreground,220 10% 46%));padding:16px}
        .monitoring-nav-toggle{display:none;margin-left:auto}.monitoring-header-actions{display:flex;align-items:center;gap:8px;flex-wrap:wrap}.monitoring-code{overflow-wrap:anywhere;font-family:ui-monospace,monospace;font-size:.8125rem}
        @media(max-width:1023px){.monitoring-shell{display:block}.monitoring-sidebar{position:relative;height:auto;display:block;border-right:0;border-bottom:1px solid hsl(var(--border-soft,220 18% 88%))}.monitoring-sidebar nav{display:flex;gap:6px;flex-wrap:wrap}.monitoring-sidebar .monitoring-owner-nav{display:none}.monitoring-sidebar .monitoring-owner-nav[data-open=true]{display:block}.monitoring-nav-toggle{display:inline-flex}.monitoring-sidebar:has(.monitoring-owner-nav[data-open=true]) .monitoring-side-footer{display:block}.monitoring-sidebar .nav-link{width:auto}.monitoring-sidebar .monitoring-side-footer{display:none}.monitoring-header{padding:20px}.monitoring-content{padding:18px}.monitoring-card{padding:18px}}
        .agent-form{gap:22px;grid-template-columns:minmax(0,1fr)}
        .agent-form .monitoring-grid>*{min-width:0}
        .agent-form .form-control{font-weight:400}
        .agent-form input[type=checkbox]{border-radius:5px;color:hsl(var(--primary-app))}
        .agent-modules{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,225px),1fr));gap:6px}
        .agent-options{max-height:13rem;overflow:auto;border:1px solid hsl(var(--border-soft,220 18% 88%));border-radius:var(--radius-sm);padding:4px}
        .agent-form :is(.agent-options,.agent-modules) label{padding:9px 10px;overflow-wrap:anywhere;cursor:pointer;border-radius:10px;min-height:42px}
        .agent-form :is(.agent-options,.agent-modules) label:is(:hover,:focus-within,:has(:checked)){background:hsl(var(--primary-app)/.09)}
        .monitoring-disclosure summary{overflow-wrap:anywhere}
        @media(max-width:600px){.monitoring-disclosure .btn{white-space:normal;height:auto;min-height:40px}}
        .monitoring-date{display:flex;align-items:center;gap:6px;flex-wrap:wrap;margin-top:.25rem;font-weight:400}
        .monitoring-date>div{flex:1;min-width:0}
        .monitoring-date button.form-control{display:flex;margin:0}
        .monitoring-date [role=alert]{width:100%}
        .monitoring-label{min-width:0}
        .monitoring-label>.form-control,.monitoring-date button.form-control{height:38px;min-width:0;max-width:100%;font-weight:400}
    </style>
    @if(isset($nonce))
    <script nonce="{{ $nonce }}">
        try { const p=localStorage.getItem('centro:theme'); if(document.documentElement.dataset.eventTheme==='standard'&&(p==='dark'||(!p&&matchMedia('(prefers-color-scheme: dark)').matches)))document.documentElement.classList.add('dark'); } catch (_) {}
    </script>
    @endif
</head>
<body class="font-sans antialiased">
@if($monitoringOwner || $monitoringDashboard)
<div class="monitoring-shell">
    <aside class="monitoring-sidebar desktop-sidebar">
        <div class="flex min-h-16 items-center gap-2 border-b border-white/60 px-3">
            <span class="brand-mark"><img src="{{ asset('brand/logo-gestionale-webapp.svg') }}" alt="" class="brand-logo-image h-7 w-7"></span>
            <span class="font-semibold text-gray-950">Il Centro</span>
            @if($eventTheme==='standard')<button type="button" id="monitoring-theme-toggle" class="btn btn-outline ml-auto" title="Cambia tema" aria-label="Cambia tema">◐</button>@endif
            @if($monitoringOwner)<button type="button" id="monitoring-nav-toggle" class="monitoring-nav-toggle btn btn-outline" aria-expanded="false" aria-controls="monitoring-owner-nav">☰ Menu</button>@endif
        </div>
        <div class="flex-1 p-3">
            @if($monitoringOwner)
                <nav id="monitoring-owner-nav" class="monitoring-owner-nav" aria-label="Navigazione Centro" data-open="false">
                @foreach($ownerNav as $group=>$links)
                    @if(count($links))
                    @if($group==='Menu')
                    <div class="mb-2 px-3 text-[10px] font-semibold uppercase tracking-[0.12em] text-gray-400">{{ $group }}</div>
                    <div class="space-y-1 mb-4">
                    @else
                    <details class="mb-4"><summary class="cursor-pointer px-3 py-2 text-[10px] font-semibold uppercase tracking-[0.12em] text-gray-400">{{ $group }}</summary><div class="space-y-1">
                    @endif
                    @foreach($links as [$name,$label,$permission,$section,$icon])
                    <a class="nav-link {{ $name==='monitoring.ai.manage'?'nav-link-active':'' }}" href="{{ route($name) }}">@include('layouts.monitoring-icon',['icon'=>$icon]) <span>{{ $label }}</span></a>
                    @endforeach
                    </div>@if($group!=='Menu')</details>@endif
                    @endif
                @endforeach
                </nav>
            @else
                <div class="mb-2 px-3 text-[10px] font-semibold uppercase tracking-[0.12em] text-gray-400">Centro AI</div>
                <nav aria-label="Navigazione Monitoring" class="space-y-1">
                    <button type="button" data-kind="snapshot" aria-selected="true" class="nav-link nav-link-active">@include('layouts.monitoring-icon',['icon'=>'dashboard']) Ricerca</button>
                    <button type="button" data-kind="events" aria-selected="false" class="nav-link">@include('layouts.monitoring-icon',['icon'=>'file']) Eventi</button>
                    <button type="button" data-kind="health" aria-selected="false" class="nav-link">@include('layouts.monitoring-icon',['icon'=>'monitor']) Health</button>
                    <button type="button" data-kind="items" aria-selected="false" class="nav-link">@include('layouts.monitoring-icon',['icon'=>'check']) Dettagli</button>
                </nav>
            @endif
        </div>
        <div class="monitoring-side-footer border-t border-white/60 p-3">@if($monitoringOwner)<a href="{{ route('profile.edit') }}" class="nav-link">@include('layouts.monitoring-icon',['icon'=>'users']) <span class="min-w-0 truncate">{{ auth()->user()?->name }}</span></a><a href="{{ url('/esci-app') }}" class="nav-link">@include('layouts.monitoring-icon',['icon'=>'logout']) Esci</a>@else<span class="monitoring-pill">Sola lettura</span>@endif</div>
    </aside>
    <div class="monitoring-main">
        <header class="monitoring-header border-b border-white/70 bg-white/72 backdrop-blur-xl"><div class="monitoring-row"><div><div class="monitoring-muted text-xs font-semibold">Il Centro / Monitoring</div><h1 class="mt-1 text-3xl font-bold text-gray-950">{{ $monitoringTitle }}</h1><p class="monitoring-muted mt-1 text-sm">@yield('subtitle')</p></div><div class="monitoring-header-actions">@yield('header-actions')</div></div></header>
        <main class="monitoring-content">@yield('content')</main>
    </div>
</div>
@else
<main class="monitoring-login"><div class="monitoring-login-inner"><div class="mb-5 flex items-center justify-center gap-3"><span class="brand-mark"><img src="{{ asset('brand/logo-gestionale-webapp.svg') }}" alt="" class="brand-logo-image h-7 w-7"></span><span class="text-xl font-bold text-gray-950">Il Centro</span></div>@yield('content')</div></main>
@endif
@if(isset($nonce))
<script nonce="{{ $nonce }}">
    document.getElementById('monitoring-theme-toggle')?.addEventListener('click', () => {
        const dark=document.documentElement.classList.toggle('dark');
        try { localStorage.setItem('centro:theme',dark?'dark':'light'); } catch (_) {}
    });
    document.getElementById('monitoring-nav-toggle')?.addEventListener('click', event => {
        const nav=document.getElementById('monitoring-owner-nav'), open=nav.dataset.open !== 'true';
        nav.dataset.open=String(open); event.currentTarget.setAttribute('aria-expanded',String(open));
    });
</script>
@endif
@include('partials.theme-favicon')
@yield('scripts')
@if(isset($nonce, $manifest['resources/js/monitoringDates.js']['file']) && ($monitoringDashboard || ($monitoringDates ?? false)))
<script type="module" nonce="{{ $nonce }}" src="{{ asset('build/'.$manifest['resources/js/monitoringDates.js']['file']) }}"></script>
@endif
</body></html>
