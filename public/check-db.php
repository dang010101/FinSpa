<?php
try {
    $pdo = new PDO(
        "mysql:host=127.0.0.1;port=3306;dbname=finspa_phpthuan;charset=utf8mb4",
        "finspa_phpthuan",
        "dang18062003",
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
    echo "PDO CONNECT OK<br>";
    echo "MySQL: " . $pdo->query("SELECT VERSION()")->fetchColumn();
} catch (Throwable $e) {
    echo get_class($e) . ": " . $e->getMessage();
}
