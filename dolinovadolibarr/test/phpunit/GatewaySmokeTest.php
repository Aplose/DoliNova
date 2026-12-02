<?php
/**
 * Minimal smoke tests for the Lot 0 gateway (+ multi-entity envelope checks).
 * php custom/dolinova/test/phpunit/GatewaySmokeTest.php
 */
if (PHP_SAPI !== 'cli') {
	exit(1);
}

define('NOLOGIN', 1);
define('NOCSRFCHECK', 1);
define('NOTOKENRENEWAL', 1);
define('NOREQUIREMENU', 1);
define('NOREQUIREHTML', 1);
define('NOREQUIREAJAX', 1);
define('NOSESSION', 1);

$res = @include '/home/oandrade/git-repos/dolinovadev/htdocs/main.inc.php';
if (!$res) {
	fwrite(STDERR, "main.inc.php failed\n");
	exit(1);
}

require_once DOL_DOCUMENT_ROOT.'/user/class/user.class.php';
require_once DOL_DOCUMENT_ROOT.'/custom/dolinova/class/gateway.class.php';

$fail = 0;
function assert_true($cond, $msg)
{
	global $fail;
	if ($cond) {
		echo "OK  $msg\n";
	} else {
		echo "FAIL $msg\n";
		$fail++;
	}
}

function dn_uuid()
{
	$data = random_bytes(16);
	$data[6] = chr((ord($data[6]) & 0x0f) | 0x70); // version 7-ish
	$data[8] = chr((ord($data[8]) & 0x3f) | 0x80);
	$h = bin2hex($data);
	return sprintf('%s-%s-%s-%s-%s', substr($h, 0, 8), substr($h, 8, 4), substr($h, 12, 4), substr($h, 16, 4), substr($h, 20, 12));
}

$user = new User($db);
$user->fetch(1);
$user->getrights();
$langs->loadLangs(array('dolinova@dolinova', 'companies'));

$entity = isset($conf->entity) ? (int) $conf->entity : 1;
$gw = new DoliNovaGateway($db, $user, $langs, 'session');

$r = $gw->handleRequest(array('v' => 1, 'action' => 'session.whoami', 'entity' => $entity));
assert_true(!empty($r['ok']), 'session.whoami ok');
assert_true(($r['data']['user']['login'] ?? '') === 'admin', 'whoami login');

$r = $gw->handleRaw(json_encode(array('v' => 99, 'action' => 'session.whoami', 'entity' => $entity)), 'POST');
assert_true(empty($r['ok']) && ($r['errors'][0]['code'] ?? '') === 'CLIENT_OUTDATED', 'CLIENT_OUTDATED');

$r = $gw->handleRequest(array('v' => 1, 'action' => 'object.list', 'element' => 'societe', 'entity' => $entity, 'params' => array('limit' => 5)));
assert_true(!empty($r['ok']) && ($r['data']['total'] ?? 0) >= 200, 'object.list >=200');

// N5: write without entity → ENTITY_MISMATCH (assertEntityMatch throws before executeWrite → use handleRaw)
$r = $gw->handleRaw(json_encode(array(
	'v' => 1,
	'action' => 'object.create',
	'element' => 'societe',
	'opId' => dn_uuid(),
	'params' => array(
		'localId' => 'tmp:dev_SMK:societe:'.random_int(1, 99999),
		'values' => array('nom' => 'NoEntity', 'client' => 1, 'code_client' => 'auto', 'fk_stcomm' => 0),
	),
)), 'POST');
assert_true(empty($r['ok']) && ($r['errors'][0]['code'] ?? '') === 'ENTITY_MISMATCH', 'create without entity → ENTITY_MISMATCH');

// Wrong entity → ENTITY_MISMATCH
$r = $gw->handleRaw(json_encode(array(
	'v' => 1,
	'action' => 'object.create',
	'element' => 'societe',
	'entity' => $entity + 999,
	'opId' => dn_uuid(),
	'params' => array(
		'localId' => 'tmp:dev_SMK:societe:'.random_int(1, 99999),
		'values' => array('nom' => 'WrongEntity', 'client' => 1, 'code_client' => 'auto', 'fk_stcomm' => 0),
	),
)), 'POST');
assert_true(empty($r['ok']) && ($r['errors'][0]['code'] ?? '') === 'ENTITY_MISMATCH', 'create wrong entity → ENTITY_MISMATCH');

