<?php
/**
 * 六家銀行新台幣存款牌告利率：2001 年至今歷史 + 變化檢查
 *
 * 用法（命令列）：
 *   php BankRates.php                 檢查六家銀行最新利率；有變化才新增一筆
 *   php BankRates.php --bank=first    只處理第一銀行（資料存 First.json）
 *   php BankRates.php --bank=taiwan   只處理臺灣銀行（資料存 Taiwan.json）
 *   其他銀行：--bank=huanan（華南）| land（土地）| changhwa（彰化）| cooperative（合作金庫）
 *   php BankRates.php --rebuild       重新抓取 2001 年至今歷史並重建 JSON
 *   php BankRates.php --bank=first --json=路徑
 *                                          指定單一銀行的 JSON 檔路徑
 *   php BankRates.php --line=0        利率變化時以 LINE 通知（需同資料夾有
 *                                          config.php 且定義 LINEMsg()；0=僅管理者、
 *                                          1=所有已登錄使用者、off=不通知；預設 0，
 *                                          無 config.php 時自動略過）
 *
 * 行為：
 *   1. JSON 檔不存在（或沒有資料）時：
 *      從中央銀行開放資料「五大銀行存放款利率歷史月資料」CSV
 *      抓取該銀行 2001 年 1 月至今每月牌告利率，只保留「利率有變化」的月份，
 *      再抓該銀行官網目前牌告，若與歷史最後一筆不同，一併存入。
 *   2. JSON 檔已存在時：
 *      抓該銀行官網目前牌告，與 JSON 最後一筆比對；
 *      有變化 -> 新增一筆並寫回 JSON，同時印出變動明細；
 *      無變化 -> 不新增紀錄，也不改寫 JSON。
 *
 * 涵蓋範圍：一般存款（不含大額存款、優利專案、數位帳戶優惠）
 *   定期存款：1個月、3個月、6個月、9個月、1年、2年、3年（固定/機動）
 *   定期儲蓄存款：1年、2年、3年（固定/機動）
 * 利率單位：年利率 %。
 *
 * 注意：央行歷史資料為「月資料」，因此歷史紀錄的 date 是年月（YYYY-MM），
 * 代表該月牌告；月內若曾調整，月資料無法呈現確切生效日。
 * 之後每次執行抓到的官網牌告則附有確切的資料生效日期時間。
 *
 * 需求：PHP 7.4 以上；建議啟用 curl 與 iconv 擴充（無 curl 時自動改用 file_get_contents）。
 */

declare(strict_types=1);

date_default_timezone_set('Asia/Taipei');

// LINE 通知設定（選用）：config.php 需定義 LINEMsg($flag, $message)。
// 注意：declare(strict_types=1) 必須是第一個敘述，include 只能放在它後面。
// config.php 內含 LINE Token，請勿上傳到公開 repo（已列入 .gitignore）。
if (!isset($GLOBALS['HomeDir'])) {
    $GLOBALS['HomeDir'] = __DIR__ . DIRECTORY_SEPARATOR;
}
if (is_file(__DIR__ . DIRECTORY_SEPARATOR . 'config.php')) {
    include __DIR__ . DIRECTORY_SEPARATOR . 'config.php';
}

const CBC_HISTORY_CSV = 'https://www.cbc.gov.tw/public/data/OpenData/A13Rate.csv';
const FIRSTBANK_URL   = 'https://ebank.firstbank.com.tw/BATcpibWeb/html/FQ1001.html';
const TAIWANBANK_URL  = 'https://rate.bot.com.tw/twd?redirect=true';
const CBC_BOARD_CSV   = 'https://www.cbc.gov.tw/public/data/OpenData/Rate.csv';

