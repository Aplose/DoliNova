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
 * \file       class/actions/MetaSchemaAction.class.php
 * \ingroup    dolinova
 * \brief      Action meta.schema (contract 01 §4.3)
 */

dol_include_once('/dolinova/class/doliNovaActionInterface.class.php');
dol_include_once('/dolinova/class/objectservice.class.php');

/**
 * Screen schema of an object: $fields + descriptor + extrafields merged.
 */
class DoliNovaMetaSchemaAction implements DoliNovaActionInterface
{
	/**
	 * {@inheritDoc}
	 */
	public static function name()
	{
		return 'meta.schema';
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
		$svc = new DoliNovaObjectService($db, $user, $langs);
		$descriptor = $svc->requireDescriptor($req);
		$svc->requireRight($descriptor, 'read');

		$context = isset($req['params']['context']) ? (string) $req['params']['context'] : 'card';
		if (!in_array($context, DoliNovaDescriptorManager::$contexts, true)) {
			throw new DoliNovaException('BAD_REQUEST', $langs->transnoentitiesnoconv('DoliNovaErrBadRequest'), 'context');
		}
		if (($context === 'create' && !$svc->descriptors->hasRight($descriptor, 'create')) || ($context === 'edit' && !$svc->descriptors->hasRight($descriptor, 'update'))) {
			throw new DoliNovaException('FORBIDDEN', $langs->transnoentitiesnoconv('DoliNovaErrForbidden'));
		}
		$schema = $svc->descriptors->buildSchema($descriptor['element'], $context);
		if ($schema === null) {
			throw new DoliNovaException('MODULE_DISABLED', $langs->transnoentitiesnoconv('DoliNovaErrModuleDisabled'), 'element');
		}
		return $schema;
	}
}
