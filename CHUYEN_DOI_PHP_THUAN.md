# Bàn giao chuyển FinSpa từ Laravel sang PHP thuần

Ngày chuẩn bị: 24/10/2026. Đây là yêu cầu triển khai cho cuộc trò chuyện mới, chưa phải báo cáo đã chuyển đổi thành công.

Cập nhật theo yêu cầu khách: khách học **PHP thuần**, dùng **Wamp64 chạy localhost** và chưa học Laravel. Người dùng đã chốt **PHP 8.4 và MySQL 8.4**. Vì vậy Wamp64 trên Windows với hai phiên bản này là môi trường bàn giao chính; mọi lựa chọn triển khai bên dưới phải đáp ứng yêu cầu này.

## 1. Mục tiêu và phạm vi được giao

Chuyển **toàn bộ website FinSpa hiện tại** sang PHP thuần để người đã học PHP cơ bản có thể đọc, chỉnh sửa và giải thích mã nguồn. Giữ đầy đủ chức năng, nghiệp vụ, dữ liệu biểu diễn, phân quyền và giao diện hiện có; tạo một ứng dụng chạy độc lập.

Bản bàn giao phải chạy bằng Apache + PHP + MySQL của **Wamp64 trên Windows**, truy cập cục bộ bằng trình duyệt. Không yêu cầu khách cài Docker, WSL, Laravel hoặc giữ một dev server Node/PHP riêng để sử dụng web.

- Nguồn tham chiếu: `D:\Projects1\Luan_Van_STU`.
- Thư mục triển khai và bàn giao: `D:\Projects1\Luan_Van_STU_PHPTHUAN`.
- File yêu cầu này: `D:\Projects1\Luan_Van_STU_PHPTHUAN\CHUYEN_DOI_PHP_THUAN.md`.
- Baseline khi lập tài liệu: nhánh `main`, commit `772b080af1ff943e222e25b3319f3607e22a5c2f`; `git status --short` không có thay đổi. Thư mục đích ban đầu trống trước khi tạo file này.
- Khi bắt đầu, kiểm tra lại hai thư mục và ghi nhận trạng thái thực tế. Nếu nguồn có commit/thay đổi mới, kiểm kê chênh lệch và dùng trạng thái hiện tại làm tham chiếu; không âm thầm bỏ thay đổi mới.
- Người dùng đã yêu cầu triển khai trọn vẹn, không chỉ lập kế hoạch, dựng khung MVC, tạo giao diện mẫu hoặc viết báo cáo khả thi.
- Bản Laravel được giữ nguyên. Chỉ đọc mã nguồn/tài liệu ở nguồn; mọi file triển khai, kế hoạch và báo cáo mới nằm ở đích.

Không bổ sung nghiệp vụ mới: không tài khoản khách hàng, đa chi nhánh, tính lương, AI, cổng thanh toán hoặc gửi SMS/Zalo tự động. Thu tiền/chuyển khoản là nhân viên xác nhận khoản tiền thực tế như bản hiện tại.

## 2. Nguồn sự thật cần khảo sát trước khi viết code

Đọc `AGENTS.md` của nguồn và mọi hướng dẫn áp dụng cho thư mục đích. Ghi kế hoạch chuyển đổi mới ở đích; không sửa kế hoạch cũ của nguồn.

| Nội dung | File/thư mục tại nguồn |
|---|---|
| Cách cài/chạy, tài khoản demo, kiểm thử, backup | `README.md` |
| Kiến trúc, nhất quán dữ liệu, thời gian/tiền | `docs/architecture.md` |
| Đối chiếu nghiệp vụ TC01–TC32 | `docs/acceptance.md` |
| Luồng trình diễn | `docs/demo-guide.md` |
| URL, HTTP method, nhóm bảo vệ và endpoint JSON | `routes/web.php`, `routes/operations.php`, `routes/public-booking.php` |
| Nhận request, lọc bản ghi theo vai trò, phân trang/tìm kiếm | `app/Http/Controllers/` |
| Quy tắc nhập liệu, mật khẩu, middleware | `app/Http/Requests/`, `app/Rules/`, `app/Http/Middleware/` |
| Ma trận quyền và quyền theo tài nguyên | `app/Support/RoleMatrix.php`, `app/Policies/`, `app/Providers/AppServiceProvider.php` |
| Nghiệp vụ thực tế và khóa dữ liệu | Toàn bộ `app/Services/Spa/` |
| Bảng, kiểu dữ liệu, quan hệ, constraint, cast | `database/migrations/`, `app/Models/` |
| Dữ liệu nền, demo và tác vụ định kỳ | `database/seeders/`, `app/Console/Commands/`, `routes/console.php` |
| Layout, component, form, ảnh, JavaScript, CSS | `resources/`, `public/images/`, `public/build/` nếu có |
| Hành vi kiểm thử và các lỗi đã được sửa | `tests/Feature/`, `tests/Concurrency/run.php`, `tests/TestCase.php` |
| Cấu hình và triển khai | `config/`, `bootstrap/app.php`, `docker-compose.yml`, `docker/`, `scripts/` |
| Giấy phép/tài sản bên thứ ba | `THIRD_PARTY_NOTICES.md`, `licenses/`, `docs/ui-assets.md` |

Tài liệu nội bộ có thể chỉ tồn tại trên máy, không nằm trong Git: `.agent/spec/schema-manifest.json`, `.agent/verify_schema.php`, `.agent/reports/verification.md`, `.agent/plans/current.md`, các báo cáo giao diện và hiệu năng. Dùng làm bằng chứng bổ sung nếu có, không biến thành phụ thuộc bắt buộc của bản bàn giao.

