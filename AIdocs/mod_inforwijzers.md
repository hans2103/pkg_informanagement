# InforWijzers module (mod_inforwijzers)

### History
- 2026-12-16: thumbnails requested with `quality=80`
- 2026-12-16: thumbnails get `width` and `height`, against layout shift
- 2026-12-16: thumbnails lazy via an `innerHTML` setter on `#id01`, which also replaces the MutationObserver for the alt text
- 2026-11-25: page created when the package moved from a site repo to its own public repo

Last updated: 2026-12-16
Verified against: 6ab7544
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
- An inline script before the integration script sets `window.inforwijzers_url` to `https://eprint.informanagement.com/Int/AccountantOnlineTemplates?ui=<code>`.
- A second inline script before it gives `#id01` its own `innerHTML` property. The widget renders all its HTML with one `innerHTML` assignment; the setter changes that HTML first: images without `loading` get `loading="lazy" decoding="async"`, images without `width` get the width from `?w=` in their address and the height of their 3:2 ratio (400x267, 900x600; no `?w=`, no attributes), so the page does not shift while they load, addresses that end in `?w=<number>` get `&quality=80` (the CDN's default is higher; measured on a live site: 29 thumbnails from 935 to 631 kB), and the decorative `alt=" "` becomes `alt=""`, so screen readers skip the thumbnails (WCAG 1.1.1). It runs on the first `readystatechange` (interactive), which comes before deferred scripts; on `DOMContentLoaded` a fast response could be rendered before the setter exists. HTML added to `#id01` in another way is not changed; none of the widget's layouts does that.
- An inline style `:where(#id01 img){height:auto}` keeps the ratio of those images; its specificity is 0, so any CSS of the site or Informanagement wins.
- `tmpl/default.php` renders `<div id="id01">` and `<div class="pubLdBXInfor">`: the ids and class Informanagement's script expects. A `<noscript>` text explains the module needs JavaScript.

## Content Security Policy

`style-src` and `script-src https://cdn.informanagement.com`, `connect-src https://eprint.informanagement.com`, and the inline scripts and style (a nonce or hash if the site's CSP has no `'unsafe-inline'`).
