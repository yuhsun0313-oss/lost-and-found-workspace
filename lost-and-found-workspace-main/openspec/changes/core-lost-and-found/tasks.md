# Tasks

## 1. 新增遺失／拾獲物品與刊登者管理（`item-publishing`）

- [x] 1.1 檢視並確認 `backend/app/Http/Controllers/ItemController.php` 之 `store`、`update` 與 `destroy` 欄位驗證及擁有者／管理員權限規則，確保 `lost`/`found`、聯絡 Email 與圖片必填驗證完整，並以 Laravel Feature Test 驗證建立、編輯、非擁有者 `403` 拒絕及刪除行為通過
- [x] 1.2 確認前端 `frontend/src/views/HomeView.vue` 刊登／編輯表單之類型切換、聯絡人 Gmail 預設帶入與圖片壓縮上傳阻擋提示，並執行 `npm --prefix frontend run build` 與 `npx eslint .` 驗證無建置或 lint 錯誤

## 2. 列表與關鍵字／狀態篩選（`item-discovery-filtering`）

- [x] 2.1 擴充 `ItemController::index`（`GET /api/items`）支援 `keyword`、`type`（`lost`/`found`）、`status`（`pending`/`needs_manual_review`）與 `category` 查詢參數篩選並排除 `completed` 資料，新增 Feature Test 驗證單一與組合篩選及無結果回傳空陣列皆通過
- [x] 2.2 於 `frontend/src/views/HomeView.vue`「校園失物列表」工具列新增輕量類型／狀態／關鍵字篩選控制並與分頁重設及「🔄 重新整理」連動（保留 Hero 單一 AI 搜尋欄），執行 `npm --prefix frontend run build` 與 `npx eslint .` 驗證畫面與程式碼通過檢查

## 3. 認領狀態更新與生命週期（`claim-status-lifecycle`）

- [x] 3.1 驗證 `ItemController` 之認領狀態機（`verifyClaim`、`adminApprove`、`adminReject`、`expireOverdueManualReviews`、`purgeExpiredCompletedItems`），補充 Feature Test（模擬 Ollama VLM 回應與 Mail Fake）驗證 VLM 成功結案（90 天保留）、3 次失敗轉 `needs_manual_review` 不寄信、第 4 次請求回傳 `409`、管理員駁回重置次數及 90 天到期清除皆通過
- [x] 3.2 確認 `frontend/src/components/ClaimVerifyModal.vue`、`frontend/src/views/ItemDetail.vue` 與 `frontend/src/views/AdminDashboard.vue` 之認領驗證次數顯示、結案跳轉與人工審核操作回饋，並執行 `npm --prefix frontend run build` 與 `npx eslint .` 確認前後端介面與狀態同步正常

## 4. 整合驗證

- [x] 4.1 於具備 PHP／Composer／PostgreSQL 或 SQLite 測試環境執行完整後端測試套件（`php artisan test`）與前端完整建置檢查（`npm --prefix frontend run build && npm --prefix frontend run lint`），確認全部測試與靜態檢查通過
