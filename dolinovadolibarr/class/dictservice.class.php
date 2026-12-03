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
 * \file       class/dictservice.class.php
 * \ingroup    dolinova
 * \brief      Dictionary / FK registry: hydrate schema options and serve meta.dict search.
 */

dol_include_once('/dolinova/lib/dolinova.lib.php');
dol_include_once('/dolinova/class/doliNovaException.class.php');
dol_include_once('/dolinova/class/objectservice.class.php');

/**
 * Central map of technical fields → dictionary or link targets.
 */
class DoliNovaDictService
{
	/** @var DoliDB */
	protected $db;
	/** @var User */
	protected $user;
	/** @var Translate */
	protected $langs;

	/** @var array<string,array<int,array{value:mixed,label:string}>> */
	protected $optionsCache = array();

	/**
	 * Field-key registry: small dicts hydrate options; large ones stay autocomplete.
	 * Keys may be exact field names.
	 *
	 * @return array<string,array{dict:string,widget:string,value?:string,label?:string,code?:string}>
	 */
	public static function fieldRegistry()
	{
		return array(
			'fk_pays' => array('dict' => 'c_country', 'widget' => 'autocomplete'),
			'fk_departement' => array('dict' => 'c_departements', 'widget' => 'autocomplete'),
			'fk_typent' => array('dict' => 'c_typent', 'widget' => 'select'),
			'fk_effectif' => array('dict' => 'c_effectif', 'widget' => 'select'),
			'fk_forme_juridique' => array('dict' => 'c_forme_juridique', 'widget' => 'select'),
			'fk_stcomm' => array('dict' => 'c_stcomm', 'widget' => 'select'),
			'fk_stcommcontact' => array('dict' => 'c_stcommcontact', 'widget' => 'select'),
			'civility' => array('dict' => 'c_civility', 'widget' => 'select', 'value' => 'code', 'label' => 'label'),
			'fk_prospectlevel' => array('dict' => 'c_prospectlevel', 'widget' => 'select', 'value' => 'code', 'label' => 'label'),
			'fk_prospectcontactlevel' => array('dict' => 'c_prospectcontactlevel', 'widget' => 'select', 'value' => 'code', 'label' => 'label'),
			'mode_reglement' => array('dict' => 'c_paiement', 'widget' => 'select'),
			'mode_reglement_supplier' => array('dict' => 'c_paiement', 'widget' => 'select'),
			'cond_reglement' => array('dict' => 'c_payment_term', 'widget' => 'select'),
			'cond_reglement_supplier' => array('dict' => 'c_payment_term', 'widget' => 'select'),
			'fk_shipping_method' => array('dict' => 'c_shipment_mode', 'widget' => 'select'),
			'fk_barcode_type' => array('dict' => 'c_barcode_type', 'widget' => 'select'),
			'fk_incoterms' => array('dict' => 'c_incoterms', 'widget' => 'select'),
			'tva_tx' => array('dict' => 'c_tva', 'widget' => 'select', 'value' => 'taux', 'label' => 'label'),
			'fk_input_reason' => array('dict' => 'c_input_reason', 'widget' => 'select'),
			'fk_currency' => array('dict' => 'c_currencies', 'widget' => 'select', 'value' => 'code_iso', 'label' => 'label'),
			'availability_code' => array('dict' => 'c_availability', 'widget' => 'select', 'value' => 'code', 'label' => 'label'),
			'demand_reason_code' => array('dict' => 'c_input_reason', 'widget' => 'select', 'value' => 'code', 'label' => 'label'),
			// Ticket type (not c_type_contact which is for contact roles on documents)
			'type_code' => array('dict' => 'c_ticket_type', 'widget' => 'select', 'value' => 'code', 'label' => 'label'),
			'severity_code' => array('dict' => 'c_ticket_severity', 'widget' => 'select', 'value' => 'code', 'label' => 'label'),
			'category_code' => array('dict' => 'c_ticket_category', 'widget' => 'select', 'value' => 'code', 'label' => 'label'),
			'fk_type' => array('dict' => 'c_holiday_types', 'widget' => 'select'),
			'fk_adherent_type' => array('dict' => 'adherent_type', 'widget' => 'select'),
			'fk_account' => array('dict' => 'bank_account', 'widget' => 'autocomplete'),
			'fk_warehouse' => array('dict' => 'entrepot', 'widget' => 'autocomplete'),
			'parent' => array('dict' => 'societe', 'widget' => 'autocomplete'),
			'fk_soc' => array('dict' => 'societe', 'widget' => 'autocomplete'),
			'fk_product' => array('dict' => 'product', 'widget' => 'autocomplete'),
			'fk_project' => array('dict' => 'project', 'widget' => 'autocomplete'),
			'fk_projet' => array('dict' => 'project', 'widget' => 'autocomplete'),
			'fk_user_author' => array('dict' => 'user', 'widget' => 'autocomplete'),
			'fk_user_valid' => array('dict' => 'user', 'widget' => 'autocomplete'),
			'fk_user' => array('dict' => 'user', 'widget' => 'autocomplete'),
		);
	}

