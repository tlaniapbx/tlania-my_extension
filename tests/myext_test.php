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
 * Prueba de regresión del port del módulo my_extension (PHP 8.5, Asterisk 24,
 * paridad con tlaniaPBX, instalador del paquete EL10).
 *
 * Covered:
 *  - libs/paloSantoMyExtension.class.php: escrituras en astdb más los estados de dispositivo
 *    que establecen donotdisturb_set() / callforward_set_number() de tlaniaPBX
 *    (Custom:DND<ext>, Custom:DEVDND<dev>, Custom:CF<ext>, Custom:DEVCF<dev>),
 *    borrado de una clave ausente, fallo de conexión AMI.
 *  - libs/core.class.php + scenarios/SOAP_MyExtension.class.php: constructores
 *    de PHP 8, parámetros SOAP seguros ante nulos, búsqueda de extensión solo propia.
 *  - index.php: token CSRF, qrcode sin qr_batch, leyenda escapada, DSN.
 *  - setup/installer.php: concesión de ACL para los grupos no administradores.
 *
 * AGI_AsteriskManager se reemplaza por una simulación que registra cada llamada, las funciones
 * de index.php se extraen con token_get_all(), y las bibliotecas del framework
 * provienen de la copia del framework junto a este repositorio, por lo que no se necesita instalación de Tlania,
 * Asterisk ni de base de datos.
 *
 * Uso: php tests/myext_test.php
 *        MYEXT_REPO=<otra copia> php tests/myext_test.php   (probar otro árbol)
 *        MYEXT_FRAMEWORK=<directorio html del framework> php tests/myext_test.php
 * Imprime una línea PASS/FAIL por aserción; termina con 1 cuando alguna aserción falla.
 * Los archivos temporales viven en un directorio nuevo bajo el directorio temporal del sistema y se
 * eliminan al salir.
 */

error_reporting(E_ALL);
$php_messages = array();
set_error_handler(function ($errno, $errstr, $errfile, $errline) {
    if (!(error_reporting() & $errno)) return true;
    $GLOBALS['php_messages'][] = "$errstr at ".basename($errfile).":$errline";
    return true;
});

$repo = getenv('MYEXT_REPO') ? rtrim(getenv('MYEXT_REPO'), '/') : dirname(__DIR__);
$framework = getenv('MYEXT_FRAMEWORK')
    ? rtrim(getenv('MYEXT_FRAMEWORK'), '/')
    : dirname(dirname(__DIR__)).'/tlania-framework/framework/html';
$module = "$repo/modules/myex_config";

$failures = 0;
function check($name, $ok, $detail = '')
{
    global $failures;
    echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? "\n  $detail" : '')."\n";
    if (!$ok) $failures++;
}

/* Ejecuta un grupo de verificaciones; un error no capturado hace fallar el grupo, no la ejecución. */
function section($name, callable $fn)
{
    $GLOBALS['php_messages'] = array();
    try {
        $fn();
    } catch (Throwable $e) {
        check("$name: checks ran without errors", FALSE,
            get_class($e).': '.$e->getMessage().' at '.basename($e->getFile()).':'.$e->getLine());
    }
    check("$name: no PHP warnings, notices or deprecations", count($GLOBALS['php_messages']) == 0,
        implode("\n  ", $GLOBALS['php_messages']));
}

/* Código fuente de una función de nivel superior de $file (de la palabra clave a la llave de cierre), o NULL. */
function extract_function($file, $name)
{
    if (!is_file($file)) return NULL;
    $tokens = token_get_all(file_get_contents($file));
    $n = count($tokens);
    for ($i = 0; $i < $n; $i++) {
        if (!is_array($tokens[$i]) || $tokens[$i][0] != T_FUNCTION) continue;
        $j = $i + 1;
        while ($j < $n && is_array($tokens[$j]) && $tokens[$j][0] == T_WHITESPACE) $j++;
        if (!is_array($tokens[$j]) || $tokens[$j][0] != T_STRING || $tokens[$j][1] !== $name) continue;
        $src = ''; $depth = 0; $opened = FALSE;
        for ($k = $i; $k < $n; $k++) {
            $t = $tokens[$k];
            $src .= is_array($t) ? $t[1] : $t;
            if ($t === '{' || (is_array($t) && in_array($t[0], array(T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES)))) {
                $depth++; $opened = TRUE;
            } elseif ($t === '}') {
                $depth--;
                if ($opened && $depth == 0) return $src;
            }
        }
    }
    return NULL;
}

/* Define las funciones indicadas de $file en este proceso; FALSE cuando falta alguna. */
function load_functions($file, array $names)
{
    $ok = TRUE;
    foreach ($names as $name) {
        if (function_exists($name)) continue;
        $src = extract_function($file, $name);
        if (is_null($src)) {
            check("index.php defines $name()", FALSE);
            $ok = FALSE;
            continue;
        }
        eval($src);
    }
    return $ok;
}

