<?php
/*
 * Tlania PBX
 * Open Source IP Telephony and Unified Communications
 * https://github.com/tlaniapbx
 * Based on Issabel 5
 *
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 2 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-2.0-or-later
 */
/*
 * Ortografía de los catálogos de Mi extensión.
 * A-13 (recorrido de alpha.6): las opciones de No Molestar y Llamada en Espera decían «Desabilitado»; lo
 * correcto es «Deshabilitado» (como ya se corrigió en Vacaciones, COR-003). Se revisan todos los catálogos
 * del módulo, no solo el español.
 *
 * Uso: php tests/spanish_spelling_test.php   (MYEXT_REPO=<copia> para probar otro árbol)
 * Termina con 1 cuando alguna verificación falla.
 */
error_reporting(E_ALL);
$repo = getenv('MYEXT_REPO') ? getenv('MYEXT_REPO') : dirname(__DIR__);
$fails = 0;
function check($cond, $msg) {
    global $fails;
    echo ($cond ? 'PASS' : 'FAIL').": $msg\n";
    if (!$cond) $fails++;
}
function catalog($file) {
    $arrLangModule = array();
    include $file;
    return $arrLangModule;
}

$es = catalog("$repo/modules/myex_config/lang/es.lang");
check(($es['Disable'] ?? '') === 'Deshabilitado', 'la opción «Disable» dice «Deshabilitado»');
check(($es['Enable'] ?? '') === 'Habilitado', 'la opción «Enable» sigue diciendo «Habilitado»');

foreach (glob("$repo/modules/*/lang/*.lang") as $file) {
    $bad = array_filter(catalog($file), function ($v) { return is_string($v) && preg_match('/desabilit/iu', $v); });
    check(count($bad) === 0, basename(dirname(dirname($file))).'/'.basename($file).': sin «Desabilitado»'
        .(count($bad) ? ' ('.implode(', ', array_keys($bad)).')' : ''));
}

echo $fails === 0 ? "RESULT: all passed\n" : "RESULT: $fails failed\n";
exit($fails === 0 ? 0 : 1);
