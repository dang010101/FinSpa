# Báo cáo kiểm chứng FinSpa PHP thuần — 24/10/2026

> Cập nhật 02/11/2026: phần dưới lưu bằng chứng baseline trước audit. Schema hiện tại là v2/30 bảng; xem [bàn giao audit](port-audit-remediation.md) và [quyết định hiện hành](specification-decisions.md).


## Kết quả và điều kiện chưa đạt

Ứng dụng PHP thuần đã triển khai tại `D:\Projects1\Luan_Van_STU_PHPTHUAN`, chạy độc lập với nguồn Laravel. Đã kiểm tra chức năng, HTTP, database, tranh chấp, giao diện và các công cụ vận hành trên bộ bổ sung bên dưới. Không còn chức năng được ghi nhận là chỉ có khung hoặc mock thay nghiệp vụ thật trong ma trận [migration-parity.md](migration-parity.md).

**Chưa nghiệm thu toàn bộ:** máy làm việc chưa cài Wamp64. Chưa có bằng chứng chạy trên Apache/PHP/MySQL do Wamp64 quản lý, chưa xác nhận tác vụ Wamp sau khởi động lại Windows. Bộ bổ sung không thay thế gate Wamp64 tại mục 3.3/9/10 của yêu cầu. Cần thực hiện lại các bước cuối tài liệu này trên máy Wamp64 trước khi chốt nghiệm thu.

## 1. Môi trường đã thực chạy

| Thành phần | Kết quả thực tế |
|---|---|
| Hệ điều hành | Windows 64-bit, PowerShell |
| PHP CLI | 8.4.27, 64-bit, portable riêng tại `storage/tools/php84` |
| PHP Apache | 8.4.27, SAPI `apache2handler`, cùng bản portable; không dùng PHP 8.2 trên PATH |
| INI Apache/CLI | `storage/tools/php84/php.ini` của đích |
| Extension | PDO MySQL, BCMath, Fileinfo, Mbstring, OpenSSL, Session, JSON; cURL dùng cho HTTP tests |
| MySQL | MySQL Community 8.4.13, InnoDB, máy local cổng34684, datadir riêng `storage/mysql84-data` |
| Kết nối | Native prepared statements, READ COMMITTED, UTC `+00:00`, strict SQL |
| Apache | 2.4.58 từ bộ XAMPP sẵn có, chạy cấu hình riêng; không sửa cấu hình XAMPP/Wamp toàn cục |
| HTTP | `127.0.0.1:8086` ứng dụng; `127.0.0.1:8087` harness DB test riêng |
| Build | Node 24.18.0, Vite; chỉ dành cho phát triển, khách dùng assets build sẵn |

PHP/MySQL portable được lấy từ bản phân phối chính thức và đối chiếu checksum khi chuẩn bị. Không dùng MariaDB/SQLite, `php -S` hay Docker làm bằng chứng. Docker daemon không khả dụng, không sửa hoặc khởi tạo container nguồn. Bộ portable, mật khẩu và database thử **không nằm trong ZIP**.

Bằng chứng runtime HTTP: [apache-runtime.json](evidence/apache-runtime.json). Front controller chẩn đoán nằm tại `tests/Http/public/runtime.php`, ngoài document root `public/` của ứng dụng; không công khai phpinfo/config.

## 2. Các lệnh kiểm chứng chính

Chạy từ thư mục đích, với DB riêng đã cài schema và Apache test đã mở:

```powershell
$php = '.\storage\tools\php84\php.exe' # bộ bổ sung trên máy này
& $php .\bin\check.php
& $php .\tests\run.php
& $php .\tests\Concurrency\run.php
npm run build
```

Trên Wamp thay `$php` bằng đường dẫn PHP 8.4.x của Wamp; thiết lập lại `config/local.php` cho DB Wamp riêng theo README. Không chạy hai suite cùng lúc.

