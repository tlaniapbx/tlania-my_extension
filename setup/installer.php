<?php
/*
 * Tlania PBX
 * Open Source IP Telephony and Unified Communications
 * https://github.com/tlaniapbx
 * Based on Issabel 5
 *
 * Modifications Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * Modified for Tlania: first modification 2026-11-15, last modification 2026-11-21.
 *
 * SPDX-FileCopyrightText: Copyright (c) 2006 Palosanto Solutions S. A.
 * SPDX-FileCopyrightText: The Initial Developer of the Original Code is PaloSanto Solutions
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-2.0-only
 */
/* vim: set expandtab tabstop=4 softtabstop=4 shiftwidth=4:
  Codificación: UTF-8
  +----------------------------------------------------------------------+
  | Issabel version 4.0                                                  |
  | http://www.issabel.org                                               |
  +----------------------------------------------------------------------+
  | Copyright (c) 2006 Palosanto Solutions S. A.                         |
  +----------------------------------------------------------------------+
  | The contents of this file are subject to the General Public License  |
  | (GPL) Version 2 (the "License"); you may not use this file except in |
  | compliance with the License. You may obtain a copy of the License at |
  | http://www.opensource.org/licenses/gpl-license.php                   |
  |                                                                      |
  | Software distributed under the License is distributed on an "AS IS"  |
  | basis, WITHOUT WARRANTY OF ANY KIND, either express or implied. See  |
  | the License for the specific language governing rights and           |
  | limitations under the License.                                       |
  +----------------------------------------------------------------------+
  | The Initial Developer of the Original Code is PaloSanto Solutions    |
  +----------------------------------------------------------------------+
*/

/*
 * Instalador del módulo tlania-my_extension. El %post del RPM lo ejecuta como
 * usuario asterisk (setsid -w runuser -u asterisk -- /usr/bin/php installer.php),
 * nunca como root: acl.db pertenece a asterisk. No ejecuta comandos de shell;
 * SQLite se accede mediante PDO.
 *
 * Concede la página de configuración "My Extension" (recurso myex_config) a todos los
 * grupos excepto administrator (id 1), incluidos los grupos personalizados, una sola vez.
 *
 * Uso: php installer.php [directorio de la base de datos, por defecto /var/www/db]
 * Estado de salida: 0 si tiene éxito (un acl.db ausente es solo un aviso), 1 en caso contrario.
 */

if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
    fwrite(STDERR, "installer.php must not run as root; run it as the asterisk user\n");
    exit(1);
}

$DataBaseRoot = (isset($argv[1]) && $argv[1] !== '') ? rtrim($argv[1], '/') : '/var/www/db';

try {
    grantMyExtension("$DataBaseRoot/acl.db");
} catch (Throwable $e) {
    fwrite(STDERR, "ERROR: acl.db: ".$e->getMessage()."\n");
    exit(1);
}
exit(0);

function grantMyExtension($aclDB)
{
    if (!file_exists($aclDB)) {
        echo "NOTICE: $aclDB not found, skipping My Extension permissions\n";
        return;
    }
    $db = new PDO("sqlite:$aclDB");
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $n = $db->exec(
        "INSERT INTO acl_group_permission (id_action, id_group, id_resource) ".
        "SELECT 1, g.id, r.id FROM acl_group g, acl_resource r ".
        "WHERE g.id <> 1 AND r.name = 'myex_config' ".
        "AND NOT EXISTS (SELECT 1 FROM acl_group_permission p ".
        "WHERE p.id_group = g.id AND p.id_resource = r.id)");
    if ($n > 0) echo "granted My Extension to $n user group(s)\n";
}
