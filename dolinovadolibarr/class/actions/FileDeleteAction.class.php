<?php
dol_include_once('/dolinova/class/doliNovaActionInterface.class.php');
dol_include_once('/dolinova/class/fileservice.class.php');
class DoliNovaFileDeleteAction implements DoliNovaActionInterface {
	public static function name() { return 'file.delete'; }
	public static function isWrite() { return true; }
	public static function modes() { return array('session', 'device'); }
	public function execute(DoliDB $db, User $user, Translate $langs, array $req) {
		$fs = new DoliNovaFileService($db, $user, $langs);
		$ctx = $fs->requireLinkedObject($req);
		$fs->svc->requireRight($ctx['descriptor'], 'update');
		$params = isset($req['params']) && is_array($req['params']) ? $req['params'] : array();
		$filename = isset($params['filename']) ? (string) $params['filename'] : '';
		$fs->delete($ctx['dir'], $filename);
		return array(
			'element' => $ctx['descriptor']['element'],
			'id' => (int) $ctx['object']->id,
			'deleted' => $filename,
		);
	}
}
