<?php

namespace App\Services;

use PDO;
use RuntimeException;
use Throwable;

class TestingSiteInventory
{
    public const ROOT = '/var/www/vhosts/lu3g.com/testing.lu3g.com';

    // Reference checks compare names only; they never connect to or alter another site's DB.
    public function parseDatabaseReference(string $source): array
    {
        $tokens = array_values(array_filter(token_get_all($source), fn ($t) => ! is_array($t) || ! in_array($t[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT])));
        $name = null;
        foreach ($tokens as $i => $token) {
            if (! is_array($token) || ! in_array($token[0], [T_STRING, T_NAME_FULLY_QUALIFIED])
                || strtolower(ltrim($token[1], '\\')) !== 'define'
                || ($tokens[$i + 1] ?? null) !== '(' || $this->literal($tokens[$i + 2] ?? null) !== 'DB_NAME') continue;
            $value = $this->literal($tokens[$i + 4] ?? null);
            if ($name !== null || ($tokens[$i + 3] ?? null) !== ',' || ($tokens[$i + 5] ?? null) !== ')' || $value === null || $value === '') {
                throw new RuntimeException('Nome database dinamico o ambiguo.');
            }
            $name = $value;
        }
        if ($name === null) throw new RuntimeException('Nome database non disponibile.');

        return ['DB_NAME' => $name];
    }

    // Read literal tokens only: never include or evaluate a site's configuration.
    public function parse(string $source): array
    {
        $tokens = array_values(array_filter(token_get_all($source), fn ($t) => ! is_array($t) || ! in_array($t[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT])));
        $values = [];
        foreach ($tokens as $i => $token) {
            if (is_array($token) && $token[0] === T_STRING && strtolower($token[1]) === 'define'
                && ($tokens[$i + 1] ?? null) === '(' && ($tokens[$i + 3] ?? null) === ',' && ($tokens[$i + 5] ?? null) === ')') {
                $key = $this->literal($tokens[$i + 2] ?? null);
                if (in_array($key, ['DB_NAME', 'DB_USER', 'DB_PASSWORD', 'DB_HOST'], true)) {
                    if (array_key_exists($key, $values)) throw new RuntimeException('Configurazione ambigua.');
                    $values[$key] = $this->literal($tokens[$i + 4] ?? null);
                }
            }
            if (is_array($token) && $token[0] === T_VARIABLE && $token[1] === '$table_prefix'
                && ($tokens[$i + 1] ?? null) === '=' && ($tokens[$i + 3] ?? null) === ';') {
                if (array_key_exists('prefix', $values)) throw new RuntimeException('Prefisso ambiguo.');
                $values['prefix'] = $this->literal($tokens[$i + 2] ?? null);
            }
        }
        foreach (['DB_NAME', 'DB_USER', 'DB_PASSWORD', 'DB_HOST', 'prefix'] as $key) {
            if (! isset($values[$key])) throw new RuntimeException('Configurazione dinamica o incompleta.');
        }
        if (! preg_match('/^[a-zA-Z0-9_]+$/D', $values['prefix']) || ! preg_match('/^[a-zA-Z0-9_-]+$/D', $values['DB_NAME'])) {
            throw new RuntimeException('Configurazione da verificare.');
        }

        return $values;
    }

    private function literal(mixed $token): ?string
    {
        if (! is_array($token) || $token[0] !== T_CONSTANT_ENCAPSED_STRING) return null;
        $quote = $token[1][0];
        $value = substr($token[1], 1, -1);
        return $quote === "'" ? str_replace(["\\'", "\\\\"], ["'", "\\"], $value) : stripcslashes($value);
    }

    public function scan(): array
    {
        if (! is_dir(self::ROOT) || ! is_readable(self::ROOT)) throw new RuntimeException('Cartella testing non accessibile dal server.');
        $rows = [];
        foreach (new \DirectoryIterator(self::ROOT) as $entry) {
            if ($entry->isDot() || ! $entry->isDir()) continue;
            $folder = $entry->getFilename();
            if (in_array(strtolower($folder), ['.well-known', 'well-known'], true)) continue;
            $path = $entry->getPathname();
            $row = ['folder' => $folder, 'database' => null, 'url' => 'https://testing.lu3g.com/'.rawurlencode($folder), 'status' => 'review', 'detail' => 'Verifica manuale necessaria'];
            if ($entry->isLink() || is_link($path.'/wp-config.php')) {
                $row['detail'] = 'Collegamento simbolico: escluso';
            } elseif (! is_file($path.'/wp-config.php')) {
                $row['status'] = 'excluded';
                $row['detail'] = 'Nessun wp-config.php';
            } else {
                try {
                    if (! is_readable($path.'/wp-config.php') || filesize($path.'/wp-config.php') > 1048576) throw new RuntimeException();
                    $config = $this->parse(file_get_contents($path.'/wp-config.php'));
                    $stat = stat($path);
                    $row['fingerprint'] = hash('sha256', file_get_contents($path.'/wp-config.php')."\0".$stat['dev'].':'.$stat['ino']);
                    $row['database'] = $config['DB_NAME'];
                    if (! in_array($config['DB_HOST'], ['localhost', '127.0.0.1', 'localhost:3306', '127.0.0.1:3306'], true)) throw new RuntimeException();
                    $pdo = new PDO('mysql:host=127.0.0.1;port=3306;dbname='.$config['DB_NAME'].';charset=utf8mb4', $config['DB_USER'], $config['DB_PASSWORD'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 2]);
                    $options = $pdo->query('SELECT option_name, option_value FROM `'.$config['prefix'].'options` WHERE option_name IN (\'siteurl\', \'home\')')->fetchAll(PDO::FETCH_KEY_PAIR);
                    $matches = count($options) === 2 && count(array_filter($options, fn ($url) => rtrim($url, '/') === 'https://testing.lu3g.com/'.$folder)) === 2;
                    $row['status'] = $matches ? 'verified' : 'review';
                    $row['detail'] = $matches ? 'Database e URL coerenti' : 'URL WordPress diverso dalla cartella';
                } catch (Throwable) {
                    // Never expose connection errors: they can contain credentials or server details.
                    $row['detail'] = 'Configurazione o database da verificare';
                }
            }
            $rows[] = $row;
        }
        $counts = array_count_values(array_filter(array_column($rows, 'database')));
        foreach ($rows as &$row) {
            if ($row['database'] && ($counts[$row['database']] ?? 0) > 1) {
                $row['status'] = 'review';
                $row['detail'] = 'Database condiviso da più cartelle';
            }
        }
        unset($row);
        usort($rows, fn ($a, $b) => strnatcasecmp($a['folder'], $b['folder']));
        return $rows;
    }
}
