<?php
/* Copyright (C) 2026 Aplose <https://www.aplose.fr>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * \file       class/gateway.class.php
 * \ingroup    dolinova
 * \brief      Gateway router: envelope validation, action registry, idempotency (oplog), transactions and
 *             error normalization (docs/specifications/01-contrat-gateway.md, contractVersion = 1).
 */

dol_include_once('/dolinova/lib/dolinova.lib.php');
dol_include_once('/dolinova/class/doliNovaException.class.php');
dol_include_once('/dolinova/class/doliNovaActionInterface.class.php');

/**
 * Gateway router shared by the session entry point (ajax/gateway.php) and the device entry point (public/gateway.php).
 */
class DoliNovaGateway
{
	const CONTRACT_VERSION = 1;

	/** Maximum size of a request body, in bytes (2 MiB) */
	const MAX_BODY_BYTES = 2097152;

	/** @var int[] Contract versions accepted from clients (current and previous) */
	public static $supportedVersions = array(1);

	/**
	 * Built-in actions: name => class (file class/actions/<Class without prefix>.class.php).
	 *
	 * @var array<string,string>
	 */
	public static $builtinActions = array(
		'session.whoami' => 'SessionWhoamiAction',
		'session.keepalive' => 'SessionKeepaliveAction',
		'session.logout' => 'SessionLogoutAction',
		'meta.catalog' => 'MetaCatalogAction',
		'meta.schema' => 'MetaSchemaAction',
		'meta.dict' => 'MetaDictAction',
		'object.list' => 'ObjectListAction',
		'object.read' => 'ObjectReadAction',
		'object.create' => 'ObjectCreateAction',
		'object.update' => 'ObjectUpdateAction',
		'object.delete' => 'ObjectDeleteAction',
		'line.list' => 'LineListAction',
		'line.add' => 'LineAddAction',
		'line.update' => 'LineUpdateAction',
		'line.delete' => 'LineDeleteAction',
		'workflow.validate' => 'WorkflowValidateAction',
		'workflow.convert' => 'WorkflowConvertAction',
		'workflow.builddoc' => 'WorkflowBuilddocAction',
		'workflow.sendmail' => 'WorkflowSendmailAction',
		'workflow.addPayment' => 'WorkflowAddPaymentAction',
		'search.query' => 'SearchQueryAction',
		'entity.list' => 'EntityListAction',
		'entity.create' => 'EntityCreateAction',
		'entity.update' => 'EntityUpdateAction',
		'entity.switch' => 'EntitySwitchAction',
		'dashboard.get' => 'DashboardGetAction',
		'dashboard.saveConfig' => 'DashboardSaveConfigAction',
		'user.list' => 'UserListAction',
		'user.get' => 'UserGetAction',
		'user.create' => 'UserCreateAction',
		'user.update' => 'UserUpdateAction',
		'user.setStatus' => 'UserSetStatusAction',
		'user.delete' => 'UserDeleteAction',
		'user.setPassword' => 'UserSetPasswordAction',
		'user.setGroups' => 'UserSetGroupsAction',
		'group.list' => 'GroupListAction',
		'group.get' => 'GroupGetAction',
		'group.create' => 'GroupCreateAction',
		'group.update' => 'GroupUpdateAction',
		'group.delete' => 'GroupDeleteAction',
		'group.members' => 'GroupMembersAction',
		'group.setMembers' => 'GroupSetMembersAction',
		'perms.catalog' => 'PermsCatalogAction',
		'perms.userGet' => 'PermsUserGetAction',
		'perms.userSet' => 'PermsUserSetAction',
		'perms.groupGet' => 'PermsGroupGetAction',
		'perms.groupSet' => 'PermsGroupSetAction',
		'perms.getAdvanced' => 'PermsGetAdvancedAction',
		'perms.setAdvanced' => 'PermsSetAdvancedAction',
		'module.list' => 'ModuleListAction',
		'module.setEnabled' => 'ModuleSetEnabledAction',
		'module.getConfig' => 'ModuleGetConfigAction',
		'module.setConfig' => 'ModuleSetConfigAction',
		'extrafield.list' => 'ExtrafieldListAction',
		'extrafield.create' => 'ExtrafieldCreateAction',
		'extrafield.update' => 'ExtrafieldUpdateAction',
		'extrafield.delete' => 'ExtrafieldDeleteAction',
		'sync.pull' => 'SyncPullAction',
		'sync.push' => 'SyncPushAction',
		'sync.profileGet' => 'SyncProfileGetAction',
		'sync.profileSet' => 'SyncProfileSetAction',
		'file.list' => 'FileListAction',
		'file.upload' => 'FileUploadAction',
		'file.delete' => 'FileDeleteAction',
		'timespent.add' => 'TimespentAddAction',
		'device.pair' => 'DevicePairAction',
		'device.ping' => 'DevicePingAction',
		'device.wipeAck' => 'DeviceWipeAckAction',
		'device.adminList' => 'DeviceAdminListAction',
		'device.adminCreateInvite' => 'DeviceAdminCreateInviteAction',
		'device.adminRevokeDevice' => 'DeviceAdminRevokeDeviceAction',
		'device.adminWipeDevice' => 'DeviceAdminWipeDeviceAction',
		'device.adminRevokeInvite' => 'DeviceAdminRevokeInviteAction',
	);

