<?php
// thirdparty.php - pemanggilan API pihak ketiga DARI SERVER (cURL): Open-Meteo (cuaca) dan TheSportsDB (klub).
// Timeout <= 5 detik, setiap panggilan dicatat ke log_api, hasil disaring/diolah, ada cache + fallback.
const TIMEOUT_TOTAL   = 5;      // detik
const TIMEOUT_KONEKSI = 3;      // detik

function panggil_api(string $url, string $urlLog): array {
    $mulai = microtime(true);
    $hasil = ['ok' => false, 'status' => 0, 'json' => null, 'galat' => null];

    if (strtolower((string)env('SIMULASI_API_GAGAL', 'false')) === 'true') {     // untuk demo: layanan "mati"
        $hasil['galat'] = 'simulasi layanan gagal (SIMULASI_API_GAGAL=true)';
    } else {
        $ch = curl_init($url);
        $opsi = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => TIMEOUT_TOTAL,
            CURLOPT_CONNECTTIMEOUT => TIMEOUT_KONEKSI,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_USERAGENT      => 'ProyekAkhirAtlet/1.0 (tugas kuliah; NIM 23670116)',
            CURLOPT_HTTPHEADER     => ['Accept: application/json'],
            CURLOPT_SSL_VERIFYPEER => strtolower((string)env('CURL_VERIFY_SSL', 'true')) !== 'false',
        ];
        if (env('CURL_CAINFO')) $opsi[CURLOPT_CAINFO] = env('CURL_CAINFO');
        curl_setopt_array($ch, $opsi);
        $isi = curl_exec($ch);
        $hasil['status'] = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if ($isi === false)               $hasil['galat'] = curl_errno($ch) === CURLE_OPERATION_TIMEDOUT ? 'timeout' : 'koneksi gagal';
        elseif ($hasil['status'] !== 200) $hasil['galat'] = 'HTTP ' . $hasil['status'];
        else {
            $json = json_decode($isi, true);
            if (is_array($json)) { $hasil['ok'] = true; $hasil['json'] = $json; }
            else $hasil['galat'] = 'respons bukan JSON valid';
        }
        curl_close($ch);
    }
    catat_log_luar($urlLog, $hasil['status'], (int)round((microtime(true) - $mulai) * 1000),
                   $hasil['ok'] ? 'berhasil' : 'gagal: ' . $hasil['galat']);
    return $hasil;
}

// ---------- Cache berkas JSON ----------
function cache_baca(string $kunci): ?array {
    $f = __DIR__ . '/cache/' . preg_replace('/[^a-z0-9_]/i', '_', $kunci) . '.json';
    if (!is_readable($f)) return null;
    $d = json_decode((string)file_get_contents($f), true);
    return is_array($d) && isset($d['t'], $d['data']) ? $d : null;
}
function cache_simpan(string $kunci, array $data): void {
    $dir = __DIR__ . '/cache';
    if (!is_dir($dir)) @mkdir($dir, 0775, true);
    @file_put_contents($dir . '/' . preg_replace('/[^a-z0-9_]/i', '_', $kunci) . '.json',
                       json_encode(['t' => time(), 'data' => $data], JSON_UNESCAPED_UNICODE));
}

// Pola umum: cache segar -> panggil API -> jika gagal pakai cache lama (basi) -> jika tidak ada, 503 rapi.
function dengan_cache(string $kunci, int $ttl, int $maksUmurBasi, callable $ambil, string $namaLayanan): array {
    $c = cache_baca($kunci);
    if ($c && time() - $c['t'] <= $ttl)
        return ['data' => $c['data'], 'dari_cache' => true, 'basi' => false, 'waktu' => $c['t']];
    $data = $ambil();                       // null jika gagal
    if ($data !== null) {
        cache_simpan($kunci, $data);
        return ['data' => $data, 'dari_cache' => false, 'basi' => false, 'waktu' => time()];
    }
    if ($c && time() - $c['t'] <= $maksUmurBasi)
        return ['data' => $c['data'], 'dari_cache' => true, 'basi' => true, 'waktu' => $c['t']];
    kirim(503, ['pesan' => "Layanan $namaLayanan sedang tidak dapat dihubungi dan belum ada data cadangan. Silakan coba lagi nanti."],
          ['Retry-After' => '60']);
}

