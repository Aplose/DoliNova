<?php
/* Copyright (C) 2026 Aplose */
require __DIR__.'/_bootstrap.php';
dol_include_once('/dolinova/lib/dolinova_mistral.lib.php');

if ($action === 'access') {
	dolinova_json_exit(array(
		'success' => true,
		'is_admin' => dolinova_user_is_admin_cfg(),
		'can_use' => (bool) $user->hasRight('dolinova', 'use'),
	));
}

if ($action === 'get-general') {
	if (!dolinova_user_is_admin_cfg() && !$user->hasRight('dolinova', 'use')) {
		dolinova_json_exit(array('success' => false, 'error' => 'FORBIDDEN'), 403);
	}
	dolinova_json_exit(array(
		'success' => true,
		'settings' => array(
			'redirect_legacy' => getDolGlobalInt('DOLINOVA_REDIRECT_LEGACY', 0),
			'default_ui' => getDolGlobalInt('DOLINOVA_DEFAULT_UI', 0),
			'invite_validity_days' => getDolGlobalInt('DOLINOVA_INVITE_VALIDITY_DAYS', 7),
			'device_inactivity_days' => getDolGlobalInt('DOLINOVA_DEVICE_INACTIVITY_DAYS', 90),
			'pairing_max_attempts' => getDolGlobalInt('DOLINOVA_PAIRING_MAX_ATTEMPTS', 10),
			'advanced_perms' => getDolGlobalString('MAIN_USE_ADVANCED_PERMS') ? 1 : 0,
			'app_title' => getDolGlobalString('DOLINOVA_APP_TITLE', 'DoliNova'),
			'primary_color' => getDolGlobalString('DOLINOVA_PRIMARY_COLOR', '#1565c0'),
			'theme_default' => getDolGlobalString('DOLINOVA_THEME_DEFAULT', 'nova'),
		),
	));
}

if ($action === 'save-general') {
	if (!dolinova_user_is_admin_cfg()) {
		dolinova_json_exit(array('success' => false, 'error' => 'FORBIDDEN'), 403);
	}
	$defaultUi = !empty($body['default_ui']) ? 1 : 0;
	$redirectLegacy = !empty($body['redirect_legacy']) ? 1 : 0;
	dolibarr_set_const($db, 'DOLINOVA_REDIRECT_LEGACY', (string) $redirectLegacy, 'yesno', 0, '', $conf->entity);
	dolibarr_set_const($db, 'DOLINOVA_DEFAULT_UI', (string) $defaultUi, 'yesno', 0, '', $conf->entity);
	dolinova_sync_landing_page($db, $defaultUi);
	if (isset($body['invite_validity_days'])) {
		dolibarr_set_const($db, 'DOLINOVA_INVITE_VALIDITY_DAYS', (string) max(1, (int) $body['invite_validity_days']), 'chaine', 0, '', $conf->entity);
	}
	if (isset($body['device_inactivity_days'])) {
		dolibarr_set_const($db, 'DOLINOVA_DEVICE_INACTIVITY_DAYS', (string) max(1, (int) $body['device_inactivity_days']), 'chaine', 0, '', $conf->entity);
	}
	if (isset($body['pairing_max_attempts'])) {
		dolibarr_set_const($db, 'DOLINOVA_PAIRING_MAX_ATTEMPTS', (string) max(1, (int) $body['pairing_max_attempts']), 'chaine', 0, '', $conf->entity);
	}
	if (array_key_exists('advanced_perms', $body)) {
		dolibarr_set_const($db, 'MAIN_USE_ADVANCED_PERMS', !empty($body['advanced_perms']) ? '1' : '0', 'chaine', 0, '', $conf->entity);
	}
	if (isset($body['app_title'])) {
		$title = trim((string) $body['app_title']);
		if ($title === '') {
			$title = 'DoliNova';
		}
		dolibarr_set_const($db, 'DOLINOVA_APP_TITLE', substr($title, 0, 64), 'chaine', 0, '', $conf->entity);
	}
	if (isset($body['primary_color'])) {
		$color = trim((string) $body['primary_color']);
		if (!preg_match('/^#[0-9A-Fa-f]{6}$/', $color)) {
			$color = '#1565c0';
		}
		dolibarr_set_const($db, 'DOLINOVA_PRIMARY_COLOR', $color, 'chaine', 0, '', $conf->entity);
	}
	if (isset($body['theme_default'])) {
		$theme = (string) $body['theme_default'];
		if (!in_array($theme, array('nova', 'nuit', 'contraste'), true)) {
			$theme = 'nova';
		}
		dolibarr_set_const($db, 'DOLINOVA_THEME_DEFAULT', $theme, 'chaine', 0, '', $conf->entity);
	}
	dolinova_json_exit(array('success' => true));
}

if ($action === 'get-ia') {
	if (!dolinova_user_is_admin_cfg()) {
		dolinova_json_exit(array('success' => false, 'error' => 'FORBIDDEN'), 403);
	}
	$info = dolinova_mistral_get_api_key();
	dolinova_json_exit(array(
		'success' => true,
		'settings' => array(
			'ia_enabled' => getDolGlobalInt('DOLINOVA_IA_ENABLED', 0),
			'ia_model' => getDolGlobalString('DOLINOVA_IA_MODEL', 'mistral-small-latest'),
			'has_api_key' => $info['key'] !== '',
			'api_key_masked' => dolinova_mistral_mask_key($info['key']),
			'api_key_source' => $info['source'],
			'provider' => 'mistral',
		),
	));
}

