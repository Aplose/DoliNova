<?php
/* Copyright (C) 2026 Aplose — MOD-21 redirect map (classic URL → DoliNova hash) */

/**
 * Source of truth for MOD-21 redirects. Consumed by js/dolinova-redirect.js.php.
 *
 * Rule shapes:
 * - list:  paths[] + hash
 * - card:  paths[] + idParams[] + createActions[] + hashNew + hashCard (+ optional hashFallback)
 *
 * @return array<int,array<string,mixed>>
 */
function dolinova_redirect_map()
{
	return array(
		array('paths' => array('/societe/list.php'), 'hash' => '#/societe'),
		array(
			'paths' => array('/societe/card.php'),
			'idParams' => array('socid', 'id'),
			'createActions' => array('create'),
			'hashNew' => '#/societe/new',
			'hashCard' => '#/societe/{id}',
			'hashFallback' => '#/societe',
		),
		array('paths' => array('/contact/list.php', '/societe/contact/list.php'), 'hash' => '#/contact'),
		array(
			'paths' => array('/contact/card.php'),
			'idParams' => array('id'),
			'createActions' => array('create'),
			'hashNew' => '#/contact/new',
			'hashCard' => '#/contact/{id}',
			'hashFallback' => '#/contact',
		),
		array('paths' => array('/user/list.php'), 'hash' => '#/users'),
		array(
			'paths' => array('/user/card.php'),
			'idParams' => array('id'),
			'createActions' => array('create'),
			'hashNew' => '#/users/new',
			'hashCard' => '#/users/{id}',
			'hashFallback' => '#/users',
		),
		array('paths' => array('/user/group/list.php'), 'hash' => '#/groups'),
		array(
			'paths' => array('/user/group/card.php'),
			'idParams' => array('id'),
			'createActions' => array('create'),
			'hashNew' => '#/groups/new',
			'hashCard' => '#/groups/{id}',
			'hashFallback' => '#/groups',
		),
		array('paths' => array('/product/list.php'), 'hash' => '#/product'),
		array(
			'paths' => array('/product/card.php'),
			'idParams' => array('id'),
			'createActions' => array('create', 'add'),
			'hashNew' => '#/product/new',
			'hashCard' => '#/product/{id}',
			'hashFallback' => '#/product',
		),
		array('paths' => array('/comm/propal/list.php'), 'hash' => '#/propal'),
		array(
			'paths' => array('/comm/propal/card.php'),
			'idParams' => array('id'),
			'createActions' => array('create'),
			'hashNew' => '#/propal/new',
			'hashCard' => '#/propal/{id}',
			'hashFallback' => '#/propal',
		),
		array('paths' => array('/commande/list.php'), 'hash' => '#/commande'),
		array(
			'paths' => array('/commande/card.php'),
			'idParams' => array('id'),
			'createActions' => array('create'),
			'hashNew' => '#/commande/new',
			'hashCard' => '#/commande/{id}',
			'hashFallback' => '#/commande',
		),
		array('paths' => array('/compta/facture/list.php'), 'hash' => '#/facture'),
		array(
			'paths' => array('/compta/facture/card.php'),
			'idParams' => array('id'),
			'createActions' => array('create'),
			'hashNew' => '#/facture/new',
			'hashCard' => '#/facture/{id}',
			'hashFallback' => '#/facture',
		),
		array('paths' => array('/comm/action/list.php', '/comm/action/index.php'), 'hash' => '#/action'),
		array(
			'paths' => array('/comm/action/card.php'),
			'idParams' => array('id'),
			'createActions' => array('create'),
			'hashNew' => '#/action/new',
			'hashCard' => '#/action/{id}',
			'hashFallback' => '#/action',
		),
		array('paths' => array('/projet/list.php'), 'hash' => '#/project'),
		array(
			'paths' => array('/projet/card.php'),
			'idParams' => array('id'),
			'createActions' => array('create'),
			'hashNew' => '#/project/new',
			'hashCard' => '#/project/{id}',
			'hashFallback' => '#/project',
		),
		array('paths' => array('/ticket/list.php'), 'hash' => '#/ticket'),
		array(
			'paths' => array('/ticket/card.php'),
			'idParams' => array('id'),
			'createActions' => array('create'),
			'hashNew' => '#/ticket/new',
			'hashCard' => '#/ticket/{id}',
			'hashFallback' => '#/ticket',
		),
		array('paths' => array('/fichinter/list.php'), 'hash' => '#/fichinter'),
		array(
			'paths' => array('/fichinter/card.php'),
			'idParams' => array('id'),
			'createActions' => array('create'),
			'hashNew' => '#/fichinter/new',
			'hashCard' => '#/fichinter/{id}',
			'hashFallback' => '#/fichinter',
		),
		array('paths' => array('/product/stock/list.php'), 'hash' => '#/stock'),
		array('paths' => array('/expedition/list.php'), 'hash' => '#/shipping'),
		array('paths' => array('/fourn/commande/list.php'), 'hash' => '#/order_supplier'),
		array('paths' => array('/fourn/facture/list.php'), 'hash' => '#/invoice_supplier'),
		array('paths' => array('/expensereport/list.php'), 'hash' => '#/expensereport'),
		array('paths' => array('/holiday/list.php'), 'hash' => '#/holiday'),
		array('paths' => array('/contrat/list.php'), 'hash' => '#/contrat'),
		array('paths' => array('/adherents/list.php'), 'hash' => '#/member'),
		// Lot 5 — administration screens with Nova equivalents
		array('paths' => array('/admin/modules.php'), 'hash' => '#/parametrage/modules'),
		array('paths' => array('/admin/ihm.php'), 'hash' => '#/parametrage/general'),
		array('paths' => array('/admin/extrafields.php'), 'hash' => '#/parametrage/extrafields'),
	);
}

