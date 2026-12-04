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
async function fetchCategories() {
  try {
    const res = await fetch('api/categories.php');
    if (res.ok) {
      const json = await res.json();
      if (json.success && json.data) {
        AppState.categories = json.data;
      }
    }
  } catch (e) {
    console.warn('API Categories chưa sẵn sàng, dùng dữ liệu khởi tạo:', e);
  }
  renderCategories();
}

// Render danh mục ở thanh menu & bộ lọc
function renderCategories() {
  const container = document.getElementById('categoryContainer');
  const activeSlugs = new Set(AppState.categories.map(c => c.slug || c.id));

  if (AppState.category !== 'all' && !activeSlugs.has(AppState.category)) {
    const isLanAlias = AppState.category === 'lan-ho-diep' && activeSlugs.has('thiet-ke-dac-biet');
    if (!isLanAlias) {
      AppState.category = 'all';
    }
  }

  // Đồng bộ liên kết danh mục trên thanh điều hướng phụ (ẩn danh mục đã tắt ở Admin)
  document.querySelectorAll('[data-nav-cat]').forEach(el => {
    const slug = el.getAttribute('data-nav-cat');
    const visible = activeSlugs.size === 0 || activeSlugs.has(slug) || (slug === 'lan-ho-diep' && activeSlugs.has('thiet-ke-dac-biet'));
    el.classList.toggle('hidden', !visible);
  });

  // Đồng bộ dropdown chọn dịp ở Hero section
  const heroOccEl = document.getElementById('heroOccasionSelect');
  if (heroOccEl && AppState.categories.length > 0) {
    const prevVal = heroOccEl.value || 'all';
    const optsHtml = ['<option value="all">Tất cả các dịp</option>']
      .concat(AppState.categories.map(cat => {
        const slug = escapeHtml(cat.slug || cat.id || '');
        const label = escapeHtml(cat.name || '');
        return `<option value="${slug}">${label}</option>`;
      }))
      .join('');
    heroOccEl.innerHTML = optsHtml;
    heroOccEl.value = (prevVal !== 'all' && activeSlugs.has(prevVal)) ? prevVal : 'all';
  }

  if (!container) return;

  container.innerHTML = AppState.categories.map(cat => {
    const catSlug = escapeHtml(cat.slug || cat.id || '');
    const rawSlug = cat.slug || cat.id;
    const isActive = rawSlug === AppState.category;
    return `
      <button 
        onclick="setCategory('${catSlug}')"
        class="category-pill flex items-center space-x-2 px-4 py-2.5 rounded-full text-sm font-medium transition-all duration-200 border whitespace-nowrap ${
          isActive 
            ? 'active bg-rose-600 text-white border-rose-600 shadow-md' 
            : 'bg-white text-gray-700 border-gray-200 hover:border-rose-300 hover:text-rose-600'
        }"
      >
        <i class="ph ${escapeHtml(cat.icon || 'ph-flower-lotus')} text-lg"></i>
        <span>${escapeHtml(cat.name || '')}</span>
        ${cat.badge ? `<span class="text-[10px] uppercase font-bold px-1.5 py-0.5 rounded-full ${isActive ? 'bg-white text-rose-600' : 'bg-rose-100 text-rose-600'}">${escapeHtml(cat.badge)}</span>` : ''}
        ${cat.product_count !== undefined ? `<span class="text-[10px] opacity-75 font-mono">(${Number(cat.product_count) || 0})</span>` : ''}
      </button>
    `;
  }).join('');
}

// 1B. GỌI API LẤY LOẠI SẢN PHẨM & BỘ LỌC THUỘC TÍNH ĐỘNG (api/product_types.php)
async function fetchProductTypes() {
  try {
    const res = await fetch('api/product_types.php');
    if (res.ok) {
      const json = await res.json();
      if (json.success && Array.isArray(json.data)) {
        AppState.productTypes = json.data;
      }
    }
  } catch (e) {
    console.warn('Chưa tải được product_types:', e);
  }
  renderProductTypes();
  renderDynamicAttributeFilters();
}

function renderProductTypes() {
  const container = document.getElementById('productTypeContainer');
  if (!container) return;
  const activeTypes = (AppState.productTypes || []).filter(t => Number(t.active_product_count || 0) > 0);
  if (activeTypes.length === 0) {
    container.innerHTML = '';
    return;
  }
  const allBtn = `
    <button onclick="setProductType('all')"
      class="px-3 py-1.5 rounded-xl text-xs font-semibold border transition whitespace-nowrap flex items-center gap-1.5 ${
        AppState.productType === 'all'
          ? 'bg-stone-900 text-white border-stone-900 shadow-sm'
          : 'bg-stone-50 text-stone-600 border-stone-200 hover:border-rose-300 hover:text-rose-600'
      }">
      <i class="ph ph-squares-four"></i>
      <span>Tất cả loại SP</span>
    </button>`;
  const typeBtns = activeTypes.map(t => {
    const active = AppState.productType === t.code;
    return `
      <button onclick="setProductType('${escapeHtml(t.code)}')"
        class="px-3 py-1.5 rounded-xl text-xs font-semibold border transition whitespace-nowrap flex items-center gap-1.5 ${
          active
            ? 'bg-stone-900 text-white border-stone-900 shadow-sm'
            : 'bg-stone-50 text-stone-600 border-stone-200 hover:border-rose-300 hover:text-rose-600'
        }">
        <i class="ph ${escapeHtml(t.icon || 'ph-flower-lotus')}"></i>
        <span>${escapeHtml(t.name)}</span>
        <span class="text-[10px] opacity-75 font-mono">(${Number(t.active_product_count || 0)})</span>
      </button>`;
  }).join('');
  container.innerHTML = `<span class="text-[11px] font-bold text-stone-400 uppercase tracking-wider shrink-0 mr-1">Loại:</span>` + allBtn + typeBtns;
}

function setProductType(typeCode) {
  AppState.productType = typeCode || 'all';
  AppState.dynamicFilters = {};
  AppState.page = 1;
  renderProductTypes();
  renderDynamicAttributeFilters();
  fetchProducts(1);
}

function renderDynamicAttributeFilters() {
  const bar = document.getElementById('dynamicAttributeFiltersBar');
  if (!bar) return;

  if (AppState.productType === 'all') {
    bar.classList.add('hidden');
    bar.innerHTML = '';
    return;
  }

  const tObj = (AppState.productTypes || []).find(t => t.code === AppState.productType);
  const filters = tObj ? (tObj.filters || []) : [];
  if (filters.length === 0) {
    bar.classList.add('hidden');
    bar.innerHTML = '';
    return;
  }

  const controlsHtml = filters.map(f => {
    const curVal = AppState.dynamicFilters[f.code] || 'all';
    const opts = (f.options || []).map(o =>
      `<option value="${escapeHtml(o.option_value)}" ${String(curVal) === String(o.option_value) ? 'selected' : ''}>${escapeHtml(o.option_label)}</option>`
    ).join('');
    return `
      <label class="flex items-center gap-1.5 bg-white border border-rose-200 rounded-xl px-2.5 py-1.5">
        <span class="text-[11px] font-semibold text-stone-600">${escapeHtml(f.name)}:</span>
        <select onchange="setDynamicAttrFilter('${escapeHtml(f.code)}', this.value)" class="text-xs font-medium text-stone-900 bg-transparent focus:outline-none">
          <option value="all">Tất cả</option>
          ${opts}
        </select>
      </label>
    `;
  }).join('');

  bar.innerHTML = `
    <span class="text-[11px] font-bold text-rose-700 flex items-center gap-1"><i class="ph ph-funnel-bold"></i> Lọc ${escapeHtml(tObj.name)}:</span>
    ${controlsHtml}
    <button type="button" onclick="resetFilters()" class="ml-auto text-[11px] font-bold text-rose-600 hover:text-rose-800 underline">Xóa tất cả bộ lọc</button>
  `;
  bar.classList.remove('hidden');
}

function setDynamicAttrFilter(attrCode, val) {
  if (!val || val === 'all') {
    delete AppState.dynamicFilters[attrCode];
  } else {
    AppState.dynamicFilters[attrCode] = val;
  }
  AppState.page = 1;
  fetchProducts(1);
}

// 2. GỌI API LẤY SẢN PHẨM TỪ MYSQL KÈM BỘ LỌC (api/products.php)
async function fetchProducts(page = null) {
  if (page !== null) AppState.page = Math.max(1, page);
  const container = document.getElementById('productsGrid');
  if (container) {
    container.innerHTML = `
      <div class="col-span-full py-16 text-center text-stone-400">
        <div class="w-10 h-10 border-4 border-rose-600 border-t-transparent rounded-full animate-spin mx-auto mb-3"></div>
        <p class="text-xs font-semibold">Đang tải sản phẩm từ kho Bloomora...</p>
      </div>
    `;
  }

  try {
    const params = new URLSearchParams({
      category: AppState.category,
      product_type: AppState.productType,
      price: AppState.priceRange,
      color: AppState.color,
      q: AppState.searchQuery,
      sort: AppState.sortBy,
      page: AppState.page,
      limit: AppState.limit
    });
    if (AppState.dynamicFilters && Object.keys(AppState.dynamicFilters).length > 0) {
      params.set('filters', JSON.stringify(AppState.dynamicFilters));
    }

    const res = await fetch(`api/products.php?${params.toString()}`);
    if (res.ok) {
      const json = await res.json();
      if (json.success && json.data) {
        AppState.filteredProducts = json.data;
        AppState.products = json.data;
        AppState.pagination = json.pagination || null;
        renderProducts();
        renderProductsPagination(AppState.pagination);
        return;
      }
    }
  } catch (e) {
    console.warn('Lỗi gọi API Products, sử dụng local filter fallback:', e);
  }

  // Fallback lọc offline nếu cần
  filterProductsOffline();
}

function renderProductsPagination(pag) {
  const el = document.getElementById('productsPagination');
  if (!el) return;
  if (!pag || pag.total_pages <= 1) {
    el.innerHTML = '';
    return;
  }
  const cur = Number(pag.page || 1);
  const totalPages = Number(pag.total_pages || 1);
  let btns = '';
  btns += `<button ${cur <= 1 ? 'disabled' : ''} onclick="fetchProducts(${cur - 1}); scrollToProducts();" class="px-3 py-1.5 rounded-xl border border-stone-200 bg-white hover:bg-stone-50 disabled:opacity-40 font-semibold">Trước</button>`;
  for (let i = 1; i <= totalPages; i++) {
    btns += `<button onclick="fetchProducts(${i}); scrollToProducts();" class="w-8 h-8 rounded-xl font-bold ${i === cur ? 'bg-rose-600 text-white shadow-sm' : 'bg-white border border-stone-200 text-stone-700 hover:border-rose-300'}">${i}</button>`;
  }
  btns += `<button ${cur >= totalPages ? 'disabled' : ''} onclick="fetchProducts(${cur + 1}); scrollToProducts();" class="px-3 py-1.5 rounded-xl border border-stone-200 bg-white hover:bg-stone-50 disabled:opacity-40 font-semibold">Sau</button>`;
  el.innerHTML = btns;
}

// Lọc Offline phòng ngừa
function filterProductsOffline() {
  if (typeof FLOWER_PRODUCTS === 'undefined') return;
  let list = [...FLOWER_PRODUCTS];

  if (AppState.category !== 'all') {
    list = list.filter(p => p.category === AppState.category);
  }
  if (AppState.priceRange !== 'all') {
    switch (AppState.priceRange) {
      case 'under-500': list = list.filter(p => p.price < 500000); break;
      case '500-1000': list = list.filter(p => p.price >= 500000 && p.price <= 1000000); break;
      case '1000-2000': list = list.filter(p => p.price > 1000000 && p.price <= 2000000); break;
      case 'above-2000': list = list.filter(p => p.price > 2000000); break;
    }
  }
  if (AppState.color !== 'all') {
    list = list.filter(p => p.color === AppState.color);
  }
  if (AppState.searchQuery.trim() !== '') {
    const q = AppState.searchQuery.toLowerCase().trim();
    list = list.filter(p => p.name.toLowerCase().includes(q) || p.flowerTypes.toLowerCase().includes(q));
  }
  AppState.filteredProducts = list;
  renderProducts();
}

// Thay đổi danh mục
function setCategory(catId) {
  AppState.category = catId;
  renderCategories();
  fetchProducts();

  const titleEl = document.getElementById('currentSectionTitle');
  if (titleEl) {
    const current = AppState.categories.find(c => (c.slug || c.id) === catId);
    titleEl.textContent = current ? current.name : 'Tất Cả Mẫu Hoa';
  }
}

// Thay đổi khoảng giá
function setPriceRange(range) {
  AppState.priceRange = range;
  document.querySelectorAll('.price-filter-btn').forEach(btn => {
    btn.classList.toggle('active', btn.dataset.range === range);
    if (btn.dataset.range === range) {
      btn.classList.add('bg-rose-50', 'text-rose-600', 'font-semibold', 'border-rose-400');
    } else {
      btn.classList.remove('bg-rose-50', 'text-rose-600', 'font-semibold', 'border-rose-400');
    }
  });
  fetchProducts();
}

// Thay đổi tông màu
function setColorFilter(color) {
  AppState.color = color;
  document.querySelectorAll('.color-filter-btn').forEach(btn => {
    btn.classList.toggle('ring-4', btn.dataset.color === color);
    btn.classList.toggle('ring-rose-500', btn.dataset.color === color);
  });
  fetchProducts();
}

// Render danh sách sản phẩm
function renderProducts() {
  const container = document.getElementById('productsGrid');
  const countEl = document.getElementById('productCount');
  if (!container) return;

  if (countEl) {
    const totalShown = AppState.pagination?.total ?? AppState.filteredProducts.length;
    countEl.textContent = `${totalShown} sản phẩm`;
  }

  if (AppState.filteredProducts.length === 0) {
    container.innerHTML = `
      <div class="col-span-full py-16 text-center">
        <div class="w-20 h-20 bg-rose-50 text-rose-500 rounded-full flex items-center justify-center mx-auto mb-4 text-3xl">
          <i class="ph ph-magnifying-glass"></i>
        </div>
        <h3 class="text-xl font-bold text-gray-800 mb-2">Không tìm thấy sản phẩm phù hợp</h3>
        <p class="text-gray-500 text-sm max-w-md mx-auto mb-6">
          Rất tiếc không có sản phẩm nào khớp với bộ lọc hiện tại. Hãy thử xóa bớt bộ lọc hoặc chọn loại sản phẩm khác!
        </p>
        <button onclick="resetFilters()" class="px-5 py-2.5 bg-rose-600 text-white rounded-xl font-medium hover:bg-rose-700 transition">
          Xóa bộ lọc &amp; Xem tất cả
        </button>
      </div>
    `;
    return;
  }

  container.innerHTML = AppState.filteredProducts.map(p => {
    const hasVariants = Array.isArray(p.variants) && p.variants.length > 0;
    const minP = p.price_min !== undefined ? Number(p.price_min) : Number(p.price);
    const maxP = p.price_max !== undefined ? Number(p.price_max) : Number(p.price);
    const priceLabel = (hasVariants && maxP > minP)
      ? `${formatCurrency(minP)} – ${formatCurrency(maxP)}`
      : formatCurrency(p.price);

    const orig = p.originalPrice || p.price;
    const discount = orig > p.price ? Math.round(((orig - p.price) / orig) * 100) : 0;
    const tags = Array.isArray(p.tags) ? p.tags : [];
    const avail = p.available_stock !== undefined ? Number(p.available_stock) : Number(p.stock_quantity || 0);
    const isOut = avail <= 0;

    // Hiển thị thuộc tính nổi bật đúng theo loại sản phẩm hiện tại (không dùng mẫu cố định chung)
    const firstAttr = Array.isArray(p.visible_attributes) && p.visible_attributes.length > 0
      ? p.visible_attributes[0]
      : null;
    const subtitleText = firstAttr
      ? `${firstAttr.name}: ${firstAttr.value_text}`
      : (p.short_description || p.flowerTypes || p.primary_flower || '');

    return `
      <div class="product-card group bg-white rounded-2xl overflow-hidden border border-gray-100 shadow-sm flex flex-col justify-between">
        <!-- Ảnh & Badge -->
        <div class="relative overflow-hidden aspect-square bg-stone-100 cursor-pointer" onclick="openQuickView('${p.id}')">
          <img 
            src="${escapeHtml(p.thumbnail_small || p.image || p.thumbnail)}" 
            alt="${escapeHtml(p.name)}" 
            onerror="bloomoraHandleImgError(this, '${escapeHtml(p.name)}')"
            class="img-zoom w-full h-full object-cover object-center ${isOut ? 'opacity-60 grayscale' : ''}"
            loading="lazy"
          />
          
          <div class="absolute top-3 left-3 flex flex-col gap-1.5 z-10">
            ${p.product_type_name ? `
              <span class="text-[10px] font-bold px-2.5 py-0.5 rounded-full bg-white/95 text-stone-800 border border-stone-200 shadow-sm w-fit">
                <i class="ph ${escapeHtml(p.product_type_icon || 'ph-flower-lotus')} text-rose-600 mr-1"></i>${escapeHtml(p.product_type_name)}
              </span>
            ` : ''}
            ${tags.slice(0, 2).map(t => `
              <span class="text-[11px] font-semibold px-2.5 py-0.5 rounded-full shadow-sm w-fit ${
                t.includes('Bán chạy') ? 'bg-amber-500 text-white' : 
                t.includes('60') ? 'bg-emerald-600 text-white' : 
                'bg-rose-600 text-white'
              }">
                <i class="ph ${t.includes('60') ? 'ph-lightning' : 'ph-star-fill'} mr-1"></i>${escapeHtml(t)}
              </span>
            `).join('')}
          </div>

          ${isOut ? `
            <div class="absolute top-3 right-3 bg-stone-800 text-white font-bold text-xs px-2.5 py-1 rounded-lg shadow-sm z-10">Hết hàng</div>
          ` : discount > 0 ? `
            <div class="absolute top-3 right-3 bg-red-600 text-white font-bold text-xs px-2 py-1 rounded-lg shadow-sm z-10">
              -${discount}%
            </div>
          ` : ''}

          <div class="absolute inset-x-0 bottom-0 p-3 bg-gradient-to-t from-black/70 via-black/25 to-transparent flex items-center justify-between gap-1.5 opacity-0 group-hover:opacity-100 transition-all duration-300 transform translate-y-2 group-hover:translate-y-0">
            <button 
              onclick="event.stopPropagation(); openQuickView('${p.id}')"
              class="flex-1 py-2 bg-white/95 hover:bg-white text-gray-800 text-xs font-semibold rounded-lg shadow transition flex items-center justify-center space-x-1"
            >
              <i class="ph ph-eye text-sm"></i>
              <span>Xem Nhanh</span>
            </button>
            <button 
              onclick="event.stopPropagation(); openProductDetailModal('${escapeHtml(p.slug || p.id)}')"
              class="py-2 px-2.5 bg-stone-900/90 hover:bg-black text-white text-xs font-semibold rounded-lg shadow transition"
              title="Trang chi tiết đầy đủ"
            >
              Chi tiết
            </button>
            <button 
              onclick="event.stopPropagation(); ${hasVariants ? `openQuickView('${p.id}')` : `addToCart('${p.id}', 1)`}"
              ${isOut ? 'disabled' : ''}
              class="w-9 h-9 bg-rose-600 hover:bg-rose-700 disabled:bg-stone-400 text-white rounded-lg shadow flex items-center justify-center transition"
              title="${hasVariants ? 'Chọn biến thể' : 'Thêm vào giỏ'}"
            >
              <i class="ph ph-shopping-cart-simple text-lg"></i>
            </button>
          </div>
        </div>

        <div class="p-4 flex-1 flex flex-col justify-between">
          <div>
            <div class="flex items-center justify-between text-xs text-gray-400 mb-1.5">
              <span>${escapeHtml(p.categoryName || 'Hoa Tươi')}</span>
              <div class="flex items-center text-amber-500 font-medium">
                <i class="ph ph-star-fill mr-1 text-xs"></i>
                <span>${p.rating || 5.0}</span>
                <span class="text-gray-400 ml-1">(${p.reviewsCount || 10})</span>
              </div>
            </div>

            <h3 
              onclick="openProductDetailModal('${escapeHtml(p.slug || p.id)}')"
              class="font-semibold text-gray-900 text-base leading-snug line-clamp-2 hover:text-rose-600 transition cursor-pointer mb-2"
              title="${escapeHtml(p.name)}"
            >
              ${escapeHtml(p.name)}
            </h3>

            <p class="text-xs text-gray-500 line-clamp-1 mb-3">
              ${escapeHtml(subtitleText)}
            </p>
          </div>

          <div class="pt-3 border-t border-gray-100 flex items-center justify-between gap-2">
            <div>
              <div class="text-base sm:text-lg font-bold text-rose-600">${priceLabel}</div>
              ${(!hasVariants && orig > p.price) ? `
                <div class="text-xs text-gray-400 line-through">${formatCurrency(orig)}</div>
              ` : hasVariants ? `
                <div class="text-[10px] text-purple-700 font-semibold">${p.variants.length} phiên bản lựa chọn</div>
              ` : ''}
            </div>

            <button 
              onclick="${hasVariants ? `openQuickView('${p.id}')` : `addToCart('${p.id}', 1)`}"
              ${isOut ? 'disabled' : ''}
              class="px-3 py-2 bg-rose-50 hover:bg-rose-600 disabled:bg-stone-100 disabled:text-stone-400 text-rose-600 hover:text-white rounded-xl text-xs font-semibold transition-all duration-200 flex items-center space-x-1 shrink-0"
            >
              <i class="ph ${hasVariants ? 'ph-list-bullets' : 'ph-plus-bold'}"></i>
              <span>${isOut ? 'Hết' : (hasVariants ? 'Chọn loại' : 'Chọn mua')}</span>
            </button>
          </div>
        </div>
      </div>
    `;
  }).join('');
}

