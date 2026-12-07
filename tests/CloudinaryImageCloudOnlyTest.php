<?php
require_once __DIR__ . '/../app/core/Autoloader.php';

$credentialKeys = [
    'CLOUDINARY_URL',
    'CLOUDINARY_CLOUD_NAME',
    'CLOUDINARY_API_KEY',
    'CLOUDINARY_API_SECRET',
    'CLOUDINARY_UPLOAD_PRESET',
];
$previousValues = [];
foreach ($credentialKeys as $key) {
    $previousValues[$key] = getenv($key);
    putenv($key . '=');
}

$sourcePath = false;
$uploadDirectory = dirname(__DIR__) . '/storage/uploads/purchase-damage';
$directoryExisted = is_dir($uploadDirectory);
$beforeEntries = $directoryExisted
    ? array_values(array_diff(scandir($uploadDirectory) ?: [], ['.', '..']))
    : [];

try {
    $sourcePath = tempnam(sys_get_temp_dir(), 'cloudinary-cloud-only-');
    $png = base64_decode(
        'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAAAAAA6fptVAAAACklEQVR4nGNgAAAAAgABSK+kcQAAAABJRU5ErkJggg==',
        true
    );
    if ($sourcePath === false || $png === false || file_put_contents($sourcePath, $png) === false) {
        throw new RuntimeException('Could not create the Cloudinary-only test image.');
    }

    $failedAsExpected = false;
    try {
        \App\Services\CloudinaryService::uploadImageToCloudinary([
            'tmp_name' => $sourcePath,
            'name' => 'damage.png',
            'error' => UPLOAD_ERR_OK,
            'size' => strlen($png),
        ], 'purchase-damage');
    } catch (RuntimeException $e) {
        $failedAsExpected = str_contains($e->getMessage(), 'Cloudinary is not configured');
    }

    $afterEntries = is_dir($uploadDirectory)
        ? array_values(array_diff(scandir($uploadDirectory) ?: [], ['.', '..']))
        : [];
    sort($beforeEntries);
    sort($afterEntries);
    if (!$failedAsExpected || $directoryExisted !== is_dir($uploadDirectory) || $beforeEntries !== $afterEntries) {
        throw new RuntimeException('An image was saved locally or the missing-Cloudinary error was not surfaced.');
    }

    echo "[PASS] Damage images require Cloudinary and are never saved locally.\n";
} finally {
    if ($sourcePath !== false && is_file($sourcePath)) {
        unlink($sourcePath);
    }
    foreach ($previousValues as $key => $value) {
        if ($value === false) {
            putenv($key);
        } else {
            putenv($key . '=' . $value);
        }
    }
}
