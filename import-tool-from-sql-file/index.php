<?php
// D:\xampp\htdocs\786-duoclieuninhhiep\import-tool\index.php

declare(strict_types=1);

if (!function_exists('str_contains')) {
  function str_contains(string $haystack, string $needle): bool {
    return $needle === '' || strpos($haystack, $needle) !== false;
  }
}

header('Content-Type: text/plain; charset=utf-8');
ini_set('memory_limit', '512M');
set_time_limit(0);

$mode = isset($_GET['mode']) && $_GET['mode'] === 'import' ? 'import' : 'analyze';
$sqlFile = __DIR__ . '/dump.sql';
$sqliteFile = 'D:\laragon\www\1098-duoclieuninhhiep2\database\database.sqlite';
$defaultUserId = 1;

if (!is_file($sqlFile)) {
  exit("Khong tim thay file SQL: {$sqlFile}\n");
}

$rawSql = file_get_contents($sqlFile);
if ($rawSql === false) {
  exit("Khong doc duoc file SQL.\n");
}

function isNonEmptyValue($value): bool {
  if ($value === null) {
    return false;
  }
  $clean = trim((string) $value);
  return $clean !== '' && strtoupper($clean) !== 'NULL' && $clean !== '0000-00-00 00:00:00' && $clean !== '0000-00-00';
}

function normalizeDateTime($value): ?string {
  if (!isNonEmptyValue($value)) {
    return null;
  }
  $clean = preg_replace('/\s+/', ' ', trim((string) $value));
  return $clean !== '' ? $clean : null;
}

function createSlug(string $str): string {
  $str = strip_tags($str);
  $str = html_entity_decode($str, ENT_QUOTES | ENT_HTML5, 'UTF-8');
  $str = trim(mb_strtolower($str, 'UTF-8'));
  $unicode = [
    'a' => 'á|à|ả|ã|ạ|ă|ắ|ằ|ẳ|ẵ|ặ|â|ấ|ầ|ẩ|ẫ|ậ',
    'd' => 'đ',
    'e' => 'é|è|ẻ|ẽ|ẹ|ê|ế|ề|ể|ễ|ệ',
    'i' => 'í|ì|ỉ|ĩ|ị',
    'o' => 'ó|ò|ỏ|õ|ọ|ô|ố|ồ|ổ|ỗ|ộ|ơ|ớ|ờ|ở|ỡ|ợ',
    'u' => 'ú|ù|ủ|ũ|ụ|ư|ứ|ừ|ử|ữ|ự',
    'y' => 'ý|ỳ|ỷ|ỹ|ỵ',
  ];
  foreach ($unicode as $nonInput => $input) {
    $str = preg_replace('/(' . $input . ')/iu', $nonInput, $str);
  }
  $str = preg_replace('/[^a-z0-9\s-]/', '', $str);
  $str = preg_replace('/[\s-]+/', '-', $str);
  $slug = trim((string) $str, '-');
  return $slug !== '' ? $slug : 'item';
}

function makeUniqueSlug(string $baseSlug, string $lang, array &$usedSlugs): string {
  $key = $lang . ':' . $baseSlug;
  if (!isset($usedSlugs[$key])) {
    $usedSlugs[$key] = true;
    return $baseSlug;
  }
  $i = 2;
  while (isset($usedSlugs[$lang . ':' . $baseSlug . '-' . $i])) {
    $i++;
  }
  $unique = $baseSlug . '-' . $i;
  $usedSlugs[$lang . ':' . $unique] = true;
  return $unique;
}

