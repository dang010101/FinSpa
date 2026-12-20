# Quyết định đặc tả sau audit — 02/11/2026

Người dùng đã chọn giữ kiến trúc hiện hành và cho phép thêm bảng. Phụ lục này thay các điều khoản tài liệu cũ mâu thuẫn được liệt kê bên dưới; các yêu cầu khác tiếp tục áp dụng.

## Thời gian, quyền và báo cáo

- Giữ 20 phút buffer, thời lượng dịch vụ nguyên phút, không làm tròn. Bắt đầu theo mốc 15 phút; khoảng giữ chỗ là nửa mở.
- Bốn vai trò nhân sự: quản lý, lễ tân, kỹ thuật viên, kế toán. Theo quyết định người dùng ngày02/11/2026, chỉ quản lý/kế toán/kỹ thuật viên truy cập web; lễ tân đón khách tại spa, hướng dẫn và báo bộ phận liên quan. Lễ tân không đăng nhập được, phiên đã mở bị đăng xuất khi truy cập trang được bảo vệ. Quản lý toàn quyền chức năng; kế toán tiếp nhận/xác nhận lịch online, xử lý hóa đơn và thanh toán; kỹ thuật viên phục vụ lịch được phân công. Khách không có tài khoản.
- Giờ seed mới: 08–12 và 13–20, nghỉ trưa 12–13. Không ghi đè giờ đã được cấu hình ở database hiện có. Quản lý sửa giờ qua màn hình danh mục; chặn thay đổi gây lệch lịch đã xác nhận/đang phục vụ.
- Check-in muộn tối đa 15 phút. Nhân viên có thể đánh dấu không đến sau 15 phút; scheduler tự đánh dấu sau 30 phút, không áp dụng khách đã check-in.
- Công suất tối đa 5 khách gồm buffer. Xác nhận/bắt đầu kiểm lại dưới khóa chung `spa_mutex`. Ca đã có lịch tham chiếu không đổi nhân viên/ngày/giờ/mẫu; lập ca mới khi cần thay đổi.
- Tiền thực thu theo kỳ = thu theo `thu_at` − hoàn theo `hoan_at`, kể cả hoàn giao dịch kỳ trước. Không tính giảm hai lần. KPI gộp/giảm dùng chứng từ có khoản thu trong kỳ; tỷ lệ no-show dùng ngày hẹn, top dịch vụ đếm lịch hoàn thành, top mỹ phẩm trừ số lượng/tiền hoàn theo ngày hoàn.

## Lịch online và xác nhận

- Mã mới 8 ký tự ngẫu nhiên, bỏ 0/O/1/I/L; giữ tra cứu mã12 cũ. Tra cứu POST bằng SĐT chuẩn hóa + mã, không đặt thông tin nhận dạng trong URL.
- Trả tên dịch vụ, giờ, trạng thái và lý do kết thúc; không trả ID nội bộ, hồ sơ khách hoặc nhân viên. Tự hủy pending/confirmed khi còn ít nhất2 giờ; giải phóng giữ lượt.
- 5 lần sai trong15 phút còn trả lỗi chung; lần thứ6 khóa tra cứu theo SĐT30 phút. Throttle IP bổ sung30 yêu cầu/phút.
- Gửi online cách nhau ít nhất60 giây cùng SĐT/IP. Đếm tối đa10 lần gửi hợp lệ qua request validation mỗi ngày Việt Nam; lần11 khóa24 giờ. Bộ đếm lưu riêng trước giao dịch tạo lịch, kể cả khi nghiệp vụ tạo sau đó thất bại.
- Tối đa3 lịch pending chưa hết hạn + confirmed cho một khách. Ba no-show trong30 ngày chặn online30 ngày; hai lần phủ nhận/số sai chặn90 ngày; không rút ngắn một lệnh chặn dài hơn. Nhân viên vẫn có thể tiếp nhận tại quầy theo quyền.
- Theo quyết định người dùng ngày16/11/2026, bỏ bước xác minh qua điện thoại. Quản lý/kế toán xác nhận và phân ca trực tiếp cho lịch online còn trong hạn, không cần log cuộc gọi hoặc dấu xác minh. Hạn xác nhận tính trước giờ hẹn 2 giờ (`bat_dau_at - 2h`), hoặc đến sát giờ hẹn (`bat_dau_at`) nếu khách đặt lịch tại đúng biên 2 giờ trước giờ hẹn; lịch hết hạn cần tiếp nhận lại. Giữ kiểm tra quyền, trạng thái, ca, giờ hoạt động, trùng lịch, công suất và lượt thẻ. Không tự sinh lịch sử liên hệ hoặc dấu xác minh giả; dữ liệu và API liên hệ cũ được giữ tương thích.

