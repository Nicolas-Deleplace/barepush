<?php
/**
 * Serves the service worker from the site root so its scope covers the whole site.
 *
 * A worker served from /wp-content/... can only control /wp-content/..., which is why
 * the file is exposed through a rewrite rule at /barepush-sw.js instead.
 *
 * @package Barepush
 */

declare(strict_types=1);

namespace Barepush;

if (! defined('ABSPATH')) {
    exit;
}

final class ServiceWorker
{
    public const PATH      = 'barepush-sw.js';
    public const QUERY_VAR = 'barepush_sw';

    public static function register(): void
    {
        add_action('init', [self::class, 'rewrite']);
        add_filter('query_vars', [self::class, 'query_vars']);
        add_action('template_redirect', [self::class, 'maybe_serve']);
    }

    public static function url(): string
    {
        return home_url('/' . self::PATH);
    }

    public static function rewrite(): void
    {
        add_rewrite_rule('^' . preg_quote(self::PATH, '/') . '$', 'index.php?' . self::QUERY_VAR . '=1', 'top');
    }

    /**
     * @param array<int,string> $vars
     * @return array<int,string>
     */
    public static function query_vars(array $vars): array
    {
        $vars[] = self::QUERY_VAR;
        return $vars;
    }

    public static function maybe_serve(): void
    {
        if (! get_query_var(self::QUERY_VAR)) {
            return;
        }
        header('Content-Type: application/javascript; charset=utf-8');
        header('Service-Worker-Allowed: /');
        header('Cache-Control: no-cache');

        $js = self::js();

        /** Append your own worker logic (offline cache, analytics...) to the served file. */
        echo apply_filters('barepush_service_worker_js', $js); // phpcs:ignore WordPress.Security.EscapeOutput

        exit;
    }

    private static function js(): string
    {
        $url      = wp_json_encode(esc_url_raw(rest_url(Subscriptions::REST_NAMESPACE . '/payload')));
        $fallback = wp_json_encode([
            'title' => get_bloginfo('name'),
            'body'  => __('New post to read.', 'barepush'),
        ]);

        return <<<JS
/* Barepush service worker. Data-less Web Push: the payload is fetched, never transmitted. */
var BAREPUSH_URL = {$url};
var BAREPUSH_FALLBACK = {$fallback};

self.addEventListener('install', function () { self.skipWaiting(); });
self.addEventListener('activate', function (event) { event.waitUntil(self.clients.claim()); });

self.addEventListener('push', function (event) {
  // The push carries no data. We send our own subscription endpoint back to the site so
  // it can answer per-subscriber, then display whatever it returns.
  event.waitUntil(
    self.registration.pushManager.getSubscription()
      .catch(function () { return null; })
      .then(function (sub) {
        var u = BAREPUSH_URL;
        if (sub && sub.endpoint) { u += (u.indexOf('?') > -1 ? '&' : '?') + 'e=' + encodeURIComponent(sub.endpoint); }
        return fetch(u, { cache: 'no-store' });
      })
      .then(function (r) { return r.json(); })
      .then(function (d) {
        return self.registration.showNotification(d.title || BAREPUSH_FALLBACK.title, {
          body: d.body || BAREPUSH_FALLBACK.body,
          icon: d.icon || undefined,
          badge: d.icon || undefined,
          data: { url: d.url || '/' },
          // Distinct tags per kind: a notification must never silently replace another
          // one the user has not read yet.
          tag: 'barepush-' + (d.kind || 'post')
        });
      })
      .catch(function () {
        return self.registration.showNotification(BAREPUSH_FALLBACK.title, { body: BAREPUSH_FALLBACK.body });
      })
  );
});

self.addEventListener('notificationclick', function (event) {
  event.notification.close();
  var url = (event.notification.data && event.notification.data.url) || '/';
  event.waitUntil(
    clients.matchAll({ type: 'window' }).then(function (list) {
      for (var i = 0; i < list.length; i++) {
        if (list[i].url === url && 'focus' in list[i]) { return list[i].focus(); }
      }
      if (clients.openWindow) { return clients.openWindow(url); }
    })
  );
});
JS;
    }
}
