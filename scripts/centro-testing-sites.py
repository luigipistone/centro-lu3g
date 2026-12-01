#!/usr/bin/python3 -I
"""Root-owned, fixed-scope deletion helper. No application code is executed as root."""
import fcntl
import hashlib
import json
import os
from pathlib import Path
import re
import shutil
import stat
import subprocess
import sys
import time

BASE = Path('/var/www/vhosts/lu3g.com/testing.lu3g.com')
VHOSTS = Path('/var/www/vhosts')
QUARANTINE = Path('/var/www/vhosts/.centro-testing-quarantine')
BACKUPS = Path('/var/backups/centro-testing-sites')
PHP = '/opt/plesk/php/8.3/bin/php'
PLESK = '/usr/sbin/plesk'
PARSER = '/usr/local/lib/centro-testing-sites/TestingSiteInventory.php'
PSA_SHADOW = Path('/etc/psa/.psa.shadow')
LOCAL_HOSTS = ('localhost', '127.0.0.1', 'localhost:3306', '127.0.0.1:3306')


class Blocked(Exception):
    pass


def command(args, **kwargs):
    try:
        return subprocess.run(args, check=True, stderr=subprocess.DEVNULL, timeout=3300, **kwargs)
    except (subprocess.SubprocessError, OSError):
        raise Blocked('Comando server non riuscito; nessun tentativo automatico.') from None


def sql(query):
    return command([PLESK, 'db', '-Ne', query], stdout=subprocess.PIPE).stdout.decode().strip()


def identity(path):
    s = path.stat()
    return hashlib.sha256((path / 'wp-config.php').read_bytes() + b'\0' + f'{s.st_dev}:{s.st_ino}'.encode()).hexdigest()


def database_objects(database):
    query = (
        f"SELECT JSON_ARRAY(TABLE_TYPE, HEX(TABLE_NAME)) FROM information_schema.TABLES WHERE TABLE_SCHEMA='{database}'"
        f" UNION ALL SELECT JSON_ARRAY(ROUTINE_TYPE, HEX(ROUTINE_NAME)) FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA='{database}'"
        f" UNION ALL SELECT JSON_ARRAY('EVENT', HEX(EVENT_NAME)) FROM information_schema.EVENTS WHERE EVENT_SCHEMA='{database}'"
        f" UNION ALL SELECT JSON_ARRAY('TRIGGER', HEX(TRIGGER_NAME)) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA='{database}'"
    )
    return [json.loads(line) for line in sql(query).splitlines() if line]


def empty_database(database):
    objects = database_objects(database)
    types = {'BASE TABLE': 'TABLE', 'VIEW': 'VIEW', 'PROCEDURE': 'PROCEDURE', 'FUNCTION': 'FUNCTION', 'EVENT': 'EVENT', 'TRIGGER': 'TRIGGER', 'SEQUENCE': 'SEQUENCE'}
    statements = ['SET FOREIGN_KEY_CHECKS=0']
    # Drop events and triggers before tables; keep the schema and all grants intact.
    order = {'EVENT': 0, 'TRIGGER': 1, 'VIEW': 2}
    for kind, encoded in sorted(objects, key=lambda item: order.get(item[0], 3)):
        if kind not in types:
            raise Blocked('Tipo di oggetto database non supportato: verifica manuale necessaria.')
        name = bytes.fromhex(encoded).decode('utf-8').replace('`', '``')
        statements.append(f'DROP {types[kind]} `{database}`.`{name}`')
    statements.append('SET FOREIGN_KEY_CHECKS=1')
    sql(';'.join(statements))
    if sql(f"SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME='{database}'") != database or database_objects(database):
        raise Blocked('Database non confermato vuoto e conservato: verifica manuale necessaria.')


def config(path):
    if path.is_symlink() or not path.is_file() or path.stat().st_size > 1048576:
        raise Blocked('Configurazione non regolare: controllo manuale necessario.')
    code = ('require ' + json.dumps(PARSER) + '; try { echo json_encode((new \\App\\Services\\TestingSiteInventory)->parse(stream_get_contents(STDIN)), JSON_THROW_ON_ERROR); } catch (Throwable $e) { exit(2); }')
    try:
        result = command([PHP, '-r', code], input=path.read_bytes(), stdout=subprocess.PIPE)
        return json.loads(result.stdout)
    except (ValueError, Blocked):
        raise Blocked('Un wp-config non è interpretabile in sicurezza; verifica manuale necessaria.') from None


def validate_request(folder, database, fingerprint, request_id):
    if not re.fullmatch(r'[a-zA-Z0-9][a-zA-Z0-9_-]{0,79}', folder) or folder.lower() in ('uploads', 'httpdocs', 'httpsdocs', 'logs', 'cgi-bin'):
        raise Blocked('Cartella non consentita.')
    if not re.fullmatch(r'[a-zA-Z0-9_][a-zA-Z0-9_-]{0,63}', database) or database.lower() in ('mysql', 'psa', 'sys', 'information_schema', 'performance_schema'):
        raise Blocked('Database non consentito.')
    if not re.fullmatch(r'[a-f0-9]{64}', fingerprint) or not re.fullmatch(r'[a-f0-9-]{36}', request_id):
        raise Blocked('Identificativo non valido.')


