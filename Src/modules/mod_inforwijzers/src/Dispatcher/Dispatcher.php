<?php

/**
 * @package     HKweb.Informanagement
 * @subpackage  mod_inforwijzers
 *
 * @copyright   (C) 2026 HKweb
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace HKweb\Module\Inforwijzers\Site\Dispatcher;

use Joomla\CMS\Dispatcher\AbstractModuleDispatcher;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Shows the Informanagement InforWijzers (advice guides). The scripts only load where the module is.
 *
 * @since  1.0.0
 */
final class Dispatcher extends AbstractModuleDispatcher
{
	private const CDN = 'https://cdn.informanagement.com/Content/ePrint/Assets/Accountants/';

	private const API = 'https://eprint.informanagement.com';

	/**
	 * Adds 'configured' to the layout data and loads the InforWijzers styles and script when it is.
	 *
	 * @return  array<string, mixed>
	 *
	 * @since   1.0.0
	 */
	protected function getLayoutData(): array
	{
		$data   = parent::getLayoutData();
		$params = $data['params'];
		$id     = (int) $params->get('office_id', 0);
		$code   = (string) $params->get('code', '');

		$data['configured'] = $id > 0 && preg_match('/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/i', $code) === 1;

		if ($data['configured'])
		{
			// @phpstan-ignore method.notFound (getDocument() is on the site application, not on CMSApplicationInterface.)
			$document = $this->getApplication()->getDocument();
			$wa       = $document->getWebAssetManager();

			// The widget's data comes from a second host, asked for late: have the connection ready. An XHR needs crossorigin.
			$document->addHeadLink(self::API, 'preconnect', 'rel', ['crossorigin' => 'anonymous']);

			// Only the widget needs these styles, so they may not block rendering: preloaded here with a low priority, behind the
			// styles of the site, and applied by the script below.
			$lazy = ['rel' => 'preload', 'as' => 'style', 'fetchpriority' => 'low', 'data-inforwijzers' => 'style'];

			if ($params->get('office_styles', 1))
			{
				$wa->registerAndUseStyle('mod_inforwijzers.settings', self::CDN . $id . '/SiteStyles/Settings.css', [], $lazy);
			}

			$wa->registerAndUseStyle('mod_inforwijzers.modals', self::CDN . 'Common/CSS/CommonModals.css', [], $lazy);

			// Integrationjs.js reads window.inforwijzers_url and renders into #id01; defer, so the container exists.
			$wa->registerAndUseScript('mod_inforwijzers.integration', self::CDN . 'Common/JS/Integrationjs.js', [], ['defer' => true]);
			$url = self::API . '/Int/AccountantOnlineTemplates?ui=' . rawurlencode($code);
			$wa->addInlineScript(
				'window.inforwijzers_url = ' . json_encode($url, JSON_UNESCAPED_SLASHES) . ';',
				['position' => 'before'],
				[],
				['mod_inforwijzers.integration']
			);

			/*
			 * Each preloaded stylesheet gets a real one right after it, so the cascade does not change. It has to be a new
			 * element: a stylesheet made by the parser would hold up the deferred integration script. An onload attribute is no
			 * option, a CSP without 'unsafe-inline' refuses it. A widget that is rendered before the styles (including their
			 * @imports) are in stays hidden until they are, or have failed, or five seconds have passed.
			 *
			 * WebKit paints nothing while a stylesheet that applies is loading, also one added by a script. So it loads with
			 * media="print" and applies from its load event. That goes through sheet.media: changing the media attribute makes
			 * WebKit load the file again, with the widget unstyled in the meantime if it may not come from the cache. The
			 * preload stays: WebKit gives up a preload that is removed while it loads, and downloads the file twice.
			 *
			 * The widget renders all its HTML with one innerHTML on #id01. Change that HTML before the browser sees it:
			 * - thumbnails get loading="lazy"; set afterwards, the downloads would already have started. The first one, usually the
			 *   largest element in view (LCP), gets fetchpriority="high" instead;
			 * - thumbnails get the width from their ?w= and the height of their 3:2 ratio, so the page does not shift (CLS);
			 * - thumbnails are requested with quality=80, like the news images: a third fewer bytes at the same size;
			 * - the decorative alt=" " becomes alt="" (WCAG 1.1.1): a screen reader would announce the file name.
			 * The first readystatechange (interactive) comes before deferred scripts run, so always before the widget.
			 */
			$wa->addInlineScript(
				'document.addEventListener("readystatechange",()=>{const r=document.getElementById("id01");if(!r)return;'
				. 'let w=true;Promise.race([new Promise(k=>setTimeout(k,5000)),'
				. 'Promise.all([...document.querySelectorAll("link[data-inforwijzers]")].map(l=>new Promise(k=>{'
				. 'const n=l.cloneNode();n.rel="stylesheet";n.removeAttribute("as");n.media="print";'
				. 'n.onload=n.onerror=()=>{if(n.sheet)n.sheet.media.mediaText="all";k()};l.after(n)})))])'
				. '.then(()=>{w=false;r.style.display=""});'
				. 'const d=Object.getOwnPropertyDescriptor(Element.prototype,"innerHTML");'
				. 'Object.defineProperty(r,"innerHTML",{configurable:true,get(){return d.get.call(this)},set(h){if(w)r.style.display="none";d.set.call(this,String(h)'
				. '.replace(/<img\b(?![^>]*\sloading=)/gi,(i=>()=>i++?\'<img loading="lazy" decoding="async"\':\'<img fetchpriority="high"\')(0))'
				. '.replace(/<img\b(?![^>]*\swidth=)(?=[^>]*\?w=(\d+))/gi,(m,w)=>`${m} width="${w}" height="${Math.round(w*2/3)}"`)'
				. '.replace(/(<img\b[^>]*\ssrc=(["\'])[^"\']*\?w=\d+)(?=\2)/gi,"$1&amp;quality=80")'
				. '.replace(/(<img\b[^>]*\salt=)(["\'])\s+\2/gi,"$1$2$2"))}})},{once:true});',
				['position' => 'before'],
				[],
				['mod_inforwijzers.integration']
			);

			// With a width and height attribute an image only keeps its ratio with height: auto. :where() lets any other CSS win.
			$wa->addInlineStyle(':where(#id01 img){height:auto}');
		}

		return $data;
	}
}
