# Barepush

**Web Push notifications for WordPress, with nothing in between.**

No SaaS account, no SDK, no Composer dependency, no build step. Barepush generates your
VAPID keys, stores your subscribers in your own database, and talks to the browsers'
push services directly. Roughly 700 lines of PHP and one service worker.

It powers the notifications on [cutscene.fr](https://cutscene.fr).

---

## Why another push plugin

Most WordPress push plugins do one of two things: they hand your subscriber list to a
third-party service, or they encrypt a payload, which means pulling in a crypto library
and a `vendor/` directory.

Barepush does neither, because it sends **data-less** pushes. The notification itself
carries no content at all: it is an empty, signed POST to the browser's push service.
When it lands, the service worker calls back to your site and asks what to display.

Three things follow from that:

- **No payload encryption.** The `aes128gcm` scheme is what forces the dependency. If
  there is no payload, there is nothing to encrypt, and stock OpenSSL is enough to sign
  the VAPID token.
- **Content is decided at delivery time**, not at send time. A post edited or unpublished
  between the send and the delivery shows its current state.
- **Nothing sensitive travels through Google, Mozilla or Apple.** They relay a wake-up
  signal and never see the content.

The trade-off is honest: the service worker needs one HTTP request to your site per
notification received, and a subscriber who is offline when the push arrives gets the
notification with whatever content is current when they come back.

## Requirements

- WordPress 6.4+
- PHP 8.1+ with OpenSSL elliptic-curve support (`prime256v1`) — standard on any host
- **HTTPS.** Browsers refuse Web Push on plain HTTP. `localhost` is exempt for development.

## Install

Download the latest release zip and upload it under **Plugins → Add New → Upload**, or
clone into `wp-content/plugins/`:

```bash
git clone https://github.com/nicolasdeleplace/barepush.git wp-content/plugins/barepush
```

Then activate it, open **Settings → Barepush**, and click **Generate keys**. That is the
whole setup.

## Use

Once the keys exist, an opt-in bar appears to visitors after two page views (configurable,
0 disables it). To place your own button:

```
[barepush_button label="Subscribe to notifications"]
```

In a template:

```php
echo Barepush\Front::button( 'Notify me', 'my-button-class' );
```

Or put the attribute on any markup you already have:

```html
<button type="button" data-barepush>Subscribe</button>
```

Any element carrying `data-barepush` triggers the subscription on click and turns into a
"Subscribed" state afterwards. Links keep their `href` as a fallback for browsers without
push support, so pointing one at your RSS feed degrades gracefully.

From then on, publishing a post notifies your subscribers.

## How it works

```
publish
   │
   ├─ wp_schedule_single_event (+30s)
   │
   └─ for each subscriber: POST <endpoint>  ── Content-Length: 0
                                               Authorization: vapid t=<JWT ES256>, k=<public key>
                                       │
                       push service (Google / Mozilla / Apple / Microsoft)
                                       │
                                       ▼
                              service worker 'push' event
                                       │
                     GET /wp-json/barepush/v1/payload?e=<own endpoint>
                                       │
                              showNotification(...)
```

The service worker is served from the site root at `/barepush-sw.js` through a rewrite
rule, because a worker served from `/wp-content/…` can only control `/wp-content/…`.

## Extending

Every extension point is a plain WordPress filter.

### Answer per subscriber

`barepush_payload` receives `null` and the calling browser's own endpoint. Return an array
and it wins over the default "latest post" payload. This is how one site can send
different notifications to different subscribers without ever encrypting anything:

```php
add_filter( 'barepush_payload', function ( $payload, string $endpoint ) {
	$reminder = my_pending_reminder_for( $endpoint );
	if ( ! $reminder ) {
		return $payload; // fall through to the default
	}
	return [
		'title' => 'Out today',
		'body'  => $reminder['title'],
		'url'   => $reminder['url'],
		'icon'  => $reminder['image'],
		'kind'  => 'reminder', // distinct kind = distinct notification tag
	];
}, 10, 2 );
```

`kind` becomes the notification `tag`. Two different kinds coexist on screen; two
notifications sharing a tag replace each other. Give each family of notification its own
kind, or a reminder will silently swallow an article the reader has not seen.

### Trigger sending yourself

```php
Barepush\Notifier::send( $subscription_row );  // one subscriber, returns the HTTP code
Barepush\Notifier::send_all();                 // everyone, returns how many were accepted
```

A subscription row comes from `Barepush\Subscriptions::find( $endpoint )` or
`Subscriptions::for_segment( $slug )`.

### Other filters

| Filter | Default | Purpose |
| --- | --- | --- |
| `barepush_post_types` | `['post']` | Which post types notify on publish |
| `barepush_should_notify` | `true` | Return `false` to skip a given post (receives `WP_Post`) |
| `barepush_ttl` | `DAY_IN_SECONDS` | How long the push service holds an undelivered push |
| `barepush_endpoint_hosts` | known push services | Accepted subscription hosts |
| `barepush_service_worker_js` | generated worker | Append your own worker logic |

### Segments

Subscribers can carry segments (category slugs). A subscriber with no segments receives
everything; a subscriber with segments only receives posts whose top-level category
matches. Set `window.BarepushSegments = ['reviews']` before the script runs to subscribe
someone to a subset.

## Security notes

- **The private key** lives in the `barepush_vapid` option with `autoload = false`, so it
  is never loaded on a front-end request. It is generated on your server and never
  transmitted. Regenerating it invalidates every existing subscription, which is why the
  admin asks for confirmation.
- **Subscribing is public and anonymous**, as it must be. What is stored is the browser
  endpoint and its keys, nothing that identifies a person. The endpoint is checked
  against the list of real push services, so the table cannot be filled with arbitrary
  URLs pointed at a third party.
- **Expired subscriptions are pruned automatically**: a `404` or `410` from the push
  service deletes the row.
- **Sends are not silent.** The HTTP status code is kept and surfaced, so a rejected send
  is distinguishable from a notification a reader simply has not opened.
- **Deleting the plugin drops the table and the keys.** Deactivating it leaves everything
  in place.

## Data stored

One table, `{prefix}barepush_subs`: the endpoint, its two browser keys, the chosen
segments, and two timestamps. Three options: `barepush_vapid`, `barepush_email`,
`barepush_prompt_views`.

No cookies. No external request from the front end. Nothing leaves the site except the
signed, empty POST to the browser's own push service.

## Licence

GPL-2.0-or-later. See [LICENSE](LICENSE).

Written by [Nicolas Deleplace](https://cutscene.fr).
