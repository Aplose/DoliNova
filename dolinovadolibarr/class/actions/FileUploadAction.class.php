<?php
dol_include_once('/dolinova/class/doliNovaActionInterface.class.php');
dol_include_once('/dolinova/class/fileservice.class.php');
class DoliNovaFileUploadAction implements DoliNovaActionInterface {
	public static function name() { return 'file.upload'; }
	public static function isWrite() { return true; }
	public static function modes() { return array('session', 'device'); }
	public function execute(DoliDB $db, User $user, Translate $langs, array $req) {
		$fs = new DoliNovaFileService($db, $user, $langs);
		$ctx = $fs->requireLinkedObject($req);
		$fs->svc->requireRight($ctx['descriptor'], 'update');
		$params = isset($req['params']) && is_array($req['params']) ? $req['params'] : array();
		$filename = isset($params['filename']) ? (string) $params['filename'] : '';
		$content = isset($params['contentBase64']) ? (string) $params['contentBase64'] : '';
		$file = $fs->upload($ctx['dir'], $filename, $content);
		return array(
			'element' => $ctx['descriptor']['element'],
			'id' => (int) $ctx['object']->id,
			'file' => $file,
		);
	}
}
