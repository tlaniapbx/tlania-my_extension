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
  | Issabel version 4.0.4                                                |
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
  $Id: puntosF_MyExtension.class.php,v 1.0 2011-03-30 15:00:00 Alberto Santos F.  asantos@palosanto.com Exp $*/
$root = $_SERVER["DOCUMENT_ROOT"];
require_once("$root/libs/paloSantoConfig.class.php");
require_once("$root/libs/misc.lib.php");
require_once("$root/configs/default.conf.php");
require_once("$root/libs/paloSantoDB.class.php");
require_once("$root/libs/paloSantoACL.class.php");

require_once("$root/modules/myex_config/libs/paloSantoMyExtension.class.php");


class core_MyExtension
{
    /**
     * Objeto paloACL
     *
     * @var object
     */
    private $_pACL;

    /**
     * Arreglo que contiene un objeto paloDB; la clave es el DSN de una base de datos específica
     *
     * @var array
     */
    private $_dbCache;

    /**
     * ID de usuario ACL del usuario autenticado
     *
     * @var integer
     */
    private $_id_user;

    /**
     * Mensaje de descripción del error
     *
     * @var array
     */
    private $errMsg;

    /**
     * Constructor
     *
     */
    public function __construct()
    {
        $this->_pACL    = NULL;
        $this->_dbCache = array();
        $this->_id_user = NULL;
        $this->errMsg   = NULL;
    }

     /**
     * Función estática que crea un arreglo con todos los puntos funcionales con los parámetros IN y OUT
     *
     * @return  array     Arreglo con la definición de los puntos de función.
     */
    public static function getFP()
    {
        $arrData["setCallWaiting"]["params_IN"] = array(
            "callWaiting"      => array("type" => "boolean",   "required" => true)
        );

        $arrData["setCallWaiting"]["params_OUT"] = array(
            "return"           => array("type" => "boolean",   "required" => true)
        );

        $arrData["setCallMonitor"]["params_IN"] = array(
            "recordingIN_external"  => array("type" => "string",   "required" => true),
            "recordingIN_internal"  => array("type" => "string",   "required" => true),
            "recordingON_demand"    => array("type" => "string",   "required" => true),
            "recordingOUT_external" => array("type" => "string",   "required" => true),          
            "recordingOUT_internal" => array("type" => "string",   "required" => true),          
            "recordingPriority"     => array("type" => "string",   "required" => true)
        );

        $arrData["setCallMonitor"]["params_OUT"] = array(
            "return"           => array("type" => "boolean",   "required" => true)
        );

        $arrData["setDoNotDisturb"]["params_IN"] = array(
            "doNotDisturb"      => array("type" => "boolean",   "required" => true)
        );

        $arrData["setDoNotDisturb"]["params_OUT"] = array(
            "return"           => array("type" => "boolean",   "required" => true)
        );

        $arrData["setCallForward"]["params_IN"] = array(
            "callForward"                            => array("type" => "boolean",           "required" => false),
            "callForwardUnavailable"                 => array("type" => "boolean",           "required" => false),
            "callForwardBusy"                        => array("type" => "boolean",           "required" => false),
            "phoneNumberCallForward"                 => array("type" => "positiveInteger",   "required" => false),
            "phoneNumberCallForwardUnavailable"      => array("type" => "positiveInteger",   "required" => false),
            "phoneNumberCallForwardBusy"             => array("type" => "positiveInteger",   "required" => false)
        );

        $arrData["setCallForward"]["params_OUT"] = array(
            "return"           => array("type" => "boolean",   "required" => true)
        );

        return $arrData;
    }

    /**
     * Función que crea, si no existe en el atributo dbCache, un nuevo objeto paloDB para el DSN indicado
     *
     * @param   string   $sDSN   DSN de una base de datos específica
     * @return  object   objeto paloDB para la base de datos indicada
     */
    private function & _getDB($sDSN)
    {
        if (!isset($this->_dbCache[$sDSN])) {
            $this->_dbCache[$sDSN] = new paloDB($sDSN);
        }
        return $this->_dbCache[$sDSN];
    }

    /**
     * Función que crea, si no existe en el atributo _pACL, un nuevo objeto paloACL
     *
     * @return  object   objeto paloACL
     */
    private function & _getACL()
    {
        global $arrConf;

        if (is_null($this->_pACL)) {
            $pDB_acl = $this->_getDB($arrConf['tlania_dsn']['acl']);
            $this->_pACL = new paloACL($pDB_acl);
        }
        return $this->_pACL;
    }

    // Llena errMsg (los campos del SOAP fault) y devuelve false
    private function _fail($code, $message, $detail, $class = NULL)
    {
        $this->errMsg = array(
            "fc" => $code,
            "fm" => $message,
            "fd" => $detail,
            "cn" => is_null($class) ? get_class($this) : $class,
        );
        return false;
    }

