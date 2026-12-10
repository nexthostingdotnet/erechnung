#!/bin/bash
# SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
# SPDX-License-Identifier: AGPL-3.0-or-later
#
# Integrationstest Sperre über WebDAV gegen eine laufende Test-Nextcloud (als root in der WSL):
#   bash apps/erechnung/tests/sperre/webdav.sh [nextcloud-pfad] [url]     Vorgabe: /srv/nc-b http://localhost:8092
#
# - legt zwei Wegwerf-Nutzer mit zufälligem Passwort an (am Ende immer gelöscht, auch bei Fehlern)
# - A: Rechnungen/2026/Q1/r1.xml, die Datei wird direkt in der Datenbank gesperrt (tests/sperre/sperre.php;
#   ohne Plus setzt die App keine Sperren, bestehende wirken aber immer)
# - erwartet 403 (bzw. 500 beim Umbenennen im selben Ordner) und unveränderte Datei für: Datei löschen, Ordner darüber umbenennen, verschieben, löschen, in eine Freigabe verschieben;
#   als B in der empfangenen Freigabe (Jail-Pfad): Ordner umbenennen, hinaus verschieben, löschen
# - Gegenprobe: ein Ordner ohne gesperrte Dateien lässt sich verschieben (201)
# Voraussetzung: App erechnung eingespielt und aktiv, files_sharing aktiv.
set -euo pipefail
NC=${1:-/srv/nc-b}
URL=${2:-http://localhost:8092}
HIER=$(cd "$(dirname "$0")" && pwd)
[ "$(id -u)" = 0 ] || { echo "nur als root" >&2; exit 1; }
[ -f "$NC/occ" ] || { echo "keine Nextcloud unter $NC" >&2; exit 1; }

occ() { sudo -u nc php "$NC/occ" "$@"; }
T=$(mktemp -d)
chmod 755 "$T"
install -o nc -g nc -m 644 "$HIER/sperre.php" "$T/sperre.php"
sperre() { sudo -u nc php "$T/sperre.php" "$NC" "$@"; }

ZUF=$(openssl rand -hex 4)
A=erl-sperre-a-$ZUF
B=erl-sperre-b-$ZUF
GESPERRT=()
FEHLER=0

aufraeumen() {
	set +e
	for f in "${GESPERRT[@]}"; do sperre entsperren "$f" >/dev/null; done
	for u in "$A" "$B"; do occ user:delete "$u" >/dev/null 2>&1; done
	rm -rf "$T"
}
trap aufraeumen EXIT

nutzer() { # name -> legt an, schreibt Zugang in eine netrc-Datei (nie auf der Befehlszeile)
	local pw
	pw="$(openssl rand -base64 24 | tr -d '/+=')Aa1!"
	OC_PASS="$pw" sudo --preserve-env=OC_PASS -u nc php "$NC/occ" user:add --password-from-env "$1" >/dev/null
	local host
	host=$(echo "$URL" | sed -E 's#^https?://([^/:]+).*#\1#')
	umask 077
	printf 'machine %s login %s password %s\n' "$host" "$1" "$pw" > "$T/$1.netrc"
}

dav() { # nutzer methode pfad [ziel] -> HTTP-Code
	local u=$1 m=$2 p=$3 extra=()
	if [ $# -ge 4 ]; then extra=(-H "Destination: $URL/remote.php/dav/files/$u/$4"); fi
	curl -s -o /dev/null -w '%{http_code}' --netrc-file "$T/$u.netrc" -X "$m" "${extra[@]}" "$URL/remote.php/dav/files/$u/$p"
}

hoch() { # nutzer pfad inhalt
	curl -s -o /dev/null -w '%{http_code}' --netrc-file "$T/$1.netrc" -X PUT --data-binary "$3" "$URL/remote.php/dav/files/$1/$2"
}

fileid() { # nutzer pfad
	curl -s --netrc-file "$T/$1.netrc" -X PROPFIND -H 'Depth: 0' \
		--data '<?xml version="1.0"?><d:propfind xmlns:d="DAV:" xmlns:oc="http://owncloud.org/ns"><d:prop><oc:fileid/></d:prop></d:propfind>' \
		"$URL/remote.php/dav/files/$1/$2" | grep -o '<oc:fileid>[0-9]*' | grep -o '[0-9]*$'
}

teilen() { # von pfad an
	curl -s -o /dev/null -w '%{http_code}' --netrc-file "$T/$1.netrc" -H 'OCS-APIRequest: true' -X POST \
		--data-urlencode "path=$2" --data-urlencode shareType=0 --data-urlencode "shareWith=$3" --data-urlencode permissions=31 \
		"$URL/ocs/v2.php/apps/files_sharing/api/v1/shares"
}

erwarte() { # text erwartet ist
	if [ "$2" = "$3" ]; then
		printf 'ok     %-62s %s\n' "$1" "$3"
	else
		printf 'FEHLER %-62s erwartet %s, bekommen %s\n' "$1" "$2" "$3"
		FEHLER=$((FEHLER + 1))
	fi
}

# Verweigert = 403 (Nextcloud meldet ein verweigertes Umbenennen im selben Ordner als 500, Node::setName) und
# die gesperrte Datei liegt danach unverändert am alten Platz.
verweigert() { # text code [nutzer ziel]: ziel darf danach nicht existieren (keine liegengebliebene Kopie)
	local am kopie=
	am=$(fileid "$A" Rechnungen/2026/Q1/r1.xml || true)
	if [ $# -ge 4 ] && [ "$(dav "$3" PROPFIND "$4")" != 404 ]; then kopie=", Kopie unter $4"; fi
	if { [ "$2" = 403 ] || [ "$2" = 500 ]; } && [ "$am" = "$ID" ] && [ -z "$kopie" ]; then
		printf 'ok     %-62s %s\n' "$1" "$2"
	else
		printf 'FEHLER %-62s erwartet 403, bekommen %s%s\n' "$1" "$2" "$([ "$am" = "$ID" ] || echo ', Datei nicht mehr am Platz')$kopie"
		FEHLER=$((FEHLER + 1))
		# Zustand für die nächsten Fälle wiederherstellen ist nicht möglich: abbrechen
		exit 1
	fi
}

nutzer "$A"
nutzer "$B"
for p in Rechnungen Rechnungen/2026 Rechnungen/2026/Q1 Ziel Frei; do [ "$(dav "$A" MKCOL "$p")" = 201 ] || { echo "MKCOL $p fehlgeschlagen" >&2; exit 1; }; done
[ "$(hoch "$A" Rechnungen/2026/Q1/r1.xml '<Invoice/>')" = 201 ] || { echo "PUT fehlgeschlagen" >&2; exit 1; }
hoch "$A" Frei/x.txt 'frei' >/dev/null
for p in Geteilt Eigen; do dav "$B" MKCOL "$p" >/dev/null; done

ID=$(fileid "$A" Rechnungen/2026/Q1/r1.xml)
[ -n "$ID" ] || { echo "fileid fehlt" >&2; exit 1; }
sperre sperren "$ID"
GESPERRT+=("$ID")

[ "$(teilen "$A" /Rechnungen "$B")" = 200 ] || { echo "Freigabe A->B fehlgeschlagen" >&2; exit 1; }
[ "$(teilen "$B" /Geteilt "$A")" = 200 ] || { echo "Freigabe B->A fehlgeschlagen" >&2; exit 1; }

echo "--- Besitzer (eigener Speicher)"
verweigert 'A: gesperrte Datei löschen' "$(dav "$A" DELETE Rechnungen/2026/Q1/r1.xml)"
verweigert 'A: gesperrte Datei umbenennen' "$(dav "$A" MOVE Rechnungen/2026/Q1/r1.xml Rechnungen/2026/Q1/r2.xml)"
verweigert 'A: Ordner darüber umbenennen' "$(dav "$A" MOVE Rechnungen/2026 Rechnungen/2026-neu)"
verweigert 'A: Ordner darüber verschieben' "$(dav "$A" MOVE Rechnungen/2026 Ziel/2026)" "$A" Ziel/2026
verweigert 'A: oberster Ordner verschieben' "$(dav "$A" MOVE Rechnungen Ziel/Rechnungen)" "$A" Ziel/Rechnungen
verweigert 'A: Ordner darüber löschen' "$(dav "$A" DELETE Rechnungen/2026)"
echo "--- Empfänger (Freigabe = Jail-Pfad)"
verweigert 'B: gesperrte Datei löschen' "$(dav "$B" DELETE Rechnungen/2026/Q1/r1.xml)"
verweigert 'B: Ordner in der Freigabe umbenennen' "$(dav "$B" MOVE Rechnungen/2026 Rechnungen/2026-b)"
verweigert 'B: Ordner aus der Freigabe in eigenen Speicher verschieben' "$(dav "$B" MOVE Rechnungen/2026 Eigen/2026)" "$B" Eigen/2026
verweigert 'B: Unterordner aus der Freigabe verschieben' "$(dav "$B" MOVE Rechnungen/2026/Q1 Eigen/Q1)" "$B" Eigen/Q1
verweigert 'B: Ordner in der Freigabe löschen' "$(dav "$B" DELETE Rechnungen/2026)"
echo "--- Verschieben in eine Freigabe (anderer Speicher)"
verweigert 'A: Ordner in die Freigabe von B verschieben' "$(dav "$A" MOVE Rechnungen/2026 Geteilt/2026)" "$B" Geteilt/2026
verweigert 'A: gesperrte Datei in die Freigabe von B verschieben' "$(dav "$A" MOVE Rechnungen/2026/Q1/r1.xml Geteilt/r1.xml)" "$B" Geteilt/r1.xml
echo "--- Gegenprobe"
erwarte 'A: Ordner ohne Sperre verschieben' 201 "$(dav "$A" MOVE Frei Ziel/Frei)"
erwarte 'A: Ordner ohne Sperre in die Freigabe verschieben' 201 "$(dav "$A" MOVE Ziel/Frei Geteilt/Frei)"

if [ "$FEHLER" -gt 0 ]; then
	echo "$FEHLER Fehler"
	exit 1
fi
echo "alles grün"
