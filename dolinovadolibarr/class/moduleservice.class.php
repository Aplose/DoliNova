<?php
/* Copyright (C) 2026 Aplose <https://www.aplose.fr>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file       class/moduleservice.class.php
 * \ingroup    dolinova
 * \brief      Enable/disable/configure Dolibarr modules for the current entity (admin scoped).
 */

require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
dol_include_once('/dolinova/lib/dolinova.lib.php');
dol_include_once('/dolinova/class/doliNovaException.class.php');

/**
 * Module activation and configuration for the current $conf->entity.
 */
class DoliNovaModuleService
{
	/** Modules that must stay enabled (never toggled off from DoliNova). */
	protected static $protected = array('user', 'dolinova');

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
		$this->langs->loadLangs(array('main', 'admin', 'errors', 'dolinova@dolinova'));
	}

	/**
	 * @return bool
	 */
	public function canManage()
	{
		return dolinova_is_any_admin($this->user);
	}

	/**
	 * @return array{entity:int,items:array}
	 * @throws DoliNovaException
	 */
	public function listModules()
	{
		global $conf;

		if (!$this->canManage()) {
			throw new DoliNovaException('FORBIDDEN', $this->langs->transnoentitiesnoconv('DoliNovaErrForbidden'));
		}

		dol_include_once('/dolinova/class/manifestservice.class.php');
		$manifests = new DoliNovaManifestService($this->db, $this->user, $this->langs);
		$extByModule = array();
		foreach ($manifests->listExtensions() as $ext) {
			$extByModule[$ext['module']] = array(
				'status' => $ext['status'],
				'reason' => $ext['reason'],
				'source' => $ext['source'],
				'level' => $ext['level'],
			);
		}

		$items = array();
		foreach ($this->iterateModules() as $row) {
			$objMod = $row['obj'];
			$id = $row['id'];
			$modName = $row['modName'];
			$depends = $this->normalizeDepends($objMod);
			$conflicts = $this->normalizeStringList(isset($objMod->conflictwith) ? $objMod->conflictwith : array());
			$missing = array();
			foreach ($depends as $depId) {
				if (!isModEnabled($depId)) {
					$missing[] = $depId;
				}
			}
			$configUrl = $this->resolveConfigUrl($objMod);
			$params = $this->readArrayOfParameters($objMod);
			$items[] = array(
				'id' => $id,
				'modName' => $modName,
				'label' => $row['label'],
				'family' => $row['family'],
				'version' => isset($objMod->version) ? (string) $objMod->version : '',
				'enabled' => isModEnabled($id),
				'protected' => in_array($id, self::$protected, true),
				'description' => !empty($objMod->description) ? $this->langs->transnoentitiesnoconv($objMod->description) : '',
				'publisher' => !empty($objMod->editor_name) ? (string) $objMod->editor_name : (!empty($objMod->publisher) ? (string) $objMod->publisher : ''),
				'depends' => $depends,
				'conflictwith' => $conflicts,
				'missingDepends' => $missing,
				'requiredBy' => $this->findRequiredBy($modName, $id),
				'configPageUrl' => $configUrl,
				'hasGeneratedConfig' => !empty($params),
				'canConfigure' => !empty($params) || $configUrl !== null,
				'dolinovaExtension' => isset($extByModule[$id]) ? $extByModule[$id] : null,
			);
		}

		usort($items, function ($a, $b) {
			return strcmp($a['family'], $b['family']) ?: strcmp($a['label'], $b['label']);
		});

		return array(
			'entity' => (int) $conf->entity,
			'superAdmin' => dolinova_is_super_admin($this->user),
			'items' => $items,
		);
	}

	/**
	 * @param string $modName
	 * @param bool   $enable
	 * @param bool   $force Skip dependency guards
	 * @return array
	 * @throws DoliNovaException
	 */
	public function setEnabled($modName, $enable, $force = false)
	{
		global $conf;

		if (!$this->canManage()) {
			throw new DoliNovaException('FORBIDDEN', $this->langs->transnoentitiesnoconv('DoliNovaErrForbidden'));
		}

		$row = $this->loadModule($modName);
		$objMod = $row['obj'];
		$id = $row['id'];
		$modName = $row['modName'];

		if ($modName === 'modMulticompany') {
			throw new DoliNovaException('FORBIDDEN', $this->langs->transnoentitiesnoconv('DoliNovaErrForbidden'), 'modName');
		}
		if (in_array($id, self::$protected, true) && !$enable) {
			throw new DoliNovaException('VALIDATION_FAILED', $this->langs->transnoentitiesnoconv('DoliNovaErrModuleProtected'), 'modName');
		}

		if (!$force) {
			if ($enable) {
				$missing = array();
				foreach ($this->normalizeDepends($objMod) as $depId) {
					if (!isModEnabled($depId)) {
						$missing[] = $depId;
					}
				}
				if (!empty($missing)) {
					throw new DoliNovaException(
						'VALIDATION_FAILED',
						$this->langs->transnoentitiesnoconv('DoliNovaErrModuleMissingDepends', implode(', ', $missing)),
						'depends'
					);
				}
				foreach ($this->normalizeStringList(isset($objMod->conflictwith) ? $objMod->conflictwith : array()) as $cid) {
					if (isModEnabled($cid)) {
						throw new DoliNovaException(
							'VALIDATION_FAILED',
							$this->langs->transnoentitiesnoconv('DoliNovaErrModuleConflict', $cid),
							'conflictwith'
						);
					}
				}
			} else {
				$requiredBy = $this->findRequiredBy($modName, $id);
				if (!empty($requiredBy)) {
					throw new DoliNovaException(
						'VALIDATION_FAILED',
						$this->langs->transnoentitiesnoconv('DoliNovaErrModuleRequiredBy', implode(', ', $requiredBy)),
						'requiredBy'
					);
				}
			}
		}

		if ($enable) {
			$result = activateModule($modName);
			$ok = is_array($result) ? empty($result['errors']) : ((int) $result > 0);
		} else {
			// unActivateModule returns '' on success, error message string on failure
			$result = unActivateModule($modName);
			$ok = ($result === '' || $result === null || (is_numeric($result) && (int) $result >= 0));
		}
		if (!$ok) {
			$msg = is_array($result) && !empty($result['errors'][0]) ? $result['errors'][0] : $this->langs->transnoentitiesnoconv('DoliNovaErrDolibarrError');
			throw new DoliNovaException('INTERNAL_ERROR', $msg);
		}

		return array(
			'id' => $id,
			'modName' => $modName,
			'enabled' => (bool) $enable,
			'entity' => (int) $conf->entity,
		);
	}

	/**
	 * @param string $modName
	 * @return array
	 * @throws DoliNovaException
	 */
	public function getConfig($modName)
	{
		global $conf;

		if (!$this->canManage()) {
			throw new DoliNovaException('FORBIDDEN', $this->langs->transnoentitiesnoconv('DoliNovaErrForbidden'));
		}

		$row = $this->loadModule($modName);
		$objMod = $row['obj'];
		$paramsDef = $this->readArrayOfParameters($objMod);
		$fields = array();
		foreach ($paramsDef as $constName => $def) {
			$type = isset($def['type']) ? (string) $def['type'] : 'string';
			$fields[] = array(
				'key' => $constName,
				'label' => !empty($def['label']) ? $this->langs->transnoentitiesnoconv($def['label']) : $constName,
				'type' => $type,
				'css' => isset($def['css']) ? (string) $def['css'] : '',
				'enabled' => !isset($def['enabled']) || !empty($def['enabled']),
				'value' => getDolGlobalString($constName),
			);
		}

		return array(
			'id' => $row['id'],
			'modName' => $row['modName'],
			'label' => $row['label'],
			'entity' => (int) $conf->entity,
			'hasGeneratedConfig' => !empty($fields),
			'configPageUrl' => $this->resolveConfigUrl($objMod),
			'fields' => $fields,
		);
	}

	/**
	 * @param string $modName
	 * @param array  $values const => value
	 * @return array
	 * @throws DoliNovaException
	 */
	public function setConfig($modName, array $values)
	{
		global $conf;

		if (!$this->canManage()) {
			throw new DoliNovaException('FORBIDDEN', $this->langs->transnoentitiesnoconv('DoliNovaErrForbidden'));
		}

		$row = $this->loadModule($modName);
		$paramsDef = $this->readArrayOfParameters($row['obj']);
		if (empty($paramsDef)) {
			throw new DoliNovaException('VALIDATION_FAILED', $this->langs->transnoentitiesnoconv('DoliNovaErrNoGeneratedConfig'), 'modName');
		}

		$saved = array();
		foreach ($paramsDef as $constName => $def) {
			if (!array_key_exists($constName, $values)) {
				continue;
			}
			$val = $values[$constName];
			if (is_bool($val)) {
				$val = $val ? '1' : '0';
			}
			$val = (string) $val;
			$type = isset($def['type']) && $def['type'] === 'yesno' ? 'yesno' : 'chaine';
			$res = dolibarr_set_const($this->db, $constName, $val, $type, 0, '', (int) $conf->entity);
			if ($res <= 0) {
				throw new DoliNovaException('INTERNAL_ERROR', $this->langs->transnoentitiesnoconv('DoliNovaErrDolibarrError'), $constName);
			}
			$saved[$constName] = $val;
		}

		return array(
			'id' => $row['id'],
			'modName' => $row['modName'],
			'entity' => (int) $conf->entity,
			'saved' => $saved,
		);
	}

	/**
	 * @return Generator<int,array{modName:string,id:string,label:string,family:string,obj:object}>
	 */
	protected function iterateModules()
	{
		$modulesdir = dolGetModulesDirs();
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
				if ($modName === '' || $modName === 'modMulticompany') {
					continue;
				}
				include_once $dir.$file;
				if (!class_exists($modName)) {
					continue;
				}
				$objMod = new $modName($this->db);
				$id = !empty($objMod->rights_class) ? (string) $objMod->rights_class : strtolower(preg_replace('/^mod/i', '', $modName));
				if ($id === '') {
					continue;
				}
				$family = !empty($objMod->family) ? (string) $objMod->family : 'other';
				$label = !empty($objMod->name) ? $this->langs->transnoentitiesnoconv($objMod->name) : $id;
				if ($label === $objMod->name && !empty($objMod->description)) {
					$label = $this->langs->transnoentitiesnoconv($objMod->description);
				}
				yield array(
					'modName' => $modName,
					'id' => $id,
					'label' => $label !== '' ? $label : $id,
					'family' => $family,
					'obj' => $objMod,
				);
			}
			closedir($handle);
		}
	}

	/**
	 * @param string $modName
	 * @return array{modName:string,id:string,label:string,family:string,obj:object}
	 * @throws DoliNovaException
	 */
	protected function loadModule($modName)
	{
		$modName = trim((string) $modName);
		if ($modName === '') {
			throw new DoliNovaException('BAD_REQUEST', $this->langs->transnoentitiesnoconv('DoliNovaErrBadRequest'), 'modName');
		}
		if (strpos($modName, 'mod') !== 0) {
			// Allow rights_class / short id
			$want = strtolower($modName);
			foreach ($this->iterateModules() as $row) {
				if (strtolower($row['id']) === $want || strtolower($row['modName']) === 'mod'.$want) {
					return $row;
				}
			}
			$modName = 'mod'.ucfirst($modName);
		}
		foreach ($this->iterateModules() as $row) {
			if ($row['modName'] === $modName) {
				return $row;
			}
		}
		throw new DoliNovaException('NOT_FOUND', $this->langs->transnoentitiesnoconv('DoliNovaErrNotFound'), 'modName');
	}

	/**
	 * @param object $objMod
	 * @return string[] rights_class ids
	 */
	protected function normalizeDepends($objMod)
	{
		$raw = isset($objMod->depends) ? $objMod->depends : array();
		if (!is_array($raw)) {
			return array();
		}
		// TakePos-style: array('always'=>array(...), 'FR'=>array(...))
		$flat = array();
		$isAssoc = array_keys($raw) !== range(0, count($raw) - 1);
		if ($isAssoc) {
			foreach ($raw as $list) {
				if (is_array($list)) {
					foreach ($list as $m) {
						$flat[] = $m;
					}
				}
			}
		} else {
			$flat = $raw;
		}
		$out = array();
		foreach ($flat as $m) {
			$id = $this->modNameToId((string) $m);
			if ($id !== '') {
				$out[] = $id;
			}
		}
		return array_values(array_unique($out));
	}

	/**
	 * @param mixed $list
	 * @return string[]
	 */
	protected function normalizeStringList($list)
	{
		if (!is_array($list)) {
			return array();
		}
		$out = array();
		foreach ($list as $m) {
			$id = $this->modNameToId((string) $m);
			if ($id !== '') {
				$out[] = $id;
			}
		}
		return array_values(array_unique($out));
	}

	/**
	 * @param string $modName
	 * @return string
	 */
	protected function modNameToId($modName)
	{
		$modName = trim($modName);
		if ($modName === '') {
			return '';
		}
		if (strpos($modName, 'mod') === 0) {
			return strtolower(substr($modName, 3));
		}
		return strtolower($modName);
	}

	/**
	 * Modules currently enabled that list $modName/$id in their depends.
	 *
	 * @param string $modName
	 * @param string $id
	 * @return string[]
	 */
	protected function findRequiredBy($modName, $id)
	{
		$needed = array(strtolower($modName), strtolower($id), 'mod'.strtolower($id));
		$out = array();
		foreach ($this->iterateModules() as $row) {
			if ($row['modName'] === $modName || $row['id'] === $id) {
				continue;
			}
			if (!isModEnabled($row['id'])) {
				continue;
			}
			foreach ($this->normalizeDepends($row['obj']) as $depId) {
				if (in_array(strtolower($depId), $needed, true) || in_array('mod'.strtolower($depId), $needed, true)) {
					$out[] = $row['id'];
					break;
				}
			}
		}
		return array_values(array_unique($out));
	}

	/**
	 * @param object $objMod
	 * @return array<string,array>
	 */
	protected function readArrayOfParameters($objMod)
	{
		if (!empty($objMod->arrayofparameters) && is_array($objMod->arrayofparameters)) {
			return $objMod->arrayofparameters;
		}
		return array();
	}

	/**
	 * @param object $objMod
	 * @return string|null Absolute or root-relative URL
	 */
	protected function resolveConfigUrl($objMod)
	{
		if (empty($objMod->config_page_url)) {
			return null;
		}
		$page = $objMod->config_page_url;
		if (is_array($page)) {
			$page = reset($page);
		}
		$page = (string) $page;
		if ($page === '') {
			return null;
		}
		if (preg_match('/^([^@]+)@([^@]+)$/i', $page, $regs)) {
			return dol_buildpath('/'.$regs[2].'/admin/'.$regs[1], 1);
		}
		if ($page[0] === '/' || preg_match('#^https?://#i', $page)) {
			return $page;
		}
		return dol_buildpath('/admin/'.$page, 1);
	}
}
