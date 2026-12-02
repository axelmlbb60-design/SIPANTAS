package com.example.sipantas.data

import android.content.Context
import android.content.SharedPreferences

class SessionManager(context: Context) {
    private val prefs: SharedPreferences = context.getSharedPreferences(PREF_NAME, Context.MODE_PRIVATE)

    companion object {
        private const val PREF_NAME = "sipantas_pref"
        private const val KEY_IS_LOGGED_IN = "is_logged_in"
        private const val KEY_USER_ID = "user_id"
        private const val KEY_NIK = "nik"
        private const val KEY_NAMA = "nama_lengkap"
        private const val KEY_EMAIL = "email"
        private const val KEY_PHONE = "no_hp"
        private const val KEY_ROLE = "role"
        private const val KEY_STATUS_AKUN = "status_akun"
        private const val KEY_TIPE_PENDUDUK = "tipe_penduduk"
        private const val KEY_ALAMAT_DOMISILI = "alamat_domisili"
        private const val KEY_NAMA_KELURAHAN = "nama_kelurahan"
        private const val KEY_NAMA_KECAMATAN = "nama_kecamatan"
        private const val KEY_NOMOR_RT = "nomor_rt"
        private const val KEY_NOMOR_RW = "nomor_rw"
        private const val KEY_RT_ID = "rt_id"
        private const val KEY_RW_ID = "rw_id"
        private const val KEY_FOTO_PROFIL = "foto_profil"
        private const val KEY_BASE_URL = "base_url"

        // Data Kartu Keluarga (KK) & Umur
        private const val KEY_NO_KK = "no_kk"
        private const val KEY_JENIS_KELAMIN = "jenis_kelamin"
        private const val KEY_TEMPAT_LAHIR = "tempat_lahir"
        private const val KEY_TANGGAL_LAHIR = "tanggal_lahir"
        private const val KEY_UMUR_FORMATTED = "umur_formatted"
        private const val KEY_AGAMA = "agama"
        private const val KEY_PENDIDIKAN = "pendidikan"
        private const val KEY_PEKERJAAN = "pekerjaan"
        private const val KEY_STATUS_KAWIN = "status_kawin"
        private const val KEY_ALAMAT_KTP = "alamat_ktp"
        private const val KEY_KOTA = "kota"
        private const val KEY_PROVINSI = "provinsi"
        private const val KEY_LAST_NOTIF_PREFIX = "last_notified_id_"
        private const val KEY_BATTERY_PROMPT_SHOWN = "battery_prompt_shown"

        // Default base URL: IP laptop di jaringan Wi-Fi lokal untuk pengujian di HP fisik
        const val LAPTOP_WIFI_BASE_URL = "http://192.168.1.6/api_sipantas/"
        const val EMULATOR_BASE_URL = "http://10.0.2.2/api_sipantas/"
        const val DEFAULT_BASE_URL = LAPTOP_WIFI_BASE_URL
    }

    fun saveUserSession(user: UserModel) {
        prefs.edit().apply {
            putBoolean(KEY_IS_LOGGED_IN, true)
            putInt(KEY_USER_ID, user.id)
            putString(KEY_NIK, user.nik)
            putString(KEY_NAMA, user.namaLengkap)
            putString(KEY_EMAIL, user.email ?: "")
            putString(KEY_PHONE, user.noHp ?: "")
            putString(KEY_ROLE, user.role)
            putString(KEY_STATUS_AKUN, user.statusAkun)
            putString(KEY_TIPE_PENDUDUK, user.tipePenduduk ?: "tetap")
            putString(KEY_ALAMAT_DOMISILI, user.alamatDomisili ?: "")
            putString(KEY_NAMA_KELURAHAN, user.namaKelurahan ?: "")
            putString(KEY_NAMA_KECAMATAN, user.namaKecamatan ?: "")
            putString(KEY_NOMOR_RT, user.nomorRt ?: "")
            putString(KEY_NOMOR_RW, user.nomorRw ?: "")
            putInt(KEY_RT_ID, user.rtId ?: 0)
            putInt(KEY_RW_ID, user.rwId ?: 0)
            putString(KEY_FOTO_PROFIL, user.fotoProfilUrl ?: user.fotoProfil ?: user.fotoKtpUrl ?: "")

            // Simpan Data Kartu Keluarga (KK)
            putString(KEY_NO_KK, user.noKk ?: "7371012345670001")
            putString(KEY_JENIS_KELAMIN, user.jenisKelamin ?: "Laki-laki")
            putString(KEY_TEMPAT_LAHIR, user.tempatLahir ?: "Makassar")
            putString(KEY_TANGGAL_LAHIR, user.tanggalLahir ?: "1995-05-15")
            putString(KEY_UMUR_FORMATTED, user.umurFormatted ?: (user.umur?.let { "$it Tahun" } ?: "-"))
            putString(KEY_AGAMA, user.agama ?: "Islam")
            putString(KEY_PENDIDIKAN, user.pendidikan ?: "S1 / Sarjana")
            putString(KEY_PEKERJAAN, user.pekerjaan ?: "Wiraswasta")
            putString(KEY_STATUS_KAWIN, user.statusKawin ?: "Belum Kawin")
            putString(KEY_ALAMAT_KTP, user.alamatKtp ?: "")
            putString(KEY_KOTA, user.kota ?: "Kota Makassar")
            putString(KEY_PROVINSI, user.provinsi ?: "Sulawesi Selatan")
            apply()
        }
    }

