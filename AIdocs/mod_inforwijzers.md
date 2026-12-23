# InforWijzers module (mod_inforwijzers)

### History
- 2026-12-23: the stylesheets load with `media="print"` and apply from their load event, so they do not hold up the first paint in WebKit either; the preloads stay in the page, so WebKit downloads them once
- 2026-12-23: Informanagement's stylesheets no longer block rendering; `preconnect` to the API host; the first thumbnail not lazy, with `fetchpriority="high"`
- 2026-12-16: thumbnails requested with `quality=80`
- 2026-12-16: thumbnails get `width` and `height`, against layout shift
- 2026-12-16: thumbnails lazy via an `innerHTML` setter on `#id01`, which also replaces the MutationObserver for the alt text
- 2026-11-25: page created when the package moved from a site repo to its own public repo

Last updated: 2026-12-23
Verified against: feb4116
Covers:
- Src/modules/mod_inforwijzers/

## Purpose

Shows Informanagement's InforWijzers (advice guides) for the office. Replaces the WordPress plugin *Informanagement InforWijzers*, which loaded its scripts render-blocking on every page.

## Settings

- `office_id` (required, integer) and `code` (required, a GUID): both from Informanagement.
- `office_styles` (default on): loads the office's own `SiteStyles/Settings.css` from the CDN.
- Standard `layout` and `moduleclass_sfx`.

## Behaviour

- `Dispatcher::getLayoutData()` sets `configured` only when `office_id > 0` and `code` is a GUID. Not configured: the layout shows `MOD_INFORWIJZERS_NOT_CONFIGURED` to users who may manage modules, and nothing to visitors.
- Configured: registers on the web asset manager `CommonModals.css`, optionally the office stylesheet, and `Common/JS/Integrationjs.js` with `defer`, all from `https://cdn.informanagement.com/Content/ePrint/Assets/Accountants/`. Assets are only added on pages that render the module.
- The stylesheets do not block rendering: they are rendered as `<link rel="preload" as="style" fetchpriority="low" data-inforwijzers="style">`, and the inline script on `#id01` (below) adds a new `rel="stylesheet"` element right after each one, so the cascade stays the same. It is a new element, not a changed `rel`, because a stylesheet made by the parser would hold up the deferred `Integrationjs.js`; it is not an `onload` attribute, because a CSP without `'unsafe-inline'` refuses that. The low priority leaves the bandwidth to the site's own styles; without it Lighthouse still counts the preloads in its simulated FCP.
- WebKit (Safari) paints nothing while a stylesheet that applies is loading, also one added by a script. So the new element starts with `media="print"`, and its load event (or error event: a failed `@import` may leave a usable sheet) sets `sheet.media.mediaText` to `all`. Two details matter in WebKit:
  - Do not change the `media` attribute instead: WebKit then loads the file again. From the cache that is harmless, but with `no-store` it is a second full download, with the widget already visible and unstyled.
  - Do not remove the preload (`replaceWith()`): WebKit gives up a preload that is removed while it loads, and downloads the file twice.
- A widget that is rendered before those stylesheets (with their `@import`s) are in gets `display: none` until they have loaded or failed, with a limit of five seconds. So it never shows unstyled first, unless the CDN is slower than that.
- `<link rel="preconnect" href="https://eprint.informanagement.com" crossorigin="anonymous">`: the widget's data comes from that host, in an XHR that only starts after `Integrationjs.js`. The CDN needs none, the preloads open that connection.
- An inline script before the integration script sets `window.inforwijzers_url` to `https://eprint.informanagement.com/Int/AccountantOnlineTemplates?ui=<code>`.
- A second inline script before it gives `#id01` its own `innerHTML` property. The widget renders all its HTML with one `innerHTML` assignment; the setter changes that HTML first: images without `loading` get `loading="lazy" decoding="async"`, except the first, which gets `fetchpriority="high"` (a thumbnail in the first row is the LCP element), images without `width` get the width from `?w=` in their address and the height of their 3:2 ratio (400x267, 900x600; no `?w=`, no attributes), so the page does not shift while they load, addresses that end in `?w=<number>` get `&quality=80` (the CDN's default is higher; measured on a live site: 29 thumbnails from 935 to 631 kB), and the decorative `alt=" "` becomes `alt=""`, so screen readers skip the thumbnails (WCAG 1.1.1). It runs on the first `readystatechange` (interactive), which comes before deferred scripts; on `DOMContentLoaded` a fast response could be rendered before the setter exists. HTML added to `#id01` in another way is not changed; none of the widget's layouts does that.
- An inline style `:where(#id01 img){height:auto}` keeps the ratio of those images; its specificity is 0, so any CSS of the site or Informanagement wins.
- `tmpl/default.php` renders `<div id="id01">` and `<div class="pubLdBXInfor">`: the ids and class Informanagement's script expects. A `<noscript>` text explains the module needs JavaScript.

## Content Security Policy

`style-src` and `script-src https://cdn.informanagement.com`, `connect-src https://eprint.informanagement.com`, and the inline scripts and style (a nonce or hash if the site's CSP has no `'unsafe-inline'`).

## Measuring

Chrome ignores `preconnect` in incognito profiles, which includes Playwright's `browser.newContext()`: use `launchPersistentContext()`. The response time of Informanagement's API varies by seconds, so compare versions with recorded responses. Measured that way on 2026-12-23 (median of 7, mobile 150 ms round trip and 1.6 Mbps, desktop 40 ms and 10 Mbps): mobile FCP 1052 → 956 ms and LCP 2884 → 2340 ms, desktop FCP 316 → 232 ms and LCP 1112 → 784 ms, CLS at most 0.0004 (a web font swap in the heading, not the widget).

Playwright's `route` without an answer misleads in WebKit; delay the stylesheets with a real local server. Measured that way on 2026-12-23 with Playwright's WebKit 27.2 and eight seconds of delay: FCP 8041 → 65 ms, each stylesheet requested twice → once. From the real CDN, without delay (median of 5): FCP 117 → 42 ms. In Chromium nothing changes.
