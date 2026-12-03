<?php
/* Copyright (C) 2026 Aplose <https://www.aplose.fr>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * \file       lib/dolinova.lib.php
 * \ingroup    dolinova
 * \brief      Shared helpers of the DoliNova module (URLs, tokens, rights, dates)
 */

/** Gateway contract version implemented by this module (docs/specifications/01-contrat-gateway.md). */
if (!defined('DOLINOVA_CONTRACT_VERSION')) {
	define('DOLINOVA_CONTRACT_VERSION', 1);
}

/**
 * Module version, read from the module descriptor (single source of truth).
 *
 * @return string
 */
function dolinova_version()
{
	static $version = null;
	if ($version !== null) {
		return $version;
	}
	$version = '0.0.0';
	$file = dol_buildpath('/dolinova/core/modules/modDoliNova.class.php', 0);
	if (is_readable($file) && preg_match("/->version\s*=\s*'([^']+)'/", (string) file_get_contents($file), $m)) {
		$version = $m[1];
	}
	return $version;
}

/**
 * URL path (no host) of a file of the module, working in htdocs/custom and htdocs.
 *
 * @param string $path Path inside module, starting with '/' (ex: '/public/gateway.php')
 * @return string
 */
function dolinova_url($path = '')
{
	return dol_buildpath('/dolinova'.$path, 1);
}

/**
 * Filesystem path of a file of the module.
 *
 * @param string $path Path inside module, starting with '/'
 * @return string
 */
function dolinova_path($path = '')
{
	return dol_buildpath('/dolinova'.$path, 0);
}

/**
 * Public origin (scheme://host[:port]) as seen by the client.
 *
 * @return string
 */
function dolinova_public_origin()
{
	$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
		|| ((int) ($_SERVER['SERVER_PORT'] ?? 0) === 443)
		|| (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
	$host = isset($_SERVER['HTTP_HOST']) ? (string) $_SERVER['HTTP_HOST'] : '';
	if ($host !== '' && preg_match('/^[A-Za-z0-9.\-\[\]:]+$/', $host)) {
		return ($https ? 'https' : 'http').'://'.$host;
	}
	return rtrim((string) DOL_MAIN_URL_ROOT, '/');
}

/**
 * Absolute public URL of a module file.
 *
 * @param string $path Path inside module, starting with '/'
 * @return string
 */
function dolinova_public_url($path = '')
{
	return dolinova_public_origin().dolinova_url($path);
}

/**
 * Cryptographically secure random token (hex).
 *
 * @param int $bytes Number of random bytes (hex length = 2 x $bytes)
 * @return string
 */
function dolinova_random_token($bytes = 32)
{
	return bin2hex(random_bytes(max(8, (int) $bytes)));
}

/**
 * Random 6 digit pairing code.
 *
 * @return string
 */
function dolinova_random_pairing_code()
{
	return str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
}

/**
 * Hash of a high entropy token (link token, device token).
 *
 * @param string $token Plain token
 * @return string
 */
function dolinova_hash_token($token)
{
	return hash('sha256', (string) $token);
}

/**
 * Keyed hash of a low entropy secret (6 digit pairing code): a plain hash of 10^6 values
 * would be reversible in milliseconds, so the instance unique id is mixed in (SEC-14).
 *
 * @param string $code Plain code
 * @return string
 */
function dolinova_hash_code($code)
{
	global $conf;

	$secret = '';
	if (isset($conf->file) && !empty($conf->file->instance_unique_id)) {
		$secret = (string) $conf->file->instance_unique_id;
	}
	return hash_hmac('sha256', trim((string) $code), 'dolinova-pairing|'.$secret);
}

/**
 * Client IP address (REMOTE_ADDR only: forwarded headers are spoofable).
 *
 * @return string
 */
function dolinova_client_ip()
{
	return isset($_SERVER['REMOTE_ADDR']) ? substr((string) $_SERVER['REMOTE_ADDR'], 0, 64) : '0.0.0.0';
}

/**
 * Unix timestamp to ISO 8601 UTC ("2026-12-01T09:12:00Z").
 *
 * @param int|null $ts Unix timestamp
 * @return string|null
 */
function dolinova_iso($ts)
{
	if ($ts === null || $ts === '' || $ts === false) {
		return null;
	}
	return gmdate('Y-m-d\TH:i:s\Z', (int) $ts);
}

/**
 * ISO 8601 / SQL date string to unix timestamp.
 *
 * @param mixed $value Date string
 * @return int|null
 */
function dolinova_parse_iso($value)
{
	if (!is_string($value) || trim($value) === '') {
		return null;
	}
	$value = trim($value);
	// Dates without timezone are considered UTC
	if (!preg_match('/(Z|[+\-]\d{2}:?\d{2})$/i', $value) && preg_match('/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}(:\d{2})?$/', $value)) {
		$value .= 'Z';
	}
	$ts = strtotime($value);
	return $ts === false ? null : (int) $ts;
}

/**
 * Check an UUID string (any version: clients generate v7).
 *
 * @param mixed $value Value to test
 * @return bool
 */
function dolinova_is_uuid($value)
{
	return is_string($value) && (bool) preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $value);
}