function replaceMediaUrls($value): ?string {
  if (!isNonEmptyValue($value)) {
    return null;
  }

  $str = (string) $value;
  $replacements = [
    '/public/upload/' => 'https://duoclieuninhhiep.sachi.io.vn/public/upload/',
    '/public/thumbs/' => 'https://duoclieuninhhiep.sachi.io.vn/public/thumbs/',
  ];

  $result = str_replace(array_keys($replacements), array_values($replacements), $str);

  $result = preg_replace(
    '#(?<![a-zA-Z0-9_./:-])public/upload/#',
    'https://duoclieuninhhiep.sachi.io.vn/public/upload/',
    $result
  );
  $result = preg_replace(
    '#(?<![a-zA-Z0-9_./:-])public/thumbs/#',
    'https://duoclieuninhhiep.sachi.io.vn/public/thumbs/',
    $result
  );

  return $result;
}

function extractInsertStatements(string $sql, string $table): array {
  $statements = [];
  $needle = 'INSERT INTO `' . $table . '`';
  $needleLen = strlen($needle);
  $sqlLen = strlen($sql);
  $offset = 0;

  while ($offset < $sqlLen) {
    $pos = stripos($sql, $needle, $offset);
    if ($pos === false) {
      break;
    }

    $afterName = $pos + $needleLen;
    if ($afterName < $sqlLen && preg_match('/[A-Za-z0-9_]/', $sql[$afterName])) {
      $offset = $afterName;
      continue;
    }

    $openCols = strpos($sql, '(', $afterName);
    if ($openCols === false) {
      break;
    }

    $closeCols = findClosingParen($sql, $openCols);
    if ($closeCols === false) {
      break;
    }

    $columnsRaw = substr($sql, $openCols + 1, $closeCols - $openCols - 1);
    $columns = array_map(
      static function (string $col): string {
        return trim($col, " \t\n\r\0\x0B`");
      },
      explode(',', $columnsRaw)
    );

    $valuesPos = stripos($sql, 'VALUES', $closeCols + 1);
    if ($valuesPos === false) {
      break;
    }

    $endStmt = findStatementEnd($sql, $valuesPos + 6);
    $valuesBlock = substr($sql, $valuesPos + 6, $endStmt - ($valuesPos + 6));

    $statements[] = [
      'columns' => $columns,
      'values_block' => $valuesBlock,
    ];

    $offset = $endStmt + 1;
  }

  return $statements;
}

function findClosingParen(string $sql, int $openPos) {
  $len = strlen($sql);
  $inString = false;
  $quoteChar = '';
  $escape = false;
  $depth = 0;

  for ($i = $openPos; $i < $len; $i++) {
    $ch = $sql[$i];

    if ($inString) {
      if ($escape) {
        $escape = false;
        continue;
      }
      if ($ch === '\\') {
        $escape = true;
        continue;
      }
      if ($ch === $quoteChar) {
        if ($i + 1 < $len && $sql[$i + 1] === $quoteChar) {
          $i++;
          continue;
        }
        $inString = false;
      }
      continue;
    }

    if ($ch === "'" || $ch === '"') {
      $inString = true;
      $quoteChar = $ch;
      continue;
    }

    if ($ch === '(') {
      $depth++;
    } elseif ($ch === ')') {
      $depth--;
      if ($depth === 0) {
        return $i;
      }
    }
  }

  return false;
}

function findStatementEnd(string $sql, int $startPos): int {
  $len = strlen($sql);
  $inString = false;
  $quoteChar = '';
  $escape = false;

  for ($i = $startPos; $i < $len; $i++) {
    $ch = $sql[$i];

    if ($inString) {
      if ($escape) {
        $escape = false;
        continue;
      }
      if ($ch === '\\') {
        $escape = true;
        continue;
      }
      if ($ch === $quoteChar) {
        if ($i + 1 < $len && $sql[$i + 1] === $quoteChar) {
          $i++;
          continue;
        }
        $inString = false;
      }
      continue;
    }

    if ($ch === "'" || $ch === '"') {
      $inString = true;
      $quoteChar = $ch;
      continue;
    }

    if ($ch === ';') {
      return $i;
    }
  }

  return $len;
}

