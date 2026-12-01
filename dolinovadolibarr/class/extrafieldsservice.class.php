<?php
/* Copyright (C) 2026 Aplose <https://www.aplose.fr>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file       class/extrafieldsservice.class.php
 * \ingroup    dolinova
 * \brief      CRUD ExtraFields for elements exposed by DoliNova (admin).
 */

require_once DOL_DOCUMENT_ROOT.'/core/class/extrafields.class.php';
dol_include_once('/dolinova/lib/dolinova.lib.php');
dol_include_once('/dolinova/class/doliNovaException.class.php');
dol_include_once('/dolinova/class/descriptormanager.class.php');

/**
 * Extrafields administration.
 */
class DoliNovaExtraFieldsService
{
	/** @var string[] */
	protected static $allowedTypes = array(
		'varchar', 'text', 'int', 'double', 'boolean', 'date', 'datetime', 'select', 'sellist',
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
		$this->langs->loadLangs(array('admin', 'errors', 'extrafields', 'dolinova@dolinova'));
	}

	/**
	 * @return bool
	 */
	public function canManage()
	{
		return dolinova_is_any_admin($this->user);
	}

	/**
	 * @param string $element Descriptor element (societe, contact…)
	 * @return array
	 * @throws DoliNovaException
	 */
	public function listFields($element)
	{
		global $conf;

		if (!$this->canManage()) {
			throw new DoliNovaException('FORBIDDEN', $this->langs->transnoentitiesnoconv('DoliNovaErrForbidden'));
		}
		$elementtype = $this->resolveElementType($element);
		$extra = new ExtraFields($this->db);
		$extra->fetch_name_optionals_label($elementtype);

		$items = array();
		$attr = isset($extra->attributes[$elementtype]) ? $extra->attributes[$elementtype] : null;
		if ($attr && !empty($attr['label']) && is_array($attr['label'])) {
			foreach ($attr['label'] as $name => $label) {
				$type = isset($attr['type'][$name]) ? (string) $attr['type'][$name] : 'varchar';
				$items[] = array(
					'name' => (string) $name,
					'label' => $this->langs->transnoentitiesnoconv($label),
					'labelKey' => (string) $label,
					'type' => $type,
					'size' => isset($attr['size'][$name]) ? (string) $attr['size'][$name] : '',
					'pos' => isset($attr['pos'][$name]) ? (int) $attr['pos'][$name] : 0,
					'required' => !empty($attr['required'][$name]),
					'unique' => !empty($attr['unique'][$name]),
					'list' => isset($attr['list'][$name]) ? (string) $attr['list'][$name] : '1',
					'help' => isset($attr['help'][$name]) ? (string) $attr['help'][$name] : '',
					'default' => isset($attr['default'][$name]) ? (string) $attr['default'][$name] : '',
					'param' => isset($attr['param'][$name]) ? $attr['param'][$name] : null,
					'alwayseditable' => !empty($attr['alwayseditable'][$name]),
				);
			}
		}
		usort($items, function ($a, $b) {
			return $a['pos'] <=> $b['pos'] ?: strcmp($a['name'], $b['name']);
		});

		return array(
			'element' => $element,
			'elementtype' => $elementtype,
			'entity' => (int) $conf->entity,
			'allowedTypes' => self::$allowedTypes,
			'items' => $items,
		);
	}

	/**
	 * @param string $element
	 * @param array  $fields
	 * @return array
	 * @throws DoliNovaException
	 */
	public function create($element, array $fields)
	{
		return $this->upsert($element, $fields, false);
	}

	/**
	 * @param string $element
	 * @param array  $fields
	 * @return array
	 * @throws DoliNovaException
	 */
	public function update($element, array $fields)
	{
		return $this->upsert($element, $fields, true);
	}

	/**
	 * @param string $element
	 * @param string $name
	 * @return array
	 * @throws DoliNovaException
	 */
	public function delete($element, $name)
	{
		if (!$this->canManage()) {
			throw new DoliNovaException('FORBIDDEN', $this->langs->transnoentitiesnoconv('DoliNovaErrForbidden'));
		}
		$name = preg_replace('/[^a-z0-9_]/', '', strtolower((string) $name));
		if ($name === '') {
			throw new DoliNovaException('BAD_REQUEST', $this->langs->transnoentitiesnoconv('DoliNovaErrBadRequest'), 'name');
		}
		$elementtype = $this->resolveElementType($element);
		$extra = new ExtraFields($this->db);
		$result = $extra->delete($name, $elementtype);
		if ($result < 0) {
			throw new DoliNovaException('INTERNAL_ERROR', $extra->error ?: $this->langs->transnoentitiesnoconv('DoliNovaErrDolibarrError'));
		}
		return array('element' => $element, 'name' => $name, 'deleted' => true);
	}

