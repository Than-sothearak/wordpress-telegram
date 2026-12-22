<?php

namespace MetForm\Core\Entries;

defined('ABSPATH') || exit;

/**
 * Simple CAPTCHA challenge service.
 *
 * Serves the challenge image from the REST route `GET metform/v1/captcha`
 * (replacing the old directly-loaded widgets/simple-captcha/generate-captcha.php
 * and its PHP session). Each image gets a random token; the answer is stored
 * in a transient keyed by that token and the token is handed back to the
 * browser in an HttpOnly cookie, so a plain `<img src>` keeps working for both
 * the Elementor widget and the server-rendered block. On submission,
 * Action::submit() calls verify(), which consumes the transient (one use).
 *
 * @since 4.4.1
 */
class Captcha
{
    const ROUTE_NAMESPACE  = 'metform/v1';
    const ROUTE            = '/captcha';
    const COOKIE           = 'metform_captcha';
    const TRANSIENT_PREFIX = 'metform_captcha_';
    const RATE_PREFIX      = 'metform_captcha_rl_';
    const TTL              = 1800; // 30 minutes, same as the old session timeout.
    const LENGTH           = 6;
    const CHARS            = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789';

    /**
     * Hook the REST route and the raw-PNG serving filter.
     */
    public function __construct()
    {
        add_action('rest_api_init', [$this, 'register_route']);
        add_filter('rest_pre_serve_request', [$this, 'serve_png'], 10, 4);
    }

    /**
     * Image URL with a trailing cache-buster parameter left empty, so the
     * frontend can append `Date.now()` to get a fresh challenge.
     *
     * @return string Raw (unescaped) URL ending in `t=`.
     */
    public static function url()
    {
        $url = rest_url(self::ROUTE_NAMESPACE . self::ROUTE);

        return $url . (false === strpos($url, '?') ? '?' : '&') . 't=';
    }

    /**
     * @return void
     */
    public function register_route()
    {
        register_rest_route(self::ROUTE_NAMESPACE, self::ROUTE, [
            'methods'             => \WP_REST_Server::READABLE,
            'callback'            => [$this, 'get_image'],
            // Public by design: logged-out visitors must be able to load the
            // challenge. Abuse is limited by rate_limited() below.
            'permission_callback' => '__return_true',
        ]);
    }

    /**
     * REST callback: create a challenge and return its PNG.
     *
     * @return \WP_REST_Response|\WP_Error
     */
    public function get_image()
    {
        if (!function_exists('imagecreatetruecolor') || !function_exists('imagettftext')) {
            return new \WP_Error('metform_captcha_unavailable', esc_html__('The captcha image cannot be generated on this server.', 'metform'), ['status' => 501]);
        }

        if (self::rate_limited()) {
            return new \WP_Error('metform_captcha_rate_limited', esc_html__('Too many captcha requests. Please wait a few minutes and try again.', 'metform'), ['status' => 429]);
        }

        // Drop the previous challenge for this browser, if any.
        $previous = self::get_cookie_token();
        if ('' !== $previous) {
            delete_transient(self::TRANSIENT_PREFIX . $previous);
        }

        $token  = wp_generate_password(32, false, false);
        $answer = self::random_string(self::LENGTH);

        set_transient(self::TRANSIENT_PREFIX . $token, $answer, self::TTL);
        self::set_cookie($token);

        $response = new \WP_REST_Response(self::render_png($answer), 200);
        $response->header('Content-Type', 'image/png');
        $response->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
        $response->header('Pragma', 'no-cache');
        $response->header('Expires', 'Wed, 11 Jan 1984 05:00:00 GMT');
        $response->header('X-Content-Type-Options', 'nosniff');

        return $response;
    }

    /**
     * Output the PNG body as-is instead of JSON-encoding it.
     *
     * @param bool              $served
     * @param \WP_HTTP_Response $result
     * @param \WP_REST_Request  $request
     * @param \WP_REST_Server   $server
     * @return bool
     */
    public function serve_png($served, $result, $request, $server)
    {
        if ($served || '/' . self::ROUTE_NAMESPACE . self::ROUTE !== untrailingslashit((string) $request->get_route())) {
            return $served;
        }

        if (!($result instanceof \WP_HTTP_Response) || 200 !== $result->get_status() || !is_string($result->get_data())) {
            return $served;
        }

        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- binary PNG body.
        echo $result->get_data();

        return true;
    }