Đặc tả DOCX và ERD ở gốc nguồn là tham chiếu nghiệp vụ, nhưng phải giữ cả các sửa lỗi và hành vi đã được bổ sung trong code/tests hiện tại. Không chỉ đọc README rồi suy đoán cách làm. Nếu code, test và đặc tả mâu thuẫn thực sự ảnh hưởng kết quả, ghi rõ bằng chứng và xử lý trước khi chọn một hành vi; không tự bỏ chức năng hoặc tái tạo lỗi cũ.

## 3. Định nghĩa PHP thuần và kiến trúc đích

### 3.1. Quyết định bắt buộc

- Runtime web dùng PHP thuần, PDO MySQL, session PHP và template `.php`.
- Không Laravel, Eloquent, Blade, Artisan, Illuminate hoặc một web framework khác trong luồng chạy. Không giữ bản Laravel bên trong rồi bọc giao diện PHP bên ngoài.
- SQL phải đọc được, dùng prepared statements cho giá trị; tên bảng/cột/sort động dùng danh sách cho phép. Không thay Eloquent bằng một ORM hoặc query builder tự chế lớn.
- MVC đơn giản: controller xử lý HTTP; service giữ nghiệp vụ và ranh giới transaction; repository/truy vấn PDO truy cập DB; view chỉ hiển thị. Có thể gộp lớp nhỏ hợp lý để tránh quá nhiều tầng.
- Không dồn SQL, phân quyền và HTML vào một file; không xây container DI, facade, hệ thống plugin hoặc framework riêng phức tạp.
- Phiên bản đích đã chốt: **PHP 8.4.x và MySQL 8.4.x/InnoDB trên Wamp64**. Không cần hỏi lại người dùng để chọn phiên bản; không tự hạ phiên bản hoặc mở rộng hỗ trợ bản cũ. Kiểm tra môi trường thực tế để xác nhận đang chạy đúng phiên bản này và ghi rõ bản vá đã kiểm chứng.
- Nếu Wamp64 chưa có hoặc chưa chọn PHP 8.4/MySQL 8.4, cung cấp hướng dẫn cài/chọn phiên bản bổ sung và bật extension cần thiết. Không âm thầm bỏ CHECK, transaction hoặc kiểm tra bảo mật để chạy trên bản khác. MariaDB/SQLite không được coi là thay thế tương đương cho MySQL 8.4; xác minh đúng engine đang được chọn trong Wamp64.
- Dùng `DateTimeImmutable`/`DateTimeZone`, BCMath hoặc số nguyên 64 bit được kiểm soát. Xử lý cộng tháng không tràn tháng phải có kiểm thử riêng.
- Ưu tiên autoload PHP nhỏ, dễ đọc và không có dependency PHP runtime bắt buộc để khách chạy bằng Wamp64. Composer được phép cho công cụ phát triển/kiểm thử; nếu thực sự cần thư viện runtime thì giải thích, khóa phiên bản và cung cấp đủ dependency cùng hướng dẫn, không kéo Laravel trở lại.
- Giữ Bootstrap, Chart.js, JavaScript và tài sản cục bộ. Có thể giữ bước build frontend dành cho người phát triển nếu hữu ích; bàn giao sẵn CSS/JS đã build, khách không cần Node/npm/Vite để cài và chạy web. Loại phụ thuộc `laravel-vite-plugin`.
- Dễ học: tên hàm rõ nghĩa, chú thích tiếng Việt tại nghiệp vụ khó, tài liệu giải thích luồng request → controller → service → PDO → view.

### 3.2. Cấu trúc gợi ý

```text
public/                 # document root, index.php, CSS/JS/ảnh công khai
app/Controllers/
app/Services/
app/Repositories/       # khi việc tách truy vấn giúp code dễ đọc
app/Support/            # PDO/transaction, auth, CSRF, validation, time/money
views/                  # layout, partial và các trang PHP
config/
database/               # schema SQL có phiên bản, seed và công cụ chuyển dữ liệu
bin/                    # lệnh cài DB, seed, demo, hết hạn lịch
storage/                # log/session/upload/backup; không đưa secret lên Git
tests/                  # HTTP, nghiệp vụ, cạnh tranh MySQL
docs/
scripts/
.agent/plans/current.md
```

Cấu trúc này là hướng dẫn, không phải lý do để đổi tên bảng, URL hay viết lại nghiệp vụ theo sở thích.

### 3.3. Tích hợp Wamp64 bắt buộc

