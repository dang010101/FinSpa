# Hướng dẫn sử dụng hệ thống FinSpa

Tài liệu hướng dẫn thao tác trên website quản lý Spa **FinSpa** cho hai nhóm đối tượng: **Khách hàng** (truy cập công khai) và **Nhân viên** (**Quản lý**, **Lễ tân**, **Kỹ thuật viên**). Toàn bộ ngày giờ hiển thị và nhập liệu tính theo **giờ Việt Nam (`Asia/Ho_Chi_Minh`)**.

## Phần 1. Hướng dẫn sử dụng cho Khách hàng

Khách hàng truy cập trực tiếp website mà **không cần đăng ký tài khoản** và **không cần thanh toán trước**.

### 1.1. Tra cứu thông tin trên trang công khai

| Mục | Đường dẫn | Nội dung và chức năng chính |
|---|---|---|
| **Trang chủ** | `/` | Giới thiệu FinSpa, dịch vụ/gói thẻ nổi bật và nút đặt lịch nhanh. |
| **Dịch vụ** | `/dich-vu` | Danh sách dịch vụ đang phục vụ kèm **giá niêm yết** và **thời lượng (phút)**. |
| **Gói thẻ** | `/goi-the` | Các gói **Chuyên biệt** và **Combo** (thời hạn 6 tháng). Bấm **Xem chi tiết liệu trình** để xem số buổi, giãn cách ngày; bấm **Đặt lịch tư vấn gói** để đặt hẹn kèm tư vấn. |
| **Mỹ phẩm** | `/my-pham` | Giới thiệu sản phẩm chăm sóc tại nhà (tên, mô tả, đơn vị tính); tư vấn và mua tại spa. |
| **Đặt lịch** | `/dat-lich` | Chọn dịch vụ, ngày giờ còn trống và gửi yêu cầu đặt hẹn trực tuyến. |

- **Liên hệ nhanh:** Bấm biểu tượng trò chuyện ở góc dưới bên phải để mở **Zalo** hoặc **Facebook/Messenger** của spa (khi Quản lý đã cấu hình).

### 1.2. Quy trình đặt lịch trực tuyến (`/dat-lich`)

1. **Bước 1 — Chọn dịch vụ và thời gian:**
   - Mở ô **Chọn dịch vụ**, tích từ **1 đến 10 dịch vụ** (thực hiện nối tiếp; hệ thống tự cộng tổng giá và thời lượng).
   - Chọn **Ngày mong muốn** (trong vòng **30 ngày** từ hôm nay; nếu rơi vào ngày nghỉ, hệ thống thông báo spa đóng cửa).
   - Chọn **Khung giờ** còn trống (mốc cách nhau **15 phút**, đặt trước giờ hẹn **tối thiểu 2 giờ**).
2. **Bước 2 — Nhập thông tin liên hệ:** Điền **Họ tên**, **Số điện thoại** (đúng 10 chữ số bắt đầu bằng `0`), **Email** và **Ghi chú** (nếu có, VD: da nhạy cảm, dị ứng).
3. **Bước 3 — Gửi yêu cầu & lưu mã:** Kiểm tra tóm tắt ở cuối biểu mẫu, bấm **Gửi yêu cầu đặt lịch**. Lưu lại **Mã lịch hẹn (12 ký tự)** trên trang thành công để đối chiếu khi spa liên hệ và khi đến làm dịch vụ.

### 1.3. Quy định và lưu ý dành cho khách hàng

- **Xác nhận & giới hạn đặt:** Lịch mới ở trạng thái *Chờ xác nhận*; spa sẽ gọi/nhắn tin xác nhận giờ hẹn và kỹ thuật viên. Mỗi số điện thoại chỉ giữ tối đa **3 lượt đặt** đang chờ hoặc đã xác nhận cùng lúc.
- **Thời gian đến spa:** Nên đến sớm **5–10 phút**. Quá **15 phút** kể từ giờ hẹn chưa check-in sẽ không thể check-in lịch cũ; nếu *Không đến* từ **3 lần trong 30 ngày**, số điện thoại tạm bị khóa đặt online **30 ngày** (vẫn có thể liên hệ trực tiếp spa).
- **Thanh toán & gói thẻ:** Thanh toán tại spa (tiền mặt, chuyển khoản hoặc quét VietQR). Thẻ liệu trình cấp sau khi thanh toán, hạn **6 tháng**, được **gia hạn 1 lần (+30 ngày từ hạn gốc)** khi còn lượt và chưa quá hạn gốc; một số dịch vụ có quy định giãn cách ngày giữa hai buổi.
- **Điều kiện mua mỹ phẩm:** Khách cần đã hoàn thành ít nhất **1 buổi dịch vụ** trong lịch sử tại spa mới được mua mỹ phẩm trên hóa đơn.