    /**
     * Check a submitted answer against the challenge issued to this browser.
     * The stored challenge is deleted whatever the outcome (single use).
     *
     * @param string $answer Submitted answer.
     * @return true|string True on success, 'expired' when no challenge is
     *                     stored, 'mismatch' when the answer is wrong.
     */
    public static function verify($answer)
    {
        $token = self::get_cookie_token();
        if ('' === $token) {
            return 'expired';
        }

        $key      = self::TRANSIENT_PREFIX . $token;
        $expected = get_transient($key);
        delete_transient($key);

        if (false === $expected || '' === (string) $expected) {
            return 'expired';
        }

        return hash_equals((string) $expected, (string) $answer) ? true : 'mismatch';
    }

    /**
     * Basic per-IP rate limit for image generation.
     *
     * @return bool True when the current client is over the limit.
     */
    private static function rate_limited()
    {
        /**
         * Max captcha images one IP may request per window.
         *
         * @param int $limit Default 60.
         */
        $limit = (int) apply_filters('metform/captcha/rate_limit', 60);
        /**
         * Rate-limit window in seconds.
         *
         * @param int $window Default 600.
         */
        $window = (int) apply_filters('metform/captcha/rate_window', 10 * MINUTE_IN_SECONDS);

        if ($limit <= 0) {
            return false;
        }

        $ip  = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '';
        $key = self::RATE_PREFIX . md5($ip);

        $bucket = get_transient($key);
        $now    = time();

        if (!is_array($bucket) || empty($bucket['start']) || ($now - (int) $bucket['start']) >= $window) {
            $bucket = ['start' => $now, 'count' => 0];
        }

        if ((int) $bucket['count'] >= $limit) {
            return true;
        }

        $bucket['count'] = (int) $bucket['count'] + 1;
        set_transient($key, $bucket, max(1, $window - ($now - (int) $bucket['start'])));

        return false;
    }

    /**
     * @return string Sanitized token from the cookie, or ''.
     */
    private static function get_cookie_token()
    {
        if (empty($_COOKIE[self::COOKIE])) {
            return '';
        }

        $token = preg_replace('/[^A-Za-z0-9]/', '', sanitize_text_field(wp_unslash($_COOKIE[self::COOKIE])));

        return is_string($token) ? substr($token, 0, 64) : '';
    }

    /**
     * @param string $token
     * @return void
     */
    private static function set_cookie($token)
    {
        if (headers_sent()) {
            return;
        }

        $path = defined('COOKIEPATH') && COOKIEPATH ? COOKIEPATH : '/';

        setcookie(self::COOKIE, $token, [
            'expires'  => time() + self::TTL,
            'path'     => $path,
            'domain'   => defined('COOKIE_DOMAIN') && COOKIE_DOMAIN ? COOKIE_DOMAIN : '',
            'secure'   => is_ssl(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    /**
     * @param int $length
     * @return string
     */
    private static function random_string($length)
    {
        $max    = strlen(self::CHARS) - 1;
        $string = '';
        for ($i = 0; $i < $length; $i++) {
            $string .= self::CHARS[wp_rand(0, $max)];
        }

        return $string;
    }

    /**
     * Draw the challenge (same look as the old generate-captcha.php).
     *
     * @param string $text
     * @return string PNG bytes.
     */
    private static function render_png($text)
    {
        $image = imagecreatetruecolor(200, 50);
        if (function_exists('imageantialias')) {
            imageantialias($image, true);
        }

        $red    = wp_rand(125, 175);
        $green  = wp_rand(125, 175);
        $blue   = wp_rand(125, 175);
        $colors = [];
        for ($i = 0; $i < 5; $i++) {
            $colors[] = imagecolorallocate($image, $red - 20 * $i, $green - 20 * $i, $blue - 20 * $i);
        }

        imagefill($image, 0, 0, $colors[0]);

        for ($i = 0; $i < 10; $i++) {
            imagesetthickness($image, wp_rand(2, 10));
            imagerectangle($image, wp_rand(-10, 190), wp_rand(-10, 10), wp_rand(-10, 190), wp_rand(40, 60), $colors[wp_rand(1, 4)]);
        }

        $textcolors = [
            imagecolorallocate($image, 0, 0, 0),
            imagecolorallocate($image, 255, 255, 255),
        ];

        $font          = \MetForm\Plugin::instance()->plugin_dir() . 'widgets/simple-captcha/fonts/SourceCodePro.ttf';
        $length        = strlen($text);
        $letter_space  = 170 / max(1, $length);

        for ($i = 0; $i < $length; $i++) {
            imagettftext($image, 20, wp_rand(-15, 15), (int) (15 + $i * $letter_space), wp_rand(20, 40), $textcolors[wp_rand(0, 1)], $font, $text[$i]);
        }

        ob_start();
        imagepng($image);
        $png = (string) ob_get_clean();
        imagedestroy($image);

        return $png;
    }
}