- Mã nguồn vẫn nằm ở `D:\Projects1\Luan_Van_STU_PHPTHUAN`; cung cấp cấu hình Apache VirtualHost trỏ DocumentRoot vào `D:/Projects1/Luan_Van_STU_PHPTHUAN/public`. Không bắt buộc chuyển cả dự án vào `wamp64/www`.
- Cung cấp mẫu cấu hình Apache, rewrite/front controller, quyền Directory phù hợp và hướng dẫn thao tác trong Wamp64. Mọi đường dẫn phải thay đổi được, không hardcode vị trí cài Wamp của máy người phát triển.
- Có URL cục bộ rõ ràng. Nếu dùng hostname riêng như `finspa-phpthuan.test`, hướng dẫn hosts/VirtualHost; nếu dùng `localhost` với cổng riêng, hướng dẫn cổng và cấu hình tương ứng. Giữ nguyên path nghiệp vụ, kiểm tra URL tài sản và redirect.
- Kiểm tra đúng `php.ini` của Apache và CLI, phiên bản PHP/extension, PDO MySQL, BCMath, Fileinfo, Mbstring và các extension thật sự được dùng. Lệnh CLI phải chỉ rõ cách chọn đúng `php.exe` trong Wamp64 khi PATH có nhiều PHP.
- Kết nối database Wamp64 qua cấu hình local có thể thay đổi host/port/user/password; không dùng hostname service Docker `mysql`. Không giả định root không có mật khẩu và không đổi cấu hình database của ứng dụng khác.
- Cung cấp schema SQL import được bằng phpMyAdmin hoặc MySQL client và công cụ seed/demo PHP. Mật khẩu phải được hash; không chép dữ liệu seed nhạy cảm vào SQL công khai. Hướng dẫn đủ để người học PHP làm theo.
- Tác vụ hết hạn mỗi phút dùng PHP CLI + Windows Task Scheduler, có script/mẫu tác vụ, working directory và khóa chống chạy chồng. Giữ kiểm tra hạn tại endpoint. Khi kiểm chứng, có thể dùng lịch chạy/tiến trình riêng có thể dừng; không phụ thuộc cron Linux hay Artisan.
- Backup/restore dùng công cụ Windows/MySQL của Wamp64, không yêu cầu Docker; xử lý đường dẫn có dấu cách và không lộ mật khẩu trên command line/log.
- Nghiệm thu HTTP và các luồng chính trên Apache của Wamp64. Chạy `php -S` hoặc Docker để hỗ trợ phát triển không thay thế bằng chứng tương thích Wamp64. Không cài lại Wamp, đổi phiên bản đang dùng hoặc sửa cấu hình toàn cục gây ảnh hưởng ứng dụng khác một cách âm thầm; chuẩn bị cấu hình riêng và hướng dẫn thay đổi cần thiết.

## 4. Danh mục chức năng phải giữ

Trước triển khai, lập `docs/migration-parity.md` với **từng route, từng action động, từng danh mục, từng vai trò và luồng nền**, ánh xạ nguồn → đích → kiểm thử → trạng thái. Route tổng quát `{kind}` và `{action}` phải được mở ra thành các mục thật, không chỉ ghi một dòng cho cả nhóm.

### 4.1. Công khai và nhận diện

- Trang chủ, dịch vụ, mỹ phẩm, gói thẻ; lọc và thông tin hiển thị đúng hiện trạng.
- Xem giờ trống, form đặt lịch, gửi yêu cầu, trang xác nhận và mã 12 ký tự.
- Khách không có tài khoản. Trang thành công không biến thành công cụ tra cứu công khai hồ sơ/lịch khách.
- Không lộ giá/tồn mỹ phẩm hoặc thông tin nhân viên, khách, báo cáo mà bản hiện tại đang bảo vệ.
- Giữ tên FinSpa, logo SVG sáng/tối/favicon, phong cách Spa Sen, ảnh dịch vụ/mỹ phẩm/gói, ảnh upload ưu tiên và fallback.
- Giữ ánh xạ đúng 6 ảnh mỹ phẩm, ảnh 400/800 px, `srcset`, `sizes`, alt và trạng thái tải ưu tiên/lazy theo test hiện tại.
- Giữ tiếng Việt, responsive desktop/mobile, menu, modal, phân trang, tìm kiếm, lọc, form báo lỗi/giữ dữ liệu nhập và các trạng thái rỗng/tải/thành công/thất bại.

### 4.2. Đăng nhập và vận hành

- Đăng nhập, đổi mật khẩu lần đầu, đổi mật khẩu, đăng xuất, hết phiên không hoạt động 30 phút; vô hiệu phiên cũ sau đổi/cấp lại mật khẩu.
- Bốn vai trò `quan_ly`, `ky_thuat`, `le_tan`, `ke_toan`. Bảo vệ ở backend và theo bản ghi, không chỉ ẩn menu/nút.
- Dashboard đúng số liệu/quyền, không trả dữ liệu vượt quyền qua HTML hoặc JSON.
- Danh mục: khách hàng, nhân sự, dịch vụ, mỹ phẩm, gói thẻ, khuyến mãi, giờ hoạt động, mẫu ca, phân ca, năng lực, nhóm dịch vụ và nhóm mỹ phẩm.
- Giữ những thao tác thực sự có trong code nguồn, kể cả bật/tắt trạng thái, phiên bản gói, upload ảnh, cấp lại mật khẩu; không tự thêm xóa cứng làm mất lịch sử.
- Không vô hiệu hóa/hạ quyền quản lý hoạt động cuối cùng. Bảo toàn điều kiện cập nhật nhân sự, phân ca và năng lực khi đang có lịch liên quan.
- Lịch hẹn: nhận tại quầy, xác nhận online, phân công/đổi lịch, check-in, bắt đầu, hoàn thành, hủy, không đến, các danh sách/chi tiết và lý do.
- Hóa đơn: tạo nháp, thêm/xóa dòng, khuyến mãi/tính lại, thu tiền, hủy hợp lệ và chứng từ/chi tiết hiện có.
- Thẻ: chuyên biệt/combo, chi tiết quyền lợi, giữ/tiêu lượt, lịch sử, yêu cầu và duyệt/từ chối gia hạn/hoàn lượt/thu hồi.
- Kho: nhập, điều chỉnh, xuất bán, hoàn bán, ledger và đối chiếu tồn.
- Hồ sơ khách, nhật ký trước/sau, báo cáo theo kỳ, biểu đồ, phân loại thực thu và các chỉ số đang có.

### 4.3. Tác vụ và bàn giao