## Phần 2. Hướng dẫn sử dụng cho Nhân viên

### 2.1. Đăng nhập, đổi mật khẩu và màn hình Tổng quan

- Truy cập `/dang-nhap`, nhập **Tên đăng nhập** và **Mật khẩu** do Quản lý cấp.
- **Lần đăng nhập đầu tiên** (hoặc khi được cấp mật khẩu tạm), hệ thống buộc đổi mật khẩu tại `/doi-mat-khau`: tối thiểu **10 ký tự**, gồm **cả chữ cái và chữ số**, khác mật khẩu hiện tại.
- Phiên đăng nhập tự động hết hạn sau **30 phút** không hoạt động; bấm **Đăng xuất** ở cuối thanh menu trái khi kết thúc ca.
- Màn hình **Tổng quan (`/admin`)** hiển thị cảnh báo **mỹ phẩm tồn kho thấp**, **yêu cầu thẻ chờ duyệt** (Quản lý), lối tắt truy cập nhanh, thống kê lịch hẹn trong ngày, thực thu tháng (Quản lý/Lễ tân) và biểu đồ danh mục.

### 2.2. Bảng phân quyền theo vai trò

| Nhóm chức năng | Quản lý (`quan_ly`) | Lễ tân (`le_tan`) | Kỹ thuật viên (`ky_thuat`) |
|---|:---:|:---:|:---:|
| Lịch hẹn: xem, tiếp nhận quầy, xác nhận online, sửa/đổi lịch, check-in, hủy trước phục vụ, không đến | Toàn quyền | Toàn quyền | Chỉ xem lịch phân ca của mình |
| Phục vụ: hoàn thành dịch vụ (sau check-in) | Có | Không | Có (lịch được phân công) |
| Dừng lịch đang phục vụ & duyệt phí dừng | Có | Không | Không |
| Hóa đơn: lập nháp, đồng bộ dịch vụ, thêm hàng, thanh toán (Tiền mặt/CK/VietQR) | Có | Có | Không |
| Điều chỉnh hóa đơn (thu thêm/hoàn tiền), Hủy hóa đơn đã thu, Lập HĐ thay thế | Có | Không | Không |
| Thẻ liệu trình: tra cứu & gửi yêu cầu gia hạn / hoàn lượt | Có | Có | Chỉ xem thẻ khách thuộc lịch mình |
| Duyệt/từ chối gia hạn, hoàn lượt & Thu hồi thẻ | Có | Không | Không |
| Khách hàng: xem, thêm, sửa, xóa hồ sơ chưa liên kết | Có | Có | Chỉ xem khách thuộc lịch mình |
| Kho mỹ phẩm, Phiếu nhập, Nhà cung cấp, Báo cáo | Toàn quyền | Chỉ xem | Không |
| Quản trị danh mục, Nhân sự, Phân ca, Kênh liên hệ, Cấu hình SePay | Toàn quyền | Xem danh mục (trừ Nhân sự, cấu hình) | Chỉ xem dịch vụ |

*(Tài khoản kế toán `ke_toan` cũ nếu còn trên dữ liệu được hệ thống đối xử tương đương quyền **Lễ tân**.)*

### 2.3. Quản lý Lịch hẹn và Phục vụ khách (`/admin/lich-hen`)

