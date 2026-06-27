<?php
session_start();
ob_start();

$servername = "localhost";
$username = "root";
$password = "";
$dbname = "detailon";

$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) { die("Kết nối thất bại"); }
mysqli_set_charset($conn, "utf8mb4");

if(($_SESSION["lgAdmin"] == null) || ($_SESSION["lgAdmin"] == "")) {
    header("location:dangnhapAdmin.php");
    exit();
}

$msg = "";

// --- BỔ SUNG XỬ LÝ HÀNH ĐỘNG PHÊ DUYỆT ĐƠN NẠP GAME CỦA ADMIN ---
if (isset($_POST['action_approve_game'])) {
    $order_id = intval($_POST['order_id']);
    $new_status = mysqli_real_escape_string($conn, $_POST['status_value']);
    
    // Nếu Admin ấn nút Hủy đơn, tự động hoàn trả lại số dư ví Shop cho tài khoản thành viên đó
    if ($new_status == 'Đã hủy') {
        $find_order = $conn->query("SELECT username, package_amount FROM order_services WHERE id = $order_id AND status = 'Chờ phê duyệt'");
        if ($find_order && $find_order->num_rows > 0) {
            $od = $find_order->fetch_assoc();
            $c_user = $od['username'];
            $c_amount = $od['package_amount'];
            $conn->query("UPDATE users SET balance = balance + $c_amount WHERE username = '$c_user'");
        }
    }
    
    $conn->query("UPDATE order_services SET status = '$new_status' WHERE id = $order_id");
    header("Location: admin.php");
    exit();
}

// --- GIỮ NGUYÊN TÍNH NĂNG CẬP NHẬT ACCOUNT SẴN CÓ CỦA FILE ADMIN.PHP ---
if (isset($_POST['update_account_action'])) {
    $id = intval($_POST['acc_id']);
    $name = mysqli_real_escape_string($conn, $_POST['name']);
    $price = intval($_POST['price']);
    $status = mysqli_real_escape_string($conn, $_POST['status']);
    $image_url = mysqli_real_escape_string($conn, $_POST['image_url']);

    $sql_update = "UPDATE accounts SET name='$name', price=$price, status='$status', image_url='$image_url' WHERE id=$id";
    if ($conn->query($sql_update) === TRUE) {
        $msg = "<div class='alert alert-success'>Cập nhật thông tin tài khoản thành công!</div>";
    } else {
        $msg = "<div class='alert alert-danger'>Lỗi cập nhật: " . $conn->error . "</div>";
    }
}

// Lấy danh sách tài khoản kho sẵn có
$sql = "SELECT * FROM accounts ORDER BY id DESC";
$result = $conn->query($sql);

