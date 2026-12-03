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
 * \file       class/objectservice.class.php
 * \ingroup    dolinova
 * \brief      Shared logic of the object.* and sync.* actions: descriptors, visibility filters (same as
 *             Dolibarr list pages), serialization, temporary id resolution, optimistic concurrency.
 */

dol_include_once('/dolinova/lib/dolinova.lib.php');
dol_include_once('/dolinova/class/doliNovaException.class.php');
dol_include_once('/dolinova/class/descriptormanager.class.php');

/**
 * Helper service used by the object actions.
 */
class DoliNovaObjectService
{
	/** @var string[] Columns never sent to a client */
	protected static $sensitiveColumns = array('webservices_key', 'pass', 'pass_crypted', 'pass_temp', 'api_key', 'import_key', 'ip');

	/** @var DoliDB */
	public $db;

	/** @var User */
	public $user;

	/** @var Translate */
	public $langs;

	/** @var DoliNovaDescriptorManager */
	public $descriptors;

	/** @var DoliNovaCompatInterface */
	public $compat;

	/**
	 * @param DoliDB    $db    Database handler
	 * @param User      $user  User
	 * @param Translate $langs Translator
	 */
	public function __construct($db, $user, $langs)
	{
		$this->db = $db;
		$this->user = $user;
		$this->langs = $langs;
		$this->descriptors = new DoliNovaDescriptorManager($db, $user, $langs);
		$this->compat = dolinova_compat();
	}

	/**
	 * Descriptor of the element of the request, checked for module availability.
	 *
	 * @param array $req Envelope
	 * @return array
	 * @throws DoliNovaException
	 */
	public function requireDescriptor(array $req)
	{
		$element = isset($req['element']) ? (string) $req['element'] : '';
		if ($element === '') {
			throw new DoliNovaException('BAD_REQUEST', $this->langs->transnoentitiesnoconv('DoliNovaErrBadRequest'), 'element');
		}
		$descriptor = $this->descriptors->load($element);
		if ($descriptor === null) {
			throw new DoliNovaException('BAD_REQUEST', $this->langs->transnoentitiesnoconv('DoliNovaErrBadRequest'), 'element');
		}
		if (!empty($descriptor['module']) && !isModEnabled($descriptor['module'])) {
			throw new DoliNovaException('MODULE_DISABLED', $this->langs->transnoentitiesnoconv('DoliNovaErrModuleDisabled'), 'element');
		}
		return $descriptor;
	}

	/**
	 * @param array  $descriptor Descriptor
	 * @param string $right      read|create|update|delete
	 * @return void
	 * @throws DoliNovaException
	 */
	public function requireRight(array $descriptor, $right)
	{
		if (!$this->descriptors->hasRight($descriptor, $right)) {
			throw new DoliNovaException('FORBIDDEN', $this->langs->transnoentitiesnoconv('DoliNovaErrForbidden'));
		}
	}

	/**
	 * @param array $descriptor Descriptor
	 * @return CommonObject
	 * @throws DoliNovaException
	 */
	public function newObject(array $descriptor)
	{
		$object = $this->descriptors->newObject($descriptor);
		if (!$object) {
			throw new DoliNovaException('INTERNAL_ERROR', 'Cannot instantiate '.$descriptor['element']);
		}
		return $object;
	}

	/**
	 * SQL conditions (starting with " AND") restricting rows to what the user may see, as Dolibarr list pages do.
	 *
	 * @param array  $descriptor Descriptor
	 * @param string $alias      Main table alias
	 * @return string
	 */
	/**
	 * Strict entity SQL fragment (current session only — no MultiCompany sharing expansion).
	 *
	 * @param string $alias Table alias
	 * @return string Starts with " AND"
	 */
	public function entityEqualsSql($alias = 's')
	{
		global $conf;

		$a = preg_replace('/[^a-z0-9_]/i', '', $alias);
		if ($a === '') {
			$a = 's';
		}
		return " AND ".$a.".entity = ".((int) $conf->entity);
	}

