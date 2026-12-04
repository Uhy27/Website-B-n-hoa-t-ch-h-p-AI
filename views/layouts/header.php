  <!-- ================= THANH THÔNG BÁO ĐẦU TRANG ================= -->
  <div class="bg-stone-900 text-stone-200 text-xs py-2 px-4 border-b border-stone-800">
    <div class="max-w-7xl mx-auto flex flex-col sm:flex-row items-center justify-between gap-2">
      <div class="flex items-center space-x-2 text-center sm:text-left">
        <span class="bg-rose-600 text-white font-bold text-[10px] px-2 py-0.5 rounded-full uppercase tracking-wider">Ưu
          đãi</span>
        <span class="truncate">🌸 Miễn phí băng rôn in chữ vi tính & Chụp ảnh hoa thực tế gửi duyệt trước khi
          giao!</span>
      </div>
      <div class="flex items-center space-x-4 text-[11px] text-stone-400">
        <span class="flex items-center"><i class="ph ph-clock mr-1 text-rose-500"></i> Giao 60-90p tại HN &
          TP.HCM</span>
        <span class="hidden md:inline">|</span>
        <a href="tel:1900633045" class="flex items-center hover:text-white transition">
          <i class="ph ph-phone-call mr-1 text-emerald-400"></i> Hotline: <strong class="text-white ml-1">1900 633
            045</strong>
        </a>
      </div>
    </div>
  </div>

  <!-- ================= ĐẦU TRANG CHÍNH & ĐIỀU HƯỚNG ================= -->
  <header class="sticky top-0 z-40 glass-nav border-b border-stone-200/80 transition-all shadow-sm">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
      <div class="flex items-center justify-between h-20 gap-4">

        <!-- Logo thương hiệu Bloomora -->
        <a href="#" class="flex items-center space-x-3 group flex-shrink-0">
          <div
            class="w-12 h-12 rounded-2xl bg-gradient-to-tr from-rose-700 to-rose-500 flex items-center justify-center text-white shadow-lg shadow-rose-600/30 group-hover:scale-105 transition-transform">
            <i class="ph ph-flower-lotus text-2xl"></i>
          </div>
          <div>
            <div
              class="font-serif-title text-2xl font-bold tracking-tight text-stone-900 group-hover:text-rose-600 transition">
              BLOOMORA
            </div>
            <div class="text-[10px] uppercase tracking-widest text-stone-400 font-semibold -mt-1">
              ONLINE FLOWER SHOP
            </div>
          </div>
        </a>

        <!-- Thanh tìm kiếm thông minh realtime -->
        <div class="hidden md:flex flex-1 max-w-md mx-4 relative">
          <input type="text" id="searchInput" placeholder="Tìm hoa khai trương, hồng đỏ, lan hồ điệp..."
            class="w-full bg-stone-100 hover:bg-stone-50 focus:bg-white text-sm text-stone-800 pl-10 pr-4 py-2.5 rounded-full border border-stone-200 focus:border-rose-500 focus:ring-2 focus:ring-rose-200 focus:outline-none transition" />
          <i class="ph ph-magnifying-glass text-stone-400 absolute left-3.5 top-3 text-lg pointer-events-none"></i>
        </div>

        <!-- Tiện ích: Chọn khu vực, Tra cứu đơn & Giỏ hàng -->
        <div class="flex items-center space-x-3 sm:space-x-4">
          <!-- Chọn khu vực giao hoa -->
          <div
            class="hidden lg:flex items-center space-x-1.5 text-xs text-stone-600 bg-stone-100 px-3 py-2 rounded-xl border border-stone-200">
            <i class="ph ph-map-pin text-rose-600 text-base"></i>
            <span class="text-stone-400">Giao đến:</span>
            <select class="bg-transparent font-semibold text-stone-800 focus:outline-none cursor-pointer">
              <option value="hcm">TP. Hồ Chí Minh</option>
              <option value="hn">Hà Nội</option>
              <option value="dn">Đà Nẵng</option>
              <option value="ct">Cần Thơ</option>
              <option value="hp">Hải Phòng</option>
              <option value="all">Toàn quốc (34 Tỉnh)</option>
            </select>
          </div>

          <!-- Tra cứu đơn hàng (Tính năng nổi tiếng từ FlowerDJ) -->
          <button onclick="openOrderTracking()"
            class="hidden sm:flex items-center space-x-1 px-3 py-2 text-stone-600 hover:text-rose-600 hover:bg-rose-50 rounded-xl text-xs font-semibold transition">
            <i class="ph ph-receipt text-base"></i>
            <span>Tra Cứu Đơn</span>
          </button>

          <!-- Nút Tư vấn AI 24/7 -->
          <button onclick="document.getElementById('bloomora-chat-btn')?.click()"
            class="hidden md:flex items-center space-x-1.5 px-3 py-2 text-rose-700 bg-rose-50 hover:bg-rose-100 hover:text-rose-800 border border-rose-200 rounded-xl text-xs font-bold transition shadow-xs">
            <span class="text-sm">🌸</span>
            <span>Tư Vấn AI</span>
          </button>

          <!-- KHU VỰC TÀI KHOẢN (AUTH) -->
          <!-- 1. Khi chưa đăng nhập (Khách vãng lai) -->
          <div id="headerAuthGuest">
            <button onclick="openAuthModal('login')"
              class="flex items-center space-x-1.5 px-3 py-2 text-stone-700 hover:text-rose-600 hover:bg-rose-50 rounded-xl text-xs font-semibold transition border border-stone-200">
              <i class="ph ph-user text-base text-rose-600"></i>
              <span>Đăng Nhập</span>
            </button>
          </div>

          <!-- 2. Khi đã đăng nhập (Customer hoặc Admin) -->
          <div id="headerAuthUser" class="relative hidden">
            <button onclick="toggleUserDropdown()"
              class="flex items-center space-x-2 px-3 py-1.5 bg-stone-100 hover:bg-stone-200 text-stone-800 rounded-xl text-xs font-semibold transition border border-stone-200">
              <div id="headerUserAvatar"
                class="w-6 h-6 rounded-full bg-rose-600 text-white font-bold flex items-center justify-center text-[11px]">
                U
              </div>
              <span id="headerUserName" class="max-w-[100px] truncate">Người dùng</span>
              <i class="ph ph-caret-down text-xs text-stone-500"></i>
            </button>

            <!-- Menu thả xuống -->
            <div id="userDropdownMenu"
              class="absolute right-0 mt-2 w-52 bg-white rounded-2xl shadow-xl border border-stone-100 py-2 hidden z-50">
              <div class="px-4 py-2 border-b border-stone-100">
                <span id="dropdownFullName" class="block text-xs font-bold text-stone-900 truncate">Họ Tên</span>
                <span id="dropdownEmail" class="block text-[11px] text-stone-400 truncate">email@example.com</span>
                <span id="dropdownRoleBadge"
                  class="inline-block mt-1 text-[10px] bg-rose-50 text-rose-600 font-bold px-2 py-0.5 rounded-full uppercase">Khách
                  Hàng</span>
              </div>

              <a href="javascript:void(0)" onclick="openMyOrdersModal(); toggleUserDropdown(false);"
                class="flex items-center space-x-2 px-4 py-2.5 text-xs text-stone-700 hover:bg-stone-50 hover:text-rose-600 transition">
                <i class="ph ph-clock-counter-clockwise text-base text-stone-400"></i>
                <span>Lịch Sử Đơn Hàng</span>
              </a>

              <a href="javascript:void(0)" onclick="openSocialAccountsModal(); toggleUserDropdown(false);"
                class="flex items-center space-x-2 px-4 py-2.5 text-xs text-stone-700 hover:bg-stone-50 hover:text-rose-600 transition">
                <i class="ph ph-link-simple text-base text-stone-400"></i>
                <span>Liên Kết Tài Khoản</span>
              </a>

              <!-- Link Admin Portal (Chỉ hiện khi là Admin/Staff) -->
              <a id="dropdownAdminLink" href="admin/index.php" target="_blank"
                class="hidden flex items-center space-x-2 px-4 py-2.5 text-xs text-rose-600 hover:bg-rose-50 font-semibold transition">
                <i class="ph ph-gear text-base"></i>
                <span>Vào Trang Quản Trị</span>
              </a>

              <div class="border-t border-stone-100 mt-1 pt-1">
                <button onclick="handleCustomerLogout()"
                  class="w-full text-left flex items-center space-x-2 px-4 py-2 text-xs text-stone-600 hover:text-rose-600 hover:bg-stone-50 transition">
                  <i class="ph ph-sign-out text-base text-stone-400"></i>
                  <span>Đăng Xuất</span>
                </button>
              </div>
            </div>
          </div>

          <!-- Giỏ hàng -->
          <button onclick="toggleCartDrawer(true)"
            class="relative flex items-center space-x-2 bg-rose-600 hover:bg-rose-700 text-white px-4 py-2.5 rounded-xl font-semibold text-xs shadow-md shadow-rose-600/20 transition-all hover:scale-105">
            <i class="ph ph-shopping-bag text-lg"></i>
            <span class="hidden sm:inline">Giỏ Hàng</span>
            <span
              class="cart-badge hidden bg-white text-rose-600 text-[11px] font-extrabold px-1.5 py-0.2 rounded-full shadow">0</span>
          </button>
        </div>
      </div>
    </div>
  </header>

