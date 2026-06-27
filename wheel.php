<?php
session_start();
$conn = new mysqli("localhost", "root", "", "detailon");
mysqli_set_charset($conn, "utf8mb4");

// API xử lý lưu kết quả trúng thưởng vòng quay từ Client gửi lên
if (isset($_POST['save_wheel_prize'])) {
    if (!isset($_SESSION['username'])) {
        echo json_encode(['status' => 'error', 'message' => 'Chưa đăng nhập']); 
        exit();
    }
    $user = $_SESSION['username'];
    $prize = mysqli_real_escape_string($conn, $_POST['prize_name']);
    $game = mysqli_real_escape_string($conn, $_POST['game_key']);

    // Khởi tạo bảng lưu lịch sử trúng thưởng trong database nếu chưa tồn tại
    $conn->query("CREATE TABLE IF NOT EXISTS `history_wheels` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `username` VARCHAR(100) NOT NULL,
        `game_key` VARCHAR(50) NOT NULL,
        `prize_title` VARCHAR(255) NOT NULL,
        `spin_time` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

    // Thực hiện ghi nhận phần thưởng của user vào DB
    $stmt = $conn->prepare("INSERT INTO history_wheels (username, game_key, prize_title) VALUES (?, ?, ?)");
    $stmt->bind_param("sss", $user, $game, $prize);
    $stmt->execute();

    echo json_encode(['status' => 'success']);
    exit();
}
?>
<?php
session_start();

$servername = "localhost";
$username = "root";
$password = "";
$dbname = "detailon";

$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    die("Kết nối database thất bại.");
}
mysqli_set_charset($conn, "utf8mb4");

// Lấy tham số loại game từ URL, mặc định là valorant nếu rỗng
$game = isset($_GET['game']) ? mysqli_real_escape_string($conn, $_GET['game']) : 'valorant';