// ---------- Open-Meteo: prakiraan cuaca 16 hari ----------
function kondisi_cuaca(int $kode): string {
    return match (true) {
        $kode === 0 => 'Cerah', $kode === 1 => 'Cerah berawan', $kode === 2 => 'Berawan sebagian', $kode === 3 => 'Mendung',
        in_array($kode, [45, 48], true) => 'Berkabut',
        in_array($kode, [51, 53, 55, 56, 57], true) => 'Gerimis',
        in_array($kode, [61, 80], true) => 'Hujan ringan', in_array($kode, [63, 81], true) => 'Hujan sedang',
        in_array($kode, [65, 66, 67, 82], true) => 'Hujan lebat',
        $kode >= 71 && $kode <= 77 || in_array($kode, [85, 86], true) => 'Salju',
        $kode === 95 => 'Badai petir', $kode >= 96 => 'Badai petir disertai hujan es',
        default => 'Tidak diketahui',
    };
}

function ambil_cuaca(float $lat, float $lon): array {
    $kunci = 'cuaca_' . round($lat, 2) . '_' . round($lon, 2);
    return dengan_cache($kunci, 1800, 172800, function () use ($lat, $lon) {
        $url = 'https://api.open-meteo.com/v1/forecast?' . http_build_query([
            'latitude' => $lat, 'longitude' => $lon, 'timezone' => 'Asia/Jakarta', 'forecast_days' => 16,
            'daily' => 'weather_code,temperature_2m_max,temperature_2m_min,precipitation_probability_max,wind_speed_10m_max',
        ]);
        $r = panggil_api($url, 'api.open-meteo.com/v1/forecast');
        $dh = $r['json']['daily'] ?? null;
        if (!$r['ok'] || !is_array($dh) || !isset($dh['time'])) return null;
        $hari = [];                           // diolah: hanya field yang dibutuhkan, dalam bahasa Indonesia
        foreach ($dh['time'] as $i => $tgl) {
            $kode = (int)($dh['weather_code'][$i] ?? -1);
            $hari[] = [
                'tanggal'              => $tgl,
                'kondisi'              => kondisi_cuaca($kode),
                'suhu_min_c'           => $dh['temperature_2m_min'][$i] ?? null,
                'suhu_maks_c'          => $dh['temperature_2m_max'][$i] ?? null,
                'peluang_hujan_persen' => $dh['precipitation_probability_max'][$i] ?? null,
                'angin_maks_kmh'       => $dh['wind_speed_10m_max'][$i] ?? null,
            ];
        }
        return ['hari' => $hari];
    }, 'cuaca (Open-Meteo)');
}

// ---------- TheSportsDB: informasi klub/tim ----------
function ambil_klub(string $tim): array {
    $kunciApi = env('THESPORTSDB_KEY', '3');
    return dengan_cache('klub_' . md5(strtolower($tim)), 86400, 30 * 86400, function () use ($tim, $kunciApi) {
        $url = 'https://www.thesportsdb.com/api/v1/json/' . rawurlencode($kunciApi) . '/searchteams.php?t=' . rawurlencode($tim);
        $r = panggil_api($url, 'www.thesportsdb.com/api/v1/json/[key]/searchteams.php');   // key tidak ikut dicatat
        if (!$r['ok'] || !array_key_exists('teams', $r['json'])) return null;
        $t = $r['json']['teams'][0] ?? null;
        if (!$t) return ['ditemukan' => false];
        $deskripsi = trim((string)($t['strDescriptionEN'] ?? ''));
        return [
            'ditemukan'  => true,
            'nama'       => $t['strTeam'] ?? null,
            'olahraga'   => $t['strSport'] ?? null,
            'liga'       => $t['strLeague'] ?? null,
            'negara'     => $t['strCountry'] ?? null,
            'tahun_berdiri' => isset($t['intFormedYear']) ? (int)$t['intFormedYear'] : null,
            'stadion'    => $t['strStadium'] ?? null,
            'lencana'    => $t['strBadge'] ?? ($t['strTeamBadge'] ?? null),
            'situs'      => $t['strWebsite'] ?? null,
            'deskripsi'  => $deskripsi === '' ? null : mb_substr($deskripsi, 0, 300) . (mb_strlen($deskripsi) > 300 ? '…' : ''),
        ];
    }, 'data klub (TheSportsDB)');
}
