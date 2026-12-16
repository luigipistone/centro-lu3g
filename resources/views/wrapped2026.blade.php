<!doctype html><html lang="it"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover"><title>Il Centro • Wrapped 2026</title>

<link rel="stylesheet" href="{{ asset('wrapped-2026/player.css') }}">
<body data-summary="{{ json_encode($stats) }}" data-music="{{ asset('wrapped-2026/musica.mp3') }}">
<div id="stage"><div class="controls"><button id="sound" aria-label="Attiva o disattiva musica" style="font-size:13px;padding:7px 10px">♪ Off</button><div id="nav"></div><small id="count"></small><button class="round" id="play" aria-label="Riproduci"></button></div>
<canvas id="art" width="1080" height="1920" role="img"></canvas>
<button class="arrow" id="prev" aria-label="Precedente"><svg viewBox="0 0 24 24"><path d="m15 6-6 6 6 6"/></svg></button>
<button class="arrow next" id="next" aria-label="Successiva"><svg viewBox="0 0 24 24"><path d="m9 6 6 6-6 6"/></svg></button></div>
<footer><button id="save"><svg viewBox="0 0 24 24"><path d="M12 3v12m-5-5 5 5 5-5M4 16v5h16v-5"/></svg>Salva PNG</button><button id="share"><svg viewBox="0 0 24 24"><path d="M12 16V2m-5 5 5-5 5 5M6 10H4v11h16V10h-2"/></svg>Condividi</button></footer>
<div id="msg" role="status">Tocca a sinistra o a destra · Tieni premuto per la pausa</div>

<script src="{{ asset('wrapped-2026/player.js') }}"></script>
</body></html>