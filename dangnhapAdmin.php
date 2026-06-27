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

if(isset($_POST['loginAdmin_action'])) {
    $user = mysqli_real_escape_string($conn, $_POST['txtUser']);
    $pass = $_POST['txtPass'];
    
    // Câu lệnh truy vấn đồng bộ alias theo cấu trúc dữ liệu của file Word
    $sql = "SELECT *, username AS Username, email AS Email FROM users WHERE username='$user'";
    $query = $conn->query($sql);
    
    if($query->num_rows == 0) {
        echo "<script>alert('Tài khoản quản trị không tồn tại!');</script>";
    } else {
        while($row = mysqli_fetch_array($query)){
            // Kiểm tra mật khẩu (hỗ trợ cả mã hóa password_hash của shop và mật khẩu thô)
            if(password_verify($pass, $row['password']) || $pass == $row['password']) {
                if($row["quyen"] == 0){
                    $_SESSION["lgAdmin"] = true;
                    $_SESSION["UserAdmin"] = $row["Username"];
                    $_SESSION["hotenAdmin"] = $row["Username"]; 
                    $_SESSION["emailAdmin"] = $row["Email"];
                    header("location:admin.php");   
                    exit();
                } else {
                    echo "<script>alert('Bạn không có quyền truy cập vào trang admin');</script>";
                }
            } else {
                echo "<script>alert('Mật khẩu quản trị không chính xác!');</script>";
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>Đăng Nhập Ban Quản Trị</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { background-color: #0f111a; color: #fff; font-family: Arial; }
        .login-card { background: #161925; border: 2px solid #ffc107; border-radius: 12px; max-width: 420px; margin: 100px auto; padding: 30px; }
    </style>
</head>
<body>
    <div class="login-card shadow-lg">
        <h3 class="text-center text-warning fw-bold mb-4">ADMIN LOGIN</h3>
        <form action="" method="POST">
            <div class="mb-3">
                <label class="form-label text-white-50">Tên đăng nhập</label>
                <input type="text" name="txtUser" class="form-control bg-dark text-white border-secondary" required>
            </div>
            <div class="mb-4">
                <label class="form-label text-white-50">Mật khẩu</label>
                <input type="password" name="txtPass" class="form-control bg-dark text-white border-secondary" required>
            </div>
            <button type="submit" name="loginAdmin_action" class="btn btn-warning w-100 fw-bold text-dark">ĐĂNG NHẬP HỆ THỐNG</button>
        </form>
    </div>
</body>
</html>