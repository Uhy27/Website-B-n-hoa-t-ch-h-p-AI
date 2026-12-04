<?php
/**
 * BLOOMORA ADMIN 2.0 - HỆ THỐNG TRUNG TÂM ĐIỀU HÀNH & QUẢN TRỊ CỬA HÀNG HOA TƯƠI
 * Toàn diện 13 phân hệ: Dashboard, Orders, Payments, Delivery & QC, Products, Categories,
 * Inventory & Materials, Vouchers, Reviews, Customers, Reports, Staff/RBAC, Settings & Logs.
 */
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/database.php';

if (!headers_sent()) {
    header('Content-Type: text/html; charset=UTF-8');
}

init_secure_session();

// Kiểm tra quyền nội bộ
$allowedRoles = ['admin', 'staff', 'manager', 'florist', 'shipper', 'warehouse'];
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role_name'] ?? '', $allowedRoles, true)) {
    header('Location: login.php');
    exit;
}

$adminId    = (int)$_SESSION['user_id'];
$adminName  = $_SESSION['full_name'] ?? 'Quản Trị Viên';
$adminEmail = $_SESSION['email'] ?? 'admin@bloomora.vn';
$rawRole    = $_SESSION['role_name'] ?? 'staff';

$roleLabels = [
    'admin'     => 'Quản Trị Viên Tối Cao',
    'manager'   => 'Quản Lý Cửa Hàng',
    'florist'   => 'Nghệ Nhân Florist',
    'shipper'   => 'Nhân Viên Giao Vận',
    'warehouse' => 'Thủ Kho Hoa Tươi',
    'staff'     => 'Nhân Viên Cửa Hàng'
];
$adminRole = $roleLabels[$rawRole] ?? 'Nhân Viên';
?>
<!DOCTYPE html>
<html lang="vi">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Bloomora Admin 2.0 | Trung Tâm Điều Hành Quản Trị Hoa Tươi</title>

  <!-- Google Fonts Chuẩn Tiếng Việt -->
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:ital,wght@0,300;0,400;0,500;0,600;0,700;0,800;1,400&family=Playfair+Display:ital,wght@0,600;0,700;0,800;1,600&display=swap" rel="stylesheet">

  <script src="https://cdn.tailwindcss.com"></script>
  <script src="https://unpkg.com/@phosphor-icons/web"></script>
  <link rel="stylesheet" href="../css/style.css?v=3.2">

  <script>
    tailwind.config = {
      theme: {
        extend: {
          fontFamily: {
            sans: ["'Be Vietnam Pro'", '-apple-system', 'BlinkMacSystemFont', "'Segoe UI'", 'Roboto', "'Helvetica Neue'", 'Arial', 'sans-serif'],
            serif: ["'Playfair Display'", "'Be Vietnam Pro'", 'Georgia', "'Times New Roman'", 'serif'],
          },
          colors: {
            rose: {
              50: '#fff1f2',
              100: '#ffe4e6',
              200: '#fecdd3',
              500: '#f43f5e',
              600: '#e11d48',
              700: '#be123c',
              800: '#9f1239',
              900: '#881337',
              950: '#4c0519',
            }
          }
        }
      }
    }
  </script>

  <style>
    /* Custom Scrollbar */
    ::-webkit-scrollbar { width: 6px; height: 6px; }
    ::-webkit-scrollbar-track { background: #f1f1f1; }
    ::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 4px; }
    ::-webkit-scrollbar-thumb:hover { background: #94a3b8; }

    /* Dark slim scrollbar & smooth scroll for Admin Sidebar */
    #adminSidebar {
      overscroll-behavior: contain;
      scrollbar-width: thin;
      scrollbar-color: rgba(255, 255, 255, 0.16) transparent;
    }
    #adminSidebar::-webkit-scrollbar { width: 4px; }
    #adminSidebar::-webkit-scrollbar-track { background: transparent; }
    #adminSidebar::-webkit-scrollbar-thumb { background: rgba(255, 255, 255, 0.15); border-radius: 9999px; }
    #adminSidebar::-webkit-scrollbar-thumb:hover { background: rgba(255, 255, 255, 0.28); }
    
    .sidebar-link.active {
      background: linear-gradient(90deg, #be123c 0%, #e11d48 100%);
      color: #ffffff !important;
      font-weight: 600;
      box-shadow: 0 4px 12px rgba(225, 29, 72, 0.25);
    }
    .sidebar-link.active i {
      color: #ffffff !important;
    }

    @media print {
      body * { visibility: hidden; }
      #invoicePrintSection, #invoicePrintSection * { visibility: visible; }
      #invoicePrintSection { position: absolute; left: 0; top: 0; width: 100%; margin: 0; padding: 20px; }
    }
  </style>
</head>
<body class="bg-stone-100 text-stone-800 antialiased min-h-screen flex flex-col md:flex-row">

  <!-- ================= SIDEBAR (DESKTOP & MOBILE) ================= -->
  <aside id="adminSidebar" class="w-64 bg-stone-900 text-stone-300 flex-shrink-0 flex flex-col justify-between border-r border-stone-800 fixed md:sticky top-0 h-screen z-40 transition-transform duration-300 -translate-x-full md:translate-x-0 overflow-y-auto">
    <div>
      <!-- Brand Logo -->
      <div class="h-16 flex items-center justify-between px-5 border-b border-stone-800 bg-stone-950/60">
        <a href="index.php" class="flex items-center space-x-2.5">
          <div class="w-9 h-9 rounded-xl bg-gradient-to-tr from-rose-700 to-rose-500 flex items-center justify-center text-white shadow-md shadow-rose-600/30">
            <i class="ph ph-flower-lotus text-xl"></i>
          </div>
          <div>
            <span class="font-serif-title text-base font-bold text-white tracking-wide block leading-none">BLOOMORA</span>
            <span class="text-[10px] text-rose-400 font-semibold tracking-wider uppercase">Admin 2.0 Pro</span>
          </div>
        </a>
        <button onclick="toggleSidebar()" class="md:hidden text-stone-400 hover:text-white text-xl">
          <i class="ph ph-x"></i>
        </button>
      </div>

      <!-- Navigation Menu -->
      <nav class="p-3 space-y-4 text-xs">
        <!-- Nhóm 1: Tổng quan -->
        <div>
          <span class="px-3 text-[10px] font-bold tracking-wider text-stone-300 uppercase block mb-1.5">TỔNG QUAN</span>
          <div class="space-y-1">
            <button onclick="switchView('dashboard')" id="nav-dashboard" class="sidebar-link w-full flex items-center space-x-3 px-3 py-2 rounded-xl text-stone-300 hover:text-white hover:bg-stone-800/80 transition">
              <i class="ph ph-squares-four text-lg text-rose-400"></i>
              <span>Bảng Điều Khiển</span>
            </button>
          </div>
        </div>

        <!-- Nhóm 2: Bán hàng & Vận hành -->
        <div>
          <span class="px-3 text-[10px] font-bold tracking-wider text-stone-300 uppercase block mb-1.5">BÁN HÀNG & ĐƠN HÀNG</span>
          <div class="space-y-1">
            <button onclick="switchView('orders')" id="nav-orders" class="sidebar-link w-full flex items-center justify-between px-3 py-2 rounded-xl text-stone-300 hover:text-white hover:bg-stone-800/80 transition">
              <div class="flex items-center space-x-3">
                <i class="ph ph-shopping-cart text-lg text-rose-400"></i>
                <span>Quản Lý Đơn Hàng</span>
              </div>
              <span id="badgeActiveOrders" class="hidden px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-rose-600 text-white">0</span>
            </button>
            <button onclick="switchView('payments')" id="nav-payments" class="sidebar-link w-full flex items-center space-x-3 px-3 py-2 rounded-xl text-stone-300 hover:text-white hover:bg-stone-800/80 transition">
              <i class="ph ph-credit-card text-lg text-emerald-400"></i>
              <span>Thanh Toán & Đối Soát</span>
            </button>
            <button onclick="switchView('delivery')" id="nav-delivery" class="sidebar-link w-full flex items-center justify-between px-3 py-2 rounded-xl text-stone-300 hover:text-white hover:bg-stone-800/80 transition">
              <div class="flex items-center space-x-3">
                <i class="ph ph-truck text-lg text-amber-400"></i>
                <span>Điều Phối & QC Giao Hoa</span>
              </div>
              <span id="badgePendingQC" class="hidden px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-amber-500 text-white">0</span>
            </button>
          </div>
        </div>

        <!-- Nhóm 3: Danh mục & Kho hoa -->
        <div>
          <span class="px-3 text-[10px] font-bold tracking-wider text-stone-300 uppercase block mb-1.5">DANH MỤC & KHO HOA</span>
          <div class="space-y-1">
            <button onclick="switchView('products')" id="nav-products" class="sidebar-link w-full flex items-center space-x-3 px-3 py-2 rounded-xl text-stone-300 hover:text-white hover:bg-stone-800/80 transition">
              <i class="ph ph-flower-tulip text-lg text-rose-400"></i>
              <span>Sản Phẩm Hoa Tươi</span>
            </button>
            <button onclick="switchView('product-types')" id="nav-product-types" class="sidebar-link w-full flex items-center space-x-3 px-3 py-2 rounded-xl text-stone-300 hover:text-white hover:bg-stone-800/80 transition">
              <i class="ph ph-sliders-horizontal text-lg text-amber-400"></i>
              <span>Loại SP &amp; Thuộc Tính</span>
            </button>
            <button onclick="switchView('images')" id="nav-images" class="sidebar-link w-full flex items-center space-x-3 px-3 py-2 rounded-xl text-stone-300 hover:text-white hover:bg-stone-800/80 transition">
              <i class="ph ph-images text-lg text-sky-400"></i>
              <span>Thư Viện Hình Ảnh</span>
            </button>
            <button onclick="switchView('categories')" id="nav-categories" class="sidebar-link w-full flex items-center space-x-3 px-3 py-2 rounded-xl text-stone-300 hover:text-white hover:bg-stone-800/80 transition">
              <i class="ph ph-tag text-lg text-purple-400"></i>
              <span>Danh Mục Hoa</span>
            </button>
            <button onclick="switchView('inventory')" id="nav-inventory" class="sidebar-link w-full flex items-center justify-between px-3 py-2 rounded-xl text-stone-300 hover:text-white hover:bg-stone-800/80 transition">
              <div class="flex items-center space-x-3">
                <i class="ph ph-package text-lg text-blue-400"></i>
                <span>Kho & Nguyên Phụ Liệu</span>
              </div>
              <span id="badgeLowStock" class="hidden px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-rose-500 text-white">0</span>
            </button>
          </div>
        </div>

        <!-- Nhóm 4: Khách hàng & Marketing -->
        <div>
          <span class="px-3 text-[10px] font-bold tracking-wider text-stone-300 uppercase block mb-1.5">MARKETING & CHĂM SÓC</span>
          <div class="space-y-1">
            <button onclick="switchView('promotions')" id="nav-promotions" class="sidebar-link w-full flex items-center space-x-3 px-3 py-2 rounded-xl text-stone-300 hover:text-white hover:bg-stone-800/80 transition">
              <i class="ph ph-ticket text-lg text-amber-400"></i>
              <span>Khuyến Mãi & Vouchers</span>
            </button>
            <button onclick="switchView('reviews')" id="nav-reviews" class="sidebar-link w-full flex items-center justify-between px-3 py-2 rounded-xl text-stone-300 hover:text-white hover:bg-stone-800/80 transition">
              <div class="flex items-center space-x-3">
                <i class="ph ph-star text-lg text-amber-400"></i>
                <span>Đánh Giá & Ảnh Thực Tế</span>
              </div>
              <span id="badgePendingReviews" class="hidden px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-amber-500 text-white">0</span>
            </button>
            <button onclick="switchView('customers')" id="nav-customers" class="sidebar-link w-full flex items-center space-x-3 px-3 py-2 rounded-xl text-stone-300 hover:text-white hover:bg-stone-800/80 transition">
              <i class="ph ph-users text-lg text-teal-400"></i>
              <span>Khách Hàng & VIP</span>
            </button>
            <button onclick="switchView('news')" id="nav-news" class="sidebar-link w-full flex items-center space-x-3 px-3 py-2 rounded-xl text-stone-300 hover:text-white hover:bg-stone-800/80 transition">
              <i class="ph ph-newspaper text-lg text-rose-300"></i>
              <span>Tin Tức Hoa</span>
            </button>
            <button onclick="switchView('news-ai')" id="nav-news-ai" class="sidebar-link w-full flex items-center space-x-3 px-3 py-2 rounded-xl text-stone-300 hover:text-white hover:bg-stone-800/80 transition">
              <i class="ph ph-sparkle text-lg text-amber-300"></i>
              <span>AI Tin Tức Tự Động</span>
            </button>
          </div>
        </div>

        <!-- Nhóm 5: Báo cáo & Hệ thống -->
        <div>
          <span class="px-3 text-[10px] font-bold tracking-wider text-stone-300 uppercase block mb-1.5">BÁO CÁO & HỆ THỐNG</span>
          <div class="space-y-1">
            <button onclick="switchView('reports')" id="nav-reports" class="sidebar-link w-full flex items-center space-x-3 px-3 py-2 rounded-xl text-stone-300 hover:text-white hover:bg-stone-800/80 transition">
              <i class="ph ph-chart-line-up text-lg text-emerald-400"></i>
              <span>Báo Cáo & Phân Tích</span>
            </button>
            <button onclick="switchView('staff')" id="nav-staff" class="sidebar-link w-full flex items-center space-x-3 px-3 py-2 rounded-xl text-stone-300 hover:text-white hover:bg-stone-800/80 transition">
              <i class="ph ph-shield-check text-lg text-rose-400"></i>
              <span>Nhân Sự & Phân Quyền</span>
            </button>
            <button onclick="switchView('settings')" id="nav-settings" class="sidebar-link w-full flex items-center space-x-3 px-3 py-2 rounded-xl text-stone-300 hover:text-white hover:bg-stone-800/80 transition">
              <i class="ph ph-gear-six text-lg text-stone-400"></i>
              <span>Cài Đặt & Nhật Ký</span>
            </button>
          </div>
        </div>
      </nav>
    </div>

    <!-- Admin User Info & Logout (Bottom) -->
    <div class="p-3 border-t border-stone-800 bg-stone-950/40">
      <div class="flex items-center space-x-3 p-2 rounded-xl bg-stone-800/60 mb-2">
        <div class="w-9 h-9 rounded-xl bg-rose-600 text-white font-bold flex items-center justify-center text-sm shadow">
          <?php echo mb_substr($adminName, 0, 1); ?>
        </div>
        <div class="flex-1 min-w-0">
          <p class="text-xs font-semibold text-white truncate"><?php echo htmlspecialchars($adminName); ?></p>
          <span class="text-[10px] text-rose-400 block truncate"><?php echo htmlspecialchars($adminRole); ?></span>
        </div>
      </div>

      <div class="flex items-center space-x-1">
        <a href="../index.html" target="_blank" class="flex-1 py-1.5 px-2 bg-stone-800 hover:bg-stone-700 text-stone-300 hover:text-white rounded-lg text-[11px] text-center font-medium transition flex items-center justify-center space-x-1">
          <i class="ph ph-arrow-square-out"></i>
          <span>Xem Shop</span>
        </a>
        <button onclick="handleAdminLogout()" class="py-1.5 px-2.5 bg-stone-800 hover:bg-rose-900/60 text-stone-400 hover:text-rose-300 rounded-lg text-[11px] font-medium transition" title="Đăng xuất">
          <i class="ph ph-sign-out text-sm"></i>
        </button>
      </div>
    </div>
  </aside>

  <!-- Backdrop mobile -->
  <div id="sidebarBackdrop" onclick="toggleSidebar()" class="fixed inset-0 bg-stone-900/50 backdrop-blur-sm z-30 hidden md:hidden"></div>

  <!-- ================= MAIN CONTENT WRAPPER ================= -->
  <div class="flex-1 flex flex-col min-w-0 overflow-hidden">
    
    <!-- TOPBAR -->
    <header class="bg-white border-b border-stone-200 sticky top-0 z-20 h-16 flex items-center justify-between px-4 sm:px-6">
      <div class="flex items-center space-x-3">
        <button onclick="toggleSidebar()" class="md:hidden text-stone-600 hover:text-stone-900 text-2xl p-1 rounded-lg">
          <i class="ph ph-list"></i>
        </button>
        <div>
          <div class="flex items-center space-x-1.5 text-xs text-stone-400">
            <span>Bloomora Admin</span>
            <span>/</span>
            <span id="breadcrumbSection" class="text-stone-700 font-semibold">Bảng Điều Khiển</span>
          </div>
          <h1 id="pageTitle" class="text-sm sm:text-base font-bold text-stone-900 font-serif-title leading-tight">Trung Tâm Điều Hành Bloomora</h1>
        </div>
      </div>

      <div class="flex items-center space-x-3 text-xs">
        <!-- Live Clock -->
        <div class="hidden sm:flex items-center space-x-1 text-stone-500 bg-stone-50 border border-stone-200 px-3 py-1.5 rounded-xl font-mono text-[11px]">
          <i class="ph ph-clock text-rose-600"></i>
          <span id="liveClockDisplay">--:--:--</span>
        </div>

        <!-- Reload Data Button -->
        <button onclick="refreshCurrentView()" class="p-2 bg-stone-50 hover:bg-stone-100 text-stone-600 hover:text-stone-900 border border-stone-200 rounded-xl transition shadow-sm" title="Làm mới dữ liệu">
          <i id="refreshIcon" class="ph ph-arrows-clockwise text-base"></i>
        </button>

        <a href="../index.html" target="_blank" class="hidden sm:flex items-center space-x-1 px-3 py-1.5 bg-rose-50 hover:bg-rose-100 text-rose-700 font-semibold rounded-xl border border-rose-200 transition">
          <i class="ph ph-shopping-bag"></i>
          <span>Khách Đặt Hoa</span>
        </a>
      </div>
    </header>

    <!-- VIEWS CONTAINER -->
    <main class="flex-1 p-4 sm:p-6 lg:p-8 overflow-y-auto space-y-6">

      <!-- ================= 1. VIEW: DASHBOARD ================= -->
      <section id="view-dashboard" class="space-y-6">
        <!-- TOP 4 KPI CARDS -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 sm:gap-5">
          <!-- Doanh thu thực tế -->
          <div class="bg-white p-5 rounded-2xl border border-stone-200 shadow-sm flex items-center justify-between">
            <div>
              <span class="text-xs text-stone-400 font-semibold block mb-1">Tổng Doanh Thu</span>
              <h3 id="dashTotalRevenue" class="text-2xl font-bold text-stone-900 font-serif-title">-- ₫</h3>
              <span class="text-[11px] text-emerald-600 font-medium">Hôm nay: <strong id="dashTodayRevenue" class="font-bold">-- ₫</strong></span>
            </div>
            <div class="w-12 h-12 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center text-2xl shadow-sm">
              <i class="ph ph-money"></i>
            </div>
          </div>

          <!-- Tổng đơn hàng -->
          <div class="bg-white p-5 rounded-2xl border border-stone-200 shadow-sm flex items-center justify-between">
            <div>
              <span class="text-xs text-stone-400 font-semibold block mb-1">Tổng Số Đơn Hàng</span>
              <h3 id="dashTotalOrders" class="text-2xl font-bold text-stone-900 font-serif-title">--</h3>
              <span class="text-[11px] text-blue-600 font-medium">Khách hàng & vãng lai</span>
            </div>
            <div class="w-12 h-12 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center text-2xl shadow-sm">
              <i class="ph ph-shopping-cart"></i>
            </div>
          </div>

          <!-- Đang xử lý & Giao -->
          <div class="bg-white p-5 rounded-2xl border border-stone-200 shadow-sm flex items-center justify-between">
            <div>
              <span class="text-xs text-stone-400 font-semibold block mb-1">Đang Xử Lý / Cắm Hoa</span>
              <h3 id="dashPendingOrders" class="text-2xl font-bold text-amber-600 font-serif-title">--</h3>
              <span class="text-[11px] text-purple-600 font-medium">Đang giao: <strong id="dashDeliveringOrders">--</strong></span>
            </div>
            <div class="w-12 h-12 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center text-2xl shadow-sm">
              <i class="ph ph-flower-lotus"></i>
            </div>
          </div>

          <!-- Tồn kho & Vật tư cảnh báo -->
          <div class="bg-white p-5 rounded-2xl border border-stone-200 shadow-sm flex items-center justify-between">
            <div>
              <span class="text-xs text-stone-400 font-semibold block mb-1">Cảnh Báo Tồn Kho</span>
              <h3 id="dashLowStockCount" class="text-2xl font-bold text-rose-600 font-serif-title">--</h3>
              <span class="text-[11px] text-rose-500 font-medium">Sản phẩm & vật tư sắp hết</span>
            </div>
            <div class="w-12 h-12 rounded-xl bg-rose-50 text-rose-600 flex items-center justify-center text-2xl shadow-sm">
              <i class="ph ph-warning-circle"></i>
            </div>
          </div>
        </div>

        <!-- 7-DAY REVENUE CHART & ORDER STATUS BREAKDOWN -->
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
          <!-- 7-Day Trend (2 cols) -->
          <div class="lg:col-span-2 bg-white p-5 sm:p-6 rounded-3xl border border-stone-200 shadow-sm space-y-4">
            <div class="flex items-center justify-between">
              <div>
                <h3 class="font-bold text-stone-900 text-base font-serif-title">Biểu Đồ Doanh Thu 7 Ngày Gần Nhất</h3>
                <p class="text-xs text-stone-400">Doanh thu hoa tươi thực thu theo ngày</p>
              </div>
              <span class="px-2.5 py-1 bg-rose-50 text-rose-700 text-xs font-semibold rounded-lg border border-rose-100">Live Data</span>
            </div>
            <!-- Render Bars Container -->
            <div id="revenueChartContainer" class="h-64 flex items-end justify-between pt-8 pb-2 px-2 border-b border-stone-100 gap-2">
              <div class="text-center text-xs text-stone-400 w-full py-16">Đang tổng hợp dữ liệu doanh thu...</div>
            </div>
            <div id="chartDateLabels" class="flex justify-between text-[11px] text-stone-400 px-2 font-mono"></div>
          </div>

          <!-- Status & Payment Breakdown (1 col) -->
          <div class="bg-white p-5 sm:p-6 rounded-3xl border border-stone-200 shadow-sm space-y-5">
            <div>
              <h3 class="font-bold text-stone-900 text-base font-serif-title">Cơ Cấu Trạng Thái Đơn</h3>
              <p class="text-xs text-stone-400">Tiến trình vận hành hoa hôm nay</p>
            </div>

            <div id="statusBreakdownContainer" class="space-y-3 text-xs">
              <!-- Rendered via JS -->
            </div>

            <div class="pt-4 border-t border-stone-100">
              <h4 class="font-semibold text-stone-800 text-xs mb-2">Kênh Thanh Toán Phổ Biến</h4>
              <div id="paymentBreakdownContainer" class="space-y-2 text-xs">
                <!-- Rendered via JS -->
              </div>
            </div>
          </div>
        </div>

        <!-- TOP SELLING FLOWERS & RECENT ACTIVITY TIMELINE -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
          <!-- Top Products -->
          <div class="bg-white p-5 sm:p-6 rounded-3xl border border-stone-200 shadow-sm space-y-4">
            <div class="flex items-center justify-between">
              <div>
                <h3 class="font-bold text-stone-900 text-base font-serif-title">Top Hoa Tươi Bán Chạy Nhất</h3>
                <p class="text-xs text-stone-400">Xếp hạng theo số lượng cắm và doanh số</p>
              </div>
              <button onclick="switchView('products')" class="text-xs text-rose-600 font-semibold hover:underline">Xem tất cả</button>
            </div>
            <div id="topProductsList" class="space-y-3">
              <!-- Rendered via JS -->
            </div>
          </div>

          <!-- Recent Audit Logs -->
          <div class="bg-white p-5 sm:p-6 rounded-3xl border border-stone-200 shadow-sm space-y-4">
            <div class="flex items-center justify-between">
              <div>
                <h3 class="font-bold text-stone-900 text-base font-serif-title">Nhật Ký Hoạt Động Gần Đây</h3>
                <p class="text-xs text-stone-400">Ghi nhận thao tác kiểm duyệt, đơn hàng và kho</p>
              </div>
              <button onclick="switchView('settings')" class="text-xs text-rose-600 font-semibold hover:underline">Chi tiết</button>
            </div>
            <div id="recentActivityList" class="space-y-3 text-xs">
              <!-- Rendered via JS -->
            </div>
          </div>
        </div>
      </section>

      <!-- ================= 2. VIEW: ORDERS ================= -->
      <section id="view-orders" class="hidden space-y-5">
        <div class="bg-white rounded-3xl border border-stone-200 shadow-sm overflow-hidden">
          <div class="p-5 sm:p-6 border-b border-stone-100 flex flex-col md:flex-row md:items-center justify-between gap-4">
            <div>
              <h2 class="text-lg font-bold text-stone-900 font-serif-title">Quản Lý Đơn Hàng & Tiến Trình Cắm Hoa</h2>
              <p class="text-xs text-stone-400">Theo dõi chu kỳ 6 bước, chi tiết thiệp tặng và xuất phiếu giao hàng</p>
            </div>

            <!-- Filter Controls -->
            <div class="flex flex-wrap items-center gap-2 text-xs">
              <input 
                type="text" 
                id="orderSearchInput" 
                onkeyup="if(event.key==='Enter') loadAdminOrders()" 
                placeholder="Tìm mã đơn, tên, SĐT..." 
                class="bg-stone-50 border border-stone-200 rounded-xl px-3 py-2 text-stone-700 focus:ring-1 focus:ring-rose-500 focus:outline-none w-44 sm:w-56"
              />
              <select id="orderStatusFilter" onchange="loadAdminOrders()" class="bg-stone-50 border border-stone-200 rounded-xl px-3 py-2 text-stone-700 font-medium focus:ring-1 focus:ring-rose-500 focus:outline-none">
                <option value="all">Tất cả trạng thái</option>
                <option value="pending_payment">0. Chờ thanh toán</option>
                <option value="confirmed">1. Đã xác nhận TT</option>
                <option value="received">1. Đã tiếp nhận</option>
                <option value="preparing">2. Đang cắm hoa</option>
                <option value="photo_ready">3. Đã chụp ảnh QC</option>
                <option value="delivering">4. Đang giao hàng</option>
                <option value="completed">5. Hoàn tất</option>
                <option value="cancelled">Đã hủy</option>
              </select>
              <select id="orderPaymentFilter" onchange="loadAdminOrders()" class="bg-stone-50 border border-stone-200 rounded-xl px-3 py-2 text-stone-700 font-medium focus:ring-1 focus:ring-rose-500 focus:outline-none">
                <option value="all">Tất cả thanh toán</option>
                <option value="paid">Đã thanh toán</option>
                <option value="unpaid">Chưa thanh toán</option>
                <option value="partially_refunded">Hoàn một phần</option>
                <option value="refunded">Đã hoàn tiền</option>
              </select>
              <button onclick="loadAdminOrders()" class="px-3.5 py-2 bg-stone-900 hover:bg-black text-white rounded-xl font-semibold transition flex items-center space-x-1">
                <i class="ph ph-magnifying-glass"></i>
                <span>Lọc</span>
              </button>
              <button onclick="openCreateOrderModal()" class="px-3.5 py-2 bg-rose-600 hover:bg-rose-700 text-white rounded-xl font-bold shadow transition flex items-center space-x-1">
                <i class="ph ph-plus-bold"></i>
                <span>Tạo Đơn Hàng</span>
              </button>
            </div>
          </div>

          <!-- Table -->
          <div class="overflow-x-auto">
            <table class="w-full text-left text-xs text-stone-600">
              <thead class="bg-stone-50 text-[11px] text-stone-400 uppercase border-b border-stone-200/80">
                <tr>
                  <th class="py-3 px-4 font-semibold">Mã Đơn</th>
                  <th class="py-3 px-4 font-semibold">Khách Hàng / Nhận</th>
                  <th class="py-3 px-4 font-semibold">Giao Hàng</th>
                  <th class="py-3 px-4 font-semibold">Sản Phẩm Hoa</th>
                  <th class="py-3 px-4 font-semibold">Thiệp / Băng Rôn</th>
                  <th class="py-3 px-4 font-semibold">Tổng Tiền</th>
                  <th class="py-3 px-4 font-semibold">Trạng Thái</th>
                  <th class="py-3 px-4 font-semibold">Ảnh Thành Phẩm</th>
                  <th class="py-3 px-4 font-semibold text-right">Thao Tác</th>
                </tr>
              </thead>
              <tbody id="ordersTableBody" class="divide-y divide-stone-100">
                <!-- Rendered via JS -->
              </tbody>
            </table>
          </div>
        </div>
      </section>

      <!-- ================= 3. VIEW: PAYMENTS ================= -->
      <section id="view-payments" class="hidden space-y-5">
        <!-- Trạng thái cấu hình cổng thanh toán -->
        <div id="payGatewayHealthBanner" class="bg-white rounded-2xl border border-stone-200 p-4 flex flex-wrap items-center justify-between gap-3 text-xs">
          <div class="flex items-center space-x-2 text-stone-600">
            <i class="ph ph-plugs-connected text-base text-rose-600"></i>
            <span class="font-bold text-stone-800">Trạng thái kết nối cổng thanh toán:</span>
          </div>
          <div id="payGatewayBadges" class="flex flex-wrap items-center gap-2 text-[11px] text-stone-500">
            Đang kiểm tra cấu hình...
          </div>
        </div>

        <!-- Thẻ thống kê tổng quan -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
          <div class="bg-white p-5 rounded-2xl border border-stone-200 shadow-sm">
            <span class="text-xs text-stone-400 font-semibold block mb-1">Thực Thu Ròng (Net Paid)</span>
            <h3 id="payTotalCollected" class="text-2xl font-bold text-emerald-600 font-serif-title">-- ₫</h3>
            <span id="payCountPaid" class="text-[11px] text-emerald-700 font-medium">-- giao dịch thành công</span>
          </div>
          <div class="bg-white p-5 rounded-2xl border border-stone-200 shadow-sm">
            <span class="text-xs text-stone-400 font-semibold block mb-1">COD Chờ Thu & Đang Chờ TT</span>
            <h3 id="payPendingCod" class="text-2xl font-bold text-amber-600 font-serif-title">-- ₫</h3>
            <span id="payPendingMeta" class="text-[11px] text-amber-700">-- giao dịch đang chờ</span>
          </div>
          <div class="bg-white p-5 rounded-2xl border border-stone-200 shadow-sm">
            <span class="text-xs text-stone-400 font-semibold block mb-1">Tổng Tiền Đã Hoàn (Refund)</span>
            <h3 id="payTotalRefunded" class="text-2xl font-bold text-purple-600 font-serif-title">-- ₫</h3>
            <span class="text-[11px] text-stone-400">Bao gồm hoàn một phần & toàn phần</span>
          </div>
          <div class="bg-white p-5 rounded-2xl border border-stone-200 shadow-sm">
            <span class="text-xs text-stone-400 font-semibold block mb-1">Cần Đối Soát / Thất Bại</span>
            <h3 id="payReconcileCount" class="text-2xl font-bold text-rose-600 font-serif-title">0</h3>
            <span id="payFailedExpiredMeta" class="text-[11px] text-stone-500">Lỗi / hết hạn: --</span>
          </div>
        </div>

        <!-- Tỷ trọng phương thức & doanh thu 14 ngày -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
          <div class="bg-white rounded-2xl border border-stone-200 p-4">
            <h3 class="text-xs font-bold text-stone-700 uppercase tracking-wider mb-3 flex items-center gap-1.5">
              <i class="ph ph-chart-pie-slice text-rose-600"></i>
              <span>Doanh Thu Theo Cổng / Phương Thức</span>
            </h3>
            <div id="payByMethodContainer" class="grid grid-cols-2 sm:grid-cols-4 gap-2 text-xs">
              <span class="text-stone-400">Đang tải...</span>
            </div>
          </div>
          <div class="bg-white rounded-2xl border border-stone-200 p-4">
            <h3 class="text-xs font-bold text-stone-700 uppercase tracking-wider mb-3 flex items-center gap-1.5">
              <i class="ph ph-trend-up text-emerald-600"></i>
              <span>Dòng Tiền Thực Thu 14 Ngày Gần Nhất</span>
            </h3>
            <div id="payDailyRevenueContainer" class="flex items-end gap-1.5 h-20 overflow-x-auto pb-1 text-[10px] text-stone-500">
              <span>Đang tải...</span>
            </div>
          </div>
        </div>

        <div class="bg-white rounded-3xl border border-stone-200 shadow-sm overflow-hidden">
          <div class="p-5 sm:p-6 border-b border-stone-100 space-y-4">
            <div class="flex flex-col md:flex-row md:items-center justify-between gap-3">
              <div>
                <h2 class="text-lg font-bold text-stone-900 font-serif-title">Sổ Giao Dịch, Webhook & Đối Soát Tài Chính</h2>
                <p class="text-xs text-stone-400">Theo dõi VietQR, VNPay, MoMo, COD — kiểm tra log Webhook và xử lý đối soát/hoàn tiền</p>
              </div>
              <div class="flex flex-wrap items-center gap-2 text-xs">
                <button type="button" onclick="exportPaymentsCsv()" class="px-3 py-2 bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200 rounded-xl font-semibold transition flex items-center space-x-1">
                  <i class="ph ph-file-csv text-base"></i>
                  <span>Xuất CSV</span>
                </button>
                <button type="button" onclick="loadPaymentsList(1)" class="px-3.5 py-2 bg-stone-900 hover:bg-black text-white rounded-xl font-semibold transition flex items-center space-x-1">
                  <i class="ph ph-arrows-clockwise"></i>
                  <span>Làm Mới / Đối Soát</span>
                </button>
              </div>
            </div>

            <!-- Thanh lọc nâng cao -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-2 text-xs">
              <input type="text" id="paySearchInput" placeholder="Tìm mã đơn, mã TT, SĐT..." onkeydown="if(event.key==='Enter') loadPaymentsList(1)" class="bg-stone-50 border border-stone-200 rounded-xl px-3 py-2 text-stone-700 focus:outline-none focus:ring-1 focus:ring-rose-500" />
              <select id="payMethodFilter" onchange="loadPaymentsList(1)" class="bg-stone-50 border border-stone-200 rounded-xl px-3 py-2 text-stone-700 font-medium focus:outline-none">
                <option value="all">Tất cả phương thức</option>
                <option value="vietqr">VietQR (Ngân hàng)</option>
                <option value="vnpay">VNPay</option>
                <option value="momo">Ví MoMo</option>
                <option value="cod">Tiền mặt (COD)</option>
                <option value="bank_transfer">Chuyển khoản khác</option>
              </select>
              <select id="payProviderFilter" onchange="loadPaymentsList(1)" class="bg-stone-50 border border-stone-200 rounded-xl px-3 py-2 text-stone-700 font-medium focus:outline-none">
                <option value="all">Tất cả cổng</option>
                <option value="bank_transfer">Bank / VietQR</option>
                <option value="vnpay">VNPay Gateway</option>
                <option value="momo">MoMo Wallet</option>
                <option value="cod">COD Nội Bộ</option>
              </select>
              <select id="payStatusFilter" onchange="loadPaymentsList(1)" class="bg-stone-50 border border-stone-200 rounded-xl px-3 py-2 text-stone-700 font-medium focus:outline-none">
                <option value="all">Tất cả trạng thái</option>
                <option value="paid">Đã thanh toán (Paid)</option>
                <option value="pending">Đang chờ (Pending)</option>
                <option value="processing">Đang xác minh</option>
                <option value="unpaid">Chưa thanh toán (Nhóm)</option>
                <option value="failed">Thất bại (Failed)</option>
                <option value="expired">Hết hạn (Expired)</option>
                <option value="cancelled">Đã hủy</option>
                <option value="partially_refunded">Hoàn một phần</option>
                <option value="refunded">Đã hoàn tiền</option>
              </select>
              <input type="date" id="payDateFrom" onchange="loadPaymentsList(1)" title="Từ ngày" class="bg-stone-50 border border-stone-200 rounded-xl px-3 py-2 text-stone-700 focus:outline-none" />
              <div class="flex items-center gap-2">
                <input type="date" id="payDateTo" onchange="loadPaymentsList(1)" title="Đến ngày" class="w-full bg-stone-50 border border-stone-200 rounded-xl px-3 py-2 text-stone-700 focus:outline-none" />
              </div>
            </div>
            <div class="flex items-center justify-between text-xs pt-1">
              <label class="inline-flex items-center space-x-2 cursor-pointer text-rose-700 font-semibold">
                <input type="checkbox" id="payReconcileOnly" onchange="loadPaymentsList(1)" class="rounded text-rose-600 focus:ring-rose-500" />
                <span>Chỉ hiển thị giao dịch bất thường / cần đối soát (lệch tiền, thanh toán kép, quá hạn, hủy đơn đã trả)</span>
              </label>
              <span id="payTotalRecordsLabel" class="text-[11px] text-stone-400">-- bản ghi</span>
            </div>
          </div>

          <div class="overflow-x-auto">
            <table class="w-full text-left text-xs text-stone-600">
              <thead class="bg-stone-50 text-[11px] text-stone-400 uppercase border-b border-stone-200/80">
                <tr>
                  <th class="py-3 px-4 font-semibold">Mã GD / Đơn Hàng</th>
                  <th class="py-3 px-4 font-semibold">Khách Hàng</th>
                  <th class="py-3 px-4 font-semibold">Phương Thức & Cổng</th>
                  <th class="py-3 px-4 font-semibold">Số Tiền / Đã Hoàn</th>
                  <th class="py-3 px-4 font-semibold">Trạng Thái TT</th>
                  <th class="py-3 px-4 font-semibold">Trạng Thái Đơn & Cảnh Báo</th>
                  <th class="py-3 px-4 font-semibold">Thời Gian</th>
                  <th class="py-3 px-4 font-semibold text-right">Thao Tác Đối Soát</th>
                </tr>
              </thead>
              <tbody id="paymentsTableBody" class="divide-y divide-stone-100">
                <!-- Rendered via JS -->
              </tbody>
            </table>
          </div>
          <div id="paymentsPagination" class="px-5 py-3 border-t border-stone-100 flex items-center justify-between text-xs text-stone-500"></div>
        </div>
      </section>

      <!-- ================= 4. VIEW: DELIVERY & QC ================= -->
      <section id="view-delivery" class="hidden space-y-5">
        <div class="bg-white rounded-3xl border border-stone-200 shadow-sm overflow-hidden">
          <div class="p-5 sm:p-6 border-b border-stone-100 flex flex-col md:flex-row md:items-center justify-between gap-4">
            <div>
              <h2 class="text-lg font-bold text-stone-900 font-serif-title">Điều Phối Florist Cắm Hoa & Kiểm Định Chất Lượng (QC)</h2>
              <p class="text-xs text-stone-400">Kiểm tra 5 tiêu chí hoa tươi, chụp ảnh mẫu thành phẩm và bàn giao Shipper</p>
            </div>

            <div class="flex items-center space-x-2 text-xs">
              <button onclick="switchDeliveryStage('all')" id="btnStageAll" class="px-3 py-1.5 rounded-xl font-bold bg-stone-900 text-white">Tất Cả Đơn</button>
              <button onclick="switchDeliveryStage('florist')" id="btnStageFlorist" class="px-3 py-1.5 rounded-xl font-semibold bg-stone-100 text-stone-600 hover:bg-stone-200">Cần Cắm Hoa</button>
              <button onclick="switchDeliveryStage('qc')" id="btnStageQC" class="px-3 py-1.5 rounded-xl font-semibold bg-stone-100 text-stone-600 hover:bg-stone-200">Chờ Duyệt Ảnh QC</button>
              <button onclick="switchDeliveryStage('shipping')" id="btnStageShipping" class="px-3 py-1.5 rounded-xl font-semibold bg-stone-100 text-stone-600 hover:bg-stone-200">Đang Giao Hỏa Tốc</button>
            </div>
          </div>

          <div class="overflow-x-auto">
            <table class="w-full text-left text-xs text-stone-600">
              <thead class="bg-stone-50 text-[11px] text-stone-400 uppercase border-b border-stone-200/80">
                <tr>
                  <th class="py-3 px-4 font-semibold">Đơn Hàng</th>
                  <th class="py-3 px-4 font-semibold">Người Nhận & Địa Chỉ</th>
                  <th class="py-3 px-4 font-semibold">Khung Giờ Giao</th>
                  <th class="py-3 px-4 font-semibold">Florist Phụ Trách</th>
                  <th class="py-3 px-4 font-semibold">Shipper Giao</th>
                  <th class="py-3 px-4 font-semibold">Tiêu Chuẩn QC</th>
                  <th class="py-3 px-4 font-semibold">Ảnh Thành Phẩm</th>
                  <th class="py-3 px-4 font-semibold text-right">Quy Trình</th>
                </tr>
              </thead>
              <tbody id="deliveryTableBody" class="divide-y divide-stone-100">
                <!-- Rendered via JS -->
              </tbody>
            </table>
          </div>
        </div>
      </section>

      <!-- ================= 5. VIEW: PRODUCTS ================= -->
      <section id="view-products" class="hidden space-y-5">
        <div class="bg-white rounded-3xl border border-stone-200 shadow-sm overflow-hidden">
          <div class="p-5 sm:p-6 border-b border-stone-100 flex flex-col md:flex-row md:items-center justify-between gap-4">
            <div>
              <h2 class="text-lg font-bold text-stone-900 font-serif-title">Danh Mục & Bảng Giá Hoa Tươi</h2>
              <p class="text-xs text-stone-400">Quản lý mẫu hoa, giá bán, giá vốn (cost), biên lợi nhuận % và tồn kho</p>
            </div>

            <div class="flex flex-wrap items-center gap-2 text-xs">
              <input 
                type="text" 
                id="productSearchInput" 
                onkeyup="if(event.key==='Enter') loadAdminProducts()" 
                placeholder="Tìm hoa, mã SKU..." 
                class="bg-stone-50 border border-stone-200 rounded-xl px-3 py-2 text-stone-700 focus:outline-none w-48"
              />
              <select id="productCategoryFilter" onchange="loadAdminProducts()" class="bg-stone-50 border border-stone-200 rounded-xl px-3 py-2 text-stone-700 font-medium focus:outline-none">
                <option value="0">Tất cả danh mục</option>
              </select>
              <select id="productTypeFilter" onchange="loadAdminProducts()" class="bg-stone-50 border border-stone-200 rounded-xl px-3 py-2 text-stone-700 font-medium focus:outline-none">
                <option value="0">Tất cả loại SP</option>
              </select>
              <select id="productStatusFilter" onchange="loadAdminProducts()" class="bg-stone-50 border border-stone-200 rounded-xl px-3 py-2 text-stone-700 font-medium focus:outline-none">
                <option value="">Tất cả trạng thái</option>
                <option value="active">Đang mở bán</option>
                <option value="inactive">Tạm ngừng bán</option>
              </select>
              <select id="productStockFilter" onchange="loadAdminProducts()" class="bg-stone-50 border border-stone-200 rounded-xl px-3 py-2 text-stone-700 font-medium focus:outline-none">
                <option value="">Tất cả tồn kho</option>
                <option value="in_stock">Còn hàng dồi dào (>5)</option>
                <option value="low_stock">Sắp hết hàng (1-5)</option>
                <option value="out_of_stock">Hết hàng (0)</option>
              </select>
              <select id="productSortFilter" onchange="loadAdminProducts()" class="bg-stone-50 border border-stone-200 rounded-xl px-3 py-2 text-stone-700 font-medium focus:outline-none">
                <option value="id_desc">Mới nhất (ID giảm)</option>
                <option value="id_asc">Cũ nhất (ID tăng)</option>
                <option value="price_asc">Giá bán tăng dần</option>
                <option value="price_desc">Giá bán giảm dần</option>
                <option value="stock_asc">Tồn kho ít nhất</option>
                <option value="stock_desc">Tồn kho nhiều nhất</option>
                <option value="name_asc">Tên hoa A-Z</option>
                <option value="rating_desc">Đánh giá cao nhất</option>
              </select>
              <button onclick="openProductModal()" class="px-4 py-2 bg-rose-600 hover:bg-rose-700 text-white rounded-xl font-bold shadow-sm transition flex items-center space-x-1.5">
                <i class="ph ph-plus-circle text-base"></i>
                <span>Thêm Hoa Mới</span>
              </button>
            </div>
          </div>

          <div class="overflow-x-auto">
            <table class="w-full text-left text-xs text-stone-600">
              <thead class="bg-stone-50 text-[11px] text-stone-400 uppercase border-b border-stone-200/80">
                <tr>
                  <th class="py-3 px-4 font-semibold">Ảnh / Mẫu Hoa</th>
                  <th class="py-3 px-4 font-semibold">SKU / Phân Loại</th>
                  <th class="py-3 px-4 font-semibold">Giá Bán</th>
                  <th class="py-3 px-4 font-semibold">Giá Vốn (Cost)</th>
                  <th class="py-3 px-4 font-semibold">Biên Lợi Nhuận</th>
                  <th class="py-3 px-4 font-semibold">Tồn Kho</th>
                  <th class="py-3 px-4 font-semibold">Trạng Thái</th>
                  <th class="py-3 px-4 font-semibold text-right">Thao Tác</th>
                </tr>
              </thead>
              <tbody id="productsTableBody" class="divide-y divide-stone-100">
                <!-- Rendered via JS -->
              </tbody>
            </table>
          </div>
        </div>
      </section>

      <!-- ================= 6. VIEW: CATEGORIES ================= -->
      <section id="view-categories" class="hidden space-y-5">
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
          <div class="bg-white p-4 rounded-2xl border border-stone-200 shadow-sm flex items-center justify-between">
            <div>
              <span class="text-xs text-stone-400 font-semibold block mb-0.5">Tổng Danh Mục</span>
              <h4 id="catStatTotal" class="text-xl font-bold text-stone-900 font-serif-title">--</h4>
            </div>
            <div class="w-10 h-10 rounded-xl bg-stone-100 text-stone-700 flex items-center justify-center text-lg"><i class="ph ph-folders"></i></div>
          </div>
          <div class="bg-white p-4 rounded-2xl border border-stone-200 shadow-sm flex items-center justify-between">
            <div>
              <span class="text-xs text-stone-400 font-semibold block mb-0.5">Đang Hiển Thị (Client)</span>
              <h4 id="catStatActive" class="text-xl font-bold text-emerald-600 font-serif-title">--</h4>
            </div>
            <div class="w-10 h-10 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center text-lg"><i class="ph ph-eye"></i></div>
          </div>
          <div class="bg-white p-4 rounded-2xl border border-stone-200 shadow-sm flex items-center justify-between">
            <div>
              <span class="text-xs text-stone-400 font-semibold block mb-0.5">Đang Ẩn</span>
              <h4 id="catStatHidden" class="text-xl font-bold text-amber-600 font-serif-title">--</h4>
            </div>
            <div class="w-10 h-10 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center text-lg"><i class="ph ph-eye-slash"></i></div>
          </div>
        </div>

        <div class="bg-white rounded-3xl border border-stone-200 shadow-sm overflow-hidden">
          <div class="p-5 sm:p-6 border-b border-stone-100 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
            <div>
              <h2 class="text-lg font-bold text-stone-900 font-serif-title">Quản Lý Danh Mục Sản Phẩm</h2>
              <p class="text-xs text-stone-400">Phân cấp danh mục, xem sản phẩm liên kết, ẩn/hiện an toàn hoặc chuyển danh mục trước khi xóa</p>
            </div>
            <div class="flex flex-wrap items-center gap-2 text-xs">
              <input
                type="text"
                id="catSearchInput"
                onkeyup="if(event.key==='Enter') loadAdminCategories(1)"
                placeholder="Tìm tên, mã danh mục, slug..."
                class="bg-stone-50 border border-stone-200 rounded-xl px-3 py-2 text-stone-700 focus:ring-1 focus:ring-rose-500 focus:outline-none w-48 sm:w-56"
              />
              <select id="catStatusFilter" onchange="loadAdminCategories(1)" class="bg-stone-50 border border-stone-200 rounded-xl px-3 py-2 text-stone-700 font-medium focus:outline-none">
                <option value="all">Tất cả trạng thái</option>
                <option value="active">Đang hiển thị</option>
                <option value="hidden">Đang ẩn</option>
              </select>
              <select id="catSortFilter" onchange="loadAdminCategories(1)" class="bg-stone-50 border border-stone-200 rounded-xl px-3 py-2 text-stone-700 font-medium focus:outline-none">
                <option value="order_asc">Theo thứ tự hiển thị</option>
                <option value="newest">Mới tạo nhất</option>
                <option value="name_asc">Tên A - Z</option>
                <option value="products_desc">Nhiều sản phẩm nhất</option>
              </select>
              <button onclick="openCategoryModal()" class="px-4 py-2 bg-rose-600 hover:bg-rose-700 text-white rounded-xl font-bold shadow-sm transition flex items-center space-x-1.5">
                <i class="ph ph-plus-circle text-base"></i>
                <span>Thêm Danh Mục</span>
              </button>
            </div>
          </div>

          <div class="overflow-x-auto">
            <table class="w-full text-left text-xs text-stone-600">
              <thead class="bg-stone-50 text-[11px] text-stone-400 uppercase border-b border-stone-200/80">
                <tr>
                  <th class="py-3 px-4 font-semibold">Hình Ảnh</th>
                  <th class="py-3 px-4 font-semibold">Tên Danh Mục</th>
                  <th class="py-3 px-4 font-semibold">Mã Danh Mục</th>
                  <th class="py-3 px-4 font-semibold">Số Sản Phẩm</th>
                  <th class="py-3 px-4 font-semibold text-center">Thứ Tự</th>
                  <th class="py-3 px-4 font-semibold">Trạng Thái</th>
                  <th class="py-3 px-4 font-semibold">Ngày Tạo</th>
                  <th class="py-3 px-4 font-semibold text-right">Thao Tác</th>
                </tr>
              </thead>
              <tbody id="categoriesTableBody" class="divide-y divide-stone-100">
                <!-- Rendered via JS -->
              </tbody>
            </table>
          </div>
          <div id="categoriesPagination" class="p-4 border-t border-stone-100 flex items-center justify-between text-xs text-stone-500"></div>
        </div>
      </section>

      <!-- ================= 6B. VIEW: PRODUCT TYPES & DYNAMIC ATTRIBUTES ================= -->
      <section id="view-product-types" class="hidden space-y-5">
        <div class="flex flex-wrap items-center justify-between gap-3">
          <div class="flex items-center space-x-2">
            <button onclick="switchProductTypeSubTab('types')" id="btnSubTabTypes" class="px-4 py-2 rounded-xl text-xs font-bold bg-rose-600 text-white shadow-sm flex items-center space-x-1.5">
              <i class="ph ph-squares-four"></i>
              <span>Quản Lý Loại Sản Phẩm</span>
            </button>
            <button onclick="switchProductTypeSubTab('attributes')" id="btnSubTabAttrs" class="px-4 py-2 rounded-xl text-xs font-bold bg-white text-stone-600 hover:text-stone-900 border border-stone-200 flex items-center space-x-1.5">
              <i class="ph ph-sliders"></i>
              <span>Quản Lý Thuộc Tính Động</span>
            </button>
          </div>
          <div class="flex items-center space-x-2">
            <button onclick="openProductTypeModal()" class="px-4 py-2 bg-rose-600 hover:bg-rose-700 text-white rounded-xl text-xs font-bold shadow-sm flex items-center space-x-1.5">
              <i class="ph ph-plus-circle text-base"></i>
              <span>Thêm Loại Sản Phẩm</span>
            </button>
            <button onclick="openAttributeModal()" class="px-4 py-2 bg-stone-900 hover:bg-black text-white rounded-xl text-xs font-bold shadow-sm flex items-center space-x-1.5">
              <i class="ph ph-plus-circle text-base"></i>
              <span>Thêm Thuộc Tính</span>
            </button>
          </div>
        </div>

        <!-- Panel 1: Product Types -->
        <div id="productTypesPanel" class="bg-white rounded-3xl border border-stone-200 shadow-sm overflow-hidden">
          <div class="p-5 border-b border-stone-100">
            <h3 class="text-base font-bold text-stone-900 font-serif-title">Danh Sách Loại Sản Phẩm &amp; Bộ Thuộc Tính Riêng</h3>
            <p class="text-xs text-stone-400">Mỗi loại sản phẩm sở hữu bộ thuộc tính độc lập (Bó hoa, Giỏ hoa, Hộp hoa, Bình hoa, Kệ hoa, Vòng hoa, Chậu lan, Combo...)</p>
          </div>
          <div class="overflow-x-auto">
            <table class="w-full text-left text-xs text-stone-600">
              <thead class="bg-stone-50 text-[11px] text-stone-400 uppercase border-b border-stone-200">
                <tr>
                  <th class="py-3 px-4 font-semibold">Loại Sản Phẩm</th>
                  <th class="py-3 px-4 font-semibold">Mã Code / Slug</th>
                  <th class="py-3 px-4 font-semibold">Thuộc Tính Gắn Kết</th>
                  <th class="py-3 px-4 font-semibold text-center">Số SP Dùng</th>
                  <th class="py-3 px-4 font-semibold">Thứ Tự</th>
                  <th class="py-3 px-4 font-semibold">Trạng Thái</th>
                  <th class="py-3 px-4 font-semibold text-right">Thao Tác</th>
                </tr>
              </thead>
              <tbody id="productTypesTableBody" class="divide-y divide-stone-100"></tbody>
            </table>
          </div>
        </div>

        <!-- Panel 2: Attributes -->
        <div id="attributesPanel" class="hidden bg-white rounded-3xl border border-stone-200 shadow-sm overflow-hidden">
          <div class="p-5 border-b border-stone-100 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div>
              <h3 class="text-base font-bold text-stone-900 font-serif-title">Thư Viện Thuộc Tính Động</h3>
              <p class="text-xs text-stone-400">Quản lý tên, mã, kiểu dữ liệu, đơn vị, lựa chọn (Options) và quyền lọc phía khách hàng</p>
            </div>
            <input type="text" id="attrSearchInput" oninput="renderAttributesTable()" placeholder="Tìm thuộc tính..." class="bg-stone-50 border border-stone-200 rounded-xl px-3 py-2 text-xs text-stone-700 focus:outline-none w-56" />
          </div>
          <div class="overflow-x-auto">
            <table class="w-full text-left text-xs text-stone-600">
              <thead class="bg-stone-50 text-[11px] text-stone-400 uppercase border-b border-stone-200">
                <tr>
                  <th class="py-3 px-4 font-semibold">Tên &amp; Mã Thuộc Tính</th>
                  <th class="py-3 px-4 font-semibold">Kiểu Dữ Liệu</th>
                  <th class="py-3 px-4 font-semibold">Đơn Vị / Lựa Chọn</th>
                  <th class="py-3 px-4 font-semibold">Bộ Lọc Client</th>
                  <th class="py-3 px-4 font-semibold">Loại SP Áp Dụng</th>
                  <th class="py-3 px-4 font-semibold text-center">Dữ Liệu SP</th>
                  <th class="py-3 px-4 font-semibold text-right">Thao Tác</th>
                </tr>
              </thead>
              <tbody id="attributesTableBody" class="divide-y divide-stone-100"></tbody>
            </table>
          </div>
        </div>
      </section>

      <!-- ================= 6C. VIEW: PRODUCT IMAGE LIBRARY & LICENSE MANAGEMENT ================= -->
      <section id="view-images" class="hidden space-y-5">
        <div class="grid grid-cols-2 lg:grid-cols-5 gap-3">
          <div class="bg-white p-4 rounded-2xl border border-stone-200 shadow-sm">
            <span class="text-[11px] text-stone-400 font-semibold block">Tổng Sản Phẩm / Ảnh</span>
            <h4 id="imgStatTotal" class="text-xl font-bold text-stone-900 font-serif-title mt-0.5">--</h4>
          </div>
          <div class="bg-white p-4 rounded-2xl border border-stone-200 shadow-sm">
            <span class="text-[11px] text-stone-400 font-semibold block">Đủ Ảnh Đại Diện</span>
            <h4 id="imgStatMainOk" class="text-xl font-bold text-emerald-600 font-serif-title mt-0.5">--</h4>
          </div>
          <div class="bg-white p-4 rounded-2xl border border-stone-200 shadow-sm">
            <span class="text-[11px] text-stone-400 font-semibold block">Đủ 3+ Ảnh Chi Tiết</span>
            <h4 id="imgStatDetailOk" class="text-xl font-bold text-sky-600 font-serif-title mt-0.5">--</h4>
          </div>
          <div class="bg-white p-4 rounded-2xl border border-stone-200 shadow-sm">
            <span class="text-[11px] text-stone-400 font-semibold block">Trùng Ảnh / Lỗi / Hotlink</span>
            <h4 id="imgStatIssues" class="text-xl font-bold text-amber-600 font-serif-title mt-0.5">--</h4>
          </div>
          <div class="bg-white p-4 rounded-2xl border border-stone-200 shadow-sm col-span-2 lg:col-span-1">
            <span class="text-[11px] text-stone-400 font-semibold block">Chưa Xác Minh Giấy Phép</span>
            <h4 id="imgStatUnverified" class="text-xl font-bold text-rose-600 font-serif-title mt-0.5">--</h4>
          </div>
        </div>

        <div class="bg-white rounded-3xl border border-stone-200 shadow-sm p-5 space-y-4">
          <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3">
            <div>
              <h3 class="text-base font-bold text-stone-900 font-serif-title">Quản Lý Thư Viện Hình Ảnh &amp; Bản Quyền</h3>
              <p class="text-xs text-stone-400">Chuẩn hóa thư mục theo loại SP / PRDxxx, kiểm soát ảnh trùng lặp, ảnh lỗi và thông tin nguồn gốc</p>
            </div>
            <div class="flex flex-wrap items-center gap-2 text-xs">
              <select id="imgFilterStatus" onchange="loadAdminImagesLibrary()" class="bg-stone-50 border border-stone-200 rounded-xl px-3 py-2 text-stone-700 focus:outline-none">
                <option value="all">Tất cả hình ảnh</option>
                <option value="unverified">Chưa xác minh giấy phép</option>
                <option value="duplicates">Ảnh bị trùng giữa nhiều SP</option>
                <option value="broken">Ảnh lỗi / Hotlink chưa lưu cục bộ</option>
              </select>
              <select id="imgCategoryFilter" onchange="onImgCategoryFilterChange()" class="bg-stone-50 border border-stone-200 rounded-xl px-3 py-2 text-stone-700 focus:outline-none max-w-[200px]">
                <option value="0">Tất cả danh mục</option>
              </select>
              <select id="imgProductFilter" onchange="loadAdminImagesLibrary()" class="bg-stone-50 border border-stone-200 rounded-xl px-3 py-2 text-stone-700 focus:outline-none max-w-[220px]">
                <option value="0">Tất cả sản phẩm</option>
              </select>
              <input type="text" id="imgSearchInput" oninput="debounceLoadImages()" placeholder="Tìm theo tên, SKU, nguồn..." class="bg-stone-50 border border-stone-200 rounded-xl px-3 py-2 text-stone-700 focus:outline-none w-48" />
              <button type="button" onclick="syncImagesManifest()" class="px-3.5 py-2 bg-stone-100 hover:bg-stone-200 text-stone-800 rounded-xl font-bold transition flex items-center space-x-1">
                <i class="ph ph-arrows-clockwise"></i>
                <span>Đồng Bộ JSON</span>
              </button>
              <button type="button" onclick="openBulkImageUploadModal()" class="px-4 py-2 bg-rose-600 hover:bg-rose-700 text-white rounded-xl font-bold shadow-sm transition flex items-center space-x-1.5">
                <i class="ph ph-upload-simple text-base"></i>
                <span>Tải Lên Nhiều Ảnh</span>
              </button>
            </div>
          </div>

          <div id="imagesLibraryGrid" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-4">
            <!-- Render động bởi admin_app.js -->
          </div>
        </div>

        <div class="bg-white rounded-3xl border border-stone-200 shadow-sm overflow-hidden">
          <div class="p-5 border-b border-stone-100 flex items-center justify-between">
            <div>
              <h3 class="text-sm font-bold text-stone-900 font-serif-title">Danh Sách Sản Phẩm Cần Bổ Sung Ảnh (Thiếu ảnh chính hoặc chưa đủ 3 ảnh chi tiết)</h3>
              <p class="text-xs text-stone-400">Bấm "+ Tải ảnh" để bổ sung ảnh trực tiếp vào thư mục PRDxxx của sản phẩm đó</p>
            </div>
            <span id="missingProductsBadge" class="text-xs font-bold px-3 py-1 rounded-full bg-rose-50 text-rose-700">0 sản phẩm</span>
          </div>
          <div class="overflow-x-auto max-h-80">
            <table class="w-full text-left text-xs text-stone-600">
              <thead class="bg-stone-50 text-[11px] text-stone-400 uppercase border-b border-stone-200 sticky top-0">
                <tr>
                  <th class="py-2.5 px-4 font-semibold">Mã PRD / SKU</th>
                  <th class="py-2.5 px-4 font-semibold">Tên Sản Phẩm</th>
                  <th class="py-2.5 px-4 font-semibold">Loại SP</th>
                  <th class="py-2.5 px-4 font-semibold text-center">Ảnh Chính</th>
                  <th class="py-2.5 px-4 font-semibold text-center">Ảnh Chi Tiết</th>
                  <th class="py-2.5 px-4 font-semibold text-right">Bổ Sung</th>
                </tr>
              </thead>
              <tbody id="missingImagesProductsBody" class="divide-y divide-stone-100"></tbody>
            </table>
          </div>
        </div>
      </section>

      <!-- ================= 7. VIEW: INVENTORY & MATERIALS ================= -->
      <section id="view-inventory" class="hidden space-y-5">
        <!-- Sub Tabs -->
        <div class="flex items-center space-x-2 border-b border-stone-200 pb-2">
          <button onclick="switchInventorySubTab('materials')" id="btnInvMaterials" class="px-4 py-2 rounded-xl text-xs font-bold bg-rose-600 text-white shadow-sm flex items-center space-x-1.5">
            <i class="ph ph-flower-tulip"></i>
            <span>Kho Nguyên Vật Liệu & Hoa Tươi</span>
          </button>
          <button onclick="switchInventorySubTab('products')" id="btnInvProducts" class="px-4 py-2 rounded-xl text-xs font-bold bg-white text-stone-600 hover:text-stone-900 border border-stone-200 flex items-center space-x-1.5">
            <i class="ph ph-package"></i>
            <span>Kho Mẫu Hoa Thành Phẩm</span>
          </button>
        </div>

        <!-- Material Summary & Table -->
        <div id="materialsWrap" class="space-y-4">
          <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <div class="bg-white p-4 rounded-2xl border border-stone-200 shadow-sm">
              <span class="text-xs text-stone-400 font-semibold block mb-0.5">Tổng Nguyên Liệu Đang Quản Lý</span>
              <h4 id="matTotalItems" class="text-xl font-bold text-stone-900 font-serif-title">-- Mặt hàng</h4>
            </div>
            <div class="bg-white p-4 rounded-2xl border border-stone-200 shadow-sm">
              <span class="text-xs text-stone-400 font-semibold block mb-0.5">Vật Tư Cần Nhập Thêm</span>
              <h4 id="matLowStockCount" class="text-xl font-bold text-rose-600 font-serif-title">-- Cảnh báo</h4>
            </div>
            <div class="bg-white p-4 rounded-2xl border border-stone-200 shadow-sm">
              <span class="text-xs text-stone-400 font-semibold block mb-0.5">Ước Tính Giá Trị Tồn Kho</span>
              <h4 id="matTotalValuation" class="text-xl font-bold text-emerald-600 font-serif-title">-- ₫</h4>
            </div>
          </div>

          <div class="bg-white rounded-3xl border border-stone-200 shadow-sm overflow-hidden">
            <div class="p-5 border-b border-stone-100 flex flex-col md:flex-row md:items-center justify-between gap-4">
              <div>
                <h3 class="font-bold text-stone-900 font-serif-title text-base">Danh Mục Cành Hoa, Giấy Gói, Ruy Băng & Phụ Liệu</h3>
                <p class="text-xs text-stone-400">Kiểm soát chặt chẽ tỷ lệ hao hụt hoa tươi và phụ kiện cắm hoa</p>
              </div>

              <div class="flex items-center space-x-2 text-xs">
                <select id="matCategoryFilter" onchange="loadMaterialsList()" class="bg-stone-50 border border-stone-200 rounded-xl px-3 py-2 text-stone-700 focus:outline-none">
                  <option value="all">Tất cả nhóm vật tư</option>
                  <option value="flower_fresh">Hoa tươi cắt cành</option>
                  <option value="wrapping_paper">Giấy gói lụa Hàn Quốc</option>
                  <option value="ribbon">Ruy băng / Nơ</option>
                  <option value="basket_vase">Giỏ gỗ / Bình gốm</option>
                  <option value="accessories">Xốp Oasis / Phụ kiện</option>
                </select>
                <button onclick="openMaterialModal()" class="px-4 py-2 bg-rose-600 hover:bg-rose-700 text-white rounded-xl font-bold shadow-sm transition flex items-center space-x-1">
                  <i class="ph ph-plus-circle"></i>
                  <span>Thêm Vật Tư Mới</span>
                </button>
              </div>
            </div>

            <div class="overflow-x-auto">
              <table class="w-full text-left text-xs text-stone-600">
                <thead class="bg-stone-50 text-[11px] text-stone-400 uppercase border-b border-stone-200/80">
                  <tr>
                    <th class="py-3 px-4 font-semibold">Mã Vật Tư</th>
                    <th class="py-3 px-4 font-semibold">Tên Vật Liệu / Hoa</th>
                    <th class="py-3 px-4 font-semibold">Phân Loại</th>
                    <th class="py-3 px-4 font-semibold">Đơn Vị Tính</th>
                    <th class="py-3 px-4 font-semibold">Số Lượng Tồn</th>
                    <th class="py-3 px-4 font-semibold">Đơn Giá Vốn</th>
                    <th class="py-3 px-4 font-semibold">Nhà Cung Cấp</th>
                    <th class="py-3 px-4 font-semibold">Trạng Thái</th>
                    <th class="py-3 px-4 font-semibold text-right">Điều Chỉnh Kho</th>
                  </tr>
                </thead>
                <tbody id="materialsTableBody" class="divide-y divide-stone-100">
                  <!-- Rendered via JS -->
                </tbody>
              </table>
            </div>
          </div>
        </div>

        <!-- Product Inventory Wrap -->
        <div id="productInventoryWrap" class="hidden space-y-4">
          <div class="bg-white rounded-3xl border border-stone-200 shadow-sm overflow-hidden p-5">
            <h3 class="font-bold text-stone-900 font-serif-title text-base mb-4">Tồn Kho Mẫu Hoa & Lịch Sử Xuất/Nhập/Bán</h3>
            <div id="prodInvTableContainer" class="overflow-x-auto">
              <!-- Rendered via JS -->
            </div>
          </div>
        </div>
      </section>

      <!-- ================= 8. VIEW: PROMOTIONS ================= -->
      <section id="view-promotions" class="hidden space-y-5">
        <!-- KPI Cards -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
          <div class="bg-white p-4 rounded-2xl border border-stone-200 shadow-sm flex items-center justify-between">
            <div>
              <span class="text-xs text-stone-400 font-semibold block mb-0.5">Đang Diễn Ra</span>
              <h4 id="promoStatActive" class="text-xl font-bold text-emerald-600 font-serif-title">--</h4>
            </div>
            <div class="w-10 h-10 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center text-lg"><i class="ph ph-lightning"></i></div>
          </div>
          <div class="bg-white p-4 rounded-2xl border border-stone-200 shadow-sm flex items-center justify-between">
            <div>
              <span class="text-xs text-stone-400 font-semibold block mb-0.5">Đã Lên Lịch / Tạm Dừng</span>
              <h4 id="promoStatScheduled" class="text-xl font-bold text-blue-600 font-serif-title">--</h4>
            </div>
            <div class="w-10 h-10 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center text-lg"><i class="ph ph-calendar-check"></i></div>
          </div>
          <div class="bg-white p-4 rounded-2xl border border-stone-200 shadow-sm flex items-center justify-between">
            <div>
              <span class="text-xs text-stone-400 font-semibold block mb-0.5">Tổng Lượt Đã Dùng</span>
              <h4 id="promoStatTotalUsed" class="text-xl font-bold text-stone-900 font-serif-title">--</h4>
            </div>
            <div class="w-10 h-10 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center text-lg"><i class="ph ph-ticket"></i></div>
          </div>
          <div class="bg-white p-4 rounded-2xl border border-stone-200 shadow-sm flex items-center justify-between">
            <div>
              <span class="text-xs text-stone-400 font-semibold block mb-0.5">Tổng Tiền Đã Giảm</span>
              <h4 id="promoStatTotalSaved" class="text-xl font-bold text-rose-600 font-serif-title">-- ₫</h4>
            </div>
            <div class="w-10 h-10 rounded-xl bg-rose-50 text-rose-600 flex items-center justify-center text-lg"><i class="ph ph-currency-circle-dollar"></i></div>
          </div>
        </div>

        <div class="bg-white rounded-3xl border border-stone-200 shadow-sm overflow-hidden">
          <div class="p-5 sm:p-6 border-b border-stone-100 space-y-4">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
              <div>
                <h2 class="text-lg font-bold text-stone-900 font-serif-title">Quản Lý Chương Trình Khuyến Mãi & Mã Giảm Giá</h2>
                <p class="text-xs text-stone-400">Hẹn giờ tự động, giới hạn lượt dùng toàn hệ thống & từng tài khoản, phân phạm vi sản phẩm/danh mục</p>
              </div>
              <button onclick="openPromotionModal()" class="px-4 py-2.5 bg-rose-600 hover:bg-rose-700 text-white rounded-xl font-bold shadow-sm transition flex items-center space-x-1.5 text-xs w-max">
                <i class="ph ph-plus-circle text-base"></i>
                <span>Tạo Chương Trình Khuyến Mãi</span>
              </button>
            </div>

            <!-- Filters Bar -->
            <div class="flex flex-wrap items-center gap-2 text-xs">
              <input
                type="text"
                id="promoSearchInput"
                onkeyup="if(event.key==='Enter') loadAdminPromotions(1)"
                placeholder="Tìm tên chương trình hoặc mã..."
                class="bg-stone-50 border border-stone-200 rounded-xl px-3 py-2 text-stone-700 focus:ring-1 focus:ring-rose-500 focus:outline-none w-48 sm:w-56"
              />
              <select id="promoStatusFilter" onchange="loadAdminPromotions(1)" class="bg-stone-50 border border-stone-200 rounded-xl px-3 py-2 text-stone-700 font-medium focus:outline-none">
                <option value="all">Tất cả trạng thái</option>
                <option value="active">Đang diễn ra</option>
                <option value="scheduled">Đã lên lịch</option>
                <option value="paused">Tạm dừng</option>
                <option value="draft">Nháp</option>
                <option value="ended">Đã kết thúc</option>
              </select>
              <select id="promoTypeFilter" onchange="loadAdminPromotions(1)" class="bg-stone-50 border border-stone-200 rounded-xl px-3 py-2 text-stone-700 font-medium focus:outline-none">
                <option value="all">Tất cả loại giảm</option>
                <option value="percentage">Giảm theo %</option>
                <option value="fixed_amount">Giảm tiền cố định (VNĐ)</option>
              </select>
              <input type="date" id="promoDateFrom" onchange="loadAdminPromotions(1)" title="Từ ngày" class="bg-stone-50 border border-stone-200 rounded-xl px-2.5 py-1.5 text-stone-700 focus:outline-none" />
              <input type="date" id="promoDateTo" onchange="loadAdminPromotions(1)" title="Đến ngày" class="bg-stone-50 border border-stone-200 rounded-xl px-2.5 py-1.5 text-stone-700 focus:outline-none" />
              <select id="promoSortFilter" onchange="loadAdminPromotions(1)" class="bg-stone-50 border border-stone-200 rounded-xl px-3 py-2 text-stone-700 font-medium focus:outline-none">
                <option value="created_desc">Mới tạo nhất</option>
                <option value="end_asc">Sắp hết hạn</option>
                <option value="end_desc">Kết thúc muộn nhất</option>
                <option value="used_desc">Dùng nhiều nhất</option>
              </select>
              <button onclick="resetPromoFilters()" class="px-3 py-2 bg-stone-100 hover:bg-stone-200 text-stone-600 rounded-xl font-medium transition">Đặt lại</button>
            </div>
          </div>

          <div class="overflow-x-auto">
            <table class="w-full text-left text-xs text-stone-600">
              <thead class="bg-stone-50 text-[11px] text-stone-400 uppercase border-b border-stone-200/80">
                <tr>
                  <th class="py-3 px-4 font-semibold">Chương Trình</th>
                  <th class="py-3 px-4 font-semibold">Mã KM</th>
                  <th class="py-3 px-4 font-semibold">Loại Giảm</th>
                  <th class="py-3 px-4 font-semibold">Giá Trị & Điều Kiện</th>
                  <th class="py-3 px-4 font-semibold">Thời Gian Hiệu Lực</th>
                  <th class="py-3 px-4 font-semibold">Lượt (Tổng / Dùng / Còn)</th>
                  <th class="py-3 px-4 font-semibold">Trạng Thái</th>
                  <th class="py-3 px-4 font-semibold text-right">Thao Tác</th>
                </tr>
              </thead>
              <tbody id="vouchersTableBody" class="divide-y divide-stone-100">
                <!-- Rendered via JS -->
              </tbody>
            </table>
          </div>
          <div id="promotionsPagination" class="p-4 border-t border-stone-100 flex items-center justify-between text-xs text-stone-500"></div>
        </div>
      </section>

      <!-- ================= 9. VIEW: REVIEWS ================= -->
      <section id="view-reviews" class="hidden space-y-5">
        <!-- Review KPI Cards -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
          <div class="bg-white p-5 rounded-2xl border border-stone-200 shadow-sm flex items-center justify-between">
            <div>
              <span class="text-xs text-stone-400 font-semibold block mb-1">Tổng Số Đánh Giá</span>
              <h3 id="statRevTotal" class="text-2xl font-bold text-stone-900 font-serif-title">--</h3>
              <span class="text-[11px] text-stone-500">Khách hàng đã mua gửi về</span>
            </div>
            <div class="w-12 h-12 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center text-2xl">
              <i class="ph ph-chat-circle-dots"></i>
            </div>
          </div>

          <div class="bg-white p-5 rounded-2xl border border-stone-200 shadow-sm flex items-center justify-between">
            <div>
              <span class="text-xs text-stone-400 font-semibold block mb-1">Đánh Giá Chờ Duyệt</span>
              <h3 id="statRevPending" class="text-2xl font-bold text-amber-600 font-serif-title">--</h3>
              <span class="text-[11px] text-amber-600 font-medium">Cần kiểm duyệt nội dung</span>
            </div>
            <div class="w-12 h-12 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center text-2xl">
              <i class="ph ph-hourglass-high"></i>
            </div>
          </div>

          <div class="bg-white p-5 rounded-2xl border border-stone-200 shadow-sm flex items-center justify-between">
            <div>
              <span class="text-xs text-stone-400 font-semibold block mb-1">Đã Duyệt Công Khai</span>
              <h3 id="statRevApproved" class="text-2xl font-bold text-emerald-600 font-serif-title">--</h3>
              <span class="text-[11px] text-emerald-600 font-medium">Đang hiển thị trên web</span>
            </div>
            <div class="w-12 h-12 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center text-2xl">
              <i class="ph ph-seal-check"></i>
            </div>
          </div>

          <div class="bg-white p-5 rounded-2xl border border-stone-200 shadow-sm flex items-center justify-between">
            <div>
              <span class="text-xs text-stone-400 font-semibold block mb-1">Từ Chối / Ẩn</span>
              <h3 id="statRevRejected" class="text-2xl font-bold text-rose-600 font-serif-title">--</h3>
              <span class="text-[11px] text-rose-500">Vi phạm tiêu chuẩn Bloomora</span>
            </div>
            <div class="w-12 h-12 rounded-xl bg-rose-50 text-rose-600 flex items-center justify-center text-2xl">
              <i class="ph ph-prohibit"></i>
            </div>
          </div>
        </div>

        <!-- Filter & Table -->
        <div class="bg-white rounded-3xl border border-stone-200 shadow-sm overflow-hidden">
          <div class="p-5 sm:p-6 border-b border-stone-100 flex flex-col md:flex-row md:items-center justify-between gap-4">
            <div>
              <h2 class="text-lg font-bold text-stone-900 font-serif-title">Kiểm Duyệt Đánh Giá & Ảnh Thực Tế Của Khách Hàng</h2>
              <p class="text-xs text-stone-400">Xem ảnh hoa thực tế khách đăng, duyệt hiển thị, từ chối vi phạm và gửi phản hồi chính thức</p>
            </div>

            <div class="flex flex-wrap items-center gap-2 text-xs">
              <select id="statusReviewFilter" onchange="loadAdminReviews(1)" class="bg-stone-50 border border-stone-200 rounded-xl px-3 py-2 text-stone-700 font-medium focus:outline-none">
                <option value="all">Tất cả trạng thái</option>
                <option value="pending">⏳ Chờ duyệt (Pending)</option>
                <option value="approved">✓ Đã duyệt (Approved)</option>
                <option value="hidden">👁️ Tạm ẩn (Hidden)</option>
                <option value="rejected">✕ Bị từ chối (Rejected)</option>
              </select>

              <select id="ratingReviewFilter" onchange="loadAdminReviews(1)" class="bg-stone-50 border border-stone-200 rounded-xl px-3 py-2 text-stone-700 font-medium focus:outline-none">
                <option value="all">Tất cả số sao</option>
                <option value="5">5 Sao (Tuyệt vời)</option>
                <option value="4">4 Sao (Hài lòng)</option>
                <option value="3">3 Sao (Bình thường)</option>
                <option value="2">2 Sao (Chưa ưng ý)</option>
                <option value="1">1 Sao (Thất vọng)</option>
              </select>

              <button onclick="loadAdminReviews(1)" class="p-2 bg-stone-100 hover:bg-stone-200 rounded-xl text-stone-600 transition" title="Làm mới">
                <i class="ph ph-arrows-clockwise text-base"></i>
              </button>
              <button onclick="openReviewCrudModal()" class="px-3.5 py-2 bg-rose-600 hover:bg-rose-700 text-white rounded-xl font-bold shadow transition flex items-center space-x-1">
                <i class="ph ph-plus-bold"></i>
                <span>Thêm Đánh Giá</span>
              </button>
            </div>
          </div>

          <div class="overflow-x-auto">
            <table class="w-full text-left text-xs text-stone-600">
              <thead class="bg-stone-50 text-[11px] text-stone-400 uppercase border-b border-stone-200/80">
                <tr>
                  <th class="py-3 px-4 font-semibold">Sản Phẩm & Đơn</th>
                  <th class="py-3 px-4 font-semibold">Khách Hàng</th>
                  <th class="py-3 px-4 font-semibold">Đánh Giá & Nhận Xét</th>
                  <th class="py-3 px-4 font-semibold">Ảnh Thực Tế</th>
                  <th class="py-3 px-4 font-semibold">Trạng Thái</th>
                  <th class="py-3 px-4 font-semibold">Phản Hồi Shop</th>
                  <th class="py-3 px-4 font-semibold text-right">Kiểm Duyệt</th>
                </tr>
              </thead>
              <tbody id="reviewsTableBody" class="divide-y divide-stone-100">
                <!-- Rendered via JS -->
              </tbody>
            </table>
          </div>
        </div>
      </section>

      <!-- ================= 10. VIEW: CUSTOMERS ================= -->
      <section id="view-customers" class="hidden space-y-5">
        <div class="bg-white rounded-3xl border border-stone-200 shadow-sm overflow-hidden">
          <div class="p-5 sm:p-6 border-b border-stone-100 flex flex-col md:flex-row md:items-center justify-between gap-4">
            <div>
              <h2 class="text-lg font-bold text-stone-900 font-serif-title">Hồ Sơ Khách Hàng & Phân Khúc VIP</h2>
              <p class="text-xs text-stone-400">Danh sách thành viên đăng ký, tổng chi tiêu hoa tươi và lịch sử giao dịch</p>
            </div>
            <div class="flex items-center space-x-2 text-xs">
              <input 
                type="text" 
                id="customerSearchInput" 
                onkeyup="if(event.key==='Enter') loadAdminCustomers()" 
                placeholder="Tìm tên, email, SĐT..." 
                class="bg-stone-50 border border-stone-200 rounded-xl px-3 py-2 text-stone-700 focus:outline-none w-56"
              />
              <button onclick="loadAdminCustomers()" class="px-3.5 py-2 bg-stone-900 hover:bg-black text-white rounded-xl font-semibold transition">
                Tìm Kiếm
              </button>
              <button onclick="openCustomerModal()" class="px-3.5 py-2 bg-rose-600 hover:bg-rose-700 text-white rounded-xl font-bold shadow transition flex items-center space-x-1">
                <i class="ph ph-plus-bold"></i>
                <span>Thêm Khách Hàng</span>
              </button>
            </div>
          </div>

          <div class="overflow-x-auto">
            <table class="w-full text-left text-xs text-stone-600">
              <thead class="bg-stone-50 text-[11px] text-stone-400 uppercase border-b border-stone-200/80">
                <tr>
                  <th class="py-3 px-4 font-semibold">ID</th>
                  <th class="py-3 px-4 font-semibold">Khách Hàng</th>
                  <th class="py-3 px-4 font-semibold">Liên Hệ</th>
                  <th class="py-3 px-4 font-semibold">Tổng Đơn Đã Đặt</th>
                  <th class="py-3 px-4 font-semibold">Tổng Chi Tiêu</th>
                  <th class="py-3 px-4 font-semibold">Phân Khúc</th>
                  <th class="py-3 px-4 font-semibold">Trạng Thái</th>
                  <th class="py-3 px-4 font-semibold text-right">Thao Tác</th>
                </tr>
              </thead>
              <tbody id="customersTableBody" class="divide-y divide-stone-100">
                <!-- Rendered via JS -->
              </tbody>
            </table>
          </div>
        </div>
      </section>

      <!-- ================= 10B. VIEW: QUẢN LÝ TIN TỨC HOA ================= -->
      <section id="view-news" class="hidden space-y-5">
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
          <div class="bg-white p-4 rounded-2xl border border-stone-200 shadow-sm">
            <span class="text-xs text-stone-400 font-semibold block">Tổng Bài Viết</span>
            <h3 id="statNewsTotal" class="text-2xl font-bold text-stone-900 font-serif-title mt-1">0</h3>
          </div>
          <div class="bg-white p-4 rounded-2xl border border-stone-200 shadow-sm">
            <span class="text-xs text-stone-400 font-semibold block">Đang Xuất Bản</span>
            <h3 id="statNewsPublished" class="text-2xl font-bold text-emerald-600 font-serif-title mt-1">0</h3>
          </div>
          <div class="bg-white p-4 rounded-2xl border border-stone-200 shadow-sm">
            <span class="text-xs text-stone-400 font-semibold block">Bài Viết Nổi Bật</span>
            <h3 id="statNewsFeatured" class="text-2xl font-bold text-amber-600 font-serif-title mt-1">0</h3>
          </div>
          <div class="bg-white p-4 rounded-2xl border border-stone-200 shadow-sm">
            <span class="text-xs text-stone-400 font-semibold block">Bản Nháp / Ẩn</span>
            <h3 id="statNewsHidden" class="text-2xl font-bold text-stone-600 font-serif-title mt-1">0</h3>
          </div>
        </div>

        <div class="bg-white rounded-3xl border border-stone-200 shadow-sm overflow-hidden">
          <div class="p-5 sm:p-6 border-b border-stone-100 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
            <div>
              <h2 class="text-lg font-bold text-stone-900 font-serif-title">Quản Lý Tin Tức Hoa &amp; Danh Mục</h2>
              <p class="text-xs text-stone-400">Thêm, sửa, xóa mềm, xuất bản, ẩn và đánh dấu nổi bật bài viết trên trang Tin tức hoa</p>
            </div>
            <div class="flex flex-wrap items-center gap-2 text-xs">
              <input type="text" id="newsAdminSearch" onkeyup="if(event.key==='Enter') loadAdminNews()" placeholder="Tìm tiêu đề, slug..." class="bg-stone-50 border border-stone-200 rounded-xl px-3 py-2 w-44 focus:outline-none">
              <select id="newsAdminCatFilter" onchange="loadAdminNews()" class="bg-stone-50 border border-stone-200 rounded-xl px-3 py-2 focus:outline-none">
                <option value="0">Tất cả danh mục</option>
              </select>
              <select id="newsAdminStatusFilter" onchange="loadAdminNews()" class="bg-stone-50 border border-stone-200 rounded-xl px-3 py-2 focus:outline-none">
                <option value="all">Tất cả (trừ đã xóa)</option>
                <option value="published">Đã xuất bản</option>
                <option value="draft">Bản nháp</option>
                <option value="hidden">Đang ẩn</option>
                <option value="deleted">Đã xóa mềm</option>
              </select>
              <button onclick="openNewsCategoryModal()" class="px-3.5 py-2 bg-stone-100 hover:bg-stone-200 text-stone-800 rounded-xl font-bold transition">+ Danh Mục Tin</button>
              <button onclick="openNewsPostModal()" class="px-3.5 py-2 bg-rose-600 hover:bg-rose-700 text-white rounded-xl font-bold shadow transition">+ Thêm Bài Viết</button>
            </div>
          </div>

          <div class="overflow-x-auto">
            <table class="w-full text-left text-xs text-stone-600">
              <thead class="bg-stone-50 text-[11px] text-stone-400 uppercase border-b border-stone-200/80">
                <tr>
                  <th class="py-3 px-4 font-semibold">ID</th>
                  <th class="py-3 px-4 font-semibold">Ảnh &amp; Tiêu Đề</th>
                  <th class="py-3 px-4 font-semibold">Danh Mục</th>
                  <th class="py-3 px-4 font-semibold">Nổi Bật</th>
                  <th class="py-3 px-4 font-semibold">Trạng Thái</th>
                  <th class="py-3 px-4 font-semibold">Ngày Xuất Bản</th>
                  <th class="py-3 px-4 font-semibold text-right">Thao Tác</th>
                </tr>
              </thead>
              <tbody id="newsAdminTableBody" class="divide-y divide-stone-100"></tbody>
            </table>
          </div>
        </div>
      </section>

      <!-- ================= 10C. VIEW: AI TỰ ĐỘNG CẬP NHẬT TIN TỨC HOA ================= -->
      <section id="view-news-ai" class="hidden space-y-5">
        <!-- Dashboard Stats -->
        <div class="grid grid-cols-2 lg:grid-cols-6 gap-3">
          <div class="bg-white p-4 rounded-2xl border border-stone-200 shadow-sm">
            <span class="text-[11px] text-stone-400 font-semibold block">Tổng Bài AI</span>
            <h3 id="statAiTotal" class="text-2xl font-bold text-stone-900 font-serif-title mt-1">0</h3>
          </div>
          <div class="bg-white p-4 rounded-2xl border border-amber-200 shadow-sm">
            <span class="text-[11px] text-amber-700 font-semibold block">Chờ Duyệt</span>
            <h3 id="statAiPending" class="text-2xl font-bold text-amber-600 font-serif-title mt-1">0</h3>
          </div>
          <div class="bg-white p-4 rounded-2xl border border-emerald-200 shadow-sm">
            <span class="text-[11px] text-emerald-700 font-semibold block">Đã Xuất Bản</span>
            <h3 id="statAiPublished" class="text-2xl font-bold text-emerald-600 font-serif-title mt-1">0</h3>
          </div>
          <div class="bg-white p-4 rounded-2xl border border-rose-200 shadow-sm">
            <span class="text-[11px] text-rose-700 font-semibold block">Bị Từ Chối</span>
            <h3 id="statAiRejected" class="text-2xl font-bold text-rose-600 font-serif-title mt-1">0</h3>
          </div>
          <div class="bg-white p-4 rounded-2xl border border-stone-200 shadow-sm col-span-2">
            <span class="text-[11px] text-stone-400 font-semibold block">Cập Nhật Gần Nhất &amp; Trạng Thái AI Key</span>
            <div id="statAiLastRun" class="text-xs font-mono font-bold text-stone-800 mt-1">Chưa chạy</div>
            <div id="statAiKeyBadge" class="text-[11px] mt-1"></div>
          </div>
        </div>

        <!-- Cấu hình & Nguồn tin -->
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
          <form onsubmit="handleSaveNewsAiSettings(event)" class="lg:col-span-5 bg-white p-5 rounded-3xl border border-stone-200 shadow-sm space-y-3 text-xs">
            <div class="flex items-center justify-between pb-2 border-b border-stone-100">
              <h3 class="font-serif-title text-base font-bold text-stone-900">Cấu Hình AI Tự Động</h3>
              <button type="button" onclick="triggerNewsAiRunNow(this)" class="px-3 py-1.5 bg-amber-500 hover:bg-amber-600 text-white rounded-xl font-bold shadow-xs transition flex items-center gap-1">
                <i class="ph ph-play"></i><span>Chạy Thu Thập Ngay</span>
              </button>
            </div>
            <label class="flex items-center justify-between p-2.5 rounded-xl bg-stone-50 border border-stone-200 cursor-pointer">
              <span class="font-bold text-stone-800">Bật tự động cập nhật theo lịch Cron</span>
              <input type="checkbox" id="aiAutoEnabledInput" class="rounded text-rose-600">
            </label>
            <div class="grid grid-cols-3 gap-2">
              <div>
                <label class="block font-semibold text-stone-600 mb-1">Số bài/lần</label>
                <input type="number" id="aiPostsPerRunInput" min="1" max="10" class="w-full bg-stone-50 border border-stone-200 rounded-xl px-2.5 py-2">
              </div>
              <div>
                <label class="block font-semibold text-stone-600 mb-1">Chu kỳ (phút)</label>
                <input type="number" id="aiFrequencyInput" min="15" max="10080" class="w-full bg-stone-50 border border-stone-200 rounded-xl px-2.5 py-2">
              </div>
              <div>
                <label class="block font-semibold text-stone-600 mb-1">Tối đa/ngày</label>
                <input type="number" id="aiDailyLimitInput" min="1" max="50" class="w-full bg-stone-50 border border-stone-200 rounded-xl px-2.5 py-2">
              </div>
            </div>
            <div class="grid grid-cols-2 gap-2">
              <div>
                <label class="block font-semibold text-stone-600 mb-1">AI Provider (.env)</label>
                <select id="aiProviderInput" class="w-full bg-stone-50 border border-stone-200 rounded-xl px-2.5 py-2">
                  <option value="gemini">Google Gemini (GEMINI_API_KEY)</option>
                  <option value="openai">OpenAI (OPENAI_API_KEY)</option>
                </select>
              </div>
              <div>
                <label class="block font-semibold text-stone-600 mb-1">Model AI</label>
                <input type="text" id="aiModelInput" placeholder="gemini-2.0-flash" class="w-full bg-stone-50 border border-stone-200 rounded-xl px-2.5 py-2">
              </div>
            </div>
            <div>
              <label class="block font-semibold text-stone-600 mb-1">Chủ Đề Thu Thập (ngăn cách dấu phẩy)</label>
              <textarea id="aiTopicsInput" rows="2" class="w-full bg-stone-50 border border-stone-200 rounded-xl px-2.5 py-2"></textarea>
            </div>
            <button type="submit" class="w-full py-2.5 bg-rose-600 hover:bg-rose-700 text-white rounded-xl font-bold shadow">Lưu Cấu Hình AI</button>
          </form>

          <!-- Quản lý Nguồn tin -->
          <div class="lg:col-span-7 bg-white p-5 rounded-3xl border border-stone-200 shadow-sm space-y-3 text-xs">
            <h3 class="font-serif-title text-base font-bold text-stone-900 pb-2 border-b border-stone-100">Nguồn Tin Hoa Được Phép (RSS / API / Website)</h3>
            <form onsubmit="handleAddNewsSource(event)" class="grid grid-cols-1 sm:grid-cols-12 gap-2">
              <input type="text" id="srcNameInput" required placeholder="Tên nguồn (VD: VnExpress Hoa)" class="sm:col-span-4 bg-stone-50 border border-stone-200 rounded-xl px-3 py-2">
              <select id="srcTypeInput" class="sm:col-span-2 bg-stone-50 border border-stone-200 rounded-xl px-2 py-2">
                <option value="rss">RSS</option>
                <option value="api">API</option>
                <option value="website">Web</option>
              </select>
              <input type="url" id="srcUrlInput" required placeholder="https://..." class="sm:col-span-4 bg-stone-50 border border-stone-200 rounded-xl px-3 py-2">
              <button type="submit" class="sm:col-span-2 py-2 bg-stone-900 hover:bg-black text-white rounded-xl font-bold">+ Nguồn</button>
            </form>
            <div id="newsAiSourcesList" class="space-y-2 max-h-60 overflow-y-auto"></div>
          </div>
        </div>

        <!-- Danh sách Bài viết AI chờ duyệt -->
        <div class="bg-white rounded-3xl border border-stone-200 shadow-sm overflow-hidden">
          <div class="p-5 border-b border-stone-100 flex items-center justify-between">
            <div>
              <h3 class="font-serif-title text-base font-bold text-stone-900">Danh Sách Bài Viết Do AI Tạo (Chờ Duyệt &amp; Lịch Sử)</h3>
              <p class="text-xs text-stone-400">Mặc định bài viết AI ở trạng thái Chờ duyệt (Pending Review), chỉ lên trang chủ sau khi Admin duyệt xuất bản</p>
            </div>
          </div>
          <div class="overflow-x-auto">
            <table class="w-full text-left text-xs text-stone-600">
              <thead class="bg-stone-50 text-[11px] text-stone-400 uppercase border-b border-stone-200/80">
                <tr>
                  <th class="py-3 px-4 font-semibold">Tiêu Đề Bài AI</th>
                  <th class="py-3 px-4 font-semibold">Nguồn Tham Khảo</th>
                  <th class="py-3 px-4 font-semibold">Danh Mục</th>
                  <th class="py-3 px-4 font-semibold">Thời Gian Tạo</th>
                  <th class="py-3 px-4 font-semibold">Trạng Thái</th>
                  <th class="py-3 px-4 font-semibold text-right">Thao Tác Duyệt</th>
                </tr>
              </thead>
              <tbody id="newsAiPostsBody" class="divide-y divide-stone-100"></tbody>
            </table>
          </div>
        </div>

        <!-- Nhật ký Cron Jobs & Lỗi -->
        <div class="bg-white p-5 rounded-3xl border border-stone-200 shadow-sm space-y-3 text-xs">
          <h3 class="font-serif-title text-base font-bold text-stone-900">Nhật Ký Chạy Tự Động (Jobs &amp; Logs)</h3>
          <div id="newsAiLogsBox" class="space-y-1.5 max-h-52 overflow-y-auto font-mono text-[11px]"></div>
        </div>
      </section>

      <!-- ================= 11. VIEW: REPORTS ================= -->
      <section id="view-reports" class="hidden space-y-6">
        <div class="bg-white p-6 rounded-3xl border border-stone-200 shadow-sm space-y-6">
          <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 border-b border-stone-100 pb-4">
            <div>
              <h2 class="text-lg font-bold text-stone-900 font-serif-title">Báo Cáo Hoạt Động & Doanh Thu Chi Tiết</h2>
              <p class="text-xs text-stone-400">Số liệu tài chính, hiệu suất xử lý đơn và phân tích cơ cấu giỏ hàng</p>
            </div>
            <div class="flex items-center space-x-2 text-xs">
              <button onclick="printReportSummary()" class="px-3.5 py-2 bg-stone-100 hover:bg-stone-200 text-stone-700 font-semibold rounded-xl transition flex items-center space-x-1">
                <i class="ph ph-printer"></i>
                <span>In Báo Cáo</span>
              </button>
            </div>
          </div>

          <!-- Report Key Financial Grid -->
          <div class="grid grid-cols-1 sm:grid-cols-3 gap-5">
            <div class="p-5 rounded-2xl bg-rose-50/60 border border-rose-100">
              <span class="text-xs text-stone-500 font-semibold block mb-1">Tổng Tiền Thu Về Thực Tế</span>
              <h3 id="repNetRevenue" class="text-2xl font-bold text-rose-700 font-serif-title">-- ₫</h3>
              <p class="text-[11px] text-stone-500 mt-1">Đã khấu trừ các đơn hủy</p>
            </div>
            <div class="p-5 rounded-2xl bg-blue-50/60 border border-blue-100">
              <span class="text-xs text-stone-500 font-semibold block mb-1">Giá Trị Trung Bình / Đơn (AOV)</span>
              <h3 id="repAOV" class="text-2xl font-bold text-blue-700 font-serif-title">-- ₫</h3>
              <p class="text-[11px] text-stone-500 mt-1">Mức chi tiêu trung bình mỗi lần đặt</p>
            </div>
            <div class="p-5 rounded-2xl bg-emerald-50/60 border border-emerald-100">
              <span class="text-xs text-stone-500 font-semibold block mb-1">Tỷ Lệ Giao Thành Công</span>
              <h3 id="repSuccessRate" class="text-2xl font-bold text-emerald-700 font-serif-title">-- %</h3>
              <p class="text-[11px] text-stone-500 mt-1">Đơn hoàn tất / Tổng đơn đặt</p>
            </div>
          </div>

          <!-- Visual Breakdown Tables -->
          <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 pt-2">
            <div>
              <h4 class="font-bold text-stone-900 text-sm mb-3">Hiệu Suất Theo Kênh Thanh Toán</h4>
              <div id="repPaymentTable" class="overflow-x-auto border border-stone-100 rounded-2xl">
                <!-- Rendered via JS -->
              </div>
            </div>
            <div>
              <h4 class="font-bold text-stone-900 text-sm mb-3">Thống Kê Đơn Theo Trạng Thái</h4>
              <div id="repStatusTable" class="overflow-x-auto border border-stone-100 rounded-2xl">
                <!-- Rendered via JS -->
              </div>
            </div>
          </div>
        </div>
      </section>

      <!-- ================= 12. VIEW: STAFF & RBAC ================= -->
      <section id="view-staff" class="hidden space-y-5">
        <div class="bg-white rounded-3xl border border-stone-200 shadow-sm overflow-hidden">
          <div class="p-5 sm:p-6 border-b border-stone-100 flex items-center justify-between">
            <div>
              <h2 class="text-lg font-bold text-stone-900 font-serif-title">Quản Lý Nhân Sự & Phân Quyền (RBAC)</h2>
              <p class="text-xs text-stone-400">Phân quyền chức năng cho Admin, Manager, Florist, Shipper và Thủ kho</p>
            </div>
            <button onclick="openStaffModal()" class="px-4 py-2 bg-rose-600 hover:bg-rose-700 text-white rounded-xl font-bold shadow-sm transition flex items-center space-x-1.5 text-xs">
              <i class="ph ph-user-plus text-base"></i>
              <span>Cấp Tài Khoản Mới</span>
            </button>
          </div>

          <div class="overflow-x-auto">
            <table class="w-full text-left text-xs text-stone-600">
              <thead class="bg-stone-50 text-[11px] text-stone-400 uppercase border-b border-stone-200/80">
                <tr>
                  <th class="py-3 px-4 font-semibold">Nhân Sự</th>
                  <th class="py-3 px-4 font-semibold">Email Đăng Nhập</th>
                  <th class="py-3 px-4 font-semibold">Số Điện Thoại</th>
                  <th class="py-3 px-4 font-semibold">Vai Trò (Role)</th>
                  <th class="py-3 px-4 font-semibold">Quyền Hạn Chức Năng</th>
                  <th class="py-3 px-4 font-semibold">Trạng Thái</th>
                  <th class="py-3 px-4 font-semibold text-right">Thao Tác</th>
                </tr>
              </thead>
              <tbody id="staffTableBody" class="divide-y divide-stone-100">
                <!-- Rendered via JS -->
              </tbody>
            </table>
          </div>
        </div>
      </section>

      <!-- ================= 13. VIEW: SETTINGS & SYSTEM LOGS ================= -->
      <section id="view-settings" class="hidden space-y-6">
        <!-- Store Settings Form -->
        <div class="bg-white p-5 sm:p-6 rounded-3xl border border-stone-200 shadow-sm space-y-5">
          <div class="border-b border-stone-100 pb-3 flex items-center justify-between">
            <div>
              <h2 class="text-lg font-bold text-stone-900 font-serif-title">Cấu Hình Thông Tin Cửa Hàng & Kênh Thanh Toán</h2>
              <p class="text-xs text-stone-400">Thông tin xuất hiện trên hóa đơn giao hoa và tài khoản nhận tiền</p>
            </div>
            <button onclick="saveStoreSettings()" class="px-4 py-2 bg-rose-600 hover:bg-rose-700 text-white rounded-xl font-bold shadow-sm transition text-xs flex items-center space-x-1">
              <i class="ph ph-floppy-disk"></i>
              <span>Lưu Cài Đặt</span>
            </button>
          </div>

          <form id="storeSettingsForm" onsubmit="event.preventDefault(); saveStoreSettings();" class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-xs">
            <div>
              <label class="block font-semibold text-stone-700 mb-1">Tên Cửa Hàng / Thương Hiệu</label>
              <input type="text" id="cfg_store_name" class="w-full bg-stone-50 border border-stone-300 rounded-xl px-3 py-2 text-stone-800 focus:ring-1 focus:ring-rose-500 focus:outline-none" />
            </div>
            <div>
              <label class="block font-semibold text-stone-700 mb-1">Hotline Chăm Sóc Khách Hàng</label>
              <input type="text" id="cfg_store_hotline" class="w-full bg-stone-50 border border-stone-300 rounded-xl px-3 py-2 text-stone-800 focus:ring-1 focus:ring-rose-500 focus:outline-none" />
            </div>
            <div class="sm:col-span-2">
              <label class="block font-semibold text-stone-700 mb-1">Địa Chỉ Xưởng Hoa / Showroom</label>
              <input type="text" id="cfg_store_address" class="w-full bg-stone-50 border border-stone-300 rounded-xl px-3 py-2 text-stone-800 focus:ring-1 focus:ring-rose-500 focus:outline-none" />
            </div>
            <div>
              <label class="block font-semibold text-stone-700 mb-1">Email Tiếp Nhận Đơn</label>
              <input type="email" id="cfg_store_email" class="w-full bg-stone-50 border border-stone-300 rounded-xl px-3 py-2 text-stone-800 focus:ring-1 focus:ring-rose-500 focus:outline-none" />
            </div>
            <div>
              <label class="block font-semibold text-stone-700 mb-1">Khung Giờ Hoạt Động</label>
              <input type="text" id="cfg_store_opening_hours" class="w-full bg-stone-50 border border-stone-300 rounded-xl px-3 py-2 text-stone-800 focus:ring-1 focus:ring-rose-500 focus:outline-none" />
            </div>
            <div>
              <label class="block font-semibold text-stone-700 mb-1">Ngân Hàng Nhận Tiền VietQR</label>
              <input type="text" id="cfg_vietqr_bank_id" placeholder="MB, VCB, ACB..." class="w-full bg-stone-50 border border-stone-300 rounded-xl px-3 py-2 text-stone-800 focus:ring-1 focus:ring-rose-500 focus:outline-none" />
            </div>
            <div>
              <label class="block font-semibold text-stone-700 mb-1">Số Tài Khoản VietQR</label>
              <input type="text" id="cfg_vietqr_account_no" class="w-full bg-stone-50 border border-stone-300 rounded-xl px-3 py-2 text-stone-800 focus:ring-1 focus:ring-rose-500 focus:outline-none" />
            </div>
            <div>
              <label class="block font-semibold text-stone-700 mb-1">Tên Chủ Tài Khoản Thụ Hưởng</label>
              <input type="text" id="cfg_vietqr_account_name" class="w-full bg-stone-50 border border-stone-300 rounded-xl px-3 py-2 text-stone-800 focus:ring-1 focus:ring-rose-500 focus:outline-none" />
            </div>
            <div>
              <label class="block font-semibold text-stone-700 mb-1">Số Điện Thoại Ví MoMo Business</label>
              <input type="text" id="cfg_momo_phone" class="w-full bg-stone-50 border border-stone-300 rounded-xl px-3 py-2 text-stone-800 focus:ring-1 focus:ring-rose-500 focus:outline-none" />
            </div>
          </form>
        </div>

        <!-- Audit Activity Logs -->
        <div class="bg-white rounded-3xl border border-stone-200 shadow-sm overflow-hidden">
          <div class="p-5 border-b border-stone-100 flex flex-col md:flex-row md:items-center justify-between gap-4">
            <div>
              <h3 class="font-bold text-stone-900 font-serif-title text-base">Nhật Ký Kiểm Toán Toàn Bộ Hệ Thống (Audit Trail)</h3>
              <p class="text-xs text-stone-400">Truy vết tất cả thao tác của quản trị viên và nhân viên kèm IP</p>
            </div>
            <div class="flex items-center space-x-2 text-xs">
              <select id="logModuleFilter" onchange="loadActivityLogs()" class="bg-stone-50 border border-stone-200 rounded-xl px-3 py-2 text-stone-700 focus:outline-none">
                <option value="all">Tất cả phân hệ</option>
                <option value="orders">Đơn hàng</option>
                <option value="payments">Thanh toán</option>
                <option value="products">Sản phẩm</option>
                <option value="materials">Nguyên vật liệu</option>
                <option value="staff">Nhân sự</option>
                <option value="settings">Cài đặt</option>
              </select>
              <button onclick="loadActivityLogs()" class="p-2 bg-stone-100 hover:bg-stone-200 rounded-xl text-stone-600 transition">
                <i class="ph ph-arrows-clockwise text-base"></i>
              </button>
            </div>
          </div>

          <div class="overflow-x-auto">
            <table class="w-full text-left text-xs text-stone-600">
              <thead class="bg-stone-50 text-[11px] text-stone-400 uppercase border-b border-stone-200/80">
                <tr>
                  <th class="py-3 px-4 font-semibold">Thời Gian</th>
                  <th class="py-3 px-4 font-semibold">Người Thực Hiện</th>
                  <th class="py-3 px-4 font-semibold">Phân Hệ</th>
                  <th class="py-3 px-4 font-semibold">Hành Động</th>
                  <th class="py-3 px-4 font-semibold">Chi Tiết Thao Tác</th>
                  <th class="py-3 px-4 font-semibold">Địa Chỉ IP</th>
                </tr>
              </thead>
              <tbody id="logsTableBody" class="divide-y divide-stone-100">
                <!-- Rendered via JS -->
              </tbody>
            </table>
          </div>
        </div>
      </section>

    </main>
  </div>

  <!-- ================= MODALS SECTION ================= -->

  <!-- MODAL: ORDER DETAILS & PRINT INVOICE -->
  <div id="orderDetailModal" class="fixed inset-0 z-50 hidden flex items-center justify-center p-4">
    <div onclick="closeOrderDetailModal()" class="fixed inset-0 bg-stone-900/60 backdrop-blur-sm"></div>
    <div class="relative bg-white rounded-3xl max-w-2xl w-full p-6 shadow-2xl z-10 border border-stone-200 max-h-[90vh] overflow-y-auto">
      <div class="flex items-center justify-between pb-3 border-b border-stone-100 mb-4">
        <div>
          <h3 class="font-bold text-base text-stone-900 font-serif-title">Chi Tiết Đơn Hàng & Phiếu Giao Hoa</h3>
          <p class="text-xs text-stone-400" id="detailOrderCodeHeader">Mã đơn: --</p>
        </div>
        <div class="flex items-center space-x-2">
          <button onclick="printOrderInvoice()" class="px-3 py-1.5 bg-stone-900 hover:bg-black text-white rounded-xl text-xs font-semibold flex items-center space-x-1 transition">
            <i class="ph ph-printer"></i>
            <span>In Phiếu Giao</span>
          </button>
          <button onclick="closeOrderDetailModal()" class="w-8 h-8 rounded-full hover:bg-stone-100 flex items-center justify-center text-stone-400">
            <i class="ph ph-x"></i>
          </button>
        </div>
      </div>

      <div id="orderDetailContent" class="space-y-4 text-xs">
        <!-- Rendered via JS -->
      </div>
    </div>
  </div>

  <!-- PRINT INVOICE CONTAINER (Hidden until print) -->
  <div id="invoicePrintSection" class="hidden"></div>

  <!-- MODAL: UPDATE ORDER STATUS & PHOTO PROOF -->
  <div id="updateOrderModal" class="fixed inset-0 z-50 hidden flex items-center justify-center p-4">
    <div onclick="closeUpdateOrderModal()" class="fixed inset-0 bg-stone-900/50 backdrop-blur-sm"></div>
    <div class="relative bg-white rounded-3xl max-w-lg w-full p-6 shadow-2xl z-10 border border-stone-200">
      <div class="flex items-center justify-between pb-3 border-b border-stone-100 mb-4">
        <div>
          <h3 class="font-bold text-base text-stone-900">Cập Nhật Trạng Thái & Ảnh Thành Phẩm</h3>
          <p class="text-xs text-stone-400" id="modalOrderCodeDisplay">Mã đơn: --</p>
        </div>
        <button onclick="closeUpdateOrderModal()" class="w-8 h-8 rounded-full hover:bg-stone-100 flex items-center justify-center text-stone-400">
          <i class="ph ph-x"></i>
        </button>
      </div>

      <form onsubmit="handleUpdateOrderSubmit(event)" class="space-y-4 text-xs">
        <input type="hidden" id="modalOrderId" />

        <div>
          <label class="block font-semibold text-stone-700 mb-1">Trạng Thái Đơn Hàng Mới:</label>
          <select id="modalOrderStatus" class="w-full bg-stone-50 border border-stone-300 rounded-xl px-3 py-2 text-stone-800 font-semibold focus:ring-1 focus:ring-rose-500 focus:outline-none">
            <option value="pending_payment">0. Chờ thanh toán trực tuyến</option>
            <option value="confirmed">1. Đã xác nhận thanh toán</option>
            <option value="received">1. Đã tiếp nhận đơn</option>
            <option value="preparing">2. Đang cắm hoa tươi</option>
            <option value="photo_ready">3. Đã chụp ảnh duyệt (Photo Proof Ready)</option>
            <option value="delivering">4. Shipper đang giao hỏa tốc</option>
            <option value="completed">5. Giao hoa thành công (Hoàn tất)</option>
            <option value="cancelled">Hủy đơn hàng (Hoàn kho; đơn đã trả không tự hoàn tiền)</option>
          </select>
        </div>

        <div>
          <label class="block font-semibold text-stone-700 mb-1">Link Ảnh Thành Phẩm Hoa (Photo Proof):</label>
          <input 
            type="url" 
            id="modalPhotoProof" 
            placeholder="https://... hoặc uploads/photos/..." 
            class="w-full bg-stone-50 border border-stone-300 rounded-xl px-3 py-2 text-stone-800 focus:ring-1 focus:ring-rose-500 focus:outline-none"
          />
          <span class="text-[11px] text-stone-400 mt-1 block">Ảnh này sẽ hiển thị cho khách tra cứu trên website trước khi shipper giao.</span>
        </div>

        <div>
          <label class="block font-semibold text-stone-700 mb-1">Ghi Chú Tiến Độ:</label>
          <input 
            type="text" 
            id="modalNote" 
            placeholder="Ví dụ: Hoa đã cắm xong, in băng rôn rõ đẹp..." 
            class="w-full bg-stone-50 border border-stone-300 rounded-xl px-3 py-2 text-stone-800 focus:ring-1 focus:ring-rose-500 focus:outline-none"
          />
        </div>

        <div class="pt-3 border-t border-stone-100 flex items-center justify-end space-x-2">
          <button type="button" onclick="closeUpdateOrderModal()" class="px-4 py-2 bg-stone-100 hover:bg-stone-200 text-stone-600 rounded-xl font-medium transition">
            Hủy
          </button>
          <button type="submit" id="modalSaveBtn" class="px-5 py-2 bg-rose-600 hover:bg-rose-700 text-white rounded-xl font-bold shadow transition">
            Lưu Thay Đổi
          </button>
        </div>
      </form>
    </div>
  </div>

  <!-- MODAL: QUALITY CHECK (QC) & PHOTO PROOF -->
  <div id="qcModal" class="fixed inset-0 z-50 hidden flex items-center justify-center p-4">
    <div onclick="closeQCModal()" class="fixed inset-0 bg-stone-900/60 backdrop-blur-sm"></div>
    <div class="relative bg-white rounded-3xl max-w-lg w-full p-6 shadow-2xl z-10 border border-stone-200">
      <div class="flex items-center justify-between pb-3 border-b border-stone-100 mb-4">
        <div>
          <h3 class="font-bold text-base text-stone-900 font-serif-title">Kiểm Định Chất Lượng Thành Phẩm (QC)</h3>
          <p class="text-xs text-stone-400" id="qcOrderCodeDisplay">Đơn hàng: --</p>
        </div>
        <button onclick="closeQCModal()" class="w-8 h-8 rounded-full hover:bg-stone-100 flex items-center justify-center text-stone-400">
          <i class="ph ph-x"></i>
        </button>
      </div>

      <form onsubmit="handleQCSubmit(event)" class="space-y-4 text-xs">
        <input type="hidden" id="qcOrderId" />

        <div class="p-3 bg-rose-50/70 border border-rose-100 rounded-2xl space-y-2">
          <span class="font-bold text-rose-800 block text-xs">Checklist 5 Tiêu Chí Bắt Buộc Trước Khi Xuất Xưởng:</span>
          
          <label class="flex items-center space-x-2 cursor-pointer">
            <input type="checkbox" id="qc_fresh" checked class="w-4 h-4 rounded text-rose-600 focus:ring-rose-500" />
            <span class="text-stone-700 font-medium">1. Cành hoa tươi mới 100%, không dập cánh, đài hoa săn chắc.</span>
          </label>
          <label class="flex items-center space-x-2 cursor-pointer">
            <input type="checkbox" id="qc_color" checked class="w-4 h-4 rounded text-rose-600 focus:ring-rose-500" />
            <span class="text-stone-700 font-medium">2. Đúng tông màu & loài hoa yêu cầu như mô tả mẫu.</span>
          </label>
          <label class="flex items-center space-x-2 cursor-pointer">
            <input type="checkbox" id="qc_stems" checked class="w-4 h-4 rounded text-rose-600 focus:ring-rose-500" />
            <span class="text-stone-700 font-medium">3. Đủ số lượng bông / cành và đúng form dáng (bó/giỏ/hộp).</span>
          </label>
          <label class="flex items-center space-x-2 cursor-pointer">
            <input type="checkbox" id="qc_wrap" checked class="w-4 h-4 rounded text-rose-600 focus:ring-rose-500" />
            <span class="text-stone-700 font-medium">4. Giấy gói lụa & nơ ruy băng chuẩn phong cách thương hiệu.</span>
          </label>
          <label class="flex items-center space-x-2 cursor-pointer">
            <input type="checkbox" id="qc_card" checked class="w-4 h-4 rounded text-rose-600 focus:ring-rose-500" />
            <span class="text-stone-700 font-medium">5. Thiệp mỹ thuật / Băng rôn in đúng nội dung người gửi.</span>
          </label>
        </div>

        <div>
          <label class="block font-semibold text-stone-700 mb-1">Ảnh Chụp Thành Phẩm Thực Tế (Photo Proof URL):</label>
          <input type="url" id="qc_photo_url" required placeholder="https://... hoặc uploads/photos/..." class="w-full bg-stone-50 border border-stone-300 rounded-xl px-3 py-2 text-stone-800 focus:ring-1 focus:ring-rose-500 focus:outline-none" />
        </div>

        <div>
          <label class="block font-semibold text-stone-700 mb-1">Ghi Chú Kiểm Định:</label>
          <input type="text" id="qc_notes" placeholder="Hoa nở đẹp 80%, giao đúng giờ..." class="w-full bg-stone-50 border border-stone-300 rounded-xl px-3 py-2 text-stone-800 focus:ring-1 focus:ring-rose-500 focus:outline-none" />
        </div>

        <div class="pt-3 border-t border-stone-100 flex items-center justify-end space-x-2">
          <button type="button" onclick="closeQCModal()" class="px-4 py-2 bg-stone-100 hover:bg-stone-200 text-stone-600 rounded-xl font-medium transition">
            Hủy
          </button>
          <button type="submit" id="qcSubmitBtn" class="px-5 py-2 bg-rose-600 hover:bg-rose-700 text-white rounded-xl font-bold shadow transition">
            Duyệt Đạt QC & Sẵn Sàng Giao
          </button>
        </div>
      </form>
    </div>
  </div>

  <!-- MODAL: ADD / EDIT PRODUCT (DYNAMIC MULTI-TYPE, ATTRIBUTES, VARIANTS, IMAGES, COMBO) -->
  <div id="productModal" class="fixed inset-0 z-50 hidden flex items-center justify-center p-4">
    <div onclick="closeProductModal()" class="fixed inset-0 bg-stone-900/60 backdrop-blur-sm"></div>
    <div class="relative bg-white rounded-3xl max-w-4xl w-full p-6 shadow-2xl z-10 border border-stone-200 max-h-[92vh] overflow-y-auto">
      <div class="flex items-center justify-between pb-3 border-b border-stone-100 mb-4">
        <div>
          <h3 id="productModalTitle" class="font-bold text-base text-stone-900 font-serif-title">Thêm Sản Phẩm Mới</h3>
          <p class="text-xs text-stone-400">Chọn danh mục &amp; loại sản phẩm để tải đúng bộ thuộc tính chuyên biệt, biến thể và ảnh</p>
        </div>
        <button type="button" onclick="closeProductModal()" class="w-8 h-8 rounded-full hover:bg-stone-100 flex items-center justify-center text-stone-400">
          <i class="ph ph-x"></i>
        </button>
      </div>

      <div id="prodFormAlert" class="hidden"></div>

      <form onsubmit="handleProductSubmit(event)" class="space-y-5 text-xs">
        <input type="hidden" id="prodEditId" />
        <input type="hidden" id="prodOriginalTypeId" />

        <!-- Bước 1 & 2: Danh mục & Loại sản phẩm -->
        <div class="bg-rose-50/60 border border-rose-200/80 rounded-2xl p-4 space-y-3">
          <h4 class="font-bold text-rose-800 uppercase tracking-wider text-[11px] flex items-center gap-1.5">
            <i class="ph ph-squares-four"></i>
            <span>1. Phân Loại Sản Phẩm (Danh mục &amp; Loại cấu trúc)</span>
          </h4>
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
              <label class="block font-semibold text-stone-700 mb-1">Danh Mục Hiển Thị *</label>
              <select id="prodCategoryId" required class="w-full bg-white border border-stone-300 rounded-xl px-3 py-2 text-stone-800 focus:outline-none"></select>
            </div>
            <div>
              <label class="block font-semibold text-stone-700 mb-1">Loại Sản Phẩm * <span class="text-stone-400 font-normal">(Quyết định bộ thuộc tính)</span></label>
              <select id="prodProductTypeId" required onchange="handleAdminProductTypeChange(this.value)" class="w-full bg-white border border-rose-300 rounded-xl px-3 py-2 font-semibold text-stone-900 focus:outline-none focus:ring-2 focus:ring-rose-500"></select>
            </div>
          </div>

          <!-- Cảnh báo khi đổi loại sản phẩm đã có dữ liệu thuộc tính -->
          <div id="prodTypeChangeWarning" class="hidden bg-amber-50 border border-amber-300 rounded-xl p-3 text-xs text-amber-900 space-y-2">
            <div class="font-bold flex items-center gap-1.5 text-amber-800">
              <i class="ph-fill ph-warning text-base text-amber-600"></i>
              <span>Cảnh báo chuyển đổi loại sản phẩm</span>
            </div>
            <div id="prodTypeChangePreviewDetails" class="text-[11px] leading-relaxed"></div>
            <label class="flex items-center gap-2 font-semibold text-amber-900 cursor-pointer pt-1">
              <input type="checkbox" id="prodConfirmTypeChange" class="w-4 h-4 rounded text-amber-600" />
              <span>Tôi xác nhận chuyển loại sản phẩm và chấp nhận gỡ các thuộc tính không tương thích của loại cũ</span>
            </label>
          </div>
        </div>

        <!-- Khối 2: Thông tin chung & Kinh doanh / Vận hành -->
        <div class="bg-stone-50/70 border border-stone-200 rounded-2xl p-4 space-y-3">
          <h4 class="font-bold text-stone-700 uppercase tracking-wider text-[11px]">2. Thông Tin Cơ Bản, Giá &amp; Tồn Kho</h4>
          <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
            <div class="sm:col-span-2">
              <label class="block font-semibold text-stone-700 mb-1">Tên Sản Phẩm *</label>
              <input type="text" id="prodName" required placeholder="Bó Hoa Hồng Ecuador Đỏ Thắm..." class="w-full bg-white border border-stone-300 rounded-xl px-3 py-2 text-stone-800 focus:outline-none" />
            </div>
            <div>
              <label class="block font-semibold text-stone-700 mb-1">Mã SKU *</label>
              <input type="text" id="prodSku" required placeholder="FLW-ROSE-01" class="w-full bg-white border border-stone-300 rounded-xl px-3 py-2 font-mono uppercase text-stone-800 focus:outline-none" />
            </div>
            <div>
              <label class="block font-semibold text-stone-700 mb-1">Slug (URL)</label>
              <input type="text" id="prodSlug" placeholder="Tự động tạo từ tên nếu để trống" class="w-full bg-white border border-stone-300 rounded-xl px-3 py-2 font-mono text-stone-800 focus:outline-none" />
            </div>
            <div>
              <label class="block font-semibold text-stone-700 mb-1">Đơn Vị Tính</label>
              <input type="text" id="prodUnit" placeholder="Bó / Giỏ / Hộp / Bình / Kệ / Chậu..." class="w-full bg-white border border-stone-300 rounded-xl px-3 py-2 text-stone-800 focus:outline-none" />
            </div>
            <div>
              <label class="block font-semibold text-stone-700 mb-1">Tags Tìm Kiếm (phân cách dấu phẩy)</label>
              <input type="text" id="prodTags" placeholder="Bán chạy, Giao 60 phút, Quà tặng VIP" class="w-full bg-white border border-stone-300 rounded-xl px-3 py-2 text-stone-800 focus:outline-none" />
            </div>
            <div>
              <label class="block font-semibold text-stone-700 mb-1">Giá Bán Niêm Yết (VNĐ) *</label>
              <input type="number" id="prodPrice" required min="0" step="1000" placeholder="650000" class="w-full bg-white border border-stone-300 rounded-xl px-3 py-2 text-stone-800 focus:outline-none" />
            </div>
            <div>
              <label class="block font-semibold text-stone-700 mb-1">Giá Vốn (Cost VNĐ) *</label>
              <input type="number" id="prodCostPrice" required min="0" step="1000" placeholder="320000" class="w-full bg-white border border-stone-300 rounded-xl px-3 py-2 text-stone-800 focus:outline-none" />
            </div>
            <div>
              <label class="block font-semibold text-stone-700 mb-1">Giá Gốc Trước Giảm (VNĐ)</label>
              <input type="number" id="prodSalePrice" min="0" step="1000" placeholder="790000" class="w-full bg-white border border-stone-300 rounded-xl px-3 py-2 text-stone-800 focus:outline-none" />
            </div>
            <div>
              <label class="block font-semibold text-stone-700 mb-1">Số Lượng Tồn Kho *</label>
              <input type="number" id="prodStockQty" required min="0" value="30" class="w-full bg-white border border-stone-300 rounded-xl px-3 py-2 text-stone-800 focus:outline-none" />
            </div>
            <div>
              <label class="block font-semibold text-stone-700 mb-1">Số Lượng Giữ Chỗ (Reserved)</label>
              <input type="number" id="prodReservedQty" min="0" value="0" class="w-full bg-white border border-stone-300 rounded-xl px-3 py-2 text-stone-800 focus:outline-none" />
            </div>
            <div>
              <label class="block font-semibold text-stone-700 mb-1">Thời Gian Chuẩn Bị</label>
              <input type="text" id="prodPrepTime" placeholder="60 - 90 phút" class="w-full bg-white border border-stone-300 rounded-xl px-3 py-2 text-stone-800 focus:outline-none" />
            </div>
          </div>

          <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
              <label class="block font-semibold text-stone-700 mb-1">Mô Tả Ngắn</label>
              <input type="text" id="prodShortDesc" placeholder="Giới thiệu ngắn gọn về sản phẩm..." class="w-full bg-white border border-stone-300 rounded-xl px-3 py-2 text-stone-800 focus:outline-none" />
            </div>
            <div>
              <label class="block font-semibold text-stone-700 mb-1">Điều Kiện Vận Chuyển</label>
              <input type="text" id="prodDeliveryCond" placeholder="Giao lạnh / Xe chuyên dụng tránh dập cánh..." class="w-full bg-white border border-stone-300 rounded-xl px-3 py-2 text-stone-800 focus:outline-none" />
            </div>
            <div>
              <label class="block font-semibold text-stone-700 mb-1">Ý Nghĩa &amp; Mô Tả Chi Tiết</label>
              <textarea id="prodMeaning" rows="2" placeholder="Thông điệp và mô tả chi tiết..." class="w-full bg-white border border-stone-300 rounded-xl p-2.5 text-stone-800 focus:outline-none"></textarea>
            </div>
            <div>
              <label class="block font-semibold text-stone-700 mb-1">Hướng Dẫn Bảo Quản</label>
              <textarea id="prodCareGuide" rows="2" placeholder="Hướng dẫn chăm sóc/bảo quản phù hợp với loại sản phẩm..." class="w-full bg-white border border-stone-300 rounded-xl p-2.5 text-stone-800 focus:outline-none"></textarea>
            </div>
            <div>
              <label class="block font-semibold text-stone-700 mb-1">Chính Sách Thay Thế Hoa Theo Mùa</label>
              <input type="text" id="prodReplacePolicy" placeholder="Thông báo trước nếu hoa phụ hết mùa..." class="w-full bg-white border border-stone-300 rounded-xl px-3 py-2 text-stone-800 focus:outline-none" />
            </div>
            <div>
              <label class="block font-semibold text-stone-700 mb-1">Ghi Chú Nội Bộ Nhân Viên <span class="text-rose-500 font-normal">(Ẩn khỏi Client)</span></label>
              <input type="text" id="prodInternalNote" placeholder="Lưu ý cho Florist / Kho..." class="w-full bg-amber-50/70 border border-amber-200 rounded-xl px-3 py-2 text-stone-800 focus:outline-none" />
            </div>
          </div>
        </div>

        <!-- Khối 3: Thuộc Tính Riêng Theo Loại Sản Phẩm (Render động 100%) -->
        <div class="bg-white border border-stone-200 rounded-2xl p-4 space-y-3">
          <div class="flex items-center justify-between border-b border-stone-100 pb-2">
            <div>
              <h4 class="font-bold text-stone-800 uppercase tracking-wider text-[11px] flex items-center gap-1.5">
                <i class="ph ph-sliders-horizontal text-rose-600"></i>
                <span>3. Thuộc Tính Chuyên Biệt Theo Loại: <span id="prodDynamicTypeBadge" class="text-rose-600">--</span></span>
              </h4>
              <p class="text-[11px] text-stone-400">Chỉ hiển thị đúng các trường đặc trưng của loại sản phẩm đang chọn</p>
            </div>
          </div>
          <div id="prodDynamicAttrsContainer" class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <!-- Dynamically rendered -->
          </div>
        </div>

        <!-- Khối 4: Thành Phần Combo (Chỉ hiện khi loại là Combo) -->
        <div id="prodComboSection" class="hidden bg-amber-50/60 border border-amber-200 rounded-2xl p-4 space-y-3">
          <div class="flex items-center justify-between">
            <div>
              <h4 class="font-bold text-amber-900 uppercase tracking-wider text-[11px] flex items-center gap-1.5">
                <i class="ph ph-package text-amber-600"></i>
                <span>4. Thành Phần Cấu Thành Combo (Quản lý có cấu trúc)</span>
              </h4>
              <p class="text-[11px] text-amber-700">Gắn trực tiếp sản phẩm thành phần hoặc định lượng rõ ràng trong bộ combo</p>
            </div>
            <button type="button" onclick="addProductComboRow()" class="px-3 py-1.5 bg-amber-600 hover:bg-amber-700 text-white rounded-xl font-bold text-[11px] flex items-center gap-1">
              <i class="ph ph-plus"></i><span>Thêm Thành Phần</span>
            </button>
          </div>
          <div id="prodComboRowsContainer" class="space-y-2"></div>
        </div>

        <!-- Khối 5: Thư Viện Nhiều Ảnh -->
        <div class="bg-stone-50/70 border border-stone-200 rounded-2xl p-4 space-y-3">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
              <h4 class="font-bold text-stone-800 uppercase tracking-wider text-[11px] flex items-center gap-1.5">
                <i class="ph ph-images text-rose-600"></i>
                <span>5. Thư Viện Hình Ảnh Sản Phẩm</span>
              </h4>
              <p class="text-[11px] text-stone-400">Hỗ trợ nhiều ảnh, tải ảnh trực tiếp (JPG/PNG/WEBP ≤ 5MB), sắp xếp thứ tự &amp; chọn ảnh đại diện</p>
            </div>
            <label class="px-3 py-1.5 bg-stone-900 hover:bg-black text-white rounded-xl font-bold cursor-pointer flex items-center gap-1.5 text-[11px]">
              <i class="ph ph-upload-simple"></i>
              <span>Tải Ảnh Từ Máy</span>
              <input type="file" id="prodImageFiles" multiple accept=".jpg,.jpeg,.png,.webp,.gif" onchange="handleAdminUploadImages(this)" class="hidden" />
            </label>
          </div>
          <div class="flex gap-2">
            <input type="text" id="prodAddImageUrlInput" placeholder="Hoặc dán URL ảnh (https://... hoặc uploads/products/...)" class="flex-1 bg-white border border-stone-300 rounded-xl px-3 py-2 text-stone-800 focus:outline-none" />
            <button type="button" onclick="addProductImageUrlFromInput()" class="px-3 py-2 bg-rose-100 hover:bg-rose-200 text-rose-700 rounded-xl font-bold">+ Thêm Ảnh</button>
          </div>
          <div id="prodImagesGalleryList" class="grid grid-cols-1 sm:grid-cols-2 gap-2.5"></div>
        </div>

        <!-- Khối 6: Biến Thể Sản Phẩm -->
        <div class="bg-white border border-stone-200 rounded-2xl p-4 space-y-3">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
              <h4 class="font-bold text-stone-800 uppercase tracking-wider text-[11px] flex items-center gap-1.5">
                <i class="ph ph-git-branch text-purple-600"></i>
                <span>6. Biến Thể Sản Phẩm (Size S / M / L — SKU, Giá &amp; Tồn Kho Riêng)</span>
              </h4>
              <p class="text-[11px] text-stone-400">Không bắt buộc nếu sản phẩm chỉ bán 1 phiên bản tiêu chuẩn</p>
            </div>
            <button type="button" onclick="addProductVariantRow()" class="px-3 py-1.5 bg-purple-600 hover:bg-purple-700 text-white rounded-xl font-bold text-[11px] flex items-center gap-1">
              <i class="ph ph-plus"></i><span>Thêm Biến Thể</span>
            </button>
          </div>
          <div id="prodVariantsContainer" class="space-y-2"></div>
        </div>

        <div class="flex items-center space-x-6 pt-1">
          <label class="flex items-center space-x-2 cursor-pointer">
            <input type="checkbox" id="prodIsActive" checked class="w-4 h-4 rounded text-rose-600 focus:ring-rose-500" />
            <span class="font-medium text-stone-700">Hiển thị mở bán trên website</span>
          </label>
          <label class="flex items-center space-x-2 cursor-pointer">
            <input type="checkbox" id="prodIsFeatured" checked class="w-4 h-4 rounded text-rose-600 focus:ring-rose-500" />
            <span class="font-medium text-stone-700">Đánh dấu nổi bật</span>
          </label>
        </div>

        <div class="pt-3 border-t border-stone-100 flex items-center justify-end space-x-2">
          <button type="button" onclick="closeProductModal()" class="px-4 py-2 bg-stone-100 hover:bg-stone-200 text-stone-600 rounded-xl font-medium transition">Hủy</button>
          <button type="submit" id="prodSaveBtn" class="px-6 py-2.5 bg-rose-600 hover:bg-rose-700 text-white rounded-xl font-bold shadow transition">Lưu Sản Phẩm</button>
        </div>
      </form>
    </div>
  </div>

  <!-- MODAL: PRODUCT ADMIN DETAIL VIEW -->
  <div id="productDetailModal" class="fixed inset-0 z-50 hidden flex items-center justify-center p-4">
    <div onclick="closeProductDetailModal()" class="fixed inset-0 bg-stone-900/60 backdrop-blur-sm"></div>
    <div class="relative bg-white rounded-3xl max-w-4xl w-full p-6 shadow-2xl z-10 border border-stone-200 max-h-[90vh] overflow-y-auto">
      <div class="flex items-center justify-between pb-3 border-b border-stone-100 mb-4">
        <h3 id="prodDetailTitle" class="font-bold text-base text-stone-900 font-serif-title">Chi Tiết Sản Phẩm</h3>
        <button type="button" onclick="closeProductDetailModal()" class="w-8 h-8 rounded-full hover:bg-stone-100 flex items-center justify-center text-stone-400">
          <i class="ph ph-x"></i>
        </button>
      </div>
      <div id="prodDetailContent" class="space-y-4 text-xs"></div>
    </div>
  </div>

  <!-- MODAL: CREATE / EDIT PRODUCT TYPE & ASSIGN ATTRIBUTES -->
  <div id="productTypeModal" class="fixed inset-0 z-50 hidden flex items-center justify-center p-4">
    <div onclick="closeProductTypeModal()" class="fixed inset-0 bg-stone-900/60 backdrop-blur-sm"></div>
    <div class="relative bg-white rounded-3xl max-w-2xl w-full p-6 shadow-2xl z-10 border border-stone-200 max-h-[90vh] overflow-y-auto">
      <div class="flex items-center justify-between pb-3 border-b border-stone-100 mb-4">
        <h3 id="ptModalTitle" class="font-bold text-base text-stone-900 font-serif-title">Quản Lý Loại Sản Phẩm</h3>
        <button type="button" onclick="closeProductTypeModal()" class="w-8 h-8 rounded-full hover:bg-stone-100 flex items-center justify-center text-stone-400"><i class="ph ph-x"></i></button>
      </div>
      <div id="ptFormAlert" class="hidden"></div>
      <form onsubmit="handleProductTypeSubmit(event)" class="space-y-4 text-xs">
        <input type="hidden" id="ptEditId" />
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
          <div>
            <label class="block font-semibold text-stone-700 mb-1">Tên Loại Sản Phẩm *</label>
            <input type="text" id="ptName" required placeholder="VD: Bó hoa, Bình hoa..." class="w-full bg-stone-50 border border-stone-300 rounded-xl px-3 py-2" />
          </div>
          <div>
            <label class="block font-semibold text-stone-700 mb-1">Mã Code (duy nhất)</label>
            <input type="text" id="ptCode" placeholder="bouquet" class="w-full bg-stone-50 border border-stone-300 rounded-xl px-3 py-2 font-mono" />
          </div>
          <div>
            <label class="block font-semibold text-stone-700 mb-1">Icon (Phosphor class)</label>
            <input type="text" id="ptIcon" value="ph-flower-lotus" class="w-full bg-stone-50 border border-stone-300 rounded-xl px-3 py-2 font-mono" />
          </div>
          <div class="grid grid-cols-2 gap-2">
            <div>
              <label class="block font-semibold text-stone-700 mb-1">Thứ tự</label>
              <input type="number" id="ptSortOrder" min="0" value="1" class="w-full bg-stone-50 border border-stone-300 rounded-xl px-3 py-2" />
            </div>
            <div>
              <label class="block font-semibold text-stone-700 mb-1">Trạng thái</label>
              <select id="ptStatus" class="w-full bg-stone-50 border border-stone-300 rounded-xl px-3 py-2">
                <option value="active">Hiển thị</option>
                <option value="hidden">Đang ẩn</option>
              </select>
            </div>
          </div>
        </div>
        <div>
          <label class="block font-semibold text-stone-700 mb-1">Mô Tả</label>
          <textarea id="ptDesc" rows="2" class="w-full bg-stone-50 border border-stone-300 rounded-xl p-2.5"></textarea>
        </div>
        <div>
          <label class="block font-semibold text-stone-700 mb-1.5">Bộ Thuộc Tính Áp Dụng Cho Loại Này (Tick chọn, thiết lập Bắt buộc / Lọc / Hiện Client / Thứ tự)</label>
          <div id="ptAttributesAssignList" class="border border-stone-200 rounded-2xl max-h-60 overflow-y-auto divide-y divide-stone-100 bg-stone-50/50 p-2 space-y-1"></div>
        </div>
        <div class="pt-3 border-t border-stone-100 flex justify-end gap-2">
          <button type="button" onclick="closeProductTypeModal()" class="px-4 py-2 bg-stone-100 text-stone-600 rounded-xl">Hủy</button>
          <button type="submit" id="ptSaveBtn" class="px-5 py-2 bg-rose-600 text-white rounded-xl font-bold">Lưu Loại Sản Phẩm</button>
        </div>
      </form>
    </div>
  </div>

  <!-- MODAL: CREATE / EDIT DYNAMIC ATTRIBUTE -->
  <div id="attributeModal" class="fixed inset-0 z-50 hidden flex items-center justify-center p-4">
    <div onclick="closeAttributeModal()" class="fixed inset-0 bg-stone-900/60 backdrop-blur-sm"></div>
    <div class="relative bg-white rounded-3xl max-w-xl w-full p-6 shadow-2xl z-10 border border-stone-200 max-h-[90vh] overflow-y-auto">
      <div class="flex items-center justify-between pb-3 border-b border-stone-100 mb-4">
        <h3 id="attrModalTitle" class="font-bold text-base text-stone-900 font-serif-title">Quản Lý Thuộc Tính Động</h3>
        <button type="button" onclick="closeAttributeModal()" class="w-8 h-8 rounded-full hover:bg-stone-100 flex items-center justify-center text-stone-400"><i class="ph ph-x"></i></button>
      </div>
      <div id="attrFormAlert" class="hidden"></div>
      <form onsubmit="handleAttributeSubmit(event)" class="space-y-4 text-xs">
        <input type="hidden" id="attrEditId" />
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
          <div>
            <label class="block font-semibold text-stone-700 mb-1">Tên Thuộc Tính *</label>
            <input type="text" id="attrName" required placeholder="VD: Số tầng, Chất liệu chậu..." class="w-full bg-stone-50 border border-stone-300 rounded-xl px-3 py-2" />
          </div>
          <div>
            <label class="block font-semibold text-stone-700 mb-1">Mã Thuộc Tính</label>
            <input type="text" id="attrCode" placeholder="Tự sinh nếu để trống" class="w-full bg-stone-50 border border-stone-300 rounded-xl px-3 py-2 font-mono" />
          </div>
          <div>
            <label class="block font-semibold text-stone-700 mb-1">Kiểu Dữ Liệu *</label>
            <select id="attrDataType" onchange="toggleAttrOptionsBlock()" class="w-full bg-stone-50 border border-stone-300 rounded-xl px-3 py-2">
              <option value="text">Text (Chuỗi ngắn)</option>
              <option value="number">Number (Số nguyên)</option>
              <option value="decimal">Decimal (Số thập phân)</option>
              <option value="boolean">Boolean (Có / Không)</option>
              <option value="select">Select (Chọn 1)</option>
              <option value="multi_select">Multi-select (Chọn nhiều)</option>
              <option value="dimension">Dimension (Kích thước D×R×C)</option>
              <option value="date">Date (Ngày tháng)</option>
              <option value="textarea">Textarea (Đoạn văn dài)</option>
              <option value="image">Image (Ảnh minh họa)</option>
            </select>
          </div>
          <div>
            <label class="block font-semibold text-stone-700 mb-1">Đơn Vị Đo (nếu có)</label>
            <input type="text" id="attrUnit" placeholder="cm, cành, tầng, gram..." class="w-full bg-stone-50 border border-stone-300 rounded-xl px-3 py-2" />
          </div>
        </div>
        <div>
          <label class="block font-semibold text-stone-700 mb-1">Mô Tả Ngắn</label>
          <input type="text" id="attrDesc" class="w-full bg-stone-50 border border-stone-300 rounded-xl px-3 py-2" />
        </div>
        <div id="attrOptionsBlock" class="hidden space-y-1.5">
          <label class="block font-semibold text-stone-700">Danh Sách Lựa Chọn (Mỗi dòng 1 lựa chọn, định dạng: <code>Tên hiển thị</code> hoặc <code>ma_luu | Tên hiển thị</code>)</label>
          <textarea id="attrOptionsText" rows="4" placeholder="giay-kraft | Giấy kraft&#10;giay-lua-han | Giấy lụa Hàn Quốc" class="w-full bg-stone-50 border border-stone-300 rounded-xl p-2.5 font-mono"></textarea>
        </div>
        <div class="flex items-center gap-5">
          <label class="flex items-center gap-2 cursor-pointer">
            <input type="checkbox" id="attrIsFilterable" class="w-4 h-4 rounded text-rose-600" />
            <span class="font-medium text-stone-700">Cho phép dùng làm bộ lọc Client</span>
          </label>
          <label class="flex items-center gap-2 cursor-pointer">
            <input type="checkbox" id="attrIsActive" checked class="w-4 h-4 rounded text-rose-600" />
            <span class="font-medium text-stone-700">Đang hoạt động</span>
          </label>
        </div>
        <div class="pt-3 border-t border-stone-100 flex justify-end gap-2">
          <button type="button" onclick="closeAttributeModal()" class="px-4 py-2 bg-stone-100 text-stone-600 rounded-xl">Hủy</button>
          <button type="submit" id="attrSaveBtn" class="px-5 py-2 bg-stone-900 text-white rounded-xl font-bold">Lưu Thuộc Tính</button>
        </div>
      </form>
    </div>
  </div>

  <!-- MODAL: ADD / EDIT CATEGORY -->
  <div id="categoryModal" class="fixed inset-0 z-50 hidden flex items-center justify-center p-4">
    <div onclick="closeCategoryModal()" class="fixed inset-0 bg-stone-900/60 backdrop-blur-sm"></div>
    <div class="relative bg-white rounded-3xl max-w-2xl w-full p-6 shadow-2xl z-10 border border-stone-200 max-h-[90vh] overflow-y-auto">
      <div class="flex items-center justify-between pb-3 border-b border-stone-100 mb-4">
        <div>
          <h3 id="catModalTitle" class="font-bold text-base text-stone-900 font-serif-title">Thêm Danh Mục Mới</h3>
          <p class="text-xs text-stone-400">Thông tin chuẩn SEO, phân cấp và hiển thị danh mục sản phẩm</p>
        </div>
        <button onclick="closeCategoryModal()" class="w-8 h-8 rounded-full hover:bg-stone-100 flex items-center justify-center text-stone-400">
          <i class="ph ph-x"></i>
        </button>
      </div>

      <div id="catFormAlert" class="hidden mb-3 p-3 rounded-xl text-xs font-semibold"></div>

      <form onsubmit="handleCategorySubmit(event)" class="space-y-4 text-xs">
        <input type="hidden" id="catEditId" />

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <div>
            <label class="block font-semibold text-stone-700 mb-1">Tên Danh Mục <span class="text-rose-600">*</span></label>
            <input type="text" id="catName" required oninput="onCategoryNameInput()" placeholder="Ví dụ: Hoa Khai Trương" class="w-full bg-stone-50 border border-stone-300 rounded-xl px-3 py-2 text-stone-800 focus:ring-1 focus:ring-rose-500 focus:outline-none" />
          </div>

          <div>
            <label class="block font-semibold text-stone-700 mb-1">Mã Danh Mục</label>
            <input type="text" id="catCode" placeholder="Tự động tạo nếu để trống (VD: DM-HKT-01)" class="w-full uppercase font-mono bg-stone-50 border border-stone-300 rounded-xl px-3 py-2 text-stone-800 focus:ring-1 focus:ring-rose-500 focus:outline-none" />
          </div>

          <div>
            <label class="block font-semibold text-stone-700 mb-1">Slug (URL SEO) <span class="text-rose-600">*</span></label>
            <input type="text" id="catSlug" required oninput="this.dataset.manual='1'" placeholder="hoa-khai-truong" class="w-full font-mono bg-stone-50 border border-stone-300 rounded-xl px-3 py-2 text-stone-800 focus:ring-1 focus:ring-rose-500 focus:outline-none" />
          </div>

          <div>
            <label class="block font-semibold text-stone-700 mb-1">Danh Mục Cha (Phân Cấp)</label>
            <select id="catParentId" class="w-full bg-stone-50 border border-stone-300 rounded-xl px-3 py-2 text-stone-800 focus:ring-1 focus:ring-rose-500 focus:outline-none">
              <option value="">-- Danh mục gốc (Không có cha) --</option>
            </select>
          </div>

          <div>
            <label class="block font-semibold text-stone-700 mb-1">Thứ Tự Hiển Thị</label>
            <input type="number" id="catDisplayOrder" min="0" value="0" class="w-full bg-stone-50 border border-stone-300 rounded-xl px-3 py-2 text-stone-800 focus:outline-none" />
          </div>

          <div>
            <label class="block font-semibold text-stone-700 mb-1">Trạng Thái Hiển Thị</label>
            <select id="catStatus" class="w-full bg-stone-50 border border-stone-300 rounded-xl px-3 py-2 text-stone-800 font-semibold focus:outline-none">
              <option value="active">Hiển thị (Hoạt động trên web)</option>
              <option value="hidden">Ẩn (Không hiện bên Client)</option>
            </select>
          </div>

          <div>
            <label class="block font-semibold text-stone-700 mb-1">Icon (Phosphor Class)</label>
            <input type="text" id="catIcon" value="ph-flower-lotus" class="w-full font-mono bg-stone-50 border border-stone-300 rounded-xl px-3 py-2 text-stone-800 focus:outline-none" />
          </div>

          <div>
            <label class="block font-semibold text-stone-700 mb-1">Huy Hiệu (Badge)</label>
            <input type="text" id="catBadge" placeholder="Mới, Hot, VIP..." class="w-full bg-stone-50 border border-stone-300 rounded-xl px-3 py-2 text-stone-800 focus:outline-none" />
          </div>
        </div>

        <div>
          <label class="block font-semibold text-stone-700 mb-1">Hình Ảnh Đại Diện (URL)</label>
          <div class="flex items-center gap-3">
            <input type="text" id="catImage" oninput="previewCategoryImage(this.value)" placeholder="https://..." class="flex-1 bg-stone-50 border border-stone-300 rounded-xl px-3 py-2 text-stone-800 focus:outline-none" />
            <img id="catImagePreview" src="" alt="Preview" class="hidden w-12 h-12 rounded-xl object-cover border border-stone-200 flex-shrink-0" />
          </div>
        </div>

        <div>
          <label class="block font-semibold text-stone-700 mb-1">Mô Tả Ngắn</label>
          <textarea id="catDescription" rows="2" placeholder="Mô tả đặc trưng của danh mục hoa..." class="w-full bg-stone-50 border border-stone-300 rounded-xl p-2.5 text-stone-800 focus:ring-1 focus:ring-rose-500 focus:outline-none"></textarea>
        </div>

        <div class="pt-3 border-t border-stone-100 flex items-center justify-end space-x-2">
          <button type="button" onclick="closeCategoryModal()" class="px-4 py-2 bg-stone-100 hover:bg-stone-200 text-stone-600 rounded-xl font-medium transition">Hủy</button>
          <button type="submit" id="catSaveBtn" class="px-5 py-2 bg-rose-600 hover:bg-rose-700 text-white rounded-xl font-bold shadow transition">Lưu Danh Mục</button>
        </div>
      </form>
    </div>
  </div>

  <!-- MODAL: CATEGORY DETAIL -->
  <div id="categoryDetailModal" class="fixed inset-0 z-50 hidden flex items-center justify-center p-4">
    <div onclick="closeCategoryDetailModal()" class="fixed inset-0 bg-stone-900/60 backdrop-blur-sm"></div>
    <div class="relative bg-white rounded-3xl max-w-3xl w-full p-6 shadow-2xl z-10 border border-stone-200 max-h-[90vh] overflow-y-auto">
      <div class="flex items-center justify-between pb-3 border-b border-stone-100 mb-4">
        <div>
          <h3 class="font-bold text-base text-stone-900 font-serif-title">Chi Tiết Danh Mục Sản Phẩm</h3>
          <p class="text-xs text-stone-400" id="catDetailSubtitle">--</p>
        </div>
        <button onclick="closeCategoryDetailModal()" class="w-8 h-8 rounded-full hover:bg-stone-100 flex items-center justify-center text-stone-400">
          <i class="ph ph-x"></i>
        </button>
      </div>
      <div id="categoryDetailBody" class="space-y-4 text-xs"></div>
    </div>
  </div>

  <!-- MODAL: SAFE DELETE CATEGORY -->
  <div id="categoryDeleteModal" class="fixed inset-0 z-50 hidden flex items-center justify-center p-4">
    <div onclick="closeCategoryDeleteModal()" class="fixed inset-0 bg-stone-900/60 backdrop-blur-sm"></div>
    <div class="relative bg-white rounded-3xl max-w-md w-full p-6 shadow-2xl z-10 border border-stone-200">
      <div class="flex items-center justify-between pb-3 border-b border-stone-100 mb-4">
        <div>
          <h3 class="font-bold text-base text-stone-900 font-serif-title">Xác Nhận Xóa Danh Mục</h3>
          <p class="text-xs text-stone-400" id="catDeleteTitle">--</p>
        </div>
        <button onclick="closeCategoryDeleteModal()" class="w-8 h-8 rounded-full hover:bg-stone-100 flex items-center justify-center text-stone-400">
          <i class="ph ph-x"></i>
        </button>
      </div>
      <div id="catDeleteBody" class="space-y-4 text-xs"></div>
    </div>
  </div>

  <!-- MODAL: ADD / EDIT MATERIAL -->
  <div id="materialModal" class="fixed inset-0 z-50 hidden flex items-center justify-center p-4">
    <div onclick="closeMaterialModal()" class="fixed inset-0 bg-stone-900/60 backdrop-blur-sm"></div>
    <div class="relative bg-white rounded-3xl max-w-lg w-full p-6 shadow-2xl z-10 border border-stone-200">
      <div class="flex items-center justify-between pb-3 border-b border-stone-100 mb-4">
        <div>
          <h3 id="matModalTitle" class="font-bold text-base text-stone-900 font-serif-title">Thêm Nguyên Vật Liệu Hoa Mới</h3>
          <p class="text-xs text-stone-400">Kiểm soát tồn kho hoa cành và phụ liệu xưởng</p>
        </div>
        <button onclick="closeMaterialModal()" class="w-8 h-8 rounded-full hover:bg-stone-100 flex items-center justify-center text-stone-400">
          <i class="ph ph-x"></i>
        </button>
      </div>

      <form onsubmit="handleMaterialSubmit(event)" class="space-y-4 text-xs">
        <input type="hidden" id="matEditId" />

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
          <div>
            <label class="block font-semibold text-stone-700 mb-1">Tên Nguyên Liệu / Hoa *</label>
            <input type="text" id="matName" required placeholder="Hoa Hồng Đỏ Ecuador..." class="w-full bg-stone-50 border border-stone-300 rounded-xl px-3 py-2 text-stone-800 focus:outline-none" />
          </div>
          <div>
            <label class="block font-semibold text-stone-700 mb-1">Mã SKU *</label>
            <input type="text" id="matSku" placeholder="MAT-HOA-01" class="w-full bg-stone-50 border border-stone-300 rounded-xl px-3 py-2 text-stone-800 focus:outline-none" />
          </div>
          <div>
            <label class="block font-semibold text-stone-700 mb-1">Nhóm Vật Liệu *</label>
            <select id="matCategory" class="w-full bg-stone-50 border border-stone-300 rounded-xl px-3 py-2 text-stone-800 focus:outline-none">
              <option value="flower_fresh">Hoa tươi cắt cành</option>
              <option value="wrapping_paper">Giấy gói lụa Hàn Quốc</option>
              <option value="ribbon">Ruy băng voan / lụa</option>
              <option value="basket_vase">Giỏ gỗ / Bình cắm</option>
              <option value="accessories">Xốp Oasis / Phụ kiện</option>
            </select>
          </div>
          <div>
            <label class="block font-semibold text-stone-700 mb-1">Đơn Vị Tính *</label>
            <input type="text" id="matUnit" required placeholder="Cành, Bó, Cuộn, Tờ..." class="w-full bg-stone-50 border border-stone-300 rounded-xl px-3 py-2 text-stone-800 focus:outline-none" />
          </div>
          <div>
            <label class="block font-semibold text-stone-700 mb-1">Số Lượng Tồn Ban Đầu *</label>
            <input type="number" id="matQty" required min="0" value="50" class="w-full bg-stone-50 border border-stone-300 rounded-xl px-3 py-2 text-stone-800 focus:outline-none" />
          </div>
          <div>
            <label class="block font-semibold text-stone-700 mb-1">Ngưỡng Báo Thiếu Hàng *</label>
            <input type="number" id="matMinAlert" required min="1" value="10" class="w-full bg-stone-50 border border-stone-300 rounded-xl px-3 py-2 text-stone-800 focus:outline-none" />
          </div>
          <div>
            <label class="block font-semibold text-stone-700 mb-1">Đơn Giá Vốn Nhập (VND) *</label>
            <input type="number" id="matCost" required min="0" step="500" placeholder="18000" class="w-full bg-stone-50 border border-stone-300 rounded-xl px-3 py-2 text-stone-800 focus:outline-none" />
          </div>
          <div>
            <label class="block font-semibold text-stone-700 mb-1">Nhà Cung Cấp</label>
            <input type="text" id="matSupplier" placeholder="Dalay Farm Đà Lạt..." class="w-full bg-stone-50 border border-stone-300 rounded-xl px-3 py-2 text-stone-800 focus:outline-none" />
          </div>
        </div>

        <div class="pt-3 border-t border-stone-100 flex items-center justify-end space-x-2">
          <button type="button" onclick="closeMaterialModal()" class="px-4 py-2 bg-stone-100 hover:bg-stone-200 text-stone-600 rounded-xl font-medium transition">
            Hủy
          </button>
          <button type="submit" class="px-5 py-2 bg-rose-600 hover:bg-rose-700 text-white rounded-xl font-bold shadow transition">
            Lưu Vật Tư
          </button>
        </div>
      </form>
    </div>
  </div>

  <!-- MODAL: ADJUST MATERIAL STOCK -->
  <div id="materialAdjustModal" class="fixed inset-0 z-50 hidden flex items-center justify-center p-4">
    <div onclick="closeMaterialAdjustModal()" class="fixed inset-0 bg-stone-900/60 backdrop-blur-sm"></div>
    <div class="relative bg-white rounded-3xl max-w-sm w-full p-6 shadow-2xl z-10 border border-stone-200">
      <div class="flex items-center justify-between pb-3 border-b border-stone-100 mb-4">
        <div>
          <h3 class="font-bold text-base text-stone-900 font-serif-title">Điều Chỉnh Tồn Kho Vật Tư</h3>
          <p class="text-xs text-stone-400" id="matAdjustNameDisplay">Vật tư: --</p>
        </div>
        <button onclick="closeMaterialAdjustModal()" class="w-8 h-8 rounded-full hover:bg-stone-100 flex items-center justify-center text-stone-400">
          <i class="ph ph-x"></i>
        </button>
      </div>

      <form onsubmit="handleMaterialAdjustSubmit(event)" class="space-y-4 text-xs">
        <input type="hidden" id="matAdjustId" />

        <div>
          <label class="block font-semibold text-stone-700 mb-1">Số Lượng Thay Đổi (+ Nhập Thêm, - Xuất Hỏng):</label>
          <input type="number" id="matAdjustQty" required placeholder="Ví dụ: 50 hoặc -5" class="w-full bg-stone-50 border border-stone-300 rounded-xl px-3 py-2 text-stone-800 focus:outline-none" />
        </div>

        <div>
          <label class="block font-semibold text-stone-700 mb-1">Lý Do Điều Chỉnh:</label>
          <select id="matAdjustReason" class="w-full bg-stone-50 border border-stone-300 rounded-xl px-3 py-2 text-stone-800 focus:outline-none">
            <option value="Nhập thêm lô hoa mới">Nhập thêm lô hoa mới từ vườn</option>
            <option value="Hao hụt, gãy cành trong vận chuyển">Hao hụt / gãy cành khi vận chuyển</option>
            <option value="Kiểm kê đối soát định kỳ">Kiểm kê định kỳ xưởng hoa</option>
          </select>
        </div>

        <div class="pt-3 border-t border-stone-100 flex items-center justify-end space-x-2">
          <button type="button" onclick="closeMaterialAdjustModal()" class="px-4 py-2 bg-stone-100 hover:bg-stone-200 text-stone-600 rounded-xl font-medium transition">
            Hủy
          </button>
          <button type="submit" class="px-5 py-2 bg-rose-600 hover:bg-rose-700 text-white rounded-xl font-bold shadow transition">
            Xác Nhận Cập Nhật
          </button>
        </div>
      </form>
    </div>
  </div>

  <!-- MODAL: ADD / EDIT PROMOTION -->
  <div id="promotionModal" class="fixed inset-0 z-50 hidden flex items-center justify-center p-4">
    <div onclick="closePromotionModal()" class="fixed inset-0 bg-stone-900/60 backdrop-blur-sm"></div>
    <div class="relative bg-white rounded-3xl max-w-3xl w-full p-6 shadow-2xl z-10 border border-stone-200 max-h-[92vh] overflow-y-auto">
      <div class="flex items-center justify-between pb-3 border-b border-stone-100 mb-4">
        <div>
          <h3 id="promoModalTitle" class="font-bold text-base text-stone-900 font-serif-title">Tạo Chương Trình Khuyến Mãi</h3>
          <p class="text-xs text-stone-400">Thiết lập điều kiện giảm giá, lịch chạy tự động (Asia/Ho_Chi_Minh) & phạm vi áp dụng</p>
        </div>
        <button onclick="closePromotionModal()" class="w-8 h-8 rounded-full hover:bg-stone-100 flex items-center justify-center text-stone-400">
          <i class="ph ph-x"></i>
        </button>
      </div>

      <div id="promoFormAlert" class="hidden mb-3 p-3 rounded-xl text-xs font-semibold"></div>
      <div id="promoLockNotice" class="hidden mb-3 p-3 rounded-xl text-xs bg-amber-50 border border-amber-200 text-amber-800">
        <i class="ph ph-lock-key mr-1"></i> Chương trình đã phát sinh đơn hàng áp dụng nên mã gốc và giá trị giảm được khóa để bảo toàn dữ liệu đối soát. Bạn vẫn có thể sửa tên, mô tả, gia hạn thời gian hoặc tăng số lượt sử dụng.
      </div>

      <form onsubmit="handlePromotionSubmit(event)" class="space-y-5 text-xs">
        <input type="hidden" id="promoEditId" />

        <!-- Nhóm 1: Thông tin chiến dịch & Mã -->
        <div class="p-4 rounded-2xl bg-stone-50/80 border border-stone-200/80 space-y-3">
          <div class="font-bold text-stone-800 uppercase tracking-wider text-[11px] flex items-center gap-1.5">
            <i class="ph ph-megaphone text-rose-600 text-sm"></i>
            <span>1. Thông Tin Chương Trình & Mã Khuyến Mãi</span>
          </div>

          <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div class="sm:col-span-2">
              <label class="block font-semibold text-stone-700 mb-1">Tên Chương Trình <span class="text-rose-600">*</span></label>
              <input type="text" id="promoName" required placeholder="Ví dụ: Tuần Lễ Hoa Khai Trương / Sinh Nhật Tháng 11..." class="w-full bg-white border border-stone-300 rounded-xl px-3 py-2 text-stone-800 focus:ring-1 focus:ring-rose-500 focus:outline-none" />
            </div>

            <div id="promoModeWrap">
              <label class="block font-semibold text-stone-700 mb-1">Hình Thức Mã</label>
              <select id="promoCodeMode" onchange="onPromoCodeModeChange()" class="w-full bg-white border border-stone-300 rounded-xl px-3 py-2 text-stone-800 focus:outline-none">
                <option value="single">Một mã chung cho chiến dịch</option>
                <option value="batch">Tạo nhiều mã riêng biệt ngẫu nhiên</option>
              </select>
            </div>

            <div id="promoBatchCountWrap" class="hidden">
              <label class="block font-semibold text-stone-700 mb-1">Số Lượng Mã Riêng (2–50 mã)</label>
              <input type="number" id="promoBatchCount" min="2" max="50" value="5" class="w-full bg-white border border-stone-300 rounded-xl px-3 py-2 text-stone-800 font-mono focus:outline-none" />
            </div>

            <div>
              <label class="block font-semibold text-stone-700 mb-1">Tiền Tố Mã (Prefix)</label>
              <div class="flex gap-2">
                <input type="text" id="promoPrefix" value="BLOOM" maxlength="12" placeholder="BLOOM, FLOWER..." class="w-32 uppercase font-mono bg-white border border-stone-300 rounded-xl px-3 py-2 text-stone-800 focus:outline-none" />
                <button type="button" id="btnGenPromoCode" onclick="generatePromotionCode()" class="flex-1 px-3 py-2 bg-stone-900 hover:bg-black text-white rounded-xl font-semibold transition flex items-center justify-center gap-1">
                  <i class="ph ph-sparkle"></i>
                  <span>Tạo Mã Tự Động</span>
                </button>
              </div>
            </div>

            <div id="promoSingleCodeWrap">
              <label class="block font-semibold text-stone-700 mb-1">Mã Khuyến Mãi (Code) <span class="text-rose-600">*</span></label>
              <input type="text" id="promoCode" oninput="checkPromoCodeDuplicate()" placeholder="BLOOM10, FLOWER20..." class="w-full uppercase font-mono bg-white border border-stone-300 rounded-xl px-3 py-2 text-stone-800 font-bold focus:ring-1 focus:ring-rose-500 focus:outline-none" />
              <span id="promoCodeCheckMsg" class="text-[11px] mt-1 block text-stone-400">Có thể nhập thủ công hoặc bấm "Tạo Mã Tự Động".</span>
            </div>

            <div class="sm:col-span-2">
              <label class="block font-semibold text-stone-700 mb-1">Mô Tả Chương Trình</label>
              <textarea id="promoDesc" rows="2" placeholder="Nội dung hiển thị cho khách hàng về ưu đãi và điều kiện..." class="w-full bg-white border border-stone-300 rounded-xl p-2.5 text-stone-800 focus:outline-none"></textarea>
            </div>
          </div>
        </div>

        <!-- Nhóm 2: Loại giảm giá & Giới hạn tiền -->
        <div class="p-4 rounded-2xl bg-stone-50/80 border border-stone-200/80 space-y-3">
          <div class="font-bold text-stone-800 uppercase tracking-wider text-[11px] flex items-center gap-1.5">
            <i class="ph ph-percent text-rose-600 text-sm"></i>
            <span>2. Mức Giảm Giá & Giới Hạn Đơn Hàng</span>
          </div>

          <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
            <div>
              <label class="block font-semibold text-stone-700 mb-1">Loại Giảm Giá <span class="text-rose-600">*</span></label>
              <select id="promoDiscountType" onchange="onPromoDiscountTypeChange()" class="w-full bg-white border border-stone-300 rounded-xl px-3 py-2 text-stone-800 font-semibold focus:outline-none">
                <option value="percentage">Giảm theo phần trăm (%)</option>
                <option value="fixed_amount">Giảm số tiền cố định (VNĐ)</option>
              </select>
            </div>

            <div>
              <label class="block font-semibold text-stone-700 mb-1">Giá Trị Giảm <span class="text-rose-600">*</span></label>
              <div class="relative flex items-center">
                <input type="number" id="promoDiscountValue" required min="1" step="any" placeholder="10" class="w-full bg-white border border-stone-300 rounded-xl px-3 py-2 pr-14 text-stone-900 font-mono font-bold focus:outline-none" />
                <span id="promoValueUnit" class="absolute right-3 font-bold text-rose-600 text-[11px] bg-rose-50 px-2 py-0.5 rounded">%</span>
              </div>
            </div>

            <div id="promoMaxDiscountWrap">
              <label class="block font-semibold text-stone-700 mb-1">Giảm Tối Đa (Khi dùng %)</label>
              <div class="relative flex items-center">
                <input type="number" id="promoMaxDiscount" min="0" step="1000" placeholder="100000" class="w-full bg-white border border-stone-300 rounded-xl px-3 py-2 pr-14 text-stone-800 font-mono focus:outline-none" />
                <span class="absolute right-3 text-stone-400 text-[11px]">VNĐ</span>
              </div>
            </div>

            <div>
              <label class="block font-semibold text-stone-700 mb-1">Giá Trị Đơn Tối Thiểu</label>
              <div class="relative flex items-center">
                <input type="number" id="promoMinOrder" min="0" step="10000" value="0" class="w-full bg-white border border-stone-300 rounded-xl px-3 py-2 pr-14 text-stone-800 font-mono focus:outline-none" />
                <span class="absolute right-3 text-stone-400 text-[11px]">VNĐ</span>
              </div>
            </div>

            <div>
              <label class="block font-semibold text-stone-700 mb-1">Giảm Tối Đa Mỗi Đơn</label>
              <div class="relative flex items-center">
                <input type="number" id="promoMaxPerOrder" min="0" step="1000" placeholder="Không giới hạn" class="w-full bg-white border border-stone-300 rounded-xl px-3 py-2 pr-14 text-stone-800 font-mono focus:outline-none" />
                <span class="absolute right-3 text-stone-400 text-[11px]">VNĐ</span>
              </div>
            </div>
          </div>
        </div>

        <!-- Nhóm 3: Lượt dùng & Lịch chạy -->
        <div class="p-4 rounded-2xl bg-stone-50/80 border border-stone-200/80 space-y-3">
          <div class="font-bold text-stone-800 uppercase tracking-wider text-[11px] flex items-center gap-1.5">
            <i class="ph ph-clock text-rose-600 text-sm"></i>
            <span>3. Lượt Sử Dụng, Hẹn Giờ & Trạng Thái (GMT+7 Việt Nam)</span>
          </div>

          <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
            <div>
              <label class="block font-semibold text-stone-700 mb-1">Tổng Số Lượt Sử Dụng</label>
              <input type="number" id="promoUsageLimit" min="0" value="100" placeholder="0 = Không giới hạn" class="w-full bg-white border border-stone-300 rounded-xl px-3 py-2 text-stone-800 font-mono focus:outline-none" />
              <span class="text-[10px] text-stone-400">Nhập 0 nếu không giới hạn tổng lượt.</span>
            </div>

            <div>
              <label class="block font-semibold text-stone-700 mb-1">Số Lượt Mỗi Khách</label>
              <input type="number" id="promoPerUserLimit" min="0" value="1" class="w-full bg-white border border-stone-300 rounded-xl px-3 py-2 text-stone-800 font-mono focus:outline-none" />
              <span class="text-[10px] text-stone-400">Mỗi tài khoản / SĐT (0 = không giới hạn).</span>
            </div>

            <div>
              <label class="block font-semibold text-stone-700 mb-1">Trạng Thái Phát Hành</label>
              <select id="promoStatus" class="w-full bg-white border border-stone-300 rounded-xl px-3 py-2 text-stone-800 font-semibold focus:outline-none">
                <option value="active">Kích hoạt (Tự lên lịch / Đang diễn ra)</option>
                <option value="draft">Lưu Nháp (Chưa cho áp dụng)</option>
                <option value="paused">Tạm dừng</option>
              </select>
            </div>

            <div class="sm:col-span-1">
              <label class="block font-semibold text-stone-700 mb-1">Ngày Giờ Bắt Đầu <span class="text-rose-600">*</span></label>
              <input type="datetime-local" id="promoStartAt" required class="w-full bg-white border border-stone-300 rounded-xl px-3 py-2 text-stone-800 font-mono focus:outline-none" />
            </div>

            <div class="sm:col-span-1">
              <label class="block font-semibold text-stone-700 mb-1">Ngày Giờ Kết Thúc <span class="text-rose-600">*</span></label>
              <input type="datetime-local" id="promoEndAt" required class="w-full bg-white border border-stone-300 rounded-xl px-3 py-2 text-stone-800 font-mono focus:outline-none" />
            </div>
          </div>
        </div>

        <!-- Nhóm 4: Phạm vi & Đối tượng -->
        <div class="p-4 rounded-2xl bg-stone-50/80 border border-stone-200/80 space-y-3">
          <div class="font-bold text-stone-800 uppercase tracking-wider text-[11px] flex items-center gap-1.5">
            <i class="ph ph-funnel text-rose-600 text-sm"></i>
            <span>4. Phạm Vi Sản Phẩm & Điều Kiện Khách Hàng</span>
          </div>

          <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
              <label class="block font-semibold text-stone-700 mb-1">Phạm Vi Áp Dụng</label>
              <select id="promoScopeType" onchange="onPromoScopeTypeChange()" class="w-full bg-white border border-stone-300 rounded-xl px-3 py-2 text-stone-800 font-semibold focus:outline-none">
                <option value="all">Toàn bộ sản phẩm</option>
                <option value="category">Chỉ áp dụng cho danh mục cụ thể</option>
                <option value="product">Chỉ áp dụng cho sản phẩm cụ thể</option>
              </select>
            </div>

            <div>
              <label class="block font-semibold text-stone-700 mb-1">Đối Tượng Khách Hàng</label>
              <select id="promoCustomerScope" class="w-full bg-white border border-stone-300 rounded-xl px-3 py-2 text-stone-800 font-semibold focus:outline-none">
                <option value="all">Tất cả khách hàng</option>
                <option value="new_customer">Chỉ khách hàng mới (Đơn đầu tiên)</option>
                <option value="vip">Chỉ khách hàng VIP (Từ 5 đơn / 3tr+)</option>
              </select>
            </div>
          </div>

          <div id="promoCategorySelectorWrap" class="hidden pt-2">
            <label class="block font-semibold text-stone-700 mb-1.5">Chọn Các Danh Mục Được Áp Dụng:</label>
            <div id="promoCategoryChecklist" class="grid grid-cols-2 sm:grid-cols-3 gap-2 max-h-40 overflow-y-auto bg-white p-3 rounded-xl border border-stone-200"></div>
          </div>

          <div id="promoProductSelectorWrap" class="hidden pt-2 space-y-2">
            <div class="flex items-center justify-between gap-2">
              <label class="font-semibold text-stone-700">Chọn Các Sản Phẩm Được Áp Dụng:</label>
              <input type="text" id="promoProductSearch" oninput="filterPromoProductChecklist(this.value)" placeholder="Lọc nhanh tên / SKU..." class="bg-white border border-stone-200 rounded-lg px-2.5 py-1 text-[11px] w-44 focus:outline-none" />
            </div>
            <div id="promoProductChecklist" class="grid grid-cols-1 sm:grid-cols-2 gap-1.5 max-h-48 overflow-y-auto bg-white p-3 rounded-xl border border-stone-200"></div>
          </div>
        </div>

        <div class="pt-3 border-t border-stone-100 flex items-center justify-end space-x-2">
          <button type="button" onclick="closePromotionModal()" class="px-4 py-2 bg-stone-100 hover:bg-stone-200 text-stone-600 rounded-xl font-medium transition">Hủy</button>
          <button type="submit" id="promoSaveBtn" class="px-5 py-2.5 bg-rose-600 hover:bg-rose-700 text-white rounded-xl font-bold shadow transition">Lưu Chương Trình</button>
        </div>
      </form>
    </div>
  </div>

  <!-- MODAL: PROMOTION DETAIL & USAGE HISTORY -->
  <div id="promotionDetailModal" class="fixed inset-0 z-50 hidden flex items-center justify-center p-4">
    <div onclick="closePromotionDetailModal()" class="fixed inset-0 bg-stone-900/60 backdrop-blur-sm"></div>
    <div class="relative bg-white rounded-3xl max-w-4xl w-full p-6 shadow-2xl z-10 border border-stone-200 max-h-[92vh] overflow-y-auto">
      <div class="flex items-center justify-between pb-3 border-b border-stone-100 mb-4">
        <div>
          <h3 class="font-bold text-base text-stone-900 font-serif-title">Chi Tiết Chương Trình Khuyến Mãi</h3>
          <p class="text-xs text-stone-400" id="promoDetailSubtitle">--</p>
        </div>
        <button onclick="closePromotionDetailModal()" class="w-8 h-8 rounded-full hover:bg-stone-100 flex items-center justify-center text-stone-400">
          <i class="ph ph-x"></i>
        </button>
      </div>
      <div id="promotionDetailBody" class="space-y-4 text-xs"></div>
    </div>
  </div>

  <!-- MODAL: ADD / EDIT STAFF -->
  <div id="staffModal" class="fixed inset-0 z-50 hidden flex items-center justify-center p-4">
    <div onclick="closeStaffModal()" class="fixed inset-0 bg-stone-900/60 backdrop-blur-sm"></div>
    <div class="relative bg-white rounded-3xl max-w-md w-full p-6 shadow-2xl z-10 border border-stone-200">
      <div class="flex items-center justify-between pb-3 border-b border-stone-100 mb-4">
        <div>
          <h3 id="staffModalTitle" class="font-bold text-base text-stone-900 font-serif-title">Cấp Tài Khoản Nhân Sự Mới</h3>
          <p class="text-xs text-stone-400">Phân quyền chức vụ cửa hàng</p>
        </div>
        <button onclick="closeStaffModal()" class="w-8 h-8 rounded-full hover:bg-stone-100 flex items-center justify-center text-stone-400">
          <i class="ph ph-x"></i>
        </button>
      </div>

      <form onsubmit="handleStaffSubmit(event)" class="space-y-4 text-xs">
        <input type="hidden" id="staffEditId" />

        <div>
          <label class="block font-semibold text-stone-700 mb-1">Họ Và Tên Nhân Sự *</label>
          <input type="text" id="staffName" required placeholder="Nguyễn Văn A..." class="w-full bg-stone-50 border border-stone-300 rounded-xl px-3 py-2 text-stone-800 focus:outline-none" />
        </div>

        <div>
          <label class="block font-semibold text-stone-700 mb-1">Email Đăng Nhập *</label>
          <input type="email" id="staffEmail" required placeholder="staff@bloomora.vn" class="w-full bg-stone-50 border border-stone-300 rounded-xl px-3 py-2 text-stone-800 focus:outline-none" />
        </div>

        <div>
          <label class="block font-semibold text-stone-700 mb-1">Số Điện Thoại</label>
          <input type="text" id="staffPhone" placeholder="0908xxxxxx" class="w-full bg-stone-50 border border-stone-300 rounded-xl px-3 py-2 text-stone-800 focus:outline-none" />
        </div>

        <div>
          <label class="block font-semibold text-stone-700 mb-1">Vai Trò Chức Vụ (RBAC) *</label>
          <select id="staffRoleId" required class="w-full bg-stone-50 border border-stone-300 rounded-xl px-3 py-2 text-stone-800 focus:outline-none">
            <option value="1">1. Quản Trị Viên Tối Cao (Admin)</option>
            <option value="4">4. Quản Lý Cửa Hàng (Manager)</option>
            <option value="2">2. Nghệ Nhân Cắm Hoa (Florist)</option>
            <option value="5">5. Nhân Viên Giao Vận (Shipper)</option>
            <option value="6">6. Thủ Kho Hoa & Vật Liệu (Warehouse)</option>
          </select>
        </div>

        <div>
          <label class="block font-semibold text-stone-700 mb-1" id="staffPasswordLabel">Mật Khẩu *</label>
          <input type="password" id="staffPassword" placeholder="••••••••" class="w-full bg-stone-50 border border-stone-300 rounded-xl px-3 py-2 text-stone-800 focus:outline-none" />
        </div>

        <div class="pt-3 border-t border-stone-100 flex items-center justify-end space-x-2">
          <button type="button" onclick="closeStaffModal()" class="px-4 py-2 bg-stone-100 hover:bg-stone-200 text-stone-600 rounded-xl font-medium transition">
            Hủy
          </button>
          <button type="submit" class="px-5 py-2 bg-rose-600 hover:bg-rose-700 text-white rounded-xl font-bold shadow transition">
            Lưu Nhân Sự
          </button>
        </div>
      </form>
    </div>
  </div>

  <!-- MODAL: REJECT REVIEW -->
  <div id="rejectReviewModal" class="fixed inset-0 z-50 hidden flex items-center justify-center p-4">
    <div onclick="closeRejectModal()" class="fixed inset-0 bg-stone-900/50 backdrop-blur-sm"></div>
    <div class="relative bg-white rounded-3xl max-w-md w-full p-6 shadow-2xl z-10 border border-stone-200">
      <div class="flex items-center justify-between pb-3 border-b border-stone-100 mb-4">
        <div>
          <h3 class="font-bold text-base text-stone-900 font-serif-title">Từ Chối Đánh Giá Vi Phạm</h3>
          <p class="text-xs text-stone-400">Ghi nhận lý do kiểm duyệt không hợp lệ</p>
        </div>
        <button onclick="closeRejectModal()" class="w-8 h-8 rounded-full hover:bg-stone-100 flex items-center justify-center text-stone-400">
          <i class="ph ph-x"></i>
        </button>
      </div>

      <form onsubmit="handleRejectSubmit(event)" class="space-y-4 text-xs">
        <input type="hidden" id="rejectReviewId" />

        <div>
          <label class="block font-semibold text-stone-700 mb-1">Chọn hoặc nhập lý do từ chối:</label>
          <select id="rejectPresetReason" onchange="if(this.value) document.getElementById('rejectCustomReason').value = this.value" class="w-full bg-stone-50 border border-stone-300 rounded-xl px-3 py-2 text-stone-800 mb-2 focus:outline-none">
            <option value="">-- Chọn lý do mẫu --</option>
            <option value="Nội dung chứa từ ngữ thô tục, xúc phạm hoặc kích động">Từ ngữ thô tục, xúc phạm</option>
            <option value="Hình ảnh đính kèm không liên quan đến hoa hoặc không phù hợp">Ảnh không phù hợp / không liên quan</option>
            <option value="Đánh giá có tính chất spam, quảng cáo hoặc thông tin sai lệch">Spam / Quảng cáo</option>
            <option value="Nội dung để lộ thông tin riêng tư cá nhân">Lộ thông tin cá nhân</option>
          </select>

          <textarea id="rejectCustomReason" required rows="3" placeholder="Nhập lý do chi tiết từ chối..." class="w-full bg-stone-50 border border-stone-300 rounded-xl p-2.5 text-stone-800 focus:outline-none"></textarea>
        </div>

        <div class="pt-3 border-t border-stone-100 flex items-center justify-end space-x-2">
          <button type="button" onclick="closeRejectModal()" class="px-4 py-2 bg-stone-100 hover:bg-stone-200 text-stone-600 rounded-xl font-medium transition">
            Hủy
          </button>
          <button type="submit" id="rejectSubmitBtn" class="px-5 py-2 bg-rose-600 hover:bg-rose-700 text-white rounded-xl font-bold shadow transition">
            Xác Nhận Từ Chối
          </button>
        </div>
      </form>
    </div>
  </div>

  <!-- MODAL: REPLY REVIEW -->
  <div id="replyReviewModal" class="fixed inset-0 z-50 hidden flex items-center justify-center p-4">
    <div onclick="closeReplyModal()" class="fixed inset-0 bg-stone-900/50 backdrop-blur-sm"></div>
    <div class="relative bg-white rounded-3xl max-w-lg w-full p-6 shadow-2xl z-10 border border-stone-200">
      <div class="flex items-center justify-between pb-3 border-b border-stone-100 mb-4">
        <div>
          <h3 class="font-bold text-base text-stone-900 font-serif-title">Phản Hồi Chính Thức Từ Bloomora</h3>
          <p class="text-xs text-stone-400" id="replyModalCustomerName">Gửi lời cảm ơn hoặc hỗ trợ khách hàng</p>
        </div>
        <button onclick="closeReplyModal()" class="w-8 h-8 rounded-full hover:bg-stone-100 flex items-center justify-center text-stone-400">
          <i class="ph ph-x"></i>
        </button>
      </div>

      <form onsubmit="handleReplySubmit(event)" class="space-y-4 text-xs">
        <input type="hidden" id="replyReviewId" />

        <div class="p-3 bg-stone-50 rounded-xl border border-stone-100 text-stone-700">
          <span class="block text-[11px] text-stone-400 font-semibold mb-1">Nhận xét của khách:</span>
          <p id="replyModalReviewText" class="italic text-xs"></p>
        </div>

        <div>
          <label class="block font-semibold text-stone-700 mb-1">Nội dung phản hồi công khai của Shop:</label>
          <textarea id="replyContentInput" required rows="4" 
                    placeholder="Dạ Bloomora chân thành cảm ơn quý khách đã tin tưởng và ủng hộ..."
                    class="w-full bg-stone-50 border border-stone-300 rounded-xl p-3 text-stone-800 focus:ring-2 focus:ring-rose-500 focus:outline-none"></textarea>
          <span class="text-[11px] text-stone-400 mt-1 block">Phản hồi này sẽ được hiển thị công khai ngay dưới đánh giá của khách trên trang sản phẩm.</span>
        </div>

        <div class="pt-3 border-t border-stone-100 flex items-center justify-end space-x-2">
          <button type="button" onclick="closeReplyModal()" class="px-4 py-2 bg-stone-100 hover:bg-stone-200 text-stone-600 rounded-xl font-medium transition">
            Hủy
          </button>
          <button type="submit" id="replySubmitBtn" class="px-5 py-2 bg-rose-600 hover:bg-rose-700 text-white rounded-xl font-bold shadow transition flex items-center space-x-1.5">
            <i class="ph ph-paper-plane-right-bold"></i>
            <span>Đăng Phản Hồi</span>
          </button>
        </div>
      </form>
    </div>
  </div>

  <!-- MODAL: UPLOAD NHIỀU ẢNH VÀO THƯ MỤC SẢN PHẨM -->
  <div id="bulkImageUploadModal" class="fixed inset-0 z-[65] hidden flex items-center justify-center p-4 bg-black/50 backdrop-blur-sm">
    <div class="bg-white rounded-3xl max-w-xl w-full max-h-[90vh] overflow-y-auto shadow-2xl border border-stone-100 p-6">
      <div class="flex items-center justify-between pb-3 border-b border-stone-100 mb-4">
        <h3 class="font-serif-title text-lg font-bold text-stone-900">Tải Lên Nhiều Ảnh Sản Phẩm</h3>
        <button type="button" onclick="closeBulkImageUploadModal()" class="w-8 h-8 rounded-full hover:bg-stone-100 flex items-center justify-center text-stone-500">
          <i class="ph ph-x"></i>
        </button>
      </div>
      <form onsubmit="handleBulkImageUploadSubmit(event)" class="space-y-4 text-xs">
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
          <div>
            <label class="block font-semibold text-stone-700 mb-1">Sản phẩm <span class="text-rose-600">*</span></label>
            <select id="bulkImgProdSelect" required class="w-full bg-stone-50 border border-stone-200 rounded-xl px-3 py-2 text-stone-800"></select>
          </div>
          <div>
            <label class="block font-semibold text-stone-700 mb-1">Loại ảnh</label>
            <select id="bulkImgTypeSelect" class="w-full bg-stone-50 border border-stone-200 rounded-xl px-3 py-2 text-stone-800">
              <option value="detail">Ảnh chi tiết (4:5 WebP)</option>
              <option value="main">Ảnh đại diện chính (1:1 WebP + Thumbnail)</option>
            </select>
          </div>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
          <div>
            <label class="block font-semibold text-stone-700 mb-1">Nguồn ảnh</label>
            <select id="bulkImgPlatform" class="w-full bg-stone-50 border border-stone-200 rounded-xl px-3 py-2 text-stone-800">
              <option value="local_upload">Chụp thực tế / Tải lên nội bộ</option>
              <option value="unsplash">Unsplash</option>
              <option value="pexels">Pexels</option>
              <option value="pixabay">Pixabay</option>
              <option value="ai_generated">AI Generated (ghi rõ nguồn AI)</option>
              <option value="unknown">Khác</option>
            </select>
          </div>
          <div>
            <label class="block font-semibold text-stone-700 mb-1">Tác giả / Studio</label>
            <input type="text" id="bulkImgAuthor" placeholder="VD: Bloomora Studio / Tên tác giả" class="w-full bg-stone-50 border border-stone-200 rounded-xl px-3 py-2 text-stone-800" />
          </div>
        </div>
        <div>
          <label class="block font-semibold text-stone-700 mb-1">URL nguồn (nếu lấy từ Pexels/Unsplash/Pixabay)</label>
          <input type="url" id="bulkImgSourceUrl" placeholder="https://..." class="w-full bg-stone-50 border border-stone-200 rounded-xl px-3 py-2 text-stone-800" />
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 items-center">
          <div>
            <label class="block font-semibold text-stone-700 mb-1">Thông tin giấy phép</label>
            <input type="text" id="bulkImgLicenseInfo" placeholder="VD: Pexels Free Commercial License" class="w-full bg-stone-50 border border-stone-200 rounded-xl px-3 py-2 text-stone-800" />
          </div>
          <label class="flex items-center space-x-2 pt-4 cursor-pointer">
            <input type="checkbox" id="bulkImgLicenseVerified" class="rounded text-rose-600 focus:ring-rose-500" />
            <span class="font-semibold text-stone-700">Đã xác minh quyền sử dụng thương mại</span>
          </label>
        </div>
        <div>
          <label class="block font-semibold text-stone-700 mb-1">Chọn nhiều tệp ảnh (tối đa 10 ảnh/lần) <span class="text-rose-600">*</span></label>
          <input type="file" id="bulkImgFilesInput" multiple accept="image/*" required onchange="previewBulkSelectedImages(this.files)" class="w-full bg-stone-50 border border-stone-200 rounded-xl px-3 py-2 text-stone-700" />
          <div id="bulkImgPreviewWrap" class="grid grid-cols-4 gap-2 mt-2"></div>
        </div>
        <div class="pt-3 border-t border-stone-100 flex justify-end space-x-2">
          <button type="button" onclick="closeBulkImageUploadModal()" class="px-4 py-2 bg-stone-100 hover:bg-stone-200 text-stone-700 rounded-xl font-semibold">Hủy</button>
          <button type="submit" id="bulkImgSubmitBtn" class="px-5 py-2 bg-rose-600 hover:bg-rose-700 text-white rounded-xl font-bold shadow">Tải Lên &amp; Chuẩn Hóa</button>
        </div>
      </form>
    </div>
  </div>

  <!-- MODAL: CHỈNH SỬA NGUỒN, GIẤY PHÉP & THAY THẾ ẢNH -->
  <div id="editImageMetaModal" class="fixed inset-0 z-[65] hidden flex items-center justify-center p-4 bg-black/50 backdrop-blur-sm">
    <div class="bg-white rounded-3xl max-w-lg w-full max-h-[90vh] overflow-y-auto shadow-2xl border border-stone-100 p-6">
      <div class="flex items-center justify-between pb-3 border-b border-stone-100 mb-4">
        <h3 class="font-serif-title text-lg font-bold text-stone-900">Chi Tiết &amp; Bản Quyền Hình Ảnh</h3>
        <button type="button" onclick="closeEditImageMetaModal()" class="w-8 h-8 rounded-full hover:bg-stone-100 flex items-center justify-center text-stone-500">
          <i class="ph ph-x"></i>
        </button>
      </div>
      <form onsubmit="handleEditImageMetaSubmit(event)" class="space-y-3 text-xs">
        <input type="hidden" id="editImgId" />
        <div class="flex items-center gap-3 p-3 bg-stone-50 rounded-2xl border border-stone-200">
          <img id="editImgPreview" src="" alt="" class="w-16 h-16 rounded-xl object-cover border border-stone-200 bg-white" />
          <div class="min-w-0 flex-1">
            <div id="editImgPathText" class="font-mono text-[11px] text-stone-700 truncate"></div>
            <div id="editImgSpecsText" class="text-[11px] text-stone-400 mt-0.5"></div>
          </div>
        </div>
        <div class="grid grid-cols-2 gap-3">
          <div>
            <label class="block font-semibold text-stone-700 mb-1">Loại ảnh</label>
            <select id="editImgType" class="w-full bg-stone-50 border border-stone-200 rounded-xl px-3 py-2">
              <option value="main">Ảnh đại diện (main)</option>
              <option value="detail">Ảnh chi tiết (detail)</option>
            </select>
          </div>
          <div>
            <label class="block font-semibold text-stone-700 mb-1">Thứ tự hiển thị</label>
            <input type="number" id="editImgSortOrder" min="1" class="w-full bg-stone-50 border border-stone-200 rounded-xl px-3 py-2" />
          </div>
        </div>
        <div>
          <label class="block font-semibold text-stone-700 mb-1">Mô tả Alt Text (SEO)</label>
          <input type="text" id="editImgAlt" class="w-full bg-stone-50 border border-stone-200 rounded-xl px-3 py-2" />
        </div>
        <div class="grid grid-cols-2 gap-3">
          <div>
            <label class="block font-semibold text-stone-700 mb-1">Nền tảng nguồn</label>
            <select id="editImgPlatform" class="w-full bg-stone-50 border border-stone-200 rounded-xl px-3 py-2">
              <option value="local_upload">Nội bộ / Tự chụp</option>
              <option value="unsplash">Unsplash</option>
              <option value="pexels">Pexels</option>
              <option value="pixabay">Pixabay</option>
              <option value="ai_generated">AI Generated</option>
              <option value="unknown">Khác</option>
            </select>
          </div>
          <div>
            <label class="block font-semibold text-stone-700 mb-1">Tác giả</label>
            <input type="text" id="editImgAuthor" class="w-full bg-stone-50 border border-stone-200 rounded-xl px-3 py-2" />
          </div>
        </div>
        <div>
          <label class="block font-semibold text-stone-700 mb-1">URL nguồn ảnh</label>
          <input type="text" id="editImgSourceUrl" class="w-full bg-stone-50 border border-stone-200 rounded-xl px-3 py-2" />
        </div>
        <div>
          <label class="block font-semibold text-stone-700 mb-1">Thông tin giấy phép</label>
          <input type="text" id="editImgLicenseInfo" class="w-full bg-stone-50 border border-stone-200 rounded-xl px-3 py-2" />
        </div>
        <div class="flex items-center justify-between pt-1">
          <label class="flex items-center space-x-2 cursor-pointer">
            <input type="checkbox" id="editImgLicenseVerified" class="rounded text-rose-600 focus:ring-rose-500" />
            <span class="font-semibold text-stone-700">Đã xác minh giấy phép</span>
          </label>
          <label class="flex items-center space-x-2 cursor-pointer">
            <input type="checkbox" id="editImgIsPrimary" class="rounded text-rose-600 focus:ring-rose-500" />
            <span class="font-semibold text-rose-700">Đặt làm ảnh đại diện</span>
          </label>
        </div>
        <div class="p-3 bg-amber-50/70 rounded-xl border border-amber-200/60">
          <label class="block font-semibold text-amber-900 mb-1">Thay thế bằng tệp ảnh mới (tùy chọn):</label>
          <input type="file" id="editImgReplaceFile" accept="image/*" class="w-full text-[11px] text-stone-700" />
        </div>
        <div class="pt-3 border-t border-stone-100 flex justify-end space-x-2">
          <button type="button" onclick="closeEditImageMetaModal()" class="px-4 py-2 bg-stone-100 hover:bg-stone-200 text-stone-700 rounded-xl font-semibold">Hủy</button>
          <button type="submit" class="px-5 py-2 bg-rose-600 hover:bg-rose-700 text-white rounded-xl font-bold shadow">Lưu Thay Đổi</button>
        </div>
      </form>
    </div>
  </div>

  <!-- MODAL: CHI TIẾT GIAO DỊCH THANH TOÁN, WEBHOOK & HOÀN TIỀN -->
  <div id="paymentDetailModal" class="fixed inset-0 z-50 hidden flex items-center justify-center p-4">
    <div onclick="closePaymentDetailModal()" class="fixed inset-0 bg-stone-900/60 backdrop-blur-sm"></div>
    <div class="relative z-10 w-full max-w-3xl bg-white rounded-3xl p-6 shadow-2xl border border-stone-100 max-h-[90vh] overflow-y-auto">
      <div class="flex items-center justify-between border-b border-stone-100 pb-3 mb-4">
        <div>
          <span class="text-[10px] font-bold uppercase tracking-wider text-stone-400 block">Hồ sơ giao dịch & đối soát</span>
          <h3 id="payDetailTitle" class="text-lg font-bold text-stone-900 font-serif-title">Chi Tiết Thanh Toán</h3>
        </div>
        <button type="button" onclick="closePaymentDetailModal()" class="w-8 h-8 rounded-full hover:bg-stone-100 flex items-center justify-center text-stone-400">
          <i class="ph ph-x text-lg"></i>
        </button>
      </div>
      <div id="payDetailBody" class="space-y-4 text-xs text-stone-700">
        Đang tải dữ liệu...
      </div>
    </div>
  </div>

  <!-- MODAL: THAO TÁC ĐỐI SOÁT / XÁC NHẬN COD / HOÀN TIỀN -->
  <div id="paymentActionModal" class="fixed inset-0 z-[55] hidden flex items-center justify-center p-4">
    <div onclick="closePaymentActionModal()" class="fixed inset-0 bg-stone-900/60 backdrop-blur-sm"></div>
    <div class="relative z-10 w-full max-w-md bg-white rounded-3xl p-6 shadow-2xl border border-stone-100">
      <div class="flex items-center justify-between border-b border-stone-100 pb-3 mb-4">
        <div>
          <h3 id="payActionTitle" class="text-base font-bold text-stone-900 font-serif-title">Thao Tác Giao Dịch</h3>
          <p id="payActionSubtitle" class="text-[11px] text-stone-500 mt-0.5"></p>
        </div>
        <button type="button" onclick="closePaymentActionModal()" class="w-8 h-8 rounded-full hover:bg-stone-100 flex items-center justify-center text-stone-400">
          <i class="ph ph-x text-lg"></i>
        </button>
      </div>
      <form onsubmit="submitPaymentActionModal(event)" class="space-y-3 text-xs">
        <input type="hidden" id="payActionType" />
        <input type="hidden" id="payActionOrderId" />
        <input type="hidden" id="payActionPaymentId" />

        <div id="payActionBankRefGroup" class="hidden">
          <label class="block font-semibold text-stone-700 mb-1">Mã GD / Mã Tham Chiếu Sao Kê Ngân Hàng (*):</label>
          <input type="text" id="payActionBankRef" placeholder="VD: FT25113000123456" class="w-full bg-stone-50 border border-stone-300 rounded-xl px-3 py-2 font-mono text-stone-800 focus:outline-none focus:ring-1 focus:ring-rose-500" />
          <span class="text-[10px] text-amber-700 mt-1 block">Bắt buộc đối chiếu khớp sao kê thực tế mới được phép xác nhận thủ công.</span>
        </div>

        <div id="payActionAmountGroup" class="hidden">
          <label class="block font-semibold text-stone-700 mb-1">Số Tiền Hoàn Trả (VNĐ):</label>
          <input type="number" id="payActionAmount" min="1000" step="1000" class="w-full bg-stone-50 border border-stone-300 rounded-xl px-3 py-2 font-mono font-bold text-rose-700 focus:outline-none focus:ring-1 focus:ring-rose-500" />
          <span id="payActionMaxRefundHint" class="text-[10px] text-stone-500 mt-1 block"></span>
        </div>

        <div>
          <label class="block font-semibold text-stone-700 mb-1">Ghi Chú / Lý Do Nghiệp Vụ:</label>
          <textarea id="payActionNote" rows="2" placeholder="Nhập lý do chi tiết phục vụ kiểm toán..." class="w-full bg-stone-50 border border-stone-300 rounded-xl px-3 py-2 text-stone-800 focus:outline-none focus:ring-1 focus:ring-rose-500"></textarea>
        </div>

        <div class="pt-3 border-t border-stone-100 flex justify-end space-x-2">
          <button type="button" onclick="closePaymentActionModal()" class="px-4 py-2 bg-stone-100 hover:bg-stone-200 text-stone-700 rounded-xl font-semibold">Đóng</button>
          <button type="submit" id="payActionSubmitBtn" class="px-5 py-2 bg-rose-600 hover:bg-rose-700 text-white rounded-xl font-bold shadow">Xác Nhận</button>
        </div>
      </form>
    </div>
  </div>

  <!-- MODAL: THÊM / SỬA KHÁCH HÀNG -->
  <div id="customerCrudModal" class="fixed inset-0 z-50 hidden flex items-center justify-center p-4">
    <div onclick="closeCustomerModal()" class="fixed inset-0 bg-stone-900/60 backdrop-blur-sm"></div>
    <div class="relative bg-white rounded-3xl max-w-md w-full shadow-2xl z-10 border border-stone-200 overflow-hidden">
      <div class="px-6 py-4 border-b border-stone-100 flex items-center justify-between bg-stone-50">
        <h3 id="customerModalTitle" class="text-base font-bold text-stone-900 font-serif-title">Thêm Khách Hàng Mới</h3>
        <button type="button" onclick="closeCustomerModal()" class="p-1.5 text-stone-400 hover:text-stone-700 rounded-lg"><i class="ph ph-x text-lg"></i></button>
      </div>
      <form onsubmit="handleSaveCustomer(event)" class="p-6 space-y-3 text-xs">
        <input type="hidden" id="custIdInput" value="">
        <div>
          <label class="block font-semibold text-stone-700 mb-1">Họ Và Tên <span class="text-rose-500">*</span></label>
          <input type="text" id="custNameInput" required class="w-full bg-stone-50 border border-stone-200 rounded-xl px-3 py-2 focus:outline-none focus:ring-1 focus:ring-rose-500">
        </div>
        <div>
          <label class="block font-semibold text-stone-700 mb-1">Email <span class="text-rose-500">*</span></label>
          <input type="email" id="custEmailInput" required class="w-full bg-stone-50 border border-stone-200 rounded-xl px-3 py-2 focus:outline-none focus:ring-1 focus:ring-rose-500">
        </div>
        <div class="grid grid-cols-2 gap-3">
          <div>
            <label class="block font-semibold text-stone-700 mb-1">Số Điện Thoại</label>
            <input type="text" id="custPhoneInput" class="w-full bg-stone-50 border border-stone-200 rounded-xl px-3 py-2 focus:outline-none focus:ring-1 focus:ring-rose-500">
          </div>
          <div>
            <label class="block font-semibold text-stone-700 mb-1">Trạng Thái</label>
            <select id="custStatusInput" class="w-full bg-stone-50 border border-stone-200 rounded-xl px-3 py-2 focus:outline-none">
              <option value="active">Hoạt động</option>
              <option value="inactive">Tạm ngưng</option>
              <option value="banned">Bị khóa</option>
            </select>
          </div>
        </div>
        <div>
          <label class="block font-semibold text-stone-700 mb-1">Mật Khẩu <span class="text-stone-400 font-normal">(để trống nếu giữ nguyên / tạo ngẫu nhiên)</span></label>
          <input type="password" id="custPasswordInput" placeholder="Ít nhất 6 ký tự nếu đặt mới..." class="w-full bg-stone-50 border border-stone-200 rounded-xl px-3 py-2 focus:outline-none focus:ring-1 focus:ring-rose-500">
        </div>
        <div class="pt-3 border-t border-stone-100 flex justify-end space-x-2">
          <button type="button" onclick="closeCustomerModal()" class="px-4 py-2 bg-stone-100 hover:bg-stone-200 text-stone-700 rounded-xl font-semibold">Đóng</button>
          <button type="submit" class="px-5 py-2 bg-rose-600 hover:bg-rose-700 text-white rounded-xl font-bold shadow">Lưu Khách Hàng</button>
        </div>
      </form>
    </div>
  </div>

  <!-- MODAL: THÊM / SỬA ĐÁNH GIÁ -->
  <div id="reviewCrudModal" class="fixed inset-0 z-50 hidden flex items-center justify-center p-4">
    <div onclick="closeReviewCrudModal()" class="fixed inset-0 bg-stone-900/60 backdrop-blur-sm"></div>
    <div class="relative bg-white rounded-3xl max-w-md w-full shadow-2xl z-10 border border-stone-200 overflow-hidden">
      <div class="px-6 py-4 border-b border-stone-100 flex items-center justify-between bg-stone-50">
        <h3 id="reviewCrudModalTitle" class="text-base font-bold text-stone-900 font-serif-title">Thêm Đánh Giá Mới</h3>
        <button type="button" onclick="closeReviewCrudModal()" class="p-1.5 text-stone-400 hover:text-stone-700 rounded-lg"><i class="ph ph-x text-lg"></i></button>
      </div>
      <form onsubmit="handleSaveReviewCrud(event)" class="p-6 space-y-3 text-xs">
        <input type="hidden" id="revCrudIdInput" value="">
        <div id="revCrudProductRow">
          <label class="block font-semibold text-stone-700 mb-1">ID Sản Phẩm <span class="text-rose-500">*</span></label>
          <input type="number" id="revCrudProductIdInput" min="1" placeholder="Ví dụ: 1" class="w-full bg-stone-50 border border-stone-200 rounded-xl px-3 py-2 focus:outline-none focus:ring-1 focus:ring-rose-500">
        </div>
        <div class="grid grid-cols-2 gap-3">
          <div>
            <label class="block font-semibold text-stone-700 mb-1">Tên Khách Hàng <span class="text-rose-500">*</span></label>
            <input type="text" id="revCrudNameInput" required class="w-full bg-stone-50 border border-stone-200 rounded-xl px-3 py-2 focus:outline-none focus:ring-1 focus:ring-rose-500">
          </div>
          <div>
            <label class="block font-semibold text-stone-700 mb-1">Số Sao (1 - 5)</label>
            <select id="revCrudRatingInput" class="w-full bg-stone-50 border border-stone-200 rounded-xl px-3 py-2 focus:outline-none">
              <option value="5">5 Sao</option>
              <option value="4">4 Sao</option>
              <option value="3">3 Sao</option>
              <option value="2">2 Sao</option>
              <option value="1">1 Sao</option>
            </select>
          </div>
        </div>
        <div>
          <label class="block font-semibold text-stone-700 mb-1">Nội Dung Nhận Xét <span class="text-rose-500">*</span></label>
          <textarea id="revCrudCommentInput" rows="3" required class="w-full bg-stone-50 border border-stone-200 rounded-xl px-3 py-2 focus:outline-none focus:ring-1 focus:ring-rose-500"></textarea>
        </div>
        <div>
          <label class="block font-semibold text-stone-700 mb-1">Trạng Thái Kiểm Duyệt</label>
          <select id="revCrudStatusInput" class="w-full bg-stone-50 border border-stone-200 rounded-xl px-3 py-2 focus:outline-none">
            <option value="approved">Đã duyệt (Approved)</option>
            <option value="pending">Chờ duyệt (Pending)</option>
            <option value="hidden">Tạm ẩn (Hidden)</option>
            <option value="rejected">Từ chối (Rejected)</option>
          </select>
        </div>
        <div class="pt-3 border-t border-stone-100 flex justify-end space-x-2">
          <button type="button" onclick="closeReviewCrudModal()" class="px-4 py-2 bg-stone-100 hover:bg-stone-200 text-stone-700 rounded-xl font-semibold">Đóng</button>
          <button type="submit" class="px-5 py-2 bg-rose-600 hover:bg-rose-700 text-white rounded-xl font-bold shadow">Lưu Đánh Giá</button>
        </div>
      </form>
    </div>
  </div>

  <!-- MODAL: TẠO ĐƠN HÀNG MỚI (ADMIN) -->
  <div id="createOrderModal" class="fixed inset-0 z-50 hidden flex items-center justify-center p-4">
    <div onclick="closeCreateOrderModal()" class="fixed inset-0 bg-stone-900/60 backdrop-blur-sm"></div>
    <div class="relative bg-white rounded-3xl max-w-lg w-full max-h-[90vh] overflow-y-auto shadow-2xl z-10 border border-stone-200">
      <div class="px-6 py-4 border-b border-stone-100 flex items-center justify-between bg-stone-50">
        <h3 class="text-base font-bold text-stone-900 font-serif-title">Tạo Đơn Hàng Mới (Tại Quầy / Đặt Hộ)</h3>
        <button type="button" onclick="closeCreateOrderModal()" class="p-1.5 text-stone-400 hover:text-stone-700 rounded-lg"><i class="ph ph-x text-lg"></i></button>
      </div>
      <form onsubmit="handleCreateOrderSubmit(event)" class="p-6 space-y-3 text-xs">
        <div class="grid grid-cols-3 gap-3">
          <div class="col-span-2">
            <label class="block font-semibold text-stone-700 mb-1">Sản Phẩm Hoa <span class="text-rose-500">*</span></label>
            <select id="createOrderProductId" required class="w-full bg-stone-50 border border-stone-200 rounded-xl px-3 py-2 focus:outline-none"></select>
          </div>
          <div>
            <label class="block font-semibold text-stone-700 mb-1">Số Lượng <span class="text-rose-500">*</span></label>
            <input type="number" id="createOrderQty" min="1" value="1" required class="w-full bg-stone-50 border border-stone-200 rounded-xl px-3 py-2 focus:outline-none">
          </div>
        </div>
        <div class="grid grid-cols-2 gap-3">
          <div>
            <label class="block font-semibold text-stone-700 mb-1">Tên Người Nhận <span class="text-rose-500">*</span></label>
            <input type="text" id="createOrderReceiverName" required class="w-full bg-stone-50 border border-stone-200 rounded-xl px-3 py-2 focus:outline-none">
          </div>
          <div>
            <label class="block font-semibold text-stone-700 mb-1">SĐT Người Nhận <span class="text-rose-500">*</span></label>
            <input type="text" id="createOrderReceiverPhone" required class="w-full bg-stone-50 border border-stone-200 rounded-xl px-3 py-2 focus:outline-none">
          </div>
        </div>
        <div>
          <label class="block font-semibold text-stone-700 mb-1">Địa Chỉ Giao Hoa <span class="text-rose-500">*</span></label>
          <input type="text" id="createOrderAddress" required class="w-full bg-stone-50 border border-stone-200 rounded-xl px-3 py-2 focus:outline-none">
        </div>
        <div class="grid grid-cols-3 gap-3">
          <div>
            <label class="block font-semibold text-stone-700 mb-1">Ngày Giao</label>
            <input type="date" id="createOrderDate" required class="w-full bg-stone-50 border border-stone-200 rounded-xl px-3 py-2 focus:outline-none">
          </div>
          <div>
            <label class="block font-semibold text-stone-700 mb-1">Khung Giờ</label>
            <select id="createOrderSlot" class="w-full bg-stone-50 border border-stone-200 rounded-xl px-3 py-2 focus:outline-none">
              <option value="09:00 - 11:00">09:00 - 11:00</option>
              <option value="11:00 - 14:00">11:00 - 14:00</option>
              <option value="14:00 - 17:00">14:00 - 17:00</option>
              <option value="17:00 - 20:00">17:00 - 20:00</option>
            </select>
          </div>
          <div>
            <label class="block font-semibold text-stone-700 mb-1">Thanh Toán</label>
            <select id="createOrderPayment" class="w-full bg-stone-50 border border-stone-200 rounded-xl px-3 py-2 focus:outline-none">
              <option value="cod">COD (Tiền mặt)</option>
              <option value="vietqr">SePay / VietQR</option>
            </select>
          </div>
        </div>
        <div>
          <label class="block font-semibold text-stone-700 mb-1">Lời Chúc Thiệp / Băng Rôn</label>
          <input type="text" id="createOrderRibbon" placeholder="Chúc mừng / Tặng yêu thương..." class="w-full bg-stone-50 border border-stone-200 rounded-xl px-3 py-2 focus:outline-none">
        </div>
        <div>
          <label class="block font-semibold text-stone-700 mb-1">Ghi Chú Đơn Hàng</label>
          <textarea id="createOrderNotes" rows="2" class="w-full bg-stone-50 border border-stone-200 rounded-xl px-3 py-2 focus:outline-none"></textarea>
        </div>
        <div class="pt-3 border-t border-stone-100 flex justify-end space-x-2">
          <button type="button" onclick="closeCreateOrderModal()" class="px-4 py-2 bg-stone-100 hover:bg-stone-200 text-stone-700 rounded-xl font-semibold">Đóng</button>
          <button type="submit" class="px-5 py-2 bg-rose-600 hover:bg-rose-700 text-white rounded-xl font-bold shadow">Tạo Đơn Hàng</button>
        </div>
      </form>
    </div>
  </div>

  <!-- MODAL: SỬA THÔNG TIN ĐƠN HÀNG -->
  <div id="editOrderInfoModal" class="fixed inset-0 z-50 hidden flex items-center justify-center p-4">
    <div onclick="closeEditOrderInfoModal()" class="fixed inset-0 bg-stone-900/60 backdrop-blur-sm"></div>
    <div class="relative bg-white rounded-3xl max-w-lg w-full max-h-[90vh] overflow-y-auto shadow-2xl z-10 border border-stone-200">
      <div class="px-6 py-4 border-b border-stone-100 flex items-center justify-between bg-stone-50">
        <h3 id="editOrderInfoTitle" class="text-base font-bold text-stone-900 font-serif-title">Sửa Thông Tin Đơn Hàng</h3>
        <button type="button" onclick="closeEditOrderInfoModal()" class="p-1.5 text-stone-400 hover:text-stone-700 rounded-lg"><i class="ph ph-x text-lg"></i></button>
      </div>
      <form onsubmit="handleEditOrderInfoSubmit(event)" class="p-6 space-y-3 text-xs">
        <input type="hidden" id="editOrdIdInput" value="">
        <div class="grid grid-cols-2 gap-3">
          <div>
            <label class="block font-semibold text-stone-700 mb-1">Tên Người Nhận <span class="text-rose-500">*</span></label>
            <input type="text" id="editOrdReceiverName" required class="w-full bg-stone-50 border border-stone-200 rounded-xl px-3 py-2 focus:outline-none">
          </div>
          <div>
            <label class="block font-semibold text-stone-700 mb-1">SĐT Người Nhận <span class="text-rose-500">*</span></label>
            <input type="text" id="editOrdReceiverPhone" required class="w-full bg-stone-50 border border-stone-200 rounded-xl px-3 py-2 focus:outline-none">
          </div>
        </div>
        <div>
          <label class="block font-semibold text-stone-700 mb-1">Địa Chỉ Giao Hoa <span class="text-rose-500">*</span></label>
          <input type="text" id="editOrdAddress" required class="w-full bg-stone-50 border border-stone-200 rounded-xl px-3 py-2 focus:outline-none">
        </div>
        <div class="grid grid-cols-2 gap-3">
          <div>
            <label class="block font-semibold text-stone-700 mb-1">Ngày Giao</label>
            <input type="date" id="editOrdDate" class="w-full bg-stone-50 border border-stone-200 rounded-xl px-3 py-2 focus:outline-none">
          </div>
          <div>
            <label class="block font-semibold text-stone-700 mb-1">Khung Giờ</label>
            <input type="text" id="editOrdSlot" class="w-full bg-stone-50 border border-stone-200 rounded-xl px-3 py-2 focus:outline-none">
          </div>
        </div>
        <div>
          <label class="block font-semibold text-stone-700 mb-1">Nội Dung Băng Rôn</label>
          <input type="text" id="editOrdRibbon" class="w-full bg-stone-50 border border-stone-200 rounded-xl px-3 py-2 focus:outline-none">
        </div>
        <div>
          <label class="block font-semibold text-stone-700 mb-1">Lời Chúc Thiệp</label>
          <textarea id="editOrdCard" rows="2" class="w-full bg-stone-50 border border-stone-200 rounded-xl px-3 py-2 focus:outline-none"></textarea>
        </div>
        <div>
          <label class="block font-semibold text-stone-700 mb-1">Ghi Chú</label>
          <textarea id="editOrdNotes" rows="2" class="w-full bg-stone-50 border border-stone-200 rounded-xl px-3 py-2 focus:outline-none"></textarea>
        </div>
        <div class="pt-3 border-t border-stone-100 flex justify-end space-x-2">
          <button type="button" onclick="closeEditOrderInfoModal()" class="px-4 py-2 bg-stone-100 hover:bg-stone-200 text-stone-700 rounded-xl font-semibold">Đóng</button>
          <button type="submit" class="px-5 py-2 bg-rose-600 hover:bg-rose-700 text-white rounded-xl font-bold shadow">Lưu Thay Đổi</button>
        </div>
      </form>
    </div>
  </div>

  <!-- MODAL: XÁC NHẬN XÓA ĐƠN HÀNG (BẮT BUỘC NHẬP LÝ DO) -->
  <div id="deleteOrderModal" class="fixed inset-0 z-50 hidden flex items-center justify-center p-4">
    <div onclick="closeDeleteOrderModal()" class="fixed inset-0 bg-stone-900/60 backdrop-blur-sm"></div>
    <div class="relative bg-white rounded-3xl max-w-md w-full shadow-2xl z-10 border border-rose-200 overflow-hidden">
      <div class="px-6 py-4 border-b border-rose-100 flex items-center justify-between bg-rose-50">
        <div class="flex items-center space-x-2 text-rose-700">
          <i class="ph ph-warning-circle text-xl"></i>
          <h3 class="text-base font-bold font-serif-title">Xác Nhận Xóa Đơn Hàng</h3>
        </div>
        <button type="button" onclick="closeDeleteOrderModal()" class="p-1.5 text-stone-400 hover:text-stone-700 rounded-lg"><i class="ph ph-x text-lg"></i></button>
      </div>
      <form onsubmit="handleDeleteOrderSubmit(event)" class="p-6 space-y-3 text-xs">
        <input type="hidden" id="delOrdIdInput" value="">
        <input type="hidden" id="delOrdCodeInput" value="">
        <div class="p-3 rounded-xl bg-amber-50 border border-amber-200 text-amber-900 leading-relaxed">
          Bạn đang yêu cầu xóa vĩnh viễn đơn hàng <strong id="delOrdCodeDisplay" class="font-mono text-rose-700">#--</strong>. Thao tác này sẽ hoàn tồn kho (nếu đơn chưa hủy) và được lưu vào nhật ký quản trị.
        </div>
        <div>
          <label class="block font-semibold text-stone-700 mb-1">Chọn nhanh lý do xóa</label>
          <select onchange="if(this.value) document.getElementById('delOrdReasonInput').value = this.value;" class="w-full bg-stone-50 border border-stone-200 rounded-xl px-3 py-2 focus:outline-none">
            <option value="">-- Hoặc tự nhập lý do bên dưới --</option>
            <option value="Khách yêu cầu hủy và xóa đơn đặt nhầm">Khách yêu cầu hủy và xóa đơn đặt nhầm</option>
            <option value="Đơn hàng trùng lặp hệ thống">Đơn hàng trùng lặp hệ thống</option>
            <option value="Đơn kiểm thử / spam không hợp lệ">Đơn kiểm thử / spam không hợp lệ</option>
            <option value="Không liên lạc được với người đặt">Không liên lạc được với người đặt</option>
          </select>
        </div>
        <div>
          <label class="block font-semibold text-stone-700 mb-1">Lý do xóa đơn hàng <span class="text-rose-500">*</span></label>
          <textarea id="delOrdReasonInput" rows="3" required minlength="3" placeholder="Nhập rõ lý do xóa đơn hàng (bắt buộc)..." class="w-full bg-stone-50 border border-stone-200 rounded-xl px-3 py-2 focus:outline-none focus:ring-1 focus:ring-rose-500"></textarea>
        </div>
        <div class="pt-3 border-t border-stone-100 flex justify-end space-x-2">
          <button type="button" onclick="closeDeleteOrderModal()" class="px-4 py-2 bg-stone-100 hover:bg-stone-200 text-stone-700 rounded-xl font-semibold">Hủy Bỏ</button>
          <button type="submit" id="delOrdSubmitBtn" class="px-5 py-2 bg-rose-600 hover:bg-rose-700 text-white rounded-xl font-bold shadow">Xác Nhận Xóa Đơn</button>
        </div>
      </form>
    </div>
  </div>

  <!-- MODAL: THÊM / SỬA BÀI VIẾT TIN TỨC HOA -->
  <div id="newsPostModal" class="fixed inset-0 z-50 hidden flex items-center justify-center p-4">
    <div onclick="closeNewsPostModal()" class="fixed inset-0 bg-stone-900/60 backdrop-blur-sm"></div>
    <div class="relative bg-white rounded-3xl max-w-2xl w-full max-h-[92vh] overflow-y-auto shadow-2xl z-10 border border-stone-200">
      <div class="px-6 py-4 border-b border-stone-100 flex items-center justify-between bg-stone-50">
        <h3 id="newsPostModalTitle" class="text-base font-bold text-stone-900 font-serif-title">Thêm Bài Viết Mới</h3>
        <button type="button" onclick="closeNewsPostModal()" class="p-1.5 text-stone-400 hover:text-stone-700 rounded-lg"><i class="ph ph-x text-lg"></i></button>
      </div>
      <form onsubmit="handleSaveNewsPost(event)" class="p-6 space-y-3.5 text-xs">
        <input type="hidden" id="newsPostIdInput" value="">
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
          <div>
            <label class="block font-semibold text-stone-700 mb-1">Tiêu Đề Bài Viết <span class="text-rose-500">*</span></label>
            <input type="text" id="newsPostTitleInput" required class="w-full bg-stone-50 border border-stone-200 rounded-xl px-3 py-2 focus:outline-none focus:ring-1 focus:ring-rose-500">
          </div>
          <div>
            <label class="block font-semibold text-stone-700 mb-1">Danh Mục <span class="text-rose-500">*</span></label>
            <select id="newsPostCategoryInput" required class="w-full bg-stone-50 border border-stone-200 rounded-xl px-3 py-2 focus:outline-none"></select>
          </div>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
          <div class="sm:col-span-2">
            <label class="block font-semibold text-stone-700 mb-1">Ảnh Đại Diện (URL hoặc Upload)</label>
            <div class="flex gap-2">
              <input type="text" id="newsPostThumbInput" placeholder="uploads/products/bouquets/PRD005/main.webp" class="flex-1 bg-stone-50 border border-stone-200 rounded-xl px-3 py-2 focus:outline-none">
              <label class="px-3 py-2 bg-stone-100 hover:bg-stone-200 text-stone-700 rounded-xl font-semibold cursor-pointer">
                Upload
                <input type="file" accept="image/*" class="hidden" onchange="uploadNewsThumbnail(this)">
              </label>
            </div>
          </div>
          <div>
            <label class="block font-semibold text-stone-700 mb-1">Trạng Thái</label>
            <select id="newsPostStatusInput" class="w-full bg-stone-50 border border-stone-200 rounded-xl px-3 py-2 focus:outline-none">
              <option value="published">Xuất bản (Published)</option>
              <option value="draft">Bản nháp (Draft)</option>
              <option value="hidden">Ẩn bài viết (Hidden)</option>
            </select>
          </div>
        </div>
        <div>
          <label class="block font-semibold text-stone-700 mb-1">Mô Tả Ngắn</label>
          <textarea id="newsPostExcerptInput" rows="2" class="w-full bg-stone-50 border border-stone-200 rounded-xl px-3 py-2 focus:outline-none"></textarea>
        </div>
        <div>
          <label class="block font-semibold text-stone-700 mb-1">Nội Dung Bài Viết (Hỗ trợ HTML &amp; &lt;img&gt;) <span class="text-rose-500">*</span></label>
          <textarea id="newsPostContentInput" rows="6" required class="w-full bg-stone-50 border border-stone-200 rounded-xl px-3 py-2 font-mono text-[11px] focus:outline-none"></textarea>
        </div>
        <label class="flex items-center space-x-2 cursor-pointer font-semibold text-stone-700">
          <input type="checkbox" id="newsPostFeaturedInput" class="rounded text-rose-600">
          <span>Đánh dấu bài viết Nổi Bật</span>
        </label>
        <div class="pt-3 border-t border-stone-100 flex justify-end space-x-2">
          <button type="button" onclick="closeNewsPostModal()" class="px-4 py-2 bg-stone-100 hover:bg-stone-200 text-stone-700 rounded-xl font-semibold">Đóng</button>
          <button type="submit" class="px-5 py-2 bg-rose-600 hover:bg-rose-700 text-white rounded-xl font-bold shadow">Lưu Bài Viết</button>
        </div>
      </form>
    </div>
  </div>

  <!-- MODAL: QUẢN LÝ DANH MỤC TIN TỨC -->
  <div id="newsCategoryModal" class="fixed inset-0 z-50 hidden flex items-center justify-center p-4">
    <div onclick="closeNewsCategoryModal()" class="fixed inset-0 bg-stone-900/60 backdrop-blur-sm"></div>
    <div class="relative bg-white rounded-3xl max-w-lg w-full max-h-[88vh] overflow-y-auto shadow-2xl z-10 border border-stone-200">
      <div class="px-6 py-4 border-b border-stone-100 flex items-center justify-between bg-stone-50">
        <h3 class="text-base font-bold text-stone-900 font-serif-title">Danh Mục Tin Tức Hoa</h3>
        <button type="button" onclick="closeNewsCategoryModal()" class="p-1.5 text-stone-400 hover:text-stone-700 rounded-lg"><i class="ph ph-x text-lg"></i></button>
      </div>
      <div class="p-6 space-y-4 text-xs">
        <form onsubmit="handleSaveNewsCategory(event)" class="flex gap-2">
          <input type="text" id="newNewsCatName" required placeholder="Tên danh mục mới..." class="flex-1 bg-stone-50 border border-stone-200 rounded-xl px-3 py-2 focus:outline-none">
          <button type="submit" class="px-4 py-2 bg-rose-600 hover:bg-rose-700 text-white rounded-xl font-bold">Thêm</button>
        </form>
        <div id="newsCategoriesListBox" class="space-y-2"></div>
      </div>
    </div>
  </div>

  <!-- MODAL: XEM TRƯỚC BÀI VIẾT AI -->
  <div id="newsAiPreviewModal" class="fixed inset-0 z-50 hidden flex items-center justify-center p-4">
    <div onclick="document.getElementById('newsAiPreviewModal').classList.add('hidden')" class="fixed inset-0 bg-stone-900/60 backdrop-blur-sm"></div>
    <div class="relative bg-white rounded-3xl max-w-2xl w-full max-h-[88vh] overflow-y-auto shadow-2xl z-10 border border-stone-200 p-6 space-y-3 text-xs">
      <div class="flex items-center justify-between pb-3 border-b border-stone-100">
        <h3 id="aiPreviewTitle" class="font-serif-title text-lg font-bold text-stone-900"></h3>
        <button type="button" onclick="document.getElementById('newsAiPreviewModal').classList.add('hidden')" class="p-1.5 text-stone-400 hover:text-stone-700"><i class="ph ph-x text-lg"></i></button>
      </div>
      <div id="aiPreviewMeta" class="text-[11px] text-stone-500"></div>
      <div id="aiPreviewBody" class="prose prose-sm max-w-none text-stone-700 leading-relaxed"></div>
    </div>
  </div>

  <!-- MODAL: LIGHTBOX ZOOM PHOTO -->
  <div id="adminLightboxModal" class="fixed inset-0 z-[70] hidden flex items-center justify-center bg-black/85 backdrop-blur-sm p-4" onclick="closeAdminLightbox()">
    <button type="button" onclick="closeAdminLightbox()" class="absolute top-4 right-4 text-white hover:text-rose-400 text-2xl p-2 transition">
      <i class="ph ph-x-bold"></i>
    </button>
    <img id="adminLightboxImg" src="" alt="Ảnh hoa thực tế" class="max-w-full max-h-[90vh] rounded-2xl object-contain shadow-2xl border border-white/20" onclick="event.stopPropagation()" />
  </div>

  <!-- ADMIN TOAST CONTAINER -->
  <div id="adminToastContainer" class="fixed top-5 right-5 z-[90] flex flex-col items-end space-y-2 pointer-events-none"></div>

  <!-- JAVASCRIPT MASTER SPA CONTROLLER -->
  <script src="js/admin_app.js?v=3.0"></script>
</body>
</html>