    /**
     * Función que lee el ID del usuario autenticado, que se asume está en $_SERVER['PHP_AUTH_USER']
     *
     * @return  integer   ID de usuario ACL del usuario autenticado, o NULL si el usuario en $_SERVER['PHP_AUTH_USER'] no existe
     */
    private function _leerIdUser()
    {
        if (!is_null($this->_id_user)) return $this->_id_user;

        $user = isset($_SERVER['PHP_AUTH_USER']) ? (string)$_SERVER['PHP_AUTH_USER'] : '';
        $pACL = $this->_getACL();
        $id_user = ($user === '') ? FALSE : $pACL->getIdUser($user);
        if ($id_user == FALSE) {
            $this->_fail('INTERNAL', 'User-ID not found', 'Could not find User-ID in ACL for user '.$user);
            return NULL;
        }
        $this->_id_user = $id_user;
        return $id_user;
    }

    /**
     * Función que obtiene la extensión del usuario autenticado, que se asume está en $_SERVER['PHP_AUTH_USER']
     *
     * @return  string   extensión del usuario autenticado, o NULL si el usuario en $_SERVER['PHP_AUTH_USER'] no tiene una extensión
     * asignada
     */
    private function _leerExtension()
    {
        // Identifica al usuario para encontrar la extensión. Sin un ID de usuario se detiene
        // aquí: paloACL::getUsers(NULL) lista a todos los usuarios, y la extensión del
        // primero no es la del llamador.
        $id_user = $this->_leerIdUser();
        if (is_null($id_user)) return NULL;
        $pACL = $this->_getACL();
        $user = $pACL->getUsers($id_user);
        if (!is_array($user) || count($user) != 1) {
            $this->_fail('ACL', 'ACL lookup failed', 'Unable to read information from ACL - '.$pACL->errMsg, get_class($pACL));
            return NULL;
        }

        // Verifica que el usuario tenga una extensión
        $extension = isset($user[0][3]) ? trim((string)$user[0][3]) : '';
        if ($extension == "") {
            $this->_fail('EXTENSION', 'Extension lookup failed',
                'No extension has been set for user '.$_SERVER['PHP_AUTH_USER'], get_class($pACL));
            return NULL;
        }
        return $extension;
    }

    // Un paloSantoMyExtension conectado a AMI, o NULL (errMsg establecido)
    private function _openMyExtension()
    {
        $pMyExtension = new paloSantoMyExtension();
        if (is_null($pMyExtension->AMI_OpenConnect())) {
            $this->_fail('ERROR', 'AMI connection failed', 'Could not connect to the Asterisk Manager Interface');
            return NULL;
        }
        return $pMyExtension;
    }

    /**
     * Punto funcional que establece la opción de llamada en espera para la extensión del usuario autenticado
     *
     * @param   boolean     $callWaiting   true activa la llamada en espera, false la desactiva
     * @return  boolean   True si se estableció la llamada en espera, o false si ocurre un error
     */
    protected function applyCallWaiting($callWaiting)
    {
        if(!isset($callWaiting))
            return $this->_fail('ERROR', 'Parameter Error', 'The parameter callWaiting has not been sent');

        $extension = $this->_leerExtension();
        if(is_null($extension)) return false;
        $pMyExtension = $this->_openMyExtension();
        if(is_null($pMyExtension)) return false;

        $statusCW = $pMyExtension->setConfig_CallWaiting($callWaiting ? "on" : "off", $extension);
        $pMyExtension->AMI_CloseConnect();
        if(!$statusCW)
            return $this->_fail('ERROR', 'Error processing CallWaiting', 'The CallWaiting could not be set');
        return true;
    }

    /**
     * Punto funcional que establece la opción de monitoreo de llamadas para la extensión del usuario autenticado
     *
     * @param   string     $recordingIN_external    esta opción puede ser Always, Never o Don't Care
     * @param   string     $recordingIN_internal    esta opción puede ser Always, Never o Don't Care
     * @param   string     $recordingON_demand      esta opción puede ser Disabled o Enabled
     * @param   string     $recordingOUT_external   esta opción puede ser Always, Never o Don't Care
     * @param   string     $recordingOUT_internal   esta opción puede ser Always, Never o Don't Care
     * @param   string     $recordingPriority       esta opción puede ser un valor numérico entre 0 y 20
     * @return  boolean    True si se estableció el monitoreo de llamadas, o false si ocurre un error
     */
    protected function applyCallMonitor($recordingIN_external, $recordingIN_internal, $recordingON_demand, $recordingOUT_external, $recordingOUT_internal, $recordingPriority)
    {
        $parameters = array(
            "recording_in_external"  => $recordingIN_external,
            "recording_in_internal"  => $recordingIN_internal,
            "recording_ondemand"     => $recordingON_demand,
            "recording_out_external" => $recordingOUT_external,
            "recording_out_internal" => $recordingOUT_internal,
            "recording_priority"     => $recordingPriority
        );

        foreach($parameters as $k => $v){
            if(!isset($v))
                return $this->_fail('ERROR', 'Parameter Error', "The parameter {$k} has not been sent");
        }

        $extension = $this->_leerExtension();
        if(is_null($extension)) return false;
        $pMyExtension = $this->_openMyExtension();
        if(is_null($pMyExtension)) return false;

        $statusRecording = $pMyExtension->setRecordSettings($extension,$parameters);
        $pMyExtension->AMI_CloseConnect();
        if(!$statusRecording)
            return $this->_fail('ERROR', 'Error Processing Record Settings', $pMyExtension->errMsg);
        return true;
    }

