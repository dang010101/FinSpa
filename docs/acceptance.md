# Đối chiếu TC01–TC32

> Cập nhật 02/11/2026: phần dưới lưu bằng chứng baseline trước audit. Schema hiện tại là v2/30 bảng; xem [bàn giao audit](port-audit-remediation.md) và [quyết định hiện hành](specification-decisions.md).


Các bài kiểm thử dùng PHP thuần, PDO/MySQL 8.4; không bootstrap framework hoặc đọc đường dẫn Laravel. `tests/run.php` chạy tuần tự và khóa DB test, HTTP thật qua Apache ở cổng 8087. `tests/Http/public/index.php` chỉ thuộc VirtualHost kiểm thử riêng, nằm ngoài document root bàn giao. Không có bypass CSRF trong ứng dụng.

| Mã | Bằng chứng trong tests/Feature/BusinessRulesTest.php và kiểm thử bổ sung |
|---|---|
| TC01 | Chuẩn hóa điện thoại; R: hai process cùng hồ sơ chỉ một khách |
| TC02 | HTML mỹ phẩm không giá/tồn; khách/báo cáo bảo vệ; URL công khai không tra cứu PII |
| TC03 | Service + HTTP quyền vai trò và bản ghi; HttpParityTest thử đủ bốn vai trò; FoundationTest đối chiếu RoleMatrix |
| TC04 | Giữ 65 phút và mốc tiếp theo 10:15 |
| TC05 | Khoảng nửa mở, đúng biên 10:05 và trước biên một giây |
| TC06 | Cuối ca/nghỉ trưa không đủ thời gian |
| TC07 | Mọi kỹ thuật viên đang hoạt động phục vụ tất cả dịch vụ đang hoạt động; nhân sự ngừng hoạt động bị từ chối |
| TC08 | Trùng suất bị từ chối; R: hai process một suất chỉ một confirmed |
| TC09 | Giãn buổi xuyên thẻ, xét cả lịch tương lai |
| TC10 | Khách không trùng giờ; nhóm ba khách cần ba kỹ thuật viên |
| TC11 | Check-in đúng 15 phút; đã đến không tự no_show |
| TC12 | Hoàn thành sớm giữ suất đến mốc gốc |
| TC13 | Pending hết hạn bị chặn ngay tại endpoint dù scheduler chưa chạy |
| TC14 | Không dùng chéo quyền lợi dịch vụ trong combo |
| TC15 | Lượt cuối không held hai lần; R: process thật |
| TC16 | Hủy/không đến giải phóng held, không giảm lượt |
| TC17 | Gửi hoàn thành lặp chỉ tiêu một lượt |
| TC18 | Gói đã bán bất biến; R: sửa gói tranh checkout giữ snapshot thống nhất |
| TC19 | 31/08 +6 tháng = 28/02; FoundationTest thêm năm nhuận và microsecond |
| TC20 | Gia hạn đúng hạn gốc +30 ngày, một lần, không tăng lượt |
| TC21 | Duyệt tại hạn gốc bị chặn, pending không đổi |
| TC22 | HTTP yêu cầu/duyệt/từ chối; R: hai yêu cầu và hai duyệt chỉ một thay đổi |
| TC23 | Thu lặp UUID một khoản thu/một thẻ; R và HTTP thật |
| TC24 | Thiếu tồn rollback; R: hai hóa đơn tranh tồn cuối |
| TC25 | Lỗi xuất kho sau cấp thẻ rollback cả thẻ/thu/trạng thái |
| TC26 | Lịch tiêu lượt thẻ không được thêm dòng thu dịch vụ |
| TC27 | Half-up, phần dư lớn nhất, hòa theo ID, số lớn/vượt trần |
| TC28 | Hủy lặp một hoàn, hoàn kho một lần, thẻ bị thu hồi; R và HTTP thật |
| TC29 | Từng consumed không được hủy giao dịch mua dù đã hoàn lượt |
| TC30 | Thu 31/10 và hoàn 02/11 ghi hai kỳ, phân loại hoàn đúng tiền thuần |
| TC31 | Hoàn sửa sai chỉ quản lý, gửi lặp không tăng lượt lần hai |
| TC32 | Install DB trống; Foundation seed lặp; DataCopy roundtrip; backup/restore MySQL client + 24 checksum |

Các regression nguồn được giữ nguyên tên và kỳ vọng: bắt đầu hợp lệ hoàn thành sau hạn thẻ; thu hồi giữ nguyên lịch đã đổi sang tiền; chặn/rollback lịch đang thật sự dùng thẻ. Harness giữ các nhóm race với barrier, nhiều kết nối và quan sát chờ khóa. SQL quan sát chờ khóa chấp nhận tên bảng có/không có backtick vì bản PDO viết SQL trực tiếp.

FoundationTest giữ tám hành vi nguồn: seed, trim/lowercase/forced password, inactive, rate limit, đổi mật khẩu/phiên cũ, CSRF thật, alias bcrypt dài và ma trận bốn vai trò. ProductImageTest giữ sáu hành vi và các kỳ vọng ảnh 400/800/srcset/sizes/alt/lazy/priority/upload/fallback. HttpParityTest bổ sung đủ 11 danh mục tạo/sửa, mọi action lịch và luồng HTTP online → phục vụ → hóa đơn → thu → cấp thẻ/xuất kho → hủy/hoàn; kiểm tra bảo vệ DB/phiên/private files nằm trong các bài bổ sung.

Không coi kiểm thử service là bằng chứng browser. Xem `verification.md` cho lệnh, môi trường, số bài/assertion thực chạy, lỗi đã sửa và phần chưa nghiệm thu Wamp64.