	/**
	 * Ensure a linked object (third party, product, …) is visible in the current entity.
	 *
	 * @param string $element Descriptor element
	 * @param int    $id      Row id
	 * @param string $field   Error field name
	 * @return void
	 * @throws DoliNovaException
	 */
	public function assertLinkVisible($element, $id, $field = 'id')
	{
		$id = (int) $id;
		if ($id <= 0) {
			return;
		}
		$element = (string) $element;
		// Dictionary / non-managed targets (c_country, c_tva, …) are not DoliNova elements.
		if ($element === '' || strpos($element, 'c_') === 0 || !preg_match('/^[a-z][a-z0-9_]*$/', $element)) {
			return;
		}
		$descriptor = $this->descriptors->load($element);
		if ($descriptor === null) {
			return;
		}
		if (!empty($descriptor['module']) && !isModEnabled($descriptor['module'])) {
			return;
		}
		if (!$this->isVisible($descriptor, $id)) {
			throw new DoliNovaException('NOT_FOUND', $this->langs->transnoentitiesnoconv('DoliNovaErrNotFound'), $field);
		}
	}

	public function visibilityWhere(array $descriptor, $alias = 's')
	{
		$element = $descriptor['element'];
		$a = preg_replace('/[^a-z0-9_]/i', '', $alias);
		// Strict isolation: never widen to MultiCompany shared partners via getEntity().
		$sql = $this->entityEqualsSql($a);

		if ($element === 'societe') {
			// Same rules as societe/list.php
			if (!$this->user->hasRight('fournisseur', 'lire')) {
				$sql .= " AND (".$a.".fournisseur <> 1 OR ".$a.".client <> 0)";
			}
			$socid = !empty($this->user->socid) ? (int) $this->user->socid : 0;
			if ($socid > 0) {
				$sql .= " AND ".$a.".rowid = ".$socid;
			} elseif (!$this->descriptors->hasRight($descriptor, 'seeAll')) {
				$sql .= " AND EXISTS (SELECT sc.fk_soc FROM ".$this->db->prefix()."societe_commerciaux as sc WHERE sc.fk_soc = ".$a.".rowid AND sc.fk_user = ".((int) $this->user->id).")";
			}
		} elseif ($element === 'contact') {
			// Same rules as contact/list.php (alias points at socpeople)
			$socid = !empty($this->user->socid) ? (int) $this->user->socid : 0;
			if ($socid > 0) {
				$sql .= " AND ".$a.".fk_soc = ".$socid;
			} elseif (!$this->descriptors->hasRight($descriptor, 'seeAll')) {
				$sql .= " AND (".$a.".fk_soc IS NULL OR EXISTS (SELECT sc.fk_soc FROM ".$this->db->prefix()."societe_commerciaux as sc WHERE sc.fk_soc = ".$a.".fk_soc AND sc.fk_user = ".((int) $this->user->id)."))";
			}
		} elseif ($element === 'product') {
			// Entity scope only (product/list.php); no sales-rep filter on products.
		} elseif (in_array($element, array('propal', 'commande', 'facture'), true)) {
			// Same commercial visibility as list.php: restrict to assigned third parties.
			$socid = !empty($this->user->socid) ? (int) $this->user->socid : 0;
			if ($socid > 0) {
				$sql .= " AND ".$a.".fk_soc = ".$socid;
			} elseif (!$this->descriptors->hasRight($descriptor, 'seeAll')) {
				$sql .= " AND EXISTS (SELECT sc.fk_soc FROM ".$this->db->prefix()."societe_commerciaux as sc WHERE sc.fk_soc = ".$a.".fk_soc AND sc.fk_user = ".((int) $this->user->id).")";
			}
		} elseif ($element === 'action') {
			// Agenda: my events unless allactions.read.
			if (!$this->descriptors->hasRight($descriptor, 'seeAll')) {
				$sql .= " AND (".$a.".fk_user_action = ".((int) $this->user->id);
				$sql .= " OR EXISTS (SELECT ua.fk_actioncomm FROM ".$this->db->prefix()."actioncomm_resources as ua WHERE ua.fk_actioncomm = ".$a.".id AND ua.element_type = 'user' AND ua.fk_element = ".((int) $this->user->id)."))";
			}
		} elseif ($element === 'project') {
			// Same as projet/list.php: public + assigned contacts unless projet.all.lire.
			if (!$this->descriptors->hasRight($descriptor, 'seeAll')) {
				require_once DOL_DOCUMENT_ROOT.'/projet/class/project.class.php';
				$projectstatic = new Project($this->db);
				$projectsListId = $projectstatic->getProjectsAuthorizedForUser($this->user, 0, 1);
				if ($projectsListId === '' || $projectsListId === null) {
					$sql .= " AND 1 = 0";
				} else {
					$sql .= " AND ".$a.".rowid IN (".$this->db->sanitize($projectsListId).")";
				}
			}
		}
		return $sql;
	}

