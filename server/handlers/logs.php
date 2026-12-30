<?php
// handlers/logs.php - GET /logs (khusus admin): filter ?status= ?username= ?jenis= ?method=, paginasi, sort

function h_logs(string $method, array $me): never {
    wajib_role($me, 'admin');
    metode_wajib('GET');
    $page  = param_int('page', 1, 1, 1000000);
    $limit = param_int('limit', 20, 1, 200);
    $where = []; $par = [];
    if (($s = param_teks('status', 3)) !== '') {
        if (!ctype_digit($s) || (int)$s < 100 || (int)$s > 599) kirim(400, ['pesan' => 'Filter status harus kode HTTP 100-599']);
        $where[] = 'status = ?'; $par[] = (int)$s;
    }
    if (($u = param_teks('username', 30)) !== '') { $where[] = 'username LIKE ?'; $par[] = '%' . addcslashes($u, '%_\\') . '%'; }
    if (($jn = param_teks('jenis', 20)) !== '') {
        if (!in_array($jn, ['request', 'pihak_ketiga'], true)) kirim(400, ['pesan' => 'Filter jenis: request atau pihak_ketiga']);
        $where[] = 'jenis = ?'; $par[] = $jn;
    }
    if (($m = strtoupper(param_teks('method', 10))) !== '') { $where[] = 'method = ?'; $par[] = $m; }
    $order = urutan(['id' => 'id', 'waktu' => 'waktu', 'status' => 'status', 'username' => 'username', 'durasi_ms' => 'durasi_ms'], '-id');
    [$rows, $total] = daftar_terpaginasi('id, waktu, jenis, method, path, status, ip, username, durasi_ms, pesan', 'log_api', $where, $par, $order, $page, $limit);
    foreach ($rows as &$r) { $r['id'] = (int)$r['id']; $r['status'] = (int)$r['status']; $r['durasi_ms'] = (int)$r['durasi_ms']; }
    kirim(200, ['pesan' => 'OK', 'meta' => meta($page, $limit, $total), 'data' => $rows]);
}
