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
 * \file       compat/v24/Compat.php
 * \ingroup    dolinova
 * \brief      Compatibility layer for Dolibarr 24.x
 */

dol_include_once('/dolinova/compat/CompatInterface.php');

/**
 * Dolibarr 24 implementation of the compatibility layer.
 */
class DoliNovaCompatV24 implements DoliNovaCompatInterface
{
	/**
	 * {@inheritDoc}
	 */
	public function dolibarrVersion()
	{
		return defined('DOL_VERSION') ? (string) DOL_VERSION : '0';
	}

	/**
	 * {@inheritDoc}
	 */
	public function dolibarrMajor()
	{
		return (int) $this->dolibarrVersion();
	}

	/**
	 * {@inheritDoc}
	 */
	public function newObject($db, array $descriptor)
	{
		if (empty($descriptor['class']) || empty($descriptor['classfile'])) {
			return null;
		}
		$class = (string) $descriptor['class'];
		if (!class_exists($class, false)) {
			$file = DOL_DOCUMENT_ROOT.'/'.ltrim((string) $descriptor['classfile'], '/');
			if (!is_readable($file)) {
				return null;
			}
			require_once $file;
		}
		if (!class_exists($class)) {
			return null;
		}
		return new $class($db);
	}

	/**
	 * {@inheritDoc}
	 */
	public function getFields($object)
	{
		$fields = (isset($object->fields) && is_array($object->fields)) ? $object->fields : array();
		// Dolibarr unsets Contact::$fields['fk_soc'] when SOCIETE_DISABLE_CONTACTS is empty,
		// but the column remains and create/update still use socid. Reinject for DoliNova schemas/filters.
		$element = isset($object->element) ? (string) $object->element : '';
		if (($element === 'contact' || $element === 'socpeople') && !isset($fields['fk_soc'])) {
			$fields['fk_soc'] = array(
				'type' => 'integer:Societe:societe/class/societe.class.php',
				'label' => 'ThirdParty',
				'enabled' => 1,
				'visible' => 1,
				'position' => 77,
				'notnull' => -1,
				'index' => 1,
			);
		}
		// Commercial docs store status as fk_statut while the object uses ->status.
		if (in_array($element, array('propal', 'commande', 'facture'), true) && !isset($fields['fk_statut'])) {
			$fields['fk_statut'] = array(
				'type' => 'integer',
				'label' => 'Status',
				'enabled' => 1,
				'visible' => 1,
				'position' => 1000,
				'notnull' => 1,
				'default' => 0,
			);
		}
		// Product::$fields omits commercial columns still used by card.php / create().
		if ($element === 'product') {
			$inject = array(
				'fk_product_type' => array('type' => 'integer', 'label' => 'Type', 'enabled' => 1, 'visible' => 1, 'position' => 20, 'notnull' => 1, 'default' => 0),
				'description' => array('type' => 'text', 'label' => 'Description', 'enabled' => 1, 'visible' => 1, 'position' => 40),
				'price' => array('type' => 'double(24,8)', 'label' => 'Price', 'enabled' => 1, 'visible' => 1, 'position' => 50),
				'price_ttc' => array('type' => 'double(24,8)', 'label' => 'PriceTTC', 'enabled' => 1, 'visible' => -1, 'position' => 51),
				'price_base_type' => array('type' => 'varchar(3)', 'label' => 'PriceBase', 'enabled' => 1, 'visible' => 1, 'position' => 52, 'default' => 'HT'),
				'tva_tx' => array('type' => 'double(7,4)', 'label' => 'VAT', 'enabled' => 1, 'visible' => 1, 'position' => 55),
				'tosell' => array('type' => 'integer', 'label' => 'Status', 'enabled' => 1, 'visible' => 1, 'position' => 1000, 'notnull' => 1, 'default' => 1),
				'tobuy' => array('type' => 'integer', 'label' => 'StatusBuy', 'enabled' => 1, 'visible' => 1, 'position' => 1001, 'notnull' => 1, 'default' => 0),
			);
			foreach ($inject as $key => $def) {
				if (!isset($fields[$key])) {
					$fields[$key] = $def;
				}
			}
		}
		// Lot 4 objects with incomplete / empty $fields
		if ($element === 'project_task' || $element === 'task') {
			// Real columns of llx_projet_task (PHP props differ: fk_project, date_start, date_end).
			$inject = array(
				'rowid' => array('type' => 'integer', 'label' => 'Id', 'enabled' => 1, 'visible' => -1, 'position' => 0, 'notnull' => 1),
				'ref' => array('type' => 'varchar(50)', 'label' => 'Ref', 'enabled' => 1, 'visible' => 1, 'position' => 1, 'notnull' => 1),
				'label' => array('type' => 'varchar(255)', 'label' => 'Label', 'enabled' => 1, 'visible' => 1, 'position' => 10, 'notnull' => 1),
				'fk_projet' => array('type' => 'integer:Project:projet/class/project.class.php', 'label' => 'Project', 'enabled' => 1, 'visible' => 1, 'position' => 20, 'notnull' => 1),
				'dateo' => array('type' => 'date', 'label' => 'DateStart', 'enabled' => 1, 'visible' => 1, 'position' => 30),
				'datee' => array('type' => 'date', 'label' => 'DateEnd', 'enabled' => 1, 'visible' => 1, 'position' => 31),
				'planned_workload' => array('type' => 'double', 'label' => 'PlannedWorkload', 'enabled' => 1, 'visible' => 1, 'position' => 40),
				'progress' => array('type' => 'integer', 'label' => 'Progress', 'enabled' => 1, 'visible' => 1, 'position' => 50),
				'description' => array('type' => 'html', 'label' => 'Description', 'enabled' => 1, 'visible' => 1, 'position' => 60),
				'entity' => array('type' => 'integer', 'label' => 'Entity', 'enabled' => 1, 'visible' => -2, 'position' => 900, 'notnull' => 1, 'default' => 1),
				'datec' => array('type' => 'datetime', 'label' => 'DateCreation', 'enabled' => 1, 'visible' => -1, 'position' => 901),
				'tms' => array('type' => 'timestamp', 'label' => 'DateModification', 'enabled' => 1, 'visible' => -1, 'position' => 902),
			);
			foreach ($inject as $key => $def) {
				if (!isset($fields[$key])) {
					$fields[$key] = $def;
				}
			}
		}
		if ($element === 'shipping') {
			$inject = array(
				'ref' => array('type' => 'varchar(30)', 'label' => 'Ref', 'enabled' => 1, 'visible' => 1, 'position' => 1),
				'fk_soc' => array('type' => 'integer:Societe:societe/class/societe.class.php', 'label' => 'ThirdParty', 'enabled' => 1, 'visible' => 1, 'position' => 10, 'notnull' => 1),
				'date_expedition' => array('type' => 'date', 'label' => 'DateDelivery', 'enabled' => 1, 'visible' => 1, 'position' => 20),
				'fk_statut' => array('type' => 'integer', 'label' => 'Status', 'enabled' => 1, 'visible' => 1, 'position' => 1000),
				'note_public' => array('type' => 'html', 'label' => 'NotePublic', 'enabled' => 1, 'visible' => 1, 'position' => 50),
				'note_private' => array('type' => 'html', 'label' => 'NotePrivate', 'enabled' => 1, 'visible' => 1, 'position' => 51),
				'tms' => array('type' => 'timestamp', 'label' => 'DateModification', 'enabled' => 1, 'visible' => -1, 'position' => 900),
			);
			foreach ($inject as $key => $def) {
				if (!isset($fields[$key])) {
					$fields[$key] = $def;
				}
			}
		}
		if ($element === 'holiday') {
			$inject = array(
				'ref' => array('type' => 'varchar(30)', 'label' => 'Ref', 'enabled' => 1, 'visible' => 1, 'position' => 1),
				'fk_user' => array('type' => 'integer:User:user/class/user.class.php', 'label' => 'Employee', 'enabled' => 1, 'visible' => 1, 'position' => 10, 'notnull' => 1),
				'date_debut' => array('type' => 'date', 'label' => 'DateStart', 'enabled' => 1, 'visible' => 1, 'position' => 20, 'notnull' => 1),
				'date_fin' => array('type' => 'date', 'label' => 'DateEnd', 'enabled' => 1, 'visible' => 1, 'position' => 21, 'notnull' => 1),
				'fk_type' => array('type' => 'integer', 'label' => 'Type', 'enabled' => 1, 'visible' => 1, 'position' => 30, 'notnull' => 1),
				'statut' => array('type' => 'integer', 'label' => 'Status', 'enabled' => 1, 'visible' => 1, 'position' => 1000),
				'description' => array('type' => 'text', 'label' => 'Description', 'enabled' => 1, 'visible' => 1, 'position' => 40),
				'tms' => array('type' => 'timestamp', 'label' => 'DateModification', 'enabled' => 1, 'visible' => -1, 'position' => 900),
			);
			foreach ($inject as $key => $def) {
				if (!isset($fields[$key])) {
					$fields[$key] = $def;
				}
			}
		}
		return $fields;
	}

