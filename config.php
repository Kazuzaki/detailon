<?php
// config.php
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "detailon";

$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    die("Kết nối thất bại: " . $conn->connect_error);
}
$conn->set_charset("utf8");

// ==========================================
// KHO QUẢN LÝ ẢNH & DỮ LIỆU DỊCH VỤ GAME (DỄ DÀNG THAY ĐỔI TẠI ĐÂY)
// ==========================================
$site_settings = [
    'logo_text'   => 'KazuShop',
    'hotline'     => '0900 123 456',
    'email'       => 'support@kazushop.vn',
    // ẢNH BANNER CHÍNH TRÊN TRANG CHỦ
    'main_banner' => 'https://images.unsplash.com/photo-1511512578047-dfb367046420?auto=format&fit=crop&w=1200&q=80',
    // ẢNH TRANG VÒNG QUAY MAY MẮN
    'lucky_banner'=> 'https://images.unsplash.com/photo-1542751371-adc38448a05e?auto=format&fit=crop&w=1200&q=80'
];

// Danh sách các Dịch vụ chính hiển thị trên Website
$services_list = [
    'nap-game' => [
        'title'       => 'Nạp Game Chiết Khấu',
        'badge'       => 'Giá Rẻ',
        'badge_color' => 'success',
        'desc'        => 'Nạp Quân Huy, Căn Nguyên, Kim Cương, VP, FC sạch 100% qua ID nhân vật.',
        // BẠN THAY ĐỔI ẢNH GÓI NÀY TẠI ĐÂY
        'image'       => 'https://images.unsplash.com/photo-1627856013091-fed6e4e30025?auto=format&fit=crop&w=600&q=80', 
    ],
    'cay-thue' => [
        'title'       => 'Cày Thuê Rank Siêu Tốc',
        'badge'       => 'Hot',
        'badge_color' => 'danger',
        'desc'        => 'Kéo rank Liên Quân, Valorant, Tốc Chiến bởi các tuyển thủ Thách Đấu.',
        // BẠN THAY ĐỔI ẢNH GÓI NÀY TẠI ĐÂY
        'image'       => 'https://images.unsplash.com/photo-1560253023-3ec5d502959f?auto=format&fit=crop&w=600&q=80',
    ],
    'mua-vat-pham' => [
        'title'       => 'Vật Phẩm & Thẻ Game',
        'badge'       => 'Tự Động',
        'badge_color' => 'warning',
        'desc'        => 'Mua bán BP FIFA, Xu vàng tự động, Steam Wallet Code, Thẻ Garena giá sỉ.',
        // BẠN THAY ĐỔI ẢNH GÓI NÀY TẠI ĐÂY
        'image'       => 'https://images.unsplash.com/photo-1607604276583-eef5d076aa5f?auto=format&fit=crop&w=600&q=80',
    ]
];
?>