/* ---------------------------------------------------------------- AMI simulado */

$ami_connect_ok = TRUE;   // lo que devuelve connect()
$ami_store = array();     // astdb: '/FAMILY/key' => valor
$ami_globals = array();   // variables globales del dialplan legibles con Getvar
$ami_log = array();       // every write: 'put F/k v', 'del F/k', 'setvar VAR=VALUE'

// Sustituye a /var/lib/asterisk/agi-bin/phpagi-asmanager.php de tlaniaPBX
class AGI_AsteriskManager
{
    function connect($server = NULL, $username = NULL, $secret = NULL, $events = 'on')
    {
        return $GLOBALS['ami_connect_ok'];
    }

    function disconnect() {}

    // El CLI de Asterisk elimina las comillas dobles que el módulo pone alrededor de los valores
    private static function unquote($v)
    {
        $v = (string)$v;
        return (strlen($v) >= 2 && $v[0] == '"' && substr($v, -1) == '"') ? substr($v, 1, -1) : $v;
    }

    function database_put($family, $key, $value)
    {
        $v = self::unquote($value);
        $GLOBALS['ami_log'][] = "put $family/$key $v";
        $GLOBALS['ami_store']["/$family/$key"] = $v;
        return TRUE;
    }

    // Como Asterisk: "Database entry does not exist." para una clave ausente
    function database_del($family, $key)
    {
        $GLOBALS['ami_log'][] = "del $family/$key";
        if (!array_key_exists("/$family/$key", $GLOBALS['ami_store'])) return FALSE;
        unset($GLOBALS['ami_store']["/$family/$key"]);
        return TRUE;
    }

    function database_get($family, $key)
    {
        return array_key_exists("/$family/$key", $GLOBALS['ami_store'])
            ? $GLOBALS['ami_store']["/$family/$key"] : FALSE;
    }

    function database_show($family = '')
    {
        $r = array();
        foreach ($GLOBALS['ami_store'] as $k => $v) {
            if ($family === '' || strpos($k, "/$family/") === 0) $r[$k] = $v;
        }
        return $r;
    }

    function send_request($action, $parameters = array(), $retry = TRUE)
    {
        switch (strtolower($action)) {
        case 'getvar':
            $var = $parameters['Variable'];
            return array('Response' => 'Success', 'Variable' => $var,
                'Value' => isset($GLOBALS['ami_globals'][$var]) ? $GLOBALS['ami_globals'][$var] : '');
        case 'setvar':
            $GLOBALS['ami_log'][] = 'setvar '.$parameters['Variable'].'='.$parameters['Value'];
            if (!empty($GLOBALS['ami_setvar_fail']) && strpos($parameters['Variable'], $GLOBALS['ami_setvar_fail']) !== FALSE)
                return array('Response' => 'Error', 'Message' => 'simulated failure');
            return array('Response' => 'Success', 'Message' => 'Variable Set');
        }
        $GLOBALS['ami_log'][] = "action $action";
        return array('Response' => 'Error', 'Message' => 'Invalid/unknown command');
    }

    function command($command, $actionid = NULL)
    {
        $GLOBALS['ami_log'][] = "command $command";
        return array('Response' => 'Error', 'data' => '');
    }

    function SetVar($channel, $variable, $value)
    {
        return $this->send_request('SetVar', array('Channel' => $channel, 'Variable' => $variable, 'Value' => $value));
    }

    function GetVar($channel, $variable, $actionid = NULL)
    {
        return $this->send_request('GetVar', array('Channel' => $channel, 'Variable' => $variable));
    }
}

function ami_reset(array $store = array(), array $globals = array())
{
    $GLOBALS['ami_connect_ok'] = TRUE;
    $GLOBALS['ami_store'] = $store;
    $GLOBALS['ami_globals'] = $globals;
    $GLOBALS['ami_log'] = array();
    $GLOBALS['ami_setvar_fail'] = NULL;
}

function setvars()
{
    return array_values(array_filter($GLOBALS['ami_log'], function ($l) { return strpos($l, 'setvar ') === 0; }));
}

function same_set(array $a, array $b)
{
    sort($a); sort($b);
    return $a == $b;
}

/* ------------------------------------------------------------ environment */

if (!is_dir($framework)) {
    check("framework checkout found at $framework", FALSE, 'set MYEXT_FRAMEWORK');
    exit(1);
}

$scratch = sys_get_temp_dir().'/myext-test-'.bin2hex(random_bytes(6));
mkdir($scratch, 0700);
register_shutdown_function(function () use ($scratch) {
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($scratch, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $f) {
        ($f->isDir() && !$f->isLink()) ? rmdir($f->getPathname()) : unlink($f->getPathname());
    }
    rmdir($scratch);
});

