<?php
session_start();

// CẤU HÌNH KẾT NỐI DATABASE
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "detailon";

$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    die("<div class='alert alert-danger'>Kết nối cơ sở dữ liệu thất bại: " . $conn->connect_error . "</div>");
}
mysqli_set_charset($conn, "utf8mb4");

// --- XỬ LÝ ĐĂNG KÝ THÀNH VIÊN ---
if (isset($_POST['register_action'])) {
    $reg_user = mysqli_real_escape_string($conn, $_POST['reg_username']);
    $reg_email = mysqli_real_escape_string($conn, $_POST['reg_email']);
    $reg_pass = password_hash($_POST['reg_password'], PASSWORD_DEFAULT);

    $check_exist = $conn->query("SELECT id FROM users WHERE username='$reg_user'");
    if ($check_exist->num_rows > 0) {
        echo "<script>alert('Tên đăng nhập này đã tồn tại trên hệ thống!');</script>";
    } else {
        $insert_user = $conn->query("INSERT INTO users (username, email, password, balance) VALUES ('$reg_user', '$reg_email', '$reg_pass', 0)");
        if ($insert_user) {
            $_SESSION['username'] = $reg_user;
            $_SESSION['balance'] = 0;
            echo "<script>alert('Đăng ký tài khoản thành công!'); window.location.href='index.php';</script>";
        }
    }
}

// --- XỬ LÝ ĐĂNG NHẬP THÀNH VIÊN ---
if (isset($_POST['login_action'])) {
    $log_user = mysqli_real_escape_string($conn, $_POST['log_username']);
    $log_pass = $_POST['log_password'];

    $result_user = $conn->query("SELECT * FROM users WHERE username='$log_user'");
    if ($result_user && $result_user->num_rows > 0) {
        $user_data = $result_user->fetch_assoc();
        if (password_verify($log_pass, $user_data['password'])) {
            $_SESSION['username'] = $user_data['username'];
            $_SESSION['balance'] = $user_data['balance'];
            echo "<script>alert('Đăng nhập hệ thống thành công!'); window.location.href='index.php';</script>";
        } else {
            echo "<script>alert('Mật khẩu đăng nhập không chính xác!');</script>";
        }
    } else {
        echo "<script>alert('Tài khoản không tồn tại trên hệ thống!');</script>";
    }
}

// --- XỬ LÝ ĐĂNG XUẤT ---
if (isset($_GET['action']) && $_GET['action'] == 'logout') {
    session_destroy();
    header("Location: index.php");
    exit();
}

