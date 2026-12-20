# Audit nghiệp vụ FinSpa PHP thuần — 02/11/2026

## Cập nhật khắc phục — 02/11/2026

Bốn lỗi mã nguồn đã được sửa và tác vụ Windows đã đăng ký/chạy thực tế. Các phần audit ban đầu bên dưới được giữ làm bằng chứng lịch sử; số **0/5** là trước sửa, không phải kết quả hiện tại. Kỳ vọng của năm ca gốc được giữ nguyên và đưa vào `tests/run.php`, chỉ chạy phương thức `test_audit_*` để tránh chạy lặp các bài kế thừa từ BusinessRulesTest.

### Bản sửa đã triển khai

1. **Lịch đang phục vụ:** AvailabilityService giữ khách/nhân viên cho `in_progress` xuyên tất cả phân ca/ngày, cùng cách giữ tài nguyên chưa kết thúc của capacity. Không tự hoàn thành/no-show lịch đang chạy chỉ vì vượt giờ dự kiến. Bắt đầu vẫn nằm trong schedule mutex/transaction hiện có; hoàn thành/dừng hợp lệ giải phóng theo thời gian thực tế và đệm hiện hành.
2. **Lý do thẻ 500 ký tự:** migration v5 trong SchemaUpgrade chỉ mở rộng `dieu_chinh_the.ly_do` từ VARCHAR(500) lên VARCHAR(1100), không cắt/tách/viết lại dữ liệu cũ. Yêu cầu và quyết định riêng vẫn tối đa 500 ký tự, đủ chỗ cho hai nội dung và nhãn phân cách. Cả duyệt/từ chối dùng được với yêu cầu pending đã tồn tại; lịch sử UI/audit giữ đủ nội dung. Không đổi quyền, điều kiện gia hạn hoặc tiền.
3. **Giờ hoạt động:** sau lưu cấu hình trong cùng transaction, kiểm cả khóa cũ/mới theo cấu hình thực đã cập nhật, kể cả ngày trở về lịch tuần khi chuyển khóa ngoại lệ. Bảo vệ confirmed bắt đầu trước hiện tại và in_progress; thời gian chạy quá dự kiến được xét ít nhất đến hiện tại + đệm hoàn tất 5 phút. Vi phạm rollback cả cấu hình/audit. Ngày không liên quan vẫn sửa được.
4. **Gói khả dụng:** `PackageAvailability::SQL` là điều kiện dùng chung cho trang chủ, danh sách, tư vấn và CheckoutService::package; phải đang bán, đủ số thành phần đúng hình thức, mọi dịch vụ và nhóm đều hoạt động. Không quảng bá gói mà checkout từ chối do thành phần ngừng hoạt động. Sửa tên route ở thông báo gói không khả dụng để trang trả 200 có hướng dẫn chọn lại, thay vì lỗi 500. Fixture UI combo được bổ sung thành phần thứ hai cho đúng quy tắc checkout đã có; giữ toàn bộ assertion giao diện.
5. **Windows:** một task `FinSpa-PHPThuan-Expire`, trigger hằng ngày, lặp PT1M trong P1D, tự tái lập mỗi ngày, IgnoreNew/StartWhenAvailable, đúng PHP 8.4.27 và ini ứng dụng; log thực tế trong `storage/logs/expiry-task.jsonl`. Kiểm tra trước đăng ký không có task; thử đăng ký tên khác trỏ cùng action đã bị chặn, vẫn chỉ có một task. Đã quan sát nhiều lần tự chạy mã 0. Lần đầu xử lý 1 lịch hết hạn tồn đọng theo nghiệp vụ expiry được yêu cầu, các lần sau 0; không tạo giao dịch/lịch thử trong DB ứng dụng.

### Migration và bảo toàn dữ liệu

- Backup native mysqldump v2 đủ 31 bảng, có manifest/SHA-256, lưu cục bộ trong `storage/backups/finspa-20261102-115018-8e2339.sql`; không đưa dump riêng tư vào Git.
- Chạy `bin/upgrade.php --backup=...` trên ứng dụng; checksum mọi dòng của cả 31 bảng trước/sau giống nhau. Chạy SchemaUpgrade lần hai vẫn giống; cột thực tế 1100. Bằng chứng [migration/checksum](evidence/business-audit-fix-20261102-migration.json).
- DB test: hồi quy dựng schema cũ với yêu cầu Unicode đủ 500 ký tự, nâng cấp hai lần giữ checksum toàn DB, duyệt với quyết định Unicode 500 ký tự và giữ đúng cả hai nội dung; ca từ chối cũng đối chiếu nguyên nội dung. Chỉ `finspa_phpthuan_test` chịu kiểm thử phá dữ liệu.

