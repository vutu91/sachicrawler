<?php

set_time_limit(0);
ignore_user_abort(true);

if (function_exists('apache_setenv')) {
    @apache_setenv('no-gzip', '1');
}
@ini_set('zlib.output_compression', '0');
@ini_set('implicit_flush', '1');

header('Content-Type: text/event-stream');
header('Cache-Control: no-cache, no-store, must-revalidate');
header('Connection: keep-alive');
header('X-Accel-Buffering: no');

while (ob_get_level() > 0) {
    ob_end_clean();
}

echo ":" . str_repeat(" ", 4096) . "\n\n";
@flush();

function sendLog(string $message, string $type = 'info', ?array $data = null): void {
    echo "data: " . json_encode(['message' => $message, 'type' => $type, 'data' => $data], JSON_UNESCAPED_UNICODE) . "\n\n";
    if (ob_get_level() > 0) {
        @ob_flush();
    }
    @flush();
}

set_error_handler(function ($severity, $message, $file, $line) {
    if (!(error_reporting() & $severity)) {
        return;
    }
    sendLog("PHP Warning/Notice: {$message} tại {$file}:{$line}", "error");
});

set_exception_handler(function (\Throwable $e) {
    sendLog("Ngoại lệ chưa bắt (Exception): " . $e->getMessage() . " tại " . $e->getFile() . ":" . $e->getLine(), "error");
    exit;
});

register_shutdown_function(function () {
    $error = error_get_last();
    if ($error !== null && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR])) {
        sendLog("PHP Fatal Error: {$error['message']} tại {$error['file']}:{$error['line']}", "error");
    }
});

require_once __DIR__ . '/vendor/autoload.php';

use GuzzleHttp\Client;
use GuzzleHttp\Pool;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Exception\RequestException;
use Symfony\Component\DomCrawler\Crawler;

function parseFormattedDate(?string $rawDate): string {
    if (empty($rawDate)) {
        return date('Y-m-d H:i:s');
    }

    if (preg_match('/(\d{1,2})[\/\-\.](\d{1,2})[\/\-\.](\d{4})(?:\s+(\d{1,2}):(\d{1,2})(?::(\d{1,2}))?)?/', $rawDate, $m)) {
        $day = str_pad($m[1], 2, '0', STR_PAD_LEFT);
        $month = str_pad($m[2], 2, '0', STR_PAD_LEFT);
        $year = $m[3];
        $hour = isset($m[4]) ? str_pad($m[4], 2, '0', STR_PAD_LEFT) : '00';
        $min = isset($m[5]) ? str_pad($m[5], 2, '0', STR_PAD_LEFT) : '00';
        $sec = isset($m[6]) ? str_pad($m[6], 2, '0', STR_PAD_LEFT) : '00';

        return "{$year}-{$month}-{$day} {$hour}:{$min}:{$sec}";
    }

    if (preg_match('/(\d{4})[\/\-\.](\d{1,2})[\/\-\.](\d{1,2})(?:\s+(\d{1,2}):(\d{1,2})(?::(\d{1,2}))?)?/', $rawDate, $m)) {
        $year = $m[1];
        $month = str_pad($m[2], 2, '0', STR_PAD_LEFT);
        $day = str_pad($m[3], 2, '0', STR_PAD_LEFT);
        $hour = isset($m[4]) ? str_pad($m[4], 2, '0', STR_PAD_LEFT) : '00';
        $min = isset($m[5]) ? str_pad($m[5], 2, '0', STR_PAD_LEFT) : '00';
        $sec = isset($m[6]) ? str_pad($m[6], 2, '0', STR_PAD_LEFT) : '00';

        return "{$year}-{$month}-{$day} {$hour}:{$min}:{$sec}";
    }

    $timestamp = strtotime($rawDate);
    if ($timestamp !== false) {
        return date('Y-m-d H:i:s', $timestamp);
    }

    return date('Y-m-d H:i:s');
}

