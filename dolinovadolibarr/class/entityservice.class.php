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
 * \file       class/entityservice.class.php
 * \ingroup    dolinova
 * \brief      Multi-entity (holding / subsidiaries) registry on llx_entity.
 *
 * Isolation is the native Dolibarr entity column + getEntity(). This is not a full
 * replacement of the commercial MultiCompany module (sharing rules, templates…).
 * When MultiCompany is enabled, list/switch prefer its `$mc` API.
 */

require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
dol_include_once('/dolinova/lib/dolinova.lib.php');
dol_include_once('/dolinova/class/doliNovaException.class.php');

/**
 * Entity registry and session switch.
 */
class DoliNovaEntityService
{
	/** @var DoliDB */
	public $db;

	/** @var User */
	public $user;

	/** @var Translate */
	public $langs;

	/**
	 * @param DoliDB    $db
	 * @param User      $user
	 * @param Translate $langs
	 */
	public function __construct($db, $user, $langs)
	{
		$this->db = $db;
		$this->user = $user;
		$this->langs = $langs;
		$this->langs->loadLangs(array('main', 'admin', 'companies', 'dolinova@dolinova'));
	}

	/**
	 * Super admin: Dolibarr admin with entity = 0 (access to all entities).
	 *
	 * @return bool
	 */
	public function isSuperAdmin()
	{
		return dolinova_is_super_admin($this->user);
	}

	/**
	 * Entity-scoped admin (admin flag but user.entity > 0).
	 *
	 * @return bool
	 */
	public function isEntityAdmin()
	{
		return dolinova_is_entity_admin($this->user);
	}

	/**
	 * Ensure llx_entity exists and contains the main entity (id 1).
	 *
	 * @return void
	 */
	public function ensureRegistry()
	{
		global $conf;

		if (!$this->tableExists()) {
			$sql = "CREATE TABLE ".$this->db->prefix()."entity (";
			$sql .= "rowid integer AUTO_INCREMENT PRIMARY KEY NOT NULL,";
			$sql .= "label varchar(255) NOT NULL,";
			$sql .= "description text,";
			$sql .= "datec datetime,";
			$sql .= "tms timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,";
			$sql .= "active tinyint DEFAULT 1 NOT NULL,";
			$sql .= "options text";
			$sql .= ") ENGINE=innodb";
			$this->db->query($sql);
		}

		$res = $this->db->query("SELECT rowid FROM ".$this->db->prefix()."entity WHERE rowid = 1");
		if ($res && $this->db->num_rows($res) === 0) {
			$label = getDolGlobalString('MAIN_INFO_SOCIETE_NOM');
			if ($label === '') {
				$label = 'Entity 1';
			}
			$sql = "INSERT INTO ".$this->db->prefix()."entity (rowid, label, description, datec, active)";
			$sql .= " VALUES (1, '".$this->db->escape($label)."', '', '".$this->db->idate(dol_now())."', 1)";
			$this->db->query($sql);
			// Keep auto-increment ahead of 1
			$this->db->query("ALTER TABLE ".$this->db->prefix()."entity AUTO_INCREMENT = 2");
		} else {
			// Keep label of entity 1 in sync with main company name when still on entity 1 consts
			$label = getDolGlobalString('MAIN_INFO_SOCIETE_NOM');
			if ($label !== '' && (int) $conf->entity === 1) {
				$this->db->query("UPDATE ".$this->db->prefix()."entity SET label = '".$this->db->escape($label)."' WHERE rowid = 1");
			}
		}
	}

	/**
	 * @return bool
	 */
	public function tableExists()
	{
		$res = $this->db->query("SHOW TABLES LIKE '".$this->db->escape($this->db->prefix()."entity")."'");
		return $res && $this->db->num_rows($res) > 0;
	}