	/**
	 * Dict aliases listable via meta.dict (table or special handler).
	 *
	 * @return array<string,array{table?:string,value:string,label:string,active?:string,search?:string[],special?:string}>
	 */
	public static function dictDefs()
	{
		return array(
			'c_country' => array('table' => 'c_country', 'value' => 'rowid', 'label' => 'label', 'active' => 'active', 'search' => array('label', 'code')),
			'c_departements' => array('table' => 'c_departements', 'value' => 'rowid', 'label' => 'nom', 'active' => 'active', 'search' => array('nom', 'code_departement')),
			'c_typent' => array('table' => 'c_typent', 'value' => 'id', 'label' => 'libelle', 'active' => 'active', 'search' => array('libelle', 'code')),
			'c_effectif' => array('table' => 'c_effectif', 'value' => 'id', 'label' => 'libelle', 'active' => 'active', 'search' => array('libelle', 'code')),
			'c_forme_juridique' => array('table' => 'c_forme_juridique', 'value' => 'code', 'label' => 'libelle', 'active' => 'active', 'search' => array('libelle', 'code')),
			'c_stcomm' => array('table' => 'c_stcomm', 'value' => 'id', 'label' => 'libelle', 'active' => 'active', 'search' => array('libelle', 'code')),
			'c_stcommcontact' => array('table' => 'c_stcommcontact', 'value' => 'id', 'label' => 'libelle', 'active' => 'active', 'search' => array('libelle', 'code')),
			'c_civility' => array('table' => 'c_civility', 'value' => 'code', 'label' => 'label', 'active' => 'active', 'search' => array('label', 'code')),
			'c_prospectlevel' => array('table' => 'c_prospectlevel', 'value' => 'code', 'label' => 'label', 'active' => 'active', 'search' => array('label', 'code')),
			'c_prospectcontactlevel' => array('table' => 'c_prospectcontactlevel', 'value' => 'code', 'label' => 'label', 'active' => 'active', 'search' => array('label', 'code')),
			'c_paiement' => array('table' => 'c_paiement', 'value' => 'id', 'label' => 'libelle', 'active' => 'active', 'search' => array('libelle', 'code')),
			'c_payment_term' => array('table' => 'c_payment_term', 'value' => 'rowid', 'label' => 'libelle', 'active' => 'active', 'search' => array('libelle', 'code')),
			'c_shipment_mode' => array('table' => 'c_shipment_mode', 'value' => 'rowid', 'label' => 'libelle', 'active' => 'active', 'search' => array('libelle', 'code')),
			'c_barcode_type' => array('table' => 'c_barcode_type', 'value' => 'rowid', 'label' => 'libelle', 'active' => 'active', 'search' => array('libelle', 'code')),
			'c_incoterms' => array('table' => 'c_incoterms', 'value' => 'rowid', 'label' => 'libelle', 'active' => 'active', 'search' => array('libelle', 'code')),
			// Dolibarr c_tva has no "label" column — use note (fallback to taux in searchTable if empty).
			'c_tva' => array('table' => 'c_tva', 'value' => 'taux', 'label' => 'note', 'active' => 'active', 'search' => array('note', 'code', 'taux')),
			'c_input_reason' => array('table' => 'c_input_reason', 'value' => 'rowid', 'label' => 'label', 'active' => 'active', 'search' => array('label', 'code')),
			'c_currencies' => array('table' => 'c_currencies', 'value' => 'code_iso', 'label' => 'label', 'active' => 'active', 'search' => array('label', 'code_iso')),
			'c_availability' => array('table' => 'c_availability', 'value' => 'rowid', 'label' => 'label', 'active' => 'active', 'search' => array('label', 'code')),
			'c_type_contact' => array('table' => 'c_type_contact', 'value' => 'code', 'label' => 'libelle', 'active' => 'active', 'search' => array('libelle', 'code')),
			'c_ticket_type' => array('table' => 'c_ticket_type', 'value' => 'code', 'label' => 'label', 'active' => 'active', 'search' => array('label', 'code')),
			'c_ticket_severity' => array('table' => 'c_ticket_severity', 'value' => 'code', 'label' => 'label', 'active' => 'active', 'search' => array('label', 'code')),
			'c_ticket_category' => array('table' => 'c_ticket_category', 'value' => 'code', 'label' => 'label', 'active' => 'active', 'search' => array('label', 'code')),
			'c_holiday_types' => array('table' => 'c_holiday_types', 'value' => 'rowid', 'label' => 'label', 'active' => 'active', 'search' => array('label')),
			'adherent_type' => array('table' => 'adherent_type', 'value' => 'rowid', 'label' => 'libelle', 'active' => null, 'search' => array('libelle')),
			'categorie' => array('special' => 'categorie', 'value' => 'rowid', 'label' => 'label'),
			'user' => array('special' => 'user', 'value' => 'rowid', 'label' => 'label'),
			'bank_account' => array('special' => 'bank_account', 'value' => 'rowid', 'label' => 'label'),
			'entrepot' => array('special' => 'entrepot', 'value' => 'rowid', 'label' => 'label'),
			// Business objects (meta.dict delegates to a light list; LinkOptions may also use object.list)
			'societe' => array('special' => 'societe', 'value' => 'rowid', 'label' => 'nom'),
			'product' => array('special' => 'product', 'value' => 'rowid', 'label' => 'label'),
			'project' => array('special' => 'project', 'value' => 'rowid', 'label' => 'title'),
			'contact' => array('special' => 'contact', 'value' => 'rowid', 'label' => 'lastname'),
		);
	}

