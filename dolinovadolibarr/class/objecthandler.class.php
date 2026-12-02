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
 * \file       class/objecthandler.class.php
 * \ingroup    dolinova
 * \brief      Base class of the per-element write handlers (create / update / delete) used by the object.* actions.
 *             Reproduces the logic Dolibarr keeps in pages (see docs/registre-proxys.md).
 */

dol_include_once('/dolinova/lib/dolinova.lib.php');
dol_include_once('/dolinova/class/doliNovaException.class.php');
dol_include_once('/dolinova/class/objectservice.class.php');

/**
 * Write handler of an element.
 */
abstract class DoliNovaObjectHandler
{
	/** @var array<string,array{class:string,file:string}> Handlers by element */
	public static $handlers = array(
		'societe' => array('class' => 'DoliNovaSocieteHandler', 'file' => '/dolinova/class/handlers/societehandler.class.php'),
		'contact' => array('class' => 'DoliNovaContactHandler', 'file' => '/dolinova/class/handlers/contacthandler.class.php'),
		'product' => array('class' => 'DoliNovaProductHandler', 'file' => '/dolinova/class/handlers/producthandler.class.php'),
		'propal' => array('class' => 'DoliNovaPropalHandler', 'file' => '/dolinova/class/handlers/commercialdochandler.class.php'),
		'commande' => array('class' => 'DoliNovaCommandeHandler', 'file' => '/dolinova/class/handlers/commercialdochandler.class.php'),
		'facture' => array('class' => 'DoliNovaFactureHandler', 'file' => '/dolinova/class/handlers/commercialdochandler.class.php'),
		'action' => array('class' => 'DoliNovaActionHandler', 'file' => '/dolinova/class/handlers/actionhandler.class.php'),
		// Lot 4 — opérations (generic handler)
		'project' => array('class' => 'DoliNovaGenericObjectHandler', 'file' => '/dolinova/class/handlers/genericobjecthandler.class.php'),
		'project_task' => array('class' => 'DoliNovaGenericObjectHandler', 'file' => '/dolinova/class/handlers/genericobjecthandler.class.php'),
		'ticket' => array('class' => 'DoliNovaGenericObjectHandler', 'file' => '/dolinova/class/handlers/genericobjecthandler.class.php'),
		'fichinter' => array('class' => 'DoliNovaGenericObjectHandler', 'file' => '/dolinova/class/handlers/genericobjecthandler.class.php'),
		'stock' => array('class' => 'DoliNovaGenericObjectHandler', 'file' => '/dolinova/class/handlers/genericobjecthandler.class.php'),
		'bank_account' => array('class' => 'DoliNovaGenericObjectHandler', 'file' => '/dolinova/class/handlers/genericobjecthandler.class.php'),
		'shipping' => array('class' => 'DoliNovaGenericObjectHandler', 'file' => '/dolinova/class/handlers/genericobjecthandler.class.php'),
		'order_supplier' => array('class' => 'DoliNovaGenericObjectHandler', 'file' => '/dolinova/class/handlers/genericobjecthandler.class.php'),
		'invoice_supplier' => array('class' => 'DoliNovaGenericObjectHandler', 'file' => '/dolinova/class/handlers/genericobjecthandler.class.php'),
		'expensereport' => array('class' => 'DoliNovaGenericObjectHandler', 'file' => '/dolinova/class/handlers/genericobjecthandler.class.php'),
		'holiday' => array('class' => 'DoliNovaGenericObjectHandler', 'file' => '/dolinova/class/handlers/genericobjecthandler.class.php'),
		'contrat' => array('class' => 'DoliNovaGenericObjectHandler', 'file' => '/dolinova/class/handlers/genericobjecthandler.class.php'),
		'member' => array('class' => 'DoliNovaGenericObjectHandler', 'file' => '/dolinova/class/handlers/genericobjecthandler.class.php'),
	);

	/** @var DoliNovaObjectService */
	protected $svc;

	/** @var array */
	protected $descriptor;

	/** @var DoliDB */
	protected $db;

	/** @var User */
	protected $user;

	/** @var Translate */
	protected $langs;

