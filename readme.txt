=== KRIATIZ Mova Shield ===
Contributors: vladkoshelev
Tags: ukrainian, ukraine, language, woocommerce, translation
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Check that your site and WooCommerce store open in Ukrainian by default, find Russian text, replace untranslated strings and show seller details.

== Description ==

Since July 2021, websites and online stores that serve customers in Ukraine must load the Ukrainian version by default (Article 27 of the Law of Ukraine "On ensuring the functioning of the Ukrainian language as the state language"). In our [study of 4,745 .ua websites](https://kriatiz.com/ua/blog/movnyi-zakon-internet-magazyny/), 27% of the 679 online stores found still opened in Russian, and many "Ukrainian" stores showed Russian buttons, emails and checkout fields that came from the theme or plugins.

Mova Shield finds these problems in about a minute and helps you fix them. The audit is read-only: it changes nothing until you click a fix button.

= Audit (score 0–100) =

* Default language of the site, Polylang, WPML or TranslatePress.
* `<html lang>` of the home page and what a visitor with a Russian browser gets (automatic redirects to the Russian version).
* hreflang tags with Ukrainian and x-default on multilingual sites.
* Russian text on the home page, shop, cart, checkout and account pages as visitors see them.
* Russian text in pages, posts and products of the Ukrainian version, in the site title, menus and widgets.
* Russian pages without a Ukrainian translation.
* WooCommerce email subjects, headings and footer.
* Ukrainian translation files for WordPress, WooCommerce and the active theme.
* Pages customers expect: privacy policy, public offer, exchange and returns, delivery and payment, contacts.
* Seller details.

Each finding explains why it matters and how to fix it, with links to the exact page, menu or setting. Print the report or save it as PDF for a client.

= Quick fixes =

* A button next to each problem opens the exact WordPress screen that fixes it: Site Language, translation updates, the menu, the page or the WooCommerce email.
* "Replace" next to any Russian phrase found on the site opens it in String replacement.

= String replacement =

Replace any text of the theme or plugins with your own Ukrainian text: buttons, the cart, checkout, emails. Works for translatable strings, and with "Anywhere on the page" (WordPress 6.9 or later) also for text a theme does not let you translate.

= Seller details =

Fill in the seller name (ФОП or ТОВ), ЄДРПОУ/РНОКПП code, address, phone and email once and show them:

* in the site footer;
* with the `[mova_shield_seller]` shortcode;
* with the "Seller details" block.

Mova Shield can also add Organization structured data (JSON-LD) for Google.

= Ukrainian checkout for WooCommerce =

* Ukrainian phone numbers: accepts 067…, 67…, +38 067… and saves +380XXXXXXXXX. Works in the classic and the block checkout.
* Hide the postcode, region, company and second address line in the classic checkout.

= Monitoring =

* Weekly audit in the background.
* An email only when new problems appear, for example after a theme or plugin update.
* Result in Tools → Site Health and in a Dashboard widget.

= Badge "Site in Ukrainian" =

Place the `[mova_shield_badge]` shortcode or the "Mova Shield badge" block to show visitors that the site is in Ukrainian. The badge appears when the audit score is 70 or higher. By default it links to the study of the language law on kriatiz.com; you can turn the link off in Settings.

= What Mova Shield does not do =

* It does not generate legal documents (public offer, privacy policy). Ask a lawyer or use your payment provider's templates.
* It is not legal advice. It finds common technical signs of non-compliance.

== External services ==

* **Your own site.** The audit loads your home page and WooCommerce pages from the server, as an anonymous visitor, to see what visitors see. No data leaves your server.
* **WordPress.org translations.** The plugin does not download anything itself. When you change the site language or update translations on the core WordPress screens it links to, WordPress downloads language packs from downloads.wordpress.org. [WordPress.org privacy policy](https://wordpress.org/about/privacy/).
* **kriatiz.com.** Only if you place the badge and keep its link on, the badge links to an article on kriatiz.com. Nothing is loaded from kriatiz.com and no data is sent there.

The plugin does not collect or send any data about your site.

== Installation ==

1. Install the plugin from Plugins → Add New, or upload the `kriatiz-mova-shield` folder to `/wp-content/plugins/`.
2. Activate it.
3. Open **Mova Shield** in the admin menu and click **Run the audit**.

== Frequently Asked Questions ==

= Does the audit change my site? =

No. The audit only reads. Changes happen only when you click a fix button or save settings.

= My site is Ukrainian and Russian. Is that allowed? =

Yes. The law allows other language versions if the Ukrainian version opens by default and has at least the same content. Mova Shield checks exactly that: the default language, redirects, hreflang and Russian pages without a Ukrainian translation.

= Which multilingual plugins are supported? =

Polylang, WPML and TranslatePress. Sites without a multilingual plugin are checked by the site language.

= Why does it say "Could not open the home page from the server"? =

Some hosts block requests from the server to itself (loopback). Check Tools → Site Health. All other checks still run.

= Can it detect Russian text exactly? =

It uses letters that exist only in Russian (ы, э, ъ, ё) and frequent Russian words. Very short phrases without them, such as "Телефон", are the same in both languages and are not reported.

== Screenshots ==

1. Audit with the score, findings and a link to the screen that fixes each one.
2. String replacement for the theme, plugins and any text on the page.
3. Seller details required by the e-commerce law.
4. Checkout settings: Ukrainian phone numbers and fewer fields.
5. Seller details shown on a store page.

== Changelog ==

= 1.0.2 =
* Language packs are installed through the core WordPress screens.

= 1.0.1 =
* Code review fixes: enqueued styles, script-safe JSON-LD, core output buffer API.

= 1.0.0 =
* First release.
