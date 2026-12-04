/**
 * BLOOMORA - LOGIC ỨNG DỤNG TÍCH HỢP REST API & MYSQL
 * Kết nối API Backend: categories.php, products.php, checkout.php, tracking.php, user/orders.php
 */

// Hàm mã hóa chuỗi HTML chống tấn công Stored / Reflected XSS
function escapeHtml(str) {
  if (str === null || str === undefined) return '';
  return String(str)
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#039;');
}

// Format tiền tệ Việt Nam (VNĐ)
function formatCurrency(amount) {
  return new Intl.NumberFormat('vi-VN', { style: 'currency', currency: 'VND' }).format(amount);
}

// Fallback khi ảnh sản phẩm bị lỗi (tuyệt đối không hiển thị ảnh của sản phẩm khác)
function bloomoraImgFallbackDataUri(label = 'Bloomora Florist') {
  const safeText = String(label || 'Bloomora Florist').slice(0, 32).replace(/[<>&"']/g, '');
  const svg = `<svg xmlns="http://www.w3.org/2000/svg" width="600" height="600" viewBox="0 0 600 600"><rect width="600" height="600" fill="#fff1f2"/><circle cx="300" cy="245" r="56" fill="#fecdd3"/><text x="300" y="255" text-anchor="middle" font-size="36" fill="#e11d48" font-family="sans-serif">✿</text><text x="300" y="345" text-anchor="middle" font-size="22" font-weight="bold" fill="#881337" font-family="sans-serif">${safeText}</text><text x="300" y="378" text-anchor="middle" font-size="14" fill="#9f1239" font-family="sans-serif">Ảnh sản phẩm đang được cập nhật</text></svg>`;
  return 'data:image/svg+xml;charset=UTF-8,' + encodeURIComponent(svg);
}

function bloomoraHandleImgError(imgEl, label = '') {
  if (!imgEl || imgEl.dataset.fbApplied === '1') return;
  imgEl.dataset.fbApplied = '1';
  imgEl.onerror = null;
  imgEl.src = bloomoraImgFallbackDataUri(label || imgEl.alt || 'Bloomora');
}

function openProductImageLightbox(imgSrc, caption = '') {
  const lb = document.getElementById('reviewImageLightbox');
  const lbImg = document.getElementById('reviewLightboxImg');
  const lbCap = document.getElementById('reviewLightboxCaption');
  if (!lb || !lbImg) return;
  lbImg.src = imgSrc;
  if (lbCap) lbCap.textContent = caption || 'Hình ảnh sản phẩm Bloomora Florist';
  lb.classList.remove('hidden');
  updateFloatingActionsVisibility();
}

// Ứng dụng Quản lý State
const AppState = {
  categories: typeof CATEGORIES !== 'undefined' ? [...CATEGORIES] : [],
  productTypes: [],
  products: typeof FLOWER_PRODUCTS !== 'undefined' ? [...FLOWER_PRODUCTS] : [],
  filteredProducts: typeof FLOWER_PRODUCTS !== 'undefined' ? [...FLOWER_PRODUCTS] : [],
  category: 'all',
  productType: 'all',
  dynamicFilters: {},
  priceRange: 'all',
  color: 'all',
  searchQuery: '',
  sortBy: 'popular',
  page: 1,
  limit: 20,
  pagination: null,
  cart: [],
  activeQuickViewProduct: null,
  activeQuickViewVariant: null,
  activeDetailProduct: null,
  activeDetailVariant: null,
  activeRibbonText: 'Chúc Mừng Khai Trương Hồng Phát - Vạn Sự Hanh Thông',
  activeRibbonColor: 'red',
  lastCreatedOrder: null,
  currentUser: null,
  activePromotions: [],
  appliedVoucher: null,
  isLoading: false,
  reviews: {
    productId: null,
    summary: null,
    eligibility: null,
    items: [],
    pagination: null,
    ratingFilter: 'all',
    hasImageFilter: false,
    sortBy: 'priority',
    isFormOpen: false,
    selectedStars: 5,
    selectedTags: [],
    selectedFiles: []
  }
};

// Khởi tạo khi DOM sẵn sàng
document.addEventListener('DOMContentLoaded', async () => {
  loadCartFromStorage();
  setupEventListeners();
  updateCartUI();

  // Kiểm tra phiên đăng nhập người dùng
  await checkAuthSession();

  // Gọi API lấy Danh mục, Loại SP, Khuyến mãi & Sản phẩm từ Database MySQL
  await Promise.all([fetchCategories(), fetchProductTypes()]);
  fetchActivePromotions();
  await fetchProducts(1);
  renderReviews();

  const urlParams = new URLSearchParams(window.location.search);
  const urlSlug = urlParams.get('product');
  if (urlSlug) {
    openProductDetailModal(urlSlug);
  }

  const payResult = urlParams.get('payment_result');
  const payCode = urlParams.get('payment_code') || urlParams.get('order_code');
  if (payResult && payCode) {
    openPaymentModalByCode(payCode, payResult);
  }
});

// Lưu / Tải giỏ hàng từ localStorage
function saveCartToStorage() {
  localStorage.setItem('bloomora_cart', JSON.stringify(AppState.cart));
}

function loadCartFromStorage() {
  try {
    const saved = localStorage.getItem('bloomora_cart');
    if (saved) {
      AppState.cart = JSON.parse(saved);
    }
  } catch (e) {
    AppState.cart = [];
  }
}

// 1. GỌI API LẤY DANH MỤC TỪ DATABASE (api/categories.php)
