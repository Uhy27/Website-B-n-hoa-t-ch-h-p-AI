function openOrderTracking(orderId = '') {
  closeOrderSuccessModal();
  const modal = document.getElementById('orderTrackingModal');
  if (!modal) return;

  const inputEl = document.getElementById('trackingInput');
  if (inputEl && orderId) {
    inputEl.value = orderId;
  }

  modal.classList.remove('hidden');
  document.body.classList.add('overflow-hidden');
  updateFloatingActionsVisibility();

  if (orderId) {
    lookupOrder(orderId);
  }
}

function closeOrderTrackingModal() {
  const modal = document.getElementById('orderTrackingModal');
  if (modal) {
    modal.classList.add('hidden');
    document.body.classList.remove('overflow-hidden');
    updateFloatingActionsVisibility();
  }
}

async function lookupOrder(orderId) {
  const id = orderId || (document.getElementById('trackingInput') ? document.getElementById('trackingInput').value.trim() : '');
  const resultContainer = document.getElementById('trackingResult');
  if (!resultContainer) return;

  if (!id) {
    showToast('Vui lòng nhập mã đơn hàng!', 'warning');
    return;
  }

  resultContainer.innerHTML = `
    <div class="py-8 text-center text-stone-400 text-xs">
      <div class="w-8 h-8 border-3 border-rose-600 border-t-transparent rounded-full animate-spin mx-auto mb-2"></div>
      Đang kiểm tra dữ liệu đơn hàng...
    </div>
  `;

  try {
    const res = await fetch(`api/tracking.php?code=${encodeURIComponent(id)}`);
    const json = await res.json();

    if (json.success && json.data) {
      renderTrackingResult(json.data.order, json.data.items, json.data.history, json.data.payment || null);
      return;
    }
  } catch (e) {
    console.warn('Lỗi gọi API Tracking, dùng fallback demo:', e);
  }

  // Fallback nếu không tìm thấy trong DB
  resultContainer.innerHTML = `
    <div class="mt-4 p-4 bg-rose-50 border border-rose-200 rounded-xl text-center text-xs text-rose-700">
      Không tìm thấy đơn hàng với mã: <strong>${id}</strong>. Vui lòng kiểm tra lại mã trên hóa đơn hoặc tin nhắn SMS/Zalo.
    </div>
  `;
}

function formatOrderItemMetaHtml(it) {
  let cust = it.customization_json;
  if (typeof cust === 'string' && cust.trim()) {
    try { cust = JSON.parse(cust); } catch (e) { cust = null; }
  }
  const bits = [];
  if (it.variant_name) {
    bits.push(`<span class="inline-block px-1.5 py-0.5 bg-purple-50 text-purple-700 border border-purple-200 rounded text-[10px] font-semibold">${escapeHtml(it.variant_name)}</span>`);
  }
  if (cust && typeof cust === 'object') {
    if (cust.ribbonText) bits.push(`<span class="text-[10px] text-stone-500">Thiệp/Băng rôn: "${escapeHtml(cust.ribbonText)}"</span>`);
    if (cust.packNote) bits.push(`<span class="text-[10px] text-stone-500">Ghi chú: ${escapeHtml(cust.packNote)}</span>`);
    if (Array.isArray(cust.addons) && cust.addons.length > 0) {
      bits.push(`<span class="text-[10px] text-rose-600">Quà kèm: ${cust.addons.map(a => escapeHtml(a.name || a)).join(', ')}</span>`);
    }
  }
  return bits.length > 0 ? `<div class="mt-0.5 flex flex-wrap items-center gap-1.5">${bits.join('')}</div>` : '';
}

function getPaymentMethodDisplayLabel(method) {
  const labels = {
    vietqr: 'Chuyển khoản VietQR',
    bank_transfer: 'Chuyển khoản ngân hàng',
    vnpay: 'Cổng VNPay',
    momo: 'Ví MoMo',
    cod: 'Tiền mặt (COD)'
  };
  return labels[method] || (method || 'Chuyển khoản');
}