- Lệnh tạo cấu trúc DB, seed chạy lặp an toàn, sinh mật khẩu seed, demo đi qua service, hết hạn lịch và lịch chạy mỗi phút.
- Lệnh hết hạn có khóa chống chạy chồng tương đương; tác vụ nền và kiểm tra tại endpoint cùng bảo đảm lịch quá hạn không được xử lý sai.
- Backup nhất quán, checksum và phục hồi thử vào DB riêng trống; có hướng dẫn và guard tương đương bản gốc.
- Cấu hình mẫu, tài khoản demo riêng, cài sạch, khởi động/tắt hằng ngày, cập nhật và xử lý lỗi thường gặp.

## 5. Các bất biến nghiệp vụ không được làm yếu đi

Đây là danh sách ưu tiên review, không thay thế việc đọc đầy đủ service/tests nguồn.

### 5.1. Dữ liệu, transaction và cạnh tranh

- Giữ đủ 24 bảng nghiệp vụ, tên bảng/cột/khóa, kiểu, độ chính xác, chỉ mục, UNIQUE/FK/CHECK, JSON và timestamp theo migrations hiện tại. Bảng hỗ trợ kỹ thuật nếu cần phải giải thích riêng. Đối chiếu manifest 200 trường nếu file có sẵn và kiểm tra lại trên schema thực tế.
- Giữ MySQL connection `READ COMMITTED`, timezone UTC và chế độ SQL thích hợp; kiểm tra thật trên kết nối đích.
- Giữ đúng kiểu dữ liệu khi đọc qua PDO: boolean/ID/count, DECIMAL dạng chuỗi chính xác, JSON, null và timestamp. Không để khác biệt cast giữa Eloquent/Query Builder/PDO làm sai so sánh strict, kiểm tra trạng thái hoặc tính tiền.
- Giữ transaction, rollback, thứ tự khóa, retry deadlock có giới hạn như nguồn. Luồng lịch/thẻ/hóa đơn theo thứ tự khách → phân ca tăng dần → thẻ/chi tiết tăng dần → hóa đơn → sản phẩm tăng dần → bản ghi con.
- Luồng sửa năng lực/nhân sự có khóa cha riêng: đọc code nguồn, giữ đồng bộ với confirm/start; không áp máy móc một thứ tự chung gây khóa ngược. Đọc lại trạng thái sau khi chờ khóa.
- Thiết kế transaction helper xử lý được lời gọi service lồng nhau hiện có: dùng cùng kết nối, savepoint/độ sâu khi cần; chỉ retry ở ranh giới phù hợp. Không commit sớm và không retry một phần đã gây tác dụng phụ.
- Giữ chống gửi lặp bằng UUID/UNIQUE, một khoản thu và một khoản hoàn/hóa đơn, một thẻ/dòng mua, khóa kho `sale:<id>` và `void:<id>`.
- Không mô phỏng khóa bằng biến PHP hoặc chỉ tắt nút frontend. Rate limiter và khóa tác vụ phải an toàn giữa nhiều request/process.

### 5.2. Lịch hẹn

- Chuẩn hóa số điện thoại Việt Nam +84/0, đúng 10 chữ số, không tạo trùng hồ sơ khi hai process cùng gửi.
- Bước 15 phút; online trước ít nhất 2 giờ và tối đa 30 ngày; giữ giới hạn theo điện thoại/IP và chính xác các điều kiện ở nguồn.
- Online pending không tự giữ kỹ thuật viên hoặc lượt thẻ. Hạn chờ theo nguồn, gồm mốc sớm hơn giữa giờ hẹn và thời điểm tạo +4 giờ.
- Khoảng giữ chỗ `[bắt đầu, kết thúc)` gồm thời lượng dịch vụ +20 phút; xét giờ mở cửa, nghỉ, cuối ca, năng lực và tất cả phân ca của cùng kỹ thuật viên.
- Chống trùng khách, trùng nhân viên; giãn buổi đúng dịch vụ, xuyên thẻ, cả lịch tương lai, đúng cách dùng snapshot và thời điểm neo ở nguồn.
- Check-in ở đúng biên 15 phút; lịch đã check-in không tự bị đánh no_show sai. Giữ quy tắc quá hạn khi scheduler chưa chạy.
- Bắt đầu/hoàn thành đúng trạng thái, đúng nhân viên được phân công; hoàn thành sớm vẫn giữ suất đến mốc gốc hoặc 5 phút sau hoàn thành, lấy mốc lớn hơn.
- Giữ snapshot lịch đã xác nhận khi danh mục bị tắt theo đúng hành vi hiện tại; không tự hủy lịch hợp lệ vì danh mục thay đổi.

### 5.3. Tiền, hóa đơn và kho

- VND nguyên `DECIMAL(15,0)`, tối đa `999999999999999`. Không tính tiền bằng float. Tính giá/tổng trên server, không tin số tiền client.
- Giảm giá half-up; chia phần giảm theo phần dư lớn nhất, hòa ưu tiên mã dòng nhỏ. Kiểm thử số lớn và vượt giới hạn.
- Chỉ thu dịch vụ đủ điều kiện; lịch đã trừ lượt thẻ không bị thu tiền dịch vụ lần nữa.
- Phương thức tiền mặt/chuyển khoản/không thu phải khớp tổng tiền như nguồn. Không thực hiện chuyển khoản thật.
- Thu tiền, xuất kho, cấp thẻ và chuyển trạng thái nằm trong transaction thống nhất; lỗi ở bước sau phải hoàn tác toàn bộ.
- Hóa đơn paid không sửa trực tiếp; chỉ hủy toàn bộ khi đủ điều kiện. Một khoản hoàn, hoàn kho một lần, giữ lịch sử và liên kết hóa đơn thay thế như nguồn.
- Kho giữ ledger, không sửa trực tiếp tồn để né điều kiện hoặc làm kiểm thử đạt.

