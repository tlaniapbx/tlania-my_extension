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
  | Issabel version 4.0.0-31                                             |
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
  $Id: index.php, Fri 20 Oct 2023 10:28:03 AM EDT, nicolas@issabel.com
*/
//incluir el framework de tlania
include_once "libs/paloSantoForm.class.php";

function _moduleContent(&$smarty, $module_name)
{
    global $arrLang;
    include_once "libs/paloSantoConfig.class.php";
    include_once "libs/misc.lib.php";

    //incluir los archivos del módulo
    include_once "modules/$module_name/configs/default.conf.php";
    include_once "modules/$module_name/libs/paloSantoMyExtension.class.php";

    load_language_module($module_name);

    //variables globales
    global $arrConf;
    global $arrConfModule;
    $arrConf = array_merge($arrConf,$arrConfModule);

    //ruta de la carpeta de plantillas personalizadas
    $base_dir = dirname($_SERVER['SCRIPT_FILENAME']);
    $templates_dir = (isset($arrConf['templates_dir']))?$arrConf['templates_dir']:'themes';
    $local_templates_dir = "$base_dir/modules/$module_name/".$templates_dir.'/'.$arrConf['theme'];

    // La extensión siempre proviene de la entrada ACL del usuario de la sesión
    global $pACL;
    $user = isset($_SESSION['tlania_user'])?$_SESSION['tlania_user']:"";
    $extension = $pACL->getUserExtension($user);
    $isAdministrator = $pACL->isUserAdministratorGroup($user);
    if($extension=="" || is_null($extension)){
      if($isAdministrator) {
          $smarty->assign("mb_message", "<b>"._tr("no_extension")."</b>");
      } else {
          $smarty->assign("mb_message", "<b>"._tr("contact_admin")."</b>");
      }
      return "<script>var lang={};</script>";
    }

    $myQR = NULL;
    if(file_exists("modules/qr_batch/libs/TlaniaQRConfig.class.php")) {
        require_once("modules/qr_batch/libs/TlaniaQRConfig.class.php");
        $myQR = new TlaniaQRConfig();
        $allips = $myQR->getIPs();
        $templates = $myQR->getAvailableTemplates();
        $arrLangEscaped = array_map('escapeQuote', $arrLang);

        $smarty->assign(array(
             'TLANIA_HOST_IP'   => _tr("Tlania Host/IP Address"),
             'QRCODE'            => _tr("QR Code"),
             'ALL_IP'            => $allips,
             'TEMPLATES'         => $templates,
             'BRAND'             => _tr("Phone Brand"),
             'CLOSE'             => _tr("Close"),
             'LANG'              => $arrLangEscaped,
             'GENERATEQR'        => _tr("Display QR Code"),
             'SHOWQR'            => 1
         ));
    } else {
        $smarty->assign(array('SHOWQR'=>0));
    }

    //acciones
    $action = isset($_REQUEST['action'])?$_REQUEST['action']:'';
    if($action=='') {
        if(isset($_REQUEST['save_new'])) {
            $action='save_new';
        }
    }
    $content = "";
    switch($action){
        case "qrcode":
            // Manejador de DB local: el $pDB propio del framework debe permanecer intacto
            $dsnAsterisk = generarDSNSistema('asteriskuser', 'asterisk');
            if (is_null($dsnAsterisk)) die(_tr("Could not read the database configuration"));
            $pDBAsterisk = new paloDB($dsnAsterisk);
            $pMyExtension = new paloSantoMyExtension();
            $pMyExtension->AMI_OpenConnect();
            $qrcode = qrcodeMyExtension($myQR, $pDBAsterisk, $pMyExtension, $extension,
                isset($_REQUEST['template']) ? $_REQUEST['template'] : NULL,
                isset($_REQUEST['asteriskip']) ? $_REQUEST['asteriskip'] : NULL);
            $pMyExtension->AMI_CloseConnect();
            die($qrcode);
            break;
        case "save_new":
            $content = saveNewMyExtension($smarty, $module_name, $local_templates_dir, $arrConf, $extension, $isAdministrator);
            break;
        default:
            $content = viewFormMyExtension($smarty, $module_name, $local_templates_dir, $arrConf, $extension);
            break;
    }
    return $content;
}

/**
 * Código QR con los datos de aprovisionamiento de $extension (PNG en base64 de qr_batch),
 * o un mensaje simple cuando no se puede construir. $myQR es NULL cuando qr_batch no
 * está instalado; $pMyExtension puede estar desconectado (el nombre queda entonces vacío).
 */
