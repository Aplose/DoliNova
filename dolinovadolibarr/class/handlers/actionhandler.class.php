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
 * \file       class/handlers/actionhandler.class.php
 * \ingroup    dolinova
 * \brief      Write handler for agenda events (element "action" / ActionComm).
 */

dol_include_once('/dolinova/class/objecthandler.class.php');

/**
 * Agenda event handler.
 */
class DoliNovaActionHandler extends DoliNovaObjectHandler
{
	/**
	 * {@inheritDoc}
	 */
	public function create(array $values, $localId, array $req)
	{
		$this->langs->loadLangs(array('agenda', 'errors'));
		$this->svc->requireRight($this->descriptor, 'create');

		if ($localId !== null && $localId !== '') {
			$mapped = $this->svc->findMapped('action', $localId);
			if ($mapped > 0) {
				return $this->result($this->svc->fetchRaw($this->descriptor, $mapped), $localId);
			}
		}

		if (!isset($values['label']) || trim((string) $values['label']) === '') {
			throw $this->invalid('label', $this->langs->transnoentitiesnoconv('Label'));
		}

		$object = $this->svc->newObject($this->descriptor);
		$p = $this->prepareValues($values, 'create', $object);

		foreach ($p['props'] as $prop => $value) {
			$object->$prop = $value;
		}
		global $conf;
		$object->entity = (int) $conf->entity;
		if (array_key_exists('fk_soc', $p['columns']) || array_key_exists('socid', $p['props'])) {
			$socid = isset($p['props']['socid']) ? (int) $p['props']['socid'] : (int) $p['columns']['fk_soc'];
			if ($socid > 0) {
				$this->svc->assertLinkVisible('societe', $socid, 'fk_soc');
			}
			$object->socid = $socid;
			$object->fk_soc = $socid;
		}
		if (empty($object->datep)) {
			$object->datep = dol_now();
		} elseif (is_string($object->datep) && !is_numeric($object->datep)) {
			$object->datep = dol_stringtotime($object->datep);
		}
		if (!empty($object->datef) && is_string($object->datef) && !is_numeric($object->datef)) {
			$object->datef = dol_stringtotime($object->datef);
		}
		$object->userownerid = (int) $this->user->id;
		$object->userassigned = array($this->user->id => array('id' => (int) $this->user->id, 'transparency' => 0));
		if (!isset($object->percentage) && !isset($object->percent)) {
			$object->percentage = 0;
			$object->percent = 0;
		} else {
			$object->percentage = (int) (isset($object->percentage) ? $object->percentage : $object->percent);
			$object->percent = $object->percentage;
		}
		if (empty($object->type_code) && empty($object->type_id)) {
			$object->type_code = 'AC_OTH';
		}

		$this->applyExtras($object, $p['extras'], $p['defs']);

		$result = $object->create($this->user);
		if ($result <= 0) {
			throw DoliNovaException::fromDolibarr($object, $this->langs, $result);
		}

		if ($localId !== null && $localId !== '') {
			$this->svc->recordIdmap('action', $localId, $object->id, (!empty($req['_device']) ? $req['_device']->id : null));
		}

		return $this->result($this->svc->fetchRaw($this->descriptor, $object->id), $localId);
	}

	/**
	 * {@inheritDoc}
	 */
	public function update($id, array $values, $baseTms, array $req)
	{
		$this->langs->loadLangs(array('agenda', 'errors'));
		$this->svc->requireRight($this->descriptor, 'update');
		$object = $this->svc->fetchVisible($this->descriptor, $id);
		$this->checkConflict($object, $baseTms, $values, (isset($req['params']['baseValues']) && is_array($req['params']['baseValues'])) ? $req['params']['baseValues'] : null);

		if (array_key_exists('label', $values) && trim((string) $values['label']) === '') {
			throw $this->invalid('label', $this->langs->transnoentitiesnoconv('Label'));
		}

		$p = $this->prepareValues($values, 'edit', $object);
		$object->oldcopy = clone $object;
		foreach ($p['props'] as $prop => $value) {
			$object->$prop = $value;
		}
		if (array_key_exists('fk_soc', $values) || array_key_exists('socid', $p['props'])) {
			$socid = isset($p['props']['socid']) ? (int) $p['props']['socid'] : (int) $p['columns']['fk_soc'];
			if ($socid > 0) {
				$this->svc->assertLinkVisible('societe', $socid, 'fk_soc');
			}
			$object->socid = $socid;
			$object->fk_soc = $socid;
		}
		if (isset($object->datep) && is_string($object->datep) && !is_numeric($object->datep)) {
			$object->datep = dol_stringtotime($object->datep);
		}
		if (isset($object->datef) && is_string($object->datef) && !is_numeric($object->datef)) {
			$object->datef = dol_stringtotime($object->datef);
		}

		$this->applyExtras($object, $p['extras'], $p['defs']);

		$result = $object->update($this->user);
		if ($result < 0) {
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
	 * @param ActionComm  $object  Event
	 * @param string|null $localId Local id
	 * @return array
	 */
	protected function result($object, $localId)
	{
		list($serialized, $readonly) = $this->svc->serializeObject($this->descriptor, $object);
		$out = array(
			'id' => (int) $object->id,
			'ref' => (string) $object->label,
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
