<?php
/* Copyright (C) 2026 Aplose — screen field layout helpers for DoliNova */

/**
 * Load entity-scoped layout content for an element (all contexts stored in one JSON doc).
 *
 * Content shape:
 * {
 *   "fields": {
 *     "nom": {
 *       "used": true,
 *       "required": true,
 *       "readonly": false,
 *       "position": 10,
 *       "section": "main",
 *       "contexts": { "list": true, "card": true, "create": true, "edit": true }
 *     }
 *   }
 * }
 *
 * @param DoliDB $db
 * @param string $element
 * @param int    $entity
 * @return array{rowid:?int,version:int,content:array,hash:string}
 */
function dolinova_layout_get($db, $element, $entity = 0)
{
	global $conf;
	$entity = $entity > 0 ? (int) $entity : (int) $conf->entity;
	$element = preg_replace('/[^a-z0-9_]/', '', strtolower((string) $element));
	$sql = "SELECT rowid, version, content FROM ".$db->prefix()."dolinova_layout"
		." WHERE entity = ".((int) $entity)
		." AND element = '".$db->escape($element)."'"
		." AND context = ''"
		." AND scope = 'entity'"
		." AND fk_scope = 0";
	$res = $db->query($sql);
	if ($res && ($obj = $db->fetch_object($res))) {
		$content = json_decode((string) $obj->content, true);
		if (!is_array($content)) {
			$content = array('fields' => array());
		}
		if (!isset($content['fields']) || !is_array($content['fields'])) {
			$content['fields'] = array();
		}
		$hash = sha1((string) $obj->content);
		return array(
			'rowid' => (int) $obj->rowid,
			'version' => (int) $obj->version,
			'content' => $content,
			'hash' => $hash,
		);
	}
	return array('rowid' => null, 'version' => 0, 'content' => array('fields' => array()), 'hash' => sha1(''));
}

/**
 * Map of field keys that are mandatory on the Dolibarr / descriptor side (cannot be unused).
 *
 * @param DoliDB    $db
 * @param User      $user
 * @param Translate $langs
 * @param string    $element
 * @return array<string,true>
 */
function dolinova_layout_required_keys($db, $user, $langs, $element)
{
	dol_include_once('/dolinova/class/descriptormanager.class.php');
	$manager = new DoliNovaDescriptorManager($db, $user, $langs);
	$catalog = $manager->buildFieldsCatalog($element);
	$keys = array();
	if ($catalog && !empty($catalog['fields']) && is_array($catalog['fields'])) {
		foreach ($catalog['fields'] as $field) {
			if (!empty($field['required']) && !empty($field['key'])) {
				$keys[(string) $field['key']] = true;
			}
		}
	}
	return $keys;
}

/**
 * Save entity-scoped layout for an element.
 *
 * @param DoliDB $db
 * @param string $element
 * @param array  $content
 * @param User   $user
 * @param int    $entity
 * @return array{success:bool,version?:int,hash?:string,error?:string}
 */
