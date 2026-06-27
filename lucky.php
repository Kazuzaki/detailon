<?php 
session_start();
include 'config.php'; 

// --- KHỞI TẠO & KIỂM TRA ĐỒNG BỘ CƠ SỞ DỮ LIỆU ---
if (!isset($conn)) {
    $servername = "localhost";
    $username = "root";
    $password = "";
    $dbname = "detailon";
    $conn = new mysqli($servername, $username, $password, $dbname);
    if ($conn->connect_error) {
        die("<div class='alert alert-danger'>Kết nối database thất bại.</div>");
    }
    mysqli_set_charset($conn, "utf8mb4");
}

// [TỰ ĐỘNG CẬP NHẬT CỘT] Tạo cột total_deposit nếu database của bạn chưa có
$conn->query("SHOW COLUMNS FROM `users` LIKE 'total_deposit'");
if ($conn->affected_rows == 0) {
    $conn->query("ALTER TABLE `users` ADD `total_deposit` INT(11) NOT NULL DEFAULT 0");
}

// --- CẤU HÌNH ĐỘNG CHO 4 VÒNG QUAY ---
$game_key = isset($_GET['game']) ? mysqli_real_escape_string($conn, $_GET['game']) : 'valorant';
$game_titles = [
    'valorant' => ['name' => 'VALORANT VIP', 'unit' => 'VP', 'color' => '#dc3545'],
    'lienquan' => ['name' => 'LIÊN QUÂN SIÊU CẤP', 'unit' => 'Quân Huy', 'color' => '#0dcaf0'],
    'genshin'  => ['name' => 'GENSHIN IMPACT', 'unit' => 'Nguyên Thạch', 'color' => '#198754'],
    'fo4'      => ['name' => 'FIFA ONLINE 4', 'unit' => 'BP tỷ', 'color' => '#0d6efd']
];
if (!array_key_exists($game_key, $game_titles)) { $game_key = 'valorant'; }
$current_game = $game_titles[$game_key];

$spin_cost = 20000; // 20k một lượt
$status_msg = "";
$show_wheel_animation = false;

// --- XỬ LÝ LỆNH QUAY TRỪ TIỀN (CHỐNG BUG TUYỆT ĐỐI) ---
if (isset($_POST['trigger_spin'])) {
    // Biện pháp 1: Chống gửi trùng lặp bằng Token Session
    if (!isset($_POST['spin_token']) || !isset($_SESSION['spin_token']) || $_POST['spin_token'] !== $_SESSION['spin_token']) {
        $status_msg = "<div class='alert alert-warning fw-bold'><i class='bi bi-exclamation-triangle-fill me-2'></i>Thao tác quá nhanh hoặc yêu cầu không hợp lệ! Vui lòng thử lại.</div>";
    } else if (!isset($_SESSION['username'])) {
        $status_msg = "<div class='alert alert-danger fw-bold'>Vui lòng đăng nhập hệ thống trước!</div>";
    } else {
        // Hủy Token ngay lập tức để các request bấm nhầm/bấm spam sau đó bị vô hiệu hóa hoàn toàn
        unset($_SESSION['spin_token']);
        $current_user = $_SESSION['username'];

        // Biện pháp 2: Sử dụng Transaction + Hàng đợi Khóa dòng (FOR UPDATE) trong MySQL
        $conn->begin_transaction();
        $check_user = $conn->query("SELECT balance FROM users WHERE username='$current_user' FOR UPDATE");
        $user_data = $check_user->fetch_assoc();
        $db_balance = $user_data['balance'];

        if ($db_balance < $spin_cost) {
            $status_msg = "<div class='alert alert-danger fw-bold'><i class='bi bi-wallet2 me-2'></i>Số dư ví không đủ 20.000đ để thực hiện quay!</div>";
            $conn->rollback();
        } else {
            // Khấu trừ tiền tài khoản trước khi quay
            $temp_balance = $db_balance - $spin_cost;
            $conn->query("UPDATE users SET balance = $temp_balance WHERE username='$current_user'");

            // Thuật toán tính phần thưởng
            $rate = rand(1, 100);
            $is_free_spin = false;

            if ($rate <= 5) {
                $rolled_reward = "Giải Đặc Biệt: Gói 500K " . $current_game['unit'];
            } else if ($rate <= 20) {
                $rolled_reward = "Giải Nhất: Voucher Dịch Vụ -50%";
            } else if ($rate <= 50) {
                $rolled_reward = "Giải Nhì: Thẻ quà tặng giảm giá 20K";
            } else {
                $rolled_reward = "Giải Khuyến Khích: Thêm 1 lượt quay miễn phí!";
                $is_free_spin = true;
            }

            // Nếu trúng giải khuyến khích, hoàn trả lại tiền vào database
            if ($is_free_spin) {
                $conn->query("UPDATE users SET balance = balance + $spin_cost WHERE username='$current_user'");
            }

            $conn->commit(); // Hoàn tất giao dịch an toàn thông tin
            $show_wheel_animation = true;
            $status_msg = "<div class='alert alert-success fw-bold text-center animate__animated animate__zoomIn'>🎉 QUAY THÀNH CÔNG!<br><span class='text-danger fs-5'>Kết quả: " . $rolled_reward . "</span></div>";
        }
    }
}

