<?php
dol_include_once('/dolinova/class/doliNovaActionInterface.class.php');
dol_include_once('/dolinova/class/deviceadminservice.class.php');
class DoliNovaDeviceAdminRevokeInviteAction implements DoliNovaActionInterface {
	public static function name() { return 'device.adminRevokeInvite'; }
	public static function isWrite() { return true; }
	public static function modes() { return array('session'); }
	public function execute(DoliDB $db, User $user, Translate $langs, array $req) {
		$params = isset($req['params']) && is_array($req['params']) ? $req['params'] : array();
		return (new DoliNovaDeviceAdminService($db, $user, $langs))->revokeInvite(isset($params['id']) ? (int) $params['id'] : 0);
	}
}
