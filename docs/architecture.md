# Kiến trúc FinSpa PHP thuần

> Hiện hành: schema v3 / 31 bảng, thêm sổ giao dịch `giao_dich_dieu_chinh` cho thu thêm/hoàn tiền riêng. Dòng hàng gốc giữ nguyên; xem [nghiệp vụ điều chỉnh](invoice-adjustments.md). Phần mô tả v1/v2 dưới đây là lịch sử thiết kế.


Tài liệu này giải thích cách ứng dụng đang được tổ chức để người học PHP đọc được luồng từ request HTTP đến SQL, đồng thời ghi rõ các bất biến không được làm yếu khi bảo trì.

## 1. Trạng thái và phạm vi

- Ngày soạn: 24/10/2026.
- Nguồn tham chiếu chỉ đọc: `D:\Projects1\Luan_Van_STU`.
- Đích: `D:\Projects1\Luan_Van_STU_PHPTHUAN`.
- Kiến trúc đích: PHP 8.4, PDO MySQL 8.4/InnoDB, Apache 2.4, không framework/ORM runtime.
- **Wamp64 chưa được cài trên máy soạn tài liệu**. Chỉ có bộ công cụ bổ sung PHP 8.4.27, MySQL 8.4.13, Apache 2.4.58; không phải bằng chứng nghiệm thu Wamp64.
Kết quả kiểm chứng bổ sung: 83 tests/1.259 assertions, 21 nhóm race MySQL, HTTP Apache và UI 375/768/1440 đã chạy đạt. Wamp64 vẫn chưa được nghiệm thu. Xem [verification.md](verification.md).
- Runtime chỉ dùng Apache/PHP/PDO/MySQL. Node chỉ tùy chọn khi sửa/build lại frontend, không cần khi dùng website.

## 2. Sơ đồ tổng thể

```text
Browser
  │  http://localhost:8086
  ▼
Apache 2.4 (Wamp64)
  │  DocumentRoot = <project>/public
  │  .htaccess → public/index.php
  ▼
public/index.php
  ├─ bootstrap.php: BASE_PATH, UTC, autoload App\, helpers
  ├─ Auth::start(): session, CSRF, user stamp, idle timeout
  ├─ Request → Router::dispatch()
  │     ├─ khớp route trong config/routes.php
  │     ├─ CSRF cho POST
  │     ├─ yêu cầu đăng nhập/đổi mật khẩu
  │     └─ gọi Controller
  ▼
Controller (HTTP + authorization)
  │  OperationsPolicy / Domain::role / scope theo bản ghi
  ▼
Service (nghiệp vụ + transaction + thứ tự khóa)
  │  Booking, Availability, Card, Checkout, InvoiceVoid,
  │  Inventory, Catalog, Report
  ▼
Domain + Database (PDO)
  │  SQL trực tiếp, prepared statements, identifier allowlist
  │  READ COMMITTED, UTC, strict SQL, savepoint, retry
  ▼
MySQL 8.4 / InnoDB: 31 bảng
  │
  ├─ audit nhat_ky_hoat_dong
  └─ response → HTML view hoặc JSON
```

## 3. Thư mục và trách nhiệm