	/**
	 * Entities the current user may see / switch to.
	 *
	 * @param bool $activeOnly
	 * @return array<int,array{id:int,label:string,description:string,active:bool,isCurrent:bool}>
	 */
	public function listEntities($activeOnly = true)
	{
		global $conf, $mc;

		$this->ensureRegistry();

		if (isModEnabled('multicompany') && isset($mc) && is_object($mc) && method_exists($mc, 'getEntitiesList')) {
			$raw = $mc->getEntitiesList(true, false, true);
			$out = array();
			if (is_array($raw)) {
				foreach ($raw as $id => $label) {
					$id = (int) $id;
					if (!$this->userCanAccess($id)) {
						continue;
					}
					$out[] = array(
						'id' => $id,
						'label' => (string) $label,
						'description' => '',
						'active' => true,
						'isCurrent' => ($id === (int) $conf->entity),
					);
				}
			}
			return $out;
		}

		$sql = "SELECT rowid, label, description, active FROM ".$this->db->prefix()."entity";
		if ($activeOnly) {
			$sql .= " WHERE active = 1";
		}
		$sql .= " ORDER BY rowid ASC";
		$res = $this->db->query($sql);
		$out = array();
		if ($res) {
			while ($obj = $this->db->fetch_object($res)) {
				$id = (int) $obj->rowid;
				if (!$this->userCanAccess($id)) {
					continue;
				}
				if ($activeOnly && empty($obj->active)) {
					continue;
				}
				$out[] = array(
					'id' => $id,
					'label' => (string) $obj->label,
					'description' => (string) $obj->description,
					'active' => !empty($obj->active),
					'isCurrent' => ($id === (int) $conf->entity),
				);
			}
		}
		return $out;
	}

	/**
	 * @param int $entityId
	 * @return bool
	 */
	public function userCanAccess($entityId)
	{
		$entityId = (int) $entityId;
		if ($entityId <= 0) {
			return false;
		}
		$userEntity = (int) $this->user->entity;
		if ($userEntity === 0) {
			return true; // all entities
		}
		return $userEntity === $entityId;
	}

	/**
	 * Create a new entity (subsidiary). Copies essential company constants from the source entity.
	 *
	 * @param string $label
	 * @param string $description
	 * @param int    $sourceEntity Entity to copy setup from (default 1 = main)
	 * @return array{id:int,label:string}
	 * @throws DoliNovaException
	 */
	public function create($label, $description = '', $sourceEntity = 1)
	{
		global $conf;

		if (!$this->isSuperAdmin()) {
			throw new DoliNovaException('FORBIDDEN', $this->langs->transnoentitiesnoconv('DoliNovaErrForbidden'));
		}
		if (isModEnabled('multicompany')) {
			throw new DoliNovaException(
				'BAD_REQUEST',
				$this->langs->transnoentitiesnoconv('DoliNovaErrEntityUseMultiCompany')
			);
		}

		$label = trim((string) $label);
		if ($label === '') {
			throw new DoliNovaException('VALIDATION_FAILED', $this->langs->transnoentitiesnoconv('ErrorFieldRequired', $this->langs->transnoentitiesnoconv('Label')), 'label');
		}

		$this->ensureRegistry();
		$sourceEntity = max(1, (int) $sourceEntity);

		$this->db->begin();
		$sql = "INSERT INTO ".$this->db->prefix()."entity (label, description, datec, active)";
		$sql .= " VALUES ('".$this->db->escape($label)."', '".$this->db->escape((string) $description)."', '".$this->db->idate(dol_now())."', 1)";
		$res = $this->db->query($sql);
		if (!$res) {
			$this->db->rollback();
			throw new DoliNovaException('INTERNAL_ERROR', $this->langs->transnoentitiesnoconv('DoliNovaErrInternalError'));
		}
		$id = (int) $this->db->last_insert_id($this->db->prefix().'entity');
		if ($id <= 0) {
			$this->db->rollback();
			throw new DoliNovaException('INTERNAL_ERROR', $this->langs->transnoentitiesnoconv('DoliNovaErrInternalError'));
		}

		try {
			$this->copyConstants($sourceEntity, $id, $label);
			$this->copyAccess($sourceEntity, $id);
			$this->ensureDirectories($id);
			$this->db->commit();
		} catch (Throwable $e) {
			$this->db->rollback();
			if ($e instanceof DoliNovaException) {
				throw $e;
			}
			throw new DoliNovaException('INTERNAL_ERROR', $this->langs->transnoentitiesnoconv('DoliNovaErrInternalError'));
		}

		return array('id' => $id, 'label' => $label);
	}

