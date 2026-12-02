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
 * \file       class/actions/MetaDictAction.class.php
 * \ingroup    dolinova
 * \brief      Action meta.dict — search dictionaries / categories / users for form links.
 */

dol_include_once('/dolinova/class/doliNovaActionInterface.class.php');
dol_include_once('/dolinova/class/dictservice.class.php');

/**
 * Lightweight dictionary / link search (no CommonObject descriptor required).
 */
class DoliNovaMetaDictAction implements DoliNovaActionInterface
{
	/**
	 * {@inheritDoc}
	 */
	public static function name()
	{
		return 'meta.dict';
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
		$params = isset($req['params']) && is_array($req['params']) ? $req['params'] : array();
		$dict = '';
		if (isset($params['dict']) && is_string($params['dict'])) {
			$dict = $params['dict'];
		} elseif (isset($params['linkElement']) && is_string($params['linkElement'])) {
			$dict = $params['linkElement'];
		}
		$dict = preg_replace('/[^a-z0-9_]/', '', strtolower($dict));
		if ($dict === '' || !DoliNovaDictService::isDictLink($dict)) {
			throw new DoliNovaException('BAD_REQUEST', $langs->transnoentitiesnoconv('DoliNovaErrBadRequest'), 'dict');
		}
		$search = isset($params['search']) && is_string($params['search']) ? $params['search'] : '';
		$limit = isset($params['limit']) && is_numeric($params['limit']) ? (int) $params['limit'] : 30;
		$linkFilter = null;
		if (isset($params['linkFilter']) && is_string($params['linkFilter']) && $params['linkFilter'] !== '') {
			$linkFilter = preg_replace('/[^a-z0-9_]/', '', strtolower($params['linkFilter']));
		} elseif (isset($params['categoryType']) && is_string($params['categoryType'])) {
			$linkFilter = preg_replace('/[^a-z0-9_]/', '', strtolower($params['categoryType']));
		}

		$svc = new DoliNovaDictService($db, $user, $langs);
		return $svc->search($dict, $search, $limit, $linkFilter);
	}
}