function splitSqlTuples(string $valuesBlock): array {
  $tuples = [];
  $len = strlen($valuesBlock);
  $inString = false;
  $quoteChar = '';
  $escape = false;
  $depth = 0;
  $start = null;

  for ($i = 0; $i < $len; $i++) {
    $ch = $valuesBlock[$i];

    if ($inString) {
      if ($escape) {
        $escape = false;
        continue;
      }
      if ($ch === '\\') {
        $escape = true;
        continue;
      }
      if ($ch === $quoteChar) {
        if ($i + 1 < $len && $valuesBlock[$i + 1] === $quoteChar) {
          $i++;
          continue;
        }
        $inString = false;
      }
      continue;
    }

    if ($ch === "'" || $ch === '"') {
      $inString = true;
      $quoteChar = $ch;
      continue;
    }

    if ($ch === '(') {
      if ($depth === 0) {
        $start = $i + 1;
      }
      $depth++;
    } elseif ($ch === ')') {
      $depth--;
      if ($depth === 0 && $start !== null) {
        $tuples[] = substr($valuesBlock, $start, $i - $start);
        $start = null;
      }
    }
  }

  return $tuples;
}

function parseSqlTupleValues(string $tuple): array {
  $values = [];
  $len = strlen($tuple);
  $inString = false;
  $quoteChar = '';
  $escape = false;
  $token = '';
  $wasQuoted = false;

  for ($i = 0; $i <= $len; $i++) {
    $ch = $i < $len ? $tuple[$i] : ',';

    if ($inString) {
      if ($escape) {
        $map = [
          'n' => "\n",
          'r' => "\r",
          't' => "\t",
          '0' => "\0",
          '\\' => '\\',
          "'" => "'",
          '"' => '"',
        ];
        $token .= $map[$ch] ?? $ch;
        $escape = false;
        continue;
      }
      if ($ch === '\\') {
        $escape = true;
        continue;
      }
      if ($ch === $quoteChar) {
        if ($i + 1 < $len && $tuple[$i + 1] === $quoteChar) {
          $token .= $quoteChar;
          $i++;
          continue;
        }
        $inString = false;
        continue;
      }
      $token .= $ch;
      continue;
    }

    if ($ch === "'" || $ch === '"') {
      $inString = true;
      $quoteChar = $ch;
      $wasQuoted = true;
      continue;
    }

    if ($ch === ',') {
      $trimmed = trim($token);
      if (!$wasQuoted && strtoupper($trimmed) === 'NULL') {
        $values[] = null;
      } elseif (!$wasQuoted && is_numeric($trimmed)) {
        $values[] = strpos($trimmed, '.') !== false ? (float) $trimmed : (int) $trimmed;
      } else {
        $values[] = $token;
      }
      $token = '';
      $wasQuoted = false;
      continue;
    }

    $token .= $ch;
  }

  return $values;
}

function parseTableRows(string $sql, string $table): array {
  $statements = extractInsertStatements($sql, $table);
  $rows = [];
  $mismatchCount = 0;
  $totalTuples = 0;

  foreach ($statements as $stmt) {
    $columns = $stmt['columns'];
    $tuples = splitSqlTuples($stmt['values_block']);
    $totalTuples += count($tuples);

    foreach ($tuples as $tuple) {
      $values = parseSqlTupleValues($tuple);
      if (count($values) === count($columns)) {
        $rows[] = array_combine($columns, $values);
      } else {
        $mismatchCount++;
      }
    }
  }

  return [
    'statements' => count($statements),
    'tuples' => $totalTuples,
    'rows' => $rows,
    'mismatches' => $mismatchCount,
  ];
}

