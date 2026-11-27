=== ForgeHub Temp Email & Fake User Blocker ===
Contributors: wpforgehub
Tags: anti-spam, registration, disposable email, fake users, woocommerce
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Block 500+ disposable email domains on registration, plus Pro 50,000+ list, custom rules, WooCommerce guest checkout check, and block logs.

== Description ==

**ForgeHub Temp Email & Fake User Blocker** stops fake user signups, coupon abuse, and spam registrations before they enter your database—100% locally with zero external API calls or latency.

### Key Features (Free Version)
* **500+ Top Disposable Email Domains**: Blocks the most abused throwaway inbox services (`mailinator.com`, `guerrillamail.com`, `10minutemail.com`, `yopmail.com`, `temp-mail.org`, `sharklasers.com`, and 500+ more) via `registration_errors`, Multisite signup, and WooCommerce registration.
* **Subdomain & Alias Protection**: Automatically catches disposable subdomains (e.g., `abc.mailinator.com`) and normalizes email casing and whitespace.
* **Customizable Rejection Message**: Edit the exact error message shown to blocked signups with zero code.
* **Live Domain Tester**: Verify any email address or domain right from **Settings > Temp Email Blocker** before going live.
* **Zero External API Calls**: 100% local domain lookup with no third-party SaaS fees, tracking, or frontend JavaScript bloat.
* **Emergency Bypass Safeguard**: Add `define( 'WPFH_TEB_DISABLE', true );` in `wp-config.php` to pause blocking immediately if needed.

### Pro Features (Separate Commercial Plugin)
Need store-wide protection and granular control for WooCommerce and high-traffic membership sites? The separate commercial Pro edition is available at [WPForgeHub](https://wpforgehub.com/product/temp-email-block/) and is not bundled in this free plugin:
* **50,000+ Disposable Domain Database**: Expanded compressed local index covering 50,000+ burner domains and mirror hosts with millisecond lookup.
* **Custom Blacklist & Whitelist Rules**: Add your own blocked domains or wildcards (`*.spamdomain.xyz`) and override any false positive with a priority whitelist.
* **WooCommerce Guest Checkout Protection**: Stops disposable email orders on both classic WooCommerce checkout and Block Checkout (Store API), fully HPOS compatible.
* **Block Statistics & Activity Log**: Track total blocks, daily counts, top blocked domains, and a filterable recent block log with one-click log clearing.

== Installation ==

1. Upload the `forgehub-temp-email-block` folder to the `/wp-content/plugins/` directory.
2. Activate the plugin through the **Plugins** menu.
3. Open **Settings > Temp Email Blocker** to customize your rejection message and test any email domain.

== Frequently Asked Questions ==

= Does this plugin send user emails to an external API? =
No. All domain checks run 100% locally inside PHP against the bundled domain database, keeping user data private and GDPR-friendly.

= Will it block legitimate providers like Gmail, Outlook, or corporate domains? =
No. Only verified disposable and temporary email domains are included in the blocklist. In Pro, you can also add any domain to the priority Whitelist.

= Does it work with WooCommerce HPOS and Block Checkout? =
Yes. The plugin declares full High-Performance Order Storage (HPOS) compatibility. Free protects standard and WooCommerce account registrations, while Pro also protects WooCommerce guest checkout (classic and Block Checkout).

= Does it add any frontend CSS or JavaScript? =
No. All email validation happens server-side in PHP with zero frontend asset overhead.

== Screenshots ==

1. ForgeHub Temp Email & Fake User Blocker settings dashboard with KPI cards, registration protection controls, custom error message, and live email/domain tester.

== Changelog ==

= 1.0.0 =
* Initial stable release with 500+ disposable email domain blocker (`registration_errors`, Multisite, WooCommerce registration), subdomain matching, live domain tester, emergency bypass, and Pro 50,000+ domain index + custom blacklist/whitelist + WooCommerce guest checkout protection + block log.