function renderTrackingResult(order, items, history, payment = null) {
  const resultContainer = document.getElementById('trackingResult');
  if (!resultContainer) return;

  const orderItems = Array.isArray(items) ? items : (Array.isArray(order.items) ? order.items : []);
  const pay = payment || {};
  const payStatus = pay.status || order.payment_status || 'pending';
  const payMethod = pay.payment_method || order.payment_method || 'cod';
  const payCode = pay.payment_code || '';
  const txRef = pay.transaction_reference || '';
  const providerTxId = pay.provider_transaction_id || '';
  const paidAt = pay.paid_at || order.payment_confirmed_at || '';
  const payBadge = getPaymentStatusBadgeInfo(payStatus);

  const STATUS_STEPS = [
    { key: 'received', title: '1. Đã tiếp nhận & Xác nhận đơn', desc: 'Hệ thống đã ghi nhận đơn hàng hợp lệ và thông báo cho Florist Bloomora.' },
    { key: 'preparing', title: '2. Nghệ nhân đang cắm hoa', desc: 'Hoa tươi tuyển chọn loại 1 Đà Lạt, in băng rôn vi tính.' },
    { key: 'photo_ready', title: '3. Đã chụp ảnh hoa thật', desc: 'Ảnh thực tế hoa cắm xong đã được gửi cho bạn duyệt.' },
    { key: 'delivering', title: '4. Shipper đang đi giao hoa', desc: `Đang vận chuyển hỏa tốc đến ${order.receiver_address}.` },
    { key: 'completed', title: '5. Đã giao thành công', desc: 'Hoa đã trao tận tay người nhận với nụ cười trọn vẹn.' }
  ];

  const normalizedStepKey = order.order_status === 'confirmed' ? 'received' : order.order_status;
  let activeIdx = STATUS_STEPS.findIndex(s => s.key === normalizedStepKey);
  let headerBadge = { text: STATUS_STEPS[activeIdx] ? STATUS_STEPS[activeIdx].title : order.order_status, cls: 'bg-amber-100 text-amber-800', dot: 'bg-amber-500 animate-ping' };
  if (order.order_status === 'pending_payment') {
    activeIdx = -1;
    headerBadge = { text: 'Chờ thanh toán trực tuyến', cls: 'bg-amber-100 text-amber-800', dot: 'bg-amber-500 animate-ping' };
  } else if (order.order_status === 'confirmed') {
    activeIdx = 0;
    headerBadge = { text: 'Đã xác nhận thanh toán', cls: 'bg-emerald-100 text-emerald-800', dot: 'bg-emerald-500' };
  } else if (order.order_status === 'cancelled') {
    activeIdx = -1;
    headerBadge = { text: 'Đơn hàng đã hủy', cls: 'bg-rose-100 text-rose-800', dot: 'bg-rose-500' };
  } else if (order.order_status === 'completed') {
    headerBadge = { text: '5. Đã giao thành công', cls: 'bg-emerald-100 text-emerald-800', dot: 'bg-emerald-500' };
  }

  const canPayOrRetry = order.order_status !== 'cancelled' && payMethod !== 'cod' && ['pending', 'processing', 'failed', 'expired', 'cancelled'].includes(payStatus);

  resultContainer.innerHTML = `
    <div class="mt-6 border-t border-gray-100 pt-6">
      <div class="flex flex-wrap items-center justify-between gap-2 mb-4">
        <div>
          <span class="text-xs text-gray-500">Mã đơn hàng:</span>
          <h4 class="text-base font-bold text-gray-900 font-mono">${escapeHtml(order.order_code)}</h4>
        </div>
        <span class="px-3 py-1 ${headerBadge.cls} rounded-full text-xs font-semibold flex items-center">
          <span class="w-2 h-2 rounded-full ${headerBadge.dot} mr-2"></span>
          ${escapeHtml(headerBadge.text)}
        </span>
      </div>

      <!-- Khối thông tin thanh toán trực tuyến / COD -->
      <div class="mb-4 bg-white border border-stone-200 rounded-xl p-3.5 text-xs space-y-1.5">
        <div class="flex flex-wrap items-center justify-between gap-2 pb-1.5 border-b border-stone-100">
          <span class="text-[10px] font-bold uppercase tracking-wider text-stone-400">Thông Tin Thanh Toán</span>
          <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold border ${payBadge.cls}">${escapeHtml(payBadge.text)}</span>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-1.5 text-[11px] text-stone-600 pt-1">
          <p>Phương thức: <strong class="text-stone-900">${escapeHtml(getPaymentMethodDisplayLabel(payMethod))}</strong></p>
          <p class="sm:text-right">Tổng tiền: <strong class="text-rose-600 font-mono">${formatCurrency(pay.amount || order.total_amount)}</strong></p>
          ${txRef ? `<p>Mã tham chiếu: <span class="font-mono font-semibold text-stone-800">${escapeHtml(txRef)}</span></p>` : ''}
          ${providerTxId ? `<p class="sm:text-right">Mã GD cổng: <span class="font-mono font-semibold text-emerald-700">${escapeHtml(providerTxId)}</span></p>` : ''}
          ${paidAt ? `<p>Xác nhận lúc: <span class="text-stone-800">${escapeHtml(paidAt)}</span></p>` : ''}
          ${Number(pay.refunded_amount || 0) > 0 ? `<p class="sm:text-right text-purple-700 font-semibold">Đã hoàn tiền: ${formatCurrency(pay.refunded_amount)}</p>` : ''}
        </div>
        ${canPayOrRetry ? `
          <div class="pt-2 border-t border-stone-100 flex flex-wrap items-center justify-between gap-2">
            <span class="text-[11px] text-amber-700">Đơn đang chờ hoàn tất thanh toán để chuyển nghệ nhân cắm hoa.</span>
            <button type="button" onclick="closeOrderTrackingModal(); openPaymentModalByCode('${escapeHtml(payCode || order.order_code)}');" class="px-3 py-1.5 bg-rose-600 hover:bg-rose-700 text-white rounded-lg text-[11px] font-bold transition shadow-sm">
              ${['pending', 'processing'].includes(payStatus) ? 'Thanh Toán / Xem Mã QR' : 'Thanh Toán Lại'}
            </button>
          </div>
        ` : ''}
      </div>

      ${orderItems.length > 0 ? `
        <div class="mb-5 bg-stone-50 border border-stone-200/80 rounded-xl p-3 space-y-1.5">
          <span class="text-[10px] font-bold uppercase text-stone-400 block">Sản phẩm đã đặt</span>
          ${orderItems.map(it => `
            <div class="flex items-start justify-between gap-2 text-xs py-1 border-b border-stone-100 last:border-0">
              <div>
                <span class="text-stone-800 font-medium">${escapeHtml(it.product_name)} <strong class="text-rose-600 font-mono">x${it.quantity}</strong></span>
                ${formatOrderItemMetaHtml(it)}
              </div>
              <span class="font-mono font-semibold text-stone-900 shrink-0">${formatCurrency(it.total_price)}</span>
            </div>
          `).join('')}
        </div>
      ` : ''}

      <!-- Trực quan tiến trình 5 bước -->
      <div class="relative pl-6 space-y-6 before:absolute before:left-2 before:top-2 before:bottom-2 before:w-0.5 before:bg-rose-200">
        ${STATUS_STEPS.map((step, idx) => {
          const isPassed = idx <= activeIdx;
          const isCurrent = idx === activeIdx;

          return `
            <div class="relative flex items-start space-x-3 ${!isPassed ? 'opacity-40' : ''}">
              <div class="absolute -left-6 w-4 h-4 rounded-full ${
                isCurrent ? 'bg-amber-500 ring-4 ring-amber-100 animate-pulse' : 
                isPassed ? 'bg-emerald-500 ring-4 ring-white' : 
                'bg-gray-300 ring-4 ring-white'
              }"></div>
              <div>
                <h5 class="text-xs font-bold ${isCurrent ? 'text-amber-700' : 'text-gray-900'}">${escapeHtml(step.title)}</h5>
                <p class="text-[11px] text-gray-500">${escapeHtml(step.desc)}</p>
                
                ${step.key === 'photo_ready' && order.photo_proof ? `
                  <div class="mt-2">
                    <span class="text-[10px] font-bold text-rose-600 block mb-1">Ảnh hoa thực tế đã cắm:</span>
                    <a href="${escapeHtml(order.photo_proof)}" target="_blank" rel="noopener noreferrer" class="block w-24 h-24 rounded-lg overflow-hidden border border-rose-300 shadow hover:opacity-90 transition">
                      <img src="${escapeHtml(order.photo_proof)}" alt="Ảnh hoa thực tế" class="w-full h-full object-cover" />
                    </a>
                  </div>
                ` : ''}
              </div>
            </div>
          `;
        }).join('')}
      </div>
    </div>
  `;
}

