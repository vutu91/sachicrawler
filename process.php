<?php
set_time_limit(0);
ignore_user_abort(true);

header('Content-Type: text/event-stream');
header('Cache-Control: no-cache');
header('Connection: keep-alive');
header('X-Accel-Buffering: no');

if (ob_get_level()) ob_end_clean();

require_once __DIR__ . '/vendor/autoload.php';

use GuzzleHttp\Client;
use GuzzleHttp\Pool;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Exception\RequestException;
use Symfony\Component\DomCrawler\Crawler;

function sendLog(string $message, string $type = 'info', ?array $data = null): void {
    echo "data: " . json_encode(['message' => $message, 'type' => $type, 'data' => $data], JSON_UNESCAPED_UNICODE) . "\n\n";
    @flush();
}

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

$appConfig = require __DIR__ . '/config.php';
$storageDir = __DIR__ . '/storage';
if (!is_dir($storageDir)) {
    mkdir($storageDir, 0777, true);
}

$projectCode = trim($_POST['project_code'] ?? '0-demo');
if (empty($projectCode)) $projectCode = '0-demo';

$yearDir = date('Y');
$monthDir = date('m');

$uploadFullDir = __DIR__ . '/public_new/uploads/' . $yearDir . '/' . $monthDir . '/';
$mediumFullDir = __DIR__ . '/public_new/mediums/' . $yearDir . '/' . $monthDir . '/';
$thumbFullDir  = __DIR__ . '/public_new/thumbs/' . $yearDir . '/' . $monthDir . '/';

if (!is_dir($uploadFullDir)) mkdir($uploadFullDir, 0777, true);
if (!is_dir($mediumFullDir)) mkdir($mediumFullDir, 0777, true);
if (!is_dir($thumbFullDir))  mkdir($thumbFullDir, 0777, true);

$action = $_GET['action'] ?? '';
$mode = $_POST['mode'] ?? 'mode2';

$client = new Client([
    'timeout' => 15.0,
    'connect_timeout' => 5.0,
    'headers' => ['User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36']
]);

