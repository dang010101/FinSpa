# Kịch bản trình diễn FinSpa PHP thuần

Tài liệu dành cho buổi demo trên Wamp64. Mục tiêu là trình bày đúng luồng nghiệp vụ đang có trong mã, không thêm chức năng và không che giấu phần chưa kiểm chứng.

Kết quả kiểm chứng bổ sung: 83 tests/1.259 assertions, 21 nhóm race MySQL, HTTP Apache và UI 375/768/1440 đã chạy đạt. Wamp64 vẫn chưa được nghiệm thu. Xem [verification.md](verification.md).

## 1. Chuẩn bị môi trường

Đã cài và chọn đúng:
- Wamp64 Apache 2.4.x, PHP 8.4.x Thread Safe và MySQL 8.4.x.
- Document root `D:/Projects1/Luan_Van_STU_PHPTHUAN/public`.
- URL `http://localhost:8086`.
- PHP extension `pdo_mysql`, `bcmath`, `fileinfo`, `mbstring`; `curl/openssl/mysqli` nếu cần.
- `config/local.php` có database chính `finspa_phpthuan`, test `finspa_phpthuan_test`; URL khớp cổng.

```powershell
Set-Location 'D:\Projects1\Luan_Van_STU_PHPTHUAN'
$php = 'C:\wamp64\bin\php\php8.4.x\php.exe'   # sửa đúng bản vá Wamp64

& $php .\bin\check.php
& $php .\bin\install.php
& $php .\bin\seed.php
```

- `check.php` dự kiến kiểm tra syntax/dependency/runtime; chưa có kết quả xác nhận trong tài liệu này.
- `install.php` chỉ chạy trên database trống.
- `seed.php` tạo dữ liệu nền và mật khẩu demo cục bộ.
- Không chạy các lệnh này trên database nguồn Laravel hoặc database test đang được suite sử dụng.

Mở `http://localhost:8086/up` để kiểm tra JSON `{"status":"ok"}`, sau đó mở trang chủ.

### Tài khoản demo

| Tài khoản | Vai trò | Dùng để trình diễn |
|---|---|---|
| `ql` | Quản lý | Toàn quyền, duyệt, hủy hóa đơn, thu hồi thẻ, audit |
| `lt` | Lễ tân — không đăng nhập web | Chỉ hồ sơ nhân sự; không đăng nhập web |
| `kto` | Kế toán | Xác nhận online, hóa đơn/thanh toán, báo cáo |
| `ktv1`–`ktv4` | Kỹ thuật viên | Bắt đầu/hoàn thành lịch được phân công |

**Mật khẩu ban đầu:** xem cục bộ trong `storage/seed-password.php`. Không dán nội dung file này vào slide, chat, log hay báo cáo. Tất cả tài khoản bị buộc đổi mật khẩu ở lần đăng nhập đầu; mật khẩu mới tối thiểu 10 ký tự, tối đa 72 byte. Seed chạy lại không ghi đè mật khẩu đã đổi.

Nếu file seed password bị mất nhưng tài khoản đã tồn tại, không sửa trực tiếp database để đặt lại mật khẩu. Dừng demo và nhờ Codex/quản trị xử lý theo quy trình được duyệt.

## 2. Tạo kịch bản minh họa bằng CLI

Sau khi `install` + `seed` thành công:

```powershell
& $php .\bin\demo.php
```

Theo thiết kế hiện tại, lệnh này:
- Yêu cầu đã seed.
- Tạo phân ca minh họa cho hôm trước/hôm sau theo mẫu ca; không mặc định kỹ thuật viên có mặt.
- Tạo 3 khách demo, lịch đã phục vụ, hóa đơn, gói/combo, thẻ, yêu cầu gia hạn và một lịch online tương lai.
- Dùng đồng hồ riêng trong tiến trình CLI, không đổi đồng hồ HTTP/Windows.
- Không tạo lặp nếu khách demo đã tồn tại.

Kết quả kiểm chứng bổ sung: 83 tests/1.259 assertions, 21 nhóm race MySQL, HTTP Apache và UI 375/768/1440 đã chạy đạt. Wamp64 vẫn chưa được nghiệm thu. Xem [verification.md](verification.md).

Không chạy `demo.php` trên database test hoặc database đang có dữ liệu thật. Không chạy lặp để “tạo thêm”; lệnh được thiết kế idempotent theo dữ liệu demo.

## 3. Chuẩn bị nếu chưa có dữ liệu demo

Seed tạo 8 dịch vụ, 20 gói, 6 nhân sự, 7 ngày giờ hoạt động, 3 mẫu ca và 6 mỹ phẩm. Seed **không tự tạo phân ca hằng ngày** và không tạo lịch hẹn.

