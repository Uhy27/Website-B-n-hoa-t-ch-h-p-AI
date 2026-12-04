/**
 * BLOOMORA ADMIN 2.0 - BỘ ĐIỀU KHIỂN ỨNG DỤNG QUẢN TRỊ
 * Điều khiển toàn bộ 13 phân hệ quản trị SPA
 */

// Trạng thái toàn cục
let currentView = 'dashboard';
let currentOrders = [];
let currentProducts = [];
let currentCategories = [];
let currentProductTypes = [];
let currentAllAttributes = [];
let modalProductImages = [];
let modalProductVariants = [];
let modalProductComboItems = [];
let modalAttrValuesState = {};
let currentMaterials = [];
let currentStaff = [];
let currentCustomers = [];
let currentDeliveryOrders = [];
let availableStaffList = [];
let deliveryStage = 'all';

// Bảng ánh xạ & hàm định dạng
const STATUS_MAP = {
  'pending_payment': { text: '0. Chờ thanh toán', bg: 'bg-amber-50 text-amber-700 border border-amber-200', border: 'border-amber-300' },
  'confirmed': { text: '1. Đã xác nhận TT', bg: 'bg-emerald-100 text-emerald-800', border: 'border-emerald-300' },
  'received': { text: '1. Tiếp nhận', bg: 'bg-stone-100 text-stone-700', border: 'border-stone-300' },
  'preparing': { text: '2. Đang cắm hoa', bg: 'bg-amber-100 text-amber-800', border: 'border-amber-300' },
  'photo_ready': { text: '3. Đã chụp ảnh QC', bg: 'bg-blue-100 text-blue-800', border: 'border-blue-300' },
  'delivering': { text: '4. Đang giao hàng', bg: 'bg-purple-100 text-purple-800', border: 'border-purple-300' },
  'completed': { text: '5. Hoàn tất', bg: 'bg-emerald-100 text-emerald-800', border: 'border-emerald-300' },
  'cancelled': { text: 'Đã hủy', bg: 'bg-rose-100 text-rose-800', border: 'border-rose-300' },
};

const PAYMENT_METHOD_MAP = {
  'vietqr': { text: 'VietQR (Ngân hàng)', icon: 'ph-bank' },
  'vnpay': { text: 'Cổng VNPay', icon: 'ph-credit-card' },
  'momo': { text: 'Ví MoMo', icon: 'ph-wallet' },
  'cod': { text: 'Tiền mặt (COD)', icon: 'ph-money' },
  'bank_transfer': { text: 'Chuyển khoản', icon: 'ph-arrows-left-right' }
};

const PAYMENT_STATUS_MAP = {
  'paid': { text: '✓ Đã thanh toán', cls: 'bg-emerald-100 text-emerald-800' },
  'pending': { text: '⏳ Chờ thanh toán', cls: 'bg-amber-100 text-amber-800' },
  'processing': { text: '🔄 Đang xác minh', cls: 'bg-sky-100 text-sky-800' },
  'unpaid': { text: '💵 Chờ thu (COD)', cls: 'bg-stone-100 text-stone-700' },
  'failed': { text: '✕ Thất bại', cls: 'bg-rose-100 text-rose-800' },
  'expired': { text: '⌛ Hết hạn', cls: 'bg-stone-200 text-stone-700' },
  'cancelled': { text: 'Đã hủy GD', cls: 'bg-stone-200 text-stone-600' },
  'partially_refunded': { text: '↩ Hoàn 1 phần', cls: 'bg-purple-100 text-purple-800' },
  'refunded': { text: '↩ Đã hoàn tiền', cls: 'bg-purple-100 text-purple-900' }
};

const PROVIDER_LABEL_MAP = {
  'bank_transfer': 'VietQR / Ngân hàng',
  'vnpay': 'VNPay 2.1.0',
  'momo': 'MoMo API v2',
  'cod': 'COD Nội Bộ'
};

let currentPaymentsPage = 1;
let currentPaymentsItems = [];

function escapeHtml(str) {
  if (str === null || str === undefined) return '';
  return String(str)
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#039;');
}

function formatMoney(amount) {
  return new Intl.NumberFormat('vi-VN', { style: 'currency', currency: 'VND' }).format(Number(amount) || 0);
}

function showAdminToast(message, type = 'success') {
  let box = document.getElementById('adminToastContainer');
  if (!box) {
    box = document.createElement('div');
    box.id = 'adminToastContainer';
    box.className = 'fixed top-5 right-5 z-[90] flex flex-col items-end space-y-2 pointer-events-none';
    document.body.appendChild(box);
  }
  const el = document.createElement('div');
  const styles = type === 'error'
    ? 'bg-rose-600 text-white'
    : type === 'warning'
      ? 'bg-amber-600 text-white'
      : 'bg-stone-900 text-white';
  const icon = type === 'error' ? 'ph-x-circle' : type === 'warning' ? 'ph-warning-circle' : 'ph-check-circle';
  el.className = `pointer-events-auto px-4 py-3 rounded-2xl shadow-xl text-xs font-semibold flex items-center gap-2 max-w-sm ${styles}`;
  el.innerHTML = `<i class="ph-fill ${icon} text-base flex-shrink-0"></i><span>${escapeHtml(message)}</span>`;
  box.appendChild(el);
  setTimeout(() => {
    el.style.opacity = '0';
    el.style.transition = 'opacity 0.25s ease';
    setTimeout(() => el.remove(), 260);
  }, 3400);
}

function showFormAlert(elId, message, isError = true) {
  const el = document.getElementById(elId);
  if (!el) return;
  if (!message) {
    el.classList.add('hidden');
    el.textContent = '';
    return;
  }
  el.className = isError
    ? 'mb-3 p-3 rounded-xl text-xs font-semibold bg-rose-50 border border-rose-200 text-rose-700 block'
    : 'mb-3 p-3 rounded-xl text-xs font-semibold bg-emerald-50 border border-emerald-200 text-emerald-700 block';
  el.textContent = message;
}

function slugifyVietnamese(text) {
  return String(text || '')
    .toLowerCase()
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '')
    .replace(/đ/g, 'd')
    .replace(/[^a-z0-9\s-]/g, '')
    .trim()
    .replace(/[\s-]+/g, '-')
    .replace(/^-+|-+$/g, '');
}

function formatDateVN(dtStr) {
  if (!dtStr) return '--';
  const s = String(dtStr).replace(' ', 'T');
  const d = new Date(s);
  if (isNaN(d.getTime())) return String(dtStr);
  const pad = n => String(n).padStart(2, '0');
  return `${pad(d.getDate())}/${pad(d.getMonth() + 1)}/${d.getFullYear()} ${pad(d.getHours())}:${pad(d.getMinutes())}`;
}

function toDatetimeLocalValue(dtStr) {
  if (!dtStr) return '';
  return String(dtStr).trim().replace(' ', 'T').slice(0, 16);
}

// Đóng/mở thanh bên trên thiết bị di động
function toggleSidebar() {
  const sb = document.getElementById('adminSidebar');
  const bd = document.getElementById('sidebarBackdrop');
  if (sb.classList.contains('-translate-x-full')) {
    sb.classList.remove('-translate-x-full');
    bd.classList.remove('hidden');
  } else {
    sb.classList.add('-translate-x-full');
    bd.classList.add('hidden');
  }
}

// Đồng hồ thời gian thực
function startClock() {
  const clockEl = document.getElementById('liveClockDisplay');
  function update() {
    const now = new Date();
    const timeStr = now.toLocaleTimeString('vi-VN', { hour12: false });
    const dateStr = now.toLocaleDateString('vi-VN', { weekday: 'short', day: '2-digit', month: '2-digit' });
    if (clockEl) clockEl.textContent = `${dateStr} • ${timeStr}`;
  }
  update();
  setInterval(update, 1000);
}

// ==========================================================================
// BỘ CHUYỂN ĐỔI MÀN HÌNH QUẢN TRỊ
// ==========================================================================
const VIEW_METADATA = {
  'dashboard':  { title: 'Bảng Điều Khiển Tổng Quan', breadcrumb: 'Tổng Quan / Bảng Điều Khiển' },
  'orders':     { title: 'Quản Lý Đơn Hàng & Tiến Trình Cắm Hoa', breadcrumb: 'Bán Hàng / Quản Lý Đơn Hàng' },
  'payments':   { title: 'Sổ Đối Soát Thanh Toán & Dòng Tiền', breadcrumb: 'Bán Hàng / Thanh Toán & Đối Soát' },
  'delivery':   { title: 'Điều Phối Florist & Kiểm Định QC Giao Hoa', breadcrumb: 'Bán Hàng / Điều Phối & QC' },
  'products':      { title: 'Quản Lý Sản Phẩm & Bảng Giá', breadcrumb: 'Danh Mục & Kho / Sản Phẩm' },
  'product-types': { title: 'Loại Sản Phẩm & Thuộc Tính Động', breadcrumb: 'Danh Mục & Kho / Loại SP & Thuộc Tính' },
  'images':        { title: 'Thư Viện Hình Ảnh & Bản Quyền', breadcrumb: 'Danh Mục & Kho / Thư Viện Hình Ảnh' },
  'categories':    { title: 'Danh Mục & Chủ Đề Hoa Tươi', breadcrumb: 'Danh Mục & Kho / Danh Mục Hoa' },
  'inventory':  { title: 'Quản Lý Kho Hoa & Nguyên Phụ Liệu', breadcrumb: 'Danh Mục & Kho / Kho & Nguyên Phụ Liệu' },
  'promotions': { title: 'Chiến Dịch Khuyến Mãi & Vouchers', breadcrumb: 'Marketing / Khuyến Mãi & Vouchers' },
  'reviews':    { title: 'Kiểm Duyệt Đánh Giá & Ảnh Thực Tế', breadcrumb: 'Marketing / Đánh Giá & Ảnh Thực Tế' },
  'customers':  { title: 'Hồ Sơ Khách Hàng & Phân Khúc VIP', breadcrumb: 'Marketing / Khách Hàng & VIP' },
  'news':       { title: 'Quản Lý Tin Tức Hoa & Bài Viết', breadcrumb: 'Marketing / Tin Tức Hoa' },
  'news-ai':    { title: 'AI Tự Động Cập Nhật Tin Tức Hoa', breadcrumb: 'Marketing / AI Tin Tức Tự Động' },
  'reports':    { title: 'Báo Cáo Hoạt Động & Doanh Thu Chi Tiết', breadcrumb: 'Báo Cáo / Doanh Thu & Hiệu Suất' },
  'staff':      { title: 'Quản Lý Nhân Sự & Phân Quyền RBAC', breadcrumb: 'Hệ Thống / Nhân Sự & Phân Quyền' },
  'settings':   { title: 'Cài Đặt Cửa Hàng & Nhật Ký Kiểm Toán', breadcrumb: 'Hệ Thống / Cài Đặt & Nhật Ký' },
};

function switchView(viewName) {
  currentView = viewName;

  // Ẩn tất cả views
  document.querySelectorAll('main > section').forEach(sec => {
    sec.classList.add('hidden');
  });

  // Gỡ active sidebar
  document.querySelectorAll('.sidebar-link').forEach(btn => {
    btn.classList.remove('active');
  });

  // Hiển thị view được chọn
  const targetView = document.getElementById(`view-${viewName}`);
  if (targetView) {
    targetView.classList.remove('hidden');
  }

  // Đánh dấu mục đang chọn trên thanh bên
  const activeBtn = document.getElementById(`nav-${viewName}`);
  if (activeBtn) {
    activeBtn.classList.add('active');
  }

  // Cập nhật Header & Breadcrumb
  const meta = VIEW_METADATA[viewName] || { title: 'Bloomora Admin', breadcrumb: 'Admin' };
  document.getElementById('pageTitle').textContent = meta.title;
  document.getElementById('breadcrumbSection').textContent = meta.breadcrumb;

  // Đóng sidebar nếu đang mở trên mobile
  if (window.innerWidth < 768) {
    const sb = document.getElementById('adminSidebar');
    const bd = document.getElementById('sidebarBackdrop');
    sb.classList.add('-translate-x-full');
    bd.classList.add('hidden');
  }

  // Cập nhật URL hash
  window.location.hash = viewName;

  // Gọi API tải dữ liệu của view tương ứng
  dispatchViewLoader(viewName);
}

function dispatchViewLoader(viewName) {
  switch (viewName) {
    case 'dashboard':
      loadDashboardData();
      break;
    case 'orders':
      loadAdminOrders();
      break;
    case 'payments':
      loadPaymentsList();
      break;
    case 'delivery':
      loadDeliveryData();
      break;
    case 'products':
      Promise.all([loadCategoryDropdown(), loadProductTypeDropdowns()]).then(() => loadAdminProducts());
      break;
    case 'product-types':
      loadProductTypesAndAttributes();
      break;
    case 'images':
      loadAdminImagesLibrary();
      break;
    case 'categories':
      loadAdminCategories(1);
      break;
    case 'inventory':
      loadMaterialsList();
      break;
    case 'promotions':
      loadAdminPromotions(1);
      break;
    case 'reviews':
      loadAdminReviews(1);
      break;
    case 'customers':
      loadAdminCustomers();
      break;
    case 'news':
      loadAdminNews();
      break;
    case 'news-ai':
      loadAdminNewsAI();
      break;
    case 'reports':
      loadReportsData();
      break;
    case 'staff':
      loadAdminStaff();
      break;
    case 'settings':
      loadStoreSettings();
      loadActivityLogs();
      break;
  }
}

function refreshCurrentView() {
  const icon = document.getElementById('refreshIcon');
  if (icon) icon.classList.add('animate-spin');
  dispatchViewLoader(currentView);
  setTimeout(() => {
    if (icon) icon.classList.remove('animate-spin');
  }, 700);
}

// ==========================================================================
// 1. PHÂN HỆ TỔNG QUAN (DASHBOARD)
// ==========================================================================
async function loadDashboardData() {
  try {
    const res = await fetch('../api/admin/stats.php');
    if (res.status === 401) { window.location.href = 'login.php'; return; }
    const json = await res.json();
    if (!json.success) return;

    const { kpis, revenueTrend, statusDist, paymentDist, topProducts, recentActivities } = json.data;

    // Cập nhật 4 thẻ KPI tổng quan
    document.getElementById('dashTotalRevenue').textContent = formatMoney(kpis.totalRevenue);
    document.getElementById('dashTodayRevenue').textContent = formatMoney(kpis.todayRevenue);
    document.getElementById('dashTotalOrders').textContent = kpis.totalOrders;
    document.getElementById('dashPendingOrders').textContent = kpis.pendingOrders;
    document.getElementById('dashDeliveringOrders').textContent = kpis.deliveringOrders;

    const totalLowStock = (Number(kpis.lowStockProducts) || 0) + (Number(kpis.lowStockMaterials) || 0);
    document.getElementById('dashLowStockCount').textContent = `${totalLowStock} mục`;

    // Cập nhật số lượng trên thanh bên
    const badgeOrders = document.getElementById('badgeActiveOrders');
    if (badgeOrders) {
      const activeCount = (Number(kpis.pendingOrders) || 0) + (Number(kpis.deliveringOrders) || 0);
      if (activeCount > 0) {
        badgeOrders.textContent = activeCount;
        badgeOrders.classList.remove('hidden');
      } else {
        badgeOrders.classList.add('hidden');
      }
    }

    const badgeQC = document.getElementById('badgePendingQC');
    if (badgeQC) {
      if (kpis.photoReadyOrders > 0) {
        badgeQC.textContent = kpis.photoReadyOrders;
        badgeQC.classList.remove('hidden');
      } else {
        badgeQC.classList.add('hidden');
      }
    }

    const badgeLow = document.getElementById('badgeLowStock');
    if (badgeLow) {
      if (totalLowStock > 0) {
        badgeLow.textContent = totalLowStock;
        badgeLow.classList.remove('hidden');
      } else {
        badgeLow.classList.add('hidden');
      }
    }

    const badgeReviews = document.getElementById('badgePendingReviews');
    if (badgeReviews) {
      if (kpis.pendingReviews > 0) {
        badgeReviews.textContent = kpis.pendingReviews;
        badgeReviews.classList.remove('hidden');
      } else {
        badgeReviews.classList.add('hidden');
      }
    }

    // Vẽ biểu đồ xu hướng doanh thu 7 ngày
    renderRevenueChart(revenueTrend || []);

    // Vẽ thống kê theo trạng thái đơn
    renderStatusBreakdown(statusDist || {});

    // Vẽ thống kê theo phương thức thanh toán
    renderPaymentBreakdown(paymentDist || []);

    // Hiển thị sản phẩm bán chạy
    renderTopProducts(topProducts || []);

    // Hiển thị nhật ký hoạt động gần đây
    renderRecentActivities(recentActivities || []);

  } catch (err) {
    console.error('Lỗi tải dữ liệu Dashboard:', err);
  }
}

function renderRevenueChart(trendData) {
  const container = document.getElementById('revenueChartContainer');
  const labelsContainer = document.getElementById('chartDateLabels');
  if (!container || !labelsContainer) return;

  if (trendData.length === 0) {
    container.innerHTML = `<div class="text-center text-xs text-stone-400 w-full py-16">Chưa có giao dịch phát sinh trong 7 ngày qua.</div>`;
    labelsContainer.innerHTML = '';
    return;
  }

  const maxRev = Math.max(...trendData.map(d => Number(d.revenue) || 0), 100000);

  container.innerHTML = trendData.map(d => {
    const rev = Number(d.revenue) || 0;
    const heightPercent = Math.max(8, Math.round((rev / maxRev) * 100));
    return `
      <div class="flex-1 flex flex-col items-center h-full justify-end group relative cursor-pointer">
        <!-- Tooltip -->
        <div class="absolute -top-12 opacity-0 group-hover:opacity-100 transition-opacity bg-stone-900 text-white text-[10px] px-2.5 py-1 rounded-lg pointer-events-none whitespace-nowrap shadow-xl z-10 text-center font-mono">
          <div class="font-bold">${formatMoney(rev)}</div>
          <div class="text-stone-400">${d.order_count} đơn hàng</div>
        </div>
        <!-- Bar -->
        <div style="height: ${heightPercent}%;" class="w-full max-w-[42px] bg-gradient-to-t from-rose-700 to-rose-500 hover:from-rose-600 hover:to-rose-400 rounded-t-xl transition-all shadow-sm"></div>
      </div>
    `;
  }).join('');

  labelsContainer.innerHTML = trendData.map(d => {
    const parts = d.order_date.split('-');
    const label = `${parts[2]}/${parts[1]}`;
    return `<span class="flex-1 text-center truncate">${label}</span>`;
  }).join('');
}

function renderStatusBreakdown(statusDist) {
  const container = document.getElementById('statusBreakdownContainer');
  if (!container) return;

  const total = Object.values(statusDist).reduce((a, b) => a + Number(b), 0) || 1;

  const items = [
    { key: 'received', label: '1. Tiếp nhận', count: statusDist.received || 0, color: 'bg-stone-500' },
    { key: 'preparing', label: '2. Đang cắm hoa', count: statusDist.preparing || 0, color: 'bg-amber-500' },
    { key: 'photo_ready', label: '3. Đã duyệt ảnh QC', count: statusDist.photo_ready || 0, color: 'bg-blue-500' },
    { key: 'delivering', label: '4. Đang giao hàng', count: statusDist.delivering || 0, color: 'bg-purple-500' },
    { key: 'completed', label: '5. Hoàn tất', count: statusDist.completed || 0, color: 'bg-emerald-500' },
    { key: 'cancelled', label: 'Đã hủy', count: statusDist.cancelled || 0, color: 'bg-rose-500' },
  ];

  container.innerHTML = items.map(it => {
    const percent = Math.round((it.count / total) * 100);
    return `
      <div>
        <div class="flex items-center justify-between mb-1">
          <span class="text-stone-700 font-medium">${it.label}</span>
          <span class="font-bold text-stone-900 font-mono">${it.count} <span class="text-stone-400 font-normal">(${percent}%)</span></span>
        </div>
        <div class="w-full bg-stone-100 rounded-full h-2 overflow-hidden">
          <div class="${it.color} h-2 rounded-full" style="width: ${percent}%;"></div>
        </div>
      </div>
    `;
  }).join('');
}

function renderPaymentBreakdown(paymentDist) {
  const container = document.getElementById('paymentBreakdownContainer');
  if (!container) return;

  if (paymentDist.length === 0) {
    container.innerHTML = `<span class="text-stone-400 italic">Chưa có giao dịch.</span>`;
    return;
  }

  container.innerHTML = paymentDist.map(p => {
    const info = PAYMENT_METHOD_MAP[p.payment_method] || { text: p.payment_method, icon: 'ph-credit-card' };
    return `
      <div class="flex items-center justify-between p-2 rounded-xl bg-stone-50 border border-stone-100">
        <div class="flex items-center space-x-2">
          <i class="ph ${info.icon} text-base text-rose-600"></i>
          <span class="font-medium text-stone-700">${info.text}</span>
        </div>
        <div class="text-right">
          <span class="font-bold text-stone-900 block font-mono text-[11px]">${formatMoney(p.total)}</span>
          <span class="text-[10px] text-stone-400">${p.count} đơn</span>
        </div>
      </div>
    `;
  }).join('');
}

function renderTopProducts(products) {
  const container = document.getElementById('topProductsList');
  if (!container) return;

  if (products.length === 0) {
    container.innerHTML = `<div class="text-center py-6 text-stone-400 text-xs">Chưa có số liệu hoa bán chạy.</div>`;
    return;
  }

  container.innerHTML = products.map((p, idx) => {
    return `
      <div class="flex items-center justify-between p-2.5 rounded-2xl hover:bg-stone-50 transition border border-stone-100/80">
        <div class="flex items-center space-x-3">
          <span class="w-6 h-6 rounded-lg bg-stone-100 text-stone-600 font-extrabold flex items-center justify-center text-xs">#${idx + 1}</span>
          <img src="${escapeHtml(p.thumbnail)}" alt="${escapeHtml(p.name)}" class="w-11 h-11 rounded-xl object-cover border border-stone-200" />
          <div>
            <h4 class="font-semibold text-stone-900 text-xs">${escapeHtml(p.name)}</h4>
            <span class="text-[11px] text-stone-400">${formatMoney(p.price)}</span>
          </div>
        </div>
        <div class="text-right">
          <span class="font-bold text-rose-600 text-xs block font-mono">${formatMoney(p.total_sales)}</span>
          <span class="text-[11px] text-stone-500 font-medium">Đã cắm: ${p.total_sold} bó</span>
        </div>
      </div>
    `;
  }).join('');
}

function renderRecentActivities(activities) {
  const container = document.getElementById('recentActivityList');
  if (!container) return;

  if (activities.length === 0) {
    container.innerHTML = `<div class="text-center py-6 text-stone-400 text-xs">Chưa có nhật ký hoạt động nào.</div>`;
    return;
  }

  container.innerHTML = activities.map(act => {
    return `
      <div class="flex items-start space-x-2.5 pb-2.5 border-b border-stone-100 last:border-0 last:pb-0">
        <div class="w-2 h-2 rounded-full bg-rose-500 mt-1.5 flex-shrink-0"></div>
        <div class="flex-1 min-w-0">
          <p class="text-stone-800 leading-snug">${escapeHtml(act.details)}</p>
          <div class="flex items-center space-x-2 mt-0.5 text-[10px] text-stone-400">
            <span class="font-semibold text-stone-600">${escapeHtml(act.user_name || 'Hệ thống')}</span>
            <span>•</span>
            <span class="font-mono">${escapeHtml(act.created_at)}</span>
          </div>
        </div>
      </div>
    `;
  }).join('');
}

// ==========================================================================
// 2. PHÂN HỆ QUẢN LÝ ĐƠN HÀNG
// ==========================================================================
async function loadAdminOrders() {
  const status = document.getElementById('orderStatusFilter')?.value || 'all';
  const payment = document.getElementById('orderPaymentFilter')?.value || 'all';
  const search = document.getElementById('orderSearchInput')?.value || '';
  const tbody = document.getElementById('ordersTableBody');

  if (tbody) tbody.innerHTML = `<tr><td colspan="9" class="text-center py-10 text-stone-400">Đang tải danh sách đơn hàng...</td></tr>`;

  try {
    const q = new URLSearchParams({ status, payment_status: payment, search });
    const res = await fetch(`../api/admin/orders.php?${q.toString()}`);
    if (res.status === 401) { window.location.href = 'login.php'; return; }
    const json = await res.json();

    if (json.success) {
      currentOrders = json.data;
      renderOrdersTable(json.data);
    } else {
      if (tbody) tbody.innerHTML = `<tr><td colspan="9" class="text-center py-8 text-rose-500">${escapeHtml(json.message)}</td></tr>`;
    }
  } catch (err) {
    if (tbody) tbody.innerHTML = `<tr><td colspan="9" class="text-center py-8 text-rose-500">Lỗi kết nối API đơn hàng.</td></tr>`;
  }
}

function renderOrdersTable(orders) {
  const tbody = document.getElementById('ordersTableBody');
  if (!tbody) return;

  if (orders.length === 0) {
    tbody.innerHTML = `<tr><td colspan="9" class="text-center py-12 text-stone-400">Không có đơn hàng nào phù hợp với bộ lọc hiện tại.</td></tr>`;
    return;
  }

  tbody.innerHTML = orders.map(o => {
    const st = STATUS_MAP[o.order_status] || { text: o.order_status, bg: 'bg-stone-100 text-stone-700' };
    const itemsSummary = (o.items && o.items.length > 0)
      ? o.items.map(it => `<div>• ${escapeHtml(it.product_name)} <span class="text-rose-600 font-bold">x${it.quantity}</span></div>`).join('')
      : '<span class="text-stone-400 italic">Mẫu hoa tiêu chuẩn</span>';

    return `
      <tr class="hover:bg-stone-50 transition">
        <td class="py-3 px-4 font-mono font-bold text-rose-600 whitespace-nowrap">
          #${escapeHtml(o.order_code)}
        </td>
        <td class="py-3 px-4 min-w-[140px]">
          <div class="font-bold text-stone-900">${escapeHtml(o.receiver_name)}</div>
          <div class="text-[11px] text-stone-500">${escapeHtml(o.receiver_phone)}</div>
          <div class="text-[10px] text-stone-400">Người đặt: ${o.is_anonymous == 1 ? '<em class="text-rose-500">Ẩn danh</em>' : escapeHtml(o.sender_name)}</div>
        </td>
        <td class="py-3 px-4 max-w-xs">
          <div class="truncate text-stone-700" title="${escapeHtml(o.receiver_address)}">${escapeHtml(o.receiver_address)}</div>
          <div class="text-[11px] text-stone-500 font-mono">${escapeHtml(o.delivery_date)} • <strong>${escapeHtml(o.delivery_time_slot)}</strong></div>
        </td>
        <td class="py-3 px-4 max-w-xs text-[11px] text-stone-600">
          ${itemsSummary}
        </td>
        <td class="py-3 px-4 max-w-xs truncate text-stone-600 italic" title="${escapeHtml(o.ribbon_message || o.card_message || 'Không in')}">
          "${escapeHtml(o.ribbon_message || o.card_message || 'Không in')}"
        </td>
        <td class="py-3 px-4 font-bold text-stone-900 whitespace-nowrap">
          ${formatMoney(o.total_amount)}
          <span class="block text-[10px] text-stone-400 font-normal uppercase mt-0.5">
            ${escapeHtml(o.payment_method)} • <span class="font-bold ${(o.payment_status === 'paid') ? 'text-emerald-600' : (o.payment_status === 'refunded' || o.payment_status === 'partially_refunded' ? 'text-purple-600' : (o.payment_status === 'failed' || o.payment_status === 'expired' ? 'text-rose-600' : 'text-amber-600'))}">${escapeHtml(o.payment_status)}</span>
          </span>
        </td>
        <td class="py-3 px-4 whitespace-nowrap">
          <span class="px-2.5 py-1 rounded-full text-[11px] font-semibold ${st.bg}">
            ${st.text}
          </span>
        </td>
        <td class="py-3 px-4 text-center">
          ${o.photo_proof ? `
            <img src="${escapeHtml(o.photo_proof)}" 
                 onclick="openAdminLightbox('${escapeHtml(o.photo_proof)}')" 
                 alt="Photo Proof" 
                 title="Bấm phóng to ảnh hoa thực tế" 
                 class="w-10 h-10 rounded-lg object-cover border border-stone-300 mx-auto cursor-pointer hover:opacity-80 shadow-sm" />
          ` : `<span class="text-stone-300 text-[11px] italic">Chưa chụp</span>`}
        </td>
        <td class="py-3 px-4 text-right whitespace-nowrap space-x-1">
          <button onclick="openOrderDetailModal(${o.id})" class="p-1.5 bg-stone-100 hover:bg-stone-200 text-stone-700 rounded-lg transition" title="Xem chi tiết & In phiếu">
            <i class="ph ph-eye text-sm"></i>
          </button>
          ${['pending_payment', 'received'].includes(o.order_status) ? `
            <button onclick="acceptAdminOrder(${o.id}, '${escapeHtml(o.order_code)}')" class="px-2.5 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg text-xs font-semibold shadow transition">
              Tiếp nhận đơn
            </button>
          ` : ''}
          <button onclick="openEditOrderInfoModal(${o.id})" class="p-1.5 bg-stone-100 hover:bg-stone-200 text-stone-700 rounded-lg transition" title="Sửa thông tin đơn">
            <i class="ph ph-pencil-simple text-sm"></i>
          </button>
          <button onclick="openUpdateOrderModal(${o.id})" class="px-2.5 py-1.5 bg-stone-900 hover:bg-black text-white rounded-lg text-xs font-semibold shadow transition">
            Cập nhật
          </button>
        </td>
      </tr>
    `;
  }).join('');
}

// Xem chi tiết đơn hàng & In hóa đơn
async function openOrderDetailModal(orderId) {
  const modal = document.getElementById('orderDetailModal');
  const content = document.getElementById('orderDetailContent');
  const header = document.getElementById('detailOrderCodeHeader');

  content.innerHTML = `<div class="text-center py-10 text-stone-400">Đang tải chi tiết đơn hàng...</div>`;
  modal.classList.remove('hidden');

  try {
    const res = await fetch(`../api/admin/orders.php?id=${orderId}`);
    const json = await res.json();
    if (!json.success) {
      content.innerHTML = `<div class="text-rose-500 py-4">${escapeHtml(json.message)}</div>`;
      return;
    }

    const o = json.data;
    header.textContent = `Mã đơn: #${o.order_code} • Ngày đặt: ${o.created_at}`;

    let itemsTable = o.items.map(it => {
      let custHtml = '';
      if (it.variant_name || it.variant_sku) {
        custHtml += `<span class="inline-block mt-0.5 px-1.5 py-0.5 rounded bg-purple-50 text-purple-700 border border-purple-200 text-[10px] font-semibold mr-1">Biến thể: ${escapeHtml(it.variant_name || '')} (${escapeHtml(it.variant_sku || '')})</span>`;
      }
      if (it.customization_json) {
        try {
          const cj = typeof it.customization_json === 'string' ? JSON.parse(it.customization_json) : it.customization_json;
          if (cj && typeof cj === 'object') {
            const parts = [];
            if (cj.ribbon_text) parts.push(`Băng rôn/Thiệp: "${escapeHtml(cj.ribbon_text)}"`);
            if (cj.pack_note) parts.push(`Đóng gói: ${escapeHtml(cj.pack_note)}`);
            if (Array.isArray(cj.addons) && cj.addons.length) parts.push(`Quà kèm: ${cj.addons.map(a => escapeHtml(a.name || a.id)).join(', ')}`);
            if (parts.length) custHtml += `<div class="text-[10px] text-stone-500 mt-0.5">${parts.join(' • ')}</div>`;
          }
        } catch (ignore) {}
      }
      return `
      <tr class="border-b border-stone-100">
        <td class="py-2 px-3">
          <span class="font-semibold text-stone-900 block">${escapeHtml(it.product_name)}</span>
          ${custHtml}
        </td>
        <td class="py-2 px-3 text-center">${it.quantity}</td>
        <td class="py-2 px-3 text-right">${formatMoney(it.unit_price)}</td>
        <td class="py-2 px-3 text-right font-bold">${formatMoney(it.total_price)}</td>
      </tr>
    `;
    }).join('');

    let historyTimeline = (o.history || []).map(h => `
      <div class="flex items-start space-x-2 text-[11px] pb-1.5">
        <i class="ph ph-check-circle text-emerald-600 mt-0.5"></i>
        <div>
          <span class="font-bold text-stone-800">${escapeHtml(h.status)}</span>: 
          <span class="text-stone-600">${escapeHtml(h.note || '')}</span>
          <span class="text-stone-400 text-[10px] ml-1 font-mono">(${escapeHtml(h.created_at)})</span>
        </div>
      </div>
    `).join('');

    content.innerHTML = `
      <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 p-4 rounded-2xl bg-stone-50 border border-stone-200">
        <div>
          <h4 class="font-bold text-stone-800 text-xs mb-1">Thông Tin Người Nhận Hoa:</h4>
          <p class="font-semibold text-stone-900">${escapeHtml(o.receiver_name)} - ${escapeHtml(o.receiver_phone)}</p>
          <p class="text-stone-600">${escapeHtml(o.receiver_address)}, ${escapeHtml(o.city || 'TP. HCM')}</p>
          <p class="text-rose-600 font-semibold mt-1">Giao: ${escapeHtml(o.delivery_date)} (${escapeHtml(o.delivery_time_slot)})</p>
        </div>
        <div>
          <h4 class="font-bold text-stone-800 text-xs mb-1">Người Gửi & Thanh Toán:</h4>
          <p class="text-stone-700">Người đặt: ${o.is_anonymous == 1 ? '<strong class="text-rose-600">Giấu danh tính (Ẩn danh)</strong>' : escapeHtml(o.sender_name + ' - ' + o.sender_phone)}</p>
          <p class="text-stone-700">Phương thức: <strong class="uppercase">${escapeHtml(o.payment_method)}</strong> (<span class="${o.payment_status === 'paid' ? 'text-emerald-600 font-bold' : 'text-amber-600'}">${escapeHtml(o.payment_status)}</span>)</p>
          ${o.payment ? `
            <div class="mt-1 text-[11px] text-stone-600 space-y-0.5">
              <div>Mã TT: <span class="font-mono font-semibold text-stone-900">${escapeHtml(o.payment.payment_code)}</span> • Tham chiếu: <span class="font-mono">${escapeHtml(o.payment.transaction_reference)}</span></div>
              ${o.payment.provider_transaction_id ? `<div>Mã GD cổng: <span class="font-mono text-emerald-700 font-bold">${escapeHtml(o.payment.provider_transaction_id)}</span></div>` : ''}
              ${Number(o.payment.refunded_amount || 0) > 0 ? `<div class="text-purple-700 font-semibold">Đã hoàn tiền: ${formatMoney(o.payment.refunded_amount)}</div>` : ''}
              <button type="button" onclick="closeOrderDetailModal(); switchView('payments'); setTimeout(() => openPaymentDetailModal(${o.payment.payment_id || o.payment.id}), 200);" class="mt-1 inline-flex items-center space-x-1 text-[11px] font-bold text-rose-600 hover:underline">
                <i class="ph ph-receipt"></i>
                <span>Xem hồ sơ giao dịch & webhook</span>
              </button>
            </div>
          ` : ''}
          <p class="text-stone-700 mt-1">Florist: ${escapeHtml(o.florist_name || 'Chưa gán')} • Shipper: ${escapeHtml(o.shipper_name || 'Chưa gán')}</p>
        </div>
      </div>

      <div class="p-4 rounded-2xl bg-amber-50/70 border border-amber-200 text-stone-800">
        <h4 class="font-bold text-amber-900 text-xs mb-1 flex items-center space-x-1">
          <i class="ph ph-envelope-open text-base"></i>
          <span>Thông Điệp Thiệp / Băng Rôn Cắm Kèm:</span>
        </h4>
        <p class="italic text-xs font-serif">"${escapeHtml(o.ribbon_message || o.card_message || 'Không yêu cầu in thiệp')}"</p>
      </div>

      <div class="border border-stone-200 rounded-2xl overflow-hidden">
        <table class="w-full text-xs text-left">
          <thead class="bg-stone-50 text-[11px] text-stone-400 uppercase border-b border-stone-200">
            <tr>
              <th class="py-2 px-3">Mẫu Hoa</th>
              <th class="py-2 px-3 text-center">SL</th>
              <th class="py-2 px-3 text-right">Đơn Giá</th>
              <th class="py-2 px-3 text-right">Thành Tiền</th>
            </tr>
          </thead>
          <tbody>
            ${itemsTable}
          </tbody>
          <tfoot class="bg-stone-50 font-semibold border-t border-stone-200">
            <tr>
              <td colspan="3" class="py-2 px-3 text-right">Tạm tính:</td>
              <td class="py-2 px-3 text-right">${formatMoney(o.subtotal)}</td>
            </tr>
            <tr>
              <td colspan="3" class="py-2 px-3 text-right">Phí giao hoa:</td>
              <td class="py-2 px-3 text-right">${formatMoney(o.shipping_fee)}</td>
            </tr>
            <tr>
              <td colspan="3" class="py-2 px-3 text-right text-rose-600">Giảm giá voucher${o.voucher_code ? ` (<span class="font-mono font-bold">${escapeHtml(o.voucher_code)}</span>)` : ''}:</td>
              <td class="py-2 px-3 text-right text-rose-600">-${formatMoney(o.discount_amount)}</td>
            </tr>
            <tr class="text-base font-bold text-stone-900">
              <td colspan="3" class="py-2 px-3 text-right">Tổng thanh toán:</td>
              <td class="py-2 px-3 text-right text-rose-700">${formatMoney(o.total_amount)}</td>
            </tr>
          </tfoot>
        </table>
      </div>

      ${o.photo_proof ? `
        <div class="p-3 rounded-2xl bg-stone-50 border border-stone-200 flex items-center space-x-3">
          <img src="${escapeHtml(o.photo_proof)}" onclick="openAdminLightbox('${escapeHtml(o.photo_proof)}')" class="w-14 h-14 rounded-xl object-cover border border-stone-300 cursor-pointer shadow-sm" />
          <div>
            <h5 class="font-bold text-stone-900 text-xs">Ảnh Mẫu Hoa Thực Tế Đã Duyệt QC:</h5>
            <span class="text-[11px] text-stone-500">Khách hàng có thể tra cứu và xem trước ảnh này.</span>
          </div>
        </div>
      ` : ''}

      <div class="p-3 rounded-2xl bg-stone-50 border border-stone-200">
        <h5 class="font-bold text-stone-800 text-xs mb-2">Lịch Sử Vòng Đời Đơn Hàng:</h5>
        <div class="space-y-1">
          ${historyTimeline}
        </div>
      </div>
    `;

    // Chuẩn bị layout in hóa đơn
    preparePrintInvoice(o);

  } catch (err) {
    content.innerHTML = `<div class="text-rose-500 py-4">Lỗi nạp chi tiết đơn.</div>`;
  }
}

function closeOrderDetailModal() {
  document.getElementById('orderDetailModal').classList.add('hidden');
}

