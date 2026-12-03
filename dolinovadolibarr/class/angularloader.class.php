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
 * \file       class/angularloader.class.php
 * \ingroup    dolinova
 * \brief      Loads the Angular build (app/browser) inside a Dolibarr page or a standalone PWA page.
 *             Adapted from DoliPhotosAngularLoader. The build is expected with relative asset URLs resolved
 *             against <base href=".../dolinova/app/browser/">; absolute "/..." URLs are kept as they are.
 *             Only non secret data is exposed to the browser (window.__DOLINOVA__).
 */

/**
 * Angular loader for DoliNova.
 */
class DoliNovaAngularLoader
{
	/** @var string Absolute file path of the Angular build */
	private $angularPath;
	/** @var string Root-relative URL of the module (no host) */
	private $moduleUrl;
	/** @var string[] Stylesheet URLs */
	private $styles = array();
	/** @var string[] Module preload URLs */
	private $modulePreloads = array();
	/** @var string[] Script URLs (module type) */
	private $scripts = array();
	/** @var string session|device */
	private $mode;
	/** @var bool */
	private $hideTopMenu;
	/** @var bool */
	private $hideLeftMenu;
	/** @var bool Is the build present */
	private $built = false;

	/**
	 * @param string $mode         'session' (inside Dolibarr) or 'device' (standalone PWA)
	 * @param bool   $hideTopMenu  Hide the Dolibarr top menu (session mode)
	 * @param bool   $hideLeftMenu Hide the Dolibarr left menu (session mode)
	 */
	public function __construct($mode = 'session', $hideTopMenu = false, $hideLeftMenu = true)
	{
		global $conf;

		$this->mode = ($mode === 'device') ? 'device' : 'session';
		$this->hideTopMenu = (bool) $hideTopMenu;
		$this->hideLeftMenu = (bool) $hideLeftMenu;
		$this->angularPath = rtrim(dol_buildpath('/dolinova/app/browser', 0), '/');
		$this->moduleUrl = $this->rootRelative(dol_buildpath('/dolinova', 1));
		$this->loadAssets();
		if ($this->mode === 'session') {
			if ($this->hideTopMenu) {
				$conf->dol_hide_topmenu = 1;
			}
			if ($this->hideLeftMenu) {
				$conf->dol_hide_leftmenu = 1;
			}
		}
	}

	/**
	 * Keep only the path of a URL (never the Dolibarr host).
	 *
	 * @param string $url URL or path
	 * @return string
	 */
	private function rootRelative($url)
	{
		$url = (string) $url;
		if (preg_match('#^https?://#i', $url)) {
			$parts = parse_url($url);
			$url = isset($parts['path']) ? (string) $parts['path'] : '';
		}
		return rtrim($url, '/');
	}

	/**
	 * Document base URL for the current shell.
	 *
	 * Must be the PHP loader itself (index.php / public/app.php), NOT app/browser/.
	 * With <base href="…/app/browser/">, history.replaceState('#/route') resolves the fragment
	 * against that base and rewrites the pathname to /app/browser/ — a reload then serves the
	 * static index.html without window.__DOLINOVA__ (entity missing → ENTITY_MISMATCH).
	 *
	 * Asset URLs in scriptsHtml()/getStyles() are already root-absolute; CSS url() resolves
	 * against the stylesheet URL, so the build keeps working.
	 *
	 * @return string
	 */
	public function getBaseHref()
	{
		if ($this->mode === 'device') {
			return $this->moduleUrl.'/public/app.php';
		}
		return $this->moduleUrl.'/index.php';
	}

	/**
	 * @return string URL of the Angular build directory, with trailing slash
	 */
	public function getAppBrowserUrl()
	{
		return $this->moduleUrl.'/app/browser/';
	}

	/**
	 * @param string $asset Asset URL found in the build index.html
	 * @return string|null  Root relative URL, null when external
	 */
	private function assetUrl($asset)
	{
		$asset = (string) $asset;
		if ($asset === '' || preg_match('#^(https?:)?//#i', $asset)) {
			return null;
		}
		if ($asset[0] === '/') {
			return $asset;
		}
		return $this->getAppBrowserUrl().ltrim(preg_replace('#^\./#', '', $asset), '/');
	}

	/**
	 * Parse app/browser/index.html of the build.
	 *
	 * @return void
	 */
	private function loadAssets()
	{
		$indexHtmlPath = $this->angularPath.'/index.html';
		if (!is_readable($indexHtmlPath)) {
			return;
		}
		$content = (string) file_get_contents($indexHtmlPath);
		$this->built = (strpos($content, '<app-root') !== false);

		if (preg_match_all('/<link[^>]*href="([^"]*\.css)"/i', $content, $m)) {
			foreach ($m[1] as $css) {
				$url = $this->assetUrl($css);
				if ($url !== null) {
					$this->styles[] = $url;
				}
			}
		}
		if (preg_match_all('/<link[^>]*rel="modulepreload"[^>]*href="([^"]*)"/i', $content, $m)) {
			foreach ($m[1] as $preload) {
				$url = $this->assetUrl($preload);
				if ($url !== null) {
					$this->modulePreloads[] = $url;
				}
			}
		}
		if (preg_match_all('/<script[^>]*src="([^"]*)"[^>]*>/i', $content, $m)) {
			foreach ($m[1] as $script) {
				$url = $this->assetUrl($script);
				if ($url !== null) {
					$this->scripts[] = $url;
				}
			}
		}
	}