## Chứng từ, khuyến mãi và kho

Lịch online đã confirmed được đổi lịch theo quyền và các kiểm tra phân ca hiện hành, kể cả khi chưa từng xác minh điện thoại.

- Tối đa99 sản phẩm mỗi dòng; kiểm tồn khi thêm nháp và kiểm lại dưới khóa khi thu. Hóa đơn nháp có thể xóa; paid không được xóa.
- Kế toán gửi yêu cầu hủy, quản lý thực hiện hoàn/hủy. Chỉ trong7 ngày từ thanh toán; lý do10–500 ký tự. Retry UUID thành công vẫn trả lại kết quả sau thời hạn. Hủy hoàn số dư còn lại sau thu thêm/hoàn tiền riêng, giữ quy tắc hoàn kho/thu hồi thẻ chưa từng dùng.
- Lịch completed trả tiền vẫn thu được khi dịch vụ ngừng. Lịch dừng giữa chừng chỉ thu phần đã làm sau khi quản lý duyệt số tiền không vượt giá dịch vụ và lý do; cancelled chưa thực hiện không được thu.
- Snapshot đơn vị dòng và tên/mã khuyến mãi được giữ trên chứng từ. Dữ liệu tên/đơn vị cũ được backfill từ danh mục hiện tại, không thể tái tạo tên chính xác tại ngày lịch sử nếu đã đổi trước migration.
- Khuyến mãi có tối thiểu đơn, trần giảm, phạm vi tất cả/dịch vụ/mỹ phẩm, quota. Quota tăng đúng một lần khi thu, không hoàn lại khi hủy; tự ngừng khi hết lượt. Phạm vi tất cả giữ hành vi cũ gồm mua thẻ. Giới hạn mới không được thấp hơn lượt đã dùng; lượt lịch sử được backfill từ khoản thu.
- Phiếu nhập có nhà cung cấp, số lượng và giá nhập từng dòng. Nháp không đổi tồn; quản lý xác nhận nguyên tử, khóa sản phẩm tăng dần, khóa phát sinh `receipt:<line>`. Phiếu đã xác nhận bất biến; sai sót dùng kiểm kê có lý do. Hư hỏng/hết hạn có loại xuất giảm riêng và chỉ quản lý thực hiện. Chưa tính lợi nhuận/giá vốn bình quân tự động.
- Khách có dị ứng/tình trạng da và trạng thái hoạt động; dị ứng hiển thị cảnh báo trên lịch/hóa đơn/hồ sơ. Bổ sung email trống khi đặt, không ghi đè dữ liệu đã có. Tồn thấp cảnh báo khi tồn ≤ ngưỡng sản phẩm.

## Nâng cấp và phục hồi — PHP thuần

Schema v2 có 30 bảng ứng dụng, không có bảng migrations của framework. Sáu bảng mới và cột bổ sung được áp bằng `php bin/upgrade.php --backup=<dump.sql>`. Chạy install chỉ với DB mới trống; không xóa hoặc tạo mới DB ứng dụng đang dùng.