function preparePrintInvoice(o) {
  const printSec = document.getElementById('invoicePrintSection');
  if (!printSec) return;

  const itemsHtml = o.items.map((it, idx) => `
    <tr>
      <td style="border: 1px solid #ddd; padding: 6px; text-align: center;">${idx + 1}</td>
      <td style="border: 1px solid #ddd; padding: 6px;"><strong>${escapeHtml(it.product_name)}</strong></td>
      <td style="border: 1px solid #ddd; padding: 6px; text-align: center;">${it.quantity}</td>
      <td style="border: 1px solid #ddd; padding: 6px; text-align: right;">${formatMoney(it.unit_price)}</td>
      <td style="border: 1px solid #ddd; padding: 6px; text-align: right;">${formatMoney(it.total_price)}</td>
    </tr>
  `).join('');

  printSec.innerHTML = `
    <div style="font-family: 'Be Vietnam Pro', sans-serif; font-size: 13px; color: #111; line-height: 1.5;">
      <div style="display: flex; justify-content: space-between; border-bottom: 2px solid #be123c; padding-bottom: 12px; margin-bottom: 16px;">
        <div>
          <h1 style="color: #be123c; font-size: 22px; font-weight: bold; margin: 0;">BLOOMORA FLORIST</h1>
          <p style="margin: 2px 0; font-size: 11px; color: #555;">Tiệm Hoa Tươi Thiết Kế Nghệ Thuật & Quà Tặng</p>
          <p style="margin: 2px 0; font-size: 11px; color: #555;">Hotline: 1900 6868 • contact@bloomora.vn</p>
        </div>
        <div style="text-align: right;">
          <h2 style="font-size: 18px; margin: 0; font-weight: bold;">PHIẾU GIAO HOA</h2>
          <p style="margin: 2px 0; font-family: monospace; font-weight: bold; color: #be123c;">Mã Đơn: #${escapeHtml(o.order_code)}</p>
          <p style="margin: 2px 0; font-size: 11px;">Ngày in: ${new Date().toLocaleString('vi-VN')}</p>
        </div>
      </div>

      <div style="display: flex; justify-content: space-between; margin-bottom: 16px;">
        <div style="width: 48%; border: 1px solid #eee; padding: 10px; border-radius: 8px;">
          <h3 style="font-size: 12px; margin: 0 0 6px 0; text-transform: uppercase; color: #555;">Người Nhận Hoa:</h3>
          <p style="margin: 3px 0;"><strong>${escapeHtml(o.receiver_name)}</strong> - ${escapeHtml(o.receiver_phone)}</p>
          <p style="margin: 3px 0;">Địa chỉ: ${escapeHtml(o.receiver_address)}, ${escapeHtml(o.city || 'TP. HCM')}</p>
          <p style="margin: 3px 0; color: #be123c;"><strong>Giao ngày: ${escapeHtml(o.delivery_date)} (${escapeHtml(o.delivery_time_slot)})</strong></p>
        </div>
        <div style="width: 48%; border: 1px solid #eee; padding: 10px; border-radius: 8px;">
          <h3 style="font-size: 12px; margin: 0 0 6px 0; text-transform: uppercase; color: #555;">Người Đặt & Thanh Toán:</h3>
          <p style="margin: 3px 0;">Người đặt: ${o.is_anonymous == 1 ? '<em>Khách ẩn danh</em>' : escapeHtml(o.sender_name + ' (' + o.sender_phone + ')')}</p>
          <p style="margin: 3px 0;">Phương thức: <strong>${escapeHtml(o.payment_method).toUpperCase()}</strong> (${escapeHtml(o.payment_status)})</p>
          <p style="margin: 3px 0;">Florist: ${escapeHtml(o.florist_name || 'Xưởng Bloomora')} • Shipper: ${escapeHtml(o.shipper_name || 'Đội vận chuyển')}</p>
        </div>
      </div>

      <div style="background: #fff8f8; border: 1px dashed #e11d48; padding: 10px; border-radius: 8px; margin-bottom: 16px;">
        <strong style="color: #be123c;">NỘI DUNG THIỆP / BĂNG RÔN:</strong>
        <p style="font-style: italic; margin: 4px 0 0 0; font-size: 14px;">"${escapeHtml(o.ribbon_message || o.card_message || 'Không in thiệp')}"</p>
      </div>

      <table style="width: 100%; border-collapse: collapse; margin-bottom: 16px;">
        <thead>
          <tr style="background: #f5f5f5;">
            <th style="border: 1px solid #ddd; padding: 6px; width: 40px;">STT</th>
            <th style="border: 1px solid #ddd; padding: 6px;">Tên Sản Phẩm Hoa</th>
            <th style="border: 1px solid #ddd; padding: 6px; width: 60px;">SL</th>
            <th style="border: 1px solid #ddd; padding: 6px; width: 100px;">Đơn Giá</th>
            <th style="border: 1px solid #ddd; padding: 6px; width: 120px;">Thành Tiền</th>
          </tr>
        </thead>
        <tbody>
          ${itemsHtml}
        </tbody>
        <tfoot>
          <tr>
            <td colspan="4" style="border: 1px solid #ddd; padding: 6px; text-align: right;">Tạm tính:</td>
            <td style="border: 1px solid #ddd; padding: 6px; text-align: right;">${formatMoney(o.subtotal)}</td>
          </tr>
          <tr>
            <td colspan="4" style="border: 1px solid #ddd; padding: 6px; text-align: right;">Phí giao hoa:</td>
            <td style="border: 1px solid #ddd; padding: 6px; text-align: right;">${formatMoney(o.shipping_fee)}</td>
          </tr>
          ${o.discount_amount > 0 ? `
            <tr>
              <td colspan="4" style="border: 1px solid #ddd; padding: 6px; text-align: right; color: #be123c;">Voucher giảm giá:</td>
              <td style="border: 1px solid #ddd; padding: 6px; text-align: right; color: #be123c;">-${formatMoney(o.discount_amount)}</td>
            </tr>
          ` : ''}
          <tr style="font-size: 14px; font-weight: bold;">
            <td colspan="4" style="border: 1px solid #ddd; padding: 6px; text-align: right;">TỔNG TIỀN:</td>
            <td style="border: 1px solid #ddd; padding: 6px; text-align: right; color: #be123c;">${formatMoney(o.total_amount)}</td>
          </tr>
        </tfoot>
      </table>

      <div style="display: flex; justify-content: space-between; margin-top: 30px; text-align: center;">
        <div style="width: 30%;">
          <p><strong>Nghệ Nhân Florist</strong></p>
          <p style="font-size: 11px; color: #777;">(Ký & ghi rõ họ tên)</p>
        </div>
        <div style="width: 30%;">
          <p><strong>Nhân Viên Giao Hoa</strong></p>
          <p style="font-size: 11px; color: #777;">(Ký & ghi rõ họ tên)</p>
        </div>
        <div style="width: 30%;">
          <p><strong>Người Nhận Hoa</strong></p>
          <p style="font-size: 11px; color: #777;">(Ký nhận hoa tươi)</p>
        </div>
      </div>
    </div>
  `;
}

function printOrderInvoice() {
  window.print();
}

function openUpdateOrderModal(orderId) {
  const o = currentOrders.find(x => x.id == orderId);
  if (!o) return;

  document.getElementById('modalOrderId').value = o.id;
  document.getElementById('modalOrderCodeDisplay').textContent = `Mã: #${o.order_code} - Khách: ${o.receiver_name}`;
  document.getElementById('modalOrderStatus').value = o.order_status;
  document.getElementById('modalPhotoProof').value = o.photo_proof || '';
  document.getElementById('modalNote').value = `Cập nhật trạng thái đơn #${o.order_code}`;

  document.getElementById('updateOrderModal').classList.remove('hidden');
}

function closeUpdateOrderModal() {
  document.getElementById('updateOrderModal').classList.add('hidden');
}

async function handleUpdateOrderSubmit(e) {
  e.preventDefault();
  const orderId = document.getElementById('modalOrderId').value;
  const status = document.getElementById('modalOrderStatus').value;
  const photoProof = document.getElementById('modalPhotoProof').value.trim();
  const note = document.getElementById('modalNote').value.trim();
  const btn = document.getElementById('modalSaveBtn');

  btn.disabled = true;
  btn.textContent = 'Đang lưu...';

  try {
    let res = await fetch('../api/admin/orders.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ orderId, status, photoProof, note })
    });
    let json = await res.json();

    // Bảo vệ khi hủy đơn hàng đã thanh toán trực tuyến
    if (res.status === 409 && json.code === 'CONFIRM_CANCEL_PAID') {
      const ok = confirm((json.message || 'Đơn hàng đã thanh toán trực tuyến.') + '\n\nLưu ý: Hủy đơn KHÔNG tự động hoàn tiền qua cổng và sẽ đánh dấu cần đối soát hoàn tiền. Bạn có chắc chắn muốn tiếp tục hủy?');
      if (!ok) return;
      res = await fetch('../api/admin/orders.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ orderId, status, photoProof, note, confirm_cancel_paid: 1 })
      });
      json = await res.json();
    }

    if (json.success) {
      closeUpdateOrderModal();
      loadAdminOrders();
      showAdminToast('Cập nhật trạng thái đơn thành công!');
    } else {
      alert('Lỗi: ' + json.message);
    }
  } catch (err) {
    alert('Lỗi kết nối máy chủ.');
  } finally {
    btn.disabled = false;
    btn.textContent = 'Lưu Thay Đổi';
  }
}

// ==========================================================================
// 3. PHÂN HỆ THANH TOÁN, WEBHOOK, HOÀN TIỀN & ĐỐI SOÁT
// ==========================================================================
function buildPaymentQueryParams(page = 1) {
  const q = new URLSearchParams();
  const method = document.getElementById('payMethodFilter')?.value || 'all';
  const provider = document.getElementById('payProviderFilter')?.value || 'all';
  const status = document.getElementById('payStatusFilter')?.value || 'all';
  const dateFrom = document.getElementById('payDateFrom')?.value || '';
  const dateTo = document.getElementById('payDateTo')?.value || '';
  const search = document.getElementById('paySearchInput')?.value.trim() || '';
  const reconcileOnly = document.getElementById('payReconcileOnly')?.checked ? '1' : '0';

  q.set('payment_method', method);
  q.set('provider', provider);
  q.set('payment_status', status);
  if (dateFrom) q.set('date_from', dateFrom);
  if (dateTo) q.set('date_to', dateTo);
  if (search) q.set('search', search);
  if (reconcileOnly === '1') q.set('reconcile_only', '1');
  q.set('page', String(page));
  q.set('limit', '30');
  return q;
}

function exportPaymentsCsv() {
  const q = buildPaymentQueryParams(1);
  q.set('export', 'csv');
  window.open(`../api/admin/payments.php?${q.toString()}`, '_blank', 'noopener');
}

function renderGatewayHealthBanner(health) {
  const box = document.getElementById('payGatewayBadges');
  if (!box || !health) return;
  const pill = (label, ok, extra = '') => `
    <span class="px-2.5 py-1 rounded-full font-semibold border ${ok ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-amber-50 text-amber-800 border-amber-200'}">
      ${ok ? '●' : '○'} ${escapeHtml(label)}: ${ok ? 'Đã cấu hình' : 'Chưa cấu hình khóa'}${extra ? ' (' + escapeHtml(extra) + ')' : ''}
    </span>
  `;
  box.innerHTML = [
    `<span class="px-2.5 py-1 rounded-full font-bold bg-stone-100 text-stone-700 border border-stone-200">Môi trường: ${escapeHtml((health.env || 'sandbox').toUpperCase())}</span>`,
    pill('Bank/VietQR Webhook', !!health.bank_transfer),
    pill('VNPay', !!health.vnpay),
    pill('MoMo', !!health.momo),
    `<span class="px-2.5 py-1 rounded-full font-semibold border ${health.sandbox_simulator ? 'bg-sky-50 text-sky-700 border-sky-200' : 'bg-stone-50 text-stone-500 border-stone-200'}">Sandbox Sim: ${health.sandbox_simulator ? 'Bật' : 'Tắt'}</span>`
  ].join('');
}

function renderPaymentAnalytics(byMethod = [], dailyRevenue = []) {
  const mBox = document.getElementById('payByMethodContainer');
  if (mBox) {
    if (!Array.isArray(byMethod) || byMethod.length === 0) {
      mBox.innerHTML = '<span class="text-stone-400">Chưa có dữ liệu giao dịch.</span>';
    } else {
      mBox.innerHTML = byMethod.map(row => `
        <div class="p-2.5 rounded-xl bg-stone-50 border border-stone-200/80">
          <div class="text-[10px] font-bold text-stone-500 uppercase truncate">${escapeHtml(PROVIDER_LABEL_MAP[row.provider] || row.provider)}</div>
          <div class="font-bold text-stone-900 font-mono mt-0.5">${formatMoney(row.paid_amount || 0)}</div>
          <div class="text-[10px] text-stone-500">${row.paid_count || 0}/${row.tx_count || 0} đã thu</div>
        </div>
      `).join('');
    }
  }

  const dBox = document.getElementById('payDailyRevenueContainer');
  if (dBox) {
    if (!Array.isArray(dailyRevenue) || dailyRevenue.length === 0) {
      dBox.innerHTML = '<span class="text-stone-400">Chưa có doanh thu thực thu trong 14 ngày qua.</span>';
    } else {
      const maxAmt = Math.max(...dailyRevenue.map(d => Number(d.net_amount || 0)), 1);
      dBox.innerHTML = dailyRevenue.map(d => {
        const amt = Number(d.net_amount || 0);
        const hPct = Math.max(12, Math.round((amt / maxAmt) * 100));
        return `
          <div class="flex flex-col items-center justify-end h-full min-w-[38px]" title="${escapeHtml(d.pay_date)}: ${formatMoney(amt)} (${d.tx_count} GD)">
            <div class="w-6 rounded-t-md bg-emerald-500/85 hover:bg-emerald-600 transition" style="height: ${hPct}%"></div>
            <span class="text-[9px] text-stone-400 font-mono mt-1">${escapeHtml(String(d.pay_date || '').slice(5))}</span>
          </div>
        `;
      }).join('');
    }
  }
}

async function loadPaymentsList(page = 1) {
  currentPaymentsPage = page;
  const tbody = document.getElementById('paymentsTableBody');
  if (tbody) tbody.innerHTML = `<tr><td colspan="8" class="text-center py-10 text-stone-400">Đang đối soát dữ liệu giao dịch & webhook...</td></tr>`;

  try {
    const q = buildPaymentQueryParams(page);
    const res = await fetch(`../api/admin/payments.php?${q.toString()}`);
    if (res.status === 401) { window.location.href = 'login.php'; return; }
    const json = await res.json();

    if (json.success) {
      // Cập nhật thẻ thống kê tài chính
      const s = json.summary || {};
      const elCollected = document.getElementById('payTotalCollected');
      const elPendingCod = document.getElementById('payPendingCod');
      const elTotalRefunded = document.getElementById('payTotalRefunded');
      const elCountPaid = document.getElementById('payCountPaid');
      const elPendingMeta = document.getElementById('payPendingMeta');
      const elReconcile = document.getElementById('payReconcileCount');
      const elFailedMeta = document.getElementById('payFailedExpiredMeta');
      const elTotalLabel = document.getElementById('payTotalRecordsLabel');

      if (elCollected) elCollected.textContent = formatMoney(s.total_collected);
      if (elPendingCod) elPendingCod.textContent = formatMoney(s.pending_cod);
      if (elTotalRefunded) elTotalRefunded.textContent = formatMoney(s.total_refunded);
      if (elCountPaid) elCountPaid.textContent = `${s.count_paid || 0} giao dịch đã thanh toán`;
      if (elPendingMeta) elPendingMeta.textContent = `${s.count_pending || 0} giao dịch đang chờ xử lý`;
      if (elReconcile) elReconcile.textContent = String(s.count_reconcile || 0);
      if (elFailedMeta) elFailedMeta.textContent = `Thất bại: ${s.count_failed || 0} • Hết hạn: ${s.count_expired || 0}`;

      renderGatewayHealthBanner(json.gateway_health);
      renderPaymentAnalytics(json.by_method, json.daily_revenue);

      const items = json.data?.items || [];
      currentPaymentsItems = items;
      const total = Number(json.data?.total || items.length);
      const limit = Number(json.data?.limit || 30);
      if (elTotalLabel) elTotalLabel.textContent = `Hiển thị ${items.length} / ${total} giao dịch`;

      renderPaymentsTable(items);
      renderPaymentsPagination(total, page, limit);
    } else {
      if (tbody) tbody.innerHTML = `<tr><td colspan="8" class="text-center py-8 text-rose-500">${escapeHtml(json.message)}</td></tr>`;
    }
  } catch (err) {
    if (tbody) tbody.innerHTML = `<tr><td colspan="8" class="text-center py-8 text-rose-500">Lỗi kết nối máy chủ thanh toán.</td></tr>`;
  }
}

function renderPaymentsPagination(total, page, limit) {
  const box = document.getElementById('paymentsPagination');
  if (!box) return;
  const totalPages = Math.max(1, Math.ceil(total / limit));
  box.innerHTML = `
    <span>Trang <strong class="text-stone-800">${page}</strong> / ${totalPages} (Tổng ${total} giao dịch)</span>
    <div class="flex items-center gap-1.5">
      <button type="button" ${page <= 1 ? 'disabled' : `onclick="loadPaymentsList(${page - 1})"`} class="px-3 py-1 rounded-lg border border-stone-200 ${page <= 1 ? 'opacity-40 cursor-not-allowed' : 'hover:bg-stone-100 text-stone-700 font-semibold'}">Trước</button>
      <button type="button" ${page >= totalPages ? 'disabled' : `onclick="loadPaymentsList(${page + 1})"`} class="px-3 py-1 rounded-lg border border-stone-200 ${page >= totalPages ? 'opacity-40 cursor-not-allowed' : 'hover:bg-stone-100 text-stone-700 font-semibold'}">Sau</button>
    </div>
  `;
}

function renderPaymentsTable(items) {
  const tbody = document.getElementById('paymentsTableBody');
  if (!tbody) return;

  if (items.length === 0) {
    tbody.innerHTML = `<tr><td colspan="8" class="text-center py-12 text-stone-400">Không có giao dịch nào phù hợp bộ lọc.</td></tr>`;
    return;
  }

  tbody.innerHTML = items.map(tx => {
    const pInfo = PAYMENT_METHOD_MAP[tx.payment_method] || { text: tx.payment_method, icon: 'ph-credit-card' };
    const stInfo = PAYMENT_STATUS_MAP[tx.status] || { text: tx.status, cls: 'bg-stone-100 text-stone-700' };
    const ordSt = STATUS_MAP[tx.order_status] || { text: tx.order_status, bg: 'bg-stone-100 text-stone-700' };
    const refunded = Number(tx.refunded_amount || 0);
    const amount = Number(tx.amount || tx.total_amount || 0);
    const refundableLeft = Math.max(0, amount - refunded);
    const needRecon = Number(tx.needs_reconciliation || 0) === 1;
    const isCod = tx.provider === 'cod';
    const isPaidLike = tx.status === 'paid' || tx.status === 'partially_refunded';

    return `
      <tr class="hover:bg-stone-50 transition ${needRecon ? 'bg-rose-50/40' : ''}">
        <td class="py-3 px-4 whitespace-nowrap">
          <div class="font-mono font-bold text-rose-600">#${escapeHtml(tx.order_code)}</div>
          <div class="font-mono text-[10px] text-stone-500">${escapeHtml(tx.payment_code)}</div>
          ${tx.transaction_reference ? `<div class="font-mono text-[10px] text-stone-400">Ref: ${escapeHtml(tx.transaction_reference)}</div>` : ''}
        </td>
        <td class="py-3 px-4">
          <div class="font-bold text-stone-900">${escapeHtml(tx.sender_name || tx.receiver_name)}</div>
          <div class="text-[11px] text-stone-400">${escapeHtml(tx.sender_phone || tx.receiver_phone)}</div>
        </td>
        <td class="py-3 px-4">
          <div class="flex items-center space-x-1.5 font-medium text-stone-800">
            <i class="ph ${pInfo.icon} text-rose-600 text-sm"></i>
            <span>${escapeHtml(pInfo.text)}</span>
          </div>
          <div class="text-[10px] text-stone-400">${escapeHtml(PROVIDER_LABEL_MAP[tx.provider] || tx.provider)}</div>
          ${tx.provider_transaction_id ? `<div class="font-mono text-[10px] text-emerald-700 font-semibold truncate max-w-[140px]" title="${escapeHtml(tx.provider_transaction_id)}">GD: ${escapeHtml(tx.provider_transaction_id)}</div>` : ''}
        </td>
        <td class="py-3 px-4 whitespace-nowrap">
          <div class="font-bold text-stone-900 font-mono text-sm">${formatMoney(amount)}</div>
          ${refunded > 0 ? `<div class="text-[10px] text-purple-700 font-semibold">Đã hoàn: -${formatMoney(refunded)}</div>` : ''}
        </td>
        <td class="py-3 px-4 whitespace-nowrap">
          <span class="px-2.5 py-1 rounded-full text-[11px] font-bold ${stInfo.cls}">${escapeHtml(stInfo.text)}</span>
          ${tx.paid_at ? `<div class="text-[10px] text-stone-400 font-mono mt-0.5">${escapeHtml(tx.paid_at)}</div>` : ''}
        </td>
        <td class="py-3 px-4">
          <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold ${ordSt.bg}">${escapeHtml(ordSt.text)}</span>
          ${needRecon ? `
            <div class="mt-1 px-2 py-0.5 rounded bg-rose-100 text-rose-800 text-[10px] font-bold inline-block" title="${escapeHtml(tx.reconciliation_note || 'Cần kiểm tra thủ công')}">
              ⚠ Cần đối soát${tx.reconciliation_note ? ': ' + escapeHtml(String(tx.reconciliation_note).slice(0, 42)) : ''}
            </div>
          ` : ''}
        </td>
        <td class="py-3 px-4 text-stone-400 font-mono text-[11px] whitespace-nowrap">
          ${escapeHtml(tx.created_at)}
        </td>
        <td class="py-3 px-4 text-right whitespace-nowrap space-x-1">
          <button type="button" onclick="openPaymentDetailModal(${tx.id})" class="px-2.5 py-1.5 bg-stone-100 hover:bg-stone-200 text-stone-700 rounded-lg font-semibold text-xs transition" title="Xem lịch sử giao dịch & webhook">
            Chi tiết
          </button>
          ${isCod && ['pending', 'processing', 'unpaid'].includes(tx.status) ? `
            <button type="button" onclick="openPaymentActionModal('confirm_cod', ${tx.order_id}, ${tx.id})" class="px-2.5 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg font-bold text-xs shadow-sm transition">
              Thu COD
            </button>
          ` : ''}
          ${!isCod && !isPaidLike && tx.status !== 'refunded' ? `
            <button type="button" onclick="openPaymentActionModal('manual_reconcile', ${tx.order_id}, ${tx.id})" class="px-2.5 py-1.5 bg-amber-600 hover:bg-amber-700 text-white rounded-lg font-bold text-xs shadow-sm transition">
              Đối Soát
            </button>
            <button type="button" onclick="queryProviderStatus(${tx.id})" class="px-2 py-1.5 bg-sky-50 hover:bg-sky-100 text-sky-700 border border-sky-200 rounded-lg font-semibold text-xs transition" title="Truy vấn trạng thái từ cổng">
              Query
            </button>
          ` : ''}
          ${isPaidLike && refundableLeft > 0 ? `
            <button type="button" onclick="openPaymentActionModal('refund', ${tx.order_id}, ${tx.id})" class="px-2.5 py-1.5 bg-purple-50 hover:bg-purple-100 text-purple-700 border border-purple-200 rounded-lg font-semibold text-xs transition">
              Hoàn Tiền
            </button>
          ` : ''}
        </td>
      </tr>
    `;
  }).join('');
}

async function openPaymentDetailModal(paymentId) {
  const modal = document.getElementById('paymentDetailModal');
  const titleEl = document.getElementById('payDetailTitle');
  const bodyEl = document.getElementById('payDetailBody');
  if (!modal || !bodyEl) return;

  modal.classList.remove('hidden');
  bodyEl.innerHTML = '<div class="py-10 text-center text-stone-400">Đang tải chi tiết giao dịch, log webhook và hoàn tiền...</div>';

  try {
    const res = await fetch(`../api/admin/payments.php?id=${paymentId}`);
    const json = await res.json();
    if (!json.success || !json.data) {
      bodyEl.innerHTML = `<div class="py-8 text-center text-rose-600 font-semibold">${escapeHtml(json.message || 'Không tìm thấy giao dịch.')}</div>`;
      return;
    }

    const { payment: p, transactions = [], webhooks = [], refunds = [] } = json.data;
    const stInfo = PAYMENT_STATUS_MAP[p.status] || { text: p.status, cls: 'bg-stone-100 text-stone-700' };
    if (titleEl) titleEl.textContent = `Giao dịch ${p.payment_code} (#${p.order_code})`;

    const txRows = transactions.length > 0 ? transactions.map(t => `
      <div class="p-2.5 rounded-xl bg-stone-50 border border-stone-200/80 space-y-1">
        <div class="flex items-center justify-between font-semibold">
          <span class="font-mono text-stone-800">${escapeHtml(t.transaction_type)} • ${escapeHtml(t.status)}</span>
          <span class="font-mono text-[10px] text-stone-400">${escapeHtml(t.created_at)}</span>
        </div>
        <div class="text-[11px] text-stone-600">Số tiền: <strong>${formatMoney(t.amount)}</strong>${t.provider_transaction_id ? ` • Mã cổng: <span class="font-mono">${escapeHtml(t.provider_transaction_id)}</span>` : ''}${t.response_message ? ` • ${escapeHtml(t.response_message)}` : ''}</div>
      </div>
    `).join('') : '<p class="text-stone-400 italic">Chưa có log lịch sử giao dịch.</p>';

    const whRows = webhooks.length > 0 ? webhooks.map(w => `
      <div class="p-2.5 rounded-xl bg-stone-50 border border-stone-200/80 space-y-1">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <span class="font-mono font-bold text-stone-800">${escapeHtml(w.provider)} • Event: ${escapeHtml(w.event_id || 'N/A')}</span>
          <span class="px-2 py-0.5 rounded-full text-[10px] font-bold ${w.processing_status === 'processed' ? 'bg-emerald-100 text-emerald-800' : (w.processing_status === 'failed' ? 'bg-rose-100 text-rose-800' : 'bg-amber-100 text-amber-800')}">
            Chữ ký: ${w.signature_valid ? 'Hợp lệ' : 'Không hợp lệ'} • ${escapeHtml(w.processing_status)}
          </span>
        </div>
        ${w.error_message ? `<div class="text-[11px] text-rose-600">${escapeHtml(w.error_message)}</div>` : ''}
        <pre class="text-[10px] font-mono bg-white border border-stone-200 rounded-lg p-2 overflow-x-auto max-h-28 text-stone-600">${escapeHtml(typeof w.payload === 'object' ? JSON.stringify(w.payload, null, 2) : String(w.payload || ''))}</pre>
      </div>
    `).join('') : '<p class="text-stone-400 italic">Chưa có Webhook nào được ghi nhận cho giao dịch này.</p>';

    const rfRows = refunds.length > 0 ? refunds.map(r => `
      <div class="p-2.5 rounded-xl bg-purple-50/70 border border-purple-200 flex items-center justify-between">
        <div>
          <span class="font-mono font-bold text-purple-800">${escapeHtml(r.refund_reference)}</span>
          <span class="px-1.5 py-0.5 ml-1 rounded text-[10px] font-bold ${r.status === 'completed' ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800'}">${escapeHtml(r.status)}</span>
          <span class="text-stone-700 ml-2">${escapeHtml(r.reason)}</span>
        </div>
        <div class="text-right font-mono font-bold text-purple-800">-${formatMoney(r.amount)}</div>
      </div>
    `).join('') : '<p class="text-stone-400 italic">Chưa có giao dịch hoàn tiền.</p>';

    bodyEl.innerHTML = `
      <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 p-4 rounded-2xl bg-stone-50 border border-stone-200">
        <div class="space-y-1">
          <div>Mã đơn: <strong class="font-mono text-rose-600">#${escapeHtml(p.order_code)}</strong> (${escapeHtml(p.order_status)})</div>
          <div>Khách hàng: <strong>${escapeHtml(p.sender_name)}</strong> (${escapeHtml(p.sender_phone)})</div>
          <div>Phương thức: <strong>${escapeHtml(p.payment_method)}</strong> / ${escapeHtml(p.provider)}</div>
          <div>Tham chiếu: <span class="font-mono font-semibold">${escapeHtml(p.transaction_reference)}</span></div>
        </div>
        <div class="space-y-1 sm:text-right">
          <div><span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold ${stInfo.cls}">${escapeHtml(stInfo.text)}</span></div>
          <div>Số tiền: <strong class="text-sm font-mono text-stone-900">${formatMoney(p.amount)}</strong></div>
          ${Number(p.refunded_amount || 0) > 0 ? `<div class="text-purple-700 font-semibold">Đã hoàn: ${formatMoney(p.refunded_amount)}</div>` : ''}
          <div>Mã GD cổng: <span class="font-mono font-semibold text-emerald-700">${escapeHtml(p.provider_transaction_id || 'Chưa có')}</span></div>
          <div>Thanh toán lúc: <span class="font-mono">${escapeHtml(p.paid_at || 'Chưa thanh toán')}</span></div>
        </div>
      </div>

      ${p.needs_reconciliation == 1 ? `
        <div class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 font-semibold">
          ⚠ Cảnh báo đối soát: ${escapeHtml(p.reconciliation_note || 'Giao dịch cần kiểm tra và xác nhận thủ công.')}
        </div>
      ` : ''}

      <div class="space-y-2">
        <h4 class="font-bold text-stone-800 uppercase text-[11px] tracking-wider">Lịch Sử Trạng Thái Giao Dịch (payment_transactions)</h4>
        ${txRows}
      </div>

      <div class="space-y-2">
        <h4 class="font-bold text-stone-800 uppercase text-[11px] tracking-wider">Nhật Ký Webhook Nhận Được (đã che khóa bí mật)</h4>
        ${whRows}
      </div>

      <div class="space-y-2">
        <h4 class="font-bold text-stone-800 uppercase text-[11px] tracking-wider">Lịch Sử Hoàn Tiền (refunds)</h4>
        ${rfRows}
      </div>
    `;
  } catch (err) {
    bodyEl.innerHTML = '<div class="py-8 text-center text-rose-600">Lỗi kết nối khi tải chi tiết giao dịch.</div>';
  }
}

function closePaymentDetailModal() {
  document.getElementById('paymentDetailModal')?.classList.add('hidden');
}

function openPaymentActionModal(actionType, orderId, paymentId) {
  const tx = currentPaymentsItems.find(x => Number(x.id) === Number(paymentId)) || {};
  const modal = document.getElementById('paymentActionModal');
  if (!modal) return;

  document.getElementById('payActionType').value = actionType;
  document.getElementById('payActionOrderId').value = String(orderId || tx.order_id || '');
  document.getElementById('payActionPaymentId').value = String(paymentId || tx.id || '');
  document.getElementById('payActionBankRef').value = tx.provider_transaction_id || '';
  document.getElementById('payActionNote').value = '';

  const bankGroup = document.getElementById('payActionBankRefGroup');
  const amtGroup = document.getElementById('payActionAmountGroup');
  const bankInput = document.getElementById('payActionBankRef');
  const amtInput = document.getElementById('payActionAmount');
  const titleEl = document.getElementById('payActionTitle');
  const subEl = document.getElementById('payActionSubtitle');

  bankGroup.classList.add('hidden');
  amtGroup.classList.add('hidden');
  bankInput.required = false;
  amtInput.required = false;

  if (actionType === 'confirm_cod') {
    titleEl.textContent = 'Xác Nhận Thu Tiền COD';
    subEl.textContent = `Đơn #${tx.order_code || orderId} • Số tiền: ${formatMoney(tx.amount || 0)}`;
    document.getElementById('payActionNote').value = 'Shipper đã thu đủ tiền mặt COD từ khách hàng';
  } else if (actionType === 'manual_reconcile') {
    titleEl.textContent = 'Đối Soát & Xác Nhận Thủ Công';
    subEl.textContent = `Đơn #${tx.order_code || orderId} • Khớp theo sao kê ngân hàng / cổng`;
    bankGroup.classList.remove('hidden');
    bankInput.required = true;
    document.getElementById('payActionNote').value = 'Đã kiểm tra sao kê ngân hàng khớp đúng số tiền';
  } else if (actionType === 'refund') {
    const maxRefund = Math.max(0, Number(tx.amount || 0) - Number(tx.refunded_amount || 0));
    titleEl.textContent = 'Hoàn Tiền Giao Dịch (Toàn Phần / Một Phần)';
    subEl.textContent = `Đơn #${tx.order_code || orderId} • Có thể hoàn tối đa: ${formatMoney(maxRefund)}`;
    amtGroup.classList.remove('hidden');
    amtInput.required = true;
    amtInput.max = String(maxRefund);
    amtInput.value = String(maxRefund);
    document.getElementById('payActionMaxRefundHint').textContent = `Tối đa còn lại: ${formatMoney(maxRefund)} (nhập nhỏ hơn để hoàn một phần).`;
    document.getElementById('payActionNote').value = 'Hoàn tiền theo yêu cầu khách hàng / hủy đơn';
  }

  modal.classList.remove('hidden');
}

function closePaymentActionModal() {
  document.getElementById('paymentActionModal')?.classList.add('hidden');
}

async function submitPaymentActionModal(e) {
  e.preventDefault();
  const actionType = document.getElementById('payActionType').value;
  const orderId = Number(document.getElementById('payActionOrderId').value || 0);
  const paymentId = Number(document.getElementById('payActionPaymentId').value || 0);
  const bankRef = document.getElementById('payActionBankRef').value.trim();
  const amount = document.getElementById('payActionAmount').value;
  const note = document.getElementById('payActionNote').value.trim();
  const btn = document.getElementById('payActionSubmitBtn');

  const payload = { action: actionType, orderId, paymentId, note };
  if (actionType === 'manual_reconcile') {
    if (!bankRef) {
      showAdminToast('Vui lòng nhập mã giao dịch / sao kê ngân hàng.', 'warning');
      return;
    }
    payload.bankRef = bankRef;
  }
  if (actionType === 'refund') {
    payload.amount = Number(amount || 0);
    payload.reason = note;
  }

  btn.disabled = true;
  btn.textContent = 'Đang xử lý...';
  try {
    const res = await fetch('../api/admin/payments.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload)
    });
    const json = await res.json();
    if (json.success) {
      closePaymentActionModal();
      showAdminToast(json.message || 'Thao tác thành công!', 'success');
      loadPaymentsList(currentPaymentsPage);
    } else {
      showAdminToast(json.message || 'Thao tác thất bại.', 'error');
    }
  } catch (err) {
    showAdminToast('Lỗi kết nối máy chủ thanh toán.', 'error');
  } finally {
    btn.disabled = false;
    btn.textContent = 'Xác Nhận';
  }
}

async function queryProviderStatus(paymentId) {
  try {
    const res = await fetch('../api/admin/payments.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ action: 'query_provider', paymentId })
    });
    const json = await res.json();
    showAdminToast(json.message || 'Đã truy vấn cổng thanh toán.', json.success ? 'success' : 'warning');
    loadPaymentsList(currentPaymentsPage);
  } catch (err) {
    showAdminToast('Lỗi khi truy vấn cổng thanh toán.', 'error');
  }
}

// ==========================================================================
// 4. PHÂN HỆ GIAO HÀNG & KIỂM ĐỊNH CHẤT LƯỢNG (QC)
// ==========================================================================
function switchDeliveryStage(stage) {
  deliveryStage = stage;
  ['btnStageAll', 'btnStageFlorist', 'btnStageQC', 'btnStageShipping'].forEach(id => {
    const btn = document.getElementById(id);
    if (btn) btn.className = 'px-3 py-1.5 rounded-xl font-semibold bg-stone-100 text-stone-600 hover:bg-stone-200';
  });

  const activeMap = {
    'all': 'btnStageAll',
    'florist': 'btnStageFlorist',
    'qc': 'btnStageQC',
    'shipping': 'btnStageShipping'
  };
  const activeBtn = document.getElementById(activeMap[stage]);
  if (activeBtn) activeBtn.className = 'px-3 py-1.5 rounded-xl font-bold bg-stone-900 text-white';

  loadDeliveryData();
}

async function loadDeliveryData() {
  const tbody = document.getElementById('deliveryTableBody');
  if (tbody) tbody.innerHTML = `<tr><td colspan="8" class="text-center py-10 text-stone-400">Đang tải lịch trình điều phối hoa...</td></tr>`;

  try {
    const res = await fetch(`../api/admin/delivery.php?stage=${deliveryStage}`);
    if (res.status === 401) { window.location.href = 'login.php'; return; }
    const json = await res.json();

    if (json.success) {
      currentDeliveryOrders = json.data.orders || [];
      availableStaffList = json.data.staff || [];
      renderDeliveryTable(currentDeliveryOrders);
    } else {
      if (tbody) tbody.innerHTML = `<tr><td colspan="8" class="text-center py-8 text-rose-500">${escapeHtml(json.message)}</td></tr>`;
    }
  } catch (err) {
    if (tbody) tbody.innerHTML = `<tr><td colspan="8" class="text-center py-8 text-rose-500">Lỗi kết nối điều phối.</td></tr>`;
  }
}

function renderDeliveryTable(orders) {
  const tbody = document.getElementById('deliveryTableBody');
  if (!tbody) return;

  if (orders.length === 0) {
    tbody.innerHTML = `<tr><td colspan="8" class="text-center py-12 text-stone-400">Không có đơn hàng nào trong phân đoạn này.</td></tr>`;
    return;
  }

  tbody.innerHTML = orders.map(o => {
    const hasQC = o.flower_freshness === 1 || o.flower_freshness === '1';

    return `
      <tr class="hover:bg-stone-50 transition">
        <td class="py-3 px-4 font-mono font-bold text-rose-600">
          #${escapeHtml(o.order_code)}
          <span class="block text-[10px] text-stone-400 font-normal uppercase">${escapeHtml(o.order_status)}</span>
        </td>
        <td class="py-3 px-4">
          <div class="font-bold text-stone-900">${escapeHtml(o.receiver_name)} (${escapeHtml(o.receiver_phone)})</div>
          <div class="text-[11px] text-stone-500 truncate max-w-xs" title="${escapeHtml(o.receiver_address)}">${escapeHtml(o.receiver_address)}</div>
        </td>
        <td class="py-3 px-4 font-mono text-[11px]">
          <span class="font-bold text-stone-800">${escapeHtml(o.delivery_date)}</span>
          <span class="block text-rose-600 font-semibold">${escapeHtml(o.delivery_time_slot)}</span>
        </td>
        <td class="py-3 px-4">
          <span class="font-medium text-stone-800">${escapeHtml(o.florist_name || 'Chưa phân công')}</span>
          <button onclick="promptAssignStaff(${o.id}, 'florist')" class="text-[10px] text-rose-600 block hover:underline">Đổi Florist</button>
        </td>
        <td class="py-3 px-4">
          <span class="font-medium text-stone-800">${escapeHtml(o.shipper_name || 'Chưa bàn giao')}</span>
          <button onclick="promptAssignStaff(${o.id}, 'shipper')" class="text-[10px] text-rose-600 block hover:underline">Gán Shipper</button>
        </td>
        <td class="py-3 px-4">
          ${hasQC ? `
            <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800 flex items-center space-x-1 w-max">
              <i class="ph ph-check-circle"></i>
              <span>Đạt chuẩn 5/5 QC</span>
            </span>
          ` : `
            <span class="px-2.5 py-0.5 rounded-full text-[10px] font-semibold bg-amber-100 text-amber-800 w-max block">
              Chờ cắm & kiểm tra
            </span>
          `}
        </td>
        <td class="py-3 px-4 text-center">
          ${o.photo_proof ? `
            <img src="${escapeHtml(o.photo_proof)}" onclick="openAdminLightbox('${escapeHtml(o.photo_proof)}')" class="w-10 h-10 rounded-lg object-cover border border-stone-300 mx-auto cursor-pointer hover:opacity-80 shadow-sm" />
          ` : `<span class="text-stone-300 text-[11px]">Chưa có</span>`}
        </td>
        <td class="py-3 px-4 text-right whitespace-nowrap space-x-1">
          <button onclick="openQCModal(${o.id})" class="px-3 py-1.5 bg-rose-600 hover:bg-rose-700 text-white rounded-lg font-bold text-xs shadow-sm transition">
            Kiểm Định QC
          </button>
          ${o.order_status === 'photo_ready' ? `
            <button onclick="handleStartDelivery(${o.id})" class="px-3 py-1.5 bg-purple-600 hover:bg-purple-700 text-white rounded-lg font-bold text-xs shadow-sm transition">
              Xuất Giao
            </button>
          ` : ''}
          ${o.order_status === 'delivering' ? `
            <button onclick="handleCompleteDelivery(${o.id})" class="px-3 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg font-bold text-xs shadow-sm transition">
              Hoàn Tất Giao
            </button>
          ` : ''}
        </td>
      </tr>
    `;
  }).join('');
}

