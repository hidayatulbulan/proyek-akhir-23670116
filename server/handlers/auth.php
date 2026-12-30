<?php
// handlers/auth.php - POST /auth/register, POST /auth/login, GET /auth/me

function h_register(): never {
    [$d, $err] = validasi_register(body_json());     // 'role' dari client diabaikan sepenuhnya
    if ($err) kirim(422, ['pesan' => 'Validasi gagal', 'errors' => $err]);

    $st = db()->prepare('SELECT username, email FROM users WHERE username = ? OR email = ?');
    $st->execute([$d['username'], $d['email']]);
    $konflik = [];
    foreach ($st->fetchAll() as $r) {
        if (strcasecmp($r['username'], $d['username']) === 0) $konflik['username'] = 'Sudah dipakai';
        if (strcasecmp($r['email'], $d['email']) === 0)       $konflik['email']    = 'Sudah terdaftar';
    }
    if ($konflik) kirim(409, ['pesan' => 'Username atau email sudah terdaftar', 'errors' => $konflik]);

    try {   // kolom role tidak diisi -> otomatis role terendah ('atlet') dari DEFAULT tabel
        db()->prepare('INSERT INTO users (nama, username, email, password_hash) VALUES (?,?,?,?)')
            ->execute([$d['nama'], $d['username'], $d['email'], password_hash($d['password'], PASSWORD_DEFAULT)]);
    } catch (PDOException $e) {
        if (($e->errorInfo[1] ?? 0) === 1062) kirim(409, ['pesan' => 'Username atau email sudah terdaftar']);
        throw $e;
    }
    $id = (int)db()->lastInsertId();
    $GLOBALS['pengguna'] = $d['username'];
    kirim(201, ['pesan' => 'Pendaftaran berhasil', 'data' => [
        'id' => $id, 'nama' => $d['nama'], 'username' => $d['username'], 'email' => $d['email'], 'role' => 'atlet',
    ]]);
}

function h_login(): never {
    $in = body_json();
    $u = is_string($in['username'] ?? null) ? trim($in['username']) : '';
    $p = is_string($in['password'] ?? null) ? $in['password'] : '';
    if ($u === '' || $p === '') kirim(422, ['pesan' => 'Username dan password wajib diisi']);
    $GLOBALS['pengguna'] = mb_substr($u, 0, 30);

    cek_rate_limit();
    $st = db()->prepare('SELECT id, nama, username, password_hash, role FROM users WHERE username = ?');
    $st->execute([$u]);
    $user = $st->fetch();
    // password_verify selalu dijalankan agar waktu respons sama, baik username ada maupun tidak
    $hash = $user['password_hash'] ?? '$2y$10$EzBk6j/tGR4GKvWu3VP1PucARfgcWrhD3G3DNKYDYJ1DRW1WefaLG';
    if (!password_verify($p, $hash) || !$user) {
        catat_gagal();
        kirim(401, ['pesan' => 'Username atau password salah']);      // pesan sama untuk dua kasus
    }
    reset_gagal();
    kirim(200, ['pesan' => 'Login berhasil', 'token' => jwt_encode($user), 'expires_in' => jwt_ttl(),
                'user' => ['id' => (int)$user['id'], 'nama' => $user['nama'], 'username' => $user['username'], 'role' => $user['role']]]);
}

function h_me(array $me): never {
    $st = db()->prepare('SELECT id, nama, username, email, role, created_at FROM users WHERE id = ?');
    $st->execute([$me['sub']]);
    $u = $st->fetch();
    $u['id'] = (int)$u['id'];
    $u['exp'] = $me['exp'];
    kirim(200, ['pesan' => 'OK', 'data' => $u]);
}
