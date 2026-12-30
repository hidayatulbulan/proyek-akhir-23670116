<?php
// handlers/users.php - GET /users, PATCH /users/{id}/role (khusus admin)

function h_users(string $method, ?string $idRaw, ?string $sub, array $me): never {
    wajib_role($me, 'admin');

    if ($idRaw === null) {                                            // GET /users
        metode_wajib('GET');
        $page  = param_int('page', 1, 1, 1000000);
        $limit = param_int('limit', 10, 1, 100);
        $where = []; $par = [];
        if (($q = param_teks('q')) !== '') { [$w, $p] = kondisi_cari(['nama', 'username', 'email'], $q); $where[] = $w; $par = $p; }
        if (($role = param_teks('role', 20)) !== '') {
            if (!in_array($role, SEMUA_ROLE, true)) kirim(400, ['pesan' => 'Filter role tidak valid. Pilihan: ' . implode(', ', SEMUA_ROLE)]);
            $where[] = 'role = ?'; $par[] = $role;
        }
        $order = urutan(['id' => 'id', 'nama' => 'nama', 'username' => 'username', 'email' => 'email',
                         'role' => 'role', 'created_at' => 'created_at'], 'id');
        [$rows, $total] = daftar_terpaginasi('id, nama, username, email, role, created_at', 'users', $where, $par, $order, $page, $limit);
        foreach ($rows as &$r) $r['id'] = (int)$r['id'];
        kirim(200, ['pesan' => 'OK', 'meta' => meta($page, $limit, $total), 'data' => $rows]);
    }

    if ($sub !== 'role') kirim(404, ['pesan' => 'Endpoint tidak ditemukan']);
    metode_wajib('PATCH');                                            // PATCH /users/{id}/role
    $id = id_valid($idRaw);
    $in = body_json();
    $role = is_string($in['role'] ?? null) ? $in['role'] : '';
    if (!in_array($role, SEMUA_ROLE, true))
        kirim(422, ['pesan' => 'Validasi gagal', 'errors' => ['role' => 'Pilihan: ' . implode(', ', SEMUA_ROLE)]]);

    $st = db()->prepare('SELECT id, username FROM users WHERE id = ?');
    $st->execute([$id]);
    $u = $st->fetch();
    if (!$u) kirim(404, ['pesan' => "Pengguna dengan id $id tidak ditemukan"]);
    if ($id === $me['sub']) kirim(422, ['pesan' => 'Admin tidak boleh mengubah role akunnya sendiri']);

    db()->prepare('UPDATE users SET role = ? WHERE id = ?')->execute([$role, $id]);
    kirim(200, ['pesan' => 'Role berhasil diubah', 'data' => ['id' => $id, 'username' => $u['username'], 'role' => $role]]);
}
