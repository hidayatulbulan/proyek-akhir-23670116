<?php
// handlers/jadwal.php - resource kedua /jadwal-latihan (berelasi ke atlet & users) + GET /jadwal-latihan/{id}/cuaca (Open-Meteo)
//
// Kepemilikan data:
//   admin   : semua jadwal
//   pelatih : hanya jadwal yang ia buat sendiri (created_by)
//   atlet   : hanya jadwal atlet yang akunnya terhubung ke dirinya (atlet.user_id); boleh mengubah status & catatan saja

const KOLOM_JADWAL = "j.id, j.atlet_id, a.nama AS nama_atlet, a.user_id AS atlet_user_id, j.judul, j.tanggal,
    TIME_FORMAT(j.jam_mulai, '%H:%i') AS jam_mulai, TIME_FORMAT(j.jam_selesai, '%H:%i') AS jam_selesai,
    j.lokasi, j.latitude, j.longitude, j.catatan, j.status, j.created_by, cu.username AS dibuat_oleh, j.created_at";
const DARI_JADWAL = 'jadwal_latihan j JOIN atlet a ON a.id = j.atlet_id JOIN users cu ON cu.id = j.created_by';

function rapikan_jadwal(array $r): array {
    foreach (['id', 'atlet_id', 'created_by'] as $k) $r[$k] = (int)$r[$k];
    $r['latitude'] = (float)$r['latitude']; $r['longitude'] = (float)$r['longitude'];
    unset($r['atlet_user_id']);
    return $r;
}
function ambil_jadwal(int $id): ?array {
    $st = db()->prepare('SELECT ' . KOLOM_JADWAL . ' FROM ' . DARI_JADWAL . ' WHERE j.id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;                 // mentah (masih ada atlet_user_id untuk cek kepemilikan)
}
function boleh_lihat_jadwal(array $j, array $me): bool {
    return $me['role'] === 'admin'
        || ($me['role'] === 'pelatih' && (int)$j['created_by'] === $me['sub'])
        || ($me['role'] === 'atlet'   && $j['atlet_user_id'] !== null && (int)$j['atlet_user_id'] === $me['sub']);
}
function boleh_ubah_jadwal(array $j, array $me): bool {
    return $me['role'] === 'admin' || ($me['role'] === 'pelatih' && (int)$j['created_by'] === $me['sub']);
}
function tolak_kepemilikan(): never { kirim(403, ['pesan' => 'Akses ditolak: jadwal ini bukan milik Anda']); }

function pastikan_atlet_ada(array $d): void {
    $st = db()->prepare('SELECT id FROM atlet WHERE id = ?');
    $st->execute([$d['atlet_id']]);
    if (!$st->fetch()) kirim(422, ['pesan' => 'Validasi gagal', 'errors' => ['atlet_id' => 'Atlet tidak ditemukan']]);
}
// Satu atlet tidak boleh punya dua jadwal yang waktunya beririsan pada tanggal yang sama -> 409
function cek_bentrok(array $d, int $kecualiId = 0): void {
    if ($d['status'] === 'batal') return;
    $st = db()->prepare("SELECT judul FROM jadwal_latihan WHERE atlet_id = ? AND tanggal = ? AND status <> 'batal'
                         AND jam_mulai < ? AND jam_selesai > ? AND id <> ? LIMIT 1");
    $st->execute([$d['atlet_id'], $d['tanggal'], $d['jam_selesai'], $d['jam_mulai'], $kecualiId]);
    if ($r = $st->fetch()) kirim(409, ['pesan' => 'Jadwal bentrok dengan jadwal lain atlet ini: "' . $r['judul'] . '"']);
}
function simpan_kolom(array $d): array {
    return [$d['atlet_id'], $d['judul'], $d['tanggal'], $d['jam_mulai'], $d['jam_selesai'], $d['lokasi'],
            $d['latitude'], $d['longitude'], $d['catatan'], $d['status']];
}

function saran_latihan(array $h): string {
    if (($h['peluang_hujan_persen'] ?? 0) >= 60 || str_contains($h['kondisi'], 'petir') || str_contains($h['kondisi'], 'lebat'))
        return 'Peluang hujan tinggi: siapkan lokasi latihan dalam ruangan atau jadwal pengganti.';
    if (($h['suhu_maks_c'] ?? 0) >= 33)
        return 'Cuaca panas: hindari latihan di siang hari, siapkan cairan dan istirahat tambahan.';
    if (($h['peluang_hujan_persen'] ?? 0) >= 30)
        return 'Ada kemungkinan hujan ringan: bawa jas hujan dan pantau cuaca sebelum berangkat.';
    return 'Cuaca mendukung untuk latihan di luar ruangan.';
}

function h_jadwal(string $method, ?string $idRaw, ?string $sub, array $me): never {
    if ($idRaw === null) {
        if ($method === 'GET') {                                      // GET /jadwal-latihan
            $page  = param_int('page', 1, 1, 1000000);
            $limit = param_int('limit', 10, 1, 100);
            $where = []; $par = [];
            if ($me['role'] === 'pelatih') { $where[] = 'j.created_by = ?'; $par[] = $me['sub']; }
            if ($me['role'] === 'atlet')   { $where[] = 'a.user_id = ?';    $par[] = $me['sub']; }
            if (($q = param_teks('q')) !== '')
                { [$w, $p] = kondisi_cari(['j.judul', 'j.lokasi', 'a.nama'], $q); $where[] = $w; $par = array_merge($par, $p); }
            if (($s = param_teks('status', 20)) !== '') {
                if (!in_array($s, STATUS_JADWAL, true)) kirim(400, ['pesan' => 'Filter status tidak valid. Pilihan: ' . implode(', ', STATUS_JADWAL)]);
                $where[] = 'j.status = ?'; $par[] = $s;
            }
            if (($t = param_teks('tanggal', 10)) !== '') {
                $dt = DateTime::createFromFormat('!Y-m-d', $t);
                if (!$dt || $dt->format('Y-m-d') !== $t) kirim(400, ['pesan' => 'Filter tanggal harus berformat YYYY-MM-DD']);
                $where[] = 'j.tanggal = ?'; $par[] = $t;
            }
            if (($at = param_teks('atlet_id', 10)) !== '') {
                if (!ctype_digit($at)) kirim(400, ['pesan' => 'Filter atlet_id harus bilangan bulat']);
                $where[] = 'j.atlet_id = ?'; $par[] = (int)$at;
            }
            $order = urutan(['id' => 'j.id', 'tanggal' => 'j.tanggal', 'judul' => 'j.judul', 'lokasi' => 'j.lokasi',
                             'status' => 'j.status', 'nama_atlet' => 'a.nama', 'created_at' => 'j.created_at'], '-tanggal');
            [$rows, $total] = daftar_terpaginasi(KOLOM_JADWAL, DARI_JADWAL, $where, $par, $order . ', j.jam_mulai ASC', $page, $limit);
            kirim(200, ['pesan' => 'OK', 'meta' => meta($page, $limit, $total), 'data' => array_map('rapikan_jadwal', $rows)]);
        }
        metode_wajib('GET', 'POST');
        wajib_role($me, 'admin', 'pelatih');                          // POST /jadwal-latihan
        [$d, $err] = validasi_jadwal(body_json());
        if ($err) kirim(422, ['pesan' => 'Validasi gagal', 'errors' => $err]);
        pastikan_atlet_ada($d);
        cek_bentrok($d);
        db()->prepare('INSERT INTO jadwal_latihan (atlet_id,judul,tanggal,jam_mulai,jam_selesai,lokasi,latitude,longitude,catatan,status,created_by)
                       VALUES (?,?,?,?,?,?,?,?,?,?,?)')->execute([...simpan_kolom($d), $me['sub']]);
        kirim(201, ['pesan' => 'Jadwal latihan berhasil ditambahkan', 'data' => rapikan_jadwal(ambil_jadwal((int)db()->lastInsertId()))]);
    }

    // ----- /jadwal-latihan/{id}... -----
    if ($sub === 'cuaca') {                                           // GET /jadwal-latihan/{id}/cuaca (Open-Meteo)
        metode_wajib('GET');
        $id = id_valid($idRaw);
        $j = ambil_jadwal($id) ?? kirim(404, ['pesan' => "Jadwal dengan id $id tidak ditemukan"]);
        if (!boleh_lihat_jadwal($j, $me)) tolak_kepemilikan();
        $c = ambil_cuaca((float)$j['latitude'], (float)$j['longitude']);
        $hari = $c['data']['hari'];
        $untukJadwal = null;
        foreach ($hari as $h) if ($h['tanggal'] === $j['tanggal']) { $untukJadwal = $h; break; }
        $ket = $c['basi'] ? 'Layanan cuaca gagal; ditampilkan data cadangan (cache) yang mungkin sudah lama'
             : ($c['dari_cache'] ? 'Data dari cache lokal (diperbarui tiap 30 menit)' : 'Data terbaru dari Open-Meteo');
        kirim(200, ['pesan' => $ket, 'dari_cache' => $c['dari_cache'], 'basi' => $c['basi'], 'diambil_pada' => date('c', $c['waktu']),
            'sumber' => ['nama' => 'Open-Meteo', 'url' => 'https://open-meteo.com/', 'lisensi' => 'CC BY 4.0 - Weather data by Open-Meteo.com'],
            'data' => [
                'jadwal' => ['id' => (int)$j['id'], 'judul' => $j['judul'], 'tanggal' => $j['tanggal'], 'lokasi' => $j['lokasi'],
                             'latitude' => (float)$j['latitude'], 'longitude' => (float)$j['longitude']],
                'prakiraan_jadwal' => $untukJadwal,
                'saran' => $untukJadwal ? saran_latihan($untukJadwal) : null,
                'keterangan' => $untukJadwal ? null : 'Tanggal jadwal di luar rentang prakiraan (hari ini sampai 15 hari ke depan)',
                'prakiraan_7_hari' => array_slice($hari, 0, 7),
            ]]);
    }
    if ($sub !== null) kirim(404, ['pesan' => 'Endpoint tidak ditemukan']);

    metode_wajib('GET', 'PUT', 'PATCH', 'DELETE');
    $id = id_valid($idRaw);
    $j = ambil_jadwal($id);
    if (!$j) kirim(404, ['pesan' => "Jadwal dengan id $id tidak ditemukan"]);

    if ($method === 'GET') {
        if (!boleh_lihat_jadwal($j, $me)) tolak_kepemilikan();
        kirim(200, ['pesan' => 'OK', 'data' => rapikan_jadwal($j)]);
    }

    if ($method === 'PATCH') {                                        // ubah sebagian field
        if (!boleh_lihat_jadwal($j, $me)) tolak_kepemilikan();
        $in = body_json();
        $boleh = $me['role'] === 'atlet' ? ['status', 'catatan']
               : ['atlet_id', 'judul', 'tanggal', 'jam_mulai', 'jam_selesai', 'lokasi', 'latitude', 'longitude', 'catatan', 'status'];
        if ($me['role'] === 'atlet' && array_diff(array_keys($in), $boleh))
            kirim(403, ['pesan' => 'Akses ditolak: atlet hanya boleh mengubah status dan catatan']);
        $ubah = array_intersect_key($in, array_flip($boleh));
        if (!$ubah) kirim(422, ['pesan' => 'Tidak ada field yang dapat diubah', 'errors' => ['body' => 'Kirim salah satu dari: ' . implode(', ', $boleh)]]);
        $gabung = array_merge(array_intersect_key($j, array_flip(['atlet_id', 'judul', 'tanggal', 'jam_mulai', 'jam_selesai',
                                                                     'lokasi', 'latitude', 'longitude', 'catatan', 'status'])), $ubah);
        [$d, $err] = validasi_jadwal($gabung);
        if ($err) kirim(422, ['pesan' => 'Validasi gagal', 'errors' => $err]);
        if (isset($ubah['atlet_id'])) pastikan_atlet_ada($d);
        cek_bentrok($d, $id);
        db()->prepare('UPDATE jadwal_latihan SET atlet_id=?, judul=?, tanggal=?, jam_mulai=?, jam_selesai=?, lokasi=?, latitude=?, longitude=?, catatan=?, status=? WHERE id=?')
            ->execute([...simpan_kolom($d), $id]);
        kirim(200, ['pesan' => 'Jadwal latihan berhasil diperbarui', 'data' => rapikan_jadwal(ambil_jadwal($id))]);
    }

    wajib_role($me, 'admin', 'pelatih');                              // PUT / DELETE
    if (!boleh_ubah_jadwal($j, $me)) tolak_kepemilikan();

    if ($method === 'PUT') {
        [$d, $err] = validasi_jadwal(body_json());
        if ($err) kirim(422, ['pesan' => 'Validasi gagal', 'errors' => $err]);
        pastikan_atlet_ada($d);
        cek_bentrok($d, $id);
        db()->prepare('UPDATE jadwal_latihan SET atlet_id=?, judul=?, tanggal=?, jam_mulai=?, jam_selesai=?, lokasi=?, latitude=?, longitude=?, catatan=?, status=? WHERE id=?')
            ->execute([...simpan_kolom($d), $id]);
        kirim(200, ['pesan' => 'Jadwal latihan berhasil diubah', 'data' => rapikan_jadwal(ambil_jadwal($id))]);
    }

    db()->prepare('DELETE FROM jadwal_latihan WHERE id = ?')->execute([$id]);
    kirim(200, ['pesan' => 'Jadwal latihan berhasil dihapus']);
}