	/** @var string[] Actions callable without authentication (device mode only) */
	public static $publicActions = array('device.pair');

	/** @var string[] Error codes that are never stored in the oplog (transient or authentication related) */
	protected static $unrecordedCodes = array(
		'INTERNAL_ERROR', 'DEPENDENCY_PENDING', 'RATE_LIMITED', 'SESSION_EXPIRED', 'CSRF_INVALID',
		'DEVICE_UNKNOWN', 'DEVICE_REVOKED', 'CLIENT_OUTDATED', 'UNKNOWN_ACTION', 'BAD_REQUEST',
	);

	/** @var DoliDB */
	protected $db;

	/** @var User */
	protected $user;

	/** @var Translate */
	protected $langs;

	/** @var string 'session' | 'device' */
	protected $mode;

	/** @var DoliNovaDevice|null */
	protected $device;

	/** @var array<string,array{class:string,file:string}> Registry name => class/file */
	protected $actions = array();

	/** @var array<string,array{class:string,file:string}> Actions registered by third party modules (hook) */
	protected $hookActions = array();

	/** @var bool */
	protected $loaded = false;

	/**
	 * @param DoliDB              $db     Database handler
	 * @param User                $user   Authenticated user (empty User for public actions)
	 * @param Translate           $langs  Translator
	 * @param string              $mode   'session' or 'device'
	 * @param DoliNovaDevice|null $device Device (device mode)
	 */
	public function __construct($db, $user, $langs, $mode, $device = null)
	{
		$this->db = $db;
		$this->user = $user;
		$this->langs = $langs;
		$this->mode = ($mode === 'device') ? 'device' : 'session';
		$this->device = $device;
	}

	/**
	 * @return string
	 */
	public function getMode()
	{
		return $this->mode;
	}

	/**
	 * Register an action class (third party modules call this through the dolinovaRegisterActions hook,
	 * by adding entries to $parameters['actions'] instead).
	 *
	 * @param string $name  Action name (family.verb)
	 * @param string $class Class name
	 * @param string $file  Path for dol_include_once (ex: /mymodule/class/actions/MyAction.class.php)
	 * @return void
	 */
	public function registerAction($name, $class, $file)
	{
		if (preg_match('/^[a-z]+\.[a-z]+$/', $name)) {
			$this->actions[$name] = array('class' => $class, 'file' => $file);
		}
	}

	/**
	 * Build the registry: built-in actions then actions registered by hook "dolinovaRegisterActions"
	 * (context "dolinovagateway"). Built-in actions cannot be overridden.
	 *
	 * @return void
	 */
	protected function loadActions()
	{
		global $hookmanager;

		if ($this->loaded) {
			return;
		}
		$this->loaded = true;

		if (is_object($hookmanager)) {
			$hookmanager->initHooks(array('dolinovagateway'));
			$parameters = array('actions' => &$this->hookActions);
			$action = '';
			$hookmanager->executeHooks('dolinovaRegisterActions', $parameters, $this, $action);
		}
		foreach ($this->hookActions as $name => $def) {
			if (is_array($def) && !empty($def['class']) && !empty($def['file'])) {
				$this->registerAction($name, $def['class'], $def['file']);
			}
		}
		foreach (self::$builtinActions as $name => $class) {
			$this->actions[$name] = array(
				'class' => 'DoliNova'.$class,
				'file' => '/dolinova/class/actions/'.$class.'.class.php',
			);
		}
	}