$opId = dn_uuid();
$req = array(
	'v' => 1,
	'action' => 'object.create',
	'element' => 'societe',
	'entity' => $entity,
	'opId' => $opId,
	'params' => array(
		'localId' => 'tmp:dev_SMK:societe:'.random_int(1, 99999),
		'values' => array('nom' => 'Smoke '.dol_print_date(dol_now(), 'dayhourlog'), 'client' => 1, 'code_client' => 'auto', 'fk_stcomm' => 0),
	),
);
$r1 = $gw->handleRequest($req);
assert_true(!empty($r1['ok']) && !empty($r1['data']['id']), 'object.create: '.json_encode($r1['errors'] ?? array()));
$r2 = $gw->handleRequest($req);
assert_true(!empty($r2['ok']) && (int) $r2['data']['id'] === (int) $r1['data']['id'], 'idempotent create');

// N1: sync.push forwards entity to nested ops
$pushOpId = dn_uuid();
$localId = 'tmp:dev_SMK:societe:'.random_int(1, 99999);
$r = $gw->handleRequest(array(
	'v' => 1,
	'action' => 'sync.push',
	'entity' => $entity,
	'params' => array(
		'operations' => array(
			array(
				'opId' => $pushOpId,
				'seq' => 1,
				'action' => 'object.create',
				'element' => 'societe',
				'entity' => $entity,
				'localId' => $localId,
				'params' => array(
					'localId' => $localId,
					'values' => array('nom' => 'PushSmoke '.dol_print_date(dol_now(), 'dayhourlog'), 'client' => 1, 'code_client' => 'auto', 'fk_stcomm' => 0),
				),
				'dependsOn' => array(),
			),
		),
	),
));
assert_true(!empty($r['ok']), 'sync.push ok: '.json_encode($r['errors'] ?? array()));
$results = $r['data']['results'] ?? array();
assert_true(!empty($results[0]['status']) && $results[0]['status'] === 'done', 'sync.push op done: '.json_encode($results[0] ?? array()));

// Nested op with wrong entity fails that op only
$badOpId = dn_uuid();
$goodOpId = dn_uuid();
$r = $gw->handleRequest(array(
	'v' => 1,
	'action' => 'sync.push',
	'entity' => $entity,
	'params' => array(
		'operations' => array(
			array(
				'opId' => $badOpId,
				'seq' => 1,
				'action' => 'object.create',
				'element' => 'societe',
				'entity' => $entity + 999,
				'localId' => 'tmp:dev_SMK:societe:'.random_int(1, 99999),
				'params' => array(
					'localId' => 'tmp:dev_SMK:societe:'.random_int(1, 99999),
					'values' => array('nom' => 'BadEnt', 'client' => 1, 'code_client' => 'auto', 'fk_stcomm' => 0),
				),
				'dependsOn' => array(),
			),
			array(
				'opId' => $goodOpId,
				'seq' => 2,
				'action' => 'object.create',
				'element' => 'societe',
				'entity' => $entity,
				'localId' => 'tmp:dev_SMK:societe:'.random_int(1, 99999),
				'params' => array(
					'localId' => 'tmp:dev_SMK:societe:'.random_int(1, 99999),
					'values' => array('nom' => 'GoodEnt '.dol_print_date(dol_now(), 'dayhourlog'), 'client' => 1, 'code_client' => 'auto', 'fk_stcomm' => 0),
				),
				'dependsOn' => array(),
			),
		),
	),
));
assert_true(!empty($r['ok']), 'sync.push mixed envelope ok');
$byId = array();
foreach (($r['data']['results'] ?? array()) as $row) {
	$byId[$row['opId']] = $row;
}
assert_true(($byId[$badOpId]['status'] ?? '') !== 'done', 'bad entity op not done');
assert_true(($byId[$goodOpId]['status'] ?? '') === 'done', 'good entity op done');

$lecteur = new User($db);
$lecteur->fetch(0, 'lecteur');
$lecteur->getrights();
$gwL = new DoliNovaGateway($db, $lecteur, $langs, 'session');
$req['opId'] = dn_uuid();
$req['params']['localId'] = 'tmp:dev_SMK:societe:'.random_int(1, 99999);
$r = $gwL->handleRequest($req);
assert_true(empty($r['ok']) && ($r['errors'][0]['code'] ?? '') === 'FORBIDDEN', 'lecteur cannot create: '.($r['errors'][0]['code'] ?? json_encode($r)));

echo $fail ? "FAILED=$fail\n" : "ALL PASSED\n";
exit($fail ? 1 : 0);
