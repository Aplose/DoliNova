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
 * \file       descriptors/core/commande.php
 * \ingroup    dolinova
 * \brief      Descriptor of customer orders (element commande).
 */

return array(
	'element'   => 'commande',
	'class'     => 'Commande',
	'classfile' => 'commande/class/commande.class.php',
	'module'    => 'commande',
	'label'     => 'CustomerOrder',
	'labelPlural' => 'Orders',
	'icon'      => 'shopping_bag',
	'refField'  => 'ref',
	'titleFields' => array('ref'),
	'searchFields' => array('ref', 'ref_client'),
	'document'  => true,
	'rights' => array(
		'read'   => array('commande', 'lire'),
		'create' => array('commande', 'creer'),
		'update' => array('commande', 'creer'),
		'delete' => array('commande', 'supprimer'),
		'seeAll' => array('societe', 'client', 'voir'),
	),
	'triggers' => array('create' => 'ORDER_CREATE', 'update' => 'ORDER_MODIFY', 'delete' => 'ORDER_DELETE'),
	'hookContexts' => array('ordercard', 'globalcard'),
	'menu' => array('id' => 'orders', 'route' => '/commande', 'position' => 30, 'group' => 'sales'),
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
		'date_commande' => array(
			'required' => 1,
			'visible' => 1,
			'section' => 'main',
			'widget' => 'date',
			'property' => 'date',
			'label' => 'Date',
			'default' => '@today',
			'contexts' => 'list,card,create,edit',
		),
		'fk_statut' => array(
			'visible' => 1,
			'section' => 'main',
			'widget' => 'status',
			'property' => 'status',
			'readonly' => 1,
			'options' => array(
				0 => 'StatusOrderDraftShort',
				1 => 'StatusOrderValidatedShort',
				2 => 'StatusOrderSentShort',
				3 => 'StatusOrderDeliveredShort',
				-1 => 'StatusOrderCanceledShort',
			),
			'label' => 'Status',
			'contexts' => 'list,card',
		),
		'total_ht' => array('visible' => 1, 'section' => 'amounts', 'readonly' => 1, 'contexts' => 'list,card', 'label' => 'AmountHT'),
		'total_tva' => array('visible' => 1, 'section' => 'amounts', 'readonly' => 1, 'contexts' => 'card', 'label' => 'AmountVAT'),
		'total_ttc' => array('visible' => 1, 'section' => 'amounts', 'readonly' => 1, 'contexts' => 'list,card', 'label' => 'AmountTTC'),
		'note_public' => array('visible' => 1, 'section' => 'notes', 'widget' => 'html', 'contexts' => 'card,create,edit'),
		'note_private' => array('visible' => 1, 'section' => 'notes', 'widget' => 'html', 'contexts' => 'card,create,edit'),
	),
	'listDefaults' => array('columns' => array('ref', 'fk_soc', 'date_commande', 'total_ht', 'total_ttc', 'fk_statut'), 'sort' => array('date_commande', 'desc')),
	'offline' => array('allowed' => true, 'defaultScope' => 'recent', 'dateField' => 'date_commande'),
);