### Kiểm thử khắc phục

- Ca audit mở rộng: **11 passed, 0 failed, 72 assertions**; giữ năm ca gốc và thêm xuyên ngày, giải phóng sau hoàn thành, migration pending cũ + duyệt dài, confirmed trước hiện tại, quá hạn thực tế và gói khả dụng trên cả bốn điểm vào. [Log audit](evidence/business-audit-fix-20261102-probes.txt).
- Bộ chuẩn cuối: **137 passed, 0 failed, 1.974 assertions** (126 bài baseline + 11 bài audit); **toàn bộ process concurrency đạt**, PHP lint/native đạt, JS8/8 đạt, build và diff check đạt. Cảnh báo Sass/hero.webp của build có sẵn.
- [Bộ chuẩn](evidence/business-audit-fix-20261102-tests.txt), [process concurrency](evidence/business-audit-fix-20261102-concurrency.txt), [PHP lint/native](evidence/business-audit-fix-20261102-native.txt), [JS8tests](evidence/business-audit-fix-20261102-js.txt), [Vite build](evidence/business-audit-fix-20261102-build.txt), [diff check](evidence/business-audit-fix-20261102-diffcheck.txt).
- [Browser smoke](evidence/business-audit-fix-20261102-browser.txt): gói/tư vấn hoạt động, dropdown nhiều dịch vụ/tổng tiền/thời gian giữ đúng; nhánh gói không khả dụng có liên kết quay lại; console không lỗi. [Ảnh nhiều dịch vụ](evidence/business-audit-fix-20261102-browser.png), [ảnh gói không khả dụng](evidence/business-audit-fix-20261102-package-unavailable.png). Không gửi form tạo giao dịch ứng dụng.
- Vòng fullsuite đầu phát hiện fixture combo không hợp lệ và route sai ở nhánh gói không khả dụng. Đã sửa đúng nguyên nhân, không bỏ/đảo assertion; log đầu giữ tại `storage/audit-fix-tests-initial.txt`, log evidence bộ chuẩn là lần chạy cuối.

### Vận hành và giới hạn nghiệm thu

- [Bằng chứng task](evidence/business-audit-fix-20261102-scheduler.json) ghi action, trigger, kết quả chạy và kiểm tra trùng. Sau gián đoạn phiên làm việc, phát hiện trigger Once lặp vô hạn không có lượt tự chạy mới dù NextRunTime tăng; đã thay trigger ngay trên task hiện có thành Daily + PT1M/P1D (không tạo task thứ hai), và kiểm tra hai lượt tự chạy mới lúc 23:27/23:28 (UTC+7), cách đúng 60 giây, cả hai status ok/LastTaskResult=0, đúng PHP/ini/DB. Không coi lần demand-start thành công là bằng chứng trigger hoạt động. README mục tác vụ có lệnh kiểm sau reboot: đăng nhập tài khoản đăng ký, bật MySQL, đợi hai phút, so LastRunTime/LastTaskResult/NextRunTime với log mới. Chưa reboot máy, chưa xác nhận chạy sau reboot hoặc khi đăng xuất; task hiện dùng Interactive/Limited. PHP/Apache độc lập hiện tại không được gọi là nghiệm thu Wamp64.
- Command Code được gọi đúng full flags ở lượt này, thất bại `Insufficient credits` trước khi sửa; Codex triển khai, review và kiểm chứng trực tiếp theo fallback AGENTS.md.
- Giữ kiến trúc PHP thuần và mọi thay đổi chưa commit trước đó, gồm nhiều dịch vụ/dropdown. Không commit/push/reset/seed DB ứng dụng. Các quyết định cần chốt ở cuối báo cáo vẫn giữ nguyên, không tự thay quy tắc tiền/thẻ/đơn vị báo cáo.