// Base de datos ACL para la capa SOAP: alice posee 100, bob no tiene extensión
$aclDB = "$scratch/acl.db";
$pdo = new PDO("sqlite:$aclDB");
$pdo->exec("CREATE TABLE acl_user (id INTEGER PRIMARY KEY, name VARCHAR(50), description VARCHAR(180), md5_password VARCHAR(50), extension VARCHAR(20))");
$pdo->exec("INSERT INTO acl_user (id, name, description, md5_password, extension) VALUES (1, 'admin', 'admin', '', '999'), (2, 'alice', 'alice', '', '100'), (3, 'bob', 'bob', '', '')");
$pdo = NULL;

// Raíz de documentos: bibliotecas del framework + este módulo; configuración simulada
$docroot = "$scratch/html";
mkdir($docroot);
symlink("$framework/libs", "$docroot/libs");
mkdir("$docroot/configs");
file_put_contents("$docroot/configs/default.conf.php",
    "<?php\nglobal \$arrConf;\n\$arrConf['tlania_dsn']['acl'] = 'sqlite3:///$aclDB';\n");
mkdir("$docroot/modules");
symlink($module, "$docroot/modules/myex_config");
$_SERVER['DOCUMENT_ROOT'] = $docroot;
chdir($docroot);

require_once "$framework/libs/misc.lib.php";
if (!function_exists('_tr')) {
    function _tr($s) { return $s; }
}

$libLoaded = FALSE;
section('load', function () use ($module, &$libLoaded) {
    require_once "$module/libs/paloSantoMyExtension.class.php";
    $libLoaded = class_exists('paloSantoMyExtension');
    check('paloSantoMyExtension loads without the real AGI library', $libLoaded);
});
if (!$libLoaded) exit(1);

function myext($astman = TRUE)
{
    $p = new paloSantoMyExtension();
    if ($astman) $p->astman = new AGI_AsteriskManager();
    return $p;
}

/* ------------------------------------------------- DND y sus estados de dispositivo */

section('dnd', function () {
    $devs = array('/AMPUSER/100/device' => '100&2100');

    ami_reset($devs, array('DNDDEVSTATE' => 'TRUE'));
    $ok = myext()->setConfig_DoNotDisturb('on', '100');
    check('dnd on: returns true', $ok === TRUE);
    check('dnd on: writes DND/100 = YES', in_array('put DND/100 YES', $GLOBALS['ami_log']));
    check('dnd on: sets the user and device states to BUSY like donotdisturb_set()',
        same_set(setvars(), array(
            'setvar DEVICE_STATE(Custom:DND100)=BUSY',
            'setvar DEVICE_STATE(Custom:DEVDND100)=BUSY',
            'setvar DEVICE_STATE(Custom:DEVDND2100)=BUSY')),
        implode(', ', setvars()));

    ami_reset($devs + array('/DND/100' => 'YES'), array('DNDDEVSTATE' => 'TRUE'));
    $ok = myext()->setConfig_DoNotDisturb('off', '100');
    check('dnd off: returns true', $ok === TRUE);
    check('dnd off: deletes DND/100', in_array('del DND/100', $GLOBALS['ami_log'])
        && !isset($GLOBALS['ami_store']['/DND/100']));
    check('dnd off: sets the user and device states to NOT_INUSE',
        same_set(setvars(), array(
            'setvar DEVICE_STATE(Custom:DND100)=NOT_INUSE',
            'setvar DEVICE_STATE(Custom:DEVDND100)=NOT_INUSE',
            'setvar DEVICE_STATE(Custom:DEVDND2100)=NOT_INUSE')),
        implode(', ', setvars()));

    // tlaniaPBX establece DNDDEVSTATE solo cuando USEDEVSTATE está activo (sin hints de DND en caso contrario)
    ami_reset($devs, array());
    $ok = myext()->setConfig_DoNotDisturb('on', '100');
    check('dnd on without DNDDEVSTATE: astdb written, no device state', $ok === TRUE
        && in_array('put DND/100 YES', $GLOBALS['ami_log']) && count(setvars()) == 0,
        implode(', ', $GLOBALS['ami_log']));

    // usuario sin dispositivos: solo el estado del usuario, sin Custom:DEVDND con un nombre vacío
    ami_reset(array(), array('DNDDEVSTATE' => 'TRUE'));
    myext()->setConfig_DoNotDisturb('on', '100');
    check('dnd on without devices: only Custom:DND100',
        setvars() == array('setvar DEVICE_STATE(Custom:DND100)=BUSY'), implode(', ', setvars()));
});

/* Una actualización fallida del estado de dispositivo solía informar un error mientras DND/CF permanecían
 * cambiados en astdb: ahora el cambio se deshace, de modo que el error significa que
 * nada cambió. */