	/**
	 * {@inheritDoc}
	 */
	public function getColumns($object)
	{
		$columns = array();
		foreach (array_keys($this->getFields($object)) as $key) {
			if (is_string($key) && $key !== '' && $key[0] !== '@') {
				$columns[] = $key;
			}
		}
		return $columns;
	}

	/**
	 * {@inheritDoc}
	 */
	public function getTableName($object)
	{
		return (string) $object->table_element;
	}

	/**
	 * {@inheritDoc}
	 */
	public function getExtraFields($db, $object)
	{
		require_once DOL_DOCUMENT_ROOT.'/core/class/extrafields.class.php';
		$extrafields = new ExtraFields($db);
		$extrafields->fetch_name_optionals_label($this->getTableName($object));
		return $extrafields;
	}

	/**
	 * {@inheritDoc}
	 *
	 * The expression is first checked against a whitelist (only the three allowed functions, string and
	 * integer literals, and boolean operators), then evaluated by dol_eval().
	 */
	public function evalCondition($expression)
	{
		if (is_bool($expression) || is_int($expression)) {
			return (bool) $expression;
		}
		$expression = trim((string) $expression);
		if ($expression === '') {
			return true;
		}
		$probe = preg_replace('/\b(isModEnabled|getDolGlobalString|getDolGlobalInt)\s*\(\s*(\'[A-Za-z0-9_]*\'|"[A-Za-z0-9_]*")\s*\)/', 'F', $expression);
		if ($probe === null || !preg_match('/^[\sF!&|()0-9=<>]*$/', $probe)) {
			dol_syslog('DoliNova: refused condition expression '.$expression, LOG_WARNING);
			return false;
		}
		$result = dol_eval($expression, 1, 1, '2');
		return !empty($result);
	}

	/**
	 * {@inheritDoc}
	 */
	public function hasRight($user, array $parts)
	{
		if (empty($user) || count($parts) < 2) {
			return false;
		}
		if (count($parts) === 2) {
			return (bool) $user->hasRight($parts[0], $parts[1]);
		}
		return (bool) $user->hasRight($parts[0], $parts[1], $parts[2]);
	}

	/**
	 * {@inheritDoc}
	 */
	public function loadRights($user)
	{
		if (method_exists($user, 'loadRights')) {
			$user->loadRights();
		} else {
			$user->getrights();
		}
	}
}
