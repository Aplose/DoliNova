<?php
/* Copyright (C) 2026 Aplose — session.keepalive */

dol_include_once('/dolinova/class/doliNovaActionInterface.class.php');

/**
 * Lightweight session touch: renews presence without full whoami payload.
 */
class DoliNovaSessionKeepaliveAction implements DoliNovaActionInterface
{
	public static function name()
	{
		return 'session.keepalive';
	}

	public static function isWrite()
	{
		return false;
	}

	public static function modes()
	{
		return array('session');
	}

	public function execute(DoliDB $db, User $user, Translate $langs, array $req)
	{
		$_SESSION['dol_logindate'] = !empty($_SESSION['dol_logindate']) ? $_SESSION['dol_logindate'] : dol_now('gmt');
		return array(
			'ok' => true,
			'userId' => (int) $user->id,
			'serverTime' => gmdate('Y-m-d\TH:i:s\Z'),
		);
	}
}
