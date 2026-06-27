<?php
session_start();
if (!isset($_SESSION['username'])) {
    header("Location: account.php");
    exit();
}

$conn = new mysqli("localhost", "root", "", "detailon");
mysqli_set_charset($conn, "utf8mb4");
$current_user = $_SESSION['username'];
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>Lịch Sử Mua Hàng - KazuShop</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { background-color: #0f111a; color: #fff; }
        .table-custom { background-color: #161925; border: 1px solid rgba(255,255,255,0.1); color: #fff; }
        .table-custom th { background-color: #f59e0b !important; color: #0f111a !important; font-weight: bold; }
        .table-custom td { color: #fff !important; vertical-align: middle; }
    </style>
</head>
<body>
<div class="container py-5">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h3><i class="text-warning"></i> LỊCH SỬ MUA TÀI KHOẢN CỦA BẠN</h3>
        <a href="account.php" class="btn btn-warning btn-sm fw-bold text-dark">Quay lại Shop</a>
    </div>

    <div class="table-responsive">
        <table class="table table-bordered table-custom text-center">
            <thead>
                <tr>
                    <th>Mã Đơn</th>
                    <th>Loại Game</th>
                    <th>Tên Tài Khoản Đã Mua</th>
                    <th>Tài Khoản Game</th>
                    <th>Mật Khẩu Game</th>
                    <th>Giá Cả</th>
                    <th>Thời Gian Mua</th>
                </tr>
            </thead>
            <tbody>
                <?php
                // Truy vấn đồng bộ trực tiếp với cấu trúc dữ liệu mới từ file account.php
                $get_history = $conn->query("SELECT * FROM history_buys WHERE username = '$current_user' ORDER BY buy_time DESC");
                if ($get_history && $get_history->num_rows > 0):
                    while($order = $get_history->fetch_assoc()):
                ?>
                    <tr>
                        <td>#<?php echo $order['id']; ?></td>
                        <td><span class="badge bg-info text-dark text-uppercase"><?php echo htmlspecialchars($order['game']); ?></span></td>
                        <td class="text-start"><?php echo htmlspecialchars($order['title']); ?></td>
                        <td><code class="text-warning fs-6"><?php echo htmlspecialchars($order['account_username']); ?></code></td>
                        <td><code class="text-danger fs-6"><?php echo htmlspecialchars($order['account_password']); ?></code></td>
                        <td class="fw-bold text-warning"><?php echo number_format($order['price'], 0, ',', '.'); ?>đ</td>
                        <td class="small text-muted"><?php echo $order['buy_time']; ?></td>
                    </tr>
                <?php 
                    endwhile;
                else:
                    echo "<tr><td colspan='7' class='text-muted py-4'>Bạn chưa thực hiện bất kỳ giao dịch mua tài khoản nào!</td></tr>";
                endif; 
                ?>
            </tbody>
        </table>
    </div>
</div>
</body>
</html>