	/**
	 * @param int         $id
	 * @param array       $fields label, description, active
	 * @return array{id:int,label:string,description:string,active:bool}
	 * @throws DoliNovaException
	 */
	public function update($id, array $fields)
	{
		if (!$this->isSuperAdmin()) {
			throw new DoliNovaException('FORBIDDEN', $this->langs->transnoentitiesnoconv('DoliNovaErrForbidden'));
		}
		if (isModEnabled('multicompany')) {
			throw new DoliNovaException('BAD_REQUEST', $this->langs->transnoentitiesnoconv('DoliNovaErrEntityUseMultiCompany'));
		}

		$id = (int) $id;
		$row = $this->fetch($id);
		if ($row === null) {
			throw new DoliNovaException('NOT_FOUND', $this->langs->transnoentitiesnoconv('DoliNovaErrNotFound'));
		}
		if ($id === 1 && array_key_exists('active', $fields) && empty($fields['active'])) {
			throw new DoliNovaException('VALIDATION_FAILED', $this->langs->transnoentitiesnoconv('DoliNovaErrEntityMainActive'), 'active');
		}

		$label = array_key_exists('label', $fields) ? trim((string) $fields['label']) : $row['label'];
		$description = array_key_exists('description', $fields) ? (string) $fields['description'] : $row['description'];
		$active = array_key_exists('active', $fields) ? (!empty($fields['active']) ? 1 : 0) : ($row['active'] ? 1 : 0);
		if ($label === '') {
			throw new DoliNovaException('VALIDATION_FAILED', $this->langs->transnoentitiesnoconv('ErrorFieldRequired', $this->langs->transnoentitiesnoconv('Label')), 'label');
		}

		$sql = "UPDATE ".$this->db->prefix()."entity SET";
		$sql .= " label = '".$this->db->escape($label)."',";
		$sql .= " description = '".$this->db->escape($description)."',";
		$sql .= " active = ".((int) $active);
		$sql .= " WHERE rowid = ".$id;
		if (!$this->db->query($sql)) {
			throw new DoliNovaException('INTERNAL_ERROR', $this->langs->transnoentitiesnoconv('DoliNovaErrInternalError'));
		}

		// Mirror label into company name constant of that entity
		dolibarr_set_const($this->db, 'MAIN_INFO_SOCIETE_NOM', $label, 'chaine', 0, '', $id);

		return array(
			'id' => $id,
			'label' => $label,
			'description' => $description,
			'active' => (bool) $active,
		);
	}

	/**
	 * Switch the current session (and $conf) to another entity.
	 *
	 * @param int $entityId
	 * @return array{id:int,label:string}
	 * @throws DoliNovaException
	 */
	public function switchTo($entityId)
	{
		global $conf, $mc, $user;

		$entityId = (int) $entityId;
		if (!$this->userCanAccess($entityId)) {
			throw new DoliNovaException('FORBIDDEN', $this->langs->transnoentitiesnoconv('DoliNovaErrForbidden'));
		}

		$this->ensureRegistry();
		$row = $this->fetch($entityId);
		if ($row === null || empty($row['active'])) {
			throw new DoliNovaException('NOT_FOUND', $this->langs->transnoentitiesnoconv('DoliNovaErrNotFound'));
		}

		// Native multi-entity: ensure permission defs + admin rights exist on the target
		// (entities created before 0.5.3, or incomplete Multicomany-less setups).
		if (!isModEnabled('multicompany')) {
			$this->ensureAccessForEntity($entityId);
		}

		if (isModEnabled('multicompany') && isset($mc) && is_object($mc) && method_exists($mc, 'switchEntity')) {
			$mc->switchEntity($entityId);
		} else {
			$_SESSION['dol_entity'] = $entityId;
			$conf->entity = $entityId; // force even if already equal (reload consts)
			$conf->setValues($this->db);
		}

		// Force-reload rights cache for the new entity (getrights() alone is a no-op when already loaded).
		if (is_object($user)) {
			$user->all_permissions_are_loaded = 0;
			if (isset($user->_tab_loaded) && is_array($user->_tab_loaded)) {
				$user->_tab_loaded = array();
			}
			$user->rights = new stdClass();
			if (method_exists($user, 'loadRights')) {
				$user->loadRights('', 1);
			} elseif (method_exists($user, 'getrights')) {
				$user->getrights('', 1);
			}
		}
		$this->user = $user;

		$label = $row['label'];
		if (getDolGlobalString('MAIN_INFO_SOCIETE_NOM') !== '') {
			$label = getDolGlobalString('MAIN_INFO_SOCIETE_NOM');
		}

		return array('id' => $entityId, 'label' => $label);
	}

