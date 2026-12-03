<?php
/* Copyright (C) 2026 Aplose */
require __DIR__.'/_bootstrap.php';
dol_include_once('/dolinova/lib/dolinova_check_module.lib.php');

if (!dolinova_user_is_admin_cfg()) {
	dolinova_json_exit(array('success' => false, 'error' => 'FORBIDDEN'), 403);
}

if ($action === 'check-module' || $action === '') {
	dolinova_json_exit(dolinova_check_module_run($db));
}

if ($action === 'reload-module') {
	// Confirmation only from JSON body (CSRF + POST already enforced in _bootstrap).
	$confirm = isset($body['confirm']) ? (string) $body['confirm'] : '';
	if ($confirm !== 'RELOAD_DOLINOVA') {
		dolinova_json_exit(array('success' => false, 'error' => 'CONFIRMATION_REQUIRED'), 400);
	}
	$result = dolinova_check_module_reload($db);
	dolinova_json_exit($result, !empty($result['success']) ? 200 : 500);
}

dolinova_json_exit(array('success' => false, 'error' => 'UNKNOWN_ACTION'), 400);
