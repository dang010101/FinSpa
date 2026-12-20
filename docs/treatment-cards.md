# Thẻ liệu trình

Nhấn **Thẻ liệu trình** trong menu quản trị để mở các mục con.

| Chức năng | Quản lý | Lễ tân |
| --- | --- | --- |
| Danh mục loại thẻ | Xem, tạo, cập nhật | Chỉ xem |
| Thẻ đã cấp | Bán, cấp, tra cứu | Bán, cấp, tra cứu |
| Lịch sử sử dụng | Xem, đề nghị hoàn lượt | Xem, đề nghị hoàn lượt |
| Yêu cầu gia hạn | Tiếp nhận, duyệt, từ chối | Tiếp nhận |
| Lịch sử điều chỉnh | Tra cứu, duyệt/từ chối và đề nghị gia hạn/hoàn lượt/thu hồi | Tra cứu và theo dõi kết quả duyệt |

## Quy trình

- **Bán/cấp thẻ:** tạo hóa đơn, thêm gói thẻ và thanh toán. Thẻ chỉ được cấp khi thanh toán thành công.
- **Tiếp nhận gia hạn / hoàn lượt:** Lễ tân hoặc Quản lý gửi yêu cầu tại chi tiết thẻ (hoặc chọn `Đề nghị hoàn buổi` từ lịch sử sử dụng để điền sẵn thông tin). Mọi yêu cầu gia hạn và hoàn lượt đều ở trạng thái chờ để Quản lý xác nhận duyệt hoặc từ chối.
- **Thu hồi thẻ:** Chỉ Quản lý gửi yêu cầu và quyết định duyệt/từ chối tại chi tiết thẻ hoặc lịch sử điều chỉnh. Các lần sử dụng và quyết định được giữ để đối chiếu.

## Ràng buộc hiện có được giữ nguyên

Dấu * ở quyền Quản lý trong ảnh yêu cầu không có chú thích. Triển khai giữ các quy tắc nghiệp vụ đang áp dụng:

- Gia hạn tối đa một lần, thêm 30 ngày; thẻ còn lượt và chưa đến hạn gốc khi tiếp nhận và duyệt.
- Hoàn buổi chỉ dành cho lượt đã trừ, lịch đã hoàn thành và chưa có chứng từ thu tiền dịch vụ; không hoàn lại cùng lượt hai lần và không áp dụng với thẻ đã thu hồi.
- Không thu hồi thẻ đang phục vụ. Thu hồi giải phóng lượt đang giữ và hủy lịch đã xác nhận đang dùng thẻ đó.
- Yêu cầu và quyết định từ chối phải có lý do; duyệt yêu cầu không bắt buộc nhập lý do duyệt; lịch sử không được sửa hoặc xóa trực tiếp.
- Lễ tân chỉ được gửi yêu cầu gia hạn và hoàn lượt; không thể gửi yêu cầu thu hồi hoặc tự duyệt/từ chối yêu cầu, kể cả khi gọi trực tiếp đường dẫn xử lý.

Kỹ thuật viên giữ quyền tra cứu thẻ trong phạm vi khách thuộc lịch của mình; không được truy cập các danh sách sử dụng/gia hạn/điều chỉnh toàn hệ thống.

## Kiểm chứng ngày 02/11/2026

- `storage/tools/php84/php.exe tests/run.php`: 108 đạt, 0 lỗi, 1.589 assertions; có 3 ca mới về menu, danh sách, tìm kiếm/phân trang, quyền Kế toán và phạm vi Kỹ thuật viên.
- `storage/tools/php84/php.exe bin/check.php`: toàn bộ kiểm tra đạt.
- `npm run build`: đạt; còn cảnh báo deprecation Sass và đường dẫn hero.webp có sẵn trong dự án.
- Browser localhost:8086: mở đủ 5 mục, menu tự mở đúng mục hiện tại, đóng/mở bằng Enter, kiểm tra màn hình 375px và cuộn ngang bảng; không ghi nhận lỗi JavaScript.
- `git diff --check`: đạt. Kiểm thử chỉ reset DB test riêng, không reset DB ứng dụng.