/**
 * Can the user use the DoliNova interface?
 *
 * @param User $user User
 * @return bool
 */
function dolinova_user_can_use($user)
{
	return !empty($user->id) && $user->hasRight('dolinova', 'use');
}

/**
 * Can the user manage devices and invitations of every user (revocation)?
 *
 * @param User $user User
 * @return bool
 */
function dolinova_user_can_manage_devices($user)
{
	return !empty($user->id) && ($user->hasRight('dolinova', 'device', 'manage'));
}

/**
 * Can the user create invitations (for himself, or for anybody when manager)?
 *
 * @param User $user User
 * @return bool
 */
function dolinova_user_can_pair($user)
{
	return !empty($user->id) && ($user->hasRight('dolinova', 'device', 'pair') || $user->hasRight('dolinova', 'device', 'manage'));
}

/**
 * Is a user member of one of the groups allowed to pair devices (DOLINOVA_DEVICE_MODE_GROUPS)?
 * Empty setting = everybody.
 *
 * @param DoliDB $db      Database handler
 * @param int    $fk_user User id
 * @return bool
 */
function dolinova_user_in_pairing_groups($db, $fk_user)
{
	$setting = trim(getDolGlobalString('DOLINOVA_DEVICE_MODE_GROUPS'));
	if ($setting === '') {
		return true;
	}
	$ids = array();
	foreach (explode(',', $setting) as $part) {
		$part = (int) trim($part);
		if ($part > 0) {
			$ids[] = $part;
		}
	}
	if (empty($ids)) {
		return true;
	}
	global $conf;
	$sql = "SELECT COUNT(*) as nb FROM ".$db->prefix()."usergroup_user";
	$sql .= " WHERE fk_user = ".((int) $fk_user)." AND fk_usergroup IN (".$db->sanitize(implode(',', $ids)).")";
	// Scope membership to current entity (and entity 0 transverse links when present).
	$sql .= " AND entity IN (0, ".((int) $conf->entity).")";
	$res = $db->query($sql);
	if (!$res) {
		return false;
	}
	$obj = $db->fetch_object($res);
	return $obj && (int) $obj->nb > 0;
}

/**
 * Directory of temporary files of the module (rate limit counters).
 *
 * @return string
 */
function dolinova_temp_dir()
{
	$dir = DOL_DATA_ROOT.'/dolinova/temp';
	dol_mkdir($dir);
	return $dir;
}

/**
 * Resolve a document file path for an object, honouring entity-scoped data dirs.
 *
 * @param object $object Dolibarr object with last_main_doc / entity
 * @return string Absolute path (may not exist)
 */
