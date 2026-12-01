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
 * \file       class/handlers/producthandler.class.php
 * \ingroup    dolinova
 * \brief      Write handler for products/services (element "product").
 */

dol_include_once('/dolinova/class/objecthandler.class.php');

/**
 * Product / service handler.
 */
class DoliNovaProductHandler extends DoliNovaObjectHandler
{
	/**
	 * {@inheritDoc}
	 */
	public function create(array $values, $localId, array $req)
	{
		global $conf;

		$this->langs->loadLangs(array('products', 'errors'));
		$this->svc->requireRight($this->descriptor, 'create');

		if ($localId !== null && $localId !== '') {
			$mapped = $this->svc->findMapped('product', $localId);
			if ($mapped > 0) {
				return $this->result($this->svc->fetchRaw($this->descriptor, $mapped), $localId);
			}
		}

		if (!isset($values['ref']) || trim((string) $values['ref']) === '') {
			throw $this->invalid('ref', $this->langs->transnoentitiesnoconv('Ref'));
		}
		if (!isset($values['label']) || trim((string) $values['label']) === '') {
			throw $this->invalid('label', $this->langs->transnoentitiesnoconv('Label'));
		}

		$object = $this->svc->newObject($this->descriptor);
		$p = $this->prepareValues($values, 'create', $object);

		foreach ($p['props'] as $prop => $value) {
			$object->$prop = $value;
		}
		$object->entity = (int) $conf->entity;
		if (!isset($object->type)) {
			$object->type = 0;
		}
		if (!isset($object->status)) {
			$object->status = 1;
		}
		if (!isset($object->status_buy)) {
			$object->status_buy = 0;
		}
		if (empty($object->price_base_type)) {
			$object->price_base_type = 'HT';
		}
		if (!isset($object->tva_tx)) {
			$object->tva_tx = 0;
		}
		if (!isset($object->price)) {
			$object->price = 0;
		}
		if (!isset($object->localtax1_tx)) {
			$object->localtax1_tx = 0;
		}
		if (!isset($object->localtax2_tx)) {
			$object->localtax2_tx = 0;
		}
		if (empty($object->localtax1_type) && $object->localtax1_type !== '0') {
			$object->localtax1_type = '0';
		}
		if (empty($object->localtax2_type) && $object->localtax2_type !== '0') {
			$object->localtax2_type = '0';
		}

		$this->applyExtras($object, $p['extras'], $p['defs']);

		$result = $object->create($this->user);
		if ($result <= 0) {
			throw DoliNovaException::fromDolibarr($object, $this->langs, $result);
		}

		if ($localId !== null && $localId !== '') {
			$this->svc->recordIdmap('product', $localId, $object->id, (!empty($req['_device']) ? $req['_device']->id : null));
		}

		return $this->result($this->svc->fetchRaw($this->descriptor, $object->id), $localId);
	}

	/**
	 * {@inheritDoc}
	 */
	public function update($id, array $values, $baseTms, array $req)
	{
		$this->langs->loadLangs(array('products', 'errors'));
		$this->svc->requireRight($this->descriptor, 'update');
		$object = $this->svc->fetchVisible($this->descriptor, $id);
		$this->checkConflict($object, $baseTms, $values, (isset($req['params']['baseValues']) && is_array($req['params']['baseValues'])) ? $req['params']['baseValues'] : null);

		if (array_key_exists('ref', $values) && trim((string) $values['ref']) === '') {
			throw $this->invalid('ref', $this->langs->transnoentitiesnoconv('Ref'));
		}
		if (array_key_exists('label', $values) && trim((string) $values['label']) === '') {
			throw $this->invalid('label', $this->langs->transnoentitiesnoconv('Label'));
		}

		$p = $this->prepareValues($values, 'edit', $object);
		$object->oldcopy = clone $object;

		foreach ($p['props'] as $prop => $value) {
			$object->$prop = $value;
		}
		if (isset($object->status)) {
			$object->tosell = (int) $object->status;
		}
		if (isset($object->status_buy)) {
			$object->tobuy = (int) $object->status_buy;
		}

		$this->applyExtras($object, $p['extras'], $p['defs']);

		$result = $object->update($object->id, $this->user);
		if ($result <= 0) {
			throw DoliNovaException::fromDolibarr($object, $this->langs, $result);
		}

		return $this->result($this->svc->fetchRaw($this->descriptor, $object->id), null);
	}

	/**
	 * {@inheritDoc}
	 */
	public function delete($id, array $req)
	{
		$this->svc->requireRight($this->descriptor, 'delete');
		$object = $this->svc->fetchVisible($this->descriptor, $id);

		$result = $object->delete($this->user);
		if ($result < 0) {
			throw DoliNovaException::fromDolibarr($object, $this->langs, $result);
		}
		return array('id' => (int) $id);
	}

	/**
	 * @param Product     $object  Product
	 * @param string|null $localId Client temporary id
	 * @return array
	 */
	protected function result($object, $localId)
	{
		list($serialized, $readonly) = $this->svc->serializeObject($this->descriptor, $object);
		$out = array(
			'id' => (int) $object->id,
			'ref' => (string) $object->ref,
			'tms' => isset($serialized['tms']) ? $serialized['tms'] : null,
		);
		if ($localId !== null && $localId !== '') {
			$out['localId'] = $localId;
		}
		$out['object'] = $serialized;
		$out['readonly'] = $readonly;
		return $out;
	}
}