	/**
	 * Instantiate the class of an action.
	 *
	 * @param string $name Action name
	 * @return array{0:DoliNovaActionInterface,1:string}|null Instance and class name, null if unknown
	 */
	public function getAction($name)
	{
		$this->loadActions();
		if (!isset($this->actions[$name])) {
			return null;
		}
		$def = $this->actions[$name];
		if (!class_exists($def['class'], false)) {
			dol_include_once($def['file']);
		}
		if (!class_exists($def['class'], false) || !in_array('DoliNovaActionInterface', class_implements($def['class']), true)) {
			dol_syslog(__METHOD__.' action class invalid for '.$name, LOG_ERR);
			return null;
		}
		return array(new $def['class'](), $def['class']);
	}

	/**
	 * Handle a raw HTTP request and return the response envelope.
	 *
	 * @param string $rawBody    Raw request body (JSON)
	 * @param string $httpMethod HTTP method
	 * @param array  $query      Query string parameters (GET whoami in session mode)
	 * @return array             Response envelope
	 */
	public function handleRaw($rawBody, $httpMethod = 'POST', array $query = array())
	{
		try {
			if (strlen((string) $rawBody) > self::MAX_BODY_BYTES) {
				throw new DoliNovaException('BAD_REQUEST', $this->msg('BAD_REQUEST'));
			}
			if (strtoupper($httpMethod) === 'GET') {
				if ($this->mode !== 'session') {
					throw new DoliNovaException('BAD_REQUEST', $this->msg('BAD_REQUEST'));
				}
				$req = array(
					'v' => isset($query['v']) ? (int) $query['v'] : null,
					'action' => isset($query['action']) ? (string) $query['action'] : '',
					'element' => isset($query['element']) ? (string) $query['element'] : null,
					'params' => array(),
				);
				$readOnly = true;
			} else {
				$req = json_decode((string) $rawBody, true);
				if (!is_array($req)) {
					throw new DoliNovaException('BAD_REQUEST', $this->msg('BAD_REQUEST'));
				}
				$readOnly = false;
			}
			return $this->handleRequest($req, $readOnly);
		} catch (DoliNovaException $e) {
			return $this->errorEnvelope($e);
		} catch (Throwable $e) {
			dol_syslog(__METHOD__.' '.$e->getMessage().' @'.$e->getFile().':'.$e->getLine(), LOG_ERR);
			return $this->errorEnvelope(new DoliNovaException('INTERNAL_ERROR', $this->msg('INTERNAL_ERROR')));
		}
	}

	/**
	 * Validate an envelope and dispatch it.
	 *
	 * @param array $req      Decoded envelope
	 * @param bool  $readOnly True when the transport is a GET (write actions refused)
	 * @return array          Response envelope
	 * @throws DoliNovaException
	 */
	public function handleRequest(array $req, $readOnly = false)
	{
		$req = $this->validateEnvelope($req);

		$found = $this->getAction($req['action']);
		if ($found === null) {
			throw new DoliNovaException('UNKNOWN_ACTION', $this->msg('UNKNOWN_ACTION'), 'action');
		}
		list($action, $class) = $found;

		if (!in_array($this->mode, $class::modes(), true)) {
			throw new DoliNovaException('FORBIDDEN', $this->msg('FORBIDDEN'));
		}

		if (empty($this->user->id) && !in_array($req['action'], self::$publicActions, true)) {
			throw new DoliNovaException($this->mode === 'session' ? 'SESSION_EXPIRED' : 'DEVICE_UNKNOWN', $this->msg($this->mode === 'session' ? 'SESSION_EXPIRED' : 'DEVICE_UNKNOWN'));
		}

		$isWrite = (bool) $class::isWrite();
		$needsCsrf = $isWrite || (method_exists($class, 'requiresCsrf') && $class::requiresCsrf());
		if ($needsCsrf) {
			if ($readOnly) {
				throw new DoliNovaException('BAD_REQUEST', $this->msg('BAD_REQUEST'));
			}
			if ($this->mode === 'session') {
				$this->checkCsrf($req);
			}
		}

		$req['_mode'] = $this->mode;
		$req['_device'] = $this->device;
		$req['_gateway'] = $this;
		if (!isset($req['_seq'])) {
			$req['_seq'] = null;
		}

		// sync.push is not isWrite() (batch of ops) but must still carry entity (N1/N5).
		$this->assertEntityMatch($req, $isWrite || $req['action'] === 'sync.push');

		if ($isWrite) {
			if (empty($req['opId']) || !dolinova_is_uuid($req['opId'])) {
				throw new DoliNovaException('BAD_REQUEST', $this->msg('BAD_REQUEST'), 'opId');
			}
			return $this->executeWrite($req, $action, $class);
		}
		return $this->executeRead($req, $action);
	}

