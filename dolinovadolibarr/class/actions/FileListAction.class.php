<?php
dol_include_once('/dolinova/class/doliNovaActionInterface.class.php');
dol_include_once('/dolinova/class/fileservice.class.php');
class DoliNovaFileListAction implements DoliNovaActionInterface {
	public static function name() { return 'file.list'; }
	public static function isWrite() { return false; }
	public static function modes() { return array('session', 'device'); }
	public function execute(DoliDB $db, User $user, Translate $langs, array $req) {
		$fs = new DoliNovaFileService($db, $user, $langs);
		$ctx = $fs->requireLinkedObject($req);
		return array(
			'element' => $ctx['descriptor']['element'],
			'id' => (int) $ctx['object']->id,
			'files' => $fs->listFiles($ctx['dir']),
		);
	}
}
