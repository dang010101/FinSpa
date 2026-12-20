# Chuyển các bản sửa audit sang FinSpaPHP — 02/11/2026

## Phạm vi và đích Git

Nguồn tham chiếu: Laravel commit `53e186851a5da0a3375b7f6115cc4ddd7ebbb492`. Đích triển khai: PHP 8.4/PDO, `arapat1412/FinSpaPHP/main`, thư mục `D:\Projects1\Luan_Van_STU_PHPTHUAN`. Không dùng kết quả test Laravel để chứng minh PHP thuần. Quy tắc chống nhầm repository: [git-target.md](git-target.md).

## Đã chuyển

- Lịch online: mã 8 ký tự mới/12 ký tự cũ; tra cứu bằng SĐT+mã, dữ liệu tối thiểu; tự hủy trước ít nhất 2 giờ; cooldown/quota và khóa tra cứu lưu DB.
- Log cuộc gọi/xác minh thật, tối đa 2 lần cách 2 giờ; xử lý phủ nhận/số sai/no-show và chặn online. Không tự tạo xác minh lịch cũ.
- Công suất 5 khách kể cả buffer 20 phút; mutex giao dịch bảo vệ lịch/năng lực/nhân sự/giờ hoạt động; giữ lịch sử phân ca; lọc ca trên form.
- Hóa đơn: 99 sản phẩm mỗi dòng, kiểm tồn nháp và khi thu, xóa nháp, yêu cầu hủy và hoàn toàn bộ trong 7 ngày, snapshot đơn vị/khuyến mãi, thu dịch vụ đã dừng sau duyệt phí.
- Khuyến mãi: phạm vi, tối thiểu đơn, trần giảm, quota một lần khi thu.
- Nhà cung cấp/phiếu nhập: nháp không đổi tồn; quản lý xác nhận một lần; xuất hư hỏng/hết hạn, cảnh báo tồn thấp.
- Hồ sơ dị ứng/tình trạng da/trạng thái khách; bổ sung email trống; cảnh báo nghiệp vụ.
- Báo cáo tiền thu/hoàn theo ngày thực tế, trạng thái/no-show, dịch vụ và mỹ phẩm bán thuần.
- Quản lý toàn quyền chức năng; kế toán tiếp nhận và thu tiền; KTV phục vụ lịch được giao; lễ tân không đăng nhập web và phiên cũ bị vô hiệu hóa. Mật khẩu có chữ và số.
- Tư vấn gói từ danh mục: chọn dịch vụ phù hợp, server kiểm gói còn bán và tự tạo nội dung tư vấn.
- Schema v2: 30 bảng/305 cột; upgrade cộng thêm có backup, chạy lặp được. Backup/restore đối chiếu số dòng và hash từ cùng dump.

Chi tiết quyết định: [specification-decisions.md](specification-decisions.md).

## Bằng chứng nâng cấp

Backup schema v1 phục hồi vào DB thử trống: 24/24 bảng khớp manifest số dòng/hash. So sánh các cột gốc của DB ứng dụng sau nâng cấp với backup đã phục hồi: **236 dòng của 24 bảng giữ nguyên**. Nâng cấp lặp lại giữ nguyên dữ liệu gốc. Backup chứa dữ liệu ứng dụng được giữ trong storage/backups, không commit Git.

## Giới hạn

Môi trường kiểm tra là PHP CLI/Apache 8.4.27 và MySQL 8.4.13 riêng; chưa nghiệm thu bằng Apache của Wamp64 trên máy triển khai. Không có payment gateway/SMS/tài khoản khách, không tính giá vốn bình quân. Không có rollback schema tự động; ưu tiên sửa tiến hoặc restore backup đã xác minh.

## Kiểm thử PHP thuần

| Kiểm tra | Kết quả |
|---|---|
| Bộ HTTP/nghiệp vụ/SQL | 105 test đạt, 0 lỗi, 1.517 assertions |
| Tranh chấp MySQL bằng process độc lập | 26 nhóm đạt, gồm slot thứ 5 giữa các KTV khác nhau |
| JavaScript lọc ca | 8 test đạt |
| bin/check.php | PHP syntax, native runtime, assets và DB đạt |
| npm run build | Đạt; còn cảnh báo deprecation Sass từ Bootstrap |
| Cài mới schema v2 trên DB thử trống | Install 30 bảng đạt; 4 kiểm thử schema/copy/booking đạt, 805 assertions |
| Browser PHP cổng 8086 | Trang đặt/tra cứu render; không có console error trên trang tra cứu |

Bằng chứng: [tests](evidence/audit-port-tests.txt), [concurrency](evidence/audit-port-concurrency.txt), [native check](evidence/audit-port-native-check.txt), [summary](evidence/audit-port-verification.json). Bằng chứng v1 ở verification.md giữ để tham chiếu lịch sử, không thay kết quả v2 này.