	/**
	 * Run one write operation (used by sync.push): same code path as a direct write action.
	 *
	 * @param array $op Operation as an envelope (action, element, params, opId, _seq)
	 * @return array    Response envelope (ok / errors)
	 */
	public function runOperation(array $op)
	{
		try {
			$op = $this->validateEnvelope($op + array('v' => self::CONTRACT_VERSION));
			$found = $this->getAction($op['action']);
			if ($found === null) {
				throw new DoliNovaException('UNKNOWN_ACTION', $this->msg('UNKNOWN_ACTION'), 'action');
			}
			list($action, $class) = $found;
			if (!$class::isWrite() || $op['action'] === 'sync.push' || !in_array($this->mode, $class::modes(), true)) {
				throw new DoliNovaException('BAD_REQUEST', $this->msg('BAD_REQUEST'), 'action');
			}
			if (empty($op['opId']) || !dolinova_is_uuid($op['opId'])) {
				throw new DoliNovaException('BAD_REQUEST', $this->msg('BAD_REQUEST'), 'opId');
			}
			$op['_mode'] = $this->mode;
			$op['_device'] = $this->device;
			$op['_gateway'] = $this;
			$this->assertEntityMatch($op, true);
			return $this->executeWrite($op, $action, $class);
		} catch (DoliNovaException $e) {
			return $this->errorEnvelope($e);
		} catch (Throwable $e) {
			dol_syslog(__METHOD__.' '.$e->getMessage().' @'.$e->getFile().':'.$e->getLine(), LOG_ERR);
			return $this->errorEnvelope(new DoliNovaException('INTERNAL_ERROR', $this->msg('INTERNAL_ERROR')));
		}
	}

	/**
	 * Was an operation already applied (status done in the oplog)?
	 *
	 * @param string $opId Operation uuid
	 * @return bool
	 */
	public function isOperationDone($opId)
	{
		$row = $this->findOplog($opId);
		return $row !== null && $row->status === 'done';
	}

	/**
	 * Check version, action name and field types of an envelope and keep known keys only.
	 *
	 * @param array $req Raw decoded envelope
	 * @return array     Cleaned envelope
	 * @throws DoliNovaException
	 */
	protected function validateEnvelope(array $req)
	{
		if (!isset($req['v']) || !is_numeric($req['v'])) {
			throw new DoliNovaException('BAD_REQUEST', $this->msg('BAD_REQUEST'), 'v');
		}
		if (!in_array((int) $req['v'], self::$supportedVersions, true)) {
			throw new DoliNovaException('CLIENT_OUTDATED', $this->msg('CLIENT_OUTDATED'), 'v');
		}
		// Allow dotted action names with camelCase segments (ex: user.setGroups, dashboard.saveConfig).
		if (!isset($req['action']) || !is_string($req['action']) || !preg_match('/^[a-z]+(\.[a-z][a-zA-Z0-9]*)+$/', $req['action'])) {
			throw new DoliNovaException('BAD_REQUEST', $this->msg('BAD_REQUEST'), 'action');
		}
		if (isset($req['element']) && $req['element'] !== null && (!is_string($req['element']) || !preg_match('/^[a-z][a-z0-9_]*$/', $req['element']))) {
			throw new DoliNovaException('BAD_REQUEST', $this->msg('BAD_REQUEST'), 'element');
		}
		if (isset($req['params']) && !is_array($req['params'])) {
			throw new DoliNovaException('BAD_REQUEST', $this->msg('BAD_REQUEST'), 'params');
		}
		if (isset($req['opId']) && $req['opId'] !== null && !dolinova_is_uuid($req['opId'])) {
			throw new DoliNovaException('BAD_REQUEST', $this->msg('BAD_REQUEST'), 'opId');
		}
		$clean = array(
			'v' => (int) $req['v'],
			'action' => $req['action'],
			'element' => isset($req['element']) ? $req['element'] : null,
			'params' => isset($req['params']) ? $req['params'] : array(),
			'opId' => isset($req['opId']) ? $req['opId'] : null,
			'token' => (isset($req['token']) && is_string($req['token'])) ? $req['token'] : '',
		);
		if (isset($req['entity']) && $req['entity'] !== null && $req['entity'] !== '') {
			if (!is_numeric($req['entity']) || (int) $req['entity'] <= 0) {
				throw new DoliNovaException('BAD_REQUEST', $this->msg('BAD_REQUEST'), 'entity');
			}
			$clean['entity'] = (int) $req['entity'];
		}
		if (isset($req['_seq'])) {
			$clean['_seq'] = (int) $req['_seq'];
		}
		return $clean;
	}

