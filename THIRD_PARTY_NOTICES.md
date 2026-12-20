# Thư viện và bản quyền

FinSpa PHP thuần được chuyển từ ứng dụng Laravel của cùng dự án. Giữ thông tin ghi công và giấy phép của mã/tài sản kế thừa; không dùng ứng dụng spa bên ngoài làm nền. Runtime bản này chỉ dùng PHP/PDO và tài sản frontend cục bộ, không cần Laravel, Composer hoặc PHPUnit.

| Thành phần | Giấy phép | Nguồn |
|---|---|---|
| Laravel skeleton/framework (ghi công nguồn tham chiếu; không phân phối framework/runtime) | MIT, Taylor Otwell và cộng tác viên | https://github.com/laravel/laravel · https://github.com/laravel/framework |
| Bootstrap | MIT, The Bootstrap Authors / Twitter | https://github.com/twbs/bootstrap |
| Chart.js | MIT, Chart.js Contributors | https://github.com/chartjs/Chart.js |
| Popper | MIT | https://github.com/floating-ui/floating-ui |
| Vite | MIT | https://github.com/vitejs/vite |
| Dart Sass | MIT | https://github.com/sass/dart-sass |

Các bản MIT của Laravel, Bootstrap, Chart.js được giữ thêm trong `licenses/`. `package-lock.json` khóa phiên bản công cụ build và thư viện frontend; dependency npm có LICENSE/metadata riêng sau `npm ci`. Vite, Sass và Node chỉ phục vụ build, CSS/JS đã build được bàn giao sẵn. Bộ test là PHP thuần. PHP, Apache, Node và MySQL giữ giấy phép riêng của nhà phát hành; bộ portable kiểm chứng không nằm trong ZIP ứng dụng. MySQL Community dùng GPLv2 với các ngoại lệ đi kèm. Không xóa ghi công trong mã/tài sản được phân phối.