/**
 * Build the JS body that applies the redirect map + MOD-22 classic-embed fallback.
 *
 * @param string $root DOL_URL_ROOT trimmed
 * @param string $app  Absolute URL to dolinova/index.php
 * @param bool   $defaultUi
 * @param bool   $legacyPages redirect when user has no dolinova.legacy
 * @return string JavaScript (without surrounding IIFE)
 */
function dolinova_redirect_js_body($root, $app, $defaultUi, $legacyPages)
{
	$mapJson = json_encode(dolinova_redirect_map(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
	if ($mapJson === false) {
		$mapJson = '[]';
	}

	$js = 'var root='.json_encode($root).',app='.json_encode($app).',p=location.pathname,q=location.search;'
		.'var defaultUi='.($defaultUi ? 'true' : 'false')
		.',legacyPages='.($legacyPages ? 'true' : 'false').';'
		.'var map='.$mapJson.';'
		.'function qs(n){var m=q.match(new RegExp("[?&]"+n+"=([^&]*)"));return m?decodeURIComponent(m[1].replace(/\\+/g," ")):"";}'
		.'function go(hash){location.replace(app+hash);}'
		// MOD-20 home
		.'if(defaultUi){'
		.'var home=(p===root+"/"||p===root+"/index.php"||p===root);'
		.'if(home){go("#/home");return;}'
		.'}'
		.'if(!legacyPages){return;}'
		// Exact / prefix path match against map
		.'function pathMatch(rulePath){'
		.'var full=root+rulePath;'
		.'if(rulePath.slice(-1)==="/"){return p===full||p.indexOf(full)===0;}'
		.'return p===full;'
		.'}'
		.'for(var i=0;i<map.length;i++){'
		.'var r=map[i],paths=r.paths||[];'
		.'var hit=false;for(var j=0;j<paths.length;j++){if(pathMatch(paths[j])){hit=true;break;}}'
		.'if(!hit){continue;}'
		.'if(r.hash&&!r.hashCard){go(r.hash);return;}'
		.'if(r.hashCard){'
		.'var action=qs("action"),id=0,params=r.idParams||["id"];'
		.'for(var k=0;k<params.length;k++){var v=parseInt(qs(params[k]),10);if(v>0){id=v;break;}}'
		.'var creates=r.createActions||["create"];'
		.'var isCreate=false;for(var c=0;c<creates.length;c++){if(action===creates[c]){isCreate=true;break;}}'
		.'if(isCreate){go(r.hashNew||"#/home");return;}'
		.'if((!action||action==="view")&&id>0){go(String(r.hashCard).replace("{id}",String(id)));return;}'
		.'if(r.hashFallback){go(r.hashFallback);return;}'
		.'}'
		.'}'
		// MOD-22 / MOD-30: unmapped classic HTML → in-shell embed (never leave Nova chrome)
		.'var skip=/\\/(dolinova|ajax|api|restapi|core\\/ajax|core\\/modules|includes)\\//.test(p)'
		.'||/\\/(document|viewimage|filefunc|main|master|login|logout|user\\/passwordforgotten)\\.php$/.test(p)'
		.'||!/\\.php$/.test(p);'
		.'if(!skip){'
		.'var u=location.pathname+location.search;'
		.'go("#/classic?u="+encodeURIComponent(u));'
		.'}';

	return $js;
}
