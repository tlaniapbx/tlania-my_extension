<?php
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
     * Object paloACL
     *
     * @var object
     */
    private $_pACL;

    /**
     * Array that contains a paloDB Object, the key is the DSN of a specific database
     *
     * @var array
     */
    private $_dbCache;

    /**
     * ACL User ID for authenticated user
     *
     * @var integer
     */
    private $_id_user;

    /**
     * Description error message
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
     * Static function that creates an array with all the functional points with the parameters IN and OUT
     *
     * @return  array     Array with the definition of the function points.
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
     * Function that creates, if do not exist in the attribute dbCache, a new paloDB object for the given DSN
     *
     * @param   string   $sDSN   DSN of a specific database
     * @return  object   paloDB object for the entered database
     */
    private function & _getDB($sDSN)
    {
        if (!isset($this->_dbCache[$sDSN])) {
            $this->_dbCache[$sDSN] = new paloDB($sDSN);
        }
        return $this->_dbCache[$sDSN];
    }

    /**
     * Function that creates, if do not exist in the attribute _pACL, a new paloACL object
     *
     * @return  object   paloACL object
     */
    private function & _getACL()
    {
        global $arrConf;

        if (is_null($this->_pACL)) {
            $pDB_acl = $this->_getDB($arrConf['issabel_dsn']['acl']);
            $this->_pACL = new paloACL($pDB_acl);
        }
        return $this->_pACL;
    }

    // Fill errMsg (the SOAP fault fields) and return false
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
     * Function that reads the login user ID, that assumed is on $_SERVER['PHP_AUTH_USER']
     *
     * @return  integer   ACL User ID for authenticated user, or NULL if the user in $_SERVER['PHP_AUTH_USER'] does not exist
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
     * Function that gets the extension of the login user, that assumed is on $_SERVER['PHP_AUTH_USER']
     *
     * @return  string   extension of the login user, or NULL if the user in $_SERVER['PHP_AUTH_USER'] does not have an extension
     *                   assigned
     */
    private function _leerExtension()
    {
        // Identify the user to find the extension. Without a user ID stop
        // here: paloACL::getUsers(NULL) lists every user, and the first one's
        // extension is not the caller's.
        $id_user = $this->_leerIdUser();
        if (is_null($id_user)) return NULL;
        $pACL = $this->_getACL();
        $user = $pACL->getUsers($id_user);
        if (!is_array($user) || count($user) != 1) {
            $this->_fail('ACL', 'ACL lookup failed', 'Unable to read information from ACL - '.$pACL->errMsg, get_class($pACL));
            return NULL;
        }

        // Check that the user has an extension
        $extension = isset($user[0][3]) ? trim((string)$user[0][3]) : '';
        if ($extension == "") {
            $this->_fail('EXTENSION', 'Extension lookup failed',
                'No extension has been set for user '.$_SERVER['PHP_AUTH_USER'], get_class($pACL));
            return NULL;
        }
        return $extension;
    }

    // A paloSantoMyExtension connected to AMI, or NULL (errMsg set)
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
     * Functional point that sets the option call waiting to the extension of the authenticated user
     *
     * @param   boolean     $callWaiting   true the call waiting will be set to on, false it will be set to off
     * @return  boolean   True if the call waiting was set, or false if an error exists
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
     * Functional point that sets the option call monitor to the extension of the authenticated user
     *
     * @param   string     $recordingIN_external    this option can be Always, Never or Don't Care
     * @param   string     $recordingIN_internal    this option can be Always, Never or Don't Care
     * @param   string     $recordingON_demand      this option can be Disabled or Enabled
     * @param   string     $recordingOUT_external   this option can be Always, Never or Don't Care
     * @param   string     $recordingOUT_internal   this option can be Always, Never or Don't Care
     * @param   string     $recordingPriority       this option can be a numeric value between 0 and 20
     * @return  boolean    True if the call monitor was set, or false if an error exists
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
     * Functional point that sets the call forward options to the extension of the authenticated user. Each option is
     * changed only when its parameter is sent.
     *
     * @param   boolean    $callForward                          (Optional) true sets a call forward, false removes it
     * @param   integer    $phoneNumberCallForward               (Optional) number for the call forward
     * @param   boolean    $callForwardUnavailable               (Optional) true sets a call forward on unavailable, false removes it
     * @param   integer    $phoneNumberCallForwardUnavailable    (Optional) number for the call forward on unavailable
     * @param   boolean    $callForwardBusy                      (Optional) true sets a call forward on busy, false removes it
     * @param   integer    $phoneNumberCallForwardBusy           (Optional) number for the call forward on busy
     * @return  boolean    True if the call forward was set, or false if an error exists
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
     * Functional point that sets the option do not disturb to the extension of the authenticated user
     *
     * @param   boolean     $doNotDisturb   true the do not disturb will be set to on, false it will be set to off
     * @return  boolean   True if the do not disturb was set, or false if an error exists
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
     * Function that returns the error message
     *
     * @return  string   Message error if had an error.
     */
    public function getError()
    {
        return $this->errMsg;
    }
}

?>