	/**
	 * Is the row visible to the user? (entity + rights restrictions)
	 *
	 * @param array $descriptor Descriptor
	 * @param int   $id         Row id
	 * @return bool
	 */
	/**
	 * Primary key column (usually rowid; actioncomm uses id).
	 *
	 * @param array $descriptor Descriptor
	 * @return string
	 */
	public function idColumn(array $descriptor)
	{
		$col = isset($descriptor['idField']) ? (string) $descriptor['idField'] : 'rowid';
		return preg_replace('/[^a-zA-Z0-9_]/', '', $col) ?: 'rowid';
	}

	public function isVisible(array $descriptor, $id)
	{
		$table = $this->tableOf($descriptor);
		$idCol = $this->idColumn($descriptor);
		$sql = "SELECT s.".$idCol." FROM ".$this->db->prefix().$table." as s WHERE s.".$idCol." = ".((int) $id).$this->visibilityWhere($descriptor, 's');
		$res = $this->db->query($sql);
		return $res && $this->db->num_rows($res) > 0;
	}

	/**
	 * Load a Dolibarr object the user may see.
	 *
	 * @param array $descriptor Descriptor
	 * @param int   $id         Row id
	 * @return CommonObject
	 * @throws DoliNovaException NOT_FOUND
	 */
	public function fetchVisible(array $descriptor, $id)
	{
		if (!$this->isVisible($descriptor, $id)) {
			throw new DoliNovaException('NOT_FOUND', $this->langs->transnoentitiesnoconv('DoliNovaErrNotFound'));
		}
		$object = $this->newObject($descriptor);
		if ($object->fetch((int) $id) <= 0) {
			throw new DoliNovaException('NOT_FOUND', $this->langs->transnoentitiesnoconv('DoliNovaErrNotFound'));
		}
		return $object;
	}

	/**
	 * Load a Dolibarr object without visibility restriction (to return the result of a write the user just did).
	 *
	 * @param array $descriptor Descriptor
	 * @param int   $id         Row id
	 * @return CommonObject
	 * @throws DoliNovaException NOT_FOUND
	 */
	public function fetchRaw(array $descriptor, $id)
	{
		$object = $this->newObject($descriptor);
		if ($object->fetch((int) $id) <= 0) {
			throw new DoliNovaException('NOT_FOUND', $this->langs->transnoentitiesnoconv('DoliNovaErrNotFound'));
		}
		return $object;
	}

	/**
	 * Table name (without prefix) of a descriptor element.
	 *
	 * @param array $descriptor Descriptor
	 * @return string
	 */
	public function tableOf(array $descriptor)
	{
		$object = $this->newObject($descriptor);
		return $this->compat->getTableName($object);
	}