function openQCModal(orderId) {
  const o = currentDeliveryOrders.find(x => x.id == orderId);
  if (!o) return;

  document.getElementById('qcOrderId').value = o.id;
  document.getElementById('qcOrderCodeDisplay').textContent = `Đơn: #${o.order_code} • Khách: ${o.receiver_name} (${o.delivery_time_slot})`;
  document.getElementById('qc_photo_url').value = o.photo_proof || '';
  document.getElementById('qc_notes').value = o.qc_notes || 'Hoa nở chuẩn đẹp 80%, cành lá tươi xanh.';

  document.getElementById('qcModal').classList.remove('hidden');
}

function closeQCModal() {
  document.getElementById('qcModal').classList.add('hidden');
}

async function handleQCSubmit(e) {
  e.preventDefault();
  const orderId = document.getElementById('qcOrderId').value;
  const photo_proof_url = document.getElementById('qc_photo_url').value.trim();
  const notes = document.getElementById('qc_notes').value.trim();
  const flower_freshness = document.getElementById('qc_fresh').checked;
  const color_accuracy = document.getElementById('qc_color').checked;
  const stem_count_matched = document.getElementById('qc_stems').checked;
  const wrapping_standard = document.getElementById('qc_wrap').checked;
  const card_message_verified = document.getElementById('qc_card').checked;

  try {
    const res = await fetch('../api/admin/delivery.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        action: 'submit_qc',
        orderId,
        photo_proof_url,
        notes,
        flower_freshness,
        color_accuracy,
        stem_count_matched,
        wrapping_standard,
        card_message_verified
      })
    });
    const json = await res.json();
    if (json.success) {
      alert(json.message);
      closeQCModal();
      loadDeliveryData();
    } else {
      alert('Lỗi: ' + json.message);
    }
  } catch (err) {
    alert('Lỗi kết nối kiểm định QC.');
  }
}

async function handleStartDelivery(orderId) {
  if (!confirm('Xác nhận bàn giao hoa cho Shipper bắt đầu giao đến khách hàng?')) return;
  try {
    const res = await fetch('../api/admin/delivery.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ action: 'start_delivery', orderId })
    });
    const json = await res.json();
    if (json.success) {
      alert(json.message);
      loadDeliveryData();
    } else {
      alert('Lỗi: ' + json.message);
    }
  } catch (err) {
    alert('Lỗi kết nối.');
  }
}

async function handleCompleteDelivery(orderId) {
  if (!confirm('Xác nhận Shipper đã giao hoa thành công đến tay người nhận?')) return;
  try {
    const res = await fetch('../api/admin/delivery.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ action: 'complete_delivery', orderId })
    });
    const json = await res.json();
    if (json.success) {
      alert(json.message);
      loadDeliveryData();
    } else {
      alert('Lỗi: ' + json.message);
    }
  } catch (err) {
    alert('Lỗi kết nối.');
  }
}

function promptAssignStaff(orderId, type) {
  const staffRole = type === 'florist' ? 'florist' : 'shipper';
  const roleTitle = type === 'florist' ? 'Nghệ nhân Florist' : 'Nhân viên Shipper';
  const options = availableStaffList
    .filter(s => s.role_name === staffRole || s.role_name === 'staff')
    .map(s => `${s.id}: ${s.full_name} (${s.phone})`)
    .join('\n');

  const chosen = prompt(`Nhập ID ${roleTitle} phụ trách đơn này:\nDanh sách sẵn sàng:\n${options}`);
  if (!chosen) return;

  const staffId = parseInt(chosen.trim(), 10);
  if (isNaN(staffId)) { alert('ID không hợp lệ'); return; }

  const payload = { action: 'assign_staff', orderId };
  if (type === 'florist') payload.floristId = staffId;
  else payload.shipperId = staffId;

  fetch('../api/admin/delivery.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(payload)
  }).then(r => r.json()).then(j => {
    if (j.success) {
      alert('Đã phân công thành công!');
      loadDeliveryData();
    } else {
      alert('Lỗi: ' + j.message);
    }
  });
}

// ==========================================================================
// 5. PHÂN HỆ SẢN PHẨM (Loại SP động, Thuộc tính, Biến thể, Ảnh & Combo)
// ==========================================================================
async function loadCategoryDropdown() {
  try {
    const res = await fetch('../api/admin/categories.php?all=1');
    const json = await res.json();
    if (json.success) {
      currentCategories = json.data || [];
      const filterSel = document.getElementById('productCategoryFilter');
      const modalSel = document.getElementById('prodCategoryId');

      if (filterSel) {
        const prev = filterSel.value;
        filterSel.innerHTML = `<option value="0">Tất cả danh mục</option>` +
          currentCategories.map(c => `<option value="${c.id}">${escapeHtml(c.name)}</option>`).join('');
        if (prev) filterSel.value = prev;
      }

      if (modalSel) {
        modalSel.innerHTML = currentCategories.map(c => `<option value="${c.id}">${escapeHtml(c.name)}</option>`).join('');
      }
    }
  } catch (e) {}
}

async function loadProductTypeDropdowns() {
  try {
    const res = await fetch('../api/admin/product_types.php');
    const json = await res.json();
    if (json.success) {
      currentProductTypes = json.data || [];
      const filterSel = document.getElementById('productTypeFilter');
      const modalSel = document.getElementById('prodProductTypeId');

      if (filterSel) {
        const prev = filterSel.value;
        filterSel.innerHTML = `<option value="0">Tất cả loại SP</option>` +
          currentProductTypes.map(t => `<option value="${t.id}">${escapeHtml(t.name)} (${t.active_product_count || 0})</option>`).join('');
        if (prev) filterSel.value = prev;
      }

      if (modalSel) {
        modalSel.innerHTML = currentProductTypes.map(t => `<option value="${t.id}">${escapeHtml(t.name)}</option>`).join('');
      }
    }
  } catch (e) {}
}

async function loadAdminProducts() {
  const cid = document.getElementById('productCategoryFilter')?.value || '0';
  const ptid = document.getElementById('productTypeFilter')?.value || '0';
  const status = document.getElementById('productStatusFilter')?.value || '';
  const stockStatus = document.getElementById('productStockFilter')?.value || '';
  const sort = document.getElementById('productSortFilter')?.value || 'id_desc';
  const search = document.getElementById('productSearchInput')?.value || '';
  const tbody = document.getElementById('productsTableBody');

  if (tbody) tbody.innerHTML = `<tr><td colspan="8" class="text-center py-10 text-stone-400">Đang tải sản phẩm...</td></tr>`;

  try {
    const q = new URLSearchParams({ category_id: cid, product_type_id: ptid, status, stock_status: stockStatus, sort, search, limit: 150 });
    const res = await fetch(`../api/admin/products.php?${q.toString()}`);
    if (res.status === 401) { window.location.href = 'login.php'; return; }
    const json = await res.json();

    if (json.success) {
      currentProducts = json.data.items || [];
      renderProductsTable(currentProducts);
    } else {
      if (tbody) tbody.innerHTML = `<tr><td colspan="8" class="text-center py-8 text-rose-500">${escapeHtml(json.message)}</td></tr>`;
    }
  } catch (err) {
    if (tbody) tbody.innerHTML = `<tr><td colspan="8" class="text-center py-8 text-rose-500">Lỗi kết nối sản phẩm.</td></tr>`;
  }
}

function renderProductsTable(products) {
  const tbody = document.getElementById('productsTableBody');
  if (!tbody) return;

  if (products.length === 0) {
    tbody.innerHTML = `<tr><td colspan="8" class="text-center py-12 text-stone-400">Không tìm thấy sản phẩm nào.</td></tr>`;
    return;
  }

  tbody.innerHTML = products.map(p => {
    const margin = Number(p.profit_margin) || 0;
    const marginColor = margin >= 35 ? 'text-emerald-600' : (margin >= 20 ? 'text-amber-600' : 'text-rose-600');
    const avail = p.available_stock !== undefined ? Number(p.available_stock) : Number(p.stock_quantity);
    const isLowStock = avail <= 5;
    const typeName = p.product_type_name || 'Chưa phân loại';
    const varCount = Number(p.variant_count || (p.variants ? p.variants.length : 0));
    const imgCount = Number(p.image_count || (p.images ? p.images.length : 1));
    const comboCount = Number(p.combo_count || (p.combo_items ? p.combo_items.length : 0));

    let priceHtml = formatMoney(p.price);
    if (varCount > 0 && p.price_min !== undefined && p.price_max !== undefined && p.price_min !== p.price_max) {
      priceHtml = `${formatMoney(p.price_min)} – ${formatMoney(p.price_max)}`;
    }

    return `
      <tr class="hover:bg-stone-50 transition">
        <td class="py-3 px-4">
          <div class="flex items-center space-x-3">
            <img src="${escapeHtml(p.thumbnail)}" onclick="openAdminLightbox('${escapeHtml(p.thumbnail)}')" alt="${escapeHtml(p.name)}" class="w-12 h-12 rounded-xl object-cover border border-stone-200 cursor-pointer shadow-sm" />
            <div>
              <h4 class="font-bold text-stone-900 text-xs">${escapeHtml(p.name)}</h4>
              <div class="flex flex-wrap items-center gap-1 mt-0.5">
                <span class="px-1.5 py-0.5 bg-rose-50 text-rose-700 border border-rose-200 rounded text-[10px] font-semibold">${escapeHtml(typeName)}</span>
                ${varCount > 0 ? `<span class="px-1.5 py-0.5 bg-purple-50 text-purple-700 border border-purple-200 rounded text-[10px] font-semibold">${varCount} biến thể</span>` : ''}
                ${comboCount > 0 ? `<span class="px-1.5 py-0.5 bg-amber-50 text-amber-700 border border-amber-200 rounded text-[10px] font-semibold">${comboCount} thành phần</span>` : ''}
                ${imgCount > 1 ? `<span class="px-1.5 py-0.5 bg-stone-100 text-stone-600 rounded text-[10px]">${imgCount} ảnh</span>` : ''}
              </div>
              ${p.short_description ? `<p class="text-[10px] text-stone-500 line-clamp-1 italic max-w-xs mt-0.5">${escapeHtml(p.short_description)}</p>` : ''}
            </div>
          </div>
        </td>
        <td class="py-3 px-4">
          <span class="font-mono font-semibold text-stone-700 block">${escapeHtml(p.sku)}</span>
          <span class="text-[11px] text-stone-500 font-medium">${escapeHtml(p.categoryName || 'Hoa Tươi')}</span>
        </td>
        <td class="py-3 px-4 font-bold text-stone-900 font-mono">
          ${priceHtml}
          ${p.sale_price && Number(p.sale_price) > Number(p.price) ? `<span class="block text-[10px] text-rose-600 line-through">${formatMoney(p.sale_price)}</span>` : ''}
        </td>
        <td class="py-3 px-4 font-mono text-stone-600">${formatMoney(p.cost_price)}</td>
        <td class="py-3 px-4 font-bold ${marginColor} font-mono">${margin}%</td>
        <td class="py-3 px-4">
          <span class="font-bold font-mono ${isLowStock ? 'text-rose-600' : 'text-stone-800'}">${avail}</span>
          ${Number(p.reserved_quantity || 0) > 0 ? `<span class="block text-[10px] text-amber-600">Giữ chỗ: ${p.reserved_quantity}</span>` : ''}
          ${isLowStock ? `<span class="block text-[10px] text-rose-500 font-semibold">${avail === 0 ? 'Hết hàng!' : 'Sắp hết!'}</span>` : ''}
        </td>
        <td class="py-3 px-4">
          <span class="px-2 py-0.5 rounded-full text-[10px] font-bold ${p.is_active == 1 ? 'bg-emerald-100 text-emerald-800' : 'bg-stone-100 text-stone-500'}">
            ${p.is_active == 1 ? 'Đang bán' : 'Tạm ẩn'}
          </span>
        </td>
        <td class="py-3 px-4 text-right whitespace-nowrap space-x-1">
          <button onclick="openProductDetailModal(${p.id})" class="p-1.5 bg-blue-50 hover:bg-blue-100 text-blue-700 rounded-lg transition" title="Xem chi tiết đầy đủ">
            <i class="ph ph-eye text-sm"></i>
          </button>
          <button onclick="openProductModal(${p.id})" class="p-1.5 bg-stone-100 hover:bg-stone-200 text-stone-700 rounded-lg transition" title="Chỉnh sửa sản phẩm">
            <i class="ph ph-pencil-simple text-sm"></i>
          </button>
          <button onclick="handleToggleProductActive(${p.id}, ${p.is_active})" class="p-1.5 ${p.is_active == 1 ? 'hover:bg-rose-50 text-rose-600' : 'hover:bg-emerald-50 text-emerald-600'} rounded-lg transition" title="${p.is_active == 1 ? 'Tạm ẩn' : 'Mở bán lại'}">
            <i class="ph ${p.is_active == 1 ? 'ph-eye-slash' : 'ph-check-circle'} text-sm"></i>
          </button>
          <button onclick="handleDeleteProduct(${p.id}, '${escapeHtml(p.name).replace(/'/g, "\\'")}')" class="p-1.5 hover:bg-rose-100 text-rose-500 rounded-lg transition" title="Lưu trữ / Xóa">
            <i class="ph ph-trash text-sm"></i>
          </button>
        </td>
      </tr>
    `;
  }).join('');
}

async function openProductModal(prodId = null) {
  const modal = document.getElementById('productModal');
  const title = document.getElementById('productModalTitle');
  showFormAlert('prodFormAlert', '');
  document.getElementById('prodTypeChangeWarning')?.classList.add('hidden');
  document.getElementById('prodConfirmTypeChange').checked = false;

  if (currentCategories.length === 0) await loadCategoryDropdown();
  if (currentProductTypes.length === 0) await loadProductTypeDropdowns();

  modalAttrValuesState = {};
  modalProductImages = [];
  modalProductVariants = [];
  modalProductComboItems = [];

  if (prodId) {
    title.textContent = 'Đang tải thông tin sản phẩm...';
    modal.classList.remove('hidden');
    try {
      const res = await fetch(`../api/admin/products.php?id=${prodId}`);
      const json = await res.json();
      if (!json.success || !json.data) {
        showFormAlert('prodFormAlert', json.message || 'Không tải được dữ liệu sản phẩm.');
        return;
      }
      const p = json.data;
      title.textContent = `Chỉnh Sửa Sản Phẩm: ${p.name}`;
      document.getElementById('prodEditId').value = p.id;
      document.getElementById('prodOriginalTypeId').value = p.product_type_id || '';
      document.getElementById('prodName').value = p.name || '';
      document.getElementById('prodSku').value = p.sku || '';
      document.getElementById('prodSlug').value = p.slug || '';
      document.getElementById('prodCategoryId').value = p.category_id || (currentCategories[0]?.id || 1);
      document.getElementById('prodProductTypeId').value = p.product_type_id || (currentProductTypes[0]?.id || 1);
      document.getElementById('prodUnit').value = p.unit || '';
      document.getElementById('prodTags').value = p.tags || '';
      document.getElementById('prodPrice').value = p.price ?? 0;
      document.getElementById('prodCostPrice').value = p.cost_price ?? 0;
      document.getElementById('prodSalePrice').value = p.sale_price || '';
      document.getElementById('prodStockQty').value = p.stock_quantity ?? 0;
      document.getElementById('prodReservedQty').value = p.reserved_quantity ?? 0;
      document.getElementById('prodPrepTime').value = p.prep_time || '';
      document.getElementById('prodShortDesc').value = p.short_description || '';
      document.getElementById('prodDeliveryCond').value = p.delivery_conditions || '';
      document.getElementById('prodMeaning').value = p.meaning || '';
      document.getElementById('prodCareGuide').value = p.care_guide || '';
      document.getElementById('prodReplacePolicy').value = p.replacement_policy || '';
      document.getElementById('prodInternalNote').value = p.internal_note || '';
      document.getElementById('prodIsActive').checked = p.is_active == 1;
      document.getElementById('prodIsFeatured').checked = p.is_featured == 1;

      if (p.attribute_map) {
        Object.entries(p.attribute_map).forEach(([code, item]) => {
          modalAttrValuesState[code] = item;
        });
      }
      modalProductImages = (p.images || []).map((img, i) => ({
        image_path: img.image_path,
        alt_text: img.alt_text || p.name || '',
        is_primary: Number(img.is_primary) === 1 ? 1 : 0,
        sort_order: i + 1
      }));
      modalProductVariants = (p.variants || []).map(v => ({ ...v }));
      modalProductComboItems = (p.combo_items || []).map(c => ({ ...c }));

      renderDynamicProductAttributes(parseInt(document.getElementById('prodProductTypeId').value, 10));
      renderProductImagesGallery();
      renderProductVariantsRows();
      toggleComboSectionByType(parseInt(document.getElementById('prodProductTypeId').value, 10));
      renderProductComboRows();
    } catch (e) {
      showFormAlert('prodFormAlert', 'Lỗi kết nối tải chi tiết sản phẩm.');
    }
  } else {
    title.textContent = 'Thêm Sản Phẩm Mới (Đa Loại & Đa Thuộc Tính)';
    document.getElementById('prodEditId').value = '';
    document.getElementById('prodOriginalTypeId').value = '';
    document.getElementById('prodName').value = '';
    document.getElementById('prodSku').value = 'FLW-' + Math.floor(1000 + Math.random() * 9000);
    document.getElementById('prodSlug').value = '';
    document.getElementById('prodUnit').value = '';
    document.getElementById('prodTags').value = '';
    document.getElementById('prodPrice').value = '';
    document.getElementById('prodCostPrice').value = '0';
    document.getElementById('prodSalePrice').value = '';
    document.getElementById('prodStockQty').value = '20';
    document.getElementById('prodReservedQty').value = '0';
    document.getElementById('prodPrepTime').value = '60 - 90 phút';
    document.getElementById('prodShortDesc').value = '';
    document.getElementById('prodDeliveryCond').value = '';
    document.getElementById('prodMeaning').value = '';
    document.getElementById('prodCareGuide').value = '';
    document.getElementById('prodReplacePolicy').value = '';
    document.getElementById('prodInternalNote').value = '';
    document.getElementById('prodIsActive').checked = true;
    document.getElementById('prodIsFeatured').checked = false;

    const defaultTypeId = parseInt(document.getElementById('prodProductTypeId').value || currentProductTypes[0]?.id || 1, 10);
    renderDynamicProductAttributes(defaultTypeId);
    renderProductImagesGallery();
    renderProductVariantsRows();
    toggleComboSectionByType(defaultTypeId);
    renderProductComboRows();
    modal.classList.remove('hidden');
  }
}

function closeProductModal() {
  document.getElementById('productModal').classList.add('hidden');
}

function snapshotCurrentDynamicInputs() {
  const container = document.getElementById('prodDynamicAttrsContainer');
  if (!container) return;
  container.querySelectorAll('[data-attr-code]').forEach(wrapper => {
    const code = wrapper.getAttribute('data-attr-code');
    const dtype = wrapper.getAttribute('data-attr-type');
    if (!code) return;
    if (dtype === 'multi_select') {
      const checked = Array.from(wrapper.querySelectorAll('input[type="checkbox"]:checked')).map(c => c.value);
      const customNote = wrapper.querySelector('[data-multi-custom]')?.value.trim() || '';
      modalAttrValuesState[code] = { value_json: checked, value_text: customNote || checked.join(', ') };
    } else if (dtype === 'dimension') {
      const h = wrapper.querySelector('[data-dim="height"]')?.value;
      const w = wrapper.querySelector('[data-dim="width"]')?.value;
      const l = wrapper.querySelector('[data-dim="length"]')?.value;
      const lbl = wrapper.querySelector('[data-dim="label"]')?.value.trim();
      modalAttrValuesState[code] = { value_json: { height: h, width: w, length: l, label: lbl }, value_text: lbl || '' };
    } else if (dtype === 'boolean') {
      const sel = wrapper.querySelector('select')?.value;
      if (sel !== '') modalAttrValuesState[code] = { value_number: Number(sel), value_text: sel === '1' ? 'Có' : 'Không' };
    } else {
      const input = wrapper.querySelector('input, select, textarea');
      if (input && input.value !== '') {
        modalAttrValuesState[code] = { value_text: input.value, value_number: input.value };
      }
    }
  });
}

async function handleAdminProductTypeChange(newTypeIdStr) {
  snapshotCurrentDynamicInputs();
  const newTypeId = parseInt(newTypeIdStr, 10);
  const prodId = document.getElementById('prodEditId').value;
  const origTypeId = parseInt(document.getElementById('prodOriginalTypeId').value || '0', 10);
  const warnBox = document.getElementById('prodTypeChangeWarning');
  const warnDetails = document.getElementById('prodTypeChangePreviewDetails');
  document.getElementById('prodConfirmTypeChange').checked = false;

  if (prodId && origTypeId > 0 && newTypeId !== origTypeId) {
    try {
      const res = await fetch(`../api/admin/products.php?preview_type_change=1&id=${prodId}&new_type_id=${newTypeId}`);
      const json = await res.json();
      if (json.success && json.data && json.data.has_existing_data) {
        const pv = json.data;
        let msg = `Giữ lại <strong>${pv.compatible_count}</strong> thuộc tính tương thích.`;
        if (pv.dropped_count > 0) {
          const dropNames = (pv.incompatible || []).map(x => `${escapeHtml(x.name)} (${escapeHtml(x.value || '')})`).join(', ');
          msg += `<br>Thuộc tính không áp dụng ở loại mới (${pv.dropped_count}): <span class="text-rose-700 font-semibold">${dropNames}</span>.`;
        }
        if ((pv.missing_required || []).length > 0) {
          msg += `<br>Trường bắt buộc cần bổ sung: <strong>${pv.missing_required.map(x => escapeHtml(x.name)).join(', ')}</strong>.`;
        }
        warnDetails.innerHTML = msg;
        warnBox.classList.remove('hidden');
      } else {
        warnBox.classList.add('hidden');
      }
    } catch (e) {}
  } else {
    warnBox?.classList.add('hidden');
  }

  renderDynamicProductAttributes(newTypeId);
  toggleComboSectionByType(newTypeId);
}

function toggleComboSectionByType(typeId) {
  const pt = currentProductTypes.find(t => t.id == typeId);
  const sec = document.getElementById('prodComboSection');
  if (sec) sec.classList.toggle('hidden', !pt || pt.code !== 'combo');
}

function renderDynamicProductAttributes(typeId) {
  const container = document.getElementById('prodDynamicAttrsContainer');
  const badge = document.getElementById('prodDynamicTypeBadge');
  if (!container) return;

  const pt = currentProductTypes.find(t => t.id == typeId);
  if (badge) badge.textContent = pt ? pt.name : '--';

  const schemas = pt ? (pt.attributes || []) : [];
  if (schemas.length === 0) {
    container.innerHTML = `<div class="col-span-full text-stone-400 py-3">Loại sản phẩm này chưa có thuộc tính động nào được gắn.</div>`;
    return;
  }

  container.innerHTML = schemas.map(sch => {
    const code = sch.code;
    const reqMark = sch.is_required == 1 ? '<span class="text-rose-600">*</span>' : '';
    const unitHint = sch.unit ? ` <span class="text-stone-400 font-normal">(${escapeHtml(sch.unit)})</span>` : '';
    const saved = modalAttrValuesState[code] || null;
    const savedText = saved?.value_text ?? sch.default_value ?? '';
    const savedNum = saved?.value_number ?? '';
    const savedJson = saved?.value_json ?? null;

    let fieldHtml = '';
    if (sch.data_type === 'select') {
      let currentVal = '';
      if (savedJson && typeof savedJson === 'object' && savedJson.value !== undefined) currentVal = savedJson.value;
      else if (typeof savedText === 'string') {
        const matchOpt = (sch.options || []).find(o => o.option_value === savedText || o.option_label === savedText);
        currentVal = matchOpt ? matchOpt.option_value : savedText;
      }
      fieldHtml = `<select class="w-full bg-stone-50 border border-stone-300 rounded-xl px-3 py-2 text-stone-800 focus:outline-none">
        <option value="">-- Chọn ${escapeHtml(sch.name)} --</option>
        ${(sch.options || []).map(o => `<option value="${escapeHtml(o.option_value)}" ${String(currentVal) === String(o.option_value) ? 'selected' : ''}>${escapeHtml(o.option_label)}</option>`).join('')}
      </select>`;
    } else if (sch.data_type === 'multi_select') {
      const selectedArr = Array.isArray(savedJson) ? savedJson : [];
      const customDisplay = (savedText && !selectedArr.every(v => savedText.includes(v))) ? savedText : '';
      fieldHtml = `
        <div class="bg-stone-50 border border-stone-200 rounded-xl p-2.5 space-y-2">
          <div class="grid grid-cols-2 sm:grid-cols-3 gap-1.5 max-h-32 overflow-y-auto">
            ${(sch.options || []).map(o => `
              <label class="flex items-center gap-1.5 text-[11px] text-stone-700 cursor-pointer">
                <input type="checkbox" value="${escapeHtml(o.option_value)}" ${selectedArr.includes(o.option_value) ? 'checked' : ''} class="rounded text-rose-600" />
                <span class="truncate">${escapeHtml(o.option_label)}</span>
              </label>
            `).join('')}
          </div>
          <input type="text" data-multi-custom="1" value="${escapeHtml(customDisplay)}" placeholder="Mô tả chi tiết hiển thị (VD: Hồng Đỏ Ecuador & Baby...)" class="w-full bg-white border border-stone-200 rounded-lg px-2.5 py-1.5 text-[11px]" />
        </div>`;
    } else if (sch.data_type === 'boolean') {
      const bVal = savedNum === 1 || savedNum === '1' || savedText === 'Có' ? '1' : (savedNum === 0 || savedNum === '0' || savedText === 'Không' ? '0' : '');
      fieldHtml = `<select class="w-full bg-stone-50 border border-stone-300 rounded-xl px-3 py-2 text-stone-800 focus:outline-none">
        <option value="">-- Chọn --</option>
        <option value="1" ${bVal === '1' ? 'selected' : ''}>Có</option>
        <option value="0" ${bVal === '0' ? 'selected' : ''}>Không</option>
      </select>`;
    } else if (sch.data_type === 'number' || sch.data_type === 'decimal') {
      const step = sch.data_type === 'decimal' ? '0.01' : '1';
      fieldHtml = `<input type="number" min="0" step="${step}" value="${escapeHtml(savedNum !== '' && savedNum !== null ? savedNum : '')}" placeholder="Nhập số${unitHint ? ' (' + escapeHtml(sch.unit) + ')' : ''}" class="w-full bg-stone-50 border border-stone-300 rounded-xl px-3 py-2 text-stone-800 focus:outline-none" />`;
    } else if (sch.data_type === 'dimension') {
      const dj = (savedJson && typeof savedJson === 'object') ? savedJson : {};
      fieldHtml = `
        <div class="grid grid-cols-3 gap-1.5 mb-1.5">
          <input type="number" step="0.1" min="0" data-dim="height" value="${escapeHtml(dj.height ?? '')}" placeholder="Cao (cm)" class="bg-stone-50 border border-stone-300 rounded-lg px-2 py-1.5 text-[11px]" />
          <input type="number" step="0.1" min="0" data-dim="width" value="${escapeHtml(dj.width ?? '')}" placeholder="Rộng (cm)" class="bg-stone-50 border border-stone-300 rounded-lg px-2 py-1.5 text-[11px]" />
          <input type="number" step="0.1" min="0" data-dim="length" value="${escapeHtml(dj.length ?? '')}" placeholder="Dài (cm)" class="bg-stone-50 border border-stone-300 rounded-lg px-2 py-1.5 text-[11px]" />
        </div>
        <input type="text" data-dim="label" value="${escapeHtml(dj.label || savedText || '')}" placeholder="Hiển thị: VD Cao 55cm x Rộng 40cm" class="w-full bg-stone-50 border border-stone-300 rounded-lg px-2.5 py-1.5 text-[11px]" />`;
    } else if (sch.data_type === 'textarea') {
      fieldHtml = `<textarea rows="2" class="w-full bg-stone-50 border border-stone-300 rounded-xl p-2 text-stone-800 focus:outline-none">${escapeHtml(savedText)}</textarea>`;
    } else if (sch.data_type === 'date') {
      fieldHtml = `<input type="date" value="${escapeHtml(savedText)}" class="w-full bg-stone-50 border border-stone-300 rounded-xl px-3 py-2 text-stone-800 focus:outline-none" />`;
    } else {
      fieldHtml = `<input type="text" value="${escapeHtml(savedText)}" placeholder="${escapeHtml(sch.description || '')}" class="w-full bg-stone-50 border border-stone-300 rounded-xl px-3 py-2 text-stone-800 focus:outline-none" />`;
    }

    const spanFull = (sch.data_type === 'multi_select' || sch.data_type === 'textarea') ? 'sm:col-span-2' : '';
    return `
      <div class="${spanFull}" data-attr-code="${escapeHtml(code)}" data-attr-type="${escapeHtml(sch.data_type)}" data-attr-req="${sch.is_required}">
        <label class="block font-semibold text-stone-700 mb-1">${escapeHtml(sch.name)} ${reqMark}${unitHint}</label>
        ${fieldHtml}
      </div>
    `;
  }).join('');
}

function collectDynamicAttributePayload() {
  const payload = {};
  const container = document.getElementById('prodDynamicAttrsContainer');
  if (!container) return payload;

  container.querySelectorAll('[data-attr-code]').forEach(wrapper => {
    const code = wrapper.getAttribute('data-attr-code');
    const dtype = wrapper.getAttribute('data-attr-type');
    if (dtype === 'multi_select') {
      const checked = Array.from(wrapper.querySelectorAll('input[type="checkbox"]:checked')).map(c => c.value);
      const customNote = wrapper.querySelector('[data-multi-custom]')?.value.trim() || '';
      if (checked.length > 0) {
        payload[code] = customNote ? { values: checked, display_text: customNote } : checked;
      }
    } else if (dtype === 'dimension') {
      const h = wrapper.querySelector('[data-dim="height"]')?.value;
      const w = wrapper.querySelector('[data-dim="width"]')?.value;
      const l = wrapper.querySelector('[data-dim="length"]')?.value;
      const lbl = wrapper.querySelector('[data-dim="label"]')?.value.trim();
      if (h || w || l || lbl) {
        payload[code] = { height: h || null, width: w || null, length: l || null, label: lbl || '' };
      }
    } else {
      const el = wrapper.querySelector('input, select, textarea');
      if (el && String(el.value).trim() !== '') {
        payload[code] = String(el.value).trim();
      }
    }
  });
  return payload;
}

// Quản lý thư viện nhiều hình ảnh
async function handleAdminUploadImages(fileInput) {
  const files = fileInput.files;
  if (!files || files.length === 0) return;

  const fd = new FormData();
  for (let i = 0; i < files.length; i++) {
    fd.append('images[]', files[i]);
  }
  fd.append('target', 'products');

  try {
    const res = await fetch('../api/admin/upload.php', { method: 'POST', body: fd });
    const json = await res.json();
    if (json.success && json.data?.paths) {
      json.data.paths.forEach(p => {
        modalProductImages.push({
          image_path: p,
          alt_text: document.getElementById('prodName')?.value.trim() || '',
          is_primary: modalProductImages.length === 0 ? 1 : 0,
          sort_order: modalProductImages.length + 1
        });
      });
      renderProductImagesGallery();
      showAdminToast(`Đã tải lên ${json.data.paths.length} ảnh!`);
    } else {
      showAdminToast(json.message || 'Lỗi tải ảnh lên.', 'error');
    }
  } catch (e) {
    showAdminToast('Không thể upload ảnh lúc này.', 'error');
  } finally {
    fileInput.value = '';
  }
}

function addProductImageUrlFromInput() {
  const input = document.getElementById('prodAddImageUrlInput');
  const url = input ? input.value.trim() : '';
  if (!url) return;
  modalProductImages.push({
    image_path: url,
    alt_text: document.getElementById('prodName')?.value.trim() || '',
    is_primary: modalProductImages.length === 0 ? 1 : 0,
    sort_order: modalProductImages.length + 1
  });
  input.value = '';
  renderProductImagesGallery();
}

function setPrimaryProductImage(idx) {
  modalProductImages = modalProductImages.map((img, i) => ({ ...img, is_primary: i === idx ? 1 : 0 }));
  renderProductImagesGallery();
}

function moveProductImage(idx, dir) {
  const next = idx + dir;
  if (next < 0 || next >= modalProductImages.length) return;
  const tmp = modalProductImages[idx];
  modalProductImages[idx] = modalProductImages[next];
  modalProductImages[next] = tmp;
  renderProductImagesGallery();
}

function removeProductImage(idx) {
  const wasPrim = modalProductImages[idx]?.is_primary === 1;
  modalProductImages.splice(idx, 1);
  if (wasPrim && modalProductImages.length > 0) modalProductImages[0].is_primary = 1;
  renderProductImagesGallery();
}

function renderProductImagesGallery() {
  const box = document.getElementById('prodImagesGalleryList');
  if (!box) return;
  if (modalProductImages.length === 0) {
    box.innerHTML = `<div class="col-span-full text-stone-400 italic py-2">Chưa có ảnh nào. Hãy tải ảnh từ máy hoặc dán URL ảnh phía trên.</div>`;
    return;
  }
  box.innerHTML = modalProductImages.map((img, idx) => `
    <div class="flex items-center gap-2.5 p-2 rounded-xl bg-white border ${img.is_primary == 1 ? 'border-rose-400 ring-1 ring-rose-300' : 'border-stone-200'}">
      <img src="${escapeHtml(img.image_path.startsWith('http') ? img.image_path : '../' + img.image_path)}" onerror="this.src='https://placehold.co/80x80?text=Err'" class="w-14 h-14 rounded-lg object-cover border border-stone-200 shrink-0" />
      <div class="flex-1 min-w-0 space-y-1">
        <div class="flex items-center gap-1.5">
          ${img.is_primary == 1
            ? `<span class="text-[10px] font-bold bg-rose-600 text-white px-2 py-0.5 rounded-full">Ảnh đại diện</span>`
            : `<button type="button" onclick="setPrimaryProductImage(${idx})" class="text-[10px] font-semibold bg-stone-100 hover:bg-rose-50 hover:text-rose-700 px-2 py-0.5 rounded-full">Đặt làm ảnh chính</button>`
          }
          <span class="text-[10px] text-stone-400 truncate">${escapeHtml(img.image_path)}</span>
        </div>
        <input type="text" value="${escapeHtml(img.alt_text || '')}" oninput="modalProductImages[${idx}].alt_text=this.value" placeholder="Mô tả ảnh (Alt text)" class="w-full text-[11px] bg-stone-50 border border-stone-200 rounded px-2 py-1" />
      </div>
      <div class="flex flex-col gap-1 shrink-0">
        <button type="button" onclick="moveProductImage(${idx}, -1)" class="p-1 bg-stone-100 hover:bg-stone-200 rounded text-[11px]" title="Lên"><i class="ph ph-arrow-up"></i></button>
        <button type="button" onclick="moveProductImage(${idx}, 1)" class="p-1 bg-stone-100 hover:bg-stone-200 rounded text-[11px]" title="Xuống"><i class="ph ph-arrow-down"></i></button>
        <button type="button" onclick="removeProductImage(${idx})" class="p-1 bg-rose-50 hover:bg-rose-100 text-rose-600 rounded text-[11px]" title="Xóa ảnh"><i class="ph ph-trash"></i></button>
      </div>
    </div>
  `).join('');
}

// Quản lý biến thể sản phẩm
function addProductVariantRow() {
  const baseSku = (document.getElementById('prodSku')?.value.trim() || 'SKU').toUpperCase();
  const idx = modalProductVariants.length + 1;
  modalProductVariants.push({
    id: null,
    variant_name: `Size ${idx === 1 ? 'S' : idx === 2 ? 'M' : 'L'}`,
    sku: `${baseSku}-V${idx}`,
    price: parseFloat(document.getElementById('prodPrice')?.value || 0) || 0,
    original_price: '',
    cost_price: parseFloat(document.getElementById('prodCostPrice')?.value || 0) || 0,
    stock_quantity: 10,
    status: 'active'
  });
  renderProductVariantsRows();
}

function removeProductVariantRow(idx) {
  modalProductVariants.splice(idx, 1);
  renderProductVariantsRows();
}

function renderProductVariantsRows() {
  const box = document.getElementById('prodVariantsContainer');
  if (!box) return;
  if (modalProductVariants.length === 0) {
    box.innerHTML = `<div class="text-stone-400 italic py-1">Chưa cấu hình biến thể (Sản phẩm bán theo 1 giá và 1 tồn kho chung).</div>`;
    return;
  }
  box.innerHTML = modalProductVariants.map((v, idx) => `
    <div class="grid grid-cols-12 gap-2 items-center p-2 bg-stone-50 border border-stone-200 rounded-xl">
      <div class="col-span-3">
        <label class="block text-[10px] text-stone-500">Tên biến thể *</label>
        <input type="text" value="${escapeHtml(v.variant_name || '')}" oninput="modalProductVariants[${idx}].variant_name=this.value" placeholder="Size M (20 cành)" class="w-full bg-white border border-stone-300 rounded-lg px-2 py-1 text-xs" />
      </div>
      <div class="col-span-2">
        <label class="block text-[10px] text-stone-500">SKU *</label>
        <input type="text" value="${escapeHtml(v.sku || '')}" oninput="modalProductVariants[${idx}].sku=this.value" class="w-full bg-white border border-stone-300 rounded-lg px-2 py-1 font-mono uppercase text-xs" />
      </div>
      <div class="col-span-2">
        <label class="block text-[10px] text-stone-500">Giá bán *</label>
        <input type="number" min="0" step="1000" value="${v.price ?? 0}" oninput="modalProductVariants[${idx}].price=this.value" class="w-full bg-white border border-stone-300 rounded-lg px-2 py-1 text-xs" />
      </div>
      <div class="col-span-2">
        <label class="block text-[10px] text-stone-500">Tồn kho *</label>
        <input type="number" min="0" value="${v.stock_quantity ?? 0}" oninput="modalProductVariants[${idx}].stock_quantity=this.value" class="w-full bg-white border border-stone-300 rounded-lg px-2 py-1 text-xs" />
      </div>
      <div class="col-span-2">
        <label class="block text-[10px] text-stone-500">Trạng thái</label>
        <select onchange="modalProductVariants[${idx}].status=this.value" class="w-full bg-white border border-stone-300 rounded-lg px-2 py-1 text-xs">
          <option value="active" ${v.status === 'active' ? 'selected' : ''}>Đang bán</option>
          <option value="inactive" ${v.status === 'inactive' ? 'selected' : ''}>Ngừng bán</option>
        </select>
      </div>
      <div class="col-span-1 text-right pt-3">
        <button type="button" onclick="removeProductVariantRow(${idx})" class="p-1.5 bg-rose-50 hover:bg-rose-100 text-rose-600 rounded-lg"><i class="ph ph-trash"></i></button>
      </div>
    </div>
  `).join('');
}

