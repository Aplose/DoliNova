<?php
dol_include_once('/dolinova/class/doliNovaActionInterface.class.php');
dol_include_once('/dolinova/class/deviceadminservice.class.php');
class DoliNovaDeviceAdminCreateInviteAction implements DoliNovaActionInterface {
	public static function name() { return 'device.adminCreateInvite'; }
	public static function isWrite() { return true; }
	public static function modes() { return array('session'); }
	public function execute(DoliDB $db, User $user, Translate $langs, array $req) {
		$params = isset($req['params']) && is_array($req['params']) ? $req['params'] : array();
		$fk = isset($params['fk_user']) ? (int) $params['fk_user'] : 0;
		return (new DoliNovaDeviceAdminService($db, $user, $langs))->createInvite($fk);
	}
}