	/**
	 * Resolve an id received from a client: integer id, numeric string, or temporary id (tmp:<device>:<element>:<seq>).
	 *
	 * @param string $element Element
	 * @param mixed  $id      Id or local id
	 * @return int            Dolibarr id
	 * @throws DoliNovaException BAD_REQUEST, DEPENDENCY_PENDING (local id not yet mapped)
	 */
	public function resolveId($element, $id)
	{
		global $conf;

		if (is_string($id) && strpos($id, 'tmp:') === 0) {
			$sql = "SELECT fk_object FROM ".$this->db->prefix()."dolinova_idmap WHERE entity = ".((int) $conf->entity);
			$sql .= " AND local_id = '".$this->db->escape($id)."' AND element = '".$this->db->escape($element)."'";
			$res = $this->db->query($sql);
			if ($res && ($obj = $this->db->fetch_object($res))) {
				return (int) $obj->fk_object;
			}
			throw new DoliNovaException('DEPENDENCY_PENDING', $this->langs->transnoentitiesnoconv('DoliNovaErrDependencyPending'), 'id');
		}
		if ((is_int($id) || (is_string($id) && ctype_digit($id))) && (int) $id > 0) {
			return (int) $id;
		}
		throw new DoliNovaException('BAD_REQUEST', $this->langs->transnoentitiesnoconv('DoliNovaErrBadRequest'), 'id');
	}

	/**
	 * Find the Dolibarr id already mapped to a local id (idempotency of creations).
	 *
	 * @param string $element Element
	 * @param string $localId Local id
	 * @return int            Id or 0
	 */
	public function findMapped($element, $localId)
	{
		global $conf;

		$sql = "SELECT fk_object FROM ".$this->db->prefix()."dolinova_idmap WHERE entity = ".((int) $conf->entity);
		$sql .= " AND local_id = '".$this->db->escape($localId)."' AND element = '".$this->db->escape($element)."'";
		$res = $this->db->query($sql);
		if ($res && ($obj = $this->db->fetch_object($res))) {
			return (int) $obj->fk_object;
		}
		return 0;
	}

	/**
	 * Record a temporary id mapping.
	 *
	 * @param string   $element  Element
	 * @param string   $localId  Local id
	 * @param int      $id       Dolibarr id
	 * @param int|null $deviceId Device row id
	 * @return void
	 * @throws DoliNovaException
	 */
	public function recordIdmap($element, $localId, $id, $deviceId = null)
	{
		global $conf;

		$sql = "INSERT INTO ".$this->db->prefix()."dolinova_idmap (entity, local_id, element, fk_object, fk_device, date_creation)";
		$sql .= " VALUES (".((int) $conf->entity).", '".$this->db->escape(dol_trunc($localId, 128, 'right', 'UTF-8', 1))."', '".$this->db->escape($element)."', ".((int) $id).",";
		$sql .= " ".($deviceId ? ((int) $deviceId) : 'NULL').", '".$this->db->idate(dol_now())."')";
		if (!$this->db->query($sql)) {
			throw new DoliNovaException('INTERNAL_ERROR', $this->db->lasterror());
		}
	}

	/**
	 * Current modification time of a row (unix timestamp).
	 *
	 * @param array $descriptor Descriptor
	 * @param int   $id         Row id
	 * @return int|null
	 */
	public function currentTms(array $descriptor, $id)
	{
		$table = $this->tableOf($descriptor);
		$idCol = $this->idColumn($descriptor);
		$sql = "SELECT tms FROM ".$this->db->prefix().$table." as s WHERE s.".$idCol." = ".((int) $id).$this->entityEqualsSql('s');
		$res = $this->db->query($sql);
		if ($res && ($obj = $this->db->fetch_object($res)) && !empty($obj->tms)) {
			return (int) $this->db->jdate($obj->tms);
		}
		return null;
	}

	/**
	 * Columns readable through list/read/sync for an element: fields visible in a descriptor context + technical ones.
	 *
	 * @param array        $descriptor Descriptor
	 * @param CommonObject $object     Object
	 * @return string[]
	 */
	public function readColumns(array $descriptor, $object)
	{
		$coreFields = $this->compat->getFields($object);
		$columns = array();
		$idCol = $this->idColumn($descriptor);
		foreach (array($idCol, 'rowid', 'tms', 'datec', 'entity') as $technical) {
			if (isset($coreFields[$technical]) && !in_array($technical, $columns, true)) {
				$columns[] = $technical;
			}
		}
		foreach ($this->descriptors->collectFields($descriptor, $object, null, false) as $key => $def) {
			if (empty($def['virtual']) && isset($coreFields[$key]) && !in_array($key, $columns, true) && !in_array($key, self::$sensitiveColumns, true)) {
				$columns[] = $key;
			}
		}
		return $columns;
	}

