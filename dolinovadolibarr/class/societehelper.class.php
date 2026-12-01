<?php
/* Copyright (C) 2026 Aplose <https://www.aplose.fr>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * Shared societe query helpers (rights filters like societe/list.php).
 */
class DoliNovaSocieteHelper
{
	/**
	 * SQL fragment restricting to commercial's thirdparties when needed.
	 * @param User $user
	 * @param string $alias table alias
	 * @return string
	 */
	public static function commercialFilterSql($user, $alias = 's')
	{
		global $db;
		if ($user->hasRight('societe', 'client', 'voir') || $user->admin) {
			return '';
		}
		return " AND EXISTS (SELECT sc.fk_soc FROM ".$db->prefix()."societe_commerciaux as sc WHERE sc.fk_soc = ".$alias.".rowid AND sc.fk_user = ".((int) $user->id).")";
	}

	/**
	 * @param CommonObject $object
	 * @return array
	 */
	public static function serializeSociete($object)
	{
		$data = array(
			'id' => (int) $object->id,
			'rowid' => (int) $object->id,
			'nom' => $object->name,
			'name' => $object->name,
			'name_alias' => $object->name_alias,
			'code_client' => $object->code_client,
			'code_fournisseur' => $object->code_fournisseur,
			'client' => (int) $object->client,
			'fournisseur' => (int) $object->fournisseur,
			'address' => $object->address,
			'zip' => $object->zip,
			'town' => $object->town,
			'fk_pays' => (int) $object->country_id,
			'phone' => $object->phone,
			'phone_mobile' => isset($object->phone_mobile) ? $object->phone_mobile : '',
			'email' => $object->email,
			'url' => $object->url,
			'siren' => $object->idprof1,
			'siret' => $object->idprof2,
			'tva_intra' => $object->tva_intra,
			'status' => (int) $object->status,
			'note_public' => $object->note_public,
			'note_private' => $object->note_private,
			'tms' => !empty($object->date_modification) ? dol_print_date($object->date_modification, 'dayhourrfc') : gmdate('Y-m-d\TH:i:s\Z'),
			'array_options' => !empty($object->array_options) ? $object->array_options : array(),
		);
		return $data;
	}

	/**
	 * Resolve id or localId via idmap.
	 * @param DoliDB $db
	 * @param mixed $id
	 * @return int
	 */
	public static function resolveId($db, $id)
	{
		global $conf;
		if (is_numeric($id)) {
			return (int) $id;
		}
		$id = (string) $id;
		if (strpos($id, 'tmp:') === 0) {
			$sql = "SELECT fk_object FROM ".$db->prefix()."dolinova_idmap WHERE entity = ".((int) $conf->entity)." AND local_id = '".$db->escape($id)."'";
			$res = $db->query($sql);
			if ($res && ($obj = $db->fetch_object($res))) {
				return (int) $obj->fk_object;
			}
		}
		return 0;
	}
}
