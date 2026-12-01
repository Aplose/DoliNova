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
 * \file       core/triggers/interface_99_modDoliNova_DoliNovaTriggers.class.php
 * \ingroup    dolinova
 * \brief      Feeds the deletion journal (llx_dolinova_tombstone) used by sync.pull
 */

require_once DOL_DOCUMENT_ROOT.'/core/triggers/dolibarrtriggers.class.php';

/**
 * Trigger class of DoliNova: records deletions of exposed objects as tombstones.
 * Lot 0: COMPANY_DELETE only. The row is written in the same DB transaction as the deletion.
 */
class InterfaceDoliNovaTriggers extends DolibarrTriggers
{
	/**
	 * Trigger action => element exposed by DoliNova.
	 *
	 * @var array<string,string>
	 */
	protected $deleteMap = array(
		'COMPANY_DELETE' => 'societe',
	);

	/**
	 * @param DoliDB $db Database handler
	 */
	public function __construct($db)
	{
		$this->db = $db;

		$this->name = preg_replace('/^Interface/i', '', get_class($this));
		$this->family = 'dolinova';
		$this->description = 'DoliNova triggers (deletion journal for offline synchronization).';
		$this->version = '0.1.0';
		$this->picto = 'dolinova@dolinova';
	}

	/**
	 * Function called when a Dolibarr business event is done.
	 *
	 * @param string       $action Event action code
	 * @param CommonObject $object Object
	 * @param User         $user   Object user
	 * @param Translate    $langs  Object langs
	 * @param Conf         $conf   Object conf
	 * @return int                 <0 if KO, 0 if no triggered action, >0 if OK
	 */
	public function runTrigger($action, $object, User $user, Translate $langs, Conf $conf)
	{
		if (!isModEnabled('dolinova')) {
			return 0;
		}
		if (!isset($this->deleteMap[$action])) {
			return 0;
		}

		$id = (int) (!empty($object->id) ? $object->id : (!empty($object->rowid) ? $object->rowid : 0));
		if ($id <= 0) {
			return 0;
		}
		$entity = (int) (!empty($object->entity) ? $object->entity : $conf->entity);

		$sql = "INSERT INTO ".$this->db->prefix()."dolinova_tombstone (entity, element, fk_object, date_delete, fk_user)";
		$sql .= " VALUES (".$entity.", '".$this->db->escape($this->deleteMap[$action])."', ".$id.",";
		$sql .= " '".$this->db->idate(dol_now())."', ".(!empty($user->id) ? ((int) $user->id) : 'NULL').")";
		if (!$this->db->query($sql)) {
			$this->error = $this->db->lasterror();
			$this->errors[] = $this->error;
			dol_syslog(__METHOD__.' '.$this->error, LOG_ERR);
			return -1;
		}

		return 1;
	}
}
