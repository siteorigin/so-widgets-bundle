=== SiteOrigin Widgets Bundle ===
Contributors: gpriday, braam-genis, alexgso
Tags: widgets, blocks, contact form, blog, slider
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 7.0
Stable tag: 2.0.0
License: GPLv3 or later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

Create pages with 28 widgets for the WordPress block editor, classic widget areas and Page Builder by SiteOrigin.

== Description ==

This 2.0 development build is for staging and upgrade tests. Keep a backup of your database, media and installed plugins before testing it.

Insert SiteOrigin blocks in the WordPress editor, open the full editor to work beside a preview, or use the same settings in Page Builder. Native WordPress media, icon, link, query and layout fields share the same widget data.

* Create headings, buttons, button grids, calls to action, feature lists, price tables and testimonials.
* Publish posts, recent posts, author boxes, taxonomy lists and carousels.
* Add images, galleries, video, maps, slides, animations and contact forms.
* Organize longer pages with accordions, tabs, layout slides and reusable Page Builder layouts.

Version 2 reads the saved widget classes, WordPress option names and both generations of SiteOrigin widget blocks. Saving a widget block also stores readable HTML in the post. That HTML remains available when the widget is no longer installed. Some features such as forms, dynamic listings and animation require the plugin.

== Installation ==

1. Use a staging copy of your WordPress site. Keep the previous plugin archive and a database backup.
2. Upload the plugin ZIP from Plugins > Add Plugin > Upload Plugin. For an upgrade, replace the existing SiteOrigin Widgets Bundle directory.
3. Activate SiteOrigin Widgets Bundle. Review widget availability in Plugins > SiteOrigin Widgets.
4. Check existing pages in the front end and the editor before saving changes. Test contact delivery and any third-party add-ons separately.

== External services ==

Google Fonts is off by default on a fresh installation. Sites upgrading from an earlier release retain their existing behavior until an administrator changes Plugins > SiteOrigin Widgets > Load Google Fonts from external providers. With loading enabled, a widget using a Google font can ask the visitor's or editor's browser to load stylesheets and font files from Google. Google receives the font selection and request information such as the IP address and browser headers. The font picker searches a local catalog. Turning off external requests keeps saved selections available for locally installed or locally hosted fonts.

