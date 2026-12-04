#!/usr/bin/python3
"""One-off repair of the two explicitly created test keys; no key regeneration."""
import importlib.util
import os
from pathlib import Path
import stat

if os.geteuid() != 0:
    raise SystemExit('Eseguire come root.')
spec = importlib.util.spec_from_file_location('provision', '/usr/local/lib/centro-smtp-provision/provision.py')
module = importlib.util.module_from_spec(spec)
spec.loader.exec_module(module)
uid, gid = module.dkim_identity()
paths = []
for domain, selector in [('bistrotdupellaud.it', 'c4e79ee190eed'), ('bistrotdupellaud.com', 'c0556b4d4c532')]:
    directory = Path('/etc/opendkim/keys') / domain
    for parent in directory.parents:
        if parent.is_symlink(): raise SystemExit('Percorso simbolico: intervento interrotto.')
    for path, is_directory in [(directory, True), (directory / (selector + '.private'), False), (directory / (selector + '.txt'), False)]:
        metadata = path.lstat()
        if stat.S_ISLNK(metadata.st_mode) or (not stat.S_ISDIR(metadata.st_mode) if is_directory else not stat.S_ISREG(metadata.st_mode)):
            raise SystemExit('Tipo file inatteso: intervento interrotto.')
        paths.append(path)
# Validate every path before applying any ownership changes. Preserve file contents and modes.
for path in paths:
    os.chown(path, uid, gid, follow_symlinks=False)
    print(str(path) + ': proprietario aggiornato a ' + str(uid) + ':' + str(gid))
print('Solo proprietari corretti. Nessuna chiave rigenerata, nessuna tabella modificata, nessun servizio riavviato.')