function dolinova_resolve_doc_path($object)
{
	global $conf;

	$rel = '';
	if (is_object($object) && !empty($object->last_main_doc)) {
		$rel = (string) $object->last_main_doc;
	}
	if ($rel === '') {
		return '';
	}
	if (strpos($rel, DOL_DATA_ROOT) === 0) {
		return $rel;
	}
	$full = DOL_DATA_ROOT.'/'.ltrim($rel, '/');
	if (is_readable($full)) {
		return $full;
	}
	$entity = 0;
	if (is_object($object) && !empty($object->entity)) {
		$entity = (int) $object->entity;
	} elseif (!empty($conf->entity)) {
		$entity = (int) $conf->entity;
	}
	if ($entity > 1) {
		$alt = DOL_DATA_ROOT.'/'.$entity.'/'.ltrim($rel, '/');
		if (is_readable($alt)) {
			return $alt;
		}
		// Prefer entity-scoped layout even if the file is not there yet
		return $alt;
	}
	return $full;
}

/**
 * Super-admin: Dolibarr admin with user.entity = 0 (all entities).
 *
 * @param User|null $userObj
 * @return bool
 */
function dolinova_is_super_admin($userObj = null)
{
	global $user;
	$u = $userObj !== null ? $userObj : $user;
	return is_object($u) && !empty($u->admin) && (int) $u->entity === 0;
}

/**
 * Entity admin: Dolibarr admin bound to one entity (1, 2, …).
 *
 * @param User|null $userObj
 * @return bool
 */
function dolinova_is_entity_admin($userObj = null)
{
	global $user;
	$u = $userObj !== null ? $userObj : $user;
	return is_object($u) && !empty($u->admin) && (int) $u->entity > 0;
}

/**
 * Any Dolibarr admin (super or entity-scoped), or DoliNova admin right.
 *
 * @param User|null $userObj
 * @return bool
 */
function dolinova_is_any_admin($userObj = null)
{
	global $user;
	$u = $userObj !== null ? $userObj : $user;
	if (!is_object($u)) {
		return false;
	}
	if (!empty($u->admin)) {
		return true;
	}
	return (bool) $u->hasRight('dolinova', 'admin');
}

/**
 * Can the actor administer the given user row (entity isolation)?
 * Super-admin: yes. Entity-admin / others: only users of the current conf entity (never entity 0).
 *
 * @param User $actor
 * @param int  $targetUserEntity llx_user.entity of the target
 * @return bool
 */
function dolinova_can_admin_user_entity($actor, $targetUserEntity)
{
	global $conf;
	$targetUserEntity = (int) $targetUserEntity;
	if (dolinova_is_super_admin($actor)) {
		return true;
	}
	// Entity admins never manage global (entity 0) users
	if ($targetUserEntity === 0) {
		return false;
	}
	return $targetUserEntity === (int) $conf->entity;
}

/**
 * Path suitable for MAIN_LANDING_PAGE (relative to htdocs / for dol_buildpath).
 *
 * @return string e.g. /custom/dolinova/index.php
 */
function dolinova_landing_page_path()
{
	$url = dol_buildpath('/dolinova/index.php', 1);
	$path = parse_url($url, PHP_URL_PATH);
	if (!is_string($path) || $path === '') {
		$path = (string) $url;
	}
	if ($path !== '' && $path[0] !== '/') {
		$path = '/'.$path;
	}
	return $path;
}

/**
 * Keep Dolibarr MAIN_LANDING_PAGE in sync with DOLINOVA_DEFAULT_UI (post-login redirect + Home menu).
 *
 * @param DoliDB $db
 * @param int    $enabled 1 to point landing to DoliNova, 0 to clear if it was ours
 * @return void
 */
function dolinova_sync_landing_page($db, $enabled)
{
	global $conf;
	require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
	$entity = (int) $conf->entity;
	$landing = dolinova_landing_page_path();
	$current = getDolGlobalString('MAIN_LANDING_PAGE');
	if ($enabled) {
		dolibarr_set_const($db, 'MAIN_LANDING_PAGE', $landing, 'chaine', 0, 'DoliNova default UI', $entity);
		return;
	}
	if ($current !== '' && (strpos($current, 'dolinova') !== false)) {
		dolibarr_del_const($db, 'MAIN_LANDING_PAGE', $entity);
	}
}