| Kiểm chứng | Kết quả | Bằng chứng |
|---|---|---|
| Suite native PHP + HTTP Apache | **83 passed, 0 failed, 1.259 assertions** | [log đầy đủ](evidence/final-test-results.txt) |
| Tranh chấp đa process MySQL | **21/21 nhóm đạt** | [log concurrency](evidence/final-concurrency-results.txt) |
| PHP syntax, runtime scan, extension, DB/schema, assets | **All checks passed** | [log check](evidence/final-check-results.txt) |
| Frontend build | **Đạt**, 2,95 giây trong lần ghi log | [log build](evidence/frontend-build.txt) |
| Backup → restore DB trống riêng | **24/24 bảng khớp số dòng và SHA-256 dữ liệu** | [checksum](evidence/backup-restore-verification.json) |
| Scheduler tự chạy theo phút | **LastTaskResult=0**, quan sát lần chạy tự động, XML `PT1M` | [bằng chứng](evidence/task-scheduler-verification.json) |
| Expiry chống chạy chồng; copy ảnh | **Đạt**: skip overlap, copy/hash, lặp0, từ chối ghi đè/traversal | [bằng chứng](evidence/operational-verification.json) |

Suite gồm 56 bài nghiệp vụ gốc được chuyển nguyên hành vi/assertion sang SQL trực tiếp; 11 bài nền tảng; 6 bài ảnh; 2 bài nhập bản sao; 8 bài HTTP tích hợp. [acceptance.md](acceptance.md) ánh xạ TC01–TC32 và regression. HTTP dùng cookie/session/CSRF thật, không bypass CSRF; upload đi qua cURL multipart và lưu file thật.

Các lỗi phát hiện trong quá trình chuyển đã sửa trước lần chạy cuối: cast PDO, đối số/time helper khi chuyển service, khóa/reread và truy vấn SQL tương đương, layout/template, mã HTTP419 dưới Apache, JSON sai định dạng trả422, cấu hình đường dẫn ảnh và manifest build. Log cũ trong storage là lịch sử thử; các log `final-*` ở đây mới là kết quả tổng cuối. Không xóa test hoặc nới constraint/quyền để đạt.

Build còn cảnh báo Sass/Bootstrap kế thừa (deprecated APIs) và URL ảnh hero tuyệt đối được resolve khi phục vụ. Build vẫn thành công; browser xác nhận ảnh tải đúng. CSS `app-CHnWjVrM.css` và JS `app-D7QaxO-G.js` có hash/nội dung trùng tài sản build nguồn, giữ cùng UI và JavaScript. Không có `laravel-vite-plugin` trong bản build đích.

## 3. Nội dung được kiểm tra

- Schema 24 bảng, 200 trường manifest +48 timestamp; kiểu dữ liệu, primary/foreign/unique/index/CHECK. Thử cài vào DB app/test **trống**; không có bảng migrations/jobs/cache của framework.
- Thời gian UTC/múi giờ Việt Nam, đúng biên 2 giờ/15 phút/30 ngày, khoảng nửa mở và buffer20 phút, tháng không tràn, hiệu lực thẻ tại now/giờ hẹn/bắt đầu.
- Lịch online/quầy, giờ trống, pending hết hạn, xác nhận/đổi phân ca, check-in, bắt đầu/hoàn thành, cancel/no-show; phạm vi kỹ thuật viên theo bản ghi.
- Thẻ held/consumed/released, lượt cuối, hoàn/gia hạn/thu hồi, snapshot và điều kiện từng tiêu lượt; giao dịch rollback toàn bộ.
- Tiền VND nguyên qua BCMath, largest remainder, snapshot khi giá/khuyến mãi đổi, hóa đơn dịch vụ/sản phẩm/gói, tổng0, idempotency thanh toán/hủy, hoàn kho và refund đúng kỳ báo cáo.
- Đăng nhập không phân biệt hoa thường, inactive, forced password, bcrypt72 byte, idle30 phút, reset đổi hash làm phiên cũ mất hiệu lực, rate limit file-lock, CSRF, escape, file riêng tư và method guards.
- HTTP tạo/sửa đủ 11 danh mục, quyền 4 vai trò backend, last-manager guard, từ chối yêu cầu điều chỉnh giữ snapshot; quy trình tích hợp online→phục vụ→lập nháp→thanh toán→kho/thẻ→hủy/hoàn lặp.
- Concurrency không chạy tuần tự: process/kết nối độc lập, barrier và `SHOW FULL PROCESSLIST` quan sát chờ khóa. Các nhóm bao gồm cùng khách/phân ca, lượt cuối, xuất kho/thanh toán/hủy, snapshot gói, sửa nhân viên/giờ hoạt động và confirm/start theo cả thứ tự, thu hồi chờ chuyển tiền/bắt đầu thẻ. Những trường hợp cần chờ có `wait_observed=true` trong log.