	/**
	 * Refuse actions prepared for another entity than the current session/device entity.
	 * Writes (and sync.push) must carry `entity` so a stale tab cannot silently write into
	 * the wrong société. Applies equally in CLI smoke tests (N5).
	 *
	 * @param array $req     Clean envelope
	 * @param bool  $isWrite Whether this is a write action
	 * @return void
	 * @throws DoliNovaException
	 */
	protected function assertEntityMatch(array $req, $isWrite = false)
	{
		global $conf;

		$action = isset($req['action']) ? (string) $req['action'] : '';
		// entity.switch targets another entity; device.pair sets entity from the invite.
		if (in_array($action, array('entity.switch', 'device.pair'), true)) {
			return;
		}

		if (!isset($req['entity'])) {
			if ($isWrite) {
				throw new DoliNovaException('ENTITY_MISMATCH', $this->msg('ENTITY_MISMATCH'), 'entity');
			}
			return;
		}
		$current = isset($conf->entity) ? (int) $conf->entity : 1;
		if ((int) $req['entity'] !== $current) {
			throw new DoliNovaException('ENTITY_MISMATCH', $this->msg('ENTITY_MISMATCH'), 'entity');
		}
	}

	/**
	 * Session mode anti-CSRF: the body "token" must be the Dolibarr CSRF token (when the feature is enabled).
	 *
	 * @param array $req Envelope
	 * @return void
	 * @throws DoliNovaException
	 */
	protected function checkCsrf(array $req)
	{
		if (!getDolGlobalInt('MAIN_SECURITY_CSRF_WITH_TOKEN')) {
			return;
		}
		// CLI / NOSESSION harnesses have no browser CSRF cookie cycle.
		if (PHP_SAPI === 'cli' || defined('NOSESSION')) {
			return;
		}
		$token = isset($req['token']) ? (string) $req['token'] : '';
		$valid = false;
		if ($token !== '') {
			foreach (array(currentToken(), newToken()) as $candidate) {
				if ($candidate !== '' && hash_equals((string) $candidate, $token)) {
					$valid = true;
					break;
				}
			}
		}
		if (!$valid) {
			throw new DoliNovaException('CSRF_INVALID', $this->msg('CSRF_INVALID'));
		}
	}

	/**
	 * Current CSRF token of the session (created if the session has none yet).
	 *
	 * @return string
	 */
	public static function sessionCsrfToken()
	{
		if (empty($_SESSION['newtoken'])) {
			$_SESSION['newtoken'] = bin2hex(random_bytes(32));
		}
		if (empty($_SESSION['token'])) {
			$_SESSION['token'] = $_SESSION['newtoken'];
		}
		return (string) $_SESSION['newtoken'];
	}

	/**
	 * Run a read action.
	 *
	 * @param array                    $req    Envelope
	 * @param DoliNovaActionInterface  $action Action
	 * @return array
	 */
	protected function executeRead(array $req, $action)
	{
		$this->resetEvents();
		try {
			$data = $action->execute($this->db, $this->user, $this->langs, $req);
			return $this->okEnvelope($data);
		} catch (DoliNovaException $e) {
			return $this->errorEnvelope($e);
		} catch (Throwable $e) {
			dol_syslog(__METHOD__.' '.get_class($action).' '.$e->getMessage().' @'.$e->getFile().':'.$e->getLine(), LOG_ERR);
			return $this->errorEnvelope(new DoliNovaException('INTERNAL_ERROR', $this->msg('INTERNAL_ERROR')));
		}
	}