function qrcodeMyExtension($myQR, $pDBAsterisk, $pMyExtension, $extension, $template, $asteriskip)
{
    if (is_null($myQR)) {
        return _tr("QR codes need the qr_batch module");
    }
    $template   = str_replace("<", "", is_string($template) ? $template : '');
    $asteriskip = str_replace("<", "", is_string($asteriskip) ? $asteriskip : '');
    if ($template === '' || $asteriskip === '') {
        return _tr("Select a phone brand and a Tlania host to display the QR code");
    }
    $xmltemplate = $myQR->getTemplate($template);
    if (!is_string($xmltemplate) || $xmltemplate === '') {
        return _tr("Unknown phone brand");
    }

    $secret = '';
    $result = $pDBAsterisk->getFirstRowQuery("select data from sip where keyword='secret' and id=?", TRUE, array($extension));
    if (is_array($result) && isset($result['data'])) {
        $secret = (string)$result['data'];
    }
    $extensionCID = $pMyExtension->getExtensionCID($extension);
    if (!is_string($extensionCID)) $extensionCID = '';

    return $myQR->generateQR($extension, $extensionCID, $secret, $asteriskip, $xmltemplate);
}

// Token por sesión que el formulario de guardado debe devolver (protección CSRF)
function myexCsrfToken()
{
    if (!isset($_SESSION['myex_csrf']) || !is_string($_SESSION['myex_csrf']) || strlen($_SESSION['myex_csrf']) < 32) {
        $_SESSION['myex_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['myex_csrf'];
}

function myexCsrfValid($token)
{
    return is_string($token) && $token !== ''
        && isset($_SESSION['myex_csrf']) && is_string($_SESSION['myex_csrf']) && $_SESSION['myex_csrf'] !== ''
        && hash_equals($_SESSION['myex_csrf'], $token);
}

function myexFormWrap($module_name, $htmlForm)
{
    $token = htmlspecialchars(myexCsrfToken(), ENT_QUOTES, 'UTF-8');
    $action = htmlspecialchars("?menu=$module_name", ENT_QUOTES, 'UTF-8');
    return "<form method='POST' style='margin-bottom:0;' action='$action'>".
        "<input type='hidden' name='myex_csrf' value='$token' />".$htmlForm."</form>";
}

// Leyenda "<nombre del llamante> (<extensión>)"; el nombre del llamante es un dato del usuario
function myexLegend($extensionCID, $extension)
{
    $cid = is_string($extensionCID) ? $extensionCID : '';
    return htmlspecialchars($cid." (".$extension.")", ENT_QUOTES, 'UTF-8');
}

function viewFormMyExtension($smarty, $module_name, $local_templates_dir, $arrConf, $extension)
{
    $pMyExtension = new paloSantoMyExtension();
    $oForm = new paloForm($smarty,createFieldForm());

    if (is_null($pMyExtension->AMI_OpenConnect())) {
        $smarty->assign("mb_title", _tr("Error"));
        $smarty->assign("mb_message", _tr("Could not connect to the Asterisk Manager Interface"));
        return "";
    }
    $statusDND       = $pMyExtension->getConfig_DoNotDisturb($extension);
    $statusCW        = $pMyExtension->getConfig_CallWaiting($extension);
    $statusCF        = $pMyExtension->getConfig_CallForwarding($extension);
    $statusCFU       = $pMyExtension->getConfig_CallForwardingOnUnavail($extension);
    $statusCFB       = $pMyExtension->getConfig_CallForwardingOnBusy($extension);
    $statusRecording = $pMyExtension->getRecordSettings($extension);
    $extensionCID    = $pMyExtension->getExtensionCID($extension);
    $pMyExtension->AMI_CloseConnect();

    $_DATA["do_not_disturb"]    = $statusDND;
    $_DATA["call_waiting"]      = $statusCW;
    $_DATA["call_forward"]      = $statusCF["enable"];
    $_DATA["phone_number_CF"]   = isset($statusCF["phoneNumber"])?$statusCF["phoneNumber"]:_tr("Configure a phone number here...");
    $_DATA["call_forward_U"]    = $statusCFU["enable"];
    $_DATA["phone_number_CFU"]  = isset($statusCFU["phoneNumber"])?$statusCFU["phoneNumber"]:_tr("Configure a phone number here...");
    $_DATA["call_forward_B"]    = $statusCFB["enable"];
    $_DATA["phone_number_CFB"]  = isset($statusCFB["phoneNumber"])?$statusCFB["phoneNumber"]:_tr("Configure a phone number here...");
    $_DATA = array_merge($_DATA,$statusRecording);
    $_DATA = array_merge($_DATA,$_POST); //doy prefencias a los registros que vengan por POST
    unset($_DATA['myex_csrf']);

    $smarty->assign("SAVE", _tr("Save Configuration"));
    $smarty->assign("EDIT", _tr("Edit"));
    $smarty->assign("CANCEL", _tr("Cancel"));
    $smarty->assign("GENERAL", _tr("General"));
    $smarty->assign("FORWARD", _tr("Forward"));
    $smarty->assign("RECORDING", _tr("Recording"));
    $smarty->assign("icon", "images/list.png");//extension
    $smarty->assign("EXTENSION", myexLegend($extensionCID, $extension));
    $smarty->assign("TAG_CALL_FORW_CONF", _tr("Call Forward Configuration"));
    $smarty->assign("TAG_CALL_MON_SET", _tr("Call Monitor Settings"));
    $smarty->assign("recording_priority_value", htmlspecialchars((string)$_DATA['recording_priority'], ENT_QUOTES, 'UTF-8'));

    $htmlForm = $oForm->fetchForm("$local_templates_dir/form.tpl",_tr("My Extension"), $_DATA);
    return myexFormWrap($module_name, $htmlForm);
}

function saveNewMyExtension($smarty, $module_name, $local_templates_dir, $arrConf, $extension, $isAdministrator)
{
    if (!myexCsrfValid(isset($_POST['myex_csrf']) ? $_POST['myex_csrf'] : NULL)) {
        $smarty->assign("mb_title", _tr("Error"));
        $smarty->assign("mb_message", _tr("The form has expired, please try again"));
        return viewFormMyExtension($smarty, $module_name, $local_templates_dir, $arrConf, $extension);
    }

    $pMyExtension = new paloSantoMyExtension();
    $oForm = new paloForm($smarty,createFieldForm());
    $message = "";
    if(!$oForm->validateForm($_POST)){
        // Validación básica, no vacío y VALIDATION_TYPE
        $smarty->assign("mb_title", _tr("Validation Error"));
        $arrErrores = $oForm->arrErroresValidacion;
        $strErrorMsg = "<b>"._tr('The following fields contain errors').":</b><br/>";
        if(is_array($arrErrores) && count($arrErrores) > 0){
            foreach($arrErrores as $k=>$v)
                $strErrorMsg .= htmlspecialchars("{$k}[{$v['mensaje']}]", ENT_QUOTES, 'UTF-8').", ";
        }
        $smarty->assign("mb_message", $strErrorMsg);
    }
    else{
        if(isset($extension)){
            $enableDND      = getParameter("do_not_disturb");
            $enableCW       = getParameter("call_waiting");
            $enableCF       = getParameter("call_forward");
            $enableCFU      = getParameter("call_forward_U");
            $enableCFB      = getParameter("call_forward_B");//devuelve on u off
            $phoneNumberCF  = trim((string)getParameter("phone_number_CF"));//is a number !!
            $phoneNumberCFU = trim((string)getParameter("phone_number_CFU"));
            $phoneNumberCFB = trim((string)getParameter("phone_number_CFB"));
            $arrRecordingStatus['recording_in_external']  = getParameter("recording_in_external");
            $arrRecordingStatus['recording_out_external'] = getParameter("recording_out_external");
            $arrRecordingStatus['recording_in_internal']  = getParameter("recording_in_internal");
            $arrRecordingStatus['recording_out_internal'] = getParameter("recording_out_internal");
            $arrRecordingStatus['recording_ondemand']     = getParameter("recording_ondemand");
            $arrRecordingStatus['recording_priority']     = getParameter("recording_priority");

            if (is_null($pMyExtension->AMI_OpenConnect())) {
                $smarty->assign("mb_title", _tr("Error"));
                $smarty->assign("mb_message", _tr("Could not connect to the Asterisk Manager Interface"));
                return viewFormMyExtension($smarty, $module_name, $local_templates_dir, $arrConf, $extension);
            }
            $statusCW   = $pMyExtension->setConfig_CallWaiting($enableCW,$extension);
            if(!$statusCW)  $message .= _tr($pMyExtension->errMsg)."<br />";

            $statusDND  = $pMyExtension->setConfig_DoNotDisturb($enableDND,$extension);
            if(!$statusDND) $message .= _tr($pMyExtension->errMsg)."<br />";

            $statusCF   = $pMyExtension->setConfig_CallForward($enableCF,$phoneNumberCF,$extension);
            if(!$statusCF)  $message .= _tr($pMyExtension->errMsg)."<br />";

            $statusCFU  = $pMyExtension->setConfig_CallForwardOnUnavail($enableCFU,$phoneNumberCFU,$extension);
            if(!$statusCFU) $message .= _tr($pMyExtension->errMsg)."<br />";

            $statusCFB  = $pMyExtension->setConfig_CallForwardOnBusy($enableCFB,$phoneNumberCFB,$extension);
            if(!$statusCFB) $message .= _tr($pMyExtension->errMsg)."<br />";

            $statusRecording = $pMyExtension->setRecordSettings($extension,$arrRecordingStatus);
            if(!$statusRecording) $message .= _tr($pMyExtension->errMsg)."<br />";
            $pMyExtension->AMI_CloseConnect();

            if($statusCW && $statusDND && $statusCF && $statusCFU && $statusCFB && $statusRecording){
                $smarty->assign("mb_message",_tr("Your configuration has been saved correctly"));
            } else {
                $smarty->assign("mb_title", _tr("Error"));
                $smarty->assign("mb_message", $message);
            }
         } else {
             if($isAdministrator) {
                 $message =  "<b>"._tr("no_extension")."</b>";
             } else {
                 $message =  "<b>"._tr("contact_admin")."</b>";
             }

             $smarty->assign("mb_title", _tr("Notice"));
             $smarty->assign("mb_message", $message);
        }
     }
    return viewFormMyExtension($smarty, $module_name, $local_templates_dir, $arrConf, $extension);
}

function createFieldForm()
{
    $arrFields = array(
            "do_not_disturb"   => array(    "LABEL"                  => _tr("Do Not Disturb"),
                                            "REQUIRED"               => "yes",
                                            "INPUT_TYPE"             => "RADIO",
                                            "INPUT_EXTRA_PARAM"      => array("off" => _tr("Disable"),"on" => _tr("Enable")),
                                            "VALIDATION_TYPE"        => "ereg",
                                            "VALIDATION_EXTRA_PARAM" => '^(off|on)$'
                                            ),
            "call_waiting"   => array(      "LABEL"                  => _tr("Call Waiting"),
                                            "REQUIRED"               => "yes",
                                            "INPUT_TYPE"             => "RADIO",
                                            "INPUT_EXTRA_PARAM"      => array("off" => _tr("Disable"),"on" => _tr("Enable")),
                                            "VALIDATION_TYPE"        => "ereg",
                                            "VALIDATION_EXTRA_PARAM" => '^(off|on)$'
                                            ),
             "call_forward"   => array(     "LABEL"                  => _tr("Call Forward"),
                                            "REQUIRED"               => "no",
                                            "INPUT_TYPE"             => "CHECKBOX",
                                            "INPUT_EXTRA_PARAM"      => "",
                                            "VALIDATION_TYPE"        => "text",
                                            "VALIDATION_EXTRA_PARAM" => ""
                                            ),
            "call_forward_U"   => array(    "LABEL"                  => _tr("Call Forward on Unavailable"),
                                            "REQUIRED"               => "no",
                                            "INPUT_TYPE"             => "CHECKBOX",
                                            "INPUT_EXTRA_PARAM"      => "",
                                            "VALIDATION_TYPE"        => "text",
                                            "VALIDATION_EXTRA_PARAM" => ""
                                            ),
            "call_forward_B"   => array(    "LABEL"                  => _tr("Call Forward on Busy"),
                                            "REQUIRED"               => "no",
                                            "INPUT_TYPE"             => "CHECKBOX",
                                            "INPUT_EXTRA_PARAM"      => "",
                                            "VALIDATION_TYPE"        => "text",
                                            "VALIDATION_EXTRA_PARAM" => ""
                                            ),
            "phone_number_CF"     => array( "LABEL"                  => _tr("Call Forward"),
                                            "REQUIRED"               => "no",
                                            "INPUT_TYPE"             => "TEXT",
                                            "INPUT_EXTRA_PARAM"      => array("style" => "width:34ch; max-width:100%; padding:6px 12px;"),
                                            "VALIDATION_TYPE"        => "text",
                                            "VALIDATION_EXTRA_PARAM" => ""
                                            ),
            "phone_number_CFU"     => array( "LABEL"                 => _tr("Call Forward on Unavailable"),
                                            "REQUIRED"               => "no",
                                            "INPUT_TYPE"             => "TEXT",
                                            "INPUT_EXTRA_PARAM"      => array("style" => "width:34ch; max-width:100%; padding:6px 12px;"),
                                            "VALIDATION_TYPE"        => "text",
                                            "VALIDATION_EXTRA_PARAM" => ""
                                            ),
            "phone_number_CFB"     => array( "LABEL"                 => _tr("Call Forward on Busy"),
                                            "REQUIRED"               => "no",
                                            "INPUT_TYPE"             => "TEXT",
                                            "INPUT_EXTRA_PARAM"      => array("style" => "width:34ch; max-width:100%; padding:6px 12px;"),
                                            "VALIDATION_TYPE"        => "text",
                                            "VALIDATION_EXTRA_PARAM" => ""
                                            ),
            "recording_in_external"=> array( "LABEL"                 => _tr("Inbound External Calls"),
                                            "REQUIRED"               => "yes",
                                            "INPUT_TYPE"             => "RADIO",
                                            "INPUT_EXTRA_PARAM"      => array("always" => _tr("Always"),"dontcare" => _tr("Don't Care"),"never" => _tr("Never")),
                                            "VALIDATION_TYPE"        => "ereg",
                                            "VALIDATION_EXTRA_PARAM" => '^(always|dontcare|never)$'
                                            ),
            "recording_out_external"=> array( "LABEL"                 => _tr("Outbound External Calls"),
                                            "REQUIRED"               => "yes",
                                            "INPUT_TYPE"             => "RADIO",
                                            "INPUT_EXTRA_PARAM"      => array("always" => _tr("Always"),"dontcare" => _tr("Don't Care"),"never" => _tr("Never")),
                                            "VALIDATION_TYPE"        => "ereg",
                                            "VALIDATION_EXTRA_PARAM" => '^(always|dontcare|never)$'
                                        ),
            "recording_in_internal"=> array( "LABEL"                 => _tr("Inbound Internal Calls"),
                                            "REQUIRED"               => "yes",
                                            "INPUT_TYPE"             => "RADIO",
                                            "INPUT_EXTRA_PARAM"      => array("always" => _tr("Always"),"dontcare" => _tr("Don't Care"),"never" => _tr("Never")),
                                            "VALIDATION_TYPE"        => "ereg",
                                            "VALIDATION_EXTRA_PARAM" => '^(always|dontcare|never)$'
                                            ),
            "recording_out_internal"=> array( "LABEL"                 => _tr("Outbound Internal Calls"),
                                            "REQUIRED"               => "yes",
                                            "INPUT_TYPE"             => "RADIO",
                                            "INPUT_EXTRA_PARAM"      => array("always" => _tr("Always"),"dontcare" => _tr("Don't Care"),"never" => _tr("Never")),
                                            "VALIDATION_TYPE"        => "ereg",
                                            "VALIDATION_EXTRA_PARAM" => '^(always|dontcare|never)$'
                                        ),
            "recording_ondemand"    => array( "LABEL"                 => _tr("On Demand Recording"),
                                            "REQUIRED"               => "yes",
                                            "INPUT_TYPE"             => "RADIO",
                                            "INPUT_EXTRA_PARAM"      => array("disabled" => _tr("Disable"),"enabled" => _tr("Enable")),
                                            "VALIDATION_TYPE"        => "ereg",
                                            "VALIDATION_EXTRA_PARAM" => '^(disabled|enabled)$'
                                            ),
            "recording_priority"    => array( "LABEL"                 => _tr("Record Priority Policy"),
                                            "REQUIRED"               => "yes",
                                            "INPUT_TYPE"             => "HIDDEN",
                                            "INPUT_EXTRA_PARAM"      => array("id" => "recording_priority"),
                                            "VALIDATION_TYPE"        => "numeric_range",
                                            "VALIDATION_EXTRA_PARAM" => '0-20'
                                        )
            );
    return $arrFields;
}

function escapeQuote($val) {
   $val = addcslashes($val, '"');
   return $val;
}
?>
