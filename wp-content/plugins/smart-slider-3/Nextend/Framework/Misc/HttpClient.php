<?php

namespace Nextend\Framework\Misc;

use Nextend\Framework\Notification\Notification;
use Nextend\Framework\Request\Request;

class HttpClient {

    const MAX_PUBLIC_REDIRECTS = 5;

    public static function getCacertPath() {
        return dirname(__FILE__) . '/cacert.pem';
    }

    /**
     * Requests a URL which comes from the users, like the feed URL of a generator. Only public http(s) addresses are
     * allowed, so the request can't reach the server itself or the internal network. Redirects are followed one by one
     * and every address is checked.
     *
     * @param string $url
     * @param array  $options
     *
     * @return false|string
     */
    public static function getPublic($url, $options = array()) {
        $options['nextend-public-only'] = true;

        return self::get(is_string($url) ? trim($url) : $url, $options);
    }

    /**
     * @param string $url
     *
     * @return bool True when the URL is an http(s) URL.
     */
    public static function isHttpUrl($url) {
        if (!is_string($url) || $url === '' || preg_match('/[\x00-\x20]/', $url)) {
            return false;
        }

        $scheme = parse_url($url, PHP_URL_SCHEME);
        $host   = parse_url($url, PHP_URL_HOST);

        return is_string($scheme) && in_array(strtolower($scheme), array(
                'http',
                'https'
            ), true) && !empty($host);
    }

    /**
     * @param string $url
     *
     * @return string|false The IP address the host of the URL resolves to (IPv4 preferred), when every address of
     *                      the host is a public address.
     */
    public static function resolvePublicIP($url) {
        if (!is_string($url)) {
            return false;
        }

        $host = parse_url($url, PHP_URL_HOST);
        if (!is_string($host) || $host === '') {
            return false;
        }
        $host = trim($host, '[]');

        $ips = self::resolveHost($host);
        if (empty($ips)) {
            return false;
        }

        foreach ($ips as $ip) {
            if (!self::isPublicIP($ip)) {
                return false;
            }
        }

        foreach ($ips as $ip) {
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                return $ip;
            }
        }

