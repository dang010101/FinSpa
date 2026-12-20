# Hướng dẫn đọc mã nguồn FinSpa PHP thuần

Tài liệu dành cho người đã học PHP cơ bản, muốn hiểu một request đi qua những file nào và vì sao nghiệp vụ spa được viết như hiện tại. Đọc kèm [kiến trúc](architecture.md) và [README](../README.md).

## 1. Trạng thái tài liệu

- Mã đích dùng PHP 8.4 + PDO MySQL 8.4, không Laravel/ORM/Blade.
- Tài liệu mô tả mã hiện có tại thời điểm 24/10/2026.
- Wamp64 chưa cài trên máy soạn tài liệu; chỉ có bộ công cụ bổ sung PHP 8.4.27/MySQL 8.4.13/Apache 2.4.58.
Kết quả kiểm chứng bổ sung: 83 tests/1.259 assertions, 21 nhóm race MySQL, HTTP Apache và UI 375/768/1440 đã chạy đạt. Wamp64 vẫn chưa được nghiệm thu. Xem [verification.md](verification.md).
- Không sửa nguồn `D:\Projects1\Luan_Van_STU`, không chép `.env`/vendor/runtime.

## 2. Lộ trình đọc trong khoảng 2–3 giờ

| Thứ tự | File/thư mục | Câu hỏi cần trả lời |
|---:|---|---|
| 1 | `bootstrap.php` | Ứng dụng định nghĩa đường dẫn, timezone, autoload và helper thế nào? |
| 2 | `public/index.php` | Request vào từ đâu, lỗi được xử lý ra sao? |
| 3 | `public/.htaccess` | Vì sao mọi URL đều về front controller? |
| 4 | `config/routes.php` | Có những URL nào và route bảo vệ gì? |
| 5 | `app/Support/Router.php` | Pattern route, CSRF, đăng nhập, forced password hoạt động thế nào? |
| 6 | `app/Support/Request.php`, `Response.php` | Input/output được chuẩn hóa ra sao? |
| 7 | `app/Controllers/PublicController.php` | Trang công khai/đặt lịch lấy dữ liệu gì? |
| 8 | `app/Controllers/OperationsController.php` | Vận hành kiểm tra quyền và gọi service gì? |
| 9 | `app/Policies/OperationsPolicy.php`, `app/Support/RoleMatrix.php` | Vai trò nào được làm gì? |
| 10 | `app/Services/Spa/Domain.php` | Các helper nghiệp vụ chung: row, insert, update, audit, phone |
| 11 | `app/Support/Database.php` | PDO, giao dịch, savepoint, retry, allowlist |
| 12 | `app/Services/Spa/BookingService.php` | Lịch được tạo/xác nhận/chuyển trạng thái thế nào? |
| 13 | `app/Services/Spa/AvailabilityService.php` | Vì sao một giờ trống không? |
| 14 | `app/Services/Spa/CardService.php` | Thẻ được giữ/tiêu/hoàn/gia hạn/thu hồi ra sao? |
| 15 | `app/Services/Spa/CheckoutService.php` | Tiền, khuyến mãi, thanh toán, kho, cấp thẻ |
| 16 | `app/Services/Spa/InvoiceVoidService.php` | Hủy hóa đơn và hoàn tiền |
| 17 | `app/Services/Spa/InventoryService.php`, `ReportService.php` | Ledger kho và báo cáo |
| 18 | `app/Support/Time.php`, `app/Services/Spa/Money.php` | Các phép thời gian/tiền không dùng float |
| 19 | `views/` | Dữ liệu được hiển thị/escape thế nào? |
| 20 | `tests/` | Hành vi nào được kiểm thử và vì sao dùng process riêng? |

## 3. Một request đi qua những đâu?

Ví dụ mở chi tiết lịch hẹn `GET /admin/lich-hen/12`:

```text
Apache (DocumentRoot public)
  → public/.htaccess: file không tồn tại → index.php
  → public/index.php
  → bootstrap.php: autoload App\
  → Auth::start(): session, user, CSRF
  → Router::dispatch()
      - khớp route 'ops.booking'
      - method GET nên không cần CSRF
      - protection=true:
          chưa đăng nhập → /dang-nhap
          bắt buộc đổi mật khẩu → /doi-mat-khau
          ngược lại Auth::requireUser(false)
  → OperationsController::booking($request, 12)
      - OperationsPolicy::allows(...,'booking.read')
      - nếu là ky_thuat: kiểm tra lịch thuộc phân ca của mình
      - Domain::row('lich_hen', 'ma_lich_hen', 12)
      - query khách/dịch vụ/phân ca/quyền lợi/sử dụng thẻ
      - Response::view('operations.booking', data)
  → views/operations/booking.php
      - dùng e(), csrf_field(), route(), partial(...)
      - layout admin
  → Response::send(): header + HTML
```

