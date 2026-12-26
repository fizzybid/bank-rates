# 六家銀行新台幣利率變化與圖表（2001 年至今）

2001 年 1 月至今，第一、臺灣、華南、土地、彰化銀行與合作金庫的新台幣一般存款牌告年利率（%），涵蓋：

- 定期存款：1個月、3個月、6個月、9個月、1年、2年、3年（固定／機動）
- 定期儲蓄存款：1年、2年、3年（固定／機動）

不含大額存款、優利專案與數位帳戶優惠。

## 線上圖表（GitHub Pages）

`index.html` 讀取六家銀行的 JSON 資料檔繪製 RWD 階梯圖，
固定與機動利率在同一張圖，可選擇銀行、存款種類、期別與顯示期間。啟用 GitHub Pages（Settings → Pages →
Deploy from a branch → `main` / root）後即可在網路上開啟。

也可帶參數指定預設選項，例如 `index.html?bank=taiwan&type=time_deposit&tenor=3m&range=10`。

## 檔案

| 檔案 | 說明 |
|---|---|
| `index.html` | 線上圖表（GitHub Pages／Cloudflare Pages，讀取六個 JSON 資料檔） |
| `First.json` | 第一銀行利率資料（變化紀錄） |
| `Taiwan.json` | 臺灣銀行利率資料（變化紀錄） |
| `Huanan.json` | 華南銀行利率資料（變化紀錄） |
| `Land.json` | 土地銀行利率資料（變化紀錄，央行歷史自 2008 年 11 月起） |
| `Changhwa.json` | 彰化銀行利率資料（變化紀錄，央行歷史僅至 2008 年 11 月，其後為目前牌告） |
| `Cooperative.json` | 合作金庫利率資料（變化紀錄） |
| `BankRates.php` | 抓取／更新利率：檢查六家銀行牌告，有變化才新增一筆到對應 JSON |
| `Chart.php` | PHP 版圖表（需 PHP 伺服器，讀取六個 JSON 資料檔） |
| `.github/workflows/update-rates.yml` | GitHub Actions：每天自動執行更新程式並 commit |

## 自動更新

GitHub Actions 每天台灣時間 08:30 執行 `php BankRates.php`：
抓六家銀行目前牌告與對應 JSON 最後一筆比對，有變化才新增紀錄並 commit，
GitHub Pages 圖表隨即顯示最新資料。也可在 Actions 頁面手動觸發
（Update First Bank rates → Run workflow）。


## 本機執行

```bash
php BankRates.php          # 檢查並更新六家銀行 JSON
php BankRates.php --bank=huanan  # 只處理華南銀行（first|taiwan|huanan|land|changhwa|cooperative）
php BankRates.php --rebuild # 重新抓取 2001 年至今歷史重建
php -S localhost:8000           # 開啟 http://localhost:8000/Chart.php
```

## LINE 通知（選用）

在程式同資料夾放 `config.php`（在其中定義 `LINEMsg($flag, $message)`），
利率變化時會自動以 LINE 通知：預設 `--line=0` 僅通知管理者，`--line=1` 通知
`line-db.json` 中所有已登錄使用者，`--line=off` 關閉。沒有 `config.php` 時自動略過。
`config.php` 內含 LINE Token，已列入 `.gitignore`，請勿上傳到公開 repo。

## 資料來源

- 歷史：中央銀行開放資料「五大銀行存放款利率歷史月資料」
  （https://www.cbc.gov.tw/public/data/OpenData/A13Rate.csv），月資料，
  歷史紀錄日期為年月。
- 目前牌告：第一銀行（https://ebank.firstbank.com.tw/BATcpibWeb/html/FQ1001.html）、
  臺灣銀行（https://rate.bot.com.tw/twd）官網牌告；華南、土地、彰化、合作金庫為
  中央銀行各金融機構牌告利率（https://www.cbc.gov.tw/public/data/OpenData/Rate.csv）。

實際利率以各銀行公告為準。本專案與各銀行、中央銀行無關。
