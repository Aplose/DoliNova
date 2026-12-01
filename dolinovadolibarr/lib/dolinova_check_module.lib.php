<?php
/* Copyright (C) 2026 Aplose — module integrity check for DoliNova */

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
	);
	$checks = array();
	$ok = true;
	foreach ($expected as $table) {
		$full = $prefix.$table;
		$exists = false;
		$res = $db->query("SHOW TABLES LIKE '".$db->escape($full)."'");
		if ($res && $db->num_rows($res) > 0) {
			$exists = true;
		}
		$checks[] = array('id' => 'table:'.$table, 'label' => $full, 'ok' => $exists, 'severity' => $exists ? 'ok' : 'error', 'message' => $exists ? 'present' : 'missing');
		if (!$exists) {
			$ok = false;
		}
	}
	$consts = array('MAIN_MODULE_DOLINOVA');
	foreach ($consts as $c) {
		$val = getDolGlobalString($c);
		$present = ($val !== '' && $val !== '0');
		$checks[] = array('id' => 'const:'.$c, 'label' => $c, 'ok' => $present, 'severity' => $present ? 'ok' : 'warn', 'message' => $present ? 'set' : 'missing');
	}
	$symlink = is_link(DOL_DOCUMENT_ROOT.'/custom/dolinova') || is_dir(DOL_DOCUMENT_ROOT.'/custom/dolinova');
	$checks[] = array('id' => 'path:custom', 'label' => 'htdocs/custom/dolinova', 'ok' => $symlink, 'severity' => $symlink ? 'ok' : 'error', 'message' => $symlink ? 'ok' : 'missing');
	if (!$symlink) {
		$ok = false;
	}
	$app = is_file(DOL_DOCUMENT_ROOT.'/custom/dolinova/app/browser/index.html');
	$checks[] = array('id' => 'app:browser', 'label' => 'Angular build', 'ok' => $app, 'severity' => $app ? 'ok' : 'warn', 'message' => $app ? 'present' : 'run ng build');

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
 * @param DoliDB $db
 * @return array
 */
function dolinova_check_module_reload($db)
{
	require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
	$resDisable = unActivateModule('modDoliNova');
	$resEnable = activateModule('modDoliNova');
	$ok = ($resDisable >= 0 && is_array($resEnable) && empty($resEnable['errors']));
	return array(
		'success' => $ok,
		'disable' => $resDisable,
		'enable' => $resEnable,
		'message' => $ok ? 'Module reloaded' : 'Reload failed',
	);
}
