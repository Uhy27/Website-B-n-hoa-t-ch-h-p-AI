# Hướng Dẫn Cấu Hình & Vận Hành Hệ Thống Thanh Toán Tự Động Bloomora (v6)

Tài liệu này hướng dẫn cấu hình môi trường **Sandbox (kiểm thử)** và **Production (vận hành thật)** cho 3 cổng thanh toán tự động (**VietQR + Webhook Ngân hàng**, **VNPay API 2.1.0**, **MoMo API v2**) và **COD** trên hệ thống Bloomora PHP MVC + MySQL.

---

## 1. Kiến trúc cổng thanh toán & Nguyên tắc an toàn

- **Tách lớp Provider (`app/Payments/`):**
  - `PaymentGatewayInterface.php`
  - `BankTransferProvider.php` (`bank_transfer` / `vietqr`)
  - `VNPayProvider.php` (`vnpay` - HMAC-SHA512)
  - `MoMoProvider.php` (`momo` - HMAC-SHA256)
  - `CodProvider.php` (`cod` - xác nhận thu tiền bởi Admin/Shipper)
- **Tầng Dịch vụ (`app/Services/`):**
  - `PaymentService.php`: tạo phiên thanh toán, đồng bộ trạng thái, tạo phiên thử lại (`retryPayment`).
  - `PaymentVerificationService.php`: xác minh Webhook/IPN (`signature_valid`, đối chiếu số tiền, hết hạn, khóa `FOR UPDATE` chống race-condition, lọc trùng `provider + event_id` & `provider_transaction_id`) và xử lý Return URL trình duyệt.
  - `RefundService.php`: hoàn tiền toàn phần và một phần (`refunds`, cập nhật `refunded_amount`).
  - `PaymentReconciliationService.php`: xác nhận thu tiền COD và đối soát thủ công (bắt buộc nhập mã sao kê `bankRef`).
- **Quy tắc bảo mật bắt buộc:**
  1. **Không hardcode khóa bí mật** trong PHP, JS hay Git. Toàn bộ khóa đọc qua `.env` / biến môi trường trong `config/payment.php`.
  2. **Return URL không tự xác nhận `paid`**: `api/payments/return.php` chỉ kiểm tra chữ ký để hiển thị trạng thái tạm hoặc gợi ý kiểm tra `api/payments/status.php`; đơn hàng **chỉ chuyển `paid` + `confirmed`** khi nhận được **Webhook/IPN hợp lệ** hoặc Admin thực hiện đối soát sao kê thực tế.
  3. **Che thông tin nhạy cảm (`bloomora_mask_sensitive_payload`)**: mọi trường chứa `secret`, `hashsecret`, `vnp_securehash`, `signature`, `accesskey`, `apikey`, `token`, `otp`, `pin`, `cvv`, `card_number` đều được che trước khi lưu `payment_transactions` / `payment_webhooks` hoặc trả ra Admin UI.

---

## 2. Thiết lập biến môi trường (`.env`)

Sao chép `.env.example` thành `.env` tại thư mục gốc dự án (file `.env` KHÔNG được đưa lên Git).

```ini
APP_TIMEZONE=Asia/Ho_Chi_Minh
APP_BASE_URL=https://domain-cua-ban.vn
PAYMENT_ENV=sandbox
PAYMENT_SANDBOX_SIMULATOR=0
PAYMENT_EXPIRE_MINUTES=15
```

> **Lưu ý về `PAYMENT_SANDBOX_SIMULATOR`:**
> - Chỉ đặt `PAYMENT_SANDBOX_SIMULATOR=1` trên máy local dev khi `PAYMENT_ENV=sandbox` để hiện hộp công cụ giả lập Webhook gắn nhãn `[SANDBOX]` cho VietQR/VNPay/MoMo trong modal thanh toán.
> - Trên Production (`PAYMENT_ENV=production`), `api/payments/sandbox_simulate.php` luôn từ chối mọi yêu cầu (`403`).

---

## 3. Cấu hình từng cổng thanh toán

### 3.1. Chuyển khoản ngân hàng VietQR + Webhook tự động (SePay / Casso / OpenBanking)

1. Điền tài khoản nhận tiền doanh nghiệp và khóa xác thực Webhook vào `.env`:
   ```ini
   BANK_AUTO_PROVIDER=sepay
   BANK_ID=MB
   BANK_NAME=MBBank (Quân Đội)
   BANK_ACCOUNT_NO=SO_TAI_KHOAN_CONG_TY
   BANK_ACCOUNT_NAME=CONG TY TNHH BLOOMORA FLORIST
   BANK_WEBHOOK_API_KEY=khoa_api_key_tu_sepay_hoac_casso
   BANK_WEBHOOK_SECRET=khoa_hmac_sha256_webhook_neu_co
   ```
   *(Nếu chưa đặt biến môi trường `BANK_ID`/`BANK_ACCOUNT_NO`/`BANK_ACCOUNT_NAME`, hệ thống dự phòng đọc từ bảng `store_settings` các khóa `vietqr_bank_id`, `vietqr_account_no`, `vietqr_account_name`, nhưng vẫn yêu cầu `BANK_WEBHOOK_API_KEY` hoặc `BANK_WEBHOOK_SECRET` để bật xác nhận Webhook tự động).*
