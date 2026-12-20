# FinSpa — Hệ thống quản lý Spa (PHP thuần)

Ứng dụng web quản lý vận hành spa viết bằng **PHP 8.4 thuần** (PDO MySQL 8.4, prepared statements, không dùng framework), giao diện Bootstrap 5 đã biên dịch sẵn tại `public/build/`.

## 1. Kiến trúc & yêu cầu hệ thống

- **Backend:** PHP 8.4.x (64-bit) với các extension: `pdo_mysql`, `bcmath`, `fileinfo`, `mbstring`, `openssl`, `session`, `json` (`curl` nếu chạy test HTTP).
- **Database:** MySQL 8.4.x (InnoDB, `utf8mb4`, mức cô lập `READ COMMITTED`, lưu timestamp theo `UTC` và hiển thị theo `Asia/Ho_Chi_Minh`).
- **Web server:** Apache 2.4 (`mod_rewrite`, `AllowOverride All`), trỏ `DocumentRoot` vào thư mục `public/`. Cần quyền ghi trên `storage/` và `public/storage/`.
- **Frontend:** Tài sản CSS/JS đã build sẵn trong `public/build/` (`manifest.json`); không cần Node.js khi chạy thực tế.

### Cấu trúc thư mục chính

```text
├── app/
│   ├── Controllers/      # PublicController, AuthController, OperationsController
│   ├── Policies/         # Phân quyền theo vai trò (OperationsPolicy)
│   ├── Services/Spa/     # Nghiệp vụ đặt lịch, khung giờ, thẻ, hóa đơn, kho, báo cáo
│   └── Support/          # Router, Database, Auth, Time, Validator, Paginator, ErrorNavigation
├── bin/                  # CLI: install, seed, demo, upgrade, backup, restore, expire, check
├── config/               # routes.php, local.example.php, apache-vhost.conf
├── database/             # schema.sql, schema.json, update-evening-hours.sql
├── docs/                 # Tài liệu kiến trúc, hướng dẫn code, nghiệp vụ
├── public/               # index.php, .htaccess, build/, storage/
├── resources/            # JS/SCSS nguồn (biên dịch qua Vite)
├── scripts/              # Register-ExpiryTask.ps1 (Windows Task Scheduler)
├── tests/                # Bộ kiểm thử PHP Feature, Concurrency và JS unit tests
└── views/                # Giao diện PHP thuần (public, auth, admin, operations)
```

## 2. Thiết lập & công cụ CLI

1. Tạo file `config/local.php` từ `config/local.example.php`, điền `app_url` và thông tin kết nối `database` (`finspa_phpthuan`).
2. Cấu hình Apache trỏ `DocumentRoot` về `public/` (tham khảo `config/apache-vhost.conf`).
3. Cài đặt schema và dữ liệu nền trên database trống:

```powershell
php bin/install.php
php bin/seed.php
php bin/check.php
```

- **Tài khoản mặc định sau khi seed:** `ql` (Quản lý), `kto` (Kế toán), `ktv1`–`ktv4` (Kỹ thuật viên). Mật khẩu khởi tạo được sinh riêng tại `storage/seed-password.php` và bắt buộc đổi ở lần đăng nhập đầu tiên. Vai trò `le_tan` chỉ lưu hồ sơ nhân sự, không đăng nhập web.
- **Tác vụ tự động hủy lịch quá hạn xác nhận:** chạy định kỳ mỗi phút bằng `php bin/expire.php` (trên Windows có thể đăng ký bằng `scripts/Register-ExpiryTask.ps1`).
- **Sao lưu / nâng cấp / khôi phục:**
  - Sao lưu DB: `php bin/backup.php --mysql-bin=<đường_dẫn_mysql_bin>`
  - Nâng cấp DB cũ: `php bin/upgrade.php --backup=<file_sql>` (nếu nâng cấu hình giờ tối mặc định cũ từ `20:00` lên `22:00`, chạy thêm `database/update-evening-hours.sql`).
  - Khôi phục thử vào DB test trống: `php bin/restore.php --mysql-bin=<...> --file=<...>`
  - Tạo dữ liệu minh họa (chỉ dùng cho môi trường demo): `php bin/demo.php`

## 3. Các chức năng hiện tại của website

### Trang công khai & Đặt lịch trực tuyến
- **Trang thông tin (`/`, `/dich-vu`, `/my-pham`, `/goi-the`):** Hiển thị dịch vụ, mỹ phẩm đang bán và gói thẻ liệu trình (kèm chi tiết số buổi, thời lượng và giãn cách ngày của từng dịch vụ trong gói).
- **Đặt lịch online (`/dat-lich`, `/gio-trong`):**
  - Cho phép chọn tối đa **10 dịch vụ** nối tiếp trong một lượt đặt; mỗi dịch vụ cộng **15 phút đệm**, mốc bắt đầu căn theo bước 15 phút.
  - Khung giờ trống tính theo **Giờ hoạt động** (cấu hình theo thứ và ngày ngoại lệ, mặc định `08:00–12:00` và `13:00–22:00`), **Phân ca làm việc** của kỹ thuật viên và công suất phục vụ (mọi kỹ thuật viên đang hoạt động đều thực hiện được tất cả dịch vụ đang hoạt động); không giới hạn cứng ở `20:00` hoặc `21:30`.
  - Hỗ trợ đặt lịch kèm yêu cầu tư vấn gói thẻ (`/dat-lich?goi_the=...`).

