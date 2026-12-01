<?php
/* Copyright (C) 2026 Aplose <https://www.aplose.fr>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file       class/userservice.class.php
 * \ingroup    dolinova
 * \brief      Users admin (session): list/CRUD/status/password/groups — wraps User class.
 */

require_once DOL_DOCUMENT_ROOT.'/user/class/user.class.php';
require_once DOL_DOCUMENT_ROOT.'/user/class/usergroup.class.php';
dol_include_once('/dolinova/lib/dolinova.lib.php');
dol_include_once('/dolinova/class/doliNovaException.class.php');

/**
 * User administration for the current entity.
 */
class DoliNovaUserService
{
	/** @var DoliDB */
	public $db;

	/** @var User */
	public $user;

	/** @var Translate */
	public $langs;

	/**
	 * @param DoliDB    $db
	 * @param User      $user
	 * @param Translate $langs
	 */
	public function __construct($db, $user, $langs)
	{
		$this->db = $db;
		$this->user = $user;
		$this->langs = $langs;
		$this->langs->loadLangs(array('main', 'users', 'errors', 'other', 'dolinova@dolinova'));
	}

	/**
	 * @return bool
	 */
	public function canRead()
	{
		return dolinova_is_any_admin($this->user)
			|| $this->user->hasRight('user', 'user', 'lire')
			|| $this->user->hasRight('user', 'user', 'read');
	}

	/**
	 * @return bool
	 */
	public function canWrite()
	{
		return dolinova_is_any_admin($this->user)
			|| $this->user->hasRight('user', 'user', 'creer')
			|| $this->user->hasRight('user', 'user', 'write');
	}

	/**
	 * @return bool
	 */
	public function canDelete()
	{
		return dolinova_is_any_admin($this->user)
			|| $this->user->hasRight('user', 'user', 'supprimer')
			|| $this->user->hasRight('user', 'user', 'delete');
	}

	/**
	 * @param bool $others True when changing another user's password
	 * @return bool
	 */
	public function canSetPassword($others = true)
	{
		if (dolinova_is_any_admin($this->user)) {
			return true;
		}
		if ($others) {
			return $this->user->hasRight('user', 'user', 'password');
		}
		return $this->user->hasRight('user', 'self', 'password')
			|| $this->user->hasRight('user', 'user', 'password');
	}

	/**
	 * @param array{search?:string,page?:int,limit?:int,status?:int|null} $filters
	 * @return array{items:array,total:int,page:int,limit:int}
	 * @throws DoliNovaException
	 */
	public function listUsers(array $filters = array())
	{
		global $conf;

		if (!$this->canRead()) {
			throw new DoliNovaException('FORBIDDEN', $this->langs->transnoentitiesnoconv('DoliNovaErrForbidden'));
		}

		$page = max(0, (int) (isset($filters['page']) ? $filters['page'] : 0));
		$limit = max(1, min(100, (int) (isset($filters['limit']) ? $filters['limit'] : 24)));
		$search = isset($filters['search']) ? trim((string) $filters['search']) : '';
		$status = array_key_exists('status', $filters) ? $filters['status'] : null;

		$entity = (int) $conf->entity;
		// Super-admin sees global users (0) + current entity; entity-admin only their entity.
		if (dolinova_is_super_admin($this->user)) {
			$sqlWhere = " WHERE u.entity IN (0, ".$entity.")";
		} else {
			$sqlWhere = " WHERE u.entity = ".$entity;
		}
		if ($status !== null && $status !== '') {
			$sqlWhere .= " AND u.statut = ".((int) $status);
		}
		if ($search !== '') {
			$s = $this->db->escape($this->db->escapeforlike($search));
			$sqlWhere .= " AND (u.login LIKE '%".$s."%' OR u.lastname LIKE '%".$s."%' OR u.firstname LIKE '%".$s."%' OR u.email LIKE '%".$s."%')";
		}

		$total = 0;
		$res = $this->db->query("SELECT COUNT(*) as c FROM ".$this->db->prefix()."user as u".$sqlWhere);
		if ($res && ($o = $this->db->fetch_object($res))) {
			$total = (int) $o->c;
		}

		$sql = "SELECT u.rowid, u.login, u.lastname, u.firstname, u.email, u.admin, u.statut as status, u.entity, u.gender, u.job";
		$sql .= " FROM ".$this->db->prefix()."user as u";
		$sql .= $sqlWhere;
		$sql .= " ORDER BY u.lastname ASC, u.firstname ASC, u.login ASC";
		$sql .= $this->db->plimit($limit, $page * $limit);

		$items = array();
		$res = $this->db->query($sql);
		if ($res) {
			while ($obj = $this->db->fetch_object($res)) {
				$items[] = $this->serializeListRow($obj);
			}
		}

		return array('items' => $items, 'total' => $total, 'page' => $page, 'limit' => $limit);
	}