/** 銀行設定：key => [顯示名稱, 央行歷史資料中的銀行名稱, JSON 檔名, 官網牌告網址, 官網來源標籤] */
const BANKS = [
    'first' => [
        'name' => '第一商業銀行',
        'cbc_names' => ['第一銀行', '第一商業銀行'],
        'json_file' => 'First.json',
        'url' => FIRSTBANK_URL,
        'source' => 'firstbank_official',
    ],
    'taiwan' => [
        'name' => '臺灣銀行',
        'cbc_names' => ['臺灣銀行', '台灣銀行'],
        'json_file' => 'Taiwan.json',
        // 先抓臺銀官網（最新）；官網有機器人驗證，某些環境（如 GitHub Actions）
        // 抓不到時，自動改抓央行牌告利率開放資料（可能稍舊）
        'url' => TAIWANBANK_URL,
        'source' => 'taiwanbank_official',
        'cbc_code' => '0040000',
    ],
    'huanan' => [
        'name' => '華南商業銀行',
        'cbc_names' => ['華南銀行', '華南商業銀行'],
        'json_file' => 'Huanan.json',
        'url' => CBC_BOARD_CSV,
        'source' => 'cbc_board_rate',
        'cbc_code' => '0080000',
    ],
    'land' => [
        'name' => '臺灣土地銀行',
        'cbc_names' => ['土地銀行', '臺灣土地銀行'],
        'json_file' => 'Land.json',
        'url' => CBC_BOARD_CSV,
        'source' => 'cbc_board_rate',
        'cbc_code' => '0050000',
    ],
    'changhwa' => [
        'name' => '彰化商業銀行',
        'cbc_names' => ['彰化銀行', '彰化商業銀行'],
        'json_file' => 'Changhwa.json',
        'url' => CBC_BOARD_CSV,
        'source' => 'cbc_board_rate',
        'cbc_code' => '0090000',
    ],
    'cooperative' => [
        'name' => '合作金庫銀行',
        'cbc_names' => ['合作金庫', '合作金庫銀行'],
        'json_file' => 'Cooperative.json',
        'url' => CBC_BOARD_CSV,
        'source' => 'cbc_board_rate',
        'cbc_code' => '0060000',
    ],
];
const HISTORY_START   = '2001-01';

/** 定期存款期別：JSON key => [中文標籤, 央行歷史欄位前綴] */
const TIME_DEPOSIT_TENORS = [
    '1m' => ['1個月', '定存利率-一個月'],
    '3m' => ['3個月', '定存利率-三個月'],
    '6m' => ['6個月', '定存利率-六個月'],
    '9m' => ['9個月', '定存利率-九個月'],
    '1y' => ['1年',   '定存利率-一年期'],
    '2y' => ['2年',   '定存利率-二年期'],
    '3y' => ['3年',   '定存利率-三年期'],
];

/** 定期儲蓄存款期別 */
const TIME_SAVINGS_TENORS = [
    '1y' => ['1年', '定儲利率-一年期'],
    '2y' => ['2年', '定儲利率-二年期'],
    '3y' => ['3年', '定儲利率-三年期'],
];

/* ------------------------------------------------------------------ */
/* 主流程                                                              */
/* ------------------------------------------------------------------ */

function main(array $argv): int
{
    $bankKey = 'both';
    $jsonPath = null;
    $rebuild  = false;
    $lineFlag = 0; // 預設僅通知管理者；--line=off 關閉

    foreach (array_slice($argv, 1) as $arg) {
        if ($arg === '--rebuild') {
            $rebuild = true;
        } elseif (strpos($arg, '--bank=') === 0) {
            $bankKey = substr($arg, 7);
        } elseif (strpos($arg, '--line=') === 0) {
            $value = substr($arg, 7);
            if ($value === 'off') {
                $lineFlag = null;
            } elseif ($value === '0' || $value === '1') {
                $lineFlag = (int)$value;
            } else {
                fwrite(STDERR, "--line 只能是 0、1 或 off\n");
                return 2;
            }
        } elseif (strpos($arg, '--json=') === 0) {
            $jsonPath = substr($arg, 7);
        } elseif ($arg === '--help' || $arg === '-h') {
            echo "用法：php BankRates.php [--bank=first|taiwan|huanan|land|changhwa|cooperative|both] [--rebuild] [--json=路徑] [--line=0|1|off]\n";
            return 0;
        } else {
            fwrite(STDERR, "未知參數：{$arg}\n");
            return 2;
        }
    }

    if ($bankKey !== 'both' && !isset(BANKS[$bankKey])) {
        fwrite(STDERR, "--bank 只能是 " . implode('、', array_keys(BANKS)) . " 或 both\n");
        return 2;
    }
    if ($jsonPath !== null && $bankKey === 'both') {
        fwrite(STDERR, "--json 需搭配 --bank 指定單一銀行\n");
        return 2;
    }

    $keys = $bankKey === 'both' ? array_keys(BANKS) : [$bankKey];
    $exitCode = 0;
    foreach ($keys as $key) {
        $bank = BANKS[$key];
        $path = $jsonPath ?? (__DIR__ . DIRECTORY_SEPARATOR . $bank['json_file']);
        try {
            processBank($bank, $path, $rebuild, $lineFlag);
        } catch (Throwable $e) {
            fwrite(STDERR, "錯誤（{$bank['name']}）：" . $e->getMessage() . "\n");
            $exitCode = 1;
        }
    }
    return $exitCode;
}

