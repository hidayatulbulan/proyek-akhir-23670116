<?php
// handlers/atlet.php - CRUD /atlet + GET /atlet/{id}/klub (API pihak ketiga TheSportsDB)

const KOLOM_ATLET = 'a.id, a.kode_atlet, a.nama, a.cabang_olahraga, a.tim, a.tinggi_cm, a.berat_kg, a.user_id, u.username AS akun, a.created_at';
const DARI_ATLET  = 'atlet a LEFT JOIN users u ON u.id = a.user_id';

function rapikan_atlet(array $r): array {
    $r['id'] = (int)$r['id']; $r['tinggi_cm'] = (int)$r['tinggi_cm']; $r['berat_kg'] = (float)$r['berat_kg'];
    $r['user_id'] = $r['user_id'] === null ? null : (int)$r['user_id'];
    return $r;
}
function ambil_atlet(int $id): ?array {
    $st = db()->prepare('SELECT ' . KOLOM_ATLET . ' FROM ' . DARI_ATLET . ' WHERE a.id = ?');
    $st->execute([$id]);
    $r = $st->fetch();
    return $r ? rapikan_atlet($r) : null;
}

// Membaca field opsional user_id (akun yang terhubung ke atlet). $diset=false bila field tidak dikirim.
function proses_user_id(array $in, array &$err, &$diset): ?int {
    $diset = array_key_exists('user_id', $in);
    if (!$diset) return null;
    $v = $in['user_id'];
    if ($v === null || $v === '') return null;
    if (!(is_int($v) || (is_string($v) && ctype_digit($v))) || (int)$v < 1)
        { $err['user_id'] = 'Harus ID akun (bilangan bulat) atau null'; return null; }
    $st = db()->prepare('SELECT role FROM users WHERE id = ?');
    $st->execute([(int)$v]);
    $r = $st->fetch();
    if (!$r)                       { $err['user_id'] = 'Akun tidak ditemukan'; return null; }
    if ($r['role'] !== 'atlet')    { $err['user_id'] = 'Akun harus berperan atlet'; return null; }
    return (int)$v;
}
function galat_duplikat_atlet(PDOException $e): never {
    if (($e->errorInfo[1] ?? 0) !== 1062) throw $e;
    $akun = str_contains((string)($e->errorInfo[2] ?? ''), 'uq_atlet_user');
    kirim(409, ['pesan' => $akun ? 'Akun tersebut sudah terhubung ke atlet lain' : 'Kode atlet sudah dipakai atlet lain']);
}