/**
 * Portable table existence check (no SHOW TABLES).
 *
 * @param DoliDB $db
 * @param string $tableWithoutPrefix Table name without MAIN_DB_PREFIX
 * @return bool
 */
function dolinova_table_exists($db, $tableWithoutPrefix)
{
	$table = $db->prefix().preg_replace('/[^a-z0-9_]/i', '', (string) $tableWithoutPrefix);
	if ($table === '' || $table === $db->prefix()) {
		return false;
	}
	if (method_exists($db, 'DDLDescTable')) {
		$res = $db->DDLDescTable($table);
		return $res && $db->num_rows($res) > 0;
	}
	$res = $db->query("SELECT 1 FROM ".$table." WHERE 1 = 0");
	return (bool) $res;
}

/**
 * Portable column list for a table (no SHOW COLUMNS).
 *
 * @param DoliDB $db
 * @param string $tableWithoutPrefix Table name without MAIN_DB_PREFIX
 * @return string[]
 */
function dolinova_table_columns($db, $tableWithoutPrefix)
{
	$table = $db->prefix().preg_replace('/[^a-z0-9_]/i', '', (string) $tableWithoutPrefix);
	$cols = array();
	if ($table === '' || $table === $db->prefix() || !method_exists($db, 'DDLDescTable')) {
		return $cols;
	}
	$res = $db->DDLDescTable($table);
	if ($res) {
		while ($obj = $db->fetch_object($res)) {
			foreach (array('Field', 'field', 'column_name', 'COLUMN_NAME') as $k) {
				if (isset($obj->$k)) {
					$cols[] = (string) $obj->$k;
					break;
				}
			}
		}
	}
	return $cols;
}

/**
 * @param DoliDB $db
 * @param string $tableWithoutPrefix
 * @param string $column
 * @return bool
 */
function dolinova_table_has_column($db, $tableWithoutPrefix, $column)
{
	$column = (string) $column;
	if ($column === '') {
		return false;
	}
	return in_array($column, dolinova_table_columns($db, $tableWithoutPrefix), true);
}

/**
 * Validate a Dolibarr CSRF token (same rules as the gateway session write path).
 * No-op when MAIN_SECURITY_CSRF_WITH_TOKEN is off, or under CLI / NOSESSION harnesses.
 *
 * @param string $token
 * @return bool True when the token is acceptable
 */
function dolinova_csrf_token_valid($token)
{
	if (!getDolGlobalInt('MAIN_SECURITY_CSRF_WITH_TOKEN')) {
		return true;
	}
	if (PHP_SAPI === 'cli' || defined('NOSESSION')) {
		return true;
	}
	$token = (string) $token;
	if ($token === '') {
		return false;
	}
	foreach (array(currentToken(), newToken()) as $candidate) {
		if ($candidate !== '' && hash_equals((string) $candidate, $token)) {
			return true;
		}
	}
	return false;
}

/**
 * Compatibility layer matching the installed Dolibarr major version (highest compat/v<N> with N <= major).
 *
 * @return DoliNovaCompatInterface
 */
function dolinova_compat()
{
	static $compat = null;
	if ($compat !== null) {
		return $compat;
	}
	$major = defined('DOL_VERSION') ? (int) DOL_VERSION : 24;
	$best = 0;
	$compatRoot = dolinova_path('/compat');
	foreach (glob(rtrim($compatRoot, '/').'/v*', GLOB_ONLYDIR) ?: array() as $dir) {
		if (preg_match('/\/v(\d+)$/', $dir, $m) && (int) $m[1] <= $major && (int) $m[1] > $best && is_readable($dir.'/Compat.php')) {
			$best = (int) $m[1];
		}
	}
	if ($best === 0) {
		$best = 24;
	}
	dol_include_once('/dolinova/compat/v'.$best.'/Compat.php');
	$class = 'DoliNovaCompatV'.$best;
	$compat = new $class();
	return $compat;
}