function renderReviews() {
  const container = document.getElementById('reviewsContainer');
  if (!container || typeof REVIEWS_DATA === 'undefined') return;

  container.innerHTML = REVIEWS_DATA.map(rev => `
    <div class="bg-white p-6 rounded-2xl border border-gray-100 shadow-sm flex flex-col justify-between">
      <div>
        <div class="flex items-center space-x-1 text-amber-400 mb-3">
          ${Array(rev.rating).fill('<i class="ph ph-star-fill text-sm"></i>').join('')}
        </div>
        <p class="text-gray-700 text-sm leading-relaxed mb-4 italic">
          "${rev.comment}"
        </p>
      </div>

      <div class="flex items-center space-x-3 pt-4 border-t border-gray-100">
        <img src="${rev.avatar}" alt="${rev.name}" class="w-10 h-10 rounded-full object-cover border border-rose-100" />
        <div>
          <h5 class="text-sm font-bold text-gray-900">${rev.name}</h5>
          <span class="text-xs text-gray-400">${rev.location} • <strong class="text-rose-500">${rev.product}</strong></span>
        </div>
      </div>
    </div>
  `).join('');
}

function showToast(message, type = 'info') {
  let toastContainer = document.getElementById('toastContainer');
  if (!toastContainer) {
    toastContainer = document.createElement('div');
    toastContainer.id = 'toastContainer';
    toastContainer.className = 'fixed top-5 left-1/2 transform -translate-x-1/2 z-[9999] flex flex-col items-center space-y-2 pointer-events-none';
    document.body.appendChild(toastContainer);
  }

  const toast = document.createElement('div');
  const bgClass = type === 'success' ? 'bg-gray-900 text-white' : type === 'warning' ? 'bg-amber-600 text-white' : 'bg-rose-600 text-white';
  const icon = type === 'success' ? 'ph-check-circle-fill' : type === 'warning' ? 'ph-warning-fill' : 'ph-info-fill';

  toast.className = `toast-animate px-4 py-3 rounded-xl shadow-xl flex items-center space-x-2 text-xs font-semibold pointer-events-auto ${bgClass}`;
  toast.innerHTML = `
    <i class="ph ${icon} text-base"></i>
    <span>${message}</span>
  `;

  toastContainer.appendChild(toast);

  setTimeout(() => {
    toast.style.opacity = '0';
    toast.style.transition = 'opacity 0.3s ease';
    setTimeout(() => toast.remove(), 300);
  }, 2800);
}

function setupEventListeners() {
  const searchInput = document.getElementById('searchInput');
  let debounceTimeout;
  if (searchInput) {
    searchInput.addEventListener('input', (e) => {
      clearTimeout(debounceTimeout);
      debounceTimeout = setTimeout(() => {
        AppState.searchQuery = e.target.value;
        fetchProducts();
      }, 300);
    });
  }

  const heroSearchBtn = document.getElementById('heroSearchBtn');
  if (heroSearchBtn) {
    heroSearchBtn.addEventListener('click', () => {
      const occEl = document.getElementById('heroOccasionSelect');
      const budgetEl = document.getElementById('heroBudgetSelect');

      if (occEl && occEl.value !== 'all') {
        AppState.category = occEl.value;
        renderCategories();
      }
      if (budgetEl && budgetEl.value !== 'all') {
        AppState.priceRange = budgetEl.value;
      }
      fetchProducts();

      const productsSection = document.getElementById('productsSection');
      if (productsSection) {
        productsSection.scrollIntoView({ behavior: 'smooth' });
      }
    });
  }

  const sortSelect = document.getElementById('sortSelect');
  if (sortSelect) {
    sortSelect.addEventListener('change', (e) => {
      AppState.sortBy = e.target.value;
      fetchProducts();
    });
  }

  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') {
      closeQuickView();
      closeCheckoutModal();
      closeOrderSuccessModal();
      closeOrderTrackingModal();
      closeAuthModal();
      toggleCartDrawer(false);
      toggleUserDropdown(false);
    }
  });

  // Đóng dropdown khi click ra ngoài
  document.addEventListener('click', (e) => {
    const authUserArea = document.getElementById('headerAuthUser');
    if (authUserArea && !authUserArea.contains(e.target)) {
      toggleUserDropdown(false);
    }
  });
}

// ==========================================
// PHÂN HỆ XÁC THỰC TÀI KHOẢN (AUTHENTICATION)
// ==========================================

// Kiểm tra phiên đăng nhập hiện tại từ API me.php
async function checkAuthSession() {
  try {
    const res = await fetch('api/auth/me.php');
    const json = await res.json();
    if (json.success && json.isLoggedIn && json.data) {
      AppState.currentUser = json.data;
    } else {
      AppState.currentUser = null;
    }
  } catch (e) {
    AppState.currentUser = null;
  }
  updateAuthUI();
  handleSocialCallbackParams();
}

