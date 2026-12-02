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
 * \file       class/lineservice.class.php
 * \ingroup    dolinova
 * \brief      Line CRUD for commercial documents (wraps CommonObject line APIs).
 */

dol_include_once('/dolinova/class/objectservice.class.php');
dol_include_once('/dolinova/class/doliNovaException.class.php');

/**
 * Document lines service.
 */
class DoliNovaLineService
{
	/** @var DoliNovaObjectService */
	public $svc;

	/** @var DoliDB */
	public $db;

	/** @var User */
	public $user;

	/** @var Translate */
	public $langs;

	/**
	 * @param DoliDB    $db    Database
	 * @param User      $user  User
	 * @param Translate $langs Langs
	 */
	public function __construct($db, $user, $langs)
	{
		$this->svc = new DoliNovaObjectService($db, $user, $langs);
		$this->db = $db;
		$this->user = $user;
		$this->langs = $langs;
	}

	/**
	 * Load a commercial document descriptor or fail.
	 *
	 * @param array $req Envelope
	 * @return array
	 * @throws DoliNovaException
	 */
	public function requireDocumentDescriptor(array $req)
	{
		$descriptor = $this->svc->requireDescriptor($req);
		if (empty($descriptor['document'])) {
			throw new DoliNovaException('BAD_REQUEST', $this->langs->transnoentitiesnoconv('DoliNovaErrBadRequest'), 'element');
		}
		return $descriptor;
	}

	/**
	 * @param array $descriptor Descriptor
	 * @param int   $id         Document id
	 * @return CommonObject
	 */
	public function fetchDocument(array $descriptor, $id)
	{
		return $this->svc->fetchVisible($descriptor, $id);
	}

	/**
	 * Serialize lines of a fetched document.
	 *
	 * @param CommonObject $object Document with lines loaded
	 * @return array{lines:array,totals:array}
	 */
	public function serializeLines($object)
	{
		$this->loadLines($object);
		$lines = array();
		foreach ((array) $object->lines as $line) {
			$lines[] = $this->serializeLine($line);
		}
		return array(
			'lines' => $lines,
			'totals' => array(
				'total_ht' => isset($object->total_ht) ? (float) $object->total_ht : 0.0,
				'total_tva' => isset($object->total_tva) ? (float) $object->total_tva : 0.0,
				'total_ttc' => isset($object->total_ttc) ? (float) $object->total_ttc : 0.0,
			),
		);
	}

	/**
	 * Load lines with the API that matches the object (shipping free lines ≠ order-based fetch_lines).
	 *
	 * @param CommonObject $object Document
	 * @return void
	 */
	protected function loadLines($object)
	{
		$element = isset($object->element) ? (string) $object->element : '';
		if ($element === 'shipping' || $element === 'expedition') {
			if (method_exists($object, 'fetch_lines_free')) {
				$object->fetch_lines_free();
				return;
			}
			if (method_exists($object, 'getLinesArray')) {
				$object->getLinesArray();
				return;
			}
		}
		if (!empty($object->lines) && is_array($object->lines)) {
			return;
		}
		if (method_exists($object, 'fetch_lines')) {
			$object->fetch_lines();
		} elseif (method_exists($object, 'getLinesArray')) {
			$object->getLinesArray();
		}
	}

	/**
	 * @param object $line Line object
	 * @return array
	 */
	public function serializeLine($line)
	{
		$id = isset($line->id) ? (int) $line->id : (isset($line->rowid) ? (int) $line->rowid : 0);
		return array(
			'id' => $id,
			'fk_product' => !empty($line->fk_product) ? (int) $line->fk_product : 0,
			'product_ref' => isset($line->product_ref) ? (string) $line->product_ref : (isset($line->ref) ? (string) $line->ref : ''),
			'product_label' => isset($line->product_label) ? (string) $line->product_label : (isset($line->label) ? (string) $line->label : ''),
			'desc' => isset($line->desc) ? (string) $line->desc : (isset($line->description) ? (string) $line->description : ''),
			'qty' => isset($line->qty) ? (float) $line->qty : (isset($line->qty_shipped) ? (float) $line->qty_shipped : 0.0),
			'subprice' => isset($line->subprice) ? (float) $line->subprice : 0.0,
			'tva_tx' => isset($line->tva_tx) ? (float) $line->tva_tx : 0.0,
			'remise_percent' => isset($line->remise_percent) ? (float) $line->remise_percent : 0.0,
			'total_ht' => isset($line->total_ht) ? (float) $line->total_ht : 0.0,
			'total_tva' => isset($line->total_tva) ? (float) $line->total_tva : 0.0,
			'total_ttc' => isset($line->total_ttc) ? (float) $line->total_ttc : 0.0,
			'product_type' => isset($line->product_type) ? (int) $line->product_type : (isset($line->type) ? (int) $line->type : 0),
			'rang' => isset($line->rang) ? (int) $line->rang : 0,
			'fk_entrepot' => !empty($line->fk_entrepot) ? (int) $line->fk_entrepot : (!empty($line->entrepot_id) ? (int) $line->entrepot_id : 0),
		);
	}

