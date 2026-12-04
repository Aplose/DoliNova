<?php
/* Copyright (C) 2026 Aplose <https://www.aplose.fr>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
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
 * \brief      Multi-entity registry on llx_dolinova_entity (never llx_entity / MultiCompany).
 *
 * Isolation uses Dolibarr's entity column with **strict** `$conf->entity` filtering in the
 * gateway (no MultiCompany sharing expansion). When MultiCompany is enabled, list/switch
 * prefer its `$mc` API and this table is never read or written.
 */

require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
dol_include_once('/dolinova/lib/dolinova.lib.php');
dol_include_once('/dolinova/class/doliNovaException.class.php');

/**
 * Entity registry and session switch.
 */
class DoliNovaEntityService
{
	/** Table name without prefix (DoliNova-owned). */
	const TABLE = 'dolinova_entity';

	/** Fine-grained element sharing (imported from MultiCompany). */
	const TABLE_ELEMENT_SHARING = 'dolinova_entity_element_sharing';

	/** Third-party ↔ entity mapping (imported from MultiCompany). */
	const TABLE_THIRDPARTY = 'dolinova_entity_thirdparty';

	/** Const set once after first access seed for an entity. */
	const INIT_CONST = 'DOLINOVA_ENTITY_INITIALIZED';

	/**
	 * Setup constants copied after module activation (whitelist).
	 * @var string[]
	 */
	protected static $setupConstWhitelist = array(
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
		'SOCIETE_CODECLIENT_ADDON',
		'SOCIETE_CODECOMPTE_ADDON',
		'PROPALE_ADDON',
		'PROPALE_ADDON_PDF',
		'COMMANDE_ADDON',
		'COMMANDE_ADDON_PDF',
		'FACTURE_ADDON',
		'FACTURE_ADDON_PDF',
		'FICHINTER_ADDON',
		'PROJECT_ADDON',
		'TICKET_ADDON',
		'EXPENSEREPORT_ADDON',
		'CONTRACT_ADDON',
	);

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
	 * @return bool
	 */
	public function isSuperAdmin()
	{
		return dolinova_is_super_admin($this->user);
	}

	/**
	 * @return bool
	 */
	public function isEntityAdmin()
	{
		return dolinova_is_entity_admin($this->user);
	}

	/**
	 * MultiCompany owns entity switching — never touch our registry then.
	 *
	 * @return bool
	 */
	public function usesMultiCompany()
	{
		global $mc;
		return isModEnabled('multicompany') && isset($mc) && is_object($mc);
	}

	/**
	 * Ensure entity 1 exists in llx_dolinova_entity (INSERT only, no DDL).
	 * Prefer calling from module init()/update — not on every whoami (N4).
	 *
	 * @return void
	 */
	public function ensureMainEntityRow()
	{
		if ($this->usesMultiCompany()) {
			return;
		}
		if (!$this->tableExists(self::TABLE)) {
			return; // SQL install / update not applied yet
		}
		$res = $this->db->query("SELECT rowid FROM ".$this->db->prefix().self::TABLE." WHERE rowid = 1");
		if ($res && $this->db->num_rows($res) === 0) {
			$label = getDolGlobalString('MAIN_INFO_SOCIETE_NOM');
			if ($label === '') {
				$label = 'Entity 1';
			}
			$sql = "INSERT INTO ".$this->db->prefix().self::TABLE." (rowid, label, description, datec, active, visible, rang)";
			$sql .= " VALUES (1, '".$this->db->escape($label)."', '', '".$this->db->idate(dol_now())."', 1, 1, 0)";
			$this->db->query($sql);
		}
	}

	/**
	 * Copy rows from a DoliNova-shaped llx_entity into llx_dolinova_entity (idempotent).
	 * Never drops llx_entity (may belong to MultiCompany when the module is installed but inactive) — N3.
	 *
	 * @return void
	 */
	public function migrateLegacyEntityTable()
	{
		if ($this->usesMultiCompany()) {
			return;
		}
		if (!$this->tableExists('entity') || !$this->tableExists(self::TABLE)) {
			return;
		}
		if (!$this->isDoliNovaLegacyEntityTable()) {
			return;
		}
		$sql = "INSERT INTO ".$this->db->prefix().self::TABLE." (rowid, label, description, datec, tms, active, options)";
		$sql .= " SELECT e.rowid, e.label, e.description, e.datec, e.tms, e.active, e.options";
		$sql .= " FROM ".$this->db->prefix()."entity as e";
		$sql .= " WHERE NOT EXISTS (SELECT 1 FROM ".$this->db->prefix().self::TABLE." d WHERE d.rowid = e.rowid)";
		$this->db->query($sql);
		// Intentionally no DDLDropTable('entity') — admin removes leftover via check-module warning.
	}

	/**
	 * @return bool True if llx_entity looks like DoliNova's old schema (exact column set).
	 */
	protected function isDoliNovaLegacyEntityTable()
	{
		$cols = $this->tableColumns('entity');
		if (empty($cols)) {
			return false;
		}
		sort($cols);
		$expected = array('active', 'datec', 'description', 'label', 'options', 'rowid', 'tms');
		return $cols === $expected;
	}

