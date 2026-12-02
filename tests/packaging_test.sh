#!/bin/bash
# Tlania PBX
# Open Source IP Telephony and Unified Communications
# https://github.com/tlaniapbx
# Based on Issabel 5
#
# Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
#
# This program is free software; you can redistribute it and/or modify
# it under the terms of the GNU General Public License as published by
# the Free Software Foundation; either version 2 of the License, or
# (at your option) any later version.
#
# This program is distributed in the hope that it will be useful,
# but WITHOUT ANY WARRANTY; without even the implied warranty of
# MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
# GNU General Public License for more details.
#
# SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
# SPDX-License-Identifier: GPL-2.0-or-later
# shellcheck disable=SC2016,SC2317,SC2034  # check() evalúa el texto de su condición más tarde, con eval (ahí se leen las variables)
# .deb construido de tlania-my-extension más verificaciones estáticas de las fuentes del módulo
# y de setup/installer.php. Las verificaciones del paquete leen el propio paquete con dpkg-deb (sin
# analizar el spec). Paquetes: $TLANIA_DEB_DIR (exportado por .github/ci/deb13.sh). Falla, nunca
# omite, cuando no está definido.
# Uso: TLANIA_DEB_DIR=<directorio con el .deb> bash tests/packaging_test.sh
set -u
top=$(cd "$(dirname "$0")/.." && pwd)
INSTALLER=$top/setup/installer.php
MODULE=$top/modules/myex_config
JS=$MODULE/themes/default/js/javascript.js
pass=0; fail=0
ok()  { pass=$((pass + 1)); echo "PASS: $*"; }
bad() { fail=$((fail + 1)); echo "FAIL: $*"; }
check() { if eval "$2" >/dev/null 2>&1; then ok "$1"; else bad "$1"; fi; }
finish() { echo "tests: pass=$pass fail=$fail"; [ "$fail" -eq 0 ]; exit $?; }
shell_calls() { grep -Eq '(^|[^a-zA-Z_>:])(exec|system|passthru|shell_exec|popen|proc_open)[[:space:]]*\(|`' "$1"; }

# --- menu.xml, installer.php y fuentes del módulo (independientes del paquete) -------------------
check "menu.xml: well-formed" 'php -r "exit(simplexml_load_file(\$argv[1]) === false ? 1 : 0);" "$top/menu.xml"'
check "menu.xml: declares myex_config under my_extension" 'grep -Eq "menuid=\"myex_config\"[^>]*parent=\"my_extension\"" "$top/menu.xml"'
check "installer: no shell execution functions" '! shell_calls "$INSTALLER"'
check "installer: no /tmp paths" '! grep -q /tmp "$INSTALLER"'
check "installer: refuses to run as root" 'grep -q "posix_geteuid() === 0" "$INSTALLER"'
check "installer: uses PDO" 'grep -q "new PDO(" "$INSTALLER"'
check "module: no PHP4-style constructors in the SOAP classes" \
    '! grep -Eq "function[[:space:]]+(core_MyExtension|SOAP_MyExtension)[[:space:]]*\(" "$MODULE/libs/core.class.php" "$MODULE/scenarios/SOAP_MyExtension.class.php"'
check "module: no global \$pDB in index.php" '! grep -Eq "global[[:space:]]+\\\$pDB\b" "$MODULE/index.php"'
check "js: QR request parameters are URL-encoded" 'grep -q "encodeURIComponent(template)" "$JS"'
check "js: asteriskip is URL-encoded" 'grep -q "encodeURIComponent(asteriskip)" "$JS"'
check "js: no hand-made HTML escaping in the QR URL" '! grep -q "replace(\"<\",\"&lt;\")" "$JS"'
while IFS= read -r f; do
    check "php -l ${f#"$top"/}" 'php -l "$f"'
done < <(find "$top/modules" "$top/setup" "$top/tests" -name '*.php' -o -name '*.lang' | sort)

# --- el paquete construido -------------------------------------------------------------------------
P=tlania-my-extension
[ -n "${TLANIA_DEB_DIR:-}" ] || { bad "TLANIA_DEB_DIR names the directory of the built packages"; finish; }
ver=$(dpkg-parsechangelog -l "$top/debian/changelog" -S Version 2>/dev/null)
deb=$TLANIA_DEB_DIR/${P}_${ver}_all.deb
[ -f "$deb" ] || { bad "built package $(basename "$deb") in $TLANIA_DEB_DIR"; finish; }
T=$(mktemp -d); trap 'rm -rf "$T"' EXIT
dpkg-deb -c "$deb" | awk '{ print $1, $2, $6 }' | sed 's| \./| /|' > "$T/list"
dpkg-deb -e "$deb" "$T/ctl"
has()   { awk '{ print $3 }' "$T/list" | grep -qx "$1"; }
field() { dpkg-deb -f "$deb" "$1"; }
inst=/usr/share/tlania/module_installer/$P