Backup v2 tạo SHA256 file và manifest số dòng/hash từng bảng từ chính dump nhất quán. `bin/restore.php` chỉ vào DB thử trống, so schema và re-dump toàn bộ dữ liệu để đối chiếu manifest. File `.json` và `.sha256` phải đi cùng `.sql`; backup v1 thiếu manifest bị từ chối. `--test` chỉ chọn DB cô lập `finspa_phpthuan_test`; mặc định chọn `finspa_phpthuan_restore_test`.

Không có lệnh hạ schema tự động: sau khi đã phát sinh dữ liệu v2, sửa tiến hoặc phục hồi bản sao lưu đã kiểm chứng vào DB trống. Hạ schema bằng cách xóa bảng/cột sẽ mất thông tin mới. Tên/đơn vị snapshot lịch sử được backfill từ danh mục hiện tại; không thể tái tạo tên cũ nếu đã sửa trước nâng cấp.

## Điều chỉnh tiền theo lựa chọn người dùng

Schema v3 có 31 bảng. Quản lý được ghi nhận thu thêm/hoàn tiền riêng, giữ nguyên dòng hàng và khoản thanh toán ban đầu. Giới hạn hoàn theo số dư thực giữ; báo cáo/daily/tổng quan gồm khoản điều chỉnh theo thời điểm thực hiện. Hủy toàn bộ sau điều chỉnh hoàn số dư còn lại, không hoàn trùng. Xem [quy tắc chi tiết](invoice-adjustments.md).

## Xóa danh mục và xuất hàng hư hỏng

Mười một danh mục Khách hàng, Nhân sự, Dịch vụ, Gói thẻ, Mỹ phẩm, Khuyến mãi, Mẫu ca, Phân ca, Giờ hoạt động, Nhóm dịch vụ và Nhóm mỹ phẩm có nút Xóa cạnh Sửa. Quyền xóa theo quyền sửa: quản lý xử lý tất cả, kế toán xử lý khách hàng. Xóa bằng POST có CSRF/xác nhận và lưu nhật ký. Chỉ xóa bản ghi chưa có dữ liệu liên kết; gói thẻ chưa dùng xóa kèm thành phần cấu hình; không xóa tài khoản đang đăng nhập hoặc quản lý hoạt động cuối cùng. Mẫu ca đã được phân ca, phân ca đã có lịch hẹn và giờ hoạt động làm vô hiệu lịch đã xác nhận đều không thể xóa. Mỹ phẩm còn tồn hoặc đã có lịch sử kho không được xóa để bảo toàn đối chiếu.

Kho có nút Xuất hư hỏng và Kiểm kê trên từng sản phẩm, mở biểu mẫu đã chọn sẵn. Xuất hư hỏng/hết hạn nhập số lượng loại bỏ và trừ tồn; kiểm kê nhập tổng tồn thực tế. Không cho xuất vượt tồn, lưu số lượng trước/thay đổi/sau và lý do. Chỉ quản lý được ghi biến động.

### Đặt nhiều dịch vụ và xem chi tiết combo (schema v4)

Khách có thể chọn tối đa 10 dịch vụ khác nhau trong một lượt đặt. Trang đặt lịch hiển thị tổng giá niêm yết, thời gian thực hiện và thời gian giữ chỗ gồm 20 phút đệm cho mỗi dịch vụ; dịch vụ tiếp theo bắt đầu ở mốc 15 phút kế tiếp. Toàn bộ lượt phải nằm trong một khung giờ mở cửa và kết thúc muộn nhất 21:30. Nếu cấu hình đóng cửa sớm hơn, giờ cấu hình được áp dụng.

Một mã tra cứu kèm số điện thoại cho phép xem cả lượt. Khách chỉ tự hủy toàn bộ khi mọi dịch vụ còn chờ/đã xác nhận và cách giờ bắt đầu ít nhất 2 giờ. Nhân viên tiếp tục xác nhận, phân công và phục vụ từng dịch vụ. Một lượt được tính một lần cho giới hạn đặt online.

