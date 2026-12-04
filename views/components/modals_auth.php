  <!-- ================= MODAL ĐĂNG NHẬP / ĐĂNG KÝ (AUTH MODAL) ================= -->
  <div id="authModal" class="fixed inset-0 z-50 hidden flex items-center justify-center p-4">
    <div onclick="closeAuthModal()" class="fixed inset-0 modal-backdrop"></div>
    <div
      class="relative bg-white rounded-3xl max-w-md w-full max-h-[92vh] overflow-y-auto shadow-2xl z-10 border border-stone-100 p-6 sm:p-8">

      <!-- Nút đóng -->
      <button onclick="closeAuthModal()"
        class="absolute top-4 right-4 w-8 h-8 rounded-full hover:bg-stone-100 flex items-center justify-center text-stone-400 text-lg transition">
        <i class="ph ph-x"></i>
      </button>

      <!-- Logo & Tiêu đề -->
      <div class="text-center mb-6">
        <div
          class="w-12 h-12 rounded-2xl bg-rose-600 text-white flex items-center justify-center mx-auto mb-2 text-2xl shadow-md shadow-rose-600/30">
          <i class="ph ph-flower-lotus"></i>
        </div>
        <h3 class="font-serif-title text-2xl font-bold text-stone-900">Chào Mừng Đến Bloomora</h3>
        <p class="text-xs text-stone-400">Đăng nhập để theo dõi đơn hoa & nhận ưu đãi thành viên</p>
      </div>

      <!-- Tab Chuyển Đổi (Đăng Nhập / Đăng Ký) -->
      <div class="flex bg-stone-100 p-1 rounded-2xl mb-5 text-xs font-bold">
        <button id="tabLoginBtn" onclick="switchAuthTab('login')"
          class="flex-1 py-2 rounded-xl transition bg-white text-stone-900 shadow-sm">
          Đăng Nhập
        </button>
        <button id="tabRegisterBtn" onclick="switchAuthTab('register')"
          class="flex-1 py-2 rounded-xl transition text-stone-500 hover:text-stone-900">
          Tạo Tài Khoản Mới
        </button>
      </div>

      <!-- Alert thông báo lỗi / thành công -->
      <div id="authAlert" class="hidden mb-4 p-3 rounded-xl text-xs font-semibold"></div>

      <!-- FORM 1: ĐĂNG NHẬP -->
      <form id="loginForm" onsubmit="handleCustomerLoginSubmit(event)" class="space-y-4 text-xs">
        <div>
          <label class="block font-semibold text-stone-700 mb-1">Email</label>
          <div class="relative">
            <input type="email" name="email" id="loginEmail" required placeholder="nhap-email@gmail.com"
              class="w-full px-3.5 py-2.5 pl-10 bg-stone-50 border border-stone-300 rounded-xl focus:ring-2 focus:ring-rose-500 focus:outline-none" />
            <i class="ph ph-envelope text-stone-400 absolute left-3.5 top-3 text-base"></i>
          </div>
        </div>

        <div>
          <label class="block font-semibold text-stone-700 mb-1">Mật khẩu</label>
          <div class="relative">
            <input type="password" name="password" id="loginPassword" required placeholder="••••••••"
              class="w-full px-3.5 py-2.5 pl-10 pr-10 bg-stone-50 border border-stone-300 rounded-xl focus:ring-2 focus:ring-rose-500 focus:outline-none" />
            <i class="ph ph-lock text-stone-400 absolute left-3.5 top-3 text-base"></i>
            <button type="button" onclick="toggleInputVisibility('loginPassword', this)"
              class="absolute right-3.5 top-3 text-stone-400 hover:text-stone-700">
              <i class="ph ph-eye"></i>
            </button>
          </div>
        </div>

        <div class="flex items-center justify-between text-[11px] text-stone-500">
          <label class="flex items-center space-x-1.5 cursor-pointer">
            <input type="checkbox" name="remember" class="rounded text-rose-600 focus:ring-rose-500" checked />
            <span>Ghi nhớ tài khoản</span>
          </label>
          <a href="javascript:void(0)"
            onclick="alert('Vui lòng liên hệ Hotline 0908 123 456 để đặt lại mật khẩu nhanh nhất!')"
            class="text-rose-600 hover:underline">Quên mật khẩu?</a>
        </div>

        <button type="submit" id="loginSubmitBtn"
          class="w-full py-3 bg-rose-600 hover:bg-rose-700 text-white rounded-xl font-bold text-xs shadow-lg shadow-rose-600/30 transition flex items-center justify-center space-x-2">
          <span>Đăng Nhập Ngay</span>
          <i class="ph ph-arrow-right-bold"></i>
        </button>

        <!-- Nút điền nhanh tài khoản demo -->
        <div class="pt-2 text-center">
          <button type="button" onclick="fillDemoAccount()"
            class="text-[11px] text-stone-400 hover:text-rose-600 underline font-medium">
            Điền nhanh tài khoản mẫu: khachhang@gmail.com
          </button>
        </div>
      </form>

      <!-- FORM 2: ĐĂNG KÝ -->
      <form id="registerForm" onsubmit="handleCustomerRegisterSubmit(event)" class="space-y-3.5 text-xs hidden">
        <div>
          <label class="block font-semibold text-stone-700 mb-1">Họ và tên của bạn <span
              class="text-rose-600">*</span></label>
          <div class="relative">
            <input type="text" name="fullName" id="regFullName" required placeholder="Nguyễn Văn A"
              class="w-full px-3.5 py-2.5 pl-10 bg-stone-50 border border-stone-300 rounded-xl focus:ring-2 focus:ring-rose-500 focus:outline-none" />
            <i class="ph ph-user text-stone-400 absolute left-3.5 top-3 text-base"></i>
          </div>
        </div>

        <div>
          <label class="block font-semibold text-stone-700 mb-1">Số điện thoại nhận ảnh hoa <span
              class="text-rose-600">*</span></label>
          <div class="relative">
            <input type="tel" name="phone" id="regPhone" required placeholder="0912 345 678"
              class="w-full px-3.5 py-2.5 pl-10 bg-stone-50 border border-stone-300 rounded-xl focus:ring-2 focus:ring-rose-500 focus:outline-none" />
            <i class="ph ph-phone text-stone-400 absolute left-3.5 top-3 text-base"></i>
          </div>
        </div>

        <div>
          <label class="block font-semibold text-stone-700 mb-1">Địa chỉ Email (Tài khoản) <span
              class="text-rose-600">*</span></label>
          <div class="relative">
            <input type="email" name="email" id="regEmail" required placeholder="email-cua-ban@gmail.com"
              class="w-full px-3.5 py-2.5 pl-10 bg-stone-50 border border-stone-300 rounded-xl focus:ring-2 focus:ring-rose-500 focus:outline-none" />
            <i class="ph ph-envelope text-stone-400 absolute left-3.5 top-3 text-base"></i>
          </div>
        </div>

        <div>
          <label class="block font-semibold text-stone-700 mb-1">Mật khẩu (Tối thiểu 6 ký tự) <span
              class="text-rose-600">*</span></label>
          <div class="relative">
            <input type="password" name="password" id="regPassword" required placeholder="••••••••"
              class="w-full px-3.5 py-2.5 pl-10 pr-10 bg-stone-50 border border-stone-300 rounded-xl focus:ring-2 focus:ring-rose-500 focus:outline-none" />
            <i class="ph ph-lock text-stone-400 absolute left-3.5 top-3 text-base"></i>
            <button type="button" onclick="toggleInputVisibility('regPassword', this)"
              class="absolute right-3.5 top-3 text-stone-400 hover:text-stone-700">
              <i class="ph ph-eye"></i>
            </button>
          </div>
        </div>

        <div>
          <label class="block font-semibold text-stone-700 mb-1">Xác nhận lại mật khẩu <span
              class="text-rose-600">*</span></label>
          <div class="relative">
            <input type="password" name="confirmPassword" id="regConfirmPassword" required placeholder="••••••••"
              class="w-full px-3.5 py-2.5 pl-10 pr-10 bg-stone-50 border border-stone-300 rounded-xl focus:ring-2 focus:ring-rose-500 focus:outline-none" />
            <i class="ph ph-shield-check text-stone-400 absolute left-3.5 top-3 text-base"></i>
          </div>
        </div>

        <button type="submit" id="regSubmitBtn"
          class="w-full mt-2 py-3 bg-rose-600 hover:bg-rose-700 text-white rounded-xl font-bold text-xs shadow-lg shadow-rose-600/30 transition flex items-center justify-center space-x-2">
          <span>Tạo Tài Khoản Ngay</span>
          <i class="ph ph-check-circle-bold"></i>
        </button>
      </form>

      <!-- ĐĂNG NHẬP / ĐĂNG KÝ NHANH QUA MẠNG XÃ HỘI -->
      <div class="mt-5 pt-5 border-t border-stone-200/80">
        <div class="flex items-center justify-center mb-3">
          <span class="text-[11px] font-medium text-stone-400 uppercase tracking-wider">Hoặc tiếp tục với</span>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
          <button type="button" onclick="startSocialLogin('google', this)"
            class="w-full py-2.5 px-3.5 bg-[#FFFDF9] hover:bg-rose-50/70 border border-stone-200 hover:border-amber-300/80 rounded-xl text-xs font-semibold text-stone-700 shadow-sm transition-all flex items-center justify-center space-x-2">
            <svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" aria-hidden="true">
              <path fill="#EA4335" d="M12 5.04c1.64 0 3.11.56 4.27 1.66l3.2-3.2C17.53 1.7 14.96.6 12 .6 7.42.6 3.47 3.22 1.54 7.04l3.73 2.9C6.15 7.2 8.83 5.04 12 5.04z"/>
              <path fill="#4285F4" d="M23.49 12.27c0-.79-.07-1.54-.19-2.27H12v4.51h6.47c-.29 1.48-1.14 2.73-2.4 3.58l3.7 2.87c2.16-1.99 3.72-4.93 3.72-8.69z"/>
              <path fill="#FBBC05" d="M5.27 14.06A7.01 7.01 0 0 1 4.9 12c0-.72.13-1.42.37-2.06L1.54 7.04A11.4 11.4 0 0 0 .35 12c0 1.84.44 3.58 1.19 4.96l3.73-2.9z"/>
              <path fill="#34A853" d="M12 23.4c3.24 0 5.95-1.07 7.93-2.91l-3.7-2.87c-1.07.72-2.44 1.14-4.23 1.14-3.17 0-5.85-2.14-6.73-5.01l-3.73 2.9C3.47 20.78 7.42 23.4 12 23.4z"/>
            </svg>
            <span>Tiếp tục với Google</span>
          </button>

          <button type="button" onclick="startSocialLogin('facebook', this)"
            class="w-full py-2.5 px-3.5 bg-[#FFFDF9] hover:bg-rose-50/70 border border-stone-200 hover:border-amber-300/80 rounded-xl text-xs font-semibold text-stone-700 shadow-sm transition-all flex items-center justify-center space-x-2">
            <svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" aria-hidden="true">
              <path fill="#1877F2" d="M24 12.073C24 5.405 18.627 0 12 0S0 5.405 0 12.073C0 18.1 4.388 23.094 10.125 24v-8.437H7.078v-3.49h3.047V9.413c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.49h-2.796V24C19.612 23.094 24 18.1 24 12.073z"/>
            </svg>
            <span>Tiếp tục với Facebook</span>
          </button>
        </div>
      </div>

    </div>
  </div>

  <!-- ================= MODAL QUẢN LÝ LIÊN KẾT TÀI KHOẢN ================= -->
  <div id="socialAccountsModal" class="fixed inset-0 z-50 hidden flex items-center justify-center p-4">
    <div onclick="closeSocialAccountsModal()" class="fixed inset-0 modal-backdrop"></div>
    <div class="relative bg-[#FFFDF9] rounded-3xl max-w-md w-full shadow-2xl z-10 border border-stone-200/80 p-6 sm:p-7">
      <button onclick="closeSocialAccountsModal()"
        class="absolute top-4 right-4 w-8 h-8 rounded-full hover:bg-stone-100 flex items-center justify-center text-stone-400 text-lg transition">
        <i class="ph ph-x"></i>
      </button>
      <div class="mb-5">
        <span class="text-[10px] font-bold uppercase tracking-widest text-rose-600">Bảo Mật & Đăng Nhập</span>
        <h3 class="font-serif-title text-xl font-bold text-stone-900 mt-0.5">Liên Kết Tài Khoản</h3>
        <p class="text-xs text-stone-500 mt-1">Quản lý đăng nhập nhanh bằng Google và Facebook cho tài khoản Bloomora của bạn.</p>
      </div>
      <div id="socialAccountsBody" class="space-y-3 text-xs">
        <div class="py-8 text-center text-stone-400">
          <i class="ph ph-spinner animate-spin text-2xl text-rose-500"></i>
          <p class="mt-2">Đang tải thông tin liên kết...</p>
        </div>
      </div>
    </div>
  </div>

  <!-- ================= MODAL XÁC NHẬN LIÊN KẾT / BỔ SUNG EMAIL OAUTH ================= -->
  <div id="socialActionModal" class="fixed inset-0 z-50 hidden flex items-center justify-center p-4">
    <div onclick="closeSocialActionModal()" class="fixed inset-0 modal-backdrop"></div>
    <div class="relative bg-[#FFFDF9] rounded-3xl max-w-md w-full shadow-2xl z-10 border border-stone-200/80 p-6 sm:p-7">
      <button onclick="closeSocialActionModal()"
        class="absolute top-4 right-4 w-8 h-8 rounded-full hover:bg-stone-100 flex items-center justify-center text-stone-400 text-lg transition">
        <i class="ph ph-x"></i>
      </button>
      <div id="socialActionContent" class="text-xs"></div>
    </div>
  </div>