### Quản lý lịch hẹn & Tiếp nhận tại quầy (`/admin/lich-hen`)
- **Tạo lịch tại quầy (`/admin/lich-hen/tao`):**
  - Hỗ trợ chọn 1–10 dịch vụ, lọc phân ca còn phù hợp cho toàn bộ thời lượng gồm đệm.
  - Ô **Số điện thoại** tìm kiếm tức thì trong hồ sơ khách hàng đã có (kể cả khách chưa từng dùng dịch vụ) và tự điền họ tên, email khi chọn; nếu là số mới thì nhập tên khách mới bình thường, không tạo hồ sơ trùng.
- **Danh sách lịch hẹn (`/admin/lich-hen`):**
  - Lọc theo từ khóa (họ tên, SĐT, mã lịch hẹn), trạng thái và ngày.
  - Cột **Check-in** hiển thị trực quan trạng thái đến của khách (`Chưa đến giờ`, `Chưa check-in`, `Đã check-in`, `Quá giờ check-in`, `Không đến`, `—`).
- **Xử lý lịch hẹn (`/admin/lich-hen/{id}`):**
  - Xác nhận & phân công kỹ thuật viên (hạn xác nhận lịch online tính trước giờ hẹn 2 giờ, hoặc đến giờ hẹn nếu đặt sát biên 2 giờ).
  - Quy trình phục vụ tinh gọn: **Check-in khách đến** → **Hoàn thành** trực tiếp sau khi check-in; hỗ trợ đổi lịch, đánh dấu không đến (quá 15 phút) hoặc hủy/dừng giữa chừng có duyệt phí.

### Hóa đơn & Thanh toán (`/admin/hoa-don`)
- **Lập hóa đơn (`/admin/hoa-don/tao`):**
  - Ô chọn khách hàng hỗ trợ **nhập tìm kiếm từ bàn phím** theo tên (hỗ trợ tiếng Việt có dấu và không dấu) hoặc số điện thoại rồi bấm chọn từ danh sách xổ xuống.
  - Tự động xem trước các dịch vụ đã hoàn thành hoặc dừng có phí chưa thanh toán của khách.
- **Chi tiết hóa đơn đang lập (`/admin/hoa-don/{id}`):**
  - **Tự động đồng bộ** các dịch vụ đủ điều kiện của khách vào hóa đơn khi mở trang và kiểm tra lại trước lúc thanh toán; dịch vụ đang nằm ở hóa đơn khác được cảnh báo kèm liên kết để tránh thu trùng.
  - Hiển thị danh sách dịch vụ khách đang đặt (`Chờ xác nhận`, `Đã xác nhận`, `Đang phục vụ`) để đối chiếu nhưng chưa cộng tiền.
  - Hỗ trợ chọn **nhiều mỹ phẩm** cùng lúc với số lượng riêng từng loại (yêu cầu khách đã có ít nhất một dịch vụ ở trạng thái *Đã hoàn thành* trong lịch sử) hoặc thêm **gói thẻ liệu trình**.
  - Thanh toán kèm khóa giao dịch và `idempotency_key` chống thu lặp.
  - Hỗ trợ **Thanh toán chuyển khoản quét mã VietQR tự động qua SePay** (`POST /admin/hoa-don/{id}/vietqr`, `GET /admin/hoa-don/{id}/vietqr-status`, `POST /webhook/sepay`): tự sinh mã QR và mã tham chiếu duy nhất (`FINSPAHD...`), tự đối khớp webhook `Authorization: Apikey <API_KEY>` để chốt hóa đơn và hiển thị thông báo **"Đã thanh toán thành công"** theo thời gian thực không cần tải lại trang.
- **Sau thanh toán:** Quản lý có quyền **Điều chỉnh** (thu thêm hoặc hoàn tiền riêng không làm đổi dòng hàng gốc), **Hủy hóa đơn** và lập hóa đơn thay thế.

### Cấu hình SePay VietQR (Tùy chọn)
1. **Cách khuyến nghị (trực tiếp trên web):** Đăng nhập bằng tài khoản **Quản lý (`quan_ly`)**, vào mục **Thanh toán VietQR** (`/admin/cau-hinh-sepay`) trong nhóm *Khách và bán hàng* để chọn ngân hàng, nhập số tài khoản, tên chủ tài khoản, tiền tố nội dung chuyển khoản, thời hạn QR và bấm **Tạo API Key ngẫu nhiên**. Cấu hình lưu trong bảng `cau_hinh_sepay` sẽ được ưu tiên sử dụng ngay mà không cần sửa mã nguồn hay file cấu hình.
2. **Cơ chế fallback `config/local.php`:** Nếu trong DB chưa thiết lập (hoặc thiếu tài khoản/API key), hệ thống tự động đọc fallback từ mục `'sepay'` trong `config/local.php` (copy từ `config/local.example.php`; không commit thông tin tài khoản hay API key thật lên git):