        return $ips[0];
    }

    /**
     * @param string $host
     *
     * @return string[] The IPv4 and IPv6 addresses of the host.
     */
    private static function resolveHost($host) {
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return array($host);
        }

        $ips = array();

        $ipv4 = @gethostbynamel($host);
        if (is_array($ipv4)) {
            $ips = array_merge($ips, $ipv4);
        }

        if (function_exists('dns_get_record') && defined('DNS_AAAA')) {
            $records = @dns_get_record($host, DNS_AAAA);
            if (is_array($records)) {
                foreach ($records as $record) {
                    if (!empty($record['ipv6'])) {
                        $ips[] = $record['ipv6'];
                    }
                }
            }
        }

        return array_values(array_unique($ips));
    }

    /**
     * @param string $ip
     *
     * @return bool False for loopback, private, link-local, shared (CGNAT), reserved, documentation, benchmark and
     *              multicast addresses, also when an IPv4 address is embedded in an IPv6 address.
     */
    public static function isPublicIP($ip) {
        $binary = @inet_pton($ip);
        if ($binary === false) {
            return false;
        }

        if (strlen($binary) === 16) {
            $embedded = self::getEmbeddedIPv4($binary);
            if ($embedded !== null) {
                return self::isPublicIP($embedded);
            }

            $blockedIPv6 = array(
                '::/128',
                '::1/128',
                'fc00::/7',
                'fe80::/10',
                'fec0::/10',
                'ff00::/8',
                '2001:db8::/32',
                '100::/64'
            );
            foreach ($blockedIPv6 as $range) {
                if (self::inRange($binary, $range)) {
                    return false;
                }
            }
        } else {
            $blockedIPv4 = array(
                '0.0.0.0/8',
                '10.0.0.0/8',
                '100.64.0.0/10',
                '127.0.0.0/8',
                '169.254.0.0/16',
                '172.16.0.0/12',
                '192.0.0.0/24',
                '192.0.2.0/24',
                '192.88.99.0/24',
                '192.168.0.0/16',
                '198.18.0.0/15',
                '198.51.100.0/24',
                '203.0.113.0/24',
                '224.0.0.0/4',
                '240.0.0.0/4'
            );
            foreach ($blockedIPv4 as $range) {
                if (self::inRange($binary, $range)) {
                    return false;
                }
            }
        }

        if (defined('FILTER_FLAG_GLOBAL_RANGE')) {
            return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE) !== false;
        }

        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
    }

    /**
     * @param string $binary 16 bytes
     *
     * @return string|null The IPv4 address embedded in an IPv4-mapped, IPv4-compatible, NAT64 or 6to4 address.
     */
    private static function getEmbeddedIPv4($binary) {
        // ::ffff:a.b.c.d and the deprecated ::a.b.c.d
        if (substr($binary, 0, 10) === str_repeat("\0", 10) && (substr($binary, 10, 2) === "\xff\xff" || substr($binary, 10, 2) === "\0\0")) {
            $tail = substr($binary, 12, 4);
            if (substr($binary, 10, 2) === "\0\0" && ($tail === "\0\0\0\0" || $tail === "\0\0\0\1")) {
                // :: and ::1 are checked as IPv6
                return null;
            }

            return inet_ntop($tail);
        }

        // 64:ff9b::a.b.c.d (NAT64)
        if (substr($binary, 0, 12) === "\x00\x64\xff\x9b" . str_repeat("\0", 8)) {
            return inet_ntop(substr($binary, 12, 4));
        }

        // 2002:aabb:ccdd::/48 (6to4)
        if (substr($binary, 0, 2) === "\x20\x02") {
            return inet_ntop(substr($binary, 2, 4));
        }

        return null;
    }

    /**
     * @param string $binary An address from inet_pton()
     * @param string $range  CIDR notation
     *
     * @return bool
     */
    private static function inRange($binary, $range) {
        list($subnet, $bits) = explode('/', $range);
        $subnet = inet_pton($subnet);
        if ($subnet === false || strlen($subnet) !== strlen($binary)) {
            return false;
        }

        $bits      = intval($bits);
        $fullBytes = intdiv($bits, 8);
        if ($fullBytes > 0 && substr($binary, 0, $fullBytes) !== substr($subnet, 0, $fullBytes)) {
            return false;
        }

        $remainingBits = $bits % 8;
        if ($remainingBits) {
            $mask = (0xff << (8 - $remainingBits)) & 0xff;

            return (ord($binary[$fullBytes]) & $mask) === (ord($subnet[$fullBytes]) & $mask);
        }

        return true;
    }

    /**
     * @param string $location The Location header of a redirect.
     * @param string $base     The URL that was requested.
     *
     * @return string The absolute URL of the redirect.
     */
    private static function toAbsoluteUrl($location, $base) {
        $location = trim((string)$location);
        if (preg_match('/^[a-z][a-z0-9+.\-]*:/i', $location)) {
            return $location;
        }

        $parts  = parse_url($base);
        $scheme = isset($parts['scheme']) ? $parts['scheme'] : 'http';
        if (strpos($location, '//') === 0) {
            return $scheme . ':' . $location;
        }

        $origin = $scheme . '://' . (isset($parts['host']) ? (strpos($parts['host'], ':') !== false && $parts['host'][0] !== '[' ? '[' . $parts['host'] . ']' : $parts['host']) : '') . (isset($parts['port']) ? ':' . $parts['port'] : '');
        if (strpos($location, '/') === 0) {
            return $origin . $location;
        }

        $path = isset($parts['path']) ? $parts['path'] : '/';
        $dir  = substr($path, 0, strrpos($path, '/') + 1);

        return $origin . $dir . $location;
    }

    private static function errorNotPublic() {
        Notification::error(n2_('URL not allowed.') . ' ' . n2_('Local and private network addresses can not be used.'));

        return false;
    }

    public static function get($url, $options = array()) {

        $publicOnly = !empty($options['nextend-public-only']);
        unset($options['nextend-public-only']);

        // Only web requests are allowed, never file://, php://, gopher:// or similar.
        if (!self::isHttpUrl($url)) {
            Notification::error(n2_('URL not allowed.') . ' ' . n2_('Only http and https URLs can be used.'));

            return false;
        }
        $options = array_merge(array('user-agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/97.0.4692.99 Safari/537.36'), $options);

        if ($publicOnly) {
            /**
             * wp_safe_remote_get() rejects local addresses, but older WordPress versions don't know every
             * internal range, so every address is checked here as well and the redirects are followed one by one.
             */
            $options['redirection'] = 0;
            for ($redirects = 0; ; $redirects++) {
                if (self::resolvePublicIP($url) === false) {
                    return self::errorNotPublic();
                }

                $request = wp_safe_remote_get($url, $options);
                if (is_wp_error($request)) {
                    break;
                }

                $code     = intval(wp_remote_retrieve_response_code($request));
                $location = wp_remote_retrieve_header($request, 'location');
                if ($code >= 300 && $code < 400 && !empty($location)) {
                    if (is_array($location)) {
                        $location = end($location);
                    }
                    $url = self::toAbsoluteUrl($location, $url);
                    if ($redirects >= self::MAX_PUBLIC_REDIRECTS || !self::isHttpUrl($url)) {
                        Notification::error(n2_('URL not allowed.'));

                        return false;
                    }
                    continue;
                }
                break;
            }
        } else {
            $request = wp_remote_get($url, $options);
        }
        if (is_wp_error($request)) {
            foreach ($request->get_error_messages() as $errorMessage) {
                Notification::error(esc_html($errorMessage));
            }

            return false;
        } else {
            $data = wp_remote_retrieve_body($request);
        }

        return $data;
    }

    /**
     * @param array $headers $http_response_header, which contains the headers of every followed redirect.
     *
     * @return array The headers of the last response.
     */
    private static function getLastResponseHeaders($headers) {
        if (!is_array($headers)) {
            return array();
        }

        $last = array();
        foreach ($headers as $header) {
            if (stripos($header, 'HTTP/') === 0) {
                $last = array();
            }
            $last[] = $header;
        }

        return $last;
    }

    private static function parseHeaders(array $headers, $header = null) {
    }
}
