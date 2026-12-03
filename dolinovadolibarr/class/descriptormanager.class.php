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
 * \file       class/descriptormanager.class.php
 * \ingroup    dolinova
 * \brief      Loads object descriptors (descriptors/core/*.php) and merges them with $fields and extrafields
 *             to produce the screen schema returned by meta.schema (docs/specifications/04-descripteurs-coeur.md).
 */

dol_include_once('/dolinova/lib/dolinova.lib.php');

/**
 * Descriptor loader and schema builder.
 */
class DoliNovaDescriptorManager
{
	/** @var string[] Valid schema contexts */
	public static $contexts = array('list', 'card', 'create', 'edit', 'mobile-list', 'mobile-card');

	/** @var DoliDB */
	protected $db;

	/** @var User */
	protected $user;

	/** @var Translate */
	protected $langs;

	/** @var DoliNovaCompatInterface */
	protected $compat;

	/** @var array<string,array|null> Cache of loaded descriptors */
	protected $cache = array();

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
		$this->compat = dolinova_compat();
		// Broad baseline so $object->fields[*]['label'] lang keys resolve (Country, BankAccount…).
		$this->langs->loadLangs(array(
			'main', 'other', 'companies', 'products', 'stocks', 'banks', 'bills', 'orders', 'propal',
			'sendings', 'projects', 'categories', 'users', 'dict', 'multicurrency', 'dolinova@dolinova',
		));
	}

	/**
	 * Load lang files declared by the descriptor (plus baseline).
	 * Dolibarr stores field captions as translation keys in `$object->fields[$key]['label']`
	 * (see CommonObject::$fields), resolved via htdocs/langs/<locale>/*.lang.
	 *
	 * @param array $descriptor Descriptor
	 * @return void
	 */
	protected function loadDescriptorLangs(array $descriptor)
	{
		$files = array(
			'main', 'other', 'companies', 'products', 'stocks', 'banks', 'bills', 'orders', 'propal',
			'sendings', 'projects', 'categories', 'users', 'dict', 'multicurrency', 'dolinova@dolinova',
		);
		if (!empty($descriptor['langs']) && is_array($descriptor['langs'])) {
			foreach ($descriptor['langs'] as $file) {
				if (is_string($file) && $file !== '') {
					$files[] = $file;
				}
			}
		}
		$this->langs->loadLangs(array_values(array_unique($files)));
	}

	/**
	 * Elements having a descriptor file.
	 *
	 * @return string[]
	 */
	public function listElements()
	{
		$elements = array();
		// Never put glob wildcards inside dol_buildpath/dolinova_path: the `*` breaks custom/ resolution
		// and falls back to a non-existent htdocs/dolinova/... path (empty catalog).
		$dir = dolinova_path('/descriptors/core');
		foreach (glob(rtrim($dir, '/').'/*.php') ?: array() as $file) {
			$name = basename($file, '.php');
			if (preg_match('/^[a-z][a-z0-9_]*$/', $name)) {
				$elements[] = $name;
			}
		}
		sort($elements);
		return $elements;
	}

	/**
	 * Load a descriptor: base file then overrides of versions <= installed Dolibarr major, in ascending order.
	 *
	 * @param string $element Element name
	 * @return array|null     Null if unknown
	 */
	public function load($element)
	{
		$element = (string) $element;
		if (!preg_match('/^[a-z][a-z0-9_]*$/', $element)) {
			return null;
		}
		if (array_key_exists($element, $this->cache)) {
			return $this->cache[$element];
		}
		$base = dolinova_path('/descriptors/core/'.$element.'.php');
		if (!is_readable($base)) {
			$this->cache[$element] = null;
			return null;
		}
		$descriptor = include $base;
		if (!is_array($descriptor)) {
			$this->cache[$element] = null;
			return null;
		}
		$major = $this->compat->dolibarrMajor();
		$overrides = array();
		$coreDir = dolinova_path('/descriptors/core');
		foreach (glob(rtrim($coreDir, '/').'/v*', GLOB_ONLYDIR) ?: array() as $dir) {
			if (preg_match('/\/v(\d+)$/', $dir, $m) && (int) $m[1] <= $major && is_readable($dir.'/'.$element.'.php')) {
				$overrides[(int) $m[1]] = $dir.'/'.$element.'.php';
			}
		}
		ksort($overrides);
		foreach ($overrides as $file) {
			$over = include $file;
			if (is_array($over)) {
				$descriptor = array_replace_recursive($descriptor, $over);
			}
		}
		$this->cache[$element] = $descriptor;
		return $descriptor;
	}

	/**
	 * Is the object exposed to the current user (module enabled and read right)?
	 *
	 * @param array $descriptor Descriptor
	 * @return bool
	 */
	public function isExposed(array $descriptor)
	{
		if (!empty($descriptor['module']) && !isModEnabled($descriptor['module'])) {
			return false;
		}
		return $this->hasRight($descriptor, 'read');
	}

	/**
	 * @param array  $descriptor Descriptor
	 * @param string $right      read|create|update|delete|seeAll
	 * @return bool
	 */
	public function hasRight(array $descriptor, $right)
	{
		if (empty($descriptor['rights'][$right])) {
			return false;
		}
		return $this->compat->hasRight($this->user, $descriptor['rights'][$right]);
	}

	/**
	 * Instantiate the Dolibarr object of a descriptor.
	 *
	 * @param array $descriptor Descriptor
	 * @return CommonObject|null
	 */
	public function newObject(array $descriptor)
	{
		return $this->compat->newObject($this->db, $descriptor);
	}

	/**
	 * Translate a key to plain text (no HTML entities).
	 *
	 * @param string $key    Translation key
	 * @param string $p1     Parameter
	 * @return string
	 */
	public function tr($key, $p1 = '')
	{
		return $this->langs->transnoentitiesnoconv((string) $key, $p1);
	}

	/**
	 * Map the Dolibarr "visible" semantic (-6..6) to schema contexts.
	 *
	 * Absolute value = contexts (1=list+forms, 2=list, 3=forms, 4=list+view/edit,
	 * 5=list+view, 6=list+view/edit not update…). A negative value means the field is
	 * not shown by default on lists but remains available on forms (CommonObject doc).
	 *
	 * @param int $visible Dolibarr visible value
	 * @return string[]
	 */
	public static function contextsFromVisible($visible)
	{
		$visible = (int) $visible;
		if ($visible === 0) {
			return array();
		}
		$negative = ($visible < 0);
		switch (abs($visible)) {
			case 1:
				$contexts = array('list', 'card', 'create', 'edit');
				break;
			case 2:
				$contexts = array('list');
				break;
			case 3:
				$contexts = array('card', 'create', 'edit');
				break;
			case 4:
				$contexts = array('list', 'card', 'edit');
				break;
			case 5:
				$contexts = array('list', 'card');
				break;
			case 6:
				$contexts = array('card');
				break;
			default:
				return array();
		}
		if ($negative) {
			// Not listed by default: keep forms, drop list (still fetchable via listDefaults / layout).
			$contexts = array_values(array_diff($contexts, array('list')));
		}
		return $contexts;
	}

	/**
	 * Split a Dolibarr SQL-ish type ("varchar(128)", "integer:User:user/class/user.class.php") into base type and length.
	 *
	 * @param string $rawType Raw type
	 * @return array{0:string,1:?int}
	 */
	public static function normalizeType($rawType)
	{
		$rawType = strtolower(trim((string) $rawType));
		if (strpos($rawType, 'integer:') === 0 || strpos($rawType, 'link') === 0) {
			return array('link', null);
		}
		$length = null;
		if (preg_match('/^([a-z]+)\s*\(\s*(\d+)/', $rawType, $m)) {
			$rawType = $m[1];
			$length = (int) $m[2];
		}
		$rawType = preg_replace('/\(.*$/', '', $rawType);
		switch ($rawType) {
			case 'int':
			case 'integer':
			case 'tinyint':
			case 'smallint':
			case 'bigint':
			case 'mediumint':
				return array('integer', null);
			case 'double':
			case 'float':
			case 'real':
			case 'decimal':
			case 'numeric':
			case 'price':
				return array('double', null);
			case 'varchar':
			case 'char':
			case 'string':
				return array('varchar', $length);
			case 'text':
			case 'html':
			case 'date':
			case 'datetime':
			case 'timestamp':
			case 'boolean':
			case 'json':
				return array($rawType, null);
			default:
				return array('varchar', $length);
		}
	}

	/**
	 * Merge $fields, descriptor and extrafields into normalized field definitions.
	 *
	 * @param array             $descriptor Descriptor
	 * @param CommonObject|null $object     Dolibarr object (null = descriptor only)
	 * @param string|null       $context    Keep only the fields of this context (null = all)
	 * @param bool              $extra      Include extrafields
	 * @return array<string,array<string,mixed>> Key => definition
	 */
	public function collectFields(array $descriptor, $object, $context = null, $extra = true)
	{
		global $conf, $mysoc;

		$this->loadDescriptorLangs($descriptor);

		$coreFields = $object ? $this->compat->getFields($object) : array();
		$descFields = isset($descriptor['fields']) && is_array($descriptor['fields']) ? $descriptor['fields'] : array();
		$labelsMap = isset($descriptor['labels']) && is_array($descriptor['labels']) ? $descriptor['labels'] : array();
		$result = array();

		$keys = array_unique(array_merge(array_keys($coreFields), array_keys($descFields)));
		foreach ($keys as $key) {
			$key = (string) $key;
			$core = isset($coreFields[$key]) && is_array($coreFields[$key]) ? $coreFields[$key] : array();
			$desc = isset($descFields[$key]) && is_array($descFields[$key]) ? $descFields[$key] : array();
			$virtual = !empty($desc['virtual']) || ($key !== '' && $key[0] === '@');
			if (!$virtual && empty($core)) {
				continue; // descriptor entry for an unknown column: ignored
			}

			// Visibility and contexts
			if (isset($desc['contexts'])) {
				$contexts = array_values(array_filter(array_map('trim', explode(',', (string) $desc['contexts']))));
			} elseif (isset($desc['visible']) && !empty($desc['visible'])) {
				$contexts = self::contextsFromVisible(1);
			} else {
				$contexts = self::contextsFromVisible(isset($core['visible']) ? (int) $core['visible'] : 0);
			}
			if (isset($desc['visible']) && empty($desc['visible'])) {
				$contexts = array();
			}
			// Server-managed columns stay out of create/edit unless the descriptor opts in.
			static $technicalKeys = array(
				'rowid', 'id', 'tms', 'datec', 'date_creation', 'entity',
				'fk_user_author', 'fk_user_modif', 'fk_user_creat', 'fk_user_valid', 'fk_user_cloture',
				'import_key', 'model_pdf', 'last_main_doc', 'extraparams',
			);
			$technical = in_array($key, $technicalKeys, true);
			if ($technical && !isset($desc['contexts'])) {
				$contexts = array_values(array_diff($contexts, array('create', 'edit')));
			}
			if (empty($contexts)) {
				continue;
			}
			if ($context !== null && !in_array($context, $contexts, true)) {
				// mobile-* contexts fall back on their desktop counterpart
				$fallback = ($context === 'mobile-list') ? 'list' : (($context === 'mobile-card') ? 'card' : null);
				if ($fallback === null || !in_array($fallback, $contexts, true)) {
					continue;
				}
			}

			// Enabled
			$enabled = isset($desc['enabled']) ? $desc['enabled'] : (isset($core['enabled']) ? $core['enabled'] : 1);
			if (!$this->compat->evalCondition($enabled)) {
				continue;
			}

			// Type
			$rawType = isset($core['type']) ? $core['type'] : (isset($desc['type']) ? $desc['type'] : 'varchar');
			list($type, $length) = self::normalizeType($rawType);
			$linkMeta = self::parseLinkMeta(isset($desc['type']) ? $desc['type'] : $rawType);
			$linkElement = isset($desc['linkElement']) ? $desc['linkElement'] : $linkMeta['element'];
			$linkFilter = isset($desc['linkFilter']) ? (string) $desc['linkFilter'] : $linkMeta['filter'];
			if ($linkElement === null) {
				$linkElement = self::linkElementFromType($rawType);
			}
			if (isset($desc['type'])) {
				list($type, $length2) = self::normalizeType($desc['type']);
				if ($length2 !== null) {
					$length = $length2;
				}
				if (strpos((string) $desc['type'], 'link:') === 0 || strpos((string) $desc['type'], 'integer:') === 0) {
					$type = 'link';
					if ($linkElement === null) {
						$linkElement = self::linkElementFromType($desc['type']);
					}
				}
			}
			if (isset($core['length']) && $length === null) {
				$length = (int) $core['length'];
			}

			// Options (descriptor first, then Dolibarr arrayofkeyval)
			$options = null;
			if (!empty($desc['options']) && is_array($desc['options'])) {
				$options = array();
				foreach ($desc['options'] as $value => $labelKey) {
					$options[] = array('value' => is_numeric($value) ? (int) $value : $value, 'label' => $this->tr($labelKey));
				}
				if ($type !== 'link') {
					$type = 'select';
				}
			} elseif (!empty($core['arrayofkeyval']) && is_array($core['arrayofkeyval'])) {
				$options = array();
				foreach ($core['arrayofkeyval'] as $value => $labelKey) {
					$options[] = array('value' => is_numeric($value) ? (int) $value : $value, 'label' => $this->tr($labelKey));
				}
				if ($type !== 'link') {
					$type = 'select';
				}
			}

			$widget = isset($desc['widget']) ? $desc['widget'] : null;
			if ($widget === null) {
				switch ($type) {
					case 'text':
						$widget = 'textarea';
						break;
					case 'html':
						$widget = 'html';
						break;
					case 'integer':
					case 'double':
						$widget = 'number';
						break;
					case 'date':
						$widget = 'date';
						break;
					case 'datetime':
					case 'timestamp':
						$widget = 'datetime';
						break;
					case 'boolean':
						$widget = 'checkbox';
						break;
					case 'select':
						$widget = 'select';
						break;
					case 'link':
						$widget = 'autocomplete';
						break;
					default:
						$widget = 'text';
				}
			}
			if ($widget === 'checkbox' && $options === null && $type !== 'boolean') {
				$type = 'boolean';
			}

			// Label: Dolibarr `$fields[$key]['label']` is a langs key (multilingual).
			$labelKey = isset($desc['label']) ? $desc['label'] : (isset($core['label']) ? $core['label'] : $key);
			$label = $this->resolveFieldLabel($labelKey, $labelsMap, $key);

			// Required: explicit descriptor wins (Lot 4 needs to soften spurious notnull on create forms).
			if (array_key_exists('required', $desc)) {
				$required = !empty($desc['required']);
			} else {
				$required = (isset($core['notnull']) && (int) $core['notnull'] === 1 && !array_key_exists('default', $core));
			}
			if ($technical) {
				$required = !empty($desc['required']);
			}
			if ($key === '@no_email' && $context === 'create' && isModEnabled('mailing') && getDolGlobalInt('MAILING_CONTACT_DEFAULT_BULK_STATUS') == 2) {
				$required = true;
			}

			// Read only
			$readonly = !empty($core['noteditable']);
			$readonlyRule = null;
			if (isset($desc['readonly'])) {
				if ($desc['readonly'] === 1 || $desc['readonly'] === true || $desc['readonly'] === '1') {
					$readonly = true;
				} elseif (is_string($desc['readonly']) && strpos($desc['readonly'], 'onupdate') === 0) {
					if ($context === 'edit') {
						$readonlyRule = $desc['readonly'];
					}
					if ($desc['readonly'] === 'onupdate' && $context === 'edit') {
						$readonly = true;
					}
				}
			}

			// Default value
			$default = array_key_exists('default', $desc) ? $desc['default'] : (array_key_exists('default', $core) ? $core['default'] : null);
			$default = $this->resolveDefault($default);

			$source = empty($core) ? 'descriptor' : 'core';
			if ($virtual) {
				$source = 'descriptor';
			}

			$property = null;
			if (!$virtual) {
				$property = isset($desc['property']) ? $desc['property'] : $this->resolveProperty($object, $key);
			}

			$result[$key] = array(
				'key' => $key,
				'type' => $type,
				'length' => $length,
				'label' => $label,
				'labelKey' => $labelKey,
				'required' => $required,
				'readonly' => $readonly,
				'readonlyRule' => $readonlyRule,
				'visible' => true,
				'position' => isset($desc['position']) ? (int) $desc['position'] : (isset($core['position']) ? (int) $core['position'] : 500),
				'section' => $this->inferSection($key, $desc),
				'widget' => $widget,
				'default' => $default,
				'help' => isset($desc['help']) ? $this->tr($desc['help']) : (!empty($core['help']) ? $this->tr($core['help']) : null),
				'source' => $source,
				'options' => $options,
				'linkElement' => $linkElement,
				'linkFilter' => ($linkFilter !== null && $linkFilter !== '') ? $linkFilter : null,
				'multiple' => !empty($desc['multiple']),
				'width' => isset($desc['width']) ? (int) $desc['width'] : null,
				'virtual' => $virtual,
				'property' => $property,
				'contexts' => $contexts,
				'noteditable' => !empty($core['noteditable']) || !empty($desc['noteditable']),
				'_rawType' => isset($desc['type']) ? $desc['type'] : $rawType,
			);
		}

		if ($extra && $object) {
			foreach ($this->collectExtraFields($object, $context) as $key => $def) {
				$result[$key] = $def;
			}
		}

		// Hydrate FK / dictionary widgets (options or autocomplete linkElement).
		dol_include_once('/dolinova/class/dictservice.class.php');
		$dictSvc = new DoliNovaDictService($this->db, $this->user, $this->langs);
		foreach ($result as $k => &$def) {
			$dictSvc->enrichField($k, $def);
		}
		unset($def);

		uasort($result, function ($a, $b) {
			if ($a['position'] === $b['position']) {
				return strcmp($a['key'], $b['key']);
			}
			return $a['position'] <=> $b['position'];
		});

		return $result;
	}

	/**
	 * Extrafields of an object as field definitions (key prefixed with options_).
	 *
	 * @param CommonObject $object  Dolibarr object
	 * @param string|null  $context Context filter
	 * @return array<string,array<string,mixed>>
	 */
	public function collectExtraFields($object, $context = null)
	{
		$out = array();
		$extrafields = $this->compat->getExtraFields($this->db, $object);
		$table = $this->compat->getTableName($object);
		if (empty($extrafields->attributes[$table]['label']) || !is_array($extrafields->attributes[$table]['label'])) {
			return $out;
		}
		$attr = $extrafields->attributes[$table];
		foreach ($attr['label'] as $name => $labelKey) {
			$type = isset($attr['type'][$name]) ? (string) $attr['type'][$name] : 'varchar';
			$list = isset($attr['list'][$name]) ? (string) $attr['list'][$name] : '1';
			if (!ctype_digit($list)) {
				continue; // computed/expression based visibility is not supported
			}
			$contexts = self::contextsFromVisible((int) $list);
			if (empty($contexts)) {
				continue;
			}
			if ($context !== null && !in_array($context, $contexts, true)) {
				$fallback = ($context === 'mobile-list') ? 'list' : (($context === 'mobile-card') ? 'card' : null);
				if ($fallback === null || !in_array($fallback, $contexts, true)) {
					continue;
				}
			}
			if (isset($attr['enabled'][$name]) && !$this->compat->evalCondition($attr['enabled'][$name])) {
				continue;
			}

			$mapped = $this->mapExtraFieldType($type);
			if ($mapped === null) {
				continue; // unsupported type (password, separate...)
			}
			list($sType, $widget) = $mapped;
			$options = null;
			$linkElement = null;
			$multiple = ($type === 'checkbox' || $type === 'chkbxlst');
			if (in_array($type, array('select', 'radio', 'checkbox'), true)) {
				$options = array();
				$param = isset($attr['param'][$name]['options']) && is_array($attr['param'][$name]['options']) ? $attr['param'][$name]['options'] : array();
				foreach ($param as $value => $label) {
					$label = (string) $label;
					$options[] = array('value' => (string) $value, 'label' => $this->tr(preg_replace('/\|.*$/', '', $label)));
				}
			} elseif (in_array($type, array('sellist', 'chkbxlst', 'link'), true)) {
				// Dolibarr param often "table:labelfield:keyfield" or object class hint — best-effort societe/product/user.
				$param = isset($attr['param'][$name]['options']) && is_array($attr['param'][$name]['options']) ? $attr['param'][$name]['options'] : array();
				$first = (string) array_key_first($param);
				if (stripos($first, 'societe') !== false || stripos($first, 'thirdparty') !== false) {
					$linkElement = 'societe';
				} elseif (stripos($first, 'product') !== false || stripos($first, 'produit') !== false) {
					$linkElement = 'product';
				} elseif (stripos($first, 'user') !== false) {
					$linkElement = 'user';
				} elseif (stripos($first, 'categorie') !== false || stripos($first, 'category') !== false) {
					$linkElement = 'categorie';
				} else {
					$linkElement = 'societe';
				}
				$sType = 'link';
				$widget = 'autocomplete';
			}
			$langfile = !empty($attr['langfile'][$name]) ? (string) $attr['langfile'][$name] : '';
			if ($langfile !== '') {
				$this->langs->load($langfile);
			}
			$required = !empty($attr['required'][$name]);
			$readonly = (isset($attr['alwayseditable'][$name]) && empty($attr['alwayseditable'][$name]) && $context === 'edit');
			$default = (isset($attr['default'][$name]) && $attr['default'][$name] !== '') ? $attr['default'][$name] : null;
			$key = 'options_'.$name;
			$out[$key] = array(
				'key' => $key,
				'type' => $sType,
				'length' => !empty($attr['size'][$name]) && ctype_digit((string) $attr['size'][$name]) ? (int) $attr['size'][$name] : null,
				'label' => $this->tr($labelKey),
				'labelKey' => (string) $labelKey,
				'required' => $required,
				'readonly' => $readonly,
				'readonlyRule' => null,
				'visible' => true,
				'position' => 1000 + (isset($attr['pos'][$name]) ? (int) $attr['pos'][$name] : 0),
				'section' => 'extrafields',
				'widget' => $widget,
				'default' => $default,
				'help' => !empty($attr['help'][$name]) ? $this->tr($attr['help'][$name]) : null,
				'source' => 'extrafield',
				'options' => $options,
				'linkElement' => $linkElement,
				'linkFilter' => null,
				'multiple' => $multiple,
				'width' => null,
				'virtual' => false,
				'property' => $key,
				'contexts' => $contexts,
				'noteditable' => false,
				'extraType' => $type,
			);
		}
		return $out;
	}

	/**
	 * Schema type and widget of an extrafield type, null when unsupported.
	 *
	 * @param string $type Dolibarr extrafield type
	 * @return array{0:string,1:string}|null
	 */
	protected function mapExtraFieldType($type)
	{
		switch ($type) {
			case 'varchar':
				return array('varchar', 'text');
			case 'mail':
				return array('varchar', 'email');
			case 'url':
				return array('varchar', 'url');
			case 'phone':
				return array('varchar', 'phone');
			case 'text':
				return array('text', 'textarea');
			case 'html':
				return array('html', 'html');
			case 'int':
			case 'stars':
				return array('integer', 'number');
			case 'double':
			case 'price':
				return array('double', 'number');
			case 'date':
				return array('date', 'date');
			case 'datetime':
				return array('datetime', 'datetime');
			case 'boolean':
				return array('boolean', 'checkbox');
			case 'select':
				return array('select', 'select');
			case 'radio':
				return array('select', 'radio');
			case 'checkbox':
				return array('select', 'checkbox');
			case 'sellist':
			case 'link':
				return array('link', 'autocomplete');
			case 'chkbxlst':
				return array('link', 'autocomplete');
			default:
				return null;
		}
	}

	/**
	 * Parse link:Class[:filter] / integer:Class:path[:filter] into element + optional filter.
	 *
	 * @param string $rawType Raw type
	 * @return array{element:?string,filter:?string}
	 */
	public static function parseLinkMeta($rawType)
	{
		$rawType = trim((string) $rawType);
		$element = self::linkElementFromType($rawType);
		$filter = null;
		// link:Categorie:customer (no class path) — trailing token is the category type.
		if (preg_match('/^(?:integer|link):Categorie:([A-Za-z0-9_]+)$/', $rawType, $m)) {
			$filter = $m[1];
		} elseif (preg_match('/^link:([A-Za-z_][A-Za-z0-9_]*):([A-Za-z0-9_]+)$/', $rawType, $m)) {
			$filter = $m[2];
		}
		return array('element' => $element, 'filter' => $filter);
	}

	/**
	 * Extract a link element hint from a Dolibarr type "integer:Class:path" / "link:Class".
	 *
	 * @param string $rawType Raw type
	 * @return string|null
	 */
	public static function linkElementFromType($rawType)
	{
		$rawType = trim((string) $rawType);
		if (!preg_match('/^(?:integer|link):([A-Za-z_][A-Za-z0-9_]*)/', $rawType, $m)) {
			return null;
		}
		$class = $m[1];
		static $map = array(
			'Societe' => 'societe',
			'Contact' => 'contact',
			'Product' => 'product',
			'User' => 'user',
			'Ccountry' => 'c_country',
			'Categorie' => 'categorie',
			'Project' => 'project',
			'Projet' => 'project',
			'Entrepot' => 'entrepot',
			'Account' => 'bank_account',
		);
		if (isset($map[$class])) {
			return $map[$class];
		}
		// FooBar -> foobar (best-effort; descriptors may override)
		return strtolower($class);
	}

	/**
	 * Resolve the PHP property used when writing a $fields key onto a Dolibarr object.
	 *
	 * @param CommonObject|null $object Object instance
	 * @param string            $key    $fields key
	 * @return string
	 */
	protected function resolveProperty($object, $key)
	{
		static $aliases = array(
			'nom' => 'name',
			'siren' => 'idprof1',
			'siret' => 'idprof2',
			'ape' => 'idprof3',
			'fk_pays' => 'country_id',
			'fk_departement' => 'state_id',
			'fk_effectif' => 'effectif_id',
			'fk_typent' => 'typent_id',
			'fk_forme_juridique' => 'forme_juridique',
			'fk_stcomm' => 'stcomm_id',
			'mode_reglement' => 'mode_reglement_id',
			'cond_reglement' => 'cond_reglement_id',
			'mode_reglement_supplier' => 'mode_reglement_supplier_id',
			'cond_reglement_supplier' => 'cond_reglement_supplier_id',
			'fk_shipping_method' => 'shipping_method_id',
			'fk_barcode_type' => 'barcode_type',
			'tosell' => 'status',
			'tobuy' => 'status_buy',
			'fk_product_type' => 'type',
			'note' => 'note_private',
			'fk_statut' => 'status',
			'datep' => 'date',
			'date_commande' => 'date',
			'datef' => 'date',
			'percent' => 'percentage',
			'fk_projet' => 'fk_project',
			'dateo' => 'date_start',
			'datee' => 'date_end',
			'fk_commercial_signature' => 'commercial_signature_id',
			'fk_commercial_suivi' => 'commercial_suivi_id',
		);
		if (isset($aliases[$key])) {
			return $aliases[$key];
		}
		if (is_object($object) && property_exists($object, $key)) {
			return $key;
		}
		if (strpos($key, 'fk_') === 0) {
			$base = substr($key, 3);
			foreach (array($base.'_id', $base) as $cand) {
				if (is_object($object) && property_exists($object, $cand)) {
					return $cand;
				}
			}
		}
		if (is_object($object) && property_exists($object, $key.'_id')) {
			return $key.'_id';
		}
		return $key;
	}

	/**
	 * Default Material icon for a form section key.
	 *
	 * @param string $key
	 * @return string
	 */
	public static function defaultSectionIcon($key)
	{
		static $map = array(
			'main' => 'badge',
			'address' => 'place',
			'contact' => 'call',
			'legal' => 'gavel',
			'commercial' => 'handshake',
			'tiers' => 'groups',
			'price' => 'sell',
			'notes' => 'notes',
			'extrafields' => 'playlist_add',
		);
		return isset($map[$key]) ? $map[$key] : 'tune';
	}

	/**
	 * Section for a field: descriptor override, else heuristic from the key, else main.
	 *
	 * @param string $key  Field key
	 * @param array  $desc Descriptor field entry
	 * @return string
	 */
	protected function inferSection($key, array $desc)
	{
		if (!empty($desc['section'])) {
			return (string) $desc['section'];
		}
		if (preg_match('/^(siren|siret|ape|idprof|tva_|euid|capital|birth|fk_forme|forme_juridique)/', $key)) {
			return 'legal';
		}
		if (preg_match('/^(address|zip|town|fk_pays|fk_departement|state)/', $key)) {
			return 'address';
		}
		if (preg_match('/^(phone|fax|email|url|socialnetworks)/', $key)) {
			return 'contact';
		}
		if (preg_match('/^(client|fournisseur|code_|fk_prospect|fk_stcomm|outstanding|order_min|supplier_|customer_|cond_reglement|mode_reglement|fk_account|fk_shipping|price_level|fk_warehouse|deposit_)/', $key)) {
			return 'commercial';
		}
		return 'main';
	}

	/**
	 * Translate a field label from Dolibarr lang keys (never keep technical "Fk …" captions).
	 *
	 * Source of truth: `$object->fields[$key]['label']` → `htdocs/langs/<locale>/*.lang`.
	 * Some core `$fields` entries still ship raw labels like "Fk pays"; we then try standard
	 * aliases / StudlyCase of the column so new fields keep working without a descriptor tweak.
	 *
	 * @param string      $labelKey  Translation key from descriptor or CommonObject::$fields
	 * @param array       $labelsMap Descriptor labels map
	 * @param string|null $fieldKey  Physical / virtual field key (fk_soc, email, …)
	 * @return string
	 */
	protected function resolveFieldLabel($labelKey, array $labelsMap, $fieldKey = null)
	{
		global $mysoc;

		$labelKey = (string) $labelKey;
		$fieldKey = $fieldKey !== null ? (string) $fieldKey : null;
		$profId = null;
		if (isset($labelsMap[$labelKey]) && is_string($labelsMap[$labelKey]) && preg_match('/^@profid(\d+)$/i', $labelsMap[$labelKey], $m)) {
			$profId = (int) $m[1];
		} elseif (preg_match('/^(?:Idprof|ProfId)(\d+)$/i', $labelKey, $m)) {
			$profId = (int) $m[1];
		}
		if ($profId !== null && is_object($mysoc) && !empty($mysoc->country_code)) {
			return $this->langs->transcountrynoentities('ProfId'.$profId, $mysoc->country_code);
		}

		$best = null;
		$bestScore = -1;
		foreach ($this->fieldLabelCandidates($fieldKey, $labelKey) as $candidate) {
			$translated = $this->langs->transnoentitiesnoconv($candidate);
			$score = $this->fieldLabelScore($candidate, $translated, $fieldKey);
			if ($score > $bestScore) {
				$bestScore = $score;
				$best = $translated;
			}
		}
		if ($best !== null && $bestScore >= 0) {
			return $best;
		}
		// Last resort: never show "Fk …" / fk_* to end users.
		if ($fieldKey !== null && $fieldKey !== '') {
			return $this->humanizeFieldKey($fieldKey);
		}
		return $this->humanizeFieldKey($labelKey !== '' ? $labelKey : 'Field');
	}

	/**
	 * Candidate lang keys for a field, ordered roughly by preference.
	 *
	 * @param string|null $fieldKey
	 * @param string      $labelKey
	 * @return string[]
	 */
	protected function fieldLabelCandidates($fieldKey, $labelKey)
	{
		$out = array();
		$add = function ($key) use (&$out) {
			$key = (string) $key;
			if ($key === '' || in_array($key, $out, true)) {
				return;
			}
			// Skip obvious technical leftovers as primary-looking keys still tried last via score.
			$out[] = $key;
		};

		$add($labelKey);
		if ($fieldKey !== null && $fieldKey !== '') {
			foreach ($this->standardFieldLabelKeys($fieldKey) as $alias) {
				$add($alias);
			}
			if (preg_match('/^fk_(.+)$/i', $fieldKey, $m)) {
				$add($this->studlyCase($m[1]));
				$add(ucfirst(str_replace('_', ' ', $m[1])));
			} elseif (!preg_match('/^@/', $fieldKey)) {
				$add($this->studlyCase($fieldKey));
			}
			$add($fieldKey);
		}
		return $out;
	}

	/**
	 * Well-known Dolibarr column → langs key(s) used across core screens.
	 *
	 * @param string $fieldKey
	 * @return string[]
	 */
	protected function standardFieldLabelKeys($fieldKey)
	{
		static $map = array(
			'fk_soc' => array('ThirdParty', 'Company'),
			'fk_socpeople' => array('Contact', 'ContactAddress'),
			'fk_contact' => array('Contact'),
			'fk_product' => array('Product'),
			'fk_projet' => array('Project'),
			'fk_project' => array('Project'),
			'fk_task' => array('Task'),
			'fk_pays' => array('Country'),
			'fk_country' => array('Country'),
			'fk_departement' => array('State'),
			'fk_user' => array('User'),
			'fk_user_author' => array('UserAuthor', 'CreatedBy'),
			'fk_user_creat' => array('UserAuthor', 'CreatedBy'),
			'fk_user_modif' => array('UserModif', 'ModifiedBy'),
			'fk_user_valid' => array('UserValidation'),
			'fk_user_cloture' => array('UserClosing'),
			'fk_statut' => array('Status'),
			'fk_status' => array('Status'),
			'fk_account' => array('BankAccount', 'PaymentBankAccount'),
			'fk_warehouse' => array('Warehouse', 'DefaultWarehouse'),
			'fk_entrepot' => array('Warehouse'),
			'fk_shipping_method' => array('SendingMethod', 'ShippingMethod', 'ShippingMode'),
			'fk_barcode_type' => array('BarcodeType'),
			'fk_incoterms' => array('IncotermLabel', 'Incoterms', 'IncotermCode'),
			'fk_multicurrency' => array('MultiCurrency', 'Currency'),
			'fk_currency' => array('Currency'),
			'fk_cond_reglement' => array('PaymentTerm', 'PaymentConditionsShort', 'PaymentConditions'),
			'fk_mode_reglement' => array('PaymentMode', 'PaymentType', 'PaymentTypeShort'),
			'fk_input_reason' => array('Channel', 'Source', 'DemandReason', 'InputReason'),
			'fk_availability' => array('Availability'),
			'fk_stcomm' => array('ProspectStatus', 'StatusProspect', 'CommercialStatus'),
			'fk_prospectlevel' => array('ProspectLevel'),
			'fk_typent' => array('ThirdPartyType'),
			'fk_effectif' => array('Workforce'),
			'fk_forme_juridique' => array('JuridicalStatus'),
			'url' => array('Url', 'Web', 'Website'),
			'email' => array('Email'),
			'phone' => array('Phone'),
			'phone_mobile' => array('PhoneMobile'),
			'phone_perso' => array('PhonePerso'),
			'fax' => array('Fax'),
		);
		return isset($map[$fieldKey]) ? $map[$fieldKey] : array();
	}

	/**
	 * Score a candidate translation (higher = better for UI).
	 *
	 * @param string      $candidate
	 * @param string      $translated
	 * @param string|null $fieldKey
	 * @return int
	 */
	protected function fieldLabelScore($candidate, $translated, $fieldKey)
	{
		$translated = (string) $translated;
		if ($translated === '') {
			return -1;
		}
		// Never keep Dolibarr leftovers like "Fk pays" / "fk_soc".
		if (preg_match('/^Fk([\s_]|$)/i', $translated) || preg_match('/^fk_/i', $translated)) {
			return -1;
		}
		// Exact leftover of the technical column name (not "Url" vs field key "url").
		if ($fieldKey !== null && $translated === $fieldKey) {
			return -1;
		}
		if (preg_match('/^Fk([\s_]|$)/i', $candidate) || preg_match('/^fk_/i', $candidate)) {
			return -1;
		}
		// Successfully resolved via langs (key ≠ translation).
		if ($translated !== $candidate) {
			return 100;
		}
		// Untranslated but human CamelCase / words (acceptable in en_US).
		if (!preg_match('/^fk_/i', $candidate) && !preg_match('/^Fk([\s_]|$)/i', $candidate) && preg_match('/[A-Za-z]/', $candidate)) {
			return 40;
		}
		return 0;
	}

	/**
	 * @param string $value
	 * @return string
	 */
	protected function studlyCase($value)
	{
		$value = strtolower(preg_replace('/[^a-zA-Z0-9]+/', '_', (string) $value));
		$value = str_replace(' ', '', ucwords(str_replace('_', ' ', $value)));
		return $value;
	}

	/**
	 * @param string $key
	 * @return string
	 */
	protected function humanizeFieldKey($key)
	{
		$key = (string) $key;
		$key = preg_replace('/^fk_/i', '', $key);
		$key = preg_replace('/^@/', '', $key);
		$key = str_replace('_', ' ', $key);
		$key = trim($key);
		if ($key === '') {
			return 'Field';
		}
		return ucfirst($key);
	}

	/**
	 * Resolve default value tokens (@user.id, @today, @entity.country, @entity.currency).
	 *
	 * @param mixed $default Raw default
	 * @return mixed
	 */
	protected function resolveDefault($default)
	{
		global $conf, $mysoc;

		if (!is_string($default) || $default === '' || $default[0] !== '@') {
			return $default;
		}
		switch ($default) {
			case '@user.id':
				return (int) $this->user->id;
			case '@today':
				return gmdate('Y-m-d');
			case '@entity.country':
				return (is_object($mysoc) && !empty($mysoc->country_id)) ? (int) $mysoc->country_id : null;
			case '@entity.currency':
				return !empty($conf->currency) ? (string) $conf->currency : null;
			default:
				return null;
		}
	}

	/**
	 * Build the meta.schema payload for an element and a context.
	 *
	 * @param string $element Element
	 * @param string $context One of self::$contexts
	 * @return array|null     Null if element unknown or not exposed
	 */
	public function buildSchema($element, $context)
	{
		$descriptor = $this->load($element);
		if ($descriptor === null || !$this->isExposed($descriptor)) {
			return null;
		}
		$object = $this->newObject($descriptor);
		if (!$object) {
			return null;
		}
		// Collect all contexts, then overlay entity layout and filter by requested context.
		$defs = $this->collectFields($descriptor, $object, null, true);
		dol_include_once('/dolinova/lib/dolinova_layout.lib.php');
		$layout = dolinova_layout_get($this->db, $element);
		$defs = dolinova_layout_apply($defs, $layout['content'], $context);

		$fields = array();
		$usedSections = array();
		foreach ($defs as $def) {
			$field = array(
				'key' => $def['key'],
				'type' => $def['type'],
			);
			if ($def['length'] !== null && $def['type'] === 'varchar') {
				$field['length'] = $def['length'];
			}
			if (!empty($def['linkElement']) && ($def['type'] === 'link' || $def['type'] === 'select')) {
				$field['linkElement'] = $def['linkElement'];
			}
			if (!empty($def['linkFilter'])) {
				$field['linkFilter'] = $def['linkFilter'];
			}
			$field += array(
				'label' => $def['label'],
				'required' => (bool) $def['required'],
				'readonly' => (bool) $def['readonly'],
				'visible' => true,
				'position' => $def['position'],
				'section' => $def['section'],
				'widget' => $def['widget'],
				'default' => $def['default'],
				'help' => $def['help'],
				'source' => $def['source'],
			);
			if ($def['options'] !== null) {
				$field['options'] = $def['options'];
			}
			if (!empty($def['readonlyRule'])) {
				$field['readonlyRule'] = $def['readonlyRule'];
			}
			if (!empty($def['multiple'])) {
				$field['multiple'] = true;
			}
			if ($def['width'] !== null) {
				$field['width'] = $def['width'];
			}
			if (!empty($def['virtual'])) {
				$field['virtual'] = true;
			}
			$fields[] = $field;
			$usedSections[$def['section']] = true;
		}

		$sections = array();
		$knownSectionKeys = array();
		foreach ((isset($descriptor['sections']) ? $descriptor['sections'] : array()) as $section) {
			$knownSectionKeys[$section['key']] = true;
			if (isset($usedSections[$section['key']])) {
				$sections[] = array(
					'key' => $section['key'],
					'label' => $this->tr($section['label']),
					'position' => (int) $section['position'],
					'icon' => isset($section['icon']) ? (string) $section['icon'] : self::defaultSectionIcon($section['key']),
				);
			}
		}
		// Sections inferred for dynamic core fields (not declared in the descriptor).
		foreach (array_keys($usedSections) as $sectionKey) {
			if (isset($knownSectionKeys[$sectionKey]) || $sectionKey === 'extrafields') {
				continue;
			}
			$sections[] = array(
				'key' => $sectionKey,
				'label' => $this->tr(ucfirst($sectionKey)),
				'position' => 80,
				'icon' => self::defaultSectionIcon($sectionKey),
			);
		}
		if (isset($usedSections['extrafields'])) {
			$sections[] = array(
				'key' => 'extrafields',
				'label' => $this->tr('DoliNovaExtraFields'),
				'position' => 90,
				'icon' => 'playlist_add',
			);
		}
		usort($sections, function ($a, $b) {
			if ($a['position'] === $b['position']) {
				return strcmp($a['key'], $b['key']);
			}
			return $a['position'] <=> $b['position'];
		});

		$hash = sha1(json_encode(array($fields, $sections, $layout['hash'])));

		return array(
			'element' => $element,
			'context' => $context,
			'hash' => $hash,
			'layoutHash' => $layout['hash'],
			'object' => array(
				'label' => $this->tr($descriptor['label']),
				'labelPlural' => $this->tr($descriptor['labelPlural']),
				'refField' => isset($descriptor['refField']) ? $descriptor['refField'] : null,
				'titleFields' => isset($descriptor['titleFields']) ? $descriptor['titleFields'] : array(),
				'searchFields' => isset($descriptor['searchFields']) ? $descriptor['searchFields'] : array(),
				'listDefaults' => isset($descriptor['listDefaults']) ? $descriptor['listDefaults'] : null,
				'offline' => isset($descriptor['offline']) ? $descriptor['offline'] : null,
			),
			'fields' => $fields,
			'sections' => $sections,
		);
	}

	/**
	 * Base field catalogue for the layout editor (all contexts, before layout overlay).
	 *
	 * @param string $element
	 * @return array|null
	 */
	public function buildFieldsCatalog($element)
	{
		$descriptor = $this->load($element);
		if ($descriptor === null || !$this->isExposed($descriptor)) {
			return null;
		}
		$object = $this->newObject($descriptor);
		if (!$object) {
			return null;
		}
		$defs = $this->collectFields($descriptor, $object, null, true);
		$fields = array();
		foreach ($defs as $def) {
			$contexts = array();
			foreach (array('list', 'card', 'create', 'edit') as $ctx) {
				$contexts[$ctx] = in_array($ctx, isset($def['contexts']) ? $def['contexts'] : array(), true);
			}
			$fields[] = array(
				'key' => $def['key'],
				'label' => $def['label'],
				'source' => $def['source'],
				'type' => $def['type'],
				'required' => (bool) $def['required'],
				'readonly' => (bool) $def['readonly'],
				'noteditable' => !empty($def['noteditable']),
				'position' => (int) $def['position'],
				'section' => $def['section'],
				'contexts' => $contexts,
			);
		}
		$sections = array();
		foreach ((isset($descriptor['sections']) ? $descriptor['sections'] : array()) as $section) {
			$sections[] = array('key' => $section['key'], 'label' => $this->tr($section['label']), 'position' => (int) $section['position']);
		}
		$sections[] = array('key' => 'extrafields', 'label' => $this->tr('DoliNovaExtraFields'), 'position' => 90);
		return array(
			'element' => $element,
			'fields' => $fields,
			'sections' => $sections,
		);
	}
}
