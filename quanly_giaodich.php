<?php
session_start();

$servername = "localhost";
$username = "root";
$password = "";
$dbname = "detailon";

$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    die("<div class='alert alert-danger'>Kết nối cơ sở dữ liệu thất bại.</div>");
}
mysqli_set_charset($conn, "utf8mb4");

// Lấy toàn bộ lịch sử mua tài khoản từ bảng history_buys
$sql_buys = "SELECT * FROM history_buys ORDER BY buy_time DESC";
$result_buys = $conn->query($sql_buys);

// Lấy toàn bộ lịch sử nạp thẻ cào từ bảng history_cards
$sql_cards = "SELECT * FROM history_cards ORDER BY created_at DESC";
$result_cards = $conn->query($sql_cards);
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hệ Thống Kiểm Tra Dữ Liệu Backend - KazuShop</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <style>
        body { background-color: #0f111a; color: #ffffff; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
        .card-custom { background-color: #161925; border: 1px solid rgba(255,255,255,0.1); border-radius: 12px; }
        .table-custom { color: #fff !important; }
        .table-custom th { background-color: #f59e0b !important; color: #0f111a !important; font-weight: bold; }
        .table-custom td { vertical-align: middle; background-color: #161925 !important; border-color: rgba(255,255,255,0.05) !important; }
        .badge-success-custom { background-color: #10b981; color: white; }
    </style>
</head>
<body>

    <div class="container py-5">
        <div class="text-center mb-5">
            <h2 class="fw-bold text-warning"><i class="fa-solid fa-server me-2"></i>MÀN HÌNH KIỂM TRA BACKEND (DEBUG DATABASE)</h2>
            <p class="text-white-50">Nơi hiển thị trực quan toàn bộ dữ liệu ghi nhận ngầm trong MySQL</p>
        </div>

        <div class="card card-custom p-4 mb-5 shadow-lg">
            <h4 class="fw-bold text-info mb-3"><i class="fa-solid fa-credit-card me-2"></i>Dữ Liệu Backend: Lịch Sử Nạp Thẻ (`history_cards`)</h4>
            <div class="table-responsive">
                <table class="table table-bordered table-custom text-center m-0">
                    <thead>
                        <tr>
                            <th>ID Đơn</th>
                            <th>Tài khoản nạp</th>
                            <th>Loại Thẻ</th>
                            <th>Mệnh Giá</th>
                            <th>Số Seri</th>
                            <th>Mã Pin (Thẻ)</th>
                            <th>Trạng Thái Backend</th>
                            <th>Thời Gian Ghi Nhận</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($result_cards && $result_cards->num_rows > 0): ?>
                            <?php while($card = $result_cards->fetch_assoc()): ?>
                                <tr>
                                    <td><strong>#<?php echo $card['id']; ?></strong></td>
                                    <td class="text-warning"><?php echo htmlspecialchars($card['username']); ?></td>
                                    <td><span class="badge bg-secondary"><?php echo htmlspecialchars($card['card_type']); ?></span></td>
                                    <td class="text-success fw-bold">+<?php echo number_format($card['card_amount'], 0, ',', '.'); ?>đ</td>
                                    <td><code><?php echo htmlspecialchars($card['card_seri']); ?></code></td>
                                    <td><code><?php echo htmlspecialchars($card['card_pin']); ?></code></td>
                                    <td><span class="badge badge-success-custom"><?php echo htmlspecialchars($card['status']); ?></span></td>
                                    <td class="text-white-50 small"><?php echo $card['created_at']; ?></td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr><td colspan="8" class="text-muted py-4">Chưa có dữ liệu nạp thẻ nào được lưu ở Backend!</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card card-custom p-4 shadow-lg">
            <h4 class="fw-bold text-danger mb-3"><i class="fa-solid fa-basket-shopping me-2"></i>Dữ Liệu Backend: Lịch Sử Mua Acc (`history_buys`)</h4>
            <div class="table-responsive">
                <table class="table table-bordered table-custom text-center m-0">
                    <thead>
                        <tr>
                            <th>Mã GD</th>
                            <th>Người Mua</th>
                            <th>Mã Acc</th>
                            <th>Loại Game</th>
                            <th>Tên Sản Phẩm</th>
                            <th>Tài Khoản Bàn Giao</th>
                            <th>Mật Khẩu Bàn Giao</th>
                            <th>Giá Tiền Trừ</th>
                            <th>Thời Gian Mua</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($result_buys && $result_buys->num_rows > 0): ?>
                            <?php while($buy = $result_buys->fetch_assoc()): ?>
                                <tr>
                                    <td><strong>#<?php echo $buy['id']; ?></strong></td>
                                    <td class="text-warning"><?php echo htmlspecialchars($buy['username']); ?></td>
                                    <td>ID_<?php echo $buy['account_id']; ?></td>
                                    <td><span class="badge bg-info text-dark text-uppercase"><?php echo htmlspecialchars($buy['game']); ?></span></td>
                                    <td class="text-start small"><?php echo htmlspecialchars($buy['title']); ?></td>
                                    <td><code class="text-warning"><?php echo htmlspecialchars($buy['account_username']); ?></code></td>
                                    <td><code class="text-danger"><?php echo htmlspecialchars($buy['account_password']); ?></code></td>
                                    <td class="text-danger fw-bold">-<?php echo number_format($buy['price'], 0, ',', '.'); ?>đ</td>
                                    <td class="text-white-50 small"><?php echo $buy['buy_time']; ?></td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr><td colspan="9" class="text-muted py-4">Chưa có giao dịch mua acc nào được lưu ở Backend!</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        
        <div class="text-center mt-4">
            <a href="account.php" class="btn btn-warning fw-bold text-dark"><i class="fa-solid fa-arrow-left me-2"></i>Quay lại trang Shop mua bán</a>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>