Đối chiếu URL/method/name/field, action/decision, từng kind danh mục, vai trò và tác vụ nền nằm trong [migration-parity.md](migration-parity.md) — 104 hợp đồng route mở rộng. Ma trận phân biệt bằng chứng service, HTTP và browser; không suy diễn mọi thao tác đã bấm browser chỉ từ service test.

## 4. Kiểm tra browser thực tế

Đã dùng trình duyệt với viewport375/768/1440, dữ liệu giả trên DB test riêng và tài khoản test; không dùng tài khoản/mật khẩu nguồn. Thực hiện:

- Xem public, menu mobile, danh sách mỹ phẩm và login; desktop/mobile không tràn ngang quan sát được. Sáu ảnh WebP, srcset/sizes và CSS/JS đều tải đúng.
- Đăng nhập quản lý test, xem dashboard với biểu đồ và báo cáo; biểu đồ đã vẽ, console không có warn/error trong phiên kiểm tra.
- Mở form đặt lịch, chọn giờ trống và gửi lịch với thông tin giả; đến trang mã12 ký tự, không lộ tên/điện thoại/email.
- Mở modal yêu cầu gia hạn, duyệt thành công, hạn tăng30 ngày từ hạn gốc và số lượt còn9 giữ nguyên.
- Đăng xuất; tài khoản fixture được suite reset sau đó. Không có tài khoản QA bổ sung trong DB app bàn giao.

Ảnh nằm trong [screenshots](screenshots/): [trang chủ1440](screenshots/home-1440.jpg), [mobile375](screenshots/home-375.jpg), [menu375](screenshots/menu-375.jpg), [mỹ phẩm768](screenshots/products-768.jpg), [login768](screenshots/login-768.jpg), [admin1440](screenshots/admin-1440.jpg), [admin375](screenshots/admin-375.jpg), [báo cáo](screenshots/report-1440.jpg), [modal](screenshots/extension-modal.jpg), [gia hạn thành công](screenshots/extension-success.jpg), [đặt lịch](screenshots/booking-form-1440.jpg), [mã xác nhận](screenshots/booking-success.jpg).

## 5. Seed, demo, chuyển dữ liệu và vận hành

