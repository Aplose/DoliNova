<?php
/* Copyright (C) 2026 Aplose <https://www.aplose.fr>
 *
 * Add time spent on a project task.
 */

dol_include_once('/dolinova/class/doliNovaActionInterface.class.php');
dol_include_once('/dolinova/class/objectservice.class.php');
require_once DOL_DOCUMENT_ROOT.'/projet/class/task.class.php';

class DoliNovaTimespentAddAction implements DoliNovaActionInterface
{
	public static function name()
	{
		return 'timespent.add';
	}

	public static function isWrite()
	{
		return true;
	}

	public static function modes()
	{
		return array('session', 'device');
	}

	public function execute(DoliDB $db, User $user, Translate $langs, array $req)
	{
		$svc = new DoliNovaObjectService($db, $user, $langs);
		$descriptor = $svc->descriptors->load('project_task');
		if ($descriptor === null || !$svc->descriptors->isExposed($descriptor)) {
			throw new DoliNovaException('FORBIDDEN', $langs->transnoentitiesnoconv('DoliNovaErrForbidden'));
		}
		$svc->requireRight($descriptor, 'update');
		$params = isset($req['params']) && is_array($req['params']) ? $req['params'] : array();
		if (!isset($params['id'])) {
			throw new DoliNovaException('BAD_REQUEST', $langs->transnoentitiesnoconv('DoliNovaErrBadRequest'), 'id');
		}
		$id = $svc->resolveId('project_task', $params['id']);
		$task = $svc->fetchVisible($descriptor, $id);
		$duration = isset($params['duration']) ? (int) $params['duration'] : 0; // seconds
		if ($duration <= 0) {
			throw new DoliNovaException('VALIDATION_FAILED', $langs->transnoentitiesnoconv('ErrorFieldRequired', 'Duration'), 'duration');
		}
		$date = !empty($params['date']) ? dolinova_parse_iso($params['date']) : dol_now();
		if ($date === null) {
			$date = dol_now();
		}
		$note = isset($params['note']) ? (string) $params['note'] : '';
		$userid = !empty($params['fk_user']) ? (int) $params['fk_user'] : (int) $user->id;

		$task->timespent_date = $date;
		$task->timespent_datehour = $date;
		$task->timespent_duration = $duration;
		$task->timespent_fk_user = $userid;
		$task->timespent_note = $note;
		$result = $task->addTimeSpent($user);
		if ($result <= 0) {
			throw DoliNovaException::fromDolibarr($task, $langs, $result);
		}
		return array(
			'id' => (int) $task->id,
			'timespent_id' => (int) $result,
			'duration' => $duration,
		);
	}
}