// Reset toàn bộ bộ lọc
function resetFilters() {
  AppState.category = 'all';
  AppState.productType = 'all';
  AppState.dynamicFilters = {};
  AppState.priceRange = 'all';
  AppState.color = 'all';
  AppState.searchQuery = '';
  AppState.sortBy = 'popular';
  AppState.page = 1;

  const searchInput = document.getElementById('searchInput');
  if (searchInput) searchInput.value = '';

  renderCategories();
  renderProductTypes();
  renderDynamicAttributeFilters();
  document.querySelectorAll('.price-filter-btn').forEach(btn => {
    btn.classList.remove('bg-rose-50', 'text-rose-600', 'font-semibold', 'border-rose-400');
  });
  document.querySelectorAll('.color-filter-btn').forEach(btn => {
    btn.classList.remove('ring-4', 'ring-rose-500');
  });

  fetchProducts(1);
}

// Helper cuộn mượt đến danh sách sản phẩm
function scrollToProducts() {
  const el = document.getElementById('productsSection');
  if (el) {
    el.scrollIntoView({ behavior: 'smooth', block: 'start' });
  }
}

// 1. Lọc theo Danh mục từ Menu chính
function navFilterCategory(catSlug, title) {
  AppState.category = catSlug;
  AppState.searchQuery = '';
  AppState.priceRange = 'all';
  AppState.color = 'all';
  const searchInput = document.getElementById('searchInput');
  if (searchInput) searchInput.value = '';

  renderCategories();
  fetchProducts();

  const titleEl = document.getElementById('currentSectionTitle');
  if (titleEl) {
    titleEl.textContent = title || 'Danh Mục Hoa';
  }
  scrollToProducts();
}

// 2. Lọc theo Chủ đề (Occasion / Keyword)
function navFilterTheme(keyword, title) {
  AppState.category = 'all';
  AppState.searchQuery = keyword;
  AppState.priceRange = 'all';
  AppState.color = 'all';
  const searchInput = document.getElementById('searchInput');
  if (searchInput) searchInput.value = keyword;

  renderCategories();
  fetchProducts();

  const titleEl = document.getElementById('currentSectionTitle');
  if (titleEl) {
    titleEl.textContent = title || `Chủ Đề: ${keyword}`;
  }
  scrollToProducts();
}

// 3. Lọc theo Thiết kế (Bó, Giỏ, Hộp, Kệ, Chậu...)
function navFilterDesign(keyword, title) {
  AppState.category = 'all';
  AppState.searchQuery = keyword;
  AppState.priceRange = 'all';
  AppState.color = 'all';
  const searchInput = document.getElementById('searchInput');
  if (searchInput) searchInput.value = keyword;

  renderCategories();
  fetchProducts();

  const titleEl = document.getElementById('currentSectionTitle');
  if (titleEl) {
    titleEl.textContent = title || `Thiết Kế: ${keyword}`;
  }
  scrollToProducts();
}

// 4. Lọc theo Loại hoa (Hồng, Hướng dương, Lan hồ điệp...)
function navFilterFlower(keyword, title) {
  AppState.category = 'all';
  AppState.searchQuery = keyword;
  AppState.priceRange = 'all';
  AppState.color = 'all';
  const searchInput = document.getElementById('searchInput');
  if (searchInput) searchInput.value = keyword;

  renderCategories();
  fetchProducts();

  const titleEl = document.getElementById('currentSectionTitle');
  if (titleEl) {
    titleEl.textContent = title || `Loại Hoa: ${keyword}`;
  }
  scrollToProducts();
}

// 5. Lọc Hoa tươi giảm giá / Flash Sale
function navFilterSale() {
  AppState.category = 'all';
  AppState.searchQuery = '';
  AppState.priceRange = 'all';
  AppState.color = 'all';

  const titleEl = document.getElementById('currentSectionTitle');
  if (titleEl) {
    titleEl.textContent = '🔥 Hoa Tươi Giảm Giá 30% - Ưu Đãi Đặc Biệt';
  }

  fetch('api/products.php')
    .then(res => res.json())
    .then(json => {
      if (json.success && json.data) {
        const saleItems = json.data.filter(p => (p.originalPrice && p.originalPrice > p.price) || (p.sale_price && p.sale_price > 0));
        AppState.filteredProducts = saleItems.length > 0 ? saleItems : json.data.slice(0, 8);
        renderProducts();
      }
    })
    .catch(() => {
      if (typeof FLOWER_PRODUCTS !== 'undefined') {
        AppState.filteredProducts = FLOWER_PRODUCTS.filter(p => p.originalPrice > p.price);
        renderProducts();
      }
    });

  scrollToProducts();
}

// ==========================================================================
// TRỢ GIÚP RENDER ĐỘNG SẢN PHẨM, THUỘC TÍNH ĐỘNG, BIẾN THỂ & COMBO
// ==========================================================================
function findProductInApp(idOrSlug) {
  const key = String(idOrSlug || '');
  const pools = [
    ...(Array.isArray(AppState.filteredProducts) ? AppState.filteredProducts : []),
    ...(Array.isArray(AppState.products) ? AppState.products : []),
    ...(typeof FLOWER_PRODUCTS !== 'undefined' && Array.isArray(FLOWER_PRODUCTS) ? FLOWER_PRODUCTS : [])
  ];
  return pools.find(p => String(p.id) === key || (p.slug && String(p.slug) === key)) || null;
}

function cacheHydratedProduct(full) {
  if (!full || !full.id) return;
  const idxF = AppState.filteredProducts.findIndex(p => String(p.id) === String(full.id));
  if (idxF >= 0) AppState.filteredProducts[idxF] = { ...AppState.filteredProducts[idxF], ...full };
  const idxP = AppState.products.findIndex(p => String(p.id) === String(full.id));
  if (idxP >= 0) AppState.products[idxP] = { ...AppState.products[idxP], ...full };
}

function getDefaultVariantForProduct(product) {
  const vars = Array.isArray(product?.variants) ? product.variants.filter(v => !v.status || v.status === 'active') : [];
  if (vars.length === 0) return null;
  return vars.find(v => Number(v.available_stock ?? Math.max(0, Number(v.stock_quantity || 0) - Number(v.reserved_quantity || 0))) > 0) || vars[0];
}

function getEffectiveProductStock(product, variant = null) {
  if (variant) {
    if (variant.available_stock !== undefined) return Math.max(0, Number(variant.available_stock));
    return Math.max(0, Number(variant.stock_quantity || 0) - Number(variant.reserved_quantity || 0));
  }
  if (product && product.available_stock !== undefined) return Math.max(0, Number(product.available_stock));
  return Math.max(0, Number(product?.stock_quantity || 0) - Number(product?.reserved_quantity || 0));
}

function getCartItemUnitPrice(item) {
  if (item && item.variantId && item.unitPrice !== undefined && item.unitPrice !== null) {
    return Number(item.unitPrice) || 0;
  }
  if (item && item.product) {
    return Number(item.product.price) || 0;
  }
  return 0;
}

function formatAttributeDisplayValue(attr) {
  if (!attr) return '';
  let val = attr.value_text !== undefined && attr.value_text !== null ? String(attr.value_text).trim() : '';
  if (attr.data_type === 'boolean') {
    if (val === '1' || val.toLowerCase() === 'true' || val.toLowerCase() === 'có') return 'Có';
    if (val === '0' || val.toLowerCase() === 'false' || val.toLowerCase() === 'không') return 'Không';
  }
  if (attr.data_type === 'multiselect' && Array.isArray(attr.value_json)) {
    val = attr.value_json.join(', ');
  }
  if (attr.unit && val && !val.toLowerCase().includes(String(attr.unit).toLowerCase())) {
    if (!Number.isNaN(Number(val))) {
      val = `${val} ${attr.unit}`;
    }
  }
  return val;
}

function buildProductGalleryImages(product) {
  const imgs = [];
  const seen = new Set();
  const pushImg = (path, thumb, alt, variantId = null, imageType = 'detail') => {
    const clean = String(path || '').trim();
    if (!clean || seen.has(clean)) return;
    seen.add(clean);
    imgs.push({
      path: clean,
      thumb: String(thumb || clean).trim(),
      alt: alt || product.name || 'Bloomora',
      variantId,
      imageType
    });
  };
  if (Array.isArray(product.images)) {
    product.images.forEach(img => pushImg(
      img.image_path || img.path || img.url,
      img.thumbnail_path || img.image_path || img.path || img.url,
      img.alt_text,
      img.variant_id || null,
      img.image_type || (img.is_primary ? 'main' : 'detail')
    ));
  }
  pushImg(product.image || product.thumbnail, product.thumbnail_small || product.image || product.thumbnail, product.name, null, 'main');
  if (Array.isArray(product.gallery)) {
    product.gallery.forEach(g => pushImg(g, g, product.name, null, 'detail'));
  }
  return imgs;
}

function switchModalGalleryImage(mode, imagePath, btnEl = null) {
  const mainImg = document.getElementById(`${mode}MainImg`);
  if (mainImg && imagePath) {
    mainImg.src = imagePath;
  }
  const container = document.getElementById(`${mode}GalleryThumbs`);
  if (container && btnEl) {
    container.querySelectorAll('button').forEach(b => {
      b.classList.remove('ring-2', 'ring-rose-500', 'border-rose-500');
      b.classList.add('border-stone-200', 'opacity-75');
    });
    btnEl.classList.add('ring-2', 'ring-rose-500', 'border-rose-500');
    btnEl.classList.remove('border-stone-200', 'opacity-75');
  }
}

function buildProductDynamicSpecsHtml(product, compact = true) {
  const vis = Array.isArray(product?.visible_attributes)
    ? product.visible_attributes.filter(a => {
        const display = formatAttributeDisplayValue(a);
        return display !== '';
      })
    : [];

  if (vis.length === 0) {
    const fallbackItems = [];
    if (product.primary_flower) fallbackItems.push({ label: 'Hoa / Thành phần chính', val: product.primary_flower });
    if (product.color_name || product.colorName) fallbackItems.push({ label: 'Tone màu', val: product.color_name || product.colorName });
    if (product.size_dimensions || product.size) fallbackItems.push({ label: 'Kích thước', val: product.size_dimensions || product.size });
    if (product.stem_count > 0) fallbackItems.push({ label: 'Số lượng cành', val: `${product.stem_count} cành` });
    if (fallbackItems.length === 0) return '';
    return `
      <div class="grid grid-cols-2 gap-2 text-xs text-stone-600 mb-4 pb-4 border-b border-stone-100">
        ${fallbackItems.map(it => `
          <div class="p-2.5 bg-stone-50/80 rounded-xl border border-stone-100">
            <span class="text-stone-400 block text-[10px] uppercase font-bold tracking-wider">${escapeHtml(it.label)}</span>
            <strong class="text-stone-800 text-[11px] block mt-0.5">${escapeHtml(it.val)}</strong>
          </div>
        `).join('')}
      </div>
    `;
  }

  const gridItems = vis.filter(a => a.data_type !== 'textarea' && formatAttributeDisplayValue(a).length <= 90);
  const longItems = compact ? [] : vis.filter(a => a.data_type === 'textarea' || formatAttributeDisplayValue(a).length > 90);

  return `
    <div class="mb-4 pb-4 border-b border-stone-100 space-y-2.5">
      ${gridItems.length > 0 ? `
        <div class="grid grid-cols-2 gap-2 text-xs text-stone-600">
          ${gridItems.map(attr => {
            const disp = formatAttributeDisplayValue(attr);
            return `
              <div class="p-2.5 bg-stone-50/90 rounded-xl border border-stone-100">
                <span class="text-stone-400 block text-[10px] uppercase font-bold tracking-wider truncate" title="${escapeHtml(attr.name)}">${escapeHtml(attr.name)}</span>
                <strong class="text-stone-800 text-[11px] font-semibold block mt-0.5 line-clamp-2" title="${escapeHtml(disp)}">${escapeHtml(disp)}</strong>
              </div>
            `;
          }).join('')}
        </div>
      ` : ''}
      ${longItems.map(attr => `
        <div class="p-3 bg-stone-50/80 rounded-xl border border-stone-100 text-xs">
          <span class="text-stone-400 block text-[10px] uppercase font-bold tracking-wider mb-1">${escapeHtml(attr.name)}</span>
          <p class="text-stone-700 leading-relaxed whitespace-pre-line">${escapeHtml(formatAttributeDisplayValue(attr))}</p>
        </div>
      `).join('')}
    </div>
  `;
}

function buildComboItemsHtml(product) {
  const items = Array.isArray(product?.combo_items) ? product.combo_items : [];
  if (items.length === 0) return '';
  const typeIcons = {
    flower: 'ph-flower-tulip text-rose-500',
    teddy: 'ph-bear text-amber-600',
    card: 'ph-envelope-simple text-sky-600',
    chocolate: 'ph-cookie text-amber-800',
    balloon: 'ph-confetti text-purple-600',
    other: 'ph-gift text-emerald-600'
  };
  return `
    <div class="mb-4 p-3.5 bg-amber-50/60 border border-amber-200/70 rounded-2xl">
      <div class="flex items-center justify-between mb-2">
        <span class="text-xs font-bold text-amber-900 flex items-center gap-1.5">
          <i class="ph ph-package text-base text-amber-600"></i>
          Thành phần trong Combo (${items.length} món)
        </span>
      </div>
      <div class="space-y-1.5">
        ${items.map(c => {
          const icon = typeIcons[c.component_type] || typeIcons.other;
          const qtyStr = Number(c.quantity || 1) > 0 ? `${Number(c.quantity)}${c.unit ? ' ' + c.unit : ''}` : '';
          const linkNote = c.linked_product_sku ? ` (${c.linked_product_sku})` : '';
          return `
            <div class="flex items-start justify-between gap-2 text-xs bg-white/80 px-2.5 py-1.5 rounded-lg border border-amber-100">
              <div class="flex items-center gap-2 min-w-0">
                <i class="ph ${icon} text-base shrink-0"></i>
                <div class="min-w-0">
                  <span class="font-semibold text-stone-800 truncate block">${escapeHtml(c.component_name || c.linked_product_name || '')}</span>
                  ${c.notes ? `<span class="text-[10px] text-stone-500 block">${escapeHtml(c.notes)}</span>` : ''}
                </div>
              </div>
              <span class="text-[11px] font-bold text-rose-600 shrink-0 whitespace-nowrap">${escapeHtml(qtyStr)}${escapeHtml(linkNote)}</span>
            </div>
          `;
        }).join('')}
      </div>
    </div>
  `;
}

function buildVariantSelectorHtml(mode, product, activeVariant) {
  const vars = Array.isArray(product?.variants) ? product.variants.filter(v => !v.status || v.status === 'active') : [];
  if (vars.length === 0) return '';
  return `
    <div class="mb-4 pb-4 border-b border-stone-100">
      <div class="flex items-center justify-between mb-2">
        <span class="text-xs font-bold text-stone-800 uppercase tracking-wider flex items-center gap-1.5">
          <i class="ph ph-sliders-horizontal text-rose-600 text-sm"></i>
          Chọn phiên bản / kích thước:
        </span>
        <span class="text-[11px] text-stone-400">${vars.length} tùy chọn</span>
      </div>
      <div class="grid grid-cols-1 sm:grid-cols-2 gap-2" id="${mode}VariantButtons">
        ${vars.map(v => {
          const isSelected = activeVariant && Number(activeVariant.id) === Number(v.id);
          const avail = Number(v.available_stock ?? Math.max(0, Number(v.stock_quantity || 0) - Number(v.reserved_quantity || 0)));
          const out = avail <= 0;
          return `
            <button
              type="button"
              data-variant-id="${v.id}"
              onclick="selectProductVariant('${mode}', ${v.id})"
              ${out ? 'disabled' : ''}
              class="text-left p-2.5 rounded-xl border text-xs transition flex items-center justify-between gap-2 ${
                out
                  ? 'bg-stone-100 border-stone-200 text-stone-400 cursor-not-allowed opacity-70'
                  : isSelected
                    ? 'bg-rose-50 border-rose-500 ring-2 ring-rose-500/20 text-rose-900 font-semibold'
                    : 'bg-white border-stone-200 hover:border-rose-300 text-stone-700'
              }"
            >
              <div class="min-w-0">
                <div class="font-bold truncate">${escapeHtml(v.variant_name)}</div>
                <div class="text-[10px] ${out ? 'text-stone-400' : 'text-stone-500'}">${out ? 'Hết hàng' : `Còn ${avail} mẫu`}</div>
              </div>
              <span class="font-bold text-rose-600 shrink-0">${formatCurrency(v.price)}</span>
            </button>
          `;
        }).join('')}
      </div>
    </div>
  `;
}

function selectProductVariant(mode, variantId) {
  const product = mode === 'detail' ? AppState.activeDetailProduct : AppState.activeQuickViewProduct;
  if (!product) return;
  const variant = (product.variants || []).find(v => Number(v.id) === Number(variantId));
  if (!variant) return;

  if (mode === 'detail') {
    AppState.activeDetailVariant = variant;
  } else {
    AppState.activeQuickViewVariant = variant;
  }

  // Đánh dấu nút biến thể đang chọn
  const wrap = document.getElementById(`${mode}VariantButtons`);
  if (wrap) {
    wrap.querySelectorAll('button[data-variant-id]').forEach(btn => {
      const match = Number(btn.getAttribute('data-variant-id')) === Number(variantId);
      btn.classList.toggle('bg-rose-50', match);
      btn.classList.toggle('border-rose-500', match);
      btn.classList.toggle('ring-2', match);
      btn.classList.toggle('ring-rose-500/20', match);
      btn.classList.toggle('text-rose-900', match);
      btn.classList.toggle('font-semibold', match);
      if (!match && !btn.disabled) {
        btn.classList.add('bg-white', 'border-stone-200', 'text-stone-700');
      }
    });
  }

  // Cập nhật Giá / Giá gốc / SKU / Tồn kho
  const priceEl = document.getElementById(`${mode}PriceDisplay`);
  const origEl = document.getElementById(`${mode}OrigPriceDisplay`);
  const discEl = document.getElementById(`${mode}DiscountBadge`);
  const skuEl = document.getElementById(`${mode}SkuDisplay`);
  const stockEl = document.getElementById(`${mode}StockDisplay`);
  const avail = getEffectiveProductStock(product, variant);

  if (priceEl) priceEl.textContent = formatCurrency(variant.price);
  if (skuEl) skuEl.textContent = variant.sku || product.sku || product.id;

  const orig = variant.original_price && Number(variant.original_price) > Number(variant.price)
    ? Number(variant.original_price)
    : 0;
  if (origEl) {
    if (orig > 0) {
      origEl.textContent = formatCurrency(orig);
      origEl.classList.remove('hidden');
    } else {
      origEl.classList.add('hidden');
    }
  }
  if (discEl) {
    if (orig > 0) {
      discEl.textContent = `Tiết kiệm ${formatCurrency(orig - Number(variant.price))}`;
      discEl.classList.remove('hidden');
    } else {
      discEl.classList.add('hidden');
    }
  }
  if (stockEl) {
    stockEl.innerHTML = avail > 0
      ? `<span class="text-emerald-700 bg-emerald-50 px-2.5 py-0.5 rounded-full text-[11px] font-bold">Còn ${avail} sản phẩm</span>`
      : `<span class="text-rose-700 bg-rose-50 px-2.5 py-0.5 rounded-full text-[11px] font-bold">Tạm hết hàng</span>`;
  }

  // Giới hạn lại số lượng mua theo tồn kho khả dụng
  if (mode === 'detail') {
    AppState.activeDetailQty = Math.max(1, Math.min(AppState.activeDetailQty || 1, Math.max(1, avail)));
    const qEl = document.getElementById('detailQtyDisplay');
    if (qEl) qEl.textContent = AppState.activeDetailQty;
  } else {
    qvQuantity = Math.max(1, Math.min(qvQuantity, Math.max(1, avail)));
    const qEl = document.getElementById('qvQtyDisplay');
    if (qEl) qEl.textContent = qvQuantity;
  }

  // Cập nhật trạng thái nút Thêm giỏ / Mua ngay
  const addBtn = document.getElementById(`${mode}AddToCartBtn`);
  const buyBtn = document.getElementById(`${mode}BuyNowBtn`);
  if (addBtn) addBtn.disabled = avail <= 0;
  if (buyBtn) buyBtn.disabled = avail <= 0;

  // Đổi ảnh xem trước nếu biến thể có ảnh gắn riêng
  const varImg = (product.images || []).find(im => Number(im.variant_id || 0) === Number(variantId));
  if (varImg && varImg.image_path) {
    switchModalGalleryImage(mode, varImg.image_path);
  }
}