function processBank(array $bank, string $jsonPath, bool $rebuild, ?int $lineFlag = 0): void
{
    echo "== {$bank['name']} ==\n";
    $store = (!$rebuild && is_file($jsonPath)) ? loadStore($jsonPath) : null;
    $isNewStore = ($store === null || empty($store['records']));

    if ($store === null || empty($store['records'])) {
        // 第一次執行（或重建）：建立近 20 年歷史
        echo "建立 " . HISTORY_START . " 至今歷史資料中（中央銀行開放資料）...\n";
        $records = fetchHistoryRecords($bank);
        echo '歷史變化紀錄：' . count($records) . " 筆\n";

        $store = [
            'meta' => [
                'bank'        => $bank['name'],
                'currency'    => 'TWD',
                'description' => '新台幣一般存款牌告年利率（%），定期存款 1/3/6/9 個月與 1/2/3 年、定期儲蓄存款 1/2/3 年，含固定與機動；不含大額存款與優利專案。',
                'sources'     => [
                    'history' => CBC_HISTORY_CSV . '（中央銀行五大銀行存放款利率歷史月資料，月資料）',
                    'current' => $bank['source'] === 'cbc_board_rate'
                        ? $bank['url'] . '（中央銀行各金融機構牌告利率）'
                        : $bank['url'] . '（' . $bank['name'] . '新台幣存款利率牌告）',
                ],
                'created_at'      => date('Y-m-d H:i:s'),
                'updated_at'      => date('Y-m-d H:i:s'),
                'last_checked_at' => date('Y-m-d H:i:s'),
            ],
            'records' => $records,
        ];
    }

    // 抓官網目前牌告並比對
    $current = fetchCurrentRecord($bank);
    $last    = $store['records'] ? $store['records'][count($store['records']) - 1] : null;
    $store['meta']['last_checked_at'] = date('Y-m-d H:i:s');

    if ($last === null || !ratesEqual($last, $current)) {
        $store['records'][] = $current;
        $store['meta']['updated_at'] = date('Y-m-d H:i:s');
        saveStore($jsonPath, $store);
        echo "利率有變化，已新增一筆並儲存至 {$jsonPath}\n";
        echo '生效日期：' . ($current['effective_at'] ?? $current['date']) . "\n";
        if ($last !== null) {
            printDiff($last, $current);
            if (!$isNewStore) {
                notifyLine($bank, $last, $current, $lineFlag);
            }
        }
    } else {
        // 無變化時不改寫檔案，避免 GitHub Actions 每天產生無意義的 commit
        echo "利率無變化（與最後一筆相同），未新增紀錄。\n";
        echo '目前牌告生效日期：' . ($current['effective_at'] ?? $current['date']) . "\n";
    }
}

/* ------------------------------------------------------------------ */
/* 歷史資料（中央銀行開放資料，月資料）                                  */
/* ------------------------------------------------------------------ */

