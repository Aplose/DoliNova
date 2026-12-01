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
 * \file       class/handlers/societehandler.class.php
 * \ingroup    dolinova
 * \brief      Write handler of the thirdparty (element "societe"). Reproduces the logic of societe/card.php
 *             steps S1-S9, S11, S12 of docs/registre-proxys.md (Dolibarr 24.0.4, block action add/update),
 *             in ONE transaction managed by the gateway.
 */

dol_include_once('/dolinova/class/objecthandler.class.php');

/**
 * Thirdparty handler.
 */
class DoliNovaSocieteHandler extends DoliNovaObjectHandler
{
	/**
	 * {@inheritDoc}
	 */
	public function create(array $values, $localId, array $req)
	{
		global $conf;

		require_once DOL_DOCUMENT_ROOT.'/core/lib/functions2.lib.php';
		$this->langs->load('mails');

		$this->svc->requireRight($this->descriptor, 'create');

		// A creation already applied under another opId (same local id) must not be duplicated
		if ($localId !== null && $localId !== '') {
			$mapped = $this->svc->findMapped('societe', $localId);
			if ($mapped > 0) {
				return $this->result($this->svc->fetchRaw($this->descriptor, $mapped), $localId);
			}
		}

		// S1: the name is mandatory
		if (!isset($values['nom']) || trim((string) $values['nom']) === '') {
			throw $this->invalid('nom', $this->langs->transnoentitiesnoconv('ThirdPartyName'));
		}

		$object = $this->svc->newObject($this->descriptor);
		$p = $this->prepareValues($values, 'create', $object);

		// S5: email format (error) and url format (warning)
		$this->checkEmailUrl($p['columns']);

		// S3: unsubscribe status mandatory when an email is given
		if (isModEnabled('mailing') && getDolGlobalInt('MAILING_CONTACT_DEFAULT_BULK_STATUS') == 2 && !empty($p['columns']['email']) && !array_key_exists('@no_email', $p['virtuals'])) {
			throw $this->invalid('@no_email', $this->langs->transnoentitiesnoconv('No_Email'));
		}

		// Assign properties (property names differ from column names for some fields: see descriptor "property")
		foreach ($p['props'] as $prop => $value) {
			$object->$prop = $value;
		}
		$object->name = isset($p['props']['name']) ? $p['props']['name'] : trim((string) $values['nom']);
		$object->nom = $object->name;
		$object->entity = (int) $conf->entity;
		$object->status = isset($p['props']['status']) ? (int) $p['props']['status'] : 1;
		$object->client = isset($p['props']['client']) ? (int) $p['props']['client'] : 0;
		$object->fournisseur = !empty($p['props']['fournisseur']) ? 1 : 0;
		$object->socialnetworks = isset($p['virtuals']['@socialnetworks']) ? $p['virtuals']['@socialnetworks'] : array();
		$object->particulier = !empty($p['virtuals']['@particulier']) ? 1 : 0;
		if ($object->particulier) {
			// create_individual() builds the contact from these properties
			$object->name_bis = $object->name;
			$object->firstname = '';
		}

		// S6: automatic customer / supplier code (native generation in Societe::create)
		$codeClient = array_key_exists('code_client', $p['columns']) ? trim((string) $p['columns']['code_client']) : 'auto';
		$object->code_client = ($codeClient === '' || $codeClient === '-1') ? 'auto' : $codeClient;
		if (empty($object->client)) {
			$object->code_client = '';
		}
		$codeFourn = !empty($values['code_fournisseur']) ? trim((string) $values['code_fournisseur']) : 'auto';
		$object->code_fournisseur = empty($object->fournisseur) ? '' : $codeFourn;

		// S12: extrafields
		$this->applyExtras($object, $p['extras'], $p['defs']);

		$result = $object->create($this->user);
		if ($result <= 0) {
			throw DoliNovaException::fromDolibarr($object, $this->langs, $result);
		}

		// S3: unsubscribe flag
		if (isModEnabled('mailing') && !empty($object->email) && !empty($p['virtuals']['@no_email'])) {
			if ($object->setNoEmail(1) < 0) {
				throw DoliNovaException::fromDolibarr($object, $this->langs, -1);
			}
		}
		// S7: contact of an individual
		if (!empty($object->particulier)) {
			$res = $object->create_individual($this->user, !empty($p['virtuals']['@no_email']) ? 1 : 0, array());
			if ($res < 0) {
				throw DoliNovaException::fromDolibarr($object, $this->langs, $res);
			}
		}
		// S8: sales representatives
		if (!empty($p['virtuals']['@commercial'])) {
			$res = $object->setSalesRep($this->cleanIds($p['virtuals']['@commercial']), true);
			if ($res < 0) {
				throw DoliNovaException::fromDolibarr($object, $this->langs, $res);
			}
		}
		// S9: categories
		$this->applyCategories($object, $p['virtuals']);

		if ($localId !== null && $localId !== '') {
			$this->svc->recordIdmap('societe', $localId, $object->id, (!empty($req['_device']) ? $req['_device']->id : null));
		}

		return $this->result($this->svc->fetchRaw($this->descriptor, $object->id), $localId);
	}