	/**
	 * @return bool True when the Angular build is present
	 */
	public function isBuilt()
	{
		return $this->built;
	}

	/**
	 * @return string[] Stylesheet URLs (for llxHeader)
	 */
	public function getStyles()
	{
		return $this->styles;
	}

	/**
	 * Files of the build to precache for offline use (service worker): index assets, fonts, i18n, icons.
	 *
	 * @return string[] Root relative URLs
	 */
	public function getPrecacheUrls()
	{
		$urls = array_merge($this->styles, $this->modulePreloads, $this->scripts);
		if ($this->built && is_dir($this->angularPath)) {
			$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->angularPath, FilesystemIterator::SKIP_DOTS));
			foreach ($it as $file) {
				$ext = strtolower($file->getExtension());
				if (in_array($ext, array('woff2', 'woff', 'json', 'svg', 'png', 'ico', 'webp'), true)) {
					$rel = str_replace(DIRECTORY_SEPARATOR, '/', substr($file->getPathname(), strlen($this->angularPath) + 1));
					if (strpos($rel, '3rdpartylicenses') === false) {
						$urls[] = $this->getAppBrowserUrl().$rel;
					}
				}
			}
		}
		$urls[] = $this->moduleUrl.'/img/icon-192.png';
		$urls[] = $this->moduleUrl.'/img/icon-512.png';
		$urls[] = $this->moduleUrl.'/public/app.php';
		return array_values(array_unique($urls));
	}

	/**
	 * Modification time of the build, used to version the offline cache.
	 *
	 * @return int
	 */
	public function getBuildTime()
	{
		$f = $this->angularPath.'/index.html';
		return is_readable($f) ? (int) filemtime($f) : 0;
	}

	/**
	 * Non secret runtime configuration of the application. Never put a token, key or password here.
	 *
	 * @return array
	 */
	public function getConfig()
	{
		global $langs, $conf, $user;

		$appTitle = getDolGlobalString('DOLINOVA_APP_TITLE');
		if ($appTitle === '') {
			$appTitle = 'DoliNova';
		}
		$primary = getDolGlobalString('DOLINOVA_PRIMARY_COLOR');
		if ($primary === '' || !preg_match('/^#[0-9A-Fa-f]{6}$/', $primary)) {
			$primary = '#1565c0';
		}
		$themeDefault = getDolGlobalString('DOLINOVA_THEME_DEFAULT');
		if (!in_array($themeDefault, array('nova', 'nuit', 'contraste'), true)) {
			$themeDefault = 'nova';
		}
		$entityId = isset($conf->entity) ? (int) $conf->entity : 1;
		$cfg = array(
			'mode' => $this->mode,
			'contractVersion' => DOLINOVA_CONTRACT_VERSION,
			'moduleVersion' => dolinova_version(),
			// Same keys as dolinovaangular/src/app/core/config.ts
			'moduleUrl' => $this->moduleUrl.'/',
			'sessionGatewayUrl' => $this->moduleUrl.'/ajax/gateway.php',
			'deviceGatewayUrl' => $this->moduleUrl.'/public/gateway.php',
			'loginUrl' => $this->rootRelative(defined('DOL_URL_ROOT') ? DOL_URL_ROOT : '').'/',
			'logoutUrl' => $this->rootRelative(defined('DOL_URL_ROOT') ? DOL_URL_ROOT : '').'/user/logout.php',
			'lang' => (is_object($langs) && !empty($langs->defaultlang)) ? (string) $langs->defaultlang : 'en_US',
			// Fixed at page load (N2): never take entity from a later whoami for writes / outbox.
			'entity' => $entityId,
			'brand' => array(
				'title' => $appTitle,
				'primaryColor' => $primary,
				'themeDefault' => $themeDefault,
			),
		);
		// Session mode runs inside Dolibarr chrome: never register a SW on /app/browser/ (that
		// scope serves the static index.html without __DOLINOVA__ after entity-switch reloads).
		if ($this->mode === 'session') {
			$cfg['swUrl'] = false;
		}
		// Local database scope: never mix users or entities in one Dexie DB.
		if (!empty($user->id)) {
			$cfg['scope'] = 'u'.((int) $user->id).'e'.$entityId;
		} elseif ($this->mode === 'device') {
			$cfg['scope'] = 'e'.$entityId;
		}
		return $cfg;
	}

	/**
	 * @return string HTML for the "build missing" notice
	 */
	private function notBuiltHtml()
	{
		global $langs;

		return '<div class="warning" style="margin:1em">'.dol_escape_htmltag($langs->transnoentitiesnoconv('DoliNovaAppNotBuilt')).'</div>';
	}

	/**
	 * Script tags configuration, preloads, application bootstrap.
	 *
	 * @return string
	 */
	private function scriptsHtml()
	{
		$html = '<script>window.__DOLINOVA__ = '.json_encode($this->getConfig(), JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP).';</script>';
		foreach ($this->modulePreloads as $preload) {
			$html .= '<link rel="modulepreload" href="'.dol_escape_htmltag($preload).'">';
		}
		foreach ($this->scripts as $script) {
			$html .= '<script type="module" src="'.dol_escape_htmltag($script).'"></script>';
		}
		return $html;
	}

	/**
	 * HTML to inject in a Dolibarr page (llxHeader $morehtml): session mode.
	 *
	 * @param array $options hash_route => default route when the URL has no hash
	 * @return string
	 */
	public function generateHtml($options = array())
	{
		if (!$this->built) {
			return $this->notBuiltHtml();
		}
		$appSel = '#angular-app';
		$top = $this->hideTopMenu ? 0 : 53;
		$css = 'html, body { height:100% !important; margin:0 !important; }'
			.'#id-footer { display:none !important; }'
			.'#id-left { display:none !important; }'
			.'#id-container { margin:0 !important; padding:0 !important; }'
			.$appSel.' { isolation:isolate; position:fixed !important; left:0 !important; right:0 !important; bottom:0 !important;'
			.' top:var(--dolinova-menu-top, '.$top.'px) !important; margin:0 !important; padding:0 !important; overflow:hidden !important; z-index:1; }'
			.$appSel.' app-root { display:block; position:absolute; inset:0; overflow:hidden; }';
		$js = '(function(){var hideTop='.($this->hideTopMenu ? 'true' : 'false').';var root=document.documentElement;'
			.'function measure(){var t=0;if(!hideTop){var els=document.querySelectorAll("#id-top,.side-nav-vert,.tmenudiv");'
			.'for(var i=0;i<els.length;i++){var b=Math.ceil(els[i].getBoundingClientRect().bottom);if(b>t)t=b;}if(t<1)t=53;}'
			.'root.style.setProperty("--dolinova-menu-top",t+"px");}'
			.'measure();window.addEventListener("resize",measure);setTimeout(measure,50);setTimeout(measure,500);})();';

		$html = '<style id="dolinova-embed-layout">'.$css.'</style><script>'.$js.'</script>';
		$html .= '<base href="'.dol_escape_htmltag($this->getBaseHref()).'">';
		$html .= '<div id="angular-app"><app-root></app-root></div>';
		$html .= $this->scriptsHtml();
		if (!empty($options['hash_route'])) {
			$route = preg_replace('/[^a-zA-Z0-9_\/\-\?=&#]/', '', (string) $options['hash_route']);
			$html .= '<script>if(!location.hash){location.hash='.json_encode($route).';}</script>';
		}
		return $html;
	}

	/**
	 * Complete HTML document for the standalone PWA shell (device mode).
	 *
	 * @param string $title       Page title
	 * @param string $extraHead   Extra HTML in <head> (non secret)
	 * @param string $extraScript Inline script run before the application (non secret)
	 * @param string $manifestQuery Query string for the manifest link ('' or '?k=...')
	 * @return string
	 */
	public function generatePage($title, $extraHead = '', $extraScript = '', $manifestQuery = '')
	{
		global $langs;

		$lang = (is_object($langs) && !empty($langs->defaultlang)) ? substr((string) $langs->defaultlang, 0, 2) : 'en';
		$html = '<!doctype html><html lang="'.dol_escape_htmltag($lang).'"><head><meta charset="utf-8">';
		$html .= '<title>'.dol_escape_htmltag($title).'</title>';
		$html .= '<base href="'.dol_escape_htmltag($this->getBaseHref()).'">';
		$html .= '<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">';
		$primary = getDolGlobalString('DOLINOVA_PRIMARY_COLOR');
		if ($primary === '' || !preg_match('/^#[0-9A-Fa-f]{6}$/', $primary)) {
			$primary = '#1565c0';
		}
		$html .= '<meta name="theme-color" content="'.dol_escape_htmltag($primary).'">';
		$html .= '<meta name="mobile-web-app-capable" content="yes"><meta name="apple-mobile-web-app-capable" content="yes">';
		$html .= '<meta name="referrer" content="no-referrer">';
		$html .= '<link rel="manifest" href="'.dol_escape_htmltag($this->moduleUrl.'/public/manifest.php'.$manifestQuery).'">';
		$html .= '<link rel="icon" href="'.dol_escape_htmltag($this->moduleUrl.'/img/icon-192.png').'">';
		$html .= '<link rel="apple-touch-icon" href="'.dol_escape_htmltag($this->moduleUrl.'/img/icon-192.png').'">';
		foreach ($this->styles as $css) {
			$html .= '<link rel="stylesheet" href="'.dol_escape_htmltag($css).'">';
		}
		$html .= $extraHead.'</head><body>';
		if ($this->built) {
			$html .= '<app-root></app-root>';
			if ($extraScript !== '') {
				$html .= '<script>'.$extraScript.'</script>';
			}
			$html .= $this->scriptsHtml();
		} else {
			$html .= $this->notBuiltHtml();
		}
		$html .= '</body></html>';
		return $html;
	}
}
