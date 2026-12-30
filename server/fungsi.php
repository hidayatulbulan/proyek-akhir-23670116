<?php
// fungsi.php - fungsi bantu: respons, log, autentikasi, otorisasi, paginasi, validasi, rate limit
$GLOBALS['pengguna'] = null;               // username yang sedang request (untuk log)
$GLOBALS['mulai']    = microtime(true);    // untuk menghitung durasi (ms)

const BATAS_GAGAL   = 5;                   // maksimal login gagal ...
const JENDELA_DETIK = 300;                 // ... dalam 5 menit per IP
const SEMUA_ROLE    = ['admin', 'pelatih', 'atlet'];

function rute_path(): string {
    $base = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/');
    $uri  = rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/');
    return '/' . trim(substr($uri, strlen($base)), '/');
}

// ---------- Respons & logging ----------
// Satu pintu keluar: kirim JSON, catat log, selesai.
function kirim(int $status, array $body, array $header = []): never {
    http_response_code($status);
    foreach ($header as $k => $v) header("$k: $v");
    $body = ['sukses' => $status < 400] + $body;
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
                          | JSON_PRESERVE_ZERO_FRACTION | JSON_INVALID_UTF8_SUBSTITUTE);
    catat_log($status, (string)($body['pesan'] ?? 'OK'));
    exit;
}

function durasi_ms(): int { return (int)round((microtime(true) - $GLOBALS['mulai']) * 1000); }

// Log request. Yang dicatat hanya path (tanpa query & body), sehingga password/token tidak ikut tercatat.
function catat_log(int $status, string $pesan): void {
    try {
        db()->prepare('INSERT INTO log_api (jenis,method,path,status,ip,username,durasi_ms,pesan) VALUES (?,?,?,?,?,?,?,?)')
            ->execute(['request', $_SERVER['REQUEST_METHOD'], mb_substr(rute_path(), 0, 255), $status,
                       $_SERVER['REMOTE_ADDR'] ?? '-', $GLOBALS['pengguna'], durasi_ms(), mb_substr($pesan, 0, 255)]);
    } catch (Throwable $e) { error_log($e->getMessage()); }   // gagal log tidak boleh merusak respons
}

// Log panggilan keluar ke API pihak ketiga (berhasil/gagal). $urlBersih = alamat tanpa API key.
function catat_log_luar(string $urlBersih, int $status, int $durasi, string $pesan): void {
    try {
        db()->prepare('INSERT INTO log_api (jenis,method,path,status,ip,username,durasi_ms,pesan) VALUES (?,?,?,?,?,?,?,?)')
            ->execute(['pihak_ketiga', 'GET', mb_substr($urlBersih, 0, 255), $status,
                       $_SERVER['REMOTE_ADDR'] ?? '-', $GLOBALS['pengguna'], $durasi, mb_substr($pesan, 0, 255)]);
    } catch (Throwable $e) { error_log($e->getMessage()); }
}

function metode_wajib(string ...$boleh): void {
    if (!in_array($_SERVER['REQUEST_METHOD'], $boleh, true))
        kirim(405, ['pesan' => 'Metode tidak didukung. Gunakan: ' . implode(', ', $boleh)],
              ['Allow' => implode(', ', $boleh)]);
}

function body_json(): array {
    $data = json_decode(file_get_contents('php://input'), true);
    if (!is_array($data) || ($data && array_is_list($data)))
        kirim(400, ['pesan' => 'Body harus berupa objek JSON yang valid']);
    return $data;
}

function id_valid(?string $id): int {
    if ($id === null || !ctype_digit($id) || (int)$id < 1)
        kirim(400, ['pesan' => 'ID tidak valid: harus bilangan bulat positif']);
    return (int)$id;
}

// ---------- Autentikasi & otorisasi ----------
function header_authorization(): string {
    $h = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    if ($h === '' && function_exists('getallheaders'))
        foreach (getallheaders() as $k => $v) if (strcasecmp($k, 'Authorization') === 0) $h = $v;
    return $h;
}

