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
 * \file       class/handlers/commercialdochandler.class.php
 * \ingroup    dolinova
 * \brief      Shared write handler for sales documents (propal / commande / facture).
 */

dol_include_once('/dolinova/class/objecthandler.class.php');

/**
 * Commercial document header handler (lines are managed by line.* actions).
 */
abstract class DoliNovaCommercialDocHandler extends DoliNovaObjectHandler
{
	/**
	 * Descriptor field key used as the document date (datep / date_commande / datef).
	 *
	 * @return string
	 */
	abstract protected function dateField();

	/**
	 * {@inheritDoc}
	 */
	public function create(array $values, $localId, array $req)
	{
		global $conf;

		$this->langs->loadLangs(array('companies', 'propal', 'orders', 'bills', 'errors'));
		$this->svc->requireRight($this->descriptor, 'create');

		$element = $this->descriptor['element'];
		if ($localId !== null && $localId !== '') {
			$mapped = $this->svc->findMapped($element, $localId);
			if ($mapped > 0) {
				return $this->result($this->svc->fetchRaw($this->descriptor, $mapped), $localId);
			}
		}

		if (!isset($values['fk_soc']) || (int) $values['fk_soc'] <= 0) {
			throw $this->invalid('fk_soc', $this->langs->transnoentitiesnoconv('ThirdParty'));
		}

		$dateKey = $this->dateField();
		if (!isset($values[$dateKey]) || $values[$dateKey] === '' || $values[$dateKey] === null) {
			throw $this->invalid($dateKey, $this->langs->transnoentitiesnoconv('Date'));
		}

		$object = $this->svc->newObject($this->descriptor);
		$p = $this->prepareValues($values, 'create', $object);

		foreach ($p['props'] as $prop => $value) {
			$object->$prop = $value;
		}
		$this->applySocid($object, $p);
		$this->applyDate($object, $p, $dateKey);

		$object->entity = (int) $conf->entity;
		if (!isset($object->status) && !isset($object->statut)) {
			$object->status = 0;
			$object->statut = 0;
		}

		$this->applyExtras($object, $p['extras'], $p['defs']);

		$result = $object->create($this->user);
		if ($result <= 0) {
			throw DoliNovaException::fromDolibarr($object, $this->langs, $result);
		}

		if ($localId !== null && $localId !== '') {
			$this->svc->recordIdmap($element, $localId, $object->id, (!empty($req['_device']) ? $req['_device']->id : null));
		}

		return $this->result($this->svc->fetchRaw($this->descriptor, $object->id), $localId);
	}

	/**
	 * {@inheritDoc}
	 */
	public function update($id, array $values, $baseTms, array $req)
	{
		$this->langs->loadLangs(array('companies', 'propal', 'orders', 'bills', 'errors'));
		$this->svc->requireRight($this->descriptor, 'update');
		$object = $this->svc->fetchVisible($this->descriptor, $id);
		$this->checkConflict($object, $baseTms, $values, (isset($req['params']['baseValues']) && is_array($req['params']['baseValues'])) ? $req['params']['baseValues'] : null);

		// Only draft headers are editable via object.update (validated docs use workflow.*).
		$status = isset($object->status) ? (int) $object->status : (int) $object->statut;
		if ($status > 0) {
			throw new DoliNovaException('FORBIDDEN', $this->langs->transnoentitiesnoconv('ErrorDocumentAlreadyValidated'));
		}

		if (array_key_exists('fk_soc', $values) && (int) $values['fk_soc'] <= 0) {
			throw $this->invalid('fk_soc', $this->langs->transnoentitiesnoconv('ThirdParty'));
		}

		$dateKey = $this->dateField();
		$p = $this->prepareValues($values, 'edit', $object);
		$object->oldcopy = clone $object;

		foreach ($p['props'] as $prop => $value) {
			$object->$prop = $value;
		}
		if (array_key_exists('fk_soc', $values) || array_key_exists('socid', $p['props'])) {
			$this->applySocid($object, $p, true);
		}
		if (array_key_exists($dateKey, $values) || array_key_exists('date', $p['props'])) {
			$this->applyDate($object, $p, $dateKey);
		}

		$this->applyExtras($object, $p['extras'], $p['defs']);

		$result = $object->update($this->user);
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
	 * @param CommonObject $object Object
	 * @param array        $p      prepareValues result
	 * @param bool         $onUpdate Allow unlink
	 * @return void
	 */
	protected function applySocid($object, array $p, $onUpdate = false)
	{
		$socid = null;
		if (array_key_exists('socid', $p['props'])) {
			$socid = $p['props']['socid'];
		} elseif (array_key_exists('fk_soc', $p['columns'])) {
			$socid = $p['columns']['fk_soc'];
		}
		if ($socid === null || $socid === '' || (int) $socid <= 0) {
			if ($onUpdate) {
				return;
			}
			$object->socid = 0;
			$object->fk_soc = 0;
			return;
		}
		$this->svc->assertLinkVisible('societe', (int) $socid, 'fk_soc');
		$object->socid = (int) $socid;
		$object->fk_soc = (int) $socid;
	}

	/**
	 * Map descriptor date column onto object->date and the native column property.
	 *
	 * @param CommonObject $object  Object
	 * @param array        $p       prepareValues
	 * @param string       $dateKey Descriptor/DB date field
	 * @return void
	 */
	protected function applyDate($object, array $p, $dateKey)
	{
		$ts = null;
		if (array_key_exists('date', $p['props']) && $p['props']['date'] !== null) {
			$ts = $p['props']['date'];
		} elseif (array_key_exists($dateKey, $p['columns']) && $p['columns'][$dateKey] !== null) {
			$ts = $p['columns'][$dateKey];
		}
		if ($ts === null) {
			return;
		}
		if (is_string($ts) && !is_numeric($ts)) {
			$ts = dol_stringtotime($ts);
		}
		$ts = (int) $ts;
		$object->date = $ts;
		$object->$dateKey = $ts;
		if ($dateKey === 'datep') {
			$object->datep = $ts;
		} elseif ($dateKey === 'date_commande') {
			$object->date_commande = $ts;
		} elseif ($dateKey === 'datef') {
			$object->datef = $ts;
		}
	}

	/**
	 * @param CommonObject $object  Object
	 * @param string|null  $localId Client temporary id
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

/**
 * Proposal handler.
 */
class DoliNovaPropalHandler extends DoliNovaCommercialDocHandler
{
	/** {@inheritDoc} */
	protected function dateField()
	{
		return 'datep';
	}
}

/**
 * Customer order handler.
 */
class DoliNovaCommandeHandler extends DoliNovaCommercialDocHandler
{
	/** {@inheritDoc} */
	protected function dateField()
	{
		return 'date_commande';
	}
}

/**
 * Customer invoice handler.
 */
class DoliNovaFactureHandler extends DoliNovaCommercialDocHandler
{
	/** {@inheritDoc} */
	protected function dateField()
	{
		return 'datef';
	}
}