function fetchHistoryRecords(array $bank): array
{
    $raw = httpGet(CBC_HISTORY_CSV);
    $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw); // 去除 UTF-8 BOM
    $lines = preg_split('/\r\n|\r|\n/', trim($raw));
    if (!$lines || count($lines) < 2) {
        throw new RuntimeException('中央銀行歷史資料解析失敗（CSV 內容為空）');
    }

    $header = str_getcsv(array_shift($lines));
    $header = array_map('trim', $header);
    if (!in_array('銀行', $header, true) || !in_array('年月', $header, true)) {
        throw new RuntimeException('中央銀行歷史資料格式不符（找不到 銀行/年月 欄位）');
    }

    $rows = [];
    foreach ($lines as $line) {
        if (trim($line) === '') {
            continue;
        }
        $values = str_getcsv($line);
        if (count($values) < count($header)) {
            $values = array_pad($values, count($header), '');
        }
        $rows[] = array_combine($header, array_slice($values, 0, count($header)));
    }

    $startYm = HISTORY_START; // 2001 年 1 月至今
    $monthly = [];

    foreach ($rows as $row) {
        $rowBank = trim((string)($row['銀行'] ?? ''));
        if (!in_array($rowBank, $bank['cbc_names'], true)) {
            continue;
        }
        $ym = parseYearMonth((string)($row['年月'] ?? ''));
        if ($ym === null || $ym < $startYm) {
            continue;
        }

        $record = [
            'date'   => $ym,
            'type'   => 'monthly_history',
            'source' => 'cbc_open_data_10359',
            'time_deposit'         => extractTenors($row, TIME_DEPOSIT_TENORS),
            'time_savings_deposit' => extractTenors($row, TIME_SAVINGS_TENORS),
        ];
        if (hasAnyRate($record)) {
            $monthly[$ym] = $record; // 同月多筆時以最後一筆為準
        }
    }

    if (!$monthly) {
        throw new RuntimeException('中央銀行歷史資料中找不到' . $bank['name'] . '的紀錄');
    }
    ksort($monthly);

    // 只保留利率有變化的月份（與前一個保留月份不同才留）
    $records = [];
    foreach ($monthly as $record) {
        $prev = $records ? $records[count($records) - 1] : null;
        if ($prev === null || !ratesEqual($prev, $record)) {
            $records[] = $record;
        }
    }
    return $records;
}

function extractTenors(array $row, array $tenors): array
{
    $out = [];
    foreach ($tenors as $key => [$label, $prefix]) {
        $out[$key] = [
            'fixed'    => toRate($row[$prefix . '-固定'] ?? null),
            'floating' => toRate($row[$prefix . '-機動'] ?? null),
        ];
    }
    return $out;
}

/** 年月格式：民國年月如 09001（90年1月）、或 202601、或 2026-01 */
function parseYearMonth(string $value): ?string
{
    $value = trim($value);
    if (preg_match('/^(\d{4})-(\d{1,2})$/', $value, $m)) {
        return sprintf('%04d-%02d', (int)$m[1], (int)$m[2]);
    }
    if (preg_match('/^(\d{4})(\d{2})$/', $value, $m) && (int)$m[1] > 1911) {
        return sprintf('%04d-%02d', (int)$m[1], (int)$m[2]);
    }
    if (preg_match('/^(\d{2,3})(\d{2})$/', $value, $m)) {
        return sprintf('%04d-%02d', (int)$m[1] + 1911, (int)$m[2]);
    }
    return null;
}

/* ------------------------------------------------------------------ */
/* 目前牌告（各銀行官網）                                              */
/* ------------------------------------------------------------------ */

function fetchCurrentRecord(array $bank): array
{
    if ($bank['source'] === 'cbc_board_rate') {
        return fetchCbcBoardCurrent($bank);
    }
    if ($bank['source'] === 'taiwanbank_official') {
        try {
            return fetchTaiwanBankCurrent($bank);
        } catch (Throwable $e) {
            // 臺銀官網抓不到（如機器人驗證）時，改抓央行牌告資料
            fwrite(STDERR, "臺灣銀行官網抓取失敗（{$e->getMessage()}），改用央行牌告資料。\n");
            $fallback = $bank;
            $fallback['url'] = CBC_BOARD_CSV;
            $fallback['source'] = 'cbc_board_rate';
            return fetchCbcBoardCurrent($fallback);
        }
    }
    return fetchFirstBankCurrent($bank);
}

