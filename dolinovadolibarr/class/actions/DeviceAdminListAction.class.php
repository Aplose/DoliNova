<?php
dol_include_once('/dolinova/class/doliNovaActionInterface.class.php');
dol_include_once('/dolinova/class/deviceadminservice.class.php');
class DoliNovaDeviceAdminListAction implements DoliNovaActionInterface {
	public static function name() { return 'device.adminList'; }
	public static function isWrite() { return false; }
	public static function modes() { return array('session'); }
	public function execute(DoliDB $db, User $user, Translate $langs, array $req) {
		return (new DoliNovaDeviceAdminService($db, $user, $langs))->overview();
	}
}