### 5.4. Thẻ liệu trình và hồi quy quan trọng

- Tách danh mục gói với quyền lợi đã bán; snapshot đã cấp bất biến, gói đã bán chỉ thay đổi theo phạm vi code cho phép, thay thành phần phải tạo phiên bản mới.
- Lượt khả dụng = lượt còn lại − held, tính riêng từng dịch vụ. Chỉ completed mới tiêu lượt; cancel/no_show giải phóng; gửi lại không trừ hai lần.
- Hạn gốc = thời điểm thanh toán +6 tháng theo lịch Việt Nam, không tràn tháng; tại đúng hạn đã hết hiệu lực. Giữ tình huống bắt đầu hợp lệ trước hạn và hoàn thành sau hạn như test hiện có.
- Gia hạn chỉ một lần, còn lượt, chưa thu hồi, yêu cầu và duyệt trước hạn gốc; hạn mới = hạn gốc +30 ngày, không tăng lượt.
- Hoàn lượt sửa sai phải đúng quyền quản lý, liên kết consumed gốc và không cộng lặp. Thẻ từng consumed vẫn không đủ điều kiện hủy giao dịch bán dù đã hoàn lượt.
- Thu hồi thẻ chỉ ảnh hưởng lịch thực sự còn dùng thẻ đó. Lịch đã chuyển sang trả tiền phải giữ nguyên, kể cả đang phục vụ.
- Lịch confirmed thật sự giữ thẻ bị thu hồi được hủy/giải phóng đúng nguồn; lịch in_progress thật sự dùng thẻ phải chặn thu hồi và rollback.
- Sửa/tắt/chuyển nhân viên hoặc dịch vụ của năng lực có lịch confirmed/in_progress liên quan phải từ chối 409 và giữ nguyên dữ liệu; không chặn nhầm dịch vụ khác hoặc lịch completed.
- Kiểm thử các cạnh tranh sửa năng lực với confirm/start và thu hồi với đổi thanh toán theo cả hai thứ tự khóa như harness nguồn.

### 5.5. Thời gian, báo cáo và nhật ký

- Lưu UTC `DATETIME(6)`, nhập/hiển thị `Asia/Ho_Chi_Minh`; giờ hoạt động/phân ca là giờ địa phương.
- Thực thu = thu theo ngày thu − hoàn theo ngày hoàn; không xóa thu khỏi kỳ cũ và không trừ hoàn hai lần.
- Phân loại dịch vụ/mỹ phẩm/mua thẻ dựa trên tiền thuần từng dòng, cùng điều kiện ngày ở nguồn; giữ đủ chỉ số khách/lượt/thẻ/kho.
- Audit giữ tác nhân, trước/sau và request ID; không ghi mật khẩu, token hoặc secret vào log.

## 6. Bảo vệ HTTP, phiên và dữ liệu

- `password_hash`/`password_verify`, bảo toàn tương thích hash hiện có khi nhập dữ liệu. Mật khẩu mới tối thiểu 10 ký tự và giới hạn 72 byte theo hành vi bcrypt nguồn; không chấp nhận bí danh do cắt ngắn.
- Chuẩn hóa tên đăng nhập trim/lowercase; giới hạn đăng nhập sai 5 lần theo tài khoản/IP và thời hạn ở nguồn.
- Regenerate session ID sau đăng nhập/đổi mật khẩu, hủy khi đăng xuất; kiểm tra trạng thái tài khoản/quyền và dấu phiên mật khẩu ở các request bảo vệ.
- Phiên của hai ứng dụng phải có tên cookie và đường lưu riêng để chạy cùng localhost không đá phiên nhau. `HttpOnly`, `SameSite` và `Secure` theo môi trường phù hợp.
- CSRF cho mọi thao tác thay đổi trạng thái, kể cả đăng nhập; không thay POST bằng GET. Escape HTML tại view; validation backend đầy đủ.
- Giữ URL/HTTP method/field/form contract, tên route tương đương cho JS, payload JSON `data/message/errors`, status và redirect theo nguồn. Giữ endpoint health `/up` hoặc tương đương có tài liệu nếu công cụ vận hành dùng.
- Upload JPG/JPEG/PNG/WebP tối đa 5 MB theo nguồn; kiểm tra extension, MIME/nội dung, tên ngẫu nhiên, đường dẫn an toàn, không thực thi file upload.
- Document root là `public/`; `.env`, config nhạy cảm, source, session, log và backup không được phục vụ qua HTTP. Chỉ phần upload công khai hợp lệ được ánh xạ.
- Thông báo lỗi tiếng Việt an toàn; không lộ stack trace/SQL/credentials. Không loại bỏ hoặc làm nhẹ các kiểm tra quyền để demo chạy được.

## 7. Cô lập nguồn và dữ liệu