	/**
	 * @param string $element
	 * @param array  $fields
	 * @param bool   $isUpdate
	 * @return array
	 * @throws DoliNovaException
	 */
	protected function upsert($element, array $fields, $isUpdate)
	{
		global $conf;

		if (!$this->canManage()) {
			throw new DoliNovaException('FORBIDDEN', $this->langs->transnoentitiesnoconv('DoliNovaErrForbidden'));
		}

		$name = preg_replace('/[^a-z0-9_]/', '', strtolower((string) (isset($fields['name']) ? $fields['name'] : '')));
		$label = trim((string) (isset($fields['label']) ? $fields['label'] : ''));
		$type = (string) (isset($fields['type']) ? $fields['type'] : 'varchar');
		if ($name === '' || $label === '') {
			throw new DoliNovaException('BAD_REQUEST', $this->langs->transnoentitiesnoconv('DoliNovaErrBadRequest'), 'name');
		}
		if (!in_array($type, self::$allowedTypes, true)) {
			throw new DoliNovaException('VALIDATION_FAILED', $this->langs->transnoentitiesnoconv('DoliNovaErrBadRequest'), 'type');
		}

		$size = isset($fields['size']) ? (string) $fields['size'] : ($type === 'varchar' ? '255' : '');
		$pos = isset($fields['pos']) ? (int) $fields['pos'] : 100;
		$required = !empty($fields['required']) ? 1 : 0;
		$unique = !empty($fields['unique']) ? 1 : 0;
		$list = isset($fields['list']) ? (string) $fields['list'] : '1';
		$help = isset($fields['help']) ? (string) $fields['help'] : '';
		$default = isset($fields['default']) ? (string) $fields['default'] : '';
		$alwayseditable = !empty($fields['alwayseditable']) ? 1 : 0;
		$param = '';
		if (($type === 'select' || $type === 'sellist') && !empty($fields['options'])) {
			// select: "a,b,c" or key:label lines → Dolibarr param array
			$options = $fields['options'];
			if (is_string($options)) {
				$param = array('options' => array());
				foreach (preg_split('/[\r\n,]+/', $options) as $line) {
					$line = trim($line);
					if ($line === '') {
						continue;
					}
					if (strpos($line, ':') !== false) {
						list($k, $v) = explode(':', $line, 2);
						$param['options'][trim($k)] = trim($v);
					} else {
						$param['options'][$line] = $line;
					}
				}
			} elseif (is_array($options)) {
				$param = array('options' => $options);
			}
		}

		$elementtype = $this->resolveElementType($element);
		$extra = new ExtraFields($this->db);
		$entity = (int) $conf->entity;

		if ($isUpdate) {
			$result = $extra->updateExtraField(
				$name,
				$label,
				$type,
				$pos,
				$size,
				$elementtype,
				$unique,
				$required,
				$default,
				$param,
				$alwayseditable,
				'',
				$list,
				$help,
				'',
				$entity
			);
		} else {
			$result = $extra->addExtraField(
				$name,
				$label,
				$type,
				$pos,
				$size,
				$elementtype,
				$unique,
				$required,
				$default,
				$param,
				$alwayseditable,
				'',
				$list,
				$help,
				'',
				$entity
			);
		}
		if ($result <= 0) {
			throw new DoliNovaException('INTERNAL_ERROR', $extra->error ?: $this->langs->transnoentitiesnoconv('DoliNovaErrDolibarrError'));
		}

		return array(
			'element' => $element,
			'elementtype' => $elementtype,
			'name' => $name,
			'updated' => $isUpdate,
		);
	}

	/**
	 * @param string $element
	 * @return string elementtype for ExtraFields
	 * @throws DoliNovaException
	 */
	protected function resolveElementType($element)
	{
		$element = trim((string) $element);
		if ($element === '') {
			throw new DoliNovaException('BAD_REQUEST', $this->langs->transnoentitiesnoconv('DoliNovaErrBadRequest'), 'element');
		}
		$dm = new DoliNovaDescriptorManager($this->db, $this->user, $this->langs);
		$d = $dm->load($element);
		if ($d === null) {
			throw new DoliNovaException('NOT_FOUND', $this->langs->transnoentitiesnoconv('DoliNovaErrNotFound'), 'element');
		}
		$object = $dm->newObject($d);
		if (!$object) {
			throw new DoliNovaException('INTERNAL_ERROR', $this->langs->transnoentitiesnoconv('DoliNovaErrDolibarrError'));
		}
		$table = !empty($object->table_element) ? (string) $object->table_element : $element;
		return $table;
	}
}
