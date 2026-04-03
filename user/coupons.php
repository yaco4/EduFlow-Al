<?php
session_start();

// 檢查用戶是否已登入，若未登入則重定向到首頁
if (!isset($_SESSION["login"])) {
    header("Location: index.php");
    exit();
}

// 從會話中獲取用戶資料
$user_data = $_SESSION["login"];
$mem_id = $user_data["mem_id"];

require_once __DIR__ . '/db_connect.php';

// 提前宣告訊息變數，避免未定義通知
$message = '';
$error   = '';

// 獲取用戶的所有可用優惠券
function get_available_coupons($mem_id) {
    global $conn;
    
    $sql = "SELECT c.*, 
                   CASE WHEN uc.coupon_id IS NOT NULL THEN 1 ELSE 0 END AS is_claimed
            FROM coupons c
            LEFT JOIN user_coupons uc 
                   ON c.coupon_id = uc.coupon_id 
                  AND uc.mem_id = ?
            WHERE c.expire_date >= CURDATE()
              AND (c.quantity > 0 OR c.quantity IS NULL OR uc.coupon_id IS NOT NULL)
            ORDER BY c.expire_date ASC";
    
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $mem_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $coupons = [];
    while ($row = $result->fetch_assoc()) {
        $coupons[] = $row;
    }
    
    $stmt->close();
    
    return $coupons;
}

// 獲取用戶已領取的優惠券
function get_user_coupons($mem_id) {
    global $conn;
    
    $sql = "SELECT c.*, uc.claimed_date, uc.used_date, uc.status
            FROM user_coupons uc
            JOIN coupons c ON uc.coupon_id = c.coupon_id
            WHERE uc.mem_id = ?
            ORDER BY uc.status ASC, c.expire_date ASC";
    
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $mem_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $coupons = [];
    while ($row = $result->fetch_assoc()) {
        $coupons[] = $row;
    }
    
    $stmt->close();
    
    return $coupons;
}

// 處理用戶領取優惠券
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["claim_coupon"])) {
    global $conn;
    $coupon_id = (int)$_POST["coupon_id"];
    
    // 檢查優惠券是否存在且有效
    $sql = "SELECT * 
            FROM coupons 
            WHERE coupon_id = ? 
              AND expire_date >= CURDATE() 
              AND (quantity > 0 OR quantity IS NULL)";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $coupon_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        $coupon = $result->fetch_assoc();
        
        // 檢查用戶是否已領取過此優惠券
        $sql = "SELECT * 
                FROM user_coupons 
                WHERE mem_id = ? AND coupon_id = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ii", $mem_id, $coupon_id);
        $stmt->execute();
        $user_coupon_result = $stmt->get_result();
        
        if ($user_coupon_result->num_rows > 0) {
            $error = "您已領取過此優惠券！";
        } else {
            // 領取優惠券
            $sql = "INSERT INTO user_coupons (mem_id, coupon_id, claimed_date, status) 
                    VALUES (?, ?, NOW(), 'active')";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("ii", $mem_id, $coupon_id);
            
            if ($stmt->execute()) {
                // 如果優惠券有數量限制，減少可用數量
                if ($coupon["quantity"] !== null) {
                    $sql = "UPDATE coupons 
                            SET quantity = quantity - 1 
                            WHERE coupon_id = ? AND quantity > 0";
                    $stmt = $conn->prepare($sql);
                    $stmt->bind_param("i", $coupon_id);
                    $stmt->execute();
                }
                
                $message = "優惠券領取成功！";
            } else {
                $error = "領取失敗：" . $conn->error;
            }
        }
    } else {
        $error = "優惠券不存在或已過期！";
    }
    
    $stmt->close();
}

