<?php
/* Copyright (C) 2026 Aplose <https://www.aplose.fr>
 *
 * Sync profile "default": which offline elements are pulled.
 */

/**
 * @return array{elements:string[],activeOnly:bool}
 */
function dolinova_sync_profile_default()
{
	$raw = getDolGlobalString('DOLINOVA_SYNC_PROFILE_DEFAULT');
	$decoded = $raw !== '' ? json_decode($raw, true) : null;
	if (!is_array($decoded)) {
		return array('elements' => array(), 'activeOnly' => true);
	}
	$elements = array();
	if (!empty($decoded['elements']) && is_array($decoded['elements'])) {
		foreach ($decoded['elements'] as $el) {
			$el = preg_replace('/[^a-z0-9_]/', '', strtolower((string) $el));
			if ($el !== '') {
				$elements[] = $el;
			}
		}
	}
	return array(
		'elements' => array_values(array_unique($elements)),
		'activeOnly' => !isset($decoded['activeOnly']) || !empty($decoded['activeOnly']),
	);
}

/**
 * Empty elements list means "all offline-exposed elements".
 *
 * @param array $profile
 * @param array $offlineDescriptors list of descriptor arrays
 * @return array filtered descriptors
 */
function dolinova_sync_profile_filter_descriptors(array $profile, array $offlineDescriptors)
{
	$wanted = isset($profile['elements']) ? $profile['elements'] : array();
	if (empty($wanted)) {
		return $offlineDescriptors;
	}
	$out = array();
	foreach ($offlineDescriptors as $d) {
		if (in_array($d['element'], $wanted, true)) {
			$out[] = $d;
		}
	}
	return $out;
}