// Cập nhật giao diện Header theo trạng thái đăng nhập
function updateAuthUI() {
  const guestEl = document.getElementById('headerAuthGuest');
  const userEl = document.getElementById('headerAuthUser');
  if (!guestEl || !userEl) return;

  if (AppState.currentUser) {
    guestEl.classList.add('hidden');
    userEl.classList.remove('hidden');

    const nameEl = document.getElementById('headerUserName');
    const avatarEl = document.getElementById('headerUserAvatar');
    const dropNameEl = document.getElementById('dropdownFullName');
    const dropEmailEl = document.getElementById('dropdownEmail');
    const dropRoleBadge = document.getElementById('dropdownRoleBadge');
    const adminLink = document.getElementById('dropdownAdminLink');

    const displayName = AppState.currentUser.fullName || AppState.currentUser.email;
    if (nameEl) nameEl.textContent = displayName.split(' ').pop(); // Tên ngắn gọn
    if (avatarEl) avatarEl.textContent = displayName.charAt(0).toUpperCase();
    if (dropNameEl) dropNameEl.textContent = displayName;
    if (dropEmailEl) dropEmailEl.textContent = AppState.currentUser.email;

    if (dropRoleBadge) {
      const isStaffOrAdmin = ['admin', 'staff'].includes(AppState.currentUser.role);
      dropRoleBadge.textContent = isStaffOrAdmin ? 'Quản Trị Viên' : 'Thành Viên';
      dropRoleBadge.className = isStaffOrAdmin 
        ? 'inline-block mt-1 text-[10px] bg-amber-100 text-amber-800 font-bold px-2 py-0.5 rounded-full uppercase' 
        : 'inline-block mt-1 text-[10px] bg-rose-50 text-rose-600 font-bold px-2 py-0.5 rounded-full uppercase';
    }

    if (adminLink) {
      if (['admin', 'staff'].includes(AppState.currentUser.role)) {
        adminLink.classList.remove('hidden');
      } else {
        adminLink.classList.add('hidden');
      }
    }
  } else {
    guestEl.classList.remove('hidden');
    userEl.classList.add('hidden');
  }
}

// Bật/tắt dropdown tài khoản
function toggleUserDropdown(forceState) {
  const menu = document.getElementById('userDropdownMenu');
  if (!menu) return;
  if (typeof forceState === 'boolean') {
    menu.classList.toggle('hidden', !forceState);
  } else {
    menu.classList.toggle('hidden');
  }
}

// Mở modal Auth
function openAuthModal(tab = 'login') {
  const modal = document.getElementById('authModal');
  if (!modal) return;
  modal.classList.remove('hidden');
  document.body.classList.add('overflow-hidden');
  updateFloatingActionsVisibility();
  switchAuthTab(tab);
  clearAuthAlert();
}

// Đóng modal Auth
function closeAuthModal() {
  const modal = document.getElementById('authModal');
  if (!modal) return;
  modal.classList.add('hidden');
  document.body.classList.remove('overflow-hidden');
  updateFloatingActionsVisibility();
}

// Chuyển giữa Tab Đăng Nhập & Đăng Ký
function switchAuthTab(tab) {
  const loginForm = document.getElementById('loginForm');
  const registerForm = document.getElementById('registerForm');
  const tabLoginBtn = document.getElementById('tabLoginBtn');
  const tabRegisterBtn = document.getElementById('tabRegisterBtn');

  clearAuthAlert();

  if (tab === 'login') {
    loginForm.classList.remove('hidden');
    registerForm.classList.add('hidden');
    tabLoginBtn.className = 'flex-1 py-2 rounded-xl transition bg-white text-stone-900 shadow-sm';
    tabRegisterBtn.className = 'flex-1 py-2 rounded-xl transition text-stone-500 hover:text-stone-900';
  } else {
    loginForm.classList.add('hidden');
    registerForm.classList.remove('hidden');
    tabLoginBtn.className = 'flex-1 py-2 rounded-xl transition text-stone-500 hover:text-stone-900';
    tabRegisterBtn.className = 'flex-1 py-2 rounded-xl transition bg-white text-stone-900 shadow-sm';
  }
}

// Ẩn/hiện mật khẩu
function toggleInputVisibility(inputId, btn) {
  const input = document.getElementById(inputId);
  if (!input) return;
  const icon = btn.querySelector('i');
  if (input.type === 'password') {
    input.type = 'text';
    if (icon) icon.className = 'ph ph-eye-slash';
  } else {
    input.type = 'password';
    if (icon) icon.className = 'ph ph-eye';
  }
}

// Điền nhanh tài khoản demo
function fillDemoAccount() {
  document.getElementById('loginEmail').value = 'khachhang@gmail.com';
  document.getElementById('loginPassword').value = 'admin123';
  showAuthAlert('Đã điền tài khoản mẫu! Bấm "Đăng Nhập Ngay" để tiếp tục.', 'info');
}

function showAuthAlert(msg, type = 'error') {
  const alertBox = document.getElementById('authAlert');
  if (!alertBox) return;
  alertBox.classList.remove('hidden');
  if (type === 'success') {
    alertBox.className = 'mb-4 p-3 rounded-xl text-xs font-semibold bg-emerald-50 border border-emerald-300 text-emerald-800 block';
  } else if (type === 'info') {
    alertBox.className = 'mb-4 p-3 rounded-xl text-xs font-semibold bg-blue-50 border border-blue-300 text-blue-800 block';
  } else {
    alertBox.className = 'mb-4 p-3 rounded-xl text-xs font-semibold bg-rose-50 border border-rose-300 text-rose-800 block';
  }
  alertBox.textContent = msg;
}

function clearAuthAlert() {
  const alertBox = document.getElementById('authAlert');
  if (alertBox) alertBox.classList.add('hidden');
}

