<?php
// Executed as www-data, never root. PHP 7.2 compatible. Only new-mode handlers.
declare(strict_types=1);
ini_set('display_errors', '0');
ini_set('log_errors', '0');
ob_start();
try {
    if (!function_exists('posix_geteuid') || posix_geteuid() === 0) throw new RuntimeException('root forbidden');
    $input = json_decode(stream_get_contents(STDIN, 4097), true);
    if (!is_array($input) || !in_array($input['action'] ?? '', ['inspect', 'domain', 'mailbox'], true)) throw new RuntimeException('input');
    $domain = $input['domain'] ?? '';
    $local = $input['localPart'] ?? '';
    if (!preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/D', $domain) || strlen($domain) > 253 || !preg_match('/^[a-z0-9][a-z0-9._+-]{0,63}$/D', $local)) throw new RuntimeException('input');
    require '/usr/local/lib/centro-smtp-read/inventory.php';
    $config = smtpReadConfig(['/var/www/html/postfixadmin-bo/config.inc.php', '/var/www/html/postfixadmin-bo/config.local.php']);
    if (($config['database_host'] ?? '') !== 'localhost' || ($config['database_name'] ?? '') !== 'postfix') throw new RuntimeException('database');
    $pdo = new PDO('mysql:host=localhost;dbname=postfix;charset=utf8mb4', $config['database_user'], $config['database_password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false, PDO::ATTR_TIMEOUT => 5]);
    unset($config);
    $email = $local.'@'.$domain;
    $pdo->exec('START TRANSACTION READ ONLY');
    $state = [];
    foreach (['domain' => ['SELECT active FROM domain WHERE domain = ? LIMIT 2', $domain], 'mailbox' => ['SELECT active FROM mailbox WHERE username = ? LIMIT 2', $email], 'alias' => ['SELECT active FROM alias WHERE address = ? LIMIT 2', $email], 'aliasDomain' => ['SELECT active FROM alias_domain WHERE alias_domain = ? LIMIT 2', $domain]] as $kind => $query) {
        $stmt = $pdo->prepare($query[0]); $stmt->execute([$query[1]]); $values = $stmt->fetchAll(PDO::FETCH_COLUMN);
        if (count($values) > 1) throw new RuntimeException('duplicate');
        $state[$kind] = ['exists' => count($values) === 1, 'active' => $values ? (bool) $values[0] : null];
    }
    // PHP 7.2 PDO may not track a transaction started with raw SQL.
    $pdo->exec('ROLLBACK');
    if ($input['action'] === 'inspect') {
        $output = ['ok' => true, 'state' => $state];
    } else {
        if ($state[$input['action']]['exists']) throw new RuntimeException('already exists');
        if ($state['aliasDomain']['exists'] || ($state['domain']['exists'] && !$state['domain']['active'])) throw new RuntimeException('conflict');
        if ($input['action'] === 'mailbox' && (!$state['domain']['exists'] || $state['alias']['exists'])) throw new RuntimeException('conflict');
        define('POSTFIXADMIN_CLI', 1);
        require '/var/www/html/postfixadmin-bo/common.php';
        // Per-process overrides only; never edit PostfixAdmin configuration files.
        Config::write(['mailbox_postcreation_script' => '', 'mailbox_postedit_script' => '', 'domain_postcreation_script' => '',
            'create_mailbox_subdirs' => [], 'default_aliases' => [], 'domain_struct_hook' => 'NO', 'mailbox_struct_hook' => 'NO', 'alias_struct_hook' => 'NO', 'logging' => false]);
        class CentroNewDomain extends DomainHandler { protected function storemore() { return true; } }
        class CentroNewMailbox extends MailboxHandler { protected function storemore() { return true; } }
        if ($input['action'] === 'domain') {
            $handler = new CentroNewDomain(1);
            $values = ['description' => 'SMTP sito', 'active' => 1, 'backupmx' => 0, 'default_aliases' => 0];
            $id = $domain;
        } else {
            $password = $input['password'] ?? '';
            if (!is_string($password) || !preg_match('/^[a-zA-Z0-9_.-]{24}$/D', $password)) throw new RuntimeException('password');
            $handler = new CentroNewMailbox(1);
            $values = ['password' => $password, 'password2' => $password, 'name' => 'SMTP sito', 'active' => 1, 'welcome_mail' => 0, 'local_part' => $local, 'domain' => $domain];
            $id = $email;
        }
        if (!$handler->init($id) || !$handler->set($values) || !$handler->store()) throw new RuntimeException('creation failed');
        $output = ['ok' => true, 'created' => $input['action']];
    }
    ob_end_clean(); echo json_encode($output)."\n";
} catch (Throwable $e) {
    while (ob_get_level()) ob_end_clean();
    echo '{"ok":false,"error":"account_check_or_creation_failed"}'; exit(1);
}