- `bin/seed.php` chạy lặp trên DB app riêng; giữ hash hiện hữu, không nhân đôi danh mục, không tự tạo chấm công/phân ca. Mật khẩu sinh ngẫu nhiên nằm ở `storage/seed-password.php`, không in ra log và không đưa vào ZIP. Tài khoản: `ql`, `lt`, `kto`, `ktv1`…`ktv4`; buộc đổi mật khẩu lần đầu.
- `bin/demo.php` đã chạy và chạy lặp, tạo3 khách giả, 4 lịch (3 completed/1pending), 2 hóa đơn, 1thẻ combo, yêu cầu gia hạn và24 phân ca quanh ngày demo. Dùng service thật, đồng hồ demo chỉ trong process CLI có guard; không đổi giờ hệ điều hành hoặc thêm bypass vào public.
- `bin/expire.php` đã chạy; khóa file chống overlap được kiểm tra bằng process khác giữ khóa. Điều kiện hết hạn tại endpoint vẫn được test dù scheduler chưa chạy.
- Task Scheduler tạm đã đăng ký, kiểm tra action/triggers, quan sát lần chạy tự động theo phút thành công rồi **gỡ task tạm**. Không tạo tác vụ lâu dài. Chưa kiểm chứng reboot hoặc đường PHP Wamp.
- Backup dùng mysqldump8.4.13, snapshot nhất quán, file defaults mật tạm, không có mật khẩu trong argv. Restore chỉ vào `finspa_phpthuan_restore_test` trống, tài khoản giới hạn quyền. Kiểm tra schema fingerprint và checksum24 bảng đạt; từ chối restore lặp vào DB đã có dữ liệu.
- CopyData test roundtrip24 bảng giữ ID, hash mật khẩu, số tiền, trạng thái, snapshot và timestamp; từ chối DB không trống và checksum sai; guard từ chối tên DB nguồn/host service Docker. Đây là **fixture riêng**, chưa nhập dữ liệu riêng tư thật của Laravel. Có quy trình staging bản sao trong README, không cần kết nối trực tiếp DB nguồn.
- Copy ảnh kiểm tra file thực: đúng checksum, chạy lặp bỏ qua, file đã tồn tại khác nội dung không bị ghi đè, chặn traversal, không xóa/đổi bản sao nguồn. Tất cả fixture ảnh tạm đã dọn.
- Apache cấu hình bổ sung đã được khởi động lại riêng và HTTP smoke đạt3 bài/37assertions: [log](evidence/apache-restart-smoke.txt). Tuy nhiên lần kiểm tra cuối **toàn bộ** `Stop-VerificationRuntime.ps1` rồi khởi động lại cả MySQL/Apache bị công cụ duyệt tự động từ chối trước khi chạy (`blocked by policy`). Không có bằng chứng end-to-end cho script stop này; bộ xem thử vẫn đang chạy. Không liên quan đến thao tác hằng ngày Wamp theo menu trong README.

## 6. Bảo toàn nguồn và bản đóng gói

Nguồn Git trước/sau: `main`, HEAD `772b080af1ff943e222e25b3319f3607e22a5c2f`, `git status --short` rỗng. Không sửa/reset/clean/move nguồn; không đọc/copy `.env`, không kết nối DB nguồn hoặc dừng container nguồn. Chỉ đọc mã/tests/migrations và sao chép có chọn lọc assets/giấy phép. Trạng thái Git chứng minh file tracked không đổi; dữ liệu nguồn không được truy cập để so checksum riêng.

Runtime đích chỉ nạp file trong chính thư mục đích. `scripts/convert-*.py`, `extract-schema.py` và `bin/parity.php` là công cụ chuyển/đối chiếu phát triển một lần, có tham số nguồn rõ ràng; không được gọi khi chạy/cài ứng dụng. Bản ZIP có mã nguồn, SQL/seed, native templates, assets build, tests, tài liệu và giấy phép; không có vendor/Laravel/Composer runtime, source `.git/.env`, `config/local.php`, seed password, database/runtime, backup, session, log riêng hoặc node_modules. `scripts/Package-Release.ps1` tạo checksumSHA256 cạnh ZIP. Không commit/push/deploy.

## 7. Gate còn lại trên Wamp64

1. Theo README cài/chọn PHP8.4.x TS64-bit và **MySQL8.4.x** của Wamp64; xác nhận version/INI/extensions cả CLI và Apache, không chỉ PATH.
2. Tạo DB app/test/restore riêng cùng tài khoản giới hạn; cấu hình `local.php` mới; import SQL vào DB trống, chạy seed hoặc nhập bản sao, không seed trước nhập dữ liệu thật.
3. Include mẫu VirtualHost/rewrite document root `public/` và Vhost test riêng; `httpd -t`, mở HTTP và kiểm tra `/up`, static/upload/private-file guards.
4. Chạy check,83tests,21nhóm concurrency, backup/restore; kiểm tra các luồng browser quan trọng ở375/768/1440. Ghi phiên bản/bằng chứng Wamp mới.
5. Đăng ký task theo đường PHP Wamp, kiểm tra chạy tự động và sau reboot, chống chồng. Bỏ Vhost test sau nghiệm thu; ghi nhận version/bằng chứng rồi mới đánh dấu gate Wamp đạt.

Không có bằng chứng để tuyên bố đã hoàn tất100% yêu cầu khi các gate này còn mở.