// 處理用戶使用優惠券
// 處理用戶使用優惠券
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["use_coupon"])) {
    global $conn;
    $coupon_id = (int)$_POST["coupon_id"];
    
    // 檢查優惠券是否存在且用戶已領取且未使用
    $sql = "SELECT * 
            FROM user_coupons 
            WHERE mem_id = ? 
              AND coupon_id = ? 
              AND status = 'active'";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("ii", $mem_id, $coupon_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        // 標記為已使用
        $sql = "UPDATE user_coupons 
                SET used_date = NOW(), status = 'used' 
                WHERE mem_id = ? AND coupon_id = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ii", $mem_id, $coupon_id);
        
        if ($stmt->execute()) {
            $message = "優惠券使用成功！";
        } else {
            $error = "使用失敗：" . $conn->error;
        }
    } else {
        $error = "優惠券不存在或已被使用！";
    }
    
    $stmt->close();
}
// 顯示優惠券詳情
$coupon_details = null;
// 顯示優惠券詳情
$coupon_details = null;
if (isset($_GET["view_coupon"])) {
    global $conn;
    $coupon_id = (int)$_GET["view_coupon"];
    
    $sql = "SELECT c.*, uc.claimed_date, uc.used_date, uc.status
            FROM coupons c
            LEFT JOIN user_coupons uc 
                   ON c.coupon_id = uc.coupon_id 
                  AND uc.mem_id = ?
            WHERE c.coupon_id = ?";
            
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("ii", $mem_id, $coupon_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        $coupon_details = $result->fetch_assoc();
    }
    $stmt->close();
}

// 確定當前頁籤
$active_tab = "available";
if (isset($_GET["tab"]) && $_GET["tab"] === "my_coupons") {
    $active_tab = "my_coupons";
}

// 獲取優惠券數據
$available_coupons = get_available_coupons($mem_id);
$user_coupons      = get_user_coupons($mem_id);
?>
<!DOCTYPE html>
<html lang="zh-Hant-TW">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>我的優惠券 | 會員中心</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.1/dist/css/bootstrap.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.1/dist/js/bootstrap.bundle.min.js"></script>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons/font/bootstrap-icons.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/animate.css/4.1.1/animate.min.css">
    <link rel="stylesheet" href="style.css">
    <!-- 引入外部CSS檔案 -->
    <link rel="stylesheet" href="coupons.css">
