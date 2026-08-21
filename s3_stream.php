<?php

require __DIR__ . '/vendor/autoload.php';

use Aws\S3\S3Client;
use Aws\Exception\AwsException;
use Aws\CommandPool;

header('Content-Type: text/event-stream');
header('Cache-Control: no-cache');
header('X-Accel-Buffering: no');

function sendStreamLog($message, $type = 'info', $data = null) {
    echo "data: " . json_encode([
        'message' => $message,
        'type'    => $type,
        'data'    => $data
    ], JSON_UNESCAPED_UNICODE) . "\n\n";
    if (ob_get_level() > 0) ob_flush();
    flush();
}

$s3Config = require __DIR__ . '/config.php';
$projectCode = trim($_POST['project_code'] ?? '0-demo');

if (empty($projectCode)) {
    sendStreamLog("Lỗi: Mã dự án (Project Code) không được để trống!", "error");
    exit;
}

$uploadsBaseDir = rtrim(__DIR__, '/\\') . '/public_new/uploads';

if (!is_dir($uploadsBaseDir)) {
    sendStreamLog("Lỗi: Thư mục uploads không tồn tại: {$uploadsBaseDir}", "error");
    exit;
}

function getFileList($dir) {
    if (!is_dir($dir)) return [];
    $files = [];
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST
    );
    foreach ($iterator as $file) {
        if ($file->isFile()) {
            $files[] = $file->getPathname();
        }
    }
    return $files;
}

$uploadFiles = getFileList($uploadsBaseDir);

if (empty($uploadFiles)) {
    sendStreamLog("Không tìm thấy file nào trong thư mục uploads: {$uploadsBaseDir}", "error");
    exit;
}

sendStreamLog("Khởi tạo kết nối S3 & Quét thư mục local...", "info");
sendStreamLog("Mã dự án (AWS_ROOT): {$projectCode}", "info");
sendStreamLog("Tìm thấy tổng cộng: " . count($uploadFiles) . " file cần xử lý.", "info");

try {
    $s3Client = new S3Client([
        'version' => 'latest',
        'region'  => $s3Config['region'],
        'endpoint' => $s3Config['endpoint'],
        'use_path_style_endpoint' => true,
        'credentials' => [
            'key'    => $s3Config['access_key'],
            'secret' => $s3Config['secret_key'],
        ],
    ]);
} catch (Exception $e) {
    sendStreamLog("Lỗi khởi tạo S3 Client: " . $e->getMessage(), "error");
    exit;
}

function processImageVariants(string $uploadPath): array {
    $relPath = ltrim(str_replace('\\', '/', substr($uploadPath, strlen(rtrim(__DIR__, '/\\') . '/public_new/uploads'))), '/');
    $mediumPath = rtrim(__DIR__, '/\\') . '/public_new/mediums/' . $relPath;
    $thumbPath  = rtrim(__DIR__, '/\\') . '/public_new/thumbs/' . $relPath;

    $mediumDir = dirname($mediumPath);
    $thumbDir  = dirname($thumbPath);

    if (!is_dir($mediumDir)) mkdir($mediumDir, 0777, true);
    if (!is_dir($thumbDir))  mkdir($thumbDir, 0777, true);

    $fileContent = file_get_contents($uploadPath);
    $sourceImg = @imagecreatefromstring($fileContent);

    if ($sourceImg !== false) {
        imagepalettetotruecolor($sourceImg);

        resizeAndSaveWebp($sourceImg, $uploadPath, 1600, 1600, 85);
        resizeAndSaveWebp($sourceImg, $mediumPath, 800, 800, 80);
        resizeAndSaveWebp($sourceImg, $thumbPath, 400, 400, 75);

        imagedestroy($sourceImg);
    } else {
        @copy($uploadPath, $mediumPath);
        @copy($uploadPath, $thumbPath);
    }

    return [
        'uploads' => ['path' => $uploadPath, 'rel' => 'uploads/' . $relPath],
        'mediums' => ['path' => $mediumPath, 'rel' => 'mediums/' . $relPath],
        'thumbs'  => ['path' => $thumbPath,  'rel' => 'thumbs/' . $relPath],
    ];
}

function resizeAndSaveWebp($sourceImg, string $targetPath, int $maxW, int $maxH, int $quality): void {
    $origW = imagesx($sourceImg);
    $origH = imagesy($sourceImg);

    if ($origW <= $maxW && $origH <= $maxH) {
        imagewebp($sourceImg, $targetPath, $quality);
        return;
    }

    $ratio = min($maxW / $origW, $maxH / $origH);
    $newW = (int)round($origW * $ratio);
    $newH = (int)round($origH * $ratio);

    $resizedImg = imagecreatetruecolor($newW, $newH);
    imagealphablending($resizedImg, false);
    imagesavealpha($resizedImg, true);

    imagecopyresampled($resizedImg, $sourceImg, 0, 0, 0, 0, $newW, $newH, $origW, $origH);
    imagewebp($resizedImg, $targetPath, $quality);
    imagedestroy($resizedImg);
}

$allUploadTasks = [];
sendStreamLog("--- Đang xử lý Convert & Resize ảnh (uploads, mediums, thumbs) ---", "info");

foreach ($uploadFiles as $uploadFile) {
    $variants = processImageVariants($uploadFile);
    foreach ($variants as $v) {
        $allUploadTasks[] = $v;
    }
}

$successCount = 0;
$failCount = 0;
$total = count($allUploadTasks);
$concurrency = (int)($s3Config['concurrency'] ?? 10);

sendStreamLog("--- Bắt đầu Upload song song ({$concurrency} luồng) lên S3 ---", "info");

$commands = function () use ($allUploadTasks, $s3Client, $s3Config, $projectCode) {
    foreach ($allUploadTasks as $task) {
        $s3Key = $projectCode . '/' . $task['rel'];

        yield $s3Client->getCommand('PutObject', [
            'Bucket'      => $s3Config['bucket'],
            'Key'         => $s3Key,
            'SourceFile'  => $task['path'],
            'ACL'         => 'public-read',
            'ContentType' => mime_content_type($task['path']) ?: 'image/webp',
        ]);
    }
};

$completed = 0;

$pool = new CommandPool($s3Client, $commands(), [
    'concurrency' => $concurrency,
    'fulfilled' => function ($result, $iteratorIndex) use (&$completed, &$successCount, $total, $s3Config, $allUploadTasks, $projectCode) {
        $completed++;
        $successCount++;
        
        $task = $allUploadTasks[$iteratorIndex];
        $s3Key = $projectCode . '/' . $task['rel'];
        $fileUrl = rtrim($s3Config['base_url'], '/') . '/' . $s3Key;

        sendStreamLog("[{$completed}/{$total}] Thành công: {$s3Key}", "success", ['_url' => $fileUrl]);
    },
    'rejected' => function ($reason, $iteratorIndex) use (&$completed, &$failCount, $total, $allUploadTasks, $projectCode) {
        $completed++;
        $failCount++;

        $task = $allUploadTasks[$iteratorIndex] ?? [];
        $s3Key = isset($task['rel']) ? ($projectCode . '/' . $task['rel']) : 'Unknown';

        sendStreamLog("[{$completed}/{$total}] LỖI: {$s3Key} - " . $reason->getMessage(), "error");
    },
]);

$promise = $pool->promise();
$promise->wait();

sendStreamLog("=== HOÀN THÀNH TIẾN TRÌNH UPLOAD S3 ({$concurrency} LUỒNG) ===", "success");
sendStreamLog("Thành công: {$successCount} file | Thất bại: {$failCount} file", $failCount > 0 ? "error" : "success");