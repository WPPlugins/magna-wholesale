=== Magna Wholesale ===
Contributors: magnawebworks
Tags: wholesale, b2b, dealer, woocommerce wholesale, quick order
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Requires Plugins: woocommerce
Stable tag: 1.0.3
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Wholesale dealer accounts for WooCommerce: application form, approval desk, dealer pricing, minimum orders and quick order.

== Description ==

Magna Wholesale turns a WooCommerce store into a store that also sells to dealers, shops and resellers, without a second site. Everything below is in this free plugin and works the day you activate it.

* **Dealer application form.** A clean, mobile friendly form you can put on any page with a block or the `[magna_wholesale_application]` shortcode. Choose the questions, the words and which answers are required. Spam protection is built in (honeypot, timing check and rate limit).
* **Approval desk.** Review each business in one place and approve it, ask for more information or decline it in one click. New dealers get a welcome email with a link to set their password.
* **Dealer tiers and prices.** Create as many dealer tiers as you need, for example Dealer and Distributor. Each tier has its own store-wide percentage off retail, minimums and tax setting, plus a price per tier for any product or variation (a percentage off or a fixed price) on the product screen.
* **Price check.** Pick a product and a dealer and see exactly which rule set the price and why.
* **Safety guards.** Never below your cost and never above the retail or sale price.
* **Hide prices** from guests, or from everyone except dealers, for the whole store or for chosen categories.
* **Minimum orders** by amount, by number of items, or both, with a progress bar in the cart. Works with the block cart and checkout and with the classic cart.
* **Tax exempt dealers.** Mark the dealer tier tax exempt, or override it for one dealer.
* **Quick order.** Add the `[magna_wholesale_quick_order]` shortcode or block to a page. Dealers type or paste SKUs and quantities, see their prices and stock live, and add up to 300 lines to the cart at once.
* **Dealer account tab.** A "Dealer account" page in My Account with the dealer's discount, minimum and quick order link.
* **Cache safe.** Guests keep the same cached pages. Dealer pages are marked private, so page caches and CDNs never store dealer prices.
* **Quiet hours.** Approval emails written between 10 PM and 9 AM wait until 9 AM.

= Need more? =

A separate plugin, Magna Wholesale Pro, is sold on magnawebworks.com. It adds category rules, special prices for one dealer, markup over cost, minimums for one dealer, pay on invoice, quantity breaks, tax certificate uploads, CSV price import and export, and quick order search by product name and reorder. It replaces this plugin and keeps your settings, dealers and applications. This free plugin works fully on its own and never shows locked features.

= Privacy and data =

Magna Wholesale does not send any data to other sites and loads no files from other sites. Applications (business name, contact name, email, phone, website and your own extra questions) are stored in your own WordPress database, and the welcome and decision emails are sent with WordPress's own mail. Deleting the plugin keeps your data unless you turn on "Delete all wholesale data when the plugin is deleted" in the settings.

== Installation ==

1. Install and activate WooCommerce.
2. Install and activate Magna Wholesale.
3. Go to **Wholesale → Overview** and click **Create the page** for the application page and the quick order page.
4. Set your dealer discount on **Wholesale → Pricing**.

== Frequently Asked Questions ==

= Do price filters use dealer prices? =

Yes, for dealers, on stores with up to 5,000 products (filter magna_wh_price_filter_limit). The dealer price list is shared by all dealers in a tier and is built a small batch at a time, so no single page load scans your catalog. While it is being built, and on bigger catalogs, WooCommerce's own retail price filter is used. Sorting by price still uses retail prices.

= What happens to my pages if I switch the plugin off? =

The pages the plugin makes use blocks, which simply show nothing while the plugin is off. If you typed the [magna_wholesale_application] or [magna_wholesale_quick_order] shortcode into a page yourself, WordPress shows that text while the plugin is off.

= Which price wins when several rules match? =

The most specific rule wins: a price on the product beats the store-wide dealer discount. Open **Wholesale → Pricing → Price check** to see the full ladder for any product.

= Does it work with page caching? =

Yes. Guests are untouched, so their pages stay cached. Logged-in dealers get private, uncached pages, and the variation price cache is keyed per dealer.

= Does it work with the block checkout? =

Yes. Minimum orders are enforced in the Store API, so the block cart and checkout respect them.

= What happens to my data if I delete the plugin? =

Nothing, unless you turn on "Delete all wholesale data when the plugin is deleted" under **Settings → Look, emails and data**. Orders are never touched.

== Screenshots ==

1. The dealer application form on your site. Businesses fill in their details and send it in a few minutes.
2. The approval desk. Review each business and approve it, ask for more information or decline it in one click.
3. Dealer pricing. Set the store-wide dealer discount and minimum order, keep the safety guards on, and use Price check to see exactly which rule set a price.
4. A product page as a logged-in dealer sees it, with the dealer price next to the crossed-out retail price.
5. Quick order. Dealers type or paste part numbers, see their prices and stock live, and add up to 300 lines to the cart at once.

== Changelog ==

= 1.0.3 =
* Dealer tiers: add as many tiers as you need. Nothing in the plugin is limited or locked.
* Quick order: up to 300 lines at once, and a product that is a draft, private or password protected (or a variation that is turned off) is never shown or added.
* Price filter: one shared dealer price list per tier, built a small batch at a time instead of one big scan per dealer.
* Product screens: saving dealer prices now also checks that you can edit the product.
* Script and endpoint names now start with magna_wh_ or magna-dealer- to avoid clashes with other plugins.

= 1.0.2 =
* First release on WordPress.org.
* The free plugin now holds only the free features. Everything else lives in the separate Pro plugin.
* Tested with WordPress 7.2 and WooCommerce 11.

= 1.0.1 =
* Block cart and checkout: the minimum banner and the checkout button update live after a quantity change.
* Dealer carts use whole number quantities and a 9,999 per line cap, so totals and the minimum check always agree.
* Application form: two quick submits can no longer both get in, an email that already has a dealer account is told to log in, and a fairer rate limit for shared offices.
* Approving an application twice is refused with a clear message.
* Price filters use the dealer's own prices for dealers.
* Pricing values are checked everywhere: "31,50", "abc", 150% off or a fixed price above retail are refused and the old price is kept.

= 1.0.0 =
* First release.

== Upgrade Notice ==

= 1.0.3 =
All dealer tiers now work in this plugin. The My Account tab addresses changed to /magna-dealer-account/ and /magna-dealer-quick-order/.

= 1.0.2 =
Free features only. If you use Magna Wholesale Pro, install the Pro plugin and it takes over from this one.
