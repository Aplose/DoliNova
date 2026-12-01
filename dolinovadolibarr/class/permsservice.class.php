<?php
/* Copyright (C) 2026 Aplose <https://www.aplose.fr>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file       class/permsservice.class.php
 * \ingroup    dolinova
 * \brief      Permissions catalog + user/group matrices (mirrors user/perms.php).
 */

require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
require_once DOL_DOCUMENT_ROOT.'/user/class/user.class.php';
require_once DOL_DOCUMENT_ROOT.'/user/class/usergroup.class.php';
dol_include_once('/dolinova/lib/dolinova.lib.php');
dol_include_once('/dolinova/class/doliNovaException.class.php');

/**
 * Permissions administration.
 */
class DoliNovaPermsService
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
		$this->langs->loadLangs(array('main', 'admin', 'users', 'errors', 'dolinova@dolinova'));
	}

	/**
	 * @return bool
	 */
	public function advancedEnabled()
	{
		return (bool) getDolGlobalString('MAIN_USE_ADVANCED_PERMS');
	}

	/**
	 * @return bool
	 */
	public function canReadUserPerms()
	{
		if (dolinova_is_any_admin($this->user)) {
			return true;
		}
		if ($this->advancedEnabled()) {
			return $this->user->hasRight('user', 'user_advance', 'readperms');
		}
		return $this->user->hasRight('user', 'user', 'lire')
			|| $this->user->hasRight('user', 'user', 'read');
	}

	/**
	 * @return bool
	 */
	public function canWriteUserPerms()
	{
		if (dolinova_is_any_admin($this->user)) {
			return true;
		}
		if ($this->advancedEnabled()) {
			return $this->user->hasRight('user', 'user_advance', 'write');
		}
		return $this->user->hasRight('user', 'user', 'creer')
			|| $this->user->hasRight('user', 'user', 'write');
	}

	/**
	 * @return bool
	 */
	public function canReadGroupPerms()
	{
		if (dolinova_is_any_admin($this->user)) {
			return true;
		}
		if ($this->advancedEnabled()) {
			return $this->user->hasRight('user', 'group_advance', 'readperms')
				|| $this->user->hasRight('user', 'group_advance', 'read');
		}
		return $this->user->hasRight('user', 'user', 'lire')
			|| $this->user->hasRight('user', 'user', 'read');
	}

	/**
	 * @return bool
	 */
	public function canWriteGroupPerms()
	{
		if (dolinova_is_any_admin($this->user)) {
			return true;
		}
		if ($this->advancedEnabled()) {
			return $this->user->hasRight('user', 'group_advance', 'write');
		}
		return $this->user->hasRight('user', 'user', 'creer')
			|| $this->user->hasRight('user', 'user', 'write');
	}

	/**
	 * Advanced-perms flag is per current entity — any admin of that entity may toggle it.
	 *
	 * @return bool
	 */
	public function canToggleAdvanced()
	{
		return dolinova_is_any_admin($this->user);
	}

	/**
	 * @return array{enabled:bool}
	 * @throws DoliNovaException
	 */
	public function getAdvanced()
	{
		if (!$this->canReadUserPerms() && !$this->canToggleAdvanced()) {
			throw new DoliNovaException('FORBIDDEN', $this->langs->transnoentitiesnoconv('DoliNovaErrForbidden'));
		}
		return array('enabled' => $this->advancedEnabled());
	}

	/**
	 * @param bool $enabled
	 * @return array{enabled:bool}
	 * @throws DoliNovaException
	 */
	public function setAdvanced($enabled)
	{
		global $conf;

		if (!$this->canToggleAdvanced()) {
			throw new DoliNovaException('FORBIDDEN', $this->langs->transnoentitiesnoconv('DoliNovaErrForbidden'));
		}
		dolibarr_set_const($this->db, 'MAIN_USE_ADVANCED_PERMS', $enabled ? '1' : '0', 'chaine', 0, '', (int) $conf->entity);
		return array('enabled' => (bool) $enabled);
	}

	/**
	 * Permission catalog for current entity (tree of modules → rights).
	 *
	 * @return array{advancedEnabled:bool,modules:array}
	 * @throws DoliNovaException
	 */
	public function catalog()
	{
		global $conf;

		if (!$this->canReadUserPerms() && !$this->canReadGroupPerms()) {
			throw new DoliNovaException('FORBIDDEN', $this->langs->transnoentitiesnoconv('DoliNovaErrForbidden'));
		}

		$entity = (int) $conf->entity;
		$modules = $this->loadModulesAndSync($entity);
		$advanced = $this->advancedEnabled();

		$sql = "SELECT r.id, r.libelle as label, r.module, r.perms, r.subperms, r.module_position, r.family, r.family_position, r.bydefault";
		$sql .= " FROM ".$this->db->prefix()."rights_def as r";
		$sql .= " WHERE r.libelle NOT LIKE 'tou%'";
		$sql .= " AND r.entity = ".$entity;
		if (!$advanced) {
			$sql .= " AND r.perms NOT LIKE '%_advance'";
		}
		$sql .= " ORDER BY r.family, r.family_position, r.module_position, r.module, r.id";

		$byModule = array();
		$res = $this->db->query($sql);
		if ($res) {
			while ($obj = $this->db->fetch_object($res)) {
				$mod = (string) $obj->module;
				if ($mod === '' || empty($modules[$mod])) {
					continue;
				}
				if (!$this->includeRightRow($obj, $modules[$mod])) {
					continue;
				}
				if (!isset($byModule[$mod])) {
					$objMod = $modules[$mod];
					$byModule[$mod] = array(
						'module' => $mod,
						'label' => $this->moduleLabel($objMod, $mod),
						'family' => !empty($objMod->family) ? (string) $objMod->family : (string) $obj->family,
						'position' => (int) (isset($objMod->module_position) ? $objMod->module_position : $obj->module_position),
						'rights' => array(),
					);
				}
				$label = $this->rightLabel($obj);
				$byModule[$mod]['rights'][] = array(
					'id' => (int) $obj->id,
					'perms' => (string) $obj->perms,
					'subperms' => (string) $obj->subperms,
					'label' => $label,
					'bydefault' => !empty($obj->bydefault),
					'advanced' => (strpos((string) $obj->perms, '_advance') !== false),
				);
			}
		}

		$out = array_values($byModule);
		usort($out, function ($a, $b) {
			return ($a['position'] <=> $b['position']) ?: strcmp($a['label'], $b['label']);
		});

		return array(
			'advancedEnabled' => $advanced,
			'modules' => $out,
		);
	}

	/**
	 * @param int $userId
	 * @return array
	 * @throws DoliNovaException
	 */
	public function getUserMatrix($userId)
	{
		global $conf;

		if (!$this->canReadUserPerms()) {
			throw new DoliNovaException('FORBIDDEN', $this->langs->transnoentitiesnoconv('DoliNovaErrForbidden'));
		}
		$userId = (int) $userId;
		$object = new User($this->db);
		if ($object->fetch($userId) <= 0) {
			throw new DoliNovaException('NOT_FOUND', $this->langs->transnoentitiesnoconv('DoliNovaErrNotFound'));
		}
		if (!dolinova_can_admin_user_entity($this->user, (int) $object->entity)) {
			throw new DoliNovaException('FORBIDDEN', $this->langs->transnoentitiesnoconv('DoliNovaErrForbidden'));
		}

		$entity = (int) $conf->entity;
		$catalog = $this->catalog();

		$direct = array();
		$sql = "SELECT ur.fk_id FROM ".$this->db->prefix()."user_rights as ur";
		$sql .= " WHERE ur.entity = ".$entity." AND ur.fk_user = ".$userId;
		$res = $this->db->query($sql);
		if ($res) {
			while ($obj = $this->db->fetch_object($res)) {
				$direct[(int) $obj->fk_id] = (int) $obj->fk_id;
			}
		}

		$groupIds = array();
		$sql = "SELECT DISTINCT gr.fk_id";
		$sql .= " FROM ".$this->db->prefix()."usergroup_rights as gr,";
		$sql .= " ".$this->db->prefix()."usergroup_user as gu";
		$sql .= " WHERE gr.entity = ".$entity;
		$sql .= " AND gu.entity = ".$entity;
		$sql .= " AND gr.fk_usergroup = gu.fk_usergroup";
		$sql .= " AND gu.fk_user = ".$userId;
		$res = $this->db->query($sql);
		if ($res) {
			while ($obj = $this->db->fetch_object($res)) {
				$groupIds[(int) $obj->fk_id] = (int) $obj->fk_id;
			}
		}

		$rights = array();
		foreach ($catalog['modules'] as $mod) {
			foreach ($mod['rights'] as $r) {
				$rid = (int) $r['id'];
				$state = 'none';
				if (isset($direct[$rid])) {
					$state = 'direct';
				} elseif (isset($groupIds[$rid])) {
					$state = 'group';
				} elseif (!empty($object->admin) && $this->isUserAdminForced($mod['module'], $r)) {
					$state = 'admin';
				}
				$rights[] = array(
					'id' => $rid,
					'module' => $mod['module'],
					'state' => $state,
					'editable' => ($state !== 'group' && $state !== 'admin'),
				);
			}
		}

		return array(
			'userId' => $userId,
			'advancedEnabled' => $catalog['advancedEnabled'],
			'modules' => $catalog['modules'],
			'rights' => $rights,
			'canWrite' => $this->canWriteUserPerms(),
		);
	}

	/**
	 * @param int $groupId
	 * @return array
	 * @throws DoliNovaException
	 */
	public function getGroupMatrix($groupId)
	{
		global $conf;

		if (!$this->canReadGroupPerms()) {
			throw new DoliNovaException('FORBIDDEN', $this->langs->transnoentitiesnoconv('DoliNovaErrForbidden'));
		}
		$groupId = (int) $groupId;
		$group = new UserGroup($this->db);
		if ($group->fetch($groupId) <= 0) {
			throw new DoliNovaException('NOT_FOUND', $this->langs->transnoentitiesnoconv('DoliNovaErrNotFound'));
		}

		$entity = (int) $conf->entity;
		$catalog = $this->catalog();

		$direct = array();
		$sql = "SELECT gr.fk_id FROM ".$this->db->prefix()."usergroup_rights as gr";
		$sql .= " WHERE gr.entity = ".$entity." AND gr.fk_usergroup = ".$groupId;
		$res = $this->db->query($sql);
		if ($res) {
			while ($obj = $this->db->fetch_object($res)) {
				$direct[(int) $obj->fk_id] = (int) $obj->fk_id;
			}
		}

		$rights = array();
		foreach ($catalog['modules'] as $mod) {
			foreach ($mod['rights'] as $r) {
				$rid = (int) $r['id'];
				$state = isset($direct[$rid]) ? 'direct' : 'none';
				$rights[] = array(
					'id' => $rid,
					'module' => $mod['module'],
					'state' => $state,
					'editable' => true,
				);
			}
		}

		return array(
			'groupId' => $groupId,
			'advancedEnabled' => $catalog['advancedEnabled'],
			'modules' => $catalog['modules'],
			'rights' => $rights,
			'canWrite' => $this->canWriteGroupPerms(),
		);
	}

	/**
	 * Toggle a user permission (or bulk by module / allmodules).
	 *
	 * @param int         $userId
	 * @param bool        $grant
	 * @param int|null    $rightId
	 * @param string|null $module   module name or 'allmodules'
	 * @return array
	 * @throws DoliNovaException
	 */
	public function setUserRight($userId, $grant, $rightId = null, $module = null)
	{
		global $conf;

		if (!$this->canWriteUserPerms()) {
			throw new DoliNovaException('FORBIDDEN', $this->langs->transnoentitiesnoconv('DoliNovaErrForbidden'));
		}
		$object = new User($this->db);
		if ($object->fetch((int) $userId) <= 0) {
			throw new DoliNovaException('NOT_FOUND', $this->langs->transnoentitiesnoconv('DoliNovaErrNotFound'));
		}
		$entity = (int) $conf->entity;
		$module = $module !== null ? (string) $module : '';
		$rightId = $rightId !== null ? (int) $rightId : 0;

		if ($module !== '') {
			if ($grant) {
				$result = $object->addrights(0, $module === 'allmodules' ? 'allmodules' : $module, '', $entity);
			} else {
				$result = $object->delrights(0, $module === 'allmodules' ? 'allmodules' : $module, '', $entity);
			}
		} else {
			if ($rightId <= 0) {
				throw new DoliNovaException('BAD_REQUEST', $this->langs->transnoentitiesnoconv('DoliNovaErrBadRequest'), 'id');
			}
			if ($grant) {
				$result = $object->addrights($rightId, '', '', $entity);
			} else {
				$result = $object->delrights($rightId, '', '', $entity);
			}
		}
		if ($result < 0) {
			throw new DoliNovaException('INTERNAL_ERROR', $object->error ? $object->error : $this->langs->transnoentitiesnoconv('DoliNovaErrInternalError'));
		}
		return $this->getUserMatrix($userId);
	}

	/**
	 * @param int         $groupId
	 * @param bool        $grant
	 * @param int|null    $rightId
	 * @param string|null $module
	 * @return array
	 * @throws DoliNovaException
	 */
	public function setGroupRight($groupId, $grant, $rightId = null, $module = null)
	{
		global $conf;

		if (!$this->canWriteGroupPerms()) {
			throw new DoliNovaException('FORBIDDEN', $this->langs->transnoentitiesnoconv('DoliNovaErrForbidden'));
		}
		$group = new UserGroup($this->db);
		if ($group->fetch((int) $groupId) <= 0) {
			throw new DoliNovaException('NOT_FOUND', $this->langs->transnoentitiesnoconv('DoliNovaErrNotFound'));
		}
		$entity = (int) $conf->entity;
		$module = $module !== null ? (string) $module : '';
		$rightId = $rightId !== null ? (int) $rightId : 0;

		if ($module !== '') {
			if ($grant) {
				$result = $group->addrights(0, $module === 'allmodules' ? 'allmodules' : $module, '', $entity);
			} else {
				$result = $group->delrights(0, $module === 'allmodules' ? 'allmodules' : $module, '', $entity);
			}
		} else {
			if ($rightId <= 0) {
				throw new DoliNovaException('BAD_REQUEST', $this->langs->transnoentitiesnoconv('DoliNovaErrBadRequest'), 'id');
			}
			if ($grant) {
				$result = $group->addrights($rightId, '', '', $entity);
			} else {
				$result = $group->delrights($rightId, '', '', $entity);
			}
		}
		if ($result < 0) {
			throw new DoliNovaException('INTERNAL_ERROR', $group->error ? $group->error : $this->langs->transnoentitiesnoconv('DoliNovaErrInternalError'));
		}
		return $this->getGroupMatrix($groupId);
	}

	/**
	 * Load module descriptors and sync rights_def for entity (like perms.php).
	 *
	 * @param int $entity
	 * @return array<string,DolibarrModules>
	 */
	protected function loadModulesAndSync($entity)
	{
		global $conf, $langs;

		$modules = array();
		$modulesdir = dolGetModulesDirs();
		$excludedModules = array();
		if (getDolGlobalString('MAIN_USE_NEW_SUPPLIERMOD')) {
			$excludedModules[] = 'modFournisseur';
		}

		$this->db->begin();
		foreach ($modulesdir as $dir) {
			$handle = @opendir(dol_osencode($dir));
			if (!is_resource($handle)) {
				continue;
			}
			while (($file = readdir($handle)) !== false) {
				if (!is_readable($dir.$file) || substr($file, 0, 3) !== 'mod' || substr($file, -10) !== '.class.php') {
					continue;
				}
				$modName = substr($file, 0, -10);
				if (!$modName || in_array($modName, $excludedModules, true)) {
					continue;
				}
				include_once $dir.$file;
				if (!class_exists($modName)) {
					continue;
				}
				$objMod = new $modName($this->db);
				if (!empty($objMod->langfiles) && is_array($objMod->langfiles)) {
					foreach ($objMod->langfiles as $domain) {
						$langs->load($domain);
					}
				}
				if (!empty($objMod->rights_class)) {
					$objMod->insert_permissions(0, $entity);
					$modules[$objMod->rights_class] = $objMod;
				}
			}
			closedir($handle);
		}
		$this->db->commit();

		return $modules;
	}

	/**
	 * @param object          $obj
	 * @param DolibarrModules $objMod
	 * @return bool
	 */
	protected function includeRightRow($obj, $objMod)
	{
		if (!isModEnabled($obj->module) && empty($objMod->enabled_bydefault)) {
			// Still show if module object exists and is enabled via conf
			if (empty($GLOBALS['conf']->{$obj->module}->enabled) && empty($objMod->const_name)) {
				// Keep rows for enabled modules only
			}
		}
		if (!isModEnabled($obj->module)) {
			return false;
		}
		if (isModEnabled('reception')) {
			if ($obj->module === 'fournisseur' && $obj->perms === 'commande' && $obj->subperms === 'receptionner') {
				return false;
			}
			if ($obj->module === 'fournisseur' && $obj->perms === 'commande_advance' && $obj->subperms === 'check') {
				return false;
			}
		}
		return true;
	}

	/**
	 * @param DolibarrModules $objMod
	 * @param string          $mod
	 * @return string
	 */
	protected function moduleLabel($objMod, $mod)
	{
		if (!empty($objMod->name)) {
			$lab = $this->langs->transnoentitiesnoconv($objMod->name);
			if ($lab !== $objMod->name) {
				return $lab;
			}
			return (string) $objMod->name;
		}
		return $mod;
	}

	/**
	 * @param object $obj
	 * @return string
	 */
	protected function rightLabel($obj)
	{
		$id = (int) $obj->id;
		$key = $this->advancedEnabled() ? ('PermissionAdvanced'.$id) : ('Permission'.$id);
		$lab = $this->langs->transnoentitiesnoconv($key);
		if ($lab !== $key) {
			return $lab;
		}
		$lab2 = $this->langs->transnoentitiesnoconv('Permission'.$id);
		if ($lab2 !== 'Permission'.$id) {
			return $lab2;
		}
		if (!empty($obj->label) && $obj->label !== 'Permission'.$id) {
			$lab3 = $this->langs->transnoentitiesnoconv($obj->label);
			return $lab3 !== '' ? $lab3 : (string) $obj->label;
		}
		$parts = array_filter(array($obj->perms, $obj->subperms));
		return implode(' / ', $parts);
	}

	/**
	 * Admin users get synthetic user.* rights in loadRights — mark those as admin state for UI.
	 *
	 * @param string $module
	 * @param array  $r
	 * @return bool
	 */
	protected function isUserAdminForced($module, array $r)
	{
		return ($module === 'user' && in_array($r['perms'], array('user', 'self', 'user_advance', 'self_advance', 'group_advance'), true));
	}
}
