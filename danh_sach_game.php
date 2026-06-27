<?php
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "detailon";

$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) { die("Kết nối thất bại: " . $conn->connect_error); }
mysqli_set_charset($conn, "utf8mb4");

// Danh sách 4 game và cấu hình tạo 20 tài khoản cho mỗi game
$games = [
    'valorant' => ['name' => 'Acc Valorant VIP', 'price' => 150000, 'desc' => 'Có skin Reaver, Prime, đầy đủ thông tin.'],
    'lienquan' => ['name' => 'Acc Liên Quân Cực Ngon', 'price' => 80000, 'desc' => 'Full tướng, nhiều trang phục bậc S+, hữu hạn.'],
    'genshin' => ['name' => 'Acc Genshin Waifu', 'price' => 250000, 'desc' => 'Ar55+, nhiều nhân vật 5 sao, tinh luyện cao.'],
    'fo4' => ['name' => 'Acc FIFA Online 4 giá rẻ', 'price' => 120000, 'desc' => 'Đội hình mùa giải mới cực khủng, tỷ BP lớn.']
];

$total_inserted = 0;

foreach ($games as $key => $info) {
    for ($i = 1; $i <= 20; $i++) {
        $acc_name = $info['name'] . " #" . str_pad($i, 3, '0', STR_PAD_LEFT);
        $acc_desc = $info['desc'] . " (Mã số định danh định vị: " . $i . ")";
        $acc_price = $info['price'] + ($i * 5000); // Tăng giá dần cho đa dạng
        $status = ($i % 5 == 0) ? 'Đã bán' : 'Còn hàng';
        
        // Link ảnh mặc định giữ chỗ bằng placehold, bạn có thể đổi ở trang admin sau
        $image_url = "https://placehold.co/600x400/161925/ffffff?text=" . urlencode($key . " " . $i);

        $sql = "INSERT INTO accounts (game_key, name, description, price, status, image_url) 
                VALUES ('$key', '$acc_name', '$acc_desc', '$acc_price', '$status', '$image_url')";
        
        if ($conn->query($sql) === TRUE) {
            $total_inserted++;
        }
    }
}

echo "<div style='font-family: Arial; padding: 20px; color: green;'>
        <h2>🎉 THÀNH CÔNG RỰC RỠ!</h2>
        <p>Đã tự động khởi tạo thành công <strong>$total_inserted</strong> tài khoản (4 game x 20 acc) vào bảng <code>accounts</code>!</p>
        <a href='admin.php' style='display:inline-block; padding:10px 15px; background:#f59e0b; color:#fff; text-decoration:none; border-radius:5px;'>Đi tới Trang Quản Lý Admin ngay</a>
      </div>";

$conn->close();
?>