function fetchFirstBankCurrent(array $bank): array
{
    $html = httpGet($bank['url']);
    $html = toUtf8($html);

    $effectiveAt = null;
    if (preg_match('/資料生效日期[：:]\s*([0-9]{4}\/[0-9]{2}\/[0-9]{2}\s+[0-9]{2}:[0-9]{2}:[0-9]{2})/u', $html, $m)) {
        $effectiveAt = str_replace('/', '-', $m[1]);
    }

    $tenorKeys = [
        '一個月' => '1m', '1個月' => '1m',
        '三個月' => '3m', '3個月' => '3m',
        '六個月' => '6m', '6個月' => '6m',
        '九個月' => '9m', '9個月' => '9m',
        '一年'   => '1y', '1年'   => '1y',
        '二年'   => '2y', '2年'   => '2y',
        '三年'   => '3y', '3年'   => '3y',
    ];

    $result = [
        'time_deposit'         => [],
        'time_savings_deposit' => [],
    ];
    $section = null;

    // 逐列（<tr>）解析，每列再拆儲存格（<td>/<th>）
    if (preg_match_all('/<tr\b[^>]*>(.*?)<\/tr>/is', $html, $rowMatches)) {
        foreach ($rowMatches[1] as $rowHtml) {
            if (!preg_match_all('/<t[dh]\b[^>]*>(.*?)<\/t[dh]>/is', $rowHtml, $cellMatches)) {
                continue;
            }
            $cells = [];
            foreach ($cellMatches[1] as $cellHtml) {
                $text = html_entity_decode(strip_tags($cellHtml), ENT_QUOTES, 'UTF-8');
                $text = preg_replace('/\s+/u', '', $text); // 去除所有空白（含「一 個 月」）
                if ($text !== '') {
                    $cells[] = $text;
                }
            }
            if (!$cells) {
                continue;
            }

            // 判斷目前區段（大額存款必須先判斷，避免誤判為一般定期存款）
            foreach ($cells as $cell) {
                if ($cell === '大額定期儲蓄存款' || $cell === '大額定期存款') {
                    $section = 'large';
                } elseif ($cell === '定期儲蓄存款') {
                    $section = 'time_savings_deposit';
                } elseif ($cell === '定期存款') {
                    $section = 'time_deposit';
                }
            }
            if ($section !== 'time_deposit' && $section !== 'time_savings_deposit') {
                continue;
            }

            // 找出期別與其後的兩個數字（固定、機動）
            foreach ($cells as $i => $cell) {
                if (!isset($tenorKeys[$cell])) {
                    continue;
                }
                $numbers = [];
                for ($j = $i + 1; $j < count($cells) && count($numbers) < 2; $j++) {
                    if (is_numeric($cells[$j])) {
                        $numbers[] = (float)$cells[$j];
                    }
                }
                if (count($numbers) === 2) {
                    $result[$section][$tenorKeys[$cell]] = [
                        'fixed'    => $numbers[0],
                        'floating' => $numbers[1],
                    ];
                }
                break;
            }
        }
    }

    // 依固定順序排列，並驗證完整性
    $ordered = ['time_deposit' => [], 'time_savings_deposit' => []];
    foreach (TIME_DEPOSIT_TENORS as $key => $_) {
        if (!isset($result['time_deposit'][$key])) {
            throw new RuntimeException($bank['name'] . "官網解析失敗：缺少定期存款 {$key}");
        }
        $ordered['time_deposit'][$key] = $result['time_deposit'][$key];
    }
    foreach (TIME_SAVINGS_TENORS as $key => $_) {
        if (!isset($result['time_savings_deposit'][$key])) {
            throw new RuntimeException($bank['name'] . "官網解析失敗：缺少定期儲蓄存款 {$key}");
        }
        $ordered['time_savings_deposit'][$key] = $result['time_savings_deposit'][$key];
    }

    return array_merge([
        'date'         => $effectiveAt ? substr($effectiveAt, 0, 10) : date('Y-m-d'),
        'effective_at' => $effectiveAt,
        'checked_at'   => date('Y-m-d H:i:s'),
        'type'         => 'official_current',
        'source'       => $bank['source'],
    ], $ordered);
}

/**
 * 中央銀行各金融機構牌告利率（Rate.csv）：以金融機構代號篩選，
 * 只取「一般」額度的定期存款與定期儲蓄存款；
 * 存期起日（天）對應期別：30=1m、90=3m、180=6m、270=9m、360=1y、720=2y、1080=3y；
 * 利率欄位為整數（2 位整數/3 位小數），例如 01850 = 1.850%。
 */
