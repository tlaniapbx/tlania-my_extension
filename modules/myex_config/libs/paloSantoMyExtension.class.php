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
 * SPDX-FileCopyrightText: Copyright (c) 2021 Issabel Foundation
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
  | Copyright (c) 2021 Issabel Foundation                                |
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
  $Id: paloSantoMyExtension.class.php, Thu 20 May 2021 08:45:06 AM EDT, nicolas@issabel.com
*/

// AGI_AsteriskManager proviene de tlaniaPBX (las pruebas cargan uno simulado)
if (!class_exists('AGI_AsteriskManager')) {
    require_once "/var/lib/asterisk/agi-bin/phpagi-asmanager.php";
}

class paloSantoMyExtension {
    var $errMsg;
    var $astman;

    function __construct()
    {
        $this->astman = null;
    }

    public function AMI_OpenConnect()
    {
        $astman = new AGI_AsteriskManager();
        $root   = isset($_SERVER["DOCUMENT_ROOT"]) ? $_SERVER["DOCUMENT_ROOT"] : '';
        if(!$astman->connect("127.0.0.1", 'admin' , obtenerClaveAMIAdmin("$root/"))){
            $this->errMsg = "Error connect AGI_AsteriskManager";
            $this->astman = null;
            return null;
        }

        $this->astman = $astman;
        return $astman;
    }

    public function AMI_CloseConnect()
    {
        if (!is_null($this->astman)) $this->astman->disconnect();
        $this->astman = null;
    }

    // FALSE (con errMsg establecido) cuando no hay conexión AMI
    private function _hasAMI()
    {
        if (is_null($this->astman)) {
            $this->errMsg = "Error connect AGI_AsteriskManager";
            return false;
        }
        return true;
    }

    // Elimina una clave de astdb; una clave que ya no existe cuenta como eliminada.
    private function _deleteKey($family, $key)
    {
        if ($this->astman->database_del($family, $key)) return true;
        return ($this->astman->database_get($family, $key) === false);
    }

    /*
     * Estados de dispositivo, tal como los actualizan donotdisturb_set() y
     * callforward_set_number() de tlaniaPBX: Custom:<prefijo><extensión> y
     * Custom:DEV<prefijo><dispositivo> para cada dispositivo en AMPUSER/<ext>/device,
     * BUSY cuando la función está activa, NOT_INUSE cuando está desactivada. tlaniaPBX solo hace
     * esto con USEDEVSTATE, que es cuando su dialplan define la variable global
     * $flag (DNDDEVSTATE / CFDEVSTATE, "so AGI scripts can determine"); el
     * flag se lee a través de la misma conexión AMI.
     */
    /* Restituye el valor de astdb leído antes de un cambio ($previous === false: la
     * clave no existía), de modo que un error informado significa que nada cambió. */
    private function _restoreKey($family, $key, $previous)
    {
        if ($previous === false) $this->_deleteKey($family, $key);
        else $this->astman->database_put($family, $key, "\"".$previous."\"");
    }

    private function _setDeviceStates($flag, $prefix, $extension, $enabled)
    {
        $r = $this->astman->send_request('Getvar', array('Variable' => $flag));
        if (!is_array($r) || !isset($r['Value']) || strtoupper(trim($r['Value'])) != 'TRUE')
            return true;

        $state = $enabled ? 'BUSY' : 'NOT_INUSE';
        $names = array("Custom:{$prefix}{$extension}");
        $devices = $this->astman->database_get("AMPUSER", "$extension/device");
        if (is_string($devices)) {
            foreach (explode('&', $devices) as $device) {
                $device = trim($device);
                if ($device !== '') $names[] = "Custom:DEV{$prefix}{$device}";
            }
        }
        $ok = true;
        foreach ($names as $name) {
            $r = $this->astman->send_request('Setvar',
                array('Variable' => "DEVICE_STATE($name)", 'Value' => $state));
            if (!is_array($r) || !isset($r['Response']) || strcasecmp($r['Response'], 'Success') != 0)
                $ok = false;
        }
        return $ok;
    }

    function setConfig_CallWaiting($enableCW,$extension)
    {
        if (!$this->_hasAMI()) return false;
        $enableCW = trim(strtolower((string)$enableCW));
        $return = false;

        if(preg_match("/^on$/D", $enableCW))
            $return = $this->astman->database_put("CW",$extension,"\"ENABLED\"");
        else
            $return = $this->_deleteKey("CW",$extension);

        if($return === false)
            $this->errMsg = "Error processing CallWaiting";

        return $return;
    }

    function setConfig_DoNotDisturb($enableDND,$extension)
    {
        if (!$this->_hasAMI()) return false;
        $enableDND = trim(strtolower((string)$enableDND));
        $enabled = (preg_match("/^on$/D", $enableDND) == 1);
        $previous = $this->astman->database_get("DND", $extension);

        if ($enabled)
            $return = $this->astman->database_put("DND",$extension,"\"YES\"");
        else
            $return = $this->_deleteKey("DND",$extension);

        if($return === false) {
            $this->errMsg = "Error processing Do Not Disturb";
            return false;
        }
        if (!$this->_setDeviceStates('DNDDEVSTATE', 'DND', $extension, $enabled)) {
            $this->_restoreKey('DND', $extension, $previous);
            $this->_setDeviceStates('DNDDEVSTATE', 'DND', $extension, ($previous !== false));
            $this->errMsg = "Error updating the Do Not Disturb device state";
            return false;
        }
        return true;
    }