section('device state failure undoes the change', function () {
    $devs = array('/AMPUSER/100/device' => '100&2100');
    ami_reset($devs, array('DNDDEVSTATE' => 'TRUE'));
    $GLOBALS['ami_setvar_fail'] = 'DEVDND2100';
    $ok = myext()->setConfig_DoNotDisturb('on', '100');
    check('dnd on, device state fails: returns false', $ok === FALSE);
    check('dnd on, device state fails: DND/100 is not left set', !isset($GLOBALS['ami_store']['/DND/100']),
        json_encode($GLOBALS['ami_store']));

    ami_reset($devs + array('/DND/100' => 'YES'), array('DNDDEVSTATE' => 'TRUE'));
    $GLOBALS['ami_setvar_fail'] = 'DEVDND2100';
    $ok = myext()->setConfig_DoNotDisturb('off', '100');
    check('dnd off, device state fails: returns false and DND/100 restored', $ok === FALSE
        && ($GLOBALS['ami_store']['/DND/100'] ?? NULL) === 'YES', json_encode($GLOBALS['ami_store']));

    ami_reset($devs + array('/CF/100' => '555'), array('CFDEVSTATE' => 'TRUE'));
    $GLOBALS['ami_setvar_fail'] = 'DEVCF2100';
    $ok = myext()->setConfig_CallForward('on', '777', '100');
    check('cf change, device state fails: previous destination restored', $ok === FALSE
        && ($GLOBALS['ami_store']['/CF/100'] ?? NULL) === '555', json_encode($GLOBALS['ami_store']));
});

/* -------------------------------------------------- CF y sus estados de dispositivo */

section('cf', function () {
    $devs = array('/AMPUSER/100/device' => '100&2100');

    ami_reset($devs, array('CFDEVSTATE' => 'TRUE'));
    $ok = myext()->setConfig_CallForward('on', '5551234', '100');
    check('cf set: returns true', $ok === TRUE);
    check('cf set: writes CF/100 = 5551234', in_array('put CF/100 5551234', $GLOBALS['ami_log']));
    check('cf set: sets the user and device states to BUSY like callforward_set_number()',
        same_set(setvars(), array(
            'setvar DEVICE_STATE(Custom:CF100)=BUSY',
            'setvar DEVICE_STATE(Custom:DEVCF100)=BUSY',
            'setvar DEVICE_STATE(Custom:DEVCF2100)=BUSY')),
        implode(', ', setvars()));

    ami_reset($devs + array('/CF/100' => '5551234'), array('CFDEVSTATE' => 'TRUE'));
    $ok = myext()->setConfig_CallForward('off', '', '100');
    check('cf clear: returns true', $ok === TRUE);
    check('cf clear: deletes CF/100', !isset($GLOBALS['ami_store']['/CF/100']));
    check('cf clear: sets the user and device states to NOT_INUSE',
        same_set(setvars(), array(
            'setvar DEVICE_STATE(Custom:CF100)=NOT_INUSE',
            'setvar DEVICE_STATE(Custom:DEVCF100)=NOT_INUSE',
            'setvar DEVICE_STATE(Custom:DEVCF2100)=NOT_INUSE')),
        implode(', ', setvars()));

    ami_reset($devs, array('CFDEVSTATE' => 'TRUE'));
    $ok = myext()->setConfig_CallForward('on', '12ab', '100');
    check('cf set with a non-numeric number: rejected, nothing written',
        $ok === FALSE && count($GLOBALS['ami_log']) == 0);

    // un salto de línea final no debe pasar la verificación de dígitos hacia la
    // línea de comando "database put" de AMI
    foreach (array('CF' => 'setConfig_CallForward', 'CFU' => 'setConfig_CallForwardOnUnavail',
                   'CFB' => 'setConfig_CallForwardOnBusy') as $fam => $fn) {
        ami_reset($devs, array('CFDEVSTATE' => 'TRUE'));
        $ok = myext()->$fn('on', "123\n", '100');
        check("$fam set with a trailing newline: rejected, nothing written",
            $ok === FALSE && count($GLOBALS['ami_log']) == 0);
    }

    // tlaniaPBX mantiene estados de dispositivo solo para CF, nunca para CFU/CFB
    ami_reset($devs, array('CFDEVSTATE' => 'TRUE'));
    $u = myext()->setConfig_CallForwardOnUnavail('on', '5550001', '100');
    $b = myext()->setConfig_CallForwardOnBusy('on', '5550002', '100');
    check('cfu/cfb set: astdb written, no device state', $u === TRUE && $b === TRUE
        && in_array('put CFU/100 5550001', $GLOBALS['ami_log'])
        && in_array('put CFB/100 5550002', $GLOBALS['ami_log']) && count(setvars()) == 0,
        implode(', ', $GLOBALS['ami_log']));

    ami_reset($devs, array());
    myext()->setConfig_CallForward('on', '5551234', '100');
    check('cf set without CFDEVSTATE: no device state', count(setvars()) == 0);
});