Trang Gói thẻ có mục **Xem chi tiết liệu trình**: mô tả dịch vụ, số buổi, thời lượng và khoảng cách ngày đã cấu hình. Thông tin này không tự tạo lịch hoặc trừ quyền lợi thẻ.

Nâng cấp bằng quy trình backup → `bin/upgrade.php --backup=...` bên trên. Schema v4 bổ sung cột nhóm và chỉ mục vào `lich_hen`, giữ 31 bảng; không chạy lại install hoặc seed trên DB đang sử dụng.

### Hiển thị dịch vụ trên hóa đơn đang lập — 16/11/2026

Form Thêm dòng hàng chỉ chọn Mỹ phẩm hoặc Mua gói thẻ. Lịch của đúng khách ở trạng thái pending, confirmed hoặc in_progress xuất hiện ngay trong danh sách Dịch vụ đã đặt, chưa hoàn thành, kèm giờ hẹn, trạng thái và hình thức trả tiền/dùng thẻ. Đây là thông tin theo dõi, chưa cộng vào tổng tiền và không tạo dòng thu tiền. Chỉ hiển thị trên hóa đơn đang lập, không bổ sung lịch mới vào chứng từ đã thanh toán.

Dịch vụ completed trả tiền, hoặc dừng có phí được quản lý duyệt, tiếp tục được nhập bằng luồng hiện có và chống trùng; danh sách Dịch vụ chờ đưa vào hóa đơn chỉ hiện khi có dịch vụ đủ điều kiện chưa nhập. Không thu trước khi hoàn thành, không thu lại dịch vụ dùng thẻ; điều kiện mỹ phẩm và các quy tắc thanh toán giữ nguyên.

### Tự bổ sung dịch vụ vào hóa đơn — 16/11/2026

Khi chọn khách hàng, hệ thống xem trước dịch vụ đủ điều kiện và tự nhập khi tạo hóa đơn. Khi mở lại hóa đơn đang lập, trình duyệt tự gửi POST có CSRF đến luồng đồng bộ hiện có; GET chỉ đọc. Dịch vụ nằm trong hóa đơn khác được chỉ rõ và không cộng lại. Dòng dịch vụ hiển thị giờ sử dụng thực tế, giờ hoàn thành, đơn giá, giảm giá và thành tiền; phần tổng tách dịch vụ, mỹ phẩm và mua thẻ.

Trước thanh toán, hệ thống đồng bộ và kiểm tra lại trong cùng transaction có khóa. Nếu có dịch vụ mới hoặc phiên bản dòng/tổng tiền khác bản người dùng vừa xem, chỉ lưu bổ sung, chưa thu tiền/xuất kho/cấp thẻ. Người dùng phải xem lại hóa đơn và xác nhận lần nữa; checkbox xác nhận không tự giữ sau tải lại. HTTP thanh toán gửi trường revision; client cũ thiếu trường này được yêu cầu tải lại và xác nhận. Hóa đơn đã thanh toán không được đồng bộ. Các điều kiện dịch vụ hoàn thành, phí dừng được duyệt, thẻ đã dùng, giá/khuyến mãi và quyền hiện có vẫn được kiểm tra ở server.

### Đơn giản hóa phân công kỹ thuật viên — bỏ bảng `nhan_vien_dich_vu` và danh mục `nang-luc` (schema v11)

Schema v11 xóa bảng `nhan_vien_dich_vu` (còn 33 bảng ứng dụng) và bỏ hoàn toàn danh mục **Năng lực dịch vụ** (`nang-luc`). Mọi kỹ thuật viên (`vai_tro = 'ky_thuat'`, `trang_thai = 'active'`) đều thực hiện được tất cả dịch vụ đang hoạt động khi có phân ca `working` hợp lệ, nằm trong giờ mở cửa, không vượt công suất 5 khách/lượt và không trùng lịch. Đường dẫn `/admin/nang-luc*` trả về HTTP 404.