	/**
	 * Dicts that should be inlined as options[] in meta.schema (small lists).
	 *
	 * @return string[]
	 */
	public static function smallDicts()
	{
		return array(
			'c_typent', 'c_effectif', 'c_forme_juridique', 'c_stcomm', 'c_stcommcontact',
			'c_civility', 'c_prospectlevel', 'c_prospectcontactlevel', 'c_paiement', 'c_payment_term',
			'c_shipment_mode', 'c_barcode_type', 'c_incoterms', 'c_tva', 'c_input_reason',
			'c_currencies', 'c_availability', 'c_type_contact', 'c_ticket_type', 'c_ticket_severity', 'c_ticket_category',
			'c_holiday_types', 'adherent_type',
		);
	}

	/**
	 * @param DoliDB    $db
	 * @param User      $user
	 * @param Translate $langs
	 */
	public function __construct(DoliDB $db, User $user, Translate $langs)
	{
		$this->db = $db;
		$this->user = $user;
		$this->langs = $langs;
	}

	/**
	 * Apply registry mapping onto a collected field definition (mutates in place).
	 *
	 * @param string               $key Field key
	 * @param array<string,mixed>  $def Field definition from collectFields
	 * @return void
	 */
	public function enrichField($key, array &$def)
	{
		$registry = self::fieldRegistry();
		$hint = isset($registry[$key]) ? $registry[$key] : null;

		// Parse link subtype from type string already resolved as linkElement
		$linkFilter = null;
		if (!empty($def['linkElement']) && strpos((string) $def['linkElement'], ':') !== false) {
			$parts = explode(':', (string) $def['linkElement'], 2);
			$def['linkElement'] = $parts[0];
			$linkFilter = $parts[1];
		}

		// Virtual link:Categorie:customer already set linkElement via linkElementFromType — restore filter from raw if stored
		if (!empty($def['_rawType']) && preg_match('/^(?:integer|link):Categorie(?::([A-Za-z0-9_]+))?/', (string) $def['_rawType'], $m)) {
			$def['linkElement'] = 'categorie';
			if (!empty($m[1])) {
				$linkFilter = $m[1];
			}
		}

		if ($hint !== null) {
			$dict = $hint['dict'];
			$widget = $hint['widget'];
			if (empty($def['options']) && empty($def['linkElement'])) {
				$def['linkElement'] = $dict;
				if ($widget === 'select' && in_array($dict, self::smallDicts(), true)) {
					$def['type'] = 'select';
					$def['widget'] = 'select';
					$def['options'] = $this->loadOptions($dict);
				} else {
					$def['type'] = 'link';
					$def['widget'] = 'autocomplete';
				}
			} elseif (empty($def['options']) && !empty($def['linkElement']) && $widget === 'select' && in_array($def['linkElement'], self::smallDicts(), true)) {
				$def['type'] = 'select';
				$def['widget'] = 'select';
				$def['options'] = $this->loadOptions($def['linkElement']);
			} elseif (empty($def['options']) && $widget === 'select' && in_array($dict, self::smallDicts(), true) && ($def['widget'] === 'number' || $def['type'] === 'integer' || $def['type'] === 'varchar')) {
				$def['linkElement'] = $dict;
				$def['type'] = 'select';
				$def['widget'] = 'select';
				$def['options'] = $this->loadOptions($dict);
			}
		}

		// Hydrate options for any small dict already marked as link/select without options
		if (empty($def['options']) && !empty($def['linkElement']) && in_array($def['linkElement'], self::smallDicts(), true)) {
			$def['options'] = $this->loadOptions($def['linkElement']);
			if ($def['widget'] === 'autocomplete' || $def['widget'] === 'number') {
				$def['widget'] = 'select';
			}
			if ($def['type'] === 'link' || $def['type'] === 'integer') {
				$def['type'] = 'select';
			}
		}

		// Large dict already as link without options: ensure autocomplete widget
		if (empty($def['options']) && !empty($def['linkElement']) && !in_array($def['linkElement'], self::smallDicts(), true)) {
			if ($def['widget'] === 'number' || empty($def['widget'])) {
				$def['widget'] = 'autocomplete';
			}
			if ($def['type'] === 'integer') {
				$def['type'] = 'link';
			}
		}

		if ($linkFilter !== null && $linkFilter !== '') {
			$def['linkFilter'] = $linkFilter;
		}

		// status widget with options → keep options; Angular maps to select
		if ($def['widget'] === 'status' && !empty($def['options'])) {
			// leave widget as status; client treats as select
		}

		unset($def['_rawType']);
	}