- **Tra cứu & lọc:** Dùng lối tắt *Tất cả*, *Hôm nay*, *Chờ xác nhận* hoặc lọc theo từ khóa (mã, tên, SĐT, mã tra cứu), trạng thái và ngày.
- **Tiếp nhận tại quầy (`/admin/lich-hen/tao` — Quản lý, Lễ tân):** Nhập **SĐT** để gợi ý tự điền khách cũ (hoặc nhập mới), chọn **1–10 dịch vụ**, chọn **giờ hẹn** (bước 15 phút) và **phân ca KTV** phù hợp, ghi chú và bấm **Tiếp nhận lịch**.
- **Xác nhận lịch online & Đổi/Sửa lịch (`/admin/lich-hen/{id}` — Quản lý, Lễ tân):** Kiểm tra **Cảnh báo dị ứng** (nếu có), chọn phân ca KTV, điều chỉnh giờ hẹn, chọn **lượt thẻ khả dụng** nếu khách dùng thẻ (lượt chuyển sang trạng thái đang giữ `held`) rồi bấm **Xác nhận lịch**. Trước khi check-in có thể bấm **Sửa lịch hẹn** để đổi dịch vụ/ghi chú. Lịch online chỉ xác nhận được trước hạn (trước giờ hẹn 2 giờ, hoặc tại giờ hẹn nếu đặt sát mốc 2 giờ).
- **Check-in khách đến (Quản lý, Lễ tân):** Ngay trên bảng **Danh sách lịch hẹn**, cột **Check-in**, bấm nút **Chưa check-in** (hợp lệ trong **15 phút đầu** kể từ giờ hẹn).
- **Hoàn thành dịch vụ (Kỹ thuật viên được phân công, Quản lý):** Sau khi check-in, mở **Chi tiết lịch hẹn** → bấm **Hoàn thành dịch vụ**. Nếu dùng thẻ, hệ thống tự trừ 1 lượt (`consumed`); nếu trả tiền, dịch vụ tự chuyển sang danh sách chờ thu tiền.
- **Kết thúc lịch (Hủy / Không đến / Duyệt phí):** Mở mục **Kết thúc lịch**, nhập lý do bắt buộc (lượt thẻ đang giữ được giải phóng). *Đánh dấu không đến* chỉ dùng khi quá 15 phút khách chưa check-in. Riêng lịch đang phục vụ chỉ **Quản lý** được dừng và **Duyệt phí phần đã làm** (lý do 10–500 ký tự, không vượt giá dịch vụ).

### 2.4. Lập hóa đơn và Thanh toán (`/admin/hoa-don`)

- **Lập hóa đơn (`/admin/hoa-don/tao` — Quản lý, Lễ tân):** Gõ tên (có dấu/không dấu) hoặc SĐT chọn khách (hoặc bấm **Lập hóa đơn cho khách** tại bảng *Dịch vụ chờ thu*), chọn khuyến mãi nếu có và bấm **Lập hóa đơn**.
- **Hoàn thiện dòng hàng (`/admin/hoa-don/{id}`):**
  - Hệ thống **tự động đồng bộ** các dịch vụ trả tiền đã hoàn thành (hoặc dừng có phí đã duyệt) và cảnh báo nếu dịch vụ nằm ở hóa đơn nháp khác; bảng *Dịch vụ đã đặt, chưa hoàn thành* hiển thị để đối chiếu.
  - **Thêm mỹ phẩm:** Chọn loại *Mỹ phẩm*, tích một hoặc nhiều sản phẩm (giữ lựa chọn khi chuyển trang), nhập số lượng (1–99) → bấm **Thêm mỹ phẩm đã chọn** *(yêu cầu khách đã hoàn thành ≥ 1 dịch vụ)*.
  - **Bán gói thẻ:** Chọn loại *Mua gói thẻ*, chọn gói (1 thẻ/dòng) → bấm **Thêm dòng**.
  - Đổi khuyến mãi hoặc cập nhật giá: bấm **Tính lại theo giá hiện tại**. Có thể bấm **Bỏ hóa đơn chưa xác nhận** để xóa nháp.