/* ------------------------------------------------------ claves ausentes, CW, rec */

section('absent keys', function () {
    ami_reset();
    $p = myext();
    check('dnd off with no DND key: success', $p->setConfig_DoNotDisturb('off', '100') === TRUE);
    check('cw off with no CW key: success', $p->setConfig_CallWaiting('off', '100') === TRUE);
    check('cf off with no CF key: success', $p->setConfig_CallForward('off', '', '100') === TRUE);
    check('cfu off with no CFU key: success', $p->setConfig_CallForwardOnUnavail('off', '', '100') === TRUE);
    check('cfb off with no CFB key: success', $p->setConfig_CallForwardOnBusy('off', '', '100') === TRUE);

    ami_reset();
    check('cw on: writes CW/100 = ENABLED', myext()->setConfig_CallWaiting('on', '100') === TRUE
        && $GLOBALS['ami_store']['/CW/100'] === 'ENABLED');

    ami_reset(array('/AMPUSER/100/cidname' => 'Alice'));
    $p = myext();
    check('getters: CW on, DND off, CF off, CID Alice',
        $p->getConfig_CallWaiting('100') == 'off' && $p->getConfig_DoNotDisturb('100') == 'off'
        && $p->getConfig_CallForwarding('100') == array('enable' => 'off')
        && $p->getExtensionCID('100') === 'Alice');
    $rec = array('recording_in_external' => 'always', 'recording_out_external' => 'never',
        'recording_in_internal' => 'dontcare', 'recording_out_internal' => 'dontcare',
        'recording_ondemand' => 'enabled', 'recording_priority' => '15');
    check('recording settings: saved and read back', $p->setRecordSettings('100', $rec) === TRUE
        && $p->getRecordSettings('100') == $rec);
    check('recording settings: an invalid option is rejected',
        $p->setRecordSettings('100', array_merge($rec, array('recording_ondemand' => 'x'))) === FALSE);
});

/* ------------------------------------------------------- fallo de conexión AMI */

section('ami failure', function () {
    ami_reset();
    $GLOBALS['ami_connect_ok'] = FALSE;
    $p = new paloSantoMyExtension();
    check('AMI_OpenConnect returns null when the connection fails', is_null($p->AMI_OpenConnect()));
    check('AMI_OpenConnect sets an error message', is_string($p->errMsg) && $p->errMsg !== '');
    check('setConfig_DoNotDisturb without AMI: false, no fatal', $p->setConfig_DoNotDisturb('on', '100') === FALSE);
    check('setConfig_CallForward without AMI: false, no fatal', $p->setConfig_CallForward('on', '555', '100') === FALSE);
    check('setRecordSettings without AMI: false, no fatal', $p->setRecordSettings('100', array(
        'recording_in_external' => 'always', 'recording_out_external' => 'never',
        'recording_in_internal' => 'dontcare', 'recording_out_internal' => 'dontcare',
        'recording_ondemand' => 'enabled', 'recording_priority' => '15')) === FALSE);
    check('getConfig_DoNotDisturb without AMI: off', $p->getConfig_DoNotDisturb('100') == 'off');
    check('getRecordSettings without AMI: defaults', is_array($p->getRecordSettings('100')));
    check('getExtensionCID without AMI: false', $p->getExtensionCID('100') === FALSE);
    $p->AMI_CloseConnect();
    check('AMI_CloseConnect without AMI: no fatal', TRUE);
    check('nothing was written', count($GLOBALS['ami_log']) == 0);
});

/* ------------------------------------------------------------------- SOAP */

class FakeSoapServer
{
    public $faults = array();
    function fault($code, $string, $actor = NULL, $details = NULL, $name = NULL)
    {
        $this->faults[] = $code;
    }
}