	/**
	 * @param DoliNovaObjectService $svc        Service
	 * @param array                 $descriptor Descriptor
	 */
	public function __construct(DoliNovaObjectService $svc, array $descriptor)
	{
		$this->svc = $svc;
		$this->descriptor = $descriptor;
		$this->db = $svc->db;
		$this->user = $svc->user;
		$this->langs = $svc->langs;
		$this->langs->loadLangs(array('errors', 'main', 'companies', 'other', 'dolinova@dolinova'));
	}

	/**
	 * Handler of an element.
	 *
	 * @param DoliNovaObjectService $svc        Service
	 * @param array                 $descriptor Descriptor
	 * @return DoliNovaObjectHandler
	 * @throws DoliNovaException BAD_REQUEST when the element has no write handler yet
	 */
	public static function forDescriptor(DoliNovaObjectService $svc, array $descriptor)
	{
		$element = $descriptor['element'];
		if (!isset(self::$handlers[$element])) {
			throw new DoliNovaException('BAD_REQUEST', $svc->langs->transnoentitiesnoconv('DoliNovaErrBadRequest'), 'element');
		}
		$def = self::$handlers[$element];
		dol_include_once($def['file']);
		return new $def['class']($svc, $descriptor);
	}

	/**
	 * @param array       $values  Values sent by the client (column key => value, "options_*", virtual "@*")
	 * @param string|null $localId Client temporary id
	 * @param array       $req     Envelope
	 * @return array               Response data
	 */
	abstract public function create(array $values, $localId, array $req);

	/**
	 * @param int         $id      Object id
	 * @param array       $values  Changed values
	 * @param int|null    $baseTms Client base modification time (unix), null = no concurrency check
	 * @param array       $req     Envelope
	 * @return array               Response data
	 */
	abstract public function update($id, array $values, $baseTms, array $req);

	/**
	 * @param int   $id  Object id
	 * @param array $req Envelope
	 * @return array     Response data
	 */
	abstract public function delete($id, array $req);

	/**
	 * Optimistic concurrency check (OFF-31): CONFLICT when the server version changed since baseTms.
	 * With baseValues, non-overlapping field changes are auto-merged (update proceeds).
	 *
	 * @param CommonObject         $object     Object being updated
	 * @param int|null             $baseTms    Client base time
	 * @param array                $values     Fields the client wants to write
	 * @param array|null           $baseValues Snapshot of those fields at baseTms (optional)
	 * @return void
	 * @throws DoliNovaException CONFLICT with data.server and data.changedFields
	 */
	protected function checkConflict($object, $baseTms, array $values = array(), $baseValues = null)
	{
		if ($baseTms === null) {
			return;
		}
		$current = $this->svc->currentTms($this->descriptor, $object->id);
		if ($current === null || (int) $current === (int) $baseTms) {
			return;
		}
		list($server, $readonly) = $this->svc->serializeObject($this->descriptor, $object);

		$overlapping = array();
		if (is_array($baseValues) && !empty($baseValues)) {
			foreach ($values as $field => $mine) {
				if (!is_string($field) || $field === '') {
					continue;
				}
				$base = array_key_exists($field, $baseValues) ? $baseValues[$field] : null;
				$srv = array_key_exists($field, $server) ? $server[$field] : null;
				if ($this->conflictSameValue($srv, $base)) {
					continue; // server unchanged → client-only change, auto-merge
				}
				if ($this->conflictSameValue($mine, $srv)) {
					continue; // already matches server
				}
				if (!$this->conflictSameValue($mine, $base)) {
					$overlapping[] = $field;
				}
			}
			if (empty($overlapping)) {
				return; // OFF-31 auto-merge
			}
		}

		throw new DoliNovaException('CONFLICT', $this->langs->transnoentitiesnoconv('DoliNovaErrConflict'), null, null, array(
			'server' => $server,
			'readonly' => $readonly,
			'changedFields' => $overlapping,
		));
	}

	/**
	 * Loose equality for conflict field comparison (null/'' and numeric strings).
	 *
	 * @param mixed $a
	 * @param mixed $b
	 * @return bool
	 */
	protected function conflictSameValue($a, $b)
	{
		if ($a === '' || $a === false) {
			$a = null;
		}
		if ($b === '' || $b === false) {
			$b = null;
		}
		if ($a === null && $b === null) {
			return true;
		}
		if (is_numeric($a) && is_numeric($b)) {
			return (float) $a === (float) $b;
		}
		return (string) $a === (string) $b;
	}