Ví dụ POST `POST /admin/hoa-don/5/thanh-toan`:

```text
Router: POST bắt buộc Auth::csrf()
  → OperationsController::invoicePay()
      → policy 'money'
      → Request->validate() cho phương thức/idempotency/xác nhận
      → CheckoutService::pay()
          → Database::transaction(...,3)
              → khóa khách, hàng hóa, gói, quyền lợi, dịch vụ, khuyến mãi
              → kiểm tra lại snapshot/giá/trạng thái
              → tính lại tiền
              → insert thanh_toan
              → xuất kho ledger + cấp thẻ nếu có
              → invoice paid + audit
          → commit (hoặc rollback toàn bộ)
  → redirect/JSON
```

Mẹo đọc: bắt đầu từ URL trong `config/routes.php`, tìm tên route, rồi mở controller action. Sau đó đi xuống service và quay lại view.

## 4. Bootstrap, autoload và helper

`bootstrap.php`:

```php
define('BASE_PATH', __DIR__);
date_default_timezone_set('UTC');
spl_autoload_register(...); // App\Xxx → app/Xxx.php
require __DIR__.'/app/Support/helpers.php';
```

- Class `App\Services\Spa\BookingService` tương ứng `app/Services/Spa/BookingService.php`.
- Không có Composer autoload trong runtime.
- `BASE_PATH` dùng cho config, view, storage, schema, file upload.

Helper trong `app/Support/helpers.php`:
- `e()` escape HTML.
- `csrf_field()`, `csrf_token()`.
- `route()` dựng URL từ tên route.
- `old()`, `session()` cho dữ liệu form/flash.
- `frontend_assets()` đọc `public/build/manifest.json`.
- `request_id()` và `uuid()` sinh UUID v4.
- `view_list()`, `partial()`, `component()`.

Helper là hàm toàn cục để template dễ đọc. Không nên lạm dụng helper cho nghiệp vụ nặng; nghiệp vụ nằm trong service.

## 5. Database: đọc class nhỏ nhưng quan trọng

```php
Database::pdo()
Database::all($sql, $params)     // array object
Database::one($sql, $params)     // ?object
Database::scalar($sql, $params)  // mixed
Database::execute($sql, $params) // rowCount
Database::insert($table, $data)  // auto ID
Database::update($table, $pk, $id, $data)
Database::identifier($table, $column)
Database::transaction($callback, $attempts = 3)
```

### 5.1. Vì sao không dùng ORM?

- SQL hiển thị rõ khóa, `FOR UPDATE`, thứ tự khóa và điều kiện nghiệp vụ.
- Không có “magic” lazy loading/global scope làm khó hiểu.
- Người học đọc được đúng câu SQL đang chạy.
- Tên bảng/cột động vẫn an toàn nhờ `schema.json`.

### 5.2. Prepared statement và allowlist

```php
DB::all('SELECT * FROM lich_hen WHERE ma_khach_hang = ?', [$customerId]);
DB::all('SELECT * FROM '.DB::identifier($table)
    .' ORDER BY '.DB::identifier($table, $pk).' DESC');
```

- Giá trị → `?` và bind.
- Tên bảng/cột → allowlist, không lấy nguyên từ `$_GET`.
- Sort/filter động phải map qua danh sách cố định, không nội suy trực tiếp.

### 5.3. Giao dịch lồng nhau

Giả tưởng:

```php
DB::transaction(function () {
    // transaction ngoài
    DB::transaction(function () {
        // savepoint finspa_1
    });
});
```

- Ngoài cùng: BEGIN/COMMIT/ROLLBACK.
- Bên trong: SAVEPOINT/RELEASE/ROLLBACK TO.
- Deadlock/lock wait chỉ được retry ở ngoài cùng; không retry một phần đã side effect.
- Không gọi API ngoài/upload/email trong closure transaction.

### 5.4. Kiểu dữ liệu PDO

