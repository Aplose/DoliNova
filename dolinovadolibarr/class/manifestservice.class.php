<?php
/* Copyright (C) 2026 Aplose <https://www.aplose.fr>
 *
 * DoliNova level-1/3 extension manifests (docs/cahier-des-charges/08-modules-et-extensions.md).
 */

/**
 * Discover, validate and expose dolinova.manifest.json for custom modules.
 *
 * Sources (first wins per module):
 *  1. htdocs/custom/<module>/dolinova.manifest.json
 *  2. htdocs/custom/<module>/class/dolinova/Manifest.php (returns array)
 *  3. Bridge shipped with DoliNova: integrations/<module>/dolinova.manifest.json
 */
class DoliNovaManifestService
{
	/** @var DoliDB */
	private $db;
	/** @var User */
	private $user;
	/** @var Translate */
	private $langs;

	/**
	 * @param DoliDB    $db    DB
	 * @param User      $user  User
	 * @param Translate $langs Langs
	 */
	public function __construct($db, $user, $langs)
	{
		$this->db = $db;
		$this->user = $user;
		$this->langs = $langs;
	}

	/**
	 * All known manifests with status (active / disabled).
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function listExtensions()
	{
		$byModule = array();
		foreach ($this->candidatePaths() as $row) {
			$module = $row['module'];
			if (isset($byModule[$module])) {
				continue;
			}
			$parsed = $this->loadManifestFile($row['path'], $row['source']);
			if ($parsed === null) {
				continue;
			}
			$byModule[$module] = $parsed;
		}
		return array_values($byModule);
	}

	/**
	 * Active (compatible + module enabled) manifests only.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function listActive()
	{
		$out = array();
		foreach ($this->listExtensions() as $ext) {
			if (($ext['status'] ?? '') === 'active') {
				$out[] = $ext;
			}
		}
		return $out;
	}

	/**
	 * Overlay manifest object hints onto a catalog object row.
	 *
	 * @param array  $objectRow Catalog object
	 * @param string $element    Element key
	 * @return array
	 */
	public function enrichObject(array $objectRow, $element)
	{
		foreach ($this->listActive() as $ext) {
			$objects = isset($ext['manifest']['objects']) && is_array($ext['manifest']['objects']) ? $ext['manifest']['objects'] : array();
			if (!isset($objects[$element]) || !is_array($objects[$element])) {
				continue;
			}
			$hint = $objects[$element];
			if (!empty($hint['icon'])) {
				$objectRow['icon'] = (string) $hint['icon'];
			}
			if (isset($hint['offline']) && is_array($hint['offline'])) {
				if (array_key_exists('allowed', $hint['offline'])) {
					$objectRow['offline'] = !empty($hint['offline']['allowed']);
				}
				$objectRow['offlineProfile'] = isset($hint['offline']['defaultProfile']) ? (string) $hint['offline']['defaultProfile'] : null;
			}
			if (!empty($hint['views']) && is_array($hint['views'])) {
				$objectRow['views'] = array_values($hint['views']);
			}
			if (!empty($hint['help']) && is_array($hint['help'])) {
				$objectRow['help'] = $hint['help'];
			}
			$objectRow['extension'] = array(
				'module' => $ext['module'],
				'level' => 1,
			);
		}
		// attachTo → expose extension actions on core elements
		foreach ($this->listActive() as $ext) {
			$attach = isset($ext['manifest']['attachTo']) && is_array($ext['manifest']['attachTo']) ? $ext['manifest']['attachTo'] : array();
			if (in_array($element, $attach, true) || in_array($this->aliasElement($element), $attach, true)) {
				if (!isset($objectRow['attachedExtensions']) || !is_array($objectRow['attachedExtensions'])) {
					$objectRow['attachedExtensions'] = array();
				}
				$objectRow['attachedExtensions'][] = array(
					'module' => $ext['module'],
					'icon' => isset($ext['manifest']['icon']) ? $ext['manifest']['icon'] : null,
					'help' => isset($ext['manifest']['help']) ? $ext['manifest']['help'] : null,
				);
			}
		}
		return $objectRow;
	}

