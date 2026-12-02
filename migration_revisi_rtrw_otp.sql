-- Migration for SIPANTAS Revisions

USE sipantas_db;

-- 1. Tambah kolom jadwal kedatangan pada pengajuan_surat jika belum ada
ALTER TABLE pengajuan_surat 
ADD COLUMN IF NOT EXISTS jadwal_hari_kedatangan VARCHAR(50) NULL AFTER status,
ADD COLUMN IF NOT EXISTS jadwal_tanggal_kedatangan DATE NULL AFTER jadwal_hari_kedatangan,
ADD COLUMN IF NOT EXISTS jadwal_waktu_kedatangan VARCHAR(50) NULL AFTER jadwal_tanggal_kedatangan,
ADD COLUMN IF NOT EXISTS catatan_kelurahan TEXT NULL AFTER jadwal_waktu_kedatangan;

-- 2. Buat tabel master data kependudukan (data_penduduk)
CREATE TABLE IF NOT EXISTS data_penduduk (
    nik VARCHAR(16) PRIMARY KEY,
    nama_lengkap VARCHAR(100) NOT NULL,
    tempat_lahir VARCHAR(50) DEFAULT 'Makassar',
    tanggal_lahir DATE DEFAULT '1995-05-15',
    jenis_kelamin ENUM('L', 'P') DEFAULT 'L',
    agama VARCHAR(20) DEFAULT 'Islam',
    status_kawin VARCHAR(30) DEFAULT 'Belum Kawin',
    pekerjaan VARCHAR(50) DEFAULT 'Karyawan Swasta',
    alamat_ktp TEXT NOT NULL,
    rt_nomor VARCHAR(5) DEFAULT '01',
    rw_nomor VARCHAR(5) DEFAULT '03',
    kelurahan VARCHAR(50) DEFAULT 'Laikang',
    kecamatan VARCHAR(50) DEFAULT 'Biringkanaya',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Seed data penduduk resmi Kelurahan Laikang
INSERT INTO data_penduduk (nik, nama_lengkap, tempat_lahir, tanggal_lahir, jenis_kelamin, agama, status_kawin, pekerjaan, alamat_ktp, rt_nomor, rw_nomor, kelurahan, kecamatan)
VALUES 
('7371010101010001', 'Budi Santoso', 'Makassar', '1992-04-12', 'L', 'Islam', 'Kawin', 'Wiraswasta', 'Jl. Poros Laikang No. 12', '01', '03', 'Laikang', 'Biringkanaya'),
('7371010101010002', 'Siti Rahmawati', 'Makassar', '1996-08-20', 'P', 'Islam', 'Belum Kawin', 'Pegawai Swasta', 'Jl. Poros Laikang No. 15', '01', '03', 'Laikang', 'Biringkanaya'),
('7371010101010003', 'Andi Pratama', 'Makassar', '1990-11-05', 'L', 'Islam', 'Kawin', 'PNS', 'Jl. Perintis Kemerdekaan KM 11', '01', '03', 'Laikang', 'Biringkanaya'),
('7371010101010004', 'Nurul Hidayah', 'Makassar', '1998-02-14', 'P', 'Islam', 'Belum Kawin', 'Mahasiswa', 'Jl. Perintis Kemerdekaan Lr. 9 No. 4', '01', '03', 'Laikang', 'Biringkanaya'),
('7371010101010005', 'Muhammad Rizky', 'Makassar', '1994-07-28', 'L', 'Islam', 'Kawin', 'Guru', 'Kompleks Biringkanaya Permai Blok C', '01', '03', 'Laikang', 'Biringkanaya'),
('7371234567890123', 'Khusnul Imratussaliha', 'Makassar', '2004-06-18', 'P', 'Islam', 'Belum Kawin', 'Mahasiswa', 'Jl. Laikang RT 01 / RW 03', '01', '03', 'Laikang', 'Biringkanaya'),
('7371471240100001', 'Axel Zhaesar Tandibua', 'Makassar', '2004-01-10', 'L', 'Kristen', 'Belum Kawin', 'Mahasiswa PNUP', 'Jl. Poros Laikang Blok D No. 5', '01', '03', 'Laikang', 'Biringkanaya'),
('7371471240080001', 'Adriansa Mowemba', 'Makassar', '2003-12-25', 'L', 'Islam', 'Belum Kawin', 'Mahasiswa PNUP', 'Jl. Poros Laikang Blok E No. 2', '01', '03', 'Laikang', 'Biringkanaya')
ON DUPLICATE KEY UPDATE nama_lengkap = VALUES(nama_lengkap), alamat_ktp = VALUES(alamat_ktp);

-- 3. Buat tabel OTP verifikasi WhatsApp (WA Ku)
CREATE TABLE IF NOT EXISTS otp_verifikasi (
    id INT AUTO_INCREMENT PRIMARY KEY,
    no_hp VARCHAR(20) NOT NULL,
    kode_otp VARCHAR(10) NOT NULL,
    status ENUM('pending', 'verified', 'expired') DEFAULT 'pending',
    pesan_wa TEXT NULL,
    expires_at DATETIME NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_nohp_status (no_hp, status)
);

-- 4. Standarisasi Akun RT dan RW (Masing-masing 1 akun resmi)
-- Pastikan password terenkripsi Bcrypt 'password' ($2y$10$w6B0JtXv4gGqFh7kF0B5k.8yQxUf9Zt7e2dK6C4A3m5v.QW8lWzXG atau hash standar password)
-- Hash bcrypt '$2y$10$tZ2xZ1M2.7o1n9hFz4R0OuYQkE3rFjV9U0I4YyZz8q2xW3qO8t3eS' atau update menggunakan password_hash di PHP

-- Update User 3 sebagai Akun Resmi RT 01 (Dahlia)
UPDATE users 
SET username = 'rt_01', 
    nik = '7371010202020001',
    nama_lengkap = 'Dahlia (Ketua RT 01)',
    role = 'rt',
    no_hp = '082155566677',
    rt_id = 1,
    rw_id = 1,
    status_akun = 'aktif'
WHERE id = 3;

-- Update User 7 sebagai Akun Resmi RW 03 (Ir. Muh Tamrin)
UPDATE users 
SET username = 'rw_03',
    nik = '7371010202020002',
    nama_lengkap = 'Ir. Muh Tamrin (Ketua RW 03)',
    role = 'rw',
    no_hp = '082155566688',
    rt_id = NULL,
    rw_id = 1,
    status_akun = 'aktif'
WHERE id = 7;

-- Pastikan User 4 adalah Akun Kelurahan
UPDATE users 
SET username = 'mulyadi_kelurahan',
    nama_lengkap = 'Drs. H. Mulyadi (Kelurahan Laikang)',
    role = 'kelurahan',
    status_akun = 'aktif'
WHERE id = 4;

-- Pastikan User 5 adalah Admin Sistem
UPDATE users 
SET username = 'admin',
    nama_lengkap = 'Administrator Sistem',
    role = 'admin',
    status_akun = 'aktif'
WHERE id = 5;

-- Nonaktifkan/hapus akun uji coba lama jika ada yang menduplikasi RT/RW
DELETE FROM users WHERE id = 6 AND username = 'udin';
