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
 * \file       class/doliNovaActionInterface.class.php
 * \ingroup    dolinova
 * \brief      Contract of a gateway action (docs/specifications/01-contrat-gateway.md §5)
 */

/**
 * Interface implemented by every gateway action (one class per action).
 *
 * The decoded envelope $req given to execute() contains:
 *  - v, action, element, params, opId, token      client fields
 *  - _mode        'session' | 'device'
 *  - _device      DoliNovaDevice|null (device mode)
 *  - _gateway     DoliNovaGateway (router, to call nested operations)
 *  - _seq         int|null operation sequence (sync.push)
 */
interface DoliNovaActionInterface
{
	/**
	 * @return string Action name, ex. 'object.create'
	 */
	public static function name();

	/**
	 * @return bool True if the action writes (opId mandatory, transaction, oplog)
	 */
	public static function isWrite();

	/**
	 * @return string[] Allowed modes: 'session', 'device'
	 */
	public static function modes();

	/**
	 * Execute the action. Business failures must be signalled with DoliNovaException.
	 *
	 * @param DoliDB    $db    Database handler
	 * @param User      $user  Authenticated user
	 * @param Translate $langs Translator (user language)
	 * @param array     $req   Decoded envelope
	 * @return array           Data returned in the "data" key of the response
	 * @throws DoliNovaException
	 */
	public function execute(DoliDB $db, User $user, Translate $langs, array $req);
}
