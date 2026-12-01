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
 * \file       descriptors/core/facture.php
 * \ingroup    dolinova
 * \brief      Descriptor of customer invoices (element facture).
 */

return array(
	'element'   => 'facture',
	'class'     => 'Facture',
	'classfile' => 'compta/facture/class/facture.class.php',
	'module'    => 'facture',
	'label'     => 'InvoiceCustomer',
	'labelPlural' => 'CustomersInvoices',
	'icon'      => 'receipt',
	'refField'  => 'ref',
	'titleFields' => array('ref'),
	'searchFields' => array('ref', 'ref_client'),
	'document'  => true,
	'rights' => array(
		'read'   => array('facture', 'lire'),
		'create' => array('facture', 'creer'),
		'update' => array('facture', 'creer'),
		'delete' => array('facture', 'supprimer'),
		'seeAll' => array('societe', 'client', 'voir'),
	),
	'triggers' => array('create' => 'BILL_CREATE', 'update' => 'BILL_MODIFY', 'delete' => 'BILL_DELETE'),
	'hookContexts' => array('invoicecard', 'globalcard'),
	'menu' => array('id' => 'invoices', 'route' => '/facture', 'position' => 10, 'group' => 'billing'),
	'sections' => array(
		array('key' => 'main', 'label' => 'General', 'position' => 10),
		array('key' => 'amounts', 'label' => 'Amount', 'position' => 20),
		array('key' => 'notes', 'label' => 'Notes', 'position' => 30),
	),
	'fields' => array(
		'ref' => array('visible' => 1, 'section' => 'main', 'readonly' => 1, 'contexts' => 'list,card'),
		'fk_soc' => array(
			'required' => 1,
			'visible' => 1,
			'section' => 'main',
			'type' => 'integer:Societe:societe/class/societe.class.php',
			'linkElement' => 'societe',
			'widget' => 'autocomplete',
			'property' => 'socid',
			'label' => 'ThirdParty',
			'contexts' => 'list,card,create,edit',
		),
		'ref_client' => array('visible' => 1, 'section' => 'main', 'contexts' => 'card,create,edit', 'label' => 'RefCustomer'),
		'datef' => array(
			'required' => 1,
			'visible' => 1,
			'section' => 'main',
			'widget' => 'date',
			'property' => 'date',
			'label' => 'Date',
			'default' => '@today',
			'contexts' => 'list,card,create,edit',
		),
		'date_lim_reglement' => array(
			'visible' => 1,
			'section' => 'main',
			'widget' => 'date',
			'label' => 'DateDue',
			'contexts' => 'list,card,create,edit',
		),
		'fk_statut' => array(
			'visible' => 1,
			'section' => 'main',
			'widget' => 'status',
			'property' => 'status',
			'readonly' => 1,
			'options' => array(
				0 => 'BillStatusDraft',
				1 => 'BillStatusUnpaid',
				2 => 'BillStatusPaid',
				3 => 'BillStatusCanceled',
			),
			'label' => 'Status',
			'contexts' => 'list,card',
		),
		'paye' => array('visible' => 1, 'section' => 'main', 'readonly' => 1, 'widget' => 'checkbox', 'contexts' => 'list,card', 'label' => 'Paid'),
		'total_ht' => array('visible' => 1, 'section' => 'amounts', 'readonly' => 1, 'contexts' => 'list,card', 'label' => 'AmountHT'),
		'total_tva' => array('visible' => 1, 'section' => 'amounts', 'readonly' => 1, 'contexts' => 'card', 'label' => 'AmountVAT'),
		'total_ttc' => array('visible' => 1, 'section' => 'amounts', 'readonly' => 1, 'contexts' => 'list,card', 'label' => 'AmountTTC'),
		'note_public' => array('visible' => 1, 'section' => 'notes', 'widget' => 'html', 'contexts' => 'card,create,edit'),
		'note_private' => array('visible' => 1, 'section' => 'notes', 'widget' => 'html', 'contexts' => 'card,create,edit'),
	),
	'listDefaults' => array('columns' => array('ref', 'fk_soc', 'datef', 'total_ht', 'total_ttc', 'fk_statut', 'paye'), 'sort' => array('datef', 'desc')),
	'offline' => array('allowed' => true, 'defaultScope' => 'recent', 'dateField' => 'datef'),
);
