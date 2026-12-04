#!/usr/bin/python3
"""Constrained create-only API. No arbitrary commands, update or deletion operations."""
import fcntl
import hashlib
import json
import os
from pathlib import Path
import re
import secrets
import subprocess
import sys

STATE = Path('/var/lib/centro-smtp-provision')
BASE = Path('/etc/opendkim')
BRIDGE = '/usr/local/lib/centro-smtp-provision/account.php'
READER = '/usr/local/lib/centro-smtp-read/inventory.php'


def run(args, payload=None):
    p = subprocess.run(args, input=json.dumps(payload) if payload is not None else None, text=True, capture_output=True, timeout=25,
                       env={'PATH': '/usr/sbin:/usr/bin:/sbin:/bin'})
    if p.returncode:
        raise RuntimeError('command_failed')
    return p.stdout


def validate(request):
    if not isinstance(request, dict) or request.get('action') not in ('plan', 'create', 'result'):
        raise ValueError('invalid_request')
    if request['action'] == 'result':
        if set(request) != {'action', 'id'} or not re.fullmatch(r'[a-f0-9-]{36}', request.get('id', '')):
            raise ValueError('invalid_request')
        return
    if set(request) - {'action', 'domain', 'localPart', 'id', 'fingerprint', 'password'}:
        raise ValueError('invalid_request')
    if not isinstance(request.get('domain'), str) or len(request['domain']) > 253 or not re.fullmatch(r'(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}', request['domain']):
        raise ValueError('invalid_domain')
    if not isinstance(request.get('localPart'), str) or not re.fullmatch(r'[a-z0-9][a-z0-9._+-]{0,63}', request['localPart']):
        raise ValueError('invalid_mailbox')
    if request['action'] == 'create':
        if not re.fullmatch(r'[a-f0-9-]{36}', request.get('id', '')) or not re.fullmatch(r'[a-f0-9]{64}', request.get('fingerprint', '')) or not re.fullmatch(r'[a-zA-Z0-9_.-]{24}', request.get('password', '')):
            raise ValueError('invalid_confirmation')


def account(request, action):
    data = {k: request[k] for k in ('domain', 'localPart')}
    data['action'] = action
    if action == 'mailbox':
        data['password'] = request['password']
    result = json.loads(run(['/usr/sbin/runuser', '-u', 'www-data', '--', '/usr/bin/php', BRIDGE], data))
    if result.get('ok') is not True:
        raise RuntimeError('account_failed')
    return result


def digest(data):
    return hashlib.sha256(json.dumps(data, sort_keys=True).encode()).hexdigest()


def current_plan(request):
    db = account(request, 'inspect')['state']
    inventory = json.loads(run(['/usr/bin/php', READER], {k: request[k] for k in ('domain', 'localPart')}))
    dkim = inventory.get('dkim', {})
    if dkim.get('state') not in ('present', 'missing') or db['aliasDomain']['exists']:
        raise RuntimeError('conflict')
    if (db['domain']['exists'] and not db['domain']['active']) or (db['mailbox']['exists'] and not db['mailbox']['active']):
        raise RuntimeError('inactive_resource')
    if not db['mailbox']['exists'] and db['alias']['exists']:
        raise RuntimeError('alias_conflict')
    if db['mailbox']['exists'] and not db['domain']['exists']:
        raise RuntimeError('orphan_mailbox')
    # Never overwrite orphaned keys or infer that unregistered key material is safe to replace.
    keydir = BASE / 'keys' / request['domain']
    if BASE.is_symlink() or (BASE / 'keys').is_symlink() or not (BASE / 'keys').is_dir():
        raise RuntimeError('unsafe_key_directory')
    if dkim['state'] == 'missing' and os.path.lexists(keydir):
        raise RuntimeError('existing_key_directory')
    maps = {}
    for name in ('KeyTable', 'SigningTable'):
        path = BASE / name
        if path.is_symlink() or not path.is_file():
            raise RuntimeError('unsafe_map')
        maps[name] = hashlib.sha256(path.read_bytes()).hexdigest()
    actions = [kind for kind in ('domain', 'mailbox') if not db[kind]['exists']]
    if dkim['state'] == 'missing':
        actions.append('dkim')
    snapshot = {'domain': request['domain'], 'localPart': request['localPart'], 'db': db, 'dkim': dkim, 'maps': maps}
    return {'actions': actions, 'fingerprint': digest(snapshot), 'resources': db, 'dkim': dkim}


def save(path, data):
    temp = path.with_suffix('.tmp')
    with open(temp, 'w', encoding='utf8') as f:
        os.chmod(temp, 0o600)
        json.dump(data, f)
        f.flush(); os.fsync(f.fileno())
    os.replace(temp, path)
    fd = os.open(path.parent, os.O_RDONLY)
    try: os.fsync(fd)
    finally: os.close(fd)


def dkim_identity():
    pid = run(['/bin/systemctl', 'show', 'opendkim', '-p', 'MainPID', '--value']).strip()
    if not pid.isdigit() or int(pid) <= 1:
        raise RuntimeError('dkim_identity_unavailable')
    status = Path('/proc') / pid / 'status'
    return parse_dkim_identity(status.read_text())


def parse_dkim_identity(status):
    fields = dict(line.split(':', 1) for line in status.splitlines() if ':' in line)
    if fields.get('Name', '').strip() != 'opendkim':
        raise RuntimeError('unexpected_dkim_process')
    return int(fields['Uid'].split()[1]), int(fields['Gid'].split()[1])