	/**
	 * Search a dictionary / special list.
	 *
	 * @param string      $dict         Dict key (c_country, categorie, user, …)
	 * @param string      $search       Search term
	 * @param int         $limit        Max rows
	 * @param string|null $linkFilter   Optional filter (e.g. category type)
	 * @return array{options:array<int,array{value:mixed,label:string}>}
	 */
	public function search($dict, $search = '', $limit = 30, $linkFilter = null)
	{
		$dict = (string) $dict;
		$defs = self::dictDefs();
		if (!isset($defs[$dict])) {
			return array('options' => array());
		}
		$def = $defs[$dict];
		$limit = max(1, min(100, (int) $limit));
		$search = trim((string) $search);

		if (!empty($def['special'])) {
			return array('options' => $this->searchSpecial($def['special'], $search, $limit, $linkFilter));
		}

		return array('options' => $this->searchTable($dict, $def, $search, $limit));
	}

	/**
	 * Load all active options for a small dictionary (cached per request).
	 *
	 * @param string $dict
	 * @return array<int,array{value:mixed,label:string}>
	 */
	public function loadOptions($dict)
	{
		if (isset($this->optionsCache[$dict])) {
			return $this->optionsCache[$dict];
		}
		$res = $this->search($dict, '', 500);
		$this->optionsCache[$dict] = $res['options'];
		return $this->optionsCache[$dict];
	}

