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
              <input type="number" min="1" inputmode="numeric" value="${item.quantity}"
                onfocus="this.select()"
                onkeydown="if(['e','E','+','-','.'].includes(event.key))event.preventDefault();"
                onchange="setCartItemQty(${index}, this.value)"
                class="w-11 text-center py-1 font-bold text-gray-800 border-x border-gray-200 focus:bg-rose-50/40 focus:outline-none [appearance:textfield] [&::-webkit-outer-spin-button]:appearance-none [&::-webkit-inner-spin-button]:appearance-none" />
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

function setCartItemQty(index, rawVal) {
  const item = AppState.cart[index];
  if (!item) return;
  const parsed = parseInt(String(rawVal || '').replace(/\D+/g, ''), 10);
  let next = isNaN(parsed) || parsed < 1 ? 1 : parsed;
  if (item.maxStock && next > Number(item.maxStock)) {
    next = Number(item.maxStock);
    showToast(`Số lượng tối đa cho lựa chọn này là ${item.maxStock}.`, 'warning');
  }
  item.quantity = next;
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
