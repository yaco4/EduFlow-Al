// 處理個人資料表單提交
document.getElementById('profileForm')?.addEventListener('submit', function(e) {
    e.preventDefault();

    // 顯示載入狀態
    const submitBtn = this.querySelector('button[type="submit"]');
    const originalBtnText = submitBtn.innerHTML;
    submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i>處理中...';
    submitBtn.disabled = true;

    // 收集表單數據
    const formData = new FormData(this);
    
    // 添加操作標識
    formData.append('update_profile', '1');

    fetch('account_management.php', {
        method: 'POST',
        body: formData,
        headers: {
            'X-Requested-With': 'XMLHttpRequest'
        }
    })
    .then(response => {
        // 首先檢查狀態碼
        if (!response.ok) {
            throw new Error(`HTTP error! status: ${response.status}`);
        }
        // 檢查內容類型是否為JSON
        const contentType = response.headers.get('content-type');
        if (!contentType || !contentType.includes('application/json')) {
            return response.text().then(text => {
                throw new Error(`非JSON響應: ${text.substring(0, 100)}...`);
            });
        }
        return response.json();
    })
    .then(data => {
        const toast = new bootstrap.Toast(document.getElementById('profileToast'));
        const toastMessage = document.getElementById('profileToastMessage');

        if (data.success) {
            toastMessage.textContent = data.message || '個人資料已更新';
            document.getElementById('profileToast').classList.remove('bg-danger');
            document.getElementById('profileToast').classList.add('bg-success');
        } else {
            toastMessage.textContent = data.message || '更新失敗';
            document.getElementById('profileToast').classList.remove('bg-success');
            document.getElementById('profileToast').classList.add('bg-danger');
        }
        
        toast.show();
    })
    .catch(error => {
        console.error('Error:', error);
        const toast = new bootstrap.Toast(document.getElementById('profileToast'));
        document.getElementById('profileToastMessage').textContent = '操作失敗: ' + 
        (error.message || '請檢查網路連線或重新登入');
        document.getElementById('profileToast').classList.remove('bg-success');
        document.getElementById('profileToast').classList.add('bg-danger');
        toast.show();

        // 如果是未授權錯誤，可能是會話過期，重新導向到登入頁
        if (error.message.includes('401')) {
            setTimeout(() => {
                window.location.href = 'login.php';
            }, 2000);
        }
    })
    .finally(() => {
        submitBtn.innerHTML = originalBtnText;
        submitBtn.disabled = false;
    });
});

// 處理密碼修改表單提交
document.getElementById('passwordForm')?.addEventListener('submit', function(e) {
    e.preventDefault();

    // 顯示載入狀態
    const submitBtn = this.querySelector('button[type="submit"]');
    const originalBtnText = submitBtn.innerHTML;
    submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i>處理中...';
    submitBtn.disabled = true;

    // 收集表單數據
    const formData = new FormData(this);
    
    // 添加操作標識
    formData.append('update_password', '1');

    fetch('account_management.php', {
        method: 'POST',
        body: formData,
        headers: {
            'X-Requested-With': 'XMLHttpRequest'
        }
    })
    .then(response => {
        if (!response.ok) {
            throw new Error(`HTTP error! status: ${response.status}`);
        }
        const contentType = response.headers.get('content-type');
        if (!contentType || !contentType.includes('application/json')) {
            return response.text().then(text => {
                throw new Error(`非JSON響應: ${text.substring(0, 100)}...`);
            });
        }
        return response.json();
    })
    .then(data => {
        const toast = new bootstrap.Toast(document.getElementById('passwordToast'));
        const toastMessage = document.getElementById('passwordToastMessage');
        
        if (data.success) {
            toastMessage.textContent = data.message || '密碼已更新';
            document.getElementById('passwordToast').classList.remove('bg-danger');
            document.getElementById('passwordToast').classList.add('bg-success');
            
            // 清空密碼欄位
            this.querySelector('#new_password').value = '';
            this.querySelector('#confirm_password').value = '';
        } else {
            toastMessage.textContent = data.message || '更新失敗';
            document.getElementById('passwordToast').classList.remove('bg-success');
            document.getElementById('passwordToast').classList.add('bg-danger');
        }
        
        toast.show();
    })
    .catch(error => {
        console.error('Error:', error);
        const toast = new bootstrap.Toast(document.getElementById('passwordToast'));
        document.getElementById('passwordToastMessage').textContent = '操作失敗: ' + 
        (error.message || '請檢查網路連線或重新登入');
        document.getElementById('passwordToast').classList.remove('bg-success');
        document.getElementById('passwordToast').classList.add('bg-danger');
        toast.show();

        if (error.message.includes('401')) {
            setTimeout(() => {
                window.location.href = 'login.php';
            }, 2000);
        }
    })
    .finally(() => {
        submitBtn.innerHTML = originalBtnText;
        submitBtn.disabled = false;
    });
});

// 密碼強度即時檢查
document.getElementById('new_password')?.addEventListener('input', function() {
    const password = this.value;
    const strengthText = document.createElement('small');
    
    if (password.length === 0) {
        this.nextElementSibling?.remove();
        return;
    }
    
    let strength = 0;
    if (password.length >= 8) strength++;
    if (/[A-Z]/.test(password)) strength++;
    if (/[0-9]/.test(password)) strength++;
    
    let message = '';
    let color = 'text-danger';
    
    switch (strength) {
        case 3:
            message = '強度：強';
            color = 'text-success';
            break;
        case 2:
            message = '強度：中';
            color = 'text-warning';
            break;
        default:
            message = '強度：弱 (需至少8字元，含大寫字母和數字)';
    }
    
    const existingHint = this.nextElementSibling;
    if (existingHint && existingHint.tagName === 'SMALL') {
        existingHint.className = `form-text ${color}`;
        existingHint.textContent = message;
    } else {
        strengthText.className = `form-text ${color}`;
        strengthText.textContent = message;
        this.after(strengthText);
    }

// 確保頁面加載時正確初始化標籤頁
document.addEventListener('DOMContentLoaded', function() {
  // 保留 Tab 切換功能，但不再強制修改預設狀態
  const tabEls = document.querySelectorAll('button[data-bs-toggle="tab"]');
  tabEls.forEach(tabEl => {
    tabEl.addEventListener('click', function() {
      // 點擊時切換 Tab，不影響預設加載
      const targetTab = this.getAttribute('data-bs-target');
    });
  });
});
    
    // 為標籤切換添加點擊事件處理程序
    document.querySelectorAll('.nav-link[data-bs-toggle="tab"]').forEach(tab => {
        tab.addEventListener('click', function() {
            const target = this.getAttribute('data-bs-target');
            // 更新URL但不重新加載頁面
            history.pushState(null, null, `?tab=${target.substring(1)}`);
        });
    });
});