function updateProductUrlParam(slugOrNull) {
  try {
    const url = new URL(window.location.href);
    if (slugOrNull) {
      url.searchParams.set('product', slugOrNull);
    } else {
      url.searchParams.delete('product');
    }
    window.history.replaceState({}, '', url.toString());
  } catch (e) {
    // ignore
  }
}

// Modal Xem Nhanh Sản Phẩm (Quick View)
function openQuickView(productId) {
  const cached = findProductInApp(productId);
  if (!cached) return;

  renderQuickViewModal(cached);

  // Tải chi tiết đầy đủ (thư viện ảnh, thuộc tính hiển thị, biến thể, thành phần combo) từ API
  fetch(`api/products.php?id=${encodeURIComponent(cached.id)}`)
    .then(r => r.json())
    .then(json => {
      if (!json.success || !json.data) return;
      cacheHydratedProduct(json.data);
      const modal = document.getElementById('quickViewModal');
      if (modal && !modal.classList.contains('hidden') && AppState.activeQuickViewProduct && String(AppState.activeQuickViewProduct.id) === String(cached.id)) {
        const hadVariantId = AppState.activeQuickViewVariant ? AppState.activeQuickViewVariant.id : null;
        renderQuickViewModal(json.data, hadVariantId, false);
      }
    })
    .catch(() => {});
}

function renderQuickViewModal(product, preserveVariantId = null, resetState = true) {
  AppState.activeQuickViewProduct = product;
  if (resetState) {
    qvQuantity = 1;
    const isKhaiTruong = (product.categorySlug || product.category) === 'khai-truong';
    const isChiaBuon = (product.categorySlug || product.category) === 'chia-buon';
    const typeCode = product.product_type_code || '';
    if (typeCode === 'greeting_card') {
      AppState.activeRibbonText = 'Gửi trọn yêu thương và những lời chúc tốt đẹp nhất đến bạn!';
    } else {
      AppState.activeRibbonText = isKhaiTruong
        ? 'Chúc Mừng Khai Trương Hồng Phát - Vạn Sự Hanh Thông'
        : isChiaBuon
        ? 'Kính Viếng - Thành Kính Phân Ưu Cùng Tang Quyến'
        : 'Chúc Mừng Sinh Nhật - Tuổi Mới Luôn Xinh Đẹp & Bình An!';
    }
  }

  let activeVar = null;
  if (preserveVariantId && Array.isArray(product.variants)) {
    activeVar = product.variants.find(v => Number(v.id) === Number(preserveVariantId)) || null;
  }
  if (!activeVar) {
    activeVar = getDefaultVariantForProduct(product);
  }
  AppState.activeQuickViewVariant = activeVar;

  const modal = document.getElementById('quickViewModal');
  const content = document.getElementById('quickViewContent');
  if (!modal || !content) return;

  const tags = Array.isArray(product.tags) ? product.tags : [];
  const gallery = buildProductGalleryImages(product);
  const mainPhoto = gallery[0]?.path || product.image || product.thumbnail;
  const effPrice = activeVar ? Number(activeVar.price) : Number(product.price);
  const effOrig = activeVar
    ? (Number(activeVar.original_price || 0) > effPrice ? Number(activeVar.original_price) : 0)
    : (Number(product.originalPrice || product.price) > effPrice ? Number(product.originalPrice) : 0);
  const effSku = activeVar ? (activeVar.sku || product.sku || product.id) : (product.sku || product.id);
  const availStock = getEffectiveProductStock(product, activeVar);
  const isOut = availStock <= 0;

  const typeCode = product.product_type_code || '';
  const customLabel = (typeCode === 'stand' || typeCode === 'wreath')
    ? 'In Băng Rôn / Liễn Chúc Mừng Miễn Phí'
    : typeCode === 'greeting_card'
      ? 'Nội Dung Ghi Trên Thiệp (Miễn Phí)'
      : 'Lời Chúc Băng Rôn / Thiệp Tặng Kèm (Miễn Phí)';

  content.innerHTML = `
    <div class="grid grid-cols-1 md:grid-cols-2 gap-8 p-6 lg:p-8">
      <!-- Cột 1: Ảnh đa góc & Cam kết -->
      <div>
        <div class="rounded-2xl overflow-hidden aspect-square bg-stone-100 shadow-md relative group">
          <img id="qvMainImg" src="${escapeHtml(mainPhoto)}" alt="${escapeHtml(product.name)}"
               onerror="bloomoraHandleImgError(this, '${escapeHtml(product.name)}')"
               onclick="openProductImageLightbox(this.src, '${escapeHtml(product.name)}')"
               class="w-full h-full object-cover cursor-zoom-in" />
          <button type="button" onclick="openProductImageLightbox(document.getElementById('qvMainImg')?.src || '${escapeHtml(mainPhoto)}', '${escapeHtml(product.name)}')"
                  class="absolute bottom-3 right-3 w-9 h-9 rounded-full bg-white/90 hover:bg-white text-stone-700 shadow flex items-center justify-center opacity-0 group-hover:opacity-100 transition" title="Phóng to ảnh">
            <i class="ph ph-magnifying-glass-plus text-lg"></i>
          </button>
          <div class="absolute top-4 left-4 flex flex-col gap-2">
            ${product.product_type_name ? `
              <span class="text-xs font-bold px-3 py-1 rounded-full bg-white/95 text-stone-800 shadow border border-stone-200 w-fit">
                <i class="ph ${escapeHtml(product.product_type_icon || 'ph-flower-lotus')} text-rose-600 mr-1"></i>${escapeHtml(product.product_type_name)}
              </span>
            ` : ''}
            ${tags.map(t => `
              <span class="text-xs font-bold px-3 py-1 rounded-full bg-rose-600 text-white shadow w-fit">
                ${escapeHtml(t)}
              </span>
            `).join('')}
          </div>
        </div>

        ${gallery.length > 1 ? `
          <div id="qvGalleryThumbs" class="mt-3 flex items-center gap-2 overflow-x-auto pb-1">
            ${gallery.map((g, idx) => `
              <button type="button" onclick="switchModalGalleryImage('qv', '${escapeHtml(g.path)}', this)"
                class="w-14 h-16 rounded-xl overflow-hidden border shrink-0 transition ${idx === 0 ? 'ring-2 ring-rose-500 border-rose-500' : 'border-stone-200 opacity-75 hover:opacity-100'}">
                <img src="${escapeHtml(g.path)}" alt="${escapeHtml(g.alt)}" class="w-full h-full object-cover" />
              </button>
            `).join('')}
          </div>
        ` : ''}

        <!-- Cam kết chất lượng chuẩn Bloomora -->
        <div class="mt-4 grid grid-cols-3 gap-2 text-center">
          <div class="p-2.5 bg-rose-50 rounded-xl">
            <i class="ph ph-camera text-rose-600 text-xl block mb-1"></i>
            <span class="text-[11px] font-medium text-gray-700">Chụp ảnh duyệt trước</span>
          </div>
          <div class="p-2.5 bg-rose-50 rounded-xl">
            <i class="ph ph-truck text-rose-600 text-xl block mb-1"></i>
            <span class="text-[11px] font-medium text-gray-700">Giao hỏa tốc 60p</span>
          </div>
          <div class="p-2.5 bg-rose-50 rounded-xl">
            <i class="ph ph-shield-check text-rose-600 text-xl block mb-1"></i>
            <span class="text-[11px] font-medium text-gray-700">Đổi mới nếu hoa héo</span>
          </div>
        </div>

        <button type="button" onclick="closeQuickView(); openProductDetailModal('${escapeHtml(product.slug || product.id)}')"
          class="mt-3 w-full py-2.5 px-4 bg-stone-100 hover:bg-stone-200 text-stone-800 rounded-xl text-xs font-bold transition flex items-center justify-center gap-1.5">
          <i class="ph ph-arrows-out-simple text-sm"></i>
          <span>Xem Trang Chi Tiết Đầy Đủ &amp; Sản Phẩm Liên Quan</span>
        </button>
      </div>

      <!-- Cột 2: Thông số động theo loại SP, Biến thể, Combo & Tùy biến -->
      <div class="flex flex-col justify-between">
        <div>
          <div class="flex items-center justify-between text-xs text-gray-500 mb-2 gap-2">
            <span class="uppercase tracking-wider font-semibold text-rose-600 truncate">${escapeHtml(product.categoryName || 'Hoa Tươi Nghệ Thuật')}</span>
            <span class="shrink-0">Mã SP: <strong id="qvSkuDisplay" class="text-gray-800">${escapeHtml(effSku)}</strong></span>
          </div>

          <h2 class="text-2xl font-bold text-gray-900 mb-1.5 font-serif-title">${escapeHtml(product.name)}</h2>

          <div class="flex flex-wrap items-center gap-2 mb-3 text-xs">
            <button type="button" onclick="scrollToReviews()" class="flex items-center text-amber-500 hover:text-amber-600 font-semibold transition" title="Xem chi tiết đánh giá">
              <span class="flex text-amber-400 mr-1.5 text-sm" id="qvRatingStarsTop">
                ${renderStarsHTML(product.rating || 5.0)}
              </span>
              <strong class="text-stone-900 text-sm mr-1" id="qvRatingValTop">${product.rating ? Number(product.rating).toFixed(1) : '5.0'}</strong>
              <span class="text-stone-400 underline" id="qvReviewsCountTop">(${product.reviewsCount || product.reviews_count || 1} đánh giá)</span>
            </button>
            <span id="qvStockDisplay">
              ${isOut
                ? '<span class="text-rose-700 bg-rose-50 px-2.5 py-0.5 rounded-full text-[11px] font-bold">Tạm hết hàng</span>'
                : `<span class="text-emerald-700 bg-emerald-50 px-2.5 py-0.5 rounded-full text-[11px] font-bold">Còn ${availStock} sản phẩm</span>`}
            </span>
          </div>

          <div class="flex items-center flex-wrap gap-2 mb-4">
            <span id="qvPriceDisplay" class="text-2xl font-extrabold text-rose-600">${formatCurrency(effPrice)}</span>
            <span id="qvOrigPriceDisplay" class="text-sm text-gray-400 line-through ${effOrig > effPrice ? '' : 'hidden'}">${effOrig > effPrice ? formatCurrency(effOrig) : ''}</span>
            <span id="qvDiscountBadge" class="text-xs font-bold px-2 py-0.5 rounded bg-red-100 text-red-600 ${effOrig > effPrice ? '' : 'hidden'}">
              ${effOrig > effPrice ? `Tiết kiệm ${formatCurrency(effOrig - effPrice)}` : ''}
            </span>
          </div>

          ${product.short_description ? `
            <p class="text-stone-600 text-xs leading-relaxed mb-3.5 bg-stone-50 p-2.5 rounded-xl border border-stone-200/60">
              <i class="ph ph-sparkle text-rose-600 mr-1"></i>${escapeHtml(product.short_description)}
            </p>
          ` : ''}

          <!-- Biến thể sản phẩm (nếu có) -->
          <div id="qvVariantsWrap">
            ${buildVariantSelectorHtml('qv', product, activeVar)}
          </div>

          <!-- Thành phần Combo (nếu là Combo) -->
          <div id="qvComboWrap">
            ${buildComboItemsHtml(product)}
          </div>

          <!-- Thuộc tính động riêng của Loại sản phẩm -->
          <div id="qvDynamicSpecsWrap">
            ${buildProductDynamicSpecsHtml(product, true)}
          </div>

          <div class="text-xs text-stone-500 mb-4 space-y-1.5">
            ${product.meaning ? `<p class="italic text-stone-600"><i class="ph ph-chat-centered-text text-rose-500 mr-1"></i><strong>Ý nghĩa:</strong> "${escapeHtml(product.meaning)}"</p>` : ''}
            ${product.care_guide ? `
              <p class="text-[11px] text-amber-800 bg-amber-50/70 p-2 rounded-lg border border-amber-200/50">
                <i class="ph ph-drop text-amber-600 mr-1"></i><strong>Cách chăm sóc:</strong> ${escapeHtml(product.care_guide)}
              </p>
            ` : ''}
            ${product.prep_time ? `
              <p class="text-[11px] text-stone-600"><i class="ph ph-clock text-rose-500 mr-1"></i><strong>Thời gian chuẩn bị:</strong> ${escapeHtml(product.prep_time)}</p>
            ` : ''}
          </div>

          <!-- Tùy chỉnh lời chúc / băng rôn / ghi chú đóng gói -->
          <div class="bg-gray-50 p-4 rounded-xl mb-4 border border-gray-200 space-y-2.5">
            <div class="flex items-center justify-between">
              <span class="text-xs font-bold text-gray-700 flex items-center">
                <i class="ph ph-text-t text-rose-600 mr-1.5 text-base"></i>
                ${escapeHtml(customLabel)}
              </span>
              <span class="text-[10px] text-emerald-600 bg-emerald-50 px-2 py-0.5 rounded font-medium">Miễn phí</span>
            </div>

            <div id="ribbonPreview" class="ribbon-banner-preview p-2.5 rounded-lg text-center text-xs sm:text-sm">
              ${escapeHtml(AppState.activeRibbonText)}
            </div>

            <input 
              type="text" 
              id="ribbonTextInput"
              value="${escapeHtml(AppState.activeRibbonText)}"
              oninput="updateRibbonLiveText(this.value)"
              placeholder="Nhập nội dung băng rôn hoặc lời chúc trên thiệp..."
              class="w-full text-xs px-3 py-2 bg-white border border-gray-300 rounded-lg focus:ring-2 focus:ring-rose-500 focus:outline-none"
            />
            <input 
              type="text" 
              id="qvPackNoteInput"
              placeholder="Ghi chú riêng (VD: phối giấy kem, giao bí mật, không để giá...)"
              class="w-full text-xs px-3 py-2 bg-white border border-gray-200 rounded-lg focus:ring-2 focus:ring-rose-500 focus:outline-none"
            />
          </div>

          <!-- Quà tặng kèm thêm (Add-ons) -->
          <div class="mb-5">
            <span class="text-xs font-bold text-gray-700 block mb-2">Tùy chọn quà tặng kèm thêm:</span>
            <div class="grid grid-cols-2 gap-2">
              ${(typeof GIFT_ADDONS !== 'undefined' ? GIFT_ADDONS : []).map(addon => `
                <label class="flex items-center p-2.5 bg-white border border-gray-200 rounded-xl cursor-pointer hover:border-rose-400 transition text-xs">
                  <input type="checkbox" name="qv_addon" value="${escapeHtml(addon.id)}" class="rounded text-rose-600 focus:ring-rose-500 mr-2">
                  <div class="flex-1 truncate">
                    <span class="font-medium text-gray-800 block truncate">${escapeHtml(addon.name)}</span>
                    <span class="text-rose-600 font-semibold">+${formatCurrency(addon.price)}</span>
                  </div>
                </label>
              `).join('')}
            </div>
          </div>
        </div>

        <!-- Nút đặt hàng -->
        <div class="pt-4 border-t border-gray-100 flex items-center space-x-3">
          <div class="flex items-center border border-gray-300 rounded-xl overflow-hidden bg-white">
            <button type="button" onclick="decrementQVQty()" class="px-3 py-2 text-gray-500 hover:bg-gray-100"><i class="ph ph-minus"></i></button>
            <span id="qvQtyDisplay" class="px-3 py-2 font-bold text-sm text-gray-800">${qvQuantity}</span>
            <button type="button" onclick="incrementQVQty()" class="px-3 py-2 text-gray-500 hover:bg-gray-100"><i class="ph ph-plus"></i></button>
          </div>

          <button 
            id="qvAddToCartBtn"
            type="button"
            onclick="addQuickViewToCart(false)"
            ${isOut ? 'disabled' : ''}
            class="flex-1 py-3 px-4 bg-rose-50 text-rose-600 hover:bg-rose-100 disabled:bg-stone-100 disabled:text-stone-400 rounded-xl font-bold text-sm transition flex items-center justify-center space-x-2"
          >
            <i class="ph ph-shopping-bag-open text-lg"></i>
            <span>${isOut ? 'Hết hàng' : 'Thêm Vào Giỏ'}</span>
          </button>

          <button 
            id="qvBuyNowBtn"
            type="button"
            onclick="addQuickViewToCart(true)"
            ${isOut ? 'disabled' : ''}
            class="flex-1 py-3 px-4 bg-rose-600 hover:bg-rose-700 disabled:bg-stone-300 text-white rounded-xl font-bold text-sm shadow-lg shadow-rose-600/30 transition flex items-center justify-center space-x-2"
          >
            <i class="ph ph-lightning text-lg"></i>
            <span>Mua Ngay</span>
          </button>
        </div>
      </div>
    </div>

    <!-- ================= KHỐI ĐÁNH GIÁ SẢN PHẨM & ẢNH THỰC TẾ ================= -->
    <div id="productReviewsSection" class="border-t border-stone-200 mt-6 pt-6 bg-stone-50/70 p-6 sm:p-8 rounded-b-3xl">
      <div id="productReviewsContent">
        <div class="text-center py-8 text-stone-400">
          <i class="ph ph-circle-notch animate-spin text-2xl text-rose-600"></i>
          <p class="text-xs mt-2">Đang tải đánh giá sản phẩm...</p>
        </div>
      </div>
    </div>
  `;

  if (resetState) {
    modal.classList.remove('hidden');
    document.body.classList.add('overflow-hidden');
    updateFloatingActionsVisibility();
    loadProductReviews(product.id, 1);
  }
}

function closeQuickView() {
  const modal = document.getElementById('quickViewModal');
  if (modal) {
    modal.classList.add('hidden');
    document.body.classList.remove('overflow-hidden');
    updateFloatingActionsVisibility();
  }
}

// ==========================================================================
// TRANG / MODAL CHI TIẾT SẢN PHẨM ĐẦY ĐỦ (?product=slug)
// ==========================================================================
async function openProductDetailModal(idOrSlug) {
  const modal = document.getElementById('productDetailModal');
  const content = document.getElementById('productDetailContent');
  if (!modal || !content) return;

  AppState.activeDetailQty = 1;
  AppState.activeDetailVariant = null;
  modal.classList.remove('hidden');
  document.body.classList.add('overflow-hidden');
  updateFloatingActionsVisibility();

  const cached = findProductInApp(idOrSlug);
  if (cached) {
    AppState.activeDetailProduct = cached;
    renderProductDetailBody(cached);
  } else {
    content.innerHTML = `
      <div class="py-16 text-center text-stone-400">
        <i class="ph ph-circle-notch animate-spin text-3xl text-rose-600"></i>
        <p class="text-xs mt-2">Đang tải chi tiết sản phẩm...</p>
      </div>
    `;
  }

  try {
    const isNum = /^\d+$/.test(String(idOrSlug));
    const query = isNum ? `id=${encodeURIComponent(idOrSlug)}` : `slug=${encodeURIComponent(idOrSlug)}`;
    const res = await fetch(`api/products.php?${query}`);
    const json = await res.json();
    if (json.success && json.data) {
      const full = json.data;
      cacheHydratedProduct(full);
      AppState.activeDetailProduct = full;
      updateProductUrlParam(full.slug || full.id);
      renderProductDetailBody(full);
    } else if (!cached) {
      content.innerHTML = `<div class="py-16 text-center text-rose-600 text-sm font-medium">${escapeHtml(json.message || 'Không tìm thấy sản phẩm.')}</div>`;
    }
  } catch (e) {
    if (!cached) {
      content.innerHTML = `<div class="py-16 text-center text-rose-600 text-sm">Không thể kết nối máy chủ để tải sản phẩm.</div>`;
    }
  }
}

function closeProductDetailModal() {
  const modal = document.getElementById('productDetailModal');
  if (modal) {
    modal.classList.add('hidden');
    document.body.classList.remove('overflow-hidden');
    updateFloatingActionsVisibility();
    updateProductUrlParam(null);
  }
}

function incrementDetailQty() {
  const maxStock = getEffectiveProductStock(AppState.activeDetailProduct, AppState.activeDetailVariant) || 99;
  if ((AppState.activeDetailQty || 1) >= maxStock) {
    showToast(`Số lượng tối đa còn lại là ${maxStock} sản phẩm.`, 'warning');
    return;
  }
  AppState.activeDetailQty = (AppState.activeDetailQty || 1) + 1;
  const el = document.getElementById('detailQtyDisplay');
  if (el) el.textContent = AppState.activeDetailQty;
}

function decrementDetailQty() {
  if ((AppState.activeDetailQty || 1) > 1) {
    AppState.activeDetailQty--;
    const el = document.getElementById('detailQtyDisplay');
    if (el) el.textContent = AppState.activeDetailQty;
  }
}

function addDetailProductToCart(buyNow = false) {
  const product = AppState.activeDetailProduct;
  if (!product) return;

  const ribbonInput = document.getElementById('detailCardMsgInput');
  const packNoteInput = document.getElementById('detailPackNoteInput');
  const checkedAddons = Array.from(document.querySelectorAll('input[name="detail_addon"]:checked'))
    .map(input => (typeof GIFT_ADDONS !== 'undefined' ? GIFT_ADDONS.find(a => a.id === input.value) : null))
    .filter(Boolean);

  const ok = addToCart(
    product.id,
    AppState.activeDetailQty || 1,
    ribbonInput ? ribbonInput.value.trim() : '',
    checkedAddons,
    {
      variantId: AppState.activeDetailVariant ? AppState.activeDetailVariant.id : null,
      packNote: packNoteInput ? packNoteInput.value.trim() : ''
    }
  );
  if (!ok) return;

  closeProductDetailModal();
  if (buyNow) {
    openCheckoutDrawer();
  }
}