	/**
	 * Run a write action: replay of already done operations, transaction, oplog.
	 *
	 * @param array                   $req    Envelope (opId validated)
	 * @param DoliNovaActionInterface $action Action
	 * @param string                  $class  Action class
	 * @return array
	 */
	protected function executeWrite(array $req, $action, $class)
	{
		$existing = $this->findOplog($req['opId']);
		if ($existing !== null && $existing->status === 'done' && !empty($existing->response)) {
			$stored = json_decode($existing->response, true);
			if (is_array($stored)) {
				return $stored;
			}
		}

		$this->resetEvents();
		$this->db->begin();
		try {
			$data = $action->execute($this->db, $this->user, $this->langs, $req);
			$envelope = $this->okEnvelope($data);
			$fkObject = (is_array($data) && isset($data['id']) && is_numeric($data['id'])) ? (int) $data['id'] : null;
			if (!$this->saveOplog($req, 'done', $fkObject, $envelope, $existing)) {
				$this->db->rollback();
				// Concurrent request with the same opId won the race: replay its result
				$again = $this->findOplog($req['opId']);
				if ($again !== null && $again->status === 'done') {
					$stored = json_decode((string) $again->response, true);
					if (is_array($stored)) {
						return $stored;
					}
				}
				return $this->errorEnvelope(new DoliNovaException('INTERNAL_ERROR', $this->msg('INTERNAL_ERROR')));
			}
			if (!$this->db->commit()) {
				$this->db->rollback();
				return $this->errorEnvelope(new DoliNovaException('INTERNAL_ERROR', $this->msg('INTERNAL_ERROR')));
			}
			return $envelope;
		} catch (DoliNovaException $e) {
			$this->db->rollback();
			$envelope = $this->errorEnvelope($e);
			if (!in_array($e->getErrorCode(), self::$unrecordedCodes, true)) {
				$this->saveOplog($req, $e->getErrorCode() === 'CONFLICT' ? 'conflict' : 'rejected', null, $envelope, $existing);
			}
			return $envelope;
		} catch (Throwable $e) {
			$this->db->rollback();
			dol_syslog(__METHOD__.' '.get_class($action).' '.$e->getMessage().' @'.$e->getFile().':'.$e->getLine(), LOG_ERR);
			return $this->errorEnvelope(new DoliNovaException('INTERNAL_ERROR', $this->msg('INTERNAL_ERROR')));
		}
	}

	/**
	 * @param string $opId Operation uuid
	 * @return object|null Row (rowid, status, response)
	 */
	protected function findOplog($opId)
	{
		global $conf;

		$sql = "SELECT rowid, status, response FROM ".$this->db->prefix()."dolinova_oplog";
		$sql .= " WHERE entity = ".((int) $conf->entity)." AND op_uuid = '".$this->db->escape((string) $opId)."'";
		$res = $this->db->query($sql);
		if ($res && ($obj = $this->db->fetch_object($res))) {
			return $obj;
		}
		return null;
	}

