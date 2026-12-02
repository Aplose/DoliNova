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
 * \file       class/actions/SyncPushAction.class.php
 * \ingroup    dolinova
 * \brief      Action sync.push (contract 01 §4.10)
 */

dol_include_once('/dolinova/class/doliNovaActionInterface.class.php');
dol_include_once('/dolinova/class/gateway.class.php');

/**
 * Applies a batch of offline operations. Each one runs through the same code path as the direct action
 * (DoliNovaGateway::runOperation): own transaction, idempotence by opId, oplog.
 */
class DoliNovaSyncPushAction implements DoliNovaActionInterface
{
	/** Maximum operations per push */
	const MAX_OPERATIONS = 50;

	/**
	 * {@inheritDoc}
	 */
	public static function name()
	{
		return 'sync.push';
	}

	/**
	 * Not a write by itself: operations carry their own opId and transaction.
	 *
	 * {@inheritDoc}
	 */
	public static function isWrite()
	{
		return false;
	}

	/**
	 * A push mutates data: in session mode the CSRF token is required like for a write.
	 *
	 * @return bool
	 */
	public static function requiresCsrf()
	{
		return true;
	}

	/**
	 * {@inheritDoc}
	 */
	public static function modes()
	{
		return array('session', 'device');
	}

	/**
	 * {@inheritDoc}
	 */
	public function execute(DoliDB $db, User $user, Translate $langs, array $req)
	{
		$params = isset($req['params']) && is_array($req['params']) ? $req['params'] : array();
		$operations = isset($params['operations']) && is_array($params['operations']) ? array_values($params['operations']) : null;
		if ($operations === null || count($operations) > self::MAX_OPERATIONS) {
			throw new DoliNovaException('BAD_REQUEST', $langs->transnoentitiesnoconv('DoliNovaErrBadRequest'), 'operations');
		}
		/** @var DoliNovaGateway $gateway */
		$gateway = $req['_gateway'];

		$results = array();
		$idmap = array();
		$done = array(); // opId => bool, for the operations of this batch

		foreach ($operations as $op) {
			$opId = (is_array($op) && isset($op['opId']) && is_string($op['opId'])) ? $op['opId'] : '';
			if (!is_array($op) || !dolinova_is_uuid($opId) || empty($op['action']) || !is_string($op['action'])) {
				$results[] = $this->failure($opId, 'rejected', 'BAD_REQUEST', $langs->transnoentitiesnoconv('DoliNovaErrBadRequest'));
				continue;
			}

			// Dependencies: every opId listed must be applied (earlier in this batch or in a previous push)
			$blocked = false;
			$dependsOn = isset($op['dependsOn']) && is_array($op['dependsOn']) ? $op['dependsOn'] : array();
			foreach ($dependsOn as $dep) {
				if (!is_string($dep) || !dolinova_is_uuid($dep)) {
					continue;
				}
				$isDone = array_key_exists($dep, $done) ? $done[$dep] : $gateway->isOperationDone($dep);
				if (!$isDone) {
					$blocked = true;
					break;
				}
			}
			if ($blocked) {
				$done[$opId] = false;
				$results[] = $this->failure($opId, 'pending', 'DEPENDENCY_PENDING', $langs->transnoentitiesnoconv('DoliNovaErrDependencyPending'));
				continue;
			}

			$opParams = isset($op['params']) && is_array($op['params']) ? $op['params'] : array();
			$localId = (isset($op['localId']) && is_string($op['localId']) && $op['localId'] !== '') ? $op['localId'] : null;
			if ($localId !== null) {
				if ($op['action'] === 'object.create' && !isset($opParams['localId'])) {
					$opParams['localId'] = $localId;
				} elseif ($op['action'] !== 'object.create' && !isset($opParams['id'])) {
					$opParams['id'] = $localId; // resolved through the idmap by the action
				}
			}

			// Prefer per-op entity (outbox stamp); fall back to sync.push envelope entity (N1).
			$opEntity = null;
			if (isset($op['entity']) && is_numeric($op['entity'])) {
				$opEntity = (int) $op['entity'];
			} elseif (isset($req['entity']) && is_numeric($req['entity'])) {
				$opEntity = (int) $req['entity'];
			}
			$run = array(
				'v' => DoliNovaGateway::CONTRACT_VERSION,
				'action' => $op['action'],
				'element' => (isset($op['element']) && is_string($op['element'])) ? $op['element'] : null,
				'params' => $opParams,
				'opId' => $opId,
				'_seq' => isset($op['seq']) ? (int) $op['seq'] : null,
			);
			if ($opEntity !== null) {
				$run['entity'] = $opEntity;
			}
			$envelope = $gateway->runOperation($run);

			if (!empty($envelope['ok'])) {
				$done[$opId] = true;
				$entry = array('opId' => $opId, 'status' => 'done', 'data' => $envelope['data'], 'errors' => array());
				if (!empty($envelope['warnings'])) {
					$entry['warnings'] = $envelope['warnings'];
				}
				$results[] = $entry;
				if (is_array($envelope['data']) && isset($envelope['data']['localId'], $envelope['data']['id'])) {
					$idmap[] = array(
						'localId' => $envelope['data']['localId'],
						'id' => (int) $envelope['data']['id'],
						'ref' => isset($envelope['data']['ref']) ? $envelope['data']['ref'] : null,
					);
				}
			} else {
				$done[$opId] = false;
				$code = isset($envelope['errors'][0]['code']) ? $envelope['errors'][0]['code'] : 'INTERNAL_ERROR';
				if ($code === 'CONFLICT') {
					$status = 'conflict';
				} elseif (in_array($code, array('DEPENDENCY_PENDING', 'INTERNAL_ERROR', 'RATE_LIMITED'), true)) {
					$status = 'pending';
				} else {
					$status = 'rejected';
				}
				$results[] = array('opId' => $opId, 'status' => $status, 'data' => $envelope['data'], 'errors' => $envelope['errors']);
			}
		}

		return array('results' => $results, 'idmap' => $idmap);
	}

	/**
	 * @param string $opId    Operation id
	 * @param string $status  pending|rejected
	 * @param string $code    Error code
	 * @param string $message Message
	 * @return array
	 */
	protected function failure($opId, $status, $code, $message)
	{
		return array('opId' => $opId, 'status' => $status, 'data' => null, 'errors' => array(array('code' => $code, 'message' => $message)));
	}
}