function toLangJson($value, string $enFallback = ''): ?string {
  if (!isNonEmptyValue($value)) {
    return null;
  }
  return json_encode([
    'vi' => (string) $value,
    'en' => $enFallback !== '' ? $enFallback : null,
  ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

function toImageJson($imgValue): ?string {
  $clean = replaceMediaUrls($imgValue);
  if ($clean === null || trim($clean) === '') {
    return null;
  }
  return json_encode([
    'vi' => [
      'main' => trim($clean),
      'cover' => null,
      'cover_mobile' => null,
    ],
    'en' => [
      'main' => null,
      'cover' => null,
      'cover_mobile' => null,
    ],
  ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

function getSqliteState(string $sqliteFile): array {
  if (!is_file($sqliteFile)) {
    return [
      'max_category_id' => 0,
      'max_post_id' => 0,
      'max_slug_id' => 0,
      'used_slugs' => [],
    ];
  }

  $pdo = new PDO('sqlite:' . $sqliteFile, null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
  ]);

  $maxCat = (int) $pdo->query('SELECT COALESCE(MAX("id"), 0) FROM "categories"')->fetchColumn();
  $maxPost = (int) $pdo->query('SELECT COALESCE(MAX("id"), 0) FROM "posts"')->fetchColumn();
  $maxSlug = (int) $pdo->query('SELECT COALESCE(MAX("id"), 0) FROM "slugs"')->fetchColumn();

  $usedSlugs = [];
  $stmt = $pdo->query('SELECT "lang", "slug" FROM "slugs"');
  foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
    $usedSlugs[(string) $r['lang'] . ':' . (string) $r['slug']] = true;
  }

  return [
    'max_category_id' => $maxCat,
    'max_post_id' => $maxPost,
    'max_slug_id' => $maxSlug,
    'used_slugs' => $usedSlugs,
  ];
}

function buildSlugsForTarget(string $titleRaw, string $targetType, int $targetId, ?string $createdAt, ?string $updatedAt, array &$usedSlugs, int &$nextSlugId): array {
  $baseSlug = createSlug($titleRaw);
  $created = $createdAt ?? date('Y-m-d H:i:s');
  $updated = $updatedAt ?? $created;

  $viSlug = makeUniqueSlug($baseSlug, 'vi', $usedSlugs);
  $enSlug = makeUniqueSlug($baseSlug, 'en', $usedSlugs);

  $slugRows = [
    [
      'id' => $nextSlugId++,
      'slug' => $viSlug,
      'lang' => 'vi',
      'target_type' => $targetType,
      'target_id' => $targetId,
      'status' => 'using',
      'created_at' => $created,
      'updated_at' => $updated,
    ],
    [
      'id' => $nextSlugId++,
      'slug' => $enSlug,
      'lang' => 'en',
      'target_type' => $targetType,
      'target_id' => $targetId,
      'status' => 'using',
      'created_at' => $created,
      'updated_at' => $updated,
    ],
  ];

  return $slugRows;
}

function mapCategoryRow(array $row, int $defaultUserId, int $catOffset, array $catIdMap, array &$usedSlugs, int &$nextSlugId): array {
  $oldId = (int) $row['id'];
  $newId = $oldId + $catOffset;

  $oldParent = ($row['parent'] ?? '') !== '' && is_numeric((string) $row['parent'])
    ? (int) $row['parent']
    : null;
  $newParentId = null;
  if ($oldParent !== null) {
    $newParentId = $catIdMap[$oldParent] ?? ($oldParent + $catOffset);
  }

  $summaryClean = replaceMediaUrls($row['desc'] ?? null);
  $contentClean = replaceMediaUrls($row['desc_full'] ?? null);
  $createdAt = normalizeDateTime($row['created_at'] ?? null);
  $updatedAt = normalizeDateTime($row['updated_at'] ?? null);
  $titleRaw = (string) ($row['title'] ?? '');

  $slugs = buildSlugsForTarget($titleRaw, 'App\\Models\\Category', $newId, $createdAt, $updatedAt, $usedSlugs, $nextSlugId);

  return [
    'category' => [
      'id' => $newId,
      'user_id' => $defaultUserId,
      'parent_id' => $newParentId,
      'type' => isNonEmptyValue($row['type'] ?? null) ? (string) $row['type'] : 'post',
      'title' => toLangJson($titleRaw),
      'summary' => toLangJson($summaryClean),
      'content' => toLangJson($contentClean),
      'image' => toImageJson($row['img'] ?? null),
      'gallery' => null,
      'extra_data' => null,
      'seo_meta' => null,
      'order' => is_numeric($row['order'] ?? null) ? (float) $row['order'] : 0.0,
      'is_active' => is_numeric($row['active'] ?? null) ? (int) $row['active'] : 1,
      'created_at' => $createdAt,
      'updated_at' => $updatedAt,
      'deleted_at' => null,
    ],
    'slugs' => $slugs,
  ];
}

function mapPostRow(array $row, int $defaultUserId, int $postOffset, int $catOffset, array $catIdMap, array $deletedCatIds, array &$usedSlugs, int &$nextSlugId): ?array {
  if (isNonEmptyValue($row['deleted_at'] ?? null)) {
    return null;
  }

  $catRaw = trim((string) ($row['category'] ?? ''));
  $rawCatIds = [];
  if ($catRaw !== '') {
    $parts = preg_split('/[\s,;|]+/', $catRaw, -1, PREG_SPLIT_NO_EMPTY);
    foreach ($parts as $part) {
      if (is_numeric($part)) {
        $rawCatIds[] = (int) $part;
      }
    }
  }

  $validCatIds = [];
  foreach ($rawCatIds as $oldCatId) {
    if (!in_array($oldCatId, $deletedCatIds, true)) {
      $validCatIds[] = $oldCatId;
    }
  }

  if (!empty($rawCatIds) && empty($validCatIds)) {
    return null;
  }

  $oldPostId = (int) $row['id'];
  $newPostId = $oldPostId + $postOffset;

  $summaryClean = replaceMediaUrls($row['desc'] ?? null);
  $contentClean = replaceMediaUrls($row['desc_full'] ?? null);

  $createdAt = normalizeDateTime($row['created_at'] ?? null);
  $updatedAt = normalizeDateTime($row['updated_at'] ?? null);
  $titleRaw = (string) ($row['title'] ?? '');

  $pivots = [];
  foreach ($validCatIds as $oldCatId) {
    $newCatId = $catIdMap[$oldCatId] ?? ($oldCatId + $catOffset);
    $pivots[] = [
      'post_id' => $newPostId,
      'category_id' => $newCatId,
      'created_at' => $createdAt,
      'updated_at' => $updatedAt,
    ];
  }

  $slugs = buildSlugsForTarget($titleRaw, 'App\\Models\\Post', $newPostId, $createdAt, $updatedAt, $usedSlugs, $nextSlugId);

  return [
    'post' => [
      'id' => $newPostId,
      'user_id' => $defaultUserId,
      'title' => toLangJson($titleRaw),
      'summary' => toLangJson($summaryClean),
      'content' => toLangJson($contentClean),
      'price' => is_numeric($row['price'] ?? null) ? $row['price'] : 0,
      'price_promo' => is_numeric($row['price_promo'] ?? null) ? $row['price_promo'] : 0,
      'stock' => null,
      'image' => toImageJson($row['img'] ?? null),
      'gallery' => null,
      'extra_data' => null,
      'seo_meta' => null,
      'order' => is_numeric($row['order'] ?? null) ? (float) $row['order'] : 0.0,
      'view_count' => 0,
      'is_page_builder' => 0,
      'is_active' => is_numeric($row['active'] ?? null) ? (int) $row['active'] : 1,
      'created_at' => $createdAt,
      'updated_at' => $updatedAt,
      'deleted_at' => null,
    ],
    'pivots' => $pivots,
    'slugs' => $slugs,
  ];
}

$state = getSqliteState($sqliteFile);
$catOffset = $state['max_category_id'];
$postOffset = $state['max_post_id'];
$nextSlugId = $state['max_slug_id'] + 1;
$usedSlugs = $state['used_slugs'];

$catParsed = parseTableRows($rawSql, 'categories');
$postParsed = parseTableRows($rawSql, 'posts');

$deletedCatIds = [];
$activeCatRows = [];
foreach ($catParsed['rows'] as $row) {
  if (isNonEmptyValue($row['deleted_at'] ?? null)) {
    $deletedCatIds[] = (int) $row['id'];
  } else {
    $activeCatRows[] = $row;
  }
}

$catIdMap = [];
foreach ($activeCatRows as $row) {
  $oldId = (int) $row['id'];
  $catIdMap[$oldId] = $oldId + $catOffset;
}

$mappedCategories = [];
$mappedSlugs = [];

foreach ($activeCatRows as $row) {
  $mappedCat = mapCategoryRow($row, $defaultUserId, $catOffset, $catIdMap, $usedSlugs, $nextSlugId);
  $mappedCategories[] = $mappedCat['category'];
  foreach ($mappedCat['slugs'] as $s) {
    $mappedSlugs[] = $s;
  }
}

$mappedPosts = [];
$mappedPivots = [];
$skippedPostsCount = 0;

foreach ($postParsed['rows'] as $row) {
  $mapped = mapPostRow($row, $defaultUserId, $postOffset, $catOffset, $catIdMap, $deletedCatIds, $usedSlugs, $nextSlugId);
  if ($mapped === null) {
    $skippedPostsCount++;
    continue;
  }
  $mappedPosts[] = $mapped['post'];
  foreach ($mapped['pivots'] as $pivot) {
    $mappedPivots[] = $pivot;
  }
  foreach ($mapped['slugs'] as $s) {
    $mappedSlugs[] = $s;
  }
}

if ($mode === 'analyze') {
  echo "=== ANALYZE MODE - CHI THEM MOI, GIU NGUYEN DATA GOC ===\n";
  echo "SQLite hien tai: MAX(categories.id) = {$catOffset}, MAX(posts.id) = {$postOffset}, MAX(slugs.id) = {$state['max_slug_id']}\n";
  echo "Offset ap dung:  catOffset = +{$catOffset}, postOffset = +{$postOffset}, nextSlugId = {$state['max_slug_id']} + 1\n";
  echo "Deleted categories bo qua: " . count($deletedCatIds) . "\n";
  echo "Categories giu lai: " . count($mappedCategories) . "\n";
  echo "Posts bo qua:       {$skippedPostsCount}\n";
  echo "Posts giu lai:      " . count($mappedPosts) . "\n";
  echo "Pivots:             " . count($mappedPivots) . " category_post rows\n";
  echo "Slugs tao moi:      " . count($mappedSlugs) . " slugs rows\n\n";

  echo "--- Mau slugs (10 dong dau) ---\n";
  echo json_encode(array_slice($mappedSlugs, 0, 10), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n\n";

  echo "Neu mapping da dung, mo link sau de thuc thi import:\n";
  echo "?mode=import\n";
  exit;
}

if (!is_file($sqliteFile)) {
  exit("Khong tim thay file SQLite: {$sqliteFile}\n");
}

$pdo = new PDO('sqlite:' . $sqliteFile, null, null, [
  PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
  PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);

$pdo->exec('PRAGMA foreign_keys = OFF;');
$pdo->exec('PRAGMA synchronous = NORMAL;');
$pdo->exec('PRAGMA temp_store = MEMORY;');

$pdo->beginTransaction();

try {
  $insertCat = $pdo->prepare(
    'INSERT INTO "categories" ("id", "user_id", "parent_id", "type", "title", "summary", "content", "image", "gallery", "extra_data", "seo_meta", "order", "is_active", "created_at", "updated_at", "deleted_at") VALUES (:id, :user_id, :parent_id, :type, :title, :summary, :content, :image, :gallery, :extra_data, :seo_meta, :order, :is_active, :created_at, :updated_at, :deleted_at)'
  );

  foreach ($mappedCategories as $cat) {
    $insertCat->execute([
      ':id' => $cat['id'],
      ':user_id' => $cat['user_id'],
      ':parent_id' => $cat['parent_id'],
      ':type' => $cat['type'],
      ':title' => $cat['title'],
      ':summary' => $cat['summary'],
      ':content' => $cat['content'],
      ':image' => $cat['image'],
      ':gallery' => $cat['gallery'],
      ':extra_data' => $cat['extra_data'],
      ':seo_meta' => $cat['seo_meta'],
      ':order' => $cat['order'],
      ':is_active' => $cat['is_active'],
      ':created_at' => $cat['created_at'],
      ':updated_at' => $cat['updated_at'],
      ':deleted_at' => $cat['deleted_at'],
    ]);
  }

  $insertPost = $pdo->prepare(
    'INSERT INTO "posts" ("id", "user_id", "title", "summary", "content", "price", "price_promo", "stock", "image", "gallery", "extra_data", "seo_meta", "order", "view_count", "is_page_builder", "is_active", "created_at", "updated_at", "deleted_at") VALUES (:id, :user_id, :title, :summary, :content, :price, :price_promo, :stock, :image, :gallery, :extra_data, :seo_meta, :order, :view_count, :is_page_builder, :is_active, :created_at, :updated_at, :deleted_at)'
  );

  foreach ($mappedPosts as $post) {
    $insertPost->execute([
      ':id' => $post['id'],
      ':user_id' => $post['user_id'],
      ':title' => $post['title'],
      ':summary' => $post['summary'],
      ':content' => $post['content'],
      ':price' => $post['price'],
      ':price_promo' => $post['price_promo'],
      ':stock' => $post['stock'],
      ':image' => $post['image'],
      ':gallery' => $post['gallery'],
      ':extra_data' => $post['extra_data'],
      ':seo_meta' => $post['seo_meta'],
      ':order' => $post['order'],
      ':view_count' => $post['view_count'],
      ':is_page_builder' => $post['is_page_builder'],
      ':is_active' => $post['is_active'],
      ':created_at' => $post['created_at'],
      ':updated_at' => $post['updated_at'],
      ':deleted_at' => $post['deleted_at'],
    ]);
  }

  $insertPivot = $pdo->prepare(
    'INSERT INTO "category_post" ("post_id", "category_id", "created_at", "updated_at") VALUES (:post_id, :category_id, :created_at, :updated_at)'
  );

  foreach ($mappedPivots as $pivot) {
    $insertPivot->execute([
      ':post_id' => $pivot['post_id'],
      ':category_id' => $pivot['category_id'],
      ':created_at' => $pivot['created_at'],
      ':updated_at' => $pivot['updated_at'],
    ]);
  }

  $insertSlug = $pdo->prepare(
    'INSERT INTO "slugs" ("id", "slug", "lang", "target_type", "target_id", "status", "created_at", "updated_at") VALUES (:id, :slug, :lang, :target_type, :target_id, :status, :created_at, :updated_at)'
  );

  foreach ($mappedSlugs as $slugRow) {
    $insertSlug->execute([
      ':id' => $slugRow['id'],
      ':slug' => $slugRow['slug'],
      ':lang' => $slugRow['lang'],
      ':target_type' => $slugRow['target_type'],
      ':target_id' => $slugRow['target_id'],
      ':status' => $slugRow['status'],
      ':created_at' => $slugRow['created_at'],
      ':updated_at' => $slugRow['updated_at'],
    ]);
  }

  $pdo->commit();
  echo "Import them moi thanh cong: +" . count($mappedCategories) . " categories, +" . count($mappedPosts) . " posts, +" . count($mappedPivots) . " category_post, +" . count($mappedSlugs) . " slugs.\n";
} catch (Throwable $e) {
  $pdo->rollBack();
  exit("Loi import: " . $e->getMessage() . "\n");
}