	/**
	 * {@inheritDoc}
	 */
	public function update($id, array $values, $baseTms, array $req)
	{
		require_once DOL_DOCUMENT_ROOT.'/core/lib/functions2.lib.php';
		$this->langs->load('mails');

		$this->svc->requireRight($this->descriptor, 'update');
		$object = $this->svc->fetchVisible($this->descriptor, $id);
		$this->checkConflict($object, $baseTms, $values, (isset($req['params']['baseValues']) && is_array($req['params']['baseValues'])) ? $req['params']['baseValues'] : null);

		// S1
		if (array_key_exists('nom', $values) && trim((string) $values['nom']) === '') {
			throw $this->invalid('nom', $this->langs->transnoentitiesnoconv('ThirdPartyName'));
		}

		$p = $this->prepareValues($values, 'edit', $object);
		$this->checkEmailUrl($p['columns']);

		// S11: oldcopy is needed by triggers and by the code modification rules
		$object->oldcopy = clone $object;

		// The customer code can only change when the numbering module allows it
		if (array_key_exists('code_client', $p['columns']) && (string) $p['columns']['code_client'] !== (string) $object->code_client && !$object->oldcopy->codeclient_modifiable()) {
			throw new DoliNovaException('VALIDATION_FAILED', $this->langs->transnoentitiesnoconv('ErrorCustomerCodeCantBeModified'), 'code_client', 'ErrorCustomerCodeCantBeModified');
		}

		foreach ($p['props'] as $prop => $value) {
			$object->$prop = $value;
		}
		if (isset($p['props']['name'])) {
			$object->nom = $object->name;
		}
		if (isset($p['props']['status'])) {
			$object->status = (int) $p['props']['status'];
		}
		if (array_key_exists('@socialnetworks', $p['virtuals'])) {
			$object->socialnetworks = $p['virtuals']['@socialnetworks'];
		}
		if (array_key_exists('@no_email', $p['virtuals'])) {
			$object->no_email = !empty($p['virtuals']['@no_email']) ? 1 : 0;
		}

		// Same normalisation as card.php: no code for a thirdparty that is neither customer nor supplier
		if (empty($object->client) && empty($object->oldcopy->code_client)) {
			$object->code_client = '';
		} elseif (!empty($object->client) && empty($object->code_client) && $object->oldcopy->codeclient_modifiable()) {
			$object->code_client = 'auto';
		}
		if (empty($object->fournisseur) && empty($object->oldcopy->code_fournisseur)) {
			$object->code_fournisseur = '';
		}

		// S12: extrafields (inserted by Societe::update)
		$this->applyExtras($object, $p['extras'], $p['defs']);

		$result = $object->update($object->id, $this->user, 1, $object->oldcopy->codeclient_modifiable(), $object->oldcopy->codefournisseur_modifiable(), 'update', getDolGlobalInt('SOCIETE_NO_SYNC_LINKED_MEMBER'));
		if ($result <= 0) {
			throw DoliNovaException::fromDolibarr($object, $this->langs, $result);
		}

		if (array_key_exists('@no_email', $p['virtuals']) && !empty($object->email) && isModEnabled('mailing')) {
			if ($object->setNoEmail($object->no_email) < 0) {
				throw DoliNovaException::fromDolibarr($object, $this->langs, -1);
			}
		}
		// S8: sales representatives are replaced when the field is sent
		if (array_key_exists('@commercial', $p['virtuals'])) {
			$res = $object->setSalesRep($this->cleanIds($p['virtuals']['@commercial']));
			if ($res < 0) {
				throw DoliNovaException::fromDolibarr($object, $this->langs, $res);
			}
		}
		$this->applyCategories($object, $p['virtuals']);

		return $this->result($this->svc->fetchRaw($this->descriptor, $object->id), null);
	}

