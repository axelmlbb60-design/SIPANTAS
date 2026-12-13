-- SIPANTAS Unified Complete Database Schema & Seed Data
-- Database: sipantas_db
-- Auto-generated for XAMPP (MariaDB / MySQL)

CREATE DATABASE IF NOT EXISTS `sipantas_db` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `sipantas_db`;

SET FOREIGN_KEY_CHECKS = 0;

-- Drop child tables first (reverse foreign-key order) so import never fails (#1451)
DROP TABLE IF EXISTS `otp_verifikasi`;
DROP TABLE IF EXISTS `data_penduduk`;
DROP TABLE IF EXISTS `data_warga_kk`;
DROP TABLE IF EXISTS `audit_log`;
DROP TABLE IF EXISTS `notifications`;
DROP TABLE IF EXISTS `notifikasi`;
DROP TABLE IF EXISTS `laporan_warga`;
DROP TABLE IF EXISTS `antrean_layanan`;
DROP TABLE IF EXISTS `pengajuan_surat`;
DROP TABLE IF EXISTS `users`;
DROP TABLE IF EXISTS `wilayah_rt`;
DROP TABLE IF EXISTS `wilayah_rw`;
DROP TABLE IF EXISTS `wilayah_kelurahan`;
DROP TABLE IF EXISTS `wilayah_kecamatan`;


-- 1. wilayah_kecamatan
CREATE TABLE `wilayah_kecamatan` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nama` varchar(50) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `wilayah_kecamatan` VALUES (1,'Biringkanaya');

-- 2. wilayah_kelurahan
CREATE TABLE `wilayah_kelurahan` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `kecamatan_id` int(11) NOT NULL,
  `nama` varchar(50) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `kecamatan_id` (`kecamatan_id`),
  CONSTRAINT `wilayah_kelurahan_ibfk_1` FOREIGN KEY (`kecamatan_id`) REFERENCES `wilayah_kecamatan` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `wilayah_kelurahan` VALUES (1,1,'Laikang');

-- 3. wilayah_rw
CREATE TABLE `wilayah_rw` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `kelurahan_id` int(11) NOT NULL,
  `nomor_rw` varchar(10) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `kelurahan_id` (`kelurahan_id`),
  CONSTRAINT `wilayah_rw_ibfk_1` FOREIGN KEY (`kelurahan_id`) REFERENCES `wilayah_kelurahan` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `wilayah_rw` VALUES 
(1,1,'01'),
(2,1,'02'),
(3,1,'03');

-- 4. wilayah_rt
CREATE TABLE `wilayah_rt` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `rw_id` int(11) NOT NULL,
  `nomor_rt` varchar(10) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `rw_id` (`rw_id`),
  CONSTRAINT `wilayah_rt_ibfk_1` FOREIGN KEY (`rw_id`) REFERENCES `wilayah_rw` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=11 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `wilayah_rt` VALUES 
(1,1,'01'),(2,1,'02'),(3,1,'03'),
(4,2,'01'),(5,2,'02'),(6,2,'03'),
(7,3,'01'),(8,3,'02'),(9,3,'03');

-- 5. users
CREATE TABLE `users` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nik` varchar(16) NOT NULL,
  `username` varchar(50) DEFAULT NULL,
  `no_kk` varchar(16) DEFAULT '7371012345670001',
  `nama_lengkap` varchar(100) NOT NULL,
  `jenis_kelamin` varchar(20) DEFAULT 'Laki-laki',
  `tempat_lahir` varchar(100) DEFAULT 'Makassar',
  `tanggal_lahir` date DEFAULT '1995-05-12',
  `no_hp` varchar(20) NOT NULL,
  `agama` varchar(30) DEFAULT 'Islam',
  `pendidikan` varchar(50) DEFAULT 'S1 / Sarjana',
  `status_kawin` varchar(30) DEFAULT 'Belum Kawin',
  `pekerjaan` varchar(100) DEFAULT 'Karyawan Swasta',
  `nip` varchar(50) DEFAULT NULL,
  `email` varchar(100) DEFAULT NULL,
  `sk_pengangkatan` varchar(100) DEFAULT NULL,
  `kode_undangan` varchar(50) DEFAULT NULL,
  `password` varchar(255) NOT NULL,
  `role` varchar(50) NOT NULL DEFAULT 'warga',
  `kecamatan_id` int(11) DEFAULT 1,
  `kelurahan_id` int(11) DEFAULT 1,
  `rw_id` int(11) DEFAULT NULL,
  `rt_id` int(11) DEFAULT NULL,
  `status_akun` enum('menunggu_verifikasi','aktif','proses_pindah') DEFAULT 'menunggu_verifikasi',
  `tipe_penduduk` enum('tetap','sementara_kos') DEFAULT 'tetap',
  `alamat_ktp` text DEFAULT NULL,
  `alamat_domisili` text DEFAULT NULL,
  `kota` varchar(100) DEFAULT 'Makassar',
  `provinsi` varchar(100) DEFAULT 'Sulawesi Selatan',
  `foto_ktp` varchar(255) DEFAULT NULL,
  `foto_profil` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `fcm_token` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `nik` (`nik`),
  UNIQUE KEY `username` (`username`),
  KEY `kecamatan_id` (`kecamatan_id`),
  KEY `kelurahan_id` (`kelurahan_id`),
  KEY `rw_id` (`rw_id`),
  KEY `rt_id` (`rt_id`),
  CONSTRAINT `users_ibfk_1` FOREIGN KEY (`kecamatan_id`) REFERENCES `wilayah_kecamatan` (`id`) ON DELETE SET NULL,
  CONSTRAINT `users_ibfk_2` FOREIGN KEY (`kelurahan_id`) REFERENCES `wilayah_kelurahan` (`id`) ON DELETE SET NULL,
  CONSTRAINT `users_ibfk_3` FOREIGN KEY (`rw_id`) REFERENCES `wilayah_rw` (`id`) ON DELETE SET NULL,
  CONSTRAINT `users_ibfk_4` FOREIGN KEY (`rt_id`) REFERENCES `wilayah_rt` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=11 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `users` (`id`, `nik`, `username`, `no_kk`, `nama_lengkap`, `jenis_kelamin`, `tempat_lahir`, `tanggal_lahir`, `no_hp`, `agama`, `pendidikan`, `status_kawin`, `pekerjaan`, `nip`, `email`, `sk_pengangkatan`, `kode_undangan`, `password`, `role`, `kecamatan_id`, `kelurahan_id`, `rw_id`, `rt_id`, `status_akun`, `tipe_penduduk`, `alamat_ktp`, `alamat_domisili`, `foto_ktp`, `foto_profil`, `created_at`, `updated_at`, `fcm_token`) VALUES
(1, '7371010101010001', 'budi_santoso', '7371012345670001', 'Budi Santoso', 'Laki-laki', 'Makassar', '1992-04-12', '081234567890', 'Islam', 'S1 / Sarjana Ekonomi', 'Kawin', 'Wiraswasta', NULL, 'budi@example.com', NULL, NULL, '$2y$10$R45EZpnKwj1rkT14n3druueJxUrT8kKWmctLFb/OJSnF7LAEKuyvG', 'warga', 1, 1, 3, 7, 'aktif', 'tetap', 'Jl. Poros Laikang No. 12', 'Jl. Poros Laikang RT 01 / RW 03', 'uploads/ktp/ktp_default.jpg', NULL, '2026-11-17 06:26:43', NOW(), NULL),
(2, '7371010101010002', 'siti_rahmawati', '7371012345670002', 'Siti Rahmawati', 'Perempuan', 'Makassar', '1996-08-20', '081298765432', 'Islam', 'S1 / Sarjana Sistem Informasi', 'Belum Kawin', 'Pegawai Swasta', NULL, 'siti@example.com', NULL, NULL, '$2y$10$R45EZpnKwj1rkT14n3druueJxUrT8kKWmctLFb/OJSnF7LAEKuyvG', 'warga', 1, 1, 3, 7, 'menunggu_verifikasi', 'sementara_kos', 'Jl. Asal KTP Kab. Bone', 'Jl. Poros Laikang RT 01 / RW 03', 'uploads/ktp/ktp_default.jpg', NULL, '2026-11-17 06:26:43', NOW(), NULL),
(3, '7371010202020001', 'rt_01', '7371012345670001', 'Dahlia (Ketua RT 01)', 'Perempuan', 'Makassar', '1980-05-12', '082155566677', 'Islam', 'S1 / Sarjana', 'Kawin', 'Ketua RT 01', NULL, 'rt01@laikang.id', 'SK.RT.01.2024', NULL, '$2y$10$R45EZpnKwj1rkT14n3druueJxUrT8kKWmctLFb/OJSnF7LAEKuyvG', 'rt', 1, 1, 3, 7, 'aktif', 'tetap', 'Jl. Poros Laikang RT 01 / RW 03', 'Jl. Poros Laikang RT 01 / RW 03', 'uploads/ktp/ktp_default.jpg', NULL, '2026-11-17 06:26:43', NOW(), NULL),
(4, '7371010303030001', 'kelurahan', '7371012345670001', 'Drs. H. Mulyadi (Kelurahan Laikang)', 'Laki-laki', 'Makassar', '1975-03-10', '081377788899', 'Islam', 'S2 / Magister', 'Kawin', 'Lurah Laikang', '197503102000031001', 'kelurahan@laikang.id', 'SK.LURAH.2022', NULL, '$2y$10$R45EZpnKwj1rkT14n3druueJxUrT8kKWmctLFb/OJSnF7LAEKuyvG', 'kelurahan', 1, 1, NULL, NULL, 'aktif', 'tetap', 'Kantor Kelurahan Laikang', 'Kantor Kelurahan Laikang', 'uploads/ktp/ktp_default.jpg', NULL, '2026-11-17 06:26:43', NOW(), NULL),
(5, '7371010404040001', 'admin', '7371012345670001', 'Administrator Sistem', 'Laki-laki', 'Makassar', '1990-01-01', '081100011122', 'Islam', 'S1 / Sarjana Teknik Informatika', 'Belum Kawin', 'Administrator Sistem SIPANTAS', NULL, 'admin@sipantas.id', NULL, NULL, '$2y$10$R45EZpnKwj1rkT14n3druueJxUrT8kKWmctLFb/OJSnF7LAEKuyvG', 'admin', 1, 1, NULL, NULL, 'aktif', 'tetap', 'Kantor Kelurahan Laikang', 'Kantor Kelurahan Laikang', 'uploads/ktp/ktp_default.jpg', NULL, '2026-11-17 06:26:43', NOW(), NULL),
(6, '7371471240100001', 'axel_zhaesar', '7371012400010001', 'Axel Zhaesar Tandibua', 'Laki-laki', 'Makassar', '2004-01-10', '081244556677', 'Kristen Protestan', 'Diploma IV / S1 (Sedang Menempuh)', 'Belum Kawin', 'Mahasiswa / Pelajar', NULL, 'axel@gmail.com', NULL, NULL, '$2y$10$R45EZpnKwj1rkT14n3druueJxUrT8kKWmctLFb/OJSnF7LAEKuyvG', 'warga', 1, 1, 3, 7, 'aktif', 'tetap', 'Jl. Poros Laikang Blok D No. 5', 'Jl. Poros Laikang Blok D No. 5 RT 01 / RW 03', 'uploads/ktp/ktp_default.jpg', NULL, '2026-11-17 09:44:02', NOW(), NULL),
(7, '7371010202020002', 'rw_03', '7371012345670001', 'Ir. Muh Tamrin (Ketua RW 03)', 'Laki-laki', 'Makassar', '1972-08-15', '082155566688', 'Islam', 'S1 / Sarjana Teknik', 'Kawin', 'Ketua RW 03', NULL, 'rw03@laikang.id', 'SK.RW.03.2024', NULL, '$2y$10$R45EZpnKwj1rkT14n3druueJxUrT8kKWmctLFb/OJSnF7LAEKuyvG', 'rw', 1, 1, 3, NULL, 'aktif', 'tetap', 'Jl. Poros Laikang RW 03', 'Jl. Poros Laikang RW 03', 'uploads/ktp/ktp_default.jpg', NULL, '2026-11-24 03:32:50', NOW(), NULL),
(8, '7371234567890123', 'khusnul', '7371012400010003', 'Khusnul Imratussaliha', 'Perempuan', 'Makassar', '2004-06-18', '085123456789', 'Islam', 'Diploma IV / S1 (Sedang Menempuh)', 'Belum Kawin', 'Mahasiswa / Pelajar', NULL, 'khusnul@gmail.com', NULL, NULL, '$2y$10$R45EZpnKwj1rkT14n3druueJxUrT8kKWmctLFb/OJSnF7LAEKuyvG', 'warga', 1, 1, 3, 7, 'aktif', 'tetap', 'Jl. Perintis Kemerdekaan Lr. 9 No. 4', 'Jl. Perintis Kemerdekaan Lr. 9 No. 4 RT 01 / RW 03', 'uploads/ktp/ktp_default.jpg', NULL, '2026-11-24 04:23:27', NOW(), NULL),
(9, '7371010202020003', 'rt_02', '7371012345670009', 'Hendra Wijaya (Ketua RT 02)', 'Laki-laki', 'Makassar', '1982-09-20', '082155566699', 'Islam', 'S1 / Sarjana', 'Kawin', 'Ketua RT 02', NULL, 'rt02@laikang.id', 'SK.RT.02.2024', NULL, '$2y$10$R45EZpnKwj1rkT14n3druueJxUrT8kKWmctLFb/OJSnF7LAEKuyvG', 'rt', 1, 1, 3, 8, 'aktif', 'tetap', 'Jl. Poros Laikang RT 02 / RW 03', 'Jl. Poros Laikang RT 02 / RW 03', 'uploads/ktp/ktp_default.jpg', NULL, NOW(), NOW(), NULL);

-- 6. pengajuan_surat
CREATE TABLE `pengajuan_surat` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nomor_surat` varchar(50) DEFAULT NULL,
  `user_id` int(11) NOT NULL,
  `jenis_surat` varchar(100) NOT NULL,
  `keperluan` text NOT NULL,
  `dokumen_lampiran` varchar(255) DEFAULT NULL,
  `tujuan_wilayah` enum('ktp_asli','tempat_kos') DEFAULT 'ktp_asli',
  `status` varchar(50) NOT NULL DEFAULT 'menunggu_rt',
  `jadwal_hari_kedatangan` varchar(50) DEFAULT NULL,
  `jadwal_tanggal_kedatangan` date DEFAULT NULL,
  `jadwal_waktu_kedatangan` varchar(50) DEFAULT NULL,
  `catatan_kelurahan` text DEFAULT NULL,
  `tanda_tangan_rt` text DEFAULT NULL,
  `tanda_tangan_rw` text DEFAULT NULL,
  `catatan_penolakan` text DEFAULT NULL,
  `qr_code_token` varchar(100) DEFAULT NULL,
  `tanggal_selesai` datetime DEFAULT NULL,
  `pindah_alamat_jalan` text DEFAULT NULL,
  `pindah_rt` varchar(10) DEFAULT NULL,
  `pindah_rw` varchar(10) DEFAULT NULL,
  `pindah_kelurahan` varchar(100) DEFAULT NULL,
  `pindah_kecamatan` varchar(100) DEFAULT NULL,
  `pindah_kota` varchar(100) DEFAULT NULL,
  `pindah_provinsi` varchar(100) DEFAULT NULL,
  `pindah_alasan` text DEFAULT NULL,
  `asal_alamat` text DEFAULT NULL,
  `asal_rt` varchar(10) DEFAULT NULL,
  `asal_rw` varchar(10) DEFAULT NULL,
  `asal_rt_id` int(11) DEFAULT NULL,
  `asal_rw_id` int(11) DEFAULT NULL,
  `asal_kelurahan` varchar(100) DEFAULT NULL,
  `asal_kecamatan` varchar(100) DEFAULT NULL,
  `asal_kota` varchar(100) DEFAULT NULL,
  `asal_provinsi` varchar(100) DEFAULT NULL,
  `asal_kelurahan_id` int(11) DEFAULT NULL,
  `asal_kecamatan_id` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `nomor_surat` (`nomor_surat`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `pengajuan_surat_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=16 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `pengajuan_surat` (`id`, `nomor_surat`, `user_id`, `jenis_surat`, `keperluan`, `dokumen_lampiran`, `tujuan_wilayah`, `status`, `jadwal_hari_kedatangan`, `jadwal_tanggal_kedatangan`, `jadwal_waktu_kedatangan`, `catatan_kelurahan`, `tanda_tangan_rt`, `tanda_tangan_rw`, `catatan_penolakan`, `qr_code_token`, `tanggal_selesai`, `created_at`, `updated_at`) VALUES 
(1,'SKD-0311-007',1,'Surat Keterangan Domisili','Persyaratan melamar pekerjaan dan administrasi perbankan','uploads/dokumen/berkas_pendukung_sample.jpg','ktp_asli','menunggu_rw',NULL,NULL,NULL,NULL,'uploads/signatures/sample_rt.png',NULL,NULL,NULL,NULL,'2026-11-17 06:26:43','2026-11-24 05:08:22'),
(2,'SP-0311-002',1,'Surat Pengantar RT / RW','Pengurusan pembuatan Kartu Keluarga baru di Kelurahan','uploads/dokumen/berkas_pendukung_sample.jpg','ktp_asli','selesai','Senin','2026-11-25','09:00 - 11:30 WITA','Silakan datang membawa dokumen fisik asli','data:image/png;base64,sample_signature','data:image/png;base64,sample_signature',NULL,'SIPANTAS-VERIF-73710101-002','2026-11-24 10:00:00','2026-11-17 06:26:43','2026-11-24 05:08:22'),
(3,'SKTM-261117-510',6,'Surat Keterangan Tidak Mampu','Keperluan beasiswa kuliah','uploads/dokumen/berkas_pendukung_sample.jpg','ktp_asli','selesai','Selasa','2026-11-26','10:00 - 12:00 WITA','Dokumen telah lengkap','uploads/signatures/sample_rt.png','uploads/signatures/sample_rw.png',NULL,'SIPANTAS-20261124-00003-5AC0A811','2026-11-24 12:49:13','2026-11-17 09:51:27','2026-11-24 05:08:22'),
(4,'SKU-261117-739',6,'Surat Keterangan Usaha','Pengajuan bantuan UMKM kelurahan','uploads/dokumen/berkas_pendukung_sample.jpg','ktp_asli','selesai','Rabu','2026-11-27','08:30 - 10:00 WITA','Membawa foto tempat usaha','uploads/signatures/sample_rt.png','uploads/signatures/sample_rw.png',NULL,'SIPANTAS-20261124-00004-E66EC4B3','2026-11-24 12:49:28','2026-11-17 09:51:58','2026-11-24 05:08:22'),
(5,'SKD-261124-711',8,'Surat Keterangan Domisili','Pengurusan administrasi kependudukan kampus','uploads/dokumen/berkas_pendukung_sample.jpg','ktp_asli','selesai','Senin','2026-11-25','09:00 - 11:30 WITA','Disetujui kantor kelurahan','uploads/signatures/sample_rt.png','uploads/signatures/sample_rw.png',NULL,'SIPANTAS-20261124-00010-A9799578','2026-11-24 11:53:20','2026-11-24 03:53:19','2026-11-24 05:08:22'),
(6,'SP-261124-490',8,'Surat Pengantar RT / RW','Pendaftaran kepesertaan BPJS Kesehatan','uploads/dokumen/berkas_pendukung_sample.jpg','ktp_asli','menunggu_rw',NULL,NULL,NULL,NULL,'uploads/signatures/sample_rt.png',NULL,NULL,NULL,NULL,'2026-11-24 04:27:33','2026-11-24 05:08:22');

-- 7. antrean_layanan
CREATE TABLE `antrean_layanan` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nomor_tiket` varchar(20) NOT NULL,
  `user_id` int(11) NOT NULL,
  `layanan` varchar(100) NOT NULL,
  `tanggal` date NOT NULL,
  `sesi` varchar(50) NOT NULL,
  `nomor_loket` varchar(20) DEFAULT NULL,
  `status` enum('menunggu','dipanggil','selesai','batal') DEFAULT 'menunggu',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_tanggal_tiket` (`tanggal`, `nomor_tiket`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `antrean_layanan_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=9 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `antrean_layanan` VALUES 
(1,'A-001',1,'Loket 1 · Pelayanan Surat & Legalisir','2026-11-25','08.30 – 09.00 WITA',NULL,'menunggu','2026-11-24 04:23:58'),
(2,'A-002',8,'Loket 1 · Pelayanan Surat & Legalisir','2026-11-25','09.00 – 10.00 WITA',NULL,'menunggu','2026-11-24 04:29:08'),
(3,'B-001',6,'Loket 2 · Konsultasi Kependudukan','2026-11-25','10.00 – 11.30 WITA',NULL,'menunggu','2026-11-24 05:04:28');

-- 8. laporan_warga
CREATE TABLE `laporan_warga` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `judul` varchar(100) NOT NULL,
  `deskripsi` text NOT NULL,
  `kategori` enum('kebersihan','keamanan','infrastruktur','sosial','lainnya') NOT NULL,
  `lokasi` text NOT NULL,
  `foto` varchar(255) DEFAULT NULL,
  `foto_bukti` varchar(255) DEFAULT NULL,
  `status` enum('menunggu','terkirim','diproses','selesai','ditolak') DEFAULT 'menunggu',
  `tanggapan` text DEFAULT NULL,
  `tanggapan_petugas` text DEFAULT NULL,
  `foto_penanganan` varchar(255) DEFAULT NULL,
  `tanggal_penanganan` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `laporan_warga_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `laporan_warga` VALUES 
(1,1,'Lampu Jalan Poros Blok D Padam','Lampu penerangan jalan umum mati di pertigaan RT 01 sehingga gelap saat malam hari.','infrastruktur','Jl. Poros Laikang Blok D RT 01','uploads/laporan/lampu_jalan_padam.jpg','uploads/laporan/lampu_jalan_padam.jpg','diproses','Petugas kelurahan telah berkoordinasi dengan Dinas PJU Makassar.','Petugas kelurahan telah berkoordinasi dengan Dinas PJU Makassar.',NULL,NULL,'2026-11-17 06:26:43','2026-11-24 05:08:22'),
(2,8,'Saluran Drainase Tersumbat Sampah Daun','Saluran air di depan lorong 9 tersumbat dedaunan lebat dan butuh pembersihan kerja bakti.','kebersihan','Jl. Perintis Kemerdekaan Lr. 9 RT 01','uploads/laporan/drainase_tersumbat.jpg','uploads/laporan/drainase_tersumbat.jpg','menunggu',NULL,NULL,NULL,NULL,'2026-11-24 04:40:00','2026-11-24 04:40:00');

-- 9. notifikasi
CREATE TABLE `notifikasi` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `judul` varchar(100) NOT NULL,
  `pesan` text NOT NULL,
  `tipe` varchar(50) NOT NULL DEFAULT 'surat',
  `data_id` int(11) DEFAULT 0,
  `reference_id` int(11) DEFAULT 0,
  `is_read` tinyint(1) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `notifikasi_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `notifikasi` VALUES 
(1,8,'Surat Selesai Disahkan','Surat Keterangan Domisili Anda telah selesai diproses oleh Petugas Kelurahan Laikang.','surat',5,5,0,NOW()),
(2,3,'Permohonan Surat Baru Masuk','Warga Khusnul Imratussaliha mengajukan Surat Pengantar RT/RW baru.','surat',6,6,0,NOW()),
(3,7,'Verifikasi Surat Lanjut ke RW','Surat Pengantar dari RT 01 telah disetujui dan diteruskan ke RW 03.','surat',6,6,0,NOW()),
(4,1,'Jadwal Pengambilan Dokumen','Surat Pengantar Anda telah selesai. Silakan datang ke kantor kelurahan sesuai jadwal.','surat',2,2,1,NOW());

-- 9b. notifications (Compatibility table)
CREATE TABLE `notifications` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `title` varchar(100) NOT NULL,
  `message` text NOT NULL,
  `type` varchar(50) NOT NULL DEFAULT 'surat',
  `reference_id` int(11) DEFAULT 0,
  `is_read` tinyint(1) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 10. audit_log
CREATE TABLE `audit_log` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `pengajuan_id` int(11) DEFAULT 0,
  `action` varchar(100) NOT NULL DEFAULT 'SUBMITTED',
  `actor_name` varchar(100) NOT NULL DEFAULT 'Warga',
  `actor_role` varchar(50) NOT NULL DEFAULT 'warga',
  `notes` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `pengajuan_id` (`pengajuan_id`)
) ENGINE=InnoDB AUTO_INCREMENT=11 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `audit_log` VALUES 
(1, 1, 'SUBMITTED', 'Budi Santoso', 'warga', 'Permohonan surat diajukan mandiri via aplikasi SIPANTAS', '2026-11-17 06:26:43'),
(2, 1, 'APPROVED_RT', 'Dahlia (Ketua RT 01)', 'rt', 'Disetujui oleh Ketua RT dengan tanda tangan digital kanvas. Diteruskan ke Ketua RW.', '2026-11-18 09:15:00'),
(3, 2, 'SUBMITTED', 'Budi Santoso', 'warga', 'Permohonan surat diajukan mandiri via aplikasi SIPANTAS', '2026-11-17 06:26:43'),
(4, 2, 'APPROVED_RT', 'Dahlia (Ketua RT 01)', 'rt', 'Disetujui oleh Ketua RT dengan tanda tangan digital kanvas. Diteruskan ke Ketua RW.', '2026-11-18 09:15:00'),
(5, 2, 'APPROVED_RW', 'Ir. Muh Tamrin (Ketua RW 03)', 'rw', 'Disetujui oleh Ketua RW dengan tanda tangan digital kanvas. Diteruskan ke Kelurahan.', '2026-11-19 11:20:00'),
(6, 2, 'APPROVED_KELURAHAN', 'Drs. H. Mulyadi (Kelurahan Laikang)', 'kelurahan', 'Surat telah disetujui & disahkan Kelurahan. Jadwal pengambilan: Senin, 2026-11-25 (09:00 - 11:30 WITA). Token QR: SIPANTAS-VERIF-73710101-002', '2026-11-20 14:00:00'),
(7, 5, 'SUBMITTED', 'Khusnul Imratussaliha', 'warga', 'Permohonan surat diajukan mandiri via aplikasi SIPANTAS', '2026-11-24 03:53:19'),
(8, 5, 'APPROVED_RT', 'Dahlia (Ketua RT 01)', 'rt', 'Disetujui oleh Ketua RT dengan tanda tangan digital kanvas.', '2026-11-24 08:30:00'),
(9, 5, 'APPROVED_KELURAHAN', 'Drs. H. Mulyadi (Kelurahan Laikang)', 'kelurahan', 'Surat telah disahkan secara resmi oleh Kelurahan Laikang.', '2026-11-24 11:53:20');

-- 11. data_warga_kk (Master Database Kependudukan Kartu Keluarga Kelurahan Laikang)
CREATE TABLE `data_warga_kk` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `no_kk` varchar(16) NOT NULL,
  `nik` varchar(16) NOT NULL UNIQUE,
  `nama_lengkap` varchar(100) NOT NULL,
  `jenis_kelamin` enum('Laki-laki','Perempuan') NOT NULL DEFAULT 'Laki-laki',
  `tempat_lahir` varchar(50) NOT NULL DEFAULT 'Makassar',
  `tanggal_lahir` date NOT NULL,
  `agama` varchar(20) NOT NULL DEFAULT 'Islam',
  `pendidikan` varchar(50) NOT NULL DEFAULT 'S1 / Sarjana',
  `jenis_pekerjaan` varchar(50) NOT NULL DEFAULT 'Wiraswasta',
  `status_perkawinan` varchar(30) NOT NULL DEFAULT 'Belum Kawin',
  `status_hubungan_keluarga` varchar(30) NOT NULL DEFAULT 'Kepala Keluarga',
  `kewarganegaraan` varchar(10) NOT NULL DEFAULT 'WNI',
  `alamat_lengkap` text NOT NULL,
  `rt_nomor` varchar(5) NOT NULL DEFAULT '01',
  `rw_nomor` varchar(5) NOT NULL DEFAULT '03',
  `kelurahan` varchar(50) NOT NULL DEFAULT 'Laikang',
  `kecamatan` varchar(50) NOT NULL DEFAULT 'Biringkanaya',
  `kota` varchar(100) DEFAULT 'Makassar',
  `provinsi` varchar(100) DEFAULT 'Sulawesi Selatan',
  `nama_ayah` varchar(100) DEFAULT '-',
  `nama_ibu` varchar(100) DEFAULT '-',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  INDEX idx_nik (`nik`),
  INDEX idx_no_kk (`no_kk`)
) ENGINE=InnoDB AUTO_INCREMENT=11 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `data_warga_kk` 
(`id`, `no_kk`, `nik`, `nama_lengkap`, `jenis_kelamin`, `tempat_lahir`, `tanggal_lahir`, `agama`, `pendidikan`, `jenis_pekerjaan`, `status_perkawinan`, `status_hubungan_keluarga`, `kewarganegaraan`, `alamat_lengkap`, `rt_nomor`, `rw_nomor`, `kelurahan`, `kecamatan`, `nama_ayah`, `nama_ibu`)
VALUES
(1, '7371012400010001', '7371471240100001', 'Axel Zhaesar Tandibua', 'Laki-laki', 'Makassar', '2004-01-10', 'Kristen Protestan', 'Diploma IV / S1 (Sedang Menempuh)', 'Mahasiswa / Pelajar', 'Belum Kawin', 'Anak', 'WNI', 'Jl. Poros Laikang Blok D No. 5', '01', '03', 'Laikang', 'Biringkanaya', 'Markus Tandibua', 'Maria Rante'),
(2, '7371012400010002', '7371471240080001', 'Adriansa Mowemba', 'Laki-laki', 'Makassar', '2003-12-25', 'Islam', 'Diploma IV / S1 (Sedang Menempuh)', 'Mahasiswa / Pelajar', 'Belum Kawin', 'Anak', 'WNI', 'Jl. Poros Laikang Blok E No. 2', '01', '03', 'Laikang', 'Biringkanaya', 'H. Mowemba', 'Hj. Rosdiana'),
(3, '7371012400010003', '7371234567890123', 'Khusnul Imratussaliha', 'Perempuan', 'Makassar', '2004-06-18', 'Islam', 'Diploma IV / S1 (Sedang Menempuh)', 'Mahasiswa / Pelajar', 'Belum Kawin', 'Anak', 'WNI', 'Jl. Perintis Kemerdekaan Lr. 9 No. 4', '01', '03', 'Laikang', 'Biringkanaya', 'Drs. Syamsuddin', 'Nurhayati'),
(4, '7371012345670001', '7371010101010001', 'Budi Santoso', 'Laki-laki', 'Makassar', '1992-04-12', 'Islam', 'S1 / Sarjana Ekonomi', 'Wiraswasta', 'Kawin', 'Kepala Keluarga', 'WNI', 'Jl. Poros Laikang No. 12', '01', '03', 'Laikang', 'Biringkanaya', 'H. Santoso', 'Hj. Aminah'),
(5, '7371012345670002', '7371010101010002', 'Siti Rahmawati', 'Perempuan', 'Makassar', '1996-08-20', 'Islam', 'S1 / Sarjana Sistem Informasi', 'Pegawai Swasta', 'Belum Kawin', 'Anak', 'WNI', 'Jl. Poros Laikang No. 15', '01', '03', 'Laikang', 'Biringkanaya', 'H. Mansyur', 'Hj. Fatimah'),
(6, '7371012345670003', '7371010101010003', 'Andi Pratama', 'Laki-laki', 'Makassar', '1990-11-05', 'Islam', 'S1 / Sarjana Administrasi Publik', 'Pegawai Negeri Sipil (PNS)', 'Kawin', 'Kepala Keluarga', 'WNI', 'Jl. Perintis Kemerdekaan KM 11', '01', '03', 'Laikang', 'Biringkanaya', 'Andi Mappanyukki', 'Andi Bau Tempe'),
(7, '7371012345670004', '7371010101010004', 'Nurul Hidayah', 'Perempuan', 'Makassar', '1998-02-14', 'Islam', 'S1 / Sarjana Pendidikan Guru SD', 'Guru / Tenaga Pendidik', 'Belum Kawin', 'Anak', 'WNI', 'Jl. Perintis Kemerdekaan Lr. 9 No. 4', '01', '03', 'Laikang', 'Biringkanaya', 'Drs. H. Mulyadi', 'Hj. Maryam'),
(8, '7371012345670005', '7371010101010005', 'Muhammad Rizky', 'Laki-laki', 'Makassar', '1994-07-28', 'Islam', 'SMA / Sederajat', 'Pedagang / Wiraswasta', 'Kawin', 'Kepala Keluarga', 'WNI', 'Kompleks Biringkanaya Permai Blok C', '01', '03', 'Laikang', 'Biringkanaya', 'H. Ridwan', 'Hj. Rosmina'),
(9, '7371012345670006', '7371010101010006', 'Dewi Sartika', 'Perempuan', 'Makassar', '2001-05-02', 'Islam', 'D3 / Diploma III Keperawatan', 'Tenaga Kesehatan / Perawat', 'Belum Kawin', 'Anak', 'WNI', 'Jl. Poros Laikang Blok F No. 8', '01', '03', 'Laikang', 'Biringkanaya', 'H. Ibrahim', 'Hj. Halimah'),
(10, '7371012345670007', '7371010101010007', 'Hendra Kurniawan', 'Laki-laki', 'Makassar', '1985-09-15', 'Islam', 'S2 / Magister Manajemen', 'Dosen / Pengajar', 'Kawin', 'Kepala Keluarga', 'WNI', 'Jl. Poros Laikang Blok A No. 1', '01', '03', 'Laikang', 'Biringkanaya', 'Kurniawan Basri', 'Siti Maryati');

-- 12. data_penduduk (Tabel data penduduk fallback & kompatibilitas query lama)
CREATE TABLE `data_penduduk` (
  `nik` varchar(16) NOT NULL,
  `no_kk` varchar(16) DEFAULT '7371012345670001',
  `nama_lengkap` varchar(100) NOT NULL,
  `tempat_lahir` varchar(50) DEFAULT 'Makassar',
  `tanggal_lahir` date DEFAULT '1995-05-15',
  `jenis_kelamin` enum('L','P') DEFAULT 'L',
  `agama` varchar(20) DEFAULT 'Islam',
  `pendidikan` varchar(50) DEFAULT 'S1 / Sarjana',
  `pekerjaan` varchar(50) DEFAULT 'Karyawan Swasta',
  `status_kawin` varchar(30) DEFAULT 'Belum Kawin',
  `alamat_ktp` text NOT NULL,
  `rt_nomor` varchar(5) DEFAULT '01',
  `rw_nomor` varchar(5) DEFAULT '03',
  `kelurahan` varchar(50) DEFAULT 'Laikang',
  `kecamatan` varchar(50) DEFAULT 'Biringkanaya',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`nik`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `data_penduduk` (`nik`, `no_kk`, `nama_lengkap`, `jenis_kelamin`, `tempat_lahir`, `tanggal_lahir`, `agama`, `pendidikan`, `pekerjaan`, `status_kawin`, `alamat_ktp`, `rt_nomor`, `rw_nomor`, `kelurahan`, `kecamatan`)
SELECT nik, no_kk, nama_lengkap, CASE WHEN jenis_kelamin = 'Perempuan' THEN 'P' ELSE 'L' END, tempat_lahir, tanggal_lahir, agama, pendidikan, jenis_pekerjaan, status_perkawinan, alamat_lengkap, rt_nomor, rw_nomor, kelurahan, kecamatan
FROM data_warga_kk;

-- 13. otp_verifikasi
CREATE TABLE `otp_verifikasi` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `no_hp` varchar(20) NOT NULL,
  `kode_otp` varchar(10) NOT NULL,
  `status` enum('pending','verified','expired') DEFAULT 'pending',
  `pesan_wa` text DEFAULT NULL,
  `expires_at` datetime NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  INDEX idx_nohp_status (`no_hp`, `status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;
