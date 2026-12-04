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