	/**
	 * Web components declared by active level-3 manifests.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function listWebComponents()
	{
		$out = array();
		foreach ($this->listActive() as $ext) {
			$wcs = isset($ext['manifest']['webComponents']) && is_array($ext['manifest']['webComponents']) ? $ext['manifest']['webComponents'] : array();
			foreach ($wcs as $wc) {
				if (!is_array($wc) || empty($wc['tag']) || empty($wc['script']) || empty($wc['route'])) {
					continue;
				}
				$out[] = array(
					'module' => $ext['module'],
					'tag' => (string) $wc['tag'],
					'script' => $this->publicScriptUrl($ext['module'], (string) $wc['script'], $ext['source']),
					'route' => (string) $wc['route'],
					'sdk' => isset($wc['sdk']) ? (string) $wc['sdk'] : '^1.0',
				);
			}
		}
		return $out;
	}

	/**
	 * @return array<int,array{module:string,path:string,source:string}>
	 */
	private function candidatePaths()
	{
		$rows = array();
		$customRoot = DOL_DOCUMENT_ROOT.'/custom';
		if (is_dir($customRoot)) {
			$dirs = @scandir($customRoot);
			if (is_array($dirs)) {
				foreach ($dirs as $name) {
					if ($name === '.' || $name === '..' || $name === 'dolinova' || !preg_match('/^[a-z0-9_]+$/', $name)) {
						continue;
					}
					$json = $customRoot.'/'.$name.'/dolinova.manifest.json';
					if (is_readable($json)) {
						$rows[] = array('module' => $name, 'path' => $json, 'source' => 'module');
					}
					$php = $customRoot.'/'.$name.'/class/dolinova/Manifest.php';
					if (is_readable($php)) {
						$rows[] = array('module' => $name, 'path' => $php, 'source' => 'module-php');
					}
				}
			}
		}
		$bridgeRoot = dol_buildpath('/dolinova/integrations', 0);
		if (is_dir($bridgeRoot)) {
			$dirs = @scandir($bridgeRoot);
			if (is_array($dirs)) {
				foreach ($dirs as $name) {
					if ($name === '.' || $name === '..' || !preg_match('/^[a-z0-9_]+$/', $name)) {
						continue;
					}
					$json = $bridgeRoot.'/'.$name.'/dolinova.manifest.json';
					if (is_readable($json)) {
						$rows[] = array('module' => $name, 'path' => $json, 'source' => 'bridge');
					}
				}
			}
		}
		return $rows;
	}

	/**
	 * @param string $path   File path
	 * @param string $source Source kind
	 * @return array<string,mixed>|null
	 */
	private function loadManifestFile($path, $source)
	{
		$data = null;
		if (substr($path, -4) === '.php') {
			$data = include $path;
			if (!is_array($data)) {
				return null;
			}
		} else {
			$raw = @file_get_contents($path);
			if ($raw === false || $raw === '') {
				return null;
			}
			$data = json_decode($raw, true);
			if (!is_array($data)) {
				return $this->disabledRow(basename(dirname($path)), $source, 'invalid_json', null);
			}
		}

		$module = isset($data['module']) ? (string) $data['module'] : '';
		if ($module === '' || !preg_match('/^[a-z0-9_]+$/', $module)) {
			$module = basename(dirname($path));
		}

		$error = $this->validate($data);
		if ($error !== null) {
			return $this->disabledRow($module, $source, $error, $data);
		}

		$dnVersion = dolinova_version();
		$min = isset($data['minDoliNova']) ? (string) $data['minDoliNova'] : '0';
		$max = isset($data['maxDoliNova']) ? (string) $data['maxDoliNova'] : null;
		if (version_compare($dnVersion, $min, '<')) {
			return $this->disabledRow($module, $source, 'min_dolinova', $data);
		}
		if ($max !== null && $max !== '' && version_compare($dnVersion, $max, '>')) {
			return $this->disabledRow($module, $source, 'max_dolinova', $data);
		}

		$enabled = function_exists('isModEnabled') ? isModEnabled($module) : false;
		$status = $enabled ? 'active' : 'module_disabled';

		return array(
			'module' => $module,
			'status' => $status,
			'reason' => $enabled ? null : 'module_disabled',
			'source' => $source,
			'level' => !empty($data['webComponents']) ? 3 : 1,
			'manifest' => $data,
		);
	}

	/**
	 * Soft validation (required keys + basic shapes).
	 *
	 * @param array $data Manifest
	 * @return string|null Error code
	 */
	private function validate(array $data)
	{
		if (empty($data['module']) || empty($data['minDoliNova'])) {
			return 'missing_required';
		}
		if (!preg_match('/^[a-z0-9_]+$/', (string) $data['module'])) {
			return 'bad_module';
		}
		if (!preg_match('/^\d+\.\d+(\.\d+)?$/', (string) $data['minDoliNova'])) {
			return 'bad_min_version';
		}
		if (isset($data['maxDoliNova']) && $data['maxDoliNova'] !== '' && !preg_match('/^\d+\.\d+(\.\d+)?$/', (string) $data['maxDoliNova'])) {
			return 'bad_max_version';
		}
		return null;
	}

	/**
	 * @param string     $module Module
	 * @param string     $source Source
	 * @param string     $reason Reason code
	 * @param array|null $data   Manifest if any
	 * @return array
	 */
	private function disabledRow($module, $source, $reason, $data)
	{
		return array(
			'module' => $module,
			'status' => 'disabled',
			'reason' => $reason,
			'source' => $source,
			'level' => (!empty($data['webComponents']) ? 3 : 1),
			'manifest' => is_array($data) ? $data : null,
		);
	}

	/**
	 * @param string $module Module dir
	 * @param string $script Relative script
	 * @param string $source Source
	 * @return string
	 */
	private function publicScriptUrl($module, $script, $source)
	{
		$script = ltrim(str_replace('..', '', $script), '/');
		if ($source === 'bridge') {
			return dol_buildpath('/dolinova/integrations/'.$module.'/'.$script, 1);
		}
		return dol_buildpath('/'.$module.'/'.$script, 1);
	}

	/**
	 * @param string $element Element
	 * @return string
	 */
	private function aliasElement($element)
	{
		static $aliases = array(
			'project' => 'projet',
			'projet' => 'project',
			'shipping' => 'expedition',
			'facture' => 'invoice',
		);
		return isset($aliases[$element]) ? $aliases[$element] : $element;
	}
}
