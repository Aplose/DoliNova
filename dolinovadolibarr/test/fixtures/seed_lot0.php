<?php
/**
 * Seed Lot 0: users commercial/lecteur + 200 thirdparties.
 * CLI: php /path/to/htdocs/custom/dolinova/test/fixtures/seed_lot0.php
 */
if (PHP_SAPI !== 'cli') {
	fwrite(STDERR, "CLI only\n");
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
require_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';

$admin = new User($db);
if ($admin->fetch(1) <= 0) {
	fwrite(STDERR, "admin missing\n");
	exit(1);
}
$admin->getrights();

/**
 * @param string $login
 * @param string $pass
 * @return User
 */
function dn_ensure_user($db, $admin, $login, $pass)
{
	$u = new User($db);
	if ($u->fetch(0, $login) > 0) {
		echo "User $login exists id={$u->id}\n";
		return $u;
	}
	$u->login = $login;
	$u->lastname = ucfirst($login);
	$u->firstname = 'Test';
	$u->entity = 1;
	$u->admin = 0;
	$id = $u->create($admin, 1);
	if ($id <= 0) {
		fwrite(STDERR, "Cannot create $login: {$u->error}\n");
		exit(1);
	}
	$u->setPassword($admin, $pass, 0, 1, 0, 1);
	echo "Created user $login id=$id\n";
	$u->fetch($id);
	return $u;
}

$commercial = dn_ensure_user($db, $admin, 'commercial', 'commercial123');
$lecteur = dn_ensure_user($db, $admin, 'lecteur', 'lecteur123');

// Grant societe rights
$rights = array(
	'commercial' => array(
		array('societe', 'lire'),
		array('societe', 'creer'),
		array('dolinova', 'use'),
		array('dolinova', 'device', 'pair'),
	),
	'lecteur' => array(
		array('societe', 'lire'),
		array('dolinova', 'use'),
	),
);

foreach (array('commercial' => $commercial, 'lecteur' => $lecteur) as $key => $u) {
	foreach ($rights[$key] as $r) {
		$module = $r[0];
		$perm = $r[1];
		$sub = $r[2] ?? '';
		$sql = "SELECT id FROM ".$db->prefix()."rights_def WHERE module = '".$db->escape($module)."' AND perms = '".$db->escape($perm)."'";
		if ($sub !== '') {
			$sql .= " AND subperms = '".$db->escape($sub)."'";
		} else {
			$sql .= " AND (subperms IS NULL OR subperms = '')";
		}
		$sql .= " AND entity IN (0,1)";
		$resql = $db->query($sql);
		if ($resql && ($obj = $db->fetch_object($resql))) {
			$sqlins = "INSERT IGNORE INTO ".$db->prefix()."user_rights (entity, fk_user, fk_id) VALUES (1, ".((int) $u->id).", ".((int) $obj->id).")";
			$db->query($sqlins);
		}
	}
	echo "Rights applied for $key\n";
}

// Count existing
$res = $db->query("SELECT COUNT(*) as n FROM ".$db->prefix()."societe WHERE entity = 1");
$obj = $db->fetch_object($res);
$have = (int) $obj->n;
$need = max(0, 200 - $have);
echo "Thirdparties existing=$have need=$need\n";

$createdIds = array();
for ($i = 1; $i <= $need; $i++) {
	$s = new Societe($db);
	$s->name = sprintf('Demo Tiers %04d', $have + $i);
	$s->client = 1;
	$s->code_client = 'auto';
	$s->town = 'Paris';
	$s->status = 1;
	$s->country_id = 1;
	$id = $s->create($admin);
	if ($id > 0) {
		$createdIds[] = $id;
	} else {
		fwrite(STDERR, "Create failed: {$s->error}\n");
	}
}
echo "Created ".count($createdIds)." thirdparties\n";

// Assign first 20 to commercial
$assign = array_slice($createdIds, 0, 20);
if (count($assign) < 20) {
	$res = $db->query("SELECT rowid FROM ".$db->prefix()."societe WHERE entity = 1 ORDER BY rowid ASC LIMIT 20");
	$assign = array();
	while ($o = $db->fetch_object($res)) {
		$assign[] = (int) $o->rowid;
	}
}
foreach ($assign as $socid) {
	$sql = "INSERT IGNORE INTO ".$db->prefix()."societe_commerciaux (fk_soc, fk_user) VALUES (".((int) $socid).", ".((int) $commercial->id).")";
	$db->query($sql);
}
echo "Assigned ".count($assign)." thirdparties to commercial\n";
echo "DONE\n";
