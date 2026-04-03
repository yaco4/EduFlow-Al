<?php
/**
 * 會員課程數據一致性診斷頁面
 * 路由: /user/course_data_diagnosis.php
 * 
 * 功能：
 * 1. 診斷當前會員的課程數據一致性
 * 2. 顯示三個頁面間的課程差異
 * 3. 提供修復建議
 */

session_start();
if (!isset($_SESSION['mem_id'])) {
    header("Location: ../index.php");
    exit;
}

$mem_id = (int)$_SESSION['mem_id'];
require_once __DIR__ . '/db_connect.php';

$debug = [
    'member_course_courses' => [],
    'order_courses' => [],
    'my_orders_courses' => [],
    'differences' => [],
    'status' => 'checking',
    'message' => ''
];

// ===== 1. 取得 member_course 中的課程 =====
try {
    $stmt = $pdo->prepare("
        SELECT mc.cour_id, c.cour_name, mc.m_cour_state
        FROM member_course mc
        LEFT JOIN course c ON mc.cour_id = c.cour_id
        WHERE mc.mem_id = ?
        ORDER BY mc.cour_id
    ");
    $stmt->execute([$mem_id]);
    $debug['member_course_courses'] = $stmt->fetchAll();
} catch (Exception $e) {
    $debug['member_course_courses'] = [];
    $debug['message'] .= "Error reading member_course: " . $e->getMessage() . "\n";
}

// ===== 2. 取得 member_order_records 中的課程 (已審核訂單) =====
try {
    $stmt = $pdo->prepare("
        SELECT mem_ord_item, mem_ord_datetime, mem_result, mem_ord_state
        FROM member_order_records
        WHERE mem_id = ?
          AND (deleted_at IS NULL OR deleted_at = '0000-00-00 00:00:00')
        ORDER BY mem_ord_datetime DESC
    ");
    $stmt->execute([$mem_id]);
    $order_rows = $stmt->fetchAll();
    
    $order_course_ids = [];
    foreach ($order_rows as $order) {
        $items = json_decode($order['mem_ord_item'], true);
        if (is_array($items)) {
            foreach ($items as $item) {
                $cid = $item['id'] ?? ($item['cour_id'] ?? null);
                if ($cid && !in_array($cid, $order_course_ids)) {
                    $order_course_ids[] = (int)$cid;
                }
            }
        }
    }
    
    // 取得課程詳情
    if (!empty($order_course_ids)) {
        $placeholders = implode(',', array_fill(0, count($order_course_ids), '?'));
        $stmt = $pdo->prepare("
            SELECT cour_id, cour_name
            FROM course
            WHERE cour_id IN ($placeholders)
            ORDER BY cour_id
        ");
        $stmt->execute($order_course_ids);
        $debug['order_courses'] = $stmt->fetchAll();
    }
} catch (Exception $e) {
    $debug['order_courses'] = [];
    $debug['message'] .= "Error reading member_order_records: " . $e->getMessage() . "\n";
}

// ===== 3. 取得 my_orders.php 看到的課程 (已通過訂單) =====
try {
    $stmt = $pdo->prepare("
        SELECT mem_ord_item, mem_result
        FROM member_order_records
        WHERE mem_id = ? AND mem_result = 1 
          AND (deleted_at IS NULL OR deleted_at = '0000-00-00 00:00:00')
        ORDER BY mem_ord_datetime DESC
    ");
    $stmt->execute([$mem_id]);
    $approved_orders = $stmt->fetchAll();
    
    $my_orders_course_ids = [];
    foreach ($approved_orders as $order) {
        $items = json_decode($order['mem_ord_item'], true);
        if (is_array($items)) {
            foreach ($items as $item) {
                $cid = $item['id'] ?? ($item['cour_id'] ?? null);
                if ($cid && !in_array($cid, $my_orders_course_ids)) {
                    $my_orders_course_ids[] = (int)$cid;
                }
            }
        }
    }
    
    // 取得課程詳情
    if (!empty($my_orders_course_ids)) {
        $placeholders = implode(',', array_fill(0, count($my_orders_course_ids), '?'));
        $stmt = $pdo->prepare("
            SELECT cour_id, cour_name
            FROM course
            WHERE cour_id IN ($placeholders)
            ORDER BY cour_id
        ");
        $stmt->execute($my_orders_course_ids);
        $debug['my_orders_courses'] = $stmt->fetchAll();
    }
} catch (Exception $e) {
    $debug['my_orders_courses'] = [];
    $debug['message'] .= "Error reading approved orders: " . $e->getMessage() . "\n";
}

// ===== 4. 比較差異 =====
$member_course_ids = array_column($debug['member_course_courses'], 'cour_id');
$order_course_ids = array_column($debug['order_courses'], 'cour_id');
$my_orders_ids = array_column($debug['my_orders_courses'], 'cour_id');

$debug['differences'] = [
    'in_member_course_only' => array_diff($member_course_ids, $order_course_ids),
    'in_orders_only' => array_diff($order_course_ids, $member_course_ids),
    'in_my_orders_only' => array_diff($my_orders_ids, $member_course_ids),
];

// 判斷狀態
if (empty($debug['differences']['in_member_course_only']) && 
    empty($debug['differences']['in_orders_only']) &&
    empty($debug['differences']['in_my_orders_only'])) {
    $debug['status'] = 'consistent';
    $debug['message'] = '✅ 課程數據完全一致';
} else {
    $debug['status'] = 'inconsistent';
    $debug['message'] = '⚠️ 課程數據存在不一致';
}

?>

<!DOCTYPE html>
<html lang="zh-Hant">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>課程數據診斷</title>
    <style>
        body { font-family: Arial, sans-serif; background: #f5f5f5; }
        .container { max-width: 1200px; margin: 20px auto; padding: 20px; background: white; border-radius: 8px; }
        h1 { color: #333; border-bottom: 3px solid #007bff; padding-bottom: 10px; }
        h2 { color: #555; margin-top: 30px; }
        .status { padding: 15px; border-radius: 5px; margin: 20px 0; }
        .status.consistent { background: #d4edda; color: #155724; border-left: 4px solid #28a745; }
        .status.inconsistent { background: #f8d7da; color: #721c24; border-left: 4px solid #f5534f; }
        table { width: 100%; border-collapse: collapse; margin: 20px 0; }
        th, td { padding: 12px; text-align: left; border-bottom: 1px solid #ddd; }
        th { background: #f8f9fa; font-weight: bold; }
        tr:hover { background: #f9f9f9; }
        .tag { display: inline-block; padding: 4px 8px; border-radius: 3px; font-size: 12px; margin: 2px; }
        .tag.only-mc { background: #ffeaa7; color: #333; }
        .tag.only-order { background: #fab1a0; color: #fff; }
        .tag.only-my-orders { background: #74b9ff; color: #fff; }
        .difference-box { background: #fff3cd; border: 1px solid #ffc107; padding: 15px; border-radius: 5px; margin: 10px 0; }
        .info-box { background: #e7f3ff; border-left: 4px solid #2196F3; padding: 10px; margin: 10px 0; }
        .note { color: #666; font-size: 12px; font-style: italic; margin-top: 10px; }
    </style>
</head>
<body>
    <div class="container">
        <h1>🔍 課程數據一致性診斷</h1>
        
        <div class="status <?php echo $debug['status']; ?>">
            <strong><?php echo $debug['message']; ?></strong>
        </div>

        <h2>📊 課程統計</h2>
        <table>
            <tr>
                <th>來源</th>
                <th>課程數量</th>
                <th>課程 ID</th>
            </tr>
            <tr>
                <td><strong>member_course</strong>（課程卡頁面）</td>
                <td><?php echo count($debug['member_course_courses']); ?></td>
                <td><?php echo implode(', ', array_column($debug['member_course_courses'], 'cour_id')) ?: '(無)'; ?></td>
            </tr>
            <tr>
                <td><strong>訂單（包含待審核）</strong></td>
                <td><?php echo count($debug['order_courses']); ?></td>
                <td><?php echo implode(', ', array_column($debug['order_courses'], 'cour_id')) ?: '(無)'; ?></td>
            </tr>
            <tr>
                <td><strong>我的訂單（已審核）</strong></td>
                <td><?php echo count($debug['my_orders_courses']); ?></td>
                <td><?php echo implode(', ', array_column($debug['my_orders_courses'], 'cour_id')) ?: '(無)'; ?></td>
            </tr>
        </table>

        <h2>📋 詳細課程列表</h2>

        <h3>課程卡 (member_course)</h3>
        <?php if (empty($debug['member_course_courses'])): ?>
            <p style="color: #999;">沒有課程</p>
        <?php else: ?>
            <table>
                <tr><th>課程ID</th><th>課程名稱</th><th>狀態</th><th>備註</th></tr>
                <?php foreach ($debug['member_course_courses'] as $course): 
                    $cid = $course['cour_id'];
                    $is_only_mc = in_array($cid, $debug['differences']['in_member_course_only']);
                ?>
                <tr>
                    <td><?php echo $cid; ?></td>
                    <td><?php echo $course['cour_name']; ?></td>
                    <td>
                        <?php 
                        $state_names = [0 => '進行中', 1 => '退費中', 2 => '已退費'];
                        echo $state_names[$course['m_cour_state']] ?? '未知';
                        ?>
                    </td>
                    <td>
                        <?php if ($is_only_mc): ?>
                            <span class="tag only-mc">⚠️ 只在 member_course（可能沒購買）</span>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </table>
        <?php endif; ?>

        <h3>訂單中的課程（包含待審核）</h3>
        <?php if (empty($debug['order_courses'])): ?>
            <p style="color: #999;">沒有課程訂單</p>
        <?php else: ?>
            <table>
                <tr><th>課程ID</th><th>課程名稱</th><th>備註</th></tr>
                <?php foreach ($debug['order_courses'] as $course): 
                    $cid = $course['cour_id'];
                    $is_only_order = in_array($cid, $debug['differences']['in_orders_only']);
                ?>
                <tr>
                    <td><?php echo $cid; ?></td>
                    <td><?php echo $course['cour_name']; ?></td>
                    <td>
                        <?php if ($is_only_order): ?>
                            <span class="tag only-order">ℹ️ 只在訂單中（審核可能失敗）</span>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </table>
        <?php endif; ?>

        <h3>已審核訂單的課程</h3>
        <?php if (empty($debug['my_orders_courses'])): ?>
            <p style="color: #999;">沒有已審核的課程</p>
        <?php else: ?>
            <table>
                <tr><th>課程ID</th><th>課程名稱</th><th>備註</th></tr>
                <?php foreach ($debug['my_orders_courses'] as $course): 
                    $cid = $course['cour_id'];
                    $is_only_my_orders = in_array($cid, $debug['differences']['in_my_orders_only']);
                ?>
                <tr>
                    <td><?php echo $cid; ?></td>
                    <td><?php echo $course['cour_name']; ?></td>
                    <td>
                        <?php if ($is_only_my_orders): ?>
                            <span class="tag only-my-orders">❌ 已審核但不在課程卡</span>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </table>
        <?php endif; ?>

        <h2>⚠️ 差異分析</h2>

        <?php if ($debug['status'] === 'consistent'): ?>
            <div class="info-box">
                ✅ <strong>完美！</strong> 您的課程數據在三個頁面完全一致。
            </div>
        <?php else: ?>
            <?php if (!empty($debug['differences']['in_member_course_only'])): ?>
                <div class="difference-box">
                    <strong>⚠️ 只在「課程卡」中出現的課程：</strong>
                    <p><?php echo implode(', ', $debug['differences']['in_member_course_only']); ?></p>
                    <p class="note">
                        原因：這些課程可能是：<br/>
                        1. 訂單被刪除或標記為已取消<br/>
                        2. 手動添加到課程表但無訂單記錄<br/>
                        3. 審核失敗但課程未被移除<br/>
                        <br/>
                        <strong>建議：</strong> 聯繫教師或管理員檢查這些課程的訂單狀態。
                    </p>
                </div>
            <?php endif; ?>

            <?php if (!empty($debug['differences']['in_orders_only'])): ?>
                <div class="difference-box">
                    <strong>⚠️ 只在「訂單」中出現的課程：</strong>
                    <p><?php echo implode(', ', $debug['differences']['in_orders_only']); ?></p>
                    <p class="note">
                        原因：這些課程在訂單中但還未被添加到課程表<br/>
                        可能是教師還未審核或系統處理延遲。<br/>
                        <br/>
                        <strong>建議：</strong> 稍候片刻後重新整理頁面，或聯繫教師查詢審核進度。
                    </p>
                </div>
            <?php endif; ?>

            <?php if (!empty($debug['differences']['in_my_orders_only'])): ?>
                <div class="difference-box">
                    <strong>⚠️ 已審核但不在課程卡中的課程：</strong>
                    <p><?php echo implode(', ', $debug['differences']['in_my_orders_only']); ?></p>
                    <p class="note">
                        原因：已通過審核但系統未將課程添加到 member_course 表<br/>
                        這是一個系統問題。<br/>
                        <br/>
                        <strong>建議：</strong> 這是系統錯誤，請聯繫管理員修復。
                    </p>
                </div>
            <?php endif; ?>
        <?php endif; ?>

        <h2>🔧 診斷信息</h2>
        <div style="background: #f0f0f0; padding: 15px; border-radius: 5px; font-family: monospace; font-size: 12px;">
            <p>會員ID: <?php echo $mem_id; ?></p>
            <p>診斷時間: <?php echo date('Y-m-d H:i:s'); ?></p>
            <p>狀態: <?php echo $debug['status']; ?></p>
            <?php if ($debug['message']): ?>
                <p>消息: <?php echo nl2br($debug['message']); ?></p>
            <?php endif; ?>
        </div>

        <h2>📞 需要幫助？</h2>
        <p>
            如果課程數據仍然不一致，請：<br/>
            1. 刷新頁面後再檢查一次<br/>
            2. 如果仍未解決，聯繫客服或教師<br/>
            3. 提供本診斷結果給管理員協助排查
        </p>

        <p style="text-align: center; color: #999; margin-top: 40px;">
            <a href="my_course_cards.php">← 返回課程卡</a> | 
            <a href="my_courses.php">← 返回課程表</a> |
            <a href="my_orders.php">← 返回訂單</a>
        </p>
    </div>
</body>
</html>
