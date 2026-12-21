<?php

namespace Nextend\Framework\Browse;

use Exception;
use Nextend\Framework\Browse\BulletProof\BulletProof;
use Nextend\Framework\Controller\Admin\AdminAjaxController;
use Nextend\Framework\Filesystem\Filesystem;
use Nextend\Framework\Image\Image;
use Nextend\Framework\Notification\Notification;
use Nextend\Framework\Request\Request;
use Nextend\Framework\ResourceTranslator\ResourceTranslator;
use Joomla\CMS\Component\ComponentHelper;

class ControllerAjaxBrowse extends AdminAjaxController {

    public function actionIndex() {
        $this->validateToken();
        // The image browser belongs to the slider editor.
        $this->validatePermission('smartslider_edit');

        $requestedPath = Request::$REQUEST->getVar('path', '');

        $root = Filesystem::convertToRealDirectorySeparator(Filesystem::getImagesFolder());

        $relativePath = self::normalizeRelativePath($requestedPath);
        if ($relativePath === false) {
            $relativePath = '';
        }

        $path = self::resolvePath($root, $relativePath);
        if ($path === false || !is_dir($path)) {
            $relativePath = '';
            $path         = $root;
        }

        $_directories = glob($path . '/*', GLOB_ONLYDIR);
        $directories  = array();
        for ($i = 0; $i < count($_directories); $i++) {
            $directories[basename($_directories[$i])] = ltrim($relativePath . '/' . basename($_directories[$i]), '/');
        }

        $extensions = array(
            'jpg',
            'jpeg',
            'png',
            'gif',
            'mp4',
            'mp3',
            'svg',
            'webp',
            'avif'
        );
        $_files     = scandir($path);
        $files      = array();
        for ($i = 0; $i < count($_files); $i++) {
            $_files[$i] = $path . DIRECTORY_SEPARATOR . $_files[$i];
            $ext        = strtolower(pathinfo($_files[$i], PATHINFO_EXTENSION));
            if (self::check_utf8($_files[$i]) && in_array($ext, $extensions)) {
                $files[basename($_files[$i])] = ResourceTranslator::urlToResource(Filesystem::pathToAbsoluteURL($_files[$i]));
            }
        }
        $this->response->respond(array(
            // Only for display, the absolute path on the server is not shown.
            'fullPath'    => '/' . basename($root) . ($relativePath !== '' ? '/' . $relativePath : ''),
            'path'        => $relativePath,
            'directories' => (object)$directories,
            'files'       => (object)$files
        ));
    }

    private static function check_utf8($str) {
        $len = strlen($str);
        for ($i = 0; $i < $len; $i++) {
            $c = ord($str[$i]);
            if ($c > 128) {
                if (($c > 247)) return false; elseif ($c > 239) $bytes = 4;
                elseif ($c > 223) $bytes = 3;
                elseif ($c > 191) $bytes = 2;
                else return false;
                if (($i + $bytes) > $len) return false;
                while ($bytes > 1) {
                    $i++;
                    $b = ord($str[$i]);
                    if ($b < 128 || $b > 191) return false;
                    $bytes--;
                }
            }
        }

        return true;
    }

    private function displayError($error_code) {
        $errorMessages = array(
            1 => n2_('The uploaded file exceeds the upload_max_filesize directive in php.ini.'),
            2 => n2_('The uploaded file exceeds the MAX_FILE_SIZE directive specified in the HTML form.'),
            3 => n2_('The uploaded file was only partially uploaded.'),
            4 => n2_('No file was uploaded.'),
            6 => n2_('The temporary folder is missing from the server.'),
            7 => n2_('Failed to write file to disk.'),
            8 => n2_('A PHP extension stopped the file uploading.')
        );

        if (isset($errorMessages[$error_code])) {
            $error = $errorMessages[$error_code];
        } else {
            $error = n2_('Unknown error code: ' . $error_code);
        }

        Notification::error(n2_('File uploading was stopped by the server!') . '<br>' . $error);
        $this->response->error();
    }