def validate_target(folder, database, fingerprint):
    path = BASE / folder
    if BASE.resolve() != BASE or path.is_symlink() or not path.is_dir() or path.resolve().parent != BASE:
        raise Blocked('Percorso del sito non valido.')
    if identity(path) != fingerprint:
        raise Blocked('Il sito è cambiato dopo la conferma. Aggiorna l’elenco.')
    cfg = config(path / 'wp-config.php')
    if cfg['DB_NAME'] != database or cfg['DB_HOST'] not in LOCAL_HOSTS:
        raise Blocked('Associazione al database non confermata.')
    # Plesk's domain mapping must also belong to this subscription.
    mapping = sql("SELECT d.name FROM data_bases b JOIN domains d ON d.id=b.dom_id WHERE b.name='" + database + "'")
    if mapping not in ('lu3g.com', 'testing.lu3g.com'):
        raise Blocked('Database non associato alla sottoscrizione LU3G o nome ambiguo.')
    prefix = cfg['prefix']
    expected = 'https://testing.lu3g.com/' + folder
    values = sql(f"SELECT option_value FROM `{database}`.`{prefix}options` WHERE option_name IN ('siteurl','home')").splitlines()
    if len(values) != 2 or any(value.rstrip('/') != expected for value in values):
        raise Blocked('Gli indirizzi WordPress non corrispondono alla cartella.')
    tables = sql(f"SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA='{database}'").splitlines()
    if not {prefix + name for name in ('options', 'posts', 'users')}.issubset(set(tables)) or any(not table.startswith(prefix) for table in tables):
        raise Blocked('Tabelle estranee o struttura WordPress incompleta: database protetto.')
    if any(re.match(re.escape(prefix) + r'\d+_options$', table) for table in tables):
        raise Blocked('Installazione multisito: eliminazione automatica non consentita.')
    return path


def check_references(target_config, database):
    def failed(error):
        raise Blocked('Scansione degli altri siti incompleta: eliminazione bloccata.')
    for root, dirs, files in os.walk(VHOSTS, followlinks=False, onerror=failed):
        # The private quarantine is controlled exclusively by this helper.
        dirs[:] = [name for name in dirs if Path(root) / name != QUARANTINE]
        for name in list(dirs):
            if (Path(root) / name).is_symlink():
                # Do not silently skip an installation accessible through an alias.
                if (Path(root) / name / 'wp-config.php').exists():
                    raise Blocked('Installazione con collegamento simbolico: verifica dei riferimenti necessaria.')
        if 'wp-config.php' not in files:
            continue
        candidate = Path(root) / 'wp-config.php'
        if candidate == target_config:
            continue
        other = config(candidate)
        if other['DB_NAME'] == database:
            raise Blocked('Database referenziato da un altro wp-config: eliminazione bloccata.')


def check_tree(path):
    device = path.stat().st_dev
    total = 0
    def failed(error):
        raise Blocked('Cartella non interamente leggibile.')
    for root, dirs, files in os.walk(path, followlinks=False, onerror=failed):
        for name in dirs + files:
            item = Path(root) / name
            s = item.lstat()
            if s.st_dev != device or stat.S_ISLNK(s.st_mode) or not (stat.S_ISDIR(s.st_mode) or stat.S_ISREG(s.st_mode)):
                raise Blocked('Link, mount o file speciali nella cartella: controllo manuale necessario.')
            if stat.S_ISREG(s.st_mode):
                if s.st_nlink != 1:
                    raise Blocked('File condiviso tramite hard link: controllo manuale necessario.')
                total += s.st_size
    return total


def tree_state(path):
    entries = []
    for root, dirs, files in os.walk(path, followlinks=False):
        for name in sorted(dirs + files):
            item = Path(root) / name
            s = item.lstat()
            entries.append((str(item.relative_to(path)), s.st_ino, s.st_size, s.st_mtime_ns, s.st_ctime_ns))
    return sorted(entries)


def digest(path):
    h = hashlib.sha256()
    with path.open('rb') as stream:
        for block in iter(lambda: stream.read(1024 * 1024), b''):
            h.update(block)
    return h.hexdigest()


def write_result(directory, result):
    temp = directory / 'result.tmp'
    with temp.open('w') as stream:
        json.dump(result, stream, ensure_ascii=False)
        stream.flush()
        os.fsync(stream.fileno())
    temp.replace(directory / 'result.json')