    fun updateProfileData(nama: String, phone: String, email: String, domisili: String, fotoUrl: String? = null) {
        prefs.edit().apply {
            putString(KEY_NAMA, nama)
            putString(KEY_PHONE, phone)
            putString(KEY_EMAIL, email)
            putString(KEY_ALAMAT_DOMISILI, domisili)
            if (!fotoUrl.isNullOrBlank()) {
                putString(KEY_FOTO_PROFIL, fotoUrl)
            }
            apply()
        }
    }

    fun updateUserStatus(status: String) {
        prefs.edit().putString(KEY_STATUS_AKUN, status).apply()
    }

    fun isLoggedIn(): Boolean = prefs.getBoolean(KEY_IS_LOGGED_IN, false)
    fun getUserId(): Int = prefs.getInt(KEY_USER_ID, 0)
    fun getNik(): String = prefs.getString(KEY_NIK, "") ?: ""
    fun getNama(): String = prefs.getString(KEY_NAMA, "Pengguna") ?: "Pengguna"
    fun getEmail(): String = prefs.getString(KEY_EMAIL, "") ?: ""
    fun getPhone(): String = prefs.getString(KEY_PHONE, "") ?: ""
    fun getRole(): String = prefs.getString(KEY_ROLE, "warga") ?: "warga"
    fun getStatusAkun(): String = prefs.getString(KEY_STATUS_AKUN, "aktif") ?: "aktif"
    fun getTipePenduduk(): String = prefs.getString(KEY_TIPE_PENDUDUK, "tetap") ?: "tetap"
    fun getAlamatDomisili(): String = prefs.getString(KEY_ALAMAT_DOMISILI, "") ?: ""
    fun getFotoProfil(): String = prefs.getString(KEY_FOTO_PROFIL, "") ?: ""
    fun getKelurahan(): String = prefs.getString(KEY_NAMA_KELURAHAN, "") ?: ""
    fun getKecamatan(): String = prefs.getString(KEY_NAMA_KECAMATAN, "") ?: ""
    fun getRt(): String = prefs.getString(KEY_NOMOR_RT, "") ?: ""
    fun getRw(): String = prefs.getString(KEY_NOMOR_RW, "") ?: ""
    fun getRtId(): Int = prefs.getInt(KEY_RT_ID, 0)
    fun getRwId(): Int = prefs.getInt(KEY_RW_ID, 0)

    // Getters Data Kartu Keluarga & Umur
    fun getNoKk(): String = prefs.getString(KEY_NO_KK, "7371012345670001") ?: "7371012345670001"
    fun getJenisKelamin(): String = prefs.getString(KEY_JENIS_KELAMIN, "Laki-laki") ?: "Laki-laki"
    fun getTempatLahir(): String = prefs.getString(KEY_TEMPAT_LAHIR, "Makassar") ?: "Makassar"
    fun getTanggalLahir(): String = prefs.getString(KEY_TANGGAL_LAHIR, "1995-05-15") ?: "1995-05-15"
    fun getUmurFormatted(): String = prefs.getString(KEY_UMUR_FORMATTED, "-") ?: "-"
    fun getAgama(): String = prefs.getString(KEY_AGAMA, "Islam") ?: "Islam"
    fun getPendidikan(): String = prefs.getString(KEY_PENDIDIKAN, "S1 / Sarjana") ?: "S1 / Sarjana"
    fun getPekerjaan(): String = prefs.getString(KEY_PEKERJAAN, "Wiraswasta") ?: "Wiraswasta"
    fun getStatusKawin(): String = prefs.getString(KEY_STATUS_KAWIN, "Belum Kawin") ?: "Belum Kawin"
    fun getAlamatKtp(): String = prefs.getString(KEY_ALAMAT_KTP, "") ?: ""
    fun getKota(): String = prefs.getString(KEY_KOTA, "Kota Makassar") ?: "Kota Makassar"
    fun getProvinsi(): String = prefs.getString(KEY_PROVINSI, "Sulawesi Selatan") ?: "Sulawesi Selatan"

    fun getLastNotifiedId(userId: Int): Int = prefs.getInt(KEY_LAST_NOTIF_PREFIX + userId, 0)

    fun setLastNotifiedId(userId: Int, notifId: Int) {
        prefs.edit().putInt(KEY_LAST_NOTIF_PREFIX + userId, notifId).apply()
    }

    fun isBatteryOptimizationPromptShown(): Boolean = prefs.getBoolean(KEY_BATTERY_PROMPT_SHOWN, false)

    fun setBatteryOptimizationPromptShown() {
        prefs.edit().putBoolean(KEY_BATTERY_PROMPT_SHOWN, true).apply()
    }

    fun getBaseUrl(): String {
        val saved = prefs.getString(KEY_BASE_URL, null)
        if (saved.isNullOrBlank()) {
            return DEFAULT_BASE_URL
        }
        return if (saved.endsWith("/")) saved else "$saved/"
    }

    fun setBaseUrl(url: String) {
        var formatted = url.trim()
        if (!formatted.endsWith("/")) formatted += "/"
        prefs.edit().putString(KEY_BASE_URL, formatted).apply()
    }

    fun logout() {
        val currentBaseUrl = getBaseUrl()
        prefs.edit().clear().apply()
        setBaseUrl(currentBaseUrl) // Keep base URL
    }
}
