-- SQL Script: Tabel Master Data Warga Kartu Keluarga (KK)
USE sipantas_db;

-- 1. Buat tabel master khusus database warga (Kartu Keluarga)
CREATE TABLE IF NOT EXISTS data_warga_kk (
    id INT AUTO_INCREMENT PRIMARY KEY,
    no_kk VARCHAR(16) NOT NULL,
    nik VARCHAR(16) NOT NULL UNIQUE,
    nama_lengkap VARCHAR(100) NOT NULL,
    jenis_kelamin ENUM('Laki-laki', 'Perempuan') NOT NULL DEFAULT 'Laki-laki',
    tempat_lahir VARCHAR(50) NOT NULL DEFAULT 'Makassar',
    tanggal_lahir DATE NOT NULL,
    agama VARCHAR(20) NOT NULL DEFAULT 'Islam',
    pendidikan VARCHAR(50) NOT NULL DEFAULT 'S1 / Sarjana',
    jenis_pekerjaan VARCHAR(50) NOT NULL DEFAULT 'Wiraswasta',
    status_perkawinan VARCHAR(30) NOT NULL DEFAULT 'Belum Kawin',
    status_hubungan_keluarga VARCHAR(30) NOT NULL DEFAULT 'Kepala Keluarga',
    kewarganegaraan VARCHAR(10) NOT NULL DEFAULT 'WNI',
    alamat_lengkap TEXT NOT NULL,
    rt_nomor VARCHAR(5) NOT NULL DEFAULT '01',
    rw_nomor VARCHAR(5) NOT NULL DEFAULT '03',
    kelurahan VARCHAR(50) NOT NULL DEFAULT 'Laikang',
    kecamatan VARCHAR(50) NOT NULL DEFAULT 'Biringkanaya',
    nama_ayah VARCHAR(100) DEFAULT '-',
    nama_ibu VARCHAR(100) DEFAULT '-',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_nik (nik),
    INDEX idx_no_kk (no_kk)
);

-- 2. Isi data contoh warga sesuai format Kartu Keluarga resmi Kelurahan Laikang
INSERT INTO data_warga_kk 
(no_kk, nik, nama_lengkap, jenis_kelamin, tempat_lahir, tanggal_lahir, agama, pendidikan, jenis_pekerjaan, status_perkawinan, status_hubungan_keluarga, kewarganegaraan, alamat_lengkap, rt_nomor, rw_nomor, kelurahan, kecamatan, nama_ayah, nama_ibu)
VALUES
('7371012400010001', '7371471240100001', 'Axel Zhaesar Tandibua', 'Laki-laki', 'Makassar', '2004-01-10', 'Kristen Protestan', 'Diploma IV / S1 (Sedang Menempuh)', 'Mahasiswa / Pelajar', 'Belum Kawin', 'Anak', 'WNI', 'Jl. Poros Laikang Blok D No. 5', '01', '03', 'Laikang', 'Biringkanaya', 'Markus Tandibua', 'Maria Rante'),

('7371012400010002', '7371471240080001', 'Adriansa Mowemba', 'Laki-laki', 'Makassar', '2003-12-25', 'Islam', 'Diploma IV / S1 (Sedang Menempuh)', 'Mahasiswa / Pelajar', 'Belum Kawin', 'Anak', 'WNI', 'Jl. Poros Laikang Blok E No. 2', '01', '03', 'Laikang', 'Biringkanaya', 'H. Mowemba', 'Hj. Rosdiana'),

('7371012400010003', '7371234567890123', 'Khusnul Imratussaliha', 'Perempuan', 'Makassar', '2004-06-18', 'Islam', 'Diploma IV / S1 (Sedang Menempuh)', 'Mahasiswa / Pelajar', 'Belum Kawin', 'Anak', 'WNI', 'Jl. Perintis Kemerdekaan Lr. 9 No. 4', '01', '03', 'Laikang', 'Biringkanaya', 'Drs. Syamsuddin', 'Nurhayati'),

('7371012345670001', '7371010101010001', 'Budi Santoso', 'Laki-laki', 'Makassar', '1992-04-12', 'Islam', 'S1 / Sarjana Ekonomi', 'Wiraswasta', 'Kawin', 'Kepala Keluarga', 'WNI', 'Jl. Poros Laikang No. 12', '01', '03', 'Laikang', 'Biringkanaya', 'H. Santoso', 'Hj. Aminah'),

