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
 * \file       descriptors/core/contact.php
 * \ingroup    dolinova
 * \brief      Descriptor of Dolibarr "contact" (table socpeople): contacts/addresses of a third party,
 *             or standalone contacts (fk_soc empty).
 *
 * Note: Dolibarr removes fk_soc from Contact::$fields when SOCIETE_DISABLE_CONTACTS is unset;
 * Compat::getFields reinjects it so DoliNova can filter and edit the link.
 */

return array(
	'element'   => 'contact',
	'class'     => 'Contact',
	'classfile' => 'contact/class/contact.class.php',
	'module'    => 'societe',
	'label'     => 'Contact',
	'labelPlural' => 'ContactsAddresses',
	'icon'      => 'person',
	'refField'  => 'lastname',
	'refLookup' => array('email', 'phone'),
	'titleFields' => array('lastname', 'firstname'),
	'searchFields' => array('lastname', 'firstname', 'email', 'phone', 'phone_mobile', 'town', 'zip', 'poste'),
	'rights' => array(
		'read'   => array('societe', 'contact', 'lire'),
		'create' => array('societe', 'contact', 'creer'),
		'update' => array('societe', 'contact', 'creer'),
		'delete' => array('societe', 'contact', 'supprimer'),
		'seeAll' => array('societe', 'client', 'voir'),
	),
	'triggers' => array('create' => 'CONTACT_CREATE', 'update' => 'CONTACT_MODIFY', 'delete' => 'CONTACT_DELETE'),
	'hookContexts' => array('contactcard', 'globalcard'),
	'menu' => array('id' => 'contacts', 'route' => '/contact', 'position' => 20, 'group' => 'crm'),
	'sections' => array(
		array('key' => 'main',     'label' => 'General',  'position' => 10, 'icon' => 'badge'),
		array('key' => 'tiers',    'label' => 'ThirdParty', 'position' => 15, 'icon' => 'groups'),
		array('key' => 'address',  'label' => 'Address',  'position' => 20, 'icon' => 'place'),
		array('key' => 'contact',  'label' => 'Contact',  'position' => 30, 'icon' => 'call'),
	),
	'fields' => array(
		'lastname'     => array('required' => 1, 'visible' => 1, 'section' => 'main', 'contexts' => 'list,card,create,edit'),
		'firstname'    => array('visible' => 1, 'section' => 'main', 'contexts' => 'list,card,create,edit'),
		'civility'     => array('section' => 'main', 'contexts' => 'card,create,edit', 'property' => 'civility_code'),
		'poste'        => array('section' => 'main', 'contexts' => 'list,card,create,edit'),
		'fk_soc'       => array(
			'visible' => 1,
			'section' => 'tiers',
			'type' => 'integer:Societe:societe/class/societe.class.php',
			'linkElement' => 'societe',
			'widget' => 'autocomplete',
			'property' => 'socid',
			'label' => 'ThirdParty',
			'help' => 'DoliNovaContactThirdPartyHelp',
			'contexts' => 'list,card,create,edit',
		),
		'address'      => array('section' => 'address', 'widget' => 'textarea', 'contexts' => 'card,create,edit'),
		'zip'          => array('section' => 'address', 'width' => 4, 'contexts' => 'list,card,create,edit'),
		'town'         => array('section' => 'address', 'width' => 8, 'contexts' => 'list,card,create,edit'),
		'fk_pays'      => array(
			'section' => 'address',
			'type' => 'link',
			'linkElement' => 'c_country',
			'widget' => 'autocomplete',
			'property' => 'country_id',
			'contexts' => 'card,create,edit',
		),
		'phone'        => array('section' => 'contact', 'widget' => 'phone', 'contexts' => 'list,card,create,edit'),
		'phone_mobile' => array('section' => 'contact', 'widget' => 'phone', 'contexts' => 'list,card,create,edit'),
		'phone_perso'  => array('section' => 'contact', 'widget' => 'phone', 'contexts' => 'card,create,edit'),
		'fax'          => array('section' => 'contact', 'widget' => 'phone', 'contexts' => 'card,create,edit'),
		'email'        => array('section' => 'contact', 'widget' => 'email', 'contexts' => 'list,card,create,edit'),
		'priv'         => array(
			'section' => 'main',
			'widget' => 'select',
			'options' => array(0 => 'ContactPublic', 1 => 'ContactPrivate'),
			'default' => 0,
			'contexts' => 'card,create,edit',
		),
		'statut'       => array(
			'section' => 'main',
			'widget' => 'status',
			'property' => 'status',
			'options' => array(0 => 'Disabled', 1 => 'Enabled'),
			'default' => 1,
			'contexts' => 'list,card,edit',
		),
		'note_public'  => array('visible' => 1, 'section' => 'main', 'widget' => 'html', 'contexts' => 'card,edit'),
		'note_private' => array('visible' => 1, 'section' => 'main', 'widget' => 'html', 'contexts' => 'card,edit'),
		'socialnetworks' => array('visible' => 0),
	),
	'listDefaults' => array(
		'columns' => array('lastname', 'firstname', 'fk_soc', 'email', 'phone', 'town', 'statut'),
		'sort' => array('lastname', 'asc'),
	),
	'offline' => array('allowed' => true, 'defaultScope' => 'mine_active'),
);