```php
'sepay' => [
    'bank_code' => 'MBBank',         // Mã ngân hàng hỗ trợ VietQR (MBBank, VCB, ACB, TPBank...)
    'account_number' => '0123456789',
    'account_name' => 'TEN CHU TAI KHOAN',
    'webhook_api_key' => 'tao-chuoi-bi-mat-manh-tai-day',
    'code_prefix' => 'FINSPA',
    'expire_minutes' => 15,
],
```

3. Trên **SePay Dashboard** (`my.sepay.vn`):
   - Liên kết tài khoản ngân hàng nhận tiền trùng với `bank_code` và `account_number` đã khai báo.
   - Tạo **Webhook** trỏ về `POST https://<ten-mien-cua-ban>/webhook/sepay` (có thể sao chép sẵn trên `/admin/cau-hinh-sepay`).
   - Chọn sự kiện **Có tiền vào**, kiểu xác thực **API Key** (`Authorization: Apikey <webhook_api_key>`) và dán đúng giá trị `webhook_api_key` đã cấu hình.
4. **Lưu ý khi demo trên máy local (`localhost`):**
   - SePay cần URL HTTPS công khai để bắn webhook. Hãy dùng **Cloudflare Tunnel** (`cloudflared tunnel --url http://localhost:8086`) hoặc **ngrok** (`ngrok http 8086`) rồi dán URL tunnel kèm `/webhook/sepay` vào SePay Dashboard.
   - Đảm bảo `public/.htaccess` có quy tắc chuyển tiếp header `Authorization` cho PHP trên Apache Windows.

### Thẻ liệu trình, Kho, Danh mục & Báo cáo
- **Thẻ liệu trình (`/admin/the-lieu-trinh`):** Gồm 5 mục quản lý: Danh mục loại thẻ, Thẻ đã cấp, Lịch sử sử dụng, Yêu cầu gia hạn và Lịch sử điều chỉnh (gia hạn / hoàn lượt / thu hồi).
- **Danh mục dữ liệu (`/admin/{kind}`):** Quản lý 11 danh mục (`khach-hang`, `nhan-vien`, `dich-vu`, `san-pham`, `loai-the`, `khuyen-mai`, `gio-hoat-dong`, `ca-lam-viec`, `lich-lam-viec`, `danh-muc-dich-vu`, `danh-muc-san-pham`), hỗ trợ xóa bản ghi chưa liên kết. Mục **Phân ca** (`lich-lam-viec`) cho phép đặt giờ riêng khi tạo và lọc theo mã/tên nhân viên, mẫu ca và ngày.
- **Kho & Nhập hàng (`/admin/phieu-nhap`, `/admin/kho`):** Nhập hàng theo phiếu (duyệt nhập kho một lần), xuất hư hỏng/hết hạn và kiểm kê tồn thực tế.
- **Báo cáo & Nhật ký (`/admin/bao-cao`, `/admin/nhat-ky`):** Thống kê doanh thu, thu/hoàn tiền thực tế theo kỳ và nhật ký thao tác hệ thống.

### Phân quyền theo vai trò
- **Quản lý (`quan_ly`):** Toàn quyền danh mục, phân ca, lịch hẹn, hóa đơn, điều chỉnh/hủy hóa đơn, duyệt thẻ, kho, báo cáo và nhật ký.
- **Kế toán (`ke_toan`):** Tiếp nhận/xác nhận/check-in lịch hẹn, lập & thanh toán hóa đơn, tạo yêu cầu gia hạn thẻ, xem báo cáo và danh mục được phép.
- **Kỹ thuật viên (`ky_thuat`):** Xem lịch hẹn, khách hàng và thẻ thuộc các ca được phân công; hoàn thành dịch vụ.

## 4. Kiểm thử & Biên dịch (Môi trường phát triển)

Cần cấu hình thêm `test_database` (`finspa_phpthuan_test`) trong `config/local.php` trước khi chạy bộ test PHP:

```powershell
# Kiểm tra runtime, syntax và toàn vẹn schema/assets
php bin/check.php

# Bộ test PHP (Feature & HTTP)
php tests/run.php

# Bộ test tranh chấp đồng thời (MySQL thật)
php tests/Concurrency/run.php

# Unit test JS & build lại assets
node --test tests/js/*.test.js
npm run build
```

## 5. Tài liệu chi tiết

- [Kiến trúc & database](docs/architecture.md)
- [Hướng dẫn đọc mã nguồn](docs/code-guide.md)
- [Kịch bản dữ liệu demo](docs/demo-guide.md)
- [Nghiệp vụ điều chỉnh hóa đơn](docs/invoice-adjustments.md)
- [Quy tắc Git bàn giao](docs/git-target.md)
- [Ghi công thư viện bên thứ ba](THIRD_PARTY_NOTICES.md)
