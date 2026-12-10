#!/bin/bash
# SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
# SPDX-License-Identifier: AGPL-3.0-or-later
#
# Integrationstest Mail-Eingang gegen ein echtes Dovecot in der WSL (als root, in der Arbeitskopie):
#   bash apps/erechnung/tests/mail/dovecot.sh
#
# - installiert dovecot-imapd, falls es fehlt (ohne Autostart des Systemdienstes)
# - startet eine EIGENE Instanz unter /srv/nc-dev/er-dovecot (127.0.0.1-3, Port 8163 = STARTTLS, 8164 = TLS),
#   unabhängig von anderen Dovecot-Instanzen auf dem Rechner
# - erzeugt eine Test-CA mit einem gültigen Zertifikat (localhost, 127.0.0.1) und einem abgelaufenen (127.0.0.3);
#   127.0.0.2 liefert das gültige Zertifikat, das nicht auf diesen Namen lautet
# - führt tests/mail/DovecotTest.php aus (die Test-CA wird nur dort vertraut, über die Attrappe des
#   Nextcloud-Zertifikatsbündels; die App selbst prüft immer)
# - stoppt Dovecot am Ende immer wieder (auch bei Fehlern)
set -euo pipefail
APP=$(cd "$(dirname "$0")/../.." && pwd)
D=/srv/nc-dev/er-dovecot
[ "$(id -u)" = 0 ] || { echo "nur als root" >&2; exit 1; }

if ! command -v dovecot >/dev/null; then
	apt-get update -qq
	DEBIAN_FRONTEND=noninteractive apt-get install -y -qq dovecot-imapd >/dev/null
	systemctl disable --now dovecot >/dev/null 2>&1 || true
fi

stoppen() {
	if [ -f "$D/run/master.pid" ] && kill -0 "$(cat "$D/run/master.pid")" 2>/dev/null; then
		doveadm -c "$D/dovecot.conf" stop 2>/dev/null || kill "$(cat "$D/run/master.pid")" 2>/dev/null || true
		for _ in 1 2 3 4 5 6 7 8 9 10; do
			kill -0 "$(cat "$D/run/master.pid" 2>/dev/null)" 2>/dev/null || break
			sleep 0.5
		done
	fi
}
trap stoppen EXIT
stoppen

rm -rf "$D"
install -d -m 755 "$D" "$D/run" "$D/state"
install -d -o mail -g mail -m 700 "$D/mail"
cd "$D"

# Test-CA und Zertifikate
openssl req -x509 -newkey rsa:2048 -nodes -days 30 -subj "/CN=ERechnung Test-CA" -keyout ca.key -out ca.crt \
	-addext basicConstraints=critical,CA:TRUE -addext keyUsage=critical,keyCertSign,cRLSign 2>/dev/null
openssl req -newkey rsa:2048 -nodes -subj "/CN=localhost" -keyout gut.key -out gut.csr 2>/dev/null
printf 'subjectAltName=DNS:localhost,IP:127.0.0.1\nextendedKeyUsage=serverAuth\n' > gut.ext
openssl x509 -req -in gut.csr -CA ca.crt -CAkey ca.key -CAcreateserial -days 30 -out gut.crt -extfile gut.ext 2>/dev/null
openssl req -newkey rsa:2048 -nodes -subj "/CN=127.0.0.3" -keyout alt.key -out alt.csr 2>/dev/null
install -d ca
: > ca/index.txt
echo 1000 > ca/serial
cat > ca.cnf <<EOF
[ ca ]
default_ca = test
[ test ]
dir = $D/ca
database = $D/ca/index.txt
new_certs_dir = $D/ca
serial = $D/ca/serial
default_md = sha256
policy = regel
[ regel ]
commonName = supplied
[ ext ]
subjectAltName = IP:127.0.0.3
extendedKeyUsage = serverAuth
EOF
openssl ca -batch -config ca.cnf -cert ca.crt -keyfile ca.key -in alt.csr -out alt.crt \
	-startdate 20240101000000Z -enddate 20240201000000Z -extensions ext -notext 2>/dev/null
chmod 600 ./*.key

# Testkonten (zufällige Passwörter; das zweite mit Zeichen, die als IMAP-Literal gehen müssen)
PW1=$(openssl rand -hex 12)
PW2="Pä\"ss \\wört$(openssl rand -hex 4)"
printf 'rechnung@firma.test:{PLAIN}%s\nsonder@firma.test:{PLAIN}%s\n' "$PW1" "$PW2" > passwd
chown root:dovecot passwd
chmod 640 passwd

cat > dovecot.conf <<EOF
base_dir = $D/run
state_dir = $D/state
log_path = $D/dovecot.log
protocols = imap
listen = 127.0.0.1, 127.0.0.2, 127.0.0.3
ssl = required
ssl_cert = <$D/gut.crt
ssl_key = <$D/gut.key
ssl_dh = </usr/share/dovecot/dh.pem
ssl_min_protocol = TLSv1.2
local 127.0.0.3 {
  ssl_cert = <$D/alt.crt
  ssl_key = <$D/alt.key
}
disable_plaintext_auth = yes
auth_mechanisms = plain login
first_valid_uid = 8
mail_location = maildir:~/Maildir
default_internal_user = dovecot
default_login_user = dovenull
passdb {
  driver = passwd-file
  args = scheme=PLAIN username_format=%u $D/passwd
}
userdb {
  driver = static
  args = uid=mail gid=mail home=$D/mail/%u
}
namespace inbox {
  inbox = yes
  separator = /
}
service imap-login {
  inet_listener imap {
    address = 127.0.0.1, 127.0.0.2, 127.0.0.3
    port = 8163
  }
  inet_listener imaps {
    address = 127.0.0.1, 127.0.0.2, 127.0.0.3
    port = 8164
    ssl = yes
  }
}
service auth {
  unix_listener auth-userdb {
    mode = 0600
    user = mail
  }
}
EOF
dovecot -c "$D/dovecot.conf"
for _ in 1 2 3 4 5 6 7 8 9 10; do
	(exec 3<>/dev/tcp/127.0.0.1/8164) 2>/dev/null && break
	sleep 0.5
done

cd "$APP"
set +e
ER_DOVECOT="$D" ER_PW1="$PW1" ER_PW2="$PW2" php -d memory_limit=1G vendor/bin/phpunit -c tests/phpunit.xml tests/mail/DovecotTest.php
rc=$?
set -e
stoppen
if [ -f "$D/run/master.pid" ] && kill -0 "$(cat "$D/run/master.pid")" 2>/dev/null; then
	echo "Dovecot läuft noch!" >&2
	rc=1
fi
systemctl is-enabled dovecot 2>/dev/null | grep -qx enabled && { echo "Dovecot-Systemdienst hat Autostart!" >&2; rc=1; }
exit $rc