// Xử lý nộp form Đăng Nhập
async function handleCustomerLoginSubmit(e) {
  e.preventDefault();
  const form = e.target;
  const email = form.email.value.trim();
  const password = form.password.value;
  const btn = document.getElementById('loginSubmitBtn');
  const originText = btn.innerHTML;

  btn.disabled = true;
  btn.innerHTML = `<i class="ph ph-spinner animate-spin text-base"></i><span>Đang xác thực...</span>`;
  clearAuthAlert();

  try {
    const res = await fetch('api/auth/login.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ email, password })
    });
    const json = await res.json();

    if (json.success && json.data) {
      AppState.currentUser = json.data;
      updateAuthUI();
      closeAuthModal();
      showToast(`Chào mừng ${json.data.fullName || 'bạn'} quay trở lại!`, 'success');
    } else {
      showAuthAlert(json.message || 'Email hoặc mật khẩu không chính xác.');
    }
  } catch (err) {
    showAuthAlert('Lỗi kết nối máy chủ. Vui lòng thử lại!');
  } finally {
    btn.disabled = false;
    btn.innerHTML = originText;
  }
}

// Xử lý nộp form Đăng Ký
async function handleCustomerRegisterSubmit(e) {
  e.preventDefault();
  const form = e.target;
  const fullName = form.fullName.value.trim();
  const phone = form.phone.value.trim();
  const email = form.email.value.trim();
  const password = form.password.value;
  const confirmPassword = form.confirmPassword.value;
  const btn = document.getElementById('regSubmitBtn');
  const originText = btn.innerHTML;

  if (password !== confirmPassword) {
    showAuthAlert('Mật khẩu xác nhận không trùng khớp!');
    return;
  }

  if (password.length < 6) {
    showAuthAlert('Mật khẩu phải chứa ít nhất 6 ký tự!');
    return;
  }

  btn.disabled = true;
  btn.innerHTML = `<i class="ph ph-spinner animate-spin text-base"></i><span>Đang tạo tài khoản...</span>`;
  clearAuthAlert();

  try {
    const res = await fetch('api/auth/register.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ fullName, phone, email, password })
    });
    const json = await res.json();

    if (json.success && json.data) {
      AppState.currentUser = json.data;
      updateAuthUI();
      closeAuthModal();
      showToast(`Chúc mừng ${json.data.fullName}, tạo tài khoản thành công!`, 'success');
    } else {
      showAuthAlert(json.message || 'Đăng ký thất bại. Vui lòng kiểm tra lại thông tin.');
    }
  } catch (err) {
    showAuthAlert('Lỗi kết nối máy chủ. Vui lòng thử lại!');
  } finally {
    btn.disabled = false;
    btn.innerHTML = originText;
  }
}

// Xử lý Đăng Xuất
async function handleCustomerLogout() {
  try {
    await fetch('api/auth/logout.php');
  } catch (e) {}
  AppState.currentUser = null;
  updateAuthUI();
  toggleUserDropdown(false);
  closeMyOrdersModal();
  closeSocialAccountsModal();
  showToast('Đã đăng xuất tài khoản thành công!', 'info');
}

// ==========================================
// PHÂN HỆ: ĐĂNG NHẬP & LIÊN KẾT GOOGLE / FACEBOOK
// ==========================================
function startSocialLogin(provider, btnEl, intent = 'login') {
  if (!['google', 'facebook'].includes(provider)) return;
  if (btnEl) {
    btnEl.disabled = true;
    btnEl.innerHTML = `<i class="ph ph-spinner animate-spin text-base text-rose-600"></i><span>Đang chuyển hướng...</span>`;
  }
  const suffix = intent === 'link' ? '?intent=link' : '';
  window.location.href = `api/auth/${provider}.php${suffix}`;
}

function handleSocialCallbackParams() {
  const params = new URLSearchParams(window.location.search);
  const authError = params.get('auth_error');
  const socialAction = params.get('social_action');
  const provider = params.get('provider') || '';
  const email = params.get('email') || '';

  if (!authError && !socialAction) return;

  const cleanUrl = window.location.pathname + window.location.hash;
  window.history.replaceState({}, document.title, cleanUrl);

  if (authError) {
    openAuthModal('login');
    showAuthAlert(authError);
    return;
  }

  const label = provider === 'facebook' ? 'Facebook' : 'Google';
  if (socialAction === 'login_success') {
    showToast(`Đăng nhập bằng ${label} thành công!`, 'success');
  } else if (socialAction === 'linked') {
    showToast(`Đã liên kết tài khoản ${label} thành công!`, 'success');
    openSocialAccountsModal();
  } else if (socialAction === 'confirm_link') {
    openSocialConfirmLinkModal(provider, email);
  } else if (socialAction === 'complete_email') {
    openSocialCompleteEmailModal(provider);
  }
}

function closeSocialAccountsModal() {
  const m = document.getElementById('socialAccountsModal');
  if (m) m.classList.add('hidden');
}

function closeSocialActionModal() {
  const m = document.getElementById('socialActionModal');
  if (m) m.classList.add('hidden');
}

async function openSocialAccountsModal() {
  const modal = document.getElementById('socialAccountsModal');
  const body = document.getElementById('socialAccountsBody');
  if (!modal || !body) return;
  modal.classList.remove('hidden');
  body.innerHTML = `<div class="py-8 text-center text-stone-400"><i class="ph ph-spinner animate-spin text-2xl text-rose-500"></i><p class="mt-2">Đang tải thông tin liên kết...</p></div>`;

  try {
    const res = await fetch('api/auth/social_accounts.php');
    const json = await res.json();
    if (!json.success || !json.isLoggedIn) {
      body.innerHTML = `<p class="text-center text-rose-600 py-4">Vui lòng đăng nhập để quản lý liên kết tài khoản.</p>`;
      return;
    }
    renderSocialAccountsModal(json.data);
  } catch (e) {
    body.innerHTML = `<p class="text-center text-rose-600 py-4">Không thể tải dữ liệu liên kết. Vui lòng thử lại.</p>`;
  }
}