# campos de control
check "version continues the RPM line (5.0.0-6 -> 5.0.0.7 or later)" 'dpkg --compare-versions "$ver" ge 5.0.0.7'
check "changelog distribution trixie" '[ "$(dpkg-parsechangelog -l "$top/debian/changelog" -S Distribution)" = trixie ]'
check "source format 3.0 (native)" '[ "$(cat "$top/debian/source/format")" = "3.0 (native)" ]'
check "source name without underscore" '[ "$(dpkg-parsechangelog -l "$top/debian/changelog" -S Source)" = "$P" ]'
check "Architecture: all" '[ "$(field Architecture)" = all ]'
check "Section: web" '[ "$(field Section)" = web ]'
dep=$(field Depends)
for p in tlania-framework tlania-config-helpers tlaniapbx php-cli php8.4-cli php8.4-sqlite3; do
    check "Depends names $p" 'tr "," "\n" <<< "$dep" | grep -qE "^ *$p( |\$)"'
done
check "Depends: tlania-framework (>= 5.0.0.31) (corrected module trigger)" 'grep -q "tlania-framework (>= 5.0.0.31)" <<< "$dep"'
check "Depends: tlaniapbx (>= 2.12.0.27) (AGI_AsteriskManager)" 'grep -q "tlaniapbx (>= 2.12.0.27)" <<< "$dep"'
check "php8.4-soap only recommended (SOAP endpoint)" 'tr "," "\n" <<< "$(field Recommends)" | grep -qE "^ *php8.4-soap\$" && ! grep -q soap <<< "$dep"'

# contenido
check "installer directory without version: menu.xml, module.conf, setup/installer.php" \
    'has "$inst/menu.xml" && has "$inst/module.conf" && has "$inst/setup/installer.php"'
check "module files under /var/www/html/modules/myex_config" 'has /var/www/html/modules/myex_config/index.php'
check "package owns nothing else under /var/www/html" '! awk "{print \$3}" "$T/list" | grep -E "^/var/www/html/" | grep -vqE "^/var/www/html/(modules/?|modules/myex_config(/.*)?)?\$"'
modconf=$(dpkg-deb --fsys-tarfile "$deb" | tar -xO ".$inst/module.conf")
check "module.conf: menu_remove=my_extension" 'grep -qx "menu_remove=my_extension" <<< "$modconf"'
check "module.conf: menu_obsolete=myextension (id of old builds)" 'grep -qx "menu_obsolete=myextension" <<< "$modconf"'
check "module.conf: installer=always" 'grep -qx "installer=always" <<< "$modconf"'
check "module.conf: no database" 'grep -qx "db=" <<< "$modconf"'
check "R9: nothing under /usr/local, /tftpboot or /etc/init.d" '! awk "{print \$3}" "$T/list" | grep -qE "^/(usr/local|tftpboot|etc/init\.d)(/|$)"'
check "R7: every file root:root in the archive" '! awk "\$2 != \"root/root\"" "$T/list" | grep -q .'
check "no world-writable file" '! awk "\$1 ~ /^-.......w/" "$T/list" | grep -q .'
check "no executable file (PHP run by php-fpm or php, data files)" '! awk "\$1 ~ /^-..x/" "$T/list" | grep -q .'
check "no conffiles" '[ ! -s "$T/ctl/conffiles" ]'
check "no triggers file (a module never declares interest, R5)" '[ ! -e "$T/ctl/triggers" ]'

# scripts de mantenedor: solo la solicitud de purga de postrm
check "no postinst/prerm of its own (debhelper adds none either)" '[ ! -e "$T/ctl/postinst" ] && [ ! -e "$T/ctl/prerm" ]'
for s in preinst postinst prerm postrm; do
    [ -f "$T/ctl/$s" ] || continue
    check "$s: shellcheck -s sh clean" 'shellcheck -s sh "$T/ctl/$s"'
    check "$s: set -e" 'grep -qx "set -e" "$T/ctl/$s"'
    check "$s: never runs the menu/DB tools (R5)" '! grep -qE "tlania-(menumerge|menuremove|dbprocess)|installer\.php" "$T/ctl/$s"'
done
check "postrm purge files the purge request and activates the trigger" \
    'grep -q "$P.purge" "$T/ctl/postrm" && grep -q "dpkg-trigger --no-await /usr/share/tlania/module_installer" "$T/ctl/postrm"'
check "postrm handles every case of \$1 (R4)" 'grep -qE "remove\|upgrade\|failed-upgrade\|abort-install\|abort-upgrade\|disappear\)" "$T/ctl/postrm"'
finish