	/**
	 * Every selectable column of an element (for list requests): all $fields columns but sensitive ones.
	 *
	 * @param CommonObject $object Object
	 * @return string[]
	 */
	public function selectableColumns($object)
	{
		$columns = array();
		foreach ($this->compat->getColumns($object) as $key) {
			if (!in_array($key, self::$sensitiveColumns, true)) {
				$columns[] = $key;
			}
		}
		return $columns;
	}

	/**
	 * Base type of a $fields column.
	 *
	 * @param CommonObject $object Object
	 * @param string       $column Column
	 * @return string               integer|double|varchar|text|html|date|datetime|timestamp|boolean|link|json
	 */
	public function columnType($object, $column)
	{
		$fields = $this->compat->getFields($object);
		$raw = isset($fields[$column]['type']) ? $fields[$column]['type'] : 'varchar';
		$norm = DoliNovaDescriptorManager::normalizeType($raw);
		return $norm[0] === 'link' ? 'integer' : $norm[0];
	}

	/**
	 * Cast a raw database value to its JSON representation.
	 *
	 * @param string $type  Base type
	 * @param mixed  $value Raw value
	 * @return mixed
	 */
	public function castValue($type, $value)
	{
		if ($value === null) {
			return null;
		}
		switch ($type) {
			case 'integer':
				return (int) $value;
			case 'double':
				return (float) $value;
			case 'boolean':
				return (bool) $value;
			case 'datetime':
			case 'timestamp':
				return ($value === '' || $value === '0000-00-00 00:00:00') ? null : dolinova_iso($this->db->jdate($value));
			case 'date':
				return ($value === '' || $value === '0000-00-00') ? null : gmdate('Y-m-d', (int) $this->db->jdate($value, 'gmt'));
			default:
				return (string) $value;
		}
	}

	/**
	 * Load the full representation of an object a client may display or edit.
	 *
	 * @param array        $descriptor Descriptor
	 * @param CommonObject $object     Object already fetched
	 * @return array{0:array,1:string[]} Serialized object, list of read-only fields for this object
	 */
	public function serializeObject(array $descriptor, $object)
	{
		$table = $this->compat->getTableName($object);
		$columns = $this->readColumns($descriptor, $object);
		// Drop phantom fields present in CommonObject::$fields but absent from the real table
		// (e.g. Account::$fields['accountancy_journal']).
		$real = $this->tableColumnSet($table);
		if ($real) {
			$columns = array_values(array_filter($columns, function ($column) use ($real) {
				return isset($real[$column]);
			}));
		}
		$idCol = $this->idColumn($descriptor);
		if (!in_array($idCol, $columns, true) && isset($real[$idCol])) {
			array_unshift($columns, $idCol);
		}
		$sql = "SELECT s.".implode(', s.', array_map(array($this, 'safeColumn'), $columns));
		$sql .= " FROM ".$this->db->prefix().$table." as s WHERE s.".$idCol." = ".((int) $object->id);
		$res = $this->db->query($sql);
		if (!$res || !($row = $this->db->fetch_object($res))) {
			throw new DoliNovaException('NOT_FOUND', $this->langs->transnoentitiesnoconv('DoliNovaErrNotFound'));
		}
		$out = array();
		foreach ($columns as $column) {
			$out[$column] = $this->castValue($this->columnType($object, $column), $row->$column);
		}
		// Normalize primary key as rowid for the Angular client contract.
		if (!isset($out['rowid']) && isset($out[$idCol])) {
			$out['rowid'] = $out[$idCol];
		}
		if (isset($out['tms'])) {
			$out['tms'] = dolinova_iso($this->db->jdate($row->tms));
		}

		// Virtual and extra fields (extrafields also flattened as options_* for the form)
		$defs = $this->descriptors->collectFields($descriptor, $object, null, true);
		$object->fetch_optionals();
		$arrayOptions = array();
		foreach ($defs as $key => $def) {
			if ($def['source'] === 'extrafield') {
				$value = isset($object->array_options[$key]) ? $object->array_options[$key] : null;
				$cast = $this->castExtraValue(isset($def['extraType']) ? $def['extraType'] : 'varchar', $value);
				$arrayOptions[$key] = $cast;
				$out[$key] = $cast;
			} elseif (!empty($def['virtual'])) {
				$out[$key] = $this->readVirtual($descriptor, $object, $key);
			}
		}
		$out['array_options'] = $arrayOptions;

		$readonly = array();
		// Fields made read-only by an object state (ex: customer code frozen by the numbering module)
		foreach ($this->descriptors->collectFields($descriptor, $object, 'edit', false) as $key => $def) {
			$rule = isset($descriptor['fields'][$key]['readonly']) ? $descriptor['fields'][$key]['readonly'] : null;
			if (is_string($rule) && strpos($rule, 'onupdate:') === 0) {
				$method = substr($rule, 9);
				if (preg_match('/^[a-z_]+$/i', $method) && method_exists($object, $method) && !$object->$method()) {
					$readonly[] = $key;
				}
			}
		}

		return array($out, $readonly);
	}

