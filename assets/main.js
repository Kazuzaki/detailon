// --- KAZUSHOP CORE JAVASCRIPT ASSETS ---

/**
 * Hàm tự động dựng (render) danh sách tài khoản lấy từ Database PHP truyền xuống
 * @param {Array} products Mảng chứa danh sách tài khoản
 */
function renderProducts(products) {
    const container = document.getElementById('productList');
    if (!container) return;

    // Trường hợp trống dữ liệu trong bảng của game đó
    if (!products || products.length === 0) {
        container.innerHTML = `
            <div class="w-100 text-center py-5 bg-white border rounded-3 my-3">
                <i class="bi bi-inbox text-muted" style="font-size: 3rem;"></i>
                <p class="text-secondary mt-2 mb-0">Hiện chưa có tài khoản nào được đăng bán cho tựa game này.</p>
            </div>
        `;
        return;
    }

    // Tiến hành lặp mảng tạo HTML danh sách Card tài khoản
    container.innerHTML = products.map(product => {
        // Ảnh dự phòng nếu trong db trống ô nhập link ảnh
        const fallbackImg = 'https://placehold.co/600x400/212529/fff?text=' + encodeURIComponent(product.name);
        const imgSrc = product.image_url ? product.image_url : fallbackImg;
        const formattedPrice = parseInt(product.price).toLocaleString('vi-VN') + 'đ';

        return `
            <div class="product-card">
                <div class="product-img-wrapper">
                    <img src="${imgSrc}" alt="${product.name}" onerror="this.src='${fallbackImg}'">
                    <span class="product-code-badge">${product.code || ('MS' + product.id)}</span>
                </div>
                <div class="product-body">
                    <h5 class="product-title">${product.name}</h5>
                    <div class="product-price">${formattedPrice}</div>
                    <button class="btn btn-outline-primary w-100 fw-bold mt-auto" onclick="selectAccountForPurchase(${product.id})">
                        <i class="bi bi-cart-plus me-1"></i> Xem & Chọn Mua
                    </button>
                </div>
            </div>
        `;
    }).join('');
}

/**
 * Hàm tự động điền mã số tài khoản vào ô Select Form khi nhấn nút chọn tìm tài khoản
 */
function selectAccountForPurchase(productId) {
    const selectDropdown = document.getElementById('productSelect');
    if (selectDropdown) {
        selectDropdown.value = productId;
        // Thực hiện cuộn màn hình mượt mà xuống Form đăng ký mua bên dưới
        selectDropdown.scrollIntoView({ behavior: 'smooth', block: 'center' });
        
        // Tạo viền xanh lá nhấp nháy thu hút sự chú ý của khách hàng
        selectDropdown.classList.add('is-valid');
        setTimeout(() => selectDropdown.classList.remove('is-valid'), 1500);
    }
}

// Lắng nghe kiểm tra dữ liệu Form Đăng Ký Mua Tài Khoản đầu ra tránh gửi trống
document.addEventListener('DOMContentLoaded', function() {
    const orderForm = document.getElementById('orderForm');
    if (orderForm) {
        orderForm.addEventListener('submit', function (e) {
            e.preventDefault();
            
            if (!this.checkValidity()) {
                e.stopPropagation();
                this.classList.add('was-validated');
                return;
            }

            const msgDiv = document.getElementById('formMessage');
            if (msgDiv) {
                msgDiv.className = "mt-3 alert alert-success text-center fw-bold";
                msgDiv.innerHTML = "<i class='bi bi-check-circle-fill me-2'></i> Đăng ký thành công! Hệ thống KazuShop sẽ liên hệ hỗ trợ bạn giao dịch sớm nhất.";
            }
            
            this.reset();
            this.classList.remove('was-validated');
        });
    }
});