function dolinova_layout_save($db, $element, array $content, $user, $entity = 0)
{
	global $conf, $langs;
	$entity = $entity > 0 ? (int) $entity : (int) $conf->entity;
	$element = preg_replace('/[^a-z0-9_]/', '', strtolower((string) $element));
	if ($element === '') {
		return array('success' => false, 'error' => 'BAD_ELEMENT');
	}
	if (!isset($content['fields']) || !is_array($content['fields'])) {
		$content = array('fields' => array());
	}
	$mandatory = dolinova_layout_required_keys($db, $user, $langs, $element);
	// Sanitize field overrides
	$clean = array('fields' => array());
	foreach ($content['fields'] as $key => $ov) {
		$key = (string) $key;
		if ($key === '' || !is_array($ov)) {
			continue;
		}
		$isMandatory = !empty($mandatory[$key]);
		$entry = array();
		if (array_key_exists('used', $ov) || $isMandatory) {
			// Mandatory Dolibarr fields can never be switched off.
			$entry['used'] = $isMandatory ? true : !empty($ov['used']);
		}
		if (array_key_exists('required', $ov) || $isMandatory) {
			// Can only harden — never soften a server-side required.
			$entry['required'] = $isMandatory ? true : !empty($ov['required']);
		}
		if (array_key_exists('readonly', $ov)) {
			$entry['readonly'] = !empty($ov['readonly']);
		}
		if (isset($ov['position'])) {
			$entry['position'] = (int) $ov['position'];
		}
		if (isset($ov['section']) && is_string($ov['section'])) {
			$entry['section'] = preg_replace('/[^a-z0-9_]/', '', $ov['section']);
		}
		if (isset($ov['contexts']) && is_array($ov['contexts'])) {
			$contexts = array();
			foreach (array('list', 'card', 'create', 'edit', 'mobile-list', 'mobile-card') as $ctx) {
				if (array_key_exists($ctx, $ov['contexts'])) {
					$contexts[$ctx] = !empty($ov['contexts'][$ctx]);
				}
			}
			if ($isMandatory) {
				// Keep create/edit so the field cannot be hidden from write forms.
				$contexts['create'] = true;
				$contexts['edit'] = true;
			}
			if ($contexts) {
				$entry['contexts'] = $contexts;
			}
		} elseif ($isMandatory) {
			$entry['contexts'] = array('create' => true, 'edit' => true);
		}
		if ($entry) {
			$clean['fields'][$key] = $entry;
		}
	}
	$json = json_encode($clean, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	if ($json === false) {
		return array('success' => false, 'error' => 'JSON_ENCODE_FAILED');
	}
	$now = dol_now();
	$existing = dolinova_layout_get($db, $element, $entity);
	if ($existing['rowid']) {
		$sql = "UPDATE ".$db->prefix()."dolinova_layout SET"
			." version = ".(((int) $existing['version']) + 1).","
			." content = '".$db->escape($json)."',"
			." fk_user_modif = ".((int) $user->id)
			." WHERE rowid = ".((int) $existing['rowid']);
		$res = $db->query($sql);
		if (!$res) {
			return array('success' => false, 'error' => $db->lasterror());
		}
		$version = ((int) $existing['version']) + 1;
	} else {
		$sql = "INSERT INTO ".$db->prefix()."dolinova_layout"
			." (entity, element, context, scope, fk_scope, version, content, fk_user_modif, date_creation)"
			." VALUES ("
			.((int) $entity).","
			." '".$db->escape($element)."',"
			." '',"
			." 'entity',"
			." 0,"
			." 1,"
			." '".$db->escape($json)."',"
			." ".((int) $user->id).","
			." '".$db->idate($now)."'"
			.")";
		$res = $db->query($sql);
		if (!$res) {
			return array('success' => false, 'error' => $db->lasterror());
		}
		$version = 1;
	}
	return array('success' => true, 'version' => $version, 'hash' => sha1($json));
}

/**
 * Apply layout overrides onto collected field definitions (mutates $defs).
 * MET rules: cannot soften required; used=false drops field unless required.
 *
 * @param array       $defs    key => field def
 * @param array       $content layout content
 * @param string|null $context schema context filter
 * @return array
 */
function dolinova_layout_apply(array $defs, array $content, $context = null)
{
	$fields = isset($content['fields']) && is_array($content['fields']) ? $content['fields'] : array();
	$out = array();
	foreach ($defs as $key => $def) {
		$ov = isset($fields[$key]) && is_array($fields[$key]) ? $fields[$key] : null;
		if ($ov) {
			$baseRequired = !empty($def['required']);
			if (array_key_exists('required', $ov)) {
				// Can only harden
				$def['required'] = $baseRequired || !empty($ov['required']);
			}
			if (array_key_exists('readonly', $ov)) {
				$def['readonly'] = !empty($ov['readonly']) || !empty($def['noteditable']);
			}
			if (isset($ov['position'])) {
				$def['position'] = (int) $ov['position'];
			}
			if (!empty($ov['section'])) {
				$def['section'] = (string) $ov['section'];
			}
			if (isset($ov['contexts']) && is_array($ov['contexts'])) {
				$contexts = array();
				foreach (array('list', 'card', 'create', 'edit', 'mobile-list', 'mobile-card') as $ctx) {
					if (array_key_exists($ctx, $ov['contexts'])) {
						if (!empty($ov['contexts'][$ctx])) {
							$contexts[] = $ctx;
						}
					} elseif (in_array($ctx, array('list', 'card', 'create', 'edit'), true)
						&& in_array($ctx, isset($def['contexts']) ? $def['contexts'] : array(), true)) {
						$contexts[] = $ctx;
					}
				}
				// Mandatory fields must stay on create/edit even if the layout tried to clear them.
				if ($baseRequired) {
					foreach (array('create', 'edit') as $must) {
						if (!in_array($must, $contexts, true)) {
							$contexts[] = $must;
						}
					}
				}
				$def['contexts'] = $contexts;
				$def['_layout_contexts_ov'] = $ov['contexts'];
			}
			if (array_key_exists('used', $ov) && empty($ov['used']) && empty($def['required'])) {
				continue; // unused and not mandatory
			}
		}
		if ($context !== null) {
			$contexts = isset($def['contexts']) && is_array($def['contexts']) ? $def['contexts'] : array();
			if (!in_array($context, $contexts, true)) {
				$ovCtx = isset($def['_layout_contexts_ov']) && is_array($def['_layout_contexts_ov']) ? $def['_layout_contexts_ov'] : array();
				// Explicit mobile off: do not fall back to desktop counterpart
				if (($context === 'mobile-list' || $context === 'mobile-card') && array_key_exists($context, $ovCtx)) {
					continue;
				}
				$fallback = ($context === 'mobile-list') ? 'list' : (($context === 'mobile-card') ? 'card' : null);
				if ($fallback === null || !in_array($fallback, $contexts, true)) {
					continue;
				}
			}
		}
		unset($def['_layout_contexts_ov']);
		$def['visible'] = true;
		$out[$key] = $def;
	}
	uasort($out, function ($a, $b) {
		if ($a['position'] === $b['position']) {
			return strcmp($a['key'], $b['key']);
		}
		return $a['position'] <=> $b['position'];
	});
	return $out;
}