// Quản lý thành phần Combo
function addProductComboRow() {
  modalProductComboItems.push({ component_product_id: '', component_name: '', quantity: 1, unit: 'sản phẩm', notes: '' });
  renderProductComboRows();
}

function removeProductComboRow(idx) {
  modalProductComboItems.splice(idx, 1);
  renderProductComboRows();
}

function renderProductComboRows() {
  const box = document.getElementById('prodComboRowsContainer');
  if (!box) return;
  const selfId = parseInt(document.getElementById('prodEditId')?.value || '0', 10);
  const availProds = currentProducts.filter(p => p.id != selfId && p.is_active == 1);

  if (modalProductComboItems.length === 0) {
    box.innerHTML = `<div class="text-amber-700 italic text-[11px]">Chưa có thành phần nào trong combo. Nhấn "+ Thêm Thành Phần".</div>`;
    return;
  }

  box.innerHTML = modalProductComboItems.map((c, idx) => `
    <div class="grid grid-cols-12 gap-2 items-center p-2 bg-white border border-amber-200 rounded-xl">
      <div class="col-span-4">
        <label class="block text-[10px] text-stone-500">Liên kết SP trong kho (tùy chọn)</label>
        <select onchange="modalProductComboItems[${idx}].component_product_id=this.value; if(this.value){const sp=currentProducts.find(x=>x.id==this.value); if(sp) modalProductComboItems[${idx}].component_name=sp.name;}" class="w-full bg-stone-50 border border-stone-300 rounded-lg px-2 py-1 text-[11px]">
          <option value="">-- Thành phần mô tả riêng --</option>
          ${availProds.map(ap => `<option value="${ap.id}" ${String(c.component_product_id || '') === String(ap.id) ? 'selected' : ''}>${escapeHtml(ap.sku)} - ${escapeHtml(ap.name)}</option>`).join('')}
        </select>
      </div>
      <div class="col-span-3">
        <label class="block text-[10px] text-stone-500">Tên thành phần *</label>
        <input type="text" value="${escapeHtml(c.component_name || '')}" oninput="modalProductComboItems[${idx}].component_name=this.value" placeholder="Hoa hồng đỏ / 3kg trái cây..." class="w-full bg-stone-50 border border-stone-300 rounded-lg px-2 py-1 text-[11px]" />
      </div>
      <div class="col-span-2">
        <label class="block text-[10px] text-stone-500">Số lượng *</label>
        <input type="number" step="0.1" min="0.1" value="${c.quantity ?? 1}" oninput="modalProductComboItems[${idx}].quantity=this.value" class="w-full bg-stone-50 border border-stone-300 rounded-lg px-2 py-1 text-[11px]" />
      </div>
      <div class="col-span-2">
        <label class="block text-[10px] text-stone-500">Đơn vị</label>
        <input type="text" value="${escapeHtml(c.unit || '')}" oninput="modalProductComboItems[${idx}].unit=this.value" placeholder="cành / kg / hũ" class="w-full bg-stone-50 border border-stone-300 rounded-lg px-2 py-1 text-[11px]" />
      </div>
      <div class="col-span-1 text-right pt-3">
        <button type="button" onclick="removeProductComboRow(${idx})" class="p-1.5 bg-rose-50 hover:bg-rose-100 text-rose-600 rounded-lg"><i class="ph ph-trash"></i></button>
      </div>
    </div>
  `).join('');
}

async function handleProductSubmit(e) {
  e.preventDefault();
  showFormAlert('prodFormAlert', '');
  const id = document.getElementById('prodEditId').value;
  const isEdit = id !== '';
  const origTypeId = parseInt(document.getElementById('prodOriginalTypeId').value || '0', 10);
  const typeId = parseInt(document.getElementById('prodProductTypeId').value, 10);

  if (isEdit && origTypeId > 0 && typeId !== origTypeId) {
    const warnVisible = !document.getElementById('prodTypeChangeWarning').classList.contains('hidden');
    if (warnVisible && !document.getElementById('prodConfirmTypeChange').checked) {
      showFormAlert('prodFormAlert', 'Vui lòng tích xác nhận chuyển đổi loại sản phẩm trước khi lưu.');
      return;
    }
  }

  if (modalProductImages.length === 0) {
    showFormAlert('prodFormAlert', 'Sản phẩm phải có ít nhất 1 hình ảnh đại diện.');
    return;
  }

  const primaryImg = modalProductImages.find(x => x.is_primary == 1) || modalProductImages[0];
  const pt = currentProductTypes.find(t => t.id == typeId);

  const payload = {
    name: document.getElementById('prodName').value.trim(),
    sku: document.getElementById('prodSku').value.trim().toUpperCase(),
    slug: document.getElementById('prodSlug').value.trim(),
    category_id: parseInt(document.getElementById('prodCategoryId').value, 10),
    product_type_id: typeId,
    confirm_type_change: document.getElementById('prodConfirmTypeChange').checked ? 1 : 0,
    unit: document.getElementById('prodUnit').value.trim(),
    tags: document.getElementById('prodTags').value.trim(),
    price: parseFloat(document.getElementById('prodPrice').value),
    cost_price: parseFloat(document.getElementById('prodCostPrice').value || 0),
    sale_price: document.getElementById('prodSalePrice').value ? parseFloat(document.getElementById('prodSalePrice').value) : null,
    stock_quantity: parseInt(document.getElementById('prodStockQty').value, 10),
    reserved_quantity: parseInt(document.getElementById('prodReservedQty').value || 0, 10),
    prep_time: document.getElementById('prodPrepTime').value.trim(),
    short_description: document.getElementById('prodShortDesc').value.trim(),
    delivery_conditions: document.getElementById('prodDeliveryCond').value.trim(),
    meaning: document.getElementById('prodMeaning').value.trim(),
    care_guide: document.getElementById('prodCareGuide').value.trim(),
    replacement_policy: document.getElementById('prodReplacePolicy').value.trim(),
    internal_note: document.getElementById('prodInternalNote').value.trim(),
    thumbnail: primaryImg.image_path,
    images: modalProductImages,
    attributes: collectDynamicAttributePayload(),
    variants: modalProductVariants,
    combo_items: (pt && pt.code === 'combo') ? modalProductComboItems : [],
    is_active: document.getElementById('prodIsActive').checked ? 1 : 0,
    is_featured: document.getElementById('prodIsFeatured').checked ? 1 : 0,
  };

  const btn = document.getElementById('prodSaveBtn');
  btn.disabled = true;
  btn.textContent = 'Đang lưu...';

  try {
    const url = isEdit ? `../api/admin/products.php?id=${id}` : '../api/admin/products.php';
    const method = isEdit ? 'PUT' : 'POST';
    const res = await fetch(url, {
      method,
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload)
    });
    const json = await res.json();
    if (json.success) {
      showAdminToast(json.message);
      closeProductModal();
      loadAdminProducts();
      loadProductTypeDropdowns();
    } else {
      showFormAlert('prodFormAlert', json.message || 'Không thể lưu sản phẩm.');
    }
  } catch (err) {
    showFormAlert('prodFormAlert', 'Lỗi kết nối máy chủ.');
  } finally {
    btn.disabled = false;
    btn.textContent = 'Lưu Sản Phẩm';
  }
}

async function openProductDetailModal(id) {
  const modal = document.getElementById('productDetailModal');
  const title = document.getElementById('prodDetailTitle');
  const content = document.getElementById('prodDetailContent');
  content.innerHTML = `<div class="py-10 text-center text-stone-400">Đang tải chi tiết sản phẩm...</div>`;
  modal.classList.remove('hidden');

  try {
    const res = await fetch(`../api/admin/products.php?id=${id}`);
    const json = await res.json();
    if (!json.success || !json.data) {
      content.innerHTML = `<div class="text-rose-500 py-6 text-center">${escapeHtml(json.message || 'Lỗi tải dữ liệu.')}</div>`;
      return;
    }
    const p = json.data;
    title.textContent = `${p.name} (${p.sku})`;

    const attrsHtml = (p.visible_attributes || []).length > 0
      ? (p.visible_attributes || []).map(a => `
          <div class="p-2.5 bg-stone-50 rounded-xl border border-stone-200/70">
            <span class="text-[10px] uppercase font-bold text-stone-400 block">${escapeHtml(a.name)}</span>
            <strong class="text-stone-800 text-xs">${escapeHtml(a.value_text || (a.value_number !== null ? String(a.value_number) : '--'))}</strong>
          </div>`).join('')
      : `<div class="col-span-full text-stone-400 italic">Chưa nhập thuộc tính riêng.</div>`;

    const varsHtml = (p.variants || []).length > 0
      ? `<table class="w-full text-left border border-stone-200 rounded-xl overflow-hidden text-xs">
          <thead class="bg-stone-50 text-[10px] uppercase text-stone-400">
            <tr><th class="py-2 px-3">Biến thể</th><th class="py-2 px-3">SKU</th><th class="py-2 px-3">Giá bán</th><th class="py-2 px-3">Tồn kho</th><th class="py-2 px-3">Trạng thái</th></tr>
          </thead>
          <tbody class="divide-y divide-stone-100">
            ${p.variants.map(v => `<tr>
              <td class="py-2 px-3 font-semibold">${escapeHtml(v.variant_name)}</td>
              <td class="py-2 px-3 font-mono">${escapeHtml(v.sku)}</td>
              <td class="py-2 px-3 font-bold text-rose-600">${formatMoney(v.price)}</td>
              <td class="py-2 px-3">${v.stock_quantity}</td>
              <td class="py-2 px-3">${v.status === 'active' ? 'Đang bán' : 'Ngừng bán'}</td>
            </tr>`).join('')}
          </tbody>
        </table>`
      : `<p class="text-stone-400 italic">Sản phẩm không chia biến thể.</p>`;

    const comboHtml = (p.combo_items || []).length > 0
      ? `<div class="bg-amber-50 border border-amber-200 rounded-2xl p-3">
          <h5 class="font-bold text-amber-900 mb-2">Thành phần trong Combo</h5>
          <ul class="space-y-1 text-xs text-amber-900">
            ${p.combo_items.map(c => `<li>• <strong>${escapeHtml(c.linked_product_name || c.component_name)}</strong> — SL: <strong>${c.quantity} ${escapeHtml(c.unit || '')}</strong> ${c.notes ? `(${escapeHtml(c.notes)})` : ''}</li>`).join('')}
          </ul>
        </div>`
      : '';

    const imgsHtml = (p.images || []).map(img => `
      <div class="relative">
        <img src="${escapeHtml(img.image_path.startsWith('http') ? img.image_path : '../' + img.image_path)}" class="w-16 h-16 rounded-xl object-cover border ${img.is_primary == 1 ? 'border-rose-500 ring-2 ring-rose-300' : 'border-stone-200'}" />
        ${img.is_primary == 1 ? `<span class="absolute -top-1 -right-1 bg-rose-600 text-white text-[9px] px-1 rounded">Chính</span>` : ''}
      </div>`).join('');

    const logsHtml = (p.inventory_logs || []).length > 0
      ? (p.inventory_logs || []).slice(0, 6).map(l => `<div class="text-[11px] text-stone-600 flex justify-between border-b border-stone-100 py-1"><span>${escapeHtml(l.reason)} (${l.change_quantity > 0 ? '+' : ''}${l.change_quantity} → còn ${l.remaining_quantity}) ${l.note ? '• ' + escapeHtml(l.note) : ''}</span><span class="text-stone-400">${formatDateVN(l.created_at)}</span></div>`).join('')
      : `<p class="text-stone-400 italic">Chưa có biến động kho.</p>`;

    content.innerHTML = `
      <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
        <div class="space-y-2">
          <img src="${escapeHtml(p.thumbnail.startsWith('http') ? p.thumbnail : '../' + p.thumbnail)}" class="w-full aspect-square object-cover rounded-2xl border border-stone-200" />
          <div class="flex flex-wrap gap-2 pt-1">${imgsHtml}</div>
        </div>
        <div class="md:col-span-2 space-y-3">
          <div class="flex flex-wrap gap-2">
            <span class="px-2.5 py-1 rounded-full bg-rose-50 text-rose-700 font-bold">${escapeHtml(p.product_type_name || 'Chưa phân loại')}</span>
            <span class="px-2.5 py-1 rounded-full bg-stone-100 text-stone-700 font-semibold">${escapeHtml(p.categoryName || '')}</span>
            <span class="px-2.5 py-1 rounded-full ${p.is_active == 1 ? 'bg-emerald-100 text-emerald-800' : 'bg-stone-200 text-stone-600'} font-bold">${p.is_active == 1 ? 'Đang mở bán' : 'Đang ẩn'}</span>
          </div>
          <div class="grid grid-cols-3 gap-3 bg-stone-50 p-3 rounded-xl border border-stone-200">
            <div><span class="text-[10px] text-stone-400 block">Giá bán</span><strong class="text-rose-600 text-sm">${formatMoney(p.price)}</strong></div>
            <div><span class="text-[10px] text-stone-400 block">Giá vốn nội bộ</span><strong class="text-stone-800 text-sm">${formatMoney(p.cost_price)}</strong></div>
            <div><span class="text-[10px] text-stone-400 block">Tồn kho khả dụng</span><strong class="text-emerald-700 text-sm">${p.available_stock} (Đơn mua: ${p.order_count || 0})</strong></div>
          </div>
          ${p.short_description ? `<p class="text-stone-600 bg-stone-50 p-2.5 rounded-xl">${escapeHtml(p.short_description)}</p>` : ''}
          <div>
            <h5 class="font-bold text-stone-800 mb-1.5">Thuộc Tính Riêng Theo Loại</h5>
            <div class="grid grid-cols-2 sm:grid-cols-3 gap-2">${attrsHtml}</div>
          </div>
          ${comboHtml}
          <div>
            <h5 class="font-bold text-stone-800 mb-1.5">Biến Thể Sản Phẩm</h5>
            ${varsHtml}
          </div>
          ${p.internal_note ? `<div class="p-2.5 bg-amber-50 border border-amber-200 rounded-xl text-amber-900"><strong>Ghi chú nội bộ:</strong> ${escapeHtml(p.internal_note)}</div>` : ''}
          <div>
            <h5 class="font-bold text-stone-800 mb-1">Nhật Ký Kho Gần Đây</h5>
            ${logsHtml}
          </div>
        </div>
      </div>
      <div class="pt-3 border-t border-stone-100 flex justify-end gap-2">
        <button onclick="closeProductDetailModal(); openProductModal(${p.id});" class="px-4 py-2 bg-stone-900 text-white rounded-xl font-bold">Chỉnh Sửa</button>
      </div>
    `;
  } catch (e) {
    content.innerHTML = `<div class="text-rose-500 py-6 text-center">Lỗi kết nối.</div>`;
  }
}

function closeProductDetailModal() {
  document.getElementById('productDetailModal').classList.add('hidden');
}

async function handleToggleProductActive(id, currentActive) {
  const newActive = currentActive == 1 ? 0 : 1;
  try {
    const res = await fetch(`../api/admin/products.php?id=${id}`, {
      method: 'PUT',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ is_active: newActive })
    });
    const json = await res.json();
    if (json.success) {
      showAdminToast(newActive === 1 ? 'Đã mở bán lại sản phẩm.' : 'Đã tạm ẩn sản phẩm.');
      loadAdminProducts();
    }
  } catch (e) {}
}

async function handleDeleteProduct(id, name) {
  if (!confirm(`Bạn có chắc muốn lưu trữ hoặc xóa sản phẩm "${name}"?`)) return;
  try {
    const res = await fetch(`../api/admin/products.php?id=${id}`, { method: 'DELETE' });
    const json = await res.json();
    if (json.success) {
      showAdminToast(json.message);
      loadAdminProducts();
    } else {
      showAdminToast(json.message || 'Không thể xóa.', 'error');
    }
  } catch (err) {
    showAdminToast('Lỗi kết nối máy chủ.', 'error');
  }
}

// ==========================================================================
// 5B. PHÂN HỆ QUẢN LÝ LOẠI SẢN PHẨM & THUỘC TÍNH ĐỘNG
// ==========================================================================
function switchProductTypeSubTab(tab) {
  const isTypes = tab === 'types';
  document.getElementById('productTypesPanel').classList.toggle('hidden', !isTypes);
  document.getElementById('attributesPanel').classList.toggle('hidden', isTypes);
  document.getElementById('btnSubTabTypes').className = isTypes
    ? 'px-4 py-2 rounded-xl text-xs font-bold bg-rose-600 text-white shadow-sm flex items-center space-x-1.5'
    : 'px-4 py-2 rounded-xl text-xs font-bold bg-white text-stone-600 hover:text-stone-900 border border-stone-200 flex items-center space-x-1.5';
  document.getElementById('btnSubTabAttrs').className = !isTypes
    ? 'px-4 py-2 rounded-xl text-xs font-bold bg-rose-600 text-white shadow-sm flex items-center space-x-1.5'
    : 'px-4 py-2 rounded-xl text-xs font-bold bg-white text-stone-600 hover:text-stone-900 border border-stone-200 flex items-center space-x-1.5';
}

async function loadProductTypesAndAttributes() {
  try {
    const [resT, resA] = await Promise.all([
      fetch('../api/admin/product_types.php'),
      fetch('../api/admin/attributes.php')
    ]);
    const jsonT = await resT.json();
    const jsonA = await resA.json();
    if (jsonT.success) currentProductTypes = jsonT.data || [];
    if (jsonA.success) currentAllAttributes = jsonA.data || [];
    renderProductTypesTable();
    renderAttributesTable();
  } catch (e) {
    showAdminToast('Không thể tải dữ liệu loại sản phẩm & thuộc tính.', 'error');
  }
}

function renderProductTypesTable() {
  const tbody = document.getElementById('productTypesTableBody');
  if (!tbody) return;
  if (currentProductTypes.length === 0) {
    tbody.innerHTML = `<tr><td colspan="7" class="text-center py-8 text-stone-400">Chưa có loại sản phẩm nào.</td></tr>`;
    return;
  }
  tbody.innerHTML = currentProductTypes.map(t => {
    const chips = (t.attributes || []).slice(0, 6).map(a =>
      `<span class="inline-block px-1.5 py-0.5 bg-stone-100 text-stone-700 rounded text-[10px] mr-1 mb-1">${escapeHtml(a.name)}${a.is_required == 1 ? '<span class="text-rose-600">*</span>' : ''}</span>`
    ).join('') + ((t.attributes || []).length > 6 ? `<span class="text-[10px] text-stone-400">+${t.attributes.length - 6} khác</span>` : '');
    const isActive = t.status === 'active';
    return `
      <tr class="hover:bg-stone-50">
        <td class="py-3 px-4">
          <div class="flex items-center gap-2.5">
            <div class="w-8 h-8 rounded-xl bg-rose-50 text-rose-600 flex items-center justify-center"><i class="ph ${escapeHtml(t.icon || 'ph-flower-lotus')}"></i></div>
            <div><strong class="text-stone-900">${escapeHtml(t.name)}</strong><p class="text-[10px] text-stone-400 line-clamp-1">${escapeHtml(t.description || '')}</p></div>
          </div>
        </td>
        <td class="py-3 px-4 font-mono text-[11px] text-stone-600">${escapeHtml(t.code)}<span class="block text-stone-400">/${escapeHtml(t.slug)}</span></td>
        <td class="py-3 px-4 max-w-xs">${chips || '<span class="text-stone-400 italic">Chưa gán thuộc tính</span>'}</td>
        <td class="py-3 px-4 text-center font-bold text-stone-800">${t.total_product_count || 0}</td>
        <td class="py-3 px-4 font-mono">${t.sort_order}</td>
        <td class="py-3 px-4">
          <span class="px-2 py-0.5 rounded-full text-[10px] font-bold ${isActive ? 'bg-emerald-100 text-emerald-800' : 'bg-stone-200 text-stone-600'}">${isActive ? 'Hiển thị' : 'Đang ẩn'}</span>
        </td>
        <td class="py-3 px-4 text-right whitespace-nowrap space-x-1">
          <button onclick="openProductTypeModal(${t.id})" class="px-2.5 py-1 bg-stone-100 hover:bg-stone-200 text-stone-800 rounded-lg text-[11px] font-semibold">Sửa &amp; Thuộc tính</button>
          <button onclick="toggleProductTypeStatus(${t.id}, '${t.status}')" class="p-1.5 hover:bg-amber-50 text-amber-600 rounded-lg" title="${isActive ? 'Ẩn loại' : 'Hiện loại'}"><i class="ph ${isActive ? 'ph-eye-slash' : 'ph-eye'}"></i></button>
          <button onclick="deleteProductType(${t.id}, '${escapeHtml(t.name).replace(/'/g, "\\'")}', ${t.total_product_count || 0})" class="p-1.5 hover:bg-rose-100 text-rose-600 rounded-lg" title="Xóa an toàn"><i class="ph ph-trash"></i></button>
        </td>
      </tr>
    `;
  }).join('');
}

function openProductTypeModal(typeId = null) {
  showFormAlert('ptFormAlert', '');
  const t = typeId ? currentProductTypes.find(x => x.id == typeId) : null;
  document.getElementById('ptModalTitle').textContent = t ? `Cấu Hình Loại: ${t.name}` : 'Thêm Loại Sản Phẩm Mới';
  document.getElementById('ptEditId').value = t ? t.id : '';
  document.getElementById('ptName').value = t ? t.name : '';
  document.getElementById('ptCode').value = t ? t.code : '';
  document.getElementById('ptCode').readOnly = Boolean(t);
  document.getElementById('ptIcon').value = t ? (t.icon || 'ph-flower-lotus') : 'ph-flower-lotus';
  document.getElementById('ptSortOrder').value = t ? (t.sort_order ?? 1) : (currentProductTypes.length + 1);
  document.getElementById('ptStatus').value = t ? (t.status || 'active') : 'active';
  document.getElementById('ptDesc').value = t ? (t.description || '') : '';

  const assignedMap = {};
  if (t && Array.isArray(t.attributes)) {
    t.attributes.forEach(a => { assignedMap[a.id] = a; });
  }

  const listBox = document.getElementById('ptAttributesAssignList');
  listBox.innerHTML = currentAllAttributes.map(a => {
    const link = assignedMap[a.id] || null;
    return `
      <div class="flex flex-wrap items-center justify-between gap-2 py-1.5 px-2 hover:bg-white rounded-lg" data-pt-attr-id="${a.id}">
        <label class="flex items-center gap-2 cursor-pointer min-w-[180px]">
          <input type="checkbox" class="pt-attr-chk rounded text-rose-600" ${link ? 'checked' : ''} />
          <span class="font-semibold text-stone-800">${escapeHtml(a.name)}</span>
          <span class="text-[10px] font-mono text-stone-400">(${escapeHtml(a.data_type)})</span>
        </label>
        <div class="flex items-center gap-3 text-[11px]">
          <label class="flex items-center gap-1 cursor-pointer"><input type="checkbox" class="pt-attr-req rounded text-rose-600" ${link && link.is_required == 1 ? 'checked' : ''} /><span>Bắt buộc</span></label>
          <label class="flex items-center gap-1 cursor-pointer"><input type="checkbox" class="pt-attr-filt rounded text-rose-600" ${link ? (link.type_filterable == 1 ? 'checked' : '') : (a.is_filterable == 1 ? 'checked' : '')} /><span>Lọc Client</span></label>
          <label class="flex items-center gap-1 cursor-pointer"><input type="checkbox" class="pt-attr-vis rounded text-rose-600" ${!link || link.is_visible == 1 ? 'checked' : ''} /><span>Hiện SP</span></label>
          <input type="number" min="0" value="${link ? (link.sort_order ?? 1) : 99}" class="pt-attr-sort w-14 bg-white border border-stone-300 rounded px-1.5 py-0.5 text-center" title="Thứ tự" />
        </div>
      </div>
    `;
  }).join('');

  document.getElementById('productTypeModal').classList.remove('hidden');
}

function closeProductTypeModal() {
  document.getElementById('productTypeModal').classList.add('hidden');
}

async function handleProductTypeSubmit(e, confirmRemoveUsed = false) {
  if (e) e.preventDefault();
  const id = document.getElementById('ptEditId').value;
  const isEdit = id !== '';
  const attrs = [];
  document.querySelectorAll('#ptAttributesAssignList [data-pt-attr-id]').forEach(row => {
    if (row.querySelector('.pt-attr-chk')?.checked) {
      attrs.push({
        attribute_id: parseInt(row.getAttribute('data-pt-attr-id'), 10),
        is_required: row.querySelector('.pt-attr-req')?.checked ? 1 : 0,
        is_filterable: row.querySelector('.pt-attr-filt')?.checked ? 1 : 0,
        is_visible: row.querySelector('.pt-attr-vis')?.checked ? 1 : 0,
        sort_order: parseInt(row.querySelector('.pt-attr-sort')?.value || '99', 10),
      });
    }
  });
  attrs.sort((a, b) => a.sort_order - b.sort_order);

  const payload = {
    name: document.getElementById('ptName').value.trim(),
    code: document.getElementById('ptCode').value.trim(),
    icon: document.getElementById('ptIcon').value.trim(),
    sort_order: parseInt(document.getElementById('ptSortOrder').value || '0', 10),
    status: document.getElementById('ptStatus').value,
    description: document.getElementById('ptDesc').value.trim(),
    attributes: attrs,
    confirm_remove_used: confirmRemoveUsed ? 1 : 0
  };

  try {
    const res = await fetch(isEdit ? `../api/admin/product_types.php?id=${id}` : '../api/admin/product_types.php', {
      method: isEdit ? 'PUT' : 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload)
    });
    const json = await res.json();
    if (res.status === 409 && json.code === 'ATTRIBUTES_IN_USE') {
      if (confirm(json.message)) {
        return handleProductTypeSubmit(null, true);
      }
      return;
    }
    if (json.success) {
      showAdminToast(json.message);
      closeProductTypeModal();
      loadProductTypesAndAttributes();
    } else {
      showFormAlert('ptFormAlert', json.message || 'Lỗi lưu loại sản phẩm.');
    }
  } catch (err) {
    showFormAlert('ptFormAlert', 'Lỗi kết nối.');
  }
}

async function toggleProductTypeStatus(id, curStatus) {
  const newStatus = curStatus === 'active' ? 'hidden' : 'active';
  const res = await fetch(`../api/admin/product_types.php?id=${id}`, {
    method: 'PATCH',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ status: newStatus })
  });
  const json = await res.json();
  if (json.success) { showAdminToast(json.message); loadProductTypesAndAttributes(); }
}

async function deleteProductType(id, name, prodCount) {
  let url = `../api/admin/product_types.php?id=${id}`;
  if (prodCount > 0) {
    const others = currentProductTypes.filter(t => t.id != id).map(t => `${t.id}: ${t.name}`).join('\n');
    const targetId = prompt(`Loại "${name}" đang có ${prodCount} sản phẩm sử dụng.\nNhập ID loại sản phẩm muốn chuyển sản phẩm sang trước khi xóa:\n${others}`);
    if (!targetId) return;
    url += `&reassign_to_type_id=${encodeURIComponent(targetId.trim())}`;
  } else if (!confirm(`Xác nhận xóa loại sản phẩm "${name}"?`)) {
    return;
  }
  const res = await fetch(url, { method: 'DELETE' });
  const json = await res.json();
  if (json.success) { showAdminToast(json.message); loadProductTypesAndAttributes(); }
  else showAdminToast(json.message || 'Không thể xóa.', 'error');
}

function renderAttributesTable() {
  const tbody = document.getElementById('attributesTableBody');
  if (!tbody) return;
  const q = (document.getElementById('attrSearchInput')?.value || '').trim().toLowerCase();
  const list = currentAllAttributes.filter(a => !q || a.name.toLowerCase().includes(q) || a.code.toLowerCase().includes(q));
  if (list.length === 0) {
    tbody.innerHTML = `<tr><td colspan="7" class="text-center py-8 text-stone-400">Không tìm thấy thuộc tính.</td></tr>`;
    return;
  }
  tbody.innerHTML = list.map(a => {
    const typesHtml = (a.assigned_types || []).map(tl => `<span class="inline-block px-1.5 py-0.5 bg-rose-50 text-rose-700 rounded text-[10px] mr-1 mb-0.5">${escapeHtml(tl.type_name)}</span>`).join('');
    return `
      <tr class="hover:bg-stone-50">
        <td class="py-3 px-4"><strong class="text-stone-900 block">${escapeHtml(a.name)}</strong><span class="font-mono text-[10px] text-stone-400">${escapeHtml(a.code)}</span></td>
        <td class="py-3 px-4"><span class="px-2 py-0.5 rounded bg-stone-100 font-mono text-[11px]">${escapeHtml(a.data_type)}</span></td>
        <td class="py-3 px-4 text-[11px]">${a.unit ? `ĐV: <strong>${escapeHtml(a.unit)}</strong>` : ''} ${a.options?.length ? `<span class="text-stone-500">(${a.options.length} lựa chọn)</span>` : ''}</td>
        <td class="py-3 px-4">${a.is_filterable == 1 ? '<span class="text-emerald-700 font-bold">Có lọc</span>' : '<span class="text-stone-400">Không</span>'}</td>
        <td class="py-3 px-4 max-w-xs">${typesHtml || '<span class="text-stone-400 italic">Chưa gán</span>'}</td>
        <td class="py-3 px-4 text-center font-mono">${a.values_count || 0}</td>
        <td class="py-3 px-4 text-right whitespace-nowrap space-x-1">
          <button onclick="openAttributeModal(${a.id})" class="px-2.5 py-1 bg-stone-100 hover:bg-stone-200 rounded-lg text-[11px] font-semibold">Sửa</button>
          <button onclick="deleteAttribute(${a.id}, '${escapeHtml(a.name).replace(/'/g, "\\'")}', ${a.values_count || 0})" class="p-1.5 hover:bg-rose-100 text-rose-600 rounded-lg"><i class="ph ph-trash"></i></button>
        </td>
      </tr>
    `;
  }).join('');
}

function toggleAttrOptionsBlock() {
  const dt = document.getElementById('attrDataType')?.value;
  document.getElementById('attrOptionsBlock').classList.toggle('hidden', dt !== 'select' && dt !== 'multi_select');
}

function openAttributeModal(attrId = null) {
  showFormAlert('attrFormAlert', '');
  const a = attrId ? currentAllAttributes.find(x => x.id == attrId) : null;
  document.getElementById('attrModalTitle').textContent = a ? `Sửa Thuộc Tính: ${a.name}` : 'Thêm Thuộc Tính Động Mới';
  document.getElementById('attrEditId').value = a ? a.id : '';
  document.getElementById('attrName').value = a ? a.name : '';
  document.getElementById('attrCode').value = a ? a.code : '';
  document.getElementById('attrCode').readOnly = Boolean(a);
  document.getElementById('attrDataType').value = a ? a.data_type : 'text';
  document.getElementById('attrUnit').value = a ? (a.unit || '') : '';
  document.getElementById('attrDesc').value = a ? (a.description || '') : '';
  document.getElementById('attrIsFilterable').checked = a ? a.is_filterable == 1 : false;
  document.getElementById('attrIsActive').checked = a ? a.is_active == 1 : true;
  document.getElementById('attrOptionsText').value = (a && a.options) ? a.options.map(o => `${o.option_value} | ${o.option_label}`).join('\n') : '';
  toggleAttrOptionsBlock();
  document.getElementById('attributeModal').classList.remove('hidden');
}

function closeAttributeModal() {
  document.getElementById('attributeModal').classList.add('hidden');
}

async function handleAttributeSubmit(e) {
  e.preventDefault();
  const id = document.getElementById('attrEditId').value;
  const isEdit = id !== '';
  const dt = document.getElementById('attrDataType').value;
  const options = [];
  if (dt === 'select' || dt === 'multi_select') {
    const lines = document.getElementById('attrOptionsText').value.split('\n').map(s => s.trim()).filter(Boolean);
    lines.forEach((line, idx) => {
      if (line.includes('|')) {
        const [val, lbl] = line.split('|').map(x => x.trim());
        options.push({ option_value: val, option_label: lbl || val, sort_order: idx + 1 });
      } else {
        options.push({ option_label: line, sort_order: idx + 1 });
      }
    });
  }

  const payload = {
    name: document.getElementById('attrName').value.trim(),
    code: document.getElementById('attrCode').value.trim(),
    data_type: dt,
    unit: document.getElementById('attrUnit').value.trim(),
    description: document.getElementById('attrDesc').value.trim(),
    is_filterable: document.getElementById('attrIsFilterable').checked ? 1 : 0,
    is_active: document.getElementById('attrIsActive').checked ? 1 : 0,
    options
  };

  const res = await fetch(isEdit ? `../api/admin/attributes.php?id=${id}` : '../api/admin/attributes.php', {
    method: isEdit ? 'PUT' : 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(payload)
  });
  const json = await res.json();
  if (json.success) {
    showAdminToast(json.message);
    closeAttributeModal();
    loadProductTypesAndAttributes();
  } else {
    showFormAlert('attrFormAlert', json.message || 'Lỗi lưu thuộc tính.');
  }
}

async function deleteAttribute(id, name, valCnt) {
  let url = `../api/admin/attributes.php?id=${id}`;
  if (valCnt > 0) {
    if (!confirm(`Thuộc tính "${name}" đang có ${valCnt} dữ liệu sản phẩm. Bạn có chắc muốn xóa kèm toàn bộ giá trị này khỏi các sản phẩm không?`)) return;
    url += '&force_clear_values=1';
  } else if (!confirm(`Xác nhận xóa thuộc tính "${name}"?`)) {
    return;
  }
  const res = await fetch(url, { method: 'DELETE' });
  const json = await res.json();
  if (json.success) { showAdminToast(json.message); loadProductTypesAndAttributes(); }
  else showAdminToast(json.message || 'Không thể xóa.', 'error');
}

// ==========================================================================
// 6. PHÂN HỆ DANH MỤC (CRUD đầy đủ, Xem chi tiết, Ẩn/Hiện, Xóa an toàn)
// ==========================================================================
let currentCategoriesPage = 1;
let allCategoriesCache = [];

async function loadAdminCategories(page = 1) {
  currentCategoriesPage = page;
  const search = document.getElementById('catSearchInput')?.value.trim() || '';
  const status = document.getElementById('catStatusFilter')?.value || 'all';
  const sort = document.getElementById('catSortFilter')?.value || 'order_asc';
  const tbody = document.getElementById('categoriesTableBody');
  if (tbody) tbody.innerHTML = `<tr><td colspan="8" class="text-center py-10 text-stone-400">Đang tải danh mục sản phẩm...</td></tr>`;

  try {
    const q = new URLSearchParams({ search, status, sort, page, limit: 15 });
    const [res, allRes] = await Promise.all([
      fetch(`../api/admin/categories.php?${q.toString()}`),
      fetch('../api/admin/categories.php?all=1')
    ]);
    if (res.status === 401) { window.location.href = 'login.php'; return; }
    const json = await res.json();
    const allJson = await allRes.json().catch(() => ({ success: false }));
    if (allJson.success) {
      allCategoriesCache = allJson.data || [];
    }

    if (json.success) {
      currentCategories = json.data || [];
      if (json.stats) {
        const stTot = document.getElementById('catStatTotal');
        const stAct = document.getElementById('catStatActive');
        const stHid = document.getElementById('catStatHidden');
        if (stTot) stTot.textContent = json.stats.total ?? currentCategories.length;
        if (stAct) stAct.textContent = json.stats.active ?? 0;
        if (stHid) stHid.textContent = json.stats.hidden ?? 0;
      }
      renderCategoriesTable(currentCategories);
      renderCategoriesPagination(json.pagination);
    } else {
      if (tbody) tbody.innerHTML = `<tr><td colspan="8" class="text-center py-8 text-rose-500">${escapeHtml(json.message)}</td></tr>`;
    }
  } catch (err) {
    if (tbody) tbody.innerHTML = `<tr><td colspan="8" class="text-center py-8 text-rose-500">Lỗi kết nối danh mục.</td></tr>`;
  }
}

