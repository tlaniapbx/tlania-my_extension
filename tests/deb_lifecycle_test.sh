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
# tlania-my-extension instalado y su ciclo de vida de dpkg: la fase de
# tlania-framework creó las filas de menú y ejecutó setup/installer.php como asterisk (la página
# otorgada a los grupos distintos de administrator); remove retira las filas y conserva los datos de acl.db; una
# reinstalación ejecuta "update", nunca "install"; purge elimina el registro del módulo. Se ejecuta como root con
# el paquete construido en $TLANIA_DEB_DIR (.github/ci/asroot: la CI deb13 lo ejecuta después de instalar
# tlania-framework y tlania-config-helpers); tlaniapbx se sustituye por un paquete vacío
# cuando no está instalado; deja el paquete instalado de nuevo.
# Uso: TLANIA_DEB_DIR=<directorio con el .deb> bash tests/deb_lifecycle_test.sh
set -u
top=$(cd "$(dirname "$0")/.." && pwd)
pass=0; fail=0
ok()  { pass=$((pass + 1)); echo "PASS: $*"; }
bad() { fail=$((fail + 1)); echo "FAIL: $*"; }
check() { if eval "$2"; then ok "$1"; else bad "$1"; return 1; fi; }
finish() { echo "tests: pass=$pass fail=$fail"; [ "$fail" -eq 0 ]; exit $?; }

P=tlania-my-extension
STATE=/var/lib/tlania/modules; LOG=/var/log/tlania/module-sync.log;
[ "$(id -u)" = 0 ] || { bad "runs as root (.github/ci/asroot)"; finish; }
ver=$(dpkg-parsechangelog -l "$top/debian/changelog" -S Version)
deb=${TLANIA_DEB_DIR:-}/${P}_${ver}_all.deb
[ -f "$deb" ] || { bad "built package $deb (TLANIA_DEB_DIR)"; finish; }
T=$(mktemp -d)
# paquetes de sustitución para los paquetes de Tlania que esta prueba no ejercita (el procesamiento de módulos no los
# necesita): se instalan salvo que el paquete ya esté instalado; tlaniapbx depende (Depends) de tlania-asterisk,
# que el flujo deb13 no construye, por lo que el trabajo de CI no instala ninguno de los dos (.github/ci/noinstall)
stub() { # <package> <version>
    dpkg-query -W -f='${Status}' "$1" 2>/dev/null | grep -q 'ok installed' && return 0
    mkdir -p "$T/stub-$1/DEBIAN"
    printf 'Package: %s\nVersion: %s\nArchitecture: all\nMaintainer: test <test@localhost>\nDescription: stand-in for the lifecycle test of %s\n' \
        "$1" "$2" "$P" > "$T/stub-$1/DEBIAN/control"
    dpkg-deb --build "$T/stub-$1" "$T/$1_$2_all.deb" >/dev/null && dpkg -i "$T/$1_$2_all.deb" >/dev/null
}
stub tlaniapbx 2.12.0.27
[ "$(dpkg-query -W -f='${db:Status-Status}' $P 2>/dev/null)" = installed ] \
    || dpkg -i "$deb" > "$T/install.log" 2>&1 || { tail -20 "$T/install.log"; bad "install $deb"; finish; }
status() { dpkg-query -W -f='${db:Status-Status}' "$P" 2>/dev/null; }
cleanup() { [ "$(status)" = installed ] || dpkg -i "$deb" >/dev/null 2>&1; rm -rf "$T"; }
trap cleanup EXIT

# tlania-menuremove necesita las tablas de perfiles de tlania-system (no instalado aquí)
if [ -z "$(sqlite3 /var/www/db/acl.db "select name from sqlite_master where name='acl_user_profile'")" ]; then
    runuser -u asterisk -- sqlite3 /var/www/db/acl.db "CREATE TABLE IF NOT EXISTS acl_profile_properties (id_profile INTEGER NOT NULL,
        property VARCHAR(32) NOT NULL, value VARCHAR(256), PRIMARY KEY (id_profile, property));
        CREATE TABLE IF NOT EXISTS acl_user_profile (id_profile INTEGER NOT NULL, id_user INTEGER NOT NULL,
        id_resource INTEGER NOT NULL, profile VARCHAR(32) NOT NULL, PRIMARY KEY (id_profile));"