function renderProductDetailBody(product) {
  const content = document.getElementById('productDetailContent');
  if (!content || !product) return;

  const activeVar = AppState.activeDetailVariant || getDefaultVariantForProduct(product);
  AppState.activeDetailVariant = activeVar;

  const gallery = buildProductGalleryImages(product);
  const mainPhoto = gallery[0]?.path || product.image || product.thumbnail;
  const tags = Array.isArray(product.tags) ? product.tags : [];
  const effPrice = activeVar ? Number(activeVar.price) : Number(product.price);
  const effOrig = activeVar
    ? (Number(activeVar.original_price || 0) > effPrice ? Number(activeVar.original_price) : 0)
    : (Number(product.originalPrice || product.price) > effPrice ? Number(product.originalPrice) : 0);
  const effSku = activeVar ? (activeVar.sku || product.sku || product.id) : (product.sku || product.id);
  const availStock = getEffectiveProductStock(product, activeVar);
  const isOut = availStock <= 0;

  const typeCode = product.product_type_code || '';
  const customPlaceholder = (typeCode === 'stand' || typeCode === 'wreath')
    ? 'Ví dụ: Công ty ABC Chúc Mừng Khai Trương Hồng Phát'
    : typeCode === 'greeting_card'
      ? 'Ví dụ: Chúc mừng ngày đặc biệt tràn ngập yêu thương...'
      : 'Ví dụ: Chúc bạn luôn vui vẻ và hạnh phúc...';

  const opBlocks = [];
  if (product.meaning) opBlocks.push({ icon: 'ph-chat-centered-text text-rose-500', title: 'Ý nghĩa thiết kế', body: product.meaning });
  if (product.care_guide) opBlocks.push({ icon: 'ph-drop text-amber-600', title: 'Hướng dẫn bảo quản', body: product.care_guide });
  if (product.prep_time) opBlocks.push({ icon: 'ph-clock text-sky-600', title: 'Thời gian chuẩn bị', body: product.prep_time });
  if (product.delivery_conditions) opBlocks.push({ icon: 'ph-truck text-emerald-600', title: 'Điều kiện giao hàng', body: product.delivery_conditions });
  if (product.replacement_policy) opBlocks.push({ icon: 'ph-shield-check text-purple-600', title: 'Cam kết đổi hoa / hỗ trợ', body: product.replacement_policy });

  const related = Array.isArray(product.related_products) ? product.related_products : [];

  content.innerHTML = `
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-8">
      <!-- Cột trái: Thư viện ảnh & Vận hành -->
      <div class="lg:col-span-5 space-y-4">
        <div class="rounded-2xl overflow-hidden aspect-square bg-stone-100 shadow-md relative border border-stone-200/70 group">
          <img id="detailMainImg" src="${escapeHtml(mainPhoto)}" alt="${escapeHtml(product.name)}"
               onerror="bloomoraHandleImgError(this, '${escapeHtml(product.name)}')"
               onclick="openProductImageLightbox(this.src, '${escapeHtml(product.name)}')"
               class="w-full h-full object-cover cursor-zoom-in" />
          <button type="button" onclick="openProductImageLightbox(document.getElementById('detailMainImg')?.src || '${escapeHtml(mainPhoto)}', '${escapeHtml(product.name)}')"
                  class="absolute bottom-3 right-3 w-10 h-10 rounded-full bg-white/90 hover:bg-white text-stone-700 shadow flex items-center justify-center opacity-0 group-hover:opacity-100 transition" title="Phóng to ảnh">
            <i class="ph ph-magnifying-glass-plus text-lg"></i>
          </button>
          <div class="absolute top-4 left-4 flex flex-col gap-1.5">
            ${product.product_type_name ? `
              <span class="text-xs font-bold px-3 py-1 rounded-full bg-white/95 text-stone-800 shadow border border-stone-200 w-fit">
                <i class="ph ${escapeHtml(product.product_type_icon || 'ph-flower-lotus')} text-rose-600 mr-1"></i>${escapeHtml(product.product_type_name)}
              </span>
            ` : ''}
            ${tags.map(t => `<span class="text-[11px] font-bold px-2.5 py-0.5 rounded-full bg-rose-600 text-white shadow w-fit">${escapeHtml(t)}</span>`).join('')}
          </div>
        </div>

        ${gallery.length > 1 ? `
          <div id="detailGalleryThumbs" class="flex items-center gap-2 overflow-x-auto pb-1">
            ${gallery.map((g, idx) => `
              <button type="button" onclick="switchModalGalleryImage('detail', '${escapeHtml(g.path)}', this)"
                class="w-16 h-20 rounded-xl overflow-hidden border shrink-0 transition ${idx === 0 ? 'ring-2 ring-rose-500 border-rose-500' : 'border-stone-200 opacity-75 hover:opacity-100'}">
                <img src="${escapeHtml(g.path)}" alt="${escapeHtml(g.alt)}" class="w-full h-full object-cover" />
              </button>
            `).join('')}
          </div>
        ` : ''}

        ${opBlocks.length > 0 ? `
          <div class="space-y-2 pt-2">
            ${opBlocks.map(b => `
              <div class="p-3 rounded-xl bg-stone-50 border border-stone-200/60 text-xs">
                <div class="font-bold text-stone-800 mb-0.5 flex items-center gap-1.5">
                  <i class="ph ${b.icon} text-base"></i>
                  <span>${escapeHtml(b.title)}</span>
                </div>
                <p class="text-stone-600 leading-relaxed">${escapeHtml(b.body)}</p>
              </div>
            `).join('')}
          </div>
        ` : ''}
      </div>

      <!-- Cột phải: Giá, Biến thể, Thông số động, Tùy chỉnh & Đặt mua -->
      <div class="lg:col-span-7 flex flex-col justify-between space-y-5">
        <div>
          <div class="flex flex-wrap items-center justify-between gap-2 text-xs text-stone-500 mb-2">
            <span class="uppercase tracking-wider font-bold text-rose-600">${escapeHtml(product.categoryName || 'Hoa Tươi Bloomora')}</span>
            <span>SKU: <strong id="detailSkuDisplay" class="font-mono text-stone-800">${escapeHtml(effSku)}</strong></span>
          </div>

          <h2 class="text-2xl sm:text-3xl font-bold text-stone-900 font-serif-title mb-2">${escapeHtml(product.name)}</h2>

          <div class="flex flex-wrap items-center gap-3 mb-4 text-xs">
            <span class="flex items-center text-amber-500 font-semibold">
              <span class="flex text-amber-400 mr-1.5 text-sm">${renderStarsHTML(product.rating || 5.0)}</span>
              <strong class="text-stone-900 text-sm mr-1">${product.rating ? Number(product.rating).toFixed(1) : '5.0'}</strong>
              <span class="text-stone-400">(${product.reviewsCount || product.reviews_count || 1} đánh giá)</span>
            </span>
            <span id="detailStockDisplay">
              ${isOut
                ? '<span class="text-rose-700 bg-rose-50 px-2.5 py-0.5 rounded-full text-[11px] font-bold">Tạm hết hàng</span>'
                : `<span class="text-emerald-700 bg-emerald-50 px-2.5 py-0.5 rounded-full text-[11px] font-bold">Còn ${availStock} sản phẩm</span>`}
            </span>
          </div>

          <div class="flex items-center flex-wrap gap-3 mb-4 p-3.5 rounded-2xl bg-rose-50/60 border border-rose-100">
            <span id="detailPriceDisplay" class="text-3xl font-extrabold text-rose-600 font-serif-title">${formatCurrency(effPrice)}</span>
            <span id="detailOrigPriceDisplay" class="text-sm text-stone-400 line-through ${effOrig > effPrice ? '' : 'hidden'}">${effOrig > effPrice ? formatCurrency(effOrig) : ''}</span>
            <span id="detailDiscountBadge" class="text-xs font-bold px-2.5 py-0.5 rounded-full bg-rose-600 text-white ${effOrig > effPrice ? '' : 'hidden'}">
              ${effOrig > effPrice ? `Tiết kiệm ${formatCurrency(effOrig - effPrice)}` : ''}
            </span>
          </div>

          ${product.short_description ? `
            <p class="text-stone-700 text-sm leading-relaxed mb-4">${escapeHtml(product.short_description)}</p>
          ` : ''}

          <!-- Chọn Biến thể -->
          <div id="detailVariantsWrap">
            ${buildVariantSelectorHtml('detail', product, activeVar)}
          </div>

          <!-- Thành phần Combo (nếu có) -->
          <div id="detailComboWrap">
            ${buildComboItemsHtml(product)}
          </div>

          <!-- Thông số kỹ thuật theo Loại SP -->
          <div class="mb-2">
            <h4 class="text-xs font-bold uppercase tracking-wider text-stone-700 mb-2 flex items-center gap-1.5">
              <i class="ph ph-info text-rose-600 text-sm"></i>
              <span>Thông số &amp; Thuộc tính thiết kế</span>
            </h4>
            <div id="detailDynamicSpecsWrap">
              ${buildProductDynamicSpecsHtml(product, false)}
            </div>
          </div>

          <!-- Tùy chỉnh lời chúc & ghi chú -->
          <div class="bg-stone-50 p-4 rounded-2xl border border-stone-200 space-y-2.5 mb-4">
            <span class="text-xs font-bold text-stone-800 block">Tùy chỉnh lời chúc / băng rôn / đóng gói</span>
            <input type="text" id="detailCardMsgInput" placeholder="${escapeHtml(customPlaceholder)}"
              class="w-full text-xs px-3 py-2.5 bg-white border border-stone-300 rounded-xl focus:ring-2 focus:ring-rose-500 focus:outline-none" />
            <input type="text" id="detailPackNoteInput" placeholder="Ghi chú riêng cho Florist (nếu có)..."
              class="w-full text-xs px-3 py-2 bg-white border border-stone-200 rounded-xl focus:ring-2 focus:ring-rose-500 focus:outline-none" />
          </div>

          <!-- Quà tặng kèm thêm -->
          <div class="mb-4">
            <span class="text-xs font-bold text-stone-700 block mb-2">Chọn thêm quà tặng đi kèm:</span>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
              ${(typeof GIFT_ADDONS !== 'undefined' ? GIFT_ADDONS : []).map(addon => `
                <label class="flex items-center p-2.5 bg-white border border-stone-200 rounded-xl cursor-pointer hover:border-rose-400 transition text-xs">
                  <input type="checkbox" name="detail_addon" value="${escapeHtml(addon.id)}" class="rounded text-rose-600 focus:ring-rose-500 mr-2">
                  <div class="flex-1 truncate">
                    <span class="font-medium text-stone-800 block truncate">${escapeHtml(addon.name)}</span>
                    <span class="text-rose-600 font-semibold">+${formatCurrency(addon.price)}</span>
                  </div>
                </label>
              `).join('')}
            </div>
          </div>
        </div>

        <!-- Nút Thêm Vào Giỏ / Mua Ngay -->
        <div class="pt-4 border-t border-stone-200 flex flex-wrap items-center gap-3">
          <div class="flex items-center border border-stone-300 rounded-xl overflow-hidden bg-white">
            <button type="button" onclick="decrementDetailQty()" class="px-3.5 py-2.5 text-stone-600 hover:bg-stone-100"><i class="ph ph-minus"></i></button>
            <span id="detailQtyDisplay" class="px-4 py-2.5 font-bold text-sm text-stone-900">1</span>
            <button type="button" onclick="incrementDetailQty()" class="px-3.5 py-2.5 text-stone-600 hover:bg-stone-100"><i class="ph ph-plus"></i></button>
          </div>

          <button id="detailAddToCartBtn" type="button" onclick="addDetailProductToCart(false)" ${isOut ? 'disabled' : ''}
            class="flex-1 py-3 px-4 bg-rose-50 text-rose-600 hover:bg-rose-100 disabled:bg-stone-100 disabled:text-stone-400 rounded-xl font-bold text-sm transition flex items-center justify-center gap-2">
            <i class="ph ph-shopping-bag-open text-lg"></i>
            <span>${isOut ? 'Tạm hết hàng' : 'Thêm Vào Giỏ Hàng'}</span>
          </button>

          <button id="detailBuyNowBtn" type="button" onclick="addDetailProductToCart(true)" ${isOut ? 'disabled' : ''}
            class="flex-1 py-3 px-5 bg-rose-600 hover:bg-rose-700 disabled:bg-stone-300 text-white rounded-xl font-bold text-sm shadow-lg shadow-rose-600/25 transition flex items-center justify-center gap-2">
            <i class="ph ph-lightning text-lg"></i>
            <span>Mua Ngay</span>
          </button>
        </div>
      </div>
    </div>

    ${related.length > 0 ? `
      <div class="mt-8 pt-6 border-t border-stone-200">
        <div class="flex items-center justify-between mb-4">
          <h4 class="font-serif-title text-lg font-bold text-stone-900">Mẫu Hoa Tương Tự Bạn Có Thể Thích</h4>
        </div>
        <div class="grid grid-cols-2 sm:grid-cols-4 gap-4">
          ${related.map(rp => `
            <div onclick="openProductDetailModal('${escapeHtml(rp.slug || rp.id)}')"
              class="cursor-pointer group bg-white rounded-2xl border border-stone-200/80 overflow-hidden hover:border-rose-300 hover:shadow-md transition">
              <div class="aspect-square bg-stone-100 overflow-hidden">
                <img src="${escapeHtml(rp.thumbnail_small || rp.image || rp.thumbnail)}" alt="${escapeHtml(rp.name)}"
                     onerror="bloomoraHandleImgError(this, '${escapeHtml(rp.name)}')"
                     class="w-full h-full object-cover group-hover:scale-105 transition duration-300" loading="lazy" />
              </div>
              <div class="p-3">
                <div class="text-[10px] text-stone-400 font-semibold mb-0.5">${escapeHtml(rp.product_type_name || rp.categoryName || '')}</div>
                <div class="text-xs font-bold text-stone-900 line-clamp-2 group-hover:text-rose-600 transition mb-1">${escapeHtml(rp.name)}</div>
                <div class="text-xs font-extrabold text-rose-600">${formatCurrency(rp.price_min ?? rp.price)}</div>
              </div>
            </div>
          `).join('')}
        </div>
      </div>
    ` : ''}
  `;
}

// ==========================================================================
// HỆ THỐNG ĐÁNH GIÁ SẢN PHẨM (PRODUCT REVIEWS & REAL PHOTOS ENGINE)
// ==========================================================================

function renderStarsHTML(rating, size = 'text-sm') {
  const num = Number(rating) || 5;
  const full = Math.floor(num);
  const half = (num - full) >= 0.5 ? 1 : 0;
  const empty = 5 - full - half;
  let html = '';
  for (let i = 0; i < full; i++) html += `<i class="ph-fill ph-star text-amber-400 ${size}"></i>`;
  if (half) html += `<i class="ph-fill ph-star-half text-amber-400 ${size}"></i>`;
  for (let i = 0; i < empty; i++) html += `<i class="ph ph-star text-stone-300 ${size}"></i>`;
  return html;
}

function scrollToReviews() {
  const section = document.getElementById('productReviewsSection');
  if (section) {
    section.scrollIntoView({ behavior: 'smooth' });
  }
}

async function loadProductReviews(productId, page = 1, append = false) {
  AppState.reviews.productId = productId;
  AppState.reviews.currentPage = page;

  const content = document.getElementById('productReviewsContent');
  if (!content) return;

  if (!append) {
    content.innerHTML = `
      <div class="text-center py-8 text-stone-400">
        <i class="ph ph-circle-notch animate-spin text-2xl text-rose-600"></i>
        <p class="text-xs mt-2">Đang tải đánh giá sản phẩm...</p>
      </div>
    `;
  }

  try {
    const params = new URLSearchParams({
      product_id: productId,
      page: page,
      limit: 5,
      rating: AppState.reviews.ratingFilter,
      has_image: AppState.reviews.hasImageFilter ? '1' : '0',
      sort: AppState.reviews.sortBy
    });

    const res = await fetch(`api/reviews.php?${params.toString()}`);
    const json = await res.json();

    if (!json.success) {
      content.innerHTML = `<div class="text-center py-6 text-xs text-rose-600">${escapeHtml(json.message || 'Lỗi tải đánh giá')}</div>`;
      return;
    }

    AppState.reviews.summary = json.summary;
    AppState.reviews.eligibility = json.eligibility;
    AppState.reviews.pagination = json.pagination;

    if (append) {
      AppState.reviews.items = [...AppState.reviews.items, ...json.data];
    } else {
      AppState.reviews.items = json.data;
    }

    renderReviewsUI(json.summary, json.eligibility, AppState.reviews.items, json.pagination);

    // Cập nhật điểm sao góc trên của modal
    const topStars = document.getElementById('qvRatingStarsTop');
    const topVal = document.getElementById('qvRatingValTop');
    const topCount = document.getElementById('qvReviewsCountTop');
    if (topStars && json.summary) {
      topStars.innerHTML = renderStarsHTML(json.summary.average_rating);
      if (topVal) topVal.textContent = json.summary.average_rating.toFixed(1);
      if (topCount) topCount.textContent = `(${json.summary.total_reviews} đánh giá)`;
    }
  } catch (err) {
    console.error('[Load Reviews Error]', err);
    content.innerHTML = `<div class="text-center py-6 text-xs text-stone-400">Không thể kết nối đến máy chủ để tải đánh giá.</div>`;
  }
}

function renderReviewsUI(summary, eligibility, reviews, pagination) {
  const container = document.getElementById('productReviewsContent');
  if (!container) return;

  const total = summary.total_reviews || 0;
  const avg = Number(summary.average_rating || 5).toFixed(1);
  const starsBreakdown = summary.stars_breakdown || {
    5: { count: 0, percentage: 0 },
    4: { count: 0, percentage: 0 },
    3: { count: 0, percentage: 0 },
    2: { count: 0, percentage: 0 },
    1: { count: 0, percentage: 0 }
  };
  const withImages = summary.with_images_count || 0;

  let html = `
    <!-- Header Khối Đánh Giá -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between pb-5 border-b border-stone-200 gap-3">
      <div>
        <h3 class="text-xl font-bold text-stone-900 font-serif-title flex items-center gap-2">
          <span>Đánh Giá Từ Khách Hàng</span>
          <span class="text-xs bg-rose-100 text-rose-700 px-2.5 py-0.5 rounded-full font-bold">Xác minh đơn hàng</span>
        </h3>
        <p class="text-xs text-stone-500 mt-1">100% nhận xét và ảnh thực tế từ khách hàng đã đặt hoa thành công tại Bloomora</p>
      </div>

      <!-- Nút Viết Đánh Giá (Call to Action) -->
      <div>
        ${renderEligibilityCTA(eligibility)}
      </div>
    </div>

    <!-- KHỐI FORM GỬI ĐÁNH GIÁ (MẶC ĐỊNH ẨN, MỞ KHI BẤM NÚT) -->
    <div id="writeReviewFormWrap" class="${AppState.reviews.isFormOpen ? 'block' : 'hidden'} mt-5 p-5 bg-white rounded-2xl border border-rose-200 shadow-sm transition-all duration-300">
      ${renderWriteReviewForm(eligibility)}
    </div>

    <!-- KHỐI TỔNG QUAN ĐIỂM SỐ & BIỂU ĐỒ PHÂN BỐ SAO -->
    <div class="mt-6 p-5 sm:p-6 bg-white rounded-2xl border border-stone-200/80 shadow-xs grid grid-cols-1 md:grid-cols-12 gap-6 items-center">
      <!-- Cột 1: Điểm số trung bình -->
      <div class="md:col-span-4 text-center md:border-r border-stone-100 md:pr-6">
        <div class="text-5xl font-extrabold text-stone-900 font-serif-title">${avg}</div>
        <div class="flex justify-center text-amber-400 text-lg my-1.5">
          ${renderStarsHTML(avg, 'text-lg')}
        </div>
        <div class="text-xs text-stone-500 font-medium">Dựa trên <strong>${total}</strong> lượt đánh giá hợp lệ</div>
        ${withImages > 0 ? `
          <div class="mt-2 text-[11px] text-emerald-700 bg-emerald-50 px-2.5 py-1 rounded-full inline-flex items-center">
            <i class="ph ph-camera mr-1 text-xs"></i> <strong>${withImages}</strong> đánh giá có ảnh chụp hoa thật
          </div>
        ` : ''}
      </div>

      <!-- Cột 2: Phân bố sao thực tế -->
      <div class="md:col-span-8 space-y-2">
        ${[5, 4, 3, 2, 1].map(star => {
          const item = starsBreakdown[star] || { count: 0, percentage: 0 };
          return `
            <div class="flex items-center text-xs text-stone-600 gap-3 cursor-pointer hover:text-stone-900" onclick="filterReviewsByRating(${star})">
              <span class="w-12 font-medium flex items-center justify-end">
                <span>${star}</span>
                <i class="ph-fill ph-star text-amber-400 ml-1"></i>
              </span>
              <div class="review-progress-track">
                <div class="review-progress-fill" style="width: ${item.percentage}%;"></div>
              </div>
              <span class="w-16 text-right font-medium text-stone-400">
                ${item.count} (${item.percentage}%)
              </span>
            </div>
          `;
        }).join('')}
      </div>
    </div>

    <!-- BỘ LỌC ĐÁNH GIÁ (FILTER PILLS) & SẮP XẾP -->
    <div class="mt-6 flex flex-wrap items-center justify-between gap-3">
      <div class="flex flex-wrap items-center gap-2">
        <button type="button" 
                onclick="filterReviewsByRating('all')" 
                class="review-pill-filter ${AppState.reviews.ratingFilter === 'all' && !AppState.reviews.hasImageFilter ? 'active' : ''}">
          Tất cả (${total})
        </button>

        ${[5, 4, 3, 2, 1].map(star => `
          <button type="button" 
                  onclick="filterReviewsByRating(${star})" 
                  class="review-pill-filter ${AppState.reviews.ratingFilter == star ? 'active' : ''}">
            ${star} Sao (${starsBreakdown[star]?.count || 0})
          </button>
        `).join('')}

        <button type="button" 
                onclick="toggleReviewsHasImage()" 
                class="review-pill-filter flex items-center gap-1 ${AppState.reviews.hasImageFilter ? 'active' : ''}">
          <i class="ph ph-camera text-sm"></i> Có hình ảnh (${withImages})
        </button>
      </div>

      <!-- Sắp xếp -->
      <div class="flex items-center space-x-2 text-xs">
        <span class="text-stone-400">Sắp xếp:</span>
        <select onchange="changeReviewsSort(this.value)" class="bg-white border border-stone-200 rounded-xl px-3 py-1.5 text-xs text-stone-700 font-medium focus:ring-1 focus:ring-rose-500 focus:outline-none">
          <option value="priority" ${AppState.reviews.sortBy === 'priority' ? 'selected' : ''}>Ưu tiên có ảnh thực tế</option>
          <option value="newest" ${AppState.reviews.sortBy === 'newest' ? 'selected' : ''}>Mới nhất</option>
          <option value="highest" ${AppState.reviews.sortBy === 'highest' ? 'selected' : ''}>Điểm đánh giá cao</option>
          <option value="lowest" ${AppState.reviews.sortBy === 'lowest' ? 'selected' : ''}>Điểm đánh giá thấp</option>
        </select>
      </div>
    </div>

    <!-- DANH SÁCH CÁC BÀI ĐÁNH GIÁ THỰC TẾ -->
    <div class="mt-6 space-y-4" id="reviewsListItems">
      ${renderReviewsList(reviews)}
    </div>

    <!-- PHÂN TRANG / XEM THÊM ĐÁNH GIÁ -->
    ${pagination && pagination.has_more ? `
      <div class="mt-6 text-center">
        <button type="button" onclick="loadMoreReviews()" class="px-6 py-2.5 bg-white hover:bg-stone-100 text-stone-700 font-semibold text-xs rounded-xl border border-stone-200 shadow-xs transition flex items-center space-x-1.5 mx-auto">
          <span>Xem Thêm Đánh Giá Khác</span>
          <i class="ph ph-caret-down"></i>
        </button>
      </div>
    ` : ''}
  `;

  container.innerHTML = html;
}

