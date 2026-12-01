<?php
require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
dol_include_once('/dolinova/class/doliNovaActionInterface.class.php');
dol_include_once('/dolinova/class/doliNovaException.class.php');
dol_include_once('/dolinova/lib/dolinova.lib.php');
dol_include_once('/dolinova/lib/dolinova_sync_profile.lib.php');
class DoliNovaSyncProfileSetAction implements DoliNovaActionInterface {
	public static function name() { return 'sync.profileSet'; }
	public static function isWrite() { return true; }
	public static function modes() { return array('session'); }
	public function execute(DoliDB $db, User $user, Translate $langs, array $req) {
		global $conf;
		if (!dolinova_is_any_admin($user)) {
			throw new DoliNovaException('FORBIDDEN', $langs->transnoentitiesnoconv('DoliNovaErrForbidden'));
		}
		$params = isset($req['params']) && is_array($req['params']) ? $req['params'] : array();
		$elements = isset($params['elements']) && is_array($params['elements']) ? $params['elements'] : array();
		$clean = array();
		foreach ($elements as $el) {
			$el = preg_replace('/[^a-z0-9_]/', '', strtolower((string) $el));
			if ($el !== '') { $clean[] = $el; }
		}
		$scopes = array();
		if (!empty($params['scopes']) && is_array($params['scopes'])) {
			foreach ($params['scopes'] as $el => $scope) {
				$el = preg_replace('/[^a-z0-9_]/', '', strtolower((string) $el));
				$scope = preg_replace('/[^a-z0-9_]/', '', strtolower((string) $scope));
				if ($el !== '' && $scope !== '') {
					$scopes[$el] = $scope;
				}
			}
		}
		$months = isset($params['monthsRecent']) ? (int) $params['monthsRecent'] : 12;
		if ($months < 1) {
			$months = 1;
		}
		if ($months > 120) {
			$months = 120;
		}
		$config = array(
			'elements' => array_values(array_unique($clean)),
			'activeOnly' => !isset($params['activeOnly']) || !empty($params['activeOnly']),
			'monthsRecent' => $months,
			'scopes' => $scopes,
		);
		$json = json_encode($config);
		$res = dolibarr_set_const($db, 'DOLINOVA_SYNC_PROFILE_DEFAULT', $json, 'chaine', 0, 'DoliNova default sync profile', (int) $conf->entity);
		if ($res <= 0) {
			throw new DoliNovaException('INTERNAL_ERROR', $langs->transnoentitiesnoconv('DoliNovaErrDolibarrError'));
		}
		return array('profile' => 'default', 'config' => $config);
	}
}
