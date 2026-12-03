<?php
/* Copyright (C) 2026 Aplose <https://www.aplose.fr>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file       class/actions/EntityImportPreviewAction.class.php
 * \ingroup    dolinova
 * \brief      Action entity.importPreview — superadmin only
 */

dol_include_once('/dolinova/class/doliNovaActionInterface.class.php');
dol_include_once('/dolinova/class/entityservice.class.php');

class DoliNovaEntityImportPreviewAction implements DoliNovaActionInterface
{
	public static function name()
	{
		return 'entity.importPreview';
	}

	public static function isWrite()
	{
		return false;
	}

	public static function modes()
	{
		return array('session');
	}

	public function execute(DoliDB $db, User $user, Translate $langs, array $req)
	{
		$svc = new DoliNovaEntityService($db, $user, $langs);
		return $svc->previewEntityTableImport();
	}
}