- Không sửa, reset, clean, di chuyển hoặc xóa nội dung nguồn; không dừng/recreate container nguồn hoặc sửa mật khẩu/dữ liệu nguồn để phục vụ kiểm thử.
- Không chép nguyên `.git`, `.env`, vendor, node_modules, cache, log, session, backup hay dữ liệu runtime của nguồn sang đích. Chép có chọn lọc tài sản cần thiết; giữ giấy phép.
- Nếu cần chạy Laravel để so sánh tự động, dùng bản tham chiếu cô lập và database/volume riêng; tránh chạy test hoặc lệnh cache trên ứng dụng nguồn đang sử dụng.
- Mặc định tạo DB đích `finspa_phpthuan`, test `finspa_phpthuan_test`, phục hồi thử `finspa_phpthuan_restore_test`, credentials mới. Không kết nối test vào `spa_test` của nguồn.
- Wamp64 là môi trường chính. Chọn VirtualHost/cổng trống và DB riêng, không chiếm cổng hay thay đổi DB của nguồn. Docker chỉ được dùng tùy chọn để hỗ trợ phát triển/so sánh; nếu dùng phải có project/volume/network/image riêng, không giữ `name: spa-management` hoặc hardcode image của nguồn. Bản bàn giao và quy trình cài/chạy/backup không phụ thuộc Docker.
- Tạo dữ liệu seed/demo riêng ở đích. Bảo toàn mật khẩu đã đổi khi seed chạy lại; không tự sinh phân ca hằng ngày ngoài lệnh demo rõ ràng.
- Đối chiếu seed hiện tại: 8 dịch vụ, 20 gói, 7 nhân sự, 32 năng lực, 7 dòng giờ hoạt động, 3 mẫu ca; kho khởi tạo qua ledger. Đây là baseline khảo sát, phải xác minh lại nếu nguồn đã thay đổi.
- Cung cấp đường nhập bản sao dữ liệu 24 bảng và ảnh upload hiện tại nếu người dùng cần: giữ ID, hash, số tiền, trạng thái, snapshot, lịch sử và timestamp; kiểm tra schema/checksum và chỉ ghi vào đích. Không mặc định chép dữ liệu riêng tư thật hoặc tự đổi thông tin đăng nhập nguồn.
- Script test/reset/import/restore phải kiểm tra đúng server/database đích và từ chối database nguồn, kể cả nguồn/đích cấu hình nhầm cùng DB. Các lệnh xóa dữ liệu test phải có allowlist test rõ ràng. Restore chỉ vào DB phục hồi thử trống.
- Không ghi secrets trong prompt worker, kế hoạch hoặc báo cáo. Cấu hình đích dùng mẫu sạch và secret mới; không in file `.env` ra log.

## 8. Cách tổ chức thực hiện

1. **Khảo sát và baseline:** đọc hướng dẫn, status, routes/services/policies/schema/tests/tài sản. Tạo ma trận parity và kế hoạch `.agent/plans/current.md` ở đích. Ghi command kiểm thử thật đã tìm được; không nhận kết quả cũ là kết quả hiện tại.
2. **Nền tảng:** xác minh PHP 8.4/MySQL 8.4 của Wamp64, cấu hình Apache riêng/document root/router, PDO/transaction, time/money, auth/session/CSRF/validation/error handler, schema/seed và môi trường test cô lập.
3. **Danh mục và công khai:** chuyển toàn bộ layout/component, tài sản, danh mục, nhân sự/năng lực/phân ca và các trang công khai; giữ chức năng thật thay vì nút giả.
4. **Lịch hẹn:** availability, tạo/xác nhận/đổi/check-in/start/complete/cancel/no_show, tác vụ hết hạn và quyền theo bản ghi.
5. **Tiền, thẻ và kho:** chuyển services với transaction/lock/idempotency đúng thiết kế; báo cáo, audit và dashboard.
6. **Vận hành và chuyển dữ liệu:** CLI/SQL, demo, Windows Task Scheduler, backup/restore bằng công cụ Wamp64, tài liệu cài/chạy/cập nhật, bảo toàn thông tin giấy phép.
7. **Kiểm chứng tích hợp:** đối chiếu toàn bộ parity, kiểm thử nghiệp vụ/cạnh tranh/HTTP/giao diện và sửa lỗi; báo cáo kết quả thật.

Codex sở hữu kiến trúc, schema, security, transaction/concurrency, review và validation cuối. Theo `AGENTS.md` nguồn, mặc định giao các phần triển khai đã chốt và có ranh giới rõ cho **một Command Code worker tại một thời điểm**, chạy từ thư mục đích:

```powershell
cmdc -p "<NHIEM_VU_GIOI_HAN_KHONG_CO_SECRET>" -m deepseek/deepseek-v4.1-flash --max-turns 30 --trust --yolo --tools-all --no-auto-update
```

Giữ đủ `--trust --yolo --tools-all`; người dùng đã cho phép chế độ này trong hướng dẫn dự án. Worker phải nhận plan path, file ownership, interface, exclusions, tiêu chí đạt và lệnh kiểm tra liên quan; không gửi toàn bộ lịch sử chat. Ràng buộc rõ không ghi vào nguồn/DB nguồn. Nếu đích không có `AGENTS.md`, tạo hướng dẫn phù hợp cho bản PHP thuần và quy trình này, không sao chép mù quáng lệnh Laravel.

Không chấp nhận báo cáo worker làm bằng chứng. Codex tự đọc diff và file mới, chạy kiểm chứng. Một vấn đề tối đa hai lượt worker: lần đầu và một sửa lỗi có bằng chứng; sau đó tiếp quản. Nếu worker hiện tại không dùng được, thử command đủ quyền một lần, ghi lỗi thực tế và tiếp tục trực tiếp khi khả thi. Không dừng việc chỉ vì worker lỗi.

Giữ kế hoạch và trạng thái cập nhật để tiếp tục qua nhiều lượt/context. Không kết thúc ở kế hoạch hoặc bản dựng một phần. Chỉ hỏi người dùng khi có quyết định nghiệp vụ chưa xác định thật sự hoặc cần hành động vượt phạm vi; không xin lại quyền cho các bước chuyển đổi, chạy thử và sửa lỗi ở đích đã được giao. Không commit/push/deploy hoặc đưa ứng dụng ra Internet nếu chưa được yêu cầu.

