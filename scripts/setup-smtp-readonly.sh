#!/bin/bash
set -euo pipefail
[[ "$EUID" -eq 0 ]] || { echo 'Eseguire come root sul server SMTP.'; exit 1; }
SOURCE=$(cd -- "$(dirname -- "$0")" && pwd)
USER_NAME=centro_smtp_reader
HOME_DIR=/var/lib/centro-smtp-reader
[[ -f /etc/opendkim/KeyTable && -f /var/www/html/postfixadmin-bo/config.local.php ]] || { echo 'Server SMTP atteso non riconosciuto.'; exit 1; }
[[ -f "$SOURCE/centro-smtp-reader.pub" ]] || { echo 'Chiave pubblica mancante.'; exit 1; }
/usr/bin/ssh-keygen -lf "$SOURCE/centro-smtp-reader.pub"
[[ $(wc -l < "$SOURCE/centro-smtp-reader.pub") -eq 1 ]] || exit 1
read -r TYPE KEY COMMENT < "$SOURCE/centro-smtp-reader.pub"
[[ "$TYPE" == ssh-ed25519 && "$KEY" =~ ^[A-Za-z0-9+/=]+$ ]] || exit 1
/usr/bin/php -l "$SOURCE/smtp-read-inventory.php"
command -v visudo >/dev/null
command -v timeout >/dev/null
if id "$USER_NAME" >/dev/null 2>&1; then
    [[ $(getent passwd "$USER_NAME" | cut -d: -f6) == "$HOME_DIR" ]] || { echo 'Utente esistente non compatibile.'; exit 1; }
else
    useradd --system --no-create-home --home-dir "$HOME_DIR" --shell /bin/sh "$USER_NAME"
fi
for path in "$HOME_DIR" "$HOME_DIR/.ssh" "$HOME_DIR/.ssh/authorized_keys" /usr/local/lib/centro-smtp-read /usr/local/lib/centro-smtp-read/inventory.php /usr/local/sbin/centro-smtp-read /etc/sudoers.d/centro-smtp-read; do
    [[ ! -L "$path" ]] || { echo 'Percorso simbolico non consentito.'; exit 1; }
done
install -d -o root -g root -m 755 "$HOME_DIR" "$HOME_DIR/.ssh" /usr/local/lib/centro-smtp-read
install -o root -g root -m 644 "$SOURCE/smtp-read-inventory.php" /usr/local/lib/centro-smtp-read/inventory.php
install -o root -g root -m 755 "$SOURCE/centro-smtp-read" /usr/local/sbin/centro-smtp-read
TMP=$(mktemp)
trap 'rm -f "$TMP"' EXIT
printf '%s\n' 'centro_smtp_reader ALL=(root) NOPASSWD: /usr/local/sbin/centro-smtp-read ""' > "$TMP"
visudo -cf "$TMP"
install -o root -g root -m 440 "$TMP" /etc/sudoers.d/centro-smtp-read
printf 'restrict,from="5.9.54.220",command="/usr/bin/sudo -n /usr/local/sbin/centro-smtp-read" %s %s centro-smtp-reader\n' "$TYPE" "$KEY" > "$TMP"
install -o root -g root -m 644 "$TMP" "$HOME_DIR/.ssh/authorized_keys"
echo 'Accesso di lettura installato. Nessuna query eseguita, nessuna casella o configurazione mail modificata. Nessun servizio riavviato.'