function createSlug(string $str): string {
    $str = strip_tags($str);
    $str = html_entity_decode($str, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $str = preg_replace('/leave\s+a\s+comment/i', '', $str);
    $str = trim(mb_strtolower($str, 'UTF-8'));
    $unicode = [
        'a' => 'á|à|ả|ã|ạ|ă|ắ|ằ|ẳ|ẵ|ặ|â|ấ|ầ|ẩ|ẫ|ậ',
        'd' => 'đ',
        'e' => 'é|è|ẻ|ẽ|ẹ|ê|ế|ề|ể|ễ|ệ',
        'i' => 'í|ì|ỉ|ĩ|ị',
        'o' => 'ó|ò|ỏ|õ|ọ|ô|ố|ồ|ổ|ỗ|ộ|ơ|ớ|ờ|ở|ỡ|ợ',
        'u' => 'ú|ù|ủ|ũ|ụ|ư|ứ|ừ|ử|ữ|ự',
        'y' => 'ý|ỳ|ỷ|ỹ|ỵ'
    ];
    foreach ($unicode as $nonInput => $input) {
        $str = preg_replace("/($input)/i", $nonInput, $str);
    }
    $str = preg_replace('/[^a-z0-9\s-]/', '', $str);
    $str = preg_replace('/[\s-]+/', '-', $str);
    return trim($str, '-');
}

function generateRandomString(int $length = 15): string {
    $characters = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
    $randomString = '';
    for ($i = 0; $i < $length; $i++) {
        $randomString .= $characters[random_int(0, strlen($characters) - 1)];
    }
    return $randomString;
}

$appConfig = file_exists(__DIR__ . '/config.php') ? require __DIR__ . '/config.php' : [];
$storageDir = __DIR__ . '/storage';
if (!is_dir($storageDir)) {
    mkdir($storageDir, 0777, true);
}

$configsDir = $storageDir . '/configs';
if (!is_dir($configsDir)) {
    mkdir($configsDir, 0777, true);
}

$action = $_GET['action'] ?? '';

if ($action === 'get_configs') {
    header('Content-Type: application/json');
    $files = glob($configsDir . '/*.json');
    $projects = array_map(fn($f) => pathinfo($f, PATHINFO_FILENAME), $files);
    echo json_encode(['success' => true, 'projects' => $projects]);
    exit;
}

if ($action === 'load_config') {
    header('Content-Type: application/json');
    $targetCode = trim($_GET['code'] ?? '');
    $configFile = $configsDir . '/' . $targetCode . '.json';
    if (!empty($targetCode) && file_exists($configFile)) {
        echo file_get_contents($configFile);
    } else {
        echo json_encode(['success' => false, 'message' => 'Cấu hình không tồn tại']);
    }
    exit;
}

$rawConfigJson = $_POST['json_config'] ?? '';
$cfg = json_decode($rawConfigJson, true);

if (in_array($action, ['list_links', 'crawl_test', 'crawl_all']) && empty($cfg)) {
    sendLog("Lỗi: Dữ liệu JSON cấu hình không hợp lệ hoặc bị rỗng! Raw nhận được: " . substr($rawConfigJson, 0, 100), "error");
    exit;
}

$projectCode = trim($cfg['project_code'] ?? '0-demo');
if (empty($projectCode)) $projectCode = '0-demo';

$mode = $cfg['mode'] ?? 'mode2';

if (in_array($action, ['list_links', 'crawl_test', 'crawl_all'])) {
    $cfg['updated_at'] = date('Y-m-d H:i:s');
    file_put_contents($configsDir . '/' . $projectCode . '.json', json_encode($cfg, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
}

$yearDir = date('Y');
$monthDir = date('m');

$uploadFullDir = __DIR__ . '/public_new/uploads/' . $yearDir . '/' . $monthDir . '/';
$mediumFullDir = __DIR__ . '/public_new/mediums/' . $yearDir . '/' . $monthDir . '/';
$thumbFullDir  = __DIR__ . '/public_new/thumbs/' . $yearDir . '/' . $monthDir . '/';

if (!is_dir($uploadFullDir)) mkdir($uploadFullDir, 0777, true);
if (!is_dir($mediumFullDir)) mkdir($mediumFullDir, 0777, true);
if (!is_dir($thumbFullDir))  mkdir($thumbFullDir, 0777, true);

$client = new Client([
    'timeout' => 25.0,
    'connect_timeout' => 10.0,
    'headers' => [
        'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36',
        'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,image/avif,image/webp,*/*;q=0.8',
        'Accept-Language' => 'vi,en-US;q=0.9,en;q=0.8'
    ],
    'verify' => false
]);

if ($action === 'list_links') {
    $foundLinks = [];

    if ($mode === 'mode1') {
        $category = trim((string)($cfg['manual_links']['category'] ?? '1'));
        $rawLinks = $cfg['manual_links']['urls'] ?? [];
        if (is_string($rawLinks)) {
            $rawLinks = explode("\n", $rawLinks);
        }
        foreach ($rawLinks as $link) {
            $link = trim($link);
            if (filter_var($link, FILTER_VALIDATE_URL)) {
                $foundLinks[] = [
                    'url' => $link,
                    'categories' => [$category],
                    'list_thumb' => null,
                    'list_date' => null,
                    'list_summary' => null
                ];
            }
        }
        sendLog("Đã ghi nhận " . count($foundLinks) . " link từ danh sách nhập tay.", "success");
    } else {
        $catGroups = $cfg['categories'] ?? [];

        foreach ($catGroups as $k => $cGroup) {
            $category = trim((string)($cGroup['category'] ?? '1'));
            $mainUrl = trim($cGroup['main_url'] ?? '');
            $pagePattern = trim($cGroup['page_pattern'] ?? '');
            $articlePattern = trim($cGroup['article_pattern'] ?? '');
            $listBoxSel = trim($cGroup['list_box_selector'] ?? '');
            $listThumbSel = trim($cGroup['list_thumb_selector'] ?? '');
            $listDateSel = trim($cGroup['list_date_selector'] ?? '');
            $listSummarySel = trim($cGroup['list_summary_selector'] ?? '');

            if (empty($mainUrl) || empty($articlePattern)) continue;
            if (!filter_var($mainUrl, FILTER_VALIDATE_URL)) continue;

            $articleRegex = '#^' . str_replace('\*', '.*', preg_quote($articlePattern, '#')) . '$#i';
            $pageRegex = !empty($pagePattern) ? '#^' . str_replace('\*', '.*', preg_quote($pagePattern, '#')) . '$#i' : null;

            sendLog("--- Đang quét Bộ danh mục #" . ($k + 1) . " [Category #{$category}]: {$mainUrl} ---");

            $categoryLinks = [];
            $scannedPages = [];
            $pagesToScanQueue = [$mainUrl];

            while (!empty($pagesToScanQueue)) {
                $pageUrl = array_shift($pagesToScanQueue);
                $pageUrl = trim($pageUrl);

                if (in_array($pageUrl, $scannedPages)) continue;
                $scannedPages[] = $pageUrl;

                if (!filter_var($pageUrl, FILTER_VALIDATE_URL)) continue;

                sendLog("Đang quét trang: {$pageUrl}");
                $pageFoundCount = 0;

                try {
                    $response = $client->get($pageUrl);
                    $html = (string) $response->getBody();
                    $crawler = new Crawler($html, $pageUrl);

                    if ($pageRegex) {
                        $crawler->filter('a')->each(function (Crawler $node) use (&$pagesToScanQueue, $scannedPages, $pageRegex, $pageUrl) {
                            $href = $node->attr('href');
                            if (!$href) return;

                            $href = makeAbsoluteUrl($href, $pageUrl);

                            if (preg_match($pageRegex, $href)) {
                                if (!in_array($href, $scannedPages) && !in_array($href, $pagesToScanQueue)) {
                                    $pagesToScanQueue[] = $href;
                                }
                            }
                        });
                    }

                    if (!empty($listBoxSel) && $crawler->filter($listBoxSel)->count() > 0) {
                        $boxNodes = $crawler->filter($listBoxSel);
                        $articleNodes = $boxNodes;
                    } else {
                        $articleNodes = $crawler->filter('.main_list_news ul li, article, .item, .post');
                    }

                    $articleNodes->each(function (Crawler $contentNode) use (&$foundLinks, &$categoryLinks, &$pageFoundCount, $articleRegex, $category, $listThumbSel, $listDateSel, $listSummarySel, $pageUrl) {
                        $linkNode = $contentNode->filter('a[href]');
                        if ($linkNode->count() === 0) return;

                        $titleLink = $contentNode->filter('h1 a, h2 a, h3 a, .panel_txt a, .title a');
                        $href = ($titleLink->count() > 0) ? $titleLink->first()->attr('href') : $linkNode->first()->attr('href');

                        if (!$href) return;

                        if (strpos($href, 'http') !== 0) {
                            $href = parse_url($pageUrl, PHP_URL_SCHEME) . '://' . parse_url($pageUrl, PHP_URL_HOST) . '/' . ltrim($href, '/');
                        }

                        if (preg_match($articleRegex, $href)) {
                            if (!in_array($href, $categoryLinks)) {
                                $categoryLinks[] = $href;
                                $pageFoundCount++;

                                $extractedThumb = null;
                                $extractedDate = null;
                                $extractedSummary = null;

                                if (!empty($listSummarySel)) {
                                    $summaryNode = $contentNode->filter($listSummarySel);
                                    if ($summaryNode->count() > 0) {
                                        $extractedSummary = trim($summaryNode->first()->text());
                                    }
                                }

                                if (!empty($listDateSel)) {
                                    $dateNode = $contentNode->filter($listDateSel);
                                    if ($dateNode->count() > 0) {
                                        $extractedDate = trim($dateNode->first()->text());
                                    }
                                }

                                if (!empty($listThumbSel)) {
                                    $thumbNode = $contentNode->filter($listThumbSel);
                                    if ($thumbNode->count() > 0) {
                                        $rawSrc = $thumbNode->first()->attr('src')
                                               ?? $thumbNode->first()->attr('data-src')
                                               ?? $thumbNode->first()->attr('data-original');
                                        if (!empty($rawSrc)) {
                                            $extractedThumb = makeAbsoluteUrl($rawSrc, $pageUrl);
                                        }
                                    }
                                }

                                $existingIndex = -1;
                                foreach ($foundLinks as $idx => $item) {
                                    if ($item['url'] === $href) {
                                        $existingIndex = $idx;
                                        break;
                                    }
                                }

                                if ($existingIndex !== -1) {
                                    if (!in_array($category, $foundLinks[$existingIndex]['categories'])) {
                                        $foundLinks[$existingIndex]['categories'][] = $category;
                                    }
                                } else {
                                    $foundLinks[] = [
                                        'url' => $href,
                                        'categories' => [$category],
                                        'list_thumb' => $extractedThumb,
                                        'list_date' => $extractedDate,
                                        'list_summary' => $extractedSummary
                                    ];
                                }
                            }
                        }
                    });

                    sendLog("  -> Bóc tách được {$pageFoundCount} bài viết mới. (Còn: " . count($pagesToScanQueue) . " trang phân trang)", "info");

                } catch (\Exception $e) {
                    sendLog("Không thể truy cập trang {$pageUrl}: " . $e->getMessage(), "error");
                }
            }

            sendLog("=> Tổng cộng Bộ danh mục #" . ($k + 1) . " quét được: " . count($categoryLinks) . " link bài viết.", "success");
        }

        sendLog("Hoàn tất quét! Tổng số bài viết độc nhất phát hiện: " . count($foundLinks) . " link.", "success");
    }

    file_put_contents($storageDir . '/links.json', json_encode($foundLinks, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    sendLog("Đã lưu danh sách link vào storage/links.json", "info", ['count' => count($foundLinks), 'links' => $foundLinks]);
    exit;
}

if ($action === 'crawl_test' || $action === 'crawl_all') {
    $linksFile = $storageDir . '/links.json';
    if (!file_exists($linksFile)) {
        sendLog("LỖI: Chưa có file storage/links.json! Bạn phải bấm nút [1. Liệt kê link] trước khi chạy bước cào.", "error");
        exit;
    }

    sendLog("Đang tiến hành dọn dẹp thư mục ảnh cũ...", "info");
    try {
        cleanMediaDirectories($uploadFullDir, $mediumFullDir, $thumbFullDir);
        sendLog("Đã dọn dẹp các thư mục media cũ trong public_new thành công.", "info");
    } catch (\Throwable $e) {
        sendLog("Cảnh báo khi dọn dẹp media: " . $e->getMessage(), "error");
    }

    $fileContent = file_get_contents($linksFile);
    $linksData = json_decode($fileContent, true);

    if (!is_array($linksData) || empty($linksData)) {
        sendLog("LỖI: storage/links.json rỗng hoặc sai cú pháp JSON! Hãy chạy lại [1. Liệt kê link].", "error");
        exit;
    }

    if ($action === 'crawl_test') {
        $linksData = array_slice($linksData, 0, 5);
        $outputFile = $storageDir . '/test_results.json';
        sendLog("Bắt đầu cào thử nghiệm " . count($linksData) . " trang...", "info");
    } else {
        $outputFile = $storageDir . '/full_results.json';
        sendLog("Bắt đầu cào toàn bộ " . count($linksData) . " trang...", "info");
    }

    $fields = [];
    $isNewSchema = false;

    foreach (($cfg['fields'] ?? []) as $f) {
        $kName = trim($f['key'] ?? '');
        $sVal = trim($f['selector'] ?? '');
        $eVal = trim($f['exclude'] ?? '');
        if (!empty($kName) && !empty($sVal)) {
            $fields[$kName] = [
                'selector' => $sVal,
                'exclude'  => $eVal
            ];
            if ($kName === 'content') {
                $isNewSchema = true;
            }
        }
    }

    $results = [];
    $isAsyncCrawl = !empty($appConfig['crawl_async']);
    $crawlConcurrency = (int)($appConfig['crawl_concurrency'] ?? 5);

    $fetchWithRetry = function (Client $client, string $url, int $maxRetries = 3) {
        $attempt = 0;
        while ($attempt < $maxRetries) {
            try {
                return $client->get($url);
            } catch (\GuzzleHttp\Exception\ConnectException $e) {
                $attempt++;
                if ($attempt >= $maxRetries) {
                    throw $e;
                }
                usleep(1000000 * $attempt); // Nghỉ 1s, 2s rồi thử lại
            } catch (\Throwable $e) {
                throw $e;
            }
        }
    };

    $processSinglePage = function(string $html, array $item) use ($fields, $client, $uploadFullDir, $projectCode, $yearDir, $monthDir): ?array {
        $url = $item['url'];
        $categoriesList = $item['categories'] ?? [1];
        $listThumb = $item['list_thumb'] ?? null;
        $listDate = $item['list_date'] ?? null;
        $listSummary = $item['list_summary'] ?? null;

        $crawler = new Crawler($html);
        $itemData = [
            '_url' => $url,
            'categories' => $categoriesList
        ];

        foreach ($fields as $key => $config) {
            try {
                $selector = $config['selector'];
                $excludeSel = $config['exclude'];

                $node = $crawler->filter($selector);
                if ($node->count() > 0) {
                    $tagName = strtolower($node->nodeName());

                    if ($tagName === 'meta') {
                        $itemData[$key] = trim($node->attr('content') ?? '');
                    } elseif ($tagName === 'img' || ($tagName === 'input' && $node->attr('type') === 'image')) {
                        $itemData[$key] = trim($node->attr('src') ?? '');
                    } elseif ($tagName === 'a') {
                        $itemData[$key] = trim($node->attr('href') ?? '');
                    } else {
                        if (!empty($excludeSel)) {
                            $nodeHtml = $node->html();
                            $subDom = new \DOMDocument('1.0', 'UTF-8');
                            libxml_use_internal_errors(true);
                            $subDom->loadHTML(
                                '<?xml encoding="utf-8"?>' .
                                '<head><meta http-equiv="Content-Type" content="text/html; charset=utf-8"></head>' .
                                '<body><div>' . $nodeHtml . '</div></body>',
                                LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
                            );
                            libxml_clear_errors();

                            $subCrawler = new Crawler($subDom);
                            $exParts = array_map('trim', explode(',', $excludeSel));

                            foreach ($exParts as $exCss) {
                                if (!empty($exCss)) {
                                    try {
                                        $subCrawler->filter($exCss)->each(function (Crawler $exNode) {
                                            foreach ($exNode as $n) {
                                                if ($n->parentNode) {
                                                    $n->parentNode->removeChild($n);
                                                }
                                            }
                                        });
                                    } catch (\Exception $e) {}
                                }
                            }

                            $wrapper = $subDom->getElementsByTagName('div')->item(0);
                            $cleanInnerHtml = '';
                            if ($wrapper) {
                                foreach ($wrapper->childNodes as $child) {
                                    $cleanInnerHtml .= $subDom->saveHTML($child);
                                }
                            } else {
                                $cleanInnerHtml = $subDom->saveHTML();
                            }

                            $itemData[$key] = trim($cleanInnerHtml);
                        } else {
                            $innerHtml = trim($node->html());
                            if (in_array($tagName, ['h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'span', 'time', 'small', 'b', 'strong', 'i']) 
                                && strip_tags($innerHtml) === $innerHtml) {
                                $itemData[$key] = trim($node->text());
                            } else {
                                $itemData[$key] = $innerHtml;
                            }
                        }
                    }
                } else {
                    $itemData[$key] = null;
                }
            } catch (\Exception $e) {
                $itemData[$key] = null;
            }
        }

        $rawTitle = $itemData['title'] ?? '';
        $extractedTitle = trim(preg_replace('/\s+/', ' ', strip_tags($rawTitle)));
        $extractedTitle = trim(preg_replace('/leave\s+a\s+comment/i', '', $extractedTitle));

        if (empty($extractedTitle)) {
            return null;
        }

        $itemData['title'] = $extractedTitle;

        $rawDateVal = $itemData['created_at'] ?? $listDate;
        $itemData['created_at'] = parseFormattedDate($rawDateVal);

        if (array_key_exists('summary', $itemData) && empty($itemData['summary']) && !empty($listSummary)) {
            $itemData['summary'] = $listSummary;
        } elseif (!isset($itemData['summary']) && !empty($listSummary)) {
            //$itemData['summary'] = $listSummary;
        }

        $mainImgUrl = null;
        $thumbImgUrl = null;

        if (!empty($itemData['image[main]'])) {
            $mainImgUrl = $itemData['image[main]'];
            unset($itemData['image[main]']);
        }
        if (!empty($itemData['image[thumb]'])) {
            $thumbImgUrl = $itemData['image[thumb]'];
            unset($itemData['image[thumb]']);
        }

        if (!$mainImgUrl && !empty($itemData['og_image'])) {
            $mainImgUrl = $itemData['og_image'];
        }

        foreach ($itemData as $key => $val) {
            if (empty($val) || in_array($key, ['_url', 'categories', 'created_at', 'summary', 'title'])) continue;

            if (in_array($key, ['content', 'desc_full', 'body', 'detail'])) {
                $excludeCss = $fields[$key]['exclude'] ?? '';
                $itemData[$key] = processAndCleanContentHtml($val, $url, $extractedTitle, $client, $uploadFullDir, $projectCode, $yearDir, $monthDir, $excludeCss);
            } else {
                $absImgUrl = makeAbsoluteUrl($val, $url);
                $imgPath = parse_url($absImgUrl, PHP_URL_PATH) ?? '';
                if (filter_var($absImgUrl, FILTER_VALIDATE_URL) && preg_match('/\.(jpg|jpeg|png|gif|webp|svg)/i', $imgPath)) {
                    $savedImgUrl = processAndSaveMultiResImages($absImgUrl, $client, $uploadFullDir, $projectCode, $yearDir, $monthDir);
                    $itemData[$key] = $savedImgUrl;
                    if (!$mainImgUrl) $mainImgUrl = $savedImgUrl;
                }
            }
        }

        if (!$mainImgUrl && !empty($listThumb)) {
            $mainImgUrl = $listThumb;
        }

        if (!$mainImgUrl && !empty($itemData['content'])) {
            $contentCrawler = new Crawler($itemData['content']);
            $firstImgNode = $contentCrawler->filter('img');
            if ($firstImgNode->count() > 0) {
                $firstImgSrc = $firstImgNode->first()->attr('src')
                             ?? $firstImgNode->first()->attr('data-src')
                             ?? $firstImgNode->first()->attr('data-original');
                if (!empty($firstImgSrc)) {
                    $mainImgUrl = $firstImgSrc;
                }
            }
        }

        if ($mainImgUrl) {
            $absMain = makeAbsoluteUrl($mainImgUrl, $url);
            $itemData['_converted_main_image'] = processAndSaveMultiResImages($absMain, $client, $uploadFullDir, $projectCode, $yearDir, $monthDir);
        } else {
            $itemData['_converted_main_image'] = null;
        }

        if ($thumbImgUrl) {
            $absThumb = makeAbsoluteUrl($thumbImgUrl, $url);
            $itemData['_converted_thumb_image'] = processAndSaveMultiResImages($absThumb, $client, $uploadFullDir, $projectCode, $yearDir, $monthDir);
        } else {
            $itemData['_converted_thumb_image'] = $itemData['_converted_main_image'];
        }

        return $itemData;
    };

    if ($isAsyncCrawl && count($linksData) > 1) {
        sendLog("Khởi chạy bóc tách ĐA LUỒNG ({$crawlConcurrency} luồng đồng thời)...", "info");

        $requests = function () use ($linksData) {
            foreach ($linksData as $idx => $item) {
                $url = is_array($item) ? $item['url'] : $item;
                yield $idx => new Request('GET', $url);
            }
        };

        $totalLinks = count($linksData);
        $completedLinks = 0;

        $pool = new Pool($client, $requests(), [
            'concurrency' => $crawlConcurrency,
            'fulfilled' => function (Response $response, $index) use (&$completedLinks, $totalLinks, &$results, $linksData, $processSinglePage) {
                $completedLinks++;
                $rawItem = $linksData[$index];
                $item = is_array($rawItem) ? $rawItem : [
                    'url' => $rawItem,
                    'categories' => [1],
                    'list_thumb' => null,
                    'list_date' => null,
                    'list_summary' => null
                ];

                $html = (string) $response->getBody();
                $itemData = $processSinglePage($html, $item);

                if ($itemData) {
                    $results[] = $itemData;
                    sendLog("({$completedLinks}/{$totalLinks}) -> Bóc tách thành công [{$item['url']}]:", "success", $itemData);
                } else {
                    sendLog("({$completedLinks}/{$totalLinks}) -> Bỏ qua bài viết [{$item['url']}] do Title rỗng!", "error");
                }
            },
            'rejected' => function (\Throwable $reason, $index) use (&$completedLinks, $totalLinks, $linksData) {
                $completedLinks++;
                $rawItem = $linksData[$index];
                $url = is_array($rawItem) ? $rawItem['url'] : $rawItem;
                sendLog("({$completedLinks}/{$totalLinks}) -> Lỗi khi truy cập [{$url}]: " . $reason->getMessage(), "error");
            },
        ]);

        $promise = $pool->promise();
        $promise->wait();
    } else {
        sendLog("Khởi chạy bóc tách TUẦN TỰ...", "info");
        foreach ($linksData as $index => $item) {
            $rawItem = $item;
            $item = is_array($rawItem) ? $rawItem : [
                'url' => $rawItem,
                'categories' => [1],
                'list_thumb' => null,
                'list_date' => null,
                'list_summary' => null
            ];
            $url = $item['url'];
            $categoriesList = $item['categories'];

            $step = $index + 1;
            $catsStr = implode(',', $categoriesList);
            sendLog("({$step}/" . count($linksData) . ") Đang bóc tách [Categories #{$catsStr}]: {$url}");

            try {
                $response = $fetchWithRetry($client, $url, 3);
                $html = (string) $response->getBody();
                $itemData = $processSinglePage($html, $item);

                if ($itemData) {
                    $results[] = $itemData;
                    sendLog("-> Bóc tách thành công [{$url}]:", "success", $itemData);
                } else {
                    sendLog("-> Bỏ qua bài viết [{$url}] do Title rỗng!", "error");
                }
            } catch (\Throwable $e) {
                sendLog("-> Lỗi ngoại lệ khi truy cập [{$url}]: " . $e->getMessage(), "error");
            }

            usleep(500000);
        }
    }

    $prefix = ($action === 'crawl_test') ? 'test_' : 'full_';
    $sqlFile = $storageDir . '/' . $prefix . 'insert_posts.sql';
    $sqlLines = [];

    $reversedResults = array_reverse($results);

    $createdCategories = [];
    $catSqlLines = [];

    $ensureCategorySql = function($catIdentifier, $createdAt, $isNew) use (&$createdCategories, &$catSqlLines) {
        if (is_numeric($catIdentifier)) {
            return [
                'id_expr' => (string)(int)$catIdentifier,
                'is_dynamic' => false
            ];
        }

        $cleanName = trim($catIdentifier);
        if (empty($cleanName)) {
            $cleanName = 'Chưa phân loại';
        }

        $slug = createSlug($cleanName);
        $varName = '@cat_id_' . md5($cleanName);

        if (!in_array($cleanName, $createdCategories)) {
            $createdCategories[] = $cleanName;
            $escapedName = str_replace("'", "''", $cleanName);

            if ($isNew) {
                $jsonFlags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_QUOT | JSON_HEX_APOS;
                $titleJson = str_replace("'", "''", json_encode(['vi' => $cleanName, 'en' => null], $jsonFlags));
                $catSqlLines[] = "INSERT INTO `categories` (`title`, `is_active`, `created_at`, `updated_at`) VALUES ('{$titleJson}', 1, '{$createdAt}', '{$createdAt}');";
                $catSqlLines[] = "SET {$varName} = LAST_INSERT_ID();";
                $catSqlLines[] = "INSERT INTO `slugs` (`slug`, `lang`, `target_type`, `target_id`, `status`, `created_at`, `updated_at`) VALUES ('{$slug}', 'vi', 'App\\\\Models\\\\Category', {$varName}, 'using', '{$createdAt}', '{$createdAt}');";
            } else {
                $catSqlLines[] = "INSERT INTO `categories` (`title`, `created_at`, `updated_at`) VALUES ('{$escapedName}', '{$createdAt}', '{$createdAt}');";
                $catSqlLines[] = "SET {$varName} = LAST_INSERT_ID();";
            }
        }

        return [
            'id_expr' => $varName,
            'is_dynamic' => true
        ];
    };

    foreach ($reversedResults as $row) {
        $oldUrl = $row['_url'] ?? '';
        $categoriesList = $row['categories'] ?? [1];
        $createdAt = $row['created_at'] ?? date('Y-m-d H:i:s');

        $mainImg = $row['_converted_main_image'] ?? null;
        $thumbImg = $row['_converted_thumb_image'] ?? null;

        unset($row['_url'], $row['categories'], $row['_converted_main_image'], $row['_converted_thumb_image']);

        if (!empty($row) && !empty($row['title'])) {
            $isFlatUrl = false;
            $extractedSlug = '';

            if (!empty($oldUrl)) {
                $cleanUrl = strtok($oldUrl, '?');
                $cleanUrl = strtok($cleanUrl, '#');
                $path = trim(parse_url($cleanUrl, PHP_URL_PATH) ?? '', '/');

                if (!empty($path) && strpos($path, '/') === false) {
                    $isFlatUrl = true;
                    $extractedSlug = preg_replace('/\.(html|htm|php)$/i', '', $path);
                }
            }

            if ($isFlatUrl && !empty($extractedSlug)) {
                $generatedSlug = $extractedSlug;
            } else {
                $generatedSlug = createSlug($row['title']);
            }

            if ($isNewSchema) {
                $cleanTitleStr = strip_tags($row['title']);
                $cleanTitleStr = preg_replace('/leave\s+a\s+comment/i', '', $cleanTitleStr);
                $cleanTitleStr = trim(preg_replace('/\s+/', ' ', $cleanTitleStr));

                $jsonFlags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_QUOT | JSON_HEX_APOS;

                $insertData = [
                    'user_id'    => 1,
                    'title'      => json_encode(['vi' => $cleanTitleStr, 'en' => null], $jsonFlags),
                    'is_active'  => 1,
                    'created_at' => $createdAt,
                    'updated_at' => $createdAt
                ];

                if (isset($row['summary']) && $row['summary'] !== null && trim($row['summary']) !== '') {
                    $insertData['summary'] = json_encode(['vi' => trim($row['summary']), 'en' => null], $jsonFlags);
                }

                if (isset($row['content']) && $row['content'] !== null && trim($row['content']) !== '') {
                    $rawContent = $row['content'];
                    $rawContent = preg_replace('//s', '', $rawContent);
                    $rawContent = preg_replace('/<p>\s*<b><i>Đã Xem:.*?<\/i><\/b><\/p>/is', '', $rawContent);
                    $cleanContent = str_replace(["\r", "\n", "\t"], ' ', $rawContent);
                    $cleanContent = preg_replace('/\s+/', ' ', $cleanContent);

                    $insertData['content'] = json_encode(['vi' => trim($cleanContent), 'en' => null], $jsonFlags);
                }

                if ($mainImg) {
                    $imageArr = [
                        'vi' => ['main' => $mainImg, 'cover' => null, 'cover_mobile' => null],
                        'en' => ['main' => null, 'cover' => null, 'cover_mobile' => null]
                    ];
                    $insertData['image'] = json_encode($imageArr, $jsonFlags);
                }

                $cols = array_keys($insertData);
                $escapedCols = array_map(fn($c) => "`" . $c . "`", $cols);

                $escapedVals = array_map(function($val) {
                    if (is_numeric($val)) return $val;
                    return "'" . str_replace("'", "''", $val) . "'";
                }, array_values($insertData));

                $sqlLines[] = "INSERT INTO `posts` (" . implode(', ', $escapedCols) . ") VALUES (" . implode(', ', $escapedVals) . ");";

                foreach ($categoriesList as $catItem) {
                    $catResolve = $ensureCategorySql($catItem, $createdAt, true);
                    $sqlLines[] = "INSERT INTO `category_post` (`post_id`, `category_id`, `created_at`, `updated_at`) VALUES ((SELECT MAX(id) FROM `posts`), " . $catResolve['id_expr'] . ", '{$createdAt}', '{$createdAt}');";
                }

                $sqlLines[] = "INSERT INTO `slugs` (`slug`, `lang`, `target_type`, `target_id`, `status`, `created_at`, `updated_at`) VALUES ('{$generatedSlug}', 'vi', 'App\\Models\\Post', (SELECT MAX(id) FROM `posts`), 'using', '{$createdAt}', '{$createdAt}');";

                if (!$isFlatUrl && !empty($oldUrl)) {
                    $sourcePath = parse_url($oldUrl, PHP_URL_PATH) ?? '';
                    $targetPath = '/' . $generatedSlug;
                    if (!empty($sourcePath)) {
                        $sqlLines[] = "INSERT INTO `redirects` (`source_url`, `target_url`, `status_code`, `is_active`, `created_at`, `updated_at`) VALUES ('{$sourcePath}', '{$targetPath}', 301, 1, '{$createdAt}', '{$createdAt}');";
                    }
                }
            } else {
              $firstCat = $categoriesList[0] ?? 1;
              $catResolve = $ensureCategorySql($firstCat, $createdAt, false);

              if ($catResolve['is_dynamic']) {
                  $catInsertPlaceholder = $catResolve['id_expr'];
                  $row['category'] = '__CAT_VAR_PLACEHOLDER__';
              } else {
                  $row['category'] = (int)$catResolve['id_expr'];
                  $catInsertPlaceholder = null;
              }

              if ($mainImg) {
                  $row['img_thumb'] = $thumbImg;
              }

              $columns = array_keys($row);
              $escapedColumns = array_map(fn($col) => "`" . str_replace("`", "``", $col) . "`", $columns);

              $escapedValues = array_map(function($val) use ($catInsertPlaceholder) {
                  if ($val === '__CAT_VAR_PLACEHOLDER__') return$catInsertPlaceholder;
                  if ($val === null) return 'NULL';
                  return "'" . str_replace(["\\", "'"], ["\\\\", "''"], $val) . "'";
              }, array_values($row));

              $sqlLines[] = "INSERT INTO `posts` (" . implode(', ', $escapedColumns) . ") VALUES (" . implode(', ', $escapedValues) . ");";
            }
        }
    }

    file_put_contents($outputFile, json_encode($results, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    if (!empty($catSqlLines)) {
        $sqlLines = array_merge($catSqlLines, $sqlLines);
    }
    file_put_contents($sqlFile, implode("\n\n", $sqlLines));

    sendLog("Đã lưu file JSON: " . basename($outputFile), "success");
    sendLog("Đã xuất file SQL Insert: " . basename($sqlFile), "success");

    exit;
}

function processAndCleanContentHtml(string $rawHtml, string $articleUrl, string$title, Client $client, string$uploadFullDir, string $projectCode, string$yearDir, string $monthDir, string$excludeSel = ''): string {
    if (empty(trim($rawHtml))) return$rawHtml;

    $dom = new \DOMDocument('1.0', 'UTF-8');
    libxml_use_internal_errors(true);
    $dom->loadHTML(
        '<?xml encoding="utf-8"?>' .
        '<head><meta http-equiv="Content-Type" content="text/html; charset=utf-8"></head>' .
        '<body><div>' . $rawHtml . '</div></body>',
        LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
    );
    libxml_clear_errors();

    if (!empty($excludeSel)) {
        $cleanCrawler = new Crawler($dom);
        $exParts = array_map('trim', explode(',',$excludeSel));
        foreach ($exParts as$exCss) {
            if (!empty($exCss)) {
                try {
                    $cleanCrawler->filter($exCss)->each(function (Crawler$exNode) {
                        foreach ($exNode as$n) {
                            if ($n->parentNode) {
                                $n->parentNode->removeChild($n);
                            }
                        }
                    });
                } catch (\Throwable $e) {}
            }
        }
    }

    $xpath = new \DOMXPath($dom);

    $stylesAndScripts =$xpath->query('//style | //script');
    foreach ($stylesAndScripts as$node) {
        if ($node->parentNode) {
            $node->parentNode->removeChild($node);
        }
    }

    $h1s =$xpath->query('//h1');
    $cleanTitle = mb_strtolower(trim($title));
    foreach ($h1s as$h1) {
        $h1Text = mb_strtolower(trim($h1->textContent));
        if (!empty($cleanTitle) && $h1Text ===$cleanTitle) {
            if ($h1->parentNode) {
                $h1->parentNode->removeChild($h1);
            }
        } else {
            $h2 =$dom->createElement('h2');
            while ($h1->firstChild) {
                $h2->appendChild($h1->firstChild);
            }
            foreach ($h1->attributes as $attr) {$h2->setAttribute($attr->name,$attr->value);
            }
            if ($h1->parentNode) {$h1->parentNode->replaceChild($h2,$h1);
            }
        }
    }

    $srcsets =$xpath->query('//*[@srcset]');
    foreach ($srcsets as $node) {$node->setAttribute('data-srcset', $node->getAttribute('srcset'));$node->removeAttribute('srcset');
    }

    $inputImages =$xpath->query('//input[@type="image"]');
    foreach ($inputImages as$input) {
        $img =$dom->createElement('img');
        foreach ($input->attributes as$attr) {
            if ($attr->name !== 'type') {$img->setAttribute($attr->name,$attr->value);
            }
        }
        if ($input->parentNode) {$input->parentNode->replaceChild($img,$input);
        }
    }

    $imgs =$xpath->query('//img');
    foreach ($imgs as $img) {$img->setAttribute('onerror', "this.style.display='none'");

        $src =$img->getAttribute('src');
        if (!empty($src)) {
            $absUrl = makeAbsoluteUrl($src, $articleUrl);$newSrc = processAndSaveMultiResImages($absUrl,$client, $uploadFullDir,$projectCode, $yearDir,$monthDir);
            $img->setAttribute('src',$newSrc);
        }
    }

    $wrapper = $dom->getElementsByTagName('div')->item(0);$cleanHtml = '';
    if ($wrapper) {
        foreach ($wrapper->childNodes as $child) {$cleanHtml .= $dom->saveHTML($child);
        }
    } else {
        $cleanHtml =$dom->saveHTML();
    }

    return trim($cleanHtml);
}

function processAndSaveMultiResImages(string $url, Client$client, string $uploadFullDir, string$projectCode, string $yearDir, string$monthDir): string {
    $url = trim($url);
    if (empty($url) || !filter_var($url, FILTER_VALIDATE_URL)) {
        return $url;
    }

    $parsedUrl = parse_url($url);
    if (isset($parsedUrl['path'])) {
        $pathParts = explode('/',$parsedUrl['path']);
        $encodedParts = array_map('rawurlencode',$pathParts);
        $encodedPath = implode('/',$encodedParts);
        $url =$parsedUrl['scheme'] . '://' . $parsedUrl['host'] . (isset($parsedUrl['port']) ? ':' . $parsedUrl['port'] : '') .$encodedPath . (isset($parsedUrl['query']) ? '?' .$parsedUrl['query'] : '');
    }

    $randName = generateRandomString(15);
    $targetWebpFileName =$randName . '.webp';

    $uploadFilePath = $uploadFullDir .$targetWebpFileName;
    $mediumFilePath = str_replace('/uploads/', '/mediums/', $uploadFullDir) .$targetWebpFileName;
    $thumbFilePath  = str_replace('/uploads/', '/thumbs/', $uploadFullDir) .$targetWebpFileName;

    $cdnUrl = "https://media.sachicloud.io.vn/store/{$projectCode}/uploads/{$yearDir}/{$monthDir}/{$targetWebpFileName}";

    if (file_exists($uploadFilePath)) {
        return $cdnUrl;
    }

    try {
        $res = $client->get($url, ['connect_timeout' => 3.0, 'timeout' => 4.0]);
        $imageContent = (string)$res->getBody();

        resizeAndSaveWebp($imageContent,$uploadFilePath, 2000, 2000, 85);
        resizeAndSaveWebp($imageContent,$mediumFilePath, 800, 800, 80);
        resizeAndSaveWebp($imageContent,$thumbFilePath, 400, 400, 75);

        return $cdnUrl;
    } catch (\Throwable $e) {
        return $url;
    }
}

function resizeAndSaveWebp(string $imageContent, string $destinationPath, int$maxWidth, int $maxHeight, int$quality): bool {
    if (extension_loaded('imagick')) {
        try {
            $imagick = new \Imagick();
            $imagick->readImageBlob($imageContent);

            if ($imagick->getNumberImages() > 1) {
                $firstFrame =$imagick->coalesceImages();
                $imagick =$firstFrame[0];
            }

            $origWidth =$imagick->getImageWidth();
            $origHeight =$imagick->getImageHeight();

            if ($origWidth >$maxWidth || $origHeight >$maxHeight) {
                $ratio = min($maxWidth / $origWidth,$maxHeight / $origHeight);$newWidth = (int)round($origWidth * $ratio);
                $newHeight = (int)round($origHeight * $ratio);$imagick->resizeImage($newWidth,$newHeight, \Imagick::FILTER_LANCZOS, 1);
            }

            $imagick->setImageFormat('webp');$imagick->setImageCompressionQuality($quality);$imagick->stripImage();

            $result = $imagick->writeImage($destinationPath);
            $imagick->clear();$imagick->destroy();
            return $result;
        } catch (\Throwable $e) {}
    }

    $srcImage = @imagecreatefromstring($imageContent);
    if ($srcImage === false) {
        return (bool)file_put_contents($destinationPath,$imageContent);
    }

    $origWidth = imagesx($srcImage);
    $origHeight = imagesy($srcImage);

    if ($origWidth > $maxWidth ||$origHeight > $maxHeight) {$ratio = min($maxWidth / $origWidth, $maxHeight / $origHeight);
        $newWidth = (int)round($origWidth * $ratio);$newHeight = (int)round($origHeight * $ratio);
    } else {
        $newWidth =$origWidth;
        $newHeight =$origHeight;
    }

    $dstImage = imagecreatetruecolor($newWidth,$newHeight);
    imagealphablending($dstImage, false);
    imagesavealpha($dstImage, true);
    imagecopyresampled($dstImage,$srcImage, 0, 0, 0, 0, $newWidth,$newHeight, $origWidth,$origHeight);

    $result = imagewebp($dstImage, $destinationPath,$quality);

    imagedestroy($srcImage);
    imagedestroy($dstImage);

    return $result;
}

function makeAbsoluteUrl(string $url, string$baseUrl): string {
    if (strpos($url, '?') === 0) {
        return strtok($baseUrl, '?') .$url;
    }

    if (parse_url($url, PHP_URL_SCHEME) != '') return$url;
    if (strpos($url, '//') === 0) return 'https:' .$url;
    if (empty($url)) return$baseUrl;

    $baseParts = parse_url($baseUrl);
    $scheme =$baseParts['scheme'] ?? 'https';
    $host =$baseParts['host'] ?? '';

    if ($url[0] == '/') {
        return $scheme . '://' . $host .$url;
    }

    $path = dirname($baseParts['path'] ?? '/');
    return $scheme . '://' .$host . rtrim($path, '/') . '/' .$url;
}

function cleanMediaDirectories(string ...$dirs): void {
    foreach ($dirs as$dir) {
        if (!is_dir($dir)) continue;
        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($files as$fileinfo) {
            if ($fileinfo->isDir()) {
                @rmdir($fileinfo->getRealPath());
            } else {
                @unlink($fileinfo->getRealPath());
            }
        }
    }
}