    function setConfig_CallForward($enableCF,$phoneNumberCF,$extension)
    {
        if (!$this->_hasAMI()) return false;
        $enableCF = trim(strtolower((string)$enableCF));
        $phoneNumberCF = (string)$phoneNumberCF;
        $enabled = (preg_match("/^on$/D", $enableCF) == 1);
        $previous = $this->astman->database_get("CF", $extension);

        if ($enabled){
            if(!preg_match("/^[0-9]+$/D",$phoneNumberCF)){
                $this->errMsg = "Please check your phone number for Call Forward";
                return false;
            }

            $return = $this->astman->database_put("CF",$extension,"\"".$phoneNumberCF."\"");
        }
        else
            $return = $this->_deleteKey("CF",$extension);

        if($return === false) {
            $this->errMsg = "Error processing Call Forward";
            return false;
        }
        if (!$this->_setDeviceStates('CFDEVSTATE', 'CF', $extension, $enabled)) {
            $this->_restoreKey('CF', $extension, $previous);
            $this->_setDeviceStates('CFDEVSTATE', 'CF', $extension, ($previous !== false));
            $this->errMsg = "Error updating the Call Forward device state";
            return false;
        }
        return true;
    }

    function setConfig_CallForwardOnUnavail($enableCFU,$phoneNumberCFU,$extension)
    {
        if (!$this->_hasAMI()) return false;
        $enableCFU = trim(strtolower((string)$enableCFU));
        $phoneNumberCFU = (string)$phoneNumberCFU;
        $return = false;

        if (preg_match("/^on$/D", $enableCFU)){
            if(!preg_match("/^[0-9]+$/D",$phoneNumberCFU)){
                $this->errMsg = "Please check your phone number for Call Forward On Unavailable";
                return false;
            }

            $return = $this->astman->database_put("CFU",$extension,"\"".$phoneNumberCFU."\"");
        }
        else
            $return = $this->_deleteKey("CFU",$extension);

        if($return === false)
            $this->errMsg = "Error processing Call Forward on Unavailable";

        return $return;
    }

    function setConfig_CallForwardOnBusy($enableCFB,$phoneNumberCFB,$extension)
    {
        if (!$this->_hasAMI()) return false;
        $enableCFB = trim(strtolower((string)$enableCFB));
        $phoneNumberCFB = (string)$phoneNumberCFB;
        $return = false;

        if (preg_match("/^on$/D", $enableCFB)){
            if(!preg_match("/^[0-9]+$/D",$phoneNumberCFB)){
                $this->errMsg = "Please check your phone number for Call Forward On Busy";
                return false;
            }

            $return = $this->astman->database_put("CFB",$extension,"\"".$phoneNumberCFB."\"");
        }
        else
            $return = $this->_deleteKey("CFB",$extension);

        if($return === false)
            $this->errMsg = "Error processing Call Forward on Busy";

        return $return;
    }

    function getConfig_CallWaiting($extension)
    {
        if (is_null($this->astman)) return "off";
        $return = $this->astman->database_get("CW",$extension);
        if($return != false && $return=="ENABLED") 
             $return = "on";
        else $return = "off";
        return $return;
    }

    function getConfig_DoNotDisturb($extension)
    {
        if (is_null($this->astman)) return "off";
        $return = $this->astman->database_get("DND",$extension);
        if($return != false && $return=="YES") 
                $return = "on";
        else $return = "off";
        return $return;
    }

    function getConfig_CallForwarding($extension)
    {
            $return = array();
            if (is_null($this->astman)) return array("enable" => "off");
            $r = $this->astman->database_get("CF",$extension);
            if($r != false && $r!=""){ 
               $return["enable"] = "on";
               $return["phoneNumber"] = $r;
            }else $return["enable"] = "off";
            return $return;
    }

    function getConfig_CallForwardingOnUnavail($extension)
    {
            $return = array();
            if (is_null($this->astman)) return array("enable" => "off");
            $r = $this->astman->database_get("CFU",$extension);
            if($r != false && $r!=""){ 
               $return["enable"] = "on";
               $return["phoneNumber"] = $r;
            }else $return["enable"] = "off";
            return $return;
    }

    function getConfig_CallForwardingOnBusy($extension)
    {
            $return = array();
            if (is_null($this->astman)) return array("enable" => "off");
            $r = $this->astman->database_get("CFB",$extension);
            if($r != false && $r!=""){ 
               $return["enable"] = "on";
               $return["phoneNumber"] = $r;
            }else $return["enable"] = "off";
            return $return;
    }
    
    //database get AMPUSER/10004 cidname
    function getExtensionCID($extension)
    {
        $return = false;
        if (is_null($this->astman)) return false;
        $r = $this->astman->database_get("AMPUSER","$extension/cidname");
        if($r != false && $r!="")
             $return  = $r;
        
        return $return;
    }

