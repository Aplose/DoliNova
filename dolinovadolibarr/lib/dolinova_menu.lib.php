<?php
/* Copyright (C) 2026 Aplose <https://www.aplose.fr>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file       lib/dolinova_menu.lib.php
 * \ingroup    dolinova
 * \brief      Left-nav category taxonomy (ERP-style groups) for meta.catalog.
 *
 * Descriptors set menu.group to one of these ids. Empty groups are omitted from the UI
 * until a feature registers a menu entry — ready for growth without flattening the sidenav.
 */

/**
 * Canonical left-nav groups (order = position).
 *
 * @return array<string,array{id:string,labelKey:string,icon:string,position:int}>
 */
function dolinova_menu_groups_def()
{
	return array(
		'crm' => array(
			'id' => 'crm',
			'labelKey' => 'DoliNovaMenuCrm',
			'icon' => 'handshake',
			'position' => 10,
		),
		'sales' => array(
			'id' => 'sales',
			'labelKey' => 'DoliNovaMenuSales',
			'icon' => 'storefront',
			'position' => 20,
		),
		'billing' => array(
			'id' => 'billing',
			'labelKey' => 'DoliNovaMenuBilling',
			'icon' => 'receipt_long',
			'position' => 30,
		),
		'logistics' => array(
			'id' => 'logistics',
			'labelKey' => 'DoliNovaMenuLogistics',
			'icon' => 'local_shipping',
			'position' => 40,
		),
		'purchasing' => array(
			'id' => 'purchasing',
			'labelKey' => 'DoliNovaMenuPurchasing',
			'icon' => 'shopping_cart',
			'position' => 50,
		),
		'projects' => array(
			'id' => 'projects',
			'labelKey' => 'DoliNovaMenuProjects',
			'icon' => 'account_tree',
			'position' => 60,
		),
		'support' => array(
			'id' => 'support',
			'labelKey' => 'DoliNovaMenuSupport',
			'icon' => 'support_agent',
			'position' => 65,
		),
		'hr' => array(
			'id' => 'hr',
			'labelKey' => 'DoliNovaMenuHr',
			'icon' => 'badge',
			'position' => 70,
		),
		'admin' => array(
			'id' => 'admin',
			'labelKey' => 'DoliNovaMenuAdmin',
			'icon' => 'admin_panel_settings',
			'position' => 90,
		),
		'settings' => array(
			'id' => 'settings',
			'labelKey' => 'DoliNovaMenuSettings',
			'icon' => 'settings',
			'position' => 95,
		),
		'other' => array(
			'id' => 'other',
			'labelKey' => 'DoliNovaMenuOther',
			'icon' => 'folder',
			'position' => 100,
		),
	);
}

/**
 * Build nested menuGroups from flat menu rows (each may carry group / groupPosition).
 *
 * @param Translate $langs
 * @param array     $menus Flat items: id, label, route, icon, position, group?
 * @return array{menus:array,menuGroups:array}
 */
function dolinova_menu_build_groups($langs, array $menus)
{
	$defs = dolinova_menu_groups_def();
	$buckets = array();
	foreach ($defs as $id => $def) {
		$buckets[$id] = array(
			'id' => $def['id'],
			'label' => $langs->transnoentitiesnoconv($def['labelKey']),
			'labelKey' => $def['labelKey'],
			'icon' => $def['icon'],
			'position' => (int) $def['position'],
			'items' => array(),
		);
	}

	$flat = array();
	foreach ($menus as $m) {
		$gid = isset($m['group']) ? (string) $m['group'] : 'other';
		if (!isset($buckets[$gid])) {
			$gid = 'other';
		}
		$item = array(
			'id' => $m['id'],
			'label' => $m['label'],
			'route' => $m['route'],
			'icon' => isset($m['icon']) ? $m['icon'] : null,
			'position' => (int) $m['position'],
			'group' => $gid,
		);
		$buckets[$gid]['items'][] = $item;
		$flat[] = $item;
	}

	$groups = array();
	foreach ($buckets as $g) {
		if (empty($g['items'])) {
			continue;
		}
		usort($g['items'], function ($a, $b) {
			return $a['position'] <=> $b['position'];
		});
		$groups[] = $g;
	}
	usort($groups, function ($a, $b) {
		return $a['position'] <=> $b['position'];
	});
	usort($flat, function ($a, $b) {
		return $a['position'] <=> $b['position'];
	});

	return array('menus' => $flat, 'menuGroups' => $groups);
}