Muốn đặt lịch online trên giao diện:
1. Đăng nhập `ql`, đổi mật khẩu.
2. Vào **Lịch và nhân sự → Phân ca**.
3. Tạo phân ca `working` cho một kỹ thuật viên vào ngày mai hoặc ngày sắp tới, chọn mẫu ca (Sáng/Chiều/Tối).
4. Kiểm tra **Giờ hoạt động** đang mở ngày đó (mọi KTV đang hoạt động đều phục vụ được tất cả dịch vụ đang hoạt động).
5. Không sửa đồng hồ Windows để vượt điều kiện 2 giờ/30 ngày.

Nếu chưa tạo phân ca, `/gio-trong` và form đặt lịch sẽ không có giờ trống. Đây là hành vi đúng, không phải lỗi.

## 4. Kịch bản trình diễn từ đầu đến cuối

### Bước 1 — Giới thiệu trang công khai (2 phút)

Mở:
- `/` — trang chủ, thương hiệu, dịch vụ/gói nổi bật.
- `/dich-vu` — danh mục dịch vụ công khai.
- `/my-pham` — mỹ phẩm công khai; **không hiển thị tồn kho/giá vốn**.
- `/goi-the` — gói chuyên biệt/combo và quyền lợi.

Nêu rõ:
- Đây là PHP thuần + PDO + view `.php`.
- Không có tài khoản khách, không có thanh toán online thật.
- CSS/JS đã build sẵn trong `public/build`, không cần Node.

### Bước 2 — Đặt lịch online (3 phút)

1. Vào `/dat-lich`.
2. Chọn dịch vụ và một ngày có phân ca.
3. Gọi `/gio-trong` (qua giao diện chọn ngày/dịch vụ) để xem giờ trống; lưu ý bước 15 phút, trước ít nhất 2 giờ, tối đa 30 ngày.
4. Gửi họ tên, số điện thoại demo và giờ.
5. Ghi lại mã tra cứu 12 ký tự ở trang thành công.

Điểm cần nói:
- Lịch mới là `pending`; chưa giữ kỹ thuật viên, chưa giữ lượt thẻ.
- Hạn chờ xác nhận là trước giờ hẹn 2 giờ (hoặc tại giờ hẹn nếu đặt đúng mốc 2 giờ trước giờ hẹn).
- Hệ thống giới hạn theo điện thoại/IP và tối đa 3 pending/khách.
- Trang thành công không cho tra cứu hồ sơ công khai.

### Bước 3 — Đăng nhập và đổi mật khẩu bắt buộc (2 phút)

1. Mở `/dang-nhap`, đăng nhập `ql` bằng mật khẩu trong `storage/seed-password.php`.
2. Hệ thống chuyển tới `/doi-mat-khau`.
3. Đổi sang mật khẩu mạnh tối thiểu 10 ký tự.
4. Vào `/admin`.

Giải thích:
- Session tên `FINSPA_PHPTHUAN`, hết hạn sau 30 phút không hoạt động.
- CSRF bảo vệ mọi POST.
- Đổi mật khẩu làm phiên cũ mất hiệu lực.
- Nếu đăng nhập sai, kiểm tra tên đăng nhập và mật khẩu rồi thử lại.

### Bước 4 — Kiểm tra lịch, xác nhận và phân công (3 phút)

1. Vào **Lịch hẹn**.
2. Mở lịch online vừa tạo.
3. Chọn phân ca/kỹ thuật viên và giờ hẹn; có thể chọn lượt thẻ nếu khách có thẻ phù hợp, hoặc để trả tiền tại quầy.
4. Bấm xác nhận.

Điểm quyền:
- Lịch online phải do `quan_ly` hoặc `ke_toan` xác nhận.
- Lễ tân không truy cập web. Quản lý/kế toán tiếp nhận, xác nhận và check-in; không cần bước gọi xác minh.
- Kỹ thuật viên chỉ thấy lịch trong phân ca của mình.
- Xác nhận kiểm tra lại giờ hoạt động, phân ca, trùng khách/nhân viên và giãn cách.
- Nếu dùng thẻ, lượt được giữ (`held`) ngay khi xác nhận; nếu bỏ thẻ, lượt cũ được giải phóng và lịch chuyển trả tiền.

### Bước 5 — Check-in, bắt đầu, hoàn thành (3 phút)

1. Tại quầy, mở lịch confirmed.
2. **Check-in** khi khách đến, tối đa đúng 15 phút sau giờ hẹn; khách đến sớm có thể check-in nhưng bắt đầu phải chờ đúng giờ.
3. Đăng nhập kỹ thuật viên được phân công (`ktv...`) hoặc dùng `ql`.
4. Khi đến giờ, bấm **Bắt đầu phục vụ**.
5. Khi xong, bấm **Hoàn thành dịch vụ**.