def new_dkim(domain, receipt, persist):
    uid, gid = dkim_identity()
    keydir = BASE / 'keys' / domain
    if os.path.lexists(keydir):
        raise RuntimeError('existing_key_directory')
    originals = {name: (BASE / name).read_bytes() for name in ('KeyTable', 'SigningTable')}
    backup = STATE / (receipt['id'] + '-maps')
    backup.mkdir(mode=0o700)
    for name, value in originals.items():
        (backup / name).write_bytes(value)
    selector = 'c' + secrets.token_hex(6)
    os.mkdir(keydir, 0o750)  # Exclusive: never use exist_ok or overwrite an existing directory.
    receipt['dkimDirectoryCreated'] = True; persist()
    run(['/usr/sbin/opendkim-genkey', '-b', '2048', '-r', '-d', domain, '-s', selector, '-D', str(keydir)])
    os.chown(keydir, uid, gid)
    for suffix in ('private', 'txt'):
        path = keydir / (selector + '.' + suffix)
        if path.is_symlink() or not path.is_file():
            raise RuntimeError('key_generation_failed')
        os.chmod(path, 0o600 if suffix == 'private' else 0o644)
        os.chown(path, uid, gid)
    keyname = selector + '._domainkey.' + domain
    additions = {'KeyTable': keyname + ' ' + domain + ':' + selector + ':' + str(keydir / (selector + '.private')),
                 'SigningTable': domain + ' ' + keyname}
    public = (keydir / (selector + '.txt')).read_text()
    record = ''.join(re.findall(r'"([^"\n]*)"', public))
    if not record.startswith('v=DKIM1;') or 'p=' not in record:
        raise RuntimeError('invalid_public_record')
    receipt['dkimRecord'] = {'name': selector + '._domainkey', 'value': record}
    # Keep every existing byte. No automatic rollback may clobber concurrent manual edits.
    for name in originals:
        if (BASE / name).read_bytes() != originals[name]:
            raise RuntimeError('maps_changed')
    receipt['phase'] = 'dkim_maps'; persist()
    for name, line in additions.items():
        if (BASE / name).is_symlink() or (BASE / name).read_bytes() != originals[name]:
            raise RuntimeError('maps_changed')
        with open(BASE / name, 'ab') as f:
            f.write((b'' if originals[name].endswith(b'\n') or not originals[name] else b'\n') + line.encode() + b'\n')
            f.flush(); os.fsync(f.fileno())
    run(['/usr/sbin/opendkim', '-n', '-x', '/etc/opendkim.conf'])
    run(['/bin/systemctl', 'reload', 'opendkim'])
    run(['/bin/systemctl', 'is-active', '--quiet', 'opendkim'])


def dispatch(request):
    validate(request)
    if request['action'] == 'result':
        path = STATE / (request['id'] + '.json')
        if not path.is_file(): return {'status': 'unknown'}
        result = json.loads(path.read_text()); result.pop('requestHash', None)
        return result
    with open(STATE / 'lock', 'a') as lock:
        fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
        if request['action'] == 'plan': return {'status': 'ready', **current_plan(request)}
        path = STATE / (request['id'] + '.json')
        request_hash = digest(request)
        if path.exists():
            old = json.loads(path.read_text())
            if old['requestHash'] != request_hash: raise RuntimeError('id_conflict')
            old.pop('requestHash', None)
            return old  # Never replay an interrupted or completed creation.
        plan = current_plan(request)
        if plan['fingerprint'] != request['fingerprint']: raise RuntimeError('stale_plan')
        receipt = {'id': request['id'], 'requestHash': request_hash, 'status': 'running', 'created': [], 'phase': 'preflight'}
        persist = lambda: save(path, receipt)
        persist()
        try:
            if 'dkim' in plan['actions']:
                run(['/usr/sbin/opendkim', '-n', '-x', '/etc/opendkim.conf'])
                if run(['/bin/systemctl', 'show', 'opendkim', '-p', 'CanReload', '--value']).strip() != 'yes':
                    raise RuntimeError('reload_unavailable')
                run(['/bin/systemctl', 'is-active', '--quiet', 'opendkim'])
            for kind in ('domain', 'mailbox'):
                if kind not in plan['actions']: continue
                receipt['phase'] = kind; persist()
                fresh = account(request, 'inspect')['state']
                if fresh[kind]['exists']: raise RuntimeError('resource_changed')
                account(request, kind)
                after = account(request, 'inspect')['state']
                if not after[kind]['exists'] or not after[kind]['active']: raise RuntimeError('verification_failed')
                receipt['created'].append(kind); persist()
            if 'dkim' in plan['actions']:
                receipt['phase'] = 'dkim'; persist()
                # Check exact mappings again before touching the keys directory.
                fresh = json.loads(run(['/usr/bin/php', READER], {k: request[k] for k in ('domain', 'localPart')}))
                if fresh.get('dkim', {}).get('state') != 'missing': raise RuntimeError('dkim_changed')
                new_dkim(request['domain'], receipt, persist)
                receipt['created'].append('dkim'); persist()
            receipt['status'] = 'complete'; receipt['phase'] = 'complete'; persist()
        except Exception:
            receipt['status'] = 'needs_review'; persist()
        receipt.pop('requestHash', None)
        return receipt


if __name__ == '__main__':
    os.umask(0o077)
    try:
        raw = sys.stdin.buffer.read(4097)
        if len(raw) > 4096: raise ValueError('invalid_request')
        print(json.dumps(dispatch(json.loads(raw))))
    except Exception:
        print(json.dumps({'status': 'blocked', 'message': 'Operazione non eseguita: collegamento, conflitto o piano da verificare.'}))
        sys.exit(1)