def delete_site(folder, database, fingerprint, request_id):
    validate_request(folder, database, fingerprint, request_id)
    output = BACKUPS / request_id
    if output.exists():
        raise Blocked('Richiesta già eseguita o interrotta: controllare lo storico, senza ripeterla.')
    output.mkdir(mode=0o700)
    result = {'status': 'running', 'message': 'Verifiche e backup in corso.', 'backup_reference': None}
    write_result(output, result)
    moved = False
    deletion_attempted = False
    site = BASE / folder
    quarantine = QUARANTINE / request_id
    held = quarantine / 'site'
    try:
        site = validate_target(folder, database, fingerprint)
        check_references(site / 'wp-config.php', database)
        size = check_tree(site)
        database_size = int(sql(f"SELECT COALESCE(SUM(DATA_LENGTH+INDEX_LENGTH),0) FROM information_schema.TABLES WHERE TABLE_SCHEMA='{database}'"))
        if shutil.disk_usage(BACKUPS).free < (size + database_size) * 3 + 1024 ** 3:
            raise Blocked('Spazio insufficiente per un backup sicuro.')
        if site.stat().st_dev != QUARANTINE.stat().st_dev:
            raise Blocked('Quarantena e sito devono essere sullo stesso filesystem.')
        quarantine.mkdir(mode=0o700)
        # Removing the public pathname prevents new web requests while backing up.
        site.rename(held)
        moved = True
        if identity(held) != fingerprint:
            raise Blocked('La configurazione del sito è cambiata durante l’operazione.')
        check_tree(held)
        before_backup = tree_state(held)
        command(['/usr/bin/tar', '-czf', str(output / 'files.tar.gz'), '-C', str(quarantine), 'site'], stdout=subprocess.DEVNULL)
        command(['/usr/bin/tar', '-tzf', str(output / 'files.tar.gz')], stdout=subprocess.DEVNULL)
        env = {'PATH': '/usr/sbin:/usr/bin:/sbin:/bin', 'MYSQL_PWD': PSA_SHADOW.read_text().strip()}
        with (output / 'database.sql').open('wb') as stream:
            command(['/usr/bin/mysqldump', '--no-defaults', '--user=admin', '--host=localhost', '--lock-tables', '--quick', '--hex-blob', '--routines', '--events', '--triggers', '--databases', database], stdout=stream, env=env)
            stream.flush()
            os.fsync(stream.fileno())
        if (output / 'database.sql').stat().st_size < 100:
            raise Blocked('Backup database vuoto.')
        manifest = {'folder': folder, 'database': database, 'created_at': int(time.time()), 'files_sha256': digest(output / 'files.tar.gz'), 'database_sha256': digest(output / 'database.sql')}
        (output / 'manifest.json').write_text(json.dumps(manifest))
        result['backup_reference'] = request_id
        if tree_state(held) != before_backup:
            raise Blocked('File modificati durante il backup: eliminazione bloccata.')
        if identity(held) != fingerprint:
            raise Blocked('Configurazione modificata: eliminazione bloccata.')
        check_references(held / 'wp-config.php', database)
        deletion_attempted = True
        empty_database(database)
        if not shutil.rmtree.avoids_symlink_attacks:
            raise Blocked('Rimozione cartella sicura non disponibile.')
        shutil.rmtree(held)
        quarantine.rmdir()
        result.update(status='complete', message='Cartella eliminata e database svuotato. Database, utente e credenziali conservati. Backup conservato.')
    except Exception as error:
        restored = not moved
        if moved and not deletion_attempted and not site.exists():
            try:
                held.rename(site)
                quarantine.rmdir()
                restored = True
            except OSError:
                pass
        message = str(error) if isinstance(error, Blocked) else 'Errore server durante l’operazione.'
        result.update(status='failed' if restored and not deletion_attempted else 'partial', message=message + (' Sito originale conservato.' if restored and not deletion_attempted else ' Non ripetere: verificare backup e quarantena con il superadmin.'))
    try:
        write_result(output, result)
    except OSError:
        result.update(status='partial', message='Impossibile registrare l’esito sul server. Verificare backup, quarantena e database prima di altre operazioni.')
    return result


def main(args):
    if os.geteuid() != 0:
        raise Blocked('Autorizzazione server mancante.')
    os.umask(0o077)
    if args == ['status']:
        return {'ready': all(path.is_dir() and not path.is_symlink() and path.stat().st_uid == 0 and stat.S_IMODE(path.stat().st_mode) == 0o700 for path in (BACKUPS, QUARANTINE)) and Path(PARSER).is_file() and Path('/etc/psa/.psa.shadow').is_file(), 'version': 2}
    if len(args) == 2 and args[0] == 'result' and re.fullmatch(r'[a-f0-9-]{36}', args[1]):
        path = BACKUPS / args[1] / 'result.json'
        return json.loads(path.read_text()) if path.exists() else {'status': 'unknown'}
    if len(args) != 5 or args[0] != 'clear-site':
        raise Blocked('Comando non consentito.')
    with open('/var/lock/centro-wordpress-provision.lock', 'a') as lock:
        try:
            fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
        except BlockingIOError:
            raise Blocked('Altra operazione sui siti in corso. Riprovare più tardi.') from None
        return delete_site(*args[1:])


if __name__ == '__main__':
    try:
        print(json.dumps(main(sys.argv[1:]), ensure_ascii=False))
    except Exception as error:
        print(json.dumps({'status': 'failed', 'message': str(error) if isinstance(error, Blocked) else 'Servizio server non disponibile.'}, ensure_ascii=False))
        sys.exit(1)