// Định nghĩa tiêu đề theo game
$gameTitles = [
    'valorant' => 'VÒNG QUAY VALORANT VIP',
    'lienquan' => 'VÒNG QUAY LIÊN QUÂN SIÊU CẤP',
    'genshin'  => 'VÒNG QUAY GENSHIN IMPACT',
    'fo4'      => 'VÒNG QUAY FIFA ONLINE 4'
];
$currentTitle = isset($gameTitles[$game]) ? $gameTitles[$game] : 'VÒNG QUAY MAY MẮN';
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $currentTitle; ?> - KazuShop</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Roboto:wght@400;500;700;900&display=swap" rel="stylesheet">
    <style>
        body { background-color: #0f111a; color: #ffffff; font-family: 'Roboto', sans-serif; }
        .navbar-custom { background-color: #161925; border-bottom: 2px solid #f59e0b; }
        .navbar-brand { font-weight: 900; font-size: 1.5rem; color: #fff !important; }
        .user-badge { background: #24293e; border: 1px solid rgba(255,193,7,0.5); color: #ffc107; font-weight: bold; padding: 6px 15px; border-radius: 8px; }
        
        /* BỐ CỤC CHÍNH */
        .wheel-panel { background: #161925; border: 2px solid #f59e0b; border-radius: 16px; padding: 30px; }
        .side-panel { background: #161925; border: 1px solid rgba(255,255,255,0.08); border-radius: 16px; padding: 25px; }
        
        .wheel-pointer { position: absolute; top: -15px; left: 50%; transform: translateX(-50%); font-size: 28px; z-index: 10; filter: drop-shadow(0px 2px 4px rgba(0,0,0,0.8)); }
        
        /* BOX MỐC NẠP */
        .milestone-card { background: #0f111a; border-left: 4px solid #f59e0b; border-radius: 6px; padding: 12px 15px; margin-bottom: 10px; }

        .modal-custom-reward .modal-content { background-color: #161925; border: 3px solid #ffc107; color: #fff; border-radius: 20px; }
        .footer-custom { background-color: #161925; border-top: 3px solid #f59e0b; }
    </style>
</head>
<body>

    <!-- NAVBAR -->
    <nav class="navbar navbar-expand-lg navbar-custom sticky-top py-3">
        <div class="container">
            <a class="navbar-brand" href="index.php"><i class="fa-solid fa-gamepad text-warning me-2"></i>KazuShop</a>
            <div class="d-flex align-items-center gap-2">
                <a href="index.php" class="btn btn-outline-light btn-sm fw-bold me-2"><i class="fa-solid fa-arrow-left me-1"></i> Quay lại Shop</a>
                <?php if (isset($_SESSION['username'])): ?>
                    <span class="user-badge"><?php echo $_SESSION['username']; ?>: <?php echo number_format($_SESSION['balance'], 0, ',', '.'); ?>đ</span>
                <?php endif; ?>
            </div>
        </div>
    </nav>

    <div class="container py-5">
        
        <div class="text-center mb-5">
            <span class="badge bg-warning text-dark text-uppercase fw-bold px-3 py-2 mb-2">Trang Quay Thưởng Độc Quyền</span>
            <h1 class="fw-black text-white" style="font-weight: 900; letter-spacing: 1px;"><?php echo $currentTitle; ?></h1>
            <p class="text-secondary">Hệ thống phân phối quà tự động trực tiếp vào hòm thư tài khoản.</p>
        </div>

        <div class="row g-4">
            
            <!-- CỘT BÊN TRÁI: KHU VỰC VÒNG QUAY CHI TIẾT -->
            <div class="col-lg-6 text-center">
                <div class="wheel-panel h-100 d-flex flex-column justify-content-center align-items-center">
                    <div class="d-inline-block position-relative mb-4">
                        <div class="wheel-pointer text-warning">▼</div>
                        <canvas id="mainWheelCanvas" width="340" height="340" style="border-radius: 50%; box-shadow: 0 0 30px rgba(245,158,11,0.25);"></canvas>
                    </div>
                    <button class="btn btn-warning btn-lg fw-black text-dark px-5 py-3 shadow" style="font-weight: 900; font-size: 1.3rem; letter-spacing: 1px;" onclick="startMainSpin()"><i class="fa-solid fa-dice me-2"></i>QUAY THƯỞNG NGAY</button>
                </div>
            </div>

            <!-- CỘT BÊN PHẢI: MỐC NẠP TÍCH LŨY & LỊCH SỬ QUAY -->
            <div class="col-lg-6">
                <div class="d-flex flex-column gap-4 h-100">
                    
                    <!-- PHẦN 1: CÁC MỐC NẠP TÍCH LŨY KHÁC NHAU -->
                    <div class="side-panel">
                        <h4 class="fw-bold text-warning mb-3"><i class="fa-solid fa-gift me-2"></i>Mốc Nạp Tích Lũy Nhận Lượt</h4>
                        <p class="small text-secondary mb-3">Tích lũy nạp tiền trong ngày đạt mốc nhận lượt quay VIP miễn phí.</p>
                        
                        <div class="milestone-card d-flex justify-content-between align-items-center">
                            <div>
                                <span class="fw-bold text-white d-block">Mốc Nạp 50.000đ</span>
                                <small class="text-secondary">Thưởng thêm: +1 lượt quay tự động</small>
                            </div>
                            <button class="btn btn-sm btn-outline-warning disabled">Chưa đạt</button>
                        </div>

                        <div class="milestone-card d-flex justify-content-between align-items-center" style="border-left-color: #0dcaf0;">
                            <div>
                                <span class="fw-bold text-white d-block">Mốc Nạp 100.000đ</span>
                                <small class="text-secondary">Thưởng thêm: +3 lượt quay tự động</small>
                            </div>
                            <button class="btn btn-sm btn-outline-info disabled">Chưa đạt</button>
                        </div>

                        <div class="milestone-card d-flex justify-content-between align-items-center" style="border-left-color: #198754;">
                            <div>
                                <span class="fw-bold text-white d-block">Mốc Nạp 200.000đ</span>
                                <small class="text-secondary">Thưởng thêm: +7 lượt quay + Hộp quà VIP</small>
                            </div>
                            <button class="btn btn-sm btn-outline-success disabled">Chưa đạt</button>
                        </div>

                        <div class="milestone-card d-flex justify-content-between align-items-center" style="border-left-color: #dc3545;">
                            <div>
                                <span class="fw-bold text-white d-block">Mốc Nạp 500.000đ</span>
                                <small class="text-secondary">Thưởng thêm: +20 lượt quay + Skin vĩnh viễn</small>
                            </div>
                            <button class="btn btn-sm btn-outline-danger disabled">Chưa đạt</button>
                        </div>
                    </div>

                    <!-- PHẦN 2: BẢNG HIỂN THỊ LỊCH SỬ QUAY THƯỞNG -->
                    <div class="side-panel flex-grow-1">
                        <h4 class="fw-bold text-info mb-3"><i class="fa-solid fa-clock-rotate-left me-2"></i>Lịch Sử Thưởng Trên Trang</h4>
                        <div class="table-responsive" style="max-height: 220px; overflow-y: auto;">
                            <table class="table table-dark table-striped table-bordered align-middle text-center small mb-0">
                                <thead>
                                    <tr class="text-warning">
                                        <th>STT</th>
                                        <th>Vật Phẩm Nhận Được</th>
                                        <th>Thời Gian</th>
                                    </tr>
                                </thead>
                                <tbody id="liveHistoryBody">
                                    <tr>
                                        <td colspan="3" class="text-muted py-4">Hệ thống đang chờ lượt quay đầu tiên từ bạn...</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                </div>
            </div>

        </div>
    </div>

    <!-- FOOTER -->
    <footer class="footer-custom py-4 mt-5 text-center text-secondary small">
        <div class="container">
            <p class="mb-0">&copy; 2026 KazuShop. Vận hành bởi Nguyễn Trung Kiên.</p>
        </div>
    </footer>

    <!-- POP-UP THÔNG BÁO TRÚNG THƯỞNG (ĐÃ TINH GỌN SẠCH SẼ) -->
    <div class="modal fade modal-custom-reward" id="cleanRewardModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content text-center p-4">
                <div class="modal-body">
                    <div class="mb-3">
                        <i class="fa-solid fa-circle-check text-warning" style="font-size: 4rem;"></i>
                    </div>
                    <h3 class="fw-black text-warning mb-2" style="font-weight: 900; text-transform: uppercase; letter-spacing: 1px;">QUAY THÀNH CÔNG!</h3>
                    <p class="fs-5 text-light mb-3">Chúc mừng bạn đã may mắn trúng giải:</p>
                    
                    <!-- Phần hiển thị vật phẩm nổi bật -->
                    <div class="py-3 px-4 my-3 bg-black border border-warning rounded d-inline-block shadow-lg">
                        <h2 id="finalPrizeText" class="text-warning mb-0" style="font-weight: 900; font-size: 1.8rem;">...</h2>
                    </div>
                    
                    <p class="small text-secondary mt-2">Vật phẩm đã được lưu kho. Bạn có thể kiểm tra trực tiếp thông tin trong lịch sử hệ thống phía ngoài trang web.</p>
                </div>
                <div class="d-flex justify-content-center mt-2">
                    <button type="button" class="btn btn-warning text-dark fw-bold px-5 py-2 rounded-pill" data-bs-dismiss="modal">TUYỆT VỜI & ĐÓNG</button>
                </div>
            </div>
        </div>
    </div>

    <script>
        const gameKey = "<?php echo $game; ?>";
        
        // MẢNG PHẦN THƯỞNG 10 Ô CHO TỪNG GAME CỤ THỂ
        const rewardPool = {
            valorant: ["Skin Vandal Prime", "1.200 VP Khủng", "Skin Phantom Reaver", "625 VP Premium", "Voucher Cày Thuê -30%", "Thẻ Cào 20.000đ", "Thẻ Cào 50.000đ", "Acc Valorant VIP", "200 VP Free", "Hộp Quà May Mắn"],
            lienquan: ["Raz Muay Thái VIP", "500 Quân Huy", "Nakroth Lôi Quang Sứ", "200 Quân Huy", "Voucher Cày Thuê -50%", "Thẻ Cào 10.000đ", "Thẻ Cào 100.000đ", "Hộp Quân Huy Khủng", "Đá Quý Liên Quân", "Hộp Quà May Mắn"],
            genshin: ["Khóa Thẻ Không Gian", "1.600 Nguyên Thạch", "Thẻ Tháng Vận Mệnh", "300 Nguyên Thạch", "Voucher Mua Acc -20%", "Thẻ Cào 50.000đ", "Acc Reroll 5 Sao", "60 Nguyên Thạch", "Sách Kinh Nghiệm", "Hộp Quà May Mắn"],
            fo4: ["Gói Cầu Thủ Tỷ BP", "50 Tỷ BP Khủng", "Gói Tận Thế ICONS", "10 Tỷ BP Chiến", "Thẻ Cào 50.000đ", "Voucher Mua Acc -15%", "Gói Cầu Thủ Top Cao", "1 Tỷ BP Miễn Phí", "Thẻ SVIP 3 Ngày", "Hộp Quà May Mắn"]
        };

        const prizes = rewardPool[gameKey] || rewardPool['valorant'];
        const colors = ["#161925", "#f59e0b", "#1f2438", "#dc3545", "#161925", "#f59e0b", "#1f2438", "#198754", "#161925", "#0d6efd"];
        
        let isSpinning = false;
        let localHistory = [];

        function drawSingleWheel() {
            const canvas = document.getElementById('mainWheelCanvas');
            if (!canvas) return;
            const ctx = canvas.getContext('2d');
            const numSeg = prizes.length;
            const radius = canvas.width / 2;
            
            ctx.clearRect(0, 0, canvas.width, canvas.height);
            for (let i = 0; i < numSeg; i++) {
                const angle = (i * 2 * Math.PI) / numSeg;
                const nextAngle = ((i + 1) * 2 * Math.PI) / numSeg;
                
                ctx.beginPath();
                ctx.moveTo(radius, radius);
                ctx.arc(radius, radius, radius - 10, angle, nextAngle);
                ctx.fillStyle = colors[i % colors.length];
                ctx.fill();
                ctx.lineWidth = 1.5;
                ctx.strokeStyle = "rgba(255,255,255,0.15)";
                ctx.stroke();
                
                ctx.save();
                ctx.translate(radius, radius);
                ctx.rotate(angle + Math.PI / numSeg);
                ctx.fillStyle = "#ffffff";
                ctx.font = "bold 11px Roboto";
                ctx.textAlign = "right";
                let t = prizes[i];
                if(t.length > 16) t = t.substring(0,14) + "..";
                ctx.fillText(t, radius - 25, 4);
                ctx.restore();
            }
            
            // Tâm vòng quay
            ctx.beginPath();
            ctx.arc(radius, radius, 15, 0, 2 * Math.PI);
            ctx.fillStyle = "#f59e0b";
            ctx.fill();
            ctx.strokeStyle = "#ffffff";
            ctx.lineWidth = 2;
            ctx.stroke();
        }

        function startMainSpin() {
            if (isSpinning) return;
            isSpinning = true;
            
            const canvas = document.getElementById('mainWheelCanvas');
            const targetIndex = Math.floor(Math.random() * 10);
            const prizeResult = prizes[targetIndex];
            
            const curRot = canvas.dataset.rotation ? parseInt(canvas.dataset.rotation) : 0;
            const segAngle = 360 / 10;
            const targetAngle = 270 - (targetIndex * segAngle + segAngle / 2);
            const nextRot = curRot + 1440 + (targetAngle - (curRot % 360));
            
            canvas.style.transition = "transform 4s cubic-bezier(0.1, 0.8, 0.25, 1)";
            canvas.style.transform = `rotate(${nextRot}deg)`;
            canvas.dataset.rotation = nextRot;
            
            setTimeout(() => {
                // Đưa thông tin vào lịch sử ngoài trang
                const time = new Date().toLocaleTimeString('vi-VN');
                localHistory.unshift({ prize: prizeResult, time: time });
                
                // Cập nhật giao diện lịch sử
                updatePageHistoryTable();

                // Gán tên vật phẩm vào Pop-up tinh gọn rồi kích hoạt hiển thị
                document.getElementById('finalPrizeText').innerText = prizeResult;
                var myModal = new bootstrap.Modal(document.getElementById('cleanRewardModal'));
                myModal.show();
                
                isSpinning = false;
            }, 4200);
        }

        function updatePageHistoryTable() {
            const tbody = document.getElementById('liveHistoryBody');
            let html = "";
            localHistory.forEach((item, index) => {
                html += `
                    <tr>
                        <td>${index + 1}</td>
                        <td class="text-warning fw-bold">${item.prize}</td>
                        <td class="text-white-50">${item.time}</td>
                    </tr>
                `;
            });
            tbody.innerHTML = html;
        }

        document.addEventListener('DOMContentLoaded', drawSingleWheel);
    </script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>