('7371012345670002', '7371010101010002', 'Siti Rahmawati', 'Perempuan', 'Makassar', '1996-08-20', 'Islam', 'S1 / Sarjana Sistem Informasi', 'Pegawai Swasta', 'Belum Kawin', 'Anak', 'WNI', 'Jl. Poros Laikang No. 15', '01', '03', 'Laikang', 'Biringkanaya', 'H. Mansyur', 'Hj. Fatimah'),

('7371012345670003', '7371010101010003', 'Andi Pratama', 'Laki-laki', 'Makassar', '1990-11-05', 'Islam', 'S1 / Sarjana Administrasi Publik', 'Pegawai Negeri Sipil (PNS)', 'Kawin', 'Kepala Keluarga', 'WNI', 'Jl. Perintis Kemerdekaan KM 11', '01', '03', 'Laikang', 'Biringkanaya', 'Andi Mappanyukki', 'Andi Bau Tempe'),

('7371012345670004', '7371010101010004', 'Nurul Hidayah', 'Perempuan', 'Makassar', '1998-02-14', 'Islam', 'S1 / Sarjana Pendidikan Guru SD', 'Guru / Tenaga Pendidik', 'Belum Kawin', 'Anak', 'WNI', 'Jl. Perintis Kemerdekaan Lr. 9 No. 4', '01', '03', 'Laikang', 'Biringkanaya', 'Drs. H. Mulyadi', 'Hj. Maryam'),

('7371012345670005', '7371010101010005', 'Muhammad Rizky', 'Laki-laki', 'Makassar', '1994-07-28', 'Islam', 'SMA / Sederajat', 'Pedagang / Wiraswasta', 'Kawin', 'Kepala Keluarga', 'WNI', 'Kompleks Biringkanaya Permai Blok C', '01', '03', 'Laikang', 'Biringkanaya', 'H. Ridwan', 'Hj. Rosmina'),

('7371012345670006', '7371010101010006', 'Dewi Sartika', 'Perempuan', 'Makassar', '2001-05-02', 'Islam', 'D3 / Diploma III Keperawatan', 'Tenaga Kesehatan / Perawat', 'Belum Kawin', 'Anak', 'WNI', 'Jl. Poros Laikang Blok F No. 8', '01', '03', 'Laikang', 'Biringkanaya', 'H. Ibrahim', 'Hj. Halimah'),

('7371012345670007', '7371010101010007', 'Hendra Kurniawan', 'Laki-laki', 'Makassar', '1985-09-15', 'Islam', 'S2 / Magister Manajemen', 'Dosen / Pengajar', 'Kawin', 'Kepala Keluarga', 'WNI', 'Jl. Poros Laikang Blok A No. 1', '01', '03', 'Laikang', 'Biringkanaya', 'Kurniawan Basri', 'Siti Maryati')

ON DUPLICATE KEY UPDATE 
    no_kk = VALUES(no_kk),
    nama_lengkap = VALUES(nama_lengkap),
    jenis_kelamin = VALUES(jenis_kelamin),
    tempat_lahir = VALUES(tempat_lahir),
    tanggal_lahir = VALUES(tanggal_lahir),
    agama = VALUES(agama),
    pendidikan = VALUES(pendidikan),
    jenis_pekerjaan = VALUES(jenis_pekerjaan),
    status_perkawinan = VALUES(status_perkawinan),
    status_hubungan_keluarga = VALUES(status_hubungan_keluarga),
    kewarganegaraan = VALUES(kewarganegaraan),
    alamat_lengkap = VALUES(alamat_lengkap),
    rt_nomor = VALUES(rt_nomor),
    rw_nomor = VALUES(rw_nomor),
    kelurahan = VALUES(kelurahan),
    kecamatan = VALUES(kecamatan),
    nama_ayah = VALUES(nama_ayah),
    nama_ibu = VALUES(nama_ibu);

-- Sinkronkan juga ke data_penduduk agar kompatibel ke semua query lama
INSERT INTO data_penduduk (nik, no_kk, nama_lengkap, jenis_kelamin, tempat_lahir, tanggal_lahir, agama, pendidikan, pekerjaan, status_kawin, alamat_ktp, rt_nomor, rw_nomor, kelurahan, kecamatan)
SELECT nik, no_kk, nama_lengkap, CASE WHEN jenis_kelamin = 'Perempuan' THEN 'P' ELSE 'L' END, tempat_lahir, tanggal_lahir, agama, pendidikan, jenis_pekerjaan, status_perkawinan, alamat_lengkap, rt_nomor, rw_nomor, kelurahan, kecamatan
FROM data_warga_kk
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