    /*Recordings*/
    function setRecordSettings($extension,$arrRecordingStatus)
    {
        foreach (array('recording_in_external', 'recording_out_external', 'recording_in_internal',
                       'recording_out_internal', 'recording_ondemand', 'recording_priority') as $k) {
            if (!isset($arrRecordingStatus[$k])) $arrRecordingStatus[$k] = '';
            $arrRecordingStatus[$k] = (string)$arrRecordingStatus[$k];
        }
        if(!in_array($arrRecordingStatus['recording_in_external'],array("always","dontcare","never"))){
            $this->errMsg = "Inbound External Calls option is not valid";
            return false;
        }
        
        if(!in_array($arrRecordingStatus['recording_out_external'],array("always","dontcare","never"))){
            $this->errMsg = "Outbound External Calls option is not valid";
            return false;
        }
        
        if(!in_array($arrRecordingStatus['recording_in_internal'],array("always","dontcare","never"))){
            $this->errMsg = "Inbound Internal Calls option is not valid";
            return false;
        }
        
        if(!in_array($arrRecordingStatus['recording_out_internal'],array("always","dontcare","never"))){
            $this->errMsg = "Outbound Internal Calls option is not valid";
            return false;
        }
        
        if(!in_array($arrRecordingStatus['recording_ondemand'],array("disabled","enabled"))){
            $this->errMsg = "On Demand Recording  option is not valid";
            return false;
        }
        
        if(!preg_match("/^[0-9]+$/D",$arrRecordingStatus['recording_priority'])){
            $this->errMsg = "Record Priority Policy is not numeric";
            return false;
        }
        else if(!($arrRecordingStatus['recording_priority'] >=0 && $arrRecordingStatus['recording_priority'] <=20)){
            $this->errMsg = "Record Priority Policy must be a value between 0 and 20";
            return false;
        }
        if (!$this->_hasAMI()) return false;

        $r1 = $this->astman->database_put("AMPUSER",$extension."/recording/in/external","\"".$arrRecordingStatus['recording_in_external']."\"");
        $r2 = $this->astman->database_put("AMPUSER",$extension."/recording/out/external","\"".$arrRecordingStatus['recording_out_external']."\"");
        $r3 = $this->astman->database_put("AMPUSER",$extension."/recording/in/internal","\"".$arrRecordingStatus['recording_in_internal']."\"");
        $r4 = $this->astman->database_put("AMPUSER",$extension."/recording/out/internal","\"".$arrRecordingStatus['recording_out_internal']."\"");
        $r5 = $this->astman->database_put("AMPUSER",$extension."/recording/ondemand","\"".$arrRecordingStatus['recording_ondemand']."\"");
        $r6 = $this->astman->database_put("AMPUSER",$extension."/recording/priority","\"".$arrRecordingStatus['recording_priority']."\"");

        if($r1 && $r2 && $r3 && $r4 && $r5 && $r6)
            return true;
        else{
            $this->errMsg = "Error processing Recording options";
            return false;
        }
    }

    private function getTechnology($extension)
    {    $technology = null;
         if (is_null($this->astman)) return null;
         $r = $this->astman->database_get("DEVICE","$extension/dial");
         if($r != false && $r!=""){
            $arrDataTech          = explode("/",$r);
            $technology           = strtolower(trim($arrDataTech[0]));//i.e: sip
         }
         return $technology;
    }

    function getRecordSettings($extension)
    {
      $return = array(
          "recording_in_external"  => "dontcare",
          "recording_in_internal"  => "dontcare",
          "recording_ondemand"     => "disabled",
          "recording_out_external" => "dontcare",          
          "recording_out_internal" => "dontcare",          
          "recording_priority"     => "10"
      );
      
      if (is_null($this->astman)) return $return;
      $r = $this->astman->database_show("AMPUSER/$extension/recording");
      if(is_array($r) && count($r)>0){
        if(isset($r["/AMPUSER/$extension/recording/in/external"]))
            $return['recording_in_external']  = $r["/AMPUSER/$extension/recording/in/external"];
      
        if(isset($r["/AMPUSER/$extension/recording/in/internal"]))
            $return['recording_in_internal']  = $r["/AMPUSER/$extension/recording/in/internal"];
        
        if(isset($r["/AMPUSER/$extension/recording/ondemand"]))
            $return['recording_ondemand']     = $r["/AMPUSER/$extension/recording/ondemand"];
        
        if(isset($r["/AMPUSER/$extension/recording/out/external"]))
            $return['recording_out_external'] = $r["/AMPUSER/$extension/recording/out/external"];
        
        if(isset($r["/AMPUSER/$extension/recording/out/internal"]))
            $return['recording_out_internal'] = $r["/AMPUSER/$extension/recording/out/internal"];
        
        if(isset($r["/AMPUSER/$extension/recording/priority"]))
            $return['recording_priority']     = $r["/AMPUSER/$extension/recording/priority"];
      }
      return $return;
    }
}
?>