// --- XỬ LÝ NẠP TIỀN VÀO VÍ SHOP (AJAX – trả JSON để hiện popup hóa đơn) ---
if (isset($_POST['deposit_wallet_action'])) {
    header('Content-Type: application/json; charset=utf-8');

    if (!isset($_SESSION['username'])) {
        echo json_encode(['status' => 'error', 'message' => 'Vui lòng đăng nhập trước khi nạp tiền vào ví!']);
        exit();
    }

    $current_user = $_SESSION['username'];
    $card_type    = mysqli_real_escape_string($conn, $_POST['card_type']  ?? '');
    $card_amount  = intval($_POST['card_amount']);
    $card_seri    = mysqli_real_escape_string($conn, trim($_POST['card_seri'] ?? ''));
    $card_pin     = mysqli_real_escape_string($conn, trim($_POST['card_pin']  ?? ''));

    // Kiểm tra đầu vào
    if (empty($card_seri) || empty($card_pin) || $card_amount <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Vui lòng nhập đầy đủ Số Seri và Mã Pin thẻ cào!']);
        exit();
    }

    // Tạo bảng history_cards nếu chưa có
    $conn->query("CREATE TABLE IF NOT EXISTS `history_cards` (
        `id`         INT AUTO_INCREMENT PRIMARY KEY,
        `username`   VARCHAR(100) NOT NULL,
        `card_type`  VARCHAR(50)  NOT NULL,
        `card_amount` INT         NOT NULL,
        `card_seri`  VARCHAR(100) NOT NULL,
        `card_pin`   VARCHAR(100) NOT NULL,
        `status`     VARCHAR(50)  DEFAULT 'Đã duyệt',
        `created_at` TIMESTAMP    DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // Thêm cột status nếu bảng đã tồn tại trước khi có cột này
    $chk_status = $conn->query("SHOW COLUMNS FROM `history_cards` LIKE 'status'");
    if ($chk_status && $chk_status->num_rows === 0) {
        $conn->query("ALTER TABLE `history_cards` ADD COLUMN `status` VARCHAR(50) DEFAULT 'Đã duyệt'");
    }

    // Thêm cột total_deposit vào users nếu chưa có
    $chk_dep = $conn->query("SHOW COLUMNS FROM `users` LIKE 'total_deposit'");
    if ($chk_dep && $chk_dep->num_rows === 0) {
        $conn->query("ALTER TABLE `users` ADD COLUMN `total_deposit` INT(11) NOT NULL DEFAULT 0");
    }

    // 1) Ghi nhận lịch sử nạp thẻ vào backend
    $ins = $conn->query("INSERT INTO history_cards (username, card_type, card_amount, card_seri, card_pin, status)
        VALUES ('$current_user', '$card_type', $card_amount, '$card_seri', '$card_pin', 'Đã duyệt')");

    if (!$ins) {
        echo json_encode(['status' => 'error', 'message' => 'Lỗi ghi backend: ' . $conn->error]);
        exit();
    }
    $new_record_id = $conn->insert_id;

    // 2) Cộng tiền ví + cộng tổng nạp tích lũy (mốc thưởng vòng quay)
    $upd = $conn->query("UPDATE users
        SET balance       = balance + $card_amount,
            total_deposit = total_deposit + $card_amount
        WHERE username = '$current_user'");

    if (!$upd) {
        // Rollback: xóa bản ghi vừa chèn
        $conn->query("DELETE FROM history_cards WHERE id = $new_record_id");
        echo json_encode(['status' => 'error', 'message' => 'Lỗi cập nhật số dư: ' . $conn->error]);
        exit();
    }

    // 3) Lấy số dư mới nhất từ DB, đồng bộ lại session
    $q = $conn->query("SELECT balance FROM users WHERE username = '$current_user'");
    $r = $q->fetch_assoc();
    $_SESSION['balance'] = intval($r['balance']);

    echo json_encode([
        'status'      => 'success',
        'new_balance' => number_format($r['balance'], 0, ',', '.') . 'đ',
        'card_type'   => $card_type,
        'card_amount' => number_format($card_amount, 0, ',', '.') . 'đ',
        'card_seri'   => $card_seri,
        'record_id'   => $new_record_id,
        'buy_time'    => date('d/m/Y H:i:s')
    ]);
    exit();
}

// --- XỬ LÝ GỬI ĐƠN NẠP GAME LÊN BACKEND (YÊU CẦU 2 & 3) ---
if (isset($_POST['nap_game_action'])) {
    if (!isset($_SESSION['username'])) {
        echo "<script>alert('Vui lòng đăng nhập trước khi thực hiện nạp game!'); window.location.href='index.php';</script>";
        exit();
    } else {
        $username = $_SESSION['username'];
        $game_type = mysqli_real_escape_string($conn, $_POST['game_type']);
        $package_amount = intval($_POST['package_amount']);
        $player_id = mysqli_real_escape_string($conn, $_POST['player_id']);
        
        if ($package_amount <= 0 || empty($player_id)) {
            echo "<script>alert('Thông tin dữ liệu nạp game không hợp lệ!'); window.location.href='index.php';</script>";
            exit();
        }

        // Kiểm tra ví tài khoản
        $user_check = $conn->query("SELECT balance FROM users WHERE username = '$username'");
        if ($user_check && $user_check->num_rows > 0) {
            $user_row = $user_check->fetch_assoc();
            $current_balance = intval($user_row['balance']);
            
            if ($current_balance < $package_amount) {
                echo "<script>alert('Số dư tài khoản ví của bạn không đủ để nạp gói này!'); window.location.href='index.php';</script>";
                exit();
            }
            
            // Trừ tiền tài khoản và đồng bộ hàng chờ xét duyệt
            $deduct_wallet = $conn->query("UPDATE users SET balance = balance - $package_amount WHERE username = '$username'");
            if ($deduct_wallet) {
                $_SESSION['balance'] = $current_balance - $package_amount;
                
                // Đồng bộ dữ liệu nạp lên bảng backend order_services ở trạng thái Chờ phê duyệt
                $insert_order = $conn->query("INSERT INTO order_services (username, game_type, package_amount, player_id, status) VALUES ('$username', '$game_type', $package_amount, '$player_id', 'Chờ phê duyệt')");
                if ($insert_order) {
                    echo "<script>alert('Gửi yêu cầu duyệt nạp thành công! Đang chờ Admin xác nhận hoặc hủy đơn hoàn tiền.'); window.location.href='index.php';</script>";
                    exit();
                } else {
                    // Hoàn tiền nếu ghi log thất bại
                    $conn->query("UPDATE users SET balance = balance + $package_amount WHERE username = '$username'");
                    $_SESSION['balance'] = $current_balance;
                    echo "<script>alert('Lỗi đồng bộ dữ liệu dịch vụ lên hệ thống!'); window.location.href='index.php';</script>";
                    exit();
                }
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>KazuShop - Hệ Thống Dịch Vụ Game Premium</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Roboto:wght@400;500;700;900&display=swap" rel="stylesheet">

    <style>
        body { background-color: #0f111a; color: #ffffff; font-family: 'Roboto', sans-serif; }
        .navbar-custom { background-color: #161925; border-bottom: 2px solid #f59e0b; }
        .navbar-brand { font-weight: 900; font-size: 1.5rem; color: #fff !important; letter-spacing: 1px; }
        
        /* HAMBURGER DROPDOWN */
        .custom-hamburger-dropdown { position: relative; display: inline-block; }
        .custom-hamburger-dropdown::after { content: ""; position: absolute; bottom: -20px; left: 0; width: 100%; height: 20px; }
        .custom-hamburger-dropdown .dropdown-menu { display: none; position: absolute; top: 100%; left: 0; margin-top: 5px !important; background-color: #161925; border: 2px solid #f59e0b; box-shadow: 0 10px 30px rgba(0, 0, 0, 0.7); z-index: 1060; min-width: 220px; }
        .custom-hamburger-dropdown:hover .dropdown-menu, .custom-hamburger-dropdown .dropdown-menu:hover { display: block !important; }
        .custom-hamburger-dropdown .dropdown-item { color: #ffffff; padding: 12px 20px; font-weight: 500; transition: all 0.2s; }
        .custom-hamburger-dropdown .dropdown-item:hover { background-color: #f59e0b; color: #0f111a; }

        .user-badge { background: #24293e; border: 1px solid rgba(255,193,7,0.5); color: #ffc107; font-weight: bold; padding: 6px 15px; border-radius: 8px; }
        .shop-banner-container { height: 420px; background: linear-gradient(180deg, rgba(15,17,26,0.4) 0%, rgba(15,17,26,0.95) 100%), url('https://photo.znews.vn/w660/Uploaded/wyhktpu/2024_10_16/2.jpg') center/cover no-repeat; border-radius: 16px; border: 2px solid rgba(245, 158, 11, 0.2); }
        .category-header h2 { font-weight: 900; font-size: 2.2rem; text-transform: uppercase; background: linear-gradient(to right, #ffffff, #ffc107); -webkit-background-clip: text; -webkit-text-fill-color: transparent; }

        /* GAME CARDS STYLE */
        .game-card-wrapper { text-decoration: none !important; display: block; }
        .game-card { background: #161925; border: 2px solid rgba(255, 255, 255, 0.1); border-radius: 16px; overflow: hidden; transition: all 0.35s ease; }
        .game-card .img-container { position: relative; height: 180px; overflow: hidden; background: #24293e; }
        .game-card .img-container img { width: 100%; height: 100%; object-fit: cover; transition: transform 0.5s; }
        .game-card .game-info { padding: 20px; text-align: center; }
        .game-card .game-info h3 { font-size: 1.4rem; font-weight: 900; margin-bottom: 5px; }
        .game-card .game-info p { font-size: 0.9rem; color: #cbd5e1; margin: 0; }
        
        .card-valorant { border-color: #dc3545; }
        .card-lienquan { border-color: #0dcaf0; }
        .card-genshin { border-color: #198754; }
        .card-fo4 { border-color: #0d6efd; }
        .game-card-wrapper:hover .game-card { transform: translateY(-5px); box-shadow: 0 10px 20px rgba(255,255,255,0.05); }

        .section-form-box { background: #161925; border: 1px solid rgba(255, 255, 255, 0.08); border-radius: 16px; padding: 30px; box-shadow: 0 10px 30px rgba(0, 0, 0, 0.4); }
        .form-control-custom { background-color: #0f111a !important; border: 1px solid rgba(255,255,255,0.2) !important; color: #fff !important; }
        .form-control-custom:focus { border-color: #f59e0b !important; box-shadow: 0 0 0 0.25rem rgba(245, 158, 11, 0.25) !important; }
        .result-box { background: #0f111a; border-radius: 8px; padding: 15px; border-left: 4px solid #f59e0b; }
        .modal-custom-dark .modal-content { background-color: #161925; border: 2px solid #f59e0b; color: #fff; }
        .footer-custom { background-color: #161925; border-top: 3px solid #f59e0b; }
    </style>
</head>
<body>

    <nav class="navbar navbar-expand-lg navbar-custom sticky-top py-3">
        <div class="container">
            <div class="d-flex align-items-center">
                <div class="custom-hamburger-dropdown me-3">
                    <button class="btn text-white fs-4 p-0 shadow-none" type="button"><i class="fa-solid fa-bars text-warning"></i></button>
                    <ul class="dropdown-menu dropdown-menu-dark">
                        <li><a class="dropdown-item" href="#account-section"><i class="fa-solid fa-shopping-bag me-2 text-success"></i>Cửa Hàng Account</a></li>
                        <li><a class="dropdown-item" href="#wheel-section"><i class="fa-solid fa-gift me-2 text-warning"></i>Vòng Quay May Mắn</a></li>
                        <li><hr class="dropdown-divider border-secondary"></li>
                        <li><a class="dropdown-item" href="#nap-tai-khoan-vi"><i class="fa-solid fa-credit-card me-2 text-warning"></i>Nạp Ví Shop</a></li>
                        <li><a class="dropdown-item" href="#nap-game-giare"><i class="fa-solid fa-wallet me-2 text-info"></i>Nạp Gói Game</a></li>
                        <li><a class="dropdown-item" href="#cay-thue-sieutoc"><i class="fa-solid fa-bolt me-2 text-danger"></i>Cày Thuê</a></li>
                    </ul>
                </div>
                <a class="navbar-brand" href="index.php"><i class="fa-solid fa-gamepad text-warning me-2"></i>KazuShop</a>
            </div>
            <div class="d-flex align-items-center gap-2">
                <?php if (isset($_SESSION['username'])): ?>
                    <span class="user-badge"><?php echo $_SESSION['username']; ?>: <?php echo number_format($_SESSION['balance'], 0, ',', '.'); ?>đ</span>
                    <a href="?action=logout" class="btn btn-outline-danger btn-sm"><i class="fa-solid fa-sign-out-alt"></i></a>
                <?php else: ?>
                    <button class="btn btn-outline-light btn-sm fw-bold" data-bs-toggle="modal" data-bs-target="#loginModal">Đăng Nhập</button>
                    <button class="btn btn-warning btn-sm fw-bold text-dark" data-bs-toggle="modal" data-bs-target="#registerModal">Đăng Ký</button>
                <?php endif; ?>
            </div>
        </div>
    </nav>

    <div class="container py-4">
        <div class="shop-banner-container d-flex align-items-center p-5 mb-5 shadow-lg">
            <div>
                <span class="badge bg-danger text-white mb-3 fw-bold px-3 py-2 text-uppercase">Hệ thống Premium tự động</span>
                <h2 class="text-white display-4 mb-2" style="font-weight:900;">KAZUSHOP GAMING</h2>
                <p class="text-warning fs-4 mb-0 fw-bold">Cung cấp dịch vụ Game, Nạp tự động, Cày Thuê siêu tốc uy tín</p>
            </div>
        </div>

        <div class="text-center category-header mb-4" id="account-section">
            <p class="text-uppercase fw-bold text-warning mb-1"><i class="fa-solid fa-shopping-cart me-2"></i>Hệ Thống Gian Hàng</p>
            <h2>DANH MỤC MUA BÁN TÀI KHOẢN PREMIUM</h2>
        </div>
        <div class="row g-4 mb-5">
            <div class="col-md-6 col-12">
                <a href="account.php?game=valorant" class="game-card-wrapper">
                    <div class="game-card card-valorant">
                        <div class="img-container"><img src="https://placehold.co/600x320/1e293b/ffffff?text=Valorant+Premium+Store" alt="Valorant"></div>
                        <div class="game-info">
                            <h3 class="text-danger">VALORANT ACCOUNTS</h3>
                            <p>Kho tài khoản sở hữu hàng loạt Skin VIP, Dao hiếm độc quyền giá cực tốt.</p>
                            <span class="btn btn-outline-danger btn-sm px-4 mt-3 fw-bold">Truy Cập Cửa Hàng <i class="fa-solid fa-arrow-right ms-1"></i></span>
                        </div>
                    </div>
                </a>
            </div>
            <div class="col-md-6 col-12">
                <a href="account.php?game=lienquan" class="game-card-wrapper">
                    <div class="game-card card-lienquan">
                        <div class="img-container"><img src="https://placehold.co/600x320/1e293b/ffffff?text=Lien+Quan+Mobile+Store" alt="Liên Quân"></div>
                        <div class="game-info">
                            <h3 class="text-info">LIÊN QUÂN MOBILE</h3>
                            <p>Tài khoản Full Tướng, đầy đủ bảng ngọc và hàng trăm Trang phục Tuyệt Sắc.</p>
                            <span class="btn btn-outline-info btn-sm px-4 mt-3 fw-bold">Truy Cập Cửa Hàng <i class="fa-solid fa-arrow-right ms-1"></i></span>
                        </div>
                    </div>
                </a>
            </div>
            <div class="col-md-6 col-12">
                <a href="account.php?game=genshin" class="game-card-wrapper">
                    <div class="game-card card-genshin">
                        <div class="img-container"><img src="https://placehold.co/600x320/1e293b/ffffff?text=Genshin+Impact+Store" alt="Genshin"></div>
                        <div class="game-info">
                            <h3 class="text-success">GENSHIN IMPACT</h3>
                            <p>Acc chuẩn sạch thông tin, đa dạng nhân vật 5 sao gánh team, Reroll cực đỉnh.</p>
                            <span class="btn btn-outline-success btn-sm px-4 mt-3 fw-bold">Truy Cập Cửa Hàng <i class="fa-solid fa-arrow-right ms-1"></i></span>
                        </div>
                    </div>
                </a>
            </div>
            <div class="col-md-6 col-12">
                <a href="account.php?game=fo4" class="game-card-wrapper">
                    <div class="game-card card-fo4">
                        <div class="img-container"><img src="https://placehold.co/600x320/1e293b/ffffff?text=FIFA+Online+4+Store" alt="FIFA"></div>
                        <div class="game-info">
                            <h3 class="text-primary">FIFA ONLINE 4</h3>
                            <p>Đội hình giá trị hàng trăm tỷ BP, sở hữu các mùa thẻ ICONS nâng cấp tối đa.</p>
                            <span class="btn btn-outline-primary btn-sm px-4 mt-3 fw-bold">Truy Cập Cửa Hàng <i class="fa-solid fa-arrow-right ms-1"></i></span>
                        </div>
                    </div>
                </a>
            </div>
        </div>

        <div class="text-center category-header mb-4" id="wheel-section">
            <p class="text-uppercase fw-bold text-warning mb-1"><i class="fa-solid fa-gift me-2"></i>Thử Vận May</p>
            <h2>DANH MỤC VÒNG QUAY MAY MẮN NHẬN VẬT PHẨM KHỦNG</h2>
        </div>
        <div class="row g-4 mb-5">
            <div class="col-md-6 col-12">
                <a href="wheel.php?game=valorant" class="game-card-wrapper">
                    <div class="game-card card-valorant">
                        <div class="img-container"><img src="https://placehold.co/600x320/dc3545/ffffff?text=Vong+Quay+Valorant+VIP" alt="VQ Valorant"></div>
                        <div class="game-info">
                            <h3 class="text-danger">VÒNG QUAY VALORANT VIP</h3>
                            <p>Thử vận may sở hữu kho skin Vandal Prime, Phantom và hàng ngàn VP giá trị cực hời.</p>
                            <span class="btn btn-danger btn-sm px-4 mt-3 fw-bold"><i class="fa-solid fa-play me-1"></i>Vào Chơi Ngay</span>
                        </div>
                    </div>
                </a>
            </div>
            <div class="col-md-6 col-12">
                <a href="wheel.php?game=lienquan" class="game-card-wrapper">
                    <div class="game-card card-lienquan">
                        <div class="img-container"><img src="https://placehold.co/600x320/0dcaf0/ffffff?text=Vong+Quay+Lien+Quan+Sieu+Cap" alt="VQ Liên Quân"></div>
                        <div class="game-info">
                            <h3 class="text-info">VÒNG QUAY LIÊN QUÂN SIÊU CẤP</h3>
                            <p>Săn ngay trang phục Raz Muay Thái, Nakroth Thứ Nguyên Vệ Thần và Quân Huy tự động.</p>
                            <span class="btn btn-info btn-sm text-dark px-4 mt-3 fw-bold"><i class="fa-solid fa-play me-1"></i>Vào Chơi Ngay</span>
                        </div>
                    </div>
                </a>
            </div>
            <div class="col-md-6 col-12">
                <a href="wheel.php?game=genshin" class="game-card-wrapper">
                    <div class="game-card card-genshin">
                        <div class="img-container"><img src="https://placehold.co/600x320/198754/ffffff?text=Vong+Quay+Genshin+Impact" alt="VQ Genshin"></div>
                        <div class="game-info">
                            <h3 class="text-success">VÒNG QUAY GENSHIN IMPACT</h3>
                            <p>Cơ hội tích lũy hàng ngàn Nguyên Thạch, Thẻ Tháng hoặc nhận ngay Acc 5 sao xịn sò.</p>
                            <span class="btn btn-success btn-sm px-4 mt-3 fw-bold"><i class="fa-solid fa-play me-1"></i>Vào Chơi Ngay</span>
                        </div>
                    </div>
                </a>
            </div>
            <div class="col-md-6 col-12">
                <a href="wheel.php?game=fo4" class="game-card-wrapper">
                    <div class="game-card card-fo4">
                        <div class="img-container"><img src="https://placehold.co/600x320/0d6efd/ffffff?text=Vong+Quay+FIFA+Online+4" alt="VQ FIFA"></div>
                        <div class="game-info">
                            <h3 class="text-primary">VÒNG QUAY FIFA ONLINE 4</h3>
                            <p>Nhận ngẫu nhiên gói cầu thủ chỉ số ICONS cộng cao hoặc hàng chục tỷ BP nâng cấp đội hình.</p>
                            <span class="btn btn-primary btn-sm px-4 mt-3 fw-bold"><i class="fa-solid fa-play me-1"></i>Vào Chơi Ngay</span>
                        </div>
                    </div>
                </a>
            </div>
        </div>

        <hr class="border-secondary my-5">

        <div class="row g-4 mb-5">
            
            <div class="col-lg-4" id="nap-tai-khoan-vi">
                <div class="section-form-box h-100 border border-warning">
                    <h4 class="fw-bold text-warning mb-3"><i class="fa-solid fa-credit-card me-2"></i>1. NẠP TIỀN VÀO VÍ SHOP</h4>
                    <form id="formNapThe">
                        <div class="mb-2">
                            <label class="form-label small fw-bold text-white">Nhà mạng thẻ cào</label>
                            <select name="card_type" class="form-select form-control-custom" required>
                                <option value="Viettel">Viettel</option>
                                <option value="Vinaphone">Vinaphone</option>
                                <option value="Mobifone">Mobifone</option>
                            </select>
                        </div>
                        <div class="mb-2">
                            <label class="form-label small fw-bold text-white">Mệnh giá thẻ</label>
                            <select name="card_amount" class="form-select form-control-custom" required>
                                <option value="50000">50.000đ</option>
                                <option value="100000">100.000đ</option>
                                <option value="200000">200.000đ</option>
                                <option value="500000">500.000đ</option>
                            </select>
                        </div>
                        <div class="mb-2">
                            <label class="form-label small fw-bold text-white">Số Seri thẻ</label>
                            <input type="text" name="card_seri" class="form-control form-control-custom py-1" placeholder="Nhập số Seri thẻ..." required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-bold text-white">Mã Pin thẻ</label>
                            <input type="text" name="card_pin" class="form-control form-control-custom py-1" placeholder="Nhập mã Pin thẻ..." required>
                        </div>
                        <div id="napTheMsg"></div>
                        <button type="submit" id="btnNapThe" name="deposit_wallet_action" class="btn btn-warning w-100 fw-bold text-dark">
                            <i class="fa-solid fa-bolt me-2"></i>NẠP THẺ NGAY
                        </button>
                    </form>
                </div>
            </div>

            <div class="col-lg-4" id="nap-game-giare">
                <div class="section-form-box h-100 border border-info">
                    <h4 class="fw-bold text-info mb-3"><i class="fa-solid fa-wallet me-2"></i>2. NẠP GAME GIÁ RẺ</h4>
                    <form action="" method="POST">
                        <div class="mb-2">
                            <label class="form-label small fw-bold text-white">Game cần nạp</label>
                            <select class="form-select form-control-custom" id="gameTopupSelect" name="game_type" onchange="updateGamePackages()" required>
                                <option value="Liên Quân Mobile">Liên Quân Mobile (Quân Huy)</option>
                                <option value="Valorant">Valorant (Valorant Points)</option>
                                <option value="Free Fire">Free Fire (Kim Cương)</option>
                                <option value="FC Online">FC Online (FC)</option>
                            </select>
                        </div>
                        <div class="mb-2">
                            <label class="form-label small fw-bold text-white">Gói nạp / Loại vật phẩm</label>
                            <select class="form-select form-control-custom" id="packageSelect" name="package_amount" onchange="calculateTopup()" required>
                                </select>
                        </div>
                        <div class="mb-2">
                            <label class="form-label small fw-bold text-white">Cách thức thanh toán</label>
                            <select class="form-select form-control-custom" required>
                                <option value="wallet">Trừ trực tiếp số dư Ví Shop</option>
                                <option value="momo">Ví Điện Tử MoMo tự động</option>
                                <option value="atm">Chuyển khoản Ngân Hàng / ATM</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-bold text-white">Tài khoản hoặc ID nhân vật</label>
                            <input type="text" class="form-control form-control-custom py-1" name="player_id" placeholder="Nhập ID, Tên Ingame hoặc Riot ID..." required>
                        </div>
                        <div class="result-box mb-3 py-2">
                            <div class="d-flex justify-content-between mb-1 small text-light"><span>Thanh toán thực tế:</span><span id="topupPayment" class="fw-bold text-warning">0đ</span></div>
                            <div class="d-flex justify-content-between small text-light"><span>Nhận vào Game:</span><span id="topupInGame" class="fw-bold text-success">0</span></div>
                        </div>
                        <button type="submit" name="nap_game_action" class="btn btn-info w-100 fw-bold text-dark">XÁC NHẬN NẠP GAME</button>
                    </form>
                </div>
            </div>

            <div class="col-lg-4" id="cay-thue-sieutoc">
                <div class="section-form-box h-100 border border-danger">
                    <h4 class="fw-bold text-danger mb-3"><i class="fa-solid fa-arrow-up-trend-dots me-2"></i>3. CÀY THUÊ SIÊU TỐC</h4>
                    <form action="" method="POST">
                        <div class="mb-2">
                            <label class="form-label small fw-bold text-white">Game cần cày thuê</label>
                            <select class="form-select form-control-custom" required>
                                <option value="valorant">Valorant (Nâng Bậc Xếp Hạng)</option>
                                <option value="lienquan">Liên Quân Mobile (Leo Hạng Siêu Tốc)</option>
                                <option value="genshin">Genshin Impact (Nhiệm Vụ / Thám Hiểm Map)</option>
                                <option value="fo4">FIFA Online 4 (Đá Tay / GLKB)</option>
                            </select>
                        </div>
                        <div class="mb-2">
                            <label class="form-label small fw-bold text-white">Dịch vụ yêu cầu</label>
                            <select class="form-select form-control-custom" required>
                                <option value="rank">Cày cấp Rank mục tiêu (Bao Thắng)</option>
                                <option value="quest">Làm trọn gói nhiệm vụ Ngày / Tuần / Sự kiện</option>
                                <option value="farm">Cày tài nguyên / Đi phó bản tích lũy</option>
                            </select>
                        </div>
                        <div class="mb-2">
                            <label class="form-label small fw-bold text-white">Cách thức thanh toán</label>
                            <select class="form-select form-control-custom" required>
                                <option value="wallet">Trừ trực tiếp số dư Ví Shop</option>
                                <option value="momo">Ví Điện Tử MoMo tự động</option>
                                <option value="atm">Chuyển khoản Ngân Hàng / ATM</option>
                            </select>
                        </div>
                        <div class="row g-2 mb-3">
                            <div class="col-6">
                                <label class="form-label text-white-50 m-0" style="font-size:0.8rem;">Tài khoản đăng nhập</label>
                                <input type="text" class="form-control form-control-custom py-1" placeholder="User hoặc Email..." required>
                            </div>
                            <div class="col-6">
                                <label class="form-label text-white-50 m-0" style="font-size:0.8rem;">Mật khẩu game</label>
                                <input type="password" class="form-control form-control-custom py-1" placeholder="Nhập Password..." required>
                            </div>
                        </div>
                        <button type="button" class="btn btn-danger w-100 fw-bold" onclick="alert('Hệ thống đã nhận thông tin đặt lịch cày thuê! Booster sẽ kết nối ngay.')">GỬI YÊU CẦU ĐẶT LỊCH</button>
                    </form>
                </div>
            </div>

        </div>
    </div>

    <footer class="footer-custom py-4 mt-5 text-center text-secondary small">
        <div class="container">
            <p class="mb-0">&copy; 2026 KazuShop. Phát triển vận hành bởi <span class="text-warning fw-bold">Nguyễn Trung Kiên</span>.</p>
        </div>
    </footer>

    <!-- MODAL HÓA ĐƠN NẠP THẺ VÍ SHOP -->
    <div class="modal fade modal-custom-dark" id="modalHoaDonNap" tabindex="-1" data-bs-backdrop="static">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header border-bottom border-secondary">
                    <h5 class="modal-title text-success fw-bold">
                        <i class="fa-solid fa-circle-check me-2"></i>NẠP THẺ THÀNH CÔNG!
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="p-3 bg-dark bg-opacity-40 rounded border border-secondary border-opacity-30 mb-3 fs-6">
                        <div class="row mb-2">
                            <div class="col-5 text-white-50">Mã giao dịch:</div>
                            <div class="col-7 fw-bold text-info" id="rc_id">#00</div>
                        </div>
                        <div class="row mb-2">
                            <div class="col-5 text-white-50">Nhà mạng:</div>
                            <div class="col-7 fw-bold text-white" id="rc_type">-</div>
                        </div>
                        <div class="row mb-2">
                            <div class="col-5 text-white-50">Mệnh giá:</div>
                            <div class="col-7 fw-bold text-success" id="rc_amount">-</div>
                        </div>
                        <div class="row mb-2">
                            <div class="col-5 text-white-50">Số Seri:</div>
                            <div class="col-7"><code class="text-warning" id="rc_seri">-</code></div>
                        </div>
                        <hr class="my-2 border-secondary">
                        <div class="row mb-2">
                            <div class="col-5 text-white-50">Số dư ví mới:</div>
                            <div class="col-7 fw-bold text-warning fs-5" id="rc_balance">-</div>
                        </div>
                        <div class="row">
                            <div class="col-5 text-white-50">Thời gian:</div>
                            <div class="col-7 small text-white-50" id="rc_time">-</div>
                        </div>
                    </div>
                    <p class="text-center text-white-50 small m-0">
                        <i class="fa-solid fa-circle-info text-info me-1"></i>Dữ liệu đã được lưu vào hệ thống backend.
                    </p>
                </div>
                <div class="modal-footer border-top border-secondary">
                    <button type="button" class="btn btn-success w-100 fw-bold" data-bs-dismiss="modal">
                        <i class="fa-solid fa-check me-1"></i>Hoàn Tất
                    </button>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade modal-custom-dark" id="loginModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form action="" method="POST">
                    <div class="modal-body p-4">
                        <h5 class="fw-bold text-warning mb-3">ĐĂNG NHẬP HỆ THỐNG</h5>
                        <div class="mb-3"><input type="text" name="log_username" class="form-control form-control-custom" placeholder="Tên đăng nhập" required></div>
                        <div class="mb-3"><input type="password" name="log_password" class="form-control form-control-custom" placeholder="Mật khẩu" required></div>
                        <button type="submit" name="login_action" class="btn btn-warning w-100 fw-bold text-dark">ĐĂNG NHẬP</button>
                        <div class="text-center mt-3 small text-secondary">
                            Chưa có tài khoản? <a href="#" class="text-warning fw-bold" data-bs-toggle="modal" data-bs-target="#registerModal">Đăng ký ngay</a>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="modal fade modal-custom-dark" id="registerModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form action="" method="POST">
                    <div class="modal-body p-4">
                        <h5 class="fw-bold text-warning mb-3">ĐĂNG KÝ TÀI KHOẢN MỚI</h5>
                        <div class="mb-3">
                            <input type="text" name="reg_username" class="form-control form-control-custom" placeholder="Tên đăng nhập mong muốn" required>
                        </div>
                        <div class="mb-3">
                            <input type="email" name="reg_email" class="form-control form-control-custom" placeholder="Địa chỉ Email của bạn" required>
                        </div>
                        <div class="mb-3">
                            <input type="password" name="reg_password" class="form-control form-control-custom" placeholder="Mật khẩu bảo mật" required>
                        </div>
                        <button type="submit" name="register_action" class="btn btn-warning w-100 fw-bold text-dark">ĐĂNG KÝ NGAY</button>
                        <div class="text-center mt-3 small text-secondary">
                            Đã có tài khoản? <a href="#" class="text-warning fw-bold" data-bs-toggle="modal" data-bs-target="#loginModal">Đăng nhập ngay</a>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        const gamePackages = {
            "Liên Quân Mobile": [
                { name: "Gói 20.000đ - Giá 20.000đ", price: 20000, receive: "40 Quân Huy" },
                { name: "Gói 50.000đ - Giá 50.000đ", price: 50000, receive: "105 Quân Huy" },
                { name: "Gói 100.000đ - Giá 100.000đ", price: 100000, receive: "210 Quân Huy" },
                { name: "Gói 200.000đ - Giá 200.000đ", price: 200000, receive: "425 Quân Huy" }
            ],
            "Valorant": [
                { name: "Gói Sơ Cấp - Giá 20.000đ", price: 20000, receive: "120 VP" },
                { name: "Gói Trung Cấp - Giá 50.000đ", price: 50000, receive: "310 VP" },
                { name: "Gói Cao Cấp - Giá 100.000đ", price: 100000, receive: "625 VP" },
                { name: "Gói Siêu Cấp VIP - Giá 200.000đ", price: 200000, receive: "1350 VP" }
            ],
            "Free Fire": [
                { name: "Gói Sơ Cấp - Giá 20.000đ", price: 20000, receive: "110 Kim Cương" },
                { name: "Gói Trung Cấp - Giá 50.000đ", price: 50000, receive: "280 Kim Cương" },
                { name: "Gói Cao Cấp - Giá 100.000đ", price: 100000, receive: "580 Kim Cương" },
                { name: "Gói Siêu Cấp VIP - Giá 200.000đ", price: 200000, receive: "1160 Kim Cương" }
            ],
            "FC Online": [
                { name: "Gói Sơ Cấp - Giá 20.000đ", price: 20000, receive: "20 FC" },
                { name: "Gói Trung Cấp - Giá 50.000đ", price: 50000, receive: "55 FC" },
                { name: "Gói Cao Cấp - Giá 100.000đ", price: 100000, receive: "115 FC" },
                { name: "Gói Siêu Cấp VIP - Giá 200.000đ", price: 200000, receive: "240 FC" }
            ]
        };

        function updateGamePackages() {
            const gameSelect = document.getElementById('gameTopupSelect');
            const packageSelect = document.getElementById('packageSelect');
            const selectedGame = gameSelect.value;
            
            const list = gamePackages[selectedGame] || [];
            let htmlOptions = "";
            
            list.forEach((pkg, index) => {
                htmlOptions += `<option value="${pkg.price}" data-receive="${pkg.receive}">${pkg.name}</option>`;
            });
            
            packageSelect.innerHTML = htmlOptions;
            calculateTopup();
        }

        function calculateTopup() {
            const packageSelect = document.getElementById('packageSelect');
            if (!packageSelect || packageSelect.options.length === 0) return;
            
            const selectedOption = packageSelect.options[packageSelect.selectedIndex];
            const price = parseInt(selectedOption.value) || 0;
            const receiveText = selectedOption.getAttribute('data-receive') || "";
            
            document.getElementById('topupPayment').innerText = price.toLocaleString('vi-VN') + "đ";
            document.getElementById('topupInGame').innerText = receiveText;
        }

        document.addEventListener('DOMContentLoaded', updateGamePackages);
    </script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

    <!-- SCRIPT AJAX NẠP THẺ VÍ SHOP -->
    <script>
    (function () {
        const form   = document.getElementById('formNapThe');
        const btn    = document.getElementById('btnNapThe');
        const msgDiv = document.getElementById('napTheMsg');
        if (!form) return;

        form.addEventListener('submit', function (e) {
            e.preventDefault();

            // Kiểm tra đăng nhập phía client
            <?php if (!isset($_SESSION['username'])): ?>
            new bootstrap.Modal(document.getElementById('loginModal')).show();
            return;
            <?php endif; ?>

            // Trạng thái loading
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Đang xử lý...';
            msgDiv.innerHTML = '';

            const params = new URLSearchParams(new FormData(form));
            params.append('deposit_wallet_action', '1');

            fetch('index.php', {
                method:  'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body:    params.toString()
            })
            .then(res => res.json())
            .then(data => {
                btn.disabled = false;
                btn.innerHTML = '<i class="fa-solid fa-bolt me-2"></i>NẠP THẺ NGAY';

                if (data.status === 'success') {
                    // Cập nhật hiển thị số dư ví trên navbar
                    const badge = document.querySelector('.user-badge');
                    if (badge) badge.innerHTML = '<?php echo addslashes($_SESSION['username'] ?? ''); ?>: ' + data.new_balance;

                    // Điền dữ liệu vào popup hóa đơn
                    document.getElementById('rc_id').innerText      = '#' + data.record_id;
                    document.getElementById('rc_type').innerText    = data.card_type;
                    document.getElementById('rc_amount').innerText  = data.card_amount;
                    document.getElementById('rc_seri').innerText    = data.card_seri;
                    document.getElementById('rc_balance').innerText = data.new_balance;
                    document.getElementById('rc_time').innerText    = data.buy_time;

                    // Hiện modal hóa đơn
                    new bootstrap.Modal(document.getElementById('modalHoaDonNap')).show();

                    // Reset form
                    form.reset();
                } else {
                    msgDiv.innerHTML = '<div class="alert alert-danger py-2 mt-2 small fw-bold">' + data.message + '</div>';
                }
            })
            .catch(() => {
                btn.disabled = false;
                btn.innerHTML = '<i class="fa-solid fa-bolt me-2"></i>NẠP THẺ NGAY';
                msgDiv.innerHTML = '<div class="alert alert-danger py-2 mt-2 small">Lỗi kết nối máy chủ! Vui lòng thử lại.</div>';
            });
        });
    })();
    </script>
</body>
</html>