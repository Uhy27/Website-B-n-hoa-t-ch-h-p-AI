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