	/**
	 * @param int $id
	 * @return array
	 * @throws DoliNovaException
	 */
	public function get($id)
	{
		if (!$this->canRead() && (int) $id !== (int) $this->user->id) {
			throw new DoliNovaException('FORBIDDEN', $this->langs->transnoentitiesnoconv('DoliNovaErrForbidden'));
		}
		$object = $this->fetchUser($id);
		$groups = array();
		$tmp = new UserGroup($this->db);
		$list = $tmp->listGroupsForUser($object->id, false);
		if (is_array($list)) {
			foreach ($list as $gid => $g) {
				$groups[] = array(
					'id' => (int) $gid,
					'label' => is_object($g) ? (string) $g->nom : (string) (isset($g['nom']) ? $g['nom'] : $g),
				);
			}
		}
		$data = $this->serializeUser($object);
		$data['groups'] = $groups;
		return $data;
	}

	/**
	 * @param array $fields
	 * @return array
	 * @throws DoliNovaException
	 */
	public function create(array $fields)
	{
		global $conf;

		if (!$this->canWrite()) {
			throw new DoliNovaException('FORBIDDEN', $this->langs->transnoentitiesnoconv('DoliNovaErrForbidden'));
		}

		$login = isset($fields['login']) ? trim((string) $fields['login']) : '';
		if ($login === '') {
			throw new DoliNovaException('VALIDATION_FAILED', $this->langs->transnoentitiesnoconv('ErrorFieldRequired', $this->langs->transnoentitiesnoconv('Login')), 'login');
		}

		$object = new User($this->db);
		$object->login = $login;
		$object->lastname = isset($fields['lastname']) ? trim((string) $fields['lastname']) : '';
		$object->firstname = isset($fields['firstname']) ? trim((string) $fields['firstname']) : '';
		$object->email = isset($fields['email']) ? trim((string) $fields['email']) : '';
		$object->gender = isset($fields['gender']) ? (string) $fields['gender'] : '';
		$object->job = isset($fields['job']) ? trim((string) $fields['job']) : '';
		$object->admin = !empty($fields['admin']) ? 1 : 0;
		$object->employee = array_key_exists('employee', $fields) ? (!empty($fields['employee']) ? 1 : 0) : 1;
		$object->entity = array_key_exists('entity', $fields) ? (int) $fields['entity'] : (int) $conf->entity;
		if ($object->entity < 0) {
			$object->entity = (int) $conf->entity;
		}
		// Only super-admin may create global (entity 0) users; entity-admin stays on current entity.
		if (!dolinova_is_super_admin($this->user)) {
			$object->entity = (int) $conf->entity;
		}
		// Non-admins cannot grant the admin flag; entity-admin can grant entity-scoped admin only.
		if (!dolinova_is_any_admin($this->user)) {
			$object->admin = 0;
		}

		$result = $object->create($this->user);
		if ($result <= 0) {
			throw new DoliNovaException(
				'VALIDATION_FAILED',
				$object->error ? $object->error : $this->langs->transnoentitiesnoconv('DoliNovaErrDolibarrError'),
				'login',
				$object->error
			);
		}

		return $this->get($object->id);
	}