Điểm cần nói:
- Không thể bắt đầu trước giờ hẹn hoặc trước check-in.
- KTV khác không được bắt đầu/hoàn thành lịch không thuộc phân ca của mình.
- Lịch dùng thẻ chỉ tiêu lượt khi hoàn thành, và chỉ một lần.
- Hủy/no-show phải có lý do; no-show chỉ sau 15 phút chưa check-in. Lượt held được giải phóng.
- Chỉ quản lý được dừng một lịch đang phục vụ.

### Bước 6 — Hóa đơn, thu tiền, cấp thẻ, xuất kho (5 phút)

Đăng nhập `kto` hoặc `ql`.

1. Mở **Hóa đơn** → tạo hóa đơn nháp cho khách.
2. Thêm dòng:
   - **Dịch vụ đã hoàn thành**: chỉ lịch completed, trả tiền, chưa có hóa đơn hiệu lực, chưa tiêu thẻ.
   - **Mỹ phẩm**: khách phải đã hoàn thành ít nhất một dịch vụ; số lượng không vượt tồn khi thu.
   - **Gói thẻ**: gói đang bán, đúng thành phần/hình thức.
3. Áp khuyến mãi nếu có, bấm cập nhật nháp. Giải thích giảm giá largest remainder và tiền nguyên.
4. Chọn phương thức:
   - Tổng > 0: tiền mặt hoặc chuyển khoản.
   - Tổng = 0: không thu tiền.
5. Tick xác nhận **đã kiểm chứng tiền thực nhận**; bấm thanh toán.

Điểm cần nói:
- Form đã sinh UUID idempotency; gửi lại không tạo thêm payment/thẻ.
- Server tính lại tiền, không tin số tiền client.
- Một transaction gồm payment, xuất kho, cấp thẻ, đổi trạng thái paid và audit.
- Gói chỉ cấp thẻ sau khi thanh toán; hạn gốc 6 tháng không tràn tháng.
- Chuyển khoản chỉ là ghi nhận thủ công. **Không có giao dịch ngân hàng thật.**
- Hủy hóa đơn đã thanh toán chỉ dành cho quản lý; hoàn toàn bộ, thu hồi thẻ đủ điều kiện, hoàn kho một lần. Thẻ đã từng dùng lượt không được hủy giao dịch bán.

### Bước 7 — Thẻ liệu trình và điều chỉnh (3 phút)

1. Mở **Thẻ liệu trình** → thẻ vừa cấp.
2. Xem lượt cấp/còn/đang giữ/khả dụng theo từng dịch vụ.
3. Gửi yêu cầu **Gia hạn** nếu thẻ còn lượt, chưa quá hạn gốc, chưa gia hạn.
4. Đăng nhập `ql`, mở thẻ, duyệt yêu cầu.

Điểm cần nói:
- Gia hạn chỉ một lần; hạn mới = hạn gốc +30 ngày; lượt không tăng.
- Duyệt lặp lại không cộng thêm.
- Hoàn lượt chỉ để sửa sai lượt đã tiêu, chưa có chứng từ thu tiền.
- Thu hồi chỉ quản lý; thẻ đang phục vụ bị chặn.
- Lịch confirmed đang giữ thẻ bị thu hồi được hủy/giải phóng theo quy tắc; lịch đã chuyển trả tiền được giữ.

### Bước 8 — Kho, báo cáo, audit (3 phút)

1. Mở **Kho mỹ phẩm**:
   - Xem tồn và ledger nhập/bán/hoàn/kiểm kê.
   - Quản lý thực hiện điều chỉnh có lý do; không sửa trực tiếp tồn.
2. Mở **Báo cáo**:
   - Thực thu = thu trong kỳ − hoàn trong kỳ.
   - Xem phân loại dịch vụ/mỹ phẩm/mua thẻ, lịch hoàn thành, khách, thẻ, biến động kho.
3. Mở **Nhật ký hoạt động** (chỉ `ql`): xem hành động, actor, trước/sau, request ID.

Điểm cần nói:
- Hủy hóa đơn trong kỳ sau không làm biến mất khoản thu của kỳ trước; refund được trừ theo ngày hoàn.
- Audit loại bỏ password/token khỏi JSON.
- Kho và tiền có CHECK DB bảo vệ tính nhất quán.

### Bước 9 — Tác vụ hết hạn và backup (nếu đã được xác nhận)

```powershell
& $php .\bin\expire.php
```

Giải thích:
- Xử lý pending quá hạn, confirmed quá 15 phút chưa check-in, thẻ hết hiệu lực.
- Dùng `flock` chống chạy chồng.
- Endpoint vẫn kiểm tra hạn; scheduler không phải lớp bảo vệ duy nhất.

