<?php
/* Copyright (C) 2026 Aplose — locate Dolibarr main.inc.php when module is symlinked */

/**
 * @return bool
 */
function dolinova_require_main()
{
	$candidates = array();
	if (!empty($_SERVER['CONTEXT_DOCUMENT_ROOT'])) {
		$candidates[] = rtrim($_SERVER['CONTEXT_DOCUMENT_ROOT'], '/').'/main.inc.php';
	}
	if (!empty($_SERVER['DOCUMENT_ROOT'])) {
		$candidates[] = rtrim($_SERVER['DOCUMENT_ROOT'], '/').'/main.inc.php';
	}
	// Env-specific fallback for local dolinovadev
	$candidates[] = '/home/oandrade/git-repos/dolinovadev/htdocs/main.inc.php';

	foreach ($candidates as $c) {
		if ($c && is_file($c)) {
			$ok = include $c;
			if ($ok) {
				return true;
			}
		}
	}
	return false;
}
