<!DOCTYPE html>
<html lang="zh-TW">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>學習歷程AI助手</title>
    <script src="https://cdn.jsdelivr.net/npm/axios/dist/axios.min.js"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --primary-color: #4e54c8;
            --secondary-color: #8f94fb;
            --success-color: #28a745;
            --warning-color: #ffc107;
            --danger-color: #dc3545;
            --light-color: #f8f9fa;
            --dark-color: #343a40;
            --gradient: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Microsoft JhengHei', 'Segoe UI', Arial, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            padding: 20px;
            color: #333;
        }

        .container {
            max-width: 900px;
            margin: 0 auto;
            background: white;
            border-radius: 20px;
            box-shadow: 0 20px 40px rgba(0,0,0,0.1);
            overflow: hidden;
            position: relative;
        }

        .header {
            background: var(--gradient);
            color: white;
            padding: 30px;
            text-align: center;
            position: relative;
            overflow: hidden;
        }

        .header::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: url('data:image/svg+xml,<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"><defs><pattern id="grain" width="100" height="100" patternUnits="userSpaceOnUse"><circle cx="50" cy="50" r="1" fill="white" opacity="0.1"/></pattern></defs><rect width="100" height="100" fill="url(%23grain)"/></svg>');
        }

        .header h1 {
            font-size: 2.5rem;
            margin-bottom: 10px;
            position: relative;
            z-index: 1;
        }

        .header p {
            font-size: 1.1rem;
            opacity: 0.9;
            position: relative;
            z-index: 1;
        }

        .content {
            padding: 40px;
        }

        .form-group {
            margin-bottom: 25px;
        }

        label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: var(--dark-color);
            font-size: 1rem;
        }

        .input-group {
            position: relative;
        }

        input[type="file"], input[type="text"] {
            width: 100%;
            padding: 15px;
            border: 2px solid #e9ecef;
            border-radius: 10px;
            font-size: 16px;
            transition: all 0.3s ease;
            background: var(--light-color);
        }

        input[type="file"]:focus, input[type="text"]:focus {
            outline: none;
            border-color: var(--primary-color);
            box-shadow: 0 0 0 3px rgba(78, 84, 200, 0.1);
            background: white;
        }

        .file-input-wrapper {
            position: relative;
            display: inline-block;
            width: 100%;
        }

        .file-input-wrapper::after {
            content: '選擇檔案';
            position: absolute;
            right: 5px;
            top: 50%;
            transform: translateY(-50%);
            background: var(--primary-color);
            color: white;
            padding: 8px 15px;
            border-radius: 6px;
            font-size: 14px;
            cursor: pointer;
            transition: background 0.3s ease;
        }

        .file-input-wrapper:hover::after {
            background: var(--secondary-color);
        }

        .btn {
            background: var(--gradient);
            color: white;
            padding: 15px 40px;
            border: none;
            border-radius: 50px;
            cursor: pointer;
            font-size: 18px;
            font-weight: 600;
            transition: all 0.3s ease;
            display: inline-flex;
            align-items: center;
            gap: 10px;
            box-shadow: 0 10px 20px rgba(78, 84, 200, 0.3);
        }

        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 15px 30px rgba(78, 84, 200, 0.4);
        }

        .btn:disabled {
            opacity: 0.6;
            cursor: not-allowed;
            transform: none;
        }

        .btn-txt {
            background: linear-gradient(135deg, #28a745, #20c997);
        }

        .btn-html {
            background: linear-gradient(135deg, #dc3545, #e83e8c);
        }

        .preview {
            margin-top: 30px;
            text-align: center;
            padding: 20px;
            background: var(--light-color);
            border-radius: 15px;
            border: 2px dashed #dee2e6;
            transition: all 0.3s ease;
        }

        .preview:hover {
            border-color: var(--primary-color);
        }

        .preview img {
            max-width: 100%;
            max-height: 300px;
            border-radius: 10px;
            box-shadow: 0 10px 20px rgba(0,0,0,0.1);
        }

        .result {
            margin-top: 30px;
        }

        .report {
            background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
            padding: 30px;
            border-radius: 15px;
            border-left: 5px solid var(--primary-color);
            box-shadow: 0 10px 25px rgba(0,0,0,0.05);
            position: relative;
            overflow: hidden;
        }

        .report::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 3px;
            background: var(--gradient);
        }

        .report h2 {
            color: var(--primary-color);
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .report-content {
            white-space: pre-wrap;
            line-height: 1.8;
            font-size: 16px;
        }

        /* 下載區域樣式 */
        .download-actions {
            background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
            border-radius: 15px;
            padding: 25px;
            margin-top: 30px;
            border: 2px dashed #dee2e6;
        }

        .download-actions h3 {
            color: var(--primary-color);
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 1.3rem;
        }

        .download-buttons {
            display: flex;
            gap: 15px;
            flex-wrap: wrap;
        }

        /* 載入動畫 */
        .loading {
            text-align: center;
            padding: 40px;
        }

        .loader {
            width: 60px;
            height: 60px;
            border: 5px solid #f3f3f3;
            border-top: 5px solid var(--primary-color);
            border-radius: 50%;
            animation: spin 1s linear infinite;
            margin: 0 auto 20px;
        }

        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }

        .loading-text {
            font-size: 18px;
            color: var(--primary-color);
            font-weight: 600;
        }

        .loading-dots::after {
            content: '';
            animation: dots 1.5s steps(5, end) infinite;
        }

        @keyframes dots {
            0%, 20% { content: '.'; }
            40% { content: '..'; }
            60%, 100% { content: '...'; }
        }

        /* 錯誤樣式 */
        .error {
            background: linear-gradient(135deg, #ffeaa7 0%, #fab1a0 100%);
            color: var(--danger-color);
            padding: 20px;
            border-radius: 10px;
            border-left: 5px solid var(--danger-color);
            margin-top: 20px;
        }

        /* 成功樣式 */
        .success {
            background: linear-gradient(135deg, #55efc4 0%, #00b894 100%);
            color: white;
            padding: 15px;
            border-radius: 10px;
            text-align: center;
            margin-top: 20px;
            margin-bottom: 20px;
        }

        .success-ai {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        }

        .success-free {
            background: linear-gradient(135deg, #28a745, #20c997);
        }

        /* 功能特色網格 */
        .feature-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin: 30px 0;
        }

        .feature-card {
            background: white;
            padding: 20px;
            border-radius: 15px;
            text-align: center;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
            transition: transform 0.3s ease;
            border: 1px solid #e9ecef;
        }

        .feature-card:hover {
            transform: translateY(-5px);
        }

        .feature-icon {
            font-size: 2.5rem;
            color: var(--primary-color);
            margin-bottom: 15px;
        }

        .feature-card h3 {
            color: var(--dark-color);
            margin-bottom: 10px;
            font-size: 1.1rem;
        }

        .feature-card p {
            color: #6c757d;
            font-size: 0.9rem;
        }

        /* 浮動動畫 */
        @keyframes float {
            0%, 100% { transform: translateY(0px); }
            50% { transform: translateY(-10px); }
        }

        .floating {
            animation: float 3s ease-in-out infinite;
        }

        /* 脈衝動畫 */
        @keyframes pulse {
            0% { transform: scale(1); }
            50% { transform: scale(1.05); }
            100% { transform: scale(1); }
        }

        .pulse {
            animation: pulse 2s infinite;
        }

        /* 響應式設計 */
        @media (max-width: 768px) {
            .container {
                margin: 10px;
                border-radius: 15px;
            }

            .header {
                padding: 20px;
            }

            .header h1 {
                font-size: 2rem;
            }

            .content {
                padding: 20px;
            }

            .btn {
                width: 100%;
                justify-content: center;
            }

            .download-buttons {
                flex-direction: column;
            }

            .report {
                padding: 20px;
            }

            .preview img {
                max-height: 200px;
            }

            .feature-grid {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 480px) {
            body {
                padding: 10px;
            }

            .header h1 {
                font-size: 1.5rem;
            }

            .header p {
                font-size: 0.9rem;
            }

            input[type="file"], input[type="text"] {
                padding: 12px;
            }

            .report-content {
                font-size: 14px;
            }

            .download-actions {
                padding: 15px;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1><i class="fas fa-robot floating"></i> 學習歷程AI助手</h1>
            <p>透過AI技術，為每位學生的學習旅程提供專業分析與建議</p>
        </div>

        <div class="content">
            <!-- 功能特色網格 -->
            <div class="feature-grid">
                <div class="feature-card">
                    <div class="feature-icon">
                        <i class="fas fa-camera"></i>
                    </div>
                    <h3>智慧拍照</h3>
                    <p>上傳學習瞬間，AI自動分析</p>
                </div>
                <div class="feature-card">
                    <div class="feature-icon">
                        <i class="fas fa-brain"></i>
                    </div>
                    <h3>AI分析</h3>
                    <p>深度學習技術，專業評估</p>
                </div>
                <div class="feature-card">
                    <div class="feature-icon">
                        <i class="fas fa-chart-line"></i>
                    </div>
                    <h3>學習報告</h3>
                    <p>詳細分析報告，即時反饋</p>
                </div>
                <div class="feature-card">
                    <div class="feature-icon">
                        <i class="fas fa-download"></i>
                    </div>
                    <h3>一鍵下載</h3>
                    <p>多格式報告，方便存檔</p>
                </div>
            </div>

            <!-- 表單區域 -->
            <div id="uploadForm">
                @csrf
                <div class="form-group">
                    <label for="image">
                        <i class="fas fa-image"></i> 上傳學習照片
                    </label>
                    <div class="file-input-wrapper">
                        <input type="file" id="image" name="image" accept="image/*" required>
                    </div>
                </div>
                
                <div class="form-group">
                    <label for="context">
                        <i class="fas fa-edit"></i> 學習情境說明
                    </label>
                    <input type="text" id="context" name="context" 
                           placeholder="例如：小明今天的作文課，主題是我的夢想..." required>
                </div>
                
                <button type="button" id="submitBtn" class="btn pulse">
                    <i class="fas fa-magic"></i>
                    <span id="btnText">生成學習報告</span>
                </button>
            </div>

            <div id="preview" class="preview" style="display:none;">
                <h3><i class="fas fa-eye"></i> 圖片預覽</h3>
                <img id="previewImage" src="" alt="Preview">
            </div>

            <div id="result"></div>
        </div>
    </div>

    <script>
        // 圖片預覽功能
        document.getElementById('image').addEventListener('change', function(e) {
            const file = e.target.files[0];
            if (file) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    document.getElementById('previewImage').src = e.target.result;
                    document.getElementById('preview').style.display = 'block';
                    
                    // 添加顯示動畫
                    document.getElementById('preview').style.opacity = '0';
                    document.getElementById('preview').style.transform = 'translateY(20px)';
                    setTimeout(() => {
                        document.getElementById('preview').style.transition = 'all 0.5s ease';
                        document.getElementById('preview').style.opacity = '1';
                        document.getElementById('preview').style.transform = 'translateY(0)';
                    }, 100);
                }
                reader.readAsDataURL(file);
            }
        });

        // 資料解析函數 - 修正 [object Object] 問題
        function parseApiResponse(responseData) {
            console.log('解析回應資料:', responseData);
            
            // 如果已經是字串，直接返回
            if (typeof responseData === 'string') {
                return responseData;
            }
            
            // 如果是物件，嘗試提取有意義的內容
            if (typeof responseData === 'object' && responseData !== null) {
                // 嘗試常見的欄位名稱
                const possibleFields = [
                    'report_content',
                    'analysis_result', 
                    'analysis',
                    'result',
                    'content',
                    'text',
                    'message',
                    'data',
                    'report'
                ];
                
                for (let field of possibleFields) {
                    if (responseData[field] && typeof responseData[field] === 'string') {
                        return responseData[field];
                    }
                    // 如果欄位是物件，遞迴解析
                    if (responseData[field] && typeof responseData[field] === 'object') {
                        const nestedResult = parseApiResponse(responseData[field]);
                        if (nestedResult !== '暫無詳細分析內容') {
                            return nestedResult;
                        }
                    }
                }
                
                // 如果找不到字串欄位，將整個物件格式化顯示
                try {
                    return JSON.stringify(responseData, null, 2);
                } catch (e) {
                    return '無法解析分析結果';
                }
            }
            
            // 預設回傳訊息
            return '暫無詳細分析內容';
        }

        // 表單提交處理 - 使用正確的 API 路徑
        document.getElementById('submitBtn').addEventListener('click', async function(e) {
            e.preventDefault();
            
            const submitBtn = document.getElementById('submitBtn');
            const btnText = document.getElementById('btnText');
            const resultDiv = document.getElementById('result');
            const imageInput = document.getElementById('image');
            const contextInput = document.getElementById('context');
            
            // 驗證表單
            if (!imageInput.files[0]) {
                alert('請選擇要上傳的圖片');
                return;
            }
            
            if (!contextInput.value.trim()) {
                alert('請輸入學習情境說明');
                return;
            }
            
            const formData = new FormData();
            formData.append('file', imageInput.files[0]);
            formData.append('learning_context', contextInput.value);
            formData.append('_token', document.querySelector('input[name="_token"]').value);
            
            // 顯示載入狀態
            submitBtn.disabled = true;
            btnText.innerHTML = 'AI分析中<span class="loading-dots"></span>';
            submitBtn.classList.remove('pulse');
            
            // 顯示載入動畫
            resultDiv.innerHTML = `
                <div class="loading">
                    <div class="loader"></div>
                    <div class="loading-text">AI正在分析學習狀況，請稍候<span class="loading-dots"></span></div>
                </div>
            `;

            // 添加載入動畫進入效果
            resultDiv.style.opacity = '0';
            resultDiv.style.transform = 'translateY(20px)';
            setTimeout(() => {
                resultDiv.style.transition = 'all 0.5s ease';
                resultDiv.style.opacity = '1';
                resultDiv.style.transform = 'translateY(0)';
            }, 100);
            
            try {
                // 重要：使用正確的 API 路徑
                console.log('發送請求到 API...');
                const response = await axios.post('/teacher/learning-assistant/analyze.php', formData, {
                    headers: {
                        'Content-Type': 'multipart/form-data'
                    },
                    timeout: 30000
                });
                
                console.log('API 回應:', response);
                console.log('回應資料:', response.data);
                
                // 成功回應處理
                if (response.data.status === 'success') {
                    const analysisData = response.data.data;
                    const fileInfo = response.data.file_info;
                    const learningContext = response.data.learning_context;
                    const reportSource = response.data.report_source || 'AI';
                    
                    // 使用修正的資料解析函數
                    const reportContent = parseApiResponse(response.data);
                    
                    // 從上下文提取學生姓名和學習類型
                    const studentName = extractStudentName(learningContext || contextInput.value);
                    const learningType = detectLearningTypeFromContext(learningContext || contextInput.value);
                    
                    // 根據來源設定不同的成功樣式
                    const successClass = reportSource.includes('AI') ? 'success-ai' : 'success-free';
                    const sourceText = reportSource.includes('AI') ? 'AI 分析完成' : '免費版本分析完成';
                    
                    resultDiv.innerHTML = `
                        <div class="result">
                            <div class="success ${successClass}">
                                <i class="fas fa-check-circle"></i> ${sourceText}
                            </div>
                            <div class="report">
                                <h2><i class="fas fa-chart-bar"></i> 學習分析報告</h2>
                                <div class="report-content">${reportContent}</div>
                                
                                <!-- 下載按鈕區域 -->
                                <div class="download-actions">
                                    <h3><i class="fas fa-download"></i> 下載報告</h3>
                                    <div class="download-buttons">
                                        <button onclick="downloadReport('txt', '${escapeString(reportContent)}', '${escapeString(studentName)}', '${escapeString(learningType)}')" 
                                                class="btn btn-txt">
                                            <i class="fas fa-file-alt"></i> 下載文字檔 (.txt)
                                        </button>
                                        <button onclick="downloadReport('html', '${escapeString(reportContent)}', '${escapeString(studentName)}', '${escapeString(learningType)}')" 
                                                class="btn btn-html">
                                            <i class="fas fa-file-code"></i> 下載網頁檔 (.html)
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    `;

                } else {
                    // 處理錯誤回應
                    const errorMessage = response.data.error || response.data.message || '分析過程中發生錯誤';
                    resultDiv.innerHTML = `
                        <div class="error">
                            <i class="fas fa-exclamation-triangle"></i> ${errorMessage}
                        </div>
                    `;
                }
            } catch (error) {
                console.error('完整錯誤詳情:', error);
                let errorMessage = '發生未知錯誤，請重試';
                
                if (error.response) {
                    console.log('伺服器回應狀態:', error.response.status);
                    console.log('伺服器回應資料:', error.response.data);
                    
                    if (error.response.status === 422) {
                        errorMessage = '表單驗證失敗，請檢查輸入內容';
                    } else if (error.response.status === 500) {
                        errorMessage = '伺服器內部錯誤 (500)';
                        if (error.response.data && error.response.data.message) {
                            errorMessage += ': ' + error.response.data.message;
                        }
                    } else if (error.response.data && error.response.data.error) {
                        errorMessage = '伺服器錯誤: ' + error.response.data.error;
                    } else if (error.response.data) {
                        // 嘗試從回應資料中提取錯誤訊息
                        const responseError = parseApiResponse(error.response.data);
                        if (responseError !== '暫無詳細分析內容') {
                            errorMessage = responseError;
                        }
                    }
                } else if (error.request) {
                    errorMessage = '無法連接到伺服器，請檢查網路連線';
                } else {
                    errorMessage = '錯誤: ' + error.message;
                }
                
                resultDiv.innerHTML = `
                    <div class="error">
                        <i class="fas fa-exclamation-triangle"></i> ${errorMessage}
                    </div>
                `;
            } finally {
                // 恢復按鈕狀態
                submitBtn.disabled = false;
                btnText.textContent = '生成學習報告';
                submitBtn.classList.add('pulse');
                
                // 添加結果顯示動畫
                const resultContent = resultDiv.querySelector('.result, .error');
                if (resultContent) {
                    resultContent.style.opacity = '0';
                    resultContent.style.transform = 'translateY(20px)';
                    setTimeout(() => {
                        resultContent.style.transition = 'all 0.5s ease';
                        resultContent.style.opacity = '1';
                        resultContent.style.transform = 'translateY(0)';
                    }, 100);
                }
            }
        });


        // 輔助函數：從上下文檢測學習類型
        function detectLearningTypeFromContext(context) {
            if (!context) return '綜合學習';
            const lowerContext = context.toLowerCase();
            if (lowerContext.includes('寫作') || lowerContext.includes('作文')) return '寫作表達';
            if (lowerContext.includes('畫畫') || lowerContext.includes('美術')) return '美術創作';
            if (lowerContext.includes('閱讀') || lowerContext.includes('讀書')) return '閱讀理解';
            if (lowerContext.includes('科學') || lowerContext.includes('實驗')) return '科學探索';
            if (lowerContext.includes('語言') || lowerContext.includes('英文') || lowerContext.includes('閩南語')) return '語言學習';
            return '綜合學習';
        }

        // 輔助函數：從上下文提取學生姓名
        function extractStudentName(context) {
            if (!context) return '學生';
            const nameMatch = context.match(/[\u4e00-\u9fa5]{2,3}/);
            return nameMatch ? nameMatch[0] : '學生';
        }

        // 輔助函數：跳脫字串用於 HTML
        function escapeString(str) {
            const div = document.createElement('div');
            div.appendChild(document.createTextNode(str));
            return div.innerHTML;
        }

        // 輸入框聚焦效果
        document.querySelectorAll('input').forEach(input => {
            input.addEventListener('focus', function() {
                this.style.transform = 'scale(1.02)';
            });
            
            input.addEventListener('blur', function() {
                this.style.transform = 'scale(1)';
            });
        });

        // 初始載入提示
        document.addEventListener('DOMContentLoaded', function() {
            console.log('學習歷程AI助手已載入完成');
            console.log('請上傳圖片並輸入學習情境說明來生成分析報告');
        });
    </script>
</body>
</html>