<?php
/* Copyright (C) 2026 Aplose — session.logout */

dol_include_once('/dolinova/class/doliNovaActionInterface.class.php');

/**
 * Ends the Dolibarr session from DoliNova (session mode only).
 */
class DoliNovaSessionLogoutAction implements DoliNovaActionInterface
{
	public static function name()
	{
		return 'session.logout';
	}

	public static function isWrite()
	{
		return true;
	}

	public static function modes()
	{
		return array('session');
	}

	public function execute(DoliDB $db, User $user, Translate $langs, array $req)
	{
		$login = !empty($user->login) ? (string) $user->login : '';
		// Clear Dolibarr session keys then destroy
		$_SESSION = array();
		if (session_status() === PHP_SESSION_ACTIVE) {
			session_regenerate_id(true);
			session_destroy();
		}
		return array('ok' => true, 'login' => $login);
	}
}
