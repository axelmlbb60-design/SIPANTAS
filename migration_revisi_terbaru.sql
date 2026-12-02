-- Migrasi Revisi Terbaru SIPANTAS
-- Menambahkan kolom alamat tujuan pindah domisili terstruktur (RT, RW, Kelurahan, Kecamatan, Kota, Provinsi)
USE `sipantas_db`;

ALTER TABLE `pengajuan_surat`
    ADD COLUMN IF NOT EXISTS `pindah_alamat_jalan` VARCHAR(255) DEFAULT NULL AFTER `tujuan_wilayah`,
    ADD COLUMN IF NOT EXISTS `pindah_rt` VARCHAR(10) DEFAULT NULL AFTER `pindah_alamat_jalan`,
    ADD COLUMN IF NOT EXISTS `pindah_rw` VARCHAR(10) DEFAULT NULL AFTER `pindah_rt`,
    ADD COLUMN IF NOT EXISTS `pindah_kelurahan` VARCHAR(100) DEFAULT NULL AFTER `pindah_rw`,
    ADD COLUMN IF NOT EXISTS `pindah_kecamatan` VARCHAR(100) DEFAULT NULL AFTER `pindah_kelurahan`,
    ADD COLUMN IF NOT EXISTS `pindah_kota` VARCHAR(100) DEFAULT NULL AFTER `pindah_kecamatan`,
    ADD COLUMN IF NOT EXISTS `pindah_provinsi` VARCHAR(100) DEFAULT NULL AFTER `pindah_kota`,
    ADD COLUMN IF NOT EXISTS `pindah_alasan` TEXT DEFAULT NULL AFTER `pindah_provinsi`;

ALTER TABLE `users`
    ADD COLUMN IF NOT EXISTS `kota` VARCHAR(100) DEFAULT 'Makassar' AFTER `alamat_domisili`,
    ADD COLUMN IF NOT EXISTS `provinsi` VARCHAR(100) DEFAULT 'Sulawesi Selatan' AFTER `kota`;

ALTER TABLE `data_warga_kk`
    ADD COLUMN IF NOT EXISTS `kota` VARCHAR(100) DEFAULT 'Makassar' AFTER `kecamatan`,
    ADD COLUMN IF NOT EXISTS `provinsi` VARCHAR(100) DEFAULT 'Sulawesi Selatan' AFTER `kota`;