function renderCategoriesTable(categories) {
  const tbody = document.getElementById('categoriesTableBody');
  if (!tbody) return;

  if (categories.length === 0) {
    tbody.innerHTML = `<tr><td colspan="8" class="text-center py-12 text-stone-400">Không tìm thấy danh mục nào phù hợp.</td></tr>`;
    return;
  }

  tbody.innerHTML = categories.map(c => {
    const isVisible = c.status === 'active' && Number(c.is_active) === 1;
    const imgHtml = c.image
      ? `<img src="${escapeHtml(c.image)}" alt="${escapeHtml(c.name)}" onclick="openAdminLightbox('${escapeHtml(c.image)}')" class="w-11 h-11 rounded-xl object-cover border border-stone-200 cursor-pointer shadow-xs" />`
      : `<div class="w-11 h-11 rounded-xl bg-rose-50 text-rose-600 flex items-center justify-center text-lg border border-rose-100"><i class="ph ${escapeHtml(c.icon || 'ph-flower-lotus')}"></i></div>`;

    return `
      <tr class="hover:bg-stone-50 transition ${!isVisible ? 'opacity-75 bg-stone-50/40' : ''}">
        <td class="py-3 px-4">${imgHtml}</td>
        <td class="py-3 px-4 max-w-xs">
          <div class="flex items-center flex-wrap gap-1.5">
            <button onclick="openCategoryDetailModal(${c.id})" class="font-bold text-stone-900 hover:text-rose-600 transition text-left">${escapeHtml(c.name)}</button>
            ${c.badge ? `<span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800">${escapeHtml(c.badge)}</span>` : ''}
          </div>
          <div class="text-[11px] text-stone-400 font-mono truncate">${escapeHtml(c.slug)}</div>
          ${c.parent_name ? `<div class="text-[10px] text-purple-600 font-medium mt-0.5"><i class="ph ph-git-branch mr-0.5"></i>Thuộc: ${escapeHtml(c.parent_name)}</div>` : ''}
        </td>
        <td class="py-3 px-4 font-mono font-semibold text-stone-700">${escapeHtml(c.code || ('DM' + String(c.id).padStart(3, '0')))}</td>
        <td class="py-3 px-4">
          <button onclick="openCategoryDetailModal(${c.id})" class="font-bold font-mono text-stone-900 hover:text-rose-600 underline decoration-dotted">
            ${c.product_count || 0} sản phẩm
          </button>
          <span class="block text-[10px] text-stone-400">${c.active_product_count ?? c.product_count ?? 0} đang bán</span>
        </td>
        <td class="py-3 px-4 text-center font-mono text-stone-600 font-semibold">${c.display_order}</td>
        <td class="py-3 px-4">
          <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold ${isVisible ? 'bg-emerald-100 text-emerald-800' : 'bg-stone-200 text-stone-600'}">
            ${isVisible ? 'Hiển thị' : 'Đang ẩn'}
          </span>
        </td>
        <td class="py-3 px-4 text-[11px] font-mono text-stone-500 whitespace-nowrap">${escapeHtml(formatDateVN(c.created_at))}</td>
        <td class="py-3 px-4 text-right whitespace-nowrap space-x-1">
          <button onclick="openCategoryDetailModal(${c.id})" class="p-1.5 bg-stone-100 hover:bg-stone-200 text-stone-700 rounded-lg transition" title="Xem chi tiết">
            <i class="ph ph-eye text-sm"></i>
          </button>
          <button onclick="openCategoryModal(${c.id})" class="p-1.5 bg-stone-100 hover:bg-stone-200 text-stone-700 rounded-lg transition" title="Chỉnh sửa">
            <i class="ph ph-pencil-simple text-sm"></i>
          </button>
          <button onclick="handleToggleCategoryVisibility(${c.id}, '${isVisible ? 'active' : 'hidden'}')" class="p-1.5 ${isVisible ? 'bg-amber-50 hover:bg-amber-100 text-amber-700' : 'bg-emerald-50 hover:bg-emerald-100 text-emerald-700'} rounded-lg transition" title="${isVisible ? 'Ẩn danh mục khỏi Client' : 'Hiện lại danh mục'}">
            <i class="ph ${isVisible ? 'ph-eye-slash' : 'ph-eye'} text-sm"></i>
          </button>
          <button onclick="openCategoryDeleteModal(${c.id})" class="p-1.5 bg-rose-50 hover:bg-rose-100 text-rose-600 rounded-lg transition" title="Xóa danh mục">
            <i class="ph ph-trash text-sm"></i>
          </button>
        </td>
      </tr>
    `;
  }).join('');
}

function renderCategoriesPagination(pagination) {
  const wrap = document.getElementById('categoriesPagination');
  if (!wrap || !pagination) return;
  const { total, page, total_pages } = pagination;
  wrap.innerHTML = `
    <span>Hiển thị trang <strong>${page}</strong> / ${total_pages} (Tổng <strong>${total}</strong> danh mục)</span>
    <div class="flex items-center gap-1.5">
      <button ${page <= 1 ? 'disabled' : ''} onclick="loadAdminCategories(${page - 1})" class="px-3 py-1 rounded-lg border border-stone-200 bg-white hover:bg-stone-100 disabled:opacity-40">Trước</button>
      <button ${page >= total_pages ? 'disabled' : ''} onclick="loadAdminCategories(${page + 1})" class="px-3 py-1 rounded-lg border border-stone-200 bg-white hover:bg-stone-100 disabled:opacity-40">Sau</button>
    </div>
  `;
}

function populateCategoryParentSelect(excludeId = null, selectedParentId = null) {
  const sel = document.getElementById('catParentId');
  if (!sel) return;
  const list = (allCategoriesCache.length ? allCategoriesCache : currentCategories).filter(c => c.id != excludeId);
  sel.innerHTML = `<option value="">-- Danh mục gốc (Không có cha) --</option>` +
    list.map(c => `<option value="${c.id}" ${selectedParentId == c.id ? 'selected' : ''}>${escapeHtml(c.name)} (${escapeHtml(c.code || '')})</option>`).join('');
}

function onCategoryNameInput() {
  const slugInput = document.getElementById('catSlug');
  const nameVal = document.getElementById('catName')?.value || '';
  if (slugInput && slugInput.dataset.manual !== '1') {
    slugInput.value = slugifyVietnamese(nameVal);
  }
}

function previewCategoryImage(url) {
  const img = document.getElementById('catImagePreview');
  if (!img) return;
  if (url && url.trim()) {
    img.src = url.trim();
    img.classList.remove('hidden');
  } else {
    img.src = '';
    img.classList.add('hidden');
  }
}

function openCategoryModal(catId = null) {
  const modal = document.getElementById('categoryModal');
  const title = document.getElementById('catModalTitle');
  const slugEl = document.getElementById('catSlug');
  showFormAlert('catFormAlert', '');

  if (catId) {
    const c = (allCategoriesCache.find(x => x.id == catId) || currentCategories.find(x => x.id == catId));
    if (!c) return;
    title.textContent = `Chỉnh Sửa Danh Mục: ${c.name}`;
    document.getElementById('catEditId').value = c.id;
    document.getElementById('catName').value = c.name || '';
    document.getElementById('catCode').value = c.code || '';
    slugEl.value = c.slug || '';
    slugEl.dataset.manual = '1';
    populateCategoryParentSelect(c.id, c.parent_id);
    document.getElementById('catDisplayOrder').value = c.display_order ?? 0;
    document.getElementById('catStatus').value = (c.status === 'hidden' || Number(c.is_active) === 0) ? 'hidden' : 'active';
    document.getElementById('catIcon').value = c.icon || 'ph-flower-lotus';
    document.getElementById('catBadge').value = c.badge || '';
    document.getElementById('catImage').value = c.image || '';
    document.getElementById('catDescription').value = c.description || '';
    previewCategoryImage(c.image || '');
  } else {
    title.textContent = 'Thêm Danh Mục Mới';
    document.getElementById('catEditId').value = '';
    document.getElementById('catName').value = '';
    document.getElementById('catCode').value = '';
    slugEl.value = '';
    slugEl.dataset.manual = '0';
    populateCategoryParentSelect(null, null);
    document.getElementById('catDisplayOrder').value = '0';
    document.getElementById('catStatus').value = 'active';
    document.getElementById('catIcon').value = 'ph-flower-lotus';
    document.getElementById('catBadge').value = '';
    document.getElementById('catImage').value = '';
    document.getElementById('catDescription').value = '';
    previewCategoryImage('');
  }

  modal.classList.remove('hidden');
}

function closeCategoryModal() {
  document.getElementById('categoryModal').classList.add('hidden');
}

async function handleCategorySubmit(e) {
  e.preventDefault();
  const id = document.getElementById('catEditId').value;
  const isEdit = id !== '';
  const name = document.getElementById('catName').value.trim();
  const slug = document.getElementById('catSlug').value.trim();

  if (!name) {
    showFormAlert('catFormAlert', 'Vui lòng nhập Tên danh mục.');
    return;
  }
  if (!slug) {
    showFormAlert('catFormAlert', 'Slug đường dẫn SEO không được để trống.');
    return;
  }

  const payload = {
    name,
    code: document.getElementById('catCode').value.trim(),
    slug,
    parent_id: document.getElementById('catParentId').value ? parseInt(document.getElementById('catParentId').value, 10) : null,
    display_order: parseInt(document.getElementById('catDisplayOrder').value || '0', 10),
    status: document.getElementById('catStatus').value,
    icon: document.getElementById('catIcon').value.trim() || 'ph-flower-lotus',
    badge: document.getElementById('catBadge').value.trim(),
    image: document.getElementById('catImage').value.trim(),
    description: document.getElementById('catDescription').value.trim(),
  };

  const btn = document.getElementById('catSaveBtn');
  btn.disabled = true;
  btn.textContent = 'Đang lưu...';
  showFormAlert('catFormAlert', '');

  try {
    const url = isEdit ? `../api/admin/categories.php?id=${id}` : '../api/admin/categories.php';
    const method = isEdit ? 'PUT' : 'POST';
    const res = await fetch(url, {
      method,
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload)
    });
    const json = await res.json();
    if (json.success) {
      showAdminToast(json.message || 'Lưu danh mục thành công!', 'success');
      closeCategoryModal();
      loadAdminCategories(currentCategoriesPage);
      loadCategoryDropdown();
    } else {
      showFormAlert('catFormAlert', json.message || 'Không thể lưu danh mục.');
    }
  } catch (err) {
    showFormAlert('catFormAlert', 'Lỗi kết nối máy chủ khi lưu danh mục.');
  } finally {
    btn.disabled = false;
    btn.textContent = 'Lưu Danh Mục';
  }
}

async function openCategoryDetailModal(catId) {
  const modal = document.getElementById('categoryDetailModal');
  const body = document.getElementById('categoryDetailBody');
  const sub = document.getElementById('catDetailSubtitle');
  sub.textContent = 'Đang tải...';
  body.innerHTML = `<div class="py-10 text-center text-stone-400">Đang tải thông tin chi tiết danh mục...</div>`;
  modal.classList.remove('hidden');

  try {
    const res = await fetch(`../api/admin/categories.php?id=${catId}`);
    const json = await res.json();
    if (!json.success || !json.data) {
      body.innerHTML = `<div class="py-6 text-center text-rose-600">${escapeHtml(json.message || 'Không tìm thấy danh mục.')}</div>`;
      return;
    }

    const c = json.data;
    const isVisible = c.status === 'active' && Number(c.is_active) === 1;
    sub.textContent = `Mã: ${c.code || '--'} • Slug: ${c.slug}`;

    const prodsHtml = (c.products && c.products.length > 0)
      ? `<table class="w-full text-left text-xs">
          <thead class="bg-stone-50 text-[11px] text-stone-400 uppercase border-b border-stone-200">
            <tr>
              <th class="py-2 px-3">Sản Phẩm</th>
              <th class="py-2 px-3">SKU</th>
              <th class="py-2 px-3">Giá Bán</th>
              <th class="py-2 px-3 text-center">Tồn Kho</th>
              <th class="py-2 px-3">Trạng Thái</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-stone-100">
            ${c.products.map(p => `
              <tr>
                <td class="py-2 px-3 flex items-center gap-2">
                  <img src="${escapeHtml(p.thumbnail)}" class="w-8 h-8 rounded-lg object-cover border border-stone-200" />
                  <span class="font-semibold text-stone-800">${escapeHtml(p.name)}</span>
                </td>
                <td class="py-2 px-3 font-mono text-stone-600">${escapeHtml(p.sku)}</td>
                <td class="py-2 px-3 font-mono font-bold text-rose-600">${formatMoney(p.price)}</td>
                <td class="py-2 px-3 text-center font-mono">${p.stock_quantity}</td>
                <td class="py-2 px-3">
                  <span class="px-2 py-0.5 rounded-full text-[10px] font-bold ${Number(p.is_active) === 1 ? 'bg-emerald-100 text-emerald-700' : 'bg-stone-100 text-stone-500'}">
                    ${Number(p.is_active) === 1 ? 'Đang bán' : 'Tạm ẩn'}
                  </span>
                </td>
              </tr>
            `).join('')}
          </tbody>
        </table>`
      : `<div class="py-6 text-center text-stone-400 italic">Danh mục này chưa có sản phẩm nào.</div>`;

    body.innerHTML = `
      <div class="grid grid-cols-1 sm:grid-cols-4 gap-4 p-4 rounded-2xl bg-stone-50 border border-stone-200">
        <div class="sm:col-span-1">
          ${c.image
            ? `<img src="${escapeHtml(c.image)}" alt="${escapeHtml(c.name)}" class="w-full h-32 rounded-2xl object-cover border border-stone-200" />`
            : `<div class="w-full h-32 rounded-2xl bg-rose-50 text-rose-600 flex items-center justify-center text-3xl border border-rose-100"><i class="ph ${escapeHtml(c.icon || 'ph-flower-lotus')}"></i></div>`
          }
        </div>
        <div class="sm:col-span-3 space-y-2">
          <div class="flex items-center justify-between flex-wrap gap-2">
            <h4 class="text-base font-bold text-stone-900 font-serif-title">${escapeHtml(c.name)}</h4>
            <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold ${isVisible ? 'bg-emerald-100 text-emerald-800' : 'bg-stone-200 text-stone-600'}">
              ${isVisible ? 'Hiển thị trên web' : 'Đang ẩn'}
            </span>
          </div>
          <p class="text-stone-600 leading-relaxed">${escapeHtml(c.description || 'Chưa có mô tả cho danh mục này.')}</p>
          <div class="grid grid-cols-2 sm:grid-cols-3 gap-2 pt-1 text-[11px] text-stone-500">
            <div>Mã danh mục: <strong class="font-mono text-stone-800">${escapeHtml(c.code || '--')}</strong></div>
            <div>Slug: <strong class="font-mono text-stone-800">${escapeHtml(c.slug)}</strong></div>
            <div>Danh mục cha: <strong class="text-stone-800">${escapeHtml(c.parent_name || 'Danh mục gốc')}</strong></div>
            <div>Thứ tự hiển thị: <strong class="font-mono text-stone-800">${c.display_order}</strong></div>
            <div>Ngày tạo: <strong class="font-mono text-stone-800">${escapeHtml(formatDateVN(c.created_at))}</strong></div>
            <div>Cập nhật: <strong class="font-mono text-stone-800">${escapeHtml(formatDateVN(c.updated_at))}</strong></div>
          </div>
        </div>
      </div>

      ${c.children && c.children.length > 0 ? `
        <div class="p-3 rounded-2xl bg-purple-50/70 border border-purple-100">
          <span class="font-bold text-purple-900 block mb-1.5">Danh Mục Con (${c.children.length}):</span>
          <div class="flex flex-wrap gap-1.5">
            ${c.children.map(ch => `<span class="px-2.5 py-1 bg-white border border-purple-200 rounded-lg text-[11px] font-semibold text-purple-800">${escapeHtml(ch.name)}</span>`).join('')}
          </div>
        </div>
      ` : ''}

      <div class="border border-stone-200 rounded-2xl overflow-hidden">
        <div class="px-4 py-3 bg-stone-50 border-b border-stone-200 flex items-center justify-between">
          <span class="font-bold text-stone-800">Danh Sách Sản Phẩm Thuộc Danh Mục (${c.product_count} sản phẩm)</span>
        </div>
        <div class="max-h-72 overflow-y-auto">${prodsHtml}</div>
      </div>

      <div class="flex items-center justify-end gap-2 pt-2">
        <button onclick="closeCategoryDetailModal(); openCategoryModal(${c.id});" class="px-4 py-2 bg-stone-900 hover:bg-black text-white rounded-xl font-bold transition">Chỉnh Sửa Danh Mục</button>
      </div>
    `;
  } catch (err) {
    body.innerHTML = `<div class="py-6 text-center text-rose-600">Lỗi tải chi tiết danh mục.</div>`;
  }
}

function closeCategoryDetailModal() {
  document.getElementById('categoryDetailModal').classList.add('hidden');
}

async function handleToggleCategoryVisibility(id, currentStatus) {
  const newStatus = currentStatus === 'active' ? 'hidden' : 'active';
  const msg = newStatus === 'hidden'
    ? 'Ẩn danh mục này khỏi trang khách hàng? (Các sản phẩm liên kết vẫn giữ nguyên)'
    : 'Bật hiển thị lại danh mục này trên website?';
  if (!confirm(msg)) return;

  try {
    const res = await fetch(`../api/admin/categories.php?id=${id}`, {
      method: 'PATCH',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ status: newStatus })
    });
    const json = await res.json();
    if (json.success) {
      showAdminToast(json.message, 'success');
      loadAdminCategories(currentCategoriesPage);
      loadCategoryDropdown();
    } else {
      showAdminToast(json.message || 'Không thể đổi trạng thái danh mục.', 'error');
    }
  } catch (err) {
    showAdminToast('Lỗi kết nối máy chủ.', 'error');
  }
}

function openCategoryDeleteModal(catId) {
  const c = currentCategories.find(x => x.id == catId) || allCategoriesCache.find(x => x.id == catId);
  if (!c) return;
  const modal = document.getElementById('categoryDeleteModal');
  const title = document.getElementById('catDeleteTitle');
  const body = document.getElementById('catDeleteBody');

  title.textContent = `${c.name} (${c.code || '#' + c.id})`;
  const count = Number(c.product_count) || 0;
  const others = (allCategoriesCache.length ? allCategoriesCache : currentCategories).filter(x => x.id != c.id);

  if (count > 0) {
    body.innerHTML = `
      <div class="p-3.5 rounded-2xl bg-amber-50 border border-amber-200 text-amber-900 space-y-1.5">
        <div class="font-bold flex items-center gap-1.5"><i class="ph ph-warning-circle text-base text-amber-600"></i> Không thể xóa trực tiếp</div>
        <p>Danh mục <strong>"${escapeHtml(c.name)}"</strong> hiện đang có <strong>${count} sản phẩm</strong> liên kết. Hệ thống không cho phép xóa dây chuyền để bảo toàn dữ liệu sản phẩm và đơn hàng.</p>
      </div>

      ${others.length > 0 ? `
        <div class="space-y-2">
          <label class="block font-semibold text-stone-700">Chuyển ${count} sản phẩm sang danh mục khác trước khi xóa:</label>
          <select id="catDeleteReassignTarget" class="w-full bg-stone-50 border border-stone-300 rounded-xl px-3 py-2 text-stone-800 font-medium focus:outline-none">
            ${others.map(o => `<option value="${o.id}">${escapeHtml(o.name)} (${escapeHtml(o.code || '')})</option>`).join('')}
          </select>
        </div>
      ` : ''}

      <div class="flex flex-wrap items-center justify-end gap-2 pt-2 border-t border-stone-100">
        <button type="button" onclick="closeCategoryDeleteModal()" class="px-3.5 py-2 bg-stone-100 hover:bg-stone-200 text-stone-600 rounded-xl font-medium">Hủy</button>
        <button type="button" onclick="closeCategoryDeleteModal(); handleToggleCategoryVisibility(${c.id}, 'active');" class="px-3.5 py-2 bg-amber-500 hover:bg-amber-600 text-white rounded-xl font-bold">Ẩn Thay Vì Xóa</button>
        ${others.length > 0 ? `<button type="button" onclick="confirmCategoryDelete(${c.id}, true)" class="px-4 py-2 bg-rose-600 hover:bg-rose-700 text-white rounded-xl font-bold">Chuyển SP & Xóa</button>` : ''}
      </div>
    `;
  } else {
    body.innerHTML = `
      <p class="text-stone-600 leading-relaxed">
        Danh mục <strong>"${escapeHtml(c.name)}"</strong> hiện không có sản phẩm liên kết. Bạn có chắc chắn muốn xóa vĩnh viễn danh mục này?
      </p>
      <div class="flex items-center justify-end gap-2 pt-2 border-t border-stone-100">
        <button type="button" onclick="closeCategoryDeleteModal()" class="px-4 py-2 bg-stone-100 hover:bg-stone-200 text-stone-600 rounded-xl font-medium">Hủy</button>
        <button type="button" onclick="confirmCategoryDelete(${c.id}, false)" class="px-4 py-2 bg-rose-600 hover:bg-rose-700 text-white rounded-xl font-bold">Xác Nhận Xóa</button>
      </div>
    `;
  }

  modal.classList.remove('hidden');
}

function closeCategoryDeleteModal() {
  document.getElementById('categoryDeleteModal').classList.add('hidden');
}

async function confirmCategoryDelete(catId, withReassign) {
  let url = `../api/admin/categories.php?id=${catId}`;
  if (withReassign) {
    const targetId = document.getElementById('catDeleteReassignTarget')?.value;
    if (!targetId) {
      showAdminToast('Vui lòng chọn danh mục đích.', 'warning');
      return;
    }
    url += `&reassign_to_id=${encodeURIComponent(targetId)}`;
  }

  try {
    const res = await fetch(url, { method: 'DELETE' });
    const json = await res.json();
    if (json.success) {
      showAdminToast(json.message, 'success');
      closeCategoryDeleteModal();
      loadAdminCategories(currentCategoriesPage);
      loadCategoryDropdown();
    } else {
      showAdminToast(json.message || 'Không thể xóa danh mục.', 'error');
    }
  } catch (err) {
    showAdminToast('Lỗi kết nối khi xóa danh mục.', 'error');
  }
}

// ==========================================================================
// 7. PHÂN HỆ TỒN KHO & NGUYÊN VẬT LIỆU
// ==========================================================================
function switchInventorySubTab(tab) {
  const btnMat = document.getElementById('btnInvMaterials');
  const btnProd = document.getElementById('btnInvProducts');
  const wrapMat = document.getElementById('materialsWrap');
  const wrapProd = document.getElementById('productInventoryWrap');

  if (tab === 'materials') {
    btnMat.className = 'px-4 py-2 rounded-xl text-xs font-bold bg-rose-600 text-white shadow-sm flex items-center space-x-1.5';
    btnProd.className = 'px-4 py-2 rounded-xl text-xs font-bold bg-white text-stone-600 hover:text-stone-900 border border-stone-200 flex items-center space-x-1.5';
    wrapMat.classList.remove('hidden');
    wrapProd.classList.add('hidden');
    loadMaterialsList();
  } else {
    btnProd.className = 'px-4 py-2 rounded-xl text-xs font-bold bg-rose-600 text-white shadow-sm flex items-center space-x-1.5';
    btnMat.className = 'px-4 py-2 rounded-xl text-xs font-bold bg-white text-stone-600 hover:text-stone-900 border border-stone-200 flex items-center space-x-1.5';
    wrapMat.classList.add('hidden');
    wrapProd.classList.remove('hidden');
    loadProductInventory();
  }
}

async function loadMaterialsList() {
  const cat = document.getElementById('matCategoryFilter')?.value || 'all';
  const tbody = document.getElementById('materialsTableBody');

  if (tbody) tbody.innerHTML = `<tr><td colspan="9" class="text-center py-10 text-stone-400">Đang kiểm kê nguyên phụ liệu...</td></tr>`;

  try {
    const q = new URLSearchParams({ category: cat });
    const res = await fetch(`../api/admin/materials.php?${q.toString()}`);
    if (res.status === 401) { window.location.href = 'login.php'; return; }
    const json = await res.json();

    if (json.success) {
      currentMaterials = json.data || [];
      const s = json.summary || {};
      document.getElementById('matTotalItems').textContent = `${s.total_items || 0} mặt hàng`;
      document.getElementById('matLowStockCount').textContent = `${s.low_stock_count || 0} cảnh báo`;
      document.getElementById('matTotalValuation').textContent = formatMoney(s.total_valuation);

      renderMaterialsTable(currentMaterials);
    } else {
      if (tbody) tbody.innerHTML = `<tr><td colspan="9" class="text-center py-8 text-rose-500">${escapeHtml(json.message)}</td></tr>`;
    }
  } catch (err) {
    if (tbody) tbody.innerHTML = `<tr><td colspan="9" class="text-center py-8 text-rose-500">Lỗi kết nối nguyên vật liệu.</td></tr>`;
  }
}

function renderMaterialsTable(materials) {
  const tbody = document.getElementById('materialsTableBody');
  if (!tbody) return;

  if (materials.length === 0) {
    tbody.innerHTML = `<tr><td colspan="9" class="text-center py-12 text-stone-400">Chưa có nguyên vật liệu nào trong nhóm này.</td></tr>`;
    return;
  }

  tbody.innerHTML = materials.map(m => {
    const isLow = m.status === 'low_stock' || m.status === 'out_of_stock';
    return `
      <tr class="hover:bg-stone-50 transition">
        <td class="py-3 px-4 font-mono font-bold text-stone-700">${escapeHtml(m.sku)}</td>
        <td class="py-3 px-4 font-semibold text-stone-900">${escapeHtml(m.name)}</td>
        <td class="py-3 px-4 text-stone-600">${escapeHtml(m.category)}</td>
        <td class="py-3 px-4 font-medium text-stone-800">${escapeHtml(m.unit)}</td>
        <td class="py-3 px-4 font-mono font-bold ${isLow ? 'text-rose-600' : 'text-stone-900'}">
          ${m.stock_quantity}
          <span class="block text-[10px] text-stone-400 font-normal">Cảnh báo khi &le; ${m.min_stock_alert}</span>
        </td>
        <td class="py-3 px-4 font-mono text-stone-800">${formatMoney(m.cost_per_unit)}</td>
        <td class="py-3 px-4 text-stone-500">${escapeHtml(m.supplier || 'Nội địa')}</td>
        <td class="py-3 px-4">
          <span class="px-2 py-0.5 rounded-full text-[10px] font-bold ${m.status === 'in_stock' ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800'}">
            ${m.status === 'in_stock' ? 'Đủ hàng' : (m.status === 'low_stock' ? 'Sắp hết' : 'Hết hàng')}
          </span>
        </td>
        <td class="py-3 px-4 text-right whitespace-nowrap space-x-1">
          <button onclick="openMaterialAdjustModal(${m.id})" class="px-2.5 py-1.5 bg-stone-900 hover:bg-black text-white rounded-lg text-xs font-semibold shadow-sm transition">
            Điều Chỉnh
          </button>
        </td>
      </tr>
    `;
  }).join('');
}

function openMaterialModal() {
  document.getElementById('matModalTitle').textContent = 'Thêm Nguyên Vật Liệu Hoa Mới';
  document.getElementById('matEditId').value = '';
  document.getElementById('matName').value = '';
  document.getElementById('matSku').value = 'MAT-' + Math.floor(1000 + Math.random() * 9000);
  document.getElementById('matUnit').value = 'Cành';
  document.getElementById('matQty').value = '50';
  document.getElementById('matMinAlert').value = '10';
  document.getElementById('matCost').value = '15000';
  document.getElementById('matSupplier').value = '';
  document.getElementById('materialModal').classList.remove('hidden');
}

function closeMaterialModal() {
  document.getElementById('materialModal').classList.add('hidden');
}

async function handleMaterialSubmit(e) {
  e.preventDefault();
  const payload = {
    name: document.getElementById('matName').value.trim(),
    sku: document.getElementById('matSku').value.trim(),
    category: document.getElementById('matCategory').value,
    unit: document.getElementById('matUnit').value.trim(),
    stock_quantity: parseInt(document.getElementById('matQty').value, 10),
    min_stock_alert: parseInt(document.getElementById('matMinAlert').value, 10),
    cost_per_unit: parseFloat(document.getElementById('matCost').value),
    supplier: document.getElementById('matSupplier').value.trim(),
  };

  try {
    const res = await fetch('../api/admin/materials.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload)
    });
    const json = await res.json();
    if (json.success) {
      alert(json.message);
      closeMaterialModal();
      loadMaterialsList();
    } else {
      alert('Lỗi: ' + json.message);
    }
  } catch (err) {
    alert('Lỗi kết nối máy chủ.');
  }
}

function openMaterialAdjustModal(matId) {
  const m = currentMaterials.find(x => x.id == matId);
  if (!m) return;

  document.getElementById('matAdjustId').value = m.id;
  document.getElementById('matAdjustNameDisplay').textContent = `${m.name} (Tồn hiện tại: ${m.stock_quantity} ${m.unit})`;
  document.getElementById('matAdjustQty').value = '';
  document.getElementById('materialAdjustModal').classList.remove('hidden');
}

function closeMaterialAdjustModal() {
  document.getElementById('materialAdjustModal').classList.add('hidden');
}

async function handleMaterialAdjustSubmit(e) {
  e.preventDefault();
  const id = document.getElementById('matAdjustId').value;
  const adjust_quantity = parseInt(document.getElementById('matAdjustQty').value, 10);
  const reason = document.getElementById('matAdjustReason').value;

  if (isNaN(adjust_quantity) || adjust_quantity === 0) {
    alert('Vui lòng nhập số lượng điều chỉnh hợp lệ');
    return;
  }

  try {
    const res = await fetch(`../api/admin/materials.php?id=${id}`, {
      method: 'PUT',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ adjust_quantity, reason })
    });
    const json = await res.json();
    if (json.success) {
      alert(json.message);
      closeMaterialAdjustModal();
      loadMaterialsList();
    } else {
      alert('Lỗi: ' + json.message);
    }
  } catch (err) {
    alert('Lỗi kết nối máy chủ.');
  }
}

async function loadProductInventory() {
  const container = document.getElementById('prodInvTableContainer');
  if (!container) return;

  container.innerHTML = `<div class="text-center py-8 text-stone-400">Đang tải bảng tồn kho thành phẩm...</div>`;

  try {
    const res = await fetch('../api/admin/inventory.php');
    const json = await res.json();
    if (json.success) {
      const items = json.data.items || [];
      container.innerHTML = `
        <table class="w-full text-left text-xs text-stone-600">
          <thead class="bg-stone-50 text-[11px] text-stone-400 uppercase border-b border-stone-200">
            <tr>
              <th class="py-3 px-4">Ảnh Mẫu Hoa</th>
              <th class="py-3 px-4">Mã SKU</th>
              <th class="py-3 px-4">Danh Mục</th>
              <th class="py-3 px-4">Số Lượng Tồn</th>
              <th class="py-3 px-4">Giá Niêm Yết</th>
              <th class="py-3 px-4 text-right">Nhập / Xuất Kho</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-stone-100">
            ${items.map(p => `
              <tr class="hover:bg-stone-50">
                <td class="py-2.5 px-4">
                  <div class="flex items-center space-x-2">
                    <img src="${escapeHtml(p.thumbnail)}" class="w-10 h-10 rounded-lg object-cover border border-stone-200" />
                    <span class="font-bold text-stone-900">${escapeHtml(p.name)}</span>
                  </div>
                </td>
                <td class="py-2.5 px-4 font-mono font-semibold">${escapeHtml(p.sku)}</td>
                <td class="py-2.5 px-4">${escapeHtml(p.categoryName || 'Hoa')}</td>
                <td class="py-2.5 px-4 font-bold font-mono ${p.low_stock ? 'text-rose-600' : 'text-stone-800'}">
                  ${p.stock_quantity}
                  ${p.low_stock ? '<span class="block text-[10px] text-rose-500 font-semibold">Cần cắm thêm!</span>' : ''}
                </td>
                <td class="py-2.5 px-4 font-mono">${formatMoney(p.price)}</td>
                <td class="py-2.5 px-4 text-right">
                  <button onclick="promptAdjustProductStock(${p.id}, '${escapeHtml(p.name)}')" class="px-2.5 py-1 bg-stone-900 hover:bg-black text-white rounded-lg text-xs font-semibold shadow-sm transition">
                    Nhập/Xuất
                  </button>
                </td>
              </tr>
            `).join('')}
          </tbody>
        </table>
      `;
    }
  } catch (e) {
    container.innerHTML = `<div class="text-rose-500 py-4">Lỗi nạp tồn kho thành phẩm.</div>`;
  }
}

function promptAdjustProductStock(pid, name) {
  const qtyStr = prompt(`Nhập số lượng cắm thêm hoặc xuất hao hụt cho mẫu: ${name}\n(+ để nhập, - để xuất hỏng):`);
  if (!qtyStr) return;
  const quantity = parseInt(qtyStr.trim(), 10);
  if (isNaN(quantity) || quantity === 0) { alert('Số lượng không hợp lệ'); return; }

  const reason = quantity > 0 ? 'import' : 'damage';
  const note = prompt('Ghi chú lý do:') || 'Điều chỉnh từ trang quản trị';

  fetch('../api/admin/inventory.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ product_id: pid, quantity, reason, note })
  }).then(r => r.json()).then(j => {
    if (j.success) {
      alert('Đã cập nhật tồn kho thành phẩm thành công!');
      loadProductInventory();
    } else {
      alert('Lỗi: ' + j.message);
    }
  });
}

// ==========================================================================
// 8. PHÂN HỆ KHUYẾN MÃI & VOUCHER
// ==========================================================================
let currentPromotions = [];
let currentPromotionsPage = 1;
let promoScopeProductsCache = [];
let promoCodeCheckTimer = null;

const PROMO_STATUS_META = {
  draft:     { text: 'Nháp', cls: 'bg-stone-100 text-stone-600' },
  scheduled: { text: 'Đã lên lịch', cls: 'bg-blue-100 text-blue-800' },
  active:    { text: 'Đang diễn ra', cls: 'bg-emerald-100 text-emerald-800' },
  paused:    { text: 'Tạm dừng', cls: 'bg-amber-100 text-amber-800' },
  ended:     { text: 'Đã kết thúc', cls: 'bg-rose-100 text-rose-700' },
};

async function loadAdminVouchers() {
  return loadAdminPromotions(1);
}

async function loadAdminPromotions(page = 1) {
  currentPromotionsPage = page;
  const search = document.getElementById('promoSearchInput')?.value.trim() || '';
  const status = document.getElementById('promoStatusFilter')?.value || 'all';
  const discountType = document.getElementById('promoTypeFilter')?.value || 'all';
  const dateFrom = document.getElementById('promoDateFrom')?.value || '';
  const dateTo = document.getElementById('promoDateTo')?.value || '';
  const sort = document.getElementById('promoSortFilter')?.value || 'created_desc';

  const tbody = document.getElementById('vouchersTableBody');
  if (tbody) tbody.innerHTML = `<tr><td colspan="8" class="text-center py-10 text-stone-400">Đang tải danh sách khuyến mãi...</td></tr>`;

  try {
    const q = new URLSearchParams({ search, status, discount_type: discountType, date_from: dateFrom, date_to: dateTo, sort, page, limit: 15 });
    const res = await fetch(`../api/admin/promotions.php?${q.toString()}`);
    if (res.status === 401) { window.location.href = 'login.php'; return; }
    const json = await res.json();

    if (json.success && json.data) {
      currentPromotions = json.data.items || json.data.vouchers || [];
      const st = json.data.stats || {};
      const elAct = document.getElementById('promoStatActive');
      const elSch = document.getElementById('promoStatScheduled');
      const elUsed = document.getElementById('promoStatTotalUsed');
      const elSaved = document.getElementById('promoStatTotalSaved');
      if (elAct) elAct.textContent = st.active ?? 0;
      if (elSch) elSch.textContent = `${st.scheduled ?? 0} / ${st.paused ?? 0}`;
      if (elUsed) elUsed.textContent = `${st.total_used ?? 0} lượt`;
      if (elSaved) elSaved.textContent = formatMoney(st.total_saved ?? 0);

      renderPromotionsTable(currentPromotions);
      renderPromotionsPagination(json.data.pagination);
    } else {
      if (tbody) tbody.innerHTML = `<tr><td colspan="8" class="text-center py-8 text-rose-500">${escapeHtml(json.message || 'Lỗi tải dữ liệu')}</td></tr>`;
    }
  } catch (err) {
    if (tbody) tbody.innerHTML = `<tr><td colspan="8" class="text-center py-8 text-rose-500">Lỗi kết nối API khuyến mãi.</td></tr>`;
  }
}

function resetPromoFilters() {
  if (document.getElementById('promoSearchInput')) document.getElementById('promoSearchInput').value = '';
  if (document.getElementById('promoStatusFilter')) document.getElementById('promoStatusFilter').value = 'all';
  if (document.getElementById('promoTypeFilter')) document.getElementById('promoTypeFilter').value = 'all';
  if (document.getElementById('promoDateFrom')) document.getElementById('promoDateFrom').value = '';
  if (document.getElementById('promoDateTo')) document.getElementById('promoDateTo').value = '';
  if (document.getElementById('promoSortFilter')) document.getElementById('promoSortFilter').value = 'created_desc';
  loadAdminPromotions(1);
}

function renderPromotionsTable(items) {
  const tbody = document.getElementById('vouchersTableBody');
  if (!tbody) return;

  if (!items || items.length === 0) {
    tbody.innerHTML = `<tr><td colspan="8" class="text-center py-12 text-stone-400">Không có chương trình khuyến mãi nào phù hợp.</td></tr>`;
    return;
  }

  tbody.innerHTML = items.map(v => {
    const isPct = v.discount_type === 'percentage';
    const typeLabel = isPct
      ? '<span class="px-2 py-0.5 rounded bg-purple-50 text-purple-700 font-semibold text-[10px]">Phần trăm (%)</span>'
      : '<span class="px-2 py-0.5 rounded bg-sky-50 text-sky-700 font-semibold text-[10px]">Tiền cố định (VNĐ)</span>';

    const valueStr = isPct ? `${Number(v.discount_value)}%` : formatMoney(v.discount_value);
    const maxCap = v.max_discount_per_order || v.max_discount_amount;
    const scopeMap = { all: 'Toàn bộ SP', category: `${v.scope_cat_count || 0} danh mục`, product: `${v.scope_prod_count || 0} sản phẩm` };
    const custMap = { all: '', new_customer: '• Khách mới', vip: '• VIP' };
    const stMeta = PROMO_STATUS_META[v.status] || PROMO_STATUS_META.paused;

    const totalLim = Number(v.usage_limit) || 0;
    const used = Number(v.used_count) || 0;
    const remStr = totalLim > 0 ? `${Math.max(0, totalLim - used)}` : '∞';
    const limStr = totalLim > 0 ? totalLim : '∞';

    return `
      <tr class="hover:bg-stone-50 transition">
        <td class="py-3 px-4 max-w-[220px]">
          <button onclick="openPromotionDetailModal(${v.id})" class="font-bold text-stone-900 hover:text-rose-600 text-left block truncate w-full">${escapeHtml(v.program_name || v.campaign_name || v.code)}</button>
          <span class="text-[10px] text-stone-400 block">${scopeMap[v.scope_type] || 'Toàn bộ SP'} ${custMap[v.customer_scope] || ''}</span>
        </td>
        <td class="py-3 px-4">
          <span class="font-mono font-bold text-rose-600 bg-rose-50 px-2 py-0.5 rounded-lg border border-rose-100">${escapeHtml(v.code)}</span>
          ${v.batch_code ? `<span class="block text-[10px] text-stone-400 mt-0.5">Mã nhóm</span>` : ''}
        </td>
        <td class="py-3 px-4">${typeLabel}</td>
        <td class="py-3 px-4">
          <span class="font-bold text-stone-900 font-mono">${valueStr}</span>
          ${maxCap ? `<span class="block text-[10px] text-stone-500">Tối đa: ${formatMoney(maxCap)}</span>` : ''}
          <span class="block text-[10px] text-stone-400">Đơn tối thiểu: ${formatMoney(v.min_order_value)}</span>
        </td>
        <td class="py-3 px-4 font-mono text-[11px] text-stone-600 whitespace-nowrap">
          <div>${escapeHtml(formatDateVN(v.start_at))}</div>
          <div class="text-stone-400">&rarr; ${escapeHtml(formatDateVN(v.end_at))}</div>
        </td>
        <td class="py-3 px-4 font-mono text-[11px] whitespace-nowrap">
          <span>Tổng: <strong>${limStr}</strong></span> •
          <span class="text-rose-600">Dùng: <strong>${used}</strong></span> •
          <span class="text-emerald-700">Còn: <strong>${remStr}</strong></span>
          <span class="block text-[10px] text-stone-400">${v.per_user_limit > 0 ? `Tối đa ${v.per_user_limit} lượt/khách` : 'Không giới hạn/khách'}</span>
        </td>
        <td class="py-3 px-4">
          <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold ${stMeta.cls}">${stMeta.text}</span>
        </td>
        <td class="py-3 px-4 text-right whitespace-nowrap space-x-1">
          <button onclick="openPromotionDetailModal(${v.id})" class="p-1.5 bg-stone-100 hover:bg-stone-200 text-stone-700 rounded-lg transition" title="Xem chi tiết & lịch sử"><i class="ph ph-eye text-sm"></i></button>
          <button onclick="openPromotionModal(${v.id})" class="p-1.5 bg-stone-100 hover:bg-stone-200 text-stone-700 rounded-lg transition" title="Chỉnh sửa"><i class="ph ph-pencil-simple text-sm"></i></button>
          ${(v.status === 'active' || v.status === 'scheduled')
            ? `<button onclick="handlePromotionStatusAction(${v.id}, 'pause')" class="p-1.5 bg-amber-50 hover:bg-amber-100 text-amber-700 rounded-lg transition" title="Tạm dừng"><i class="ph ph-pause text-sm"></i></button>`
            : (v.status === 'paused' || v.status === 'draft')
              ? `<button onclick="handlePromotionStatusAction(${v.id}, 'resume')" class="p-1.5 bg-emerald-50 hover:bg-emerald-100 text-emerald-700 rounded-lg transition" title="Kích hoạt"><i class="ph ph-play text-sm"></i></button>`
              : ''}
          ${v.status !== 'ended'
            ? `<button onclick="handlePromotionStatusAction(${v.id}, 'end_now')" class="p-1.5 bg-stone-100 hover:bg-rose-100 text-stone-600 hover:text-rose-600 rounded-lg transition" title="Kết thúc chương trình"><i class="ph ph-stop-circle text-sm"></i></button>`
            : ''}
          ${used === 0
            ? `<button onclick="handleDeletePromotion(${v.id}, '${escapeHtml(v.code)}')" class="p-1.5 bg-rose-50 hover:bg-rose-100 text-rose-600 rounded-lg transition" title="Xóa mã"><i class="ph ph-trash text-sm"></i></button>`
            : ''}
        </td>
      </tr>
    `;
  }).join('');
}

function renderPromotionsPagination(pagination) {
  const wrap = document.getElementById('promotionsPagination');
  if (!wrap || !pagination) return;
  const { total, page, total_pages } = pagination;
  wrap.innerHTML = `
    <span>Trang <strong>${page}</strong> / ${total_pages} (Tổng <strong>${total}</strong> chương trình)</span>
    <div class="flex items-center gap-1.5">
      <button ${page <= 1 ? 'disabled' : ''} onclick="loadAdminPromotions(${page - 1})" class="px-3 py-1 rounded-lg border border-stone-200 bg-white hover:bg-stone-100 disabled:opacity-40">Trước</button>
      <button ${page >= total_pages ? 'disabled' : ''} onclick="loadAdminPromotions(${page + 1})" class="px-3 py-1 rounded-lg border border-stone-200 bg-white hover:bg-stone-100 disabled:opacity-40">Sau</button>
    </div>
  `;
}

function openVoucherModal() {
  return openPromotionModal(null);
}

async function loadPromoScopeSelectors(selectedCategoryIds = [], selectedProductIds = []) {
  try {
    const [catRes, prodRes] = await Promise.all([
      fetch('../api/admin/categories.php?all=1'),
      fetch('../api/admin/products.php?limit=100')
    ]);
    const catJson = await catRes.json();
    const prodJson = await prodRes.json();

    const cats = catJson.success ? (catJson.data || []) : [];
    const prods = prodJson.success && prodJson.data ? (prodJson.data.items || []) : [];
    promoScopeProductsCache = prods;

    const catWrap = document.getElementById('promoCategoryChecklist');
    if (catWrap) {
      catWrap.innerHTML = cats.map(c => `
        <label class="flex items-center gap-2 p-1.5 rounded-lg hover:bg-stone-50 cursor-pointer">
          <input type="checkbox" name="promo_cat_id" value="${c.id}" ${selectedCategoryIds.includes(Number(c.id)) ? 'checked' : ''} class="rounded text-rose-600 focus:ring-rose-500" />
          <span class="truncate">${escapeHtml(c.name)}</span>
        </label>
      `).join('');
    }

    renderPromoProductChecklist(prods, selectedProductIds);
  } catch (e) {}
}

function renderPromoProductChecklist(products, selectedIds = null) {
  const wrap = document.getElementById('promoProductChecklist');
  if (!wrap) return;
  const activeSel = selectedIds || Array.from(document.querySelectorAll('input[name="promo_prod_id"]:checked')).map(el => Number(el.value));
  wrap.innerHTML = products.map(p => `
    <label class="promo-prod-item flex items-center gap-2 p-1.5 rounded-lg hover:bg-stone-50 cursor-pointer" data-search="${escapeHtml((p.name + ' ' + p.sku).toLowerCase())}">
      <input type="checkbox" name="promo_prod_id" value="${p.id}" ${activeSel.includes(Number(p.id)) ? 'checked' : ''} class="rounded text-rose-600 focus:ring-rose-500" />
      <span class="truncate font-medium text-stone-800">${escapeHtml(p.name)}</span>
      <span class="font-mono text-[10px] text-stone-400 ml-auto">${escapeHtml(p.sku)}</span>
    </label>
  `).join('');
}

function filterPromoProductChecklist(kw) {
  const q = String(kw || '').toLowerCase().trim();
  document.querySelectorAll('.promo-prod-item').forEach(el => {
    const match = !q || (el.dataset.search || '').includes(q);
    el.classList.toggle('hidden', !match);
  });
}

function onPromoCodeModeChange() {
  const mode = document.getElementById('promoCodeMode')?.value || 'single';
  const batchWrap = document.getElementById('promoBatchCountWrap');
  const singleWrap = document.getElementById('promoSingleCodeWrap');
  const codeInput = document.getElementById('promoCode');
  if (mode === 'batch') {
    batchWrap?.classList.remove('hidden');
    singleWrap?.classList.add('hidden');
    if (codeInput) codeInput.required = false;
  } else {
    batchWrap?.classList.add('hidden');
    singleWrap?.classList.remove('hidden');
    if (codeInput) codeInput.required = true;
  }
}

function onPromoDiscountTypeChange() {
  const dtype = document.getElementById('promoDiscountType')?.value || 'percentage';
  const unit = document.getElementById('promoValueUnit');
  const maxWrap = document.getElementById('promoMaxDiscountWrap');
  const valInput = document.getElementById('promoDiscountValue');
  if (dtype === 'percentage') {
    if (unit) unit.textContent = '%';
    maxWrap?.classList.remove('hidden');
    if (valInput) { valInput.max = '100'; valInput.placeholder = '10, 15, 20...'; }
  } else {
    if (unit) unit.textContent = 'VNĐ';
    maxWrap?.classList.add('hidden');
    if (valInput) { valInput.removeAttribute('max'); valInput.placeholder = '50000'; }
  }
}

function onPromoScopeTypeChange() {
  const sc = document.getElementById('promoScopeType')?.value || 'all';
  document.getElementById('promoCategorySelectorWrap')?.classList.toggle('hidden', sc !== 'category');
  document.getElementById('promoProductSelectorWrap')?.classList.toggle('hidden', sc !== 'product');
}

async function generatePromotionCode() {
  const prefix = document.getElementById('promoPrefix')?.value.trim() || 'BLOOM';
  const msgEl = document.getElementById('promoCodeCheckMsg');
  try {
    const res = await fetch('../api/admin/promotions.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ action: 'generate_code', prefix, count: 1 })
    });
    const json = await res.json();
    if (json.success && json.code) {
      document.getElementById('promoCode').value = json.code;
      if (msgEl) {
        msgEl.className = 'text-[11px] mt-1 block text-emerald-600 font-semibold';
        msgEl.textContent = `Đã tạo mã duy nhất: ${json.code}`;
      }
    }
  } catch (e) {}
}

function checkPromoCodeDuplicate() {
  clearTimeout(promoCodeCheckTimer);
  const code = document.getElementById('promoCode')?.value.trim() || '';
  const excludeId = document.getElementById('promoEditId')?.value || '0';
  const msgEl = document.getElementById('promoCodeCheckMsg');
  if (!msgEl) return;
  if (code.length < 2) {
    msgEl.className = 'text-[11px] mt-1 block text-stone-400';
    msgEl.textContent = 'Nhập tối thiểu 3 ký tự không dấu hoặc bấm "Tạo Mã Tự Động".';
    return;
  }
  promoCodeCheckTimer = setTimeout(async () => {
    try {
      const res = await fetch(`../api/admin/promotions.php?check_code=${encodeURIComponent(code)}&exclude_id=${excludeId}`);
      const json = await res.json();
      if (json.success) {
        msgEl.className = json.available
          ? 'text-[11px] mt-1 block text-emerald-600 font-semibold'
          : 'text-[11px] mt-1 block text-rose-600 font-semibold';
        msgEl.textContent = json.message;
      }
    } catch (e) {}
  }, 300);
}

async function openPromotionModal(promoId = null) {
  const modal = document.getElementById('promotionModal');
  const title = document.getElementById('promoModalTitle');
  const lockNotice = document.getElementById('promoLockNotice');
  showFormAlert('promoFormAlert', '');
  lockNotice?.classList.add('hidden');

  if (promoId) {
    title.textContent = 'Chỉnh Sửa Chương Trình Khuyến Mãi';
    document.getElementById('promoModeWrap')?.classList.add('hidden');
    document.getElementById('promoBatchCountWrap')?.classList.add('hidden');
    document.getElementById('promoSingleCodeWrap')?.classList.remove('hidden');

    try {
      const res = await fetch(`../api/admin/promotions.php?id=${promoId}`);
      const json = await res.json();
      if (!json.success || !json.data) {
        showAdminToast(json.message || 'Không tải được dữ liệu khuyến mãi.', 'error');
        return;
      }
      const p = json.data;
      const locked = !!p.is_locked_financials;

      document.getElementById('promoEditId').value = p.id;
      document.getElementById('promoName').value = p.program_name || '';
      document.getElementById('promoPrefix').value = p.prefix || 'BLOOM';
      document.getElementById('promoCode').value = p.code || '';
      document.getElementById('promoDesc').value = p.description || '';
      document.getElementById('promoDiscountType').value = p.discount_type || 'percentage';
      document.getElementById('promoDiscountValue').value = p.discount_value || '';
      document.getElementById('promoMaxDiscount').value = p.max_discount_amount || '';
      document.getElementById('promoMaxPerOrder').value = p.max_discount_per_order || '';
      document.getElementById('promoMinOrder').value = p.min_order_value ?? 0;
      document.getElementById('promoUsageLimit').value = p.usage_limit ?? 100;
      document.getElementById('promoPerUserLimit').value = p.per_user_limit ?? 1;
      document.getElementById('promoStartAt').value = toDatetimeLocalValue(p.start_at);
      document.getElementById('promoEndAt').value = toDatetimeLocalValue(p.end_at);
      document.getElementById('promoStatus').value = (p.status === 'draft' || p.status === 'paused') ? p.status : 'active';
      document.getElementById('promoScopeType').value = p.scope_type || 'all';
      document.getElementById('promoCustomerScope').value = p.customer_scope || 'all';

      ['promoCode', 'promoDiscountType', 'promoDiscountValue', 'promoMaxDiscount', 'promoMaxPerOrder', 'promoMinOrder', 'promoScopeType', 'promoCustomerScope'].forEach(fid => {
        const el = document.getElementById(fid);
        if (el) el.disabled = locked;
      });
      document.getElementById('btnGenPromoCode').disabled = locked;
      if (locked) lockNotice?.classList.remove('hidden');

      onPromoDiscountTypeChange();
      onPromoScopeTypeChange();
      const catIds = (p.scopes && p.scopes.category_ids) ? p.scopes.category_ids.map(Number) : [];
      const prodIds = (p.scopes && p.scopes.product_ids) ? p.scopes.product_ids.map(Number) : [];
      await loadPromoScopeSelectors(catIds, prodIds);
      modal.classList.remove('hidden');
    } catch (e) {
      showAdminToast('Lỗi tải chi tiết khuyến mãi.', 'error');
    }
  } else {
    title.textContent = 'Tạo Chương Trình Khuyến Mãi Mới';
    document.getElementById('promoEditId').value = '';
    document.getElementById('promoModeWrap')?.classList.remove('hidden');
    document.getElementById('promoCodeMode').value = 'single';

    ['promoCode', 'promoDiscountType', 'promoDiscountValue', 'promoMaxDiscount', 'promoMaxPerOrder', 'promoMinOrder', 'promoScopeType', 'promoCustomerScope'].forEach(fid => {
      const el = document.getElementById(fid);
      if (el) el.disabled = false;
    });
    document.getElementById('btnGenPromoCode').disabled = false;

    document.getElementById('promoName').value = '';
    document.getElementById('promoPrefix').value = 'BLOOM';
    document.getElementById('promoCode').value = '';
    document.getElementById('promoDesc').value = '';
    document.getElementById('promoDiscountType').value = 'percentage';
    document.getElementById('promoDiscountValue').value = '10';
    document.getElementById('promoMaxDiscount').value = '100000';
    document.getElementById('promoMaxPerOrder').value = '';
    document.getElementById('promoMinOrder').value = '300000';
    document.getElementById('promoUsageLimit').value = '100';
    document.getElementById('promoPerUserLimit').value = '1';
    document.getElementById('promoStatus').value = 'active';
    document.getElementById('promoScopeType').value = 'all';
    document.getElementById('promoCustomerScope').value = 'all';

    // Mặc định bắt đầu = hiện tại, kết thúc = +7 ngày (theo giờ Việt Nam)
    const now = new Date();
    const end = new Date(now.getTime() + 7 * 86400000);
    const fmt = d => {
      const pad = n => String(n).padStart(2, '0');
      return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`;
    };
    document.getElementById('promoStartAt').value = fmt(now);
    document.getElementById('promoEndAt').value = fmt(end);

    onPromoCodeModeChange();
    onPromoDiscountTypeChange();
    onPromoScopeTypeChange();
    await loadPromoScopeSelectors([], []);
    await generatePromotionCode();
    modal.classList.remove('hidden');
  }
}

