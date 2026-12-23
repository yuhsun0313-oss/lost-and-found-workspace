# Spec Delta

## Purpose

提供失物與招領清單之查詢、分頁、即時重新整理，以及依關鍵字、類型、分類與認領狀態進行篩選的能力，協助使用者快速縮小尋找範圍。

## ADDED Requirements

### Requirement: 公開列表僅呈現未結案物品並支援即時重新整理
系統 SHALL 在公開列表端點回傳所有未結案（`review_status` 非 `completed`）物品，依最新建立項目優先排序，並允許使用者在不整頁重載的情況下觸發清單重新整理。

#### Scenario: 取得公開未結案列表
- **WHEN** 使用者載入首頁或點擊列表「重新整理」按鈕
- **THEN** 系統回傳最新未結案物品陣列（排除 `completed` 紀錄），並更新畫面上顯示的紀錄數與卡片內容

### Requirement: 列表支援關鍵字與類型／狀態／分類篩選
系統 SHALL 支援依 `keyword`（不分大小寫模糊比對品名、分類、地點與說明）、`type`（`lost` 或 `found`）、`status`（`pending` 或 `needs_manual_review`）及 `category` 進行組合篩選。

#### Scenario: 依關鍵字與類型組合篩選
- **WHEN** 使用者輸入關鍵字「水壺」並選擇類型篩選「正在尋找（`lost`）」
- **THEN** 系統僅回傳同時符合關鍵字且類型為 `lost` 的未結案物品，並將列表分頁重設為第 1 頁

#### Scenario: 依認領狀態篩選待人工審核項目
- **WHEN** 使用者選擇狀態篩選為 `needs_manual_review`
- **THEN** 系統僅回傳目前處於人工辨識審核中的未結案物品

#### Scenario: 篩選後無符合資料
- **WHEN** 指定篩選條件查無任何未結案物品
- **THEN** 系統回傳空陣列與 `0 筆紀錄` 提示，不應回傳錯誤狀態碼