// --- TÁI ĐỒNG BỘ DỮ LIỆU ĐỂ HIỂN THỊ LÊN GIAO DIỆN ---
$user_balance = 0;
$total_deposit = 0;
$remaining_spins = 0;

if (isset($_SESSION['username'])) {
    $current_user = $_SESSION['username'];
    $get_fresh = $conn->query("SELECT balance, total_deposit FROM users WHERE username='$current_user'");
    if ($get_fresh && $get_fresh->num_rows > 0) {
        $fresh_data = $get_fresh->fetch_assoc();
        $user_balance = $fresh_data['balance'];
        $total_deposit = intval($fresh_data['total_deposit']);
        $_SESSION['balance'] = $user_balance; // Đồng bộ lại với thanh menu chính
        $remaining_spins = floor($user_balance / $spin_cost);
    }
}

// Tạo mã token mới cho lượt bấm tiếp theo
$_SESSION['spin_token'] = bin2hex(random_bytes(16));

// Định nghĩa cấu trúc danh sách mốc nạp nhận quà tích lũy
$milestones = [
    ['amount' => 50000,   'gift' => 'X2 Tỷ Lệ Trúng Vàng'],
    ['amount' => 100000,  'gift' => 'Voucher Game 20K'],
    ['amount' => 200000,  'gift' => 'Thẻ Cào Cào May Mắn'],
    ['amount' => 500000,  'gift' => 'Trở thành Hội Viên VIP Khủng'],
    ['amount' => 1000000, 'gift' => 'Quà Độc Quyền Admin Gửi Rương']
];
?>
<!doctype html>
<html lang="vi">
  <head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Vòng Quay <?php echo $current_game['name']; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/animate.css/4.1.1/animate.min.css"/>
    <style>
      body { background-color: #0d0f17; color: #ffffff; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
      .lucky-hero {
        background: linear-gradient(rgba(13,15,23,0.85), rgba(13,15,23,0.98)), url('https://images.unsplash.com/photo-1542751371-adc38448a05e?auto=format&fit=crop&w=1200&q=80') no-repeat center center/cover;
        padding: 40px 0; border-bottom: 3px solid <?php echo $current_game['color']; ?>;
      }
      .wheel-container {
        width: 340px; height: 340px; border: 8px dashed <?php echo $current_game['color']; ?>;
        border-radius: 50%; background: #151926; display: flex; align-items: center; justify-content: center;
        margin: 0 auto; box-shadow: 0 0 35px rgba(255, 255, 255, 0.03); position: relative;
      }
      .spinning-effect { animation: spinWheel 1.5s cubic-bezier(0.1, 0.8, 0.1, 1) forwards; }
      @keyframes spinWheel { 0% { transform: rotate(0deg); } 100% { transform: rotate(2160deg); } }
      
      /* CSS Các ô mốc nạp */
      .milestone-box { background: #151926; border: 1px solid rgba(255,255,255,0.08); border-radius: 10px; transition: all 0.3s ease; }
      .milestone-box.achieved {
        border-color: #198754;
        background: linear-gradient(145deg, #151926, #092415);
        box-shadow: 0 0 15px rgba(25, 135, 84, 0.25);
      }
      .milestone-box.achieved .m-title { color: #198754 !important; font-weight: bold; }
      .milestone-box.achieved .m-status { background-color: #198754 !important; color: #fff !important; font-weight: bold; }
      
      .spin-control-group { background: #151926; padding: 12px 20px; border-radius: 50px; border: 1px solid rgba(255,255,255,0.1); display: inline-flex; align-items: center; gap: 15px; }
      .spin-counter-badge { background: #22283d; color: #ffc107; font-weight: 800; padding: 8px 16px; border-radius: 30px; border: 1px solid rgba(255,193,7,0.3); font-size: 0.95rem; white-space: nowrap; }
    </style>
  </head>
  <body>

    <nav class="navbar navbar-expand-lg navbar-dark bg-dark py-3 border-bottom border-secondary">
      <div class="container">
        <a class="navbar-brand fw-bold text-warning" href="index.php"><i class="bi bi-gamepad me-2"></i>KazuShop</a>
        <div class="ms-auto d-flex align-items-center gap-3">
          <?php if (isset($_SESSION['username'])): ?>
            <span class="badge bg-secondary p-2"><i class="bi bi-wallet2 me-1"></i>Ví: <?php echo number_format($user_balance, 0, ',', '.'); ?>đ</span>
          <?php endif; ?>
          <a class="btn btn-outline-warning btn-sm fw-bold" href="index.php"><i class="bi bi-house me-1"></i>Trang Chủ</a>
        </div>
      </div>
    </nav>

    <div class="lucky-hero text-center text-white">
      <div class="container">
        <h1 class="fw-bold text-uppercase" style="color: <?php echo $current_game['color']; ?>;">VÒNG QUAY <?php echo $current_game['name']; ?></h1>
        <p class="text-white-50 mb-0 small">Chi phí: <span class="text-warning fw-bold">20.000đ</span> / 1 lượt quay giải trí nhận quà cực hot</p>
      </div>
    </div>

    <div class="container py-5">
      <div class="row justify-content-center mb-4">
          <div class="col-md-10"><?php echo $status_msg; ?></div>
      </div>

      <div class="row g-5">
        <div class="col-lg-6 text-center d-flex flex-column justify-content-center">
          <form action="" method="POST" id="mainSpinForm" class="w-100">
              <input type="hidden" name="spin_token" value="<?php echo $_SESSION['spin_token']; ?>">
              
              <div class="wheel-container mb-5 <?php echo $show_wheel_animation ? 'spinning-effect' : ''; ?>">
                <div class="text-center p-3">
                  <i class="bi bi-yin-yang display-2 d-block mb-2" style="color: <?php echo $current_game['color']; ?>;"></i>
                  <span class="text-white-50 small d-block">HỆ THỐNG QUAY SỐ</span>
                </div>
              </div>

              <div class="spin-control-group shadow animate__animated animate__fadeInUp">
                  <?php if (isset($_SESSION['username'])): ?>
                    <button type="submit" name="trigger_spin" id="spinSubmitBtn" class="btn fw-bold px-4 py-2 text-dark rounded-pill" 
                            style="background-color: <?php echo $current_game['color']; ?>; color: #fff !important;"
                            onclick="this.disabled=true; this.innerHTML='<span class=\'spinner-border spinner-border-sm\'></span>'; this.form.submit();">
                        <i class="bi bi-play-circle-fill me-1"></i>QUAY NGAY
                    </button>
                    <div class="spin-counter-badge">
                        <i class="bi bi-shield-shaded text-warning me-1"></i> Còn lại: <span class="fs-6 text-white"><?php echo $remaining_spins; ?></span> lượt
                    </div>
                  <?php else: ?>
                    <a href="index.php" class="btn btn-secondary fw-bold text-white rounded-pill px-4 py-2">ĐĂNG NHẬP ĐỂ CHƠI</a>
                  <?php endif; ?>
              </div>
          </form>
        </div>

        <div class="col-lg-6">
          <div class="p-4 bg-dark rounded shadow-sm border border-secondary mb-4">
              <h3 class="h6 fw-bold text-warning text-uppercase mb-1"><i class="bi bi-lightning-charge-fill me-2 text-danger"></i>Tiến trình tích lũy quà mốc nạp</h3>
              <p class="text-white-50 small mb-3">Hệ thống ghi nhận tổng nạp: <strong class="text-success"><?php echo number_format($total_deposit, 0, ',', '.'); ?>đ</strong></p>
              
              <div class="d-flex flex-column gap-3">
                  <?php foreach ($milestones as $milestone): 
                      $is_achieved = ($total_deposit >= $milestone['amount']);
                  ?>
                      <div class="milestone-box p-3 d-flex justify-content-between align-items-center <?php echo $is_achieved ? 'achieved' : ''; ?>">
                          <div>
                              <div class="small text-white-50">Mốc nạp đạt tới:</div>
                              <div class="m-title text-light fw-bold fs-5"><?php echo number_format($milestone['amount'], 0, ',', '.'); ?>đ</div>
                              <span class="small d-block text-white-50"><i class="bi bi-gift me-1"></i>Phần quà: <?php echo $milestone['gift']; ?></span>
                          </div>
                          <div>
                              <?php if ($is_achieved): ?>
                                  <span class="badge bg-success p-2 m-status"><i class="bi bi-check-all me-1"></i>ĐÃ ĐỦ</span>
                              <?php else: ?>
                                  <span class="badge bg-secondary p-2 m-status text-wrap" style="max-width: 120px;">
                                      Thiếu <?php echo number_format($milestone['amount'] - $total_deposit, 0, ',', '.'); ?>đ
                                  </span>
                              <?php endif; ?>
                          </div>
                      </div>
                  <?php endforeach; ?>
              </div>
          </div>
        </div>
      </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  </body>
</html>