2. Khai báo Webhook URL trên hệ thống đối tác (SePay/Casso/Ngân hàng):
   - **URL Webhook (POST JSON):** `https://domain-cua-ban.vn/api/payments/webhook/bank.php`
   - **Cơ chế xác thực hỗ trợ trong `BankTransferProvider::verifyWebhook`:**
     - Header `Authorization: Apikey <BANK_WEBHOOK_API_KEY>` hoặc `Bearer <BANK_WEBHOOK_API_KEY>` hoặc `X-Api-Key: <BANK_WEBHOOK_API_KEY>`
     - Hoặc header `X-Webhook-Signature` / `X-Signature` chứa `HMAC-SHA256(rawBody, BANK_WEBHOOK_SECRET)`
   - Nội dung chuyển khoản chứa mã tham chiếu `BM...` (được in tự động vào QR `addInfo` và màn hình thanh toán).

---

### 3.2. Cổng thanh toán VNPay (API 2.1.0 - HMAC-SHA512)

1. Đăng ký tài khoản Merchant Sandbox tại cổng đối tác VNPay để nhận `vnp_TmnCode` và `vnp_HashSecret`.
2. Điền vào `.env`:
   ```ini
   # Sandbox:
   VNPAY_TMN_CODE=MA_TMN_SANDBOX
   VNPAY_HASH_SECRET=CHUOI_HASH_SECRET_SANDBOX
   VNPAY_PAY_URL=https://sandbox.vnpayment.vn/paymentv2/vpcpay.html
   VNPAY_API_URL=https://sandbox.vnpayment.vn/merchant_webapi/api/transaction
   VNPAY_VERSION=2.1.0
   ```
   *(Khi lên Production, thay `VNPAY_TMN_CODE`, `VNPAY_HASH_SECRET`, `VNPAY_PAY_URL`, `VNPAY_API_URL` theo tài liệu chính thức VNPay cấp cho merchant).*
3. Cấu hình URL trên Merchant Portal VNPay:
   - **IPN URL (Server-to-Server):** `https://domain-cua-ban.vn/api/payments/webhook/vnpay.php`
   - **Return URL (Trình duyệt khách quay về):** `https://domain-cua-ban.vn/api/payments/return.php?provider=vnpay`
4. Kết quả phản hồi IPN chuẩn VNPay do endpoint trả về:
   - `{"RspCode":"00","Message":"Confirm Success"}` (hợp lệ)
   - `{"RspCode":"02","Message":"Order already confirmed"}` (trùng IPN, idempotent)
   - `{"RspCode":"04","Message":"Invalid amount"}` (lệch số tiền - tự đánh dấu `needs_reconciliation=1`)
   - `{"RspCode":"97","Message":"Invalid signature"}` (sai chữ ký HMAC-SHA512)

---

### 3.3. Ví điện tử MoMo (Payment Gateway API v2 - HMAC-SHA256)

1. Tạo ứng dụng Sandbox trên MoMo Developers Portal để lấy `partnerCode`, `accessKey`, `secretKey`.
2. Điền vào `.env`:
   ```ini
   MOMO_PARTNER_CODE=PARTNER_CODE_CUA_BAN
   MOMO_ACCESS_KEY=ACCESS_KEY_CUA_BAN
   MOMO_SECRET_KEY=SECRET_KEY_CUA_BAN
   MOMO_ENDPOINT=https://test-payment.momo.vn/v2/gateway/api
   MOMO_PARTNER_NAME=Bloomora Florist
   MOMO_STORE_ID=BloomoraStore01
   ```
   *(Production đổi `MOMO_ENDPOINT=https://payment.momo.vn/v2/gateway/api` và bộ key chính thức).*
3. Endpoint tích hợp:
   - **IPN URL:** `https://domain-cua-ban.vn/api/payments/webhook/momo.php`
   - **Redirect URL:** `https://domain-cua-ban.vn/api/payments/return.php?provider=momo`

---

## 4. Quy trình vận hành & Checklist trước khi chạy thật (Production)

1. **Migration Database:** Chạy `database/migration_payment_system_v6.sql` (idempotent, tự bảo toàn đơn hàng cũ và đồng bộ sang bảng `payments`).
2. **Rollback khẩn cấp (nếu cần hoàn tác schema thanh toán v6):** Sử dụng `database/rollback_payment_system_v6.sql` (nên sao lưu DB trước khi chạy).
3. **HTTPS bắt buộc:** Đảm bảo `APP_BASE_URL` sử dụng `https://` để Webhook từ VNPay/MoMo/SePay gọi vào không bị chặn chuyển hướng HTTP->HTTPS làm mất chữ ký hoặc body POST.
4. **Kiểm tra trạng thái kết nối trong Admin:** Vào trang Quản trị -> Tab **Thanh Toán & Đối Soát** -> kiểm tra thanh **Trạng thái kết nối cổng thanh toán** (`Bank/VietQR Webhook`, `VNPay`, `MoMo`) đã báo xanh `Đã cấu hình`.
5. **Tắt mô phỏng Sandbox:** Đảm bảo `PAYMENT_ENV=production` và `PAYMENT_SANDBOX_SIMULATOR=0`.
6. **Xử lý giao dịch bất thường:** Thường xuyên lọc cờ **"Chỉ hiển thị giao dịch bất thường / cần đối soát"** (`reconcile_only=1`) để xử lý các trường hợp:
   - Khách chuyển thiếu/thừa tiền (`amount_mismatch`)
   - Khách quét mã chuyển khoản 2 lần (`double_payment_reconcile`)
   - Thanh toán đến muộn sau khi phiên hết hạn (`expired`) hoặc đơn đã bị hủy (`cancelled`)
   - Đơn đã thanh toán trực tuyến bị Admin hủy (`CONFIRM_CANCEL_PAID` -> chuyển vào hàng chờ đối soát hoàn tiền).