function renderEligibilityCTA(eligibility) {
  if (!eligibility) return '';

  if (eligibility.can_review) {
    return `
      <button type="button" onclick="toggleReviewForm()" class="px-4 py-2 bg-rose-600 hover:bg-rose-700 text-white rounded-xl text-xs font-bold shadow-md shadow-rose-600/20 transition flex items-center space-x-1.5">
        <i class="ph ph-pencil-simple-line-bold text-sm"></i>
        <span>${AppState.reviews.isFormOpen ? 'Đóng Form Đánh Giá' : 'Viết Đánh Giá Của Bạn'}</span>
      </button>
    `;
  }

  if (eligibility.reason === 'login_required') {
    return `
      <button type="button" onclick="openAuthModal('login')" class="px-3.5 py-1.5 bg-stone-100 hover:bg-stone-200 text-stone-700 rounded-xl text-xs font-medium transition flex items-center space-x-1">
        <i class="ph ph-user text-sm"></i>
        <span>Đăng nhập để đánh giá</span>
      </button>
    `;
  }

  if (eligibility.reason === 'already_reviewed') {
    return `
      <span class="text-xs text-emerald-700 bg-emerald-50 px-3 py-1.5 rounded-xl font-medium inline-flex items-center">
        <i class="ph ph-check-circle mr-1"></i> Bạn đã đánh giá sản phẩm này
      </span>
    `;
  }

  // Chưa mua hoặc đơn hàng chưa hoàn thành
  return `
    <span class="text-[11px] text-stone-400 bg-stone-100 px-3 py-1.5 rounded-xl inline-flex items-center" title="${escapeHtml(eligibility.message)}">
      <i class="ph ph-shield-check mr-1 text-emerald-600"></i> Đánh giá xác minh theo đơn mua
    </span>
  `;
}

function renderWriteReviewForm(eligibility) {
  if (!eligibility || !eligibility.can_review) return '';

  const tags = ['Hoa tươi lâu', 'Đóng gói cẩn thận', 'Giao đúng giờ', 'Giống hình 100%', 'Florist cắm rất khéo', 'Mùi thơm tự nhiên'];

  return `
    <form onsubmit="handleReviewSubmit(event)" class="space-y-4">
      <div class="flex items-center justify-between pb-3 border-b border-stone-100">
        <div>
          <h4 class="font-bold text-sm text-stone-900">Gửi Đánh Giá Cho Đơn Hàng #${escapeHtml(eligibility.order_code)}</h4>
          <p class="text-[11px] text-stone-400">Trải nghiệm thật của bạn sẽ giúp những người yêu hoa khác an tâm mua sắm</p>
        </div>
        <button type="button" onclick="toggleReviewForm()" class="text-stone-400 hover:text-stone-600">
          <i class="ph ph-x text-base"></i>
        </button>
      </div>

      <!-- Chọn số sao (Bắt buộc) -->
      <div>
        <label class="block text-xs font-semibold text-stone-700 mb-1.5">1. Bạn đánh giá sản phẩm này mấy sao? <span class="text-rose-600">*</span></label>
        <div class="star-rating-interactive" id="reviewStarPicker">
          ${[1, 2, 3, 4, 5].map(s => `
            <button type="button" onclick="setReviewStars(${s})" title="${s} sao">
              <i class="ph-fill ph-star text-2xl ${s <= AppState.reviews.selectedStars ? 'text-amber-400' : 'text-stone-300'}"></i>
            </button>
          `).join('')}
        </div>
        <span class="text-[11px] font-semibold text-amber-600 ml-2" id="starRatingLabel">
          ${getStarLabel(AppState.reviews.selectedStars)}
        </span>
      </div>

      <!-- Tiêu chí nhanh cho hoa tươi -->
      <div>
        <label class="block text-xs font-semibold text-stone-700 mb-1.5">2. Điểm bạn ưng ý nhất về bó hoa này:</label>
        <div class="flex flex-wrap gap-2">
          ${tags.map(t => {
            const isSel = AppState.reviews.selectedTags.includes(t);
            return `
              <button type="button" 
                      onclick="toggleReviewTag('${escapeHtml(t)}')"
                      class="px-3 py-1 rounded-full text-xs font-medium border transition ${
                        isSel 
                          ? 'bg-rose-50 border-rose-500 text-rose-700 font-semibold' 
                          : 'bg-stone-50 border-stone-200 text-stone-600 hover:border-stone-300'
                      }">
                ${t}
              </button>
            `;
          }).join('')}
        </div>
      </div>

      <!-- Nội dung nhận xét -->
      <div>
        <label class="block text-xs font-semibold text-stone-700 mb-1.5">3. Chia sẻ chi tiết trải nghiệm của bạn:</label>
        <textarea id="reviewCommentInput" rows="3" required maxlength="2000"
                  placeholder="Chia sẻ cảm nhận về độ tươi của hoa, màu sắc thực tế, cách đóng gói và thái độ giao hàng..." 
                  class="w-full text-xs p-3 bg-stone-50 border border-stone-300 rounded-xl focus:ring-2 focus:ring-rose-500 focus:outline-none"></textarea>
      </div>

      <!-- Tải ảnh thực tế (Tối đa 5 ảnh) -->
      <div>
        <label class="block text-xs font-semibold text-stone-700 mb-1.5">4. Đính kèm ảnh thực tế hoa bạn đã nhận (Tối đa 5 ảnh, định dạng JPG/PNG/WEBP):</label>
        <input type="file" id="reviewFileInput" accept="image/jpeg,image/png,image/webp" multiple onchange="handleReviewFilesChanged(event)" class="hidden" />

        <div class="flex flex-wrap gap-2.5 items-center">
          <button type="button" onclick="document.getElementById('reviewFileInput').click()" class="h-20 w-20 rounded-xl border-2 border-dashed border-stone-300 hover:border-rose-500 bg-stone-50 text-stone-400 hover:text-rose-600 flex flex-col items-center justify-center text-xs transition">
            <i class="ph ph-camera text-xl mb-1"></i>
            <span class="text-[10px] font-bold">Thêm ảnh</span>
          </button>

          <!-- Previews Container -->
          <div id="reviewPhotosPreviewGrid" class="flex flex-wrap gap-2.5">
            ${AppState.reviews.selectedFiles.map((fileObj, idx) => `
              <div class="relative w-20 h-20 rounded-xl overflow-hidden border border-stone-200 shadow-xs">
                <img src="${fileObj.previewUrl}" alt="Preview" class="w-full h-full object-cover" />
                <button type="button" onclick="removeReviewFile(${idx})" class="absolute top-1 right-1 w-5 h-5 rounded-full bg-black/60 text-white flex items-center justify-center text-[10px] hover:bg-rose-600 transition">
                  <i class="ph ph-x-bold"></i>
                </button>
              </div>
            `).join('')}
          </div>
        </div>
        <span class="text-[11px] text-stone-400 mt-1 block">Hình ảnh thực tế sẽ giúp cộng đồng đánh giá chính xác chất lượng cắm hoa của nghệ nhân.</span>
      </div>

      <!-- Action buttons -->
      <div class="pt-3 border-t border-stone-100 flex items-center justify-end space-x-2">
        <button type="button" onclick="toggleReviewForm()" class="px-4 py-2 bg-stone-100 hover:bg-stone-200 text-stone-600 rounded-xl text-xs font-medium transition">
          Hủy Bỏ
        </button>
        <button type="submit" id="submitReviewBtn" class="px-5 py-2 bg-rose-600 hover:bg-rose-700 text-white rounded-xl text-xs font-bold shadow-md shadow-rose-600/30 transition flex items-center space-x-1.5">
          <i class="ph ph-paper-plane-right-bold"></i>
          <span>Gửi Đánh Giá Xác Minh</span>
        </button>
      </div>
    </form>
  `;
}

function renderReviewsList(reviews) {
  if (!reviews || reviews.length === 0) {
    return `
      <div class="text-center py-12 bg-white rounded-2xl border border-stone-100">
        <div class="w-12 h-12 rounded-full bg-rose-50 text-rose-500 flex items-center justify-center mx-auto text-xl mb-2">
          <i class="ph ph-chat-circle-dots"></i>
        </div>
        <h4 class="font-bold text-stone-700 text-sm">Chưa có đánh giá nào phù hợp với bộ lọc</h4>
        <p class="text-xs text-stone-400 mt-1">Hãy là người đầu tiên chia sẻ cảm nhận về mẫu hoa này nhé!</p>
      </div>
    `;
  }

  return reviews.map(r => {
    const initials = r.customer_name ? r.customer_name.trim().charAt(0).toUpperCase() : 'K';
    const images = Array.isArray(r.images) ? r.images : [];

    return `
      <div class="p-5 bg-white rounded-2xl border border-stone-100 shadow-xs space-y-3">
        <!-- Header bài đánh giá -->
        <div class="flex items-start justify-between">
          <div class="flex items-center space-x-3">
            <div class="w-9 h-9 rounded-full bg-gradient-to-tr from-rose-600 to-rose-400 text-white font-bold flex items-center justify-center text-xs shadow-xs">
              ${escapeHtml(initials)}
            </div>
            <div>
              <div class="flex items-center space-x-2">
                <span class="font-bold text-xs text-stone-900">${escapeHtml(r.customer_name)}</span>
                ${r.is_verified_purchase ? `
                  <span class="inline-flex items-center text-[10px] bg-emerald-50 text-emerald-700 font-bold px-2 py-0.5 rounded-full border border-emerald-200/60">
                    <i class="ph-bold ph-check text-[10px] mr-1"></i> Đã mua hàng
                  </span>
                ` : ''}
              </div>
              <div class="flex items-center space-x-2 mt-0.5 text-xs text-stone-400">
                <span class="flex text-amber-400">${renderStarsHTML(r.rating, 'text-xs')}</span>
                <span>•</span>
                <span class="text-[11px]">${escapeHtml(r.created_at_formatted || 'Gần đây')}</span>
              </div>
            </div>
          </div>
        </div>

        <!-- Tag tiêu chí hoa nếu có -->
        ${r.flower_quality_tag ? `
          <div>
            <span class="inline-block bg-rose-50 text-rose-700 text-[11px] font-semibold px-2.5 py-0.5 rounded-md">
              <i class="ph ph-sparkle mr-1"></i> ${escapeHtml(r.flower_quality_tag)}
            </span>
          </div>
        ` : ''}

        <!-- Nội dung nhận xét -->
        <p class="text-xs text-stone-700 leading-relaxed">${escapeHtml(r.comment || '')}</p>

        <!-- Thư viện ảnh thực tế từ khách -->
        ${images.length > 0 ? `
          <div class="flex flex-wrap gap-2.5 pt-1">
            ${images.map(img => `
              <div class="review-thumb-item w-16 h-16 sm:w-20 sm:h-20" onclick="openReviewLightbox('${escapeHtml(img)}')">
                <img src="${escapeHtml(img)}" alt="Ảnh hoa thực tế" loading="lazy" />
                <div class="thumb-overlay">
                  <i class="ph ph-magnifying-glass-plus text-base"></i>
                </div>
              </div>
            `).join('')}
          </div>
        ` : ''}

        <!-- Phản hồi chính thức từ Bloomora (Shop Reply) -->
        ${r.reply ? `
          <div class="mt-3.5 p-3.5 bg-rose-50/70 border-l-4 border-rose-600 rounded-r-2xl text-xs space-y-1">
            <div class="flex items-center space-x-2 text-rose-900 font-bold">
              <i class="ph ph-flower-lotus text-base text-rose-600"></i>
              <span>${escapeHtml(r.reply.staff_name || 'Bloomora Florist')}</span>
              <span class="text-[10px] bg-rose-600 text-white font-semibold px-1.5 py-0.2 rounded">Phản hồi chính thức</span>
            </div>
            <p class="text-stone-700 text-xs leading-relaxed pt-0.5">${escapeHtml(r.reply.reply_content)}</p>
          </div>
        ` : ''}
      </div>
    `;
  }).join('');
}

function getStarLabel(stars) {
  const map = {
    1: '1 sao - Rất không hài lòng',
    2: '2 sao - Chưa hài lòng',
    3: '3 sao - Bình thường',
    4: '4 sao - Rất hài lòng',
    5: '5 sao - Tuyệt vời, vượt mong đợi!'
  };
  return map[stars] || '5 sao - Tuyệt vời!';
}

function setReviewStars(stars) {
  AppState.reviews.selectedStars = stars;
  const picker = document.getElementById('reviewStarPicker');
  const label = document.getElementById('starRatingLabel');
  if (picker) {
    picker.innerHTML = [1, 2, 3, 4, 5].map(s => `
      <button type="button" onclick="setReviewStars(${s})" title="${s} sao">
        <i class="ph-fill ph-star text-2xl ${s <= stars ? 'text-amber-400' : 'text-stone-300'}"></i>
      </button>
    `).join('');
  }
  if (label) {
    label.textContent = getStarLabel(stars);
  }
}

function toggleReviewTag(tag) {
  const idx = AppState.reviews.selectedTags.indexOf(tag);
  if (idx >= 0) {
    AppState.reviews.selectedTags.splice(idx, 1);
  } else {
    AppState.reviews.selectedTags.push(tag);
  }
  // Vẽ lại phần biểu mẫu đánh giá
  const formWrap = document.getElementById('writeReviewFormWrap');
  if (formWrap) {
    formWrap.innerHTML = renderWriteReviewForm(AppState.reviews.eligibility);
  }
}

function toggleReviewForm() {
  AppState.reviews.isFormOpen = !AppState.reviews.isFormOpen;
  const formWrap = document.getElementById('writeReviewFormWrap');
  if (formWrap) {
    if (AppState.reviews.isFormOpen) {
      formWrap.classList.remove('hidden');
      formWrap.scrollIntoView({ behavior: 'smooth' });
    } else {
      formWrap.classList.add('hidden');
    }
  }
}

function handleReviewFilesChanged(e) {
  const files = Array.from(e.target.files || []);
  if (files.length === 0) return;

  const currentCount = AppState.reviews.selectedFiles.length;
  const remaining = 5 - currentCount;

  if (remaining <= 0) {
    if (typeof showToast === 'function') showToast('Bạn chỉ có thể tải lên tối đa 5 ảnh thực tế.', 'warning');
    return;
  }

  const toAdd = files.slice(0, remaining);
  toAdd.forEach(file => {
    if (file.size > 5 * 1024 * 1024) {
      if (typeof showToast === 'function') showToast(`Ảnh ${file.name} vượt quá 5MB.`, 'warning');
      return;
    }
    const previewUrl = URL.createObjectURL(file);
    AppState.reviews.selectedFiles.push({ file, previewUrl });
  });

  // Vẽ lại lưới ảnh xem trước
  const grid = document.getElementById('reviewPhotosPreviewGrid');
  if (grid) {
    grid.innerHTML = AppState.reviews.selectedFiles.map((fileObj, idx) => `
      <div class="relative w-20 h-20 rounded-xl overflow-hidden border border-stone-200 shadow-xs">
        <img src="${fileObj.previewUrl}" alt="Preview" class="w-full h-full object-cover" />
        <button type="button" onclick="removeReviewFile(${idx})" class="absolute top-1 right-1 w-5 h-5 rounded-full bg-black/60 text-white flex items-center justify-center text-[10px] hover:bg-rose-600 transition">
          <i class="ph ph-x-bold"></i>
        </button>
      </div>
    `).join('');
  }
}

function removeReviewFile(idx) {
  if (AppState.reviews.selectedFiles[idx]) {
    URL.revokeObjectURL(AppState.reviews.selectedFiles[idx].previewUrl);
    AppState.reviews.selectedFiles.splice(idx, 1);
  }
  const grid = document.getElementById('reviewPhotosPreviewGrid');
  if (grid) {
    grid.innerHTML = AppState.reviews.selectedFiles.map((fileObj, i) => `
      <div class="relative w-20 h-20 rounded-xl overflow-hidden border border-stone-200 shadow-xs">
        <img src="${fileObj.previewUrl}" alt="Preview" class="w-full h-full object-cover" />
        <button type="button" onclick="removeReviewFile(${i})" class="absolute top-1 right-1 w-5 h-5 rounded-full bg-black/60 text-white flex items-center justify-center text-[10px] hover:bg-rose-600 transition">
          <i class="ph ph-x-bold"></i>
        </button>
      </div>
    `).join('');
  }
}

async function handleReviewSubmit(e) {
  e.preventDefault();
  const comment = document.getElementById('reviewCommentInput')?.value.trim();
  const rating = AppState.reviews.selectedStars;
  const productId = AppState.reviews.productId;

  if (!rating || rating < 1 || rating > 5) {
    if (typeof showToast === 'function') showToast('Vui lòng chọn số sao đánh giá.', 'warning');
    return;
  }

  const submitBtn = document.getElementById('submitReviewBtn');
  if (submitBtn) {
    submitBtn.disabled = true;
    submitBtn.innerHTML = `<i class="ph ph-circle-notch animate-spin"></i><span>Đang gửi đánh giá...</span>`;
  }

  const formData = new FormData();
  formData.append('product_id', productId);
  formData.append('rating', rating);
  formData.append('comment', comment);
  if (AppState.reviews.selectedTags.length > 0) {
    formData.append('quality_tag', AppState.reviews.selectedTags.join(', '));
  }
  AppState.reviews.selectedFiles.forEach((item) => {
    formData.append('images[]', item.file);
  });

  try {
    const res = await fetch('api/reviews.php', {
      method: 'POST',
      body: formData
    });
    const json = await res.json();

    if (json.success) {
      if (typeof showToast === 'function') {
        showToast(json.message || 'Cảm ơn bạn đã chia sẻ trải nghiệm cùng Bloomora. Đánh giá của bạn đang chờ kiểm duyệt.', 'success');
      } else {
        alert(json.message);
      }
      AppState.reviews.isFormOpen = false;
      AppState.reviews.selectedFiles = [];
      AppState.reviews.selectedTags = [];
      loadProductReviews(productId, 1);
    } else {
      if (typeof showToast === 'function') {
        showToast(json.message || 'Không thể gửi đánh giá.', 'warning');
      } else {
        alert(json.message);
      }
    }
  } catch (err) {
    console.error('[Submit Review Error]', err);
    if (typeof showToast === 'function') showToast('Lỗi máy chủ khi gửi đánh giá.', 'error');
  } finally {
    if (submitBtn) {
      submitBtn.disabled = false;
      submitBtn.innerHTML = `<i class="ph ph-paper-plane-right-bold"></i><span>Gửi Đánh Giá Xác Minh</span>`;
    }
  }
}

