=== Barepush ===
Contributors: nicolasdeleplace
Tags: push, notifications, web push, pwa, service worker
Requires at least: 6.4
Tested up to: 7.0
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

= External services =

Web Push cannot work without the push service of the visitor's own browser, so this
plugin sends requests to it. Which service that is depends entirely on the browser, and
the address is supplied by the browser itself when a visitor subscribes:

* Chrome, Edge and most Chromium browsers: Firebase Cloud Messaging, by Google ([terms](https://firebase.google.com/terms), [privacy](https://firebase.google.com/support/privacy))
* Firefox: Mozilla Push Service ([privacy](https://www.mozilla.org/privacy/))
* Safari, iOS: Apple Push Notification service ([privacy](https://www.apple.com/legal/privacy/))
* Some Windows configurations: Windows Notification Service, by Microsoft ([privacy](https://privacy.microsoft.com/privacystatement))

A request is sent to that service when you publish a post, once per subscriber, and when
you use the test button. Each request contains no post content and nothing identifying a
reader: only the signed VAPID token, which includes the contact email address you enter
in the settings, as the specification requires. No other data is transmitted, and the
plugin makes no request of its own from the front end.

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