- `DECIMAL` đọc về **chuỗi**; dùng BCMath.
- ID/count phải ép `(int)` khi so sánh.
- Boolean MySQL thường về `0/1`; so sánh có chủ đích, không dựa vào truthy mơ hồ.
- `DATETIME(6)` đọc dạng chuỗi; `Time::parse(..., 'UTC')`.
- Không dùng `==` cho tiền/trạng thái quan trọng nếu chưa chuẩn hóa kiểu.

## 6. Domain và service

`App\Services\Spa\Domain` gom các thao tác nhỏ:

```php
Domain::now();                 // Time UTC
Domain::local('2026-10-24 09:00');
Domain::stamp($time);          // chuỗi UTC DATETIME(6)
Domain::require($ok, $message, 409);
Domain::role($actor, ['quan_ly']);
Domain::row($table, $pk, $id, $lock);
Domain::insert($table, $data); // thêm created_at/updated_at
Domain::update($table, $pk, $id, $data);
Domain::audit($actor, $action, $table, $id, $before, $after);
Domain::phone($raw);
Domain::customer($name, $phone, $email);
```

- `Domain::require()` ném `HttpException`, không trả false.
- `Domain::row(..., true)` thêm `FOR UPDATE`.
- `Domain::audit()` loại bỏ password/token/secret trước khi JSON.
- `Domain::customer()` dùng `ON DUPLICATE KEY` theo số điện thoại, rồi `SELECT ... FOR UPDATE`.

Service nhận dependency qua constructor, không dùng container DI. `App\Controllers\Services` ghép dependency:

```php
Services::booking();      // BookingService + AvailabilityService + CardService
Services::checkout();     // CheckoutService + InventoryService
Services::voidInvoice();  // InvoiceVoidService + CardService + InventoryService
```

## 7. Đọc nghiệp vụ lịch hẹn

### 7.1. `BookingService::create()`

Trình tự dễ đọc:

1. Nếu có actor, kiểm tra role tiếp nhận.
2. Mở transaction.
3. Chuẩn hóa/tạo khóa khách.
4. Đọc dịch vụ; kiểm tra active, mốc đầu theo bước 15 phút. Lịch con trong nhóm nối tiếp sau đúng 15 phút đệm, không làm tròn thêm.
5. Kiểm tra now+2h/30 ngày (online) hoặc 30 ngày (quầy).
6. Tính end = thời lượng + 15 phút.
7. Kiểm tra giờ mở cửa và ít nhất một phân ca khả dụng.
8. Giới hạn pending/ngày cho online.
9. Tìm khuyến mãi đề xuất nếu có.
10. Insert lịch pending; với lịch quầy có thể confirm ngay.
11. Audit.

Chỗ khó: lịch online **không** giữ KTV hoặc thẻ. Phân ca chỉ được gán lúc xác nhận.

### 7.2. Vì sao availability phải xét mọi phân ca?

Một KTV có thể có nhiều phân ca trong ngày. Nếu chỉ xét phân ca đang chọn, lịch có thể chồng lên lịch của phân ca khác. `available()` lấy tất cả `lich_lam_viec` của KTV trong ngày và kiểm tra lịch liên quan.

`effectiveEnd()` xử lý hoàn thành sớm: giữ chỗ đến mốc ban đầu hoặc +5 phút sau hoàn thành, lấy mốc lớn hơn. Nhờ vậy lịch sau không bị chen vào suất đã cam kết.

### 7.3. Vì sao khách được khóa trước?

Hai request đồng thời cùng số điện thoại có thể tạo hai hồ sơ nếu chỉ `SELECT` rồi `INSERT`. `ON DUPLICATE KEY` + `SELECT ... FOR UPDATE` + unique phone giúp một hồ sơ duy nhất. Sau khi chờ khóa, code đọc lại lịch/phân ca/thẻ để tránh quyết định trên dữ liệu cũ.

### 7.4. Vì sao thứ tự khóa quan trọng?

Hai transaction khóa cùng bộ dòng theo thứ tự ngược nhau sẽ deadlock. Code sắp xếp ID và khóa theo thứ tự cố định. Luồng sửa nhân sự khóa bảng nhân sự rồi kiểm tra lịch liên quan; luồng lịch/thu hồi khóa khách rồi phân ca/thẻ. Không thêm khóa nhân viên sau phân ca vì sẽ tạo thứ tự ngược.

Khi sửa service, phải kiểm tra lại:
- Có khóa thêm bảng mới không?
- Có luồng khác khóa ngược không?
- Có đọc lại sau khi chờ không?
- Có retry nhầm transaction lồng không?
- Test concurrency có còn mô phỏng đúng hai thứ tự khóa không?

