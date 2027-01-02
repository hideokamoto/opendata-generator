=== OpenData Generator ===
Contributors: hideokamoto
Donate link: https://note.mu/hideokamoto/n/nd0cecce0e758
Tags: json-ld,opendata
Requires at least: 5.9
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 3.0.2
License: GPLv2 or later
License URI: http://www.gnu.org/licenses/gpl-2.0.html

Easy Make OpenData from WordPress CustomFields.

== Description ==

This is Simple OpenData Generator Plugin.
You can only 2 step to convert WordPress Custom Fields Data to JSON-LD Data.

STEP1: Install and activate this Plugin.
STEP2: Mapping Custome Field Name and RDF Schema(Default:http://schema.org)

If you want to search posts, you can use WP_Query params.

Easy Customize "@Context", and easy select output Custom Fields Content.

== Installation ==

1. Upload `opendata-generator` directory to the `/wp-content/plugins/` directory
2. Activate the plugin through the 'Plugins' menu in WordPress

== Frequently Asked Questions ==



== Screenshots ==

1. No Images



== Changelog ==

= 3.1.0 =
- Fixed: names without a prefix were lost when the JSON-LD was converted to RDF, unless exactly one vocabulary was saved.
- Fixed: `[post-url]/odg-jsonld/` returned every post with status 404. It now returns that post or page.
- Fixed: only the first value of a custom field with several values was published.
- Fixed: posts without mapped values used up places in the list.
- Added the `paged` filter.
- Added block editor support: mappings have their own form, and posts have a sidebar panel for the mapped custom fields.
- Added an `@id` to each node of `@graph`.

= 3.0.4 =
- Fixed: a PHP deprecation notice on the Schema Settings screen before any vocabulary is saved (PHP 8.1 and later).
- Tested with WordPress 7.2.

= 3.0.3 =
Security and maintenance release.
- The JSON-LD endpoint returns only published, non-password-protected posts of public post types. The `post_status` filter is no longer accepted.
- Query filters are limited to an allow list and sanitized; array values are ignored.
- Schema settings: nonce and `manage_options` capability checks, sanitized input, redirect after saving.
- `Access-Control-Allow-Origin: *` is sent only by the JSON-LD endpoints, not by every page.
- Fixed: mappings beyond the 10th were ignored; a warning when no mapping exists; `&` in a context IRI was HTML-escaped in JSON; the global post was not restored after building JSON-LD.
- Uninstall removes the plugin's option and mapping posts (on every site of a multisite network).
- Requires WordPress 5.9 and PHP 7.4. Tested with WordPress 7.1.

= 3.0.2 =
- Fix Activation error

= 3.0alpha =
2015/11/29 Fully remake.
- Support "@Graph" Parameter
- Support Schema Mapping page
- Only show Root content.

= 2.0alpha =
2015/11/21 Remake.

= 1.6 =
2015/06/02 Translate Ready.

= 1.5 =
2015/05/11 Support WP_Query's param.

= 1.4 =
2015/05/06 Refactor for WordPress Plugin DIR.

= 1.3 =
2015/03/03 Code refactoring.

= 1.2 =
2015/02/20 Support Category Archives.

= 1.1 =
2015/01/17 Add @context setting panel.

= 1.0 =
2014/12/30 released


== Upgrade Notice ==

= 3.0.3 =
Security release: the JSON-LD endpoint no longer exposes drafts, private or password-protected posts. Requires WordPress 5.9 and PHP 7.4.

= 3.0.2 =
- Fix Activation error