function renderSocialAccountsModal(data) {
  const body = document.getElementById('socialAccountsBody');
  if (!body) return;
  const accounts = data.accounts || {};
  const providers = [
    { key: 'google', name: 'Google', badgeClass: 'bg-rose-50 text-rose-700 border-rose-200' },
    { key: 'facebook', name: 'Facebook', badgeClass: 'bg-blue-50 text-blue-700 border-blue-200' }
  ];

  body.innerHTML = providers.map(p => {
    const info = accounts[p.key];
    const isLinked = !!(info && info.linked);
    const emailText = isLinked ? (info.email || 'Chưa có email từ nhà cung cấp') : 'Chưa liên kết với tài khoản Bloomora';
    const actionBtn = isLinked
      ? `<button type="button" onclick="unlinkSocialAccount('${p.key}')" class="px-3 py-1.5 rounded-xl border border-stone-200 hover:border-rose-300 hover:bg-rose-50 text-stone-700 hover:text-rose-700 font-semibold transition">Ngắt liên kết</button>`
      : `<button type="button" onclick="startSocialLogin('${p.key}', this, 'link')" class="px-3 py-1.5 rounded-xl bg-rose-600 hover:bg-rose-700 text-white font-semibold transition shadow-sm">Liên kết</button>`;

    return `
      <div class="flex items-center justify-between p-3.5 rounded-2xl bg-white border border-stone-200/90 shadow-sm">
        <div class="min-w-0 pr-3">
          <div class="flex items-center space-x-2">
            <span class="font-bold text-stone-900">${p.name}</span>
            <span class="text-[10px] font-bold px-2 py-0.5 rounded-full border ${isLinked ? p.badgeClass : 'bg-stone-100 text-stone-500 border-stone-200'}">
              ${isLinked ? 'Đã liên kết' : 'Chưa liên kết'}
            </span>
          </div>
          <p class="text-[11px] text-stone-500 truncate mt-0.5">${escapeHtml(emailText)}</p>
        </div>
        <div class="shrink-0">${actionBtn}</div>
      </div>
    `;
  }).join('') + `
    <p class="text-[11px] text-stone-400 pt-1">
      ${data.has_password ? 'Tài khoản của bạn đã có mật khẩu đăng nhập truyền thống.' : 'Tài khoản hiện đăng nhập qua mạng xã hội; bạn không thể ngắt phương thức đăng nhập cuối cùng.'}
    </p>
  `;
}

async function unlinkSocialAccount(provider) {
  try {
    const res = await fetch('api/auth/social_accounts.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ action: 'unlink', provider })
    });
    const json = await res.json();
    if (json.success && json.data) {
      showToast(json.message || 'Đã ngắt liên kết.', 'success');
      renderSocialAccountsModal(json.data);
    } else {
      showToast(json.message || 'Không thể ngắt liên kết.', 'error');
    }
  } catch (e) {
    showToast('Lỗi kết nối máy chủ.', 'error');
  }
}

function openSocialConfirmLinkModal(provider, email) {
  const modal = document.getElementById('socialActionModal');
  const box = document.getElementById('socialActionContent');
  if (!modal || !box) return;
  const label = provider === 'facebook' ? 'Facebook' : 'Google';
  box.innerHTML = `
    <h3 class="font-serif-title text-xl font-bold text-stone-900 mb-1">Xác Nhận Liên Kết ${label}</h3>
    <p class="text-stone-500 mb-4">Email <strong class="text-stone-800">${escapeHtml(email)}</strong> đã có tài khoản Bloomora. Vui lòng nhập mật khẩu Bloomora hiện tại để xác nhận liên kết an toàn.</p>
    <div id="socialActionAlert" class="hidden mb-3 p-2.5 rounded-xl bg-rose-50 text-rose-700 font-semibold"></div>
    <form onsubmit="submitSocialConfirmLink(event)" class="space-y-3">
      <input type="password" id="socialConfirmPassword" required placeholder="Nhập mật khẩu Bloomora..."
        class="w-full px-3.5 py-2.5 bg-stone-50 border border-stone-300 rounded-xl focus:ring-2 focus:ring-rose-500 focus:outline-none" />
      <button type="submit" class="w-full py-2.5 bg-rose-600 hover:bg-rose-700 text-white rounded-xl font-bold transition">Xác Nhận Liên Kết & Đăng Nhập</button>
    </form>
  `;
  modal.classList.remove('hidden');
}

async function submitSocialConfirmLink(e) {
  e.preventDefault();
  const pw = document.getElementById('socialConfirmPassword')?.value || '';
  const alertEl = document.getElementById('socialActionAlert');
  try {
    const res = await fetch('api/auth/social_accounts.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ action: 'confirm_link', password: pw })
    });
    const json = await res.json();
    if (json.success && json.data) {
      AppState.currentUser = json.data;
      updateAuthUI();
      closeSocialActionModal();
      showToast(json.message || 'Liên kết thành công!', 'success');
    } else if (alertEl) {
      alertEl.textContent = json.message || 'Xác nhận thất bại.';
      alertEl.classList.remove('hidden');
    }
  } catch (err) {
    if (alertEl) {
      alertEl.textContent = 'Lỗi kết nối máy chủ.';
      alertEl.classList.remove('hidden');
    }
  }
}

function openSocialCompleteEmailModal(provider) {
  const modal = document.getElementById('socialActionModal');
  const box = document.getElementById('socialActionContent');
  if (!modal || !box) return;
  box.innerHTML = `
    <h3 class="font-serif-title text-xl font-bold text-stone-900 mb-1">Bổ Sung Email Xác Minh</h3>
    <p class="text-stone-500 mb-4">Facebook chưa chia sẻ địa chỉ email của bạn. Vui lòng nhập email thật để hoàn tất tạo tài khoản Bloomora.</p>
    <div id="socialActionAlert" class="hidden mb-3 p-2.5 rounded-xl bg-rose-50 text-rose-700 font-semibold"></div>
    <form onsubmit="submitSocialCompleteEmail(event)" class="space-y-3">
      <input type="email" id="socialMissingEmail" required placeholder="nhap-email-cua-ban@gmail.com"
        class="w-full px-3.5 py-2.5 bg-stone-50 border border-stone-300 rounded-xl focus:ring-2 focus:ring-rose-500 focus:outline-none" />
      <button type="submit" class="w-full py-2.5 bg-rose-600 hover:bg-rose-700 text-white rounded-xl font-bold transition">Hoàn Tất Đăng Ký</button>
    </form>
  `;
  modal.classList.remove('hidden');
}