    public function actionUpload() {
        if (defined('N2_IMAGE_UPLOAD_DISABLE')) {
            Notification::error(n2_('You are not allowed to upload!'));
            $this->response->error();
        }
        if (!current_user_can('upload_files')) {
            Notification::error(n2_('You are not allowed to upload!'));
            $this->response->error();
        }
    

        $this->validateToken();
        // The image browser belongs to the slider editor.
        $this->validatePermission('smartslider_edit');

        $media = Request::$FILES->getVar('media');
        if ($media['error'] > 0) {
            $this->displayError($media['error']);
        }

        if (!function_exists('mime_content_type')) {
            Notification::error(n2_('Uploading requires the PHP fileinfo extension. Please ask your host to enable it.'));
            $this->response->error();
        }

        $mediaMime    = mime_content_type($media['tmp_name']);
        $allowedMimes = array(
            'png'  => 'image/png',
            'jpg'  => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'gif'  => 'image/gif',
            'webp' => 'image/webp',
            'avif' => 'image/avif',
            'svg'  => 'image/svg+xml',
            'mp4'  => 'video/mp4'
        );

        if (!self::canUploadSVG()) {
            // An SVG can contain script, so only users who can add unfiltered HTML can upload it.
            unset($allowedMimes['svg']);
        }
        if (!in_array($mediaMime, get_allowed_mime_types()) || !in_array($mediaMime, $allowedMimes)) {
            Notification::error(n2_('You are not allowed to upload this filetype!'));
            $this->response->error();
        }

        $root         = Filesystem::convertToRealDirectorySeparator(Filesystem::getImagesFolder());
        $relativePath = self::normalizeRelativePath(Request::$REQUEST->getVar('path', ''));
        if ($relativePath === false) {
            /**
             * Block traversal
             * @see SSDEV-4131
             */
            Notification::error(n2_('Invalid upload path!'));
            $this->response->error();
        }

        $path = self::resolvePath($root, $relativePath);
        if ($path === false || !is_dir($path)) {
            $folder = preg_replace("/[^A-Za-z0-9]/", '', $relativePath);
            if (empty($folder)) {
                Notification::error(n2_('Folder is missing!'));
                $this->response->error();
            } else {
                Filesystem::createFolder($root . DIRECTORY_SEPARATOR . $folder);
                $relativePath = $folder;
                $path         = self::resolvePath($root, $relativePath);
                if ($path === false) {
                    Notification::error(n2_('Invalid upload path!'));
                    $this->response->error();
                }
            }
        }
        /**
         * The file is not uploaded with wp_handle_upload(), so the checks of WordPress and other plugins (file
         * type, size, multisite quota) are run here.
         */
        $prefiltered = apply_filters('wp_handle_upload_prefilter', $media);
        if (!empty($prefiltered['error'])) {
            Notification::error(is_string($prefiltered['error']) ? esc_html($prefiltered['error']) : n2_('You are not allowed to upload!'));
            $this->response->error();
        }
    

        $response = array(
            'path' => $relativePath
        );
        try {
            if ($media['name'] !== null) {
                $info = pathinfo($media['name']);

                if ($mediaMime != $allowedMimes[strtolower($info['extension'])]) {
                    Notification::error(n2_('You are not allowed to upload a file with different extension (' . esc_html($info['extension']) . ') and mime type(' . esc_html($mediaMime) . ')!'));
                    $this->response->error();
                }

                $fileName = preg_replace('/[^a-zA-Z0-9_-]/', '', $info['filename']);
                if (strlen($fileName) == 0) {
                    $fileName = '';
                }

                $upload           = new BulletProof();
                $file             = $upload->uploadDir($path)
                                           ->upload($media, $fileName);
                $response['name'] = basename($file);
                $response['url']  = ResourceTranslator::urlToResource(Filesystem::pathToAbsoluteURL($file));

                Image::onImageUploaded($file);
            }
        } catch (Exception $e) {
            Notification::error(esc_html($e->getMessage()));
            $this->response->error();
        }


        $this->response->respond($response);
    }

    /**
     * Normalizes the requested path as text, so ".." can never point above the images folder.
     *
     * @param string $requestedPath
     *
     * @return string|false The relative path with "/" separators, false when it would leave the images folder.
     */
    private static function normalizeRelativePath($requestedPath) {
        if (!is_string($requestedPath)) {
            return '';
        }

        $parts = array();
        foreach (preg_split('/[\/\\\\]+/', $requestedPath) as $part) {
            if ($part === '' || $part === '.') {
                continue;
            }
            if ($part === '..') {
                if (empty($parts)) {
                    return false;
                }
                array_pop($parts);
                continue;
            }
            if (strpos($part, "\0") !== false || strpos($part, ':') !== false) {
                return false;
            }
            $parts[] = $part;
        }

        return implode('/', $parts);
    }

    /**
     * @param string $root         The images folder.
     * @param string $relativePath A path from normalizeRelativePath().
     *
     * @return string|false The path inside the images folder. Symlinked sub folders are followed.
     */
    private static function resolvePath($root, $relativePath) {
        $root = rtrim($root, '/\\');
        if ($relativePath === '') {
            return $root;
        }

        $path     = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
        $realPath = Filesystem::realpath($path);
        if ($realPath === false || $realPath === '') {
            return false;
        }

        $realRoot = Filesystem::realpath($root);
        if ($realPath === $realRoot || strpos($realPath, rtrim($realRoot, '/\\') . DIRECTORY_SEPARATOR) === 0) {
            return $realPath;
        }

        /**
         * The real path is outside of the images folder only when a sub folder is a symlink, as the text of the path
         * can't go above the images folder.
         */
        return $path;
    }

    private static function canUploadSVG() {
        return current_user_can('unfiltered_html');

        return false;
    }

    private function str_starts_with($haystack, $needle) {
        if (!function_exists('str_starts_with')) {
            if ('' === $needle) {
                return true;
            }

            return 0 === strpos($haystack, $needle);
        } else {
            return str_starts_with($haystack, $needle);
        }
    }

    private function relative($path, $root) {
        return substr(Filesystem::convertToRealDirectorySeparator($path), strlen($root));
    }

    private function fixSlashes($string) {
        if (!empty($string)) {
            return str_replace([
                '/',
                '\\'
            ], DIRECTORY_SEPARATOR, $string);
        } else {
            return $string;
        }
    }
}
