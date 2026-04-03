<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once("check_permission.php");
check_permission('manage_payments');
?>


<!DOCTYPE html>
<html lang="zh-Hant">

<head>
    <meta charset="UTF-8">
    <title>繳費紀錄</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="payment_status.css">
    <link rel="stylesheet" href="common.css">
</head>

<body>

    <?php include 'sidebar.php'; ?> <div id="content">
        <?php include 'navbar.php'; ?> <div id="content-wrapper">
        <div class="button-container">
                <button class="btn btn-primary">訂單紀錄</button>
                <button class="btn btn-secondary" id="show-transfer-records">轉帳紀錄</button>
            </div>
            <div id="transfer-records-container">
                <iframe src="transfer.php" frameborder="0"></iframe>
            </div>
        </div>

        <?php include 'footer.php'; ?> <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

    <script src="payment_status.js"></script>
</body>

</html>