[Google Fonts and privacy](https://developers.google.com/fonts/faq/privacy) | [Google APIs Terms of Service](https://developers.google.com/terms)

Image Search appears on image controls for people who can upload files. Searching or choosing a suggested keyword sends the words and page number through the site to SiteOrigin’s stock service. After a search, the browser requests preview images from Pixabay. This can disclose the browser’s IP address and request headers to that host. Importing a selection downloads the file to the WordPress Media Library. Check the image details and license before use.

[SiteOrigin image controls](https://siteorigin.com/widgets-bundle/image-widget/) | [SiteOrigin privacy](https://siteorigin.com/privacy/) | [SiteOrigin terms](https://siteorigin.com/terms/) | [Pixabay terms](https://pixabay.com/service/terms/) | [Pixabay privacy](https://pixabay.com/service/privacy/)

A configured Google Maps widget loads an interactive map or static image near the viewport. Enabling the map consent notice defers loading until the visitor selects the button. Requests can include the site's browser API key, map locations, selected routes, IP address and browser headers. Address lookups use Google's geocoding service. A fallback link opens the chosen destination when clicked.

[Google Maps terms](https://cloud.google.com/maps-platform/terms) | [Google privacy](https://policies.google.com/privacy) | [Geocoding](https://developers.google.com/maps/documentation/javascript/geocoding)

Contact Form offers these optional spam checks.

* Google reCAPTCHA v2 loads a challenge with the form. Version 3 requests a score on submission. The browser connects to Google with the site key and request details. Your server sends the response token and its secret key to Google for verification.
* A reCAPTCHA secret entered in a widget is part of its editable source, revisions and exports. Administrators can supply it from a server-side key store with the siteorigin_widgets_contact_recaptcha_secret filter and leave the corresponding secret field empty. Do this before publishing forms in WPBakery shortcodes. WordPress may display their settings as plain text if Widgets Bundle is removed.
* If you enable Akismet in the form and configure the Akismet plugin, the site sends the submitter's name, email, subject, message fields, IP address, browser identifier and the site URL to Akismet for a spam decision.

[Google terms](https://policies.google.com/terms) | [Google privacy](https://policies.google.com/privacy) | [reCAPTCHA verification](https://developers.google.com/recaptcha/docs/verify) | [Akismet terms](https://akismet.com/tos/) | [Akismet privacy](https://akismet.com/privacy/) | [Akismet spam checks](https://akismet.com/developers/detailed-docs/comment-check/)

Author Box can show an avatar from WordPress. If your site uses Gravatar, the browser requests an image using a hash of the author's email address. Gravatar receives this identifier and the visitor's request information.

[Gravatar privacy](https://support.gravatar.com/privacy-and-security/data-privacy/) | [Automattic terms](https://automattic.com/tos/)

A Video or Editor widget with a supported YouTube or Vimeo URL can display a player on a live page. The visitor's browser contacts the provider to display that player, sharing the selected media ID, IP address and browser request information. The editor preview and disabled-plugin copy do not load these players. Review consent requirements and provider settings before publishing external media.

[YouTube terms](https://www.youtube.com/t/terms) | [Google privacy](https://policies.google.com/privacy) | [Vimeo terms](https://vimeo.com/terms) | [Vimeo privacy](https://vimeo.com/privacy)

If you choose media on another server, visitors' browsers can request images, video or animation files directly from that server. Lottie Player loads the selected animation data and its related images. Use the Media Library to keep files on your site.

The SiteOrigin Installer uses WordPress's directory and update services to install or update selected plugins and themes. WordPress can send the requested product name and information about your installation to WordPress.org when you perform these actions.

[WordPress.org privacy](https://wordpress.org/about/privacy/)

Previously saved click actions can call an existing installation of Popup Maker, Calendly, Google Analytics, Google Tag Manager or Meta Pixel when a visitor activates a Button or Contact submit control. The bundle does not install those services. Review your site's provider and consent settings before using a saved action.

== Frequently Asked Questions ==

= Does the bundle require Page Builder? =

No. Use individual widgets as blocks or in widget areas. Layout fields that embed a Page Builder document need Page Builder by SiteOrigin.

= What happens if I deactivate the plugin? =

Widget blocks saved by version 2 include a static representation. For older blocks, review missing copies in Tools > SiteOrigin Widgets saved copies. An administrator can prepare and restore one document at a time. A normal editor save also creates eligible copies. Interactive elements require the plugin. A conversion to native WordPress blocks keeps visible content and removes the widget settings from that block.

Older WPBakery shortcodes can show raw settings when Widgets Bundle is off. Use Review WPBakery shortcodes on the same Tools screen to find editable documents that may contain them. Move private keys to a server setting and clear old values before deactivation. Check custom fields and widget areas separately.

= Can I recover an unfinished change to a classic widget? =

On the classic Widgets screen, reopen the same browser tab within five minutes. If a matching draft is available, choose Restore changes, review the form and Save. Discard changes removes the offer. Eligible edits use memory and a temporary, single-use browser session storage entry on page exit. Ordinary text can include sensitive content. Administrators can disable this feature using the siteorigin_widgets_backup filter. Gutenberg and Page Builder use their own recovery tools.

= What happens to an old Onclick field? =

Open the Button attributes or Contact settings and check Saved click action. A limited set of single popup, booking and analytics actions can work with an installed service. Other code stays inactive. You can assign a Button ID, configure the replacement through the provider, then clear the old value.

= How do I test an upgrade? =

Keep the production site unchanged while testing. Compare desktop, tablet and phone layouts, translated pages, custom widget styles, links and contact forms. Test a rollback on the staging copy before scheduling an upgrade.

= Can I return to Widgets Bundle 1.x? =

Before downgrading, back up the site and use Tools > SiteOrigin Widgets rollback on staging while version 2 is active. Preparation removes generated block HTML so the earlier editor can open the document. It preserves the widget data and a private snapshot. Prepare Widgets Bundle before Page Builder when downgrading both. Restore the snapshots in reverse order, before making further edits.

== Changelog ==

= 2.0.0 development =
* Rebuilt the editor and rendering for all 28 widgets.
* Added native WordPress block editing, per-widget previews and portable saved content.
* Added a reversible saved-copy tool for older block documents and block widget areas.
* Restored older widget and extension contracts, including nested editor settings and legacy block data.
* Added regression tests for upgrades, integrations, translated content and front-end behavior.

See changelog.txt for previous releases.

== Upgrade Notice ==

= 2.0.0 =
Use this development build on staging. Back up the site and verify your current plugins, theme and content before considering a production change.
