package com.example.sipantas.network

import com.example.sipantas.data.*
import okhttp3.MultipartBody
import okhttp3.RequestBody
import retrofit2.Call
import retrofit2.http.*

interface ApiService {

    // Healthcheck / Server Connectivity Ping
    @GET("ping.php")
    fun pingServer(): Call<ApiResponse<Map<String, Any>>>

    // Profile Sync (Auto-Relocation & Up-to-date Biodata)
    @GET("get_profile.php")
    fun getProfile(
        @Query("user_id") userId: Int
    ): Call<ApiResponse<UserModel>>

    // Auth
    @FormUrlEncoded
    @POST("login.php")
    fun login(
        @Field("nik") nik: String,
        @Field("password") pass: String
    ): Call<ApiResponse<UserModel>>

    @Multipart
    @POST("register.php")
    fun register(
        @Part("nik") nik: RequestBody,
        @Part("nama_lengkap") nama: RequestBody,
        @Part("password") pass: RequestBody,
        @Part("email") email: RequestBody?,
        @Part("no_hp") noHp: RequestBody?,
        @Part("role") role: RequestBody,
        @Part("tipe_penduduk") tipePenduduk: RequestBody,
        @Part("alamat_ktp") alamatKtp: RequestBody,
        @Part("alamat_domisili") alamatDomisili: RequestBody,
        @Part("kecamatan_id") kecId: RequestBody?,
        @Part("kelurahan_id") kelId: RequestBody?,
        @Part("rw_id") rwId: RequestBody?,
        @Part("rt_id") rtId: RequestBody?,
        @Part fotoKtp: MultipartBody.Part?,
        @Part("rw_nomor") rwNomor: RequestBody? = null,
        @Part("rt_nomor") rtNomor: RequestBody? = null
    ): Call<ApiResponse<UserModel>>

    // Wilayah
    @GET("get_wilayah.php")
    fun getWilayah(
        @Query("type") type: String,
        @Query("parent_id") parentId: Int? = null,
        @Query("rw_id") rwId: Int? = null,
        @Query("kelurahan_id") kelurahanId: Int? = null,
        @Query("only_active_accounts") onlyActiveAccounts: Int? = null
    ): Call<ApiResponse<List<WilayahItem>>>

    // Pengajuan Surat
    @Multipart
    @POST("pengajuan_create.php")
    fun createPengajuan(
        @Part("user_id") userId: RequestBody,
        @Part("jenis_surat") jenisSurat: RequestBody,
        @Part("keperluan") keperluan: RequestBody,
        @Part("tujuan_wilayah") tujuanWilayah: RequestBody,
        @Part lampiran: MultipartBody.Part?
    ): Call<ApiResponse<Map<String, Any>>>

    @GET("pengajuan_list.php")
    fun getPengajuanList(
        @Query("user_id") userId: Int? = null,
        @Query("role") role: String? = null,
        @Query("status") status: String? = null,
        @Query("rt_id") rtId: Int? = null,
        @Query("rw_id") rwId: Int? = null,
        @Query("search") search: String? = null
    ): Call<ApiResponse<List<PengajuanItem>>>

    @GET("pengajuan_detail.php")
    fun getPengajuanDetail(
        @Query("id") id: Int
    ): Call<ApiResponse<PengajuanItem>>

    @FormUrlEncoded
    @POST("pengajuan_action_rt.php")
    fun actionRt(
        @Field("pengajuan_id") id: Int,
        @Field("action") action: String, // 'setujui' or 'tolak'
        @Field("petugas_nama") nama: String,
        @Field("alasan") alasan: String? = null,
        @Field("signature_base64") signature: String? = null,
        @Field("petugas_id") petugasId: Int? = null
    ): Call<ApiResponse<Map<String, Any>>>

    @FormUrlEncoded
    @POST("pengajuan_action_rw.php")
    fun actionRw(
        @Field("pengajuan_id") id: Int,
        @Field("action") action: String, // 'setujui' or 'tolak'
        @Field("petugas_nama") nama: String,
        @Field("alasan") alasan: String? = null,
        @Field("signature_base64") signature: String? = null,
        @Field("petugas_id") petugasId: Int? = null
    ): Call<ApiResponse<Map<String, Any>>>

    @FormUrlEncoded
    @POST("pengajuan_action_kecamatan.php")
    fun actionKecamatan(
        @Field("pengajuan_id") id: Int,
        @Field("action") action: String, // 'setujui' or 'tolak'
        @Field("petugas_nama") nama: String,
        @Field("alasan") alasan: String? = null,
        @Field("jadwal_hari") jadwalHari: String? = null,
        @Field("jadwal_tanggal") jadwalTanggal: String? = null,
        @Field("jadwal_waktu") jadwalWaktu: String? = null,
        @Field("catatan_kelurahan") catatanKelurahan: String? = null
    ): Call<ApiResponse<Map<String, Any>>>

