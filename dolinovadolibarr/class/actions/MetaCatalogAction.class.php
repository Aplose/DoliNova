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
 * \file       class/actions/MetaCatalogAction.class.php
 * \ingroup    dolinova
 * \brief      Action meta.catalog (contract 01 §4.2)
 */

dol_include_once('/dolinova/class/doliNovaActionInterface.class.php');
dol_include_once('/dolinova/class/descriptormanager.class.php');
dol_include_once('/dolinova/class/manifestservice.class.php');
dol_include_once('/dolinova/lib/dolinova_menu.lib.php');

/**
 * Objects exposed to the user and application menus.
 */
class DoliNovaMetaCatalogAction implements DoliNovaActionInterface
{
	/**
	 * {@inheritDoc}
	 */
	public static function name()
	{
		return 'meta.catalog';
	}

	/**
	 * {@inheritDoc}
	 */
	public static function isWrite()
	{
		return false;
	}

	/**
	 * {@inheritDoc}
	 */
	public static function modes()
	{
		return array('session', 'device');
	}

	/**
	 * {@inheritDoc}
	 */
	public function execute(DoliDB $db, User $user, Translate $langs, array $req)
	{
		$dm = new DoliNovaDescriptorManager($db, $user, $langs);
		$manifests = new DoliNovaManifestService($db, $user, $langs);

		$objects = array();
		$menus = array();
		foreach ($dm->listElements() as $element) {
			$d = $dm->load($element);
			if ($d === null || !$dm->isExposed($d)) {
				continue;
			}
			// Menu-only admin descriptors (user/usergroup): menus yes, object.* no.
			if (empty($d['exposeAsObject']) && array_key_exists('exposeAsObject', $d) && $d['exposeAsObject'] === false) {
				if (!empty($d['menu'])) {
					$menus[] = $this->menuRow($d, $dm);
				}
				continue;
			}
			$row = array(
				'element' => $d['element'],
				'module' => isset($d['module']) ? $d['module'] : $d['element'],
				'label' => $dm->tr($d['labelPlural']),
				'labelKey' => $d['labelPlural'],
				'icon' => isset($d['icon']) ? $d['icon'] : null,
				'class' => $d['class'],
				'document' => !empty($d['document']),
				'rights' => array(
					'read' => implode('.', $d['rights']['read']),
					'write' => implode('.', $d['rights']['create']),
					'delete' => implode('.', $d['rights']['delete']),
				),
				'offline' => !empty($d['offline']['allowed']),
			);
			$objects[] = $manifests->enrichObject($row, $d['element']);
			if (!empty($d['menu'])) {
				$menus[] = $this->menuRow($d, $dm);
			}
		}

		$built = dolinova_menu_build_groups($langs, $menus);
		$extensions = $manifests->listExtensions();
		$webComponents = $manifests->listWebComponents();

		return array(
			'hash' => sha1(json_encode(array($objects, $built['menuGroups'], $extensions, $webComponents))),
			'objects' => $objects,
			'menus' => $built['menus'],
			'menuGroups' => $built['menuGroups'],
			'extensions' => $extensions,
			'webComponents' => $webComponents,
		);
	}

	/**
	 * @param array                    $d
	 * @param DoliNovaDescriptorManager $dm
	 * @return array
	 */
	private function menuRow(array $d, $dm)
	{
		$m = $d['menu'];
		return array(
			'id' => $m['id'],
			'label' => $dm->tr($d['labelPlural']),
			'route' => $m['route'],
			'icon' => isset($d['icon']) ? $d['icon'] : null,
			'position' => (int) $m['position'],
			'group' => isset($m['group']) ? (string) $m['group'] : 'other',
		);
	}
}
