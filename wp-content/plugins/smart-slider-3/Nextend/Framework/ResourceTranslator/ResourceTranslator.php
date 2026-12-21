<?php

namespace Nextend\Framework\ResourceTranslator;

use Nextend\Framework\Filesystem\Filesystem;
use Nextend\Framework\Image\Image;
use Nextend\Framework\Pattern\SingletonTrait;
use Nextend\Framework\Settings;
use Nextend\Framework\Url\Url;

class ResourceTranslator {

    use SingletonTrait;

    /**
     * @var ResourceIdentifier[]
     */
    private static $resources = array();

    private static $isProtocolRelative = true;

    private static $resourceIdentifierKeywords = array();

    protected function init() {

        self::$isProtocolRelative = !!Settings::get('protocol-relative', 1);

        self::createResource('$', Filesystem::getBasePath(), Url::getBaseUri());

        Image::getInstance();
    }

    /**
     * @param string $keyword
     * @param string $path
     * @param string $url
     */
    public static function createResource($keyword, $path, $url) {

        $resourceIdentifier = new ResourceIdentifier($keyword, $path, self::convertUrl($url));

        array_unshift(self::$resources, $resourceIdentifier);

        self::$resourceIdentifierKeywords[] = $resourceIdentifier->getKeyword();
    }

    public static function isResource($resourcePath) {

        return preg_match(self::getResourceIdentifierRegexp(), $resourcePath);
    }

    public static function toUrl($resourcePath) {

        foreach (self::$resources as $resourceIdentifier) {

            $keyword = $resourceIdentifier->getKeyword();
            if (strpos($resourcePath, $keyword) === 0) {

                return str_replace(DIRECTORY_SEPARATOR, '/', $resourceIdentifier->getUrl() . substr($resourcePath, strlen($keyword)));
            }
        }

        return $resourcePath;
    }

    public static function toPath($resourcePath) {

        foreach (self::$resources as $resourceIdentifier) {

            $keyword = $resourceIdentifier->getKeyword();
            if (strpos($resourcePath, $keyword) === 0) {

                return str_replace('/', DIRECTORY_SEPARATOR, $resourceIdentifier->getPath() . substr($resourcePath, strlen($keyword)));
            }
        }

        return $resourcePath;
    }

    /**
     * Resolves a local path, like the one toPath() returns, to the real path of an existing file inside one of the
     * resource folders, or inside the given folders. A query string or fragment is ignored, like in "image.jpg?v=2".
     *
     * @param string        $path
     * @param string[]|null $folders The folders the file can be in. The resource folders when it is not given.
     *
     * @return string|false The real path, or false when it is not an existing file inside one of the folders.
     */
    public static function getRealFilePath($path, $folders = null) {

        $path = preg_replace('/[?#].*$/s', '', (string)$path);

        if ($path === '' || preg_match('/^[a-z][a-z0-9+.\-]*:\/\//i', $path) || preg_match('/^[\\\\\/]{2}/', $path)) {
            // Empty, a URL, a stream wrapper like phar:// or a network path like \\server\share
            return false;
        }

        $realPath = realpath($path);
        if ($realPath === false || !is_file($realPath)) {
            return false;
        }

        if ($folders === null) {
            $folders = array();
            foreach (self::$resources as $resourceIdentifier) {
                $folders[] = $resourceIdentifier->getPath();
            }
        }

        foreach ($folders as $folder) {
            if (!is_string($folder)) {
                continue;
            }
            // An empty base path means the root of the filesystem.
            $root = realpath($folder === '' ? DIRECTORY_SEPARATOR : $folder);
            if ($root !== false && strpos($realPath, rtrim($root, '/\\') . DIRECTORY_SEPARATOR) === 0) {
                return $realPath;
            }
        }

        return false;
    }

    /**
     * @param string $path
     *
     * @return bool True when the path is inside a resource folder that is not on the local disk, like s3://bucket/
     *              of an offload plugin.
     */
    public static function isInStreamWrapperResource($path) {
        if (!is_string($path) || strpos($path, '..') !== false) {
            return false;
        }

        foreach (self::$resources as $resourceIdentifier) {
            $root = rtrim($resourceIdentifier->getPath(), '/\\');
            if ($root !== '' && preg_match('/^[a-z][a-z0-9+.\-]*:\/\//i', $root) && !preg_match('/^(https?|phar|php|data|file|glob|expect|zip|ftps?):/i', $root) && strpos($path, $root . '/') === 0) {
                return true;
            }
        }

        return false;
    }

    public static function urlToResource($originalUrl) {

        $url = self::convertUrl($originalUrl);

        foreach (self::$resources as $resourceIdentifier) {

            if (strpos($url, $resourceIdentifier->getUrl()) === 0) {

                $resource = $resourceIdentifier->getKeyword() . substr($url, strlen($resourceIdentifier->getUrl()));

                if (strpos($resource, '$//') !== 0) {
                    return $resource;
                }
            }
        }

        return $originalUrl;
    }

    public static function pathToResource($path) {

        foreach (self::$resources as $resourceIdentifier) {

            if (strpos($path, $resourceIdentifier->getPath()) === 0) {

                return $resourceIdentifier->getKeyword() . substr($path, strlen($resourceIdentifier->getPath()));
            }
        }

        return $path;
    }

    /**
     * @return bool
     */
    public static function isProtocolRelative() {

        return self::$isProtocolRelative;
    }

    /**
     * @return string[]
     */
    public static function getResourceIdentifierKeywords() {

        $keywords = array();
        foreach (self::$resources as $resourceIdentifier) {

            $keywords[] = $resourceIdentifier->getKeyword();
        }

        return $keywords;
    }

    public static function getResourceIdentifierUrls() {

        $urls = array();
        foreach (self::$resources as $resourceIdentifier) {

            $urls[] = $resourceIdentifier->getUrl();
        }

        return $urls;
    }

    public static function exportData() {

        $data = array();

        foreach (self::$resources as $resourceIdentifier) {

            $data[$resourceIdentifier->getKeyword()] = $resourceIdentifier->getUrl();
        }

        return $data;
    }

    private static function convertUrl($url) {

        if (self::$isProtocolRelative) {

            return preg_replace('/^http(s)?:\/\//', '//', $url);
        }

        return $url;
    }

    private static function getResourceIdentifierRegexp() {

        return '/^' . join('|', array_map(function ($keyword) {
                return preg_quote($keyword, '/');
            }, self::$resourceIdentifierKeywords)) . '/';
    }
}

ResourceTranslator::getInstance();