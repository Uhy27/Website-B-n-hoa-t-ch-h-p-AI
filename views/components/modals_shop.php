  <!-- ================= NGĂN KÉO GIỎ HÀNG ================= -->
  <div id="cartBackdrop" onclick="toggleCartDrawer(false)"
    class="fixed inset-0 bg-stone-900/50 backdrop-blur-sm z-50 hidden transition-opacity"></div>

  <div id="cartDrawer"
    class="fixed top-0 right-0 h-full w-full max-w-md bg-white z-50 shadow-2xl transform translate-x-full transition-transform duration-300 ease-in-out flex flex-col justify-between">
    <!-- Header giỏ hàng -->
    <div class="p-4 border-b border-stone-200 flex items-center justify-between">
      <div class="flex items-center space-x-2">
        <i class="ph ph-shopping-bag text-rose-600 text-xl"></i>
        <h3 class="font-bold text-stone-900 text-base">Giỏ Hàng Của Bạn</h3>
      </div>
      <button onclick="toggleCartDrawer(false)"
        class="w-8 h-8 rounded-full hover:bg-stone-100 flex items-center justify-center text-stone-500 text-lg">
        <i class="ph ph-x"></i>
      </button>
    </div>

    <!-- Danh sách sản phẩm trong giỏ -->
    <div id="cartDrawerItems" class="p-4 flex-1 overflow-y-auto">
      <!-- Render động từ JS -->
    </div>

    <!-- Tóm tắt & Nút thanh toán -->
    <div class="p-4 bg-stone-50 border-t border-stone-200 space-y-3">
      <div id="cartPromoSuggestion" class="hidden bg-rose-50 border border-rose-200/80 rounded-xl px-3 py-2 text-[11px] text-rose-700 items-center justify-between gap-2">
        <div class="flex items-center gap-1.5 min-w-0">
          <i class="ph ph-ticket-bold text-rose-600 text-sm shrink-0"></i>
          <span id="cartPromoSuggestionText" class="truncate font-medium">Có ưu đãi đang áp dụng</span>
        </div>
        <button type="button" onclick="openCheckoutDrawer()" class="text-[11px] font-bold text-rose-700 underline shrink-0 hover:text-rose-900">Chọn mã</button>
      </div>
      <div class="space-y-1 text-xs text-stone-600">
        <div class="flex justify-between">
          <span>Tạm tính:</span>
          <span id="cartSubtotal" class="font-bold text-stone-900">0₫</span>
        </div>
        <div id="cartDiscountRow" class="hidden justify-between text-rose-600">
          <span>Giảm giá (<span id="cartVoucherCodeLabel" class="font-mono font-bold"></span>):</span>
          <span id="cartDiscountAmount" class="font-bold">-0₫</span>
        </div>
        <div class="flex justify-between text-emerald-600">
          <span>Băng rôn & Thiệp chúc mừng:</span>
          <span class="font-bold">Miễn phí (0₫)</span>
        </div>
        <div class="flex justify-between text-emerald-600">
          <span>Chụp ảnh trước khi giao:</span>
          <span class="font-bold">Miễn phí (0₫)</span>
        </div>
        <div class="flex justify-between text-sm pt-2 border-t border-stone-200 text-stone-900 font-bold">
          <span>Tổng thanh toán:</span>
          <span id="cartTotal" class="text-rose-600 text-base">0₫</span>
        </div>
      </div>

      <button onclick="openCheckoutDrawer()"
        class="w-full py-3.5 bg-rose-600 hover:bg-rose-700 text-white rounded-xl font-bold text-sm shadow-lg shadow-rose-600/30 transition flex items-center justify-center space-x-2">
        <span>Tiến Hành Đặt Hoa Ngay</span>
        <i class="ph ph-arrow-right-bold"></i>
      </button>
    </div>
  </div>

  <!-- ================= MODAL QUICK VIEW SẢN PHẨM ================= -->
  <div id="quickViewModal" class="fixed inset-0 z-50 hidden flex items-center justify-center p-4">
    <div onclick="closeQuickView()" class="fixed inset-0 modal-backdrop"></div>
    <div
      class="relative bg-white rounded-3xl max-w-4xl w-full max-h-[92vh] overflow-y-auto shadow-2xl z-10 border border-stone-100">
      <button onclick="closeQuickView()"
        class="absolute top-4 right-4 z-20 w-10 h-10 rounded-full bg-stone-100 hover:bg-stone-200 text-stone-600 flex items-center justify-center text-xl transition">
        <i class="ph ph-x"></i>
      </button>
      <div id="quickViewContent">
        <!-- Render động từ js/app.js -->
      </div>
    </div>
  </div>

  <!-- ================= MODAL / TRANG CHI TIẾT SẢN PHẨM ĐẦY ĐỦ ================= -->
  <div id="productDetailModal" class="fixed inset-0 z-[52] hidden flex items-center justify-center p-3 sm:p-5">
    <div onclick="closeProductDetailModal()" class="fixed inset-0 modal-backdrop"></div>
    <div class="relative bg-white rounded-3xl max-w-5xl w-full max-h-[94vh] overflow-y-auto shadow-2xl z-10 border border-stone-200">
      <button onclick="closeProductDetailModal()"
        class="sticky top-4 float-right mr-4 mt-4 z-20 w-10 h-10 rounded-full bg-stone-100 hover:bg-stone-200 text-stone-700 flex items-center justify-center text-xl transition shadow-sm">
        <i class="ph ph-x"></i>
      </button>
      <div id="productDetailContent" class="p-6 sm:p-8">
        <!-- Render động qua js/app.js -->
      </div>
    </div>
  </div>

  <!-- ================= MODAL LIGHTBOX XEM ẢNH ĐÁNH GIÁ THỰC TẾ ================= -->
  <div id="reviewImageLightbox"
    class="fixed inset-0 z-[60] hidden flex items-center justify-center bg-black/85 backdrop-blur-sm p-4"
    onclick="closeReviewLightbox()">
    <button type="button" onclick="closeReviewLightbox()"
      class="absolute top-4 right-4 text-white hover:text-rose-400 text-2xl p-2 transition">
      <i class="ph ph-x-bold"></i>
    </button>
    <div class="relative max-w-3xl max-h-[90vh] flex flex-col items-center" onclick="event.stopPropagation()">
      <img id="reviewLightboxImg" src="" alt="Ảnh hoa thực tế từ khách hàng"
        class="max-w-full max-h-[82vh] rounded-2xl object-contain shadow-2xl border border-white/20" />
      <span id="reviewLightboxCaption" class="mt-2 text-xs text-stone-300 font-medium text-center">Ảnh hoa thực tế chụp
        bởi khách hàng đã mua</span>
    </div>
  </div>

  <!-- ================= MODAL CHECKOUT / ĐẶT HÀNG THUẦN VIỆT ================= -->
  <div id="checkoutModal" class="fixed inset-0 z-50 hidden flex items-center justify-center p-4">
    <div onclick="closeCheckoutModal()" class="fixed inset-0 modal-backdrop"></div>
    <div
      class="relative bg-white rounded-3xl max-w-2xl w-full max-h-[92vh] overflow-y-auto shadow-2xl z-10 p-6 sm:p-8 border border-stone-100">
      <div class="flex items-center justify-between pb-4 border-b border-stone-200 mb-6">
        <div>
          <h3 class="font-serif-title text-2xl font-bold text-stone-900">Thông Tin Đặt Hoa</h3>
          <p class="text-xs text-stone-500">Bloomora Florist cam kết bảo mật thông tin & gửi ảnh hoa trước khi giao</p>
        </div>
        <button onclick="closeCheckoutModal()"
          class="w-8 h-8 rounded-full hover:bg-stone-100 flex items-center justify-center text-stone-500 text-lg">
          <i class="ph ph-x"></i>
        </button>
      </div>

      <form onsubmit="handleCheckoutSubmit(event)" class="space-y-5">

        <!-- Nhóm 1: Người gửi -->
        <div class="bg-stone-50 p-4 rounded-2xl border border-stone-200 space-y-3">
          <div class="flex items-center justify-between">
            <span class="text-xs font-bold uppercase tracking-wider text-stone-700 flex items-center">
              <i class="ph ph-user text-rose-600 mr-1.5 text-base"></i> Thông tin người đặt hoa
            </span>
            <label class="flex items-center space-x-1.5 text-xs text-rose-600 font-semibold cursor-pointer">
              <input type="checkbox" name="isAnonymous" class="rounded text-rose-600 focus:ring-rose-500">
              <span>Gửi tặng ẩn danh (Bí mật người gửi)</span>
            </label>
          </div>

          <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
              <label class="block text-[11px] font-medium text-stone-600 mb-1">Họ tên của bạn</label>
              <input type="text" name="senderName" placeholder="Nguyễn Văn A"
                class="w-full text-xs px-3 py-2 bg-white border border-stone-300 rounded-xl focus:ring-2 focus:ring-rose-500 focus:outline-none" />
            </div>
            <div>
              <label class="block text-[11px] font-medium text-stone-600 mb-1">Số điện thoại nhận ảnh hoa</label>
              <input type="tel" name="senderPhone" placeholder="0912 345 678"
                class="w-full text-xs px-3 py-2 bg-white border border-stone-300 rounded-xl focus:ring-2 focus:ring-rose-500 focus:outline-none" />
            </div>
          </div>
        </div>

        <!-- Nhóm 2: Người nhận hoa -->
        <div class="bg-stone-50 p-4 rounded-2xl border border-stone-200 space-y-3">
          <span class="text-xs font-bold uppercase tracking-wider text-stone-700 flex items-center">
            <i class="ph ph-map-pin text-rose-600 mr-1.5 text-base"></i> Thông tin người nhận hoa
          </span>

          <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
              <label class="block text-[11px] font-medium text-stone-600 mb-1">Tên người nhận <span
                  class="text-rose-600">*</span></label>
              <input type="text" name="receiverName" required placeholder="Chị Mai Hương"
                class="w-full text-xs px-3 py-2 bg-white border border-stone-300 rounded-xl focus:ring-2 focus:ring-rose-500 focus:outline-none" />
            </div>
            <div>
              <label class="block text-[11px] font-medium text-stone-600 mb-1">Số điện thoại người nhận <span
                  class="text-rose-600">*</span></label>
              <input type="tel" name="receiverPhone" required placeholder="0988 765 432"
                class="w-full text-xs px-3 py-2 bg-white border border-stone-300 rounded-xl focus:ring-2 focus:ring-rose-500 focus:outline-none" />
            </div>
          </div>

          <div>
            <label class="block text-[11px] font-medium text-stone-600 mb-1">Địa chỉ chi tiết (Số nhà, Tên đường, Tòa
              nhà, Phường/Quận) <span class="text-rose-600">*</span></label>
            <input type="text" name="address" required placeholder="Tầng 12 Tòa Bitexco, Q.1, TP. Hồ Chí Minh"
              class="w-full text-xs px-3 py-2 bg-white border border-stone-300 rounded-xl focus:ring-2 focus:ring-rose-500 focus:outline-none" />
          </div>

          <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
              <label class="block text-[11px] font-medium text-stone-600 mb-1">Ngày giao hoa</label>
              <input type="date" name="deliveryDate" id="checkoutDeliveryDate"
                class="w-full text-xs px-3 py-2 bg-white border border-stone-300 rounded-xl focus:ring-2 focus:ring-rose-500 focus:outline-none" />
            </div>
            <div>
              <label class="block text-[11px] font-medium text-stone-600 mb-1">Khung giờ giao hoa</label>
              <select name="deliveryTime"
                class="w-full text-xs px-3 py-2 bg-white border border-stone-300 rounded-xl focus:ring-2 focus:ring-rose-500 focus:outline-none">
                <option value="Hỏa tốc 60-90 phút">⚡ Hỏa tốc ngay trong 60-90 phút</option>
                <option value="Sáng (08:00 - 11:30)">Buổi sáng (08:00 - 11:30)</option>
                <option value="Trưa (11:30 - 14:00)">Buổi trưa (11:30 - 14:00)</option>
                <option value="Chiều (14:00 - 17:30)">Buổi chiều (14:00 - 17:30)</option>
                <option value="Tối (17:30 - 20:30)">Buổi tối (17:30 - 20:30)</option>
              </select>
            </div>
          </div>
        </div>

        <!-- Nhóm 3: Lời chúc Băng rôn / Thiệp -->
        <div class="bg-stone-50 p-4 rounded-2xl border border-stone-200 space-y-2">
          <span class="text-xs font-bold uppercase tracking-wider text-stone-700 flex items-center justify-between">
            <span class="flex items-center"><i class="ph ph-chats-circle text-rose-600 mr-1.5 text-base"></i> Lời chúc
              in Băng rôn hoặc Viết Thiệp</span>
            <span class="text-[10px] text-emerald-600 bg-emerald-50 px-2 py-0.5 rounded font-semibold">Miễn phí
              100%</span>
          </span>
          <textarea name="bannerMessage" rows="2"
            placeholder="Ví dụ: Chúc mừng khai trương hồng phát - Công ty BĐS An Khang kính tặng..."
            class="w-full text-xs px-3 py-2 bg-white border border-stone-300 rounded-xl focus:ring-2 focus:ring-rose-500 focus:outline-none"></textarea>
        </div>

        <!-- Nhóm 4: Phương thức thanh toán chuẩn thuần Việt -->
        <div class="space-y-2">
          <span class="text-xs font-bold uppercase tracking-wider text-stone-700 block">Phương thức thanh toán</span>
          <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
            <!-- VietQR -->
            <label
              class="flex items-center p-3 border border-stone-200 rounded-xl cursor-pointer hover:border-rose-500 bg-white transition text-xs">
              <input type="radio" name="paymentMethod" value="vietqr" checked
                class="text-rose-600 focus:ring-rose-500 mr-2">
              <div>
                <span class="font-bold text-sky-600 block">VietQR Ngân Hàng</span>
                <span class="text-[10px] text-stone-400">Chuyển khoản QR 24/7</span>
              </div>
            </label>

            <!-- VNPay -->
            <label
              class="flex items-center p-3 border border-stone-200 rounded-xl cursor-pointer hover:border-rose-500 bg-white transition text-xs">
              <input type="radio" name="paymentMethod" value="vnpay" class="text-rose-600 focus:ring-rose-500 mr-2">
              <div>
                <span class="font-bold text-blue-700 block">Cổng VNPay</span>
                <span class="text-[10px] text-stone-400">ATM / VNPAY-QR / Thẻ</span>
              </div>
            </label>

            <!-- MoMo -->
            <label
              class="flex items-center p-3 border border-stone-200 rounded-xl cursor-pointer hover:border-rose-500 bg-white transition text-xs">
              <input type="radio" name="paymentMethod" value="momo" class="text-rose-600 focus:ring-rose-500 mr-2">
              <div>
                <span class="font-bold text-pink-600 block">Ví MoMo</span>
                <span class="text-[10px] text-stone-400">Thanh toán ví MoMo</span>
              </div>
            </label>

            <!-- COD -->
            <label
              class="flex items-center p-3 border border-stone-200 rounded-xl cursor-pointer hover:border-rose-500 bg-white transition text-xs">
              <input type="radio" name="paymentMethod" value="cod" class="text-rose-600 focus:ring-rose-500 mr-2">
              <div>
                <span class="font-bold text-stone-800 block">Tiền mặt (COD)</span>
                <span class="text-[10px] text-stone-400">Trả khi nhận hoa</span>
              </div>
            </label>
          </div>
        </div>

        <!-- Khuyến mãi & Mã giảm giá -->
        <div class="bg-rose-50/60 border border-rose-200/80 rounded-2xl p-4 space-y-3">
          <div class="flex items-center justify-between">
            <h4 class="text-xs font-bold text-rose-700 uppercase tracking-wider flex items-center gap-1.5">
              <i class="ph ph-ticket-bold text-sm"></i>
              <span>Khuyến Mãi &amp; Mã Giảm Giá</span>
            </h4>
            <span id="activePromotionsCountBadge" class="hidden text-[11px] font-semibold bg-white text-rose-600 border border-rose-200 px-2 py-0.5 rounded-full"></span>
          </div>

          <div class="flex gap-2">
            <input type="text" id="voucherCodeInput" placeholder="Nhập mã giảm giá (VD: BLOOM10)"
              class="flex-1 rounded-xl border border-stone-200 bg-white px-3 py-2 text-xs font-mono uppercase focus:ring-2 focus:ring-rose-500 focus:border-rose-500 outline-none"
              onkeydown="if(event.key==='Enter'){event.preventDefault();applyVoucherCode();}">
            <button type="button" id="voucherApplyBtn" onclick="applyVoucherCode()"
              class="px-4 py-2 bg-rose-600 hover:bg-rose-700 text-white rounded-xl text-xs font-bold transition shrink-0">
              Áp dụng
            </button>
            <button type="button" id="voucherClearBtn" onclick="clearAppliedVoucher()"
              class="hidden px-3 py-2 bg-stone-200 hover:bg-stone-300 text-stone-700 rounded-xl text-xs font-bold transition shrink-0">
              Bỏ mã
            </button>
          </div>

          <div id="voucherFeedback" class="hidden text-xs rounded-xl px-3 py-2 font-medium"></div>

          <div id="activePromotionsWrapper" class="space-y-2">
            <p class="text-[11px] text-stone-500 font-medium">Ưu đãi khả dụng hôm nay (nhấn để áp dụng):</p>
            <div id="activePromotionsContainer" class="grid grid-cols-1 sm:grid-cols-2 gap-2 max-h-44 overflow-y-auto pr-0.5">
              <div class="text-xs text-stone-400 col-span-full py-1">Đang tải chương trình khuyến mãi...</div>
            </div>
          </div>
        </div>

        <!-- Tóm tắt & Xác nhận -->
        <div class="pt-4 border-t border-stone-200 space-y-3">
          <div id="checkoutOrderItemsPreview" class="bg-stone-50 border border-stone-200/80 rounded-xl p-3 space-y-2 max-h-48 overflow-y-auto text-xs">
            <!-- Render danh sách sản phẩm trong đơn qua js/app.js -->
          </div>
          <div class="bg-stone-50 border border-stone-200/80 rounded-xl p-3 space-y-1.5 text-xs text-stone-600">
            <div class="flex justify-between">
              <span>Tạm tính (trước giảm):</span>
              <span id="checkoutSubtotal" class="font-semibold text-stone-900">0₫</span>
            </div>
            <div class="flex justify-between">
              <span>Phí giao hoa hỏa tốc:</span>
              <span class="font-semibold text-emerald-600">Miễn phí (0₫)</span>
            </div>
            <div id="checkoutDiscountRow" class="hidden justify-between text-rose-600">
              <span>Giảm giá (<span id="checkoutVoucherLabel" class="font-mono font-bold"></span>):</span>
              <span id="checkoutDiscountAmount" class="font-bold">-0₫</span>
            </div>
          </div>

          <div class="flex items-center justify-between">
            <div>
              <span class="text-xs text-stone-400 block">Tổng thanh toán:</span>
              <span id="checkoutSummaryTotal" class="text-xl font-extrabold text-rose-600 font-serif-title">0₫</span>
            </div>

            <button type="submit"
              class="py-3 px-8 bg-rose-600 hover:bg-rose-700 text-white rounded-xl font-bold text-sm shadow-lg shadow-rose-600/30 transition flex items-center space-x-2">
              <i class="ph ph-check-circle-bold text-base"></i>
              <span>Hoàn Tất Đặt Hoa</span>
            </button>
          </div>
        </div>

      </form>
    </div>
  </div>

  <!-- ================= MODAL ORDER SUCCESS & VIETQR DỘNG ================= -->
  <div id="orderSuccessModal" class="fixed inset-0 z-50 hidden flex items-center justify-center p-4">
    <div onclick="closeOrderSuccessModal()" class="fixed inset-0 modal-backdrop"></div>
    <div
      class="relative bg-white rounded-3xl max-w-xl w-full max-h-[92vh] overflow-y-auto shadow-2xl z-10 border border-stone-100">
      <div id="orderSuccessContent">
        <!-- Render mã VietQR động từ js/app.js -->
      </div>
    </div>
  </div>

  <!-- ================= MODAL LỊCH SỬ ĐƠN HÀNG CỦA TÔI (MY ORDERS) ================= -->
  <div id="myOrdersModal" class="fixed inset-0 z-50 hidden flex items-center justify-center p-4">
    <div onclick="closeMyOrdersModal()" class="fixed inset-0 modal-backdrop"></div>
    <div
      class="relative bg-white rounded-3xl max-w-2xl w-full max-h-[92vh] overflow-y-auto shadow-2xl z-10 p-6 sm:p-8 border border-stone-100">
      <div class="flex items-center justify-between pb-4 border-b border-stone-200">
        <div>
          <h3 class="font-serif-title text-2xl font-bold text-stone-900">Lịch Sử Đơn Hàng Của Tôi</h3>
          <p class="text-xs text-stone-500">Xem lại các đơn hoa bạn đã đặt và tiến độ giao nhận</p>
        </div>
        <button onclick="closeMyOrdersModal()"
          class="w-8 h-8 rounded-full hover:bg-stone-100 flex items-center justify-center text-stone-500 text-lg">
          <i class="ph ph-x"></i>
        </button>
      </div>

      <div id="myOrdersList" class="mt-5 space-y-4">
        <!-- Render động từ js/app.js -->
        <div class="py-12 text-center text-stone-400 text-xs">
          <i class="ph ph-spinner animate-spin text-2xl block mb-2 text-rose-600"></i>
          Đang tải danh sách đơn hàng...
        </div>
      </div>
    </div>
  </div>

  <!-- ================= MODAL TRA CỨU ĐƠN HÀNG (ORDER TRACKING) ================= -->
  <div id="orderTrackingModal" class="fixed inset-0 z-50 hidden flex items-center justify-center p-4">
    <div onclick="closeOrderTrackingModal()" class="fixed inset-0 modal-backdrop"></div>
    <div
      class="relative bg-white rounded-3xl max-w-xl w-full max-h-[92vh] overflow-y-auto shadow-2xl z-10 p-6 sm:p-8 border border-stone-100">
      <div class="flex items-center justify-between pb-4 border-b border-stone-200">
        <div>
          <h3 class="font-serif-title text-2xl font-bold text-stone-900">Tra Cứu Tiến Độ Đơn Hoa</h3>
          <p class="text-xs text-stone-500">Xem trực tiếp quy trình cắm hoa & shipper giao hàng</p>
        </div>
        <button onclick="closeOrderTrackingModal()"
          class="w-8 h-8 rounded-full hover:bg-stone-100 flex items-center justify-center text-stone-500 text-lg">
          <i class="ph ph-x"></i>
        </button>
      </div>

      <div class="mt-5">
        <div class="flex space-x-2">
          <input type="text" id="trackingInput" placeholder="Nhập mã đơn hàng (Ví dụ: BL89241)..."
            class="flex-1 text-xs px-3.5 py-2.5 bg-stone-50 border border-stone-300 rounded-xl focus:ring-2 focus:ring-rose-500 focus:outline-none font-mono" />
          <button onclick="lookupOrder()"
            class="px-5 py-2.5 bg-stone-900 hover:bg-black text-white rounded-xl text-xs font-bold transition flex items-center space-x-1">
            <i class="ph ph-magnifying-glass"></i>
            <span>Tra cứu</span>
          </button>
        </div>

        <div id="trackingResult">
          <div class="py-12 text-center text-stone-400 text-xs">
            <i class="ph ph-truck text-3xl block mb-2 text-stone-300"></i>
            Nhập mã đơn hàng hoặc số điện thoại để xem trực quan hành trình hoa tươi.
          </div>
        </div>
      </div>
    </div>
  </div>