## Audit ban đầu (trước khắc phục)

## Kết luận

**Chưa đạt để kết luận nghiệp vụ đúng hoàn toàn.** Bộ kiểm thử hiện có đạt 126/126 bài, nhưng 5 ca audit bổ sung tái hiện 4 lỗi mã nguồn. Một thiếu sót vận hành được xác nhận riêng: không tìm thấy tác vụ Windows chạy xử lý lịch hết hạn trên máy hiện tại.

Audit áp dụng cho checkout `D:\Projects1\Luan_Van_STU_PHPTHUAN`, HEAD `316712d` **cộng toàn bộ thay đổi chưa commit hiện có**, gồm đặt nhiều dịch vụ và ô chọn xổ xuống. Không dùng kết quả của bản Laravel làm bằng chứng.

Đợt này thêm ca tái hiện và báo cáo; **chưa sửa các lỗi phát hiện**. Giữ nguyên mã nghiệp vụ và dữ liệu ứng dụng. Mức ưu tiên: P1 cần sửa trước khi vận hành; P2 cần xử lý trước nghiệm thu chức năng liên quan.

## Phát hiện đã xác nhận

### 1. P1 — Một kỹ thuật viên hoặc một khách có thể đồng thời ở hai lịch đang phục vụ

- Nguồn: `app/Services/Spa/AvailabilityService.php:55–70`, `:104–111`; luồng bắt đầu tại `app/Services/Spa/BookingService.php:146–155`.
- Tái hiện kỹ thuật viên: cùng nhân viên có ca sáng 08–12 và ca chiều 13–17, dùng hai mẫu ca riêng hợp lệ. Lịch 10:00 đã bắt đầu, mốc giữ chỗ 11:05 đã qua, nhưng chưa hoàn thành. Lịch 13:00 của khách khác vẫn bắt đầu thành công.
- Tái hiện khách: khách đó có lịch 10:00 còn `in_progress`; lịch 13:00 với kỹ thuật viên khác vẫn bắt đầu được.
- Nguyên nhân: kiểm tra nhân viên quá giờ chỉ chặn khi **cùng ID phân ca**, trong khi kiểm tra khách chỉ so với mốc kết thúc dự kiến đã qua. Không thể coi lịch `in_progress` là đã giải phóng chỉ vì vượt giờ dự kiến. Các ca khác ngày cũng cần được xem xét khi sửa.
- Ảnh hưởng: phân công sai thực tế, trùng khách/nhân viên, kéo theo sai trình tự sử dụng thẻ và thời gian phục vụ. Không cần thao tác trực tiếp database để gây lỗi; các ca tái hiện dùng service tạo, check-in và bắt đầu hiện hành.
- Ca audit: `test_audit_overdue_staff_cannot_start_another_shift`, `test_audit_overdue_customer_cannot_start_with_another_employee`.
- Hướng sửa: xử lý lịch đang chạy theo khách/nhân viên xuyên phân ca/ngày; chặn bắt đầu lịch mới khi lịch trước chưa kết thúc, và thống nhất cách tính khả dụng khi quá giờ.

### 2. P2 — Yêu cầu thẻ có lý do hợp lệ 500 ký tự bị kẹt, kể cả từ chối

- Nguồn: `app/Services/Spa/CardService.php:86`, `:101`, `:131–132`; form cho nhập tối đa 500 ký tự trong `views/operations/card.php`.
- Tái hiện: tạo yêu cầu gia hạn với lý do 500 ký tự, sau đó quản lý từ chối với lý do ngắn. Hệ thống trả 422: “Tổng lý do yêu cầu và quyết định tối đa 500 ký tự.” Duyệt cũng dùng cùng ràng buộc nên không giải quyết được.
- Nguyên nhân: đầu vào yêu cầu được phép dùng hết 500 ký tự, nhưng quyết định bị nối thêm vào chính trường đó rồi áp lại giới hạn 500.
- Ảnh hưởng: yêu cầu vẫn `pending`, đồng thời chặn gửi yêu cầu mới cùng loại. Giao diện không có thao tác sửa lý do yêu cầu đã gửi.
- Ca audit: `test_audit_valid_long_card_reason_can_be_rejected`.
- Hướng sửa: lưu riêng lý do yêu cầu/quyết định hoặc thiết kế giới hạn lưu trữ đủ cho cả hai; bảo toàn lịch sử, không cắt mất nội dung người dùng.