	/**
	 * {@inheritDoc}
	 */
	public function delete($id, array $req)
	{
		$this->svc->requireRight($this->descriptor, 'delete');
		$object = $this->svc->fetchVisible($this->descriptor, $id);

		// COMPANY_DELETE is raised by Societe::delete(): the DoliNova trigger writes the tombstone in the same transaction
		$result = $object->delete($object->id, $this->user);
		if ($result == 0) {
			throw new DoliNovaException('STATUS_FORBIDS', $this->langs->transnoentitiesnoconv('ErrorRecordHasChildren'), null, 'ErrorRecordHasChildren');
		}
		if ($result < 0) {
			throw DoliNovaException::fromDolibarr($object, $this->langs, $result);
		}
		return array('id' => (int) $id);
	}

	/**
	 * S5: email format is an error, url format only a warning (card.php does not count it as an error).
	 *
	 * @param array $columns Converted column values
	 * @return void
	 * @throws DoliNovaException
	 */
	protected function checkEmailUrl(array $columns)
	{
		if (!empty($columns['email']) && !isValidEmail($columns['email'])) {
			throw new DoliNovaException('VALIDATION_FAILED', $this->langs->transnoentitiesnoconv('ErrorBadEMail', $columns['email']), 'email', 'ErrorBadEMail');
		}
		if (!empty($columns['url']) && !isValidUrl($columns['url'])) {
			setEventMessages($this->langs->transnoentitiesnoconv('ErrorBadUrl', $columns['url']), null, 'warnings');
		}
	}

	/**
	 * S9: customer categories (only when the field is sent and the user may read categories).
	 *
	 * @param Societe $object   Thirdparty
	 * @param array   $virtuals Converted virtual values
	 * @return void
	 * @throws DoliNovaException
	 */
	protected function applyCategories($object, array $virtuals)
	{
		if (!array_key_exists('@categories_customer', $virtuals) || !isModEnabled('categorie') || !$this->user->hasRight('categorie', 'lire')) {
			return;
		}
		$res = $object->setCategories($this->cleanIds($virtuals['@categories_customer']), 'customer');
		if ($res < 0) {
			throw DoliNovaException::fromDolibarr($object, $this->langs, $res);
		}
	}

	/**
	 * @param mixed $ids List of ids
	 * @return int[]
	 */
	protected function cleanIds($ids)
	{
		$out = array();
		foreach ((array) $ids as $id) {
			if ((int) $id > 0) {
				$out[] = (int) $id;
			}
		}
		return array_values(array_unique($out));
	}

	/**
	 * Create / update response.
	 *
	 * @param Societe     $object  Thirdparty (fetched)
	 * @param string|null $localId Client temporary id
	 * @return array
	 */
	protected function result($object, $localId)
	{
		list($serialized, $readonly) = $this->svc->serializeObject($this->descriptor, $object);
		$out = array(
			'id' => (int) $object->id,
			'ref' => (string) $object->name,
			'code_client' => (string) $object->code_client,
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