if ($action === 'save-ia') {
	if (!dolinova_user_is_admin_cfg()) {
		dolinova_json_exit(array('success' => false, 'error' => 'FORBIDDEN'), 403);
	}
	dolibarr_set_const($db, 'DOLINOVA_IA_ENABLED', !empty($body['ia_enabled']) ? '1' : '0', 'yesno', 0, '', $conf->entity);
	if (isset($body['ia_model'])) {
		dolibarr_set_const($db, 'DOLINOVA_IA_MODEL', trim((string) $body['ia_model']), 'chaine', 0, '', $conf->entity);
	}
	if (array_key_exists('ia_api_key', $body)) {
		dolinova_mistral_save_api_key($db, (string) $body['ia_api_key']);
	}
	dolinova_json_exit(array('success' => true));
}

if ($action === 'get-fields-layout') {
	if (!dolinova_user_is_admin_cfg()) {
		dolinova_json_exit(array('success' => false, 'error' => 'FORBIDDEN'), 403);
	}
	dol_include_once('/dolinova/lib/dolinova_layout.lib.php');
	dol_include_once('/dolinova/class/descriptormanager.class.php');
	$element = isset($body['element']) ? (string) $body['element'] : (isset($_REQUEST['element']) ? (string) $_REQUEST['element'] : 'societe');
	$manager = new DoliNovaDescriptorManager($db, $user, $langs);
	$catalog = $manager->buildFieldsCatalog($element);
	if ($catalog === null) {
		dolinova_json_exit(array('success' => false, 'error' => 'UNKNOWN_ELEMENT'), 404);
	}
	$layout = dolinova_layout_get($db, $element);
	dolinova_json_exit(array(
		'success' => true,
		'element' => $element,
		'base' => $catalog,
		'layout' => $layout['content'],
		'version' => $layout['version'],
		'hash' => $layout['hash'],
	));
}

if ($action === 'save-fields-layout') {
	if (!dolinova_user_is_admin_cfg()) {
		dolinova_json_exit(array('success' => false, 'error' => 'FORBIDDEN'), 403);
	}
	dol_include_once('/dolinova/lib/dolinova_layout.lib.php');
	$element = isset($body['element']) ? (string) $body['element'] : 'societe';
	$content = isset($body['content']) && is_array($body['content']) ? $body['content'] : array('fields' => array());
	$result = dolinova_layout_save($db, $element, $content, $user);
	dolinova_json_exit($result, !empty($result['success']) ? 200 : 400);
}

// MOD-31 — classic embed usage (any user with dolinova.use may track; admins read stats)
if ($action === 'track-classic') {
	if (!$user->hasRight('dolinova', 'use')) {
		dolinova_json_exit(array('success' => false, 'error' => 'FORBIDDEN'), 403);
	}
	dol_include_once('/dolinova/lib/dolinova_classic_stats.lib.php');
	$url = isset($body['url']) ? (string) $body['url'] : '';
	dolinova_json_exit(dolinova_classic_stats_track($db, $url));
}

if ($action === 'get-classic-stats') {
	if (!dolinova_user_is_admin_cfg()) {
		dolinova_json_exit(array('success' => false, 'error' => 'FORBIDDEN'), 403);
	}
	dol_include_once('/dolinova/lib/dolinova_classic_stats.lib.php');
	dolinova_json_exit(dolinova_classic_stats_list());
}

// Demo seed — create / purge sample data for managed objects
if ($action === 'get-demo-seed') {
	if (!dolinova_user_is_admin_cfg()) {
		dolinova_json_exit(array('success' => false, 'error' => 'FORBIDDEN'), 403);
	}
	dol_include_once('/dolinova/class/seedservice.class.php');
	$svc = new DoliNovaSeedService($db, $user, $langs);
	$status = $svc->status();
	dolinova_json_exit(array('success' => true) + $status);
}

if ($action === 'run-demo-seed') {
	if (!dolinova_user_is_admin_cfg()) {
		dolinova_json_exit(array('success' => false, 'error' => 'FORBIDDEN'), 403);
	}
	dol_include_once('/dolinova/class/seedservice.class.php');
	$svc = new DoliNovaSeedService($db, $user, $langs);
	if (!$svc->isAllowed()) {
		dolinova_json_exit(array('success' => false, 'error' => 'DEMO_SEED_NOT_ALLOWED', 'message' => 'DEMO_SEED_NOT_ALLOWED'), 403);
	}
	$result = $svc->seed();
	dolinova_json_exit(array('success' => !empty($result['success'])) + $result, !empty($result['success']) ? 200 : 500);
}

if ($action === 'purge-demo-seed') {
	if (!dolinova_user_is_admin_cfg()) {
		dolinova_json_exit(array('success' => false, 'error' => 'FORBIDDEN'), 403);
	}
	dol_include_once('/dolinova/class/seedservice.class.php');
	$svc = new DoliNovaSeedService($db, $user, $langs);
	$result = $svc->purge(true);
	dolinova_json_exit(array('success' => true) + $result);
}

dolinova_json_exit(array('success' => false, 'error' => 'UNKNOWN_ACTION'), 400);