	/**
	 * Ensure document is draft before mutating lines.
	 *
	 * @param CommonObject $object Document
	 * @return void
	 * @throws DoliNovaException
	 */
	public function requireDraft($object)
	{
		$status = isset($object->status) ? (int) $object->status : (isset($object->statut) ? (int) $object->statut : -1);
		if ($status !== 0) {
			throw new DoliNovaException('STATUS_FORBIDS', $this->langs->transnoentitiesnoconv('ErrorDocumentAlreadyValidated'));
		}
	}

	/**
	 * Add a line (product or free text).
	 *
	 * @param array $descriptor Descriptor
	 * @param int   $docId      Document id
	 * @param array $params     Line payload
	 * @return array
	 */
	public function addLine(array $descriptor, $docId, array $params)
	{
		$object = $this->fetchDocument($descriptor, $docId);
		$this->requireDraft($object);

		$fkProduct = isset($params['fk_product']) ? (int) $params['fk_product'] : 0;
		$qty = isset($params['qty']) ? (float) $params['qty'] : 1.0;
		$pu = isset($params['subprice']) ? (float) $params['subprice'] : 0.0;
		$tva = isset($params['tva_tx']) ? (float) $params['tva_tx'] : 0.0;
		$remise = isset($params['remise_percent']) ? (float) $params['remise_percent'] : 0.0;
		$desc = isset($params['desc']) ? (string) $params['desc'] : '';
		$type = isset($params['product_type']) ? (int) $params['product_type'] : 0;
		$label = isset($params['label']) ? (string) $params['label'] : '';
		$originLineId = 0;
		if (!empty($params['origin_line_id'])) {
			$originLineId = (int) $params['origin_line_id'];
		} elseif (!empty($params['fk_origin_line'])) {
			$originLineId = (int) $params['fk_origin_line'];
		} elseif (!empty($params['fk_elementdet'])) {
			$originLineId = (int) $params['fk_elementdet'];
		}
		$warehouseId = 0;
		if (!empty($params['fk_entrepot'])) {
			$warehouseId = (int) $params['fk_entrepot'];
		} elseif (!empty($params['fk_warehouse'])) {
			$warehouseId = (int) $params['fk_warehouse'];
		} elseif (!empty($params['entrepot_id'])) {
			$warehouseId = (int) $params['entrepot_id'];
		}

		if ($fkProduct > 0) {
			$this->svc->assertLinkVisible('product', $fkProduct, 'fk_product');
			require_once DOL_DOCUMENT_ROOT.'/product/class/product.class.php';
			$prod = new Product($this->db);
			if ($prod->fetch($fkProduct) <= 0) {
				throw new DoliNovaException('NOT_FOUND', $this->langs->transnoentitiesnoconv('ErrorProductNotFound'), 'fk_product');
			}
			if ($desc === '') {
				$desc = $prod->description ? $prod->description : $prod->label;
			}
			if ($label === '') {
				$label = $prod->label;
			}
			if (!isset($params['subprice'])) {
				$pu = (float) $prod->price;
			}
			if (!isset($params['tva_tx'])) {
				$tva = (float) $prod->tva_tx;
			}
			$type = (int) $prod->type;
		}

		if ($qty == 0) {
			throw new DoliNovaException('VALIDATION_FAILED', $this->langs->transnoentitiesnoconv('ErrorFieldRequired', 'Qty'), 'qty');
		}

		$element = $descriptor['element'];
		$result = 0;
		if ($element === 'propal') {
			$result = $object->addline($desc, $pu, $qty, $tva, 0, 0, $fkProduct, $remise, 'HT', 0, 0, $type, -1, 0, 0, 0, 0, $label);
		} elseif ($element === 'commande') {
			$result = $object->addline($desc, $pu, $qty, $tva, 0, 0, $fkProduct, $remise, 0, 0, 'HT', 0, '', '', $type, -1, 0, 0, null, 0, $label);
		} elseif ($element === 'facture') {
			$result = $object->addline($desc, $pu, $qty, $tva, 0, 0, $fkProduct, $remise, '', '', 0, 0, 0, 'HT', 0, $type, -1, 0, '', 0, 0, null, 0, $label);
		} elseif ($element === 'order_supplier') {
			$result = $object->addline($desc, $pu, $qty, $tva, 0, 0, $fkProduct, 0, '', $remise, 'HT', 0, $type);
		} elseif ($element === 'invoice_supplier') {
			// FactureFournisseur::addline($desc, $pu, $txtva, $txlocaltax1, $txlocaltax2, $qty, $fk_product, ...)
			$result = $object->addline($desc, $pu, $tva, 0, 0, $qty, $fkProduct, $remise, 0, 0, 0, 0, 'HT', $type);
		} elseif ($element === 'shipping') {
			$result = $this->addShippingLine($object, $fkProduct, $qty, $desc, $originLineId, $warehouseId);
		} else {
			throw new DoliNovaException('BAD_REQUEST', $this->langs->transnoentitiesnoconv('DoliNovaErrBadRequest'), 'element');
		}

		if ($result <= 0) {
			throw DoliNovaException::fromDolibarr($object, $this->langs, $result);
		}

		$object = $this->fetchDocument($descriptor, $docId);
		$payload = $this->serializeLines($object);
		list($serialized, $readonly) = $this->svc->serializeObject($descriptor, $object);
		$payload['object'] = $serialized;
		$payload['readonly'] = $readonly;
		$payload['lineId'] = (int) $result;
		return $payload;
	}

