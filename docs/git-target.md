# Repository bàn giao FinSpaPHP

Quyết định của người dùng ngày 02/11/2026: repository cần commit/push cho bản bàn giao là **https://github.com/arapat1412/FinSpaPHP.git**, nhánh **main**.

- Thư mục làm việc: `D:\Projects1\Luan_Van_STU_PHPTHUAN`.
- Công nghệ: PHP thuần; giữ kiến trúc và hướng dẫn chạy Wamp64 của dự án.
- `D:\Projects1\Luan_Van_STU` là bản Laravel tham chiếu, có remote `arapat1412/FinSpa`. Đây không phải repository bàn giao được người dùng yêu cầu.

## Trước mỗi commit và push

1. Đọc file này và AGENTS.md; xác nhận thư mục gốc bằng `git rev-parse --show-toplevel`.
2. Kiểm tra `git status --short`, nhánh hiện tại và cả fetch/push URL bằng `git remote -v`.
3. Chỉ tiếp tục nếu thư mục là bản PHP thuần và repository đích là `arapat1412/FinSpaPHP`. Nếu khác, dừng để xác định đúng checkout; không tự đổi remote của bản Laravel sang FinSpaPHP.
4. Fetch bằng tài khoản được phép truy cập repository, kiểm tra lịch sử và diff trước khi commit. Không force push hoặc ghi đè lịch sử.
5. Kiểm thử đúng bản PHP thuần. Kết quả kiểm thử Laravel không chứng minh bản PHP thuần đã được sửa.
6. Sau push, đối chiếu SHA commit cục bộ với SHA nhánh remote và báo rõ repository, nhánh, commit.

## Sự cố đã ghi nhận

Commit `53e186851a5da0a3375b7f6115cc4ddd7ebbb492` đã bị push nhầm lên `arapat1412/FinSpa/main`. Commit đó chứa sửa đổi Laravel; không áp nguyên cây mã hoặc cherry-pick mù vào PHP thuần. Các sửa cần được chuyển tương thích và kiểm thử tại bản PHP thuần trước khi công bố là đã hoàn thành ở FinSpaPHP.