## 8. Đọc nghiệp vụ thẻ

### 8.1. Giữ lượt

`CardService::hold()`:

1. Khóa thẻ trước, chi tiết sau.
2. Kiểm tra chủ thẻ/dịch vụ.
3. Kiểm tra hiệu lực tại **now** và **giờ hẹn**.
4. Đếm số held khác lịch hiện tại.
5. Yêu cầu `so_luot_con_lai > held` (không âm).
6. Không cho thay một lần đã consumed.
7. Insert/update lịch sử sử dụng thẻ sang `held`.
8. Audit.

### 8.2. Tiêu lượt

Chỉ khi lịch completed:

- Có usage held.
- Còn lượt.
- Lịch chưa có dòng hóa đơn draft/paid.
- Trừ 1 lượt.
- Chuyển usage `consumed` và ghi `tru_at`.

Thao tác lặp lại không trừ lần hai.

### 8.3. Gia hạn

- Chỉ một pending cùng loại.
- Thẻ active, chưa gia hạn, còn lượt, trước hạn gốc.
- Duyệt yêu cầu phải được tạo trước hạn gốc.
- Hạn mới = `het_han_ban_dau_at + 30 ngày`, không phải hạn hiện tại +30.
- Duyệt lặp không cộng.

### 8.4. Thu hồi và hủy hóa đơn

Bài học khó:
- Thẻ đã từng tiêu lượt vẫn không đủ điều kiện hủy giao dịch bán, dù sau đó hoàn lượt.
- Dùng `trang_thai=consumed` **hoặc** `tru_at IS NOT NULL` **hoặc** audit `card.consume` để phát hiện.
- Thu hồi chỉ tác động lịch confirmed thực sự đang giữ thẻ; lịch in_progress đang dùng thẻ phải chặn và rollback.
- Lịch đã chuyển trả tiền giữ nguyên.

## 9. Đọc nghiệp vụ tiền

### 9.1. Không dùng float

Sai:

```php
$total = $price * 1.0; // không dùng cho tiền
```

Đúng:

```php
$amount = Money::amount($dbDecimalString);
$line   = Money::multiply($price, $quantity);
$sum    = Money::sum($values);
```

### 9.2. Phân bổ giảm giá

`Money::allocate($lines, $percent)`:

1. Tổng tiền hàng.
2. Giảm = half-up tổng × %.
3. Chia nguyên theo tỷ lệ từng dòng.
4. Tính dư.
5. Sắp dư giảm dần, hòa theo line ID tăng.
6. Cấp 1 đồng cho các dòng dư lớn nhất đến khi hết chênh lệch.

Tại sao không chia mỗi dòng rồi cộng? Vì có thể lệch tổng do làm tròn. Tổng và từng dòng phải khớp constraint DB.

### 9.3. Snapshot

- Dòng hóa đơn lưu `ten_snapshot`, `don_gia`, `tien_hang`, `tien_giam`, `thanh_tien`.
- Lúc thanh toán, service kiểm tra lại giá/tên/trạng thái hiện tại. Nếu danh mục đổi, yêu cầu cập nhật nháp thay vì lặng lẽ dùng giá mới.
- Thẻ lưu snapshot gói/quyền lợi. Sửa danh mục sau khi bán không thay đổi thẻ đã cấp.

## 10. Auth, phiên, CSRF và quyền

### 10.1. Đăng nhập

- Tên đăng nhập trim/lowercase.
- So sánh bcrypt bằng `password_verify`.
- Rate limiter 5 lần/60 giây.
- Session regenerate; lưu `user_id`, `password_stamp`, `last_active`.
- Nếu inactive/đổi hash/quá 30 phút → logout.

### 10.2. Phân quyền

Có hai câu hỏi khác nhau:

1. **Vai trò có được mở chức năng?** → `OperationsPolicy`, `RoleMatrix`.
2. **Người này có được xem/thao tác bản ghi cụ thể?** → scope SQL/`Domain::require`.

Ví dụ kỹ thuật viên:
- Có `booking.read` nhưng query chỉ lấy lịch của phân ca mình.
- Có `customer.read` nhưng controller kiểm tra khách có lịch thuộc mình.
- Chỉ bắt đầu/hoàn thành lịch được phân công.

Khi thêm route, không chỉ thêm menu; phải thêm policy + kiểm tra bản ghi + test.

