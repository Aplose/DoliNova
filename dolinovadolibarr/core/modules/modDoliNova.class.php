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
 * \defgroup   dolinova     Module DoliNova
 * \brief      DoliNova module descriptor.
 *
 * \file       core/modules/modDoliNova.class.php
 * \ingroup    dolinova
 * \brief      Description and activation file for module DoliNova
 */
include_once DOL_DOCUMENT_ROOT.'/core/modules/DolibarrModules.class.php';

/**
 * Description and activation class for module DoliNova
 */
class modDoliNova extends DolibarrModules
{
	/**
	 * Constructor. Define names, constants, directories, boxes, permissions
	 *
	 * @param DoliDB $db Database handler
	 */
	public function __construct($db)
	{
		global $conf;

		$this->db = $db;

		// Identity
		$this->numero = 109100;
		$this->rights_class = 'dolinova';
		$this->family = 'interface';
		$this->module_position = '90';
		$this->name = preg_replace('/^mod/i', '', get_class($this));
		$this->description = 'DoliNovaDescription';
		$this->descriptionlong = 'DoliNovaDescription';
		$this->editor_name = 'Aplose';
		$this->editor_url = 'https://www.aplose.fr';
		$this->version = '1.4.13';
		$this->const_name = 'MAIN_MODULE_'.strtoupper($this->name);
		$this->picto = 'dolinova@dolinova';

		// Module parts
		$this->module_parts = array(
			'triggers' => 1,
			'login' => 0,
			'substitutions' => 0,
			'menus' => 0,
			'tpl' => 0,
			'barcode' => 0,
			'models' => 0,
			'printing' => 0,
			'theme' => 0,
			'css' => array(),
			// Legacy page redirection (MOD-21): see docs/adr/0005-redirection-legacy-via-js.md
			'js' => array('/dolinova/js/dolinova-redirect.js.php'),
			'hooks' => array(
				'data' => array('main', 'login', 'index', 'dolinovagateway'),
				'entity' => '0',
			),
			'moduleforexternal' => 0,
		);

		$this->dirs = array('/dolinova/temp');
		$this->config_page_url = array('setup.php@dolinova');
		$this->hidden = false;
		$this->depends = array();
		$this->requiredby = array();
		$this->conflictwith = array();
		$this->langfiles = array('dolinova@dolinova');
		$this->phpmin = array(7, 4);
		$this->need_dolibarr_version = array(24, 0);
		$this->need_javascript_ajax = 0;
		$this->warnings_activation = array();
		$this->warnings_activation_ext = array();

		if (!isModEnabled('dolinova')) {
			$conf->dolinova = new stdClass();
			$conf->dolinova->enabled = 0;
		}

		// Constants: array(name, type, value, description, visible, entity, deleteonunactive)
		$this->const = array(
			0 => array('DOLINOVA_DEFAULT_UI', 'yesno', '1', 'DoliNova interface by default', 0, 'current', 0),
			1 => array('DOLINOVA_REDIRECT_LEGACY', 'yesno', '1', 'Redirect classic pages to DoliNova', 0, 'current', 0),
			2 => array('DOLINOVA_INVITE_VALIDITY_DAYS', 'chaine', '7', 'Pairing invitation validity in days', 0, 'current', 0),
			3 => array('DOLINOVA_DEVICE_INACTIVITY_DAYS', 'chaine', '90', 'Revoke inactive devices after N days', 0, 'current', 0),
			4 => array('DOLINOVA_PAIRING_MAX_ATTEMPTS', 'chaine', '10', 'Max failed pairing attempts per IP and window', 0, 'current', 0),
			5 => array('DOLINOVA_PAIRING_ATTEMPT_WINDOW', 'chaine', '900', 'Pairing attempts counting window in seconds', 0, 'current', 0),
			6 => array('DOLINOVA_OPLOG_RETENTION_DAYS', 'chaine', '90', 'Idempotency journal retention in days', 0, 'current', 0),
			7 => array('DOLINOVA_TOMBSTONE_RETENTION_DAYS', 'chaine', '180', 'Deletion journal retention in days', 0, 'current', 0),
			8 => array('DOLINOVA_DEVICE_MODE_GROUPS', 'chaine', '', 'User group ids allowed to pair devices (empty = all)', 0, 'current', 0),
			9 => array('DOLINOVA_IA_ENABLED', 'yesno', '0', 'Enable AI features in DoliNova', 0, 'current', 0),
			10 => array('DOLINOVA_IA_MODEL', 'chaine', 'mistral-small-latest', 'Default Mistral model', 0, 'current', 0),
			11 => array('DOLINOVA_DEMO_SEED_ALLOWED', 'yesno', '0', 'Allow demo seed/purge from Paramétrage (off by default)', 0, 'current', 0),
		);

		$this->boxes = array();
		$this->dictionaries = array();
		$this->tabs = array();

		// Scheduled jobs
		$this->cronjobs = array(
			0 => array(
				'label' => 'DoliNovaCronPurge',
				'jobtype' => 'method',
				'class' => '/dolinova/class/maintenance.class.php',
				'objectname' => 'DoliNovaMaintenance',
				'method' => 'purge',
				'parameters' => '',
				'comment' => 'Purge idempotency journal and deletion journal',
				'frequency' => 1,
				'unitfrequency' => 86400,
				'status' => 1,
				'test' => 'isModEnabled("dolinova")',
				'priority' => 50,
			),
			1 => array(
				'label' => 'DoliNovaCronDevices',
				'jobtype' => 'method',
				'class' => '/dolinova/class/maintenance.class.php',
				'objectname' => 'DoliNovaMaintenance',
				'method' => 'devices',
				'parameters' => '',
				'comment' => 'Revoke inactive devices and purge expired invitations',
				'frequency' => 1,
				'unitfrequency' => 86400,
				'status' => 1,
				'test' => 'isModEnabled("dolinova")',
				'priority' => 50,
			),
		);

		// Permissions: $this->rights[$r] = array(id, label, type(unused), default, perm, subperm)
		$this->rights = array();
		$r = 0;
		$this->rights[$r][0] = $this->numero.'01';
		$this->rights[$r][1] = 'DoliNovaRightUse';
		$this->rights[$r][3] = 1;
		$this->rights[$r][4] = 'use';
		$this->rights[$r][5] = '';
		$r++;
		$this->rights[$r][0] = $this->numero.'02';
		$this->rights[$r][1] = 'DoliNovaRightDevicePair';
		$this->rights[$r][3] = 1;
		$this->rights[$r][4] = 'device';
		$this->rights[$r][5] = 'pair';
		$r++;
		$this->rights[$r][0] = $this->numero.'03';
		$this->rights[$r][1] = 'DoliNovaRightDeviceManage';
		$this->rights[$r][3] = 0;
		$this->rights[$r][4] = 'device';
		$this->rights[$r][5] = 'manage';
		$r++;
		$this->rights[$r][0] = $this->numero.'04';
		$this->rights[$r][1] = 'DoliNovaRightLegacy';
		$this->rights[$r][3] = 0;
		$this->rights[$r][4] = 'legacy';
		$this->rights[$r][5] = '';
		$r++;
		$this->rights[$r][0] = $this->numero.'05';
		$this->rights[$r][1] = 'DoliNovaRightAdmin';
		$this->rights[$r][3] = 0;
		$this->rights[$r][4] = 'admin';
		$this->rights[$r][5] = '';
		$r++;

		// Menus
		$this->menu = array();
		$r = 0;
		$this->menu[$r++] = array(
			'fk_menu' => '',
			'type' => 'top',
			'titre' => 'DoliNova',
			'prefix' => img_picto('', $this->picto, 'class="pictofixedwidth valignmiddle"'),
			'mainmenu' => 'dolinova',
			'leftmenu' => '',
			'url' => '/dolinova/index.php',
			'langs' => 'dolinova@dolinova',
			'position' => 1000 + $r,
			'enabled' => 'isModEnabled("dolinova")',
			'perms' => '$user->hasRight("dolinova", "use")',
			'target' => '',
			'user' => 2,
		);
		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=dolinova',
			'type' => 'left',
			'titre' => 'DoliNovaDevices',
			'mainmenu' => 'dolinova',
			'leftmenu' => 'dolinova_devices',
			'url' => '/dolinova/devices.php',
			'langs' => 'dolinova@dolinova',
			'position' => 1000 + $r,
			'enabled' => 'isModEnabled("dolinova")',
			'perms' => '$user->hasRight("dolinova", "device", "pair") || $user->hasRight("dolinova", "device", "manage")',
			'target' => '',
			'user' => 2,
		);
		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=dolinova',
			'type' => 'left',
			'titre' => 'DoliNovaSetup',
			'mainmenu' => 'dolinova',
			'leftmenu' => 'dolinova_setup',
			'url' => '/dolinova/index.php#/parametrage/general',
			'langs' => 'dolinova@dolinova',
			'position' => 1000 + $r,
			'enabled' => 'isModEnabled("dolinova")',
			'perms' => '$user->admin || $user->hasRight("dolinova", "admin")',
			'target' => '',
			'user' => 2,
		);
	}

	/**
	 * Function called when module is enabled.
	 * The init function adds tables, constants and boxes, then permissions and menus.
	 *
	 * @param string $options Options when enabling module ('', 'noboxes')
	 * @return int<-1,1>      1 if OK, <=0 if KO
	 */
	public function init($options = '')
	{
		// Create tables of module (llx_dolinova_*.sql then *.key.sql)
		$result = $this->_load_tables('/dolinova/sql/');
		if ($result < 0) {
			return -1;
		}

		// Permissions and menus are reset by _init (remove first so they are re-inserted cleanly)
		$this->remove($options);

		$sql = array();

		$result = $this->_init($sql, $options);
		if ($result > 0 && !isModEnabled('multicompany')) {
			// Seed + optional copy from legacy llx_entity (never DROP — N3/N4).
			dol_include_once('/dolinova/class/entityservice.class.php');
			global $user, $langs;
			if (is_object($user) && is_object($langs)) {
				$svc = new DoliNovaEntityService($this->db, $user, $langs);
				$svc->migrateLegacyEntityTable();
				$svc->ensureMainEntityRow();
			}
		}
		return $result;
	}

	/**
	 * Function called when module is disabled.
	 * Removes constants, boxes, permissions and menus from Dolibarr database.
	 * Data tables are KEPT (non destructive deactivation, MOD-23).
	 *
	 * @param string $options Options when disabling module ('', 'noboxes')
	 * @return int<-1,1>      1 if OK, <=0 if KO
	 */
	public function remove($options = '')
	{
		$sql = array();

		return $this->_remove($sql, $options);
	}
}