    /**
     * Punto funcional que establece las opciones de desvío de llamadas para la extensión del usuario autenticado. Cada opción se
     * modifica solo cuando se envía su parámetro.
     *
     * @param   boolean    $callForward                          (Opcional) true establece un desvío, false lo elimina
     * @param   integer    $phoneNumberCallForward               (Opcional) número del desvío
     * @param   boolean    $callForwardUnavailable               (Opcional) true establece un desvío por no disponible, false lo elimina
     * @param   integer    $phoneNumberCallForwardUnavailable    (Opcional) número del desvío por no disponible
     * @param   boolean    $callForwardBusy                      (Opcional) true establece un desvío por ocupado, false lo elimina
     * @param   integer    $phoneNumberCallForwardBusy           (Opcional) número del desvío por ocupado
     * @return  boolean    True si se estableció el desvío, o false si ocurre un error
     */
    protected function applyCallForward($callForward, $phoneNumberCallForward, $callForwardUnavailable, $phoneNumberCallForwardUnavailable, $callForwardBusy, $phoneNumberCallForwardBusy)
    {
        $extension = $this->_leerExtension();
        if(is_null($extension)) return false;
        $pMyExtension = $this->_openMyExtension();
        if(is_null($pMyExtension)) return false;

        $statusCF = $statusCFU = $statusCFB = true;
        $isCF_Error = $isCFU_Error = $isCFB_Error = "";

        if(isset($callForward)){
            $statusCF    = $pMyExtension->setConfig_CallForward($callForward ? "on" : "off", $phoneNumberCallForward, $extension);
            $isCF_Error  = $pMyExtension->errMsg;
        }
        if(isset($callForwardUnavailable)){
            $statusCFU   = $pMyExtension->setConfig_CallForwardOnUnavail($callForwardUnavailable ? "on" : "off", $phoneNumberCallForwardUnavailable, $extension);
            $isCFU_Error = $pMyExtension->errMsg;
        }
        if(isset($callForwardBusy)){
            $statusCFB   = $pMyExtension->setConfig_CallForwardOnBusy($callForwardBusy ? "on" : "off", $phoneNumberCallForwardBusy, $extension);
            $isCFB_Error = $pMyExtension->errMsg;
        }
        $pMyExtension->AMI_CloseConnect();

        if(!$statusCF)
            return $this->_fail('ERROR', 'Error Processing Call Forward', $isCF_Error);
        if(!$statusCFU)
            return $this->_fail('ERROR', 'Error Processing Call Forward on Unavailable', $isCFU_Error);
        if(!$statusCFB)
            return $this->_fail('ERROR', 'Error Processing Call Forward on Busy', $isCFB_Error);
        return true;
    }

    /**
     * Punto funcional que establece la opción de no molestar para la extensión del usuario autenticado
     *
     * @param   boolean     $doNotDisturb   true activa no molestar, false lo desactiva
     * @return  boolean   True si se estableció no molestar, o false si ocurre un error
     */
    protected function applyDoNotDisturb($doNotDisturb)
    {
        if(!isset($doNotDisturb))
            return $this->_fail('ERROR', 'Parameter Error', 'The parameter doNotDisturb has not been sent');

        $extension = $this->_leerExtension();
        if(is_null($extension)) return false;
        $pMyExtension = $this->_openMyExtension();
        if(is_null($pMyExtension)) return false;

        $statusDND = $pMyExtension->setConfig_DoNotDisturb($doNotDisturb ? "on" : "off", $extension);
        $pMyExtension->AMI_CloseConnect();
        if(!$statusDND)
            return $this->_fail('ERROR', 'Error Processing Do Not Disturb', 'The Do Not Disturb state could not be set');
        return true;
    }

    /**
     * 
     * Función que devuelve el mensaje de error
     *
     * @return  string   Mensaje de error si hubo un error.
     */
    public function getError()
    {
        return $this->errMsg;
    }
}

?>