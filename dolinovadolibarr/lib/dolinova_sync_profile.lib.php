<?php
/* Copyright (C) 2026 Aplose <https://www.aplose.fr>
 *
 * Sync profile "default": which offline elements are pulled and with which scope.
 */

/**
 * Default sync profile (OFF-01).
 *
 * @return array{elements:string[],activeOnly:bool,monthsRecent:int,scopes:array<string,string>}
 */
function dolinova_sync_profile_default()
{
	$raw = getDolGlobalString('DOLINOVA_SYNC_PROFILE_DEFAULT');
	$decoded = $raw !== '' ? json_decode($raw, true) : null;
	if (!is_array($decoded)) {
		return array(
			'elements' => array(),
			'activeOnly' => true,
			'monthsRecent' => 12,
			'scopes' => array(),
		);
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
	$scopes = array();
	if (!empty($decoded['scopes']) && is_array($decoded['scopes'])) {
		foreach ($decoded['scopes'] as $el => $scope) {
			$el = preg_replace('/[^a-z0-9_]/', '', strtolower((string) $el));
			$scope = preg_replace('/[^a-z0-9_]/', '', strtolower((string) $scope));
			if ($el !== '' && $scope !== '') {
				$scopes[$el] = $scope;
			}
		}
	}
	$months = isset($decoded['monthsRecent']) ? (int) $decoded['monthsRecent'] : 12;
	if ($months < 1) {
		$months = 1;
	}
	if ($months > 120) {
		$months = 120;
	}
	return array(
		'elements' => array_values(array_unique($elements)),
		'activeOnly' => !isset($decoded['activeOnly']) || !empty($decoded['activeOnly']),
		'monthsRecent' => $months,
		'scopes' => $scopes,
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

/**
 * Resolve the effective offline scope for an element (profile override → descriptor default).
 *
 * @param array $profile
 * @param array $descriptor
 * @return string all|active|mine_active|recent|mine_recent
 */
function dolinova_sync_profile_scope(array $profile, array $descriptor)
{
	$el = isset($descriptor['element']) ? (string) $descriptor['element'] : '';
	if ($el !== '' && !empty($profile['scopes'][$el])) {
		return (string) $profile['scopes'][$el];
	}
	if (!empty($descriptor['offline']['defaultScope'])) {
		return (string) $descriptor['offline']['defaultScope'];
	}
	return !empty($profile['activeOnly']) ? 'active' : 'all';
}

/**
 * Extra SQL filters for an offline scope (recent months). Active filtering is done by the caller
 * when the object fields expose a status column.
 *
 * @param DoliDB $db
 * @param array  $descriptor
 * @param string $scope
 * @param int    $monthsRecent
 * @param string $alias table alias
 * @return string
 */
function dolinova_sync_profile_scope_sql($db, array $descriptor, $scope, $monthsRecent, $alias = 's')
{
	$a = preg_replace('/[^a-z0-9_]/i', '', $alias);
	$sql = '';
	$scope = (string) $scope;

	if (strpos($scope, 'recent') !== false && !empty($descriptor['offline']['dateField'])) {
		$col = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $descriptor['offline']['dateField']);
		$months = max(1, min(120, (int) $monthsRecent));
		if ($col !== '') {
			$since = dol_now() - ($months * 30 * 86400); // approximate month window
			$sql .= " AND ".$a.".".$col." >= '".$db->idate($since)."'";
		}
	}

	return $sql;
}