if ($action === 'list_links') {
    $foundLinks = [];

    if ($mode === 'mode1') {
        $category = (int)($_POST['mode1_category'] ?? 1);
        $rawLinks = explode("\n", $_POST['manual_links'] ?? '');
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
        $categories = $_POST['categories'] ?? [];
        $mainUrls = $_POST['main_urls'] ?? [];
        $pagePatterns = $_POST['page_patterns'] ?? [];
        $articlePatterns = $_POST['article_patterns'] ?? [];
        $listBoxSelectors = $_POST['list_box_selectors'] ?? [];
        $listThumbSelectors = $_POST['list_thumb_selectors'] ?? [];
        $listDateSelectors = $_POST['list_date_selectors'] ?? [];
        $listSummarySelectors = $_POST['list_summary_selectors'] ?? [];

        for ($k = 0; $k < count($mainUrls); $k++) {
            $category = (int)($categories[$k] ?? 1);
            $mainUrl = trim($mainUrls[$k] ?? '');
            $pagePattern = trim($pagePatterns[$k] ?? '');
            $articlePattern = trim($articlePatterns[$k] ?? '');
            $listBoxSel = trim($listBoxSelectors[$k] ?? '');
            $listThumbSel = trim($listThumbSelectors[$k] ?? '');
            $listDateSel = trim($listDateSelectors[$k] ?? '');
            $listSummarySel = trim($listSummarySelectors[$k] ?? '');

            if (empty($mainUrl) || empty($articlePattern)) continue;
            if (!filter_var($mainUrl, FILTER_VALIDATE_URL)) continue;

            $articleRegex = '#^' . str_replace('\*', '([^/]+)', preg_quote($articlePattern, '#')) . '$#i';
            $pageRegex = !empty($pagePattern) ? '#^' . str_replace('\*', '([^/]+)', preg_quote($pagePattern, '#')) . '$#i' : null;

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
                        $crawler->filter('a')->each(function (Crawler $node) use (&$pagesToScanQueue, $scannedPages, $pageRegex) {
                            $href = $node->attr('href');
                            if (!$href) return;
                            if (strpos($href, 'http') !== 0) {
                                $href = parse_url($node->getUri(), PHP_URL_SCHEME) . '://' . parse_url($node->getUri(), PHP_URL_HOST) . '/' . ltrim($href, '/');
                            }
                            if (preg_match($pageRegex, $href)) {
                                if (!in_array($href, $scannedPages) && !in_array($href, $pagesToScanQueue)) {
                                    $pagesToScanQueue[] = $href;
                                }
                            }
                        });
                    }

                    $scopeCrawler = (!empty($listBoxSel) && $crawler->filter($listBoxSel)->count() > 0)
                        ? $crawler->filter($listBoxSel)->first()
                        : $crawler;

                    $scopeCrawler->filter('.col-md-8')->each(function (Crawler $contentNode) use (&$foundLinks, &$categoryLinks, &$pageFoundCount, $articleRegex, $category, $listThumbSel, $listDateSel, $listSummarySel, $pageUrl) {
                        $linkNode = $contentNode->filter('a');
                        if ($linkNode->count() === 0) return;

                        $href = $linkNode->first()->attr('href');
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
                                    $prevNode = $contentNode->previousAll()->first();
                                    if ($prevNode->count() > 0) {
                                        $thumbNode = $prevNode->filter($listThumbSel);
                                        if ($thumbNode->count() > 0) {
                                            $rawSrc = $thumbNode->first()->attr('src') 
                                                   ?? $thumbNode->first()->attr('data-src') 
                                                   ?? $thumbNode->first()->attr('data-original');
                                            if (!empty($rawSrc)) {
                                                $extractedThumb = makeAbsoluteUrl($rawSrc, $pageUrl);
                                            }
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

                    sendLog("  -> Bóc tách được {$pageFoundCount} bài viết mới. (Hàng đợi trang còn: " . count($pagesToScanQueue) . " trang)", "info");

                } catch (\Exception $e) {
                    sendLog("Không thể truy cập trang {$pageUrl}: " . $e->getMessage(), "error");
                }
            }

            sendLog("=> Tổng cộng Bộ danh mục #" . ($k + 1) . " quét được: " . count($categoryLinks) . " link bài viết.", "success");
        }

        sendLog("Hoàn tất tất cả! Tổng số bài viết độc nhất phát hiện: " . count($foundLinks) . " link.", "success");
    }

    file_put_contents($storageDir . '/links.json', json_encode($foundLinks, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    sendLog("Đã lưu danh sách link vào storage/links.json", "info", ['count' => count($foundLinks), 'links' => $foundLinks]);
    exit;
}

if ($action === 'crawl_test' || $action === 'crawl_all') {
    $linksFile = $storageDir . '/links.json';
    if (!file_exists($linksFile)) {
        sendLog("Chưa có danh sách link. Vui lòng chạy bước 'Liệt kê link' trước!", "error");
        exit;
    }

    cleanMediaDirectories($uploadFullDir, $mediumFullDir, $thumbFullDir);
    sendLog("Đã tự động dọn sạch tài nguyên ảnh cũ trong public_new (uploads, mediums, thumbs).", "info");

    $linksData = json_decode(file_get_contents($linksFile), true) ?? [];
    if (empty($linksData)) {
        sendLog("Danh sách link rỗng!", "error");
        exit;
    }

    if ($action === 'crawl_test') {
        $linksData = array_slice($linksData, 0, 5);
        $outputFile = $storageDir . '/test_results.json';
        sendLog("Bắt đầu cào thử nghiệm " . count($linksData) . " trang...");
    } else {
        $outputFile = $storageDir . '/full_results.json';
        sendLog("Bắt đầu cào toàn bộ " . count($linksData) . " trang...");
    }

    $keys = $_POST['field_keys'] ?? [];
    $selectors = $_POST['field_selectors'] ?? [];
    $excludes = $_POST['field_excludes'] ?? [];
    
    $fields = [];
    $isNewSchema = false;

    for ($i = 0; $i < count($keys); $i++) {
        if (!empty($keys[$i]) && !empty($selectors[$i])) {
            $keyName = trim($keys[$i]);
            $fields[$keyName] = [
                'selector' => trim($selectors[$i]),
                'exclude' => trim($excludes[$i] ?? '')
            ];
            if ($keyName === 'content') {
                $isNewSchema = true;
            }
        }
    }

    $results = [];
    $isAsyncCrawl = !empty($appConfig['crawl_async']);
    $crawlConcurrency = (int)($appConfig['crawl_concurrency'] ?? 5);

    $processSinglePage = function(string $html, array $item) use ($fields, $client, $uploadFullDir, $projectCode, $yearDir, $monthDir): ?array {
        $url = $item['url'];
        $categoriesList = $item['categories'];
        $listThumb = $item['list_thumb'];
        $listDate = $item['list_date'];
        $listSummary = $item['list_summary'];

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
                            $subDom->loadHTML('<?xml encoding="utf-8" ?><div>' . mb_convert_encoding($nodeHtml, 'HTML-ENTITIES', 'UTF-8') . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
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

        $extractedTitle = trim($itemData['title'] ?? '');
        if (empty($extractedTitle)) {
            return null;
        }

        $rawDateVal = $itemData['created_at'] ?? $listDate;
        $itemData['created_at'] = parseFormattedDate($rawDateVal);

        if (array_key_exists('summary', $itemData) && empty($itemData['summary']) && !empty($listSummary)) {
            $itemData['summary'] = $listSummary;
        } elseif (!isset($itemData['summary']) && !empty($listSummary)) {
            $itemData['summary'] = $listSummary;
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
                    sendLog("({$completedLinks}/{$totalLinks}) -> Bỏ qua bài viết [{$item['url']}] do Title bị rỗng!", "error");
                }
            },
            'rejected' => function (RequestException $reason, $index) use (&$completedLinks, $totalLinks, $linksData) {
                $completedLinks++;
                $rawItem = $linksData[$index];
                $url = is_array($rawItem) ? $rawItem['url'] : $rawItem;
                sendLog("({$completedLinks}/{$totalLinks}) -> Lỗi khi truy cập [{$url}]: " . $reason->getMessage(), "error");
            },
        ]);

        $promise = $pool->promise();
        $promise->wait();
    } else {
        sendLog("Khởi chạy bóc tách TUẦN TỰ (Đơn luồng)...", "info");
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
                $response = $client->get($url);
                $html = (string) $response->getBody();
                $itemData = $processSinglePage($html, $item);

                if ($itemData) {
                    $results[] = $itemData;
                    sendLog("-> Bóc tách thành công [{$url}]:", "success", $itemData);
                } else {
                    sendLog("-> Bỏ qua bài viết [{$url}] do Title bị rỗng!", "error");
                }
            } catch (\Exception $e) {
                sendLog("-> Lỗi khi truy cập [{$url}]: " . $e->getMessage(), "error");
            }

            usleep(200000);
        }
    }

    $prefix = ($action === 'crawl_test') ? 'test_' : 'full_';
    $sqlFile = $storageDir . '/' . $prefix . 'insert_posts.sql';

    $sqlLines = [];

    $reversedResults = array_reverse($results);

    foreach ($reversedResults as $row) {
        $oldUrl = $row['_url'] ?? '';
        $categoriesList = $row['categories'] ?? [1];
        $createdAt = $row['created_at'] ?? date('Y-m-d H:i:s');

        $mainImg = $row['_converted_main_image'] ?? null;
        $thumbImg = $row['_converted_thumb_image'] ?? null;

        unset($row['_url'], $row['categories'], $row['_converted_main_image'], $row['_converted_thumb_image']);

        if (!empty($row) && !empty($row['title'])) {
            $generatedSlug = createSlug($row['title']);

            if ($isNewSchema) {
                $cleanTitleStr = trim($row['title']);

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

                    $rawContent = preg_replace('/<!--.*?-->/s', '', $rawContent);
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
                
                foreach ($categoriesList as $catId) {
                    $sqlLines[] = "INSERT INTO `category_post` (`post_id`, `category_id`, `created_at`, `updated_at`) VALUES ((SELECT MAX(id) FROM `posts`), " . (int)$catId . ", '{$createdAt}', '{$createdAt}');";
                }

                $sqlLines[] = "INSERT INTO `slugs` (`slug`, `lang`, `target_type`, `target_id`, `status`, `created_at`, `updated_at`) VALUES ('{$generatedSlug}', 'vi', 'App\\Models\\Post', (SELECT MAX(id) FROM `posts`), 'using', '{$createdAt}', '{$createdAt}');";

                if (!empty($oldUrl)) {
                    $sourcePath = parse_url($oldUrl, PHP_URL_PATH) ?? '';
                    $targetPath = '/' . $generatedSlug;
                    if (!empty($sourcePath)) {
                        $sqlLines[] = "INSERT INTO `redirects` (`source_url`, `target_url`, `status_code`, `is_active`, `created_at`, `updated_at`) VALUES ('{$sourcePath}', '{$targetPath}', 301, 1, '{$createdAt}', '{$createdAt}');";
                    }
                }
            } else {
                if ($mainImg) {
                    $row['img_thumb'] = $thumbImg;
                    $row['og_image'] = $mainImg;
                }

                $columns = array_keys($row);
                $escapedColumns = array_map(fn($col) => "`" . str_replace("`", "``", $col) . "`", $columns);
                
                $escapedValues = array_map(function($val) {
                    if ($val === null) return 'NULL';
                    return "'" . str_replace(["\\", "'"], ["\\\\", "''"], $val) . "'";
                }, array_values($row));

                $sqlLines[] = "INSERT INTO `posts` (" . implode(', ', $escapedColumns) . ") VALUES (" . implode(', ', $escapedValues) . ");";
            }
        }
    }

    file_put_contents($outputFile, json_encode($results, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    file_put_contents($sqlFile, implode("\n\n", $sqlLines));

    sendLog("Đã lưu file JSON: " . basename($outputFile), "success");
    sendLog("Đã xuất file SQL Insert: " . basename($sqlFile), "success");

    exit;
}

function processAndCleanContentHtml(string $rawHtml, string $articleUrl, string $title, Client $client, string $uploadFullDir, string $projectCode, string $yearDir, string $monthDir, string $excludeSel = ''): string {
    if (empty(trim($rawHtml))) return $rawHtml;

    $dom = new \DOMDocument('1.0', 'UTF-8');
    libxml_use_internal_errors(true);
    $dom->loadHTML('<?xml encoding="utf-8" ?><div>' . mb_convert_encoding($rawHtml, 'HTML-ENTITIES', 'UTF-8') . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
    libxml_clear_errors();

    if (!empty($excludeSel)) {
        $cleanCrawler = new Crawler($dom);
        $exParts = array_map('trim', explode(',', $excludeSel));
        foreach ($exParts as $exCss) {
            if (!empty($exCss)) {
                try {
                    $cleanCrawler->filter($exCss)->each(function (Crawler $exNode) {
                        foreach ($exNode as $n) {
                            if ($n->parentNode) {
                                $n->parentNode->removeChild($n);
                            }
                        }
                    });
                } catch (\Exception $e) {}
            }
        }
    }

    $xpath = new \DOMXPath($dom);

    $stylesAndScripts = $xpath->query('//style | //script');
    foreach ($stylesAndScripts as $node) {
        if ($node->parentNode) {
            $node->parentNode->removeChild($node);
        }
    }

    $h1s = $xpath->query('//h1');
    $cleanTitle = mb_strtolower(trim($title));
    foreach ($h1s as $h1) {
        $h1Text = mb_strtolower(trim($h1->textContent));
        if (!empty($cleanTitle) && $h1Text === $cleanTitle) {
            if ($h1->parentNode) {
                $h1->parentNode->removeChild($h1);
            }
        } else {
            $h2 = $dom->createElement('h2');
            while ($h1->firstChild) {
                $h2->appendChild($h1->firstChild);
            }
            foreach ($h1->attributes as $attr) {
                $h2->setAttribute($attr->name, $attr->value);
            }
            if ($h1->parentNode) {
                $h1->parentNode->replaceChild($h2, $h1);
            }
        }
    }

    $srcsets = $xpath->query('//*[@srcset]');
    foreach ($srcsets as $node) {
        $node->setAttribute('data-srcset', $node->getAttribute('srcset'));
        $node->removeAttribute('srcset');
    }

    $hrefs = $xpath->query('//*[@href]');
    foreach ($hrefs as $node) {
        $node->setAttribute('data-href', $node->getAttribute('href'));
        $node->removeAttribute('href');
    }

    $inputImages = $xpath->query('//input[@type="image"]');
    foreach ($inputImages as $input) {
        $img = $dom->createElement('img');
        foreach ($input->attributes as $attr) {
            if ($attr->name !== 'type') {
                $img->setAttribute($attr->name, $attr->value);
            }
        }
        if ($input->parentNode) {
            $input->parentNode->replaceChild($img, $input);
        }
    }

    $imgs = $xpath->query('//img');
    foreach ($imgs as $img) {
        $img->setAttribute('onerror', "this.style.display='none'");

        $src = $img->getAttribute('src');
        if (!empty($src)) {
            $absUrl = makeAbsoluteUrl($src, $articleUrl);
            $newSrc = processAndSaveMultiResImages($absUrl, $client, $uploadFullDir, $projectCode, $yearDir, $monthDir);
            $img->setAttribute('src', $newSrc);
        }
    }

    $wrapper = $dom->getElementsByTagName('div')->item(0);
    $cleanHtml = '';
    if ($wrapper) {
        foreach ($wrapper->childNodes as $child) {
            $cleanHtml .= $dom->saveHTML($child);
        }
    } else {
        $cleanHtml = $dom->saveHTML();
    }

    return trim($cleanHtml);
}

function processAndSaveMultiResImages(string $url, Client $client, string $uploadFullDir, string $projectCode, string $yearDir, string $monthDir): string {
    $url = trim($url);
    if (empty($url) || !filter_var($url, FILTER_VALIDATE_URL)) {
        return $url;
    }

    $parsedUrl = parse_url($url);
    if (isset($parsedUrl['path'])) {
        $pathParts = explode('/', $parsedUrl['path']);
        $encodedParts = array_map('rawurlencode', $pathParts);
        $encodedPath = implode('/', $encodedParts);
        $url = $parsedUrl['scheme'] . '://' . $parsedUrl['host'] . (isset($parsedUrl['port']) ? ':' . $parsedUrl['port'] : '') . $encodedPath . (isset($parsedUrl['query']) ? '?' . $parsedUrl['query'] : '');
    }

    $randName = generateRandomString(15);
    $targetWebpFileName = $randName . '.webp';

    $uploadFilePath = $uploadFullDir . $targetWebpFileName;
    $cdnUrl = "https://media.sachicloud.io.vn/store/{$projectCode}/uploads/{$yearDir}/{$monthDir}/{$targetWebpFileName}";

    if (file_exists($uploadFilePath)) {
        return $cdnUrl;
    }

    try {
        $res = $client->get($url, ['connect_timeout' => 5, 'timeout' => 10]);
        $imageContent = (string)$res->getBody();
        file_put_contents($uploadFilePath, $imageContent);
        return $cdnUrl;
    } catch (\Exception $e) {
        return $url;
    }
}

function makeAbsoluteUrl(string $url, string $baseUrl): string {
    if (parse_url($url, PHP_URL_SCHEME) != '') return $url;
    if (strpos($url, '//') === 0) return 'https:' . $url;
    if (empty($url)) return $baseUrl;
    
    $baseParts = parse_url($baseUrl);
    $scheme = $baseParts['scheme'] ?? 'https';
    $host = $baseParts['host'] ?? '';

    if ($url[0] == '/') {
        return $scheme . '://' . $host . $url;
    }
    
    $path = dirname($baseParts['path'] ?? '/');
    return $scheme . '://' . $host . rtrim($path, '/') . '/' . $url;
}

function cleanMediaDirectories(string ...$dirs): void {
    foreach ($dirs as $dir) {
        if (!is_dir($dir)) continue;
        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($files as $fileinfo) {
            if ($fileinfo->isDir()) {
                @rmdir($fileinfo->getRealPath());
            } else {
                @unlink($fileinfo->getRealPath());
            }
        }
    }
}