	/**
	 * Add a shipping line (free product line, or from an order line when origin_line_id is set).
	 *
	 * @param Expedition $object
	 * @param int        $fkProduct
	 * @param float      $qty
	 * @param string     $desc
	 * @param int        $originLineId
	 * @param int        $warehouseId
	 * @return int
	 */
	protected function addShippingLine($object, $fkProduct, $qty, $desc, $originLineId, $warehouseId)
	{
		if ($originLineId > 0) {
			if ($warehouseId <= 0) {
				$warehouseId = $this->defaultWarehouseId();
			}
			if (!method_exists($object, 'create_line')) {
				throw new DoliNovaException('BAD_REQUEST', $this->langs->transnoentitiesnoconv('DoliNovaErrBadRequest'), 'element');
			}
			return (int) $object->create_line($warehouseId, $originLineId, $qty, 0, array(), 0, $fkProduct);
		}

		if ($fkProduct <= 0 && $desc === '') {
			throw new DoliNovaException('VALIDATION_FAILED', $this->langs->transnoentitiesnoconv('ErrorFieldRequired', 'Product'), 'fk_product');
		}
		if (!method_exists($object, 'addlinefree')) {
			throw new DoliNovaException('BAD_REQUEST', $this->langs->transnoentitiesnoconv('DoliNovaErrBadRequest'), 'element');
		}
		$elementType = $fkProduct > 0 ? 'product' : 'free';
		return (int) $object->addlinefree($qty, $elementType, $fkProduct, null, -1, $desc, 0);
	}

	/**
	 * @return int
	 */
	protected function defaultWarehouseId()
	{
		$sql = "SELECT rowid FROM ".$this->db->prefix()."entrepot WHERE entity IN (0,".((int) $GLOBALS['conf']->entity).") AND statut = 1 ORDER BY rowid ASC LIMIT 1";
		$res = $this->db->query($sql);
		if ($res && ($obj = $this->db->fetch_object($res))) {
			return (int) $obj->rowid;
		}
		return 0;
	}

