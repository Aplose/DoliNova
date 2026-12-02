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
 * \file       descriptors/core/societe.php
 * \ingroup    dolinova
 * \brief      DoliNova descriptor of the Dolibarr core object "societe" (docs/specifications/04-descripteurs-coeur.md).
 *
 * Returns an array (no executable code except isModEnabled()/getDolGlobal*() conditions).
 * It complements Societe::$fields key by key and never replaces it.
 *
 * Attributes added to the specification format (documented in 04-descripteurs-coeur.md follow-up):
 *  - property : PHP property of the Dolibarr object when it differs from the column name (write path)
 *  - menu     : catalog menu entry of the object
 *  - refLookup: columns searched by object.read when a "ref" is given
 */

return array(
	'element'   => 'societe',
	'class'     => 'Societe',
	'classfile' => 'societe/class/societe.class.php',
	'module'    => 'societe',
	'label'     => 'ThirdParty',
	'labelPlural' => 'ThirdParties',
	'icon'      => 'groups',
	'refField'  => 'nom',
	'refLookup' => array('code_client', 'code_fournisseur'),
	'titleFields' => array('nom', 'name_alias'),
	'searchFields' => array('nom', 'name_alias', 'code_client', 'code_fournisseur', 'email', 'phone', 'town', 'siren', 'siret'),
	'rights' => array(
		'read'   => array('societe', 'lire'),
		'create' => array('societe', 'creer'),
		'update' => array('societe', 'creer'),
		'delete' => array('societe', 'supprimer'),
		'seeAll' => array('societe', 'client', 'voir'),
	),
	'triggers' => array('create' => 'COMPANY_CREATE', 'update' => 'COMPANY_MODIFY', 'delete' => 'COMPANY_DELETE'),
	'hookContexts' => array('thirdpartycard', 'globalcard'),
	'menu' => array('id' => 'thirdparties', 'route' => '/societe', 'position' => 10, 'group' => 'crm'),
	'sections' => array(
		array('key' => 'main',     'label' => 'General',  'position' => 10, 'icon' => 'badge'),
		array('key' => 'address',  'label' => 'Address',  'position' => 20, 'icon' => 'place'),
		array('key' => 'contact',  'label' => 'Contact',  'position' => 30, 'icon' => 'call'),
		array('key' => 'legal',    'label' => 'ProfIds',  'position' => 40, 'icon' => 'gavel'),
		array('key' => 'commercial', 'label' => 'CommercialArea', 'position' => 50, 'icon' => 'handshake'),
	),
	'fields' => array(
		// key = key of $fields; only the attributes to override are given
		'nom'         => array('required' => 1, 'visible' => 1, 'section' => 'main', 'widget' => 'text', 'property' => 'name', 'contexts' => 'list,card,create,edit'),
		'name_alias'  => array('visible' => 1, 'section' => 'main', 'contexts' => 'card,create,edit'),
		'client'      => array('required' => 1, 'visible' => 1, 'section' => 'main', 'widget' => 'select',
			'options' => array(0 => 'NorProspectNorCustomer', 1 => 'Customer', 2 => 'Prospect', 3 => 'ProspectCustomer'),
			'default' => 1, 'contexts' => 'list,card,create,edit'),
		'fournisseur' => array('visible' => 1, 'section' => 'main', 'widget' => 'checkbox',
			'enabled' => "isModEnabled('fournisseur') || isModEnabled('supplier_order') || isModEnabled('supplier_invoice')",
			'default' => 0, 'contexts' => 'card,create,edit'),
		'code_client' => array('visible' => 1, 'section' => 'main', 'widget' => 'code', 'default' => 'auto',
			'readonly' => 'onupdate:codeclient_modifiable', 'contexts' => 'list,card,create,edit'),
		'address'     => array('visible' => 1, 'section' => 'address', 'widget' => 'textarea', 'contexts' => 'card,create,edit'),
		'zip'         => array('visible' => 1, 'section' => 'address', 'width' => 4, 'contexts' => 'card,create,edit'),
		'town'        => array('visible' => 1, 'section' => 'address', 'width' => 8, 'contexts' => 'list,card,create,edit'),
		'fk_pays'     => array('visible' => 1, 'section' => 'address', 'type' => 'link', 'linkElement' => 'c_country', 'widget' => 'autocomplete',
			'property' => 'country_id', 'default' => '@entity.country', 'contexts' => 'card,create,edit'),
		'fk_departement' => array('visible' => 1, 'section' => 'address', 'contexts' => 'card,create,edit', 'property' => 'state_id'),
		'fk_typent'   => array('visible' => 1, 'section' => 'main', 'contexts' => 'card,create,edit', 'property' => 'typent_id'),
		'fk_effectif' => array('visible' => 1, 'section' => 'main', 'contexts' => 'card,create,edit', 'property' => 'effectif_id'),
		'fk_forme_juridique' => array('visible' => 1, 'section' => 'legal', 'contexts' => 'card,create,edit'),
		'fk_stcomm'   => array('visible' => 1, 'section' => 'commercial', 'contexts' => 'card,create,edit', 'property' => 'stcomm_id', 'default' => 0),
		'fk_prospectlevel' => array('visible' => 1, 'section' => 'commercial', 'contexts' => 'card,create,edit'),
		'mode_reglement' => array('visible' => 1, 'section' => 'commercial', 'contexts' => 'card,create,edit', 'property' => 'mode_reglement_id'),
		'cond_reglement' => array('visible' => 1, 'section' => 'commercial', 'contexts' => 'card,create,edit', 'property' => 'cond_reglement_id'),
		'phone'       => array('visible' => 1, 'section' => 'contact', 'widget' => 'phone', 'contexts' => 'list,card,create,edit'),
		'phone_mobile' => array('visible' => 1, 'section' => 'contact', 'widget' => 'phone', 'contexts' => 'card,create,edit'),
		'email'       => array('visible' => 1, 'section' => 'contact', 'widget' => 'email', 'contexts' => 'list,card,create,edit'),
		'url'         => array('visible' => 1, 'section' => 'contact', 'widget' => 'url', 'contexts' => 'card,create,edit'),
		'siren'       => array('visible' => 1, 'section' => 'legal', 'label' => 'ProfId1', 'property' => 'idprof1', 'contexts' => 'card,create,edit'),
		'siret'       => array('visible' => 1, 'section' => 'legal', 'label' => 'ProfId2', 'property' => 'idprof2', 'contexts' => 'card,create,edit'),
		'ape'         => array('section' => 'legal', 'label' => 'ProfId3', 'property' => 'idprof3'),
		'idprof4'     => array('section' => 'legal', 'label' => 'ProfId4'),
		'idprof5'     => array('section' => 'legal', 'label' => 'ProfId5'),
		'idprof6'     => array('section' => 'legal', 'label' => 'ProfId6'),
		'tva_intra'   => array('visible' => 1, 'section' => 'legal', 'contexts' => 'card,create,edit'),
		'status'      => array('visible' => 1, 'section' => 'main', 'widget' => 'status',
			'options' => array(0 => 'ActivityCeased', 1 => 'InActivity'), 'default' => 1, 'contexts' => 'list,card,edit'),
		'note_public' => array('visible' => 1, 'section' => 'main', 'widget' => 'html', 'contexts' => 'card,edit'),
		'note_private' => array('visible' => 1, 'section' => 'main', 'widget' => 'html', 'contexts' => 'card,edit'),
		// Core column is superseded by the virtual editor below
		'socialnetworks' => array('visible' => 0),
		// Fields not stored in $fields but accepted by card.php (registre-proxys S3, S7-S9)
		'@commercial' => array('virtual' => 1, 'type' => 'link:User', 'linkElement' => 'user', 'widget' => 'autocomplete', 'multiple' => 1, 'label' => 'SalesRepresentatives', 'section' => 'commercial', 'contexts' => 'card,create,edit'),
		'@categories_customer' => array('virtual' => 1, 'type' => 'link:Categorie:customer', 'linkElement' => 'categorie', 'linkFilter' => 'customer', 'widget' => 'autocomplete', 'multiple' => 1, 'enabled' => "isModEnabled('categorie')", 'label' => 'CustomersProspectsCategoriesShort', 'section' => 'commercial', 'contexts' => 'card,create,edit'),
		'@no_email'   => array('virtual' => 1, 'type' => 'boolean', 'widget' => 'checkbox', 'enabled' => "isModEnabled('mailing')", 'label' => 'No_Email', 'section' => 'contact', 'contexts' => 'card,create,edit'),
		'@particulier' => array('virtual' => 1, 'type' => 'boolean', 'widget' => 'checkbox', 'label' => 'Individual', 'section' => 'main', 'contexts' => 'create'),
		'@socialnetworks' => array('virtual' => 1, 'type' => 'json', 'enabled' => "isModEnabled('socialnetworks')", 'label' => 'SocialNetworksInformation', 'section' => 'contact', 'contexts' => 'card,create,edit'),
	),
	'labels' => array(
		// Labels depending on the country of the entity (professional ids)
		'ProfId1' => '@profid1', 'ProfId2' => '@profid2', 'ProfId3' => '@profid3',
		'ProfId4' => '@profid4', 'ProfId5' => '@profid5', 'ProfId6' => '@profid6',
	),
	'listDefaults' => array('columns' => array('nom', 'code_client', 'town', 'phone', 'client', 'status'), 'sort' => array('nom', 'asc')),
	'offline' => array('allowed' => true, 'defaultScope' => 'mine_active'),
);