	/**
	 * @param int   $id
	 * @param array $fields
	 * @return array
	 * @throws DoliNovaException
	 */
	public function update($id, array $fields)
	{
		if (!$this->canWrite() && (int) $id !== (int) $this->user->id) {
			throw new DoliNovaException('FORBIDDEN', $this->langs->transnoentitiesnoconv('DoliNovaErrForbidden'));
		}
		// Self-edit without user.creer: only limited profile fields
		$selfOnly = !$this->canWrite() && (int) $id === (int) $this->user->id;

		$object = $this->fetchUser($id);
		$map = array('login', 'lastname', 'firstname', 'email', 'gender', 'job', 'office_phone', 'user_mobile', 'address', 'zip', 'town', 'note_public', 'note_private');
		foreach ($map as $k) {
			if (array_key_exists($k, $fields)) {
				$object->$k = is_string($fields[$k]) ? trim((string) $fields[$k]) : $fields[$k];
			}
		}
		if (!$selfOnly && array_key_exists('employee', $fields)) {
			$object->employee = !empty($fields['employee']) ? 1 : 0;
		}
		if (!$selfOnly && array_key_exists('admin', $fields) && dolinova_is_any_admin($this->user)) {
			// Entity-admin cannot turn a user into a global super-admin (entity 0).
			if (!empty($fields['admin']) && (int) $object->entity === 0 && !dolinova_is_super_admin($this->user)) {
				throw new DoliNovaException('FORBIDDEN', $this->langs->transnoentitiesnoconv('DoliNovaErrForbidden'), 'admin');
			}
			$object->admin = !empty($fields['admin']) ? 1 : 0;
		}
		// Never accept password here
		$object->pass = null;

		$result = $object->update($this->user);
		if ($result < 0) {
			throw new DoliNovaException(
				'VALIDATION_FAILED',
				$object->error ? $object->error : $this->langs->transnoentitiesnoconv('DoliNovaErrDolibarrError'),
				null,
				$object->error
			);
		}

		return $this->get($object->id);
	}

	/**
	 * @param int $id
	 * @param int $status 0|1
	 * @return array
	 * @throws DoliNovaException
	 */
	public function setStatus($id, $status)
	{
		if (!$this->canWrite()) {
			throw new DoliNovaException('FORBIDDEN', $this->langs->transnoentitiesnoconv('DoliNovaErrForbidden'));
		}
		if ((int) $id === (int) $this->user->id && (int) $status === 0) {
			throw new DoliNovaException('VALIDATION_FAILED', $this->langs->transnoentitiesnoconv('DoliNovaErrUserSelfDisable'), 'status');
		}
		$object = $this->fetchUser($id);
		$result = $object->setstatus((int) $status ? 1 : 0);
		if ($result < 0) {
			throw new DoliNovaException('INTERNAL_ERROR', $object->error ? $object->error : $this->langs->transnoentitiesnoconv('DoliNovaErrInternalError'));
		}
		return $this->get($id);
	}

	/**
	 * @param int $id
	 * @return array{id:int}
	 * @throws DoliNovaException
	 */
	public function delete($id)
	{
		if (!$this->canDelete()) {
			throw new DoliNovaException('FORBIDDEN', $this->langs->transnoentitiesnoconv('DoliNovaErrForbidden'));
		}
		if ((int) $id === (int) $this->user->id) {
			throw new DoliNovaException('VALIDATION_FAILED', $this->langs->transnoentitiesnoconv('DoliNovaErrUserSelfDelete'), 'id');
		}
		$object = $this->fetchUser($id);
		$result = $object->delete($this->user);
		if ($result < 0) {
			throw new DoliNovaException('INTERNAL_ERROR', $object->error ? $object->error : $this->langs->transnoentitiesnoconv('DoliNovaErrInternalError'));
		}
		return array('id' => (int) $id);
	}

	/**
	 * @param int    $id
	 * @param string $password
	 * @return array{id:int,ok:bool}
	 * @throws DoliNovaException
	 */
	public function setPassword($id, $password)
	{
		$others = ((int) $id !== (int) $this->user->id);
		if (!$this->canSetPassword($others)) {
			throw new DoliNovaException('FORBIDDEN', $this->langs->transnoentitiesnoconv('DoliNovaErrForbidden'));
		}
		$password = (string) $password;
		if ($password === '') {
			throw new DoliNovaException('VALIDATION_FAILED', $this->langs->transnoentitiesnoconv('ErrorFieldRequired', $this->langs->transnoentitiesnoconv('Password')), 'password');
		}
		$object = $this->fetchUser($id);
		$result = $object->setPassword($this->user, $password, 0, 0, 0, 0);
		if ($result < 0) {
			throw new DoliNovaException(
				'VALIDATION_FAILED',
				$object->error ? $object->error : $this->langs->transnoentitiesnoconv('DoliNovaErrDolibarrError'),
				'password',
				$object->error
			);
		}
		return array('id' => (int) $id, 'ok' => true);
	}

