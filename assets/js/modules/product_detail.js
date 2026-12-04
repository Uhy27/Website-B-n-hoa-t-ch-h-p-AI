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
    if (qEl) { if ('value' in qEl) qEl.value = AppState.activeDetailQty; else qEl.textContent = AppState.activeDetailQty; }
  } else {
    qvQuantity = Math.max(1, Math.min(qvQuantity, Math.max(1, avail)));
    const qEl = document.getElementById('qvQtyDisplay');
    if (qEl) { if ('value' in qEl) qEl.value = qvQuantity; else qEl.textContent = qvQuantity; }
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
            <input id="qvQtyDisplay" type="number" min="1" inputmode="numeric" value="${qvQuantity}"
              onfocus="this.select()"
              onkeydown="if(['e','E','+','-','.'].includes(event.key))event.preventDefault();"
              oninput="setQuickViewQty(this.value, true)" onchange="setQuickViewQty(this.value, false)"
              class="w-12 text-center py-2 font-bold text-sm text-gray-800 border-x border-gray-200 focus:bg-rose-50/40 focus:outline-none [appearance:textfield] [&::-webkit-outer-spin-button]:appearance-none [&::-webkit-inner-spin-button]:appearance-none" />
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
  if (el) { if ('value' in el) el.value = AppState.activeDetailQty; else el.textContent = AppState.activeDetailQty; }
}

function decrementDetailQty() {
  if ((AppState.activeDetailQty || 1) > 1) {
    AppState.activeDetailQty--;
    const el = document.getElementById('detailQtyDisplay');
    if (el) { if ('value' in el) el.value = AppState.activeDetailQty; else el.textContent = AppState.activeDetailQty; }
  }
}

function setDetailQty(rawVal, isLive = false) {
  const maxStock = getEffectiveProductStock(AppState.activeDetailProduct, AppState.activeDetailVariant) || 99;
  const parsed = parseInt(String(rawVal || '').replace(/\D+/g, ''), 10);
  if (isLive && (rawVal === '' || isNaN(parsed))) return;
  let next = isNaN(parsed) || parsed < 1 ? 1 : parsed;
  if (next > maxStock) {
    next = maxStock;
    showToast(`Số lượng tối đa còn lại là ${maxStock} sản phẩm.`, 'warning');
  }
  AppState.activeDetailQty = next;
  const el = document.getElementById('detailQtyDisplay');
  if (el && (!isLive || parsed > maxStock)) el.value = next;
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
            <input id="detailQtyDisplay" type="number" min="1" inputmode="numeric" value="1"
              onfocus="this.select()"
              onkeydown="if(['e','E','+','-','.'].includes(event.key))event.preventDefault();"
              oninput="setDetailQty(this.value, true)" onchange="setDetailQty(this.value, false)"
              class="w-14 text-center py-2.5 font-bold text-sm text-stone-900 border-x border-stone-200 focus:bg-rose-50/40 focus:outline-none [appearance:textfield] [&::-webkit-outer-spin-button]:appearance-none [&::-webkit-inner-spin-button]:appearance-none" />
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

