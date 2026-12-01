<?php
/* Copyright (C) 2026 Aplose — shared Mistral key helpers for DoliNova */

/**
 * @return array{key:string,source:string}
 */
function dolinova_mistral_get_api_key()
{
	$aplose = trim((string) getDolGlobalString('APLOSE_MISTRAL_API_KEY'));
	if ($aplose !== '') {
		return array('key' => $aplose, 'source' => 'aplose');
	}
	$legacy = trim((string) getDolGlobalString('DOLINOVA_IA_API_KEY'));
	if ($legacy !== '') {
		return array('key' => $legacy, 'source' => 'module');
	}
	if (function_exists('isModEnabled') && isModEnabled('ai')) {
		$native = trim((string) getDolGlobalString('AI_API_MISTRAL_KEY'));
		if ($native !== '') {
			return array('key' => $native, 'source' => 'native');
		}
	}
	return array('key' => '', 'source' => 'none');
}

/**
 * @param string $key
 * @return string
 */
function dolinova_mistral_mask_key($key)
{
	$key = (string) $key;
	$len = strlen($key);
	if ($len <= 8) {
		return $len ? str_repeat('•', $len) : '';
	}
	return substr($key, 0, 4).str_repeat('•', max(4, $len - 8)).substr($key, -4);
}

/**
 * Save shared Aplose key; blank keeps existing.
 *
 * @param DoliDB $db
 * @param string $newKey
 * @return void
 */
function dolinova_mistral_save_api_key($db, $newKey)
{
	global $conf;
	require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
	$newKey = trim((string) $newKey);
	if ($newKey === '') {
		return;
	}
	dolibarr_set_const($db, 'APLOSE_MISTRAL_API_KEY', $newKey, 'chaine', 0, '', (int) $conf->entity);
	dolibarr_set_const($db, 'DOLINOVA_IA_API_KEY', '', 'chaine', 0, '', (int) $conf->entity);
}
