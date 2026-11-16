<?php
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
 * issabel-my_extension module installer. The RPM %post runs it as the
 * asterisk user (setsid -w runuser -u asterisk -- /usr/bin/php installer.php),
 * never as root: acl.db belongs to asterisk. It runs no shell commands;
 * SQLite is accessed through PDO.
 *
 * It grants the "My Extension" settings page (resource myex_config) to every
 * group except administrator (id 1), custom groups included, once.
 *
 * Usage: php installer.php [database directory, default /var/www/db]
 * Exit status: 0 on success (a missing acl.db is only a notice), 1 otherwise.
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