function closePromotionModal() {
  document.getElementById('promotionModal').classList.add('hidden');
}

function closeVoucherModal() {
  closePromotionModal();
}

async function handlePromotionSubmit(e) {
  e.preventDefault();
  const editId = document.getElementById('promoEditId').value;
  const isEdit = editId !== '';

  const programName = document.getElementById('promoName').value.trim();
  const discountType = document.getElementById('promoDiscountType').value;
  const discountValue = parseFloat(document.getElementById('promoDiscountValue').value);
  const startAt = document.getElementById('promoStartAt').value;
  const endAt = document.getElementById('promoEndAt').value;
  const scopeType = document.getElementById('promoScopeType').value;

  if (!programName) { showFormAlert('promoFormAlert', 'Vui lòng nhập Tên chương trình.'); return; }
  if (!discountType) { showFormAlert('promoFormAlert', 'Vui lòng chọn Loại giảm giá.'); return; }
  if (isNaN(discountValue) || discountValue <= 0) { showFormAlert('promoFormAlert', 'Giá trị giảm phải lớn hơn 0.'); return; }
  if (discountType === 'percentage' && discountValue > 100) { showFormAlert('promoFormAlert', 'Mức giảm phần trăm không được vượt quá 100%.'); return; }
  if (!startAt || !endAt || new Date(endAt) <= new Date(startAt)) {
    showFormAlert('promoFormAlert', 'Ngày giờ kết thúc phải sau ngày giờ bắt đầu.');
    return;
  }

  const categoryIds = Array.from(document.querySelectorAll('input[name="promo_cat_id"]:checked')).map(el => parseInt(el.value, 10));
  const productIds = Array.from(document.querySelectorAll('input[name="promo_prod_id"]:checked')).map(el => parseInt(el.value, 10));

  if (!isEdit && scopeType === 'category' && categoryIds.length === 0) {
    showFormAlert('promoFormAlert', 'Vui lòng chọn ít nhất 1 danh mục áp dụng.');
    return;
  }
  if (!isEdit && scopeType === 'product' && productIds.length === 0) {
    showFormAlert('promoFormAlert', 'Vui lòng chọn ít nhất 1 sản phẩm áp dụng.');
    return;
  }

  const payload = {
    action: isEdit ? 'update_promotion' : 'create_promotion',
    id: isEdit ? parseInt(editId, 10) : undefined,
    program_name: programName,
    description: document.getElementById('promoDesc').value.trim(),
    code_mode: document.getElementById('promoCodeMode')?.value || 'single',
    batch_count: parseInt(document.getElementById('promoBatchCount')?.value || '5', 10),
    prefix: document.getElementById('promoPrefix').value.trim().toUpperCase(),
    code: document.getElementById('promoCode').value.trim().toUpperCase(),
    discount_type: discountType,
    discount_value: discountValue,
    max_discount_amount: document.getElementById('promoMaxDiscount').value !== '' ? parseFloat(document.getElementById('promoMaxDiscount').value) : null,
    max_discount_per_order: document.getElementById('promoMaxPerOrder').value !== '' ? parseFloat(document.getElementById('promoMaxPerOrder').value) : null,
    min_order_value: parseFloat(document.getElementById('promoMinOrder').value || '0'),
    usage_limit: parseInt(document.getElementById('promoUsageLimit').value || '0', 10),
    per_user_limit: parseInt(document.getElementById('promoPerUserLimit').value || '0', 10),
    start_at: startAt,
    end_at: endAt,
    status: document.getElementById('promoStatus').value,
    scope_type: scopeType,
    customer_scope: document.getElementById('promoCustomerScope').value,
    category_ids: categoryIds,
    product_ids: productIds,
  };

  const btn = document.getElementById('promoSaveBtn');
  btn.disabled = true;
  btn.textContent = 'Đang lưu...';
  showFormAlert('promoFormAlert', '');

  try {
    const res = await fetch('../api/admin/promotions.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload)
    });
    const json = await res.json();
    if (json.success) {
      showAdminToast(json.message, 'success');
      closePromotionModal();
      loadAdminPromotions(currentPromotionsPage);
    } else {
      showFormAlert('promoFormAlert', json.message || 'Không thể lưu chương trình khuyến mãi.');
    }
  } catch (err) {
    showFormAlert('promoFormAlert', 'Lỗi kết nối máy chủ.');
  } finally {
    btn.disabled = false;
    btn.textContent = 'Lưu Chương Trình';
  }
}

async function openPromotionDetailModal(promoId) {
  const modal = document.getElementById('promotionDetailModal');
  const body = document.getElementById('promotionDetailBody');
  const sub = document.getElementById('promoDetailSubtitle');
  sub.textContent = 'Đang tải...';
  body.innerHTML = `<div class="py-10 text-center text-stone-400">Đang tải chi tiết chương trình...</div>`;
  modal.classList.remove('hidden');

  try {
    const res = await fetch(`../api/admin/promotions.php?id=${promoId}`);
    const json = await res.json();
    if (!json.success || !json.data) {
      body.innerHTML = `<div class="py-6 text-center text-rose-600">${escapeHtml(json.message || 'Không tìm thấy dữ liệu.')}</div>`;
      return;
    }

    const p = json.data;
    const stMeta = PROMO_STATUS_META[p.status] || PROMO_STATUS_META.paused;
    const isPct = p.discount_type === 'percentage';
    const valText = isPct ? `${p.discount_value}%` : formatMoney(p.discount_value);
    const scopeCats = (p.scopes && p.scopes.categories) ? p.scopes.categories : [];
    const scopeProds = (p.scopes && p.scopes.products) ? p.scopes.products : [];
    const usages = p.usages || [];

    sub.textContent = `Mã: ${p.code} • Hiệu lực: ${formatDateVN(p.start_at)} -> ${formatDateVN(p.end_at)}`;

    const usagesHtml = usages.length > 0
      ? `<table class="w-full text-left text-xs">
          <thead class="bg-stone-50 text-[11px] text-stone-400 uppercase border-b border-stone-200">
            <tr>
              <th class="py-2 px-3">Mã Đơn</th>
              <th class="py-2 px-3">Khách Hàng</th>
              <th class="py-2 px-3">Số Tiền Giảm</th>
              <th class="py-2 px-3">Giá Trị Đơn</th>
              <th class="py-2 px-3">Trạng Thái Đơn</th>
              <th class="py-2 px-3">Trạng Thái Mã</th>
              <th class="py-2 px-3">Thời Gian</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-stone-100">
            ${usages.map(u => `
              <tr>
                <td class="py-2 px-3 font-mono font-bold text-rose-600">#${escapeHtml(u.order_code || u.order_id)}</td>
                <td class="py-2 px-3">
                  <div class="font-semibold text-stone-800">${escapeHtml(u.customer_name)}</div>
                  <div class="text-[10px] text-stone-400 font-mono">${escapeHtml(u.customer_phone || u.customer_email || '')}</div>
                </td>
                <td class="py-2 px-3 font-mono font-bold text-emerald-700">-${formatMoney(u.discount_amount)}</td>
                <td class="py-2 px-3 font-mono">${formatMoney(u.order_total)}</td>
                <td class="py-2 px-3 text-[11px]">${escapeHtml(u.order_status)}</td>
                <td class="py-2 px-3">
                  <span class="px-2 py-0.5 rounded-full text-[10px] font-bold ${u.status === 'used' ? 'bg-emerald-100 text-emerald-800' : 'bg-stone-200 text-stone-600'}">
                    ${u.status === 'used' ? 'Đã áp dụng' : 'Đã hoàn lượt'}
                  </span>
                </td>
                <td class="py-2 px-3 font-mono text-[11px] text-stone-500">${escapeHtml(formatDateVN(u.used_at))}</td>
              </tr>
            `).join('')}
          </tbody>
        </table>`
      : `<div class="py-8 text-center text-stone-400 italic">Chưa có đơn hàng nào sử dụng mã này.</div>`;

    body.innerHTML = `
      <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
        <div class="md:col-span-2 p-4 rounded-2xl bg-stone-50 border border-stone-200 space-y-2.5">
          <div class="flex items-center justify-between flex-wrap gap-2">
            <h4 class="text-base font-bold text-stone-900 font-serif-title">${escapeHtml(p.program_name)}</h4>
            <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold ${stMeta.cls}">${stMeta.text}</span>
          </div>
          <p class="text-stone-600">${escapeHtml(p.description || 'Không có mô tả chi tiết.')}</p>
          <div class="grid grid-cols-2 gap-2 pt-1 text-[11px] text-stone-600">
            <div>Mã KM: <strong class="font-mono text-rose-600 text-xs">${escapeHtml(p.code)}</strong></div>
            <div>Mức giảm: <strong class="font-mono text-stone-900">${valText}</strong> (${isPct ? 'Phần trăm %' : 'Tiền cố định VNĐ'})</div>
            <div>Giảm tối đa (%): <strong>${p.max_discount_amount ? formatMoney(p.max_discount_amount) : 'Không giới hạn'}</strong></div>
            <div>Giảm tối đa/đơn: <strong>${p.max_discount_per_order ? formatMoney(p.max_discount_per_order) : 'Không giới hạn'}</strong></div>
            <div>Đơn tối thiểu: <strong>${formatMoney(p.min_order_value)}</strong></div>
            <div>Giới hạn/khách: <strong>${p.per_user_limit > 0 ? `${p.per_user_limit} lượt` : 'Không giới hạn'}</strong></div>
            <div>Bắt đầu: <strong class="font-mono">${escapeHtml(formatDateVN(p.start_at))}</strong></div>
            <div>Kết thúc: <strong class="font-mono">${escapeHtml(formatDateVN(p.end_at))}</strong></div>
          </div>
        </div>

        <div class="p-4 rounded-2xl bg-rose-50/60 border border-rose-100 flex flex-col justify-between space-y-3">
          <div>
            <span class="text-[11px] uppercase font-bold text-rose-700 block">Hiệu Quả Khuyến Mãi</span>
            <div class="text-2xl font-extrabold text-rose-700 font-serif-title mt-1">${formatMoney(p.total_discount_given)}</div>
            <span class="text-[11px] text-stone-500">Tổng số tiền đã giảm cho khách</span>
          </div>
          <div class="space-y-1 text-[11px] text-stone-700 border-t border-rose-200/70 pt-2">
            <div class="flex justify-between"><span>Tổng lượt cho phép:</span><strong class="font-mono">${p.usage_limit > 0 ? p.usage_limit : 'Không giới hạn'}</strong></div>
            <div class="flex justify-between"><span>Đã sử dụng:</span><strong class="font-mono text-rose-600">${p.used_count}</strong></div>
            <div class="flex justify-between"><span>Số lượt còn lại:</span><strong class="font-mono text-emerald-700">${p.remaining_usage !== null ? p.remaining_usage : '∞'}</strong></div>
          </div>
        </div>
      </div>

      <div class="p-4 rounded-2xl bg-stone-50 border border-stone-200 space-y-2">
        <span class="font-bold text-stone-800 block">Phạm Vi & Điều Kiện Áp Dụng:</span>
        <div class="flex flex-wrap gap-2 text-[11px]">
          <span class="px-2.5 py-1 rounded-lg bg-white border border-stone-200 font-semibold">
            Khách hàng: ${p.customer_scope === 'new_customer' ? 'Khách hàng mới' : p.customer_scope === 'vip' ? 'Khách VIP' : 'Tất cả khách'}
          </span>
          ${p.scope_type === 'all' ? '<span class="px-2.5 py-1 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 font-semibold">Toàn bộ sản phẩm</span>' : ''}
          ${scopeCats.map(c => `<span class="px-2.5 py-1 rounded-lg bg-purple-50 border border-purple-200 text-purple-800 font-semibold">Danh mục: ${escapeHtml(c.name)}</span>`).join('')}
          ${scopeProds.map(pr => `<span class="px-2.5 py-1 rounded-lg bg-blue-50 border border-blue-200 text-blue-800 font-semibold">${escapeHtml(pr.sku)} - ${escapeHtml(pr.name)}</span>`).join('')}
        </div>
      </div>

      ${p.batch_codes && p.batch_codes.length > 1 ? `
        <div class="p-4 rounded-2xl bg-stone-50 border border-stone-200">
          <span class="font-bold text-stone-800 block mb-2">Các Mã Riêng Thuộc Cùng Chiến Dịch (${p.batch_codes.length} mã):</span>
          <div class="flex flex-wrap gap-1.5">
            ${p.batch_codes.map(b => `<span class="px-2 py-0.5 rounded bg-white border border-stone-200 font-mono text-[11px] ${b.id == p.id ? 'border-rose-500 text-rose-600 font-bold' : ''}">${escapeHtml(b.code)} (${b.used_count}/${b.usage_limit || '∞'})</span>`).join('')}
          </div>
        </div>
      ` : ''}

      <div class="border border-stone-200 rounded-2xl overflow-hidden">
        <div class="px-4 py-3 bg-stone-50 border-b border-stone-200 font-bold text-stone-800">Lịch Sử Sử Dụng Mã (${usages.length} lượt)</div>
        <div class="max-h-64 overflow-y-auto">${usagesHtml}</div>
      </div>

      <div class="flex flex-wrap items-center justify-end gap-2 pt-2">
        ${(p.status === 'active' || p.status === 'scheduled')
          ? `<button onclick="handlePromotionStatusAction(${p.id}, 'pause', true)" class="px-4 py-2 bg-amber-500 hover:bg-amber-600 text-white rounded-xl font-bold">Tạm Dừng</button>`
          : (p.status === 'paused' || p.status === 'draft')
            ? `<button onclick="handlePromotionStatusAction(${p.id}, 'resume', true)" class="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl font-bold">Kích Hoạt Lại</button>`
            : ''}
        ${p.status !== 'ended'
          ? `<button onclick="handlePromotionStatusAction(${p.id}, 'end_now', true)" class="px-4 py-2 bg-stone-200 hover:bg-rose-100 text-stone-700 hover:text-rose-700 rounded-xl font-bold">Kết Thúc Chương Trình</button>`
          : ''}
        <button onclick="closePromotionDetailModal(); openPromotionModal(${p.id});" class="px-4 py-2 bg-stone-900 hover:bg-black text-white rounded-xl font-bold">Chỉnh Sửa</button>
      </div>
    `;
  } catch (e) {
    body.innerHTML = `<div class="py-6 text-center text-rose-600">Lỗi tải chi tiết khuyến mãi.</div>`;
  }
}

function closePromotionDetailModal() {
  document.getElementById('promotionDetailModal').classList.add('hidden');
}

async function handlePromotionStatusAction(id, action, fromDetailModal = false) {
  const confirmTexts = {
    pause: 'Tạm dừng chương trình khuyến mãi này? Khách hàng sẽ tạm thời không áp dụng được mã.',
    resume: 'Kích hoạt lại chương trình khuyến mãi này?',
    end_now: 'Kết thúc ngay chương trình khuyến mãi này? Sau khi kết thúc, mã sẽ hết hiệu lực ngay lập tức.'
  };
  if (confirmTexts[action] && !confirm(confirmTexts[action])) return;

  try {
    const res = await fetch('../api/admin/promotions.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ action, id })
    });
    const json = await res.json();
    if (json.success) {
      showAdminToast(json.message, 'success');
      loadAdminPromotions(currentPromotionsPage);
      if (fromDetailModal) openPromotionDetailModal(id);
    } else {
      showAdminToast(json.message || 'Không thể cập nhật trạng thái.', 'error');
    }
  } catch (e) {
    showAdminToast('Lỗi kết nối máy chủ.', 'error');
  }
}

async function handleDeletePromotion(id, code) {
  if (!confirm(`Bạn có chắc chắn muốn xóa mã khuyến mãi "${code}"?`)) return;
  try {
    const res = await fetch(`../api/admin/promotions.php?id=${id}`, { method: 'DELETE' });
    const json = await res.json();
    if (json.success) {
      showAdminToast(json.message, 'success');
      loadAdminPromotions(currentPromotionsPage);
    } else {
      showAdminToast(json.message || 'Không thể xóa mã.', 'error');
    }
  } catch (e) {
    showAdminToast('Lỗi kết nối máy chủ.', 'error');
  }
}

// ==========================================================================
// 9. PHÂN HỆ KIỂM DUYỆT ĐÁNH GIÁ
// ==========================================================================
let currentReviewsPage = 1;
let currentAdminReviews = [];

async function loadAdminReviews(page = 1) {
  currentReviewsPage = page;
  const status = document.getElementById('statusReviewFilter')?.value || 'all';
  const rating = document.getElementById('ratingReviewFilter')?.value || 'all';
  const tbody = document.getElementById('reviewsTableBody');

  if (tbody) tbody.innerHTML = `<tr><td colspan="7" class="text-center py-10 text-stone-400">Đang tải danh sách đánh giá...</td></tr>`;

  try {
    const query = new URLSearchParams({ page, limit: 15, status, rating });
    const res = await fetch(`../api/admin/reviews.php?${query.toString()}`);
    if (res.status === 401) { window.location.href = 'login.php'; return; }
    const json = await res.json();

    if (!json.success) {
      if (tbody) tbody.innerHTML = `<tr><td colspan="7" class="text-center py-8 text-rose-500">${escapeHtml(json.message)}</td></tr>`;
      return;
    }

    if (json.stats) {
      const s = json.stats;
      document.getElementById('statRevTotal').textContent = s.total || 0;
      document.getElementById('statRevPending').textContent = s.pending || 0;
      document.getElementById('statRevApproved').textContent = s.approved || 0;
      document.getElementById('statRevRejected').textContent = (Number(s.rejected || 0) + Number(s.hidden || 0));
    }

    currentAdminReviews = json.data || [];
    renderAdminReviewsTable(currentAdminReviews);
  } catch (err) {
    if (tbody) tbody.innerHTML = `<tr><td colspan="7" class="text-center py-8 text-rose-500">Lỗi kết nối kiểm duyệt.</td></tr>`;
  }
}

function renderAdminReviewsTable(reviews) {
  const tbody = document.getElementById('reviewsTableBody');
  if (!tbody) return;

  if (reviews.length === 0) {
    tbody.innerHTML = `<tr><td colspan="7" class="text-center py-12 text-stone-400">Không tìm thấy đánh giá nào phù hợp.</td></tr>`;
    return;
  }

  tbody.innerHTML = reviews.map(r => {
    let stars = '';
    for (let i = 1; i <= 5; i++) {
      stars += `<i class="ph-fill ph-star ${i <= r.rating ? 'text-amber-400' : 'text-stone-200'}"></i>`;
    }

    let imagesHtml = '<span class="text-stone-300 italic text-[11px]">Không có ảnh</span>';
    if (r.images && r.images.length > 0) {
      imagesHtml = `<div class="flex items-center space-x-1.5 overflow-x-auto py-1">` +
        r.images.map(img => `
          <img src="../${escapeHtml(img.image_url)}" 
               onclick="openAdminLightbox('../${escapeHtml(img.image_url)}')" 
               alt="Ảnh thực tế" 
               class="w-11 h-11 rounded-lg object-cover border border-stone-200 cursor-pointer hover:opacity-80 transition shadow-sm flex-shrink-0" />
        `).join('') + `</div>`;
    }

    let replyHtml = '';
    if (r.reply) {
      replyHtml = `
        <div class="p-2 bg-rose-50/70 rounded-xl border border-rose-100 text-[11px]">
          <div class="font-bold text-rose-700 flex items-center justify-between mb-0.5">
            <span>Bloomora Florist:</span>
            <span class="text-[10px] text-stone-400 font-normal font-mono">${escapeHtml(r.reply.created_at || '')}</span>
          </div>
          <p class="text-stone-700 line-clamp-2">${escapeHtml(r.reply.reply_content)}</p>
        </div>
      `;
    } else {
      replyHtml = `
        <button onclick="openReplyModal(${r.id}, '${escapeHtml(r.user_name || 'Khách hàng')}', '${escapeHtml(r.comment || '')}')" 
                class="text-[11px] font-semibold text-rose-600 hover:text-rose-700 flex items-center space-x-1 hover:underline">
          <i class="ph ph-chat-text-bold"></i>
          <span>Gửi phản hồi shop</span>
        </button>
      `;
    }

    let actionsHtml = `<div class="flex items-center justify-end space-x-1.5 whitespace-nowrap">`;
    if (r.moderation_status === 'pending') {
      actionsHtml += `
        <button onclick="handleModerateReview(${r.id}, 'approve')" class="px-2.5 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg font-bold text-[11px] shadow-sm transition">
          Duyệt
        </button>
        <button onclick="openRejectModal(${r.id})" class="px-2.5 py-1.5 bg-rose-50 hover:bg-rose-100 text-rose-600 rounded-lg font-semibold text-[11px] transition">
          Từ chối
        </button>
      `;
    } else if (r.moderation_status === 'approved') {
      actionsHtml += `
        <button onclick="handleModerateReview(${r.id}, 'hide')" class="px-2.5 py-1 bg-stone-100 hover:bg-stone-200 text-stone-600 rounded-lg font-semibold text-[11px] transition">
          Ẩn
        </button>
      `;
    } else {
      actionsHtml += `
        <button onclick="handleModerateReview(${r.id}, 'approve')" class="px-2.5 py-1 bg-emerald-50 hover:bg-emerald-100 text-emerald-700 rounded-lg font-semibold text-[11px] transition">
          Duyệt lại
        </button>
      `;
    }
    actionsHtml += `
      <button onclick="openReviewCrudModal(${r.id})" class="p-1.5 bg-stone-100 hover:bg-stone-200 text-stone-700 rounded-lg transition" title="Sửa đánh giá"><i class="ph ph-pencil-simple text-sm"></i></button>
      <button onclick="deleteAdminReview(${r.id})" class="p-1.5 bg-rose-50 hover:bg-rose-100 text-rose-600 rounded-lg transition" title="Xóa đánh giá"><i class="ph ph-trash text-sm"></i></button>
    </div>`;

    return `
      <tr class="hover:bg-stone-50 transition">
        <td class="py-3 px-4">
          <div class="font-bold text-stone-900">${escapeHtml(r.product_name)}</div>
          <div class="text-[10px] text-stone-400 font-mono">Đơn: #${escapeHtml(r.order_code)}</div>
        </td>
        <td class="py-3 px-4 font-semibold text-stone-800">
          ${escapeHtml(r.user_name || 'Khách hàng')}
        </td>
        <td class="py-3 px-4 max-w-xs">
          <div class="flex items-center mb-1">${stars}</div>
          <p class="text-stone-700 italic">"${escapeHtml(r.comment || '')}"</p>
        </td>
        <td class="py-3 px-4 min-w-[120px]">
          ${imagesHtml}
        </td>
        <td class="py-3 px-4">
          <span class="px-2 py-0.5 rounded-full text-[10px] font-bold ${r.moderation_status === 'approved' ? 'bg-emerald-100 text-emerald-800' : (r.moderation_status === 'rejected' ? 'bg-rose-100 text-rose-800' : 'bg-amber-100 text-amber-800')}">
            ${r.moderation_status}
          </span>
        </td>
        <td class="py-3 px-4 max-w-xs">
          ${replyHtml}
        </td>
        <td class="py-3 px-4 text-right">
          ${actionsHtml}
        </td>
      </tr>
    `;
  }).join('');
}

async function handleModerateReview(reviewId, action) {
  try {
    const res = await fetch('../api/admin/reviews.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ review_id: reviewId, action })
    });
    const json = await res.json();
    if (json.success) {
      loadAdminReviews(currentReviewsPage);
    } else {
      alert('Lỗi: ' + json.message);
    }
  } catch (err) {
    alert('Lỗi kết nối kiểm duyệt.');
  }
}

function openRejectModal(reviewId) {
  document.getElementById('rejectReviewId').value = reviewId;
  document.getElementById('rejectPresetReason').value = '';
  document.getElementById('rejectCustomReason').value = '';
  document.getElementById('rejectReviewModal').classList.remove('hidden');
}

function closeRejectModal() {
  document.getElementById('rejectReviewModal').classList.add('hidden');
}

async function handleRejectSubmit(e) {
  e.preventDefault();
  const reviewId = document.getElementById('rejectReviewId').value;
  const reason = document.getElementById('rejectCustomReason').value.trim();

  try {
    const res = await fetch('../api/admin/reviews.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ review_id: reviewId, action: 'reject', reason })
    });
    const json = await res.json();
    if (json.success) {
      closeRejectModal();
      loadAdminReviews(currentReviewsPage);
    } else {
      alert('Lỗi: ' + json.message);
    }
  } catch (err) {
    alert('Lỗi máy chủ.');
  }
}

function openReplyModal(reviewId, customerName, commentText) {
  document.getElementById('replyReviewId').value = reviewId;
  document.getElementById('replyModalCustomerName').textContent = `Phản hồi khách: ${customerName}`;
  document.getElementById('replyModalReviewText').textContent = `"${commentText}"`;
  document.getElementById('replyContentInput').value = '';
  document.getElementById('replyReviewModal').classList.remove('hidden');
}

function closeReplyModal() {
  document.getElementById('replyReviewModal').classList.add('hidden');
}

async function handleReplySubmit(e) {
  e.preventDefault();
  const reviewId = document.getElementById('replyReviewId').value;
  const reply_content = document.getElementById('replyContentInput').value.trim();

  try {
    const res = await fetch('../api/admin/reviews.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ review_id: reviewId, action: 'reply', reply_content })
    });
    const json = await res.json();
    if (json.success) {
      closeReplyModal();
      loadAdminReviews(currentReviewsPage);
    } else {
      alert('Lỗi: ' + json.message);
    }
  } catch (err) {
    alert('Lỗi máy chủ.');
  }
}

// ==========================================================================
// 10. PHÂN HỆ KHÁCH HÀNG
// ==========================================================================
async function loadAdminCustomers() {
  const search = document.getElementById('customerSearchInput')?.value || '';
  const tbody = document.getElementById('customersTableBody');

  if (tbody) tbody.innerHTML = `<tr><td colspan="8" class="text-center py-10 text-stone-400">Đang tải danh sách khách hàng...</td></tr>`;

  try {
    const q = new URLSearchParams({ search, limit: 50 });
    const res = await fetch(`../api/admin/customers.php?${q.toString()}`);
    if (res.status === 401) { window.location.href = 'login.php'; return; }
    const json = await res.json();

    if (json.success) {
      currentCustomers = json.data.items || [];
      renderCustomersTable(currentCustomers);
    } else {
      if (tbody) tbody.innerHTML = `<tr><td colspan="8" class="text-center py-8 text-rose-500">${escapeHtml(json.message)}</td></tr>`;
    }
  } catch (err) {
    if (tbody) tbody.innerHTML = `<tr><td colspan="8" class="text-center py-8 text-rose-500">Lỗi kết nối khách hàng.</td></tr>`;
  }
}