| Thư mục/file | Trách nhiệm |
|---|---|
| `public/index.php` | Front controller duy nhất; kiểm tra PHP 8.4; `/up`; parse JSON; trim input; gọi auth/router; xử lý lỗi; header bảo mật |
| `public/.htaccess` | Rewrite request không phải file/thư mục về `index.php`; chặn file nhạy cảm; tắt directory listing |
| `bootstrap.php` | Định nghĩa `BASE_PATH`, timezone UTC, autoload `App\`, nạp helper |
| `config/routes.php` | Bảng route `[method, path, name, controller, action, protection]` |
| `config/local.example.php` | Mẫu cấu hình không bí mật cho app/test/restore |
| `app/Controllers/` | Nhận request, validate, kiểm tra quyền, gọi service, trả HTML/JSON/redirect |
| `app/Policies/` | Quyền theo vai trò cho khu vực vận hành |
| `app/Services/Spa/` | Nghiệp vụ spa, SQL, transaction, lock, idempotency |
| `app/Services/SeedData.php`, `SeedService.php` | Dữ liệu nền và seed lặp an toàn |
| `app/Support/` | PDO, auth, CSRF, validation, time, upload, rate limit, pagination, view |
| `views/` | Template PHP; chỉ hiển thị, escape bằng `e()` |
| `database/schema.sql` | Schema v3 MySQL 8.4 cho 31 bảng, constraint, index |
| `database/schema.json` | Manifest cột/khóa dùng cho identifier allowlist và test |
| `bin/` | CLI cài schema, seed, demo, hết hạn, kiểm tra, backup/restore/import |
| `tests/` | Test nghiệp vụ, HTTP harness và cạnh tranh nhiều process |
| `storage/` | Session, rate-limit, log, backup, khóa, seed password; **không public** |
| `scripts/` | Công cụ phụ trợ Windows/kiểm thử; không phải runtime web |

`THIRD_PARTY_NOTICES.md` và `licenses/` giữ thông tin bản quyền tài sản kế thừa. Việc file notices còn nhắc Laravel/Vite không có nghĩa runtime PHP thuần phụ thuộc các framework đó.

## 4. Luồng request

### 4.1. Khởi động

`public/index.php` thực hiện theo thứ tự:

1. Nạp `bootstrap.php` (autoload + helper + UTC).
2. Từ chối PHP không phải 8.4.x.
3. Trả `{"status":"ok"}` cho `/up` trước khi mở session.
4. Nếu `Content-Type` là JSON, đọc body vào `$_POST`; JSON hỏng trả 422.
5. Trim chuỗi input, trừ các trường mật khẩu.
6. `Auth::start()` mở session `FINSPA_PHPTHUAN`, tạo CSRF token, nạp user và kiểm tra phiên.
7. Gọi `Router::dispatch(request())`.
8. Gắn security header và gửi response.
9. Nếu có exception, ánh xạ lỗi an toàn, ghi log request ID và render JSON/redirect/view lỗi.

### 4.2. Router

`config/routes.php` là nguồn sự thật của URL. Router:

- Chuyển pattern `{id}`, `{line}`, `{code}`, `{action}`, `{decision}`, `{kind}` thành regex có kiểm tra kiểu.
- Trả 404 nếu không khớp; 405 nếu path khớp nhưng sai HTTP method.
- Gọi `Auth::csrf()` cho **mọi** POST, kể cả đăng nhập.
- Với route bảo vệ, chuyển người chưa đăng nhập về `/dang-nhap`; JSON nhận 401.
- Nếu tài khoản bị buộc đổi mật khẩu, chuyển `/doi-mat-khau` trước khi vào khu vực vận hành.
- Gọi controller action với tham số route đã ép kiểu.

Các nhóm route chính:

| Nhóm | Ví dụ | Bảo vệ |
|---|---|---|
| Công khai | `/`, `/dich-vu`, `/my-pham`, `/goi-the`, `/gio-trong`, `/dat-lich` | Không cần đăng nhập |
| Xác nhận online | `/dat-lich/thanh-cong/{code}` | Không cần đăng nhập; chỉ hiển thị mã, không tra cứu hồ sơ |
| Auth | `/dang-nhap`, `/doi-mat-khau`, `/dang-xuat` | Đăng nhập/phiên hiện tại |
| Vận hành | `/admin`, `/admin/lich-hen`, `/admin/hoa-don`, `/admin/the-lieu-trinh`, `/admin/kho`, `/admin/bao-cao`, `/admin/nhat-ky` | Session + policy |
| Danh mục động | `/admin/{kind}`, `/admin/{kind}/{id}/sua`, `/admin/{kind}/{id?}` | `{kind}` chỉ thuộc allowlist `CatalogService::TYPES` |

### 4.3. Controller

Controller không chứa nghiệp vụ tiền/lịch/thẻ. Nó làm bốn việc:

1. Lấy input qua `Request`.
2. Gọi policy/role và scope bản ghi (ví dụ kỹ thuật viên chỉ xem khách thuộc lịch của mình).
3. Gọi service.
4. Chọn response HTML, JSON hoặc redirect.

`OperationsController` xử lý khu vận hành và danh mục. `PublicController` xử lý trang công khai/đặt lịch. `AuthController` xử lý đăng nhập/đổi mật khẩu. `Services` là factory mỏng ghép service với dependency của chúng.

### 4.4. View

- View là file PHP thường, không biên dịch Blade.
- `View::render()` đệm output, chuyển list thành `ViewList` để template dễ đọc.
- `partial()`/`component()` nạp template con với scope hiện tại.
- `e()` là escape HTML mặc định. Không nối chuỗi người dùng vào HTML chưa escape.
- `csrf_field()` chèn token vào form.
- `frontend_assets()` đọc `public/build/manifest.json`; CSS/JS đã build sẵn nên không cần Node/npm khi chạy.
- Layout công khai, đăng nhập và admin đều là view PHP.

### 4.5. Response và lỗi

- HTML: `Response::view()`.
- JSON: `Response::json($data, $message, $errors, $status)`, cấu trúc `data/message/errors`.
- Redirect: `Response::redirect()`, flash message trong session.
- `HttpException` mang status, message, errors.
- Lỗi PDO được phân loại: deadlock/lock wait → 409; vi phạm constraint/trùng → 422; còn lại → 500.
- Lỗi 500 không lộ SQL/stack trace ra trình duyệt; chi tiết tối thiểu ghi `storage/logs/app.log` kèm request ID.
- POST lỗi có thể lưu `_errors`/`_old` (đã loại password) rồi redirect về form.

## 5. Database và schema

### 5.1. Kết nối

`App\Support\Database` giữ **một PDO cho mỗi process/request**:

- DSN MySQL 8.4, charset `utf8mb4`.
- `ERRMODE_EXCEPTION`, `EMULATE_PREPARES=false`, `STRINGIFY_FETCHES=false`, fetch object.
- Kiểm tra server bắt đầu bằng `8.4.` và không phải MariaDB.
- `READ COMMITTED`, `time_zone='+00:00'`, strict SQL (`ONLY_FULL_GROUP_BY`, `STRICT_TRANS_TABLES`, ...).
- ID/count/bool trả kiểu đúng; `DECIMAL(15,0)` được đọc như chuỗi để không mất chính xác.
- `insert()`/`update()` chỉ nhận bảng/cột có trong `database/schema.json`.
- `placeholders()` dựng dấu `?`; giá trị luôn bind, không nối SQL.
- `lastInsertId()` trả ID tự tăng.

Tên bảng/cột/sort động không bao giờ lấy trực tiếp từ query string. Chúng đi qua `Database::identifier()` hoặc danh sách allowlist. Giá trị tìm kiếm/số/ngày vẫn dùng prepared statements.

### 5.2. Schema v11 — 33 bảng

Schema hiện tại có 33 bảng. Ngoài 23 bảng lõi bên dưới (đã bỏ `nhan_vien_dich_vu` ở v11), có 10 bảng bổ sung qua các bản nâng cấp v2–v10: `spa_mutex`, `gioi_han_yeu_cau`, `lich_su_lien_he`, `nha_cung_cap`, `phieu_nhap`, `chi_tiet_phieu_nhap`, `giao_dich_dieu_chinh`, `cau_hinh_lien_he`, `yeu_cau_vietqr`, `cau_hinh_sepay`. Manifest `database/schema.json` là nguồn đầy đủ cho v11. Nâng cấp cộng thêm bằng `bin/upgrade.php`, có backup trước khi chạy.

| # | Bảng | Vai trò | Cột nghiệp vụ |
|---:|---|---|---:|
| 1 | `nhan_vien` | Tài khoản/nhân sự, vai trò, trạng thái, buộc đổi mật khẩu | 9 |
| 2 | `khach_hang` | Hồ sơ khách; số điện thoại chuẩn hóa duy nhất | 5 |
| 3 | `danh_muc_dich_vu` | Nhóm dịch vụ | 3 |
| 4 | `dich_vu` | Dịch vụ, giá, thời lượng, giãn cách, trạng thái, ảnh | 10 |
| 5 | `gio_hoat_dong` | Khung giờ mở cửa theo thứ/ngày cụ thể, JSON | 4 |
| 6 | `ca_lam_viec` | Mẫu ca làm việc | 5 |
| 7 | `lich_lam_viec` | Phân ca thực tế của kỹ thuật viên theo ngày | 7 |
| 8 | `khuyen_mai` | Mã, phần trăm, thời hạn, trạng thái khuyến mãi | 7 |
| 9 | `lich_hen` | Lịch hẹn, nguồn, trạng thái, snapshot thời lượng/giãn cách, mốc thực tế | 21 |
| 10 | `loai_the` | Danh mục gói bán, hình thức, phiên bản, giá, hạn | 8 |
| 11 | `chi_tiet_loai_the` | Quyền lợi dịch vụ/số buổi của gói | 5 |
| 12 | `danh_muc_san_pham` | Nhóm mỹ phẩm | 3 |
| 13 | `san_pham` | Mỹ phẩm, giá, tồn, trạng thái bán, ảnh | 10 |
| 14 | `hoa_don` | Hóa đơn, tổng tiền, khuyến mãi, hóa đơn gốc, trạng thái | 11 |
| 15 | `chi_tiet_hoa_don` | Dòng dịch vụ/sản phẩm/gói, snapshot tên/giá/giảm | 13 |
| 16 | `the_lieu_trinh` | Thẻ đã cấp, snapshot gói, hạn gốc/hiện tại, trạng thái quản trị | 13 |
| 17 | `chi_tiet_the` | Quyền lợi còn lại theo dịch vụ | 6 |
| 18 | `lich_su_dung_the` | Giữ/tiêu/giải phóng lượt gắn lịch hẹn | 9 |
| 19 | `dieu_chinh_the` | Yêu cầu/duyệt gia hạn, hoàn lượt, thu hồi | 12 |
| 20 | `thanh_toan` | Khoản thu, phương thức, idempotency, thời điểm | 8 |
| 21 | `dieu_chinh_hoa_don` | Hoàn toàn bộ hóa đơn, idempotency, thời điểm | 9 |
| 22 | `bien_dong_kho` | Ledger nhập/bán/hoàn/kiểm kê, khóa phát sinh duy nhất | 10 |
| 23 | `nhat_ky_hoat_dong` | Audit hành động, trước/sau, request ID | 8 |
|  | **Tổng** |  | **196** |

Bảng không có metadata framework như `migrations`, `jobs`, `cache`. Session, rate limit, log, backup nằm trên filesystem trong `storage/`.

### 5.3. Kiểu dữ liệu quan trọng

- Tiền: `DECIMAL(15,0)` VND nguyên; PDO trả chuỗi.
- Thời gian nghiệp vụ: `DATETIME(6)`, lưu UTC.
- Ngày làm việc: `DATE`; giờ mẫu/phân ca: `TIME`; khung giờ mở cửa: `JSON`.
- Boolean: `TINYINT(1)` kèm CHECK.
- Snapshot tên/giá quyền lợi nằm trên chứng từ/thẻ để lịch sử không đổi khi danh mục đổi.
- JSON audit và giờ mở cửa phải được parse/encode với `JSON_THROW_ON_ERROR`.
- Khóa ngoại `ON DELETE RESTRICT`; không xóa cứng dữ liệu đang được tham chiếu.
- Nhiều CHECK bảo vệ trạng thái, tiền, thời gian, phiên bản gói, hạn thẻ, phương thức thanh toán và tính bất biến của ledger/audit/payment/refund.

## 6. Transaction, savepoint và retry

### 6.1. Hợp đồng

`Database::transaction(callable $callback, int $attempts = 3)`:

- Transaction ngoài cùng: `beginTransaction`, chạy callback, `commit`.
- Lỗi: rollback rồi chỉ retry khi PDO báo deadlock `1213` hoặc lock wait timeout `1205`, tối đa `attempts`.
- Có jitter ngắn giữa các lần thử.
- Transaction lồng nhau: dùng savepoint `finspa_<depth>`, không tạo transaction mới.
- Lỗi trong lồng: rollback về savepoint, ném lại cho transaction ngoài quyết định.
- Chỉ transaction ngoài cùng retry toàn bộ closure. Vì vậy closure transaction **không được gửi email/SMS/ghi file/upload** hoặc thực hiện side effect ngoài DB.
- Sau khi chờ khóa, service đọc lại trạng thái từ DB thay vì tin object đọc trước đó.

Ví dụ hình thức:

```php
Database::transaction(function () use ($id): void {
    $row = Domain::row('hoa_don', 'ma_hoa_don', $id, true); // FOR UPDATE
    // kiểm tra + ghi + audit trong cùng transaction
}, 3);
```

### 6.2. Thứ tự khóa chuẩn

Các luồng chính dùng thứ tự:

```text
khách hàng
  → lịch làm việc tăng dần
  → the_lieu_trinh tăng dần
  → chi_tiet_the tăng dần
  → hóa đơn
  → sản phẩm tăng dần
  → bản ghi con/thanh toán/ledger