### 10.3. CSRF

- Mọi POST đều đi qua `Auth::csrf()`.
- Form dùng `csrf_field()`.
- JS có thể gửi `X-CSRF-Token` lấy từ meta.
- Không đổi thao tác thay đổi trạng thái sang GET.

### 10.4. Upload

- Kiểm tra lỗi upload, kích thước 5 MB.
- Extension và MIME phải khớp; `getimagesize`.
- Tên file ngẫu nhiên; lưu ngoài source.
- `.htaccess` chặn script trong `public/storage`.
- Nếu DB lỗi sau khi lưu file, controller xóa file vừa tạo.

## 11. View và tài sản

View không truy vấn DB nặng; controller/service chuẩn bị dữ liệu.

```php
<?= e($customer->ho_ten) ?>
<form method="POST">
    <?= csrf_field() ?>
</form>
<a href="<?= e(route('ops.booking', ['id' => $a->ma_lich_hen])) ?>">...</a>
```

- Dùng `e()` cho mọi dữ liệu động.
- `json_html()` khi nhúng JSON vào HTML.
- `partial()`/`component()` cho layout/component.
- `frontend_assets()` đọc manifest; asset paths bắt đầu `/build/...`.
- Ảnh dịch vụ/mỹ phẩm có fallback; upload ưu tiên ảnh đã lưu.

Không sửa trực tiếp file build nếu có nguồn SCSS/JS. Bản bàn giao dùng CSS/JS đã build; Node không bắt buộc để chạy.

## 12. CLI và cách đọc entry point

Các file `bin/*.php` đều:

1. `require bootstrap.php`.
2. Chặn chạy qua web (`PHP_SAPI !== 'cli'`).
3. Gọi guard database.
4. Làm một việc rõ ràng.
5. In lỗi ra STDERR và `exit(1)`.

Ví dụ đọc `bin/install.php`:
- Đặt `FINSPA_TESTING` nếu có `--test`.
- Kiểm tra PHP 8.4.
- `Database::settings()` → allowlist app/test.
- Đếm bảng; phải 0.
- Đọc schema, bỏ comment, split `;`, execute.
- Không seed; seed là lệnh riêng.

Đọc `bin/seed.php`:
- Tạo mật khẩu file nếu chưa có.
- `SeedService` khóa bằng `GET_LOCK`.
- Transaction; insert theo mã/tên; không nhân đôi.
- Không in mật khẩu.

Đọc backup/restore:
- `Maintenance::runClient()` tạo file defaults tạm, không đưa mật khẩu vào argv.
- `limitedAccount()` từ chối root/quyền ngoài database.
- Restore kiểm tra checksum, đúng DB phục hồi trống, schema fingerprint.

Kết quả kiểm chứng bổ sung: 83 tests/1.259 assertions, 21 nhóm race MySQL, HTTP Apache và UI 375/768/1440 đã chạy đạt. Wamp64 vẫn chưa được nghiệm thu. Xem [verification.md](verification.md).

## 13. Tests: đọc hành vi, không chỉ đọc tên

- `tests/Feature/BusinessRulesTest.php` chứa TC01–TC32 và regression.
- `tests/run.php` chạy các method `test_`.
- `tests/TestCase.php` từ chối DB ngoài `finspa_phpthuan_test`, truncate các bảng schema v2, gửi HTTP thật qua harness 8087.
- `tests/Concurrency/run.php` mở process con, barrier, quan sát lock; không gọi tuần tự.
- Fixture dùng `Time::setTestNow()`; không đổi đồng hồ Windows.
- `TestStorage`/`UploadedFile` hỗ trợ test file.
- Suite lock ngăn hai lần chạy cùng lúc.

Khi đọc kết quả test, phân biệt:
- Lỗi môi trường (thiếu MySQL/Wamp/extension).
- Lỗi test cũ do fixture.
- Lỗi thật do thay đổi.

Không xóa assertion hoặc nới điều kiện để test qua.

## 14. Thêm hoặc sửa một chức năng

Checklist:

1. Xác định route/method/field hiện có; không tự đổi URL nếu không có yêu cầu.
2. Viết hành vi mong đợi và edge case trước.
3. Kiểm tra schema: có cần bảng/cột/index/CHECK mới? Nếu có, thiết kế migration và review trước.
4. Cập nhật service với SQL rõ ràng.
5. Xác định transaction boundary và thứ tự khóa.
6. Xác định role + scope bản ghi.
7. Thêm validation backend và giữ dữ liệu form.
8. Cập nhật view/JSON/redirect.
9. Thêm audit nếu thay đổi dữ liệu quan trọng.
10. Thêm test hành vi, HTTP, concurrency nếu có lock/idempotency.
11. Chạy check/test trên MySQL 8.4 và cập nhật tài liệu liên quan.
12. Không commit secret/backup/runtime.