function fetchCbcBoardCurrent(array $bank): array
{
    $csv = toUtf8(httpGet(CBC_BOARD_CSV));
    $tenorByDays = [30 => '1m', 90 => '3m', 180 => '6m', 270 => '9m', 360 => '1y', 720 => '2y', 1080 => '3y'];
    $result = ['time_deposit' => [], 'time_savings_deposit' => []];
    $effectiveAt = null;

    foreach (preg_split('/\r\n|\r|\n/', $csv) as $line) {
        if (trim($line) === '') {
            continue;
        }
        $cols = str_getcsv($line);
        if (count($cols) < 14 || trim($cols[1]) !== $bank['cbc_code']) {
            continue;
        }
        $item = preg_replace('/[\s\x{3000}]+/u', '', $cols[4]);
        $tier = preg_replace('/[\s\x{3000}]+/u', '', $cols[9]);
        if ($tier !== '一般') {
            continue;
        }
        $section = $item === '定期存款' ? 'time_deposit'
            : ($item === '定期儲蓄存款' ? 'time_savings_deposit' : null);
        if ($section === null) {
            continue;
        }
        $days = (int)$cols[5];
        if (!isset($tenorByDays[$days])) {
            continue;
        }
        $result[$section][$tenorByDays[$days]] = [
            'fixed'    => (int)$cols[12] / 1000,
            'floating' => (int)$cols[13] / 1000,
        ];
        $eff = trim($cols[10]); // 民國年日期，如 1151221
        if (preg_match('/^(\d{3})(\d{2})(\d{2})$/', $eff, $m)) {
            $effectiveAt = sprintf('%04d-%s-%s', (int)$m[1] + 1911, $m[2], $m[3]);
        }
    }

    $ordered = ['time_deposit' => [], 'time_savings_deposit' => []];
    foreach (TIME_DEPOSIT_TENORS as $key => $_) {
        if (!isset($result['time_deposit'][$key])) {
            throw new RuntimeException($bank['name'] . "央行牌告解析失敗：缺少定期存款 {$key}");
        }
        $ordered['time_deposit'][$key] = $result['time_deposit'][$key];
    }
    foreach (TIME_SAVINGS_TENORS as $key => $_) {
        if (!isset($result['time_savings_deposit'][$key])) {
            throw new RuntimeException($bank['name'] . "央行牌告解析失敗：缺少定期儲蓄存款 {$key}");
        }
        $ordered['time_savings_deposit'][$key] = $result['time_savings_deposit'][$key];
    }

    return array_merge([
        'date'         => $effectiveAt ?? date('Y-m-d'),
        'effective_at' => $effectiveAt,
        'checked_at'   => date('Y-m-d H:i:s'),
        'type'         => 'official_current',
        'source'       => $bank['source'],
    ], $ordered);
}

/**
 * 臺灣銀行牌告頁（rate.bot.com.tw/twd）：
 * 欄位順序為「機動利率、固定利率」，金額分為「一般」與「五百萬元(含)以上」，
 * 只取一般金額；期別以區間表示，如「一年~未滿二年」對應 1y。
 */
