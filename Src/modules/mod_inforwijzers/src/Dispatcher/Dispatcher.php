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
			$wa = $this->getApplication()->getDocument()->getWebAssetManager();

			if ($params->get('office_styles', 1))
			{
				$wa->registerAndUseStyle('mod_inforwijzers.settings', self::CDN . $id . '/SiteStyles/Settings.css');
			}

			$wa->registerAndUseStyle('mod_inforwijzers.modals', self::CDN . 'Common/CSS/CommonModals.css');

			// Integrationjs.js reads window.inforwijzers_url and renders into #id01; defer, so the container exists.
			$wa->registerAndUseScript('mod_inforwijzers.integration', self::CDN . 'Common/JS/Integrationjs.js', [], ['defer' => true]);
			$url = 'https://eprint.informanagement.com/Int/AccountantOnlineTemplates?ui=' . rawurlencode($code);
			$wa->addInlineScript(
				'window.inforwijzers_url = ' . json_encode($url, JSON_UNESCAPED_SLASHES) . ';',
				['position' => 'before'],
				[],
				['mod_inforwijzers.integration']
			);

			/*
			 * The widget renders all its HTML with one innerHTML on #id01. Change that HTML before the browser sees it:
			 * - thumbnails get loading="lazy"; set afterwards, the downloads would already have started;
			 * - thumbnails get the width from their ?w= and the height of their 3:2 ratio, so the page does not shift (CLS);
			 * - thumbnails are requested with quality=80, like the news images: a third fewer bytes at the same size;
			 * - the decorative alt=" " becomes alt="" (WCAG 1.1.1): a screen reader would announce the file name.
			 * The first readystatechange (interactive) comes before deferred scripts run, so always before the widget.
			 */
			$wa->addInlineScript(
				'document.addEventListener("readystatechange",()=>{const r=document.getElementById("id01");if(!r)return;'
				. 'const d=Object.getOwnPropertyDescriptor(Element.prototype,"innerHTML");'
				. 'Object.defineProperty(r,"innerHTML",{configurable:true,get(){return d.get.call(this)},set(h){d.set.call(this,String(h)'
				. '.replace(/<img\b(?![^>]*\sloading=)/gi,\'<img loading="lazy" decoding="async"\')'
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
