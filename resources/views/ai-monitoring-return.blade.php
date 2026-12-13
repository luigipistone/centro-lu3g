<!doctype html>
<html lang="it">
<head>
    <meta charset="utf-8">
    <meta name="referrer" content="no-referrer">
    <title>Ritorno all’app · Il Centro</title>
</head>
<body>
    <a id="callback" href="{{ $target }}" rel="noreferrer">Torna all’app</a>
    <script nonce="{{ $nonce }}">window.location.replace(document.getElementById('callback').href);</script>
</body>
</html>
