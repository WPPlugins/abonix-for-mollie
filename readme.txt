=== Abonix for Mollie ===
Contributors: wiber1
Tags: mollie, subscriptions, recurring payments, membership, payments
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Sell recurring subscriptions with Mollie on any WordPress site, without WooCommerce.

== Description ==

Abonix adds a subscription plan to your WordPress site. Your customer pays once, then Mollie charges them automatically every month, quarter or year.

* One subscription plan (monthly, quarterly or yearly)
* Secure Mollie checkout
* Automatic recurring payments through the Mollie Subscriptions API
* Subscriber list in your dashboard
* Welcome email to new subscribers
* Simple shortcode: [abonix_form]

Abonix for Mollie is an independent plugin, compatible with Mollie, and is not affiliated with or endorsed by Mollie B.V.

== External services ==

This plugin connects to the Mollie API (https://api.mollie.com) to create customers, payments and subscriptions. Data sent: the subscriber's name, email, the plan amount and description, and the return and webhook URLs of your site. Data is sent only when a visitor submits the subscription form and when Mollie notifies your site of a payment.
Mollie terms of use: https://www.mollie.com/legal/user-agreement
Mollie privacy policy: https://www.mollie.com/privacy

== Installation ==

1. Upload the plugin and activate it.
2. Go to Abonix > Settings, paste your Mollie API key and create your plan.
3. Add the shortcode [abonix_form] to any page.

== Frequently Asked Questions ==

= Do I need WooCommerce? =
No. Abonix works on its own.

= Do I need a Mollie account? =
Yes. You need a Mollie account with recurring payments (cards or SEPA Direct Debit) enabled.

== Changelog ==

= 1.0.0 =
* First public release.