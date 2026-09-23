<?php

// D:\laragon\www\1-sachicrawler\s3_stream.php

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

$publicNewDir = rtrim(__DIR__, '/\\') . '/public_new';

if (!is_dir($publicNewDir)) {
    sendStreamLog("Lỗi: Thư mục public_new không tồn tại: {$publicNewDir}", "error");
    exit;
}

// Quét toàn bộ file trong các thư mục uploads, mediums, thumbs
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

$allFiles = getFileList($publicNewDir);

if (empty($allFiles)) {
    sendStreamLog("Không tìm thấy file nào trong thư mục public_new!", "error");
    exit;
}

sendStreamLog("Khởi tạo kết nối S3 & Quét file local...", "info");
sendStreamLog("Mã dự án (AWS_ROOT): {$projectCode}", "info");
sendStreamLog("Tìm thấy tổng cộng: " . count($allFiles) . " file cần upload.", "info");

try {
    $s3Client = new S3Client([
        'version'     => 'latest',
        'region'      => $s3Config['region'],
        'endpoint'    => $s3Config['endpoint'],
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

// Chuẩn bị danh sách Task upload
$allUploadTasks = [];
foreach ($allFiles as $filePath) {
    // Lấy relative path ngắn gọn (vd: uploads/2026/09/abc.webp)
    $relPath = ltrim(str_replace('\\', '/', substr($filePath, strlen($publicNewDir))), '/');
    
    $allUploadTasks[] = [
        'path' => $filePath,
        'rel'  => $relPath
    ];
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
            'ContentType' => 'image/webp',
        ]);
    }
};

$completed = 0;

$pool = new CommandPool($s3Client, $commands(), [
    'concurrency' => $concurrency,
    'fulfilled'   => function ($result, $iteratorIndex) use (&$completed, &$successCount, $total, $s3Config, $allUploadTasks, $projectCode) {
        $completed++;
        $successCount++;
        
        $task = $allUploadTasks[$iteratorIndex];
        $s3Key = $projectCode . '/' . $task['rel'];
        $fileUrl = rtrim($s3Config['base_url'], '/') . '/' . $s3Key;

        sendStreamLog("[{$completed}/{$total}] Thành công: {$s3Key}", "success", ['_url' => $fileUrl]);
    },
    'rejected'    => function ($reason, $iteratorIndex) use (&$completed, &$failCount, $total, $allUploadTasks, $projectCode) {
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