section('soap', function () use ($module) {
    global $arrConf;
    require_once "$module/scenarios/SOAP_MyExtension.class.php";
    $arrConf['tlania_dsn']['acl'] = 'sqlite3:///'.$GLOBALS['aclDB'];

    foreach (array('core_MyExtension', 'SOAP_MyExtension') as $cls) {
        $c = (new ReflectionClass($cls))->getConstructor();
        check("$cls has a PHP 8 constructor (__construct)", $c !== NULL && $c->getName() == '__construct');
    }
    $srv = new FakeSoapServer();
    $soap = new SOAP_MyExtension($srv);
    $p = (new ReflectionClass('SOAP_MyExtension'))->getProperty('objSOAPServer');
    check('SOAP_MyExtension constructor stores the SOAP server', $p->getValue($soap) === $srv);

    $_SERVER['PHP_AUTH_USER'] = 'alice';
    ami_reset(array('/AMPUSER/100/device' => '100'), array('DNDDEVSTATE' => 'TRUE', 'CFDEVSTATE' => 'TRUE'));
    $r = $soap->setDoNotDisturb((object)array('doNotDisturb' => TRUE));
    check('soap setDoNotDisturb(true) for alice: DND/100 written and states set',
        $r == array('return' => TRUE) && $GLOBALS['ami_store']['/DND/100'] === 'YES'
        && in_array('setvar DEVICE_STATE(Custom:DND100)=BUSY', $GLOBALS['ami_log'])
        && count($srv->faults) == 0, implode(', ', $GLOBALS['ami_log']));

    $r = $soap->setDoNotDisturb(new stdClass());
    check('soap setDoNotDisturb without the parameter: SOAP fault, no warning',
        $r == array('return' => FALSE) && count($srv->faults) == 1);

    $srv->faults = array();
    ami_reset(array('/AMPUSER/100/device' => '100'), array('CFDEVSTATE' => 'TRUE'));
    $r = $soap->setCallForward((object)array('callForward' => TRUE, 'phoneNumberCallForward' => '5551234'));
    check('soap setCallForward with optional parameters omitted: CF/100 written',
        $r == array('return' => TRUE) && $GLOBALS['ami_store']['/CF/100'] === '5551234'
        && in_array('setvar DEVICE_STATE(Custom:CF100)=BUSY', $GLOBALS['ami_log'])
        && count($srv->faults) == 0, implode(', ', $GLOBALS['ami_log']));

    ami_reset();
    $r = $soap->setCallWaiting(NULL);
    check('soap setCallWaiting(NULL request): SOAP fault, no fatal', $r == array('return' => FALSE));

    $srv->faults = array();
    ami_reset();
    $r = $soap->setCallMonitor((object)array('recordingIN_external' => 'always'));
    check('soap setCallMonitor with missing parameters: SOAP fault, nothing written',
        $r == array('return' => FALSE) && count($srv->faults) == 1 && count($GLOBALS['ami_log']) == 0);

    // solo propio: un usuario sin extensión, o desconocido para la ACL, no cambia nada
    foreach (array('bob', 'mallory') as $u) {
        $_SERVER['PHP_AUTH_USER'] = $u;
        $srv = new FakeSoapServer();
        $soap = new SOAP_MyExtension($srv);
        ami_reset();
        $r = $soap->setDoNotDisturb((object)array('doNotDisturb' => TRUE));
        check("soap as $u: SOAP fault and no astdb write for any extension",
            $r == array('return' => FALSE) && count($srv->faults) == 1 && count($GLOBALS['ami_log']) == 0,
            implode(', ', $GLOBALS['ami_log']));
    }

    unset($_SERVER['PHP_AUTH_USER']);
    $srv = new FakeSoapServer();
    $soap = new SOAP_MyExtension($srv);
    ami_reset();
    $r = $soap->setDoNotDisturb((object)array('doNotDisturb' => TRUE));
    check('soap without PHP_AUTH_USER: SOAP fault, no write',
        $r == array('return' => FALSE) && count($GLOBALS['ami_log']) == 0);

    $_SERVER['PHP_AUTH_USER'] = 'alice';
    $srv = new FakeSoapServer();
    $soap = new SOAP_MyExtension($srv);
    ami_reset();
    $GLOBALS['ami_connect_ok'] = FALSE;
    $r = $soap->setDoNotDisturb((object)array('doNotDisturb' => TRUE));
    check('soap with AMI down: SOAP fault, no fatal', $r == array('return' => FALSE) && count($srv->faults) == 1);
    unset($_SERVER['PHP_AUTH_USER']);
});

/* ---------------------------------------------------------- index.php: CSRF */

class FakeSmarty
{
    public $vars = array();
    function assign($k, $v = NULL)
    {
        if (is_array($k)) $this->vars = array_merge($this->vars, $k); else $this->vars[$k] = $v;
    }
}

// Simulaciones de lo que saveNewMyExtension() llama tras la verificación del token
$form_validations = 0;
class paloForm
{
    public $arrErroresValidacion = array('do_not_disturb' => array('mensaje' => 'stub'));
    function __construct($smarty, $fields) {}
    function validateForm($data) { $GLOBALS['form_validations']++; return FALSE; }
}
function viewFormMyExtension($smarty, $module_name, $local_templates_dir, $arrConf, $extension) { return 'VIEW'; }
function createFieldForm() { return array(); }