function h_atlet(string $method, ?string $idRaw, ?string $sub, array $me): never {
    if ($idRaw === null) {
        if ($method === 'GET') {                                      // GET /atlet?page=&limit=&q=&sort=
            $page  = param_int('page', 1, 1, 1000000);
            $limit = param_int('limit', 10, 1, 100);
            $where = []; $par = [];
            if (($q = param_teks('q')) !== '')
                { [$w, $p] = kondisi_cari(['a.nama', 'a.kode_atlet', 'a.cabang_olahraga', 'a.tim'], $q); $where[] = $w; $par = $p; }
            if (($c = param_teks('cabang', 50)) !== '') { $where[] = 'a.cabang_olahraga = ?'; $par[] = $c; }
            $order = urutan(['id' => 'a.id', 'kode_atlet' => 'a.kode_atlet', 'nama' => 'a.nama', 'cabang_olahraga' => 'a.cabang_olahraga',
                             'tim' => 'a.tim', 'tinggi_cm' => 'a.tinggi_cm', 'berat_kg' => 'a.berat_kg', 'created_at' => 'a.created_at'], '-id');
            [$rows, $total] = daftar_terpaginasi(KOLOM_ATLET, DARI_ATLET, $where, $par, $order, $page, $limit);
            kirim(200, ['pesan' => 'OK', 'meta' => meta($page, $limit, $total), 'data' => array_map('rapikan_atlet', $rows)]);
        }
        metode_wajib('GET', 'POST');
        wajib_role($me, 'admin', 'pelatih');                          // POST /atlet
        $in = body_json();
        [$d, $err] = validasi_atlet($in);
        $uid = proses_user_id($in, $err, $diset);
        if ($err) kirim(422, ['pesan' => 'Validasi gagal', 'errors' => $err]);
        try {
            db()->prepare('INSERT INTO atlet (kode_atlet,nama,cabang_olahraga,tim,tinggi_cm,berat_kg,user_id) VALUES (?,?,?,?,?,?,?)')
                ->execute([$d['kode_atlet'], $d['nama'], $d['cabang_olahraga'], $d['tim'], $d['tinggi_cm'], $d['berat_kg'], $uid]);
        } catch (PDOException $e) { galat_duplikat_atlet($e); }
        kirim(201, ['pesan' => 'Atlet berhasil ditambahkan', 'data' => ambil_atlet((int)db()->lastInsertId())]);
    }

    // ----- /atlet/{id}... -----
    if ($sub === 'klub') {                                            // GET /atlet/{id}/klub  (TheSportsDB)
        metode_wajib('GET');
        $id = id_valid($idRaw);
        $a = ambil_atlet($id) ?? kirim(404, ['pesan' => "Atlet dengan id $id tidak ditemukan"]);
        $tim = param_teks('tim', 50) ?: $a['tim'];
        $k = ambil_klub($tim);
        $data = ['atlet' => ['id' => $a['id'], 'nama' => $a['nama'], 'tim_dicari' => $tim], 'klub' => $k['data']];
        $ket = $k['basi'] ? 'Layanan luar gagal; ditampilkan data cadangan (cache) yang mungkin sudah lama'
             : ($k['dari_cache'] ? 'Data dari cache lokal' : 'Data terbaru dari TheSportsDB');
        kirim(200, ['pesan' => $ket, 'dari_cache' => $k['dari_cache'], 'basi' => $k['basi'],
                    'diambil_pada' => date('c', $k['waktu']),
                    'sumber' => ['nama' => 'TheSportsDB', 'url' => 'https://www.thesportsdb.com/'], 'data' => $data]);
    }
    if ($sub !== null) kirim(404, ['pesan' => 'Endpoint tidak ditemukan']);

    metode_wajib('GET', 'PUT', 'DELETE');
    if ($method === 'PUT')    wajib_role($me, 'admin', 'pelatih');
    if ($method === 'DELETE') wajib_role($me, 'admin');
    $id = id_valid($idRaw);
    $a = ambil_atlet($id);
    if (!$a) kirim(404, ['pesan' => "Atlet dengan id $id tidak ditemukan"]);

    if ($method === 'GET') kirim(200, ['pesan' => 'OK', 'data' => $a]);

    if ($method === 'PUT') {                                          // user_id yang tidak dikirim dibiarkan seperti semula
        $in = body_json();
        [$d, $err] = validasi_atlet($in);
        $uid = proses_user_id($in, $err, $diset);
        if ($err) kirim(422, ['pesan' => 'Validasi gagal', 'errors' => $err]);
        if (!$diset) $uid = $a['user_id'];
        try {
            db()->prepare('UPDATE atlet SET kode_atlet=?, nama=?, cabang_olahraga=?, tim=?, tinggi_cm=?, berat_kg=?, user_id=? WHERE id=?')
                ->execute([$d['kode_atlet'], $d['nama'], $d['cabang_olahraga'], $d['tim'], $d['tinggi_cm'], $d['berat_kg'], $uid, $id]);
        } catch (PDOException $e) { galat_duplikat_atlet($e); }
        kirim(200, ['pesan' => 'Data atlet berhasil diubah', 'data' => ambil_atlet($id)]);
    }

    db()->prepare('DELETE FROM atlet WHERE id = ?')->execute([$id]);  // jadwal milik atlet ikut terhapus (ON DELETE CASCADE)
    kirim(200, ['pesan' => 'Atlet berhasil dihapus']);
}
