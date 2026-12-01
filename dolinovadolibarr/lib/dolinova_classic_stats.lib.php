<?php
/* Copyright (C) 2026 Aplose — MOD-31 classic-screen usage counters */

/**
 * @return array{pages:array<string,array{count:int,last:string}>,updated:?string}
 */
function dolinova_classic_stats_read()
{
	$raw = getDolGlobalString('DOLINOVA_CLASSIC_STATS', '');
	if ($raw === '') {
		return array('pages' => array(), 'updated' => null);
	}
	$data = json_decode($raw, true);
	if (!is_array($data) || !isset($data['pages']) || !is_array($data['pages'])) {
		return array('pages' => array(), 'updated' => null);
	}
	return array(
		'pages' => $data['pages'],
		'updated' => isset($data['updated']) ? (string) $data['updated'] : null,
	);
}

/**
 * Normalize a classic URL to a stable path key (no query noise except useful ids stripped).
 *
 * @param string $url Absolute or root-relative
 * @return string Path e.g. /admin/dict.php
 */
function dolinova_classic_stats_key($url)
{
	$url = trim((string) $url);
	if ($url === '') {
		return '';
	}
	$parts = parse_url($url);
	$path = isset($parts['path']) ? (string) $parts['path'] : $url;
	$root = defined('DOL_URL_ROOT') ? rtrim((string) DOL_URL_ROOT, '/') : '';
	if ($root !== '' && strpos($path, $root) === 0) {
		$path = substr($path, strlen($root));
		if ($path === '' || $path[0] !== '/') {
			$path = '/'.$path;
		}
	}
	// Drop dol_* chrome params; keep path only for aggregation
	return $path !== '' ? $path : '/';
}

/**
 * Increment hit counter for a classic page (instance-local, per entity const).
 *
 * @param DoliDB $db
 * @param string $url
 * @return array{success:bool,key:string,count:int}
 */
function dolinova_classic_stats_track($db, $url)
{
	global $conf;

	require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';

	$key = dolinova_classic_stats_key($url);
	if ($key === '' || strpos($key, '/dolinova/') !== false) {
		return array('success' => false, 'key' => $key, 'count' => 0);
	}

	$stats = dolinova_classic_stats_read();
	$pages = $stats['pages'];
	$count = isset($pages[$key]['count']) ? ((int) $pages[$key]['count'] + 1) : 1;
	$pages[$key] = array(
		'count' => $count,
		'last' => dol_print_date(dol_now(), 'standard'),
	);

	// Cap to top 100 by count to keep const size bounded
	uasort($pages, static function ($a, $b) {
		return ((int) ($b['count'] ?? 0)) <=> ((int) ($a['count'] ?? 0));
	});
	if (count($pages) > 100) {
		$pages = array_slice($pages, 0, 100, true);
	}

	$payload = json_encode(array(
		'pages' => $pages,
		'updated' => dol_print_date(dol_now(), 'standard'),
	), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
	if ($payload === false) {
		return array('success' => false, 'key' => $key, 'count' => $count);
	}

	dolibarr_set_const($db, 'DOLINOVA_CLASSIC_STATS', $payload, 'chaine', 0, '', $conf->entity);

	return array('success' => true, 'key' => $key, 'count' => $count);
}

/**
 * @return array{success:bool,pages:array<int,array{path:string,count:int,last:string}>,updated:?string,total:int}
 */
function dolinova_classic_stats_list()
{
	$stats = dolinova_classic_stats_read();
	$rows = array();
	$total = 0;
	foreach ($stats['pages'] as $path => $info) {
		$c = (int) ($info['count'] ?? 0);
		$total += $c;
		$rows[] = array(
			'path' => (string) $path,
			'count' => $c,
			'last' => (string) ($info['last'] ?? ''),
		);
	}
	usort($rows, static function ($a, $b) {
		return $b['count'] <=> $a['count'];
	});

	return array(
		'success' => true,
		'pages' => $rows,
		'updated' => $stats['updated'],
		'total' => $total,
	);
}