- **Xác nhận thanh toán:**
  - **Tiền mặt / Chuyển khoản thủ công / Không thu tiền (khi tổng = 0 đ):** Chọn phương thức, tích **Đã kiểm chứng tiền thực nhận** → bấm **Xác nhận thanh toán**.
  - **Chuyển khoản VietQR tự động (SePay):** Chọn phương thức **Chuyển khoản** → bấm **Tạo mã VietQR** → khách quét QR đúng số tiền và nội dung trong thời hạn đếm ngược. Khi tiền về, hệ thống tự đối khớp qua webhook và báo **"Đã thanh toán thành công"** ngay lập tức (vẫn hỗ trợ xác nhận thủ công dự phòng nếu cần).
  - Sau khi thanh toán: mỹ phẩm tự xuất kho, gói thẻ tự cấp **Thẻ liệu trình** mới (hạn 6 tháng).
- **Xử lý sau thanh toán (Chỉ Quản lý):**
  - **Điều chỉnh (`/admin/hoa-don/{id}/dieu-chinh`):** Ghi nhận *Thu thêm* hoặc *Hoàn tiền* riêng (lý do 10–500 ký tự), giữ nguyên dòng hàng gốc.
  - **Hủy hóa đơn (`/admin/hoa-don/{id}/huy`):** Nhập lý do (10–500 ký tự), xác nhận nhận lại đủ mỹ phẩm để hoàn kho (nếu có), hoàn đúng số dư còn giữ; thẻ chưa dùng lượt bị thu hồi (thẻ đã dùng lượt không thể hủy bán). Có thể bấm **Lập hóa đơn thay thế** sau khi hủy.

### 2.5. Quản lý Thẻ liệu trình (`/admin/the-lieu-trinh`)

- Menu gồm 5 mục: **Danh mục loại thẻ**, **Thẻ đã cấp**, **Lịch sử sử dụng**, **Yêu cầu gia hạn** và **Lịch sử điều chỉnh**.
- Trên **Chi tiết thẻ (`/admin/the-lieu-trinh/{id}`)**, nhân viên xem số lượt **Được cấp / Còn lại / Đang giữ / Khả dụng** theo từng dịch vụ và hạn gốc/hạn hiện tại.
- **Gửi yêu cầu điều chỉnh (Quản lý, Lễ tân):**
  - **Gia hạn:** tối đa 1 lần, trước hạn gốc, khi thẻ còn lượt (+30 ngày từ hạn gốc, không tăng lượt).
  - **Hoàn lượt:** chọn lần sử dụng đã trừ lượt chưa có chứng từ thu tiền, nhập lý do để Quản lý duyệt.
  - **Thu hồi thẻ (Chỉ Quản lý):** thu hồi thẻ khi không có lịch đang phục vụ.
- **Duyệt / Từ chối (Chỉ Quản lý):** bấm **Duyệt** hoặc nhập lý do bắt buộc rồi bấm **Từ chối**.

### 2.6. Kho mỹ phẩm, Phiếu nhập hàng và Báo cáo

- **Tồn kho (`/admin/kho`):** Lễ tân và Quản lý theo dõi tồn kho, cảnh báo **Sắp hết** (tồn ≤ tồn tối thiểu) và lọc lịch sử biến động theo ngày. Chỉ **Quản lý** được thực hiện **Xuất hư hỏng**, **Xuất hết hạn** (nhập số lượng trừ) và **Kiểm kê** (nhập tổng tồn thực tế) kèm lý do.
- **Phiếu nhập & Nhà cung cấp (`/admin/phieu-nhap`):** Lễ tân xem theo dõi; **Quản lý** quản lý nhà cung cấp, tạo/sửa/hủy phiếu **Nháp** và bấm **Xác nhận nhập kho** để cộng tồn một lần.
- **Báo cáo hoạt động (`/admin/bao-cao` — Quản lý, Lễ tân):** Chọn *Từ ngày – Đến ngày* → bấm **Xem báo cáo** để xem Tổng thu, Tổng hoàn, **Tiền thực thu (thu − hoàn)**, doanh thu trước giảm giá, số buổi hoàn thành, khách mới/đã phục vụ, thẻ đã cấp, lịch hẹn theo trạng thái & **tỷ lệ không đến**, dịch vụ/sản phẩm nổi bật, biểu đồ dòng tiền theo ngày và bảng đối chiếu tồn kho.

