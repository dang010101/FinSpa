<?php
// Sao chép thành local.php, điền tài khoản MySQL riêng; không dùng DB/secret Laravel.
return [
    'app_url' => 'http://localhost:8086',
    'database' => ['host' => '127.0.0.1', 'port' => 3306, 'name' => 'finspa_phpthuan', 'user' => 'finspa_phpthuan', 'password' => ''],
    'test_database' => ['host' => '127.0.0.1', 'port' => 3306, 'name' => 'finspa_phpthuan_test', 'user' => 'finspa_phpthuan_test', 'password' => ''],
    'restore_database' => ['host' => '127.0.0.1', 'port' => 3306, 'name' => 'finspa_phpthuan_restore_test', 'user' => 'finspa_phpthuan_restore_test', 'password' => ''],
    'session_secure' => false,
    'social' => ['zalo' => 'https://zalo.me/', 'facebook' => 'https://www.facebook.com/'],
    'sepay' => [
        'bank_code' => '',          // VD: MBBank, VCB, ACB, TPBank
        'account_number' => '',     // Số tài khoản ngân hàng nhận tiền
        'account_name' => '',       // Tên chủ tài khoản để đối chiếu
        'webhook_api_key' => '',    // API Key xác thực Header Authorization: Apikey <API_KEY>
        'code_prefix' => 'FINSPA',  // Tiền tố nội dung chuyển khoản (in hoa không dấu)
        'expire_minutes' => 15,     // Thời hạn mã QR (phút)
    ],
];