## 9. Kiểm chứng bắt buộc và bằng chứng

### 9.1. Tự động

- Chuyển test theo **hành vi**, gồm TC01–TC32, FoundationTest, ProductImageTest và mọi regression hiện có. Không xóa hoặc nới kỳ vọng chỉ vì thay framework.
- Test runtime đích không bootstrap Laravel hay đọc source Laravel ở đường dẫn tuyệt đối. Nếu cần PHPUnit, dùng như dev dependency độc lập.
- HTTP test thực sự đi qua router/middleware/session/CSRF/validation/authorization; không chỉ gọi service rồi tuyên bố đã kiểm tra HTTP.
- Kiểm tra 4 vai trò, tài khoản inactive/forced password, session cũ, lỗi quyền từng bản ghi, payload private và upload bất hợp lệ.
- Harness cạnh tranh phải dùng nhiều process/kết nối MySQL độc lập, có barrier và quan sát chờ khóa khi nguồn yêu cầu. Giữ toàn bộ nhóm race cũ và các regression bổ sung; không thay bằng gọi tuần tự hoặc SQLite.
- Test DB chỉ trong DB test riêng; không chạy hai suite dùng chung DB test cùng lúc. Script bắt buộc fail exit code khi assertion/worker con thất bại hoặc timeout.
- Đối chiếu schema 24 bảng và các ràng buộc, seed chạy lại không đổi mật khẩu/nhân đôi, ledger khớp tồn, backup/restore checksum, nhập dữ liệu thử trên bản sao.
- Chạy syntax/lint/check dependency và build thực sự áp dụng cho bản PHP thuần. Kiểm tra còn `Illuminate`, `artisan`, directive Blade, helper Laravel hoặc đường dẫn nguồn trong runtime hay không, rồi phân loại mọi kết quả; tài liệu so sánh nguồn có thể nhắc tên này.
- Ghi rõ các lệnh có thật trong README đích. Không mang nguyên `php artisan test`, `view:cache` hay Pint của nguồn sang rồi coi là kiểm chứng bản mới.
- Kiểm tra schema/transaction/cạnh tranh trên đúng MySQL đích và HTTP trên Apache của Wamp64; ghi phiên bản PHP Apache/CLI, MySQL và extension. Test thành công trong Docker không tự chứng minh đã chạy được trên Wamp64.

### 9.2. Giao diện và luồng người dùng

- Khi môi trường cho phép, mở trình duyệt ở khoảng 375/768/1440 px, kiểm tra public/login/admin, menu/modal/form/phân trang/chart, ảnh/CSS/JS, console và request lỗi.
- Thử các vai trò trên fixture riêng: đặt online → xác nhận → phục vụ; hóa đơn → thu tiền → cấp thẻ/xuất kho; dùng thẻ/gia hạn; hủy hợp lệ/không hợp lệ; báo cáo và audit.
- Chụp màn hình đích để đối chiếu giao diện và ghi vị trí bằng chứng. Không thay đồng hồ của app đang dùng hoặc sửa dữ liệu nguồn để vượt điều kiện thời gian.
- Tách rõ test tự động, thao tác browser và phần chưa kiểm tra. Không tuyên bố đạt 100% từ việc trang chủ trả HTTP 200.

### 9.3. Khi có giới hạn môi trường

Tự tìm runtime/công cụ sẵn có, ưu tiên môi trường cô lập khi cần. Nếu thiếu Wamp64 hoặc PHP 8.4/MySQL 8.4, tiếp tục chuyển đổi và chuẩn bị cấu hình/hướng dẫn cài đúng phiên bản đã chốt, nhưng ghi rõ chưa nghiệm thu môi trường đích; không hỏi lại lựa chọn phiên bản. Nếu không chạy được MySQL/browser/build vì thiếu điều kiện bên ngoài, ghi chính xác bước bị chặn và tác động, hoàn thành phần còn lại có thể làm; không thay kết quả bằng phỏng đoán và không đánh dấu hoàn tất những tiêu chí chưa chứng minh.

## 10. Điều kiện bàn giao hoàn tất

- [ ] Đích chạy độc lập sau cài sạch; có source/schema/seed/assets/test/tài liệu, không cần nguồn Laravel, Artisan hoặc vendor nguồn.
- [ ] Chạy bằng Apache + PHP 8.4.x + MySQL 8.4.x trên Wamp64, có cấu hình VirtualHost/rewrite và SQL import; người nhận không cần Docker/WSL/Node/npm/Laravel để cài/chạy. Ghi rõ phiên bản bản vá đã kiểm chứng.
- [ ] Mọi route/action/danh mục/vai trò/luồng nền đã được đối chiếu trong `docs/migration-parity.md`, không có placeholder, TODO nghiệp vụ hoặc mock thay chức năng thật.
- [ ] Giữ giao diện và toàn bộ nghiệp vụ; test chức năng, HTTP và cạnh tranh tương đương đạt trên MySQL.
- [ ] Schema/ràng buộc/time/money/lock/idempotency/rollback, quyền từng bản ghi và các regression quan trọng có bằng chứng.
- [ ] Dữ liệu seed/demo riêng, script chuyển bản sao dữ liệu, backup/restore và chống ghi nhầm DB nguồn được kiểm chứng.
- [ ] `README.md` đích hướng dẫn Wamp64 từ bật dịch vụ, cài/chọn PHP 8.4 và MySQL 8.4, cấu hình local, import DB/seed đến mở web; có lệnh PowerShell chính xác cho test/demo/expire/Task Scheduler/backup/restore/cập nhật, đường dẫn PHP/MySQL có thể thay đổi và document root `public/`.
- [ ] Có `docs/architecture.md`, `docs/acceptance.md`, `docs/demo-guide.md`, `docs/migration-parity.md`, `docs/verification.md`, hướng dẫn đọc code và giải thích PDO/MVC/quy tắc khó cho người học.
- [ ] Mọi file mới được review; ứng dụng/dữ liệu/container nguồn giữ nguyên; báo cáo phân biệt kết quả đạt, lỗi có sẵn và giới hạn chưa kiểm tra.