function fetchTaiwanBankCurrent(array $bank): array
{
    $html = toUtf8(httpGet($bank['url']));

    $effectiveAt = null;
    if (preg_match('/實施日期[：:]\s*([0-9]{4}\/[0-9]{2}\/[0-9]{2})/u', $html, $m)) {
        $effectiveAt = str_replace('/', '-', $m[1]);
    }

    $tenorKeys = [
        '一個月~未滿三個月' => '1m',
        '三個月~未滿六個月' => '3m',
        '六個月~未滿九個月' => '6m',
        '九個月~未滿十二個月' => '9m',
        '一年~未滿二年' => '1y',
        '二年~未滿三年' => '2y',
        '三年' => '3y',
    ];

    $result = ['time_deposit' => [], 'time_savings_deposit' => []];
    $section = null;

    if (preg_match_all('/<tr\b[^>]*>(.*?)<\/tr>/is', $html, $rowMatches)) {
        foreach ($rowMatches[1] as $rowHtml) {
            if (!preg_match_all('/<t[dh]\b[^>]*>(.*?)<\/t[dh]>/is', $rowHtml, $cellMatches)) {
                continue;
            }
            $cells = [];
            foreach ($cellMatches[1] as $cellHtml) {
                $text = html_entity_decode(strip_tags($cellHtml), ENT_QUOTES, 'UTF-8');
                $text = preg_replace('/\s+/u', '', $text);
                $text = str_replace(['～', '〜'], '~', $text);
                if ($text !== '') {
                    $cells[] = $text;
                }
            }
            if (!$cells) {
                continue;
            }

            foreach ($cells as $cell) {
                if ($cell === '定期儲蓄存款') {
                    $section = 'time_savings_deposit';
                } elseif ($cell === '定期存款') {
                    $section = 'time_deposit';
                }
            }
            if ($section === null) {
                continue;
            }

            foreach ($cells as $i => $cell) {
                if (!isset($tenorKeys[$cell])) {
                    continue;
                }
                // 期別後需為「一般」金額，其後兩個數字依序為機動、固定
                if (($cells[$i + 1] ?? '') !== '一般') {
                    break;
                }
                $numbers = [];
                for ($j = $i + 2; $j < count($cells) && count($numbers) < 2; $j++) {
                    if (is_numeric($cells[$j])) {
                        $numbers[] = (float)$cells[$j];
                    }
                }
                if (count($numbers) === 2) {
                    $result[$section][$tenorKeys[$cell]] = [
                        'fixed'    => $numbers[1],
                        'floating' => $numbers[0],
                    ];
                }
                break;
            }
        }
    }

    $ordered = ['time_deposit' => [], 'time_savings_deposit' => []];
    foreach (TIME_DEPOSIT_TENORS as $key => $_) {
        if (!isset($result['time_deposit'][$key])) {
            throw new RuntimeException($bank['name'] . "官網解析失敗：缺少定期存款 {$key}");
        }
        $ordered['time_deposit'][$key] = $result['time_deposit'][$key];
    }
    foreach (TIME_SAVINGS_TENORS as $key => $_) {
        if (!isset($result['time_savings_deposit'][$key])) {
            throw new RuntimeException($bank['name'] . "官網解析失敗：缺少定期儲蓄存款 {$key}");
        }
        $ordered['time_savings_deposit'][$key] = $result['time_savings_deposit'][$key];
    }

    return array_merge([
        'date'         => $effectiveAt ?? date('Y-m-d'),
        'effective_at' => $effectiveAt,
        'checked_at'   => date('Y-m-d H:i:s'),
        'type'         => 'official_current',
        'source'       => $bank['source'],
    ], $ordered);
}

/* ------------------------------------------------------------------ */
/* 比對、輸出、存檔                                                      */
/* ------------------------------------------------------------------ */

function ratesEqual(array $a, array $b): bool
{
    foreach (['time_deposit', 'time_savings_deposit'] as $group) {
        $tenors = $group === 'time_deposit' ? TIME_DEPOSIT_TENORS : TIME_SAVINGS_TENORS;
        foreach (array_keys($tenors) as $key) {
            foreach (['fixed', 'floating'] as $kind) {
                $va = $a[$group][$key][$kind] ?? null;
                $vb = $b[$group][$key][$kind] ?? null;
                if ($va === null || $vb === null) {
                    if ($va !== $vb) {
                        return false;
                    }
                } elseif (abs((float)$va - (float)$vb) > 0.0000001) {
                    return false;
                }
            }
        }
    }
    return true;
}

function diffLines(array $old, array $new): array
{
    $lines = [];
    $groups = [
        'time_deposit'         => ['定期存款', TIME_DEPOSIT_TENORS],
        'time_savings_deposit' => ['定期儲蓄存款', TIME_SAVINGS_TENORS],
    ];
    foreach ($groups as $group => [$groupLabel, $tenors]) {
        foreach ($tenors as $key => [$label]) {
            foreach (['fixed' => '固定', 'floating' => '機動'] as $kind => $kindLabel) {
                $va = $old[$group][$key][$kind] ?? null;
                $vb = $new[$group][$key][$kind] ?? null;
                if ($va === null && $vb === null) {
                    continue;
                }
                if ($va === null || $vb === null || abs((float)$va - (float)$vb) > 0.0000001) {
                    $lines[] = sprintf(
                        '%s %s %s：%s -> %s',
                        $groupLabel,
                        $label,
                        $kindLabel,
                        $va === null ? '-' : number_format((float)$va, 3) . '%',
                        $vb === null ? '-' : number_format((float)$vb, 3) . '%'
                    );
                }
            }
        }
    }
    return $lines;
}