	/**
	 * Update an existing line.
	 *
	 * @param array $descriptor Descriptor
	 * @param int   $docId      Document id
	 * @param int   $lineId     Line id
	 * @param array $params     Fields to change
	 * @return array
	 */
	public function updateLine(array $descriptor, $docId, $lineId, array $params)
	{
		$object = $this->fetchDocument($descriptor, $docId);
		$this->requireDraft($object);
		$this->loadLines($object);

		$current = null;
		foreach ((array) $object->lines as $line) {
			$lid = isset($line->id) ? (int) $line->id : (int) $line->rowid;
			if ($lid === (int) $lineId) {
				$current = $line;
				break;
			}
		}
		if ($current === null) {
			throw new DoliNovaException('NOT_FOUND', $this->langs->transnoentitiesnoconv('ErrorRecordNotFound'), 'lineId');
		}

		$desc = array_key_exists('desc', $params) ? (string) $params['desc'] : (isset($current->desc) ? (string) $current->desc : (isset($current->description) ? (string) $current->description : ''));
		$pu = array_key_exists('subprice', $params) ? (float) $params['subprice'] : (isset($current->subprice) ? (float) $current->subprice : 0.0);
		$qty = array_key_exists('qty', $params) ? (float) $params['qty'] : (float) $current->qty;
		$tva = array_key_exists('tva_tx', $params) ? (float) $params['tva_tx'] : (isset($current->tva_tx) ? (float) $current->tva_tx : 0.0);
		$remise = array_key_exists('remise_percent', $params) ? (float) $params['remise_percent'] : (isset($current->remise_percent) ? (float) $current->remise_percent : 0.0);
		$type = array_key_exists('product_type', $params) ? (int) $params['product_type'] : (isset($current->product_type) ? (int) $current->product_type : 0);
		$label = array_key_exists('label', $params) ? (string) $params['label'] : (isset($current->label) ? (string) $current->label : '');
		$fkProduct = array_key_exists('fk_product', $params) ? (int) $params['fk_product'] : (isset($current->fk_product) ? (int) $current->fk_product : 0);

		$element = $descriptor['element'];
		$result = 0;
		if ($element === 'propal') {
			$result = $object->updateline($lineId, $pu, $qty, $remise, $tva, 0, 0, $desc, 'HT', 0, 0, 0, 0, 0, 0, $label, $type);
		} elseif ($element === 'commande') {
			$result = $object->updateline($lineId, $desc, $pu, $qty, $remise, $tva, 0, 0, 'HT', 0, '', '', $type, 0, 0, null, 0, $label);
		} elseif ($element === 'facture') {
			$result = $object->updateline($lineId, $desc, $pu, $qty, $remise, '', '', $tva, 0, 0, 'HT', 0, $type, 0, 0, null, 0, $label);
		} elseif ($element === 'order_supplier') {
			$result = $object->updateline($lineId, $desc, $pu, $qty, $remise, $tva, 0, 0, 'HT', 0, $type);
		} elseif ($element === 'invoice_supplier') {
			$result = $object->updateline($lineId, $desc, $pu, $tva, 0, 0, $qty, $fkProduct, 'HT', 0, $type, $remise);
		} elseif ($element === 'shipping') {
			$elementType = isset($current->fk_element_type) ? (string) $current->fk_element_type : (isset($current->element_type) ? (string) $current->element_type : 'product');
			$fkUnit = isset($current->fk_unit) ? $current->fk_unit : null;
			$fkParent = isset($current->fk_parent) ? (int) $current->fk_parent : 0;
			$rang = isset($current->rang) ? (int) $current->rang : 0;
			$result = $object->updatelinefree($lineId, $qty, $elementType, $fkProduct, $fkUnit, $rang, $desc, $fkParent, 0);
		} else {
			throw new DoliNovaException('BAD_REQUEST', $this->langs->transnoentitiesnoconv('DoliNovaErrBadRequest'), 'element');
		}

		if ($result < 0) {
			throw DoliNovaException::fromDolibarr($object, $this->langs, $result);
		}

		$object = $this->fetchDocument($descriptor, $docId);
		$payload = $this->serializeLines($object);
		list($serialized, $readonly) = $this->svc->serializeObject($descriptor, $object);
		$payload['object'] = $serialized;
		$payload['readonly'] = $readonly;
		return $payload;
	}

	/**
	 * Delete a line.
	 *
	 * @param array $descriptor Descriptor
	 * @param int   $docId      Document id
	 * @param int   $lineId     Line id
	 * @return array
	 */
	public function deleteLine(array $descriptor, $docId, $lineId)
	{
		$object = $this->fetchDocument($descriptor, $docId);
		$this->requireDraft($object);

		$element = $descriptor['element'];
		$result = 0;
		if ($element === 'propal') {
			$result = $object->deleteLine($lineId);
		} elseif ($element === 'commande') {
			$result = $object->deleteLine($this->user, $lineId);
		} elseif ($element === 'facture') {
			$result = $object->deleteLine($lineId);
		} elseif ($element === 'order_supplier') {
			$result = $object->deleteLine($lineId);
		} elseif ($element === 'invoice_supplier') {
			$result = $object->deleteLine($lineId);
		} elseif ($element === 'shipping') {
			$result = $object->deleteLine($this->user, $lineId);
		} else {
			throw new DoliNovaException('BAD_REQUEST', $this->langs->transnoentitiesnoconv('DoliNovaErrBadRequest'), 'element');
		}

		if ($result < 0) {
			throw DoliNovaException::fromDolibarr($object, $this->langs, $result);
		}

		$object = $this->fetchDocument($descriptor, $docId);
		$payload = $this->serializeLines($object);
		list($serialized, $readonly) = $this->svc->serializeObject($descriptor, $object);
		$payload['object'] = $serialized;
		$payload['readonly'] = $readonly;
		return $payload;
	}
}
