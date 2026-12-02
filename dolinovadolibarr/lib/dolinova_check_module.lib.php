<?php
/* Copyright (C) 2026 Aplose — module integrity check for DoliNova */

dol_include_once('/dolinova/lib/dolinova.lib.php');

/**
 * @param DoliDB $db
 * @return array
 */
function dolinova_check_module_run($db)
{
	global $conf;
	$prefix = $db->prefix();
	$expected = array(
		'dolinova_invite',
		'dolinova_device',
		'dolinova_oplog',
		'dolinova_idmap',
		'dolinova_tombstone',
		'dolinova_layout',
		'dolinova_entity',
	);
	$checks = array();
	$ok = true;
	foreach ($expected as $table) {
		$full = $prefix.$table;
		$exists = false;
		if (method_exists($db, 'DDLDescTable')) {
			$res = $db->DDLDescTable($full);
			$exists = $res && $db->num_rows($res) > 0;
		} else {
			$res = $db->query("SELECT 1 FROM ".$full." WHERE 1=0");
			$exists = (bool) $res;
		}
		$checks[] = array('id' => 'table:'.$table, 'label' => $full, 'ok' => $exists, 'severity' => $exists ? 'ok' : 'error', 'message' => $exists ? 'present' : 'missing');
		if (!$exists) {
			$ok = false;
		}
	}
	$consts = array('MAIN_MODULE_DOLINOVA');
	foreach ($consts as $c) {
		$val = getDolGlobalString($c);
		$present = ($val !== '' && $val !== '0') || isModEnabled('dolinova');
		$checks[] = array('id' => 'const:'.$c, 'label' => $c, 'ok' => $present, 'severity' => $present ? 'ok' : 'warn', 'message' => $present ? 'set' : 'missing');
	}
	$symlink = is_link(DOL_DOCUMENT_ROOT.'/custom/dolinova') || is_dir(DOL_DOCUMENT_ROOT.'/custom/dolinova');
	$checks[] = array('id' => 'path:custom', 'label' => 'htdocs/custom/dolinova', 'ok' => $symlink, 'severity' => $symlink ? 'ok' : 'error', 'message' => $symlink ? 'ok' : 'missing');
	if (!$symlink) {
		$ok = false;
	}
	$app = is_file(DOL_DOCUMENT_ROOT.'/custom/dolinova/app/browser/index.html');
	$checks[] = array('id' => 'app:browser', 'label' => 'Angular build', 'ok' => $app, 'severity' => $app ? 'ok' : 'warn', 'message' => $app ? 'present' : 'run ng build');

	// N3: leftover llx_entity when MultiCompany is off — never auto-dropped; admin decides.
	if (!isModEnabled('multicompany')) {
		$legacyEntity = false;
		if (method_exists($db, 'DDLDescTable')) {
			$resEnt = $db->DDLDescTable($prefix.'entity');
			$legacyEntity = $resEnt && $db->num_rows($resEnt) > 0;
		}
		if ($legacyEntity) {
			$checks[] = array(
				'id' => 'table:entity_leftover',
				'label' => $prefix.'entity',
				'ok' => false,
				'severity' => 'warn',
				'message' => 'leftover — may be old DoliNova or inactive MultiCompany; drop manually only if unused',
			);
		}
	}

	return array(
		'success' => true,
		'ok' => $ok,
		'module' => 'dolinova',
		'version' => dolinova_version(),
		'entity' => (int) $conf->entity,
		'checks' => $checks,
	);
}

/**
 * Dolibarr unActivateModule() returns '' on success, or an error message string on failure.
 *
 * @param mixed $result
 * @return bool
 */
function dolinova_unactivate_ok($result)
{
	if ($result === '' || $result === null || $result === true) {
		return true;
	}
	if (is_numeric($result)) {
		return ((int) $result) >= 0;
	}
	// Non-empty string = error code/message (e.g. ErrorBadParameter)
	return false;
}

/**
 * @param mixed $result activateModule() return
 * @return bool
 */
function dolinova_activate_ok($result)
{
	if (!is_array($result)) {
		return ((int) $result) > 0;
	}
	if (!empty($result['errors'])) {
		return false;
	}
	// After a real (re)activation, nbmodules must be > 0
	return !empty($result['nbmodules']) && ((int) $result['nbmodules']) > 0;
}

/**
 * @param DoliDB $db
 * @return array
 */
function dolinova_check_module_reload($db)
{
	global $conf;

	require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';

	$resDisable = unActivateModule('modDoliNova');
	$disableOk = dolinova_unactivate_ok($resDisable);

	// unActivateModule updates DB but leaves $conf->global->MAIN_MODULE_* stale.
	// Without refresh, activateModule sees the const and skips (nbmodules=0).
	if (is_object($conf) && method_exists($conf, 'setValues')) {
		$conf->setValues($db);
	}

	$resEnable = activateModule('modDoliNova');
	$enableOk = dolinova_activate_ok($resEnable);

	if (is_object($conf) && method_exists($conf, 'setValues')) {
		$conf->setValues($db);
	}

	$enabled = isModEnabled('dolinova');
	$ok = $disableOk && $enableOk && $enabled;

	$message = 'Module reloaded';
	if (!$ok) {
		$parts = array();
		if (!$disableOk) {
			$parts[] = 'disable:'.(is_string($resDisable) && $resDisable !== '' ? $resDisable : 'failed');
		}
		if (!$enableOk) {
			$err = (!empty($resEnable['errors'][0]) ? $resEnable['errors'][0] : 'failed');
			$parts[] = 'enable:'.$err;
		}
		if (!$enabled) {
			$parts[] = 'module still disabled';
		}
		$message = 'Reload failed ('.implode('; ', $parts).')';
	}

	return array(
		'success' => $ok,
		'disable' => $resDisable,
		'enable' => $resEnable,
		'enabled' => $enabled,
		'message' => $message,
	);
}