	/**
	 * Leftover llx_entity while MultiCompany is off — warn in check-module (N3).
	 *
	 * @return bool
	 */
	public function hasLeftoverEntityTable()
	{
		if ($this->usesMultiCompany()) {
			return false;
		}
		return $this->tableExists('entity');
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

		if ($this->usesMultiCompany() && method_exists($mc, 'getEntitiesList')) {
			$raw = $mc->getEntitiesList(true, false, true);
			$out = array();
			if (is_array($raw)) {
				// MultiCompany already filters by user — do not re-filter with user.entity (review #7).
				foreach ($raw as $id => $label) {
					$id = (int) $id;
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

		// Read-only: no migrate / seed here (N4) — done in modDoliNova::init().
		if (!$this->tableExists(self::TABLE)) {
			return array(array(
				'id' => (int) $conf->entity,
				'label' => getDolGlobalString('MAIN_INFO_SOCIETE_NOM') ?: ('Entity '.(int) $conf->entity),
				'description' => '',
				'active' => true,
				'isCurrent' => true,
			));
		}

		$destCols = $this->tableColumns(self::TABLE);
		$hasUrl = in_array('url', $destCols, true);
		$hasVisible = in_array('visible', $destCols, true);
		$hasRang = in_array('rang', $destCols, true);

		$sql = "SELECT rowid, label, description, active";
		$sql .= $hasUrl ? ", url" : ", NULL as url";
		$sql .= $hasVisible ? ", visible" : ", 1 as visible";
		$sql .= $hasRang ? ", rang" : ", 0 as rang";
		$sql .= " FROM ".$this->db->prefix().self::TABLE;
		$where = array();
		if ($activeOnly) {
			$where[] = "active = 1";
			if ($hasVisible) {
				$where[] = "visible = 1";
			}
		}
		if (!empty($where)) {
			$sql .= " WHERE ".implode(' AND ', $where);
		}
		$sql .= $hasRang ? " ORDER BY rang ASC, rowid ASC" : " ORDER BY rowid ASC";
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
					'url' => isset($obj->url) ? (string) $obj->url : '',
					'active' => !empty($obj->active),
					'visible' => (int) $obj->visible,
					'rang' => (int) $obj->rang,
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
			return true;
		}
		return $userEntity === $entityId;
	}

	/**
	 * Create a new entity (subsidiary).
	 *
	 * @param string $label
	 * @param string $description
	 * @param int    $sourceEntity
	 * @return array{id:int,label:string}
	 * @throws DoliNovaException
	 */
	public function create($label, $description = '', $sourceEntity = 1)
	{
		if (!$this->isSuperAdmin()) {
			throw new DoliNovaException('FORBIDDEN', $this->langs->transnoentitiesnoconv('DoliNovaErrForbidden'));
		}
		if ($this->usesMultiCompany()) {
			throw new DoliNovaException('BAD_REQUEST', $this->langs->transnoentitiesnoconv('DoliNovaErrEntityUseMultiCompany'));
		}

		$label = trim((string) $label);
		if ($label === '') {
			throw new DoliNovaException('VALIDATION_FAILED', $this->langs->transnoentitiesnoconv('ErrorFieldRequired', $this->langs->transnoentitiesnoconv('Label')), 'label');
		}
		if (!$this->tableExists(self::TABLE)) {
			throw new DoliNovaException('INTERNAL_ERROR', $this->langs->transnoentitiesnoconv('DoliNovaErrInternalError'));
		}

		$this->ensureMainEntityRow();
		$sourceEntity = max(1, (int) $sourceEntity);
		$rang = 0;
		$rres = $this->db->query("SELECT COALESCE(MAX(rang), 0) as m FROM ".$this->db->prefix().self::TABLE);
		if ($rres && ($robj = $this->db->fetch_object($rres))) {
			$rang = ((int) $robj->m) + 1;
		}
		$fkUser = !empty($this->user->id) ? (int) $this->user->id : 'NULL';

		$this->db->begin();
		$sql = "INSERT INTO ".$this->db->prefix().self::TABLE." (label, description, datec, fk_user_creat, active, visible, rang)";
		$sql .= " VALUES ('".$this->db->escape($label)."', '".$this->db->escape((string) $description)."', '".$this->db->idate(dol_now())."', ".$fkUser.", 1, 1, ".$rang.")";
		$res = $this->db->query($sql);
		if (!$res) {
			$this->db->rollback();
			throw new DoliNovaException('INTERNAL_ERROR', $this->langs->transnoentitiesnoconv('DoliNovaErrInternalError'));
		}
		$id = (int) $this->db->last_insert_id($this->db->prefix().self::TABLE);
		if ($id <= 0) {
			$this->db->rollback();
			throw new DoliNovaException('INTERNAL_ERROR', $this->langs->transnoentitiesnoconv('DoliNovaErrInternalError'));
		}

		try {
			$this->activateModulesLikeSource($sourceEntity, $id);
			$this->copySetupConstants($sourceEntity, $id, $label);
			$this->seedAccessOnce($sourceEntity, $id);
			$this->ensureDirectories($id);
			dolibarr_set_const($this->db, self::INIT_CONST, '1', 'chaine', 0, 'DoliNova entity seeded', $id);
			$this->db->commit();
		} catch (Throwable $e) {
			$this->db->rollback();
			if ($e instanceof DoliNovaException) {
				throw $e;
			}
			dol_syslog(__METHOD__.' '.$e->getMessage(), LOG_ERR);
			throw new DoliNovaException('INTERNAL_ERROR', $this->langs->transnoentitiesnoconv('DoliNovaErrInternalError'));
		}

		return array('id' => $id, 'label' => $label);
	}

	/**
	 * @param int   $id
	 * @param array $fields
	 * @return array{id:int,label:string,description:string,active:bool}
	 * @throws DoliNovaException
	 */
	public function update($id, array $fields)
	{
		if (!$this->isSuperAdmin()) {
			throw new DoliNovaException('FORBIDDEN', $this->langs->transnoentitiesnoconv('DoliNovaErrForbidden'));
		}
		if ($this->usesMultiCompany()) {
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

		$sql = "UPDATE ".$this->db->prefix().self::TABLE." SET";
		$sql .= " label = '".$this->db->escape($label)."',";
		$sql .= " description = '".$this->db->escape($description)."',";
		$sql .= " active = ".((int) $active);
		$sql .= " WHERE rowid = ".$id;
		if (!$this->db->query($sql)) {
			throw new DoliNovaException('INTERNAL_ERROR', $this->langs->transnoentitiesnoconv('DoliNovaErrInternalError'));
		}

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

		if ($this->usesMultiCompany()) {
			if (!is_object($mc) || !method_exists($mc, 'switchEntity')) {
				throw new DoliNovaException('FORBIDDEN', $this->langs->transnoentitiesnoconv('DoliNovaErrForbidden'));
			}
			// Honour MultiCompany access checks (inactive → -1, no right → -2).
			$ret = $mc->switchEntity($entityId);
			if ((int) $ret <= 0 || (int) $conf->entity !== $entityId) {
				$code = ((int) $ret === -1) ? 'NOT_FOUND' : 'FORBIDDEN';
				throw new DoliNovaException($code, $this->langs->transnoentitiesnoconv($code === 'NOT_FOUND' ? 'DoliNovaErrNotFound' : 'DoliNovaErrForbidden'));
			}
		} else {
			if (!$this->userCanAccess($entityId)) {
				throw new DoliNovaException('FORBIDDEN', $this->langs->transnoentitiesnoconv('DoliNovaErrForbidden'));
			}
			$row = $this->fetch($entityId);
			if ($row === null || empty($row['active'])) {
				throw new DoliNovaException('NOT_FOUND', $this->langs->transnoentitiesnoconv('DoliNovaErrNotFound'));
			}
			// Seed access only once for pre-1.4 entities — never re-copy rights (review #2).
			$this->ensureAccessForEntity($entityId);
			$_SESSION['dol_entity'] = $entityId;
			$conf->entity = $entityId;
			$conf->setValues($this->db);
			$company = getDolGlobalString('MAIN_INFO_SOCIETE_NOM');
			if ($company !== '') {
				$_SESSION['dol_company'] = $company;
			}
		}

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

		$label = getDolGlobalString('MAIN_INFO_SOCIETE_NOM');
		if ($label === '') {
			$row = $this->fetch($entityId);
			$label = $row ? $row['label'] : ('Entity '.$entityId);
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
		if ($id <= 0 || $this->usesMultiCompany() || !$this->tableExists(self::TABLE)) {
			return null;
		}
		$res = $this->db->query("SELECT rowid, label, description, url, active, visible, rang, options, fk_user_creat FROM ".$this->db->prefix().self::TABLE." WHERE rowid = ".$id);
		if (!$res || !($obj = $this->db->fetch_object($res))) {
			return null;
		}
		return array(
			'id' => (int) $obj->rowid,
			'label' => (string) $obj->label,
			'description' => (string) $obj->description,
			'url' => isset($obj->url) ? (string) $obj->url : '',
			'active' => !empty($obj->active),
			'visible' => isset($obj->visible) ? (int) $obj->visible : 1,
			'rang' => isset($obj->rang) ? (int) $obj->rang : 0,
			'options' => isset($obj->options) ? (string) $obj->options : '',
			'fk_user_creat' => isset($obj->fk_user_creat) ? (int) $obj->fk_user_creat : 0,
		);
	}

	/**
	 * Seed rights_def + creator/global-user rights once if missing (legacy entities).
	 *
	 * @param int $entityId
	 * @param int $sourceEntity
	 * @return void
	 */
	public function ensureAccessForEntity($entityId, $sourceEntity = 1)
	{
		$entityId = (int) $entityId;
		$sourceEntity = max(1, (int) $sourceEntity);
		if ($entityId <= 0 || $entityId === $sourceEntity || $this->usesMultiCompany()) {
			return;
		}
		$already = dolibarr_get_const($this->db, self::INIT_CONST, $entityId);
		if (!empty($already)) {
			return;
		}
		// rights_def empty → first-time seed
		$res = $this->db->query("SELECT COUNT(*) as c FROM ".$this->db->prefix()."rights_def WHERE entity = ".$entityId);
		$obj = $res ? $this->db->fetch_object($res) : null;
		if ($obj && (int) $obj->c > 0) {
			dolibarr_set_const($this->db, self::INIT_CONST, '1', 'chaine', 0, 'DoliNova entity already had rights', $entityId);
			return;
		}
		$row = $this->fetch($entityId);
		$label = $row ? $row['label'] : ('Entity '.$entityId);
		$this->activateModulesLikeSource($sourceEntity, $entityId);
		$this->copySetupConstants($sourceEntity, $entityId, $label);
		$this->seedAccessOnce($sourceEntity, $entityId);
		dolibarr_set_const($this->db, self::INIT_CONST, '1', 'chaine', 0, 'DoliNova entity seeded on switch', $entityId);
	}

	/**
	 * Activate the same modules as the source entity into the target (menus, boxes, cron, rights_def).
	 *
	 * @param int $from
	 * @param int $to
	 * @return void
	 */
	protected function activateModulesLikeSource($from, $to)
	{
		global $conf;

		$from = (int) $from;
		$to = (int) $to;
		$saved = (int) $conf->entity;

		$conf->entity = $from;
		$conf->setValues($this->db);

		$toActivate = array();
		foreach (dolGetModulesDirs() as $dir) {
			$handle = @opendir($dir);
			if (!$handle) {
				continue;
			}
			while (($file = readdir($handle)) !== false) {
				if (!preg_match('/^(mod[A-Za-z0-9]+)\.class\.php$/', $file, $reg)) {
					continue;
				}
				$modName = $reg[1];
				if (stripos($modName, 'multicompany') !== false) {
					continue;
				}
				try {
					include_once $dir.$file;
					if (!class_exists($modName)) {
						continue;
					}
					$objMod = new $modName($this->db);
					$constName = !empty($objMod->const_name) ? $objMod->const_name : '';
					if ($constName === '' || !getDolGlobalString($constName)) {
						continue;
					}
					$toActivate[] = $modName;
				} catch (Throwable $e) {
					dol_syslog(__METHOD__.' skip '.$modName.' '.$e->getMessage(), LOG_WARNING);
				}
			}
			closedir($handle);
		}

		$conf->entity = $to;
		$conf->setValues($this->db);
		foreach ($toActivate as $modName) {
			try {
				$ret = activateModule($modName, 0);
				if (!empty($ret['errors'])) {
					dol_syslog(__METHOD__.' activateModule '.$modName.' '.implode(',', $ret['errors']), LOG_WARNING);
				}
			} catch (Throwable $e) {
				dol_syslog(__METHOD__.' activateModule '.$modName.' '.$e->getMessage(), LOG_WARNING);
			}
		}

		$conf->entity = $saved;
		$conf->setValues($this->db);
	}

	/**
	 * Copy whitelisted setup constants (identity + numbering / PDF models).
	 *
	 * @param int    $from
	 * @param int    $to
	 * @param string $newLabel
	 * @return void
	 */
	protected function copySetupConstants($from, $to, $newLabel)
	{
		$from = (int) $from;
		$to = (int) $to;
		foreach (self::$setupConstWhitelist as $name) {
			$res = $this->db->query("SELECT value, type, note, visible FROM ".$this->db->prefix()."const WHERE name = '".$this->db->escape($name)."' AND entity = ".$from);
			if ($res && ($obj = $this->db->fetch_object($res))) {
				$value = ($name === 'MAIN_INFO_SOCIETE_NOM') ? $newLabel : (string) $obj->value;
				dolibarr_set_const($this->db, $name, $value, $obj->type ?: 'chaine', (int) $obj->visible, (string) $obj->note, $to);
			} elseif ($name === 'MAIN_INFO_SOCIETE_NOM') {
				dolibarr_set_const($this->db, $name, $newLabel, 'chaine', 0, '', $to);
			}
		}
	}

	/**
	 * Initial rights seed: rights_def + global users (entity=0) + current user only.
	 * Does NOT copy all admins nor all group rights (review #2).
	 *
	 * @param int $from
	 * @param int $to
	 * @return void
	 */
	protected function seedAccessOnce($from, $to)
	{
		$from = (int) $from;
		$to = (int) $to;
		if ($from <= 0 || $to <= 0 || $from === $to) {
			return;
		}

		$sql = "INSERT INTO ".$this->db->prefix()."rights_def";
		$sql .= " (id, entity, libelle, module, module_origin, module_position, family, family_position, perms, subperms, type, bydefault, enabled)";
		$sql .= " SELECT s.id, ".$to.", s.libelle, s.module, s.module_origin, s.module_position, s.family, s.family_position, s.perms, s.subperms, s.type, s.bydefault, s.enabled";
		$sql .= " FROM ".$this->db->prefix()."rights_def as s";
		$sql .= " WHERE s.entity = ".$from;
		$sql .= " AND NOT EXISTS (SELECT 1 FROM ".$this->db->prefix()."rights_def t WHERE t.id = s.id AND t.entity = ".$to.")";
		$this->db->query($sql);

		$sql = "INSERT INTO ".$this->db->prefix()."user_rights (entity, fk_user, fk_id)";
		$sql .= " SELECT ".$to.", ur.fk_user, ur.fk_id";
		$sql .= " FROM ".$this->db->prefix()."user_rights as ur";
		$sql .= " INNER JOIN ".$this->db->prefix()."user as u ON u.rowid = ur.fk_user";
		$sql .= " WHERE ur.entity = ".$from." AND u.entity = 0";
		$sql .= " AND NOT EXISTS (SELECT 1 FROM ".$this->db->prefix()."user_rights x WHERE x.entity = ".$to." AND x.fk_user = ur.fk_user AND x.fk_id = ur.fk_id)";
		$this->db->query($sql);

		if (!empty($this->user->id)) {
			$sql = "INSERT INTO ".$this->db->prefix()."user_rights (entity, fk_user, fk_id)";
			$sql .= " SELECT ".$to.", ur.fk_user, ur.fk_id";
			$sql .= " FROM ".$this->db->prefix()."user_rights as ur";
			$sql .= " WHERE ur.entity = ".$from." AND ur.fk_user = ".((int) $this->user->id);
			$sql .= " AND NOT EXISTS (SELECT 1 FROM ".$this->db->prefix()."user_rights x WHERE x.entity = ".$to." AND x.fk_user = ur.fk_user AND x.fk_id = ur.fk_id)";
			$this->db->query($sql);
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
		foreach (array($root.'/'.$entityId, $root.'/'.$entityId.'/societe', $root.'/'.$entityId.'/ecm') as $dir) {
			if (!is_dir($dir)) {
				dol_mkdir($dir);
			}
		}
	}

	/**
	 * Whether llx_entity exists and can feed an import into llx_dolinova_entity.
	 * Works for MultiCompany schema and legacy DoliNova-shaped llx_entity.
	 *
	 * @return bool
	 */
	public function canImportFromEntityTable()
	{
		return $this->tableExists('entity') && $this->tableExists(self::TABLE);
	}

	/**
	 * Preview rows from llx_entity vs llx_dolinova_entity (super-admin migration screen).
	 *
	 * @return array{available:bool,reason:?string,multiCompany:bool,items:array<int,array>,related:array}
	 */
	public function previewEntityTableImport()
	{
		if (!$this->isSuperAdmin()) {
			throw new DoliNovaException('FORBIDDEN', $this->langs->transnoentitiesnoconv('DoliNovaErrForbidden'));
		}
		$mc = isModEnabled('multicompany');
		if (!$this->tableExists('entity')) {
			return array(
				'available' => false,
				'reason' => 'NO_SOURCE',
				'multiCompany' => $mc,
				'items' => array(),
				'related' => $this->previewRelatedMcImport(),
			);
		}
		if (!$this->tableExists(self::TABLE)) {
			return array(
				'available' => false,
				'reason' => 'NO_TARGET',
				'multiCompany' => $mc,
				'items' => array(),
				'related' => $this->previewRelatedMcImport(),
			);
		}

		$cols = $this->tableColumns('entity');
		$destCols = $this->tableColumns(self::TABLE);
		$hasVisible = in_array('visible', $cols, true);
		$hasActive = in_array('active', $cols, true);
		$hasDesc = in_array('description', $cols, true);
		$hasDatec = in_array('datec', $cols, true);
		$hasOptions = in_array('options', $cols, true);
		$hasUrl = in_array('url', $cols, true);
		$hasRang = in_array('rang', $cols, true);
		$hasFkUser = in_array('fk_user_creat', $cols, true);
		$destHasUrl = in_array('url', $destCols, true);
		$destHasVisible = in_array('visible', $destCols, true);
		$destHasRang = in_array('rang', $destCols, true);
		$destHasOptions = in_array('options', $destCols, true);
		$destHasFkUser = in_array('fk_user_creat', $destCols, true);

		$sql = "SELECT e.rowid, e.label";
		$sql .= $hasDesc ? ", e.description" : ", '' as description";
		$sql .= $hasUrl ? ", e.url" : ", NULL as url";
		$sql .= $hasActive ? ", e.active" : ", 1 as active";
		$sql .= $hasVisible ? ", e.visible" : ", 1 as visible";
		$sql .= $hasRang ? ", e.rang" : ", 0 as rang";
		$sql .= $hasDatec ? ", e.datec" : ", NULL as datec";
		$sql .= $hasOptions ? ", e.options" : ", NULL as options";
		$sql .= $hasFkUser ? ", e.fk_user_creat" : ", NULL as fk_user_creat";
		$sql .= ", d.rowid as dest_id, d.label as dest_label, d.description as dest_description, d.active as dest_active";
		$sql .= $destHasUrl ? ", d.url as dest_url" : ", NULL as dest_url";
		$sql .= $destHasVisible ? ", d.visible as dest_visible" : ", 1 as dest_visible";
		$sql .= $destHasRang ? ", d.rang as dest_rang" : ", 0 as dest_rang";
		$sql .= $destHasOptions ? ", d.options as dest_options" : ", NULL as dest_options";
		$sql .= $destHasFkUser ? ", d.fk_user_creat as dest_fk_user_creat" : ", NULL as dest_fk_user_creat";
		$sql .= " FROM ".$this->db->prefix()."entity as e";
		$sql .= " LEFT JOIN ".$this->db->prefix().self::TABLE." as d ON d.rowid = e.rowid";
		$sql .= $hasRang ? " ORDER BY e.rang ASC, e.rowid ASC" : " ORDER BY e.rowid ASC";
		$res = $this->db->query($sql);
		$items = array();
		if ($res) {
			while ($obj = $this->db->fetch_object($res)) {
				$id = (int) $obj->rowid;
				$visible = (int) $obj->visible;
				$isTemplate = ($hasVisible && $visible === 2);
				$label = (string) $obj->label;
				$description = (string) $obj->description;
				$url = isset($obj->url) ? (string) $obj->url : '';
				$active = !empty($obj->active);
				$rang = (int) $obj->rang;
				$options = isset($obj->options) ? (string) $obj->options : '';
				$fkUser = isset($obj->fk_user_creat) ? (int) $obj->fk_user_creat : 0;
				$exists = !empty($obj->dest_id);
				$status = 'new';
				if ($isTemplate) {
					$status = 'skip_template';
				} elseif ($exists) {
					$same =
						$label === (string) $obj->dest_label
						&& $description === (string) $obj->dest_description
						&& $url === (string) $obj->dest_url
						&& $active === !empty($obj->dest_active)
						&& $visible === (int) $obj->dest_visible
						&& $rang === (int) $obj->dest_rang
						&& $options === (string) $obj->dest_options
						&& $fkUser === (int) $obj->dest_fk_user_creat;
					$status = $same ? 'unchanged' : 'update';
				}
				$items[] = array(
					'id' => $id,
					'label' => $label,
					'description' => $description,
					'url' => $url,
					'active' => $active,
					'visible' => $visible,
					'rang' => $rang,
					'hasOptions' => ($options !== ''),
					'fk_user_creat' => $fkUser,
					'isTemplate' => $isTemplate,
					'status' => $status,
					'dest' => $exists ? array(
						'label' => (string) $obj->dest_label,
						'description' => (string) $obj->dest_description,
						'url' => (string) $obj->dest_url,
						'active' => !empty($obj->dest_active),
						'visible' => (int) $obj->dest_visible,
						'rang' => (int) $obj->dest_rang,
						'hasOptions' => ((string) $obj->dest_options !== ''),
					) : null,
				);
			}
		}
		return array(
			'available' => true,
			'reason' => null,
			'multiCompany' => $mc,
			'items' => $items,
			'related' => $this->previewRelatedMcImport(),
		);
	}

	/**
	 * Import selected (or all eligible) rows from llx_entity into llx_dolinova_entity.
	 * Keeps the same rowid. Never drops llx_entity. Skips MultiCompany templates (visible=2).
	 * Also copies element-sharing and entity-thirdparty maps when those MC tables exist.
	 *
	 * @param int[]|null $ids            null = all non-template rows
	 * @param bool       $updateExisting update fields when the row already exists
	 * @return array{inserted:int,updated:int,skipped:int,ids:int[],related:array}
	 * @throws DoliNovaException
	 */
	public function importFromEntityTable($ids = null, $updateExisting = true)
	{
		if (!$this->isSuperAdmin()) {
			throw new DoliNovaException('FORBIDDEN', $this->langs->transnoentitiesnoconv('DoliNovaErrForbidden'));
		}
		if (!$this->canImportFromEntityTable()) {
			throw new DoliNovaException('NOT_FOUND', $this->langs->transnoentitiesnoconv('DoliNovaErrNotFound'));
		}

		$wanted = null;
		if (is_array($ids)) {
			$wanted = array();
			foreach ($ids as $id) {
				$id = (int) $id;
				if ($id > 0) {
					$wanted[$id] = true;
				}
			}
		}

		$cols = $this->tableColumns('entity');
		$destCols = $this->tableColumns(self::TABLE);
		$hasVisible = in_array('visible', $cols, true);
		$hasActive = in_array('active', $cols, true);
		$hasDesc = in_array('description', $cols, true);
		$hasDatec = in_array('datec', $cols, true);
		$hasOptions = in_array('options', $cols, true);
		$hasUrl = in_array('url', $cols, true);
		$hasRang = in_array('rang', $cols, true);
		$hasFkUser = in_array('fk_user_creat', $cols, true);
		$destHasUrl = in_array('url', $destCols, true);
		$destHasVisible = in_array('visible', $destCols, true);
		$destHasRang = in_array('rang', $destCols, true);
		$destHasOptions = in_array('options', $destCols, true);
		$destHasFkUser = in_array('fk_user_creat', $destCols, true);
		if (!$destHasUrl || !$destHasVisible || !$destHasRang) {
			throw new DoliNovaException('INTERNAL', 'llx_dolinova_entity schema outdated — reload module to 1.5.0');
		}

		$sql = "SELECT e.rowid, e.label";
		$sql .= $hasDesc ? ", e.description" : ", '' as description";
		$sql .= $hasUrl ? ", e.url" : ", NULL as url";
		$sql .= $hasActive ? ", e.active" : ", 1 as active";
		$sql .= $hasVisible ? ", e.visible" : ", 1 as visible";
		$sql .= $hasRang ? ", e.rang" : ", 0 as rang";
		$sql .= $hasDatec ? ", e.datec" : ", NULL as datec";
		$sql .= $hasOptions ? ", e.options" : ", NULL as options";
		$sql .= $hasFkUser ? ", e.fk_user_creat" : ", NULL as fk_user_creat";
		$sql .= ", d.rowid as dest_id, d.label as dest_label, d.description as dest_description, d.active as dest_active";
		$sql .= $destHasUrl ? ", d.url as dest_url" : ", NULL as dest_url";
		$sql .= $destHasVisible ? ", d.visible as dest_visible" : ", 1 as dest_visible";
		$sql .= $destHasRang ? ", d.rang as dest_rang" : ", 0 as dest_rang";
		$sql .= $destHasOptions ? ", d.options as dest_options" : ", NULL as dest_options";
		$sql .= $destHasFkUser ? ", d.fk_user_creat as dest_fk_user_creat" : ", NULL as dest_fk_user_creat";
		$sql .= " FROM ".$this->db->prefix()."entity as e";
		$sql .= " LEFT JOIN ".$this->db->prefix().self::TABLE." as d ON d.rowid = e.rowid";
		$sql .= " ORDER BY e.rowid ASC";
		$res = $this->db->query($sql);
		if (!$res) {
			throw new DoliNovaException('INTERNAL', $this->db->lasterror());
		}

		$inserted = 0;
		$updated = 0;
		$skipped = 0;
		$doneIds = array();

		while ($obj = $this->db->fetch_object($res)) {
			$id = (int) $obj->rowid;
			if ($wanted !== null && empty($wanted[$id])) {
				continue;
			}
			$visible = (int) $obj->visible;
			if ($hasVisible && $visible === 2) {
				$skipped++;
				continue;
			}

			$label = (string) $obj->label;
			$description = (string) $obj->description;
			$url = isset($obj->url) ? (string) $obj->url : '';
			$active = !empty($obj->active) ? 1 : 0;
			$rang = (int) $obj->rang;
			$options = isset($obj->options) ? (string) $obj->options : '';
			$fkUser = isset($obj->fk_user_creat) && $obj->fk_user_creat !== null && $obj->fk_user_creat !== ''
				? (int) $obj->fk_user_creat
				: 0;
			$exists = !empty($obj->dest_id);

			$urlSql = $url !== '' ? "'".$this->db->escape($url)."'" : 'NULL';
			$optionsSql = $options !== '' ? "'".$this->db->escape($options)."'" : 'NULL';
			$fkUserSql = $fkUser > 0 ? (string) $fkUser : 'NULL';

			if ($exists) {
				$same =
					$label === (string) $obj->dest_label
					&& $description === (string) $obj->dest_description
					&& $url === (string) $obj->dest_url
					&& $active === (!empty($obj->dest_active) ? 1 : 0)
					&& $visible === (int) $obj->dest_visible
					&& $rang === (int) $obj->dest_rang
					&& $options === (string) $obj->dest_options
					&& $fkUser === (int) $obj->dest_fk_user_creat;
				if ($same || !$updateExisting) {
					$skipped++;
					continue;
				}
				$usql = "UPDATE ".$this->db->prefix().self::TABLE." SET";
				$usql .= " label = '".$this->db->escape($label)."',";
				$usql .= " description = '".$this->db->escape($description)."',";
				$usql .= " url = ".$urlSql.",";
				$usql .= " active = ".$active.",";
				$usql .= " visible = ".$visible.",";
				$usql .= " rang = ".$rang.",";
				$usql .= " options = ".$optionsSql.",";
				$usql .= " fk_user_creat = ".$fkUserSql;
				$usql .= " WHERE rowid = ".$id;
				if ($this->db->query($usql)) {
					$updated++;
					$doneIds[] = $id;
				} else {
					$skipped++;
				}
				continue;
			}

			$datecSql = !empty($obj->datec) ? "'".$this->db->escape($obj->datec)."'" : "'".$this->db->idate(dol_now())."'";

			$isql = "INSERT INTO ".$this->db->prefix().self::TABLE;
			$isql .= " (rowid, label, description, url, datec, fk_user_creat, active, visible, rang, options)";
			$isql .= " VALUES (".$id.",";
			$isql .= " '".$this->db->escape($label)."',";
			$isql .= " '".$this->db->escape($description)."',";
			$isql .= " ".$urlSql.",";
			$isql .= " ".$datecSql.",";
			$isql .= " ".$fkUserSql.",";
			$isql .= " ".$active.",";
			$isql .= " ".$visible.",";
			$isql .= " ".$rang.",";
			$isql .= " ".$optionsSql.")";
			if ($this->db->query($isql)) {
				$inserted++;
				$doneIds[] = $id;
				if ($id > 1) {
					$this->ensureAccessForEntity($id, 1);
					$this->ensureDirectories($id);
				}
			} else {
				$skipped++;
			}
		}

		$related = $this->importRelatedMcTables();

		return array(
			'inserted' => $inserted,
			'updated' => $updated,
			'skipped' => $skipped,
			'ids' => $doneIds,
			'related' => $related,
		);
	}

	/**
	 * Counts for MultiCompany satellite tables vs DoliNova mirrors.
	 *
	 * @return array{elementSharing:array,thirdparty:array}
	 */
	protected function previewRelatedMcImport()
	{
		return array(
			'elementSharing' => array(
				'source' => $this->tableExists('entity_element_sharing') ? $this->countTableRows('entity_element_sharing') : 0,
				'dest' => $this->tableExists(self::TABLE_ELEMENT_SHARING) ? $this->countTableRows(self::TABLE_ELEMENT_SHARING) : 0,
				'available' => $this->tableExists('entity_element_sharing') && $this->tableExists(self::TABLE_ELEMENT_SHARING),
			),
			'thirdparty' => array(
				'source' => $this->tableExists('entity_thirdparty') ? $this->countTableRows('entity_thirdparty') : 0,
				'dest' => $this->tableExists(self::TABLE_THIRDPARTY) ? $this->countTableRows(self::TABLE_THIRDPARTY) : 0,
				'available' => $this->tableExists('entity_thirdparty') && $this->tableExists(self::TABLE_THIRDPARTY),
			),
		);
	}

	/**
	 * Idempotent copy of MC sharing maps into DoliNova tables (no runtime effect yet).
	 *
	 * @return array{elementSharingInserted:int,thirdpartyInserted:int}
	 */
	protected function importRelatedMcTables()
	{
		$sharingInserted = 0;
		$thirdpartyInserted = 0;

		if ($this->tableExists('entity_element_sharing') && $this->tableExists(self::TABLE_ELEMENT_SHARING)) {
			$sql = "INSERT INTO ".$this->db->prefix().self::TABLE_ELEMENT_SHARING." (entity, element, fk_element)";
			$sql .= " SELECT s.entity, s.element, s.fk_element";
			$sql .= " FROM ".$this->db->prefix()."entity_element_sharing as s";
			$sql .= " WHERE NOT EXISTS (";
			$sql .= " SELECT 1 FROM ".$this->db->prefix().self::TABLE_ELEMENT_SHARING." as d";
			$sql .= " WHERE d.entity = s.entity AND d.element = s.element AND d.fk_element = s.fk_element";
			$sql .= ")";
			$res = $this->db->query($sql);
			if ($res) {
				$sharingInserted = (int) $this->db->affected_rows($res);
			}
		}

		if ($this->tableExists('entity_thirdparty') && $this->tableExists(self::TABLE_THIRDPARTY)) {
			$sql = "INSERT INTO ".$this->db->prefix().self::TABLE_THIRDPARTY." (entity, fk_entity, fk_soc)";
			$sql .= " SELECT s.entity, s.fk_entity, s.fk_soc";
			$sql .= " FROM ".$this->db->prefix()."entity_thirdparty as s";
			$sql .= " WHERE NOT EXISTS (";
			$sql .= " SELECT 1 FROM ".$this->db->prefix().self::TABLE_THIRDPARTY." as d";
			$sql .= " WHERE d.entity = s.entity AND d.fk_entity = s.fk_entity AND d.fk_soc = s.fk_soc";
			$sql .= ")";
			$res = $this->db->query($sql);
			if ($res) {
				$thirdpartyInserted = (int) $this->db->affected_rows($res);
			}
		}

		return array(
			'elementSharingInserted' => $sharingInserted,
			'thirdpartyInserted' => $thirdpartyInserted,
		);
	}

	/**
	 * @param string $tableWithoutPrefix
	 * @return int
	 */
	protected function countTableRows($tableWithoutPrefix)
	{
		$res = $this->db->query("SELECT COUNT(*) as c FROM ".$this->db->prefix().$tableWithoutPrefix);
		if (!$res || !($obj = $this->db->fetch_object($res))) {
			return 0;
		}
		return (int) $obj->c;
	}

	/**
	 * Portable table existence check (no SHOW TABLES).
	 *
	 * @param string $tableWithoutPrefix
	 * @return bool
	 */
	public function tableExists($tableWithoutPrefix)
	{
		return dolinova_table_exists($this->db, $tableWithoutPrefix);
	}

	/**
	 * @param string $tableWithoutPrefix
	 * @return string[]
	 */
	protected function tableColumns($tableWithoutPrefix)
	{
		return dolinova_table_columns($this->db, $tableWithoutPrefix);
	}
}