section('csrf', function () use ($module) {
    if (!load_functions("$module/index.php", array('myexCsrfToken', 'myexCsrfValid', 'myexFormWrap', 'saveNewMyExtension'))) return;
    $_SESSION = array();
    $t1 = myexCsrfToken();
    check('token: at least 32 hex characters', is_string($t1) && preg_match('/^[0-9a-f]{32,}$/', $t1) === 1);
    check('token: stable within the session', myexCsrfToken() === $t1);
    $_SESSION = array();
    check('token: a new session gets a new token', myexCsrfToken() !== $t1);
    $tok = myexCsrfToken();

    check('valid: the session token', myexCsrfValid($tok) === TRUE);
    check('valid: missing token rejected', myexCsrfValid(NULL) === FALSE);
    check('valid: empty token rejected', myexCsrfValid('') === FALSE);
    check('valid: wrong token rejected', myexCsrfValid(str_repeat('0', strlen($tok))) === FALSE);
    check('valid: array token rejected', myexCsrfValid(array($tok)) === FALSE);
    $saved = $_SESSION;
    $_SESSION = array();
    check('valid: no session token rejects even an empty submission', myexCsrfValid('') === FALSE && myexCsrfValid($tok) === FALSE);
    $_SESSION = $saved;

    $html = myexFormWrap('myex_config', '<p>form</p>');
    check('form: embeds the session token as a hidden field',
        strpos($html, "name='myex_csrf' value='$tok'") !== FALSE || strpos($html, "name=\"myex_csrf\" value=\"$tok\"") !== FALSE, $html);
    check('form: posts back to the module', strpos($html, '?menu=myex_config') !== FALSE && strpos($html, '<p>form</p>') !== FALSE);

    foreach (array('missing' => NULL, 'wrong' => 'deadbeef') as $label => $value) {
        $_POST = array('do_not_disturb' => 'on');
        if (!is_null($value)) $_POST['myex_csrf'] = $value;
        $GLOBALS['form_validations'] = 0;
        ami_reset();
        $sm = new FakeSmarty();
        $out = saveNewMyExtension($sm, 'myex_config', '', array(), '100', FALSE);
        check("save_new with a $label token: rejected before validation and AMI",
            $out === 'VIEW' && $GLOBALS['form_validations'] == 0 && count($GLOBALS['ami_log']) == 0
            && isset($sm->vars['mb_message']) && $sm->vars['mb_message'] !== '',
            var_export($sm->vars, TRUE));
    }
    $_POST = array('do_not_disturb' => 'on', 'myex_csrf' => $tok);
    $GLOBALS['form_validations'] = 0;
    $sm = new FakeSmarty();
    saveNewMyExtension($sm, 'myex_config', '', array(), '100', FALSE);
    check('save_new with the session token: reaches form validation', $GLOBALS['form_validations'] == 1);
    $_POST = array();
});

/* ------------------------------------------------- index.php: qrcode, leyenda */

class FakeQR
{
    public $calls = array();
    function getTemplate($name) { return $name === 'Yealink' ? '<x>{1}</x>' : ''; }
    function generateQR($extension, $name, $secret, $ip, $template)
    {
        $this->calls[] = array($extension, $name, $secret, $ip, $template);
        return 'QRDATA';
    }
}

class FakeDB
{
    function getFirstRowQuery($sql, $assoc = FALSE, $params = array()) { return $GLOBALS['fake_db_row']; }
}

section('qrcode', function () use ($module) {
    if (!load_functions("$module/index.php", array('qrcodeMyExtension', 'myexLegend'))) return;
    ami_reset(array('/AMPUSER/100/cidname' => 'Alice'));
    $GLOBALS['fake_db_row'] = array('data' => 's3cret');

    $out = qrcodeMyExtension(NULL, new FakeDB(), myext(), '100', 'Yealink', '10.0.0.1');
    check('qrcode without qr_batch: a message, no fatal', is_string($out) && $out !== '' && $out !== 'QRDATA');

    $qr = new FakeQR();
    $out = qrcodeMyExtension($qr, new FakeDB(), myext(), '100', NULL, NULL);
    check('qrcode without template/asteriskip: a message, no QR generated', is_string($out) && count($qr->calls) == 0);

    $out = qrcodeMyExtension($qr, new FakeDB(), myext(), '100', 'Unknown', '10.0.0.1');
    check('qrcode with an unknown template: a message, no QR generated', is_string($out) && count($qr->calls) == 0);

    $out = qrcodeMyExtension($qr, new FakeDB(), myext(), '100', 'Yealink', '10.0.0.1');
    check('qrcode: generated with the session extension, CID and secret', $out === 'QRDATA'
        && $qr->calls[0] == array('100', 'Alice', 's3cret', '10.0.0.1', '<x>{1}</x>'), var_export($qr->calls, TRUE));

    $qr = new FakeQR();
    $GLOBALS['fake_db_row'] = FALSE;   // Error de DB: getFirstRowQuery() devuelve FALSE
    $out = qrcodeMyExtension($qr, new FakeDB(), myext(), '100', 'Yealink', '10.0.0.1');
    check('qrcode with a failed secret lookup: empty secret, no TypeError',
        $out === 'QRDATA' && $qr->calls[0][2] === '');

    $GLOBALS['ami_connect_ok'] = FALSE;
    $qr = new FakeQR();
    $GLOBALS['fake_db_row'] = array('data' => 's3cret');
    $p = new paloSantoMyExtension();
    $p->AMI_OpenConnect();
    $out = qrcodeMyExtension($qr, new FakeDB(), $p, '100', 'Yealink', '10.0.0.1');
    check('qrcode with AMI down: generated with an empty name', $out === 'QRDATA' && $qr->calls[0][1] === '');

    $l = myexLegend('<script>alert(1)</script> & "x"', '100');
    check('legend: caller name escaped', strpos($l, '<script>') === FALSE
        && strpos($l, '&lt;script&gt;') !== FALSE && strpos($l, '&amp;') !== FALSE && strpos($l, '(100)') !== FALSE, $l);
    check('legend: no CID shows the extension only', myexLegend(FALSE, '100') === ' (100)' || myexLegend(FALSE, '100') === '(100)');
});

