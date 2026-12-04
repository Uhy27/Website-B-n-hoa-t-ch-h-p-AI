  <!-- ================= THANH DANH MỤC PHỤ ================= -->
  <nav class="bg-white border-b border-stone-200/80 shadow-xs relative z-30 hidden md:block">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
      <div class="flex items-center justify-between h-11">
        <ul class="flex items-center gap-1 lg:gap-2 text-[13px] font-medium text-stone-700 whitespace-nowrap py-1">
          <!-- Hoa Sinh Nhật -->
          <li data-nav-cat="sinh-nhat">
            <a href="javascript:void(0)" onclick="navFilterCategory('sinh-nhat', 'Hoa Sinh Nhật Tươi Sắc')"
              class="px-2.5 py-1.5 rounded-lg hover:text-rose-600 hover:bg-rose-50/70 transition-colors flex items-center">
              <span>Hoa Sinh Nhật</span>
            </a>
          </li>

          <!-- Hoa Khai Trương -->
          <li data-nav-cat="khai-truong">
            <a href="javascript:void(0)" onclick="navFilterCategory('khai-truong', 'Hoa Khai Trương Hồng Phát')"
              class="px-2.5 py-1.5 rounded-lg hover:text-rose-600 hover:bg-rose-50/70 transition-colors flex items-center">
              <span>Hoa Khai Trương</span>
            </a>
          </li>

          <!-- Lan Hồ Điệp -->
          <li data-nav-cat="lan-ho-diep">
            <a href="javascript:void(0)" onclick="navFilterCategory('lan-ho-diep', 'Chậu Lan Hồ Điệp Sang Trọng')"
              class="px-2.5 py-1.5 rounded-lg hover:text-rose-600 hover:bg-rose-50/70 transition-colors flex items-center">
              <span>Lan Hồ Điệp</span>
            </a>
          </li>

          <!-- Hoa Tang Lễ -->
          <li data-nav-cat="chia-buon">
            <a href="javascript:void(0)" onclick="navFilterCategory('chia-buon', 'Hoa Tang Lễ & Chia Buồn Thành Kính')"
              class="px-2.5 py-1.5 rounded-lg hover:text-rose-600 hover:bg-rose-50/70 transition-colors flex items-center">
              <span>Hoa Tang Lễ</span>
            </a>
          </li>

          <!-- Dropdown: CHỦ ĐỀ -->
          <li class="nav-dropdown-wrapper group">
            <button type="button"
              class="px-2.5 py-1.5 rounded-lg hover:text-rose-600 hover:bg-rose-50/70 transition-colors flex items-center gap-1 font-medium">
              <span>Chủ Đề</span>
              <i
                class="ph ph-caret-down text-[11px] text-stone-400 group-hover:text-rose-600 transition-transform duration-200 group-hover:rotate-180"></i>
            </button>
            <div
              class="nav-dropdown-content absolute left-0 top-full w-60 bg-white rounded-xl shadow-xl border border-stone-100 p-2 z-50">
              <a href="javascript:void(0)" onclick="navFilterTheme('chúc mừng', 'Hoa Chúc Mừng')"><i
                  class="ph ph-sparkle text-rose-500"></i> Hoa Chúc Mừng</a>
              <a href="javascript:void(0)" onclick="navFilterTheme('cưới', 'Hoa Cưới Cầm Tay')"><i
                  class="ph ph-heart text-rose-500"></i> Hoa Cưới Cầm Tay</a>
              <a href="javascript:void(0)" onclick="navFilterCategory('chia-buon', 'Hoa Tang Lễ - Hoa Chia Buồn')"><i
                  class="ph ph-flower-lotus text-stone-500"></i> Hoa Tang Lễ - Chia Buồn</a>
              <a href="javascript:void(0)" onclick="navFilterCategory('tinh-yeu', 'Hoa Tình Yêu Lãng Mạn')"><i
                  class="ph ph-heart-straight text-rose-500"></i> Hoa Tình Yêu</a>
              <a href="javascript:void(0)" onclick="navFilterTheme('valentine', 'Hoa Valentine Ngọt Ngào')"><i
                  class="ph ph-heart text-red-500"></i> Hoa Valentine</a>
              <a href="javascript:void(0)" onclick="navFilterTheme('kỷ niệm', 'Hoa Kỷ Niệm Ngày Cưới')"><i
                  class="ph ph-diamonds-four text-amber-500"></i> Hoa Kỷ Niệm</a>
              <a href="javascript:void(0)" onclick="navFilterTheme('mẹ', 'Hoa Tặng Ngày Của Mẹ')"><i
                  class="ph ph-hand-heart text-pink-500"></i> Ngày Của Mẹ</a>
              <a href="javascript:void(0)" onclick="navFilterTheme('8-3', 'Hoa Chúc Mừng Quốc Tế Phụ Nữ 8-3')"><i
                  class="ph ph-gift text-rose-500"></i> Hoa 8-3</a>
              <a href="javascript:void(0)" onclick="navFilterTheme('20-10', 'Hoa Chúc Mừng Phụ Nữ Việt Nam 20-10')"><i
                  class="ph ph-flower text-rose-500"></i> Hoa 20-10</a>
              <a href="javascript:void(0)" onclick="navFilterTheme('nhà giáo', 'Hoa Tri Ân Ngày Nhà Giáo VN')"><i
                  class="ph ph-graduation-cap text-blue-500"></i> Ngày Nhà Giáo VN</a>
              <a href="javascript:void(0)" onclick="navFilterTheme('giáng sinh', 'Hoa & Cây Thông Giáng Sinh')"><i
                  class="ph ph-tree text-emerald-500"></i> Giáng Sinh</a>
              <a href="javascript:void(0)" onclick="navFilterTheme('tết', 'Hoa Tết Âm Lịch')"><i
                  class="ph ph-sun text-amber-500"></i> Tết Âm Lịch</a>
              <a href="javascript:void(0)" onclick="navFilterCategory('tot-nghiep', 'Hoa Chúc Mừng Tốt Nghiệp')"><i
                  class="ph ph-student text-indigo-500"></i> Hoa Tốt Nghiệp</a>
              <a href="javascript:void(0)" onclick="navFilterTheme('định kỳ', 'Gói Hoa Tươi Định Kỳ')"><i
                  class="ph ph-calendar-check text-teal-500"></i> Hoa Định Kỳ</a>
            </div>
          </li>

          <!-- Dropdown: THIẾT KẾ -->
          <li class="nav-dropdown-wrapper group">
            <button type="button"
              class="px-2.5 py-1.5 rounded-lg hover:text-rose-600 hover:bg-rose-50/70 transition-colors flex items-center gap-1 font-medium">
              <span>Thiết Kế</span>
              <i
                class="ph ph-caret-down text-[11px] text-stone-400 group-hover:text-rose-600 transition-transform duration-200 group-hover:rotate-180"></i>
            </button>
            <div
              class="nav-dropdown-content absolute left-0 top-full w-56 bg-white rounded-xl shadow-xl border border-stone-100 p-2 z-50">
              <a href="javascript:void(0)" onclick="navFilterDesign('bó hoa', 'Thiết Kế: Bó Hoa Tươi Nghệ Thuật')"><i
                  class="ph ph-spiral text-rose-500"></i> Bó Hoa Tươi</a>
              <a href="javascript:void(0)" onclick="navFilterDesign('giỏ hoa', 'Thiết Kế: Giỏ Hoa Để Bàn')"><i
                  class="ph ph-tote text-amber-500"></i> Giỏ Hoa Để Bàn</a>
              <a href="javascript:void(0)" onclick="navFilterDesign('hộp hoa', 'Thiết Kế: Hộp Hoa Trái Tim')"><i
                  class="ph ph-package text-pink-500"></i> Hộp Hoa Trái Tim</a>
              <a href="javascript:void(0)" onclick="navFilterDesign('kệ hoa', 'Thiết Kế: Kệ Hoa 2 Tầng Chúc Mừng')"><i
                  class="ph ph-columns text-emerald-500"></i> Kệ Hoa 2 Tầng</a>
              <a href="javascript:void(0)" onclick="navFilterDesign('bình hoa', 'Thiết Kế: Bình Hoa Cao Cấp')"><i
                  class="ph ph-brand-telegram text-indigo-500"></i> Bình Hoa Cao Cấp</a>
              <a href="javascript:void(0)" onclick="navFilterDesign('chậu', 'Thiết Kế: Chậu Lan Hồ Điệp')"><i
                  class="ph ph-plant text-purple-500"></i> Chậu Lan Hồ Điệp</a>
            </div>
          </li>

          <!-- Dropdown: LOẠI HOA -->
          <li class="nav-dropdown-wrapper group">
            <button type="button"
              class="px-2.5 py-1.5 rounded-lg hover:text-rose-600 hover:bg-rose-50/70 transition-colors flex items-center gap-1 font-medium">
              <span>Loại Hoa</span>
              <i
                class="ph ph-caret-down text-[11px] text-stone-400 group-hover:text-rose-600 transition-transform duration-200 group-hover:rotate-180"></i>
            </button>
            <div
              class="nav-dropdown-content absolute left-0 top-full w-56 bg-white rounded-xl shadow-xl border border-stone-100 p-2 z-50">
              <a href="javascript:void(0)" onclick="navFilterFlower('hồng', 'Hoa Hồng Ecuador & Côn Minh')"><i
                  class="ph ph-flower-lotus text-rose-500"></i> Hoa Hồng</a>
              <a href="javascript:void(0)" onclick="navFilterFlower('hướng dương', 'Hoa Hướng Dương Rực Rỡ')"><i
                  class="ph ph-sun text-amber-500"></i> Hoa Hướng Dương</a>
              <a href="javascript:void(0)" onclick="navFilterFlower('lan hồ điệp', 'Hoa Lan Hồ Điệp')"><i
                  class="ph ph-flower text-purple-500"></i> Lan Hồ Điệp</a>
              <a href="javascript:void(0)" onclick="navFilterFlower('baby', 'Hoa Baby Trắng Nhập Khẩu')"><i
                  class="ph ph-snowflake text-stone-400"></i> Hoa Baby Trắng</a>
              <a href="javascript:void(0)" onclick="navFilterFlower('mẫu đơn', 'Hoa Cúc Mẫu Đơn')"><i
                  class="ph ph-sparkle text-pink-500"></i> Cúc Mẫu Đơn</a>
              <a href="javascript:void(0)" onclick="navFilterFlower('hoa ly', 'Hoa Ly Thanh Khiết')"><i
                  class="ph ph-drop text-blue-400"></i> Hoa Ly Trắng / Vàng</a>
            </div>
          </li>

          <!-- Tin Tức Hoa -->
          <li class="ml-1">
            <a href="news.html"
              class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-full text-xs font-bold text-stone-800 bg-[#FFFDF9] hover:bg-rose-50 hover:text-rose-700 border border-amber-200/80 transition shadow-xs">
              <i class="ph ph-newspaper text-sm text-rose-600"></i>
              <span>Tin tức hoa</span>
            </a>
          </li>
        </ul>

        <!-- Hotline đặt hoa nhanh bên góc phải (Thanh lịch & Tối giản) -->
        <div class="hidden xl:flex items-center text-xs text-stone-500 whitespace-nowrap">
          <a href="tel:1900633045" class="flex items-center gap-1.5 font-medium hover:text-rose-600 transition-colors">
            <i class="ph-fill ph-headset text-rose-500 text-sm"></i>
            <span>Hỗ trợ 24/7: <strong class="font-bold text-rose-600">1900 633 045</strong></span>
          </a>
        </div>
      </div>
    </div>
  </nav>