function renderCustomersTable(customers) {
  const tbody = document.getElementById('customersTableBody');
  if (!tbody) return;

  if (customers.length === 0) {
    tbody.innerHTML = `<tr><td colspan="8" class="text-center py-12 text-stone-400">Không tìm thấy khách hàng nào.</td></tr>`;
    return;
  }

  tbody.innerHTML = customers.map(u => {
    const spent = Number(u.total_spent) || 0;
    const ordersCount = Number(u.total_orders) || 0;
    let tier = '<span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-stone-100 text-stone-600">Khách Mới</span>';

    if (spent >= 3000000 || ordersCount >= 5) {
      tier = '<span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-amber-100 text-amber-800 border border-amber-300">👑 VIP Gold</span>';
    } else if (spent >= 1000000 || ordersCount >= 2) {
      tier = '<span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-100 text-rose-800">🌹 Thân Thiết</span>';
    }

    return `
      <tr class="hover:bg-stone-50 transition">
        <td class="py-3 px-4 font-mono font-bold text-stone-500">#${u.id}</td>
        <td class="py-3 px-4">
          <div class="font-bold text-stone-900">${escapeHtml(u.full_name)}</div>
          <div class="text-[10px] text-stone-400 font-mono">Đăng ký: ${escapeHtml(u.created_at ? u.created_at.substring(0, 10) : '')}</div>
        </td>
        <td class="py-3 px-4">
          <div class="text-stone-800">${escapeHtml(u.email)}</div>
          <div class="text-[11px] text-stone-500 font-mono">${escapeHtml(u.phone || 'Chưa cập nhật')}</div>
        </td>
        <td class="py-3 px-4 font-bold font-mono text-stone-900">${ordersCount} đơn</td>
        <td class="py-3 px-4 font-bold text-rose-600 font-mono">${formatMoney(spent)}</td>
        <td class="py-3 px-4">${tier}</td>
        <td class="py-3 px-4">
          <span class="px-2 py-0.5 rounded-full text-[10px] font-bold ${u.status === 'active' ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800'}">
            ${u.status === 'active' ? 'Hoạt động' : 'Bị khóa'}
          </span>
        </td>
        <td class="py-3 px-4 text-right whitespace-nowrap space-x-1">
          <button onclick="openCustomerModal(${u.id})" class="p-1.5 bg-stone-100 hover:bg-stone-200 text-stone-700 rounded-lg transition" title="Sửa khách hàng">
            <i class="ph ph-pencil-simple text-sm"></i>
          </button>
          <button onclick="handleToggleCustomer(${u.id}, '${u.status}')" class="px-2.5 py-1 bg-stone-100 hover:bg-stone-200 text-stone-700 rounded-lg text-xs font-semibold transition">
            ${u.status === 'active' ? 'Khóa' : 'Mở khóa'}
          </button>
          <button onclick="deleteAdminCustomer(${u.id}, '${escapeHtml(u.full_name)}')" class="p-1.5 bg-rose-50 hover:bg-rose-100 text-rose-600 rounded-lg transition" title="Xóa khách hàng">
            <i class="ph ph-trash text-sm"></i>
          </button>
        </td>
      </tr>
    `;
  }).join('');
}

async function handleToggleCustomer(id, currentStatus) {
  const newStatus = currentStatus === 'active' ? 'banned' : 'active';
  try {
    await fetch(`../api/admin/customers.php?id=${id}`, {
      method: 'PUT',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ status: newStatus })
    });
    loadAdminCustomers();
  } catch (e) {}
}

function openCustomerModal(id = null) {
  const modal = document.getElementById('customerCrudModal');
  if (!modal) return;
  const cust = id ? currentCustomers.find(c => Number(c.id) === Number(id)) : null;
  document.getElementById('customerModalTitle').textContent = cust ? `Sửa Khách Hàng #${cust.id}` : 'Thêm Khách Hàng Mới';
  document.getElementById('custIdInput').value = cust ? cust.id : '';
  document.getElementById('custNameInput').value = cust ? (cust.full_name || '') : '';
  document.getElementById('custEmailInput').value = cust ? (cust.email || '') : '';
  document.getElementById('custPhoneInput').value = cust ? (cust.phone || '') : '';
  document.getElementById('custStatusInput').value = cust ? (cust.status || 'active') : 'active';
  document.getElementById('custPasswordInput').value = '';
  modal.classList.remove('hidden');
}

function closeCustomerModal() {
  document.getElementById('customerCrudModal')?.classList.add('hidden');
}

async function handleSaveCustomer(e) {
  e.preventDefault();
  const id = document.getElementById('custIdInput').value;
  const payload = {
    full_name: document.getElementById('custNameInput').value.trim(),
    email: document.getElementById('custEmailInput').value.trim(),
    phone: document.getElementById('custPhoneInput').value.trim(),
    status: document.getElementById('custStatusInput').value,
    password: document.getElementById('custPasswordInput').value
  };
  try {
    const url = id ? `../api/admin/customers.php?id=${id}` : '../api/admin/customers.php';
    const res = await fetch(url, {
      method: id ? 'PUT' : 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload)
    });
    const json = await res.json();
    if (json.success) {
      showAdminToast(json.message || 'Lưu khách hàng thành công!', 'success');
      closeCustomerModal();
      loadAdminCustomers();
    } else {
      showAdminToast(json.message || 'Không thể lưu khách hàng.', 'error');
    }
  } catch (err) {
    showAdminToast('Lỗi kết nối máy chủ.', 'error');
  }
}

async function deleteAdminCustomer(id, name) {
  if (!confirm(`Xóa khách hàng "${name}" (#${id})?`)) return;
  try {
    const res = await fetch(`../api/admin/customers.php?id=${id}`, { method: 'DELETE' });
    const json = await res.json();
    if (json.success) {
      showAdminToast(json.message || 'Đã xóa khách hàng.', 'success');
      loadAdminCustomers();
    } else {
      showAdminToast(json.message || 'Không thể xóa khách hàng.', 'error');
    }
  } catch (err) {
    showAdminToast('Lỗi kết nối máy chủ.', 'error');
  }
}

function openReviewCrudModal(id = null) {
  const modal = document.getElementById('reviewCrudModal');
  if (!modal) return;
  const rev = id ? currentAdminReviews.find(r => Number(r.id) === Number(id)) : null;
  document.getElementById('reviewCrudModalTitle').textContent = rev ? `Sửa Đánh Giá #${rev.id}` : 'Thêm Đánh Giá Mới';
  document.getElementById('revCrudIdInput').value = rev ? rev.id : '';
  document.getElementById('revCrudProductRow').classList.toggle('hidden', !!rev);
  document.getElementById('revCrudProductIdInput').value = rev ? (rev.product_id || '') : '1';
  document.getElementById('revCrudNameInput').value = rev ? (rev.user_name || '') : '';
  document.getElementById('revCrudRatingInput').value = rev ? String(rev.rating || 5) : '5';
  document.getElementById('revCrudCommentInput').value = rev ? (rev.comment || '') : '';
  document.getElementById('revCrudStatusInput').value = rev ? (rev.moderation_status || 'approved') : 'approved';
  modal.classList.remove('hidden');
}

function closeReviewCrudModal() {
  document.getElementById('reviewCrudModal')?.classList.add('hidden');
}

async function handleSaveReviewCrud(e) {
  e.preventDefault();
  const id = document.getElementById('revCrudIdInput').value;
  const payload = {
    customer_name: document.getElementById('revCrudNameInput').value.trim(),
    rating: Number(document.getElementById('revCrudRatingInput').value || 5),
    comment: document.getElementById('revCrudCommentInput').value.trim(),
    status: document.getElementById('revCrudStatusInput').value
  };
  try {
    let res;
    if (id) {
      res = await fetch(`../api/admin/reviews.php?id=${id}`, {
        method: 'PUT',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload)
      });
    } else {
      payload.action = 'create';
      payload.product_id = Number(document.getElementById('revCrudProductIdInput').value || 0);
      res = await fetch('../api/admin/reviews.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload)
      });
    }
    const json = await res.json();
    if (json.success) {
      showAdminToast(json.message || 'Lưu đánh giá thành công!', 'success');
      closeReviewCrudModal();
      loadAdminReviews(currentReviewsPage);
    } else {
      showAdminToast(json.message || 'Không thể lưu đánh giá.', 'error');
    }
  } catch (err) {
    showAdminToast('Lỗi kết nối máy chủ.', 'error');
  }
}

async function deleteAdminReview(id) {
  if (!confirm(`Xóa vĩnh viễn đánh giá #${id}?`)) return;
  try {
    const res = await fetch(`../api/admin/reviews.php?id=${id}`, { method: 'DELETE' });
    const json = await res.json();
    if (json.success) {
      showAdminToast(json.message || 'Đã xóa đánh giá.', 'success');
      loadAdminReviews(currentReviewsPage);
    } else {
      showAdminToast(json.message || 'Không thể xóa đánh giá.', 'error');
    }
  } catch (err) {
    showAdminToast('Lỗi kết nối máy chủ.', 'error');
  }
}

async function acceptAdminOrder(orderId, orderCode) {
  if (!confirm(`Xác nhận tiếp nhận xử lý đơn hàng #${orderCode}?\nSau khi tiếp nhận, khách hàng sẽ không thể tự hủy đơn.`)) return;
  try {
    const res = await fetch('../api/admin/orders.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ action: 'accept_order', orderId })
    });
    const json = await res.json();
    if (json.success) {
      showAdminToast(json.message || `Đã tiếp nhận đơn #${orderCode}`, 'success');
      loadAdminOrders();
    } else {
      showAdminToast(json.message || 'Không thể tiếp nhận đơn.', 'error');
    }
  } catch (err) {
    showAdminToast('Lỗi kết nối máy chủ.', 'error');
  }
}

async function openCreateOrderModal() {
  const modal = document.getElementById('createOrderModal');
  const sel = document.getElementById('createOrderProductId');
  const dateInput = document.getElementById('createOrderDate');
  if (!modal || !sel) return;
  if (dateInput && !dateInput.value) dateInput.value = new Date().toISOString().slice(0, 10);
  sel.innerHTML = '<option value="">Đang tải sản phẩm...</option>';
  modal.classList.remove('hidden');
  try {
    const res = await fetch('../api/admin/products.php?limit=100');
    const json = await res.json();
    const items = json.data?.items || json.data || [];
    sel.innerHTML = items.filter(p => Number(p.stock_quantity || 0) > 0 && Number(p.is_active ?? 1) === 1)
      .map(p => `<option value="${p.id}">${escapeHtml(p.name)} (${formatMoney(p.price)} • Kho: ${p.stock_quantity})</option>`).join('')
      || '<option value="">Không còn sản phẩm khả dụng</option>';
  } catch (e) {
    sel.innerHTML = '<option value="">Lỗi tải danh sách sản phẩm</option>';
  }
}

function closeCreateOrderModal() {
  document.getElementById('createOrderModal')?.classList.add('hidden');
}

async function handleCreateOrderSubmit(e) {
  e.preventDefault();
  const payload = {
    action: 'create',
    product_id: Number(document.getElementById('createOrderProductId').value || 0),
    quantity: Number(document.getElementById('createOrderQty').value || 1),
    receiver_name: document.getElementById('createOrderReceiverName').value.trim(),
    receiver_phone: document.getElementById('createOrderReceiverPhone').value.trim(),
    receiver_address: document.getElementById('createOrderAddress').value.trim(),
    delivery_date: document.getElementById('createOrderDate').value,
    delivery_time_slot: document.getElementById('createOrderSlot').value,
    payment_method: document.getElementById('createOrderPayment').value,
    ribbon_message: document.getElementById('createOrderRibbon').value.trim(),
    notes: document.getElementById('createOrderNotes').value.trim()
  };
  try {
    const res = await fetch('../api/admin/orders.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload)
    });
    const json = await res.json();
    if (json.success) {
      showAdminToast(json.message || 'Đã tạo đơn hàng mới thành công!', 'success');
      closeCreateOrderModal();
      loadAdminOrders();
    } else {
      showAdminToast(json.message || 'Không thể tạo đơn hàng.', 'error');
    }
  } catch (err) {
    showAdminToast('Lỗi kết nối máy chủ.', 'error');
  }
}

function openEditOrderInfoModal(orderId) {
  const o = currentOrders.find(x => Number(x.id) === Number(orderId));
  if (!o) return;
  document.getElementById('editOrdIdInput').value = o.id;
  document.getElementById('editOrderInfoTitle').textContent = `Sửa Thông Tin Đơn #${o.order_code}`;
  document.getElementById('editOrdReceiverName').value = o.receiver_name || '';
  document.getElementById('editOrdReceiverPhone').value = o.receiver_phone || '';
  document.getElementById('editOrdAddress').value = o.receiver_address || '';
  document.getElementById('editOrdDate').value = o.delivery_date || '';
  document.getElementById('editOrdSlot').value = o.delivery_time_slot || '';
  document.getElementById('editOrdRibbon').value = o.ribbon_message || '';
  document.getElementById('editOrdCard').value = o.card_message || '';
  document.getElementById('editOrdNotes').value = o.notes || '';
  document.getElementById('editOrderInfoModal')?.classList.remove('hidden');
}

function closeEditOrderInfoModal() {
  document.getElementById('editOrderInfoModal')?.classList.add('hidden');
}

async function handleEditOrderInfoSubmit(e) {
  e.preventDefault();
  const payload = {
    action: 'edit_info',
    orderId: Number(document.getElementById('editOrdIdInput').value || 0),
    receiver_name: document.getElementById('editOrdReceiverName').value.trim(),
    receiver_phone: document.getElementById('editOrdReceiverPhone').value.trim(),
    receiver_address: document.getElementById('editOrdAddress').value.trim(),
    delivery_date: document.getElementById('editOrdDate').value,
    delivery_time_slot: document.getElementById('editOrdSlot').value.trim(),
    ribbon_message: document.getElementById('editOrdRibbon').value.trim(),
    card_message: document.getElementById('editOrdCard').value.trim(),
    notes: document.getElementById('editOrdNotes').value.trim()
  };
  try {
    const res = await fetch('../api/admin/orders.php', {
      method: 'PUT',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload)
    });
    const json = await res.json();
    if (json.success) {
      showAdminToast(json.message || 'Đã cập nhật thông tin đơn hàng!', 'success');
      closeEditOrderInfoModal();
      loadAdminOrders();
    } else {
      showAdminToast(json.message || 'Không thể cập nhật đơn hàng.', 'error');
    }
  } catch (err) {
    showAdminToast('Lỗi kết nối máy chủ.', 'error');
  }
}

function openDeleteOrderModal(id, orderCode) {
  document.getElementById('delOrdIdInput').value = id;
  document.getElementById('delOrdCodeInput').value = orderCode;
  document.getElementById('delOrdCodeDisplay').textContent = `#${orderCode}`;
  document.getElementById('delOrdReasonInput').value = '';
  document.getElementById('deleteOrderModal')?.classList.remove('hidden');
}

function closeDeleteOrderModal() {
  document.getElementById('deleteOrderModal')?.classList.add('hidden');
}

async function handleDeleteOrderSubmit(e) {
  e.preventDefault();
  const id = document.getElementById('delOrdIdInput').value;
  const orderCode = document.getElementById('delOrdCodeInput').value;
  const reason = document.getElementById('delOrdReasonInput').value.trim();
  if (reason.length < 3) {
    showAdminToast('Vui lòng nhập lý do xóa đơn hàng (ít nhất 3 ký tự).', 'error');
    return;
  }
  const btn = document.getElementById('delOrdSubmitBtn');
  btn.disabled = true;
  btn.textContent = 'Đang xóa...';
  try {
    const res = await fetch(`../api/admin/orders.php?id=${id}`, {
      method: 'DELETE',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ reason })
    });
    const json = await res.json();
    if (json.success) {
      closeDeleteOrderModal();
      loadAdminOrders();
      showAdminToast(json.message || `Đã xóa đơn #${orderCode}. Lý do: ${reason}`, 'success');
    } else {
      showAdminToast(json.message || 'Không thể xóa đơn hàng.', 'error');
    }
  } catch (err) {
    showAdminToast('Lỗi kết nối máy chủ.', 'error');
  } finally {
    btn.disabled = false;
    btn.textContent = 'Xác Nhận Xóa Đơn';
  }
}

// ==========================================================================
// 10B. PHÂN HỆ QUẢN LÝ TIN TỨC HOA
// ==========================================================================
let currentNewsPosts = [];
let currentNewsCategories = [];

async function loadAdminNews() {
  const q = document.getElementById('newsAdminSearch')?.value.trim() || '';
  const categoryId = document.getElementById('newsAdminCatFilter')?.value || '0';
  const status = document.getElementById('newsAdminStatusFilter')?.value || 'all';
  const tbody = document.getElementById('newsAdminTableBody');
  if (tbody) tbody.innerHTML = `<tr><td colspan="7" class="text-center py-8 text-stone-400">Đang tải bài viết...</td></tr>`;

  try {
    const params = new URLSearchParams({ q, category_id: categoryId, status });
    const res = await fetch(`../api/admin/news.php?${params.toString()}`);
    if (res.status === 401) { window.location.href = 'login.php'; return; }
    const json = await res.json();
    if (!json.success) return;

    currentNewsPosts = json.data || [];
    currentNewsCategories = json.categories || [];

    if (json.stats) {
      document.getElementById('statNewsTotal').textContent = json.stats.total || 0;
      document.getElementById('statNewsPublished').textContent = json.stats.published || 0;
      document.getElementById('statNewsFeatured').textContent = json.stats.featured || 0;
      document.getElementById('statNewsHidden').textContent = Number(json.stats.draft || 0) + Number(json.stats.hidden || 0);
    }

    const catFilter = document.getElementById('newsAdminCatFilter');
    const postCatSel = document.getElementById('newsPostCategoryInput');
    if (catFilter) {
      const prev = catFilter.value;
      catFilter.innerHTML = `<option value="0">Tất cả danh mục</option>` + currentNewsCategories.map(c => `<option value="${c.id}">${escapeHtml(c.name)}</option>`).join('');
      catFilter.value = prev;
    }
    if (postCatSel) {
      postCatSel.innerHTML = currentNewsCategories.map(c => `<option value="${c.id}">${escapeHtml(c.name)}</option>`).join('');
    }

    renderAdminNewsTable(currentNewsPosts);
  } catch (e) {
    if (tbody) tbody.innerHTML = `<tr><td colspan="7" class="text-center py-8 text-rose-500">Lỗi tải danh sách tin tức.</td></tr>`;
  }
}

function renderAdminNewsTable(posts) {
  const tbody = document.getElementById('newsAdminTableBody');
  if (!tbody) return;
  if (!posts.length) {
    tbody.innerHTML = `<tr><td colspan="7" class="text-center py-10 text-stone-400">Chưa có bài viết nào phù hợp.</td></tr>`;
    return;
  }
  const badgeMap = {
    published: 'bg-emerald-100 text-emerald-800',
    draft: 'bg-stone-100 text-stone-700',
    hidden: 'bg-amber-100 text-amber-800',
    deleted: 'bg-rose-100 text-rose-700'
  };
  tbody.innerHTML = posts.map(p => `
    <tr class="hover:bg-stone-50 transition">
      <td class="py-3 px-4 font-mono font-bold text-stone-500">#${p.id}</td>
      <td class="py-3 px-4">
        <div class="flex items-center space-x-3">
          <img src="../${escapeHtml(p.thumbnail || 'uploads/products/bouquets/PRD005/main.webp')}" class="w-11 h-11 rounded-xl object-cover border border-stone-200 shrink-0" />
          <div class="min-w-0 max-w-sm">
            <div class="font-bold text-stone-900 line-clamp-2 break-words leading-snug">${escapeHtml(p.title)}</div>
            <div class="text-[10px] text-stone-400 font-mono truncate mt-0.5">${escapeHtml(p.slug)}</div>
          </div>
        </div>
      </td>
      <td class="py-3 px-4"><span class="px-2 py-0.5 rounded-full bg-rose-50 text-rose-700 font-semibold">${escapeHtml(p.category_name)}</span></td>
      <td class="py-3 px-4">
        <button onclick="quickToggleNewsPost(${p.id}, {is_featured: ${Number(p.is_featured) === 1 ? 0 : 1}})" class="px-2 py-0.5 rounded-full text-[10px] font-bold border ${Number(p.is_featured) === 1 ? 'bg-amber-100 text-amber-800 border-amber-300' : 'bg-stone-50 text-stone-400 border-stone-200'}">
          ${Number(p.is_featured) === 1 ? '★ Nổi bật' : 'Thường'}
        </button>
      </td>
      <td class="py-3 px-4"><span class="px-2 py-0.5 rounded-full text-[10px] font-bold ${badgeMap[p.status] || 'bg-stone-100'}">${escapeHtml(p.status)}</span></td>
      <td class="py-3 px-4 font-mono text-[11px] text-stone-500">${escapeHtml((p.published_at || p.created_at || '').slice(0, 16))}</td>
      <td class="py-3 px-4 text-right whitespace-nowrap space-x-1">
        ${p.status === 'published'
          ? `<button onclick="quickToggleNewsPost(${p.id}, {status: 'hidden'})" class="px-2 py-1 bg-stone-100 hover:bg-stone-200 text-stone-700 rounded-lg text-[11px] font-semibold">Ẩn</button>`
          : `<button onclick="quickToggleNewsPost(${p.id}, {status: 'published'})" class="px-2 py-1 bg-emerald-50 hover:bg-emerald-100 text-emerald-700 rounded-lg text-[11px] font-semibold">Xuất bản</button>`}
        <button onclick="openNewsPostModal(${p.id})" class="p-1.5 bg-stone-100 hover:bg-stone-200 text-stone-700 rounded-lg"><i class="ph ph-pencil-simple text-sm"></i></button>
        <button onclick="softDeleteNewsPost(${p.id})" class="p-1.5 bg-rose-50 hover:bg-rose-100 text-rose-600 rounded-lg"><i class="ph ph-trash text-sm"></i></button>
      </td>
    </tr>
  `).join('');
}

function openNewsPostModal(id = null) {
  const modal = document.getElementById('newsPostModal');
  if (!modal) return;
  const p = id ? currentNewsPosts.find(x => Number(x.id) === Number(id)) : null;
  document.getElementById('newsPostModalTitle').textContent = p ? `Sửa Bài Viết #${p.id}` : 'Thêm Bài Viết Mới';
  document.getElementById('newsPostIdInput').value = p ? p.id : '';
  document.getElementById('newsPostTitleInput').value = p ? (p.title || '') : '';
  document.getElementById('newsPostCategoryInput').value = p ? String(p.category_id) : (currentNewsCategories[0]?.id || '1');
  document.getElementById('newsPostThumbInput').value = p ? (p.thumbnail || '') : 'uploads/products/bouquets/PRD005/main.webp';
  document.getElementById('newsPostStatusInput').value = p ? (p.status || 'published') : 'published';
  document.getElementById('newsPostExcerptInput').value = p ? (p.excerpt || '') : '';
  document.getElementById('newsPostContentInput').value = p ? (p.content || '') : '';
  document.getElementById('newsPostFeaturedInput').checked = !!(p && Number(p.is_featured) === 1);
  modal.classList.remove('hidden');
}

function closeNewsPostModal() {
  document.getElementById('newsPostModal')?.classList.add('hidden');
}

async function uploadNewsThumbnail(inputEl) {
  const file = inputEl.files?.[0];
  if (!file) return;
  const fd = new FormData();
  fd.append('image', file);
  try {
    const res = await fetch('../api/admin/upload.php', { method: 'POST', body: fd });
    const json = await res.json();
    if (json.success && json.url) {
      document.getElementById('newsPostThumbInput').value = json.url;
      showAdminToast('Đã upload ảnh đại diện bài viết!', 'success');
    } else {
      showAdminToast(json.message || 'Upload ảnh thất bại.', 'error');
    }
  } catch (e) {
    showAdminToast('Lỗi upload ảnh.', 'error');
  }
}

async function handleSaveNewsPost(e) {
  e.preventDefault();
  const id = document.getElementById('newsPostIdInput').value;
  const payload = {
    title: document.getElementById('newsPostTitleInput').value.trim(),
    category_id: Number(document.getElementById('newsPostCategoryInput').value || 1),
    thumbnail: document.getElementById('newsPostThumbInput').value.trim(),
    status: document.getElementById('newsPostStatusInput').value,
    excerpt: document.getElementById('newsPostExcerptInput').value.trim(),
    content: document.getElementById('newsPostContentInput').value.trim(),
    is_featured: document.getElementById('newsPostFeaturedInput').checked ? 1 : 0
  };
  try {
    const url = id ? `../api/admin/news.php?id=${id}` : '../api/admin/news.php';
    const res = await fetch(url, {
      method: id ? 'PUT' : 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload)
    });
    const json = await res.json();
    if (json.success) {
      showAdminToast(json.message || 'Đã lưu bài viết!', 'success');
      closeNewsPostModal();
      loadAdminNews();
    } else {
      showAdminToast(json.message || 'Không thể lưu bài viết.', 'error');
    }
  } catch (err) {
    showAdminToast('Lỗi kết nối máy chủ.', 'error');
  }
}

async function quickToggleNewsPost(id, patch) {
  const res = await fetch(`../api/admin/news.php?id=${id}`, {
    method: 'PUT',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(patch)
  });
  const json = await res.json();
  if (json.success) {
    showAdminToast(json.message || 'Đã cập nhật!', 'success');
    loadAdminNews();
  }
}

async function softDeleteNewsPost(id) {
  if (!confirm(`Chuyển bài viết #${id} vào thùng rác (xóa mềm)?`)) return;
  const res = await fetch(`../api/admin/news.php?id=${id}`, { method: 'DELETE' });
  const json = await res.json();
  if (json.success) {
    showAdminToast(json.message || 'Đã xóa mềm bài viết.', 'success');
    loadAdminNews();
  }
}

async function openNewsCategoryModal() {
  document.getElementById('newsCategoryModal')?.classList.remove('hidden');
  const res = await fetch('../api/admin/news.php?type=categories');
  const json = await res.json();
  const box = document.getElementById('newsCategoriesListBox');
  if (!box) return;
  box.innerHTML = (json.data || []).map(c => `
    <div class="flex items-center justify-between p-2.5 bg-stone-50 border border-stone-200 rounded-xl">
      <div>
        <strong class="text-stone-900">${escapeHtml(c.name)}</strong>
        <span class="block text-[10px] text-stone-400 font-mono">${escapeHtml(c.slug)} • ${c.post_count || 0} bài</span>
      </div>
      <button type="button" onclick="deleteNewsCategory(${c.id})" class="p-1.5 text-rose-600 hover:bg-rose-100 rounded-lg"><i class="ph ph-trash"></i></button>
    </div>
  `).join('');
}

function closeNewsCategoryModal() {
  document.getElementById('newsCategoryModal')?.classList.add('hidden');
}

async function handleSaveNewsCategory(e) {
  e.preventDefault();
  const name = document.getElementById('newNewsCatName').value.trim();
  if (!name) return;
  const res = await fetch('../api/admin/news.php?type=categories', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ name })
  });
  const json = await res.json();
  if (json.success) {
    document.getElementById('newNewsCatName').value = '';
    showAdminToast(json.message, 'success');
    openNewsCategoryModal();
    loadAdminNews();
  } else {
    showAdminToast(json.message || 'Lỗi thêm danh mục.', 'error');
  }
}

async function deleteNewsCategory(id) {
  const res = await fetch(`../api/admin/news.php?type=categories&id=${id}`, { method: 'DELETE' });
  const json = await res.json();
  if (json.success) {
    showAdminToast(json.message, 'success');
    openNewsCategoryModal();
    loadAdminNews();
  } else {
    showAdminToast(json.message || 'Không thể xóa danh mục.', 'error');
  }
}

// ==========================================================================
// 10C. PHÂN HỆ AI TỰ ĐỘNG CẬP NHẬT TIN TỨC HOA
// ==========================================================================
let currentAiNewsPosts = [];

async function loadAdminNewsAI() {
  try {
    const res = await fetch('../api/admin/news_ai.php');
    if (res.status === 401) { window.location.href = 'login.php'; return; }
    const json = await res.json();
    if (!json.success) return;

    const st = json.stats || {};
    document.getElementById('statAiTotal').textContent = st.total_ai || 0;
    document.getElementById('statAiPending').textContent = st.pending_review || 0;
    document.getElementById('statAiPublished').textContent = st.published || 0;
    document.getElementById('statAiRejected').textContent = st.rejected || 0;

    const cfg = json.settings || {};
    document.getElementById('statAiLastRun').textContent = cfg.last_run_at ? `${cfg.last_run_at}${cfg.last_error ? ' • Lỗi: ' + cfg.last_error : ' • OK'}` : 'Chưa chạy lần nào';

    const ks = json.api_key_status || {};
    const keyBadge = document.getElementById('statAiKeyBadge');
    if (keyBadge) {
      keyBadge.innerHTML = ks.configured
        ? `<span class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 font-bold">API Key (.env) sẵn sàng (${ks.has_gemini_key ? 'Gemini' : ''}${ks.has_gemini_key && ks.has_openai_key ? ' + ' : ''}${ks.has_openai_key ? 'OpenAI' : ''})</span>`
        : `<span class="px-2 py-0.5 rounded-full bg-rose-100 text-rose-800 font-bold">Chưa cấu hình GEMINI_API_KEY / OPENAI_API_KEY trong .env</span>`;
    }

    document.getElementById('aiAutoEnabledInput').checked = cfg.auto_enabled === '1';
    document.getElementById('aiPostsPerRunInput').value = cfg.posts_per_run || '3';
    document.getElementById('aiFrequencyInput').value = cfg.frequency_minutes || '360';
    document.getElementById('aiDailyLimitInput').value = cfg.daily_limit || '10';
    document.getElementById('aiProviderInput').value = cfg.ai_provider || 'gemini';
    document.getElementById('aiModelInput').value = cfg.ai_model || 'gemini-2.0-flash';
    try {
      const tArr = JSON.parse(cfg.selected_topics || '[]');
      document.getElementById('aiTopicsInput').value = Array.isArray(tArr) ? tArr.join(', ') : (cfg.selected_topics || '');
    } catch (e) {
      document.getElementById('aiTopicsInput').value = cfg.selected_topics || '';
    }

    // Sources
    const srcBox = document.getElementById('newsAiSourcesList');
    if (srcBox) {
      const srcs = json.sources || [];
      srcBox.innerHTML = srcs.map(s => `
        <div class="flex items-center justify-between gap-2 p-2.5 rounded-xl bg-stone-50 border border-stone-200">
          <div class="min-w-0 flex-1">
            <div class="flex items-center gap-2">
              <strong class="text-stone-900 truncate">${escapeHtml(s.name)}</strong>
              <span class="px-1.5 py-0.5 rounded bg-stone-200 text-[10px] font-bold uppercase">${escapeHtml(s.source_type)}</span>
              <span class="px-1.5 py-0.5 rounded text-[10px] font-bold ${Number(s.is_active) === 1 ? 'bg-emerald-100 text-emerald-800' : 'bg-stone-200 text-stone-500'}">${Number(s.is_active) === 1 ? 'Bật' : 'Tắt'}</span>
            </div>
            <p class="text-[10px] text-stone-400 font-mono truncate">${escapeHtml(s.url)}</p>
          </div>
          <button type="button" onclick="toggleNewsSource(${s.id}, ${Number(s.is_active) === 1 ? 0 : 1}, '${escapeHtml(s.name)}', '${escapeHtml(s.source_type)}', '${escapeHtml(s.url)}')" class="px-2 py-1 rounded-lg bg-white border border-stone-200 font-semibold">${Number(s.is_active) === 1 ? 'Tắt' : 'Bật'}</button>
          <button type="button" onclick="deleteNewsSource(${s.id})" class="p-1.5 text-rose-600 hover:bg-rose-100 rounded-lg"><i class="ph ph-trash"></i></button>
        </div>
      `).join('') || '<p class="text-stone-400 italic">Chưa có nguồn tin nào.</p>';
    }

    // AI Posts Queue
    currentAiNewsPosts = json.posts || [];
    const tbody = document.getElementById('newsAiPostsBody');
    if (tbody) {
      const badge = {
        pending_review: 'bg-amber-100 text-amber-800',
        draft: 'bg-stone-100 text-stone-700',
        published: 'bg-emerald-100 text-emerald-800',
        rejected: 'bg-rose-100 text-rose-800'
      };
      tbody.innerHTML = currentAiNewsPosts.map(p => `
        <tr class="hover:bg-stone-50">
          <td class="py-3 px-4 max-w-xs">
            <div class="font-bold text-stone-900 line-clamp-2 break-words">${escapeHtml(p.title)}</div>
            ${Number(p.image_missing) === 1 ? '<span class="text-[10px] text-amber-700 font-semibold">⚠ Thiếu ảnh đại diện</span>' : ''}
          </td>
          <td class="py-3 px-4 max-w-[180px]">
            <div class="font-semibold text-stone-700 truncate">${escapeHtml(p.source_name || '')}</div>
            ${p.source_url ? `<a href="${escapeHtml(p.source_url)}" target="_blank" rel="noopener" class="text-[10px] text-rose-600 hover:underline font-mono truncate block">Nguồn gốc ↗</a>` : ''}
          </td>
          <td class="py-3 px-4"><span class="px-2 py-0.5 rounded-full bg-rose-50 text-rose-700 font-semibold">${escapeHtml(p.category_name)}</span></td>
          <td class="py-3 px-4 font-mono text-[11px] text-stone-500">${escapeHtml((p.created_at || '').slice(0, 16))}</td>
          <td class="py-3 px-4"><span class="px-2 py-0.5 rounded-full text-[10px] font-bold ${badge[p.status] || 'bg-stone-100'}">${escapeHtml(p.status)}</span></td>
          <td class="py-3 px-4 text-right whitespace-nowrap space-x-1">
            <button onclick="previewAiNewsPost(${p.id})" class="px-2 py-1 bg-stone-100 hover:bg-stone-200 rounded-lg font-semibold">Xem</button>
            <button onclick="editAiPostInNewsModal(${p.id})" class="px-2 py-1 bg-stone-100 hover:bg-stone-200 rounded-lg font-semibold">Sửa</button>
            ${p.status !== 'published' ? `<button onclick="approveAiNewsPost(${p.id})" class="px-2.5 py-1 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg font-bold">Duyệt</button>` : ''}
            ${p.status !== 'rejected' ? `<button onclick="rejectAiNewsPost(${p.id})" class="px-2.5 py-1 bg-rose-50 hover:bg-rose-100 text-rose-700 rounded-lg font-semibold">Từ chối</button>` : ''}
          </td>
        </tr>
      `).join('') || `<tr><td colspan="6" class="text-center py-8 text-stone-400">Chưa có bài viết AI nào được tạo.</td></tr>`;
    }

    // Logs
    const logBox = document.getElementById('newsAiLogsBox');
    if (logBox) {
      logBox.innerHTML = (json.logs || []).map(l => `
        <div class="p-2 rounded-lg border ${l.level === 'error' ? 'bg-rose-50 border-rose-200 text-rose-800' : 'bg-stone-50 border-stone-200 text-stone-700'}">
          [${escapeHtml(l.created_at)}] <strong>${escapeHtml(l.level.toUpperCase())}</strong> ${l.source_name ? `(${escapeHtml(l.source_name)})` : ''}: ${escapeHtml(l.message)}
        </div>
      `).join('') || '<p class="text-stone-400">Chưa có nhật ký chạy.</p>';
    }
  } catch (e) {
    showAdminToast('Lỗi tải dữ liệu AI Tin tức.', 'error');
  }
}

async function handleSaveNewsAiSettings(e) {
  e.preventDefault();
  const topics = document.getElementById('aiTopicsInput').value.split(',').map(s => s.trim()).filter(Boolean);
  const res = await fetch('../api/admin/news_ai.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({
      action: 'save_settings',
      auto_enabled: document.getElementById('aiAutoEnabledInput').checked ? 1 : 0,
      posts_per_run: Number(document.getElementById('aiPostsPerRunInput').value || 3),
      frequency_minutes: Number(document.getElementById('aiFrequencyInput').value || 360),
      daily_limit: Number(document.getElementById('aiDailyLimitInput').value || 10),
      ai_provider: document.getElementById('aiProviderInput').value,
      ai_model: document.getElementById('aiModelInput').value.trim(),
      selected_topics: topics
    })
  });
  const json = await res.json();
  showAdminToast(json.message || 'Đã lưu cấu hình AI.', json.success ? 'success' : 'error');
}

async function handleAddNewsSource(e) {
  e.preventDefault();
  const res = await fetch('../api/admin/news_ai.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({
      action: 'save_source',
      name: document.getElementById('srcNameInput').value.trim(),
      source_type: document.getElementById('srcTypeInput').value,
      url: document.getElementById('srcUrlInput').value.trim(),
      is_active: 1
    })
  });
  const json = await res.json();
  if (json.success) {
    document.getElementById('srcNameInput').value = '';
    document.getElementById('srcUrlInput').value = '';
    showAdminToast(json.message, 'success');
    loadAdminNewsAI();
  } else {
    showAdminToast(json.message || 'Không thể thêm nguồn tin.', 'error');
  }
}

async function toggleNewsSource(id, nextActive, name, type, url) {
  const res = await fetch('../api/admin/news_ai.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ action: 'save_source', id, name, source_type: type, url, is_active: nextActive })
  });
  const json = await res.json();
  if (json.success) loadAdminNewsAI();
}

async function deleteNewsSource(id) {
  if (!confirm('Xóa nguồn tin này?')) return;
  const res = await fetch('../api/admin/news_ai.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ action: 'delete_source', id })
  });
  const json = await res.json();
  if (json.success) loadAdminNewsAI();
}

async function triggerNewsAiRunNow(btn) {
  if (btn) { btn.disabled = true; btn.innerHTML = 'Đang chạy...'; }
  try {
    const res = await fetch('../api/admin/news_ai.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ action: 'run_now' })
    });
    const json = await res.json();
    if (json.success) {
      showAdminToast(`Hoàn tất: tạo ${json.posts_created || 0} bài, bỏ qua trùng ${json.duplicates_skipped || 0}.`, json.error_message ? 'warning' : 'success');
      loadAdminNewsAI();
    } else {
      showAdminToast(json.message || 'Chạy thu thập thất bại.', 'error');
    }
  } finally {
    if (btn) { btn.disabled = false; btn.innerHTML = '<i class="ph ph-play"></i><span>Chạy Thu Thập Ngay</span>'; }
  }
}

function previewAiNewsPost(id) {
  const p = currentAiNewsPosts.find(x => Number(x.id) === Number(id));
  if (!p) return;
  document.getElementById('aiPreviewTitle').textContent = p.title || '';
  document.getElementById('aiPreviewMeta').innerHTML = `Danh mục: <strong>${escapeHtml(p.category_name)}</strong> • Nguồn: ${escapeHtml(p.source_name || '')} • Từ khóa SEO: <em>${escapeHtml(p.seo_keywords || '')}</em>`;
  document.getElementById('aiPreviewBody').innerHTML = p.content || '';
  document.getElementById('newsAiPreviewModal').classList.remove('hidden');
}

function editAiPostInNewsModal(id) {
  const p = currentAiNewsPosts.find(x => Number(x.id) === Number(id));
  if (!p) return;
  currentNewsPosts = currentAiNewsPosts;
  if (!currentNewsCategories.length) {
    loadAdminNews().then(() => openNewsPostModal(id));
  } else {
    openNewsPostModal(id);
  }
}

async function approveAiNewsPost(id) {
  const res = await fetch('../api/admin/news_ai.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ action: 'approve_post', post_id: id })
  });
  const json = await res.json();
  showAdminToast(json.message || 'Đã duyệt!', json.success ? 'success' : 'error');
  loadAdminNewsAI();
}

async function rejectAiNewsPost(id) {
  const reason = prompt('Nhập lý do từ chối bài viết AI:', 'Nội dung chưa phù hợp với phong cách Bloomora');
  if (reason === null) return;
  const res = await fetch('../api/admin/news_ai.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ action: 'reject_post', post_id: id, reason })
  });
  const json = await res.json();
  showAdminToast(json.message || 'Đã từ chối!', json.success ? 'success' : 'error');
  loadAdminNewsAI();
}

