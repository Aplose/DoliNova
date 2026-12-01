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
 * \file       descriptors/core/action.php
 * \ingroup    dolinova
 * \brief      Descriptor of agenda events (ActionComm, element "action").
 */

return array(
	'element'   => 'action',
	'class'     => 'ActionComm',
	'classfile' => 'comm/action/class/actioncomm.class.php',
	'module'    => 'agenda',
	'label'     => 'Event',
	'labelPlural' => 'Agenda',
	'icon'      => 'event',
	'idField'   => 'id',
	'refField'  => 'label',
	'titleFields' => array('label'),
	'searchFields' => array('label', 'location', 'note'),
	'rights' => array(
		'read'   => array('agenda', 'myactions', 'read'),
		'create' => array('agenda', 'myactions', 'create'),
		'update' => array('agenda', 'myactions', 'create'),
		'delete' => array('agenda', 'myactions', 'delete'),
		'seeAll' => array('agenda', 'allactions', 'read'),
	),
	'triggers' => array('create' => 'ACTION_CREATE', 'update' => 'ACTION_MODIFY', 'delete' => 'ACTION_DELETE'),
	'hookContexts' => array('actioncard', 'globalcard'),
	'menu' => array('id' => 'agenda', 'route' => '/action', 'position' => 40, 'group' => 'crm'),
	'sections' => array(
		array('key' => 'main', 'label' => 'General', 'position' => 10),
	),
	'fields' => array(
		'label' => array('required' => 1, 'visible' => 1, 'section' => 'main', 'contexts' => 'list,card,create,edit'),
		'datep' => array(
			'required' => 1,
			'visible' => 1,
			'section' => 'main',
			'widget' => 'datetime',
			'label' => 'DateStart',
			'default' => '@today',
			'contexts' => 'list,card,create,edit',
		),
		'datep2' => array(
			'visible' => 1,
			'section' => 'main',
			'widget' => 'datetime',
			'property' => 'datef',
			'label' => 'DateEnd',
			'contexts' => 'card,create,edit',
		),
		'fk_soc' => array(
			'visible' => 1,
			'section' => 'main',
			'type' => 'integer:Societe:societe/class/societe.class.php',
			'linkElement' => 'societe',
			'widget' => 'autocomplete',
			'property' => 'socid',
			'label' => 'ThirdParty',
			'contexts' => 'list,card,create,edit',
		),
		'location' => array('visible' => 1, 'section' => 'main', 'contexts' => 'card,create,edit'),
		'fulldayevent' => array('visible' => 1, 'section' => 'main', 'widget' => 'checkbox', 'default' => 0, 'contexts' => 'card,create,edit', 'label' => 'EventOnFullDay'),
		'percent' => array(
			'visible' => 1,
			'section' => 'main',
			'widget' => 'number',
			'default' => 0,
			'label' => 'Progress',
			'contexts' => 'card,create,edit',
		),
		'note' => array('visible' => 1, 'section' => 'main', 'widget' => 'html', 'property' => 'note_private', 'contexts' => 'card,create,edit', 'label' => 'Note'),
	),
	'listDefaults' => array('columns' => array('label', 'datep', 'fk_soc', 'location'), 'sort' => array('datep', 'desc')),
	'offline' => array('allowed' => true, 'defaultScope' => 'mine_recent', 'dateField' => 'datep'),
);