// Lấy dữ liệu danh sách nạp thẻ và duyệt game để hiển thị lên Backend Admin
$view_cards = $conn->query("SELECT * FROM history_cards ORDER BY id DESC");
$view_game_orders = $conn->query("SELECT * FROM order_services ORDER BY id DESC");
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>Hệ Thống Quản Trị - KazuShop</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <style>
        body { background-color: #0f111a; color: #9f1414; }
        .table-admin { color: #45c210 !important; background-color: #161925; }
        .table-admin th { background-color: #ffc107 !important; color: #000 !important; font-weight: bold; }
        .table-admin td { background-color: #161925 !important; border-color: rgba(209, 192, 192, 0.05) !important; vertical-align: middle; }
    </style>
</head>
<body>
    <div class="container py-4">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h3 class="text-warning fw-bold"><i class="fa-solid fa-user-shield me-2"></i>KAZUSHOP CONTROL PANEL</h3>
            <a href="Logout.php" class="btn btn-danger btn-sm fw-bold">Đăng Xuất Admin</a>
        </div>

        <?php echo $msg; ?>

        <div class="card bg-dark border-secondary mb-5">
            <div class="card-header bg-secondary text-white fw-bold">DANH SÁCH SẢN PHẨM TRONG KHO (ACCOUNTS)</div>
            <div class="card-body p-0">
                <table class="table table-admin table-bordered text-center m-0">
                    <thead>
                        <tr>
                            <th>Mã Số</th>
                            <th>Tên Sản Phẩm</th>
                            <th>Giá Bán</th>
                            <th>Phân Loại</th>
                            <th>Trạng Thái</th>
                            <th>Hành Động</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($result && $result->num_rows > 0): ?>
                            <?php while($row = $result->fetch_assoc()): ?>
                                <tr>
                                    <td>#<?php echo $row['id']; ?></td>
                                    <td class="text-start"><?php echo htmlspecialchars($row['name']); ?></td>
                                    <td class="text-success fw-bold"><?php echo number_format($row['price'], 0, ',', '.'); ?>đ</td>
                                    <td class="text-uppercase text-info"><?php echo $row['game_key']; ?></td>
                                    <td>
                                        <span class="badge <?php echo (mb_strtolower(trim($row['status']), 'UTF-8') == 'còn hàng') ? 'bg-success' : 'bg-danger'; ?>">
                                            <?php echo $row['status']; ?>
                                        </span>
                                    </td>
                                    <td>
                                        <button class="btn btn-warning btn-sm text-dark fw-bold" data-bs-toggle="modal" data-bs-target="#editModal_<?php echo $row['id']; ?>"><i class="fa-solid fa-edit"></i> Sửa</button>
                                    </td>
                                </tr>

                                <div class="modal fade" id="editModal_<?php echo $row['id']; ?>" tabindex="-1" aria-hidden="true">
                                    <div class="modal-dialog modal-dialog-centered">
                                        <div class="modal-content bg-dark border-secondary">
                                            <form method="POST">
                                                <div class="modal-header border-secondary">
                                                    <h5 class="modal-title text-warning">Chỉnh Sửa Tài Khoản #<?php echo $row['id']; ?></h5>
                                                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                                                </div>
                                                <div class="modal-body text-start">
                                                    <input type="hidden" name="acc_id" value="<?php echo $row['id']; ?>">
                                                    <div class="mb-3">
                                                        <label class="form-label">Tên sản phẩm</label>
                                                        <input type="text" name="name" class="form-control bg-black text-white" value="<?php echo htmlspecialchars($row['name']); ?>" required>
                                                    </div>
                                                    <div class="mb-3">
                                                        <label class="form-label">Giá tiền (đ)</label>
                                                        <input type="number" name="price" class="form-control bg-black text-white" value="<?php echo $row['price']; ?>" required>
                                                    </div>
                                                    <div class="mb-3">
                                                        <label class="form-label">Trạng thái kho hàng</label>
                                                        <select name="status" class="form-select bg-black text-white">
                                                            <option value="Còn hàng" <?php if($row['status']=='Còn hàng') echo 'selected'; ?>>Còn hàng</option>
                                                            <option value="Đã bán" <?php if($row['status']=='Đã bán') echo 'selected'; ?>>Đã bán</option>
                                                        </select>
                                                    </div>
                                                    <div class="mb-3">
                                                        <label class="form-label">Đường dẫn ảnh sản phẩm</label>
                                                        <input type="text" name="image_url" class="form-control bg-black text-white" value="<?php echo htmlspecialchars($row['image_url']); ?>">
                                                    </div>
                                                </div>
                                                <div class="modal-footer border-secondary">
                                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Đóng</button>
                                                    <button type="submit" name="update_account_action" class="btn btn-warning text-dark fw-bold">LƯU LẠI</button>
                                                </div>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                            <?php endwhile; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <hr class="my-5" style="border-top: 2px dashed #ffc107;">

        <div class="card bg-dark border-info mb-5">
            <div class="card-header bg-info text-dark fw-bold"><i class="fa-solid fa-clock me-2"></i>HÀNG ĐỢI DUYỆT ĐƠN NẠP GAME CỦA THÀNH VIÊN</div>
            <div class="card-body p-0">
                <table class="table table-admin table-bordered text-center m-0">
                    <thead>
                        <tr class="table-info">
                            <th>Mã Đơn</th>
                            <th>Người Yêu Cầu</th>
                            <th>Game</th>
                            <th>Riot ID / ID Nhân Vật</th>
                            <th>Gói Tiền Trừ Ví</th>
                            <th>Trạng Thái</th>
                            <th>Hành Động</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if($view_game_orders && $view_game_orders->num_rows > 0): ?>
                            <?php while($g_order = $view_game_orders->fetch_assoc()): ?>
                                <tr>
                                    <td>#<?php echo $g_order['id']; ?></td>
                                    <td class="text-warning"><?php echo htmlspecialchars($g_order['username']); ?></td>
                                    <td class="text-uppercase fw-bold text-info"><?php echo $g_order['game_type']; ?></td>
                                    <td><code><?php echo htmlspecialchars($g_order['player_id']); ?></code></td>
                                    <td class="text-danger fw-bold"><?php echo number_format($g_order['package_amount'], 0, ',', '.'); ?>đ</td>
                                    <td>
                                        <span class="badge <?php echo ($g_order['status']=='Chờ phê duyệt')?'bg-warning text-dark':(($g_order['status']=='Thành công')?'bg-success':'bg-danger'); ?>">
                                            <?php echo $g_order['status']; ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php if($g_order['status'] == 'Chờ phê duyệt'): ?>
                                            <div class="d-flex justify-content-center gap-1">
                                                <form method="POST">
                                                    <input type="hidden" name="order_id" value="<?php echo $g_order['id']; ?>">
                                                    <input type="hidden" name="status_value" value="Thành công">
                                                    <button type="submit" name="action_approve_game" class="btn btn-success btn-sm py-0 fw-bold">Duyệt</button>
                                                </form>
                                                <form method="POST">
                                                    <input type="hidden" name="order_id" value="<?php echo $g_order['id']; ?>">
                                                    <input type="hidden" name="status_value" value="Đã hủy">
                                                    <button type="submit" name="action_approve_game" class="btn btn-danger btn-sm py-0 fw-bold">Hủy & Hoàn tiền</button>
                                                </form>
                                            </div>
                                        <?php else: ?>
                                            <span class="text-muted small">Đã xử lý xong</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr><td colspan="7" class="text-muted py-3">Không có yêu cầu nạp game nào đang chờ duyệt.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card bg-dark border-warning mb-4">
            <div class="card-header bg-warning text-dark fw-bold"><i class="fa-solid fa-list-check me-2"></i>LỊCH SỬ BACKEND: LOG THÀNH VIÊN NẠP THẺ CÀO TỰ ĐỘNG</div>
            <div class="card-body p-0">
                <table class="table table-admin table-bordered text-center m-0">
                    <thead>
                        <tr class="table-warning">
                            <th>Mã Số Đơn</th>
                            <th>Thành Viên Nạp</th>
                            <th>Nhà Mạng</th>
                            <th>Mệnh Giá Thực Nhận</th>
                            <th>Mã Số Seri</th>
                            <th>Mã Pin Thẻ</th>
                            <th>Thời Gian Ghi Nhận</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if($view_cards && $view_cards->num_rows > 0): ?>
                            <?php while($card = $view_cards->fetch_assoc()): ?>
                                <tr>
                                    <td>#<?php echo $card['id']; ?></td>
                                    <td class="text-info"><?php echo htmlspecialchars($card['username']); ?></td>
                                    <td><span class="badge bg-secondary"><?php echo $card['card_type']; ?></span></td>
                                    <td class="text-success fw-bold">+<?php echo number_format($card['card_amount'], 0, ',', '.'); ?>đ</td>
                                    <td><code><?php echo htmlspecialchars($card['card_seri']); ?></code></td>
                                    <td><code><?php echo htmlspecialchars($card['card_pin']); ?></code></td>
                                    <td class="small text-white-50"><?php echo $card['created_at']; ?></td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr><td colspan="7" class="text-muted py-3">Chưa phát hiện bản ghi dữ liệu lịch sử nạp thẻ nào trong Cơ sở dữ liệu.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>