### 3. P2 — Đổi khóa ngày hoạt động có thể làm mất giờ phục vụ của lịch đang chạy

- Nguồn: `app/Services/Spa/CatalogService.php:225–232`, `:300–316`.
- Tái hiện: giờ thứ Hai mặc định chỉ mở 13–17; có ngoại lệ ngày 31/08 mở 08–12. Lịch 10:00 đang phục vụ. Lúc 10:01, đổi khóa ngoại lệ từ 31/08 sang 01/09. Thao tác được lưu, làm ngày 31/08 quay về cấu hình 13–17 trong khi lịch 10:00 vẫn đang chạy.
- Nguyên nhân: kiểm tra trước lưu chỉ xét khóa ngày **mới**; kiểm tra sau lưu bỏ qua lịch đã bắt đầu vì điều kiện `bat_dau_at >= now`.
- Ảnh hưởng: cấu hình giờ không còn bao phủ lịch đã xác nhận/đang phục vụ, trái quy tắc bảo vệ lịch khi sửa giờ.
- Ca audit: `test_audit_changing_hours_key_cannot_invalidate_running_appointment`.
- Hướng sửa: kiểm tra cả phạm vi khóa cũ lẫn mới dưới cùng transaction, bao gồm mọi lịch đang chạy và thời điểm kết thúc thực tế.

### 4. P2 — Trang công khai vẫn giới thiệu gói thuộc nhóm dịch vụ đã ngừng hoạt động

- Nguồn: `app/Controllers/PublicController.php:14` so với `:20`; đối chiếu `CheckoutService::package()`.
- Tái hiện: gói đang bán có dịch vụ còn bật, nhưng nhóm dịch vụ đã tắt. `/goi-the` vẫn hiển thị gói và nút tư vấn; bước chọn gói tư vấn hoặc bán thẻ lại từ chối.
- Nguyên nhân: danh sách gói công khai kiểm trạng thái dịch vụ, thiếu trạng thái nhóm dịch vụ. Hai bước sau đã kiểm cả hai.
- Ảnh hưởng: khách chọn một gói được quảng bá nhưng không thể tiếp tục luồng dự kiến.
- Ca audit: `test_audit_public_package_hides_inactive_service_category`.
- Hướng sửa: dùng cùng điều kiện gói khả dụng cho trang chủ, danh sách công khai, tư vấn và thanh toán.

### 5. P2 vận hành — Chưa có tác vụ tự xử lý lịch hết hạn trên máy hiện tại

- Nguồn: `bin/expire.php`, `BookingService::expire()`; hướng dẫn tại `README.md:254`.
- Kiểm tra ngày 02/11/2026: `Get-ScheduledTask` không tìm thấy task có tên FinSpa hoặc action trỏ đến FinSpa/`bin/expire.php`.
- Mã tự hủy pending hết hạn và tự đánh dấu no-show sau 30 phút chỉ được gọi từ lệnh này; không có lời gọi tương đương trong request web.
- Ảnh hưởng: nếu không có bộ lập lịch bên ngoài, trạng thái hết hạn/no-show không được cập nhật tự động, lượt thẻ giữ có thể chưa được giải phóng và bộ đếm no-show không cập nhật đúng lúc. Endpoint xác nhận vẫn tự chặn lịch chờ đã hết hạn; điều đó không thay thế tác vụ dọn trạng thái.
- File chứng minh task chạy từ 24/10 là bằng chứng lịch sử, không chứng minh task còn tồn tại hôm nay. Chưa kiểm chứng một bộ lập lịch bên ngoài Windows Task Scheduler.
- Hướng xử lý: cấu hình chạy mỗi phút bằng đúng PHP/cấu hình ứng dụng; quan sát lần chạy thực tế, mã kết quả và kiểm tra lại sau khởi động máy. Audit này chưa đăng ký tác vụ mới.

## Ma trận đối chiếu nghiệp vụ