function filterReviewsByRating(star) {
  AppState.reviews.ratingFilter = star;
  loadProductReviews(AppState.reviews.productId, 1);
}

function toggleReviewsHasImage() {
  AppState.reviews.hasImageFilter = !AppState.reviews.hasImageFilter;
  loadProductReviews(AppState.reviews.productId, 1);
}

function changeReviewsSort(sortVal) {
  AppState.reviews.sortBy = sortVal;
  loadProductReviews(AppState.reviews.productId, 1);
}

function loadMoreReviews() {
  const next = (AppState.reviews.currentPage || 1) + 1;
  loadProductReviews(AppState.reviews.productId, next, true);
}

function openReviewLightbox(imgSrc) {
  const modal = document.getElementById('reviewImageLightbox');
  const img = document.getElementById('reviewLightboxImg');
  if (modal && img) {
    img.src = imgSrc;
    modal.classList.remove('hidden');
    document.body.classList.add('overflow-hidden');
    updateFloatingActionsVisibility();
  }
}

function closeReviewLightbox() {
  const modal = document.getElementById('reviewImageLightbox');
  if (modal) {
    modal.classList.add('hidden');
    // Nếu Quick View vẫn đang mở thì giữ khóa cuộn trang
    if (!document.getElementById('quickViewModal')?.classList.contains('hidden')) {
      document.body.classList.add('overflow-hidden');
    } else {
      document.body.classList.remove('overflow-hidden');
    }
    updateFloatingActionsVisibility();
  }
}

function updateRibbonLiveText(text) {
  AppState.activeRibbonText = text;
  const preview = document.getElementById('ribbonPreview');
  if (preview) {
    preview.textContent = text || 'Chúc mừng khai trương / Chúc mừng sinh nhật';
  }
}

let qvQuantity = 1;
function incrementQVQty() {
  const maxStock = getEffectiveProductStock(AppState.activeQuickViewProduct, AppState.activeQuickViewVariant) || 99;
  if (qvQuantity >= maxStock) {
    showToast(`Số lượng tối đa hiện có là ${maxStock} sản phẩm.`, 'warning');
    return;
  }
  qvQuantity++;
  const el = document.getElementById('qvQtyDisplay');
  if (el) el.textContent = qvQuantity;
}
function decrementQVQty() {
  if (qvQuantity > 1) {
    qvQuantity--;
    const el = document.getElementById('qvQtyDisplay');
    if (el) el.textContent = qvQuantity;
  }
}

function addQuickViewToCart(buyNow = false) {
  if (!AppState.activeQuickViewProduct) return;

  const packNoteEl = document.getElementById('qvPackNoteInput');
  const packNote = packNoteEl ? packNoteEl.value.trim() : '';

  const checkedAddons = Array.from(document.querySelectorAll('input[name="qv_addon"]:checked'))
    .map(input => (typeof GIFT_ADDONS !== 'undefined' ? GIFT_ADDONS.find(a => a.id === input.value) : null))
    .filter(Boolean);

  const ok = addToCart(
    AppState.activeQuickViewProduct.id,
    qvQuantity,
    AppState.activeRibbonText,
    checkedAddons,
    {
      variantId: AppState.activeQuickViewVariant ? AppState.activeQuickViewVariant.id : null,
      packNote
    }
  );
  if (!ok) return;

  closeQuickView();
  qvQuantity = 1;

  if (buyNow) {
    openCheckoutDrawer();
  }
}

// Thêm vào giỏ hàng
function addToCart(productId, quantity = 1, ribbonText = '', addons = [], options = {}) {
  const product = findProductInApp(productId);
  if (!product) return false;

  const activeVars = Array.isArray(product.variants) ? product.variants.filter(v => !v.status || v.status === 'active') : [];
  let chosenVariant = null;
  if (options && options.variantId) {
    chosenVariant = activeVars.find(v => Number(v.id) === Number(options.variantId)) || null;
  } else if (activeVars.length === 1) {
    chosenVariant = activeVars[0];
  } else if (activeVars.length > 1) {
    openQuickView(product.id);
    showToast('Vui lòng chọn phiên bản / kích thước sản phẩm trước khi thêm vào giỏ.', 'warning');
    return false;
  }

  const maxStock = getEffectiveProductStock(product, chosenVariant);
  if (maxStock <= 0) {
    showToast(`Sản phẩm "${product.name}"${chosenVariant ? ` (${chosenVariant.variant_name})` : ''} hiện đã hết hàng.`, 'warning');
    return false;
  }

  const chosenVarId = chosenVariant ? Number(chosenVariant.id) : null;
  const existing = AppState.cart.find(item =>
    String(item.product.id) === String(product.id) &&
    Number(item.variantId || 0) === Number(chosenVarId || 0)
  );

  const nextQty = (existing ? Number(existing.quantity) : 0) + Number(quantity || 1);
  if (nextQty > maxStock) {
    showToast(`Chỉ còn tối đa ${maxStock} sản phẩm cho lựa chọn này.`, 'warning');
    return false;
  }

  const unitPrice = chosenVariant ? Number(chosenVariant.price) : Number(product.price);
  const packNote = options && options.packNote ? String(options.packNote).trim() : '';

  // Loại bỏ các trường nội bộ để bảo đảm an toàn dữ liệu
  const safeProduct = { ...product };
  delete safeProduct.cost_price;
  delete safeProduct.internal_note;

  if (existing) {
    existing.product = safeProduct;
    existing.quantity = nextQty;
    existing.unitPrice = unitPrice;
    existing.maxStock = maxStock;
    if (ribbonText) existing.ribbonText = ribbonText;
    if (packNote) existing.packNote = packNote;
    if (addons.length > 0) existing.addons = addons;
  } else {
    AppState.cart.push({
      product: safeProduct,
      variantId: chosenVarId,
      variantName: chosenVariant ? chosenVariant.variant_name : null,
      variantSku: chosenVariant ? (chosenVariant.sku || null) : null,
      unitPrice,
      maxStock,
      quantity: Number(quantity || 1),
      ribbonText: ribbonText || '',
      packNote,
      addons: addons || []
    });
  }

  saveCartToStorage();
  updateCartUI();
  refreshAppliedVoucherIfNeeded();
  const label = chosenVariant ? `${product.name} (${chosenVariant.variant_name})` : product.name;
  showToast(`Đã thêm "${label}" vào giỏ hàng!`, 'success');
  return true;
}

function computeCartSubtotal() {
  return AppState.cart.reduce((sum, item) => {
    const unitPrice = getCartItemUnitPrice(item);
    const addonsTotal = (item.addons || []).reduce((s, a) => s + (Number(a.price) || 0), 0);
    return sum + (unitPrice + addonsTotal) * (Number(item.quantity) || 1);
  }, 0);
}

function updateCartUI() {
  const badgeEls = document.querySelectorAll('.cart-badge');
  const totalCount = AppState.cart.reduce((sum, item) => sum + item.quantity, 0);

  badgeEls.forEach(el => {
    el.textContent = totalCount;
    el.classList.toggle('hidden', totalCount === 0);
  });

  renderCartItems();
}

function renderCartItems() {
  const listEl = document.getElementById('cartDrawerItems');
  const subtotalEl = document.getElementById('cartSubtotal');
  const totalEl = document.getElementById('cartTotal');
  const discountRow = document.getElementById('cartDiscountRow');
  const discountAmtEl = document.getElementById('cartDiscountAmount');
  const voucherLabelEl = document.getElementById('cartVoucherCodeLabel');
  const promoHintEl = document.getElementById('cartPromoSuggestion');
  const promoHintText = document.getElementById('cartPromoSuggestionText');
  if (!listEl) return;

  if (AppState.cart.length === 0) {
    listEl.innerHTML = `
      <div class="py-16 text-center">
        <div class="w-16 h-16 bg-gray-100 text-gray-400 rounded-full flex items-center justify-center mx-auto mb-3 text-2xl">
          <i class="ph ph-shopping-bag"></i>
        </div>
        <p class="text-gray-500 text-sm">Giỏ hàng của bạn đang trống</p>
        <button onclick="toggleCartDrawer(false)" class="mt-4 px-4 py-2 bg-rose-600 text-white rounded-xl text-xs font-semibold">
          Tiếp tục xem hoa
        </button>
      </div>
    `;
    if (subtotalEl) subtotalEl.textContent = formatCurrency(0);
    if (totalEl) totalEl.textContent = formatCurrency(0);
    if (discountRow) {
      discountRow.classList.add('hidden');
      discountRow.classList.remove('flex');
    }
    if (promoHintEl) {
      promoHintEl.classList.add('hidden');
      promoHintEl.classList.remove('flex');
    }
    return;
  }

  let subtotal = 0;

  listEl.innerHTML = AppState.cart.map((item, index) => {
    const itemPrice = getCartItemUnitPrice(item);
    const addonsTotal = (item.addons || []).reduce((sum, a) => sum + (Number(a.price) || 0), 0);
    const itemTotal = (itemPrice + addonsTotal) * (Number(item.quantity) || 1);
    subtotal += itemTotal;

    return `
      <div class="p-3 bg-gray-50 rounded-xl mb-3 border border-gray-100 flex space-x-3">
        <img src="${escapeHtml(item.product.thumbnail_small || item.product.image || item.product.thumbnail)}" alt="${escapeHtml(item.product.name)}" onerror="bloomoraHandleImgError(this, '${escapeHtml(item.product.name)}')" class="w-20 h-20 rounded-lg object-cover flex-shrink-0" />
        
        <div class="flex-1 min-w-0 flex flex-col justify-between">
          <div class="flex items-start justify-between gap-2">
            <div class="min-w-0">
              <h4 class="font-semibold text-gray-800 text-sm truncate">${escapeHtml(item.product.name)}</h4>
              ${item.variantName ? `
                <div class="text-[11px] font-semibold text-purple-700 bg-purple-50 border border-purple-200 px-2 py-0.5 rounded-md w-fit mt-0.5">
                  ${escapeHtml(item.variantName)}${item.variantSku ? ` • ${escapeHtml(item.variantSku)}` : ''}
                </div>
              ` : ''}
            </div>
            <button onclick="removeCartItem(${index})" class="text-gray-400 hover:text-red-500 text-base shrink-0">
              <i class="ph ph-trash"></i>
            </button>
          </div>

          <div class="text-xs text-rose-600 font-bold mt-1">
            ${formatCurrency(itemPrice)}
          </div>

          ${item.addons && item.addons.length > 0 ? `
            <div class="text-[11px] text-gray-500">
              Kèm: ${item.addons.map(a => escapeHtml(a.name)).join(', ')} (+${formatCurrency(addonsTotal)})
            </div>
          ` : ''}

          ${item.ribbonText ? `
            <div class="text-[10px] text-stone-500 truncate mt-0.5" title="${escapeHtml(item.ribbonText)}">
              <i class="ph ph-note-pencil text-rose-500"></i> ${escapeHtml(item.ribbonText)}
            </div>
          ` : ''}
          ${item.packNote ? `
            <div class="text-[10px] text-stone-500 truncate" title="${escapeHtml(item.packNote)}">
              Ghi chú: ${escapeHtml(item.packNote)}
            </div>
          ` : ''}

          <div class="flex items-center justify-between mt-2">
            <div class="flex items-center border border-gray-300 rounded-lg bg-white overflow-hidden text-xs">
              <button onclick="updateCartItemQty(${index}, -1)" class="px-2 py-1 hover:bg-gray-100 text-gray-600"><i class="ph ph-minus"></i></button>
              <span class="px-2 py-1 font-bold text-gray-800">${item.quantity}</span>
              <button onclick="updateCartItemQty(${index}, 1)" class="px-2 py-1 hover:bg-gray-100 text-gray-600"><i class="ph ph-plus"></i></button>
            </div>
            <span class="font-bold text-gray-900 text-xs">${formatCurrency(itemTotal)}</span>
          </div>
        </div>
      </div>
    `;
  }).join('');

  const applied = AppState.appliedVoucher;
  const discount = applied ? Math.min(subtotal, Number(applied.discountAmount || 0)) : 0;
  const finalTotal = Math.max(0, subtotal - discount);

  if (subtotalEl) subtotalEl.textContent = formatCurrency(subtotal);
  if (totalEl) totalEl.textContent = formatCurrency(finalTotal);

  if (discountRow) {
    if (applied && discount > 0) {
      if (voucherLabelEl) voucherLabelEl.textContent = applied.code;
      if (discountAmtEl) discountAmtEl.textContent = `-${formatCurrency(discount)}`;
      discountRow.classList.remove('hidden');
      discountRow.classList.add('flex');
    } else {
      discountRow.classList.add('hidden');
      discountRow.classList.remove('flex');
    }
  }

  if (promoHintEl) {
    if (applied && discount > 0) {
      if (promoHintText) promoHintText.textContent = `Đang áp dụng mã ${applied.code} (-${formatCurrency(discount)})`;
      promoHintEl.classList.remove('hidden');
      promoHintEl.classList.add('flex');
    } else if (AppState.activePromotions && AppState.activePromotions.length > 0) {
      if (promoHintText) promoHintText.textContent = `Có ${AppState.activePromotions.length} mã khuyến mãi khả dụng khi thanh toán`;
      promoHintEl.classList.remove('hidden');
      promoHintEl.classList.add('flex');
    } else {
      promoHintEl.classList.add('hidden');
      promoHintEl.classList.remove('flex');
    }
  }
}

function updateCartItemQty(index, change) {
  const item = AppState.cart[index];
  if (!item) return;
  const next = Number(item.quantity) + change;
  if (change > 0 && item.maxStock && next > Number(item.maxStock)) {
    showToast(`Số lượng tối đa cho lựa chọn này là ${item.maxStock}.`, 'warning');
    return;
  }
  item.quantity = next;
  if (item.quantity <= 0) {
    AppState.cart.splice(index, 1);
  }
  saveCartToStorage();
  updateCartUI();
  refreshAppliedVoucherIfNeeded();
}

function removeCartItem(index) {
  AppState.cart.splice(index, 1);
  saveCartToStorage();
  updateCartUI();
  refreshAppliedVoucherIfNeeded();
}

function toggleCartDrawer(open) {
  const drawer = document.getElementById('cartDrawer');
  const backdrop = document.getElementById('cartBackdrop');
  if (!drawer || !backdrop) return;

  if (open) {
    backdrop.classList.remove('hidden');
    drawer.classList.remove('translate-x-full');
    document.body.classList.add('overflow-hidden');
    document.body.classList.add('cart-open');
    updateFloatingActionsVisibility();
  } else {
    drawer.classList.add('translate-x-full');
    backdrop.classList.add('hidden');
    document.body.classList.remove('overflow-hidden');
    document.body.classList.remove('cart-open');
    updateFloatingActionsVisibility();
  }
}

async function fetchActivePromotions() {
  try {
    const res = await fetch('api/promotions/active.php');
    if (res.ok) {
      const json = await res.json();
      if (json.success) {
        AppState.activePromotions = Array.isArray(json.vouchers) ? json.vouchers : (Array.isArray(json.data) ? json.data : []);
      }
    }
  } catch (e) {
    console.warn('Không thể tải khuyến mãi khả dụng:', e);
  }
  renderActivePromotions();
  renderCartItems();
}

function formatPromotionDateVN(dateStr) {
  if (!dateStr) return 'Không giới hạn';
  const d = new Date(String(dateStr).replace(' ', 'T'));
  if (isNaN(d.getTime())) return String(dateStr);
  return d.toLocaleDateString('vi-VN', { day: '2-digit', month: '2-digit', year: 'numeric' });
}

function renderActivePromotions() {
  const container = document.getElementById('activePromotionsContainer');
  const badge = document.getElementById('activePromotionsCountBadge');
  if (!container) return;

  const list = AppState.activePromotions || [];
  if (badge) {
    if (list.length > 0) {
      badge.textContent = `${list.length} ưu đãi`;
      badge.classList.remove('hidden');
    } else {
      badge.classList.add('hidden');
    }
  }

  if (list.length === 0) {
    container.innerHTML = `<div class="col-span-full text-xs text-stone-400 py-1.5">Hiện chưa có chương trình khuyến mãi công khai nào đang diễn ra.</div>`;
    return;
  }

  const appliedCode = AppState.appliedVoucher ? String(AppState.appliedVoucher.code).toUpperCase() : '';

  container.innerHTML = list.map(v => {
    const code = String(v.code || '').toUpperCase();
    const isSelected = appliedCode === code;
    const isPercent = v.discount_type === 'percentage';
    const maxCap = Number(v.max_discount_amount || v.max_discount_per_order || 0);
    const valLabel = isPercent
      ? `Giảm ${Number(v.discount_value)}%${maxCap > 0 ? ` (tối đa ${formatCurrency(maxCap)})` : ''}`
      : `Giảm ${formatCurrency(Number(v.discount_value || 0))}`;
    const minOrder = Number(v.min_order_value || 0);

    let scopeLabel = 'Toàn bộ sản phẩm';
    if (v.scope_type === 'category' && Array.isArray(v.scope_categories) && v.scope_categories.length > 0) {
      scopeLabel = 'Danh mục: ' + v.scope_categories.map(c => c.name).join(', ');
    } else if (v.scope_type === 'product' && Array.isArray(v.scope_products) && v.scope_products.length > 0) {
      scopeLabel = 'Sản phẩm: ' + v.scope_products.map(p => p.name).join(', ');
    }

    const remainingText = v.usage_limit !== null && v.usage_limit !== undefined
      ? `Còn ${Math.max(0, Number(v.remaining_usage ?? (v.usage_limit - (v.used_count || 0))))} lượt`
      : 'Không giới hạn lượt';

    return `
      <button type="button" onclick="selectActiveVoucher('${escapeHtml(code)}')"
        class="text-left p-2.5 rounded-xl border transition-all ${
          isSelected
            ? 'bg-rose-100/80 border-rose-500 ring-2 ring-rose-500/30 shadow-sm'
            : 'bg-white border-stone-200 hover:border-rose-300 hover:bg-rose-50/40'
        }">
        <div class="flex items-center justify-between gap-2 mb-1">
          <span class="font-mono font-bold text-xs px-2 py-0.5 rounded-md ${isSelected ? 'bg-rose-600 text-white' : 'bg-rose-100 text-rose-700'}">${escapeHtml(code)}</span>
          <span class="text-[11px] font-bold text-emerald-700">${escapeHtml(valLabel)}</span>
        </div>
        <p class="text-[11px] font-semibold text-stone-800 truncate">${escapeHtml(v.program_name || v.description || code)}</p>
        <p class="text-[10px] text-stone-500 mt-0.5 truncate">Đơn tối thiểu ${minOrder > 0 ? formatCurrency(minOrder) : '0₫'} • ${escapeHtml(remainingText)}</p>
        <p class="text-[10px] text-stone-400 truncate">${escapeHtml(scopeLabel)} • HSD: ${escapeHtml(formatPromotionDateVN(v.end_at))}</p>
      </button>
    `;
  }).join('');
}

function selectActiveVoucher(code) {
  const input = document.getElementById('voucherCodeInput');
  if (input) input.value = String(code || '').toUpperCase();
  applyVoucherCode(code, false);
}

function setVoucherFeedback(message, type = 'info') {
  const el = document.getElementById('voucherFeedback');
  if (!el) return;
  if (!message) {
    el.className = 'hidden text-xs rounded-xl px-3 py-2 font-medium';
    el.textContent = '';
    return;
  }
  const styles = {
    success: 'bg-emerald-50 text-emerald-700 border border-emerald-200',
    error: 'bg-rose-50 text-rose-700 border border-rose-200',
    warning: 'bg-amber-50 text-amber-800 border border-amber-200',
    info: 'bg-stone-100 text-stone-700 border border-stone-200'
  };
  el.className = `text-xs rounded-xl px-3 py-2 font-medium ${styles[type] || styles.info}`;
  el.textContent = message;
}

function recalculateCheckoutTotals() {
  const subtotal = computeCartSubtotal();
  const applied = AppState.appliedVoucher;
  const discount = applied ? Math.min(subtotal, Number(applied.discountAmount || 0)) : 0;
  const finalTotal = Math.max(0, subtotal - discount);

  const subEl = document.getElementById('checkoutSubtotal');
  const discRow = document.getElementById('checkoutDiscountRow');
  const discLabel = document.getElementById('checkoutVoucherLabel');
  const discAmt = document.getElementById('checkoutDiscountAmount');
  const totalEl = document.getElementById('checkoutSummaryTotal');
  const clearBtn = document.getElementById('voucherClearBtn');

  if (subEl) subEl.textContent = formatCurrency(subtotal);
  if (totalEl) totalEl.textContent = formatCurrency(finalTotal);

  if (discRow) {
    if (applied && discount > 0) {
      if (discLabel) discLabel.textContent = applied.code;
      if (discAmt) discAmt.textContent = `-${formatCurrency(discount)}`;
      discRow.classList.remove('hidden');
      discRow.classList.add('flex');
    } else {
      discRow.classList.add('hidden');
      discRow.classList.remove('flex');
    }
  }

  if (clearBtn) {
    clearBtn.classList.toggle('hidden', !applied);
  }
}

