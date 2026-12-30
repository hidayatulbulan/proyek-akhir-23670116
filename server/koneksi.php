<?php
// koneksi.php - satu koneksi PDO yang dipakai bersama (konfigurasi dari .env)
function db(): PDO {
    static $pdo = null;                           // dibuat sekali, dipakai ulang
    if ($pdo === null) {
        $pdo = new PDO(
            'mysql:host=' . env('DB_HOST', 'localhost') . ';port=' . env('DB_PORT', '3306')
                . ';dbname=' . env('DB_NAME', 'api_atlet') . ';charset=utf8mb4',
            env('DB_USER', 'root'), env('DB_PASS', ''),
            [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,                    // prepared statement asli
                PDO::MYSQL_ATTR_INIT_COMMAND => "SET time_zone = '+07:00'", // log dalam WIB
            ]
        );
    }
    return $pdo;
}