Scheduler: đã kiểm tra tác vụ tạm theo phút trên bộ bổ sung; tác vụ tạm đã gỡ. Trên máy Wamp64, đăng ký theo đường PHP Wamp:

```powershell
powershell.exe -NoProfile -ExecutionPolicy Bypass `
  -File .\scripts\Register-ExpiryTask.ps1 -PhpPath $php
```

Backup/restore: xem README. Chỉ demo nếu đã có kết quả kiểm chứng:

```powershell
$mysqlBin = 'C:\wamp64\bin\mysql\mysql8.4.x\bin'
& $php .\bin\backup.php "--mysql-bin=$mysqlBin"
```

Không demo restore vào database chính. Restore chỉ vào `finspa_phpthuan_restore_test` trống và phải khớp checksum.

## 5. Phân vai khi trình diễn

| Tình huống | Tài khoản | Kết quả mong đợi |
|---|---|---|
| Xác nhận lịch online | `ql` hoặc `kto` | Thành công |
| Lễ tân xác nhận lịch online pending | `lt` | Bị từ chối; cần quản lý/kế toán |
| KTV xem khách ngoài lịch | `ktv2` | Bị từ chối 403 |
| KTV thu tiền | `ktv1` | Không có quyền |
| Lễ tân thu tiền | `lt` | Không có quyền |
| Kế toán hủy hóa đơn | `kto` | Bị từ chối; chỉ quản lý |
| Quản lý thu hồi thẻ đang phục vụ | `ql` | 409, dữ liệu giữ nguyên |
| Upload file giả `.jpg` | `ql` | 422, không lưu file thực thi |

Khi trình diễn lỗi quyền, chỉ rõ đây là bảo vệ backend, không phải thiếu nút giao diện.

## 6. Những điều không được tuyên bố

- Không nói “đã nghiệm thu Wamp64” nếu chưa chạy trên Wamp64.
- Không nói “toàn bộ test đạt” nếu chưa có log thật.
- Không nói đã backup/restore nếu chỉ chạy backup.
- Không nói đã đăng ký Task Scheduler nếu chưa kiểm tra Task Scheduler.
- Không nói thanh toán/chuyển khoản thật; hệ thống chỉ ghi nhận xác nhận của nhân viên.
- Không dùng `bin/demo.php`, `expire`, backup/restore như bằng chứng nếu lệnh chưa được người phụ trách kiểm chứng.
- Không che phần chưa làm. Demo phải nêu rõ Wamp64 chưa cài trong môi trường soạn tài liệu.

## 7. Phương án dự phòng khi demo lỗi

| Lỗi | Cách xử lý ngay |
|---|---|
| Không có giờ trống | Kiểm tra phân ca ngày đó, giờ hoạt động, 2 giờ–30 ngày |
| Không đăng nhập được | Kiểm tra tài khoản, mật khẩu và session cookie |
| 419 | Tải lại form, kiểm tra cookie/CSRF; không tắt CSRF |
| 429 | Chờ cửa sổ rate limit; không né bằng nhiều tài khoản |
| Không xác nhận online | Dùng `ql`/`kto`; `lt` không có quyền xác nhận online |
| Không bắt đầu lịch | Phải check-in, đúng/qua giờ, đúng KTV, không chồng lịch |
| Hóa đơn không thêm dịch vụ | Lịch phải completed, trả tiền, cùng khách, chưa có hóa đơn hiệu lực/tiêu thẻ |
| Không mua mỹ phẩm | Khách phải có ít nhất một dịch vụ completed |
| Thanh toán lỗi | Xem giá trị nháp, phương thức/tổng, idempotency; không sửa DB trực tiếp |
| `demo.php` lỗi | Dừng, ghi lỗi, dùng luồng thủ công sau khi kiểm tra cấu hình và lỗi cụ thể |
| `bin/check.php` báo thiếu extension | Bật đúng extension cho PHP CLI/Apache của Wamp64 rồi mở lại terminal |

## 8. Kết thúc buổi demo

Tóm tắt các bất biến đã thể hiện:
- UTC trong DB, giờ Việt Nam khi nhập/hiển thị.
- Tiền nguyên, BCMath, phân bổ giảm giá xác định.
- Transaction nhiều bước, rollback toàn bộ, khóa theo thứ tự, idempotency.
- Lịch pending không giữ tài nguyên; check-in 15 phút; khoảng giữ chỗ +15 phút.
- Thẻ snapshot, hạn 6 tháng không tràn, gia hạn một lần +30 ngày.
- Quyền backend theo vai trò và bản ghi.
- Schema v2 gồm 30 bảng; xem database/schema.json.

Kết thúc bằng trạng thái thật: phần nào đã chạy trên Wamp64, phần nào chưa; test nào đã có log; phần nào còn chờ môi trường máy nhận. Không dùng lời tuyên bố thay cho bằng chứng.
