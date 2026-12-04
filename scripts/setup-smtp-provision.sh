#!/bin/bash
set -euo pipefail
[[ "$EUID" -eq 0 ]] || { echo 'Eseguire come root sul server SMTP.'; exit 1; }
SOURCE=$(cd -- "$(dirname -- "$0")" && pwd)
USER_NAME=centro_smtp_creator
HOME_DIR=/var/lib/centro-smtp-creator
[[ -f /etc/opendkim/KeyTable && -f /usr/local/lib/centro-smtp-read/inventory.php && -f /var/www/html/postfixadmin-bo/config.local.php ]] || exit 1
/usr/bin/php -l "$SOURCE/smtp-create-account.php"
/usr/bin/python3 -I -c 'import ast,sys; ast.parse(open(sys.argv[1]).read())' "$SOURCE/centro-smtp-provision.py"
/usr/bin/ssh-keygen -lf "$SOURCE/centro-smtp-creator.pub"
[[ $(wc -l < "$SOURCE/centro-smtp-creator.pub") -eq 1 ]] || exit 1
read -r TYPE KEY COMMENT < "$SOURCE/centro-smtp-creator.pub"
[[ "$TYPE" == ssh-ed25519 && "$KEY" =~ ^[A-Za-z0-9+/=]+$ ]] || exit 1
id www-data >/dev/null
id opendkim >/dev/null
for binary in /usr/sbin/runuser /usr/sbin/opendkim /usr/sbin/opendkim-genkey /usr/bin/timeout /bin/systemctl; do [[ -x "$binary" ]] || exit 1; done
for path in "$HOME_DIR" "$HOME_DIR/.ssh" "$HOME_DIR/.ssh/authorized_keys" /usr/local/lib/centro-smtp-provision /usr/local/lib/centro-smtp-provision/account.php /usr/local/lib/centro-smtp-provision/provision.py /usr/local/sbin/centro-smtp-create /etc/sudoers.d/centro-smtp-create /var/lib/centro-smtp-provision; do
    [[ ! -L "$path" ]] || { echo 'Percorso simbolico non consentito.'; exit 1; }
done
TMP=$(mktemp)
trap 'rm -f "$TMP"' EXIT
printf '%s\n' 'centro_smtp_creator ALL=(root) NOPASSWD: /usr/local/sbin/centro-smtp-create ""' > "$TMP"
visudo -cf "$TMP"
if id "$USER_NAME" >/dev/null 2>&1; then
    [[ $(getent passwd "$USER_NAME" | cut -d: -f6) == "$HOME_DIR" ]] || exit 1
else
    useradd --system --no-create-home --home-dir "$HOME_DIR" --shell /bin/sh "$USER_NAME"
fi
install -d -o root -g root -m 755 "$HOME_DIR" "$HOME_DIR/.ssh" /usr/local/lib/centro-smtp-provision
install -d -o root -g root -m 700 /var/lib/centro-smtp-provision
install -o root -g root -m 644 "$SOURCE/smtp-create-account.php" /usr/local/lib/centro-smtp-provision/account.php
install -o root -g root -m 600 "$SOURCE/centro-smtp-provision.py" /usr/local/lib/centro-smtp-provision/provision.py
install -o root -g root -m 755 "$SOURCE/centro-smtp-create" /usr/local/sbin/centro-smtp-create
install -o root -g root -m 440 "$TMP" /etc/sudoers.d/centro-smtp-create
printf 'restrict,from="5.9.54.220",command="/usr/bin/sudo -n /usr/local/sbin/centro-smtp-create" %s %s centro-smtp-creator\n' "$TYPE" "$KEY" > "$TMP"
install -o root -g root -m 644 "$TMP" "$HOME_DIR/.ssh/authorized_keys"
echo 'Accesso create-only installato. Nessun dominio, casella o DKIM creato. Nessuna configurazione mail modificata e nessun servizio ricaricato.'
