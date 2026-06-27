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

// --- TỰ ĐỘNG KHỞI TẠO CÁC BẢNG LƯU TRỮ BACKEND NẾU CHƯA CÓ ---
$conn->query("CREATE TABLE IF NOT EXISTS `history_buys` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `username` VARCHAR(100) NOT NULL,
    `account_id` INT NOT NULL,
    `game` VARCHAR(50) NOT NULL,
    `title` VARCHAR(255) NOT NULL,
    `account_username` VARCHAR(255) NOT NULL,
    `account_password` VARCHAR(255) NOT NULL,
    `price` INT NOT NULL,
    `buy_time` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

$conn->query("CREATE TABLE IF NOT EXISTS `history_cards` (
    `id`          INT AUTO_INCREMENT PRIMARY KEY,
    `username`    VARCHAR(100) NOT NULL,
    `card_type`   VARCHAR(50)  NOT NULL,
    `card_amount` INT          NOT NULL,
    `card_seri`   VARCHAR(100) NOT NULL,
    `card_pin`    VARCHAR(100) NOT NULL,
    `status`      VARCHAR(50)  DEFAULT 'Đã duyệt',
    `created_at`  TIMESTAMP    DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");
// Thêm cột status nếu bảng đã tồn tại trước đó (tương thích mọi phiên bản MySQL)
$_chk = $conn->query("SHOW COLUMNS FROM `history_cards` LIKE 'status'");
if ($_chk && $_chk->num_rows === 0) {
    $conn->query("ALTER TABLE `history_cards` ADD COLUMN `status` VARCHAR(50) DEFAULT 'Đã duyệt'");
}
// Thêm cột total_deposit vào users nếu chưa có
$_chk2 = $conn->query("SHOW COLUMNS FROM `users` LIKE 'total_deposit'");
if ($_chk2 && $_chk2->num_rows === 0) {
    $conn->query("ALTER TABLE `users` ADD COLUMN `total_deposit` INT(11) NOT NULL DEFAULT 0");
}

$conn->query("CREATE TABLE IF NOT EXISTS `order_services` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `username` VARCHAR(100) NOT NULL,
    `service_key` VARCHAR(50) NOT NULL,
    `player_id` VARCHAR(100) NOT NULL,
    `package_name` VARCHAR(255) NOT NULL,
    `package_amount` INT NOT NULL,
    `status` VARCHAR(50) DEFAULT 'Chờ phê duyệt',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");


// --- [KHÔI PHỤC] XỬ LÝ API NẠP VÍ BẰNG THẺ CÀO ---
if (isset($_POST['card_topup_action'])) {
    if (!isset($_SESSION['username'])) {
        echo json_encode(['status' => 'error', 'message' => 'Vui lòng đăng nhập trước khi thực hiện nạp thẻ!']);
        exit();
    }

    $username = $_SESSION['username'];
    $card_type = mysqli_real_escape_string($conn, $_POST['card_type']);
    $card_amount = intval($_POST['card_amount']);
    $card_seri = mysqli_real_escape_string($conn, $_POST['card_seri']);
    $card_pin = mysqli_real_escape_string($conn, $_POST['card_pin']);

    if (empty($card_seri) || empty($card_pin) || $card_amount <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Vui lòng nhập đầy đủ thông tin thẻ cào hợp lệ!']);
        exit();
    }

    // Ghi nhận lịch sử nạp thẻ vào backend (đầy đủ status)
    $insert_card = $conn->query("INSERT INTO history_cards (username, card_type, card_amount, card_seri, card_pin, status)
        VALUES ('$username', '$card_type', $card_amount, '$card_seri', '$card_pin', 'Đã duyệt')");

    if ($insert_card) {
        $new_record_id = $conn->insert_id;

        // Cập nhật balance + total_deposit tích lũy (mốc thưởng vòng quay)
        $update_balance = $conn->query("UPDATE users
            SET balance       = balance + $card_amount,
                total_deposit = total_deposit + $card_amount
            WHERE username = '$username'");

        if ($update_balance) {
            // Lấy lại số dư mới sau khi đã cộng tiền thành công
            $get_new_balance = $conn->query("SELECT balance FROM users WHERE username = '$username'");
            $row_new = $get_new_balance->fetch_assoc();

            echo json_encode([
                'status'      => 'success',
                'message'     => 'Nạp thẻ thành công! Hệ thống đã cộng tiền vào tài khoản của bạn.',
                'new_balance' => number_format($row_new['balance'], 0, ',', '.') . "đ",
                'record_id'   => $new_record_id,
                'card_type'   => $card_type,
                'card_amount' => number_format($card_amount, 0, ',', '.') . "đ",
                'card_seri'   => $card_seri,
                'buy_time'    => date('d/m/Y H:i:s')
            ]);
            exit();
        } else {
            // Rollback: xóa bản ghi thẻ vừa chèn nếu cập nhật ví thất bại
            $conn->query("DELETE FROM history_cards WHERE id = $new_record_id");
            echo json_encode(['status' => 'error', 'message' => 'Lỗi cập nhật số dư ví: ' . $conn->error]);
            exit();
        }
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Lỗi lưu trữ dữ liệu thẻ cào: ' . $conn->error]);
        exit();
    }
}


// --- XỬ LÝ API MUA TÀI KHOẢN (ĐÃ SỬA LỖI ĐỒNG BỘ DATABASE & POPUP) ---
if (isset($_POST['buy_account_action'])) {
    if (!isset($_SESSION['username'])) {
        echo json_encode(['status' => 'error', 'message' => 'Vui lòng đăng nhập tài khoản trước khi thực hiện mua hàng!']);
        exit();
    }

    $account_id = intval($_POST['account_id']);
    $username = $_SESSION['username'];

    // Tìm thông tin tài khoản sản phẩm
    $get_acc = $conn->query("SELECT * FROM accounts WHERE id = $account_id AND status = 'Còn hàng'");
    if ($get_acc->num_rows == 0) {
        echo json_encode(['status' => 'error', 'message' => 'Tài khoản này không tồn tại hoặc đã có khách hàng khác mua mất!']);
        exit();
    }
    $row_acc = $get_acc->fetch_assoc();
    $price = intval($row_acc['price']);
    $game_key = $row_acc['game_key'];
    $account_name = $row_acc['name'];

    // Lấy thông tin tài khoản/mật khẩu trực tiếp từ database của tài khoản game được chọn mua
    $acc_username_game = isset($row_acc['account_username']) ? $row_acc['account_username'] : (isset($row_acc['username']) ? $row_acc['username'] : 'tk_game_' . $account_id);
    $acc_password_game = isset($row_acc['account_password']) ? $row_acc['account_password'] : (isset($row_acc['password']) ? $row_acc['password'] : 'mk_game_secret');

    // Kiểm tra ví tiền thành viên
    $get_user = $conn->query("SELECT balance FROM users WHERE username = '$username'");
    $row_user = $get_user->fetch_assoc();
    $user_balance = intval($row_user['balance']);

    if ($user_balance >= $price) {
        $new_balance = $user_balance - $price;
        // Trừ tiền và cập nhật trạng thái kho nick
        $conn->query("UPDATE users SET balance = $new_balance WHERE username = '$username'");
        $conn->query("UPDATE accounts SET status = 'Đã bán' WHERE id = $account_id");

        // Ghi nhận lịch sử giao dịch (Đã đồng bộ trường dữ liệu chuẩn xác)
        $insert_history = $conn->query("INSERT INTO history_buys (username, account_id, game, title, account_username, account_password, price) VALUES ('$username', $account_id, '$game_key', '$account_name', '$acc_username_game', '$acc_password_game', $price)");

        if ($insert_history) {
            $last_id = $conn->insert_id;
            echo json_encode([
                'status' => 'success',
                'new_balance' => number_format($new_balance, 0, ',', '.') . "đ",
                'id' => $last_id,
                'game' => strtoupper($game_key),
                'title' => $account_name,
                'account_username' => $acc_username_game,
                'account_password' => $acc_password_game,
                'price' => $price,
                'buy_time' => date('Y-m-d H:i:s')
            ]);
            exit();
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Lỗi đồng bộ dữ liệu MySQL: ' . $conn->error]);
            exit();
        }
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Số dư ví Shop không đủ! Vui lòng nạp thêm tiền.']);
        exit();
    }
}


// --- XỬ LÝ API NẠP DỊCH VỤ QUA ID GAME ---
if (isset($_POST['service_topup_action'])) {
    if (!isset($_SESSION['username'])) {
        echo json_encode(['status' => 'error', 'message' => 'Vui lòng đăng nhập trước khi tạo đơn nạp game!']);
        exit();
    }

    $username = $_SESSION['username'];
    $s_key = mysqli_real_escape_string($conn, $_POST['service_key']);
    $player_id = mysqli_real_escape_string($conn, $_POST['player_id']);
    $pkg_amount = intval($_POST['package_price']);

    include 'config.php';
    $game_packages = [
        'valorant' => [ ['price' => 50000, 'name' => 'Gói 320 VP', 'receive' => '320 VP sạch'], ['price' => 100000, 'name' => 'Gói 700 VP', 'receive' => '700 VP sạch'] ],
        'lienquan' => [ ['price' => 20000, 'name' => 'Gói 45 Quân Huy', 'receive' => '45 Quân Huy'], ['price' => 50000, 'name' => 'Gói 115 Quân Huy', 'receive' => '115 Quân Huy'] ],
        'genshin'  => [ ['price' => 100000, 'name' => 'Gói 300 Căn Nguyên', 'receive' => '300 Đá Sáng Thế'], ['price' => 200000, 'name' => 'Gói 980 Căn Nguyên', 'receive' => '980 Đá Sáng Thế'] ],
        'fo4'      => [ ['price' => 50000, 'name' => 'Gói 80 FC Online', 'receive' => '80 FC Online'], ['price' => 200000, 'name' => 'Gói 360 FC Online', 'receive' => '360 FC Online'] ]
    ];

    $pkg_name = "Gói dịch vụ tùy chọn";
    if (isset($game_packages[$s_key])) {
        foreach ($game_packages[$s_key] as $p) {
            if ($p['price'] == $pkg_amount) {
                $pkg_name = $p['name'] . " (" . $p['receive'] . ")";
                break;
            }
        }
    }

    $get_user = $conn->query("SELECT balance FROM users WHERE username = '$username'");
    $u_row = $get_user->fetch_assoc();
    $u_balance = intval($u_row['balance']);

    if ($u_balance >= $pkg_amount) {
        $n_balance = $u_balance - $pkg_amount;
        $conn->query("UPDATE users SET balance = $n_balance WHERE username = '$username'");

        $ins = $conn->query("INSERT INTO order_services (username, service_key, player_id, package_name, package_amount, status) VALUES ('$username', '$s_key', '$player_id', '$pkg_name', $pkg_amount, 'Chờ phê duyệt')");
        if ($ins) {
            $last_id = $conn->insert_id;
            echo json_encode([
                'status' => 'success',
                'new_balance' => number_format($n_balance, 0, ',', '.') . "đ",
                'invoice' => [
                    'id' => $last_id,
                    'game' => strtoupper($s_key),
                    'title' => $pkg_name,
                    'account_username' => "ID Game: " . $player_id,
                    'account_password' => "ĐANG CHỜ DUYỆT",
                    'price' => $pkg_amount,
                    'buy_time' => date('Y-m-d H:i:s')
                ]
            ]);
            exit();
        }
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Số dư của bạn không đủ để thực hiện đăng ký gói nạp này!']);
        exit();
    }
}

// --- XỬ LÝ LỌC SẢN PHẨM ---
$selected_game = isset($_GET['game']) ? mysqli_real_escape_string($conn, $_GET['game']) : 'valorant';
$game_title = "KHO TÀI KHOẢN GAME CHẤT LƯỢNG";
if ($selected_game == 'valorant') $game_title = "CỬA HÀNG ACC VALORANT VIP";
if ($selected_game == 'lienquan') $game_title = "CỬA HÀNG ACC LIÊN QUÂN GIÁ RẺ";
if ($selected_game == 'genshin')  $game_title = "CỬA HÀNG ACC GENSHIN IMPACT WAIFU";
if ($selected_game == 'fo4')      $game_title = "CỬA HÀNG ACC FIFA ONLINE 4";

$get_accounts = $conn->query("SELECT * FROM accounts WHERE game_key = '$selected_game' ORDER BY id DESC");
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title><?php echo $game_title; ?> - KazuShop</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { background-color: #0f111a; color: #fff; font-family: system-ui; }
        .navbar-custom { background-color: #161925; border-bottom: 2px solid #ffc107; }
        .store-banner { background: linear-gradient(135deg, #1e1b4b 0%, #311042 100%); border-radius: 16px; padding: 40px; margin-bottom: 40px; border: 1px solid rgba(255,193,7,0.2); }
        .acc-card { background-color: #161925; border: 1px solid rgba(255,255,255,0.08); border-radius: 12px; transition: transform 0.2s; overflow: hidden; }
        .acc-card:hover { transform: translateY(-5px); border-color: #ffc107; }
        .price-text { color: #f59e0b; font-size: 1.3rem; font-weight: bold; }
        .modal-custom .modal-content { background-color: #161925; border: 2px solid #ffc107; color: #fff; }
        .modal-custom .modal-header { border-bottom: 1px solid rgba(255,255,255,0.1); }
        .modal-custom .modal-footer { border-top: 1px solid rgba(255,255,255,0.1); }
    </style>
</head>
<body>

    <nav class="navbar navbar-expand-lg navbar-dark navbar-custom py-3 mb-4">
        <div class="container">
            <a class="navbar-brand fw-bold text-warning fs-3" href="index.php"><i class="fa-solid fa-gamepad me-2"></i>KazuShop</a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav"><span class="navbar-toggler-icon"></span></button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav me-auto mb-2 mb-lg-0">
                    <li class="nav-item"><a class="nav-link" href="index.php">Trang Chủ</a></li>
                    <li class="nav-item"><a class="nav-link active" href="account.php">Mua Acc Game</a></li>
                    <li class="nav-item"><a class="nav-link" href="lucky.php">Vòng Quay May Mắn</a></li>
                    <li class="nav-item"><a class="nav-link" href="history.php">Lịch Sử Giao Dịch</a></li>
                </ul>
                <div class="d-flex align-items-center">
                    <?php if (isset($_SESSION['username'])): ?>
                        <span class="badge bg-dark border border-warning px-3 py-2 text-warning fs-6" id="nav_balance_display">
                            <i class="fa-solid fa-user-circle me-1"></i><?php echo $_SESSION['username']; ?>: 
                            <?php 
                                $u_name = $_SESSION['username'];
                                $q = $conn->query("SELECT balance FROM users WHERE username = '$u_name'");
                                $r = $q->fetch_assoc();
                                echo number_format($r['balance'], 0, ',', '.') . "đ";
                            ?>
                        </span>
                    <?php else: ?>
                        <a href="index.php" class="btn btn-outline-warning btn-sm"><i class="fa-solid fa-right-to-bracket me-1"></i>Đăng Nhập</a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </nav>

    <div class="container py-4">
        <div class="d-flex justify-content-center gap-3 mb-5 flex-wrap">
            <a href="account.php?game=valorant" class="btn <?php echo $selected_game=='valorant'?'btn-warning':'btn-outline-secondary text-white'; ?> px-4 fw-bold"><i class="fa-solid fa-crosshairs me-1"></i>VALORANT</a>
            <a href="account.php?game=lienquan" class="btn <?php echo $selected_game=='lienquan'?'btn-warning':'btn-outline-secondary text-white'; ?> px-4 fw-bold"><i class="fa-solid fa-shield-halved me-1"></i>LIÊN QUÂN</a>
            <a href="account.php?game=genshin" class="btn <?php echo $selected_game=='genshin'?'btn-warning':'btn-outline-secondary text-white'; ?> px-4 fw-bold"><i class="fa-solid fa-wand-magic-sparkles me-1"></i>GENSHIN</a>
            <a href="account.php?game=fo4" class="btn <?php echo $selected_game=='fo4'?'btn-warning':'btn-outline-secondary text-white'; ?> px-4 fw-bold"><i class="fa-solid fa-soccer-ball me-1"></i>FIFA ONLINE 4</a>
        </div>

        <div class="store-banner shadow">
            <h2 class="fw-bold text-warning mb-2 text-uppercase"><i class="fa-solid fa-tags me-2"></i><?php echo $game_title; ?></h2>
            <p class="text-white-50 m-0">Tự động giao mật mã nick sạch 100% qua hệ thống Popup thông minh và lưu trữ vĩnh viễn bảo mật tại trang Lịch sử.</p>
        </div>

        <div class="row g-4">
            <?php if($get_accounts && $get_accounts->num_rows > 0): ?>
                <?php while ($acc = $get_accounts->fetch_assoc()): ?>
                    <div class="col-xl-3 col-lg-4 col-md-6">
                        <div class="acc-card h-100 shadow-sm d-flex flex-column">
                            <div class="position-relative">
                                <img src="<?php echo htmlspecialchars($acc['image_url']); ?>" class="w-100 object-fit-cover" style="height:180px;" alt="Thumnail">
                                <span class="position-absolute top-0 start-0 m-2 badge <?php echo $acc['status'] == 'Còn hàng' ? 'bg-success' : 'bg-danger'; ?> px-2 py-1">
                                    <?php echo $acc['status']; ?>
                                </span>
                                <span class="position-absolute bottom-0 end-0 m-2 badge bg-dark text-warning border border-warning small">MS #<?php echo $acc['id']; ?></span>
                            </div>
                            <div class="p-3 d-flex flex-column flex-grow-1">
                                <h6 class="fw-bold text-light text-truncate mb-2"><?php echo htmlspecialchars($acc['name']); ?></h6>
                                <p class="text-white-50 small mb-3 text-truncate-2" style="font-size:0.85rem; min-height:38px;"><?php echo htmlspecialchars($acc['description']); ?></p>
                                <div class="mt-auto d-flex justify-content-between align-items-center pt-2 border-top border-secondary border-opacity-20">
                                    <span class="price-text"><?php echo number_format($acc['price'], 0, ',', '.'); ?>đ</span>
                                    <?php if ($acc['status'] == 'Còn hàng'): ?>
                                        <button class="btn btn-warning btn-sm fw-bold px-3 btn-buy-account" data-id="<?php echo $acc['id']; ?>" data-title="<?php echo htmlspecialchars($acc['name']); ?>" data-price="<?php echo $acc['price']; ?>">
                                            <i class="fa-solid fa-shopping-cart me-1"></i>Mua Ngay
                                        </button>
                                    <?php else: ?>
                                        <button class="btn btn-secondary btn-sm disabled px-3">Hết hàng</button>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endwhile; ?>
            <?php else: ?>
                <div class="col-12 text-center text-muted py-5">
                    <i class="fa-solid fa-folder-open fs-1 mb-3 text-white-50"></i>
                    <p class="m-0">Hiện tại mục này chưa cập nhật tài khoản game nào lên kệ hàng.</p>
                </div>
            <?php endif; ?>
        </div>

        <div class="row mt-5 pt-4 border-top border-secondary border-opacity-30">
            <div class="col-lg-5 mx-auto">
                <div class="card bg-dark text-white p-4 border border-warning border-opacity-50 shadow-lg" style="border-radius:14px;">
                    <h5 class="fw-bold text-warning mb-3 text-center"><i class="fa-solid fa-bolt me-2"></i>NẠP ĐỒNG GIAO DỊCH QUA ID GAME</h5>
                    <form id="frm_service_topup">
                        <input type="hidden" name="service_key" value="<?php echo $selected_game; ?>">
                        <div class="mb-3">
                            <label class="form-label text-white-50 small">Nhập chính xác ID nhân vật Game:</label>
                            <input type="text" id="player_id" class="form-control bg-secondary bg-opacity-20 text-white border-secondary" placeholder="Ví dụ: KazuNo1#123 hoặc UID..." required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label text-white-50 small">Chọn gói vật phẩm ưu đãi:</label>
                            <select id="package_select" class="form-select bg-secondary bg-opacity-20 text-white border-secondary">
                                <?php if($selected_game == 'valorant'): ?>
                                    <option value="50000">Gói 320 VP giá trị 50.000đ</option>
                                    <option value="100000">Gói 700 VP giá trị 100.000đ</option>
                                <?php elseif($selected_game == 'lienquan'): ?>
                                    <option value="20000">Gói 45 Quân Huy giá trị 20.000đ</option>
                                    <option value="50000">Gói 115 Quân Huy giá trị 50.000đ</option>
                                <?php elseif($selected_game == 'genshin'): ?>
                                    <option value="100000">Gói 300 Căn Nguyên giá trị 100.000đ</option>
                                    <option value="200000">Gói 980 Căn Nguyên giá trị 200.000đ</option>
                                <?php else: ?>
                                    <option value="50000">Gói 80 FC Online giá trị 50.000đ</option>
                                    <option value="200000">Gói 360 FC Online giá trị 200.000đ</option>
                                <?php endif; ?>
                            </select>
                        </div>
                        <button type="submit" class="btn btn-warning w-100 fw-bold"><i class="fa-solid fa-paper-plane me-1"></i>Gửi Đơn Đăng Ký Nạp</button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade modal-custom" id="invoiceModal" data-bs-backdrop="static" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title text-warning fw-bold"><i class="fa-solid fa-file-invoice-dollar me-2"></i>HÓA ĐƠN GIAO DỊCH HỆ THỐNG</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="p-3 bg-dark bg-opacity-40 rounded border border-secondary border-opacity-30 mb-3 fs-6">
                        <div class="row mb-2">
                            <div class="col-5 text-white-50">Mã Đơn Hàng:</div>
                            <div class="col-7 fw-bold text-info" id="inv_id">#00</div>
                        </div>
                        <div class="row mb-2">
                            <div class="col-5 text-white-50">Chuyên Mục:</div>
                            <div class="col-7 text-uppercase fw-bold text-white" id="inv_game">VALORANT</div>
                        </div>
                        <div class="row mb-2">
                            <div class="col-5 text-white-50">Tên Sản Phẩm:</div>
                            <div class="col-7 text-warning fw-bold" id="inv_title">Tài khoản vip</div>
                        </div>
                        <hr class="my-2 text-secondary">
                        <div class="row mb-2">
                            <div class="col-5 text-white-50" id="lbl_user">Tài khoản đăng nhập:</div>
                            <div class="col-7"><code class="text-success fw-bold bg-dark p-1 rounded" id="inv_username">user123</code></div>
                        </div>
                        <div class="row mb-2">
                            <div class="col-5 text-white-50" id="lbl_pass">Mật khẩu Acc Game:</div>
                            <div class="col-7"><code class="text-danger fw-bold bg-dark p-1 rounded" id="inv_password">pass123</code></div>
                        </div>
                        <hr class="my-2 text-secondary">
                        <div class="row mb-2">
                            <div class="col-5 text-white-50">Thanh Toán Trừ Ví:</div>
                            <div class="col-7 fw-bold text-warning" id="inv_price">150,000đ</div>
                        </div>
                        <div class="row">
                            <div class="col-5 text-white-50">Thời Gian Giao Dịch:</div>
                            <div class="col-7 small text-white-50" id="inv_time">2026-06-26 00:00:00</div>
                        </div>
                    </div>
                    <p class="text-center text-white-50 small m-0"><i class="fa-solid fa-circle-info text-info me-1"></i>Bạn có thể xem lại toàn bộ hóa đơn này bất cứ lúc nào tại trang lịch sử.</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-warning w-100 fw-bold" data-bs-dismiss="modal" onclick="window.location.reload();">Xác Nhận & Hoàn Tất Trở Về</button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // HÀM HIỂN THỊ POPUP CHUNG
        function openInvoiceCommon(invoice) {
            if (!invoice) return;
            document.getElementById('inv_id').innerText = "#" + invoice.id;
            document.getElementById('inv_game').innerText = invoice.game;
            document.getElementById('inv_title').innerText = invoice.title;
            document.getElementById('inv_username').innerText = invoice.account_username;
            document.getElementById('inv_password').innerText = invoice.account_password;
            document.getElementById('inv_price').innerText = invoice.price.toLocaleString('vi-VN') + "đ";
            document.getElementById('inv_time').innerText = invoice.buy_time;

            const invoiceModal = new bootstrap.Modal(document.getElementById('invoiceModal'));
            invoiceModal.show();
        }

        // XỬ LÝ SỰ KIỆN FETCH MUA ACC GAME
        document.querySelectorAll('.btn-buy-account').forEach(button => {
            button.addEventListener('click', function() {
                const accId = this.getAttribute('data-id');
                const accTitle = this.getAttribute('data-title');
                const accPrice = this.getAttribute('data-price');

                if (!confirm(`Bạn có chắc chắn muốn trích ví số tiền ${parseInt(accPrice).toLocaleString('vi-VN')}đ để mua: "${accTitle}"?`)) {
                    return;
                }

                const params = new URLSearchParams();
                params.append('buy_account_action', '1');
                params.append('account_id', accId);

                fetch('account.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: params.toString()
                })
                .then(res => res.json())
                .then(data => {
                    if (data.status === 'success') {
                        const navBalance = document.getElementById('nav_balance_display');
                        if (navBalance) {
                            navBalance.innerHTML = `<i class="fa-solid fa-user-circle me-1"></i><?php echo isset($_SESSION['username']) ? $_SESSION['username'] : ''; ?>: ` + data.new_balance;
                        }

                        if(document.getElementById('lbl_user')) document.getElementById('lbl_user').innerText = "Tài khoản đăng nhập:";
                        if(document.getElementById('lbl_pass')) document.getElementById('lbl_pass').innerText = "Mật khẩu Acc Game:";

                        const invoiceData = {
                            id: data.id,
                            game: data.game,
                            title: data.title,
                            account_username: data.account_username,
                            account_password: data.account_password,
                            price: data.price,
                            buy_time: data.buy_time
                        };
                        openInvoiceCommon(invoiceData);
                    } else {
                        alert("Thất bại: " + data.message);
                    }
                })
                .catch(err => {
                    console.error(err);
                    alert("Lỗi kết nối máy chủ! Hãy đăng nhập để kiểm tra số dư trước khi mua.");
                });
            });
        });

        // XỬ LÝ SỰ KIỆN GỬI ĐƠN NẠP GAME
        const frmService = document.getElementById('frm_service_topup');
        if (frmService) {
            frmService.addEventListener('submit', function(e) {
                e.preventDefault();
                const pId = document.getElementById('player_id').value;
                const pSelect = document.getElementById('package_select');
                const pPrice = pSelect.value;
                const sKey = this.querySelector('input[name="service_key"]').value;

                const params = new URLSearchParams();
                params.append('service_topup_action', '1');
                params.append('service_key', sKey);
                params.append('player_id', pId);
                params.append('package_price', pPrice);

                fetch('account.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: params.toString()
                })
                .then(res => res.json())
                .then(data => {
                    if (data.status === 'success') {
                        const navBalance = document.getElementById('nav_balance_display');
                        if (navBalance) {
                            navBalance.innerHTML = `<i class="fa-solid fa-user-circle me-1"></i><?php echo isset($_SESSION['username']) ? $_SESSION['username'] : ''; ?>: ` + data.new_balance;
                        }
                        document.getElementById('player_id').value = '';

                        if(document.getElementById('lbl_user')) document.getElementById('lbl_user').innerText = "Dữ liệu thông tin nạp:";
                        if(document.getElementById('lbl_pass')) document.getElementById('lbl_pass').innerText = "Trạng thái phê duyệt:";
                        
                        openInvoiceCommon(data.invoice);
                    } else { 
                        alert("Hệ thống từ chối: " + data.message); 
                    }
                })
                .catch(err => {
                    console.error(err);
                    alert('Lỗi hệ thống gửi đơn nạp game!');
                });
            });
        }
    </script>
</body>
</html>