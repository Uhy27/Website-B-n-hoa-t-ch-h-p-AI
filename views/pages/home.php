  <!-- ================= HERO SECTION & SMART FILTER (Phối hợp phong cách FlowerDJ & FaSunflower) ================= -->
  <section class="relative bg-gradient-to-b from-stone-100 via-rose-50/40 to-stone-50 py-12 lg:py-16 overflow-hidden">
    <!-- Họa tiết hoa trang trí nền -->
    <div class="absolute -top-12 -right-12 w-96 h-96 bg-rose-200/40 rounded-full blur-3xl pointer-events-none"></div>
    <div class="absolute -bottom-8 -left-8 w-80 h-80 bg-amber-100/50 rounded-full blur-3xl pointer-events-none"></div>

    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 relative z-10">
      <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 items-center">

        <!-- Cột Tiêu đề & Giới thiệu -->
        <div class="lg:col-span-7 space-y-5 text-center lg:text-left">
          <div
            class="inline-flex items-center space-x-2 bg-white/80 border border-rose-200 px-3.5 py-1.5 rounded-full text-xs font-semibold text-rose-700 shadow-sm">
            <span class="flex h-2 w-2 rounded-full bg-rose-600 animate-ping"></span>
            <span>Tiệm Hoa Trực Tuyến Được Yêu Thích 2026</span>
          </div>

          <h1 class="font-serif-title text-3xl sm:text-4xl lg:text-5xl font-extrabold text-stone-900 leading-tight">
            Trao Gửi Yêu Thương <br />
            <span class="text-rose-600 italic">Trọn Vẹn Sắc Hoa Việt</span>
          </h1>

          <p class="text-stone-600 text-sm sm:text-base max-w-xl mx-auto lg:mx-0 leading-relaxed">
            Hội tụ tinh hoa cắm hoa nghệ thuật phong cách Á Đông hiện đại. Cam kết 100% hoa tươi Đà Lạt & hoa nhập khẩu,
            giao hỏa tốc 60 phút, gửi ảnh chụp thật trước khi giao cho bạn tuyệt đối yên tâm.
          </p>

          <!-- 4 Cam kết vàng chuẩn thương hiệu -->
          <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 pt-2">
            <div class="flex items-center space-x-2 text-xs text-stone-700 font-medium">
              <i class="ph ph-lightning text-rose-600 text-lg"></i>
              <span>Giao nhanh 60-90p</span>
            </div>
            <div class="flex items-center space-x-2 text-xs text-stone-700 font-medium">
              <i class="ph ph-camera text-rose-600 text-lg"></i>
              <span>Gửi ảnh duyệt trước</span>
            </div>
            <div class="flex items-center space-x-2 text-xs text-stone-700 font-medium">
              <i class="ph ph-tag text-rose-600 text-lg"></i>
              <span>Tặng banner & thiệp</span>
            </div>
            <div class="flex items-center space-x-2 text-xs text-stone-700 font-medium">
              <i class="ph ph-arrows-clockwise text-rose-600 text-lg"></i>
              <span>Đổi trả nếu hoa dập</span>
            </div>
          </div>
        </div>

        <!-- Cột Hộp TÌM HOA NHANH THEO YÊU CẦU (Lấy cảm hứng từ FlowerDJ hàng đầu Đài Loan) -->
        <div class="lg:col-span-5">
          <div class="glass-card p-6 rounded-3xl shadow-xl shadow-rose-900/5 border border-white">
            <div
              class="flex items-center space-x-2 text-stone-900 font-bold text-base mb-4 pb-3 border-b border-stone-200">
              <div class="w-8 h-8 rounded-lg bg-rose-600 text-white flex items-center justify-center text-lg">
                <i class="ph ph-sparkle"></i>
              </div>
              <div>
                <h3>TÌM HOA NHANH THEO Ý BẠN</h3>
                <span class="text-[11px] text-stone-400 font-normal">Chọn mẫu hoa ưng ý chỉ trong 5 giây</span>
              </div>
            </div>

            <div class="space-y-3.5">
              <!-- Chọn Dịp tặng hoa -->
              <div>
                <label class="block text-xs font-semibold text-stone-700 mb-1">1. Bạn muốn tặng hoa dịp gì?</label>
                <select id="heroOccasionSelect"
                  class="w-full bg-white border border-stone-300 rounded-xl px-3.5 py-2.5 text-xs text-stone-800 font-medium focus:ring-2 focus:ring-rose-500 focus:outline-none">
                  <option value="all">Tất cả các dịp</option>
                  <option value="sinh-nhat">Hoa Sinh Nhật (Bó hoa / Giỏ sang trọng)</option>
                  <option value="tinh-yeu">Hoa Tình Yêu & Lãng Mạn (99 Hoa hồng, Juliet)</option>
                  <option value="khai-truong">Hoa Khai Trương (Kệ / Lẵng phát tài)</option>
                  <option value="tot-nghiep">Hoa Tốt Nghiệp & Tri Ân Thầy Cô</option>
                  <option value="ky-niem">Hoa Kỷ Niệm & Ngày Hạnh Phúc</option>
                  <option value="chia-buon">Hoa Tang Lễ & Chia Buồn Thành Kính</option>
                  <option value="hoa-theo-mua">Hoa Theo Mùa & Dịp Lễ Hội</option>
                  <option value="thiet-ke-dac-biet">Giỏ Hoa, Hộp Hoa & Thiết Kế Đặc Biệt</option>
                </select>
              </div>

              <!-- Chọn Mức ngân sách -->
              <div>
                <label class="block text-xs font-semibold text-stone-700 mb-1">2. Khoảng ngân sách của bạn?</label>
                <select id="heroBudgetSelect"
                  class="w-full bg-white border border-stone-300 rounded-xl px-3.5 py-2.5 text-xs text-stone-800 font-medium focus:ring-2 focus:ring-rose-500 focus:outline-none">
                  <option value="all">Tất cả mức giá</option>
                  <option value="under-500">Dưới 500.000₫ (Tiết kiệm)</option>
                  <option value="500-1000">500.000₫ - 1.000.000₫ (Phổ biến nhất)</option>
                  <option value="1000-2000">1.000.000₫ - 2.000.000₫ (Sang trọng)</option>
                  <option value="above-2000">Trên 2.000.000₫ (Cao cấp / VIP)</option>
                </select>
              </div>

              <!-- Chọn Khu vực nhận hoa -->
              <div>
                <label class="block text-xs font-semibold text-stone-700 mb-1">3. Khu vực giao hoa?</label>
                <select
                  class="w-full bg-white border border-stone-300 rounded-xl px-3.5 py-2.5 text-xs text-stone-800 font-medium focus:ring-2 focus:ring-rose-500 focus:outline-none">
                  <option>TP. Hồ Chí Minh (Nội thành hỏa tốc 60p)</option>
                  <option>Hà Nội (Nội thành hỏa tốc 60p)</option>
                  <option>Đà Nẵng & Hội An</option>
                  <option>Bình Dương & Đồng Nai</option>
                  <option>Toàn bộ 63 Tỉnh Thành Việt Nam</option>
                </select>
              </div>

              <!-- Nút Tìm hoa ngay -->
              <button id="heroSearchBtn"
                class="w-full mt-2 py-3 bg-gradient-to-r from-rose-600 to-rose-700 hover:from-rose-700 hover:to-rose-800 text-white rounded-xl font-bold text-sm shadow-lg shadow-rose-600/30 transition flex items-center justify-center space-x-2">
                <i class="ph ph-magnifying-glass-bold text-base"></i>
                <span>Tìm Kiếm Mẫu Hoa Phù Hợp</span>
              </button>

              <!-- Nút Trợ lý AI tư vấn nhanh -->
              <button type="button" onclick="document.getElementById('bloomora-chat-btn')?.click()"
                class="w-full py-2.5 bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200/80 rounded-xl font-bold text-xs transition flex items-center justify-center space-x-2">
                <span>🌸</span>
                <span>Hoặc Hỏi Trợ Lý AI Tìm Hoa Theo Yêu Cầu</span>
              </button>
            </div>
          </div>
        </div>

      </div>
    </div>
  </section>

  <!-- ================= BỘ LỌC DANH MỤC & TÔNG MÀU ================= -->
  <section id="productsSection" class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-10">

    <!-- Thanh Danh Mục Cuộn Ngang (Horizontal Scrollable Pills) -->
    <div class="mb-6">
      <div class="flex items-center justify-between mb-3">
        <h2 id="currentSectionTitle" class="text-xl sm:text-2xl font-bold text-stone-900 font-serif-title">
          Tất Cả Mẫu Hoa Tươi
        </h2>
        <span id="productCount" class="text-xs text-stone-500 font-semibold bg-stone-100 px-3 py-1 rounded-full">
          18 mẫu hoa
        </span>
      </div>

      <div id="categoryContainer" class="flex items-center space-x-2 overflow-x-auto pb-2 scrollbar-none">
        <!-- Render từ js/app.js -->
      </div>

      <!-- Thanh Loại Sản Phẩm (Tách biệt Danh mục & Loại cấu trúc) -->
      <div id="productTypeContainer" class="flex items-center space-x-2 overflow-x-auto pt-2 pb-1 scrollbar-none">
        <!-- Render từ js/app.js -->
      </div>

      <!-- Bộ lọc thuộc tính động theo Loại sản phẩm đang xem -->
      <div id="dynamicAttributeFiltersBar" class="hidden mt-3 bg-rose-50/60 border border-rose-200/70 rounded-2xl p-3 flex flex-wrap items-center gap-2.5 text-xs">
        <!-- Render động từ js/app.js -->
      </div>
    </div>

    <!-- Bộ lọc phụ: Khoảng giá, Tông màu & Sắp xếp -->
    <div
      class="bg-white p-4 rounded-2xl border border-stone-200/80 shadow-sm flex flex-col md:flex-row items-center justify-between gap-4 mb-8">

      <!-- Lọc theo khoảng giá -->
      <div class="flex flex-wrap items-center gap-1.5 w-full md:w-auto text-xs">
        <span class="text-stone-400 font-semibold mr-1">Ngân sách:</span>
        <button onclick="setPriceRange('all')" data-range="all"
          class="price-filter-btn px-3 py-1.5 rounded-lg border border-stone-200 hover:border-rose-400 transition">Tất
          cả</button>
        <button onclick="setPriceRange('under-500')" data-range="under-500"
          class="price-filter-btn px-3 py-1.5 rounded-lg border border-stone-200 hover:border-rose-400 transition">&lt;
          500k</button>
        <button onclick="setPriceRange('500-1000')" data-range="500-1000"
          class="price-filter-btn px-3 py-1.5 rounded-lg border border-stone-200 hover:border-rose-400 transition">500k
          - 1tr</button>
        <button onclick="setPriceRange('1000-2000')" data-range="1000-2000"
          class="price-filter-btn px-3 py-1.5 rounded-lg border border-stone-200 hover:border-rose-400 transition">1tr -
          2tr</button>
        <button onclick="setPriceRange('above-2000')" data-range="above-2000"
          class="price-filter-btn px-3 py-1.5 rounded-lg border border-stone-200 hover:border-rose-400 transition">&gt;
          2tr</button>
      </div>

      <!-- Lọc theo Tông màu (Đặc trưng từ FaSunflower Florist) -->
      <div class="flex items-center space-x-2 text-xs">
        <span class="text-stone-400 font-semibold mr-1">Tone màu:</span>
        <button onclick="setColorFilter('all')" data-color="all"
          class="color-filter-btn w-6 h-6 rounded-full border border-stone-300 bg-stone-100 flex items-center justify-center text-[10px]"
          title="Tất cả màu">ALL</button>
        <button onclick="setColorFilter('do')" data-color="do"
          class="color-filter-btn w-6 h-6 rounded-full bg-red-600 shadow" title="Tone Đỏ"></button>
        <button onclick="setColorFilter('hong')" data-color="hong"
          class="color-filter-btn w-6 h-6 rounded-full bg-pink-400 shadow" title="Tone Hồng"></button>
        <button onclick="setColorFilter('vang')" data-color="vang"
          class="color-filter-btn w-6 h-6 rounded-full bg-amber-400 shadow" title="Tone Vàng/Cam"></button>
        <button onclick="setColorFilter('trang')" data-color="trang"
          class="color-filter-btn w-6 h-6 rounded-full bg-white border border-stone-300 shadow"
          title="Tone Trắng"></button>
        <button onclick="setColorFilter('tim')" data-color="tim"
          class="color-filter-btn w-6 h-6 rounded-full bg-purple-500 shadow" title="Tone Tím"></button>
        <button onclick="setColorFilter('xanh')" data-color="xanh"
          class="color-filter-btn w-6 h-6 rounded-full bg-sky-400 shadow" title="Tone Xanh"></button>
      </div>

      <!-- Sắp xếp -->
      <div class="flex items-center space-x-2 text-xs w-full sm:w-auto justify-end">
        <span class="text-stone-400 font-semibold">Sắp xếp:</span>
        <select id="sortSelect"
          class="bg-stone-50 border border-stone-200 rounded-lg px-2.5 py-1.5 text-stone-700 font-medium focus:ring-1 focus:ring-rose-500 focus:outline-none">
          <option value="popular">Bán chạy nhất</option>
          <option value="price-asc">Giá từ thấp đến cao</option>
          <option value="price-desc">Giá từ cao đến thấp</option>
          <option value="rating">Được đánh giá cao</option>
        </select>
      </div>

    </div>

    <!-- ================= LƯỚI SẢN PHẨM HOA (PRODUCT GRID) ================= -->
    <div id="productsGrid" class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-6">
      <!-- Danh sách sản phẩm được render động từ js/app.js -->
    </div>

    <div id="productsPagination" class="mt-8 flex items-center justify-center gap-1.5 text-xs"></div>

  </section>

  <!-- ================= BỘ SƯU TẬP NỔI BẬT THEO DỊP (BANNER BÁN CHẠY) ================= -->
  <section class="bg-stone-100 py-16 border-y border-stone-200">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
      <div class="text-center max-w-2xl mx-auto mb-12">
        <span class="text-rose-600 font-bold text-xs uppercase tracking-widest">Dịch Vụ Chuyên Biệt</span>
        <h2 class="text-3xl font-bold font-serif-title text-stone-900 mt-1">Dịch Vụ Hoa Tươi Thuần Việt</h2>
        <p class="text-stone-500 text-sm mt-2">Được thiết kế tỉ mỉ bởi các nghệ nhân trên 10 năm kinh nghiệm trong ngành
          hoa tươi Việt Nam.</p>
      </div>

      <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
        <!-- Card 1: Khai trương -->
        <div class="bg-white rounded-3xl p-6 border border-stone-200/80 shadow-sm hover:shadow-md transition">
          <div class="w-12 h-12 bg-amber-100 text-amber-700 rounded-2xl flex items-center justify-center text-2xl mb-4">
            <i class="ph ph-storefront"></i>
          </div>
          <h3 class="text-lg font-bold text-stone-900 mb-2">Hoa Khai Trương Phát Tài</h3>
          <p class="text-stone-600 text-xs leading-relaxed mb-4">
            Kệ hoa 1 tầng, 2 tầng đứng hoành tráng, giỏ hoa để bàn lễ tân. Tặng kèm dải ruy băng lụa dập chữ nhũ vàng
            thương hiệu đối tác.
          </p>
          <button onclick="setCategory('khai-truong')"
            class="text-xs font-bold text-rose-600 hover:text-rose-700 flex items-center">
            <span>Xem 4 mẫu khai trương</span>
            <i class="ph ph-arrow-right ml-1"></i>
          </button>
        </div>

        <!-- Card 2: Bó 99 Bông Hồng Cầu Hôn -->
        <div class="bg-white rounded-3xl p-6 border border-stone-200/80 shadow-sm hover:shadow-md transition">
          <div class="w-12 h-12 bg-rose-100 text-rose-600 rounded-2xl flex items-center justify-center text-2xl mb-4">
            <i class="ph ph-heart"></i>
          </div>
          <h3 class="text-lg font-bold text-stone-900 mb-2">Bó 99 Bông Hồng Cầu Hôn</h3>
          <p class="text-stone-600 text-xs leading-relaxed mb-4">
            Hồng đỏ Ecuador cành dài 80cm nở to rực rỡ, trang trí đèn fairy light lung linh. Dịch vụ bảo mật người gửi
            tạo sự bất ngờ trọn vẹn.
          </p>
          <button onclick="setCategory('tinh-yeu')"
            class="text-xs font-bold text-rose-600 hover:text-rose-700 flex items-center">
            <span>Xem bộ sưu tập tình yêu</span>
            <i class="ph ph-arrow-right ml-1"></i>
          </button>
        </div>

        <!-- Card 3: Lan Hồ Điệp Hoàng Gia -->
        <div class="bg-white rounded-3xl p-6 border border-stone-200/80 shadow-sm hover:shadow-md transition">
          <div
            class="w-12 h-12 bg-purple-100 text-purple-700 rounded-2xl flex items-center justify-center text-2xl mb-4">
            <i class="ph ph-crown"></i>
          </div>
          <h3 class="text-lg font-bold text-stone-900 mb-2">Lan Hồ Điệp Hoàng Gia VIP</h3>
          <p class="text-stone-600 text-xs leading-relaxed mb-4">
            Tuyển chọn cành đại hồ điệp 10-14 bông/cành, chậu gốm tráng men Bát Tràng sang trọng. Độ tươi giữ từ 4 đến 8
            tuần liên tục.
          </p>
          <button onclick="setCategory('lan-ho-diep')"
            class="text-xs font-bold text-rose-600 hover:text-rose-700 flex items-center">
            <span>Xem chậu lan hồ điệp</span>
            <i class="ph ph-arrow-right ml-1"></i>
          </button>
        </div>
      </div>
    </div>
  </section>

  <!-- ================= PHẢN HỒI KHÁCH HÀNG (REVIEWS THỰC TẾ) ================= -->
  <section class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-16">
    <div class="text-center max-w-2xl mx-auto mb-10">
      <span class="text-rose-600 font-bold text-xs uppercase tracking-widest">Đánh Giá Từ Khách Hàng</span>
      <h2 class="text-3xl font-bold font-serif-title text-stone-900 mt-1">Hơn 50,000 Khách Hàng Hài Lòng</h2>
      <p class="text-stone-500 text-sm mt-1">Trải nghiệm mua hoa trực tuyến an tâm số 1 với cam kết chất lượng tuyệt
        đối.</p>
    </div>

    <div id="reviewsContainer" class="grid grid-cols-1 md:grid-cols-3 gap-6">
      <!-- Đánh giá khách hàng được render động từ js/app.js -->
    </div>
  </section>