	/**
	 * @param string $dict
	 * @param array  $def
	 * @param string $search
	 * @param int    $limit
	 * @return array<int,array{value:mixed,label:string}>
	 */
	protected function searchTable($dict, array $def, $search, $limit)
	{
		$table = isset($def['table']) ? $def['table'] : $dict;
		$valueCol = $def['value'];
		$labelCol = $def['label'];
		$activeCol = array_key_exists('active', $def) ? $def['active'] : 'active';
		$searchCols = isset($def['search']) && is_array($def['search']) ? $def['search'] : array($labelCol);

		$full = $this->db->prefix().$table;
		// Table may not exist on all instances (portable check — no SHOW TABLES).
		if (!dolinova_table_exists($this->db, $table)) {
			return array();
		}

		// For c_tva, note is often empty — coalesce to taux so options have a visible label.
		$labelExpr = $labelCol;
		if ($table === 'c_tva' && $labelCol === 'note') {
			$labelExpr = "COALESCE(NULLIF(".$labelCol.", ''), CONCAT(".$valueCol.", '%'))";
		}
		$sql = "SELECT ".$valueCol." as v, ".$labelExpr." as l FROM ".$full;
		$where = array();
		if ($activeCol !== null && $activeCol !== '') {
			$where[] = $activeCol." = 1";
		}
		if ($search !== '') {
			$like = "'%".$this->db->escape($this->db->escapeforlike($search))."%'";
			$ors = array();
			foreach ($searchCols as $col) {
				$ors[] = $col." LIKE ".$like;
			}
			if ($ors) {
				$where[] = '('.implode(' OR ', $ors).')';
			}
		}
		if ($where) {
			$sql .= " WHERE ".implode(' AND ', $where);
		}
		$sql .= " ORDER BY ".$labelCol." ASC";
		$sql .= $this->db->plimit($limit);

		$res = $this->db->query($sql);
		$out = array();
		if ($res) {
			$seen = array();
			while ($obj = $this->db->fetch_object($res)) {
				$v = $obj->v;
				if (is_numeric($v) && (string) (int) $v === (string) $v) {
					$v = (int) $v;
				}
				$key = (string) $v;
				if (isset($seen[$key])) {
					continue;
				}
				$seen[$key] = true;
				$label = (string) $obj->l;
				if ($label === '' && $dict === 'c_tva') {
					$label = (string) $v.'%';
				}
				$out[] = array('value' => $v, 'label' => $label !== '' ? $label : (string) $v);
			}
		}
		return $out;
	}

	/**
	 * Special dict key → DoliNova descriptor element (entrepot → stock).
	 *
	 * @return array<string,string>
	 */
	protected static function specialElementMap()
	{
		return array(
			'societe' => 'societe',
			'contact' => 'contact',
			'product' => 'product',
			'project' => 'project',
			'user' => 'user',
			'bank_account' => 'bank_account',
			'entrepot' => 'stock',
		);
	}

	/**
	 * Enforce read rights for business-object dictionaries (SEC-30 / CA-04).
	 * True dictionaries (c_*) stay open to any logged-in DoliNova user.
	 *
	 * @param string $special
	 * @return array{0:DoliNovaObjectService,1:?array} Object service + optional descriptor
	 * @throws DoliNovaException
	 */
	protected function assertSpecialAccess($special)
	{
		$svc = new DoliNovaObjectService($this->db, $this->user, $this->langs);
		if ($special === 'categorie') {
			if (!$this->user->hasRight('categorie', 'lire')) {
				throw new DoliNovaException('FORBIDDEN', $this->langs->transnoentitiesnoconv('DoliNovaErrForbidden'));
			}
			return array($svc, null);
		}
		$map = self::specialElementMap();
		if (!isset($map[$special])) {
			throw new DoliNovaException('FORBIDDEN', $this->langs->transnoentitiesnoconv('DoliNovaErrForbidden'));
		}
		$descriptor = $svc->descriptors->load($map[$special]);
		if ($descriptor === null) {
			throw new DoliNovaException('FORBIDDEN', $this->langs->transnoentitiesnoconv('DoliNovaErrForbidden'));
		}
		$svc->requireRight($descriptor, 'read');
		return array($svc, $descriptor);
	}