async function submitSocialCompleteEmail(e) {
  e.preventDefault();
  const email = document.getElementById('socialMissingEmail')?.value.trim() || '';
  const alertEl = document.getElementById('socialActionAlert');
  try {
    const res = await fetch('api/auth/social_accounts.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ action: 'complete_email', email })
    });
    const json = await res.json();
    if (json.success && json.data) {
      AppState.currentUser = json.data;
      updateAuthUI();
      closeSocialActionModal();
      showToast(json.message || 'Đăng ký thành công!', 'success');
    } else if (alertEl) {
      alertEl.textContent = json.message || 'Không thể hoàn tất đăng ký.';
      alertEl.classList.remove('hidden');
    }
  } catch (err) {
    if (alertEl) {
      alertEl.textContent = 'Lỗi kết nối máy chủ.';
      alertEl.classList.remove('hidden');
    }
  }
}

// ==========================================
// PHÂN HỆ: LỊCH SỬ ĐƠN HÀNG CỦA TÔI
// ==========================================
async function openMyOrdersModal() {
  const modal = document.getElementById('myOrdersModal');
  const listContainer = document.getElementById('myOrdersList');
  if (!modal || !listContainer) return;

  modal.classList.remove('hidden');
  document.body.classList.add('overflow-hidden');
  updateFloatingActionsVisibility();

  if (!AppState.currentUser) {
    listContainer.innerHTML = `
      <div class="py-10 text-center text-stone-500 text-xs">
        <i class="ph ph-lock-key text-3xl block mb-2 text-rose-500"></i>
        <p class="font-bold mb-3">Vui lòng đăng nhập để xem danh sách đơn hàng đã đặt!</p>
        <button onclick="closeMyOrdersModal(); openAuthModal('login');" class="px-5 py-2.5 bg-rose-600 hover:bg-rose-700 text-white rounded-xl font-bold transition">
          Đăng Nhập Ngay
        </button>
      </div>
    `;
    return;
  }

  listContainer.innerHTML = `
    <div class="py-10 text-center text-stone-400 text-xs">
      <div class="w-8 h-8 border-3 border-rose-600 border-t-transparent rounded-full animate-spin mx-auto mb-2"></div>
      Đang tải danh sách đơn hàng của bạn...
    </div>
  `;

  try {
    const res = await fetch('api/user/orders.php');
    if (res.status === 401) {
      AppState.currentUser = null;
      updateAuthUI();
      openMyOrdersModal();
      return;
    }
    const json = await res.json();

    if (json.success && json.data) {
      renderMyOrders(json.data);
    } else {
      listContainer.innerHTML = `<div class="py-8 text-center text-stone-400 text-xs">${escapeHtml(json.message || 'Chưa có đơn hàng nào')}</div>`;
    }
  } catch (err) {
    listContainer.innerHTML = `<div class="py-8 text-center text-rose-500 text-xs">Lỗi tải dữ liệu từ máy chủ.</div>`;
  }
}

function closeMyOrdersModal() {
  const modal = document.getElementById('myOrdersModal');
  if (modal) {
    modal.classList.add('hidden');
    document.body.classList.remove('overflow-hidden');
    updateFloatingActionsVisibility();
  }
}

