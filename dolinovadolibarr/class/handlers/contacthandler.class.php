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
 * \file       class/handlers/contacthandler.class.php
 * \ingroup    dolinova
 * \brief      Write handler for contacts/addresses (element "contact" / socpeople).
 *             A contact may be linked to a third party (fk_soc/socid) or standalone (socid empty / -1).
 */

dol_include_once('/dolinova/class/objecthandler.class.php');

/**
 * Contact / address handler.
 */
class DoliNovaContactHandler extends DoliNovaObjectHandler
{
	/**
	 * {@inheritDoc}
	 */
	public function create(array $values, $localId, array $req)
	{
		require_once DOL_DOCUMENT_ROOT.'/core/lib/functions2.lib.php';

		$this->svc->requireRight($this->descriptor, 'create');

		if ($localId !== null && $localId !== '') {
			$mapped = $this->svc->findMapped('contact', $localId);
			if ($mapped > 0) {
				return $this->result($this->svc->fetchRaw($this->descriptor, $mapped), $localId);
			}
		}

		if (!isset($values['lastname']) || trim((string) $values['lastname']) === '') {
			throw $this->invalid('lastname', $this->langs->transnoentitiesnoconv('Lastname'));
		}

		$object = $this->svc->newObject($this->descriptor);
		$p = $this->prepareValues($values, 'create', $object);
		$this->checkEmail($p['columns']);

		foreach ($p['props'] as $prop => $value) {
			$object->$prop = $value;
		}
		global $conf;
		$object->entity = (int) $conf->entity;
		$this->applySocid($object, $p);

		if (!isset($object->status) && !isset($object->statut)) {
			$object->status = 1;
			$object->statut = 1;
		} else {
			$object->status = (int) (isset($object->status) ? $object->status : $object->statut);
			$object->statut = $object->status;
		}
		if (!isset($object->priv)) {
			$object->priv = 0;
		}

		$this->applyExtras($object, $p['extras'], $p['defs']);

		$result = $object->create($this->user);
		if ($result <= 0) {
			throw DoliNovaException::fromDolibarr($object, $this->langs, $result);
		}

		if ($localId !== null && $localId !== '') {
			$this->svc->recordIdmap('contact', $localId, $object->id, (!empty($req['_device']) ? $req['_device']->id : null));
		}

		return $this->result($this->svc->fetchRaw($this->descriptor, $object->id), $localId);
	}

	/**
	 * {@inheritDoc}
	 */
	public function update($id, array $values, $baseTms, array $req)
	{
		require_once DOL_DOCUMENT_ROOT.'/core/lib/functions2.lib.php';

		$this->svc->requireRight($this->descriptor, 'update');
		$object = $this->svc->fetchVisible($this->descriptor, $id);
		$this->checkConflict($object, $baseTms, $values, (isset($req['params']['baseValues']) && is_array($req['params']['baseValues'])) ? $req['params']['baseValues'] : null);

		if (array_key_exists('lastname', $values) && trim((string) $values['lastname']) === '') {
			throw $this->invalid('lastname', $this->langs->transnoentitiesnoconv('Lastname'));
		}

		$p = $this->prepareValues($values, 'edit', $object);
		$this->checkEmail($p['columns']);

		$object->oldcopy = clone $object;

		foreach ($p['props'] as $prop => $value) {
			$object->$prop = $value;
		}
		if (array_key_exists('fk_soc', $values) || array_key_exists('socid', $p['props'])) {
			$this->applySocid($object, $p, true);
		}
		if (isset($object->status)) {
			$object->statut = (int) $object->status;
		} elseif (isset($object->statut)) {
			$object->status = (int) $object->statut;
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

		$result = $object->delete($object->id);
		if ($result < 0) {
			throw DoliNovaException::fromDolibarr($object, $this->langs, $result);
		}
		return array('id' => (int) $id);
	}

	/**
	 * Map fk_soc / socid: >0 link, null/0/-1 unlink (Contact::update uses -1 for NULL).
	 *
	 * @param Contact $object Contact
	 * @param array   $p      prepareValues result
	 * @param bool    $onUpdate Whether we are in update (allow explicit unlink)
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
		if ($socid === null && !$onUpdate) {
			$object->socid = 0;
			$object->fk_soc = 0;
			return;
		}
		if ($socid === null || $socid === '' || (int) $socid <= 0) {
			$object->socid = $onUpdate ? -1 : 0;
			$object->fk_soc = $onUpdate ? -1 : 0;
			return;
		}
		$this->svc->assertLinkVisible('societe', (int) $socid, 'fk_soc');
		$object->socid = (int) $socid;
		$object->fk_soc = (int) $socid;
	}

	/**
	 * @param array $columns Converted columns
	 * @return void
	 * @throws DoliNovaException
	 */
	protected function checkEmail(array $columns)
	{
		if (!empty($columns['email']) && !isValidEmail($columns['email'])) {
			throw new DoliNovaException('VALIDATION_FAILED', $this->langs->transnoentitiesnoconv('ErrorBadEMail', $columns['email']), 'email', 'ErrorBadEMail');
		}
	}

	/**
	 * @param Contact     $object  Contact
	 * @param string|null $localId Client temporary id
	 * @return array
	 */
	protected function result($object, $localId)
	{
		list($serialized, $readonly) = $this->svc->serializeObject($this->descriptor, $object);
		$out = array(
			'id' => (int) $object->id,
			'ref' => trim($object->lastname.' '.$object->firstname),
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
