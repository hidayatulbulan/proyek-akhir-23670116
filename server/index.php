<?php
// index.php - router tunggal REST API (Proyek Akhir: Aplikasi Atlet)
// Bulan Hidayatul Hikmah - 23670116
date_default_timezone_set('Asia/Jakarta');
require __DIR__ . '/env.php';
require __DIR__ . '/koneksi.php';
require __DIR__ . '/jwt.php';
require __DIR__ . '/fungsi.php';
require __DIR__ . '/thirdparty.php';
foreach (['auth', 'users', 'atlet', 'jadwal', 'logs'] as $h) require __DIR__ . "/handlers/$h.php";

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Authorization, Content-Type');
header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
header('Access-Control-Expose-Headers: Retry-After');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); catat_log(204, 'Preflight CORS'); exit; }

// Error tak terduga: detail ke error_log server, klien hanya dapat pesan umum
set_exception_handler(function (Throwable $e) {
    error_log($e);
    kirim(500, ['pesan' => 'Terjadi kesalahan pada server']);
});

$method = $_SERVER['REQUEST_METHOD'];
$seg = array_values(array_filter(explode('/', rute_path()), 'strlen'));
$res = $seg[0] ?? '';
$a   = $seg[1] ?? null;
$b   = $seg[2] ?? null;
if (count($seg) > 3) kirim(404, ['pesan' => 'Endpoint tidak ditemukan']);

if ($res === '') {
    kirim(200, ['pesan' => 'API Atlet berjalan', 'data' => ['nama' => 'API Atlet', 'versi' => '1.0',
        'pembuat' => 'Bulan Hidayatul Hikmah (23670116)', 'dokumentasi' => '../docs/']]);
}

if ($res === 'auth') {                                                // endpoint publik
    if ($b !== null) kirim(404, ['pesan' => 'Endpoint tidak ditemukan']);
    switch ($a) {
        case 'register': metode_wajib('POST'); h_register();
        case 'login':    metode_wajib('POST'); h_login();
        case 'me':       metode_wajib('GET');  h_me(autentikasi());
        default:         kirim(404, ['pesan' => 'Endpoint tidak ditemukan']);
    }
}

if (!in_array($res, ['users', 'atlet', 'jadwal-latihan', 'logs'], true)) kirim(404, ['pesan' => 'Endpoint tidak ditemukan']);

$me = autentikasi();                                                  // semua rute di bawah wajib token
switch ($res) {
    case 'users':          h_users($method, $a, $b, $me);
    case 'atlet':          h_atlet($method, $a, $b, $me);
    case 'jadwal-latihan': h_jadwal($method, $a, $b, $me);
    case 'logs':
        if ($a !== null) kirim(404, ['pesan' => 'Endpoint tidak ditemukan']);
        h_logs($method, $me);
}