	/**
	 * Insert or update the oplog row of an operation.
	 *
	 * @param array       $req      Envelope
	 * @param string      $status   done|rejected|conflict
	 * @param int|null    $fkObject Resulting object id
	 * @param array       $envelope Response envelope to store
	 * @param object|null $existing Existing row (non done) to update
	 * @return bool
	 */
	protected function saveOplog(array $req, $status, $fkObject, array $envelope, $existing)
	{
		global $conf;

		$json = json_encode($envelope, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
		if ($existing !== null) {
			$sql = "UPDATE ".$this->db->prefix()."dolinova_oplog SET status = '".$this->db->escape($status)."',";
			$sql .= " fk_object = ".($fkObject ? (int) $fkObject : 'NULL').", response = '".$this->db->escape($json)."',";
			$sql .= " date_creation = '".$this->db->idate(dol_now())."', fk_user = ".((int) $this->user->id);
			$sql .= " WHERE rowid = ".((int) $existing->rowid);
			return (bool) $this->db->query($sql);
		}
		$sql = "INSERT INTO ".$this->db->prefix()."dolinova_oplog";
		$sql .= " (entity, op_uuid, fk_device, fk_user, seq, action, element, fk_object, status, response, date_creation) VALUES (";
		$sql .= ((int) $conf->entity).", '".$this->db->escape($req['opId'])."', ";
		$sql .= (($this->device && $this->device->id) ? (int) $this->device->id : 'NULL').", ".((int) $this->user->id).", ";
		$sql .= (isset($req['_seq']) && $req['_seq'] !== null ? (int) $req['_seq'] : 'NULL').", ";
		$sql .= "'".$this->db->escape($req['action'])."', ".(!empty($req['element']) ? "'".$this->db->escape($req['element'])."'" : 'NULL').", ";
		$sql .= ($fkObject ? (int) $fkObject : 'NULL').", '".$this->db->escape($status)."', '".$this->db->escape($json)."', '".$this->db->idate(dol_now())."')";
		return (bool) $this->db->query($sql);
	}

	/**
	 * Empty the Dolibarr event messages so that only those raised by the action are returned as warnings.
	 *
	 * @return void
	 */
	protected function resetEvents()
	{
		if (isset($_SESSION['dol_events'])) {
			unset($_SESSION['dol_events']);
		}
	}

	/**
	 * Warnings raised with setEventMessages(..., 'warnings') during the action (then cleared).
	 *
	 * @return string[]
	 */
	protected function collectWarnings()
	{
		$warnings = array();
		if (!empty($_SESSION['dol_events']['warnings']) && is_array($_SESSION['dol_events']['warnings'])) {
			foreach ($_SESSION['dol_events']['warnings'] as $w) {
				$warnings[] = html_entity_decode((string) $w, ENT_QUOTES, 'UTF-8');
			}
		}
		unset($_SESSION['dol_events']);
		return $warnings;
	}

	/**
	 * @return array Envelope meta
	 */
	protected function meta()
	{
		global $conf;

		$compat = dolinova_compat();
		return array(
			'contractVersion' => self::CONTRACT_VERSION,
			'dolibarrVersion' => $compat->dolibarrVersion(),
			'dolinovaVersion' => dolinova_version(),
			'serverTime' => dolinova_iso(time()),
			'entity' => isset($conf->entity) ? (int) $conf->entity : 1,
		);
	}

	/**
	 * @param array|null $data Action result
	 * @return array
	 */
	public function okEnvelope($data)
	{
		return array(
			'ok' => true,
			'data' => $data === null ? new stdClass() : $data,
			'errors' => array(),
			'warnings' => $this->collectWarnings(),
			'meta' => $this->meta(),
		);
	}

	/**
	 * @param DoliNovaException $e Exception
	 * @return array
	 */
	public function errorEnvelope(DoliNovaException $e)
	{
		$data = $e->getData();
		return array(
			'ok' => false,
			'data' => empty($data) ? null : $data,
			'errors' => $e->toErrors(),
			'warnings' => $this->collectWarnings(),
			'meta' => $this->meta(),
		);
	}

	/**
	 * Translated generic message of an error code.
	 *
	 * @param string $code Contract error code
	 * @return string
	 */
	public function msg($code)
	{
		$key = 'DoliNovaErr'.str_replace(' ', '', ucwords(strtolower(str_replace('_', ' ', $code))));
		return $this->langs->transnoentitiesnoconv($key);
	}

	/**
	 * Send an envelope to the client and stop.
	 *
	 * @param array $envelope Envelope
	 * @param int   $httpCode HTTP status (200 for application responses)
	 * @return void
	 */
	public static function send(array $envelope, $httpCode = 200)
	{
		if (!headers_sent()) {
			http_response_code((int) $httpCode);
			header('Content-Type: application/json; charset=UTF-8');
			header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
			header('X-Content-Type-Options: nosniff');
		}
		print json_encode($envelope, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
	}

	/**
	 * Minimal error envelope for failures happening before a gateway can be built.
	 *
	 * @param string $code    Error code
	 * @param string $message Message
	 * @return array
	 */
	public static function bareError($code, $message)
	{
		return array(
			'ok' => false,
			'data' => null,
			'errors' => array(array('code' => $code, 'message' => $message)),
			'warnings' => array(),
			'meta' => array('contractVersion' => self::CONTRACT_VERSION, 'serverTime' => dolinova_iso(time())),
		);
	}
}
