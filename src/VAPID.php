<?php
/**
 * VAPID: key pair generation/storage and request signing.
 *
 * Barepush sends "data-less" pushes: no encrypted payload is transmitted, only the
 * VAPID authorization (an ES256 JWT). The service worker then fetches the content to
 * display over REST. This removes the need for aes128gcm payload encryption, which is
 * what forces most WordPress push plugins to pull in a Composer dependency.
 *
 * @package Barepush
 */

declare(strict_types=1);

namespace Barepush;

if (! defined('ABSPATH')) {
    exit;
}

final class VAPID
{
    public const OPTION       = 'barepush_vapid';
    public const OPTION_EMAIL = 'barepush_email';

    /** @return array<string,string> */
    public static function get(): array
    {
        $v = get_option(self::OPTION, []);
        return is_array($v) ? $v : [];
    }

    public static function public_key(): string
    {
        return (string) (self::get()['public'] ?? '');
    }

    public static function has_keys(): bool
    {
        $v = self::get();
        return ! empty($v['public']) && ! empty($v['private_pem']);
    }

    /** Generates an EC P-256 pair. Fails cleanly when OpenSSL EC support is missing. */
    public static function generate(): bool
    {
        if (! function_exists('openssl_pkey_new')) {
            return false;
        }
        $res = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        if (! $res || ! openssl_pkey_export($res, $pem)) {
            return false;
        }
        $d = openssl_pkey_get_details($res);
        if (empty($d['ec']['x']) || empty($d['ec']['y'])) {
            return false;
        }
        $pub = "\x04"
            . str_pad($d['ec']['x'], 32, "\0", STR_PAD_LEFT)
            . str_pad($d['ec']['y'], 32, "\0", STR_PAD_LEFT);

        // autoload = false: the private key is never loaded on front-end requests.
        update_option(self::OPTION, ['public' => self::b64u($pub), 'private_pem' => $pem], false);
        return true;
    }

    public static function b64u(string $bin): string
    {
        return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
    }

    /** VAPID Authorization header for the target push service. */
    public static function auth_header(string $endpoint): string
    {
        $v   = self::get();
        $jwt = self::jwt(self::origin($endpoint), (string) ($v['private_pem'] ?? ''));
        return 'vapid t=' . $jwt . ', k=' . (string) ($v['public'] ?? '');
    }

    /** Contact address required by the VAPID spec. Never shown publicly. */
    public static function contact_email(): string
    {
        $e = get_option(self::OPTION_EMAIL);
        return (is_string($e) && is_email($e)) ? $e : (string) get_option('admin_email');
    }

    private static function origin(string $url): string
    {
        $p = wp_parse_url($url);
        return ($p['scheme'] ?? 'https') . '://' . ($p['host'] ?? '');
    }

    private static function jwt(string $aud, string $pem): string
    {
        $header  = self::b64u((string) wp_json_encode(['typ' => 'JWT', 'alg' => 'ES256']));
        $payload = self::b64u((string) wp_json_encode([
            'aud' => $aud,
            'exp' => time() + 12 * HOUR_IN_SECONDS,
            'sub' => 'mailto:' . self::contact_email(),
        ]));
        $input = $header . '.' . $payload;

        $der = '';
        openssl_sign($input, $der, $pem, OPENSSL_ALGO_SHA256);

        return $input . '.' . self::b64u(self::der_to_raw($der));
    }

    /** ECDSA signature DER -> raw R||S (64 bytes), the form Web Push expects. */
    private static function der_to_raw(string $der): string
    {
        $off = 0;
        if ('' === $der || 0x30 !== ord($der[$off++])) {
            return $der;
        }
        $len = ord($der[$off++]);
        if ($len & 0x80) {
            $off += ($len & 0x7f); // long form, rare for P-256
        }
        $read = static function () use ($der, &$off): string {
            $off++; // 0x02 INTEGER marker
            $l   = ord($der[$off++]);
            $val = substr($der, $off, $l);
            $off += $l;
            return str_pad(ltrim($val, "\0"), 32, "\0", STR_PAD_LEFT);
        };
        return $read() . $read();
    }
}