	/**
	 * Build a VALIDATION_FAILED error on a field.
	 *
	 * @param string      $field Field key
	 * @param string      $label Field label
	 * @param string      $key   Dolibarr error key
	 * @return DoliNovaException
	 */
	protected function invalid($field, $label, $key = 'ErrorFieldRequired')
	{
		return new DoliNovaException('VALIDATION_FAILED', $this->langs->transnoentitiesnoconv($key, $label), $field, $key);
	}

	/**
	 * Validate and convert the values of a request against the merged field definitions.
	 *
	 * @param array        $values  Client values
	 * @param string       $context 'create' or 'edit'
	 * @param CommonObject $object  Object (for $fields and extrafields)
	 * @return array{columns:array,props:array,extras:array,virtuals:array,defs:array}
	 * @throws DoliNovaException
	 */
	protected function prepareValues(array $values, $context, $object)
	{
		$defs = $this->svc->descriptors->collectFields($this->descriptor, $object, $context, true);
		$out = array('columns' => array(), 'props' => array(), 'extras' => array(), 'virtuals' => array(), 'defs' => $defs);

		// Accept the Dolibarr style nested extrafields too
		if (isset($values['array_options']) && is_array($values['array_options'])) {
			foreach ($values['array_options'] as $k => $v) {
				$values[$k] = $v;
			}
			unset($values['array_options']);
		}

		foreach ($values as $key => $value) {
			$key = (string) $key;
			if (!isset($defs[$key]) || !empty($defs[$key]['readonly']) || !empty($defs[$key]['noteditable'])) {
				throw new DoliNovaException('VALIDATION_FAILED', $this->langs->transnoentitiesnoconv('DoliNovaErrUnknownField', $key), $key);
			}
			$def = $defs[$key];
			$converted = $this->convertValue($def, $value);
			if ($def['source'] === 'extrafield') {
				$out['extras'][$key] = $converted;
			} elseif (!empty($def['virtual'])) {
				$out['virtuals'][$key] = $converted;
			} else {
				$out['columns'][$key] = $converted;
				$out['props'][$def['property']] = $converted;
			}
		}

		if ($context === 'create') {
			// Default values, like the pre-filled creation form
			foreach ($defs as $key => $def) {
				if ($def['default'] === null || $def['default'] === 'auto' || !empty($def['virtual']) || array_key_exists($key, $values)) {
					continue;
				}
				if ($def['source'] === 'extrafield') {
					$out['extras'][$key] = $this->convertValue($def, $def['default']);
				} else {
					$out['columns'][$key] = $def['default'];
					$out['props'][$def['property']] = $def['default'];
				}
			}
		}

		// Required fields
		foreach ($defs as $key => $def) {
			if (empty($def['required']) || !empty($def['readonly'])) {
				continue;
			}
			$provided = array_key_exists($key, $out['columns']) || array_key_exists($key, $out['extras']) || array_key_exists($key, $out['virtuals']);
			if ($context === 'edit' && !$provided) {
				continue;
			}
			$val = array_key_exists($key, $out['columns']) ? $out['columns'][$key] : (array_key_exists($key, $out['extras']) ? $out['extras'][$key] : (array_key_exists($key, $out['virtuals']) ? $out['virtuals'][$key] : null));
			if ($val === null || $val === '' || $val === array()) {
				throw $this->invalid($key, $def['label']);
			}
		}

		return $out;
	}