/* ---------------------------------------------------- index.php: DSN, $pDB */

section('dsn', function () use ($module, $framework) {
    $src = file_get_contents("$module/index.php");
    check('index.php: DSN from generarDSNSistema(\'asteriskuser\', \'asterisk\')',
        preg_match("/generarDSNSistema\\(\\s*'asteriskuser'\\s*,\\s*'asterisk'\\s*\\)/", $src) === 1);
    check('index.php: no raw AMPDBPASS concatenation', strpos($src, 'AMPDBPASS') === FALSE);
    check('index.php: does not clobber the framework global $pDB', preg_match('/global\s+\$pDB\b/', $src) === 0);

    require_once "$framework/libs/paloSantoDB.class.php";
    $special = 'p@ss:w/rd#%?&+ é';
    $dsn = 'mysql://'.rawurlencode('asterisk user').':'.rawurlencode($special).'@localhost/asterisk';
    $parsed = (new ReflectionClass('paloDB'))->newInstanceWithoutConstructor()->parseDSN($dsn);
    check('paloDB rawurldecodes what generarDSNSistema rawurlencodes (special-char password)',
        $parsed['password'] === $special && $parsed['username'] === 'asterisk user' && $parsed['database'] === 'asterisk');
});

/* ------------------------------------------------------- setup/installer.php */

section('installer', function () use ($repo, $scratch) {
    $installer = "$repo/setup/installer.php";
    check('installer.php exists', is_file($installer));
    if (!is_file($installer)) return;
    $dbdir = "$scratch/db";
    mkdir($dbdir);
    $pdo = new PDO("sqlite:$dbdir/acl.db");
    $pdo->exec("CREATE TABLE acl_group (id INTEGER PRIMARY KEY, name VARCHAR(50), description VARCHAR(180))");
    $pdo->exec("CREATE TABLE acl_resource (id INTEGER PRIMARY KEY, name VARCHAR(50), description VARCHAR(180))");
    $pdo->exec("CREATE TABLE acl_group_permission (id INTEGER PRIMARY KEY, id_action INTEGER, id_group INTEGER, id_resource INTEGER)");
    $pdo->exec("INSERT INTO acl_group VALUES (1, 'administrator', ''), (2, 'Operator', ''), (3, 'extension', ''), (7, 'custom', '')");
    $pdo->exec("INSERT INTO acl_resource VALUES (4, 'pbxconfig', ''), (9, 'myex_config', '')");
    $pdo->exec("INSERT INTO acl_group_permission (id_action, id_group, id_resource) VALUES (1, 2, 9), (1, 3, 4)");

    $cmd = escapeshellarg(PHP_BINARY).' '.escapeshellarg($installer).' '.escapeshellarg($dbdir).' 2>&1';
    $out = array(); $rc = -1;
    exec($cmd, $out, $rc);
    check('installer: exit 0', $rc === 0, implode("\n", $out));
    $rows = $pdo->query("SELECT id_group FROM acl_group_permission WHERE id_resource = 9 ORDER BY id_group")->fetchAll(PDO::FETCH_COLUMN);
    check('installer: every non-administrator group gets myex_config once', $rows == array(2, 3, 7), implode(',', $rows));
    $act = $pdo->query("SELECT DISTINCT id_action FROM acl_group_permission WHERE id_resource = 9")->fetchAll(PDO::FETCH_COLUMN);
    check('installer: with the access action (id_action 1)', $act == array(1));

    exec($cmd, $out, $rc);
    $n = $pdo->query("SELECT COUNT(*) FROM acl_group_permission WHERE id_resource = 9")->fetchColumn();
    check('installer: idempotent', $rc === 0 && $n == 3);

    $pdo = NULL;
    $out = array();
    exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg($installer).' '.escapeshellarg("$scratch/nodb").' 2>&1', $out, $rc);
    check('installer: missing acl.db is a notice, not a failure', $rc === 0, implode("\n", $out));
});

echo ($failures == 0) ? "ALL PASS\n" : "$failures FAILED\n";
exit($failures == 0 ? 0 : 1);
