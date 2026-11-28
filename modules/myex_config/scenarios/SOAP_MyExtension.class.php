<?php
/*
 * Tlania PBX
 * Open Source IP Telephony and Unified Communications
 * https://github.com/tlaniapbx
 * Based on Issabel 5
 *
 * Modifications Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * Modified for Tlania: first modification 2026-11-15, last modification 2026-11-19.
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
  $Id: SOAP_MyExtension.class.php,v 1.0 2011-03-31 13:10:00 Alberto Santos F.  asantos@palosanto.com Exp $*/

$root = $_SERVER["DOCUMENT_ROOT"];
require_once("$root/modules/myex_config/libs/core.class.php");

class SOAP_MyExtension extends core_MyExtension
{
    /**
     * Objeto del servidor SOAP
     *
     * @var object
     */
    private $objSOAPServer;

    /**
     * Constructor
     *
     * @param  object   $objSOAPServer     Objeto del servidor SOAP
     */
    public function __construct($objSOAPServer)
    {
        parent::__construct();
        $this->objSOAPServer = $objSOAPServer;
    }

    // Un miembro de la petición, o NULL cuando el cliente no lo envió
    private static function _param($request, $name)
    {
        return (is_object($request) && isset($request->$name)) ? $request->$name : NULL;
    }

    // Envía el SOAP fault del último error
    private function _fault()
    {
        $eMSG = parent::getError();
        if (!is_array($eMSG)) $eMSG = array();
        $eMSG = array_merge(array('fc' => 'ERROR', 'fm' => 'Unknown error', 'cn' => get_class($this), 'fd' => ''), $eMSG);
        $this->objSOAPServer->fault($eMSG['fc'],$eMSG['fm'],$eMSG['cn'],$eMSG['fd'],'fault');
    }

    /**
     * Función estática que llama a la función getFP de su padre
     *
     * @return  array     Arreglo con la definición de los puntos de función.
     */
    public static function getFP()
    {
        return parent::getFP();
    }

    /**
     * Función que implementa la llamada SOAP para establecer la opción de llamada en espera para la extensión del usuario autenticado. Si ocurre un error 
     * se lanza un SOAP fault
     * 
     * @param mixed request:
     *                  callWaiting:   (boolean) TRUE activa la llamada en espera ('on'), FALSE la desactiva ('off')
     * @return  mixed   Arreglo con datos booleanos, true si tuvo éxito o false si ocurre un error
     */
    public function setCallWaiting($request)
    {
        $return = $this->applyCallWaiting(self::_param($request, 'callWaiting'));
        if(!$return) $this->_fault();
        return array("return" => $return);
    }

    /**
     * Función que implementa la llamada SOAP para establecer la opción de monitoreo de llamadas para la extensión del usuario autenticado. Si ocurre un error 
     * se lanza un SOAP fault
     * 
     * @param mixed request:
     *                  recordingIN_external  (string) esta opción puede ser Always, Never o Don't Care
     *                  recordingIN_internal  (string) esta opción puede ser Always, Never o Don't Care
     *                  recordingON_demand    (string) esta opción puede ser Disabled o Enabled
     *                  recordingOUT_external (string) esta opción puede ser Always, Never o Don't Care
     *                  recordingOUT_internal (string) esta opción puede ser Always, Never o Don't Care
     *                  recordingPriority     (integer) esta opción puede ser un valor numérico entre 0 y 20
     * @return  mixed   Arreglo con datos booleanos, true si tuvo éxito o false si ocurre un error
     */
    public function setCallMonitor($request)
    {
        $return = $this->applyCallMonitor(
                            self::_param($request, 'recordingIN_external'), self::_param($request, 'recordingIN_internal'),
                            self::_param($request, 'recordingON_demand'), self::_param($request, 'recordingOUT_external'),
                            self::_param($request, 'recordingOUT_internal'), self::_param($request, 'recordingPriority'));
        if(!$return) $this->_fault();
        return array("return" => $return);
    }

    /**
     * Función que implementa la llamada SOAP para establecer la opción de no molestar para la extensión del usuario autenticado. Si ocurre un error 
     * se lanza un SOAP fault
     * 
     * @param mixed request:
     *                  doNotDisturb:   (boolean) TRUE activa la opción no molestar ('on'), FALSE la desactiva ('off')
     * @return  mixed   Arreglo con datos booleanos, true si tuvo éxito o false si ocurre un error
     */
    public function setDoNotDisturb($request)
    {
        $return = $this->applyDoNotDisturb(self::_param($request, 'doNotDisturb'));
        if(!$return) $this->_fault();
        return array("return" => $return);
    }

    /**
     * Función que implementa la llamada SOAP para establecer la opción de desvío de llamadas para la extensión del usuario autenticado. Si ocurre un error 
     * se lanza un SOAP fault
     * 
     * @param mixed request:
     *                  callForward:                        (boolean,Optional) true establece un desvío, false no
     *                  phoneNumberCallForward:             (integer, Optional) Número del desvío
     *                  callForwardUnavailable:             (boolean, Optional) true establece un desvío por no disponible, false 
     *                                                                          no
     *                  phoneNumberCallForwardUnavailable:  (integer, Optional) Número del desvío por no disponible
     *                  callForwardBusy:                    (boolean, Optional) true establece un desvío por ocupado, false no
     *                  $phoneNumberCallForwardBusy:        (integer, Optional) Número del desvío por ocupado
     * @return  mixed   Arreglo con datos booleanos, true si tuvo éxito o false si ocurre un error
     */
    public function setCallForward($request)
    {
        $return = $this->applyCallForward(
                            self::_param($request, 'callForward'), self::_param($request, 'phoneNumberCallForward'),
                            self::_param($request, 'callForwardUnavailable'), self::_param($request, 'phoneNumberCallForwardUnavailable'),
                            self::_param($request, 'callForwardBusy'), self::_param($request, 'phoneNumberCallForwardBusy'));
        if(!$return) $this->_fault();
        return array("return" => $return);
    }
}
?>