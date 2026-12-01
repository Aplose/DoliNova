<?php
/* Copyright (C) 2026 Aplose <https://www.aplose.fr>
 *
 * Menu-only descriptor: CRUD goes through gateway user.* actions (not object.*).
 */

return array(
	'element'   => 'user',
	'class'     => 'User',
	'classfile' => 'user/class/user.class.php',
	'module'    => 'user',
	'label'     => 'User',
	'labelPlural' => 'Users',
	'icon'      => 'person',
	'exposeAsObject' => false,
	'rights' => array(
		'read'   => array('user', 'user', 'lire'),
		'create' => array('user', 'user', 'creer'),
		'update' => array('user', 'user', 'creer'),
		'delete' => array('user', 'user', 'supprimer'),
	),
	'menu' => array('id' => 'users', 'route' => '/users', 'position' => 10, 'group' => 'admin'),
	'sections' => array(),
	'fields' => array(),
);
