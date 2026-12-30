<?php
// jwt.php - JWT HS256 buatan sendiri (header.payload.signature). Rahasia dibaca dari .env.
function jwt_secret(): string {
    $s = env('JWT_SECRET', '');
    if (strlen($s) < 16) throw new LogicException('JWT_SECRET belum diatur di .env (minimal 16 karakter)');
    return $s;
}
function jwt_ttl(): int {
    return min(3600, max(60, (int)env('JWT_TTL', '3600')));   // masa berlaku maksimal 1 jam
}

function b64url_encode(string $s): string { return rtrim(strtr(base64_encode($s), '+/', '-_'), '='); }
function b64url_decode(string $s): string { return (string)base64_decode(strtr($s, '-_', '+/')); }

function jwt_encode(array $user): string {
    $header  = ['typ' => 'JWT', 'alg' => 'HS256'];
    $payload = [
        'sub'      => (int)$user['id'],
        'username' => $user['username'],
        'role'     => $user['role'],
        'iat'      => time(),
        'exp'      => time() + jwt_ttl(),
    ];
    $data = b64url_encode(json_encode($header)) . '.' . b64url_encode(json_encode($payload));
    return $data . '.' . b64url_encode(hash_hmac('sha256', $data, jwt_secret(), true));
}

// Mengembalikan payload, atau melempar RuntimeException berisi alasan
function jwt_decode(string $token): array {
    $bagian = explode('.', $token);
    if (count($bagian) !== 3) throw new RuntimeException('Token tidak valid');
    [$h, $p, $s] = $bagian;
    $header = json_decode(b64url_decode($h), true);
    if (!is_array($header) || ($header['alg'] ?? '') !== 'HS256') throw new RuntimeException('Token tidak valid');
    $benar = b64url_encode(hash_hmac('sha256', "$h.$p", jwt_secret(), true));
    if (!hash_equals($benar, $s)) throw new RuntimeException('Token tidak valid');   // tanda tangan
    $payload = json_decode(b64url_decode($p), true);
    if (!is_array($payload) || !isset($payload['exp'], $payload['sub'], $payload['username']))
        throw new RuntimeException('Token tidak valid');
    if ((int)$payload['exp'] < time()) throw new RuntimeException('Token kedaluwarsa, silakan login lagi');
    return $payload;
}
