<?php
/* Copyright (C) 2026 Aplose <https://www.aplose.fr>
 *
 * Menu-only descriptor: CRUD goes through gateway group.* actions (not object.*).
 */

return array(
	'element'   => 'usergroup',
	'class'     => 'UserGroup',
	'classfile' => 'user/class/usergroup.class.php',
	'module'    => 'user',
	'label'     => 'Group',
	'labelPlural' => 'Groups',
	'icon'      => 'group',
	'exposeAsObject' => false,
	'rights' => array(
		'read'   => array('user', 'user', 'lire'),
		'create' => array('user', 'user', 'creer'),
		'update' => array('user', 'user', 'creer'),
		'delete' => array('user', 'user', 'creer'),
	),
	'menu' => array('id' => 'groups', 'route' => '/groups', 'position' => 20, 'group' => 'admin'),
	'sections' => array(),
	'fields' => array(),
);
