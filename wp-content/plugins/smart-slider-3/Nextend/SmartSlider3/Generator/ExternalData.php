<?php

namespace Nextend\SmartSlider3\Generator;

/**
 * The records of the external generators, like an RSS feed, are displayed as they are: the shortcodes and the content
 * plugins of the site are only processed in the content of the slider, not in the values of these records.
 *
 * While the slider is rendered for the cache, placeholders stand for the brackets and braces of these values. The
 * original characters are set back in the assets right after the rendering. In the HTML, after the shortcodes and the
 * content plugins were processed, the placeholders are replaced with character references.
 */
class ExternalData {

    /**
     * @var bool
     */
    private static $enabled = false;

    /**
     * @var array The placeholders are characters of the Supplementary Private Use Area-B.
     */
    private static $placeholders = array(
        '[' => "\u{10FF5B}",
        ']' => "\u{10FF5D}",
        '{' => "\u{10FF7B}",
        '}' => "\u{10FF7D}"
    );

    /**
     * @var array
     */
    private static $restoreMaps = array();

    /**
     * @param bool $enabled
     *
     * @return bool The previous state.
     */
    public static function setEnabled($enabled) {
        $previous      = self::$enabled;
        self::$enabled = !!$enabled;

        return $previous;
    }

    /**
     * @return bool
     */
    public static function isEnabled() {
        return self::$enabled;
    }

    /**
     * @param mixed $value
     *
     * @return mixed
     */
    public static function protect($value) {
        if (is_string($value) && $value !== '') {
            return strtr($value, self::$placeholders);
        }

        return $value;
    }

    /**
     * @param string|array $value
     *
     * @return string|array The value with the original characters instead of the placeholders.
     */
    public static function restore($value) {
        if (is_array($value)) {
            foreach ($value as $key => $item) {
                $value[$key] = self::restore($item);
            }

            return $value;
        }

        if (!self::hasPlaceholder($value)) {
            return $value;
        }

        return strtr($value, self::getRestoreMap(false));
    }

    /**
     * Character references in the HTML and escape sequences in JSON stand for the original characters. In the script
     * and style elements the original characters are set back, because the browser doesn't decode character
     * references there.
     *
     * @param string $html
     *
     * @return string
     */
    public static function restoreHtml($html) {
        if (!self::hasPlaceholder($html)) {
            return $html;
        }

        $attributes = '(?:[^>"\']|"[^"]*"|\'[^\']*\')*';
        $parts      = preg_split('/(<script(?=[\s\/>])' . $attributes . '>.*?<\/script(?=[\s\/>])[^>]*>|<style(?=[\s\/>])' . $attributes . '>.*?<\/style(?=[\s\/>])[^>]*>)/is', $html, -1, PREG_SPLIT_DELIM_CAPTURE);

        if ($parts === false) {
            return strtr($html, self::getRestoreMap(true));
        }

        foreach ($parts as $i => $part) {
            // The parts with an odd index are the script and style elements.
            $parts[$i] = strtr($part, self::getRestoreMap($i % 2 === 0));
        }

        return implode('', $parts);
    }

    /**
     * @param mixed $value
     *
     * @return bool
     */
    private static function hasPlaceholder($value) {
        if (!is_string($value) || $value === '') {
            return false;
        }

        // The placeholders start with the same bytes, also when they are encoded for JavaScript, a URL or as an entity.
        return strpos($value, "\xF4\x8F\xBD") !== false || stripos($value, 'udbff') !== false || stripos($value, '%F4%8F%BD') !== false || stripos($value, '&#x10ff') !== false || strpos($value, '&#11139') !== false;
    }

    /**
     * @param bool $html True for the HTML outside of the script and style elements.
     *
     * @return array
     */
    private static function getRestoreMap($html) {
        $type = $html ? 'html' : 'text';

        if (!isset(self::$restoreMaps[$type])) {
            $map = array();
            foreach (self::$placeholders as $character => $placeholder) {
                $reference = '&#x' . strtoupper(dechex(ord($character))) . ';';

                $map[$placeholder] = $html ? $reference : $character;

                // JSON encoded, like in the inline scripts.
                $json        = trim(json_encode($placeholder), '"');
                $jsonEscaped = $html ? sprintf('\\u%04x', ord($character)) : $character;
                foreach (array(
                             $json,
                             strtoupper($json),
                             str_replace('\\U', '\\u', strtoupper($json))
                         ) as $encoded) {
                    $map[$encoded]                             = $jsonEscaped;
                    $map[str_replace('\\', '\\\\', $encoded)] = str_replace('\\', '\\\\', $jsonEscaped);
                }

                // URL encoded
                $urlEncoded                    = rawurlencode($placeholder);
                $map[$urlEncoded]              = rawurlencode($character);
                $map[strtolower($urlEncoded)] = rawurlencode($character);

                // Entities
                $codePoint = 0x10FF00 + ord($character);
                foreach (array(
                             '&#' . $codePoint . ';',
                             '&#x' . dechex($codePoint) . ';',
                             '&#x' . strtoupper(dechex($codePoint)) . ';',
                             '&#X' . strtoupper(dechex($codePoint)) . ';'
                         ) as $entity) {
                    $map[$entity] = $html ? $reference : $character;
                }
            }

            self::$restoreMaps[$type] = $map;
        }

        return self::$restoreMaps[$type];
    }
}
