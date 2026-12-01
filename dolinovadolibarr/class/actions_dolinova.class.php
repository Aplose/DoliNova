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
 * \file       class/actions_dolinova.class.php
 * \ingroup    dolinova
 * \brief      Hook class of DoliNova.
 *
 * Contexts: main, login, dolinovagateway.
 * Legacy page map also uses module_parts['js'] (ADR-0005). Home redirect (MOD-20) uses
 * addHtmlHeader + MAIN_LANDING_PAGE when DOLINOVA_DEFAULT_UI is on.
 */

/**
 * Hook class of DoliNova.
 */
class ActionsDolinova
{
	/** @var DoliDB */
	public $db;

	/** @var string */
	public $error = '';

	/** @var string[] */
	public $errors = array();

	/** @var array */
	public $results = array();

	/** @var string|null */
	public $resprints;

	/**
	 * @param DoliDB $db Database handler
	 */
	public function __construct($db)
	{
		$this->db = $db;
	}

	/**
	 * Redirect Dolibarr home to DoliNova before any HTML (MOD-20).
	 * Runs at the start of llxHeader (headers still free). The dolinova.legacy right
	 * does not skip this: DEFAULT_UI always lands on DoliNova; legacy only keeps
	 * voluntary access to classic object pages (see JS redirect).
	 *
	 * @param array       $parameters Hook parameters
	 * @param object|null $object    Unused
	 * @param string      $action    Unused
	 * @param HookManager $hookmanager Hook manager
	 * @return int 0
	 */
	public function llxHeader($parameters, &$object, &$action, $hookmanager)
	{
		global $user;

		if (empty($user->id) || !isModEnabled('dolinova') || !getDolGlobalInt('DOLINOVA_DEFAULT_UI')) {
			return 0;
		}
		if (!$user->hasRight('dolinova', 'use')) {
			return 0;
		}
		$script = isset($_SERVER['SCRIPT_NAME']) ? (string) $_SERVER['SCRIPT_NAME'] : '';
		$uri = isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '';
		$path = parse_url($uri, PHP_URL_PATH);
		$path = is_string($path) ? $path : $script;
		$root = defined('DOL_URL_ROOT') ? rtrim((string) DOL_URL_ROOT, '/') : '';
		$isHome = ($path === $root.'/' || $path === $root.'/index.php' || $path === $root
			|| (($path === '' || $path === '/') && preg_match('#/index\.php$#', $script)));
		if (!$isHome) {
			return 0;
		}
		if (strpos($script, '/dolinova/') !== false || strpos($path, '/dolinova/') !== false) {
			return 0;
		}
		if (!empty($_GET['dol_openinpopup']) || GETPOST('optioncss', 'aZ09') === 'print') {
			return 0;
		}
		$target = dol_buildpath('/dolinova/index.php', 1).'#/home';
		if (!headers_sent()) {
			header('Location: '.$target);
		}
		exit;
	}
}
