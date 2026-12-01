<?php
dol_include_once('/dolinova/class/doliNovaActionInterface.class.php');
dol_include_once('/dolinova/class/doliNovaException.class.php');
dol_include_once('/dolinova/lib/dolinova.lib.php');
dol_include_once('/dolinova/lib/dolinova_sync_profile.lib.php');
dol_include_once('/dolinova/class/descriptormanager.class.php');
class DoliNovaSyncProfileGetAction implements DoliNovaActionInterface {
	public static function name() { return 'sync.profileGet'; }
	public static function isWrite() { return false; }
	public static function modes() { return array('session'); }
	public function execute(DoliDB $db, User $user, Translate $langs, array $req) {
		if (!dolinova_is_any_admin($user)) {
			throw new DoliNovaException('FORBIDDEN', $langs->transnoentitiesnoconv('DoliNovaErrForbidden'));
		}
		$dm = new DoliNovaDescriptorManager($db, $user, $langs);
		$available = array();
		foreach ($dm->listElements() as $element) {
			$d = $dm->load($element);
			if ($d !== null && !empty($d['offline']['allowed']) && $dm->isExposed($d)) {
				$available[] = array('element' => $d['element'], 'label' => $dm->tr($d['labelPlural']));
			}
		}
		$profile = dolinova_sync_profile_default();
		return array('profile' => 'default', 'available' => $available, 'config' => $profile);
	}
}