```

Không phải mọi luồng dùng y hệt một dãy, nhưng phải giữ thứ tự tương thích để tránh khóa vòng:

- `BookingService::locked()` khóa khách, đọc lại lịch, khóa các phân ca liên quan theo ID tăng dần, khóa thẻ rồi chi tiết thẻ.
- `CardService::decide()` khóa khách, phân ca, thẻ, chi tiết thẻ — kể cả khi thao tác là thu hồi/hoàn lượt.
- `CheckoutService::pay()` khóa khách → hóa đơn → sản phẩm tăng dần → gói tăng dần → quyền lợi gói tăng dần → dịch vụ tăng dần → khuyến mãi, rồi tính/ghi thanh toán và các bản ghi con.
- `InvoiceVoidService::void()` khóa khách → phân ca tăng dần → thẻ tăng dần → chi tiết thẻ tăng dần → hóa đơn → sản phẩm tăng dần trước khi hoàn kho/hủy.
- Sửa nhân sự đọc lại sau khi chờ khóa để tránh dùng bộ khóa cũ.

### 6.3. Idempotency và chống trùng

- Thanh toán có `idempotency_key` UUID duy nhất. Gửi lại cùng khóa/ý định trả về kết quả thành công mà không tạo thêm payment/thẻ.
- Hủy hóa đơn có idempotency riêng; không tạo hai refund hoặc thu hồi hai lần.
- Kho có `khoa_phat_sinh` duy nhất: `sale:<line>`, `void:<line>`, `manual:<uuid>`.
- Một lịch sử dụng thẻ cho mỗi lịch; hoàn lượt dùng liên kết lần consumed gốc và kiểm tra đã hoàn chưa.
- `ON DUPLICATE KEY` chỉ dùng cho khách hàng theo số điện thoại, không dùng `INSERT IGNORE` để nuốt lỗi FK/CHECK.
- Rate limiter dùng file + `flock`, an toàn giữa nhiều process Apache/CLI; không dùng biến PHP để mô phỏng khóa.

## 7. Quy tắc thời gian

- Database lưu UTC `DATETIME(6)`.
- Nhập/hiển thị giờ Việt Nam `Asia/Ho_Chi_Minh`.
- `Time` kế thừa `DateTimeImmutable`, có `addMonthsNoOverflow()` và `setTestNow()` chỉ cho test/demo CLI hoặc front controller test riêng ngoài public.
- Check-in hợp lệ đến đúng **15 phút** sau giờ hẹn.
- Lịch hẹn online phải trước ít nhất **2 giờ**, tối đa **30 ngày**; mốc đầu lượt đặt theo bước **15 phút**. Lịch con nối tiếp sau đúng 15 phút đệm, không làm tròn thêm.
- Khoảng giữ chỗ `[bắt đầu, kết thúc)` dùng thời lượng dịch vụ + **15 phút** buffer.
- Giờ cuối lượt đặt căn theo `gio_hoat_dong` và phân ca thực tế, không có mốc chặn cố định 20:00 hoặc 21:30. Cài mới mặc định mở 08:00–12:00, 13:00–22:00 và mẫu ca tối 17:00–22:00; cấu hình ngày cụ thể và giờ tùy chỉnh vẫn được ưu tiên. Database cũ có thể cập nhật các mặc định bằng `database/update-evening-hours.sql`, không thay dữ liệu lịch đã phân.
- Hoàn thành sớm vẫn giữ suất đến mốc gốc hoặc 5 phút sau hoàn thành, lấy mốc lớn hơn (`effectiveEnd`).
- Hạn thẻ gốc = thanh toán + **6 tháng theo lịch Việt Nam, không tràn tháng**; tại đúng hạn thẻ đã hết hiệu lực.
- Gia hạn tối đa một lần, trước hạn gốc, còn lượt; hạn mới = hạn gốc + **30 ngày**, không tăng lượt.
- Pending online hết hạn chờ trước giờ hẹn **2 giờ** (hoặc tại giờ hẹn nếu đặt lịch sát mốc 2 giờ trước giờ hẹn).
- Lịch confirmed quá 15 phút chưa check-in có thể bị scheduler đánh `no_show`; endpoint vẫn kiểm tra lại để không phụ thuộc scheduler.

## 8. Tiền và phân bổ giảm giá

- Không dùng float cho tiền.
- `Money::amount()` chỉ nhận số nguyên không âm đến `999999999999999`.
- Nhân/tính tổng dùng BCMath với scale 0.
- Giảm giá theo % được làm tròn half-up ở cấp tổng; phần giảm phân bổ theo **largest remainder**:
  - Tỷ lệ theo từng dòng.
  - Dòng dư lớn hơn nhận thêm 1.
  - Hòa ưu tiên mã dòng nhỏ.
- Server luôn tính lại từ dòng hàng; không tin số tiền client.
- Giá/khuyến mãi đổi sau khi lập nháp: lúc thanh toán phải khớp snapshot hoặc yêu cầu cập nhật nháp.
- Tổng 0 chỉ dùng `khong_thu`; tổng dương chỉ dùng `tien_mat`/`chuyen_khoan`.
- Hóa đơn đã thanh toán không sửa trực tiếp; chỉ hủy toàn bộ nếu đủ điều kiện.

## 9. Lịch hẹn và phân ca

### 9.1. Tạo lịch

- Số điện thoại được bỏ khoảng trắng/dấu chấm/ngoặc/gạch, đổi `+84` thành `0`, phải đúng 10 chữ số.
- Khách được tạo/khóa bằng số điện thoại để hai request đồng thời không tạo hai hồ sơ.
- Tạo lịch chạy trong transaction:
  - Dịch vụ đang hoạt động với lịch mới.
  - Mốc đầu lượt đặt hoặc giờ đổi lịch theo bước 15 phút; lịch con giữ giờ nối tiếp do server tính.
  - Online trước ít nhất 2 giờ; tại quầy không cần 2 giờ nhưng vẫn trong 30 ngày.
  - Giờ hoạt động phải chứa trọn khoảng thời lượng + 15 phút.
  - Phải có ít nhất một phân ca khả dụng.
  - Online tối đa 3 pending/khách và 10 lịch online/ngày/khách; rate limit IP bổ sung.
- Lịch online: `pending`, không gán phân ca, không giữ thẻ, `cho_xac_nhan_den = bat_dau_at - 2h` (hoặc `bat_dau_at` nếu đặt đúng mốc 2h trước giờ hẹn).
- Lịch tại quầy: có thể xác nhận ngay nếu truyền phân ca; lịch chưa xác nhận vẫn pending.

### 9.2. Khả dụng

`AvailabilityService::available()` kiểm tra:

1. Phân ca `working`.
2. Nhân viên là kỹ thuật viên đang hoạt động.
3. Với lịch mới: dịch vụ và nhóm dịch vụ đang hoạt động.
4. Khoảng nằm trong phân ca và trong khung mở cửa.
6. Mọi phân ca cùng ngày của kỹ thuật viên, không chỉ phân ca đang chọn.
7. Bỏ qua pending/no_show/cancel chưa từng bắt đầu; chặn confirmed/in_progress/completed và block lịch in_progress đã quá mốc giữ chỗ.
8. So khoảng `[start, end)` với `effectiveEnd()` của lịch khác.

`customerAvailable()` chặn khách trùng giờ trên mọi kỹ thuật viên và kiểm tra giãn cách theo dịch vụ khi dùng thẻ.

`slots()` duyệt 96 mốc 15 phút/ngày, từ now+2h đến now+30 ngày, tính end = thời lượng + 15, trả các giờ có ít nhất một phân ca khả dụng.

### 9.3. Xác nhận và chuyển trạng thái

- Khóa khách → đọc lại lịch → khóa phân ca cũ/mới → khóa thẻ/chi tiết liên quan.
- Online pending hoặc đổi phân ca: chỉ `quan_ly`/`ke_toan` được xác nhận; lễ tân xử lý lịch tại quầy.
- Pending hết hạn chờ không được xác nhận lại.
- Dùng thẻ: `CardService::hold` kiểm tra chủ thẻ, dịch vụ, hiệu lực tại now và giờ hẹn, số lượt khả dụng trừ held.
- Không dùng thẻ: giải phóng lượt held cũ nếu có; lịch chuyển `cach_thanh_toan=tien`.
- Check-in: chỉ confirmed, đến đúng 15 phút; đã check-in thì idempotent.
- Bắt đầu: phải check-in, đúng/qua giờ hẹn, đủ thời gian thực tế, không chồng lịch; thẻ phải còn hiệu lực tại thời điểm bắt đầu.
- Hoàn thành: chỉ in_progress; dùng thẻ thì consume đúng một lần; ghi `hoan_thanh_at`.
- Hủy/không đến: bắt buộc lý do; release lượt held. Chỉ quản lý được dừng lịch đang phục vụ. No-show chỉ sau >15 phút và chưa check-in.
- Các action idempotent quan trọng trả lại thành công nếu trạng thái đích đã đạt, tránh trừ/hoàn hai lần.

## 10. Thẻ liệu trình

### 10.1. Vòng đời

```text
Thanh toán hóa đơn mua gói
  → cấp the_lieu_trinh + chi_tiet_the (snapshot, hạn = now + 6 tháng)
  → confirmed lịch dùng thẻ: held
  → hoàn thành: consumed, giảm so_luot_con_lai
  → cancel/no_show: released
  → gia hạn/hoàn lượt/thu hồi: dieu_chinh_the chờ duyệt