// Memeriksa token (tanda tangan + exp). Role diambil dari database agar perubahan role
// oleh admin langsung berlaku dan akun yang sudah dihapus tidak bisa memakai token lama.
function autentikasi(): array {
    if (!preg_match('/^Bearer\s+(\S+)$/i', header_authorization(), $m))
        kirim(401, ['pesan' => 'Token tidak ditemukan. Kirim header Authorization: Bearer <token>']);
    try {
        $payload = jwt_decode($m[1]);
    } catch (RuntimeException $e) {
        kirim(401, ['pesan' => $e->getMessage()]);
    }
    $st = db()->prepare('SELECT id, username, role FROM users WHERE id = ?');
    $st->execute([(int)$payload['sub']]);
    $u = $st->fetch();
    if (!$u || $u['username'] !== $payload['username']) kirim(401, ['pesan' => 'Token tidak valid']);
    $GLOBALS['pengguna'] = $u['username'];
    return ['sub' => (int)$u['id'], 'username' => $u['username'], 'role' => $u['role'], 'exp' => (int)$payload['exp']];
}

function wajib_role(array $me, string ...$role): void {
    if (!in_array($me['role'], $role, true))
        kirim(403, ['pesan' => 'Akses ditolak: hanya ' . implode('/', $role) . ' yang boleh melakukan ini']);
}

