// 🔧 密碼切換功能修復
// 直接定義全局函數，確保可用
window.togglePasswordVisibility = function(inputId, btn) {
  console.log('🔑 togglePasswordVisibility called:', inputId, btn);
  
  try {
    // 獲取input元素
    var input = document.getElementById(inputId);
    if (!input) {
      console.error('❌ Input element not found:', inputId);
      return;
    }
    
    // 獲取icon元素
    var icon = null;
    if (btn && btn.querySelector) {
      icon = btn.querySelector('i');
    }
    if (!icon) {
      icon = document.getElementById(inputId + '_icon');
    }
    
    // 切換密碼顯示/隱藏
    var isPwd = input.type === 'password';
    input.type = isPwd ? 'text' : 'password';
    console.log('✅ Password type changed to:', input.type);
    
    // 更新icon
    if (icon && icon.classList) {
      if (isPwd) {
        // 密碼 -> 文字，眼睛閉 -> 眼睛開
        icon.classList.remove('bi-eye');
        icon.classList.add('bi-eye-slash');
      } else {
        // 文字 -> 密碼，眼睛開 -> 眼睛閉
        icon.classList.remove('bi-eye-slash');
        icon.classList.add('bi-eye');
      }
      console.log('✅ Icon updated');
    }
  } catch (e) {
    console.error('❌ Error in togglePasswordVisibility:', e);
  }
};

console.log('✅ Password toggle function loaded');
