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
 * \file       compat/CompatInterface.php
 * \ingroup    dolinova
 * \brief      Dolibarr version compatibility layer (UPD-02): everything that may differ between Dolibarr majors
 */

/**
 * Compatibility layer contract. One implementation per supported Dolibarr major, in compat/v<N>/Compat.php.
 */
interface DoliNovaCompatInterface
{
	/**
	 * @return string Installed Dolibarr version (ex: 24.0.4)
	 */
	public function dolibarrVersion();

	/**
	 * @return int Installed Dolibarr major version (ex: 24)
	 */
	public function dolibarrMajor();

	/**
	 * Instantiate the Dolibarr business object of an element.
	 *
	 * @param DoliDB $db         Database handler
	 * @param array  $descriptor Descriptor of the element (keys class, classfile)
	 * @return CommonObject|null Null if the class cannot be loaded
	 */
	public function newObject($db, array $descriptor);

	/**
	 * $fields array of an object.
	 *
	 * @param CommonObject $object Object
	 * @return array<string,array<string,mixed>>
	 */
	public function getFields($object);

	/**
	 * Real SQL columns of the main table (keys of $fields, minus virtual ones).
	 *
	 * @param CommonObject $object Object
	 * @return string[]
	 */
	public function getColumns($object);

	/**
	 * Main table name without prefix.
	 *
	 * @param CommonObject $object Object
	 * @return string
	 */
	public function getTableName($object);

	/**
	 * Extrafields definitions of an object.
	 *
	 * @param DoliDB       $db     Database handler
	 * @param CommonObject $object Object
	 * @return ExtraFields         Loaded ExtraFields (see ->attributes[table])
	 */
	public function getExtraFields($db, $object);

	/**
	 * Evaluate a restricted condition expression (isModEnabled/getDolGlobalString/getDolGlobalInt only).
	 *
	 * @param string $expression Expression
	 * @return bool              False if expression is refused or evaluates to false
	 */
	public function evalCondition($expression);

	/**
	 * Test a right described as array('societe','client','voir').
	 *
	 * @param User     $user  User
	 * @param string[] $parts Right path
	 * @return bool
	 */
	public function hasRight($user, array $parts);

	/**
	 * Load the rights of a user.
	 *
	 * @param User $user User
	 * @return void
	 */
	public function loadRights($user);
}