</head>
<body>
    <?php include 'navbar.php'; ?>

    <!-- 優惠券內容 -->
    <section class="coupon-section">
        <div class="container">
            <!-- 麵包屑導航 -->
            <nav aria-label="breadcrumb" class="animate__animated animate__fadeIn">
                <ol class="breadcrumb">
                    <li class="breadcrumb-item"><a href="index.php">首頁</a></li>
                    <li class="breadcrumb-item active" aria-current="page">我的優惠券</li>
                </ol>
            </nav>
            
            <!-- 優惠券頁面頭部 -->
            <div class="coupon-header text-center animate__animated animate__fadeIn">
                <div class="coupon-icon animate__animated animate__zoomIn animate__delay-1s">
                    <i class="bi bi-ticket-perforated"></i>
                </div>
                <h1>優惠券中心</h1>
                <p>探索專屬您的優惠券，立即領取並享受折扣優惠！</p>
            </div>

            <!-- 顯示訊息 -->
            <?php if (!empty($message)): ?>
                <div class="alert alert-success alert-dismissible fade show animate__animated animate__fadeInUp" role="alert">
                    <i class="bi bi-check-circle-fill me-2"></i> <?php echo htmlspecialchars($message); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>

            <?php if (!empty($error)): ?>
                <div class="alert alert-danger alert-dismissible fade show animate__animated animate__fadeInUp" role="alert">
                    <i class="bi bi-exclamation-triangle-fill me-2"></i> <?php echo htmlspecialchars($error); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>
            
            <!-- 優惠券統計卡片 -->
            <div class="row mb-4 animate__animated animate__fadeInUp animate__delay-1s">
                <div class="col-md-4 mb-4">
                    <div class="card-effect p-4 bg-white rounded-3 shadow-sm text-center">
                        <div class="mb-3">
                            <span class="display-6 text-primary"><i class="bi bi-ticket-perforated"></i></span>
                        </div>
                        <h5>可領取優惠券</h5>
                        <p class="text-muted"><?php echo count($available_coupons); ?> 張可用</p>
                    </div>
                </div>
                <div class="col-md-4 mb-4">
                    <div class="card-effect p-4 bg-white rounded-3 shadow-sm text-center">
                        <div class="mb-3">
                            <span class="display-6 text-success"><i class="bi bi-ticket-detailed"></i></span>
                        </div>
                        <h5>我的優惠券</h5>
                        <?php
                        $active_coupon_count = 0;
                        foreach ($user_coupons as $coupon) {
                            if ($coupon["status"] === "active") {
                                $active_coupon_count++;
                            }
                        }
                        ?>
                        <p class="text-muted"><?php echo $active_coupon_count; ?> 張未使用</p>
                    </div>
                </div>
                <div class="col-md-4 mb-4">
                    <div class="card-effect p-4 bg-white rounded-3 shadow-sm text-center">
                        <div class="mb-3">
                            <span class="display-6 text-warning"><i class="bi bi-calendar-check"></i></span>
                        </div>
                        <h5>即將到期</h5>
                        <?php
                        $expiring_soon_count = 0;
                        $today = new DateTime();
                        $seven_days_later = (new DateTime())->modify('+7 days');
                        
                        foreach ($user_coupons as $coupon) {
                            if ($coupon["status"] === "active") {
                                $expire_date = new DateTime($coupon["expire_date"]);
                                if ($expire_date > $today && $expire_date <= $seven_days_later) {
                                    $expiring_soon_count++;
                                }
                            }
                        }
                        ?>
                        <p class="text-muted"><?php echo $expiring_soon_count; ?> 張將在7天內到期</p>
                    </div>
                </div>
            </div>
            
            <!-- 優惠券詳情視窗 -->
            <?php if ($coupon_details): ?>
                <div class="coupon-details mb-4 animate__animated animate__fadeIn">
                    <div class="card shadow-sm">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <h5 class="m-0">優惠券詳情</h5>
                            <a href="coupons.php<?php echo $active_tab === 'my_coupons' ? '?tab=my_coupons' : ''; ?>" class="btn-close"></a>
                        </div>
                        <div class="card-body">
                            <div class="row">
                                <div class="col-md-8">
                                    <h4><?php echo htmlspecialchars($coupon_details["coupon_name"]); ?></h4>
                                    <p class="text-muted"><?php echo htmlspecialchars($coupon_details["coupon_code"]); ?></p>
                                    <div class="coupon-value mb-3">
                                        <?php if ($coupon_details["discount_type"] === "percent"): ?>
                                            <span class="badge bg-success"><?php echo (int)$coupon_details["discount_value"]; ?>% 折扣</span>
                                        <?php else: ?>
                                            <span class="badge bg-success">NT$<?php echo (int)$coupon_details["discount_value"]; ?> 折扣</span>
                                        <?php endif; ?>
                                    </div>
                                    <p><?php echo nl2br(htmlspecialchars($coupon_details["description"])); ?></p>
                                    <div class="coupon-dates">
                                        <p><i class="bi bi-calendar me-2"></i>有效期限：<?php echo date('Y-m-d', strtotime($coupon_details["expire_date"])); ?></p>
                                        <?php if (!empty($coupon_details["claimed_date"])): ?>
                                            <p><i class="bi bi-calendar-check me-2"></i>領取日期：<?php echo date('Y-m-d', strtotime($coupon_details["claimed_date"])); ?></p>
                                        <?php endif; ?>
                                        <?php if (!empty($coupon_details["used_date"])): ?>
                                            <p><i class="bi bi-calendar-x me-2"></i>使用日期：<?php echo date('Y-m-d', strtotime($coupon_details["used_date"])); ?></p>
                                        <?php endif; ?>
                                    </div>
                                    <div class="coupon-conditions mt-3">
                                        <h6>使用條件</h6>
                                        <ul>
                                            <?php if ($coupon_details["min_purchase"] > 0): ?>
                                                <li>最低消費金額：NT$<?php echo (int)$coupon_details["min_purchase"]; ?></li>
                                            <?php endif; ?>
                                            <?php if (!empty($coupon_details["usage_restriction"])): ?>
                                                <li><?php echo htmlspecialchars($coupon_details["usage_restriction"]); ?></li>
                                            <?php endif; ?>
                                            <li>每位會員限領一次</li>
                                        </ul>
                                    </div>
                                </div>
                                <div class="col-md-4 text-center">
                                    <div class="coupon-qr mb-3">
                                        <img src="https://api.qrserver.com/v1/create-qr-code/?size=150x150&data=<?php echo urlencode($coupon_details["coupon_code"]); ?>" alt="QR Code" class="img-fluid">
                                    </div>
                                    <div class="coupon-status mb-3">
                                        <?php if (!empty($coupon_details["status"])): ?>
                                            <?php if ($coupon_details["status"] === "active"): ?>
                                                <span class="badge bg-success">可使用</span>
                                            <?php elseif ($coupon_details["status"] === "used"): ?>
                                                <span class="badge bg-secondary">已使用</span>
                                            <?php else: ?>
                                                <span class="badge bg-danger">已過期</span>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <?php if (!empty($coupon_details["claimed_date"])): ?>
                                                <span class="badge bg-info">已領取</span>
                                            <?php else: ?>
                                                <span class="badge bg-warning">未領取</span>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </div>
                                    <?php if (empty($coupon_details["status"]) && empty($coupon_details["claimed_date"])): ?>
                                        <form method="POST" action="">
                                            <input type="hidden" name="coupon_id" value="<?php echo (int)$coupon_details["coupon_id"]; ?>">
                                            <button type="submit" name="claim_coupon" class="btn btn-primary btn-sm">領取優惠券</button>
                                        </form>
                                    <?php elseif (!empty($coupon_details["status"]) && $coupon_details["status"] === "active"): ?>
                                        <form method="POST" action="">
                                            <input type="hidden" name="coupon_id" value="<?php echo (int)$coupon_details["coupon_id"]; ?>">
                                            <button type="submit" name="use_coupon" class="btn btn-success btn-sm">使用優惠券</button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
            
            <!-- 分頁切換選單 -->
            <ul class="nav nav-tabs mb-4 animate__animated animate__fadeInUp" id="couponTabs" role="tablist">
                <li class="nav-item" role="presentation">
                    <a class="nav-link <?php echo ($active_tab === 'available') ? 'active' : ''; ?>" id="available-tab" data-bs-toggle="tab" href="#available-coupons" role="tab" aria-controls="available-coupons" aria-selected="<?php echo ($active_tab === 'available') ? 'true' : 'false'; ?>">
                        <i class="bi bi-ticket-perforated-fill me-2"></i>可領取優惠券
                    </a>
                </li>
                <li class="nav-item" role="presentation">
                    <a class="nav-link <?php echo ($active_tab === 'my_coupons') ? 'active' : ''; ?>" id="my-coupons-tab" data-bs-toggle="tab" href="#my-coupons" role="tab" aria-controls="my-coupons" aria-selected="<?php echo ($active_tab === 'my_coupons') ? 'true' : 'false'; ?>">
                        <i class="bi bi-ticket-detailed-fill me-2"></i>我的優惠券
                    </a>
                </li>
            </ul>
            
            <!-- 分頁內容 -->
            <div class="tab-content" id="couponTabsContent">
                <!-- 可領取優惠券 -->
                <div class="tab-pane fade <?php echo ($active_tab === 'available') ? 'show active' : ''; ?>" id="available-coupons" role="tabpanel" aria-labelledby="available-tab">
                    <?php if (empty($available_coupons)): ?>
                        <div class="text-center py-5">
                            <i class="bi bi-ticket-perforated display-1 text-muted"></i>
                            <h4 class="mt-3 text-muted">目前沒有可領取的優惠券</h4>
                            <p>請稍後再查看或參與活動獲取專屬優惠！</p>
                        </div>
                    <?php else: ?>
                        <div class="row">
                            <?php foreach ($available_coupons as $coupon): ?>
                                <div class="col-lg-6 mb-4">
                                    <div class="coupon-card">
                                        <div class="coupon-container">
                                            <div class="coupon-left">
                                                <div class="coupon-discount">
                                                    <?php if ($coupon["discount_type"] === "percent"): ?>
                                                        <span class="discount-value"><?php echo (int)$coupon["discount_value"]; ?>%</span>
                                                        <span class="discount-label">折扣</span>
                                                    <?php else: ?>
                                                        <span class="discount-value">$<?php echo (int)$coupon["discount_value"]; ?></span>
                                                        <span class="discount-label">折價</span>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                            <div class="coupon-divider">
                                                <div class="divider-circles"></div>
                                            </div>
                                            <div class="coupon-right">
                                                <h5 class="coupon-title"><?php echo htmlspecialchars($coupon["coupon_name"]); ?></h5>
                                                <p class="coupon-description">
                                                    <?php 
                                                    $desc = $coupon["description"] ?? '';
                                                    echo htmlspecialchars(mb_substr($desc, 0, 50)) . (mb_strlen($desc) > 50 ? '...' : '');
                                                    ?>
                                                </p>
                                                <div class="coupon-footer">
                                                    <div class="coupon-expiry">
                                                        <i class="bi bi-clock"></i> 
                                                        到期：<?php echo date('Y-m-d', strtotime($coupon["expire_date"])); ?>
                                                    </div>
                                                    <div class="coupon-actions">
                                                        <a href="coupons.php?view_coupon=<?php echo (int)$coupon["coupon_id"]; ?>" class="btn btn-sm btn-outline-secondary me-2">詳情</a>
                                                        <?php if (empty($coupon["is_claimed"])): ?>
                                                            <form method="POST" action="" class="d-inline">
                                                                <input type="hidden" name="coupon_id" value="<?php echo (int)$coupon["coupon_id"]; ?>">
                                                                <button type="submit" name="claim_coupon" class="btn btn-sm btn-primary">領取</button>
                                                            </form>
                                                        <?php else: ?>
                                                            <span class="badge bg-info">已領取</span>
                                                        <?php endif; ?>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
                
                <!-- 我的優惠券 -->
                <div class="tab-pane fade <?php echo ($active_tab === 'my_coupons') ? 'show active' : ''; ?>" id="my-coupons" role="tabpanel" aria-labelledby="my-coupons-tab">
                    <?php if (empty($user_coupons)): ?>
                        <div class="text-center py-5">
                            <i class="bi bi-ticket-detailed display-1 text-muted"></i>
                            <h4 class="mt-3 text-muted">您尚未領取任何優惠券</h4>
                            <p>請前往「可領取優惠券」頁面獲取優惠！</p>
                        </div>
                    <?php else: ?>
                        <div class="my-coupons-filter mb-4">
                            <div class="btn-group" role="group">
                                <button type="button" class="btn btn-outline-primary active filter-btn" data-filter="all">全部</button>
                                <button type="button" class="btn btn-outline-success filter-btn" data-filter="active">可使用</button>
                                <button type="button" class="btn btn-outline-secondary filter-btn" data-filter="used">已使用</button>
                                <button type="button" class="btn btn-outline-danger filter-btn" data-filter="expired">已過期</button>
                            </div>
                        </div>
                        
                        <div class="row">
                            <?php foreach ($user_coupons as $coupon): 
                                // 檢查是否過期
                                $is_expired = false;
                                $today = new DateTime();
                                $expire_date = new DateTime($coupon["expire_date"]);
                                if ($expire_date < $today && $coupon["status"] === "active") {
                                    $is_expired = true;
                                }
                                
                                // 決定顯示類別（供 JS 過濾使用）
                                if ($coupon["status"] === "active" && !$is_expired) {
                                    $filter_class = "all active";
                                } elseif ($coupon["status"] === "used") {
                                    $filter_class = "all used";
                                } else {
                                    $filter_class = "all expired";
                                }
                            ?>
                                <div class="col-lg-6 mb-4 coupon-item <?php echo $filter_class; ?>">
                                    <div class="coupon-card <?php echo $is_expired ? 'expired' : ($coupon["status"] === "used" ? 'used' : ''); ?>">
                                        <div class="coupon-container">
                                            <div class="coupon-left">
                                                <div class="coupon-discount">
                                                    <?php if ($coupon["discount_type"] === "percent"): ?>
                                                        <span class="discount-value"><?php echo (int)$coupon["discount_value"]; ?>%</span>
                                                        <span class="discount-label">折扣</span>
                                                    <?php else: ?>
                                                        <span class="discount-value">$<?php echo (int)$coupon["discount_value"]; ?></span>
                                                        <span class="discount-label">折價</span>
                                                    <?php endif; ?>
                                                </div>
                                                <?php if ($coupon["status"] === "used"): ?>
                                                    <div class="coupon-stamp">已使用</div>
                                                <?php elseif ($is_expired): ?>
                                                    <div class="coupon-stamp">已過期</div>
                                                <?php endif; ?>
                                            </div>
                                            <div class="coupon-divider">
                                                <div class="divider-circles"></div>
                                            </div>
                                            <div class="coupon-right">
                                                <h5 class="coupon-title"><?php echo htmlspecialchars($coupon["coupon_name"]); ?></h5>
                                                <p class="coupon-description">
                                                    <?php 
                                                    $desc = $coupon["description"] ?? '';
                                                    echo htmlspecialchars(mb_substr($desc, 0, 50)) . (mb_strlen($desc) > 50 ? '...' : '');
                                                    ?>
                                                </p>
                                                <div class="coupon-footer">
                                                    <div class="coupon-expiry">
                                                        <i class="bi bi-clock"></i> 
                                                        到期：<?php echo date('Y-m-d', strtotime($coupon["expire_date"])); ?>
                                                    </div>
                                                    <div class="coupon-actions">
                                                        <a href="coupons.php?tab=my_coupons&view_coupon=<?php echo (int)$coupon["coupon_id"]; ?>" class="btn btn-sm btn-outline-secondary">詳情</a>
                                                        <?php if ($coupon["status"] === "active" && !$is_expired): ?>
                                                            <form method="POST" action="" class="d-inline">
                                                                <input type="hidden" name="coupon_id" value="<?php echo (int)$coupon["coupon_id"]; ?>">
                                                                <button type="submit" name="use_coupon" class="btn btn-sm btn-success">使用</button>
                                                            </form>
                                                        <?php endif; ?>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </section>

    <!-- 頁腳區塊 -->
    <footer class="footer bg-dark text-white py-5">
        <div class="container">
            <div class="row">
                <!-- 品牌資訊 -->
                <div class="col-md-4 mb-4 mb-md-0">
                    <h5>關於我們</h5>
                    <p>提供最優質的游泳訓練和課程，致力於幫助每個學員成為更好的泳者。</p>
                    <div class="social-links mt-3">
                        <a href="#" class="me-2"><i class="bi bi-facebook"></i></a>
                        <a href="#" class="me-2"><i class="bi bi-instagram"></i></a>
                        <a href="#" class="me-2"><i class="bi bi-youtube"></i></a>
                        <a href="#" class="me-2"><i class="bi bi-line"></i></a>
                    </div>
                </div>
                
                <!-- 聯絡資訊 -->
                <div class="col-md-4 mb-4 mb-md-0">
                    <h5>聯絡資訊</h5>
                    <ul class="list-unstyled">
                        <li><i class="bi bi-geo-alt me-2"></i>台北市大安區復興南路一段390號</li>
                        <li><i class="bi bi-telephone me-2"></i>(02) 1234-5678</li>
                        <li><i class="bi bi-envelope me-2"></i>info@example.com</li>
                        <li><i class="bi bi-clock me-2"></i>週一至週五: 09:00 - 21:00</li>
                    </ul>
                </div>
                
                <!-- 快速連結 -->
                <div class="col-md-4">
                    <h5>快速連結</h5>
                    <ul class="list-unstyled">
                        <li><a href="index.php#about" class="text-white">關於我們</a></li>
                        <li><a href="index.php#features" class="text-white">課程介紹</a></li>
                        <li><a href="index.php#coach-section" class="text-white">教練團隊</a></li>
                        <li><a href="index.php#contact-section" class="text-white">聯絡我們</a></li>
                        <li><a href="privacy_policy.php" class="text-white">隱私政策</a></li>
                    </ul>
                </div>
            </div>
            
            <hr class="my-4">
            
            <!-- 版權資訊 -->
            <div class="text-center">
                <p class="mb-0">&copy; 2023 游泳訓練中心. 版權所有.</p>
            </div>
        </div>
    </footer>

    <!-- JavaScript 區塊 -->
    <script>
        // 處理優惠券過濾功能
        document.addEventListener('DOMContentLoaded', function() {
            const filterButtons = document.querySelectorAll('.filter-btn');
            const couponItems   = document.querySelectorAll('.coupon-item');
            
            filterButtons.forEach(button => {
                button.addEventListener('click', function() {
                    // 移除所有按鈕的活動狀態
                    filterButtons.forEach(btn => btn.classList.remove('active'));
                    // 添加當前按鈕的活動狀態
                    this.classList.add('active');
                    
                    const filter = this.getAttribute('data-filter');
                    
                    // 顯示/隱藏優惠券
                    couponItems.forEach(item => {
                        if (filter === 'all' || item.classList.contains(filter)) {
                            item.style.display = '';
                        } else {
                            item.style.display = 'none';
                        }
                    });
                });
            });
            
            // 導航列滾動效果
            window.addEventListener('scroll', function() {
                const navbar = document.getElementById('mainNavbar');
                if (!navbar) return;
                if (window.scrollY > 50) {
                    navbar.classList.add('navbar-scrolled', 'shadow-sm');
                } else {
                    navbar.classList.remove('navbar-scrolled', 'shadow-sm');
                }
            });
            
            // 自動隱藏警告訊息
            const alerts = document.querySelectorAll('.alert');
            alerts.forEach(alert => {
                setTimeout(() => {
                    if (typeof bootstrap !== 'undefined' && bootstrap.Alert) {
                        const bsAlert = new bootstrap.Alert(alert);
                        bsAlert.close();
                    } else {
                        alert.style.display = 'none';
                    }
                }, 5000);
            });
        });
    </script>
</body>
</html>
