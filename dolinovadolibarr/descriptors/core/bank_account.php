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
 * \file       descriptors/core/bank_account.php
 * \ingroup    dolinova
 * \brief      Read-oriented descriptor for bank accounts (balances consultation).
 */

return array(
	'element'   => 'bank_account',
	'class'     => 'Account',
	'classfile' => 'compta/bank/class/account.class.php',
	'module'    => 'banque',
	'label'     => 'BankAccount',
	'labelPlural' => 'BankAccounts',
	'icon'      => 'account_balance',
	'refField'  => 'ref',
	'titleFields' => array('ref', 'label'),
	'searchFields' => array('ref', 'label', 'number', 'iban_prefix'),
	'rights' => array(
		'read'   => array('banque', 'lire'),
		'create' => array('banque', 'modifier'),
		'update' => array('banque', 'modifier'),
		'delete' => array('banque', 'modifier'),
	),
	'menu' => array('id' => 'bank', 'route' => '/bank_account', 'position' => 20, 'group' => 'billing'),
	'sections' => array(
		array('key' => 'main', 'label' => 'General', 'position' => 10),
	),
	'fields' => array(
		'ref' => array('required' => 1, 'visible' => 1, 'section' => 'main', 'contexts' => 'list,card,create,edit'),
		'label' => array('required' => 1, 'visible' => 1, 'section' => 'main', 'contexts' => 'list,card,create,edit'),
		'bank' => array('visible' => 1, 'section' => 'main', 'contexts' => 'card,create,edit', 'label' => 'Bank'),
		'number' => array('visible' => 1, 'section' => 'main', 'contexts' => 'card,create,edit', 'label' => 'AccountNumber'),
		'iban_prefix' => array('visible' => 1, 'section' => 'main', 'contexts' => 'list,card,create,edit', 'label' => 'IBAN'),
		'currency_code' => array('required' => 1, 'visible' => 1, 'section' => 'main', 'contexts' => 'list,card,create,edit', 'label' => 'Currency', 'default' => 'EUR'),
		'date_solde' => array('required' => 1, 'visible' => 1, 'section' => 'main', 'widget' => 'date', 'label' => 'DateInitialBalance', 'default' => '@today', 'contexts' => 'create'),
		'courant' => array('required' => 1, 'visible' => 1, 'section' => 'main', 'default' => 1, 'contexts' => 'create', 'label' => 'AccountType'),
		'fk_pays' => array('required' => 1, 'visible' => 1, 'section' => 'main', 'widget' => 'number', 'contexts' => 'create', 'label' => 'Country'),
		'clos' => array(
			'visible' => 1,
			'section' => 'main',
			'readonly' => 1,
			'widget' => 'status',
			'options' => array(0 => 'Active', 1 => 'Closed'),
			'contexts' => 'list,card',
			'label' => 'Status',
		),
	),
	'listDefaults' => array('columns' => array('ref', 'label', 'iban_prefix', 'currency_code', 'clos'), 'sort' => array('ref', 'asc')),
	'offline' => array('allowed' => false),
);
