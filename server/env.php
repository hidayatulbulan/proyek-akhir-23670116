<?php
// env.php - membaca pengaturan dari file .env (root proyek) atau variabel lingkungan (Docker).
// Rahasia (JWT_SECRET, password database, API key) TIDAK ditulis di kode.
function muat_env(): array {
    static $env = null;
    if ($env !== null) return $env;
    $env = [];
    $file = dirname(__DIR__) . '/.env';
    if (is_readable($file)) {
        foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $baris) {
            $baris = trim($baris);
            if ($baris === '' || $baris[0] === '#' || !str_contains($baris, '=')) continue;
            [$k, $v] = explode('=', $baris, 2);
            $env[trim($k)] = trim(trim($v), "\"'");
        }
    }
    return $env;
}

function env(string $kunci, ?string $default = null): ?string {
    $os = getenv($kunci);                         // variabel lingkungan (Docker) didahulukan
    if ($os !== false && $os !== '') return $os;
    return muat_env()[$kunci] ?? $default;
}
