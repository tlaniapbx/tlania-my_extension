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
 * Mi extensión › Ajustes › Desvíos: los tres campos de número medían 190 px fijos y el texto que
 * muestran sin número configurado («Escriba un número de teléfono aquí») se cortaba en
 * «Escriba un número de tel» (validación beta.1, MX-3).
 * Reglas:
 *   - Cada campo de número de desvío es al menos tan ancho, en caracteres (ch), como el texto
 *     en español que muestra, y no se sale de su columna (max-width: 100%).
 *   - Comportamiento previo: siguen siendo campos de texto opcionales con el mismo relleno.
 * Ejecuta createFieldForm() real de index.php con las traducciones de lang/es.lang.
 * Uso: php tests/forward_field_width_test.php   (exit 1 si alguna verificación falla)
 */
$repo = dirname(__DIR__);
$fails = 0;
function check($cond, $msg, $detail = '') {
    global $fails;
    echo ($cond ? 'PASS' : 'FAIL').": $msg".($cond || $detail === '' ? '' : " ($detail)")."\n";
    if (!$cond) $fails++;
}

$arrLangModule = array();
include "$repo/modules/myex_config/lang/es.lang";
$GLOBALS['es'] = $arrLangModule;
function _tr($s) { return isset($GLOBALS['es'][$s]) ? $GLOBALS['es'][$s] : $s; }

/* Define createFieldForm() de index.php sin ejecutar el resto del módulo. */
$tokens = token_get_all(file_get_contents("$repo/modules/myex_config/index.php"));
$src = NULL;
for ($i = 0, $n = count($tokens); $i < $n && is_null($src); $i++) {
    if (!is_array($tokens[$i]) || $tokens[$i][0] != T_FUNCTION) continue;
    if (!is_array($tokens[$i + 2]) || $tokens[$i + 2][1] !== 'createFieldForm') continue;
    $buf = ''; $depth = 0;
    for ($k = $i; $k < $n; $k++) {
        $t = $tokens[$k];
        $buf .= is_array($t) ? $t[1] : $t;
        if ($t === '{' || (is_array($t) && in_array($t[0], array(T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES)))) $depth++;
        elseif ($t === '}' && --$depth == 0) { $src = $buf; break; }
    }
}
check(!is_null($src), 'index.php defines createFieldForm()');
if (is_null($src)) exit(1);
eval($src);
$fields = createFieldForm();

$hint = _tr('Configure a phone number here...');
check($hint === 'Escriba un número de teléfono aquí', 'the Spanish hint text is the one shown on the page', $hint);
$need = mb_strlen($hint, 'UTF-8');

foreach (array('phone_number_CF', 'phone_number_CFU', 'phone_number_CFB') as $name) {
    $f = isset($fields[$name]) ? $fields[$name] : NULL;
    $style = is_array($f) && isset($f['INPUT_EXTRA_PARAM']['style']) ? $f['INPUT_EXTRA_PARAM']['style'] : '';
    $width = preg_match('/(?:^|;)\s*width\s*:\s*([0-9.]+)ch\b/', $style, $m) ? (float)$m[1] : 0;
    check($width >= $need, "$name is at least as wide as its $need-character hint", $style);
    check(preg_match('/max-width\s*:\s*100%/', $style) === 1, "$name does not grow past its column", $style);
    // Comportamiento previo
    check(is_array($f) && $f['INPUT_TYPE'] === 'TEXT' && $f['REQUIRED'] === 'no', "$name is still an optional text field");
    check(strpos($style, 'padding:6px 12px') !== FALSE, "$name keeps its padding", $style);
}

echo $fails === 0 ? "RESULT: all passed\n" : "RESULT: $fails failed\n";
exit($fails === 0 ? 0 : 1);