	/**
	 * @param int $id
	 * @return array{id:int,label:string,description:string,active:bool}|null
	 */
	public function fetch($id)
	{
		$id = (int) $id;
		if ($id <= 0 || !$this->tableExists()) {
			return null;
		}
		$res = $this->db->query("SELECT rowid, label, description, active FROM ".$this->db->prefix()."entity WHERE rowid = ".$id);
		if (!$res || !($obj = $this->db->fetch_object($res))) {
			return null;
		}
		return array(
			'id' => (int) $obj->rowid,
			'label' => (string) $obj->label,
			'description' => (string) $obj->description,
			'active' => !empty($obj->active),
		);
	}

	/**
	 * Copy company / locale constants and enabled modules from one entity to another.
	 *
	 * @param int    $from
	 * @param int    $to
	 * @param string $newLabel
	 * @return void
	 */
	protected function copyConstants($from, $to, $newLabel)
	{
		$from = (int) $from;
		$to = (int) $to;
		$keys = array(
			'MAIN_INFO_SOCIETE_NOM',
			'MAIN_INFO_SOCIETE_ADDRESS',
			'MAIN_INFO_SOCIETE_TOWN',
			'MAIN_INFO_SOCIETE_ZIP',
			'MAIN_INFO_SOCIETE_COUNTRY',
			'MAIN_INFO_SOCIETE_STATE',
			'MAIN_INFO_SOCIETE_TEL',
			'MAIN_INFO_SOCIETE_FAX',
			'MAIN_INFO_SOCIETE_MAIL',
			'MAIN_INFO_SOCIETE_WEB',
			'MAIN_INFO_SOCIETE_OBJECT',
			'MAIN_INFO_CAPITAL',
			'MAIN_INFO_SOCIETE_FORME_JURIDIQUE',
			'MAIN_MONNAIE',
			'MAIN_LANG_DEFAULT',
		);

		foreach ($keys as $name) {
			$res = $this->db->query("SELECT value, type, note, visible FROM ".$this->db->prefix()."const WHERE name = '".$this->db->escape($name)."' AND entity = ".$from." LIMIT 1");
			if ($res && ($obj = $this->db->fetch_object($res))) {
				$value = ($name === 'MAIN_INFO_SOCIETE_NOM') ? $newLabel : (string) $obj->value;
				dolibarr_set_const($this->db, $name, $value, $obj->type ?: 'chaine', (int) $obj->visible, (string) $obj->note, $to);
			} elseif ($name === 'MAIN_INFO_SOCIETE_NOM') {
				dolibarr_set_const($this->db, $name, $newLabel, 'chaine', 0, '', $to);
			}
		}

		// Enabled modules of the source entity
		$res = $this->db->query("SELECT name, value, type, note, visible FROM ".$this->db->prefix()."const WHERE entity = ".$from." AND name LIKE 'MAIN_MODULE_%' AND name NOT LIKE 'MAIN_MODULE_%_TPL'");
		if ($res) {
			while ($obj = $this->db->fetch_object($res)) {
				if ($obj->name === 'MAIN_MODULE_MULTICOMPANY') {
					continue;
				}
				dolibarr_set_const($this->db, $obj->name, $obj->value, $obj->type ?: 'chaine', (int) $obj->visible, (string) $obj->note, $to);
			}
		}
	}

	/**
	 * @param int $entityId
	 * @return void
	 */
	protected function ensureDirectories($entityId)
	{
		$entityId = (int) $entityId;
		$root = DOL_DATA_ROOT;
		if (empty($root) || !is_dir($root)) {
			return;
		}
		$dirs = array(
			$root.'/'.$entityId,
			$root.'/'.$entityId.'/societe',
			$root.'/'.$entityId.'/ecm',
		);
		foreach ($dirs as $dir) {
			if (!is_dir($dir)) {
				dol_mkdir($dir);
			}
		}
	}

