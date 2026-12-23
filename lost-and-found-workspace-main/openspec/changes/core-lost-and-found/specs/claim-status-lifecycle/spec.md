# Spec Delta

## Purpose

規範失物認領與拾獲回報之狀態轉移生命週期，結合 VLM 視覺比對防誤刪、單帳號驗證次數上限、管理員人工審核以及逾期／結案後自動清理機制。

## ADDED Requirements

### Requirement: 透過 VLM 視覺驗證更新認領狀態
系統 SHALL 於認領／回報驗證時強制要求聯絡 Email 與現場物品照片，當 VLM 判定為實物相符且滿足信心門檻與無效畫面防呆檢查時，將物品狀態更新為 `completed`，設定 90 天保留期限並寄發通知信。

#### Scenario: VLM 驗證成功並結案
- **WHEN** 使用者提交正確聯絡 Email 與清晰的現場物品照片，且通過 VLM 與防呆驗證
- **THEN** 系統將 `review_status` 更新為 `completed`、記錄 `completed_at` 與 90 天後之 `completed_delete_deadline`，寄出成功面交通知信，並於公開列表中隱藏該物品

#### Scenario: 無效畫面（全黑／純色／過暗）遭防呆攔截
- **WHEN** 使用者上傳全黑、純色或無法辨識物體的照片
- **THEN** 系統判定驗證失敗並累加該帳號對此物品的失敗次數，不得將狀態更新為 `completed`

### Requirement: 單一帳號 3 次失敗上限與轉人工審核
系統 SHALL 限制每個帳號對同一件物品最多發起 3 次 VLM 驗證；當累計失敗達 3 次時，系統 MUST 將物品狀態轉為 `needs_manual_review`、設定 3 天審核期限，且不寄送任何 Email；後續嘗試不得再觸發 VLM。

#### Scenario: 連續失敗第 3 次轉入人工審核
- **WHEN** 同一帳號對同一物品第 3 次 VLM 驗證仍未通過
- **THEN** 系統將物品 `review_status` 設為 `needs_manual_review`、設定 `manual_review_deadline` 為當前時間加 3 天、拒絕後續 VLM 驗證請求（回傳 `409`），且不寄送任何 Email

### Requirement: 管理員人工審核通過與駁回重置
系統 SHALL 允許管理員檢視並審核處於 `needs_manual_review` 的物品：審核通過時將狀態更新為 `completed`、設定 90 天保留期限並寄發通知信；審核駁回時將狀態恢復為 `pending`、重置該帳號驗證次數為 `0` 並寄發駁回重傳通知信。

#### Scenario: 管理員人工審核駁回並重置次數
- **WHEN** 管理員對 `needs_manual_review` 物品執行人工審核駁回
- **THEN** 系統將該物品 `review_status` 回復為 `pending`、清除期限與原現場證據圖、將申請帳號對此物品的嘗試次數歸零以允許重新驗證 3 次，並寄出駁回通知信給申請驗證者

### Requirement: 逾期人工審核與 90 天結案資料自動清理
系統 SHALL 於讀取清單或執行排程時自動處理逾期（超過 3 天）的人工審核案件（回復為 `pending` 並歸零次數）以及超過 90 天保留期限的 `completed` 物品（永久刪除）。

#### Scenario: 結案滿 90 天後自動清除
- **WHEN** 已結案物品的 `completed_delete_deadline` 已早於當前系統時間
- **THEN** 系統於下次列表讀取或排程檢查時永久刪除該筆物品及其認領嘗試紀錄