function printDiff(array $old, array $new): void
{
    foreach (diffLines($old, $new) as $line) {
        echo '  ' . $line . "\n";
    }
}

/** 利率變化時以 LINE 通知（config.php 有定義 LINEMsg() 才會發送） */
function notifyLine(array $bank, array $old, array $new, ?int $lineFlag): void
{
    if ($lineFlag === null || !function_exists('LINEMsg')) {
        return;
    }
    $message = '【利率變化】' . $bank['name'] . "\n"
        . '生效日期：' . ($new['effective_at'] ?? $new['date']) . "\n"
        . implode("\n", diffLines($old, $new));
    try {
        LINEMsg($lineFlag, $message);
        echo "已發送 LINE 通知（flag={$lineFlag}）。\n";
    } catch (Throwable $e) {
        fwrite(STDERR, 'LINE 通知失敗：' . $e->getMessage() . "\n");
    }
}

function hasAnyRate(array $record): bool
{
    foreach (['time_deposit', 'time_savings_deposit'] as $group) {
        foreach ($record[$group] as $tenor) {
            if ($tenor['fixed'] !== null || $tenor['floating'] !== null) {
                return true;
            }
        }
    }
    return false;
}

function toRate($value): ?float
{
    if ($value === null) {
        return null;
    }
    $value = trim((string)$value);
    return is_numeric($value) ? (float)$value : null;
}

function loadStore(string $path): ?array
{
    $raw = file_get_contents($path);
    if ($raw === false || trim($raw) === '') {
        return null;
    }
    $data = json_decode($raw, true);
    return (is_array($data) && isset($data['records']) && is_array($data['records']))
        ? $data
        : null;
}

/** 原子寫入：先寫暫存檔再 rename，避免中斷造成 JSON 檔損壞 */
function saveStore(string $path, array $store): void
{
    $json = json_encode(
        $store,
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT
    );
    if ($json === false) {
        throw new RuntimeException('JSON 編碼失敗：' . json_last_error_msg());
    }
    $tmp = $path . '.tmp';
    if (file_put_contents($tmp, $json . "\n", LOCK_EX) === false) {
        throw new RuntimeException("無法寫入 {$tmp}");
    }
    if (!rename($tmp, $path)) {
        throw new RuntimeException("無法將暫存檔改名為 {$path}");
    }
}

/* ------------------------------------------------------------------ */
/* HTTP 與編碼                                                          */
/* ------------------------------------------------------------------ */

function httpGet(string $url): string
{
    $userAgent = 'Mozilla/5.0 (compatible; BankRates/1.0)';

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_USERAGENT      => $userAgent,
        ]);
        $body = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        if ($body === false || $status < 200 || $status >= 300) {
            throw new RuntimeException("抓取失敗 {$url}（HTTP {$status} {$error}）");
        }
        return $body;
    }

    $context = stream_context_create([
        'http' => [
            'method'        => 'GET',
            'header'        => "User-Agent: {$userAgent}\r\n",
            'timeout'       => 30,
            'ignore_errors' => true,
        ],
    ]);
    $body = @file_get_contents($url, false, $context);
    if ($body === false) {
        throw new RuntimeException("抓取失敗 {$url}");
    }
    return $body;
}

/** 銀行官網可能是 Big5 編碼；若非 UTF-8 則轉換 */
function toUtf8(string $text): string
{
    if (preg_match('//u', $text) === 1 && strpos($text, '定期存款') !== false) {
        return $text;
    }
    if (function_exists('iconv')) {
        $converted = @iconv('BIG5', 'UTF-8//IGNORE', $text);
        if ($converted !== false && strpos($converted, '定期存款') !== false) {
            return $converted;
        }
    }
    if (function_exists('mb_convert_encoding')) {
        return mb_convert_encoding($text, 'UTF-8', 'BIG5');
    }
    return $text;
}

/* ------------------------------------------------------------------ */

try {
    exit(main($argv ?? []));
} catch (Throwable $e) {
    fwrite(STDERR, '錯誤：' . $e->getMessage() . "\n");
    exit(1);
}
