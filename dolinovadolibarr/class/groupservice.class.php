<?php
/* Copyright (C) 2026 Aplose <https://www.aplose.fr>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file       class/groupservice.class.php
 * \ingroup    dolinova
 * \brief      User groups admin (session) — wraps UserGroup.
 */

require_once DOL_DOCUMENT_ROOT.'/user/class/user.class.php';
require_once DOL_DOCUMENT_ROOT.'/user/class/usergroup.class.php';
dol_include_once('/dolinova/lib/dolinova.lib.php');
dol_include_once('/dolinova/class/doliNovaException.class.php');

/**
 * Group administration for the current entity.
 */
class DoliNovaGroupService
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
		$this->langs->loadLangs(array('main', 'users', 'errors', 'dolinova@dolinova'));
	}

	/**
	 * @return bool
	 */
	public function canRead()
	{
		if (dolinova_is_any_admin($this->user)) {
			return true;
		}
		if (getDolGlobalString('MAIN_USE_ADVANCED_PERMS')) {
			return $this->user->hasRight('user', 'group_advance', 'read');
		}
		return $this->user->hasRight('user', 'user', 'lire')
			|| $this->user->hasRight('user', 'user', 'read');
	}

	/**
	 * @return bool
	 */
	public function canWrite()
	{
		if (dolinova_is_any_admin($this->user)) {
			return true;
		}
		if (getDolGlobalString('MAIN_USE_ADVANCED_PERMS')) {
			return $this->user->hasRight('user', 'group_advance', 'write');
		}
		return $this->user->hasRight('user', 'user', 'creer')
			|| $this->user->hasRight('user', 'user', 'write');
	}

	/**
	 * @return bool
	 */
	public function canDelete()
	{
		if (dolinova_is_any_admin($this->user)) {
			return true;
		}
		if (getDolGlobalString('MAIN_USE_ADVANCED_PERMS')) {
			return $this->user->hasRight('user', 'group_advance', 'delete');
		}
		return $this->canWrite();
	}

	/**
	 * @param array{search?:string} $filters
	 * @return array{items:array}
	 * @throws DoliNovaException
	 */
	public function listGroups(array $filters = array())
	{
		global $conf;

		if (!$this->canRead()) {
			throw new DoliNovaException('FORBIDDEN', $this->langs->transnoentitiesnoconv('DoliNovaErrForbidden'));
		}

		$search = isset($filters['search']) ? trim((string) $filters['search']) : '';
		$entity = (int) $conf->entity;

		$sql = "SELECT g.rowid, g.nom as label, g.note as note, g.entity";
		$sql .= " FROM ".$this->db->prefix()."usergroup as g";
		if (dolinova_is_super_admin($this->user)) {
			$sql .= " WHERE g.entity IN (0, ".$entity.")";
		} else {
			$sql .= " WHERE g.entity = ".$entity;
		}
		if ($search !== '') {
			$s = $this->db->escape($this->db->escapeforlike($search));
			$sql .= " AND (g.nom LIKE '%".$s."%' OR g.note LIKE '%".$s."%')";
		}
		$sql .= " ORDER BY g.nom ASC";

		$items = array();
		$res = $this->db->query($sql);
		if ($res) {
			while ($obj = $this->db->fetch_object($res)) {
				$items[] = array(
					'id' => (int) $obj->rowid,
					'label' => (string) $obj->label,
					'note' => (string) $obj->note,
					'entity' => (int) $obj->entity,
					'memberCount' => $this->countMembers((int) $obj->rowid),
				);
			}
		}
		return array('items' => $items);
	}

	/**
	 * @param int $id
	 * @return array
	 * @throws DoliNovaException
	 */
	public function get($id)
	{
		if (!$this->canRead()) {
			throw new DoliNovaException('FORBIDDEN', $this->langs->transnoentitiesnoconv('DoliNovaErrForbidden'));
		}
		$group = $this->fetchGroup($id);
		return array(
			'id' => (int) $group->id,
			'label' => (string) $group->nom,
			'note' => (string) $group->note,
			'entity' => (int) $group->entity,
			'members' => $this->listMembers($id),
		);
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
		$label = isset($fields['label']) ? trim((string) $fields['label']) : (isset($fields['nom']) ? trim((string) $fields['nom']) : '');
		if ($label === '') {
			throw new DoliNovaException('VALIDATION_FAILED', $this->langs->transnoentitiesnoconv('ErrorFieldRequired', $this->langs->transnoentitiesnoconv('Label')), 'label');
		}
		$group = new UserGroup($this->db);
		$group->nom = $label;
		$group->note = isset($fields['note']) ? (string) $fields['note'] : '';
		$group->entity = (int) $conf->entity;
		$result = $group->create($this->user);
		if ($result <= 0) {
			throw new DoliNovaException(
				'VALIDATION_FAILED',
				$group->error ? $group->error : $this->langs->transnoentitiesnoconv('DoliNovaErrDolibarrError'),
				'label',
				$group->error
			);
		}
		return $this->get($group->id);
	}

	/**
	 * @param int   $id
	 * @param array $fields
	 * @return array
	 * @throws DoliNovaException
	 */
	public function update($id, array $fields)
	{
		if (!$this->canWrite()) {
			throw new DoliNovaException('FORBIDDEN', $this->langs->transnoentitiesnoconv('DoliNovaErrForbidden'));
		}
		$group = $this->fetchGroup($id);
		if (array_key_exists('label', $fields) || array_key_exists('nom', $fields)) {
			$label = array_key_exists('label', $fields) ? trim((string) $fields['label']) : trim((string) $fields['nom']);
			if ($label === '') {
				throw new DoliNovaException('VALIDATION_FAILED', $this->langs->transnoentitiesnoconv('ErrorFieldRequired', $this->langs->transnoentitiesnoconv('Label')), 'label');
			}
			$group->nom = $label;
		}
		if (array_key_exists('note', $fields)) {
			$group->note = (string) $fields['note'];
		}
		$result = $group->update($this->user);
		if ($result < 0) {
			throw new DoliNovaException(
				'VALIDATION_FAILED',
				$group->error ? $group->error : $this->langs->transnoentitiesnoconv('DoliNovaErrDolibarrError'),
				null,
				$group->error
			);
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
		$group = $this->fetchGroup($id);
		$result = $group->delete($this->user);
		if ($result < 0) {
			throw new DoliNovaException('INTERNAL_ERROR', $group->error ? $group->error : $this->langs->transnoentitiesnoconv('DoliNovaErrInternalError'));
		}
		return array('id' => (int) $id);
	}

	/**
	 * @param int $id
	 * @return array
	 * @throws DoliNovaException
	 */
	public function listMembers($id)
	{
		global $conf;

		if (!$this->canRead()) {
			throw new DoliNovaException('FORBIDDEN', $this->langs->transnoentitiesnoconv('DoliNovaErrForbidden'));
		}
		$this->fetchGroup($id);
		$entity = (int) $conf->entity;
		$sql = "SELECT u.rowid, u.login, u.lastname, u.firstname, u.email, u.statut as status, u.admin";
		$sql .= " FROM ".$this->db->prefix()."user as u";
		$sql .= " INNER JOIN ".$this->db->prefix()."usergroup_user as gu ON gu.fk_user = u.rowid";
		$sql .= " WHERE gu.fk_usergroup = ".((int) $id);
		$sql .= " AND gu.entity = ".$entity;
		$sql .= " ORDER BY u.lastname ASC, u.firstname ASC";

		$out = array();
		$res = $this->db->query($sql);
		if ($res) {
			while ($obj = $this->db->fetch_object($res)) {
				$name = trim(((string) $obj->firstname).' '.((string) $obj->lastname));
				$out[] = array(
					'id' => (int) $obj->rowid,
					'login' => (string) $obj->login,
					'label' => $name !== '' ? $name : (string) $obj->login,
					'email' => (string) $obj->email,
					'status' => (int) $obj->status,
					'admin' => !empty($obj->admin),
				);
			}
		}
		return $out;
	}

	/**
	 * Replace members of the group for the current entity.
	 *
	 * @param int   $id
	 * @param int[] $userIds
	 * @return array
	 * @throws DoliNovaException
	 */
	public function setMembers($id, array $userIds)
	{
		global $conf;

		if (!$this->canWrite()) {
			throw new DoliNovaException('FORBIDDEN', $this->langs->transnoentitiesnoconv('DoliNovaErrForbidden'));
		}
		$this->fetchGroup($id);
		$entity = (int) $conf->entity;
		$wanted = array();
		foreach ($userIds as $uid) {
			$uid = (int) $uid;
			if ($uid > 0) {
				$wanted[$uid] = $uid;
			}
		}

		$current = array();
		foreach ($this->listMembers($id) as $m) {
			$current[(int) $m['id']] = (int) $m['id'];
		}

		foreach ($current as $uid) {
			if (!isset($wanted[$uid])) {
				$u = new User($this->db);
				if ($u->fetch($uid) > 0) {
					$u->RemoveFromGroup($id, $entity);
				}
			}
		}
		foreach ($wanted as $uid) {
			if (!isset($current[$uid])) {
				$u = new User($this->db);
				if ($u->fetch($uid) <= 0) {
					throw new DoliNovaException('NOT_FOUND', $this->langs->transnoentitiesnoconv('DoliNovaErrNotFound'), 'userId');
				}
				$res = $u->SetInGroup($id, $entity);
				if ($res < 0) {
					throw new DoliNovaException('INTERNAL_ERROR', $u->error ? $u->error : $this->langs->transnoentitiesnoconv('DoliNovaErrInternalError'));
				}
			}
		}

		return $this->get($id);
	}

	/**
	 * @param int $id
	 * @return UserGroup
	 * @throws DoliNovaException
	 */
	protected function fetchGroup($id)
	{
		global $conf;

		$id = (int) $id;
		if ($id <= 0) {
			throw new DoliNovaException('BAD_REQUEST', $this->langs->transnoentitiesnoconv('DoliNovaErrBadRequest'), 'id');
		}
		$group = new UserGroup($this->db);
		$result = $group->fetch($id);
		if ($result <= 0) {
			throw new DoliNovaException('NOT_FOUND', $this->langs->transnoentitiesnoconv('DoliNovaErrNotFound'));
		}
		$ge = (int) $group->entity;
		if (dolinova_is_super_admin($this->user)) {
			return $group;
		}
		if ($ge !== (int) $conf->entity) {
			throw new DoliNovaException('FORBIDDEN', $this->langs->transnoentitiesnoconv('DoliNovaErrForbidden'));
		}
		return $group;
	}

	/**
	 * @param int $groupId
	 * @return int
	 */
	protected function countMembers($groupId)
	{
		global $conf;
		$sql = "SELECT COUNT(*) as c FROM ".$this->db->prefix()."usergroup_user";
		$sql .= " WHERE fk_usergroup = ".((int) $groupId)." AND entity = ".((int) $conf->entity);
		$res = $this->db->query($sql);
		if ($res && ($o = $this->db->fetch_object($res))) {
			return (int) $o->c;
		}
		return 0;
	}
}
