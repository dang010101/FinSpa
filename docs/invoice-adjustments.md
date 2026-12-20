# Điều chỉnh tiền hóa đơn

- Danh sách hóa đơn không có mục hóa đơn nháp; biểu mẫu đang lập được tiếp tục tại **Lập hóa đơn**.
- Chỉ quản lý được ghi nhận thu thêm/hoàn riêng trên hóa đơn đã thanh toán, chưa hủy. Kế toán được đọc lịch sử.
- Số tiền nguyên VND dương, tối đa 15 chữ số; nội dung bắt buộc (tối đa 500 ký tự), lý do 10–500 ký tự, tiền mặt/chuyển khoản, tham chiếu tùy chọn tối đa 100 ký tự và xác nhận khoản thực tế.
- Số tiền còn giữ = thu ban đầu + thu thêm − hoàn riêng − hoàn khi hủy. Không hoàn vượt số tiền còn giữ; số dư không vượt DECIMAL(15,0).
- Không sửa tổng/dòng hàng/thanh toán gốc, tồn kho hoặc quyền lợi thẻ. Đây là ghi nhận tiền; mọi thay đổi hàng hóa/quyền lợi vẫn theo nghiệp vụ riêng.
- UUID duy nhất và kiểm tra toàn bộ payload/người xử lý ngăn gửi lặp. Dùng transaction cùng khóa vận hành với thanh toán/hủy để tránh hoàn vượt trong yêu cầu đồng thời.
- Hủy vẫn chịu giới hạn 7 ngày, nhận lại hàng, thẻ chưa từng dùng. Khoản hoàn khi hủy là số dư còn lại; số dư bằng 0 dùng phương thức Không thu tiền.
- Báo cáo và tổng quan tính cả thu thêm/hoàn riêng theo thời điểm thực hiện. Nhóm Điều chỉnh tiền chứa tiền điều chỉnh và chênh lệch hoàn khi hủy để tổng phân loại khớp thực thu; không phân bổ vào xếp hạng sản phẩm/dịch vụ.

## Nâng cấp

Schema v3 thêm bảng `giao_dich_dieu_chinh`, tổng 31 bảng. Sao lưu bằng `bin/backup.php`, sau đó `bin/upgrade.php --backup=<đường dẫn bản sao>`. Không chạy install/seed trên dữ liệu đang dùng. Schema SQL hỗ trợ cài mới; nâng cấp lặp kiểm tra bảng đã có.
