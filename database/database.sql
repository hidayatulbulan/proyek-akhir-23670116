-- Proyek Akhir TWS - API Atlet | Bulan Hidayatul Hikmah | 23670116
-- Struktur + data awal + akun uji tiap role. Aman diimpor ulang (tabel lama dihapus dulu).
CREATE DATABASE IF NOT EXISTS api_atlet CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE api_atlet;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS jadwal_latihan, atlet, log_api, login_gagal, users;
SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE users (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nama          VARCHAR(100) NOT NULL,
  username      VARCHAR(30)  NOT NULL UNIQUE,
  email         VARCHAR(100) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,                       -- hasil password_hash(), bukan teks asli
  role          ENUM('admin','pelatih','atlet') NOT NULL DEFAULT 'atlet',   -- role terendah = atlet
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Objek UTS: atlet. user_id = akun (role atlet) yang terhubung ke data atlet ini (dasar kepemilikan data)
CREATE TABLE atlet (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  kode_atlet      VARCHAR(20)  NOT NULL,
  nama            VARCHAR(100) NOT NULL,
  cabang_olahraga VARCHAR(50)  NOT NULL,
  tim             VARCHAR(50)  NOT NULL,
  tinggi_cm       SMALLINT UNSIGNED NOT NULL,
  berat_kg        DECIMAL(4,1) NOT NULL,
  user_id         INT UNSIGNED NULL,
  created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_atlet_kode (kode_atlet),
  UNIQUE KEY uq_atlet_user (user_id),
  CONSTRAINT fk_atlet_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Resource kedua: berelasi ke atlet (atlet_id) dan ke users (created_by = pembuat jadwal)
CREATE TABLE jadwal_latihan (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  atlet_id    INT UNSIGNED NOT NULL,
  judul       VARCHAR(100) NOT NULL,
  tanggal     DATE NOT NULL,
  jam_mulai   TIME NOT NULL,
  jam_selesai TIME NOT NULL,
  lokasi      VARCHAR(100) NOT NULL,
  latitude    DECIMAL(9,6) NOT NULL,
  longitude   DECIMAL(9,6) NOT NULL,
  catatan     VARCHAR(255) NULL,
  status      ENUM('terjadwal','selesai','batal') NOT NULL DEFAULT 'terjadwal',
  created_by  INT UNSIGNED NOT NULL,
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (atlet_id, tanggal),
  CONSTRAINT fk_jadwal_atlet FOREIGN KEY (atlet_id)   REFERENCES atlet(id) ON DELETE CASCADE,
  CONSTRAINT fk_jadwal_user  FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- Log semua request + panggilan ke API pihak ketiga (tanpa password/token)
CREATE TABLE log_api (
  id        BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  waktu     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  jenis     ENUM('request','pihak_ketiga') NOT NULL DEFAULT 'request',
  method    VARCHAR(10)  NOT NULL,
  path      VARCHAR(255) NOT NULL,
  status    SMALLINT     NOT NULL,
  ip        VARCHAR(45)  NOT NULL,
  username  VARCHAR(30)  NULL,
  durasi_ms INT UNSIGNED NOT NULL DEFAULT 0,
  pesan     VARCHAR(255) NOT NULL,
  INDEX (status), INDEX (username), INDEX (waktu)
) ENGINE=InnoDB;

-- catatan login gagal, dipakai untuk rate limiting
CREATE TABLE login_gagal (
  id    BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ip    VARCHAR(45) NOT NULL,
  waktu TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (ip, waktu)
) ENGINE=InnoDB;

-- Akun uji (lihat README): admin / Admin12345, pelatih / Pelatih123, atlet01 & atlet02 / Atlet12345
INSERT INTO users (nama, username, email, password_hash, role) VALUES
('Administrator Sistem', 'admin',   'admin@atlet.test',   '$2y$10$inXOhjJssaUeThaCeKPutux9BRvcRjE3kJyqaWVon.Dm4IZlo8QzK', 'admin'),
('Pelatih Budi Santoso', 'pelatih', 'pelatih@atlet.test', '$2y$10$fojz3mi79ROUFk5mdK1ZZO3JaJZY464y1ur1lgVkgN0rZ3ueSP.c2',   'pelatih'),
('Rizki Ramadhan',       'atlet01', 'atlet01@atlet.test', '$2y$10$.PkJzdzIZ4R2okkw4O/SluTb5VATtrfKZHQSJOzL3dBQ891YXvFTW',   'atlet'),
('Dewi Anggraini',       'atlet02', 'atlet02@atlet.test', '$2y$10$.PkJzdzIZ4R2okkw4O/SluTb5VATtrfKZHQSJOzL3dBQ891YXvFTW',   'atlet');

INSERT INTO atlet (kode_atlet, nama, cabang_olahraga, tim, tinggi_cm, berat_kg, user_id) VALUES
('ATL-001','Rizki Ramadhan','Sepak Bola','PSIS Semarang',175,68.0,3),
('ATL-002','Dewi Anggraini','Bulu Tangkis','PB Djarum',168,57.5,4),
('ATL-003','Bagas Pratama','Basket','Pelita Jaya',189,82.0,NULL),
('ATL-004','Salsabila Putri','Renang','Klub Tirta Jateng',165,54.0,NULL),
('ATL-005','Fajar Nugroho','Atletik','Pelatda Jateng',178,66.5,NULL),
('ATL-006','Nadia Safitri','Bola Voli','Voli Putri Semarang',177,63.0,NULL),
('ATL-007','Aldi Firmansyah','Sepak Bola','Persib Bandung',178,70.0,NULL),
('ATL-008','Kevin Saputra','Sepak Bola','Arsenal',181,75.5,NULL);

-- Jadwal contoh memakai tanggal relatif (hari ini + n) supaya selalu masuk rentang prakiraan cuaca 16 hari.
-- Koordinat lokasi: perkiraan di Kota Semarang.
INSERT INTO jadwal_latihan (atlet_id, judul, tanggal, jam_mulai, jam_selesai, lokasi, latitude, longitude, catatan, status, created_by) VALUES
(1,'Latihan Fisik Pagi',   CURDATE() + INTERVAL 1 DAY, '06:00','08:00','Stadion Jatidiri Semarang', -7.004900,110.438400,'Fokus daya tahan dan kelincahan','terjadwal',2),
(1,'Latihan Taktik',       CURDATE() + INTERVAL 3 DAY, '15:30','17:30','Lapangan Simpang Lima',     -6.990300,110.422900,'Simulasi formasi 4-3-3','terjadwal',2),
(1,'Evaluasi Pekan Lalu',  CURDATE() - INTERVAL 1 DAY, '09:00','10:00','Mess Atlet Semarang',       -6.966700,110.416700,'Evaluasi kondisi fisik','selesai',2),
(2,'Drilling Smash',       CURDATE() + INTERVAL 2 DAY, '08:00','10:00','GOR Tri Lomba Juang',       -6.983000,110.417000,'Latihan smash dan netting','terjadwal',2),
(2,'Latihan Footwork',     CURDATE() + INTERVAL 5 DAY, '16:00','18:00','GOR Tri Lomba Juang',       -6.983000,110.417000,NULL,'terjadwal',2),
(3,'Latihan Shooting',     CURDATE() + INTERVAL 1 DAY, '19:00','21:00','GOR Jatidiri',              -7.005500,110.437000,'Three-point shooting','terjadwal',2),
(5,'Interval Lari 400m',   CURDATE() + INTERVAL 4 DAY, '05:30','07:00','Stadion Diponegoro',        -6.999800,110.420500,'8 x 400m','terjadwal',1);