async function applyVoucherCode(overrideCode = null, silent = false) {
  const input = document.getElementById('voucherCodeInput');
  const applyBtn = document.getElementById('voucherApplyBtn');
  const rawCode = overrideCode !== null ? String(overrideCode) : (input ? input.value : '');
  const code = rawCode.trim().toUpperCase();

  if (!code) {
    if (!silent) setVoucherFeedback('Vui lòng nhập mã giảm giá trước khi áp dụng.', 'warning');
    return false;
  }
  if (AppState.cart.length === 0) {
    AppState.appliedVoucher = null;
    if (!silent) setVoucherFeedback('Giỏ hàng đang trống.', 'warning');
    return false;
  }

  const subtotal = computeCartSubtotal();
  const form = document.getElementById('checkoutForm');
  const senderPhone = form?.senderPhone?.value.trim() || AppState.currentUser?.phone || '';
  const itemsPayload = AppState.cart.map(item => ({
    id: item.product.id,
    variantId: item.variantId || null,
    quantity: item.quantity,
    addons: item.addons || []
  }));

  if (applyBtn && !silent) {
    applyBtn.disabled = true;
    applyBtn.textContent = 'Đang kiểm tra...';
  }

  try {
    const res = await fetch('api/vouchers/apply.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        code,
        subtotal,
        items: itemsPayload,
        phone: senderPhone
      })
    });
    const json = await res.json();

    if (res.ok && json.success) {
      AppState.appliedVoucher = {
        code: (json.voucherCode || code).toUpperCase(),
        programName: json.programName || '',
        discountType: json.discountType || '',
        discountValue: Number(json.discountValue || 0),
        discountAmount: Number(json.discountAmount || 0),
        finalSubtotal: Number(json.finalSubtotal ?? Math.max(0, subtotal - Number(json.discountAmount || 0)))
      };
      if (input) input.value = AppState.appliedVoucher.code;
      setVoucherFeedback(json.message || `Áp dụng mã ${AppState.appliedVoucher.code} thành công (-${formatCurrency(AppState.appliedVoucher.discountAmount)}).`, 'success');
      recalculateCheckoutTotals();
      renderCartItems();
      renderActivePromotions();
      return true;
    } else {
      AppState.appliedVoucher = null;
      setVoucherFeedback(json.message || 'Mã khuyến mãi không hợp lệ hoặc không đủ điều kiện áp dụng.', 'error');
      recalculateCheckoutTotals();
      renderCartItems();
      renderActivePromotions();
      return false;
    }
  } catch (e) {
    console.error('Lỗi áp dụng voucher:', e);
    if (!silent) setVoucherFeedback('Không thể kiểm tra mã khuyến mãi lúc này.', 'error');
    return false;
  } finally {
    if (applyBtn && !silent) {
      applyBtn.disabled = false;
      applyBtn.textContent = 'Áp dụng';
    }
  }
}

function clearAppliedVoucher(silent = false) {
  AppState.appliedVoucher = null;
  const input = document.getElementById('voucherCodeInput');
  if (input) input.value = '';
  setVoucherFeedback(silent ? '' : 'Đã hủy áp dụng mã giảm giá.', silent ? 'info' : 'info');
  recalculateCheckoutTotals();
  renderCartItems();
  renderActivePromotions();
}

async function refreshAppliedVoucherIfNeeded() {
  if (AppState.cart.length === 0) {
    if (AppState.appliedVoucher) clearAppliedVoucher(true);
    return;
  }
  if (AppState.appliedVoucher && AppState.appliedVoucher.code) {
    await applyVoucherCode(AppState.appliedVoucher.code, true);
  }
}

function openCheckoutDrawer() {
  if (AppState.cart.length === 0) {
    showToast('Giỏ hàng trống! Hãy chọn một mẫu hoa bạn ưng ý nhé.', 'warning');
    return;
  }
  toggleCartDrawer(false);

  const modal = document.getElementById('checkoutModal');
  if (!modal) return;

  // Tự động điền thông tin nếu đã đăng nhập tài khoản
  if (AppState.currentUser) {
    const senderNameInput = document.querySelector('input[name="senderName"]');
    const senderPhoneInput = document.querySelector('input[name="senderPhone"]');
    if (senderNameInput && !senderNameInput.value) senderNameInput.value = AppState.currentUser.fullName || '';
    if (senderPhoneInput && !senderPhoneInput.value) senderPhoneInput.value = AppState.currentUser.phone || '';
  }

  // Tự động gán ngày giao hoa mặc định là hôm nay nếu chưa chọn
  const dateInput = document.getElementById('checkoutDeliveryDate') || document.querySelector('input[name="deliveryDate"]');
  if (dateInput && !dateInput.value) {
    const today = new Date().toISOString().split('T')[0];
    dateInput.value = today;
    dateInput.min = today;
  }

  const vInput = document.getElementById('voucherCodeInput');
  if (vInput && AppState.appliedVoucher) {
    vInput.value = AppState.appliedVoucher.code;
  }

  const bannerInput = document.querySelector('#checkoutModal textarea[name="bannerMessage"]');
  if (bannerInput && !bannerInput.value.trim()) {
    const firstMsg = AppState.cart.map(i => i.ribbonText).find(t => t && String(t).trim() !== '');
    if (firstMsg) bannerInput.value = firstMsg;
  }

  renderCheckoutOrderItemsPreview();
  recalculateCheckoutTotals();
  fetchActivePromotions();
  if (AppState.appliedVoucher) {
    refreshAppliedVoucherIfNeeded();
  }

  modal.classList.remove('hidden');
  document.body.classList.add('overflow-hidden');
  updateFloatingActionsVisibility();
}

function closeCheckoutModal() {
  const modal = document.getElementById('checkoutModal');
  if (modal) {
    modal.classList.add('hidden');
    document.body.classList.remove('overflow-hidden');
    updateFloatingActionsVisibility();
  }
}

// 3. GỌI API ĐẶT HÀNG THỰC TẾ LƯU VÀO MYSQL (api/checkout.php)
async function handleCheckoutSubmit(event) {
  event.preventDefault();

  // Chống submit nhiều lần liên tục (Double-submit Lock)
  if (AppState.isSubmittingOrder) {
    return;
  }

  // Validate giỏ hàng phía frontend trước khi gọi API
  if (!AppState.cart || AppState.cart.length === 0) {
    showToast('Giỏ hàng trống! Hãy chọn mẫu hoa bạn ưng ý trước khi đặt nhé.', 'warning');
    return;
  }

  const form = event.target;
  const receiverName = form.receiverName.value.trim();
  const receiverPhone = form.receiverPhone.value.trim();
  const address = form.address.value.trim();

  if (!receiverName || !receiverPhone || !address) {
    showToast('Vui lòng điền đầy đủ tên, số điện thoại và địa chỉ nhận hoa.', 'warning');
    return;
  }

  const submitBtn = form.querySelector('button[type="submit"]');
  const originalBtnText = submitBtn ? submitBtn.innerHTML : '';

  AppState.isSubmittingOrder = true;
  if (submitBtn) {
    submitBtn.disabled = true;
    submitBtn.innerHTML = `<i class="ph ph-spinner animate-spin text-base"></i><span>Đang xử lý đơn hoa...</span>`;
  }

  const typedVoucher = document.getElementById('voucherCodeInput')?.value.trim().toUpperCase() || '';
  const voucherCode = AppState.appliedVoucher ? AppState.appliedVoucher.code : typedVoucher;

  const payload = {
    senderName: form.senderName.value.trim() || 'Khách hàng',
    senderPhone: form.senderPhone.value.trim(),
    isAnonymous: form.isAnonymous.checked ? 1 : 0,
    receiverName: receiverName,
    receiverPhone: receiverPhone,
    address: address,
    city: 'TP. Hồ Chí Minh',
    deliveryDate: form.deliveryDate.value,
    deliveryTime: form.deliveryTime.value,
    bannerMessage: form.bannerMessage.value.trim(),
    paymentMethod: form.paymentMethod.value,
    voucherCode: voucherCode,
    items: AppState.cart.map(item => ({
      id: item.product.id,
      variantId: item.variantId || null,
      quantity: item.quantity,
      addons: item.addons || [],
      customization: {
        ribbonText: item.ribbonText || '',
        packNote: item.packNote || ''
      }
    }))
  };

  try {
    const res = await fetch('api/checkout.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload)
    });

    const json = await res.json();

    if (json.success && json.data) {
      // Đặt hàng thành công qua Database
      AppState.lastCreatedOrder = json.data;
      AppState.cart = [];
      AppState.appliedVoucher = null;
      const vInput = document.getElementById('voucherCodeInput');
      if (vInput) vInput.value = '';
      setVoucherFeedback('', 'info');
      saveCartToStorage();
      updateCartUI();
      fetchActivePromotions();
      closeCheckoutModal();
      showOrderSuccessModal(json.data);
    } else {
      const errMsg = json.message || 'Không thể tạo đơn hàng. Vui lòng kiểm tra lại thông tin.';
      if (voucherCode) {
        setVoucherFeedback(errMsg, 'error');
        fetchActivePromotions();
      }
      showToast(errMsg, 'warning');
    }
  } catch (e) {
    console.error('Lỗi gọi API Checkout:', e);
    showToast('Lỗi kết nối máy chủ khi tạo đơn hàng. Vui lòng thử lại sau giây lát.', 'error');
  } finally {
    AppState.isSubmittingOrder = false;
    if (submitBtn) {
      submitBtn.disabled = false;
      submitBtn.innerHTML = originalBtnText;
    }
  }
}

let activePaymentPollTimer = null;
let activePaymentCountdownTimer = null;

function stopPaymentTimers() {
  if (activePaymentPollTimer) {
    clearInterval(activePaymentPollTimer);
    activePaymentPollTimer = null;
  }
  if (activePaymentCountdownTimer) {
    clearInterval(activePaymentCountdownTimer);
    activePaymentCountdownTimer = null;
  }
}

function renderCheckoutOrderItemsPreview() {
  const wrap = document.getElementById('checkoutOrderItemsPreview');
  if (!wrap) return;
  if (!AppState.cart || AppState.cart.length === 0) {
    wrap.innerHTML = '<div class="text-stone-400 text-center py-2">Giỏ hàng trống</div>';
    return;
  }
  wrap.innerHTML = '<div class="text-[11px] font-bold text-stone-500 uppercase tracking-wider mb-1">Sản phẩm đặt mua (' + AppState.cart.length + ')</div>'
    + AppState.cart.map(item => {
      const unitP = getCartItemUnitPrice(item);
      const addonsTotal = (item.addons || []).reduce((s, a) => s + (Number(a.price) || 0), 0);
      const lineTotal = (unitP + addonsTotal) * (Number(item.quantity) || 1);
      return `
        <div class="flex items-center justify-between gap-2.5 bg-white p-2 rounded-lg border border-stone-200/70">
          <div class="flex items-center gap-2.5 min-w-0">
            <img src="${escapeHtml(item.product.thumbnail_small || item.product.image || item.product.thumbnail)}"
                 alt="${escapeHtml(item.product.name)}"
                 onerror="bloomoraHandleImgError(this, '${escapeHtml(item.product.name)}')"
                 class="w-10 h-10 rounded-lg object-cover shrink-0 border border-stone-100" />
            <div class="min-w-0">
              <div class="font-semibold text-stone-800 truncate">${escapeHtml(item.product.name)}</div>
              <div class="text-[10px] text-stone-500 truncate">
                ${item.variantName ? `${escapeHtml(item.variantName)} • ` : ''}SL: <strong>${item.quantity}</strong> × ${formatCurrency(unitP)}
                ${item.addons && item.addons.length > 0 ? ` (+${item.addons.length} quà kèm)` : ''}
              </div>
            </div>
          </div>
          <span class="font-bold text-rose-600 font-mono shrink-0">${formatCurrency(lineTotal)}</span>
        </div>
      `;
    }).join('');
}

function getPaymentStatusBadgeInfo(status) {
  const map = {
    paid:               { text: 'Đã thanh toán', cls: 'bg-emerald-100 text-emerald-800 border-emerald-200' },
    pending:            { text: 'Chờ thanh toán', cls: 'bg-amber-100 text-amber-800 border-amber-200' },
    processing:         { text: 'Đang xác minh', cls: 'bg-sky-100 text-sky-800 border-sky-200' },
    unpaid:             { text: 'Chưa thu tiền (COD)', cls: 'bg-stone-100 text-stone-700 border-stone-200' },
    failed:             { text: 'Thanh toán thất bại', cls: 'bg-rose-100 text-rose-800 border-rose-200' },
    expired:            { text: 'Giao dịch hết hạn', cls: 'bg-stone-200 text-stone-700 border-stone-300' },
    cancelled:          { text: 'Giao dịch đã hủy', cls: 'bg-stone-200 text-stone-600 border-stone-300' },
    refunded:           { text: 'Đã hoàn tiền', cls: 'bg-purple-100 text-purple-800 border-purple-200' },
    partially_refunded: { text: 'Hoàn tiền một phần', cls: 'bg-purple-100 text-purple-800 border-purple-200' },
  };
  return map[status] || { text: status || 'Chờ xử lý', cls: 'bg-stone-100 text-stone-700 border-stone-200' };
}

async function openPaymentModalByCode(code, hintResult = null) {
  const modal = document.getElementById('orderSuccessModal');
  const container = document.getElementById('orderSuccessContent');
  if (!modal || !container) return;

  modal.classList.remove('hidden');
  document.body.classList.add('overflow-hidden');
  updateFloatingActionsVisibility();

  container.innerHTML = `
    <div class="p-10 text-center text-stone-500 text-xs">
      <div class="w-10 h-10 border-4 border-rose-600 border-t-transparent rounded-full animate-spin mx-auto mb-3"></div>
      <p class="font-semibold text-stone-700">Đang kiểm tra kết quả giao dịch từ máy chủ...</p>
    </div>
  `;

  try {
    const res = await fetch(`api/payments/status.php?payment_code=${encodeURIComponent(code)}`);
    const json = await res.json();
    if (json.success && json.data) {
      const p = json.data;
      renderPaymentStatusView(p, null, hintResult);
      return;
    }
    container.innerHTML = `<div class="p-8 text-center text-xs text-rose-600 font-semibold">${escapeHtml(json.message || 'Không tìm thấy thông tin giao dịch.')}</div>`;
  } catch (e) {
    container.innerHTML = `<div class="p-8 text-center text-xs text-rose-600">Lỗi kết nối khi kiểm tra giao dịch thanh toán.</div>`;
  }
}

async function checkPaymentStatusNow(paymentCode, silent = false) {
  if (!paymentCode) return;
  try {
    const res = await fetch(`api/payments/status.php?payment_code=${encodeURIComponent(paymentCode)}`);
    const json = await res.json();
    if (json.success && json.data) {
      const st = json.data.status;
      renderPaymentStatusView(json.data, AppState.lastCreatedOrder);
      if (st === 'paid') {
        stopPaymentTimers();
        if (!silent) showToast('Hệ thống đã xác nhận thanh toán thành công!', 'success');
      } else if (!silent) {
        showToast('Chưa ghi nhận thanh toán. Nếu bạn vừa chuyển khoản xong, vui lòng đợi vài giây rồi kiểm tra lại.', 'info');
      }
    }
  } catch (e) {
    if (!silent) showToast('Không thể kiểm tra trạng thái lúc này.', 'warning');
  }
}

async function retryOrderPayment(orderCode, newMethod = null) {
  if (!orderCode) return;
  try {
    const res = await fetch('api/payments/retry.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        order_code: orderCode,
        payment_method: newMethod,
        payment_code: AppState.lastCreatedOrder?.payment?.payment_code || ''
      })
    });
    const json = await res.json();
    if (!json.success || !json.data) {
      showToast(json.message || 'Không thể khởi tạo lại thanh toán.', 'warning');
      return;
    }
    const p = json.data;
    if (AppState.lastCreatedOrder && AppState.lastCreatedOrder.orderCode === orderCode) {
      AppState.lastCreatedOrder.payment = p;
      AppState.lastCreatedOrder.paymentMethod = p.payment_method;
    }
    if (p.payment_url) {
      showToast('Đang mở cổng thanh toán...', 'info');
      window.open(p.payment_url, '_blank', 'noopener');
    }
    await checkPaymentStatusNow(p.payment_code, true);
  } catch (e) {
    showToast('Lỗi kết nối khi thử lại thanh toán.', 'error');
  }
}

async function triggerSandboxPaymentSimulation(paymentCode, outcome = 'paid') {
  try {
    const res = await fetch('api/payments/sandbox_simulate.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ payment_code: paymentCode, outcome })
    });
    const json = await res.json();
    if (!json.success) {
      showToast(json.message || 'Không thể chạy mô phỏng Sandbox.', 'warning');
      return;
    }
    showToast(json.message || 'Đã gửi Webhook Sandbox!', 'success');
    if (json.data) {
      renderPaymentStatusView(json.data, AppState.lastCreatedOrder);
    }
  } catch (e) {
    showToast('Lỗi kết nối mô phỏng Sandbox.', 'error');
  }
}

function startPaymentCountdownAndPoll(payment) {
  stopPaymentTimers();
  if (!payment || !['pending', 'processing'].includes(payment.status) || payment.provider === 'cod') {
    return;
  }

  let secs = Number(payment.seconds_remaining || 0);
  const cdEl = document.getElementById('paymentCountdownText');
  if (secs > 0 && cdEl) {
    const fmtTime = (s) => `${String(Math.floor(s / 60)).padStart(2, '0')}:${String(s % 60).padStart(2, '0')}`;
    cdEl.textContent = fmtTime(secs);
    activePaymentCountdownTimer = setInterval(() => {
      secs = Math.max(0, secs - 1);
      const el = document.getElementById('paymentCountdownText');
      if (el) el.textContent = fmtTime(secs);
      if (secs <= 0) {
        clearInterval(activePaymentCountdownTimer);
        checkPaymentStatusNow(payment.payment_code, true);
      }
    }, 1000);
  }

  // Tự động kiểm tra trạng thái Webhook mỗi 5 giây khi modal đang mở
  activePaymentPollTimer = setInterval(() => {
    const modal = document.getElementById('orderSuccessModal');
    if (!modal || modal.classList.contains('hidden')) {
      stopPaymentTimers();
      return;
    }
    checkPaymentStatusNow(payment.payment_code, true);
  }, 5000);
}

// Modal Thanh Toán & Kết Quả Giao Dịch (hỗ trợ 4 trạng thái: paid, pending/verifying, failed, expired)
function showOrderSuccessModal(order) {
  const modal = document.getElementById('orderSuccessModal');
  const container = document.getElementById('orderSuccessContent');
  if (!modal || !container) return;

  const payment = order.payment || {
    order_code: order.orderCode || order.id,
    payment_code: 'PAY' + (order.orderCode || order.id),
    transaction_reference: 'BM' + (order.orderCode || order.id),
    payment_method: order.paymentMethod || 'vietqr',
    provider: order.paymentMethod === 'cod' ? 'cod' : (order.paymentMethod === 'vnpay' ? 'vnpay' : (order.paymentMethod === 'momo' ? 'momo' : 'bank_transfer')),
    amount: order.totalAmount,
    status: order.paymentMethod === 'cod' ? 'unpaid' : 'pending',
    qr_image_url: order.vietqrUrl || null,
    provider_configured: order.paymentMethod === 'cod',
    webhook_configured: false
  };

  renderPaymentStatusView(payment, order);
  modal.classList.remove('hidden');
  document.body.classList.add('overflow-hidden');
  updateFloatingActionsVisibility();
}

function bloomoraCopyPaymentField(value, label = 'thông tin') {
  const txt = String(value || '');
  if (!txt) return;
  if (navigator.clipboard && navigator.clipboard.writeText) {
    navigator.clipboard.writeText(txt).then(() => showToast(`Đã sao chép ${label}: ${txt}`, 'success')).catch(() => {});
  } else {
    const ta = document.createElement('textarea');
    ta.value = txt;
    document.body.appendChild(ta);
    ta.select();
    document.execCommand('copy');
    document.body.removeChild(ta);
    showToast(`Đã sao chép ${label}: ${txt}`, 'success');
  }
}

