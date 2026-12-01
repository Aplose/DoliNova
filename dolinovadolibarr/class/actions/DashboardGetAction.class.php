<?php
/* Copyright (C) 2026 Aplose */

dol_include_once('/dolinova/class/doliNovaActionInterface.class.php');
dol_include_once('/dolinova/class/dashboardservice.class.php');

class DoliNovaDashboardGetAction implements DoliNovaActionInterface
{
	public static function name()
	{
		return 'dashboard.get';
	}

	public static function isWrite()
	{
		return false;
	}

	public static function modes()
	{
		return array('session', 'device');
	}

	public function execute(DoliDB $db, User $user, Translate $langs, array $req)
	{
		$svc = new DoliNovaDashboardService($db, $user, $langs);
		return $svc->build();
	}
}