### Ví dụ thêm cột mới

Không được chỉ sửa SQL rải rác. Cần:
- Migration/schema v2 có kiểm soát.
- `database/schema.json` cập nhật.
- Allowlist identifier vẫn đúng.
- Seed/backfill nếu cần.
- Test parity/constraint.
- Tài liệu kiến trúc/verification.
Thay đổi schema cần được review; không tự sửa database đang dùng.

## 15. Gỡ lỗi có hệ thống

1. Xác định URL/route, user/vai trò, dữ liệu đầu vào, thời điểm.
2. Kiểm tra HTTP status: 403 quyền, 404 route/data, 409 trạng thái/khóa, 419 CSRF, 422 validation, 429 rate limit, 500 runtime.
3. Kiểm tra `storage/logs/app.log` với request ID (nếu lỗi 500).
4. Kiểm tra Apache/PHP error log; đúng PHP 8.4 và extension.
5. Kiểm tra DB bằng SELECT chỉ đọc trên database test trước; không sửa dữ liệu thật.
6. Nếu lỗi lịch: kiểm tra shifts, opening, capacity, overlapping, pending expiry.
7. Nếu lỗi tiền: kiểm tra snapshot dòng, promotion, tổng, idempotency.
8. Nếu lỗi thẻ: kiểm tra `the_lieu_trinh`/`chi_tiet_the`/`lich_su_dung_the`/`dieu_chinh_the`.
9. Nếu lỗi kho: đối chiếu ledger với tồn; không UPDATE tồn trực tiếp.
10. Viết test tái hiện tối thiểu trước khi sửa.

### Không nên làm

- Sửa `config/local.php` của người khác.
- Đưa mật khẩu/hash/backup vào log hoặc chat.
- Dùng `dd()`/`var_dump()` trên production hoặc để `display_errors=On`.
- Tắt CSRF, nới policy, bỏ unique/CHECK để né lỗi.
- Chạy `TRUNCATE` ngoài database test.
- Đổi system clock để vượt điều kiện.
- Dùng `php -S`/Docker thay cho nghiệm thu Wamp64.

## 16. Từ điển nhanh

| Thuật ngữ | Nghĩa trong dự án |
|---|---|
| `pending` | Lịch chờ xác nhận; chưa giữ KTV/lượt |
| `confirmed` | Đã xác nhận, có phân ca, có thể đang giữ thẻ |
| `in_progress` | Đã check-in và bắt đầu phục vụ |
| `held` | Lượt thẻ đang giữ cho lịch chưa hoàn tất |
| `consumed` | Lượt đã trừ khi hoàn thành |
| `released` | Lượt được giải phóng do hủy/no-show/hoàn |
| `effectiveEnd` | Mốc kết thúc giữ chỗ thực tế, có xử lý hoàn thành sớm |
| Snapshot | Dữ liệu tên/giá/quyền lợi được lưu lại tại thời điểm bán |
| Idempotency key | UUID chống xử lý trùng payment/refund |
| Savepoint | Điểm rollback trong transaction lồng |
| Allowlist identifier | Danh sách bảng/cột được phép ghép vào SQL |
| Audit | Nhật ký bất biến của thay đổi quan trọng |

## 17. Thứ tự đọc gợi ý cho báo cáo

Nếu cần thuyết trình mã nguồn trong 10 phút:

1. `public/index.php` + `Router` — một cửa vào.
2. `Database` — PDO, transaction, allowlist.
3. `BookingService::create/confirm` — lịch và khóa.
4. `AvailabilityService` — vì sao giờ trống.
5. `CardService` — giữ/tiêu/gia hạn.
6. `CheckoutService::pay` — transaction tiền/kho/thẻ.
7. `Money` — không float.
8. `Auth`/`OperationsPolicy` — quyền hai lớp.
9. `views` + prebuilt assets.
10. `tests/Concurrency` — chứng minh cạnh tranh bằng process thật (xem kết quả thực chạy trong verification.md).

Không trình bày file test hoặc CLI là “đã đạt” nếu chưa có log thật trên đúng môi trường.
