-- Migration: Data KK (Kartu Keluarga) & Umur Penduduk
USE sipantas_db;

-- 1. Tambah kolom no_kk dan pendidikan pada data_penduduk jika belum ada
ALTER TABLE data_penduduk 
ADD COLUMN IF NOT EXISTS no_kk VARCHAR(16) DEFAULT '7371012345670001' AFTER nik,
ADD COLUMN IF NOT EXISTS pendidikan VARCHAR(50) DEFAULT 'S1 / Sarjana' AFTER agama;

-- 2. Tambah kolom jenis_kelamin dan pendidikan pada users jika belum ada
ALTER TABLE users 
ADD COLUMN IF NOT EXISTS no_kk VARCHAR(16) DEFAULT '7371012345670001' AFTER nik,
ADD COLUMN IF NOT EXISTS jenis_kelamin VARCHAR(20) DEFAULT 'Laki-laki' AFTER nama_lengkap,
ADD COLUMN IF NOT EXISTS pendidikan VARCHAR(50) DEFAULT 'S1 / Sarjana' AFTER agama;

-- 3. Masukkan Data Contoh Berdasarkan Kartu Keluarga (KK) Kelurahan Laikang
-- Data KK memuat: NIK, No. KK, Nama Lengkap, Jenis Kelamin, Tempat Lahir, Tanggal Lahir (untuk hitung Umur), Agama, Pendidikan, Jenis Pekerjaan, Alamat
INSERT INTO data_penduduk (nik, no_kk, nama_lengkap, jenis_kelamin, tempat_lahir, tanggal_lahir, agama, pendidikan, pekerjaan, status_kawin, alamat_ktp, rt_nomor, rw_nomor, kelurahan, kecamatan)
VALUES
-- Contoh 1: Axel Zhaesar Tandibua (Mahasiswa, 22 Tahun)
('7371471240100001', '7371012400010001', 'Axel Zhaesar Tandibua', 'L', 'Makassar', '2004-01-10', 'Kristen Protestan', 'Diploma IV / S1 (Sedang Menempuh)', 'Mahasiswa / Pelajar', 'Belum Kawin', 'Jl. Poros Laikang Blok D No. 5', '01', '03', 'Laikang', 'Biringkanaya'),

-- Contoh 2: Adriansa Mowemba (Mahasiswa, 22 Tahun)
('7371471240080001', '7371012400010002', 'Adriansa Mowemba', 'L', 'Makassar', '2003-12-25', 'Islam', 'Diploma IV / S1 (Sedang Menempuh)', 'Mahasiswa / Pelajar', 'Belum Kawin', 'Jl. Poros Laikang Blok E No. 2', '01', '03', 'Laikang', 'Biringkanaya'),

-- Contoh 3: Khusnul Imratussaliha (Mahasiswi, 22 Tahun)
('7371234567890123', '7371012400010003', 'Khusnul Imratussaliha', 'P', 'Makassar', '2004-06-18', 'Islam', 'Diploma IV / S1 (Sedang Menempuh)', 'Mahasiswa / Pelajar', 'Belum Kawin', 'Jl. Perintis Kemerdekaan Lr. 9 No. 4', '01', '03', 'Laikang', 'Biringkanaya'),

-- Contoh 4: Budi Santoso (Wiraswasta, 34 Tahun)
('7371010101010001', '7371012345670001', 'Budi Santoso', 'L', 'Makassar', '1992-04-12', 'Islam', 'S1 / Sarjana Ekonomi', 'Wiraswasta', 'Kawin', 'Jl. Poros Laikang No. 12', '01', '03', 'Laikang', 'Biringkanaya'),

-- Contoh 5: Siti Rahmawati (Pegawai Swasta, 30 Tahun)
('7371010101010002', '7371012345670002', 'Siti Rahmawati', 'P', 'Makassar', '1996-08-20', 'Islam', 'S1 / Sarjana Sistem Informasi', 'Pegawai Swasta', 'Belum Kawin', 'Jl. Poros Laikang No. 15', '01', '03', 'Laikang', 'Biringkanaya'),

-- Contoh 6: Andi Pratama (PNS, 36 Tahun)
('7371010101010003', '7371012345670003', 'Andi Pratama', 'L', 'Makassar', '1990-11-05', 'Islam', 'S1 / Sarjana Administrasi Publik', 'Pegawai Negeri Sipil (PNS)', 'Kawin', 'Jl. Perintis Kemerdekaan KM 11', '01', '03', 'Laikang', 'Biringkanaya'),

-- Contoh 7: Nurul Hidayah (Guru, 28 Tahun)
('7371010101010004', '7371012345670004', 'Nurul Hidayah', 'P', 'Makassar', '1998-02-14', 'Islam', 'S1 / Sarjana Pendidikan Guru SD', 'Guru / Tenaga Pendidik', 'Belum Kawin', 'Jl. Perintis Kemerdekaan Lr. 9 No. 4', '01', '03', 'Laikang', 'Biringkanaya'),

-- Contoh 8: Muhammad Rizky (Pedagang, 32 Tahun)
('7371010101010005', '7371012345670005', 'Muhammad Rizky', 'L', 'Makassar', '1994-07-28', 'Islam', 'SMA / Sederajat', 'Pedagang / Wiraswasta', 'Kawin', 'Kompleks Biringkanaya Permai Blok C', '01', '03', 'Laikang', 'Biringkanaya'),

-- Contoh 9: Dewi Sartika (Tenaga Kesehatan, 25 Tahun)
('7371010101010006', '7371012345670006', 'Dewi Sartika', 'P', 'Makassar', '2001-05-02', 'Islam', 'D3 / Diploma III Keperawatan', 'Tenaga Kesehatan / Perawat', 'Belum Kawin', 'Jl. Poros Laikang Blok F No. 8', '01', '03', 'Laikang', 'Biringkanaya'),

-- Contoh 10: Hendra Kurniawan (Dosen, 41 Tahun)
('7371010101010007', '7371012345670007', 'Hendra Kurniawan', 'L', 'Makassar', '1985-09-15', 'Islam', 'S2 / Magister Manajemen', 'Dosen / Pengajar', 'Kawin', 'Jl. Poros Laikang Blok A No. 1', '01', '03', 'Laikang', 'Biringkanaya')

ON DUPLICATE KEY UPDATE 
    no_kk = VALUES(no_kk),
    nama_lengkap = VALUES(nama_lengkap),
    jenis_kelamin = VALUES(jenis_kelamin),
    tempat_lahir = VALUES(tempat_lahir),
    tanggal_lahir = VALUES(tanggal_lahir),
    agama = VALUES(agama),
    pendidikan = VALUES(pendidikan),
    pekerjaan = VALUES(pekerjaan),
    status_kawin = VALUES(status_kawin),
    alamat_ktp = VALUES(alamat_ktp);

-- 4. Update data pengguna yang sudah terdaftar di users agar data KK & tanggal lahir sinkron
UPDATE users u
INNER JOIN data_penduduk d ON u.nik = d.nik
SET u.no_kk = d.no_kk,
    u.jenis_kelamin = CASE WHEN d.jenis_kelamin = 'P' THEN 'Perempuan' ELSE 'Laki-laki' END,
    u.tempat_lahir = d.tempat_lahir,
    u.tanggal_lahir = d.tanggal_lahir,
    u.agama = d.agama,
    u.pendidikan = d.pendidikan,
    u.pekerjaan = d.pekerjaan,
    u.status_kawin = d.status_kawin,
    u.alamat_ktp = d.alamat_ktp;