fi
menu() { sqlite3 /var/www/db/menu.db "select count(*) from menu where id='$1'"; }
lastlog() { grep " $P " "$LOG" | tail -1; }
ungranted() { sqlite3 /var/www/db/acl.db "select count(*) from acl_group g where g.id <> 1 and not exists (select 1 from acl_group_permission p join acl_resource r on r.id = p.id_resource where r.name = 'myex_config' and p.id_group = g.id)"; }
dupgrants() { sqlite3 /var/www/db/acl.db "select count(*) from (select 1 from acl_group_permission p join acl_resource r on r.id = p.id_resource where r.name = 'myex_config' group by p.id_group, p.id_action having count(*) > 1)"; }
groups() { sqlite3 /var/www/db/acl.db "select count(*) from acl_group where id <> 1"; }

# installed state
check "installed" '[ "$(status)" = installed ]'
check "menu rows my_extension and myex_config present after the framework pass" '[ "$(menu my_extension)" = 1 ] && [ "$(menu myex_config)" = 1 ]'
check "legacy menu id myextension absent (menu_obsolete)" '[ "$(menu myextension)" = 0 ]'
check "installer.php ran as asterisk: page granted to every non-administrator group" '[ "$(groups)" -gt 0 ] && [ "$(ungranted)" = 0 ]'
check "the pass logged the installer" 'lastlog | grep -q "$P install ok\|$P update ok"'
check "module record = installed version" '[ "$(cat "$STATE/$P.version")" = "$ver" ]'
check "tlania-module-sync --check exits 0" 'tlania-module-sync --check >/dev/null'
check "module files root-owned and not writable by the web user" '[ "$(stat -c "%U:%G %a" /var/www/html/modules/myex_config/index.php)" = "root:root 644" ]'

# una fila de menú heredada de construcciones antiguas: menu_obsolete la elimina en la siguiente aplicación
runuser -u asterisk -- sqlite3 /var/www/db/menu.db "insert into menu (id, IdParent, Link, Name, Type) values ('myextension', '', '', 'My Extension (old build)', 'module')"
check "seeded the legacy menu id myextension" '[ "$(menu myextension)" = 1 ]'

dpkg -r $P > "$T/out" 2>&1; rc=$?
check "remove: dpkg succeeds" '[ "$rc" = 0 ]'
check "remove: the pass logged removed" 'lastlog | grep -q "$P removed ok"'
check "remove: menu rows gone" '[ "$(menu my_extension)" = 0 ] && [ "$(menu myex_config)" = 0 ]'
check "remove: record kept with state removed" '[ -e "$STATE/$P.version" ] && [ -e "$STATE/$P.removed" ]'

dpkg -i "$deb" > "$T/out" 2>&1; rc=$?
check "reinstall after remove: dpkg succeeds" '[ "$rc" = 0 ]'
check "reinstall after remove: update, never install" 'lastlog | grep -q "$P update ok"'
check "reinstall after remove: menu rows back" '[ "$(menu myex_config)" = 1 ] && [ ! -e "$STATE/$P.removed" ]'
check "reinstall after remove: legacy id myextension deleted by menu_obsolete" '[ "$(menu myextension)" = 0 ]'
check "reinstall after remove: grants intact, none duplicated" '[ "$(ungranted)" = 0 ] && [ "$(dupgrants)" = 0 ]'

dpkg -i "$deb" > "$T/out" 2>&1
n=$(grep -c " $P " "$LOG")
dpkg -i "$deb" > "$T/out" 2>&1
check "reinstall of the same version runs no tool" '[ "$(grep -c " $P " "$LOG")" = "$n" ] || lastlog | grep -q "$P current"'

dpkg --purge $P > "$T/out" 2>&1; rc=$?
check "purge: dpkg succeeds" '[ "$rc" = 0 ]'
check "purge: record and request gone" '[ -z "$(ls "$STATE" | grep "^$P\.")" ]'
check "purge: menu rows gone" '[ "$(menu my_extension)" = 0 ] && [ "$(menu myex_config)" = 0 ]'
check "purge: nothing of the package left on disk" '[ ! -e /var/www/html/modules/myex_config ] && [ ! -e /usr/share/tlania/module_installer/$P ]'

dpkg -i "$deb" > "$T/out" 2>&1; rc=$?
check "install after purge: install action, menu rows present" '[ "$rc" = 0 ] && lastlog | grep -q "$P install ok" && [ "$(menu myex_config)" = 1 ]'
check "tlania-module-sync --check exits 0 at the end" 'tlania-module-sync --check >/dev/null'
finish