| Nhóm | Phạm vi kiểm tra | Đánh giá trong đợt này |
|---|---|---|
| Đặt lịch online | Chuẩn hóa SĐT, quota/cooldown, mã tra cứu, riêng tư, 2 giờ/30 ngày, xác minh thật | Bộ test hiện có đạt; cơ chế tự hết hạn còn thiếu task vận hành |
| Nhiều dịch vụ | 1–10 mục khác nhau, thứ tự, 20 phút đệm từng dịch vụ, căn mốc 15 phút, một khung mở cửa, tối đa 21:30, quota theo lượt, hủy cả nhóm nguyên tử | 7 bài hiện có đạt; cần sửa lỗi lịch đang chạy ở phát hiện 1 |
| Phân ca và phục vụ | Năng lực, không trùng nhân viên/khách, công suất 5, check-in, bắt đầu/hoàn thành/no-show | Còn phát hiện 1 và 3 |
| Thẻ liệu trình | Cấp sau thanh toán, snapshot, 6 tháng, giữ/trừ/giải phóng lượt, giãn buổi xuyên thẻ, gia hạn một lần +30 ngày, hoàn/thu hồi | Luồng chuẩn và tranh chấp đạt; còn phát hiện 2 |
| Hóa đơn | Dòng dịch vụ đủ điều kiện, không thu trùng lượt thẻ, 99 sản phẩm/dòng, kiểm tồn, snapshot, UUID, vai trò | Không phát hiện lỗi bổ sung trong phạm vi đã đọc/kiểm thử |
| Điều chỉnh/hủy | Thu thêm/hoàn riêng giữ dòng gốc; không hoàn quá số dư; hủy 7 ngày, nhận lại hàng, thẻ chưa từng dùng; hoàn số dư còn lại | HTTP, snapshot, rollback và process concurrency đạt |
| Khuyến mãi | Thời hạn, phạm vi, tối thiểu đơn, trần giảm, quota, phân bổ tiền nguyên | Các ca hiện có đạt |
| Kho/phiếu nhập | Nháp không tăng tồn; xác nhận một lần; trừ bán/hoàn bán; kiểm kê và xuất hư hỏng/hết hạn; quyền quản lý | Các ca hiện có và đối chiếu ledger đạt |
| Danh mục | Xóa 7 loại chưa liên kết, bảo vệ lịch sử/kho; khóa sửa ca/năng lực/gói đã bán | Các ca hiện có đạt; còn phát hiện 3 và 4 |
| Báo cáo | Thu/hoàn đúng ngày thực tế, ledger điều chỉnh, đối chiếu tổng phân loại/daily, tồn và lượt | Các ca báo cáo và dữ liệu mẫu hiện có đạt |
| Quyền/phiên | Quản lý/kế toán/KTV; lễ tân không vào web; scope theo lịch, CSRF, đổi mật khẩu/phiên | Bộ service + HTTP hiện có đạt; không thay thế một cuộc pentest riêng |
| Schema/bảo trì | PHP thuần, MySQL 8.4, 31 bảng, upgrade lặp, bản sao/giữ dữ liệu | Native/schema/copy test đạt; bằng chứng backup của lượt nâng v4 trước đó còn được giữ |

## Kết quả thực chạy

Chạy tuần tự các bộ dùng DB test riêng; không chạy chồng hai bộ cùng database.

| Lệnh/kiểm tra | Kết quả |
|---|---|
| `storage/tools/php84/php.exe tests/run.php` | **126 passed, 0 failed, 1.902 assertions** |
| `storage/tools/php84/php.exe tests/run-business-audit.php` | **0 passed, 5 failed** — lỗi nghiệp vụ đã mô tả, exit 1; không được tính là đạt |
| `storage/tools/php84/php.exe tests/Concurrency/run.php` | Toàn bộ kiểm tra nhiều process MySQL đạt, gồm thu/hoàn/hủy và tạo/hủy nhóm |
| `storage/tools/php84/php.exe bin/check.php` | All checks passed; PHP 8.4/MySQL 8.4/31 bảng/assets/runtime native |
| Lint hai file audit mới, `node --check resources/js/operations.js` | Đạt |
| `git diff --check` | Đạt; Git có thông báo chuyển LF/CRLF ở các file có sẵn thay đổi |

Lần chạy đầu thất bại kết nối vì MySQL/Apache đang dừng. Đã khởi động lại binary/cấu hình hiện có, giữ cổng MySQL 43306 và HTTP 8086/8087, rồi chạy lại thành công. Đây không phải 126 lỗi nghiệp vụ. Không install/seed/reset database ứng dụng.

