#!/usr/bin/env bash
set -euo pipefail
[[ "$EUID" -eq 0 ]] || { echo 'Eseguire come root.' >&2; exit 1; }
APP=/var/www/vhosts/lu3g.com/centro.lu3g.com
PHP=/opt/plesk/php/8.3/bin/php
HELPER=/usr/local/lib/centro-testing-sites
for path in /usr/local/lib/centro-testing-sites /var/backups/centro-testing-sites /var/www/vhosts/.centro-testing-quarantine; do
    [[ ! -L "$path" ]] || { echo 'Percorso non sicuro.' >&2; exit 1; }
done
"$PHP" -l "$APP/app/Services/TestingSiteInventory.php"
/usr/bin/python3 -c 'import ast,sys; ast.parse(open(sys.argv[1]).read())' "$APP/scripts/centro-testing-sites.py"
install -d -o root -g root -m 755 "$HELPER"
install -d -o root -g root -m 700 /var/backups/centro-testing-sites /var/www/vhosts/.centro-testing-quarantine
install -o root -g root -m 644 "$APP/app/Services/TestingSiteInventory.php" "$HELPER/TestingSiteInventory.php"
install -o root -g root -m 755 "$APP/scripts/centro-testing-sites.py" /usr/local/sbin/centro-testing-sites
TMP=$(mktemp)
trap 'rm -f "$TMP"' EXIT
printf '%s\n' 'lu3g_admin_giordano ALL=(root) NOPASSWD: /usr/local/sbin/centro-testing-sites *' > "$TMP"
/usr/sbin/visudo -cf "$TMP"
install -o root -g root -m 440 "$TMP" /etc/sudoers.d/centro-testing-sites
/usr/local/sbin/centro-testing-sites status
echo 'Servizio installato. Nessun sito eliminato. Le operazioni partono solo dopo conferma nel Centro.'