	/**
	 * @param string      $special
	 * @param string      $search
	 * @param int         $limit
	 * @param string|null $linkFilter
	 * @return array<int,array{value:mixed,label:string}>
	 * @throws DoliNovaException
	 */
	protected function searchSpecial($special, $search, $limit, $linkFilter)
	{
		global $conf;

		list($objSvc, $descriptor) = $this->assertSpecialAccess($special);

		$entity = isset($conf->entity) ? (int) $conf->entity : 1;
		$like = $search !== '' ? "'%".$this->db->escape($this->db->escapeforlike($search))."%'" : null;
		// Same visibility as object.list when a descriptor exists.
		$vis = ($descriptor !== null) ? $objSvc->visibilityWhere($descriptor, 's') : '';

		switch ($special) {
			case 'categorie':
				$sql = "SELECT s.rowid as v, s.label as l FROM ".$this->db->prefix()."categorie as s";
				$where = array("s.entity IN (0,".$entity.")");
				if ($linkFilter !== null && $linkFilter !== '') {
					$typeMap = array(
						'customer' => 2, 'product' => 0, 'supplier' => 1, 'member' => 3,
						'contact' => 4, 'project' => 6, 'user' => 7, 'warehouse' => 9,
					);
					if (isset($typeMap[$linkFilter])) {
						$where[] = "s.type = ".(int) $typeMap[$linkFilter];
					} elseif (is_numeric($linkFilter)) {
						$where[] = "s.type = ".(int) $linkFilter;
					}
				}
				if ($like) {
					$where[] = "s.label LIKE ".$like;
				}
				$sql .= " WHERE ".implode(' AND ', $where)." ORDER BY s.label ASC".$this->db->plimit($limit);
				break;

			case 'user':
				// Users are shared across entities (entity 0) — same scope as UserService lists.
				$sql = "SELECT s.rowid as v, CONCAT(COALESCE(s.firstname,''),' ',COALESCE(s.lastname,'')) as l";
				$sql .= " FROM ".$this->db->prefix()."user as s WHERE s.statut = 1 AND s.entity IN (0,".$entity.")";
				if ($like) {
					$sql .= " AND (s.login LIKE ".$like." OR s.firstname LIKE ".$like." OR s.lastname LIKE ".$like.")";
				}
				$sql .= " ORDER BY s.lastname, s.firstname ASC".$this->db->plimit($limit);
				break;

			case 'bank_account':
				$sql = "SELECT s.rowid as v, s.label as l FROM ".$this->db->prefix()."bank_account as s";
				$sql .= " WHERE s.clos = 0".$vis;
				if ($like) {
					$sql .= " AND (s.label LIKE ".$like." OR s.number LIKE ".$like.")";
				}
				$sql .= " ORDER BY s.label ASC".$this->db->plimit($limit);
				break;

			case 'entrepot':
				$sql = "SELECT s.rowid as v, s.ref as l FROM ".$this->db->prefix()."entrepot as s";
				$sql .= " WHERE s.statut = 1".$vis;
				if ($like) {
					$sql .= " AND (s.ref LIKE ".$like." OR s.lieu LIKE ".$like.")";
				}
				$sql .= " ORDER BY s.ref ASC".$this->db->plimit($limit);
				break;

			case 'societe':
				$sql = "SELECT s.rowid as v, s.nom as l FROM ".$this->db->prefix()."societe as s";
				$sql .= " WHERE s.status = 1".$vis;
				if ($like) {
					$sql .= " AND (s.nom LIKE ".$like." OR s.name_alias LIKE ".$like." OR s.code_client LIKE ".$like.")";
				}
				$sql .= " ORDER BY s.nom ASC".$this->db->plimit($limit);
				break;

			case 'product':
				$sql = "SELECT s.rowid as v, CONCAT(s.ref,' — ',s.label) as l FROM ".$this->db->prefix()."product as s";
				$sql .= " WHERE s.tosell = 1".$vis;
				if ($like) {
					$sql .= " AND (s.ref LIKE ".$like." OR s.label LIKE ".$like.")";
				}
				$sql .= " ORDER BY s.ref ASC".$this->db->plimit($limit);
				break;

			case 'project':
				$sql = "SELECT s.rowid as v, CONCAT(s.ref,' — ',s.title) as l FROM ".$this->db->prefix()."projet as s";
				$sql .= " WHERE 1 = 1".$vis;
				if ($like) {
					$sql .= " AND (s.ref LIKE ".$like." OR s.title LIKE ".$like.")";
				}
				$sql .= " ORDER BY s.ref ASC".$this->db->plimit($limit);
				break;

			case 'contact':
				$sql = "SELECT s.rowid as v, CONCAT(COALESCE(s.lastname,''),' ',COALESCE(s.firstname,'')) as l";
				$sql .= " FROM ".$this->db->prefix()."socpeople as s WHERE s.statut = 1".$vis;
				if ($like) {
					$sql .= " AND (s.lastname LIKE ".$like." OR s.firstname LIKE ".$like." OR s.email LIKE ".$like.")";
				}
				$sql .= " ORDER BY s.lastname, s.firstname ASC".$this->db->plimit($limit);
				break;

			default:
				return array();
		}

		$res = $this->db->query($sql);
		$out = array();
		if ($res) {
			while ($obj = $this->db->fetch_object($res)) {
				$v = is_numeric($obj->v) ? (int) $obj->v : $obj->v;
				$label = trim((string) $obj->l);
				$out[] = array('value' => $v, 'label' => $label !== '' ? $label : (string) $v);
			}
		}
		return $out;
	}

	/**
	 * Whether a linkElement is served by meta.dict (vs object.list).
	 *
	 * @param string $linkElement
	 * @return bool
	 */
	public static function isDictLink($linkElement)
	{
		$defs = self::dictDefs();
		return isset($defs[$linkElement]);
	}
}
