# 智慧教育管理平台

本專案為一套多角色教育管理系統，包含使用者、會員、老師、管理者四種角色。

## 功能
- 課程管理
- 報名與審核
- 金流流程
- 出勤紀錄
- 授課紀錄
- AI / Webcam 整合功能

## 環境需求
- PHP
- MySQL
- Apache / WAMP / XAMPP
- Composer

## 安裝方式
1. Clone 專案
2. 建立資料庫並匯入 `database/schema.sql`
3. 建立本機設定檔
4. 安裝 Composer 套件
5. 啟動本機伺服器

## 注意事項
- API Key、資料庫帳密、ngrok 設定不包含在 GitHub 中
- 上傳檔案、快取、log 不包含在 GitHub 中
## ffmpeg 安裝說明
本專案部分影音分析功能需使用 ffmpeg。
請自行下載 ffmpeg，並放置於：

teacher/bin/ffmpeg/

或自行設定系統環境變數 PATH。