    @GET("verify_qr.php")
    fun verifyQr(
        @Query("token") token: String
    ): Call<ApiResponse<QrVerificationData>>

    @FormUrlEncoded
    @POST("pengajuan_delete.php")
    fun deletePengajuan(
        @Field("pengajuan_id") id: Int,
        @Field("user_id") userId: Int
    ): Call<ApiResponse<Void>>

    // Verifikasi Warga (RT/RW)
    @GET("warga_verifikasi.php")
    fun getWargaMenunggu(
        @Query("user_id") userId: Int? = null,
        @Query("rt_id") rtId: Int? = null,
        @Query("rw_id") rwId: Int? = null,
        @Query("status") status: String? = "menunggu_verifikasi"
    ): Call<ApiResponse<List<UserModel>>>

    @FormUrlEncoded
    @POST("warga_verifikasi.php")
    fun verifikasiWarga(
        @Field("user_id") userId: Int,
        @Field("action") action: String, // 'aktifkan' or 'tolak'
        @Field("petugas_nama") nama: String,
        @Field("catatan") catatan: String? = null
    ): Call<ApiResponse<Map<String, Any>>>

    // Pindah Domisili (Terstruktur RT, RW, Kel, Kec, Kota, Prov + Lampiran)
    @Multipart
    @POST("warga_pindah.php")
    fun ajukanPindahMultipart(
        @Part("action") action: RequestBody,
        @Part("user_id") userId: RequestBody,
        @Part("alamat_jalan") alamatJalan: RequestBody,
        @Part("rt_tujuan") rtTujuan: RequestBody,
        @Part("rw_tujuan") rwTujuan: RequestBody,
        @Part("kelurahan_tujuan") kelurahanTujuan: RequestBody,
        @Part("kecamatan_tujuan") kecamatanTujuan: RequestBody,
        @Part("kota_tujuan") kotaTujuan: RequestBody,
        @Part("provinsi_tujuan") provinsiTujuan: RequestBody,
        @Part("alasan_pindah") alasanPindah: RequestBody,
        @Part dokumenPendukung: MultipartBody.Part?
    ): Call<ApiResponse<Map<String, Any>>>

    @FormUrlEncoded
    @POST("warga_pindah.php")
    fun ajukanPindah(
        @Field("action") action: String = "ajukan_pindah",
        @Field("user_id") userId: Int,
        @Field("alamat_tujuan") alamat: String,
        @Field("alasan_pindah") alasan: String,
        @Field("dokumen_pendukung_base64") dokumenBase64: String? = null
    ): Call<ApiResponse<Map<String, Any>>>

    // Antrean
    @GET("antrean.php")
    fun getAntreanList(
        @Query("user_id") userId: Int? = null,
        @Query("tanggal") tanggal: String? = null
    ): Call<ApiResponse<List<AntreanItem>>>

    @GET("antrean.php")
    fun getAntreanSlots(
        @Query("action") action: String = "slots",
        @Query("tanggal") tanggal: String,
        @Query("layanan") layanan: String
    ): Call<ApiResponse<AntreanSlotsData>>

    @FormUrlEncoded
    @POST("antrean.php")
    fun createAntrean(
        @Field("action") action: String = "create",
        @Field("user_id") userId: Int,
        @Field("layanan") layanan: String,
        @Field("tanggal") tanggal: String,
        @Field("sesi") sesi: String,
        @Field("nomor_tiket") nomorTiket: String? = null
    ): Call<ApiResponse<AntreanItem>>

    @FormUrlEncoded
    @POST("antrean.php")
    fun updateAntrean(
        @Field("action") action: String = "update",
        @Field("id") id: Int,
        @Field("user_id") userId: Int,
        @Field("layanan") layanan: String,
        @Field("tanggal") tanggal: String,
        @Field("sesi") sesi: String
    ): Call<ApiResponse<AntreanItem>>

    @FormUrlEncoded
    @POST("antrean.php")
    fun cancelAntrean(
        @Field("action") action: String = "cancel",
        @Field("id") id: Int,
        @Field("user_id") userId: Int
    ): Call<ApiResponse<Void>>

    // Laporan Warga
    @GET("laporan.php")
    fun getLaporanList(
        @Query("user_id") userId: Int? = null,
        @Query("status") status: String? = null,
        @Query("rt_id") rtId: Int? = null,
        @Query("rw_id") rwId: Int? = null
    ): Call<ApiResponse<List<LaporanItem>>>