	/**
	 * @param string $column Column name
	 * @return string
	 */
	public function safeColumn($column)
	{
		return preg_replace('/[^a-zA-Z0-9_]/', '', (string) $column);
	}

	/**
	 * Cached set of physical columns for a table (without prefix).
	 *
	 * @param string $table Table name without prefix
	 * @return array<string,true>
	 */
	protected function tableColumnSet($table)
	{
		static $cache = array();
		$table = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $table);
		if ($table === '') {
			return array();
		}
		if (isset($cache[$table])) {
			return $cache[$table];
		}
		$set = array();
		foreach (dolinova_table_columns($this->db, $table) as $col) {
			$set[$col] = true;
		}
		$cache[$table] = $set;
		return $set;
	}

	/**
	 * Convert an extrafield value stored by Dolibarr to JSON.
	 *
	 * @param string $type  Extrafield type
	 * @param mixed  $value Value from array_options
	 * @return mixed
	 */
	protected function castExtraValue($type, $value)
	{
		if ($value === null || $value === '') {
			return null;
		}
		switch ($type) {
			case 'int':
			case 'stars':
				return (int) $value;
			case 'double':
			case 'price':
				return (float) $value;
			case 'boolean':
				return (bool) $value;
			case 'date':
			case 'datetime':
				return is_numeric($value) ? dolinova_iso((int) $value) : (string) $value;
			case 'checkbox':
				return array_values(array_filter(explode(',', (string) $value), 'strlen'));
			default:
				return (string) $value;
		}
	}

	/**
	 * Value of a virtual field (@commercial, @categories_customer, @no_email, @socialnetworks).
	 *
	 * @param array        $descriptor Descriptor
	 * @param CommonObject $object     Object
	 * @param string       $key        Virtual key
	 * @return mixed
	 */
	protected function readVirtual(array $descriptor, $object, $key)
	{
		switch ($key) {
			case '@commercial':
				$ids = array();
				$res = $this->db->query("SELECT fk_user FROM ".$this->db->prefix()."societe_commerciaux WHERE fk_soc = ".((int) $object->id));
				while ($res && ($obj = $this->db->fetch_object($res))) {
					$ids[] = (int) $obj->fk_user;
				}
				return $ids;
			case '@categories_customer':
				$ids = array();
				if (isModEnabled('categorie')) {
					require_once DOL_DOCUMENT_ROOT.'/categories/class/categorie.class.php';
					$cat = new Categorie($this->db);
					$cats = $cat->containing($object->id, Categorie::TYPE_CUSTOMER);
					if (is_array($cats)) {
						foreach ($cats as $c) {
							$ids[] = (int) $c->id;
						}
					}
				}
				return $ids;
			case '@no_email':
				if (isModEnabled('mailing') && method_exists($object, 'getNoEmail')) {
					return (int) $object->getNoEmail() > 0;
				}
				return false;
			case '@socialnetworks':
				return !empty($object->socialnetworks) && is_array($object->socialnetworks) ? $object->socialnetworks : new stdClass();
			default:
				return null;
		}
	}
}