function renderPaymentStatusView(payment, order = null, hintResult = null) {
  const container = document.getElementById('orderSuccessContent');
  if (!container) return;

  const orderCode = payment.order_code || order?.orderCode || '';
  const payCode = payment.payment_code || '';
  const txRef = payment.transaction_reference || orderCode;
  const prov = payment.provider || 'bank_transfer';
  const payStatus = (hintResult === 'failed' && payment.status === 'pending') ? 'failed' : (payment.status || 'pending');

  const isCod = prov === 'cod';
  const isPaid = payStatus === 'paid';
  const isExpired = payStatus === 'expired';
  const isFailed = payStatus === 'failed' || payStatus === 'cancelled';

  let headerHtml = '';
  let paymentBoxHtml = '';

  if (isCod) {
    stopPaymentTimers();
    headerHtml = `
      <div class="w-16 h-16 bg-emerald-100 text-emerald-600 rounded-full flex items-center justify-center mx-auto mb-3 text-3xl">
        <i class="ph ph-check-circle-bold"></i>
      </div>
      <h3 class="text-2xl font-bold text-stone-900 mb-1 font-serif-title">Đặt Hoa Thành Công (COD)!</h3>
      <p class="text-xs text-stone-500 mb-4">Mã đơn: <strong class="text-rose-600 font-mono text-sm">${escapeHtml(orderCode)}</strong> • Trạng thái tiền: <span class="font-bold text-amber-700">Chưa thu (Trả khi nhận hoa)</span></p>
    `;
    paymentBoxHtml = `
      <div class="bg-stone-50 border border-stone-200 rounded-xl p-4 text-left text-xs text-stone-700 mb-5">
        <i class="ph ph-money text-base text-stone-600 mr-1"></i>
        Bạn đã chọn <strong>Thanh toán tiền mặt khi nhận hoa (COD)</strong> với số tiền <strong>${formatCurrency(payment.amount)}</strong>. Shipper sẽ liên hệ trước khi giao và xác nhận thu tiền khi hoàn tất giao hoa.
      </div>
    `;
  } else if (isPaid) {
    stopPaymentTimers();
    headerHtml = `
      <div class="w-16 h-16 bg-emerald-100 text-emerald-600 rounded-full flex items-center justify-center mx-auto mb-3 text-3xl">
        <i class="ph ph-seal-check-bold"></i>
      </div>
      <h3 class="text-2xl font-bold text-emerald-700 mb-1 font-serif-title">Thanh Toán Thành Công!</h3>
      <p class="text-xs text-stone-500 mb-4">Đơn hàng <strong class="text-rose-600 font-mono text-sm">${escapeHtml(orderCode)}</strong> đã được tự động xác nhận.</p>
    `;
    paymentBoxHtml = `
      <div class="bg-emerald-50 border border-emerald-200 rounded-2xl p-4 text-left text-xs text-emerald-900 mb-5 space-y-1.5">
        <div class="font-bold text-emerald-800 flex items-center justify-between pb-2 border-b border-emerald-200/70">
          <span>XÁC NHẬN GIAO DỊCH HỢP LỆ</span>
          <span class="px-2 py-0.5 rounded-full bg-emerald-600 text-white text-[10px]">ĐÃ THANH TOÁN</span>
        </div>
        <p><strong>Số tiền đã thanh toán:</strong> <span class="text-emerald-700 font-bold font-mono">${formatCurrency(payment.amount)}</span></p>
        <p><strong>Mã thanh toán / Tham chiếu:</strong> <span class="font-mono">${escapeHtml(payCode)} / ${escapeHtml(txRef)}</span></p>
        ${payment.provider_transaction_id ? `<p><strong>Mã giao dịch cổng:</strong> <span class="font-mono font-bold">${escapeHtml(payment.provider_transaction_id)}</span></p>` : ''}
        ${payment.paid_at ? `<p><strong>Thời điểm xác nhận:</strong> ${escapeHtml(payment.paid_at)}</p>` : ''}
      </div>
    `;
  } else if (isExpired || isFailed) {
    stopPaymentTimers();
    headerHtml = `
      <div class="w-16 h-16 bg-rose-100 text-rose-600 rounded-full flex items-center justify-center mx-auto mb-3 text-3xl">
        <i class="ph ${isExpired ? 'ph-clock-countdown' : 'ph-x-circle'}"></i>
      </div>
      <h3 class="text-2xl font-bold text-rose-700 mb-1 font-serif-title">${isExpired ? 'Giao Dịch Đã Hết Hạn' : 'Thanh Toán Chưa Hoàn Tất'}</h3>
      <p class="text-xs text-stone-500 mb-4">Đơn hàng <strong class="font-mono text-stone-800">${escapeHtml(orderCode)}</strong> hiện chưa ghi nhận thanh toán.</p>
    `;
    paymentBoxHtml = `
      <div class="bg-rose-50 border border-rose-200 rounded-2xl p-4 text-left text-xs text-rose-900 mb-5 space-y-3">
        <p>${isExpired ? 'Phiên thanh toán đã quá thời gian hiệu lực. Vui lòng tạo phiên thanh toán mới hoặc chọn phương thức khác.' : 'Giao dịch thanh toán đã bị hủy hoặc thất bại từ phía cổng thanh toán. Đơn hàng vẫn được giữ để bạn thử lại.'}</p>
        <div class="flex flex-wrap gap-2">
          <button type="button" onclick="retryOrderPayment('${escapeHtml(orderCode)}', '${escapeHtml(payment.payment_method)}')" class="px-4 py-2 bg-rose-600 hover:bg-rose-700 text-white rounded-xl font-bold transition">
            Thử Lại Thanh Toán
          </button>
          <button type="button" onclick="retryOrderPayment('${escapeHtml(orderCode)}', 'vietqr')" class="px-3.5 py-2 bg-white border border-rose-200 hover:border-rose-400 text-rose-700 rounded-xl font-semibold">
            Đổi sang VietQR
          </button>
          <button type="button" onclick="retryOrderPayment('${escapeHtml(orderCode)}', 'cod')" class="px-3.5 py-2 bg-white border border-stone-300 hover:border-stone-500 text-stone-700 rounded-xl font-semibold">
            Đổi sang COD
          </button>
        </div>
      </div>
    `;
  } else {
    // Trạng thái Đang chờ / Đang xác minh (pending / processing)
    headerHtml = `
      <div class="w-16 h-16 bg-amber-100 text-amber-600 rounded-full flex items-center justify-center mx-auto mb-3 text-3xl">
        <i class="ph ph-qr-code"></i>
      </div>
      <h3 class="text-2xl font-bold text-stone-900 mb-1 font-serif-title">Chờ Thanh Toán Đơn Hàng</h3>
      <p class="text-xs text-stone-500 mb-4">
        Mã đơn: <strong class="text-rose-600 font-mono text-sm">${escapeHtml(orderCode)}</strong>
        ${payment.seconds_remaining !== null && payment.seconds_remaining !== undefined ? ` • Còn hiệu lực: <strong id="paymentCountdownText" class="font-mono text-rose-600">--:--</strong>` : ''}
      </p>
    `;

    if (prov === 'bank_transfer') {
      const bank = payment.bank_info || { bank_name: 'MBBank (Quân Đội)', account_no: '', account_name: 'CONG TY TNHH BLOOMORA FLORIST' };
      const qrUrl = payment.qr_image_url || order?.vietqrUrl || '';
      const rawAmt = Math.round(Number(payment.amount || 0));
      paymentBoxHtml = `
        <div class="vietqr-box text-left mb-5 p-4 sm:p-5 rounded-2xl bg-gradient-to-br from-[#FFFDF9] via-rose-50/40 to-amber-50/40 border border-amber-200/80 shadow-sm">
          <div class="flex flex-wrap items-center justify-between gap-2 pb-3 border-b border-amber-200/70 mb-3.5">
            <div>
              <span class="block text-[10px] font-bold uppercase tracking-widest text-amber-700">BLOOMORA PAYMENT • SEPAY</span>
              <span class="font-bold text-sm text-stone-900">Quét mã QR để thanh toán tự động</span>
            </div>
            <span class="text-[11px] bg-white text-rose-700 border border-rose-200 px-2.5 py-0.5 rounded-full font-bold shadow-sm">
              ${payment.webhook_configured ? 'Tự động xác nhận Webhook' : 'Chờ đối soát chuyển khoản'}
            </span>
          </div>
          ${!payment.webhook_configured ? `
            <div class="mb-3 p-2.5 rounded-xl bg-amber-50 border border-amber-200 text-[11px] text-amber-900">
              <i class="ph ph-info text-amber-600"></i> Lưu ý: Cửa hàng chưa kết nối SePay API Token/Webhook tự động. Sau khi chuyển khoản đúng nội dung, đơn sẽ được đối soát sau khi kết nối Webhook hoặc bởi Admin.
            </div>
          ` : ''}
          <div class="flex flex-col sm:flex-row items-center gap-4 bg-white p-4 rounded-2xl border border-stone-100 shadow-sm text-gray-800">
            <img src="${escapeHtml(qrUrl)}" alt="Mã QR SePay ${escapeHtml(orderCode)}" class="w-44 h-44 object-contain rounded-xl border border-amber-200/80 bg-[#FFFDF9] p-1.5 shadow-sm shrink-0" />
            <div class="space-y-2 text-xs flex-1 w-full">
              <div class="flex items-center justify-between gap-2">
                <span class="text-stone-500">Ngân hàng:</span>
                <strong class="text-stone-900 text-right">${escapeHtml(bank.bank_name)}</strong>
              </div>
              <div class="flex items-center justify-between gap-2">
                <span class="text-stone-500">Số tài khoản:</span>
                <div class="flex items-center gap-1.5">
                  <strong class="font-mono text-sm text-stone-900 font-bold">${escapeHtml(bank.account_no)}</strong>
                  <button type="button" onclick="bloomoraCopyPaymentField('${escapeHtml(bank.account_no)}', 'số tài khoản')"
                    class="px-2 py-0.5 rounded-lg bg-stone-100 hover:bg-rose-50 text-stone-700 hover:text-rose-700 text-[10px] font-bold border border-stone-200 transition">Sao chép</button>
                </div>
              </div>
              <div class="flex items-center justify-between gap-2">
                <span class="text-stone-500">Chủ TK:</span>
                <strong class="uppercase text-stone-900 text-right">${escapeHtml(bank.account_name)}</strong>
              </div>
              <div class="flex items-center justify-between gap-2">
                <span class="text-stone-500">Số tiền chính xác:</span>
                <div class="flex items-center gap-1.5">
                  <strong class="text-rose-600 font-bold text-sm font-mono">${formatCurrency(payment.amount)}</strong>
                  <button type="button" onclick="bloomoraCopyPaymentField('${rawAmt}', 'số tiền')"
                    class="px-2 py-0.5 rounded-lg bg-stone-100 hover:bg-rose-50 text-stone-700 hover:text-rose-700 text-[10px] font-bold border border-stone-200 transition">Sao chép</button>
                </div>
              </div>
              <div class="flex items-center justify-between gap-2">
                <span class="text-stone-500">Nội dung CK:</span>
                <div class="flex items-center gap-1.5">
                  <strong class="text-amber-800 font-mono bg-amber-50 px-2 py-0.5 rounded border border-amber-200 select-all">${escapeHtml(txRef)}</strong>
                  <button type="button" onclick="bloomoraCopyPaymentField('${escapeHtml(txRef)}', 'nội dung chuyển khoản')"
                    class="px-2 py-0.5 rounded-lg bg-amber-100/80 hover:bg-amber-200 text-amber-900 text-[10px] font-bold border border-amber-300 transition">Sao chép</button>
                </div>
              </div>
              <p class="text-[11px] text-stone-500 pt-1 italic">* Giữ nguyên nội dung chuyển khoản <strong class="font-mono text-stone-800">${escapeHtml(txRef)}</strong> và đúng số tiền để SePay đối chiếu tự động.</p>
            </div>
          </div>
        </div>
      `;
    } else {
      // VNPay hoặc MoMo
      const gwTitle = prov === 'vnpay' ? 'CỔNG THANH TOÁN VNPAY' : 'CỔNG THANH TOÁN VÍ MOMO';
      paymentBoxHtml = `
        <div class="text-left mb-5 p-4 rounded-2xl border ${prov === 'vnpay' ? 'border-blue-300 bg-blue-50/50' : 'border-pink-300 bg-pink-50/50'} space-y-3 text-xs">
          <div class="flex items-center justify-between pb-2 border-b border-stone-200/70">
            <span class="font-bold text-sm ${prov === 'vnpay' ? 'text-blue-800' : 'text-pink-700'}">${gwTitle}</span>
            <span class="text-[11px] px-2.5 py-0.5 rounded-full bg-white font-bold text-stone-700">Đang chờ thanh toán</span>
          </div>
          <p>Mã tham chiếu giao dịch: <strong class="font-mono">${escapeHtml(txRef)}</strong> • Số tiền: <strong class="text-rose-600 font-mono">${formatCurrency(payment.amount)}</strong></p>
          ${payment.payment_url ? `
            <div class="flex flex-wrap items-center gap-2">
              <a href="${escapeHtml(payment.payment_url)}" target="_blank" rel="noopener"
                 class="px-5 py-2.5 ${prov === 'vnpay' ? 'bg-blue-600 hover:bg-blue-700' : 'bg-pink-600 hover:bg-pink-700'} text-white rounded-xl font-bold shadow transition inline-flex items-center gap-1.5">
                <i class="ph ph-arrow-square-out text-base"></i>
                <span>Tiến Hành Thanh Toán Trên ${prov === 'vnpay' ? 'VNPay' : 'MoMo'}</span>
              </a>
            </div>
            <p class="text-[11px] text-stone-500 italic">* Sau khi hoàn tất trên cổng thanh toán, hệ thống tự động nhận IPN/Webhook và cập nhật trạng thái đơn tại đây.</p>
          ` : `
            <div class="p-3 bg-amber-50 border border-amber-200 rounded-xl text-amber-900 space-y-2">
              <p class="font-semibold"><i class="ph ph-warning text-amber-600"></i> ${escapeHtml(payment.notice_message || 'Cổng thanh toán chưa cấu hình khóa kết nối chính thức trên máy chủ.')}</p>
              ${payment.fallback_momo_phone ? `<p class="text-[11px]">Số ví MoMo tham khảo của cửa hàng: <strong class="font-mono">${escapeHtml(payment.fallback_momo_phone)}</strong> (cần Admin đối soát khi chưa kết nối MoMo API v2).</p>` : ''}
              <div class="flex flex-wrap gap-2 pt-1">
                <button type="button" onclick="retryOrderPayment('${escapeHtml(orderCode)}', 'vietqr')" class="px-3 py-1.5 bg-sky-600 hover:bg-sky-700 text-white rounded-lg font-bold">Chuyển sang VietQR</button>
                <button type="button" onclick="retryOrderPayment('${escapeHtml(orderCode)}', 'cod')" class="px-3 py-1.5 bg-stone-800 hover:bg-black text-white rounded-lg font-bold">Chuyển sang COD</button>
              </div>
            </div>
          `}
        </div>
      `;
    }

    paymentBoxHtml += `
      <div class="flex flex-wrap items-center justify-center gap-2 mb-5">
        <button type="button" onclick="checkPaymentStatusNow('${escapeHtml(payCode)}', false)"
                class="px-4 py-2 bg-stone-900 hover:bg-black text-white rounded-xl text-xs font-bold transition flex items-center gap-1.5">
          <i class="ph ph-arrows-clockwise"></i>
          <span>Kiểm Tra Trạng Thái Giao Dịch</span>
        </button>
      </div>
      ${payment.sandbox_simulator ? `
        <div class="mb-5 p-3 rounded-xl bg-amber-50 border border-dashed border-amber-400 text-left text-[11px] text-amber-900 space-y-2">
          <div class="font-bold flex items-center gap-1"><i class="ph ph-flask text-amber-700"></i> [SANDBOX SIMULATOR — CHỈ HIỂN THỊ KHI BẬT BIẾN MÔI TRƯỜNG TEST]</div>
          <div class="flex flex-wrap gap-2">
            <button type="button" onclick="triggerSandboxPaymentSimulation('${escapeHtml(payCode)}', 'paid')" class="px-3 py-1 bg-emerald-600 text-white rounded-lg font-bold">Mô phỏng Webhook Thành Công</button>
            <button type="button" onclick="triggerSandboxPaymentSimulation('${escapeHtml(payCode)}', 'failed')" class="px-3 py-1 bg-rose-600 text-white rounded-lg font-bold">Mô phỏng Thất Bại</button>
          </div>
        </div>
      ` : ''}
    `;

    setTimeout(() => startPaymentCountdownAndPoll(payment), 50);
  }

  container.innerHTML = `
    <div class="text-center p-6 lg:p-8">
      ${headerHtml}
      ${paymentBoxHtml}
      ${order ? `
        <div class="bg-stone-50 rounded-xl p-4 text-left text-xs space-y-1 text-stone-600 mb-5">
          <p><strong class="text-stone-800">Người nhận:</strong> ${escapeHtml(order.receiverName)} - ${escapeHtml(order.receiverPhone)}</p>
          <p><strong class="text-stone-800">Địa chỉ giao:</strong> ${escapeHtml(order.address)}</p>
          <p><strong class="text-stone-800">Thời gian giao:</strong> ${escapeHtml(order.deliveryDate)} (${escapeHtml(order.deliveryTime)})</p>
          ${Number(order.discountAmount || 0) > 0 ? `
            <p><strong class="text-stone-800">Tạm tính:</strong> ${formatCurrency(order.subtotal || order.totalAmount)}</p>
            <p class="text-rose-600"><strong class="text-stone-800">Ưu đãi (${escapeHtml(order.voucherCode || '')}):</strong> -${formatCurrency(order.discountAmount)}</p>
          ` : ''}
          <p><strong class="text-stone-800">Tổng thanh toán:</strong> <span class="text-rose-600 font-bold">${formatCurrency(order.totalAmount)}</span></p>
        </div>
      ` : ''}
      <div class="flex items-center space-x-3">
        <button onclick="openOrderTracking('${escapeHtml(orderCode)}')"
          class="flex-1 py-3 bg-rose-600 hover:bg-rose-700 text-white rounded-xl font-bold text-sm shadow transition flex items-center justify-center space-x-1">
          <i class="ph ph-map-pin-line text-base"></i>
          <span>Theo Dõi Tiến Độ Đơn Hoa</span>
        </button>
        <button onclick="closeOrderSuccessModal()"
          class="py-3 px-5 bg-stone-100 hover:bg-stone-200 text-stone-700 rounded-xl font-medium text-sm transition">
          Đóng
        </button>
      </div>
    </div>
  `;
}

function closeOrderSuccessModal() {
  stopPaymentTimers();
  const modal = document.getElementById('orderSuccessModal');
  if (modal) {
    modal.classList.add('hidden');
    document.body.classList.remove('overflow-hidden');
    updateFloatingActionsVisibility();
    try {
      const url = new URL(window.location.href);
      if (url.searchParams.has('payment_result')) {
        url.searchParams.delete('payment_result');
        url.searchParams.delete('payment_code');
        url.searchParams.delete('order_code');
        window.history.replaceState({}, '', url.toString());
      }
    } catch (e) {}
  }
}

// 4. GỌI API TRA CỨU TIẾN ĐỘ ĐƠN HOA (api/tracking.php)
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

// ==========================================================================
// TỰ ĐỘNG KIỂM SOÁT HIỂN THỊ CỦA NÚT NỔI & TRỢ LÝ AI (CHỈ HIỂN THỊ Ở TRANG NGOÀI)
// ==========================================================================
function updateFloatingActionsVisibility() {
  const floatingGroup = document.getElementById('floatingActionsGroup');
  const chatModal = document.getElementById('bloomora-chat-modal');
  if (!floatingGroup && !chatModal) return;

  const cartDrawer = document.getElementById('cartDrawer');
  const isCartOpen = cartDrawer && !cartDrawer.classList.contains('translate-x-full');
  const isCheckoutOpen = document.getElementById('checkoutModal') && !document.getElementById('checkoutModal').classList.contains('hidden');
  const isQuickViewOpen = document.getElementById('quickViewModal') && !document.getElementById('quickViewModal').classList.contains('hidden');
  const isDetailOpen = document.getElementById('productDetailModal') && !document.getElementById('productDetailModal').classList.contains('hidden');
  const isAuthOpen = document.getElementById('authModal') && !document.getElementById('authModal').classList.contains('hidden');
  const isOrdersOpen = document.getElementById('myOrdersModal') && !document.getElementById('myOrdersModal').classList.contains('hidden');
  const isTrackingOpen = document.getElementById('orderTrackingModal') && !document.getElementById('orderTrackingModal').classList.contains('hidden');
  const isSuccessOpen = document.getElementById('orderSuccessModal') && !document.getElementById('orderSuccessModal').classList.contains('hidden');
  const isLightboxOpen = document.getElementById('reviewImageLightbox') && !document.getElementById('reviewImageLightbox').classList.contains('hidden');
  const isBodyLocked = document.body.classList.contains('overflow-hidden') || document.body.classList.contains('cart-open');

  const shouldHide = isCartOpen || isCheckoutOpen || isQuickViewOpen || isDetailOpen || isAuthOpen || isOrdersOpen || isTrackingOpen || isSuccessOpen || isLightboxOpen || isBodyLocked;

  if (shouldHide) {
    if (floatingGroup) {
      floatingGroup.style.setProperty('display', 'none', 'important');
      floatingGroup.classList.add('hidden-by-modal');
    }
    if (chatModal) {
      chatModal.classList.remove('open');
      chatModal.classList.add('hidden-by-modal');
    }
  } else {
    if (floatingGroup) {
      floatingGroup.style.display = 'flex';
      floatingGroup.classList.remove('hidden-by-modal');
    }
    if (chatModal) {
      chatModal.classList.remove('hidden-by-modal');
    }
  }
}
window.updateFloatingActionsVisibility = updateFloatingActionsVisibility;

// Khởi chạy theo dõi đa sự kiện để bảo đảm không bị ghim hay đè lên các trang chức năng
['click', 'keydown', 'touchend', 'popstate', 'resize'].forEach(evt => {
  document.addEventListener(evt, () => setTimeout(updateFloatingActionsVisibility, 50), { passive: true });
});
document.addEventListener('DOMContentLoaded', updateFloatingActionsVisibility);