Các ca audit riêng giữ kỳ vọng hành vi đúng và hiện **cố ý để lộ lỗi đang tồn tại**, không đảo assertion để làm xanh. Runner riêng được ghi rõ để bộ test chuẩn không bị nhầm là đã bao phủ các lỗi này. Khi sửa, cần chuyển các ca đã khắc phục vào bộ regression thường xuyên.

### Đối chiếu dữ liệu ứng dụng chỉ đọc

12 truy vấn tổng hợp không tìm thấy vi phạm: tổng hóa đơn/dòng, khoản thu gốc, số dư tiền âm, tồn so ledger, lượt thẻ so sử dụng, số giữ vượt số còn lại, nhóm trộn khách, nhân viên/khách có nhiều lịch đang chạy, lý do yêu cầu thẻ đang chờ quá dài, lịch tương lai vượt 21:30.

Mẫu thực tế nhỏ: 5 lịch, 3 hóa đơn, 2 khoản thanh toán, 1 thẻ, 7 biến động kho. **Chưa có giao dịch điều chỉnh tiền hoặc hủy hóa đơn trong DB ứng dụng**, nên số 0 ở hai nhóm đó không chứng minh đã được thử ngoài thực tế; bằng chứng hành vi nằm ở DB test.

## Bằng chứng và cách tái hiện

- [Kết quả bộ chuẩn](evidence/business-audit-20261102-tests.txt).
- [Kết quả 5 ca bổ sung](evidence/business-audit-20261102-probes.txt).
- [Process concurrency](evidence/business-audit-20261102-concurrency.txt).
- [Native check](evidence/business-audit-20261102-native.txt).
- [Đối chiếu dữ liệu chỉ đọc](evidence/business-audit-20261102-data.json).
- [Kiểm tra tác vụ Windows hiện tại](evidence/business-audit-20261102-scheduler.json).
- Ca tái hiện: `tests/Feature/BusinessAuditProbeTest.php`, chạy bằng `tests/run-business-audit.php`. Chỉ reset `finspa_phpthuan_test`, có allowlist và khóa cùng bộ test chuẩn.

## Các quyết định cần hiểu đúng khi nghiệm thu

- Giới hạn 21:30 là trần, **không tự kéo dài** giờ đóng cửa đã cấu hình sớm hơn.
- Mỗi dịch vụ có 20 phút đệm; tổng lượt nhiều dịch vụ có cả khoảng căn mốc 15 phút. Đây là quyết định đã chốt, không phải tổng thời gian trị liệu thuần.
- Nhân viên vẫn xác minh, phân công, check-in và phục vụ từng lịch con. Chưa có một thao tác xác nhận/check-in toàn bộ nhóm; có thể xuất hiện nhóm có nhiều trạng thái. Đây là phạm vi triển khai đã ghi trong quyết định hiện hành, không được coi là đã có quy trình nhóm trọn vẹn.
- Báo cáo tổng lịch/trạng thái và tỷ lệ no-show hiện đếm từng lịch con; giới hạn đặt online và bộ đếm chặn khách lại tính theo nhóm. Nếu khách muốn báo cáo theo lượt ghé spa, cần chốt lại đơn vị chỉ tiêu thay vì mặc nhiên coi hai cách đếm là giống nhau.
- Điều chỉnh tiền riêng không tự thay hàng hóa, kho hoặc quyền lợi thẻ. Nếu muốn hoàn tiền đồng thời thu hồi một phần quyền lợi, cần một nghiệp vụ khác được chốt rõ.
- Chưa nghiệm thu Wamp64/máy khách sau reboot, dữ liệu lớn, hoặc vận hành cả ngày. Audit lần này không chạy lại toàn bộ kiểm tra ảnh/responsive của từng trang và không thực hiện giao dịch thật trong DB ứng dụng.

Ưu tiên tiếp theo: sửa phát hiện 1, bảo đảm giải quyết được mọi yêu cầu thẻ hợp lệ, chặn thay đổi giờ làm mất lịch đang chạy; đồng bộ gói công khai và hoàn thiện tác vụ định kỳ trước nghiệm thu.
