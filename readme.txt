=== Barepush ===
Contributors: nicolasdeleplace
Tags: push, notifications, web push, pwa, service worker
Requires at least: 6.4
Tested up to: 6.9
Requires PHP: 8.1
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Self-hosted Web Push notifications. No SaaS, no SDK, no dependency. Your keys, your database, your subscribers.

== Description ==

Barepush sends Web Push notifications from your own WordPress install. It generates your
VAPID keys, keeps subscribers in your own table, and posts directly to the browsers' push
services.

It sends data-less pushes: the notification carries no content, and the service worker
asks your site what to display when it arrives. Because there is no payload, there is
nothing to encrypt, which is why the plugin needs no crypto library and ships no vendor
directory.

* No third-party service, no account, no API key
* No Composer dependency and no build step
* One database table, three options, no cookies
* Content decided at delivery time, not at send time
* Filters to answer per subscriber, target post types, or extend the service worker

Requires HTTPS, as all Web Push does.

== Installation ==

1. Upload the plugin to `/wp-content/plugins/barepush` and activate it.
2. Go to Settings > Barepush and click "Generate keys".
3. Place the button with `[barepush_button]`, or let the automatic opt-in bar appear.

== Frequently Asked Questions ==

= Does it work without HTTPS? =

No. Browsers only allow Web Push on HTTPS, with localhost exempt for development.

= Does anything leave my site? =

Only the signed, empty POST to the browser's own push service. It contains no content and
nothing that identifies a reader.

= What happens if I regenerate the keys? =

Every existing subscription becomes invalid and readers must subscribe again.

= What is removed when I delete the plugin? =

The subscriptions table and the stored keys. Deactivating changes nothing.

== Changelog ==

= 1.0.0 =
* First release.
