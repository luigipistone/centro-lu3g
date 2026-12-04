<?php
// Standalone root-owned reader. Never bootstrap PostfixAdmin or execute its PHP configuration.
declare(strict_types=1);

function smtpReadConfig(array $paths): array
{
    $wanted = ['database_host', 'database_name', 'database_user', 'database_password'];
    $config = [];
    foreach ($paths as $path) {
        $source = file_get_contents($path);
        if ($source === false) throw new RuntimeException('config');
        $tokens = array_values(array_filter(token_get_all($source), function ($t) { return !is_array($t) || !in_array($t[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true); }));
        $literal = function ($token): string {
            if (!is_array($token) || $token[0] !== T_CONSTANT_ENCAPSED_STRING) throw new RuntimeException('literal');
            $raw = $token[1];
            if ($raw[0] !== "'") {
                // Refuse double-quoted escapes/interpolation rather than interpret PHP.
                if (strpbrk(substr($raw, 1, -1), '\\$') !== false) throw new RuntimeException('literal');
                return substr($raw, 1, -1);
            }
            return str_replace(["\\'", '\\\\'], ["'", '\\'], substr($raw, 1, -1));
        };
        foreach ($tokens as $i => $token) {
            if (!is_array($token) || $token[0] !== T_VARIABLE || $token[1] !== '$CONF' || ($tokens[$i + 1] ?? null) !== '[') continue;
            try { $key = $literal($tokens[$i + 2] ?? null); } catch (Throwable $exception) { continue; }
            if (!in_array($key, $wanted, true)) continue;
            if (($tokens[$i + 3] ?? null) !== ']' || ($tokens[$i + 4] ?? null) !== '=') continue;
            if (($tokens[$i + 6] ?? null) !== ';') throw new RuntimeException('dynamic config');
            $config[$key] = $literal($tokens[$i + 5]);
        }
    }
    foreach ($wanted as $key) if (!array_key_exists($key, $config)) throw new RuntimeException('config missing');
    if ($config['database_host'] !== 'localhost' || $config['database_name'] !== 'postfix') throw new RuntimeException('unexpected database');
    return $config;
}

function smtpReadDkim(string $domain, string $base = '/etc/opendkim'): array
{
    $read = function ($path) {
        $contents = file_get_contents($path);
        if ($contents === false) throw new RuntimeException('map unavailable');
        $rows = [];
        foreach (explode("\n", $contents) as $line) {
            $line = trim(explode('#', $line, 2)[0]);
            if ($line !== '') $rows[] = preg_split('/\s+/', $line, 2);
        }
        return $rows;
    };
    $signing = array_values(array_filter($read($base.'/SigningTable'), function ($r) use ($domain) { return in_array($r[0], [$domain, '*@'.$domain], true); }));
    $keys = $read($base.'/KeyTable');
    $domainKeys = array_values(array_filter($keys, function ($r) use ($domain) { return strpos($r[1] ?? '', $domain.':') === 0; }));
    if (!$signing && !$domainKeys) return ['state' => 'missing'];
    if (count($signing) !== 1 || count($domainKeys) !== 1 || ($signing[0][1] ?? '') !== $domainKeys[0][0]) return ['state' => 'conflict'];
    $parts = explode(':', $domainKeys[0][1], 3);
    $selector = $parts[1] ?? '';
    if (count($parts) !== 3 || !preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_-]{0,62}$/D', $selector)) return ['state' => 'conflict'];
    $expected = $base.'/keys/'.$domain.'/'.$selector.'.private';
    if ($parts[2] !== $expected) return ['state' => 'conflict'];
    // Stat only: private key contents are never opened.
    $stat = file_exists($expected) ? lstat($expected) : false;
    $exists = $stat !== false && ($stat['mode'] & 0170000) === 0100000;
    return ['state' => $exists ? 'present' : 'conflict', 'selector' => $selector, 'privateKeyExists' => $exists];
}

function smtpReadRun(): void
{
    ini_set('display_errors', '0');
    ini_set('log_errors', '0');
    set_error_handler(function () { throw new RuntimeException('read failed'); });
    $raw = stream_get_contents(STDIN, 2049);
    $input = json_decode($raw, true);
    if (!is_array($input)) { echo json_encode(['error' => 'invalid_request']); exit(2); }
    $domain = $input['domain'] ?? null;
    $local = $input['localPart'] ?? 'smtp';
    if (strlen($raw) > 2048 || !is_string($domain) || strlen($domain) > 253 || !preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/D', $domain)
        || !is_string($local) || !preg_match('/^[a-zA-Z0-9][a-zA-Z0-9._+-]{0,63}$/D', $local)
        || array_diff(array_keys($input), ['domain', 'localPart'])) {
        echo json_encode(['error' => 'invalid_request']); exit(2);
    }
    $result = ['version' => 1, 'domain' => $domain, 'mailbox' => $local.'@'.$domain, 'database' => ['state' => 'error'], 'dkim' => ['state' => 'error']];
    try {
        $config = smtpReadConfig(['/var/www/html/postfixadmin-bo/config.inc.php', '/var/www/html/postfixadmin-bo/config.local.php']);
        $pdo = new PDO('mysql:host=localhost;dbname=postfix;charset=utf8mb4', $config['database_user'], $config['database_password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false, PDO::ATTR_TIMEOUT => 5]);
        unset($config);
        $pdo->exec('START TRANSACTION READ ONLY');
        try {
            $domainQuery = $pdo->prepare('SELECT active FROM domain WHERE domain = ? LIMIT 2');
            $domainQuery->execute([$domain]); $domains = $domainQuery->fetchAll(PDO::FETCH_COLUMN);
            $mailboxQuery = $pdo->prepare('SELECT active FROM mailbox WHERE username = ? AND domain = ? LIMIT 2');
            $mailboxQuery->execute([$result['mailbox'], $domain]); $mailboxes = $mailboxQuery->fetchAll(PDO::FETCH_COLUMN);
            if (count($domains) > 1 || count($mailboxes) > 1) throw new RuntimeException('duplicate');
            $result['database'] = ['state' => 'checked', 'domainExists' => count($domains) === 1, 'domainActive' => $domains ? (bool) $domains[0] : null,
                'mailboxExists' => count($mailboxes) === 1, 'mailboxActive' => $mailboxes ? (bool) $mailboxes[0] : null];
        } finally { $pdo->rollBack(); }
    } catch (Throwable $exception) { /* Fail closed, never expose connection errors or credentials. */ }
    try { $result['dkim'] = smtpReadDkim($domain); } catch (Throwable $exception) { }
    echo json_encode($result, JSON_UNESCAPED_SLASHES)."\n";
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) smtpReadRun();
