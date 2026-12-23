# Design

## Context

「校園 AI 尋物通」採用前後端分離架構（Vue 3 SPA + Laravel 12 REST API + PostgreSQL）。目前專案已實作刊登表單、VLM 認領驗證、單帳號 3 次限制及管理後台審核（見 `proposal.md`），但尚有兩個結構缺口：
1. `GET /api/items` 與前台列表尚未提供統一的 `keyword`、`type` 與 `review_status` 篩選機制（首頁目前僅有單一 AI 語意搜尋欄與分類標籤）。
2. 核心 CRUD 與認領狀態轉移流程尚未建立 OpenSpec 規格基準與自動化整合測試（`backend/tests/Feature/` 僅有預設 `ExampleTest.php`）。

## Goals / Non-Goals

**Goals:**
- 在不破壞現有單一 AI 語意搜尋體驗的前提下，讓 `GET /api/items` 原生支援 `keyword`、`type`、`status`、`category` 查詢參數，並於前台列表工具列提供輕量快速篩選器（關鍵字輸入框、類型切換、狀態切換），與後端參數及現有分類／分頁邏輯對齊。
- 檢視並補齊刊登端點（`POST /api/items`）與認領狀態轉移（`verifyClaim`、`adminApprove`、`adminReject`）之邊界檢查，確保所有規格情境可由 Laravel Feature Tests 驗證。

**Non-Goals:**
- 不改變現有 Ollama AI 語意搜尋（`POST /api/ai-match`）Prompt 與 VLM 模型（`qwen2.5vl`）架構。
- 不修改帳號基本資料修改流程（Email／密碼／ID 變更）與主題色系設定。
- 不執行破壞性資料表重建；沿用既有 `items` 與 `item_claim_attempts` 欄位。

## Decisions

### 1. 列表關鍵字與狀態篩選：前後端雙向對齊
- **決策**：後端 `ItemController::index` 接受可選查詢參數 `keyword`、`type`、`status`、`category`，未帶參數時維持回傳全部未結案物品（完全相容既有呼叫端）；前台 `HomeView.vue` 於「校園失物列表」區新增精簡篩選列（類型：`全部 / 已拾獲 / 正在尋找`、狀態：`全部 / 待認領 / 人工辨識中`、列表關鍵字過濾輸入），同步支援即時本地過濾與重新整理。
- **替代方案**：僅在前端記憶體過濾。缺點是無法直接透過 REST API 測試關鍵字與狀態篩選，且資料成長後不易切換為伺服器端篩選。

### 2. 刊登驗證與擁有者識別
- **決策**：保留前端登入檢查與後端 `ItemController::store` 透過 `$request->user('sanctum')` 擷取 `user_id`；對於舊資料（`user_id IS NULL`）維持比對 `publisher_email` 作為擁有者相容機制，並在 `update` 與 `destroy` 強制經由 `auth:sanctum` 保護。
- **替代方案**：強制要求 `POST /api/items` 掛上 `auth:sanctum` middleware。由於既有測試腳本或未帶 Token 情境可能仍存在，先在設計文件記錄相容策略並於 Feature Test 明確驗證已登入／未登入行為。

### 3. 認領狀態更新機制
- **決策**：維持 `review_status` 狀態機由既有專屬動作端點驅動（`POST /api/items/{id}/verify-claim`、`POST /api/admin/items/{id}/approve`、`POST /api/admin/items/{id}/reject`），不開放任意使用者直接 `PATCH` 竄改 `review_status`，以守住 VLM 防誤刪與人工審核門檻。

## Risks / Trade-offs

- **首頁視覺簡潔度與列表篩選器之平衡** → 將列表關鍵字／類型／狀態篩選器收斂於「校園失物列表」標題下方緊湊工具列，避免與上方 Hero 單一 AI 搜尋欄混淆。
- **本機未安裝 PHP CLI 導致測試執行受限** → 於 `tasks.md` 明確標註 Laravel Feature Test 撰寫與於 CI／Docker 容器環境執行 `php artisan test` 的驗證方式。