	/**
	 * Convert a client value to what Dolibarr properties expect, rejecting invalid ones.
	 *
	 * @param array $def   Field definition
	 * @param mixed $value Client value
	 * @return mixed
	 * @throws DoliNovaException
	 */
	protected function convertValue(array $def, $value)
	{
		$key = $def['key'];
		$type = $def['type'];

		if (!empty($def['multiple'])) {
			if ($value === null || $value === '') {
				return array();
			}
			if (!is_array($value)) {
				$value = array($value);
			}
			$list = array();
			foreach ($value as $item) {
				if (is_array($item) || is_object($item)) {
					throw $this->invalid($key, $def['label'], 'ErrorBadValueForParameter');
				}
				$list[] = ($type === 'link') ? (int) $item : (string) $item;
			}
			return $list;
		}
		if ($type === 'json') {
			if ($value === null || $value === '') {
				return array();
			}
			if (is_object($value)) {
				$value = (array) $value;
			}
			if (!is_array($value)) {
				throw $this->invalid($key, $def['label'], 'ErrorBadValueForParameter');
			}
			$clean = array();
			foreach ($value as $k => $v) {
				if (is_scalar($v) && preg_match('/^[a-zA-Z0-9_\-]+$/', (string) $k)) {
					$clean[(string) $k] = dol_string_nohtmltag((string) $v, 1);
				}
			}
			return $clean;
		}
		if (is_array($value) || is_object($value)) {
			throw $this->invalid($key, $def['label'], 'ErrorBadValueForParameter');
		}

		// Options (select / radio / status). Empty options[] means the dict failed to load — do not
		// reject every value (classic bug for c_tva when the label column was wrong).
		if ($def['options'] !== null && is_array($def['options']) && count($def['options']) > 0 && $value !== null && $value !== '') {
			$match = null;
			foreach ($def['options'] as $option) {
				// Float-tolerant compare for VAT rates ("21" vs "21.000")
				$ov = $option['value'];
				if ((string) $ov === (string) $value || (is_numeric($ov) && is_numeric($value) && (float) $ov === (float) $value)) {
					$match = $ov;
					break;
				}
			}
			if ($match === null) {
				throw $this->invalid($key, $def['label'], 'ErrorBadValueForParameter');
			}
			return $match;
		}

		switch ($type) {
			case 'integer':
			case 'link':
				if ($value === null || $value === '') {
					return $def['source'] === 'extrafield' ? null : 0;
				}
				if (is_bool($value)) {
					return $value ? 1 : 0;
				}
				if (!is_numeric($value)) {
					throw $this->invalid($key, $def['label'], 'ErrorBadValueForParameter');
				}
				return (int) $value;
			case 'double':
				if ($value === null || $value === '') {
					return null;
				}
				if (!is_numeric($value)) {
					throw $this->invalid($key, $def['label'], 'ErrorBadValueForParameter');
				}
				return (float) $value;
			case 'boolean':
				if ($value === null || $value === '') {
					return 0;
				}
				return filter_var($value, FILTER_VALIDATE_BOOLEAN) ? 1 : 0;
			case 'date':
			case 'datetime':
			case 'timestamp':
				if ($value === null || $value === '') {
					return null;
				}
				$ts = dolinova_parse_iso((string) $value);
				if ($ts === null) {
					throw $this->invalid($key, $def['label'], 'ErrorBadDateFormat');
				}
				return $ts;
			case 'html':
				return ($value === null) ? '' : dol_htmlwithnojs((string) $value);
			default:
				$str = ($value === null) ? '' : trim(dol_string_nohtmltag((string) $value, ($type === 'text' || $def['widget'] === 'textarea') ? 0 : 1));
				if ($def['length'] !== null && $type === 'varchar' && dol_strlen($str) > (int) $def['length']) {
					throw $this->invalid($key, $def['label'], 'ErrorValueTooLong');
				}
				return $str;
		}
	}

	/**
	 * Copy extrafield values to array_options in the format expected by Dolibarr.
	 *
	 * @param CommonObject $object Object
	 * @param array        $extras Converted extrafield values (key options_x)
	 * @param array        $defs   Field definitions
	 * @return void
	 */
	protected function applyExtras($object, array $extras, array $defs)
	{
		if (!is_array($object->array_options)) {
			$object->array_options = array();
		}
		foreach ($extras as $key => $value) {
			$type = isset($defs[$key]['extraType']) ? $defs[$key]['extraType'] : 'varchar';
			if ($type === 'checkbox' && is_array($value)) {
				$value = implode(',', $value);
			} elseif ($type === 'boolean') {
				$value = $value ? 1 : 0;
			}
			$object->array_options[$key] = $value;
		}
	}
}