// ==========================================================================
// 11. PHÂN HỆ BÁO CÁO
// ==========================================================================
async function loadReportsData() {
  try {
    const res = await fetch('../api/admin/stats.php');
    const json = await res.json();
    if (!json.success) return;

    const { kpis, paymentDist, statusDist } = json.data;
    const netRev = Number(kpis.totalRevenue) || 0;
    const totalOrders = Number(kpis.totalOrders) || 0;
    const completedOrders = Number(kpis.completedOrders) || 0;

    document.getElementById('repNetRevenue').textContent = formatMoney(netRev);
    const aov = totalOrders > 0 ? Math.round(netRev / totalOrders) : 0;
    document.getElementById('repAOV').textContent = formatMoney(aov);

    const successRate = totalOrders > 0 ? Math.round((completedOrders / totalOrders) * 100) : 100;
    document.getElementById('repSuccessRate').textContent = `${successRate}%`;

    // Bảng thống kê kênh thanh toán
    const payTable = document.getElementById('repPaymentTable');
    if (payTable) {
      payTable.innerHTML = `
        <table class="w-full text-left text-xs">
          <thead class="bg-stone-50 text-[11px] text-stone-400 uppercase">
            <tr>
              <th class="py-2.5 px-3">Phương Thức</th>
              <th class="py-2.5 px-3 text-center">Số Giao Dịch</th>
              <th class="py-2.5 px-3 text-right">Tổng Tiền</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-stone-100">
            ${paymentDist.map(p => `
              <tr>
                <td class="py-2 px-3 font-semibold text-stone-800 uppercase">${escapeHtml(p.payment_method)}</td>
                <td class="py-2 px-3 text-center font-mono">${p.count}</td>
                <td class="py-2 px-3 text-right font-bold font-mono text-stone-900">${formatMoney(p.total)}</td>
              </tr>
            `).join('')}
          </tbody>
        </table>
      `;
    }

    // Bảng thống kê trạng thái
    const stTable = document.getElementById('repStatusTable');
    if (stTable) {
      stTable.innerHTML = `
        <table class="w-full text-left text-xs">
          <thead class="bg-stone-50 text-[11px] text-stone-400 uppercase">
            <tr>
              <th class="py-2.5 px-3">Trạng Thái Đơn</th>
              <th class="py-2.5 px-3 text-center">Số Lượng Đơn</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-stone-100">
            <tr><td class="py-2 px-3">1. Tiếp nhận</td><td class="py-2 px-3 text-center font-mono">${statusDist.received || 0}</td></tr>
            <tr><td class="py-2 px-3">2. Đang cắm hoa</td><td class="py-2 px-3 text-center font-mono">${statusDist.preparing || 0}</td></tr>
            <tr><td class="py-2 px-3">3. Đã duyệt ảnh QC</td><td class="py-2 px-3 text-center font-mono">${statusDist.photo_ready || 0}</td></tr>
            <tr><td class="py-2 px-3">4. Đang giao hàng</td><td class="py-2 px-3 text-center font-mono">${statusDist.delivering || 0}</td></tr>
            <tr><td class="py-2 px-3 font-bold text-emerald-700">5. Giao hoàn tất</td><td class="py-2 px-3 text-center font-mono font-bold text-emerald-700">${statusDist.completed || 0}</td></tr>
            <tr><td class="py-2 px-3 font-bold text-rose-600">Đã hủy đơn</td><td class="py-2 px-3 text-center font-mono font-bold text-rose-600">${statusDist.cancelled || 0}</td></tr>
          </tbody>
        </table>
      `;
    }
  } catch (e) {}
}

function printReportSummary() {
  window.print();
}

// ==========================================================================
// 12. PHÂN HỆ NHÂN SỰ & PHÂN QUYỀN (RBAC)
// ==========================================================================
async function loadAdminStaff() {
  const tbody = document.getElementById('staffTableBody');
  if (tbody) tbody.innerHTML = `<tr><td colspan="7" class="text-center py-10 text-stone-400">Đang tải danh sách nhân sự...</td></tr>`;

  try {
    const res = await fetch('../api/admin/staff.php');
    if (res.status === 401) { window.location.href = 'login.php'; return; }
    const json = await res.json();

    if (json.success) {
      currentStaff = json.data || [];
      renderStaffTable(currentStaff);
    } else {
      if (tbody) tbody.innerHTML = `<tr><td colspan="7" class="text-center py-8 text-rose-500">${escapeHtml(json.message)}</td></tr>`;
    }
  } catch (err) {
    if (tbody) tbody.innerHTML = `<tr><td colspan="7" class="text-center py-8 text-rose-500">Lỗi kết nối nhân sự.</td></tr>`;
  }
}

function renderStaffTable(staff) {
  const tbody = document.getElementById('staffTableBody');
  if (!tbody) return;

  const roleBadges = {
    'admin': 'bg-rose-100 text-rose-800 border-rose-200',
    'manager': 'bg-purple-100 text-purple-800 border-purple-200',
    'florist': 'bg-amber-100 text-amber-800 border-amber-200',
    'shipper': 'bg-blue-100 text-blue-800 border-blue-200',
    'warehouse': 'bg-teal-100 text-teal-800 border-teal-200',
    'staff': 'bg-stone-100 text-stone-700 border-stone-200'
  };

  tbody.innerHTML = staff.map(u => {
    const badgeCls = roleBadges[u.role_name] || 'bg-stone-100 text-stone-700';
    return `
      <tr class="hover:bg-stone-50 transition">
        <td class="py-3 px-4">
          <div class="font-bold text-stone-900">${escapeHtml(u.full_name)}</div>
          <div class="text-[10px] text-stone-400 font-mono">Tạo lúc: ${escapeHtml(u.created_at ? u.created_at.substring(0, 10) : '')}</div>
        </td>
        <td class="py-3 px-4 font-mono text-stone-800">${escapeHtml(u.email)}</td>
        <td class="py-3 px-4 font-mono text-stone-600">${escapeHtml(u.phone || '---')}</td>
        <td class="py-3 px-4">
          <span class="px-2.5 py-1 rounded-full text-[11px] font-bold border ${badgeCls}">
            ${escapeHtml(u.role_name.toUpperCase())}
          </span>
        </td>
        <td class="py-3 px-4 text-stone-600 text-[11px]">
          ${escapeHtml(u.role_desc || 'Thao tác nghiệp vụ')}
        </td>
        <td class="py-3 px-4">
          <span class="px-2 py-0.5 rounded-full text-[10px] font-bold ${u.status === 'active' ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800'}">
            ${u.status === 'active' ? 'Hoạt động' : 'Đã khóa'}
          </span>
        </td>
        <td class="py-3 px-4 text-right whitespace-nowrap space-x-1">
          <button onclick="openStaffModal(${u.id})" class="p-1.5 bg-stone-100 hover:bg-stone-200 text-stone-700 rounded-lg transition" title="Sửa thông tin / Đổi mật khẩu">
            <i class="ph ph-pencil-simple text-sm"></i>
          </button>
          <button onclick="handleToggleStaffStatus(${u.id}, '${u.status}')" class="p-1.5 bg-stone-100 hover:bg-rose-100 text-stone-600 hover:text-rose-600 rounded-lg transition" title="Khóa/Mở khóa">
            <i class="ph ph-lock text-sm"></i>
          </button>
        </td>
      </tr>
    `;
  }).join('');
}

function openStaffModal(staffId = null) {
  const modal = document.getElementById('staffModal');
  const title = document.getElementById('staffModalTitle');
  const passLabel = document.getElementById('staffPasswordLabel');

  if (staffId) {
    const u = currentStaff.find(x => x.id == staffId);
    if (!u) return;
    title.textContent = `Chỉnh Sửa Nhân Sự: ${u.full_name}`;
    passLabel.textContent = 'Mật Khẩu Mới (Bỏ trống nếu giữ nguyên):';
    document.getElementById('staffEditId').value = u.id;
    document.getElementById('staffName').value = u.full_name;
    document.getElementById('staffEmail').value = u.email;
    document.getElementById('staffEmail').disabled = true;
    document.getElementById('staffPhone').value = u.phone || '';
    document.getElementById('staffRoleId').value = u.role_id;
    document.getElementById('staffPassword').value = '';
  } else {
    title.textContent = 'Cấp Tài Khoản Nhân Sự Mới';
    passLabel.textContent = 'Mật Khẩu Khởi Tạo *';
    document.getElementById('staffEditId').value = '';
    document.getElementById('staffName').value = '';
    document.getElementById('staffEmail').value = '';
    document.getElementById('staffEmail').disabled = false;
    document.getElementById('staffPhone').value = '';
    document.getElementById('staffRoleId').value = '2';
    document.getElementById('staffPassword').value = 'staff123';
  }

  modal.classList.remove('hidden');
}

function closeStaffModal() {
  document.getElementById('staffModal').classList.add('hidden');
}

async function handleStaffSubmit(e) {
  e.preventDefault();
  const id = document.getElementById('staffEditId').value;
  const isEdit = id !== '';
  const payload = {
    full_name: document.getElementById('staffName').value.trim(),
    email: document.getElementById('staffEmail').value.trim(),
    phone: document.getElementById('staffPhone').value.trim(),
    role_id: parseInt(document.getElementById('staffRoleId').value, 10),
  };

  const pass = document.getElementById('staffPassword').value;
  if (isEdit) {
    if (pass) payload.new_password = pass;
  } else {
    payload.password = pass;
  }

  try {
    const url = isEdit ? `../api/admin/staff.php?id=${id}` : '../api/admin/staff.php';
    const method = isEdit ? 'PUT' : 'POST';
    const res = await fetch(url, {
      method,
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload)
    });
    const json = await res.json();
    if (json.success) {
      alert(json.message);
      closeStaffModal();
      loadAdminStaff();
    } else {
      alert('Lỗi: ' + json.message);
    }
  } catch (err) {
    alert('Lỗi kết nối máy chủ.');
  }
}

async function handleToggleStaffStatus(id, currentStatus) {
  const newStatus = currentStatus === 'active' ? 'inactive' : 'active';
  try {
    await fetch(`../api/admin/staff.php?id=${id}`, {
      method: 'PUT',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ status: newStatus })
    });
    loadAdminStaff();
  } catch (e) {}
}

// ==========================================================================
// 13. PHÂN HỆ CÀI ĐẶT & NHẬT KÝ HỆ THỐNG
// ==========================================================================
async function loadStoreSettings() {
  try {
    const res = await fetch('../api/admin/settings.php');
    if (res.status === 401) { window.location.href = 'login.php'; return; }
    const json = await res.json();

    if (json.success) {
      const s = json.data;
      if (s.store_name) document.getElementById('cfg_store_name').value = s.store_name.value || '';
      if (s.store_hotline) document.getElementById('cfg_store_hotline').value = s.store_hotline.value || '';
      if (s.store_address) document.getElementById('cfg_store_address').value = s.store_address.value || '';
      if (s.store_email) document.getElementById('cfg_store_email').value = s.store_email.value || '';
      if (s.store_opening_hours) document.getElementById('cfg_store_opening_hours').value = s.store_opening_hours.value || '';
      if (s.vietqr_bank_id) document.getElementById('cfg_vietqr_bank_id').value = s.vietqr_bank_id.value || '';
      if (s.vietqr_account_no) document.getElementById('cfg_vietqr_account_no').value = s.vietqr_account_no.value || '';
      if (s.vietqr_account_name) document.getElementById('cfg_vietqr_account_name').value = s.vietqr_account_name.value || '';
      if (s.momo_phone) document.getElementById('cfg_momo_phone').value = s.momo_phone.value || '';
    }
  } catch (e) {}
}

async function saveStoreSettings() {
  const payload = {
    store_name: document.getElementById('cfg_store_name').value.trim(),
    store_hotline: document.getElementById('cfg_store_hotline').value.trim(),
    store_address: document.getElementById('cfg_store_address').value.trim(),
    store_email: document.getElementById('cfg_store_email').value.trim(),
    store_opening_hours: document.getElementById('cfg_store_opening_hours').value.trim(),
    vietqr_bank_id: document.getElementById('cfg_vietqr_bank_id').value.trim(),
    vietqr_account_no: document.getElementById('cfg_vietqr_account_no').value.trim(),
    vietqr_account_name: document.getElementById('cfg_vietqr_account_name').value.trim(),
    momo_phone: document.getElementById('cfg_momo_phone').value.trim(),
  };

  try {
    const res = await fetch('../api/admin/settings.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload)
    });
    const json = await res.json();
    if (json.success) {
      alert(json.message);
    } else {
      alert('Lỗi: ' + json.message);
    }
  } catch (e) {
    alert('Lỗi lưu cài đặt.');
  }
}

async function loadActivityLogs() {
  const mod = document.getElementById('logModuleFilter')?.value || 'all';
  const tbody = document.getElementById('logsTableBody');
  if (tbody) tbody.innerHTML = `<tr><td colspan="6" class="text-center py-10 text-stone-400">Đang tải nhật ký kiểm toán...</td></tr>`;

  try {
    const q = new URLSearchParams({ module: mod, limit: 30 });
    const res = await fetch(`../api/admin/logs.php?${q.toString()}`);
    const json = await res.json();

    if (json.success) {
      renderActivityLogsTable(json.data.items || []);
    } else {
      if (tbody) tbody.innerHTML = `<tr><td colspan="6" class="text-center py-8 text-rose-500">${escapeHtml(json.message)}</td></tr>`;
    }
  } catch (e) {
    if (tbody) tbody.innerHTML = `<tr><td colspan="6" class="text-center py-8 text-rose-500">Lỗi kết nối nhật ký.</td></tr>`;
  }
}

function renderActivityLogsTable(logs) {
  const tbody = document.getElementById('logsTableBody');
  if (!tbody) return;

  if (logs.length === 0) {
    tbody.innerHTML = `<tr><td colspan="6" class="text-center py-12 text-stone-400">Chưa có nhật ký hoạt động nào được ghi nhận.</td></tr>`;
    return;
  }

  tbody.innerHTML = logs.map(l => {
    return `
      <tr class="hover:bg-stone-50 transition">
        <td class="py-2.5 px-4 font-mono text-stone-400 text-[11px] whitespace-nowrap">${escapeHtml(l.created_at)}</td>
        <td class="py-2.5 px-4 font-semibold text-stone-900 whitespace-nowrap">
          ${escapeHtml(l.user_name || 'Hệ thống')}
          <span class="block text-[10px] text-stone-400 font-normal">${escapeHtml(l.user_email || '')}</span>
        </td>
        <td class="py-2.5 px-4">
          <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-stone-100 text-stone-700 uppercase">
            ${escapeHtml(l.module)}
          </span>
        </td>
        <td class="py-2.5 px-4 font-mono font-semibold text-rose-600">${escapeHtml(l.action)}</td>
        <td class="py-2.5 px-4 text-stone-700 max-w-sm truncate" title="${escapeHtml(l.details || '')}">
          ${escapeHtml(l.details || '')}
        </td>
        <td class="py-2.5 px-4 font-mono text-stone-400 text-[11px]">${escapeHtml(l.ip_address || '127.0.0.1')}</td>
      </tr>
    `;
  }).join('');
}

// Lightbox
function openAdminLightbox(imgUrl) {
  const modal = document.getElementById('adminLightboxModal');
  const img = document.getElementById('adminLightboxImg');
  if (modal && img) {
    img.src = imgUrl;
    modal.classList.remove('hidden');
  }
}

function closeAdminLightbox() {
  const modal = document.getElementById('adminLightboxModal');
  if (modal) modal.classList.add('hidden');
}

// Logout
async function handleAdminLogout() {
  if (!confirm('Đăng xuất khỏi hệ thống Bloomora Admin?')) return;
  try {
    await fetch('../api/auth/logout.php', { method: 'POST' });
  } catch (e) {}
  window.location.href = 'login.php';
}

// ==========================================================================
// 5C. PHÂN HỆ QUẢN LÝ THƯ VIỆN HÌNH ẢNH & BẢN QUYỀN
// ==========================================================================
let adminImagesCache = [];
let adminMissingProductsCache = [];
let adminImagesProductsList = [];
let adminImagesCategoriesList = [];
let imgSearchTimer = null;

function resolveAdminImgSrc(path) {
  const p = String(path || '').trim();
  if (!p) return '';
  if (/^https?:\/\//i.test(p) || p.startsWith('data:')) return p;
  if (p.startsWith('../') || p.startsWith('/')) return p;
  return '../' + p;
}

function debounceLoadImages() {
  clearTimeout(imgSearchTimer);
  imgSearchTimer = setTimeout(() => loadAdminImagesLibrary(), 300);
}

async function ensureAdminCategoriesForImageFilter() {
  if (adminImagesCategoriesList.length > 0) return adminImagesCategoriesList;
  try {
    const res = await fetch('../api/admin/categories.php?all=1');
    const json = await res.json();
    if (json.success && Array.isArray(json.data)) {
      adminImagesCategoriesList = json.data;
    }
  } catch (e) {}
  return adminImagesCategoriesList;
}

function getSelectedImageCategoryIds(catIdNum) {
  if (!catIdNum || catIdNum <= 0) return [];
  const ids = [catIdNum];
  adminImagesCategoriesList.forEach(c => {
    if (Number(c.parent_id) === catIdNum) ids.push(Number(c.id));
  });
  return ids;
}

async function populateImageCategoryFilter() {
  const cats = await ensureAdminCategoriesForImageFilter();
  const catSel = document.getElementById('imgCategoryFilter');
  if (!catSel) return;
  const prev = catSel.value || '0';
  catSel.innerHTML = '<option value="0">Tất cả danh mục</option>' + cats.map(c =>
    `<option value="${c.id}">${c.parent_id ? '↳ ' : ''}${escapeHtml(c.name)}${c.status === 'hidden' ? ' (Đã ẩn)' : ''}</option>`
  ).join('');
  if ([...catSel.options].some(o => o.value === prev)) {
    catSel.value = prev;
  } else {
    catSel.value = '0';
  }
}

async function ensureAdminProductsForImageSelect() {
  if (adminImagesProductsList.length > 0) return adminImagesProductsList;
  try {
    const res = await fetch('../api/admin/products.php?limit=200&sort=id_asc');
    const json = await res.json();
    if (json.success && json.data && Array.isArray(json.data.items)) {
      adminImagesProductsList = json.data.items;
    }
  } catch (e) {}
  return adminImagesProductsList;
}

async function populateImageProductDropdowns() {
  await populateImageCategoryFilter();
  const prods = await ensureAdminProductsForImageSelect();
  const filterSel = document.getElementById('imgProductFilter');
  const bulkSel = document.getElementById('bulkImgProdSelect');
  const selectedCatId = Number(document.getElementById('imgCategoryFilter')?.value || '0');
  const allowedCatIds = getSelectedImageCategoryIds(selectedCatId);

  const filteredProds = (selectedCatId > 0)
    ? prods.filter(p => allowedCatIds.includes(Number(p.category_id)))
    : prods;

  if (filterSel) {
    const prev = filterSel.value || '0';
    filterSel.innerHTML = '<option value="0">Tất cả sản phẩm</option>' + filteredProds.map(p =>
      `<option value="${p.id}">PRD${String(p.id).padStart(3, '0')} • ${escapeHtml(p.sku)} - ${escapeHtml(p.name)}</option>`
    ).join('');
    filterSel.value = [...filterSel.options].some(o => o.value === prev) ? prev : '0';
  }
  if (bulkSel) {
    const prev = bulkSel.value || '';
    bulkSel.innerHTML = '<option value="">-- Chọn sản phẩm --</option>' + prods.map(p =>
      `<option value="${p.id}">PRD${String(p.id).padStart(3, '0')} • ${escapeHtml(p.sku)} - ${escapeHtml(p.name)}</option>`
    ).join('');
    if (prev) bulkSel.value = prev;
  }
}

function onImgCategoryFilterChange() {
  const prodSel = document.getElementById('imgProductFilter');
  if (prodSel) {
    // Đặt lại bộ lọc sản phẩm về Tất cả để khớp danh mục mới chọn
    prodSel.value = '0';
  }
  loadAdminImagesLibrary();
}

async function loadAdminImagesLibrary() {
  await populateImageProductDropdowns();
  const filterStatus = document.getElementById('imgFilterStatus')?.value || 'all';
  const catId = document.getElementById('imgCategoryFilter')?.value || '0';
  const prodId = document.getElementById('imgProductFilter')?.value || '0';
  const search = document.getElementById('imgSearchInput')?.value.trim() || '';

  const params = new URLSearchParams({ filter: filterStatus });
  if (Number(catId) > 0) params.set('category_id', catId);
  if (Number(prodId) > 0) params.set('product_id', prodId);
  if (search) params.set('search', search);

  const grid = document.getElementById('imagesLibraryGrid');
  if (grid) {
    grid.innerHTML = '<div class="col-span-full py-12 text-center text-xs text-stone-400">Đang tải thư viện hình ảnh...</div>';
  }

  try {
    const res = await fetch(`../api/admin/images.php?${params.toString()}`);
    const json = await res.json();
    if (!json.success) {
      showAdminToast(json.message || 'Không thể tải thư viện ảnh.', 'error');
      return;
    }
    adminImagesCache = Array.isArray(json.data) ? json.data : [];
    adminMissingProductsCache = Array.isArray(json.missing_products) ? json.missing_products : [];
    const audit = json.audit || {};

    const elTotal = document.getElementById('imgStatTotal');
    const elMain = document.getElementById('imgStatMainOk');
    const elDet = document.getElementById('imgStatDetailOk');
    const elIss = document.getElementById('imgStatIssues');
    const elUnv = document.getElementById('imgStatUnverified');
    if (elTotal) elTotal.textContent = `${audit.total_products ?? 0} SP / ${audit.total_images ?? 0} ảnh`;
    if (elMain) elMain.textContent = `${audit.with_primary_image ?? 0}/${audit.total_products ?? 0} SP`;
    if (elDet) elDet.textContent = `${audit.with_sufficient_details ?? 0}/${audit.total_products ?? 0} SP`;
    if (elIss) elIss.textContent = `${audit.duplicate_hash_groups ?? 0} trùng • ${(audit.broken_image_count ?? 0) + (audit.hotlink_image_count ?? 0)} lỗi/hotlink`;
    if (elUnv) elUnv.textContent = `${audit.unverified_license_count ?? 0} ảnh`;

    renderAdminImagesGrid();
    renderMissingImagesProducts();
  } catch (e) {
    console.error('Lỗi loadAdminImagesLibrary:', e);
    showAdminToast('Lỗi kết nối khi tải thư viện hình ảnh.', 'error');
  }
}

function renderAdminImagesGrid() {
  const grid = document.getElementById('imagesLibraryGrid');
  if (!grid) return;

  if (adminImagesCache.length === 0) {
    grid.innerHTML = '<div class="col-span-full py-12 text-center text-xs text-stone-400">Không có hình ảnh nào phù hợp bộ lọc hiện tại.</div>';
    return;
  }

  grid.innerHTML = adminImagesCache.map(img => {
    const previewSrc = resolveAdminImgSrc(img.thumbnail_path || img.image_path);
    const fullSrc = resolveAdminImgSrc(img.image_path);
    const sizeKB = img.file_size ? Math.round(Number(img.file_size) / 1024) + ' KB' : '--';
    const dimStr = (img.width && img.height) ? `${img.width}x${img.height}` : '--';
    const isMain = Number(img.is_primary) === 1 || img.image_type === 'main';

    return `
      <div class="bg-stone-50/70 rounded-2xl border ${img.is_broken ? 'border-rose-300 bg-rose-50/40' : 'border-stone-200'} overflow-hidden flex flex-col justify-between">
        <div>
          <div class="relative aspect-square bg-stone-100 overflow-hidden cursor-pointer group" onclick="openAdminLightbox('${escapeHtml(fullSrc)}')">
            <img src="${escapeHtml(previewSrc)}" alt="${escapeHtml(img.alt_text || img.product_name)}"
                 onerror="this.onerror=null;this.src='data:image/svg+xml;utf8,<svg xmlns=%22http://www.w3.org/2000/svg%22 width=%22400%22 height=%22400%22><rect width=%22400%22 height=%22400%22 fill=%22%23f5f5f4%22/><text x=%2250%25%22 y=%2250%25%22 dominant-baseline=%22middle%22 text-anchor=%22middle%22 fill=%22%23a8a29e%22 font-size=%2214%22>Ảnh lỗi / Chưa tải được</text></svg>';"
                 class="w-full h-full object-cover group-hover:scale-105 transition duration-300" loading="lazy" />
            <div class="absolute top-2 left-2 flex flex-wrap gap-1">
              <span class="px-2 py-0.5 rounded-full text-[10px] font-bold ${isMain ? 'bg-rose-600 text-white' : 'bg-stone-900/80 text-white'}">
                ${isMain ? 'Ảnh chính (1:1)' : `Chi tiết #${img.sort_order}`}
              </span>
              ${img.is_duplicate ? `<span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-500 text-white">Trùng ${img.duplicate_product_count} SP</span>` : ''}
              ${img.is_remote_hotlink ? '<span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-red-600 text-white">Hotlink lỗi</span>' : ''}
            </div>
            <div class="absolute bottom-2 right-2">
              <span class="px-2 py-0.5 rounded-full text-[10px] font-bold ${img.license_verified ? 'bg-emerald-600 text-white' : 'bg-stone-700/85 text-amber-200'}">
                ${img.license_verified ? 'Đã xác minh GP' : 'Chưa xác minh GP'}
              </span>
            </div>
          </div>

          <div class="p-3 space-y-1 text-xs">
            <div class="flex items-center justify-between gap-1">
              <span class="font-mono text-[10px] font-bold text-rose-600">${escapeHtml(img.prd_code)} • ${escapeHtml(img.product_sku)}</span>
              <span class="text-[10px] text-stone-400">${escapeHtml(dimStr)} • ${escapeHtml(sizeKB)}</span>
            </div>
            <div class="font-bold text-stone-900 line-clamp-1" title="${escapeHtml(img.product_name)}">${escapeHtml(img.product_name)}</div>
            <div class="flex items-center justify-between gap-1 text-[10px] text-stone-500">
              <span class="truncate">${escapeHtml(img.category_name || 'Chưa phân danh mục')}</span>
              <span class="text-stone-400 shrink-0">${escapeHtml(img.product_type_name || '')}</span>
            </div>
            <div class="text-[11px] text-stone-500 truncate" title="${escapeHtml(img.image_path)}">${escapeHtml(img.image_path)}</div>
            <div class="text-[10px] text-stone-500 truncate">
              Nguồn: <strong>${escapeHtml(img.source_platform || 'unknown')}</strong>${img.author ? ` • ${escapeHtml(img.author)}` : ''}
            </div>
          </div>
        </div>

        <div class="px-3 pb-3 pt-2 border-t border-stone-200/70 flex items-center justify-between gap-1 text-[11px]">
          ${!isMain ? `
            <button type="button" onclick="setAdminImagePrimary(${img.id})" class="px-2 py-1 bg-rose-50 hover:bg-rose-100 text-rose-700 rounded-lg font-semibold transition" title="Đặt làm ảnh đại diện">
              Đại diện
            </button>
          ` : '<span class="px-2 py-1 text-emerald-700 font-bold">Đang đại diện</span>'}
          <div class="flex items-center gap-1 ml-auto">
            <button type="button" onclick="openEditImageMetaModal(${img.id})" class="px-2 py-1 bg-white border border-stone-200 hover:border-stone-400 text-stone-700 rounded-lg font-semibold transition">
              Sửa / Thay
            </button>
            <button type="button" onclick="deleteAdminImage(${img.id})" class="px-2 py-1 bg-white border border-rose-200 hover:bg-rose-50 text-rose-600 rounded-lg font-semibold transition">
              Xóa
            </button>
          </div>
        </div>
      </div>
    `;
  }).join('');
}

function renderMissingImagesProducts() {
  const tbody = document.getElementById('missingImagesProductsBody');
  const badge = document.getElementById('missingProductsBadge');
  const selectedCatId = Number(document.getElementById('imgCategoryFilter')?.value || '0');
  const allowedCatIds = getSelectedImageCategoryIds(selectedCatId);

  const filteredMissing = selectedCatId > 0
    ? adminMissingProductsCache.filter(m => allowedCatIds.includes(Number(m.category_id)) || allowedCatIds.includes(Number(m.parent_category_id)))
    : adminMissingProductsCache;

  if (badge) badge.textContent = `${filteredMissing.length} sản phẩm`;
  if (!tbody) return;

  if (filteredMissing.length === 0) {
    tbody.innerHTML = '<tr><td colspan="6" class="py-6 text-center text-emerald-600 font-semibold">Không có sản phẩm thiếu ảnh trong phạm vi lọc hiện tại!</td></tr>';
    return;
  }

  tbody.innerHTML = filteredMissing.map(m => `
    <tr class="hover:bg-stone-50">
      <td class="py-2.5 px-4 font-mono font-bold text-stone-800">${escapeHtml(m.prd_code)} <span class="text-stone-400">/ ${escapeHtml(m.sku)}</span></td>
      <td class="py-2.5 px-4 font-semibold text-stone-900">${escapeHtml(m.name)}</td>
      <td class="py-2.5 px-4 text-stone-500">
        <div>${escapeHtml(m.product_type_name || m.product_type_code || '--')}</div>
        ${m.category_name ? `<div class="text-[10px] text-stone-400">${escapeHtml(m.category_name)}</div>` : ''}
      </td>
      <td class="py-2.5 px-4 text-center">${m.has_main ? '<span class="text-emerald-600 font-bold">Có</span>' : '<span class="text-rose-600 font-bold">Thiếu</span>'}</td>
      <td class="py-2.5 px-4 text-center"><span class="px-2 py-0.5 rounded-full bg-amber-50 text-amber-700 font-bold">${m.detail_count}/3+</span></td>
      <td class="py-2.5 px-4 text-right">
        <button type="button" onclick="openBulkImageUploadModal(${m.product_id})" class="px-3 py-1 bg-rose-600 hover:bg-rose-700 text-white rounded-lg text-[11px] font-bold">
          + Tải ảnh
        </button>
      </td>
    </tr>
  `).join('');
}

async function openBulkImageUploadModal(preselectProductId = null) {
  await populateImageProductDropdowns();
  const modal = document.getElementById('bulkImageUploadModal');
  if (!modal) return;
  const sel = document.getElementById('bulkImgProdSelect');
  if (sel && preselectProductId) sel.value = String(preselectProductId);
  const fileIn = document.getElementById('bulkImgFilesInput');
  if (fileIn) fileIn.value = '';
  const prev = document.getElementById('bulkImgPreviewWrap');
  if (prev) prev.innerHTML = '';
  modal.classList.remove('hidden');
}

function closeBulkImageUploadModal() {
  const modal = document.getElementById('bulkImageUploadModal');
  if (modal) modal.classList.add('hidden');
}

function previewBulkSelectedImages(files) {
  const wrap = document.getElementById('bulkImgPreviewWrap');
  if (!wrap) return;
  wrap.innerHTML = '';
  Array.from(files || []).slice(0, 10).forEach(f => {
    const url = URL.createObjectURL(f);
    const box = document.createElement('div');
    box.className = 'aspect-square rounded-xl overflow-hidden border border-stone-200 bg-stone-50';
    box.innerHTML = `<img src="${url}" class="w-full h-full object-cover" />`;
    wrap.appendChild(box);
  });
}

async function handleBulkImageUploadSubmit(e) {
  e.preventDefault();
  const pid = document.getElementById('bulkImgProdSelect')?.value;
  const files = document.getElementById('bulkImgFilesInput')?.files;
  if (!pid || !files || files.length === 0) {
    showAdminToast('Vui lòng chọn sản phẩm và ít nhất 1 tệp ảnh.', 'warning');
    return;
  }

  const fd = new FormData();
  fd.append('product_id', pid);
  fd.append('image_type', document.getElementById('bulkImgTypeSelect')?.value || 'detail');
  fd.append('source_platform', document.getElementById('bulkImgPlatform')?.value || 'local_upload');
  fd.append('author', document.getElementById('bulkImgAuthor')?.value.trim() || '');
  fd.append('source_url', document.getElementById('bulkImgSourceUrl')?.value.trim() || '');
  fd.append('license_info', document.getElementById('bulkImgLicenseInfo')?.value.trim() || '');
  fd.append('license_verified', document.getElementById('bulkImgLicenseVerified')?.checked ? '1' : '0');
  Array.from(files).forEach(f => fd.append('images[]', f));

  const btn = document.getElementById('bulkImgSubmitBtn');
  if (btn) btn.disabled = true;
  try {
    const res = await fetch('../api/admin/images.php', { method: 'POST', body: fd });
    const json = await res.json();
    if (!json.success) {
      showAdminToast(json.message || 'Lỗi tải ảnh lên.', 'error');
      return;
    }
    showAdminToast(json.message || 'Đã lưu ảnh thành công!', 'success');
    if (Array.isArray(json.dup_warnings) && json.dup_warnings.length > 0) {
      showAdminToast('Cảnh báo trùng ảnh: ' + json.dup_warnings[0], 'warning');
    }
    closeBulkImageUploadModal();
    loadAdminImagesLibrary();
  } catch (err) {
    showAdminToast('Lỗi kết nối máy chủ khi tải ảnh.', 'error');
  } finally {
    if (btn) btn.disabled = false;
  }
}

function openEditImageMetaModal(imgId) {
  const img = adminImagesCache.find(i => Number(i.id) === Number(imgId));
  if (!img) return;
  document.getElementById('editImgId').value = img.id;
  document.getElementById('editImgPreview').src = resolveAdminImgSrc(img.thumbnail_path || img.image_path);
  document.getElementById('editImgPathText').textContent = img.image_path;
  document.getElementById('editImgSpecsText').textContent = `${img.prd_code} • ${img.width || '--'}x${img.height || '--'} • ${img.mime_type || ''}`;
  document.getElementById('editImgType').value = img.image_type || 'detail';
  document.getElementById('editImgSortOrder').value = img.sort_order || 1;
  document.getElementById('editImgAlt').value = img.alt_text || '';
  document.getElementById('editImgPlatform').value = img.source_platform || 'unknown';
  document.getElementById('editImgAuthor').value = img.author || '';
  document.getElementById('editImgSourceUrl').value = img.source_url || '';
  document.getElementById('editImgLicenseInfo').value = img.license_info || '';
  document.getElementById('editImgLicenseVerified').checked = Number(img.license_verified) === 1;
  document.getElementById('editImgIsPrimary').checked = Number(img.is_primary) === 1;
  const repIn = document.getElementById('editImgReplaceFile');
  if (repIn) repIn.value = '';
  document.getElementById('editImageMetaModal')?.classList.remove('hidden');
}

function closeEditImageMetaModal() {
  document.getElementById('editImageMetaModal')?.classList.add('hidden');
}

async function handleEditImageMetaSubmit(e) {
  e.preventDefault();
  const id = Number(document.getElementById('editImgId')?.value || 0);
  if (!id) return;

  const replaceFile = document.getElementById('editImgReplaceFile')?.files?.[0];
  try {
    if (replaceFile) {
      const fd = new FormData();
      fd.append('replace_image_id', String(id));
      fd.append('image_type', document.getElementById('editImgType').value);
      fd.append('alt_text', document.getElementById('editImgAlt').value.trim());
      fd.append('source_platform', document.getElementById('editImgPlatform').value);
      fd.append('author', document.getElementById('editImgAuthor').value.trim());
      fd.append('source_url', document.getElementById('editImgSourceUrl').value.trim());
      fd.append('license_info', document.getElementById('editImgLicenseInfo').value.trim());
      fd.append('license_verified', document.getElementById('editImgLicenseVerified').checked ? '1' : '0');
      fd.append('image', replaceFile);
      const rUp = await fetch('../api/admin/images.php', { method: 'POST', body: fd });
      const jUp = await rUp.json();
      if (!jUp.success) {
        showAdminToast(jUp.message || 'Lỗi thay thế ảnh.', 'error');
        return;
      }
    }

    const res = await fetch(`../api/admin/images.php?id=${id}`, {
      method: 'PUT',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        id,
        image_type: document.getElementById('editImgType').value,
        sort_order: Number(document.getElementById('editImgSortOrder').value || 1),
        alt_text: document.getElementById('editImgAlt').value.trim(),
        source_platform: document.getElementById('editImgPlatform').value,
        author: document.getElementById('editImgAuthor').value.trim(),
        source_url: document.getElementById('editImgSourceUrl').value.trim(),
        license_info: document.getElementById('editImgLicenseInfo').value.trim(),
        license_verified: document.getElementById('editImgLicenseVerified').checked ? 1 : 0,
        is_primary: document.getElementById('editImgIsPrimary').checked ? 1 : 0,
      })
    });
    const json = await res.json();
    if (!json.success) {
      showAdminToast(json.message || 'Không thể cập nhật thông tin ảnh.', 'error');
      return;
    }
    showAdminToast('Đã cập nhật hình ảnh & bản quyền!', 'success');
    closeEditImageMetaModal();
    loadAdminImagesLibrary();
  } catch (err) {
    showAdminToast('Lỗi kết nối khi cập nhật hình ảnh.', 'error');
  }
}

async function setAdminImagePrimary(imgId) {
  try {
    const res = await fetch(`../api/admin/images.php?id=${imgId}`, {
      method: 'PUT',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ id: imgId, action: 'set_primary' })
    });
    const json = await res.json();
    if (!json.success) {
      showAdminToast(json.message || 'Không thể đặt ảnh đại diện.', 'error');
      return;
    }
    showAdminToast(json.message, 'success');
    loadAdminImagesLibrary();
  } catch (e) {
    showAdminToast('Lỗi kết nối máy chủ.', 'error');
  }
}

async function deleteAdminImage(imgId) {
  try {
    let res = await fetch(`../api/admin/images.php?id=${imgId}`, { method: 'DELETE' });
    let json = await res.json();
    if (res.status === 409 && json.requires_confirmation) {
      if (!confirm(`${json.message}\n\nBạn có chắc chắn muốn tiếp tục xóa?`)) return;
      res = await fetch(`../api/admin/images.php?id=${imgId}&confirm_delete=1`, { method: 'DELETE' });
      json = await res.json();
    }
    if (!json.success) {
      showAdminToast(json.message || 'Không thể xóa ảnh.', 'error');
      return;
    }
    showAdminToast(json.message, 'success');
    loadAdminImagesLibrary();
  } catch (e) {
    showAdminToast('Lỗi kết nối khi xóa ảnh.', 'error');
  }
}

async function syncImagesManifest() {
  try {
    const res = await fetch('../api/admin/images.php', {
      method: 'PUT',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ action: 'export_manifest' })
    });
    const json = await res.json();
    if (json.success) {
      showAdminToast(`Đã đồng bộ manifest JSON (${json.metadata?.total_images ?? 0} ảnh / ${json.metadata?.total_products ?? 0} SP)!`, 'success');
    } else {
      showAdminToast(json.message || 'Lỗi đồng bộ manifest.', 'error');
    }
  } catch (e) {
    showAdminToast('Lỗi kết nối máy chủ.', 'error');
  }
}

// ==========================================================================
// KHỞI TẠO ỨNG DỤNG ADMIN
// ==========================================================================
document.addEventListener('DOMContentLoaded', () => {
  startClock();

  // Kiểm tra URL hash (vd #orders, #products, ...)
  const initialHash = window.location.hash.replace('#', '');
  if (initialHash && VIEW_METADATA[initialHash]) {
    switchView(initialHash);
  } else {
    switchView('dashboard');
  }
});