Kết quả trả người dùng phải nêu thư mục bàn giao, cách chạy và tài khoản/mật khẩu lấy ở đâu mà không lộ secret, kiểm tra đã chạy, bằng chứng parity và phần chưa đạt nếu có. Không tuyên bố hoàn tất toàn bộ khi còn chức năng thiếu hoặc gate bắt buộc chưa chạy.

## 11. Prompt để dán vào cuộc trò chuyện Codex mới

Mở Codex với workspace `D:\Projects1\Luan_Van_STU_PHPTHUAN`, rồi gửi nguyên prompt sau:

```text
Hãy thực hiện chuyển đổi toàn bộ website FinSpa từ Laravel sang PHP thuần, giữ đầy đủ mọi chức năng, nghiệp vụ, phân quyền, giao diện và tài sản hiện tại.

Khách chỉ học PHP thuần và dùng Wamp64 trên Windows chạy localhost, chưa học Laravel. Đây là môi trường bàn giao bắt buộc: Apache + PHP 8.4.x + MySQL 8.4.x/InnoDB của Wamp64. Tôi đã chốt hai phiên bản này, không cần hỏi lại. Khách không cần Docker/WSL/Node/npm/Laravel để cài và chạy website. Tổ chức code đơn giản, dễ đọc cho người học PHP, không xây framework riêng phức tạp.

Đọc toàn bộ file yêu cầu trước khi làm:
D:\Projects1\Luan_Van_STU_PHPTHUAN\CHUYEN_DOI_PHP_THUAN.md

Nguồn tham chiếu chỉ đọc:
D:\Projects1\Luan_Van_STU

Thư mục triển khai và bàn giao:
D:\Projects1\Luan_Van_STU_PHPTHUAN

Hãy khảo sát code/tests/routes/schema/policies thực tế, kiểm tra trạng thái cả hai thư mục, rồi lập kế hoạch ở đích và triển khai đến khi có ứng dụng PHP thuần chạy độc lập. Dùng PHP + PDO MySQL + MVC đơn giản + template PHP; không Laravel/Illuminate/Eloquent/Blade/Artisan hoặc web framework thay thế trong runtime. Dùng đúng PHP 8.4.x và MySQL 8.4.x; kiểm tra phiên bản thực tế, hướng dẫn cài/chọn đúng phiên bản trong Wamp64 nếu cần, không tự hạ phiên bản. Giữ toàn bộ nghiệp vụ và giao diện hiện tại. Không chỉ dừng ở kế hoạch, bộ khung, vài màn hình hoặc báo cáo phân tích.

Không sửa nguồn, dữ liệu, secret hay container nguồn. Dùng database/test/restore, volume, cổng và session riêng; không sao chép .env hoặc dữ liệu riêng tư thật. Giữ đủ transaction/khóa/READ COMMITTED/idempotency, quy tắc thời gian-tiền, mọi regression, kiểm tra quyền theo bản ghi và toàn bộ TC01–TC32. Tạo ma trận đối chiếu từng chức năng và chuyển bộ kiểm thử/harness MySQL nhiều process sang đích. Chạy kiểm chứng thật, kiểm tra UI khi khả thi và ghi rõ mọi giới hạn.

Cung cấp mẫu Apache VirtualHost trỏ vào thư mục public của đích, rewrite, cấu hình database Wamp64, schema SQL import bằng phpMyAdmin/MySQL, seed/demo, CSS/JS build sẵn, tác vụ PHP CLI qua Windows Task Scheduler và backup/restore không cần Docker. Nghiệm thu qua Apache Wamp64; nếu chưa có môi trường này phải ghi rõ chưa kiểm chứng, không lấy Docker/php -S làm bằng chứng thay thế.

Đọc AGENTS.md nguồn và các hướng dẫn áp dụng cho đích; giữ quy trình Codex thiết kế/review/kiểm chứng và Command Code triển khai các task đã chốt. Command Code dùng deepseek/deepseek-v4.1-flash với đủ --trust --yolo --tools-all --no-auto-update, một worker mỗi lần; nếu worker không dùng được thì ghi lỗi và tiếp tục trực tiếp theo quy tắc trong tài liệu. Không coi báo cáo worker là bằng chứng đạt.

Tôi đã giao triển khai đầy đủ ở thư mục đích. Hãy chủ động tiếp tục các bước cần thiết, cập nhật kế hoạch để có thể tiếp nối qua nhiều lượt, không hỏi lại quyền cho công việc đã giao. Chỉ hỏi khi có quyết định nghiệp vụ chưa thể xác định hoặc hành động vượt phạm vi. Không push/deploy. Bàn giao source, schema/seed/demo, assets, CLI/scheduler, backup/restore, hướng dẫn cài-chạy-đọc code và báo cáo kiểm chứng. Chỉ đánh dấu hoàn tất khi các tiêu chí trong file yêu cầu đã được đáp ứng; nếu còn bị chặn thì nêu chính xác phần còn thiếu.
```
