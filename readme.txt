=== Sequenzy ===
Contributors: sequenzy
Tags: email, smtp, transactional email, woocommerce, newsletter
Requires at least: 6.0
Tested up to: 6.7
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Send WordPress emails via Sequenzy Transactional API, sync WooCommerce orders and customers, capture form leads, and embed Sequenzy signup forms.

== Description ==

The official **Sequenzy** plugin connects your WordPress site to [Sequenzy](https://sequenzy.com) for reliable transactional email delivery, WooCommerce lifecycle automation, lead capture, and hosted signup form embeds.

= Features =

* **Transactional Email Delivery (`wp_mail()`)**: Routes WordPress emails (password resets, order confirmations, notifications, and plugin emails) through Sequenzy's `/api/v1/transactional/send` API via the native `pre_wp_mail` filter. Supports HTML and escaped plain-text emails, `From`, `Reply-To`, `Cc`, `Bcc`, Base64 file attachments, and strict delivery receipt (`emailSendId`) verification.
* **WooCommerce Lifecycle Sync**: Automatically upserts customers to Sequenzy and triggers idempotent `woocommerce.order_created` and `woocommerce.order_completed` events (with deterministic `eventId` deduplication). Designed fail-open so checkout is never blocked.
* **Form Plugin Lead Capture**: Gracefully integrates with Contact Form 7, WPForms, and Elementor Pro Forms when installed to sync leads directly into Sequenzy with configurable default tags and list IDs.
* **Hosted Signup Forms Shortcode**: Embed any saved Sequenzy signup form anywhere on your site with `[sequenzy_form id="your_form_id"]`.
* **Secure Configuration**: Supports defining `SEQUENZY_API_KEY` in `wp-config.php` (taking precedence over the database option) and includes a built-in **Send Test Email** tool under **Settings → Sequenzy**.

== External Services ==

This plugin connects to the external **Sequenzy** service (`https://sequenzy.com` / `https://api.sequenzy.com`) to send transactional emails, sync subscribers and WooCommerce lifecycle events, and render hosted signup forms. No data is transmitted unless you configure a Sequenzy API key (for API features) or embed a `[sequenzy_form]` shortcode on your site.

= Data Transmitted and When =

1. **Transactional Email Sending (`POST https://api.sequenzy.com/api/v1/transactional/send`)**
   * **When**: Whenever WordPress sends an email via `wp_mail()` (while transactional email routing is enabled in Settings → Sequenzy) or when an administrator clicks **Send Test Email**.
   * **Data sent**: Recipient email addresses (`to`, `cc`, `bcc`), sender (`from`), reply-to (`replyTo`), subject line, HTML or escaped plain-text body, custom email headers, and Base64-encoded file attachments.

2. **Subscriber Upsert (`POST https://api.sequenzy.com/api/v1/subscribers`)**
   * **When**: When a WooCommerce order is created or completed (while WooCommerce sync is enabled), or when a visitor submits a Contact Form 7, WPForms, or Elementor Pro form (while form capture is enabled).
   * **Data sent**: Subscriber email address, optional first and last name, configured default tags and list IDs, and source metadata (such as form title/ID or WooCommerce customer/order summary attributes).

3. **WooCommerce Order Lifecycle Events (`POST https://api.sequenzy.com/api/v1/subscribers/events`)**
   * **When**: When a WooCommerce order is created (`woocommerce_new_order` / `woocommerce_thankyou`) or marked completed (`woocommerce_order_status_completed`), while WooCommerce sync is enabled.
   * **Data sent**: Customer billing email, event name (`woocommerce.order_created` or `woocommerce.order_completed`), deterministic `eventId`, and order summary properties (order ID/number, status, total, currency, payment method, and line item summaries).

4. **Hosted Signup Form Embed Script (`GET https://api.sequenzy.com/api/v1/forms/{formId}/embed.js`)**
   * **When**: When a page containing the `[sequenzy_form id="..."]` shortcode is viewed by a site visitor.
   * **Data sent**: Standard browser HTTP request to load the hosted signup form script for the specified `formId`, plus any email/fields the visitor submits through that form.

= Service Policies =

* Sequenzy Website: [https://sequenzy.com](https://sequenzy.com)
* Terms of Service: [https://sequenzy.com/terms](https://sequenzy.com/terms)
* Privacy Policy: [https://sequenzy.com/privacy](https://sequenzy.com/privacy)

== Installation ==

1. Upload the `sequenzy` plugin folder to `/wp-content/plugins/sequenzy/`, or install the plugin via **Plugins → Add New → Upload Plugin** using the ZIP package.
2. Activate the plugin through the **Plugins** screen in WordPress.
3. Navigate to **Settings → Sequenzy**.
4. Enter your Sequenzy API key (or define `define( 'SEQUENZY_API_KEY', 'your_api_key' );` in `wp-config.php`).
5. Set a verified **From Email** and optional **From Name**, configure feature toggles, default tags, and default list IDs, and click **Save Settings**.
6. Use the **Send Test Email** tool to verify delivery.

== Frequently Asked Questions ==

= Can I store my API key in wp-config.php instead of the database? =

Yes. Add `define( 'SEQUENZY_API_KEY', 'your_sequenzy_api_key' );` to your `wp-config.php` file. When defined, the constant takes precedence over the database setting and the API key field is locked in the WordPress admin UI.

= Does WooCommerce sync block checkout if the Sequenzy API is unreachable? =

No. All WooCommerce subscriber and event sync calls are strictly fail-open and wrapped in exception handling so checkout and order updates always proceed normally.

= How do I embed a Sequenzy signup form? =

Create a form in your Sequenzy dashboard, copy its Form ID (for example `form_abc123`), and insert the shortcode `[sequenzy_form id="form_abc123"]` into any post, page, or block.

= What happens when I uninstall the plugin? =

Uninstalling Sequenzy through WordPress removes all plugin options (`sequenzy_settings`) and temporary notices cleanly via `uninstall.php`.

== Changelog ==

= 1.0.0 =
* Initial release.
* Added `pre_wp_mail` transactional email router using Sequenzy `/api/v1/transactional/send` with attachment support, escaped plain-text fallback, and strict `emailSendId` receipt validation.
* Added Settings → Sequenzy admin page with `SEQUENZY_API_KEY` constant override, feature toggles, default tags/lists, and CSRF-protected Send Test Email tool.
* Added fail-open WooCommerce customer and order lifecycle sync (`woocommerce.order_created`, `woocommerce.order_completed`).
* Added Contact Form 7, WPForms, and Elementor Pro Forms lead capture hooks.
* Added `[sequenzy_form id="..."]` shortcode for Sequenzy hosted signup forms.

== Upgrade Notice ==

= 1.0.0 =
Initial release of the official Sequenzy WordPress plugin.