```

- Lượt khả dụng = `so_luot_con_lai - số held` theo từng chi tiết.
- Chỉ `completed` mới tiêu lượt; cancel/no_show giải phóng; gửi lại không trừ hai lần.
- Thẻ hợp lệ khi `trang_thai_quan_tri=active` và `thanh_toan_at <= thời điểm < het_han_at`.
- Snapshot gói/tên dịch vụ/giá không đổi khi danh mục đổi.
- Gói đã bán bất biến các trường nhận diện/thành phần; muốn đổi thành phần phải tạo phiên bản mới.
- Hủy hóa đơn bán thẻ không được nếu thẻ đã từng tiêu lượt, kể cả đã hoàn lượt. Dùng cả `tru_at` và audit làm bằng chứng.
- Thu hồi chỉ giải phóng/hủy lịch confirmed đang thực sự giữ thẻ; lịch in_progress đang dùng thẻ bị chặn 409; lịch đã chuyển trả tiền được giữ.

### 10.2. Yêu cầu điều chỉnh

- Gia hạn: một lần, trước hạn gốc, còn lượt, chưa thu hồi; yêu cầu phải được tạo trước hạn gốc.
- Hoàn lượt: chỉ với lần đã consumed và lịch completed, chưa có chứng từ thu tiền; trả lượt và hủy lịch theo quy trình.
- Thu hồi: chỉ quản lý.
- Mỗi loại chỉ có một yêu cầu pending/thẻ; duyệt lặp lại không cộng thêm.
- Duyệt gia hạn tính từ `het_han_ban_dau_at + 30 days`, không từ hạn hiện tại.

## 11. Hóa đơn, kho, báo cáo

### 11.1. Hóa đơn và thanh toán

- Chỉ thu dịch vụ đã completed, trả tiền, của đúng khách, chưa có dòng hóa đơn draft/paid, chưa từng tiêu thẻ.
- Mỹ phẩm yêu cầu khách đã hoàn thành ít nhất một dịch vụ.
- Gói phải đang bán, đúng hình thức chuyên biệt/combo, mọi thành phần đang hoạt động.
- Thanh toán khóa sản phẩm/gói/quyền lợi/dịch vụ theo thứ tự xác định, kiểm tra lại giá/tên/trạng thái rồi mới ghi.
- Trong cùng transaction: payment → xuất kho từng sản phẩm → cấp thẻ/chi tiết → cập nhật paid → audit. Lỗi bất kỳ bước nào rollback toàn bộ.
- Idempotency key ngăn request lặp tạo nhiều payment/thẻ.
- Hủy hóa đơn đã paid: quản lý, hoàn đúng toàn bộ, thu hồi thẻ đủ điều kiện, hoàn kho một lần, ghi refund, đổi cancelled. Không hoàn từng phần.

### 11.2. Kho

- Tồn chỉ thay đổi qua `bien_dong_kho`, không UPDATE trực tiếp `san_pham.ton_kho` tùy tiện.
- `InventoryService::record()` kiểm tra delta khác 0, tồn sau nằm trong giới hạn, khóa phát sinh chưa tồn tại; ghi ledger rồi cập nhật tồn.
- Nhập/kiểm kê: quản lý, lý do bắt buộc, khóa sản phẩm.
- Bán: delta âm, khóa `sale:<line>`.
- Hủy hóa đơn có sản phẩm: phải nhận lại hàng, hoàn kho khóa `void:<line>`.
- CHECK đảm bảo `so_luong_truoc + thay_doi = so_luong_sau`.

### 11.3. Báo cáo và audit

- Thực thu = khoản thu theo ngày thu − khoản hoàn theo ngày hoàn, không xóa thu khỏi kỳ cũ.
- Phân loại dịch vụ/mỹ phẩm/mua thẻ theo tiền thuần từng dòng trong kỳ.
- Báo cáo khoảng tối đa 2 năm; phải kiểm tra ngày.
- Audit ghi actor, hành động, đối tượng, trước/sau, request ID; loại bỏ các khóa mật khẩu/token/secret trước khi JSON hóa.
- Một số bảng ledger/thanh toán/hoàn/audit có CHECK `updated_at = created_at` để bảo đảm bất biến.

## 12. Xác thực, phân quyền và bảo vệ HTTP

### 12.1. Phiên và mật khẩu

- Session name `FINSPA_PHPTHUAN`, lưu `storage/sessions` (test: `storage/test-sessions`).
- Cookie `HttpOnly`, `SameSite=Lax`, `path=/`; `Secure` theo `session_secure`.
- Strict mode, chỉ dùng cookie; idle timeout 30 phút.
- Regenerate session ID sau đăng nhập/đổi mật khẩu; logout xóa dữ liệu phiên và tạo CSRF mới.
- `password_hash`/`password_verify` bcrypt; mật khẩu mới tối thiểu 10 ký tự, tối đa 72 byte, không chứa NUL.
- Mỗi phiên giữ `password_stamp`; đổi mật khẩu làm phiên cũ mất hiệu lực.
- Tài khoản inactive bị đăng xuất; tài khoản buộc đổi mật khẩu bị chặn khỏi vận hành.
- Đăng nhập sai trả lỗi chung và có thể thử lại ngay; các giới hạn của đặt lịch và tra cứu vẫn dùng `flock`.

### 12.2. CSRF, validation, upload

- Mọi POST cần CSRF token trong `_token` hoặc header `X-CSRF-Token`, kể cả login.
- Validator backend kiểm tra required/string/integer/boolean/min/max/email/in/regex/uuid/date/exists/password_size/confirmed/different.
- `exists` dùng identifier allowlist.
- Upload: tối đa 5 MB; extension `jpg/jpeg/png/webp`; MIME thật phải khớp; `getimagesize`; tên ngẫu nhiên; lưu `public/storage/catalog`; `.htaccess` chặn PHP/CGI/executable.
- Response JSON giữ cấu trúc `data/message/errors`; form lỗi giữ input cũ trừ mật khẩu.

### 12.3. Phân quyền hai lớp

1. **Theo chức năng**: `OperationsPolicy`/`RoleMatrix` quyết định vai trò được mở màn hình/thao tác.
2. **Theo bản ghi**: controller/service lọc dữ liệu và kiểm tra chủ thể. Kỹ thuật viên chỉ xem khách/lịch/card thuộc phân ca của mình; chỉ bắt đầu/hoàn thành lịch được phân công.

Không ẩn menu/nút thay cho kiểm tra backend. Không trả dữ liệu vượt quyền qua JSON.

Tóm tắt:
- `quan_ly`: toàn bộ nghiệp vụ, thu hồi/duyệt, hủy hóa đơn, kho, audit, catalog write, nhân sự.
- `ke_toan`: xác nhận online, lịch, hóa đơn/tiền, báo cáo, thẻ; không quản lý nhân sự/catalog write.
- `le_tan`: giữ hồ sơ nhân sự và lịch sử; không có quyền đăng nhập hoặc truy cập web.
- `ky_thuat`: xem lịch/khách/thẻ trong phạm vi được phân công; bắt đầu/hoàn thành lịch của mình; không thu tiền/sửa giá.

## 13. Kiểm thử và bằng chứng

Kết quả kiểm chứng bổ sung: 83 tests/1.259 assertions, 21 nhóm race MySQL, HTTP Apache và UI 375/768/1440 đã chạy đạt. Wamp64 vẫn chưa được nghiệm thu. Xem [verification.md](verification.md).

```text
tests/run.php
tests/Concurrency/run.php
```

Đặc điểm test:

- Test DB bắt buộc tên `finspa_phpthuan_test`; TestCase từ chối reset ngoài DB test.
- Truncate các bảng schema v2 theo manifest, tắt FK tạm thời rồi bật lại.
- HTTP test đi qua router/middleware/session/CSRF/validation/policy, không chỉ gọi service.
- Concurrency dùng tiến trình PHP con, kết nối MySQL độc lập, barrier và quan sát khóa bằng `SHOW FULL PROCESSLIST`; không thay bằng gọi tuần tự/SQLite.
- Suite khóa bằng `storage/test-suite.lock`; không chạy song song trên cùng test DB.
- Các hành vi TC01–TC32 và regression quan trọng gồm lịch, thẻ, tiền, kho, quyền, upload, thời gian, cạnh tranh nhân sự/thu hồi.

Kết quả kiểm chứng bổ sung: 83 tests/1.259 assertions, 21 nhóm race MySQL, HTTP Apache và UI 375/768/1440 đã chạy đạt. Wamp64 vẫn chưa được nghiệm thu. Xem [verification.md](verification.md).

## 14. Giới hạn và việc còn lại

- Cài/chọn Wamp64 PHP 8.4.x + MySQL 8.4.x và nghiệm thu HTTP thực tế.
- Chạy lại check/test/HTTP/concurrency trên bộ Wamp64 của máy nhận; bộ bổ sung đã đạt.
- UI/asset/console đã kiểm tra trên bộ bổ sung; kiểm tra lại sau khi chọn cấu hình Wamp64.
- Route/action/role/nền đã ánh xạ trong migration-parity.md; giữ ma trận khi bảo trì.
- Backup/restore/import đã được kiểm tra trên dữ liệu riêng. Đối chiếu cấu hình Wamp và task mỗi phút trên máy nhận.
- Không dùng tài liệu kiến trúc này thay cho danh sách parity/verification của Codex.

Các nguyên tắc khi sửa code:

1. Không đổi URL/field/payload/route name tùy tiện.
2. Không thay PDO bằng ORM/query builder.
3. Không nới CHECK, bỏ transaction/lock/idempotency hoặc hạ phiên bản DB.
4. Không dùng float cho tiền, không lưu giờ địa phương thay UTC.
5. Không commit `config/local.php`, seed password, backup, log, session.
6. Thay đổi nghiệp vụ phải có test hành vi và kiểm chứng trên MySQL 8.4.
