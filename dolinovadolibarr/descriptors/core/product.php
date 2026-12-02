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
 * \file       descriptors/core/product.php
 * \ingroup    dolinova
 * \brief      Descriptor of Dolibarr "product" (products & services).
 *
 * Product::$fields is incomplete (no type/price/VAT/status): Compat::getFields reinjects
 * the commercial columns used below (fk_product_type, tosell, tobuy, price, tva_tx, …).
 */

return array(
	'element'   => 'product',
	'class'     => 'Product',
	'classfile' => 'product/class/product.class.php',
	'module'    => 'product',
	'label'     => 'Product',
	'labelPlural' => 'Products',
	'icon'      => 'inventory_2',
	'refField'  => 'ref',
	'refLookup' => array('barcode'),
	'titleFields' => array('ref', 'label'),
	'searchFields' => array('ref', 'label', 'barcode', 'description'),
	'rights' => array(
		'read'   => array('produit', 'lire'),
		'create' => array('produit', 'creer'),
		'update' => array('produit', 'creer'),
		'delete' => array('produit', 'supprimer'),
	),
	'triggers' => array('create' => 'PRODUCT_CREATE', 'update' => 'PRODUCT_MODIFY', 'delete' => 'PRODUCT_DELETE'),
	'hookContexts' => array('productcard', 'globalcard'),
	'menu' => array('id' => 'products', 'route' => '/product', 'position' => 10, 'group' => 'sales'),
	'sections' => array(
		array('key' => 'main',  'label' => 'General',  'position' => 10, 'icon' => 'badge'),
		array('key' => 'price', 'label' => 'SellingPrice', 'position' => 20, 'icon' => 'sell'),
		array('key' => 'notes', 'label' => 'Notes', 'position' => 30, 'icon' => 'notes'),
	),
	'fields' => array(
		'ref'   => array('required' => 1, 'visible' => 1, 'section' => 'main', 'contexts' => 'list,card,create,edit'),
		'label' => array('required' => 1, 'visible' => 1, 'section' => 'main', 'contexts' => 'list,card,create,edit'),
		'fk_product_type' => array(
			'required' => 1,
			'visible' => 1,
			'section' => 'main',
			'widget' => 'select',
			'property' => 'type',
			'options' => array(0 => 'Product', 1 => 'Service'),
			'default' => 0,
			'label' => 'Type',
			'contexts' => 'list,card,create,edit',
		),
		'barcode' => array('visible' => 1, 'section' => 'main', 'contexts' => 'card,create,edit',
			'enabled' => "isModEnabled('barcode')"),
		'description' => array('visible' => 1, 'section' => 'main', 'widget' => 'textarea', 'contexts' => 'card,create,edit'),
		'price' => array('visible' => 1, 'section' => 'price', 'widget' => 'number', 'contexts' => 'list,card,create,edit', 'label' => 'SellingPriceHT'),
		'price_base_type' => array(
			'visible' => 1,
			'section' => 'price',
			'widget' => 'select',
			'options' => array('HT' => 'HT', 'TTC' => 'TTC'),
			'default' => 'HT',
			'contexts' => 'card,create,edit',
			'label' => 'PriceBase',
		),
		'tva_tx' => array('visible' => 1, 'section' => 'price', 'default' => 20, 'contexts' => 'list,card,create,edit', 'label' => 'VAT'),
		'tosell' => array(
			'visible' => 1,
			'section' => 'main',
			'widget' => 'status',
			'property' => 'status',
			'options' => array(0 => 'ProductStatusNotOnSellShort', 1 => 'ProductStatusOnSellShort'),
			'default' => 1,
			'label' => 'Status',
			'contexts' => 'list,card,create,edit',
		),
		'tobuy' => array(
			'visible' => 1,
			'section' => 'main',
			'widget' => 'status',
			'property' => 'status_buy',
			'options' => array(0 => 'ProductStatusNotOnBuyShort', 1 => 'ProductStatusOnBuyShort'),
			'default' => 0,
			'label' => 'StatusBuy',
			'contexts' => 'card,create,edit',
		),
		'note_public' => array('visible' => 1, 'section' => 'notes', 'widget' => 'html', 'contexts' => 'card,edit'),
		'note' => array('visible' => 1, 'section' => 'notes', 'widget' => 'html', 'property' => 'note_private', 'contexts' => 'card,edit', 'label' => 'NotePrivate'),
		// Hidden technical VAT locals — Product::$fields marks them notnull without useful UI.
		'localtax1_tx' => array('visible' => 0),
		'localtax1_type' => array('visible' => 0, 'default' => '0'),
		'localtax2_tx' => array('visible' => 0),
		'localtax2_type' => array('visible' => 0, 'default' => '0'),
	),
	'listDefaults' => array('columns' => array('ref', 'label', 'fk_product_type', 'price', 'tva_tx', 'tosell'), 'sort' => array('ref', 'asc')),
	'offline' => array('allowed' => true, 'defaultScope' => 'all'),
);
