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
 * \file       class/actions/SessionWhoamiAction.class.php
 * \ingroup    dolinova
 * \brief      Action session.whoami (contract 01 §4.1)
 */

dol_include_once('/dolinova/class/doliNovaActionInterface.class.php');
dol_include_once('/dolinova/class/gateway.class.php');
dol_include_once('/dolinova/class/descriptormanager.class.php');
dol_include_once('/dolinova/class/entityservice.class.php');
dol_include_once('/dolinova/class/userservice.class.php');
dol_include_once('/dolinova/class/groupservice.class.php');
dol_include_once('/dolinova/class/permsservice.class.php');

/**
 * Identity of the caller, rights on the exposed objects and CSRF token (session mode).
 */
class DoliNovaSessionWhoamiAction implements DoliNovaActionInterface
{
	/**
	 * {@inheritDoc}
	 */
	public static function name()
	{
		return 'session.whoami';
	}

	/**
	 * {@inheritDoc}
	 */
	public static function isWrite()
	{
		return false;
	}

	/**
	 * {@inheritDoc}
	 */
	public static function modes()
	{
		return array('session', 'device');
	}

	/**
	 * {@inheritDoc}
	 */
	public function execute(DoliDB $db, User $user, Translate $langs, array $req)
	{
		global $conf, $mysoc;

		$dm = new DoliNovaDescriptorManager($db, $user, $langs);

		// Rights: Dolibarr nested paths + per-element aliases (lire/creer/supprimer) for the PWA
		$rights = array();
		foreach ($dm->listElements() as $element) {
			$descriptor = $dm->load($element);
			if ($descriptor === null || (!empty($descriptor['module']) && !isModEnabled($descriptor['module']))) {
				continue;
			}
			foreach ($descriptor['rights'] as $path) {
				$this->setNested($rights, $path, dolinova_compat()->hasRight($user, $path));
			}
			$rights[$element] = array(
				'lire' => !empty($descriptor['rights']['read']) && dolinova_compat()->hasRight($user, $descriptor['rights']['read']),
				'creer' => !empty($descriptor['rights']['create']) && dolinova_compat()->hasRight($user, $descriptor['rights']['create']),
				'supprimer' => !empty($descriptor['rights']['delete']) && dolinova_compat()->hasRight($user, $descriptor['rights']['delete']),
			);
		}
		$this->setNested($rights, array('dolinova', 'use'), (bool) $user->hasRight('dolinova', 'use'));
		$this->setNested($rights, array('dolinova', 'device', 'pair'), (bool) $user->hasRight('dolinova', 'device', 'pair'));
		$this->setNested($rights, array('dolinova', 'device', 'manage'), (bool) $user->hasRight('dolinova', 'device', 'manage'));
		$this->setNested($rights, array('dolinova', 'legacy'), (bool) $user->hasRight('dolinova', 'legacy'));
		$this->setNested($rights, array('dolinova', 'admin'), (bool) $user->hasRight('dolinova', 'admin'));

		$mode = isset($req['_mode']) ? $req['_mode'] : 'session';
		$device = null;
		if ($mode === 'device' && !empty($req['_device'])) {
			$device = array(
				'deviceId' => (string) $req['_device']->device_uid,
				'label' => (string) $req['_device']->label,
				'platform' => (string) $req['_device']->platform,
				'wipe' => !empty($req['_device']->wipe_pending),
			);
		}

		$entitySvc = new DoliNovaEntityService($db, $user, $langs);
		$entities = array();
		try {
			// Read-only SELECT — migrate/seed only in modDoliNova::init() (N4).
			$entities = $entitySvc->listEntities(true);
		} catch (Exception $e) {
			$entities = array();
		}

		$userSvc = new DoliNovaUserService($db, $user, $langs);
		$groupSvc = new DoliNovaGroupService($db, $user, $langs);
		$permsSvc = new DoliNovaPermsService($db, $user, $langs);

		return array(
			'user' => array(
				'id' => (int) $user->id,
				'login' => (string) $user->login,
				'firstname' => (string) $user->firstname,
				'lastname' => (string) $user->lastname,
				'admin' => !empty($user->admin),
				'entity' => (int) $user->entity,
				'lang' => !empty($user->lang) ? (string) $user->lang : (string) $langs->defaultlang,
			),
			'entity' => array(
				'id' => (int) $conf->entity,
				'label' => getDolGlobalString('MAIN_INFO_SOCIETE_NOM'),
				'currency' => !empty($conf->currency) ? (string) $conf->currency : '',
				'country' => (is_object($mysoc) && !empty($mysoc->country_code)) ? (string) $mysoc->country_code : '',
			),
			'entities' => $entities,
			'superAdmin' => dolinova_is_super_admin($user),
			'entityAdmin' => dolinova_is_entity_admin($user),
			'canManageEntities' => $entitySvc->isSuperAdmin() && !isModEnabled('multicompany'),
			'canImportEntities' => $entitySvc->isSuperAdmin(),
			'canManageModules' => dolinova_is_any_admin($user),
			'canManageUsers' => $userSvc->canRead(),
			'canManageGroups' => $groupSvc->canRead(),
			'canUseClassic' => !empty($user->admin) || $user->hasRight('dolinova', 'legacy'),
			'advancedPermsEnabled' => $permsSvc->advancedEnabled(),
			'rights' => $rights,
			'csrfToken' => ($mode === 'session') ? DoliNovaGateway::sessionCsrfToken() : null,
			'mode' => $mode,
			'device' => $device,
		);
	}

	/**
	 * @param array    $tree  Rights tree
	 * @param string[] $path  Path (ex: societe, client, voir)
	 * @param bool     $value Value
	 * @return void
	 */
	protected function setNested(array &$tree, array $path, $value)
	{
		$node = &$tree;
		$last = count($path) - 1;
		foreach ($path as $i => $part) {
			if ($i === $last) {
				$node[$part] = (bool) $value;
			} else {
				if (!isset($node[$part]) || !is_array($node[$part])) {
					$node[$part] = array();
				}
				$node = &$node[$part];
			}
		}
	}
}