	/**
	 * Replace group membership for current entity.
	 *
	 * @param int   $id
	 * @param int[] $groupIds
	 * @return array
	 * @throws DoliNovaException
	 */
	public function setGroups($id, array $groupIds)
	{
		global $conf;

		if (!$this->canWrite()) {
			throw new DoliNovaException('FORBIDDEN', $this->langs->transnoentitiesnoconv('DoliNovaErrForbidden'));
		}
		$object = $this->fetchUser($id);
		$entity = (int) $conf->entity;
		$wanted = array();
		foreach ($groupIds as $gid) {
			$gid = (int) $gid;
			if ($gid > 0) {
				$wanted[$gid] = $gid;
			}
		}

		$current = array();
		$tmp = new UserGroup($this->db);
		$list = $tmp->listGroupsForUser($object->id, false);
		if (is_array($list)) {
			foreach ($list as $gid => $g) {
				$current[(int) $gid] = (int) $gid;
			}
		}

		foreach ($current as $gid) {
			if (!isset($wanted[$gid])) {
				$object->RemoveFromGroup($gid, $entity);
			}
		}
		foreach ($wanted as $gid) {
			if (!isset($current[$gid])) {
				$res = $object->SetInGroup($gid, $entity);
				if ($res < 0) {
					throw new DoliNovaException('INTERNAL_ERROR', $object->error ? $object->error : $this->langs->transnoentitiesnoconv('DoliNovaErrInternalError'));
				}
			}
		}

		return $this->get($id);
	}

	/**
	 * @param int $id
	 * @return User
	 * @throws DoliNovaException
	 */
	protected function fetchUser($id)
	{
		global $conf;

		$id = (int) $id;
		if ($id <= 0) {
			throw new DoliNovaException('BAD_REQUEST', $this->langs->transnoentitiesnoconv('DoliNovaErrBadRequest'), 'id');
		}
		$object = new User($this->db);
		$result = $object->fetch($id);
		if ($result <= 0) {
			throw new DoliNovaException('NOT_FOUND', $this->langs->transnoentitiesnoconv('DoliNovaErrNotFound'));
		}
		if (!dolinova_can_admin_user_entity($this->user, (int) $object->entity)
			&& (int) $object->id !== (int) $this->user->id) {
			throw new DoliNovaException('FORBIDDEN', $this->langs->transnoentitiesnoconv('DoliNovaErrForbidden'));
		}
		return $object;
	}

	/**
	 * @param object $obj
	 * @return array
	 */
	protected function serializeListRow($obj)
	{
		$name = trim(((string) $obj->firstname).' '.((string) $obj->lastname));
		return array(
			'id' => (int) $obj->rowid,
			'login' => (string) $obj->login,
			'lastname' => (string) $obj->lastname,
			'firstname' => (string) $obj->firstname,
			'label' => $name !== '' ? $name : (string) $obj->login,
			'email' => (string) $obj->email,
			'admin' => !empty($obj->admin),
			'status' => (int) $obj->status,
			'entity' => (int) $obj->entity,
			'job' => isset($obj->job) ? (string) $obj->job : '',
		);
	}

	/**
	 * @param User $object
	 * @return array
	 */
	protected function serializeUser(User $object)
	{
		$status = isset($object->statut) ? (int) $object->statut : (isset($object->status) ? (int) $object->status : 0);
		$name = trim(((string) $object->firstname).' '.((string) $object->lastname));
		return array(
			'id' => (int) $object->id,
			'login' => (string) $object->login,
			'lastname' => (string) $object->lastname,
			'firstname' => (string) $object->firstname,
			'label' => $name !== '' ? $name : (string) $object->login,
			'email' => (string) $object->email,
			'gender' => (string) $object->gender,
			'job' => (string) $object->job,
			'office_phone' => isset($object->office_phone) ? (string) $object->office_phone : '',
			'user_mobile' => isset($object->user_mobile) ? (string) $object->user_mobile : '',
			'address' => isset($object->address) ? (string) $object->address : '',
			'zip' => isset($object->zip) ? (string) $object->zip : '',
			'town' => isset($object->town) ? (string) $object->town : '',
			'note_public' => isset($object->note_public) ? (string) $object->note_public : '',
			'note_private' => isset($object->note_private) ? (string) $object->note_private : '',
			'admin' => !empty($object->admin),
			'employee' => !empty($object->employee),
			'status' => $status,
			'entity' => (int) $object->entity,
		);
	}
}
