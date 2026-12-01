<?php
/* Copyright (C) 2026 Aplose <https://www.aplose.fr>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 *
 * Session-authenticated PDF download for commercial documents (workflow.builddoc).
 */

if (!defined('NOCSRFCHECK')) {
	define('NOCSRFCHECK', '1');
}
if (!defined('NOREQUIREMENU')) {
	define('NOREQUIREMENU', '1');
}
if (!defined('NOREQUIREHTML')) {
	define('NOREQUIREHTML', '1');
}
if (!defined('NOREQUIREAJAX')) {
	define('NOREQUIREAJAX', '1');
}
if (!defined('NOTOKENRENEWAL')) {
	define('NOTOKENRENEWAL', '1');
}

$res = 0;
if (!$res && !empty($_SERVER['CONTEXT_DOCUMENT_ROOT'])) {
	$res = @include $_SERVER['CONTEXT_DOCUMENT_ROOT'].'/main.inc.php';
}
if (!$res && file_exists(__DIR__.'/../../../main.inc.php')) {
	$res = @include __DIR__.'/../../../main.inc.php';
}
if (!$res && file_exists(__DIR__.'/../../../../main.inc.php')) {
	$res = @include __DIR__.'/../../../../main.inc.php';
}
if (!$res) {
	http_response_code(500);
	exit('MAIN_INC_LOAD_FAILED');
}

dol_include_once('/dolinova/lib/dolinova.lib.php');
dol_include_once('/dolinova/class/objectservice.class.php');

if (empty($user->id)) {
	http_response_code(401);
	exit('Unauthorized');
}

$element = GETPOST('element', 'aZ09');
$id = GETPOSTINT('id');
if ($element === '' || $id <= 0) {
	http_response_code(400);
	exit('Bad request');
}

$svc = new DoliNovaObjectService($db, $user, $langs);
try {
	$descriptor = $svc->requireDescriptor(array('element' => $element));
	if (empty($descriptor['document'])) {
		http_response_code(400);
		exit('Not a document');
	}
	$svc->requireRight($descriptor, 'read');
	$object = $svc->fetchVisible($descriptor, $id);
} catch (Exception $e) {
	http_response_code(403);
	exit('Forbidden');
}

if (empty($object->last_main_doc)) {
	http_response_code(404);
	exit('No document');
}

$full = dolinova_resolve_doc_path($object);
$realData = realpath(DOL_DATA_ROOT);
$realFile = $full !== '' ? realpath($full) : false;
if ($realFile === false || $realData === false || strpos($realFile, $realData) !== 0 || !is_readable($realFile)) {
	http_response_code(404);
	exit('File not found');
}

$filename = basename($realFile);
header('Content-Type: application/pdf');
header('Content-Disposition: inline; filename="'.dol_sanitizeFileName($filename).'"');
header('Content-Length: '.(string) filesize($realFile));
header('Cache-Control: private, no-store');
readfile($realFile);
exit;