### 2.7. Quản trị danh mục, phân ca và cấu hình hệ thống

- **Khách hàng (`/admin/khach-hang`):** Quản lý và Lễ tân quản lý hồ sơ, lưu rõ **Tình trạng da** và **Dị ứng** để hệ thống tự cảnh báo đỏ ở lịch hẹn và hóa đơn.
- **Danh mục bán hàng (Quản lý):** Quản lý *Dịch vụ*, *Nhóm dịch vụ*, *Mỹ phẩm*, *Nhóm mỹ phẩm*, *Khuyến mãi*, *Gói thẻ*. Chỉ xóa được bản ghi chưa liên kết dữ liệu (mỹ phẩm phải có tồn = 0); nếu đã có lịch sử thì chuyển trạng thái *Ngừng hoạt động*.
- **Lịch và nhân sự (Quản lý):** Quản lý *Nhân sự* (tạo tài khoản, khóa/mở, cấp lại mật khẩu tạm), *Giờ hoạt động* (theo thứ và ngày nghỉ ngoại lệ), *Mẫu ca* và **Phân ca (`/admin/lich-lam-viec`)**. *Lưu ý:* Phải tạo phân ca `working` cho KTV thì trang đặt lịch mới hiển thị khung giờ trống.
- **Kênh liên hệ (`/admin/kenh-lien-he` — Quản lý):** Cập nhật số Zalo (8–15 chữ số) và link Facebook/Messenger hiển thị trên trang khách hàng (để trống để ẩn).
- **Thanh toán VietQR SePay (`/admin/cau-hinh-sepay` — Quản lý):** Chọn ngân hàng, nhập số tài khoản, chủ tài khoản, tiền tố nội dung (`FINSPA`), thời hạn QR, tạo **Webhook API Key** và dán URL webhook (`POST https://<ten-mien>/webhook/sepay`) cùng API Key vào SePay Dashboard (`my.sepay.vn`).

## Phần 3. Xử lý một số tình huống thường gặp

| Tình huống | Nguyên nhân chính | Cách xử lý |
|---|---|---|
| `/dat-lich` không có giờ trống | Ngày nghỉ, đặt cách giờ hẹn < 2 giờ, chưa phân ca KTV hoặc đã kín lịch. | Quản lý kiểm tra **Giờ hoạt động** và tạo **Phân ca `working`**; khách chọn ngày khác hoặc giảm dịch vụ. |
| Khách bị chặn đặt online (lỗi 429) | Đã đủ 3 lịch chờ/đã xác nhận hoặc bị chặn 30 ngày do không đến ≥ 3 lần/30 ngày. | Lễ tân/Quản lý kiểm tra hồ sơ khách và tạo lịch qua **Tiếp nhận tại quầy**. |
| Không bấm được **Check-in** | Lịch chưa xác nhận, quá 15 phút từ giờ hẹn hoặc dùng tài khoản KTV. | Đăng nhập **Quản lý/Lễ tân**; nếu khách trễ quá 15 phút thì tiếp nhận lịch mới. |
| Không thấy nút **Hoàn thành dịch vụ** | Chưa check-in hoặc KTV đang mở lịch của người khác. | Check-in tại danh sách lịch hẹn; đăng nhập đúng KTV được phân công hoặc Quản lý. |
| Không thêm được **Mỹ phẩm** vào hóa đơn | Khách chưa có dịch vụ nào ở trạng thái *Hoàn thành* trong lịch sử. | Hoàn tất ít nhất 1 dịch vụ thực tế rồi tải lại trang hóa đơn. |
| Không hiện nút **Tạo mã VietQR** | Chưa chọn phương thức *Chuyển khoản*, tổng = 0 đ hoặc chưa cấu hình SePay. | Chuyển sang **Chuyển khoản**; nhờ Quản lý thiết lập tại **Thanh toán VietQR**. |
| Lỗi `419` (hết hạn phiên) | Để mở biểu mẫu quá 30 phút hoặc đổi mật khẩu ở tab khác. | Tải lại trang (F5), đăng nhập lại nếu cần và thực hiện lại thao tác. |
