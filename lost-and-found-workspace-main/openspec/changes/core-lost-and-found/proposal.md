# Proposal

## Why

目前「校園 AI 尋物通」雖已具備基本的刊登、AI 語意搜尋與 VLM 認領驗證實作，但專案尚未建立對應的 OpenSpec 核心規格基準，且清單 API（`GET /api/items`）與前台列表仍缺乏「關鍵字 + 失物類型／認領狀態」的結構化篩選與端對端測試覆蓋。建立本變更旨在將「新增遺失／拾獲物品」、「列表與關鍵字／狀態篩選」及「認領狀態更新」定義為清晰、可驗證的系統規格與實作計畫。

## What Changes

- **規範並強化遺失／拾獲物品刊登流程**：明確定義 `lost`（正在尋找）與 `found`（已拾獲）物品建立之必填欄位驗證（品名、分類、地點、聯絡 Gmail、物品圖片）、預設初始狀態（`review_status = pending`、`vlm_fail_count = 0`）與權限控管。
- **補齊列表關鍵字與狀態／類型篩選**：擴充 `GET /api/items` 支援 `keyword`（比對品名、分類、地點、說明）、`type`（`lost` / `found`）、`status`（`pending` / `needs_manual_review`）及 `category` 篩選參數；並於前台列表區保留單一 AI 搜尋欄之餘，提供輕量關鍵字／類型／狀態快速篩選控制與分頁連動。
- **標準化認領狀態更新與轉移規則**：定義 `pending`、`needs_manual_review` 與 `completed` 三種認領狀態的合法轉移（VLM 驗證通過、累計 3 次失敗轉人工審核、管理員審核通過／駁回重置、逾期自動重置與 90 天到期清除），並補齊核心 API 整合測試。

## Capabilities

### New Capabilities
- `item-publishing`: 涵蓋遺失（`lost`）與拾獲（`found`）物品之新增刊登、欄位驗證、圖片壓縮強制規定，以及原刊登者／管理員對刊登中物品之編輯與刪除行為。
- `item-discovery-filtering`: 涵蓋未結案失物列表之載入、重新整理、分頁，以及依關鍵字、物品類型（`lost`/`found`）、分類與認領狀態（`pending`/`needs_manual_review`）進行篩選。
- `claim-status-lifecycle`: 涵蓋透過 VLM 視覺比對或管理員人工審核更新認領狀態（`pending` ↔ `needs_manual_review` → `completed`）、單帳號 3 次驗證上限與駁回重置、郵件通知派送及逾期／90 天保留期滿清理。

### Modified Capabilities
<!-- 目前 openspec/specs/ 尚無既有規格，本變更均為新建基準能力。 -->

## Impact

- **後端程式**：`backend/app/Http/Controllers/ItemController.php`、`backend/app/Models/Item.php`、`backend/routes/api.php`、`backend/tests/Feature/`
- **前端程式**：`frontend/src/views/HomeView.vue`、`frontend/src/views/AdminDashboard.vue`、`frontend/src/views/ItemDetail.vue`、`frontend/src/components/ClaimVerifyModal.vue`
- **資料庫**：`items`、`item_claim_attempts` 資料表查詢與索引利用（無須破壞性結構變更）