// ---------- Rate limiting login ----------
function cek_rate_limit(): void {
    $st = db()->prepare('SELECT COUNT(*) n, TIMESTAMPDIFF(SECOND, MIN(waktu), NOW()) umur FROM login_gagal
                         WHERE ip = ? AND waktu > NOW() - INTERVAL ' . JENDELA_DETIK . ' SECOND');
    $st->execute([$_SERVER['REMOTE_ADDR'] ?? '-']);
    $r = $st->fetch();
    if ((int)$r['n'] >= BATAS_GAGAL) {
        $sisa = max(1, JENDELA_DETIK - (int)$r['umur']);
        kirim(429, ['pesan' => "Terlalu banyak percobaan login. Coba lagi dalam $sisa detik", 'retry_after' => $sisa],
              ['Retry-After' => (string)$sisa]);
    }
}
function catat_gagal(): void  { db()->prepare('INSERT INTO login_gagal (ip) VALUES (?)')->execute([$_SERVER['REMOTE_ADDR'] ?? '-']); }
function reset_gagal(): void  { db()->prepare('DELETE FROM login_gagal WHERE ip = ?')->execute([$_SERVER['REMOTE_ADDR'] ?? '-']); }

// ---------- Query string: paginasi, urutan, pencarian ----------
function param_int(string $nama, int $default, int $min, int $maks): int {
    if (!isset($_GET[$nama]) || $_GET[$nama] === '') return $default;
    $v = $_GET[$nama];
    if (!is_string($v) || !ctype_digit($v)) kirim(400, ['pesan' => "Parameter $nama harus bilangan bulat"]);
    return min($maks, max($min, (int)$v));
}
function param_teks(string $nama, int $maks = 100): string {
    $v = $_GET[$nama] ?? '';
    if (!is_string($v)) kirim(400, ['pesan' => "Parameter $nama tidak valid"]);
    $v = trim($v);
    if (mb_strlen($v) > $maks) kirim(400, ['pesan' => "Parameter $nama maksimal $maks karakter"]);
    return $v;
}
// ?sort=nama (naik) atau ?sort=-nama (turun); hanya kolom pada daftar putih yang diterima
function urutan(array $boleh, string $default): string {
    $s = param_teks('sort', 30) ?: $default;
    $arah = 'ASC';
    if ($s[0] === '-') { $arah = 'DESC'; $s = substr($s, 1); }
    if (!isset($boleh[$s]))
        kirim(400, ['pesan' => 'Nilai sort tidak valid. Pilihan: ' . implode(', ', array_keys($boleh)) . ' (awali dengan - untuk menurun)']);
    return $boleh[$s] . " $arah";
}
// Kondisi pencarian LIKE pada beberapa kolom -> [sql, parameter]
function kondisi_cari(array $kolom, string $q): array {
    $like = '%' . addcslashes($q, '%_\\') . '%';
    return ['(' . implode(' OR ', array_map(fn($k) => "$k LIKE ?", $kolom)) . ')', array_fill(0, count($kolom), $like)];
}
// Menjalankan query berpaginasi. $dari/$order hanya berisi teks tetap dari kode (bukan input pengguna).
function daftar_terpaginasi(string $kolom, string $dari, array $where, array $param, string $order, int $page, int $limit): array {
    $w = $where ? 'WHERE ' . implode(' AND ', $where) : '';
    $c = db()->prepare("SELECT COUNT(*) FROM $dari $w");
    $c->execute($param);
    $total = (int)$c->fetchColumn();
    $st = db()->prepare("SELECT $kolom FROM $dari $w ORDER BY $order LIMIT ? OFFSET ?");
    $i = 1;
    foreach ($param as $v) $st->bindValue($i++, $v);
    $st->bindValue($i++, $limit, PDO::PARAM_INT);
    $st->bindValue($i,   ($page - 1) * $limit, PDO::PARAM_INT);
    $st->execute();
    return [$st->fetchAll(), $total];
}
function meta(int $page, int $limit, int $total): array {
    return ['page' => $page, 'limit' => $limit, 'total' => $total, 'total_pages' => max(1, (int)ceil($total / $limit))];
}

// ---------- Validasi ----------
function teks_in(array $in, string $f): string { return isset($in[$f]) && is_string($in[$f]) ? trim($in[$f]) : ''; }

function validasi_register(array $in): array {
    $err = []; $d = [];
    $nama = teks_in($in, 'nama');
    if ($nama === '') $err['nama'] = 'Wajib diisi';
    elseif (mb_strlen($nama) < 2 || mb_strlen($nama) > 100) $err['nama'] = 'Panjang harus 2-100 karakter';
    else $d['nama'] = $nama;

    $u = teks_in($in, 'username');
    if ($u === '') $err['username'] = 'Wajib diisi';
    elseif (!preg_match('/^[A-Za-z0-9]{4,30}\z/', $u)) $err['username'] = 'Harus 4-30 karakter, hanya huruf dan angka';
    else $d['username'] = $u;

    $e = strtolower(teks_in($in, 'email'));
    if ($e === '') $err['email'] = 'Wajib diisi';
    elseif (strlen($e) > 100 || !filter_var($e, FILTER_VALIDATE_EMAIL)) $err['email'] = 'Format email tidak valid';
    else $d['email'] = $e;

    $p = isset($in['password']) && is_string($in['password']) ? $in['password'] : '';
    if ($p === '') $err['password'] = 'Wajib diisi';
    elseif (mb_strlen($p) < 8) $err['password'] = 'Minimal 8 karakter';
    elseif (strlen($p) > 72) $err['password'] = 'Maksimal 72 karakter';
    else $d['password'] = $p;
    return [$d, $err];
}

function validasi_atlet(array $in): array {
    $err = []; $d = [];
    foreach (['kode_atlet' => [3, 20], 'nama' => [2, 100], 'cabang_olahraga' => [2, 50], 'tim' => [2, 50]] as $f => [$min, $max]) {
        $v = teks_in($in, $f);
        $len = mb_strlen($v);
        if ($v === '')                      $err[$f] = 'Wajib diisi';
        elseif ($len < $min || $len > $max) $err[$f] = "Panjang harus $min-$max karakter";
        else $d[$f] = $v;
    }
    if (isset($d['kode_atlet']) && !preg_match('/^[A-Za-z0-9-]+\z/', $d['kode_atlet']))
        { $err['kode_atlet'] = 'Hanya huruf, angka, dan tanda minus'; unset($d['kode_atlet']); }
    if (isset($d['kode_atlet'])) $d['kode_atlet'] = strtoupper($d['kode_atlet']);

    $t = $in['tinggi_cm'] ?? null;
    if (!is_numeric($t) || (int)$t != $t || $t < 100 || $t > 250) $err['tinggi_cm'] = 'Harus bilangan bulat 100-250';
    else $d['tinggi_cm'] = (int)$t;

    $b = $in['berat_kg'] ?? null;
    if (!is_numeric($b) || $b < 30 || $b > 200) $err['berat_kg'] = 'Harus angka 30-200';
    else $d['berat_kg'] = round((float)$b, 1);
    return [$d, $err];
}

function validasi_jadwal(array $in): array {
    $err = []; $d = [];
    $a = $in['atlet_id'] ?? null;
    if (!(is_int($a) || (is_string($a) && ctype_digit($a))) || (int)$a < 1) $err['atlet_id'] = 'Wajib berupa ID atlet (bilangan bulat positif)';
    else $d['atlet_id'] = (int)$a;

    foreach (['judul' => [3, 100]] as $f => [$min, $max]) {
        $v = teks_in($in, $f);
        if ($v === '') $err[$f] = 'Wajib diisi';
        elseif (mb_strlen($v) < $min || mb_strlen($v) > $max) $err[$f] = "Panjang harus $min-$max karakter";
        else $d[$f] = $v;
    }
    $tgl = teks_in($in, 'tanggal');
    $dt  = DateTime::createFromFormat('!Y-m-d', $tgl);
    if ($tgl === '') $err['tanggal'] = 'Wajib diisi';
    elseif (!$dt || $dt->format('Y-m-d') !== $tgl) $err['tanggal'] = 'Format harus YYYY-MM-DD dan tanggal yang valid';
    else $d['tanggal'] = $tgl;

    foreach (['jam_mulai', 'jam_selesai'] as $f) {
        $v = teks_in($in, $f);
        if ($v === '') $err[$f] = 'Wajib diisi';
        elseif (!preg_match('/^([01]\d|2[0-3]):[0-5]\d\z/', $v)) $err[$f] = 'Format harus HH:MM (00:00-23:59)';
        else $d[$f] = $v;
    }
    if (isset($d['jam_mulai'], $d['jam_selesai']) && $d['jam_selesai'] <= $d['jam_mulai'])
        $err['jam_selesai'] = 'Harus lebih besar dari jam_mulai';

    $lok = teks_in($in, 'lokasi');
    if ($lok === '') $err['lokasi'] = 'Wajib diisi';
    elseif (mb_strlen($lok) < 2 || mb_strlen($lok) > 100) $err['lokasi'] = 'Panjang harus 2-100 karakter';
    else $d['lokasi'] = $lok;

    $la = $in['latitude'] ?? null;
    if (!is_numeric($la) || $la < -90 || $la > 90) $err['latitude'] = 'Harus angka -90 sampai 90';
    else $d['latitude'] = round((float)$la, 6);
    $lo = $in['longitude'] ?? null;
    if (!is_numeric($lo) || $lo < -180 || $lo > 180) $err['longitude'] = 'Harus angka -180 sampai 180';
    else $d['longitude'] = round((float)$lo, 6);

    $cat = $in['catatan'] ?? null;
    if ($cat === null || $cat === '') $d['catatan'] = null;
    elseif (!is_string($cat) || mb_strlen(trim($cat)) > 255) $err['catatan'] = 'Teks maksimal 255 karakter';
    else $d['catatan'] = trim($cat);

    $s = $in['status'] ?? 'terjadwal';
    if (!is_string($s) || !in_array($s, STATUS_JADWAL, true)) $err['status'] = 'Pilihan: ' . implode(', ', STATUS_JADWAL);
    else $d['status'] = $s;
    return [$d, $err];
}
const STATUS_JADWAL = ['terjadwal', 'selesai', 'batal'];
