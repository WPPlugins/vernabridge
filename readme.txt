=== Vernabridge – AI Website Translation ===
Contributors: codersuraz
Tags: translation, multilingual, ai, translate, language switcher
Requires at least: 7.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Always-free AI website translation for WordPress. Connect your own AI provider via WordPress Connectors to translate your site with no paywalls.

== Description ==

Reach a global audience without locking your site into a paid SaaS or per-word subscription. **Vernabridge** turns your WordPress site into a fast, SEO-ready multilingual website using the native **WordPress AI Client** (`wp_ai_client_prompt`).

= Bring Your Own AI Provider — Always Free, No Paid Tiers =

Vernabridge requires an AI provider API of your choice connected through WordPress under **Settings → Connectors** (such as OpenAI, Anthropic, Google Gemini, or any text-generation provider supported by the WordPress AI Client).

* **100% free forever:** Every feature — WooCommerce, Elementor, SEO plugin support, unlimited languages, custom fields, glossary, and translation memory — is included with no pro upsells, word limits, or recurring plugin fees.
* **You choose the AI and control the cost:** Connect your own API credentials directly in WordPress and pay only your chosen provider's standard usage rates.
* **Lower API usage with built-in Translation Memory:** Identical texts (navigation labels, buttons, repeated phrases) are translated once, cached locally, and reused automatically.
* **No middleman servers:** Vernabridge never routes your content through a third-party Vernabridge server. Requests go directly from your WordPress site to the AI provider you selected via WordPress Core.

= What Vernabridge Translates =

* **Core content:** Posts, pages, and any public custom post types you select (title, content, and excerpt).
* **Taxonomies:** Category, tag, and custom taxonomy names and descriptions.
* **Navigation & site chrome:** Classic menus, block-theme Navigation blocks, classic and block widgets, site title, and tagline.
* **WooCommerce:** Product titles, variation names, full descriptions, and short descriptions.
* **SEO metadata:** Yoast SEO, Rank Math, and SEOPress titles, meta descriptions, and Open Graph / social tags.
* **Elementor layouts:** Translates visible text inside Elementor widget settings while keeping layout structure, IDs, and styling untouched.
* **Custom fields:** Add any post meta keys you want translated.
* **43 built-in languages** including full RTL support (Arabic, Hebrew, Persian, Urdu) and an extensible language catalog.

= Built for Real-World Publishing Workflows =

* **Originals stay untouched:** Translations live in dedicated database tables instead of duplicating posts, keeping your WordPress admin clean and easy to maintain.
* **Zero slowdown for visitors:** Translation runs asynchronously in a background queue (WP-Cron) with job de-duplication, locking, configurable batch sizes, and automatic retries with exponential backoff. Visitors never wait for an AI response.
* **Stay on-brand with tone, glossary & context:** Choose a translation tone (Natural, Formal, Informal, or Literal), define required terms or "do not translate" brand names in a glossary, and describe your website so the AI picks the right phrasing.
* **Automatic updates without overwriting your edits:** Editing an original post flags outdated fields and queues a refresh automatically, while any translation you edit manually in the side-by-side editor is protected from automatic overwrite.
* **Markup & block safety:** Validates HTML tags and WordPress block comments (`<!-- wp:... -->`) before saving so layouts never break.
* **Technical multilingual SEO included:** Serves clean localized URLs (`/es/your-page/` or `?lang=es`), outputs `hreflang` alternate tags (including `x-default`), sets localized `<html lang>` and `dir="rtl"` attributes, sends the `Content-Language` header, and switches the WordPress locale automatically.

= Flexible, Lightweight Language Switcher =

Place a language switcher anywhere on your site with minimal CSS and vanilla JavaScript:

* **Gutenberg Block:** Search for *Language Switcher* in the block editor.
* **Shortcode:** `[vernabridge_switcher style="dropdown|list|pills" flags="1" names="native|english|code|none"]`
* **Classic Menu:** Automatically append a language dropdown to any registered menu location.
* **Floating Switcher:** Pin a compact corner switcher that automatically adjusts around fixed chat widgets or cookie banners.
* **Template Function:** Call `echo vernabridge_switcher( $args );` in your theme.

= Developer Hooks =

* `vernabridge_prompt_builder` — customize the `WP_AI_Client_Prompt_Builder` (for example, `->using_provider()`).
* `vernabridge_system_instruction` — modify the system translation prompt.
* `vernabridge_translatable_meta_keys` — register additional post meta keys.
* `vernabridge_post_source_fields` / `vernabridge_split_field` — add structured fields (see `Compat\Elementor`).
* `vernabridge_language_catalog` — add or customize languages.
* `vernabridge_switcher_items` — filter language switcher entries.
* `vernabridge_post_translated` — fires after a post is translated.
* `vernabridge_current_language()`, `vernabridge_switcher( $args )` — template functions.

== Installation ==

1. Ensure your site is running WordPress 7.0 or newer and connect your preferred AI provider under **Settings → Connectors**.
2. Upload the `vernabridge` folder to `/wp-content/plugins/` or install the plugin through the WordPress **Plugins** screen.
3. Activate **Vernabridge – AI Website Translation**.
4. Open **Vernabridge → Languages**, choose your target languages, and save.
5. Visit **Vernabridge → Dashboard** and click **Translate entire site**, or translate individual posts and pages from **Vernabridge → Content** or the post editor sidebar.

== Frequently Asked Questions ==

= Is Vernabridge really free, or is there a paid version? =

Vernabridge is 100% free and open source (GPLv2 or later) and will always remain free with all features unlocked. You do need your own AI provider API key connected via WordPress **Settings → Connectors**, and any API usage is billed directly by the AI provider you choose.

= Which AI providers are supported? =

Vernabridge uses WordPress Core's native AI Client (`wp_ai_client_prompt`). Any AI provider with text-generation support connected in WordPress under **Settings → Connectors** works automatically — no extra API keys or plugin-specific provider setup required.

= Does Vernabridge send my site data to external servers? =

Vernabridge has no servers of its own. Text submitted for translation is sent directly from your WordPress site through the WordPress AI Client to whichever AI provider you configure in **Settings → Connectors**, subject to that provider's terms and privacy policy.

= Will translating my site modify or duplicate my original posts? =

No. Your original posts, pages, products, and terms are never altered or duplicated. Translations are stored in dedicated database tables and served dynamically on localized URLs.

= What happens if I manually edit a translation and later update the original post? =

Fields you edit manually are marked as protected so automatic re-translation will not overwrite your changes. You can still explicitly re-translate any item whenever you choose.

= What happens if I uninstall Vernabridge? =

Deleting the plugin from the WordPress Plugins screen cleanly removes Vernabridge's custom database tables, options, transients, and scheduled cron events while leaving all of your original WordPress content intact.

== Changelog ==

= 1.0.0 =
* Initial release.