	/**
	 * Make sure an entity can be used in session: rights_def + rights for global/admin users.
	 * Idempotent — safe to call on every switch.
	 *
	 * @param int $entityId
	 * @param int $sourceEntity
	 * @return void
	 */
	public function ensureAccessForEntity($entityId, $sourceEntity = 1)
	{
		$entityId = (int) $entityId;
		$sourceEntity = max(1, (int) $sourceEntity);
		if ($entityId <= 0 || $entityId === $sourceEntity) {
			return;
		}
		// Module flags must exist or isModEnabled() fails after switch
		$res = $this->db->query("SELECT COUNT(*) as c FROM ".$this->db->prefix()."const WHERE entity = ".$entityId." AND name = 'MAIN_MODULE_DOLINOVA'");
		$obj = $res ? $this->db->fetch_object($res) : null;
		if (!$obj || (int) $obj->c === 0) {
			$label = '';
			$row = $this->fetch($entityId);
			if ($row !== null) {
				$label = $row['label'];
			}
			$this->copyConstants($sourceEntity, $entityId, $label !== '' ? $label : 'Entity '.$entityId);
		}
		$this->copyAccess($sourceEntity, $entityId);
	}

	/**
	 * Duplicate permission definitions and grant them to global users (entity=0) and admins.
	 * Dolibarr loads rights with `r.entity = conf->entity AND ur.entity = conf->entity`.
	 *
	 * @param int $from
	 * @param int $to
	 * @return void
	 */
	protected function copyAccess($from, $to)
	{
		$from = (int) $from;
		$to = (int) $to;
		if ($from <= 0 || $to <= 0 || $from === $to) {
			return;
		}

		// rights_def: PK (id, entity) — same permission ids, new entity slice
		$sql = "INSERT IGNORE INTO ".$this->db->prefix()."rights_def";
		$sql .= " (id, entity, libelle, module, module_origin, module_position, family, family_position, perms, subperms, type, bydefault, enabled)";
		$sql .= " SELECT id, ".$to.", libelle, module, module_origin, module_position, family, family_position, perms, subperms, type, bydefault, enabled";
		$sql .= " FROM ".$this->db->prefix()."rights_def WHERE entity = ".$from;
		$this->db->query($sql);

		// Direct user rights: global users (entity 0) + admins that already have rights on source
		$sql = "INSERT IGNORE INTO ".$this->db->prefix()."user_rights (entity, fk_user, fk_id)";
		$sql .= " SELECT ".$to.", ur.fk_user, ur.fk_id";
		$sql .= " FROM ".$this->db->prefix()."user_rights as ur";
		$sql .= " INNER JOIN ".$this->db->prefix()."user as u ON u.rowid = ur.fk_user";
		$sql .= " WHERE ur.entity = ".$from;
		$sql .= " AND (u.entity = 0 OR u.admin = 1)";
		$this->db->query($sql);

		// Always grant current actor their source rights on the new entity (if any)
		if (!empty($this->user->id)) {
			$sql = "INSERT IGNORE INTO ".$this->db->prefix()."user_rights (entity, fk_user, fk_id)";
			$sql .= " SELECT ".$to.", ur.fk_user, ur.fk_id";
			$sql .= " FROM ".$this->db->prefix()."user_rights as ur";
			$sql .= " WHERE ur.entity = ".$from." AND ur.fk_user = ".((int) $this->user->id);
			$this->db->query($sql);
		}

		// Group rights (same entity scoping as user_rights)
		$res = $this->db->query("SHOW TABLES LIKE '".$this->db->escape($this->db->prefix()."usergroup_rights")."'");
		if ($res && $this->db->num_rows($res) > 0) {
			$sql = "INSERT IGNORE INTO ".$this->db->prefix()."usergroup_rights (entity, fk_usergroup, fk_id)";
			$sql .= " SELECT ".$to.", gr.fk_usergroup, gr.fk_id";
			$sql .= " FROM ".$this->db->prefix()."usergroup_rights as gr";
			$sql .= " WHERE gr.entity = ".$from;
			$this->db->query($sql);
		}
	}
}