    @Multipart
    @POST("laporan.php")
    fun createLaporan(
        @Part("action") action: RequestBody,
        @Part("user_id") userId: RequestBody,
        @Part("judul") judul: RequestBody,
        @Part("kategori") kategori: RequestBody,
        @Part("deskripsi") deskripsi: RequestBody,
        @Part("lokasi") lokasi: RequestBody,
        @Part fotoBukti: MultipartBody.Part?
    ): Call<ApiResponse<Map<String, Any>>>

    @Multipart
    @POST("laporan.php")
    fun selesaikanLaporan(
        @Part("action") action: RequestBody,
        @Part("id") id: RequestBody,
        @Part("status") status: RequestBody,
        @Part("tanggapan") tanggapan: RequestBody,
        @Part fotoPenanganan: MultipartBody.Part?
    ): Call<ApiResponse<Map<String, Any>>>

    // Dashboard
    @GET("dashboard_stats.php")
    fun getDashboardStats(): Call<ApiResponse<DashboardStats>>

    // Change / Reset Password
    @FormUrlEncoded
    @POST("change_password.php")
    fun changePassword(
        @Field("action") action: String, // 'change' or 'reset_by_admin'
        @Field("user_id") userId: Int,
        @Field("current_password") current: String? = null,
        @Field("new_password") newPass: String,
        @Field("admin_id") adminId: Int? = null
    ): Call<ApiResponse<Void>>

    // FCM Push Notification Token
    @FormUrlEncoded
    @POST("update_fcm_token.php")
    fun updateFcmToken(
        @Field("user_id") userId: Int,
        @Field("fcm_token") token: String
    ): Call<ApiResponse<Map<String, Any>>>

    // Pemulihan Kata Sandi (Screen 11)
    @FormUrlEncoded
    @POST("forgot_password.php")
    fun forgotPassword(
        @Field("identifier") identifier: String
    ): Call<ApiResponse<Map<String, Any>>>

    // Registrasi & Aktivasi Akun Petugas (Screens 8, 9, 10)
    @FormUrlEncoded
    @POST("register_officer.php")
    fun registerOfficer(
        @Field("role") role: String,
        @Field("kode_undangan") kode: String,
        @Field("nik") nik: String,
        @Field("nama_lengkap") nama: String,
        @Field("no_hp") noHp: String,
        @Field("email") email: String,
        @Field("password") pass: String,
        @Field("nip") nip: String? = null,
        @Field("sk_pengangkatan") sk: String? = null,
        @Field("kelurahan_id") kelId: Int? = null,
        @Field("rw_id") rwId: Int? = null,
        @Field("rt_id") rtId: Int? = null
    ): Call<ApiResponse<Map<String, Any>>>

    // Edit Profil & Foto
    @Multipart
    @POST("update_profile.php")
    fun updateProfile(
        @Part("user_id") userId: RequestBody,
        @Part("nama_lengkap") nama: RequestBody?,
        @Part("no_hp") phone: RequestBody?,
        @Part("email") email: RequestBody?,
        @Part("alamat_domisili") domisili: RequestBody?,
        @Part fotoProfil: MultipartBody.Part?
    ): Call<ApiResponse<UserModel>>

    // Pusat Notifikasi (Screen 24)
    @GET("get_notifications.php")
    fun getNotifications(
        @Query("user_id") userId: Int,
        @Query("filter") filter: String? = null,
        @Query("action") action: String? = null
    ): Call<ApiResponse<List<NotificationItem>>>

    // Verifikasi NIK & Data Penduduk Kelurahan Laikang
    @FormUrlEncoded
    @POST("cek_nik.php")
    fun cekNik(
        @Field("nik") nik: String
    ): Call<ApiResponse<Map<String, Any>>>

    // OTP Verifikasi SMS
    @FormUrlEncoded
    @POST("send_otp.php")
    fun sendOtpSms(
        @Field("no_hp") noHp: String
    ): Call<ApiResponse<Map<String, Any>>>

    // OTP WhatsApp (WA Ku) / Backward-compatibility
    @FormUrlEncoded
    @POST("send_otp_wa.php")
    fun sendOtpWa(
        @Field("no_hp") noHp: String
    ): Call<ApiResponse<Map<String, Any>>>

    @FormUrlEncoded
    @POST("verify_otp.php")
    fun verifyOtp(
        @Field("no_hp") noHp: String,
        @Field("kode_otp") otp: String
    ): Call<ApiResponse<Map<String, Any>>>
}