function renderMyOrders(orders) {
  const container = document.getElementById('myOrdersList');
  if (!container) return;

  if (orders.length === 0) {
    container.innerHTML = `
      <div class="py-12 text-center text-stone-400 text-xs">
        <i class="ph ph-bag text-3xl block mb-2 text-stone-300"></i>
        <p class="font-medium text-stone-600 mb-2">Bạn chưa có đơn đặt hoa nào.</p>
        <button onclick="closeMyOrdersModal(); scrollToProducts();" class="px-4 py-2 bg-rose-600 text-white rounded-xl font-bold hover:bg-rose-700 transition">
          Khám Phá Mẫu Hoa Ngay
        </button>
      </div>
    `;
    return;
  }

  const STATUS_LABELS = {
    'pending_payment': { text: 'Chờ thanh toán', cls: 'bg-amber-100 text-amber-800' },
    'confirmed': { text: 'Đã xác nhận TT', cls: 'bg-emerald-100 text-emerald-800' },
    'received': { text: 'Đã tiếp nhận', cls: 'bg-stone-100 text-stone-700' },
    'preparing': { text: 'Đang cắm hoa', cls: 'bg-amber-100 text-amber-800' },
    'photo_ready': { text: 'Đã có ảnh duyệt', cls: 'bg-blue-100 text-blue-800' },
    'delivering': { text: 'Đang giao hàng', cls: 'bg-purple-100 text-purple-800' },
    'completed': { text: 'Đã hoàn thành', cls: 'bg-emerald-100 text-emerald-800' },
    'cancelled': { text: 'Đã hủy', cls: 'bg-rose-100 text-rose-800' },
  };

  container.innerHTML = orders.map(ord => {
    const st = STATUS_LABELS[ord.order_status] || { text: ord.order_status, cls: 'bg-stone-100 text-stone-700' };
    const pay = ord.payment || {};
    const payStatus = pay.status || ord.payment_status || 'pending';
    const payMethod = pay.payment_method || ord.payment_method || 'cod';
    const payBadge = getPaymentStatusBadgeInfo(payStatus);
    const payCode = pay.payment_code || ord.order_code;
    const canPayOrRetry = ord.order_status !== 'cancelled' && ord.order_status !== 'completed' && payMethod !== 'cod' && ['pending', 'processing', 'failed', 'expired', 'cancelled'].includes(payStatus);
    const itemsHtml = (ord.items && ord.items.length > 0)
      ? ord.items.map(it => `
          <div class="flex items-start justify-between gap-2 text-xs py-1.5 border-b border-stone-100 last:border-0">
            <div>
              <span class="text-stone-700">• ${escapeHtml(it.product_name)} <strong class="text-rose-600 font-mono">x${it.quantity}</strong></span>
              ${formatOrderItemMetaHtml(it)}
            </div>
            <span class="font-mono text-stone-900 shrink-0">${formatCurrency(it.total_price)}</span>
          </div>
        `).join('')
      : '<span class="text-stone-400 text-xs italic">Chi tiết đơn hàng</span>';

    return `
      <div class="bg-stone-50 border border-stone-200/80 rounded-2xl p-4 space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-2 pb-2 border-b border-stone-200">
          <div>
            <span class="text-[10px] text-stone-400 font-bold uppercase block">MÃ ĐƠN HÀNG</span>
            <span class="font-mono font-bold text-rose-600 text-sm">${escapeHtml(ord.order_code)}</span>
          </div>
          <div class="flex flex-wrap items-center gap-1.5 justify-end">
            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold border ${payBadge.cls}">
              ${escapeHtml(payBadge.text)}
            </span>
            <span class="px-2.5 py-1 rounded-full text-[11px] font-bold ${st.cls}">
              ${st.text}
            </span>
          </div>
        </div>

        <div>
          ${itemsHtml}
        </div>

        <div class="bg-white/80 border border-stone-200/70 rounded-xl px-3 py-2 flex flex-wrap items-center justify-between gap-2 text-[11px] text-stone-600">
          <span>Phương thức: <strong class="text-stone-800">${escapeHtml(getPaymentMethodDisplayLabel(payMethod))}</strong></span>
          <span class="font-mono text-[10px] text-stone-500">
            ${pay.provider_transaction_id ? `Mã GD: ${escapeHtml(pay.provider_transaction_id)}` : (pay.transaction_reference ? `Tham chiếu: ${escapeHtml(pay.transaction_reference)}` : '')}
            ${(pay.paid_at || ord.payment_confirmed_at) ? ` • ${escapeHtml(pay.paid_at || ord.payment_confirmed_at)}` : ''}
          </span>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 text-[11px] text-stone-500 pt-2 border-t border-stone-100">
          <div>
            <span>Giao đến: <strong class="text-stone-800">${escapeHtml(ord.receiver_name)}</strong> (${escapeHtml(ord.receiver_phone)})</span>
            <p class="truncate text-stone-600">${escapeHtml(ord.receiver_address)}</p>
          </div>
          <div class="sm:text-right">
            <span>Hẹn giờ: <strong class="text-stone-800">${escapeHtml(ord.delivery_date)}</strong> (${escapeHtml(ord.delivery_time_slot)})</span>
            ${(Number(ord.discount_amount || 0) > 0 || ord.voucher_code) ? `
              <div class="mt-0.5 text-[11px] text-emerald-700 font-medium">
                Mã <span class="font-mono font-bold">${escapeHtml(ord.voucher_code || '')}</span> (-${formatCurrency(ord.discount_amount || 0)})
              </div>
            ` : ''}
            <div class="mt-1 font-bold text-rose-600 text-sm font-serif-title">${formatCurrency(ord.total_amount)}</div>
          </div>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-stone-200">
          <span class="text-[10px] text-stone-400 font-medium">Đặt lúc: ${escapeHtml(ord.created_at || '')}</span>
          <div class="flex flex-wrap items-center gap-2">
            ${ord.can_cancel ? `
              <button
                onclick="cancelCustomerOrder(${ord.id}, '${escapeHtml(ord.order_code)}')"
                class="px-3 py-1.5 bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 text-xs font-semibold rounded-lg transition flex items-center space-x-1"
              >
                <i class="ph ph-x-circle"></i>
                <span>Hủy Đơn Hàng</span>
              </button>
            ` : (ord.order_status !== 'cancelled' && ord.order_status !== 'completed' ? `
              <span class="text-[11px] text-stone-500 italic">Đơn hàng đã được Bloomora tiếp nhận và đang được xử lý. Bạn không thể tự hủy đơn hàng ở giai đoạn này. Vui lòng liên hệ bộ phận hỗ trợ nếu cần trợ giúp.</span>
            ` : '')}
            ${canPayOrRetry ? `
              <button 
                onclick="closeMyOrdersModal(); openPaymentModalByCode('${escapeHtml(payCode)}');"
                class="px-3 py-1.5 bg-rose-600 hover:bg-rose-700 text-white text-xs font-semibold rounded-lg shadow transition flex items-center space-x-1"
              >
                <i class="ph ph-qr-code"></i>
                <span>${['pending', 'processing'].includes(payStatus) ? 'Thanh Toán Ngay' : 'Thử Lại'}</span>
              </button>
            ` : ''}
            <button 
              onclick="closeMyOrdersModal(); openOrderTracking('${escapeHtml(ord.order_code)}');"
              class="px-3 py-1.5 bg-stone-900 hover:bg-black text-white text-xs font-semibold rounded-lg shadow transition flex items-center space-x-1"
            >
              <i class="ph ph-map-pin"></i>
              <span>Xem Hành Trình</span>
            </button>
          </div>
        </div>
      </div>
    `;
  }).join('');
}

async function cancelCustomerOrder(orderId, orderCode) {
  const reason = window.prompt(`Bạn muốn hủy đơn hàng #${orderCode}?\nNhập lý do hủy đơn (nếu có):`, 'Thay đổi nhu cầu đặt hoa');
  if (reason === null) return;
  try {
    const res = await fetch('api/user/orders.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ action: 'cancel', order_id: orderId, reason: reason.trim() || 'Khách hàng hủy đơn trước khi cửa hàng tiếp nhận' })
    });
    const json = await res.json();
    if (json.success) {
      showToast(json.message || `Đã hủy đơn #${orderCode} thành công.`, 'success');
      openMyOrdersModal();
    } else {
      showToast(json.message || 'Không thể hủy đơn hàng.', 'error');
    }
  } catch (e) {
    showToast('Lỗi kết nối máy chủ.', 'error');
  }
}

