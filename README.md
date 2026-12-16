# Sequenzy for WordPress

Official WordPress plugin for [Sequenzy](https://sequenzy.com), ready for the WordPress.org Plugin Directory.

## Features

- **Transactional Mailer (`pre_wp_mail`)**: Routes `wp_mail()` through `POST https://api.sequenzy.com/api/v1/transactional/send` with support for string/array recipients, `From` / `Reply-To` / `Cc` / `Bcc` / `Content-Type` headers, Base64 file attachments, escaped `<pre>` plain-text fallback, `redirection => 0`, and strict `success === true && emailSendId` receipt verification.
- **Settings Page (`Settings → Sequenzy`)**: Configure API key (with `SEQUENZY_API_KEY` constant override in `wp-config.php`), verified `From Email` / `From Name`, feature toggles, default signup tags and list IDs, and a CSRF-protected **Send Test Email** tool (`manage_options` + `check_admin_referer`).
- **WooCommerce Lifecycle Sync**: Gracefully activates when WooCommerce is installed. Hooks `woocommerce_new_order`, `woocommerce_thankyou`, and `woocommerce_order_status_completed` to upsert customers (`POST /api/v1/subscribers`) and trigger idempotent `woocommerce.order_created` and `woocommerce.order_completed` events (`POST /api/v1/subscribers/events` with deterministic `eventId`), fail-open so checkout is never blocked.
- **Form Capture & Hosted Forms Shortcode**:
  - Automatic lead capture for **Contact Form 7** (`wpcf7_mail_sent`), **WPForms** (`wpforms_process_complete`), and **Elementor Pro Forms** (`elementor_pro/forms/new_record`).
  - `[sequenzy_form id="form_abc123"]` shortcode to embed Sequenzy hosted signup forms (`https://api.sequenzy.com/api/v1/forms/{formId}/embed.js`).
- **Clean Uninstall**: `uninstall.php` removes all plugin options and transients cleanly (single-site and multisite).

## Installation

1. Download `sequenzy-wp-1.0.0.zip` from the [GitHub Releases](https://github.com/Sequenzy/sequenzy-wp/releases) page.
2. In WordPress admin, go to **Plugins → Add New → Upload Plugin** and upload the ZIP archive.
3. Activate the plugin and visit **Settings → Sequenzy**.
4. Configure your API key in the settings page or in `wp-config.php`:

```php
define( 'SEQUENZY_API_KEY', 'your_sequenzy_api_key' );
```

## Shortcode Usage

```text
[sequenzy_form id="form_abc123"]
```

Optional CSS class:

```text
[sequenzy_form id="form_abc123" class="my-newsletter-box"]
```

## Development & Testing

Run syntax checks and unit tests with PHP 8.3 (via Docker):

```bash
docker run --rm -v "$PWD:/app" -w /app php:8.3-cli bash -c '
  set -e
  for f in sequenzy.php uninstall.php includes/*.php tests/*.php; do
    php -l "$f"
  done
  php tests/test_plugin.php
'
```

Build the WordPress.org uploadable ZIP archive:

```bash
./scripts/build-zip.sh
```

## License

GPL-2.0-or-later — see [LICENSE](LICENSE).
