<?php
// app/services/CloudinaryService.php

namespace App\Services;

use App\Core\Env;
use App\Core\Controller;

class CloudinaryService {

    /**
     * Get Cloudinary credentials from environment (.env).
     * Supports both CLOUDINARY_URL format and individual CLOUDINARY_* keys.
     *
     * @return array|null [cloud_name, api_key, api_secret, upload_preset]
     */
    public static function getCredentials(): ?array {
        $cloudinaryUrl = Env::get('CLOUDINARY_URL');
        $cloudName = Env::get('CLOUDINARY_CLOUD_NAME');
        $apiKey    = Env::get('CLOUDINARY_API_KEY');
        $apiSecret = Env::get('CLOUDINARY_API_SECRET');
        $preset    = Env::get('CLOUDINARY_UPLOAD_PRESET');

        if (!empty($cloudinaryUrl) && str_starts_with($cloudinaryUrl, 'cloudinary://')) {
            $parsed = parse_url($cloudinaryUrl);
            if ($parsed && !empty($parsed['host'])) {
                $cloudName = $parsed['host'];
                $apiKey    = $parsed['user'] ?? $apiKey;
                $apiSecret = $parsed['pass'] ?? $apiSecret;
            }
        }

        if (!empty($cloudName) && (!empty($preset) || (!empty($apiKey) && !empty($apiSecret)))) {
            return [
                'cloud_name'    => trim((string)$cloudName),
                'api_key'       => trim((string)$apiKey),
                'api_secret'    => trim((string)$apiSecret),
                'upload_preset' => trim((string)$preset),
            ];
        }

        return null;
    }

    /**
     * Check if Cloudinary is configured with valid credentials.
     */
    public static function isConfigured(): bool {
        return self::getCredentials() !== null;
    }

