<?php
/* Copyright (C) 2026 Aplose <https://www.aplose.fr>
 *
 * GED helpers: list / upload / delete attachments on exposed objects (Lot 4).
 */

dol_include_once('/dolinova/class/objectservice.class.php');
dol_include_once('/dolinova/class/doliNovaException.class.php');
require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';

class DoliNovaFileService
{
	/** @var DoliNovaObjectService */
	public $svc;
	/** @var DoliDB */
	public $db;
	/** @var User */
	public $user;
	/** @var Translate */
	public $langs;

	public function __construct($db, $user, $langs)
	{
		$this->svc = new DoliNovaObjectService($db, $user, $langs);
		$this->db = $db;
		$this->user = $user;
		$this->langs = $langs;
	}

	/**
	 * @param array $req Envelope
	 * @return array{descriptor:array,object:CommonObject,dir:string}
	 */
	public function requireLinkedObject(array $req)
	{
		$descriptor = $this->svc->requireDescriptor($req);
		$this->svc->requireRight($descriptor, 'read');
		$params = isset($req['params']) && is_array($req['params']) ? $req['params'] : array();
		if (!isset($params['id'])) {
			throw new DoliNovaException('BAD_REQUEST', $this->langs->transnoentitiesnoconv('DoliNovaErrBadRequest'), 'id');
		}
		$id = $this->svc->resolveId($descriptor['element'], $params['id']);
		$object = $this->svc->fetchVisible($descriptor, $id);
		$dir = $this->documentsDir($object);
		return array('descriptor' => $descriptor, 'object' => $object, 'dir' => $dir);
	}

	/**
	 * @param CommonObject $object Object
	 * @return string Absolute documents directory
	 */
	public function documentsDir($object)
	{
		global $conf;

		$modulepart = !empty($object->element) ? (string) $object->element : 'generic';
		$ref = dol_sanitizeFileName(!empty($object->ref) ? $object->ref : (string) $object->id);
		$entity = !empty($object->entity) ? (int) $object->entity : (int) $conf->entity;
		$base = '';
		if (!empty($conf->$modulepart->multidir_output[$entity])) {
			$base = $conf->$modulepart->multidir_output[$entity];
		} elseif ($entity > 1) {
			// Multi-entity filesystem layout (same convention as MultiCompany): DOL_DATA_ROOT/<entity>/<module>
			$base = DOL_DATA_ROOT.'/'.$entity.'/'.$modulepart;
		} elseif (!empty($conf->$modulepart->dir_output)) {
			$base = $conf->$modulepart->dir_output;
		} elseif (!empty($conf->ecm->dir_output)) {
			$base = $conf->ecm->dir_output.'/'.$modulepart;
		} else {
			$base = DOL_DATA_ROOT.'/'.$modulepart;
		}
		return rtrim($base, '/').'/'.$ref;
	}

	/**
	 * @param string $dir Directory
	 * @return array
	 */
	public function listFiles($dir)
	{
		$filearray = dol_dir_list($dir, 'files', 0, '', '(\.meta|_preview.*\.png)$', 'name', SORT_ASC, 1);
		$out = array();
		foreach ($filearray as $f) {
			$out[] = array(
				'name' => $f['name'],
				'size' => (int) $f['size'],
				'mtime' => !empty($f['date']) ? dolinova_iso((int) $f['date']) : null,
				'mime' => dol_mimetype($f['name']),
			);
		}
		return $out;
	}

	/**
	 * @param string $dir Absolute dir
	 * @param string $filename Safe name
	 * @param string $contentBase64 File body
	 * @return array
	 */
	public function upload($dir, $filename, $contentBase64)
	{
		$filename = dol_sanitizeFileName($filename);
		if ($filename === '' || strpos($filename, '..') !== false) {
			throw new DoliNovaException('BAD_REQUEST', $this->langs->transnoentitiesnoconv('DoliNovaErrBadRequest'), 'filename');
		}
		$bin = base64_decode($contentBase64, true);
		if ($bin === false || $bin === '') {
			throw new DoliNovaException('BAD_REQUEST', $this->langs->transnoentitiesnoconv('DoliNovaErrBadRequest'), 'contentBase64');
		}
		if (strlen($bin) > 8 * 1024 * 1024) {
			throw new DoliNovaException('BAD_REQUEST', $this->langs->transnoentitiesnoconv('DoliNovaErrBadRequest'), 'contentBase64');
		}
		dol_mkdir($dir);
		$path = $dir.'/'.$filename;
		if (file_put_contents($path, $bin) === false) {
			throw new DoliNovaException('INTERNAL_ERROR', $this->langs->transnoentitiesnoconv('DoliNovaErrInternalError'));
		}
		return array('name' => $filename, 'size' => strlen($bin), 'mime' => dol_mimetype($filename));
	}

	/**
	 * @param string $dir Directory
	 * @param string $filename Name
	 * @return void
	 */
	public function delete($dir, $filename)
	{
		$filename = dol_sanitizeFileName($filename);
		$path = $dir.'/'.$filename;
		$realDir = realpath($dir);
		$realFile = realpath($path);
		if ($realDir === false || $realFile === false || strpos($realFile, $realDir) !== 0 || !is_file($realFile)) {
			throw new DoliNovaException('NOT_FOUND', $this->langs->transnoentitiesnoconv('DoliNovaErrNotFound'));
		}
		if (!dol_delete_file($realFile, 0, 0, 0, null, 0, 0)) {
			throw new DoliNovaException('INTERNAL_ERROR', $this->langs->transnoentitiesnoconv('DoliNovaErrInternalError'));
		}
	}
}
