<?php
/* Copyright (C) 2026 Aplose <https://www.aplose.fr>
 *
 * Generic write handler for Lot 4 operational objects (project, ticket, warehouse…).
 */

dol_include_once('/dolinova/class/objecthandler.class.php');

/**
 * Descriptor-driven CRUD when no specialized proxy is required.
 */
class DoliNovaGenericObjectHandler extends DoliNovaObjectHandler
{
	/**
	 * {@inheritDoc}
	 */
	public function create(array $values, $localId, array $req)
	{
		global $conf;

		$this->loadLangs();
		$this->svc->requireRight($this->descriptor, 'create');
		$element = $this->descriptor['element'];

		if ($localId !== null && $localId !== '') {
			$mapped = $this->svc->findMapped($element, $localId);
			if ($mapped > 0) {
				return $this->result($this->svc->fetchRaw($this->descriptor, $mapped), $localId);
			}
		}

		$object = $this->svc->newObject($this->descriptor);
		$p = $this->prepareValues($values, 'create', $object);
		foreach ($p['props'] as $prop => $value) {
			$object->$prop = $value;
		}
		if (property_exists($object, 'entity') || isset($object->fields['entity'])) {
			$object->entity = (int) $conf->entity;
		}
		$this->applySocidAlias($object);
		$this->ensureProvisionalRef($object);
		$this->applyBankAccountDefaults($object, $values);
		$this->applyExtras($object, $p['extras'], $p['defs']);

		$result = $object->create($this->user);
		if ($result <= 0) {
			throw DoliNovaException::fromDolibarr($object, $this->langs, $result);
		}
		$this->finalizeRefAfterCreate($object);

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
		$this->loadLangs();
		$this->svc->requireRight($this->descriptor, 'update');
		$object = $this->svc->fetchVisible($this->descriptor, $id);
		$this->checkConflict(
			$object,
			$baseTms,
			$values,
			(isset($req['params']['baseValues']) && is_array($req['params']['baseValues'])) ? $req['params']['baseValues'] : null
		);

		$p = $this->prepareValues($values, 'edit', $object);
		$object->oldcopy = clone $object;
		foreach ($p['props'] as $prop => $value) {
			$object->$prop = $value;
		}
		$this->applySocidAlias($object);
		$this->applyExtras($object, $p['extras'], $p['defs']);

		$result = $this->callUpdate($object);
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
	 * @return int
	 */
	protected function callUpdate($object)
	{
		$ref = new ReflectionMethod($object, 'update');
		$params = $ref->getParameters();
		if (!empty($params) && $params[0]->getName() === 'id') {
			return (int) $object->update($object->id, $this->user);
		}
		return (int) $object->update($this->user);
	}

	/**
	 * Map fk_soc → socid when the object expects socid.
	 *
	 * @param CommonObject $object Object
	 * @return void
	 */
	protected function applySocidAlias($object)
	{
		if (isset($object->fk_soc) && (int) $object->fk_soc > 0) {
			$this->svc->assertLinkVisible('societe', (int) $object->fk_soc, 'fk_soc');
			if (empty($object->socid)) {
				$object->socid = (int) $object->fk_soc;
			}
		}
	}

	/**
	 * Make provisional refs unique before INSERT (ticket rejects empty; '(PROV)' alone collides).
	 *
	 * @param CommonObject $object Object
	 * @return void
	 */
	protected function ensureProvisionalRef($object)
	{
		if (!property_exists($object, 'ref') && !isset($object->ref)) {
			return;
		}
		$ref = isset($object->ref) ? trim((string) $object->ref) : '';
		if ($ref !== '' && $ref !== '(PROV)') {
			return;
		}
		if (method_exists($object, 'getDefaultRef')) {
			$object->ref = $object->getDefaultRef();
			return;
		}
		$object->ref = '(PROV'.dol_print_date(dol_now(), '%Y%m%d%H%M%S').substr((string) mt_rand(100, 999), -3).')';
	}

	/**
	 * Replace provisional ref with the module numbering mask when available.
	 *
	 * @param CommonObject $object Object just created
	 * @return void
	 */
	protected function finalizeRefAfterCreate($object)
	{
		if (!method_exists($object, 'getNextNumRef') || empty($object->id)) {
			return;
		}
		$ref = isset($object->ref) ? (string) $object->ref : '';
		if ($ref !== '' && !preg_match('/^\(PROV/i', $ref)) {
			return;
		}
		// Only auto-renumber when getNextNumRef() can be called with no required args
		// (ticket uses getDefaultRef before create; contrat/fichinter need a thirdparty).
		try {
			$gm = new ReflectionMethod($object, 'getNextNumRef');
			$required = 0;
			foreach ($gm->getParameters() as $param) {
				if (!$param->isOptional()) {
					$required++;
				}
			}
			if ($required > 0) {
				return;
			}
			$next = $object->getNextNumRef();
		} catch (Throwable $e) {
			return;
		}
		if (empty($next) || !is_string($next) || $next === $ref) {
			return;
		}
		$object->ref = $next;
		if (!method_exists($object, 'update')) {
			return;
		}
		$refm = new ReflectionMethod($object, 'update');
		$params = $refm->getParameters();
		if (!empty($params) && $params[0]->getName() === 'id') {
			$object->update($object->id, $this->user);
		} else {
			$object->update($this->user);
		}
	}

	/**
	 * Account::create expects country + initial balance date even when they are absent from the
	 * descriptor create field set (legacy Account::$fields quirks).
	 *
	 * @param CommonObject         $object Object
	 * @param array<string,mixed>  $values Client values
	 * @return void
	 */
	protected function applyBankAccountDefaults($object, array $values)
	{
		if (($this->descriptor['element'] ?? '') !== 'bank_account') {
			return;
		}
		if (empty($object->date_solde)) {
			$object->date_solde = !empty($values['date_solde']) ? $values['date_solde'] : dol_now();
			if (is_string($object->date_solde) && !is_numeric($object->date_solde)) {
				$object->date_solde = dol_stringtotime($object->date_solde);
			}
		}
		if (empty($object->courant) && $object->courant !== '0' && $object->courant !== 0) {
			$object->courant = isset($values['courant']) ? (int) $values['courant'] : 1;
		}
		$countryId = 0;
		if (!empty($values['fk_pays'])) {
			$countryId = (int) $values['fk_pays'];
		} elseif (!empty($values['country_id'])) {
			$countryId = (int) $values['country_id'];
		} elseif (!empty($GLOBALS['mysoc']->country_id)) {
			$countryId = (int) $GLOBALS['mysoc']->country_id;
		}
		if ($countryId > 0) {
			$object->fk_pays = $countryId;
			$object->country_id = $countryId;
		}
		if (empty($object->currency_code)) {
			$object->currency_code = !empty($GLOBALS['conf']->currency) ? $GLOBALS['conf']->currency : 'EUR';
		}
	}

	/**
	 * @return void
	 */
	protected function loadLangs()
	{
		$extra = isset($this->descriptor['langs']) && is_array($this->descriptor['langs']) ? $this->descriptor['langs'] : array();
		$this->langs->loadLangs(array_merge(array('errors', 'main', 'other'), $extra));
	}

	/**
	 * @param CommonObject $object  Object
	 * @param string|null  $localId Temp id
	 * @return array
	 */
	protected function result($object, $localId)
	{
		list($serialized, $readonly) = $this->svc->serializeObject($this->descriptor, $object);
		$out = array(
			'id' => (int) $object->id,
			'ref' => isset($object->ref) ? (string) $object->ref : (string) $object->id,
			'tms' => isset($serialized['tms']) ? $serialized['tms'] : null,
			'object' => $serialized,
			'readonly' => $readonly,
		);
		if ($localId !== null && $localId !== '') {
			$out['localId'] = $localId;
		}
		return $out;
	}
}