    /**
     * Upload a local file directly to Cloudinary using cURL (pure PHP, zero dependencies).
     *
     * @param string $filePath Full path to the file on local disk
     * @param string $originalName Original filename for metadata
     * @param string $folder Destination folder in Cloudinary (e.g. 'invento/rolls')
     * @return array|null Returns Cloudinary response array with 'secure_url' on success, or null on failure
     */
    private static function buildUploadCurlHandle(string $filePath, string $originalName, string $folder) {
        if (!file_exists($filePath) || !is_readable($filePath)) {
            return null;
        }

        $creds = self::getCredentials();
        if (!$creds) {
            return null;
        }

        if (!class_exists(\CURLFile::class) || !function_exists('curl_init')) {
            error_log('CloudinaryService: cURL extension / CURLFile not available in this PHP SAPI; falling back to local storage.');
            return null;
        }

        $cloudName    = $creds['cloud_name'];
        $apiKey       = $creds['api_key'];
        $apiSecret    = $creds['api_secret'];
        $uploadPreset = $creds['upload_preset'];

        $endpoint = "https://api.cloudinary.com/v1_1/{$cloudName}/auto/upload";

        $mime = mime_content_type($filePath) ?: 'application/octet-stream';
        $postFilename = $originalName ?: basename($filePath);
        $ext = strtolower(pathinfo($postFilename, PATHINFO_EXTENSION));
        $isSvg = ($ext === 'svg' || stripos($mime, 'svg') !== false);
        $isImage = !$isSvg && (
            str_starts_with(strtolower($mime), 'image/') ||
            in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'avif', 'gif'], true)
        );
        $cFile = new \CURLFile($filePath, $mime, $postFilename);

        $postFields = [
            'file'   => $cFile,
            'folder' => $folder,
        ];

        // Signed upload if api_key and api_secret are provided
        if (!empty($apiKey) && !empty($apiSecret)) {
            $timestamp = time();
            $postFields['api_key']   = $apiKey;
            $postFields['timestamp'] = $timestamp;

            // Alphabetical order for signature
            $signParams = [
                'folder'    => $folder,
                'timestamp' => $timestamp,
            ];
            if ($isImage) {
                $postFields['format'] = 'avif';
                $postFields['transformation'] = 'q_auto:good,c_limit,w_1920,h_1920';
                $signParams['format'] = 'avif';
                $signParams['transformation'] = 'q_auto:good,c_limit,w_1920,h_1920';
            }
            ksort($signParams);
            $signQuery = '';
            foreach ($signParams as $k => $v) {
                $signQuery .= ($signQuery === '' ? '' : '&') . "{$k}={$v}";
            }
            $signature = sha1($signQuery . $apiSecret);
            $postFields['signature'] = $signature;
        } elseif (!empty($uploadPreset)) {
            // Unsigned upload with upload preset
            $postFields['upload_preset'] = $uploadPreset;
        } else {
            return null;
        }

        $ch = curl_init($endpoint);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $postFields,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT        => 20,
            CURLOPT_IPRESOLVE      => CURL_IPRESOLVE_V4,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);

        return $ch;
    }

    public static function uploadFile(string $filePath, string $originalName = '', string $folder = 'invento'): ?array {
        $ch = self::buildUploadCurlHandle($filePath, $originalName, $folder);
        if (!$ch) {
            return null;
        }

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr  = curl_error($ch);
        curl_close($ch);

        if ($curlErr || $httpCode < 200 || $httpCode >= 300) {
            // Log warning or silently fail for graceful fallback
            error_log("Cloudinary Upload Error [HTTP {$httpCode}]: {$curlErr} | Response: {$response}");
            return null;
        }

        $data = json_decode($response, true);
        if (is_array($data) && !empty($data['secure_url'])) {
            return $data;
        }

        return null;
    }

    public static function uploadFilesBatch(array $files, string $folder = 'invento'): array {
        $results = [];
        if (empty($files)) {
            return $results;
        }
        if (count($files) === 1 || !function_exists('curl_multi_init')) {
            foreach ($files as $idx => $f) {
                $results[$idx] = self::uploadFile((string)($f['tmp_name'] ?? ''), (string)($f['name'] ?? ''), $folder);
            }
            return $results;
        }

        $mh = curl_multi_init();
        $handles = [];
        foreach ($files as $idx => $f) {
            $results[$idx] = null;
            $ch = self::buildUploadCurlHandle((string)($f['tmp_name'] ?? ''), (string)($f['name'] ?? ''), $folder);
            if ($ch) {
                $handles[$idx] = $ch;
                curl_multi_add_handle($mh, $ch);
            }
        }

        if (empty($handles)) {
            curl_multi_close($mh);
            return $results;
        }

        $running = null;
        do {
            $status = curl_multi_exec($mh, $running);
            if ($running && curl_multi_select($mh, 0.5) === -1) {
                usleep(10000);
            }
        } while ($running > 0 && $status === CURLM_OK);

        foreach ($handles as $idx => $ch) {
            $response = curl_multi_getcontent($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curlErr  = curl_error($ch);
            curl_multi_remove_handle($mh, $ch);
            curl_close($ch);

            if ($curlErr || $httpCode < 200 || $httpCode >= 300) {
                error_log("Cloudinary Batch Upload Error [HTTP {$httpCode}]: {$curlErr} | Response: {$response}");
                continue;
            }
            $data = json_decode((string)$response, true);
            if (is_array($data) && !empty($data['secure_url'])) {
                $results[$idx] = $data;
            }
        }

        curl_multi_close($mh);
        return $results;
    }

    /**
     * Helper to normalize a nested $_FILES array like $_FILES['rolls']['name'][$idx]['photo']
     */
    public static function normalizeNestedFile(array $nestedFiles, $idx, string $field): ?array {
        if (
            empty($nestedFiles['name'][$idx][$field]) ||
            !isset($nestedFiles['error'][$idx][$field]) ||
            $nestedFiles['error'][$idx][$field] !== UPLOAD_ERR_OK ||
            empty($nestedFiles['tmp_name'][$idx][$field])
        ) {
            return null;
        }

        return [
            'name'     => (string)$nestedFiles['name'][$idx][$field],
            'tmp_name' => (string)$nestedFiles['tmp_name'][$idx][$field],
            'error'    => (int)$nestedFiles['error'][$idx][$field],
            'size'     => (int)($nestedFiles['size'][$idx][$field] ?? 0),
        ];
    }

    /**
     * Smart uploader:
     * 1. If Cloudinary is configured, uploads directly to Cloudinary and returns secure_url.
     * 2. If Cloudinary is unconfigured or upload fails, falls back gracefully to local disk storage
     *    and returns relative path (e.g. 'storage/uploads/{$subfolder}/...').
     *
     * @param array $file Single file array with 'tmp_name', 'name', 'error'
     * @param string $subfolder Target folder (e.g. 'rolls', 'bills')
     * @param array $allowedExts Permitted extensions
     * @return string|null Web-accessible URL or relative path, or null on failure
     */
    public static function saveUploadedFile(array $file, string $subfolder = 'rolls', array $allowedExts = ['jpg', 'jpeg', 'png', 'webp', 'avif', 'pdf']): ?string {
        if (empty($file['tmp_name']) || empty($file['name']) || ($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
            return null;
        }

        $tmpPath  = $file['tmp_name'];
        $origName = $file['name'];
        $ext      = strtolower(pathinfo($origName, PATHINFO_EXTENSION));

        if (!empty($allowedExts) && !in_array($ext, $allowedExts, true)) {
            return null;
        }

        // 1. Try Cloudinary first
        if (self::isConfigured()) {
            $cloudRes = self::uploadFile($tmpPath, $origName, "invento/{$subfolder}");
            if (!empty($cloudRes['secure_url'])) {
                return $cloudRes['secure_url'];
            }
        }

        // 2. Graceful fallback to local disk storage
        $uploadDir = dirname(__DIR__, 2) . '/storage/uploads/' . $subfolder;
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0777, true);
        }

        $prefix   = strtoupper(substr($subfolder, 0, 4));
        $safeName = $prefix . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(3)) . ($ext ? '.' . $ext : '');
        $dest     = $uploadDir . '/' . $safeName;

        if (is_uploaded_file($tmpPath)) {
            if (move_uploaded_file($tmpPath, $dest)) {
                return 'storage/uploads/' . $subfolder . '/' . $safeName;
            }
        } else {
            // For testing or non-HTTP-POST temporary files
            if (copy($tmpPath, $dest)) {
                return 'storage/uploads/' . $subfolder . '/' . $safeName;
            }
        }

        return null;
    }

    /**
     * Save multiple uploaded files concurrently via Cloudinary (with local fallback).
     */
    public static function saveUploadedFilesBatch(array $files, string $subfolder = 'rolls', array $allowedExts = ['jpg', 'jpeg', 'png', 'webp', 'avif', 'pdf']): array {
        $valid = [];
        foreach ($files as $idx => $file) {
            if (empty($file['tmp_name']) || empty($file['name']) || ($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
                continue;
            }
            $ext = strtolower(pathinfo((string)$file['name'], PATHINFO_EXTENSION));
            if (!empty($allowedExts) && !in_array($ext, $allowedExts, true)) {
                continue;
            }
            $valid[$idx] = $file;
        }

        $saved = [];
        $cloudResults = self::isConfigured() ? self::uploadFilesBatch($valid, "invento/{$subfolder}") : [];
        foreach ($valid as $idx => $file) {
            if (!empty($cloudResults[$idx]['secure_url'])) {
                $saved[$idx] = $cloudResults[$idx]['secure_url'];
                continue;
            }
            $saved[$idx] = self::saveUploadedFile($file, $subfolder, $allowedExts);
        }

        return $saved;
    }

    public static function uploadImageToCloudinary(?array $file, string $folder): ?string {
        if ($file === null || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return null;
        }
        if (($file['error'] ?? null) !== UPLOAD_ERR_OK) {
            throw new \RuntimeException('The image upload did not complete successfully.');
        }

        $tmpPath = (string)($file['tmp_name'] ?? '');
        $originalName = basename((string)($file['name'] ?? ''));
        if ($tmpPath === '' || $originalName === '' || !is_file($tmpPath) || !is_readable($tmpPath)) {
            throw new \RuntimeException('Choose a valid image file to upload.');
        }

        $size = filesize($tmpPath);
        if ($size === false || $size < 1) {
            throw new \RuntimeException('The image file is empty or unreadable.');
        }
        if ($size > 5242880) {
            throw new \RuntimeException('The image must be no larger than 5 MB.');
        }

        $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        $mimeType = (new \finfo(FILEINFO_MIME_TYPE))->file($tmpPath);
        $allowedImageMimes = [
            'image/jpeg',
            'image/png',
            'image/webp',
            'image/avif',
            'image/heif',
            'image/heic',
        ];
        $validMimeTypes = [
            'jpg' => $allowedImageMimes,
            'jpeg' => $allowedImageMimes,
            'png' => $allowedImageMimes,
            'webp' => $allowedImageMimes,
            'avif' => array_merge($allowedImageMimes, ['application/octet-stream']),
        ];
        if (!isset($validMimeTypes[$extension]) || !in_array($mimeType, $validMimeTypes[$extension], true)) {
            throw new \RuntimeException('Images must be JPG, PNG, WEBP, or AVIF files.');
        }
        if (!self::isConfigured()) {
            throw new \RuntimeException(
                'Cloudinary is not configured. Set CLOUDINARY_URL or CLOUDINARY_* credentials in .env; images are not saved locally.'
            );
        }

        $upload = self::uploadFile($tmpPath, $originalName, 'invento/' . trim($folder, '/'));
        if (empty($upload['secure_url'])) {
            throw new \RuntimeException('The image could not be uploaded to Cloudinary; it was not saved locally.');
        }

        return (string)$upload['secure_url'];
    }

    /**
     * Resolve any image or document path into an absolute browser-ready URL.
     * - Returns Cloudinary URLs (http:// or https://) untouched.
     * - Converts local paths ('storage/uploads/...') into full application URLs via Controller::url().
     * - Returns default fallback if empty.
     *
     * @param string|null $path Stored path or Cloudinary URL
     * @param string $default Fallback URL if path is empty
     * @return string
     */
    public static function url(?string $path, string $default = ''): string {
        $trimmed = trim((string)$path);
        if ($trimmed === '') {
            return $default;
        }

        // Already a full Cloudinary or external URL
        if (preg_match('#^https?://#i', $trimmed)) {
            return $trimmed;
        }

        // Local storage path
        $cleanPath = '/' . ltrim($trimmed, '/');
        return Controller::url($cleanPath);
    }

    /**
     * Check if a given path is hosted on Cloudinary
     */
    public static function isCloudinaryUrl(?string $path): bool {
        $trimmed = trim((string)$path);
        return preg_match('#^https?://#i', $trimmed) === 1 && str_contains($trimmed, 'cloudinary.com');
    }
}
