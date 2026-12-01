<?php
/* Copyright (C) 2026 Aplose — redirect to Angular Paramétrage */
$res = 0;
if (!$res && !empty($_SERVER['CONTEXT_DOCUMENT_ROOT'])) {
	$res = @include $_SERVER['CONTEXT_DOCUMENT_ROOT'].'/main.inc.php';
}
if (!$res && !empty($_SERVER['DOCUMENT_ROOT'])) {
	$res = @include $_SERVER['DOCUMENT_ROOT'].'/main.inc.php';
}
if (!$res) {
	$res = @include '/home/oandrade/git-repos/dolinovadev/htdocs/main.inc.php';
}
if (!$res) {
	die('Include of main fails');
}
header('Location: '.dol_buildpath('/dolinova/index.php', 1).'#/parametrage/general');
exit;
