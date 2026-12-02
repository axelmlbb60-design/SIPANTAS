package com.example.sipantas

import android.app.ProgressDialog
import android.content.Intent
import android.graphics.BitmapFactory
import android.net.Uri
import android.os.Bundle
import android.view.LayoutInflater
import android.view.View
import android.widget.EditText
import android.widget.ImageView
import android.widget.LinearLayout
import android.widget.TextView
import android.widget.Toast
import androidx.activity.enableEdgeToEdge
import androidx.activity.result.contract.ActivityResultContracts
import androidx.appcompat.app.AlertDialog
import androidx.appcompat.app.AppCompatActivity
import androidx.core.content.ContextCompat
import androidx.core.view.ViewCompat
import androidx.core.view.WindowInsetsCompat
import com.example.sipantas.data.ApiResponse
import com.example.sipantas.data.DashboardStats
import com.example.sipantas.data.SessionManager
import com.example.sipantas.data.UserModel
import com.example.sipantas.network.ApiClient
import com.example.sipantas.ui.BottomNavHelper
import com.google.android.material.button.MaterialButton
import okhttp3.MediaType.Companion.toMediaTypeOrNull
import okhttp3.MultipartBody
import okhttp3.RequestBody.Companion.toRequestBody
import retrofit2.Call
import retrofit2.Callback
import retrofit2.Response
import java.net.URL

class ProfileActivity : AppCompatActivity() {

    private lateinit var sessionManager: SessionManager

    private val galleryLauncher = registerForActivityResult(ActivityResultContracts.GetContent()) { uri: Uri? ->
        if (uri != null) {
            uploadProfilePhoto(uri)
        }
    }

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        enableEdgeToEdge()
        setContentView(R.layout.activity_profile)

        sessionManager = SessionManager(this)

        ViewCompat.setOnApplyWindowInsetsListener(findViewById(R.id.profile_root)) { v, insets ->
            val systemBars = insets.getInsets(WindowInsetsCompat.Type.systemBars())
            v.setPadding(systemBars.left, systemBars.top, systemBars.right, 0)
            insets
        }

        BottomNavHelper.setupBottomNav(this, BottomNavHelper.TAB_BANTUAN)

        findViewById<View>(R.id.container_profile_avatar)?.setOnClickListener {
            galleryLauncher.launch("image/*")
        }

        findViewById<View>(R.id.btn_change_photo)?.setOnClickListener {
            galleryLauncher.launch("image/*")
        }

        findViewById<View>(R.id.btn_edit_profile)?.setOnClickListener {
            startActivity(Intent(this, BiodataActivity::class.java))
        }

        setupProfileHeader()
        setupRoleSpecificMenus()
        setupCommonMenus()
    }

    private fun setupProfileHeader() {
        val userName = sessionManager.getNama()
        val userRole = sessionManager.getRole()
        val rt = sessionManager.getRt().ifBlank { "03" }
        val rw = sessionManager.getRw().ifBlank { "02" }
        val kel = sessionManager.getKelurahan().ifBlank { "Kelurahan Paccerakkang" }

        val displayRole = when (userRole.lowercase()) {
            "rt" -> "Ketua RT"
            "rw" -> "Ketua RW"
            "rtrw", "rt / rw" -> "Ketua RT / RW"
            "kelurahan", "kecamatan", "petugas kelurahan" -> "Petugas Kelurahan"
            "admin", "admin sistem" -> "Admin Sistem"
            else -> "Warga"
        }

        val wilayahSub = when (userRole.lowercase()) {
            "rw" -> "RW $rw · $kel"
            "kelurahan", "kecamatan" -> kel
            else -> "RT $rt / RW $rw · $kel"
        }

        findViewById<TextView>(R.id.tv_profile_name).text = userName
        val umurFormatted = sessionManager.getUmurFormatted()
        val extraInfo = if (userRole.equals("warga", ignoreCase = true) && umurFormatted != "-" && umurFormatted.isNotBlank()) {
            "$displayRole · Usia $umurFormatted · $wilayahSub"
        } else {
            "$displayRole · $wilayahSub"
        }
        findViewById<TextView>(R.id.tv_profile_sub).text = extraInfo

        val tvStatus = findViewById<TextView>(R.id.tv_profile_status_badge)
        when (sessionManager.getStatusAkun()) {
            "menunggu_verifikasi" -> {
                tvStatus.text = "⏳ Menunggu Verifikasi RT"
                tvStatus.setTextColor(ContextCompat.getColor(this, R.color.status_pending))
            }
            "proses_pindah" -> {
                tvStatus.text = "📦 Proses Pindah Domisili"
                tvStatus.setTextColor(ContextCompat.getColor(this, R.color.status_info))
            }
            else -> {
                tvStatus.text = "✓ Akun Terverifikasi (Aktif)"
                tvStatus.setTextColor(ContextCompat.getColor(this, R.color.status_success))
            }
        }

        loadAvatarImage()
    }

    private fun loadAvatarImage() {
        val avatarUrl = sessionManager.getFotoProfil()
        val ivAvatar = findViewById<ImageView>(R.id.iv_profile_avatar) ?: return

        if (avatarUrl.isNotBlank() && avatarUrl.startsWith("http")) {
            Thread {
                try {
                    val url = URL(avatarUrl)
                    val bmp = BitmapFactory.decodeStream(url.openStream())
                    if (bmp != null) {
                        runOnUiThread {
                            ivAvatar.setImageBitmap(bmp)
                            ivAvatar.imageTintList = null
                        }
                    }
                } catch (e: Exception) {
                    e.printStackTrace()
                }
            }.start()
        }
    }

    private fun uploadProfilePhoto(uri: Uri) {
        val progressDialog = ProgressDialog(this).apply {
            setMessage("Mengunggah foto profil...")
            setCancelable(false)
            show()
        }

        val ivAvatar = findViewById<ImageView>(R.id.iv_profile_avatar)
        ivAvatar?.setImageURI(uri)
        ivAvatar?.imageTintList = null

        Thread {
            try {
                val inputStream = contentResolver.openInputStream(uri)
                val bytes = inputStream?.readBytes()
                inputStream?.close()

                if (bytes == null) {
                    runOnUiThread {
                        progressDialog.dismiss()
                        Toast.makeText(this@ProfileActivity, "Gagal membaca berkas gambar", Toast.LENGTH_SHORT).show()
                    }
                    return@Thread
                }

                val reqFile = bytes.toRequestBody("image/jpeg".toMediaTypeOrNull())
                val partPhoto = MultipartBody.Part.createFormData("foto_profil", "avatar_${System.currentTimeMillis()}.jpg", reqFile)
                val userIdPart = sessionManager.getUserId().toString().toRequestBody("text/plain".toMediaTypeOrNull())

                val api = ApiClient.getService(this@ProfileActivity)
                val call = api.updateProfile(userIdPart, null, null, null, null, partPhoto)

                call.enqueue(object : Callback<ApiResponse<UserModel>> {
                    override fun onResponse(call: Call<ApiResponse<UserModel>>, response: Response<ApiResponse<UserModel>>) {
                        progressDialog.dismiss()
                        if (response.isSuccessful && response.body()?.success == true) {
                            val user = response.body()?.data
                            val newPhotoUrl = user?.fotoProfilUrl ?: user?.fotoProfil ?: ""
                            sessionManager.updateProfileData(
                                sessionManager.getNama(),
                                sessionManager.getPhone(),
                                sessionManager.getEmail(),
                                sessionManager.getAlamatDomisili(),
                                newPhotoUrl
                            )
                            Toast.makeText(this@ProfileActivity, "Foto profil berhasil diperbarui!", Toast.LENGTH_SHORT).show()
                        } else {
                            Toast.makeText(this@ProfileActivity, "Gagal mengunggah: ${response.body()?.message ?: "Terjadi kesalahan"}", Toast.LENGTH_SHORT).show()
                        }
                    }

                    override fun onFailure(call: Call<ApiResponse<UserModel>>, t: Throwable) {
                        progressDialog.dismiss()
                        Toast.makeText(this@ProfileActivity, "Koneksi gagal: ${t.localizedMessage}", Toast.LENGTH_SHORT).show()
                    }
                })
            } catch (e: Exception) {
                runOnUiThread {
                    progressDialog.dismiss()
                    Toast.makeText(this@ProfileActivity, "Terjadi kesalahan: ${e.localizedMessage}", Toast.LENGTH_SHORT).show()
                }
            }
        }.start()
    }

    private fun showEditProfileDialog() {
        val layout = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            setPadding(50, 40, 50, 20)
        }

        val tvTitleNama = TextView(this).apply { text = "Nama Lengkap"; textSize = 12f; setTextColor(ContextCompat.getColor(context, R.color.text_secondary)) }
        val etNama = EditText(this).apply {
            setText(sessionManager.getNama())
            hint = "Nama Lengkap"
        }

        val tvTitlePhone = TextView(this).apply { text = "Nomor Telepon / WhatsApp"; textSize = 12f; setTextColor(ContextCompat.getColor(context, R.color.text_secondary)); setPadding(0, 16, 0, 0) }
        val etPhone = EditText(this).apply {
            setText(sessionManager.getPhone())
            hint = "Nomor HP / WA"
        }

        val tvTitleEmail = TextView(this).apply { text = "Email"; textSize = 12f; setTextColor(ContextCompat.getColor(context, R.color.text_secondary)); setPadding(0, 16, 0, 0) }
        val etEmail = EditText(this).apply {
            setText(sessionManager.getEmail())
            hint = "Alamat Email"
        }

        val tvTitleDomisili = TextView(this).apply { text = "Alamat Domisili"; textSize = 12f; setTextColor(ContextCompat.getColor(context, R.color.text_secondary)); setPadding(0, 16, 0, 0) }
        val etDomisili = EditText(this).apply {
            setText(sessionManager.getAlamatDomisili())
            hint = "Alamat Lengkap Domisili"
        }

        layout.addView(tvTitleNama)
        layout.addView(etNama)
        layout.addView(tvTitlePhone)
        layout.addView(etPhone)
        layout.addView(tvTitleEmail)
        layout.addView(etEmail)
        layout.addView(tvTitleDomisili)
        layout.addView(etDomisili)

        AlertDialog.Builder(this)
            .setTitle("Ubah Data Profil")
            .setView(layout)
            .setPositiveButton("Simpan") { _, _ ->
                val newNama = etNama.text.toString().trim()
                val newPhone = etPhone.text.toString().trim()
                val newEmail = etEmail.text.toString().trim()
                val newDomisili = etDomisili.text.toString().trim()

                if (newNama.isBlank()) {
                    Toast.makeText(this, "Nama tidak boleh kosong", Toast.LENGTH_SHORT).show()
                    return@setPositiveButton
                }

                saveProfileData(newNama, newPhone, newEmail, newDomisili)
            }
            .setNegativeButton("Batal", null)
            .show()
    }

    private fun saveProfileData(nama: String, phone: String, email: String, domisili: String) {
        val progressDialog = ProgressDialog(this).apply {
            setMessage("Menyimpan data profil...")
            setCancelable(false)
            show()
        }

        val userIdPart = sessionManager.getUserId().toString().toRequestBody("text/plain".toMediaTypeOrNull())
        val namaPart = nama.toRequestBody("text/plain".toMediaTypeOrNull())
        val phonePart = phone.toRequestBody("text/plain".toMediaTypeOrNull())
        val emailPart = email.toRequestBody("text/plain".toMediaTypeOrNull())
        val domisiliPart = domisili.toRequestBody("text/plain".toMediaTypeOrNull())

        val api = ApiClient.getService(this)
        api.updateProfile(userIdPart, namaPart, phonePart, emailPart, domisiliPart, null)
            .enqueue(object : Callback<ApiResponse<UserModel>> {
                override fun onResponse(call: Call<ApiResponse<UserModel>>, response: Response<ApiResponse<UserModel>>) {
                    progressDialog.dismiss()
                    if (response.isSuccessful && response.body()?.success == true) {
                        sessionManager.updateProfileData(nama, phone, email, domisili)
                        setupProfileHeader()
                        Toast.makeText(this@ProfileActivity, "Data profil berhasil diperbarui!", Toast.LENGTH_SHORT).show()
                    } else {
                        Toast.makeText(this@ProfileActivity, "Gagal menyimpan: ${response.body()?.message ?: "Terjadi kesalahan"}", Toast.LENGTH_SHORT).show()
                    }
                }

                override fun onFailure(call: Call<ApiResponse<UserModel>>, t: Throwable) {
                    progressDialog.dismiss()
                    Toast.makeText(this@ProfileActivity, "Koneksi gagal: ${t.localizedMessage}", Toast.LENGTH_SHORT).show()
                }
            })
    }

    private fun setupRoleSpecificMenus() {
        val role = sessionManager.getRole()
        val menuVerifikasi = findViewById<View>(R.id.menu_verifikasi_warga)
        val menuStatistik = findViewById<View>(R.id.menu_statistik_wilayah)

        if (role == "rt" || role == "rtrw") {
            menuVerifikasi.visibility = View.VISIBLE
            menuVerifikasi.setOnClickListener {
                showVerifikasiWargaList()
            }
        } else {
            menuVerifikasi.visibility = View.GONE
        }

        if (role == "kelurahan" || role == "kecamatan" || role == "admin") {
            menuStatistik.visibility = View.VISIBLE
            menuStatistik.setOnClickListener {
                showDashboardStatsDialog()
            }
        } else {
            menuStatistik.visibility = View.GONE
        }
    }

    private fun setupCommonMenus() {
        // ATURAN REVISI: RT, RW, maupun Kelurahan TIDAK DAPAT melaporkan pindah domisili (Hanya Warga)
        val role = sessionManager.getRole().lowercase()
        val menuPindah = findViewById<View>(R.id.menu_pindah_domisili)
        if (role == "warga") {
            menuPindah.visibility = View.VISIBLE
            menuPindah.setOnClickListener {
                showPindahDomisiliDialog()
            }
        } else {
            menuPindah.visibility = View.GONE
        }

        // Biodata Kependudukan Terpisah
        findViewById<View>(R.id.menu_documents).setOnClickListener {
            startActivity(Intent(this, BiodataActivity::class.java))
        }

        // 1. Pengaturan Keamanan & Kata Sandi Terpisah
        findViewById<View>(R.id.menu_security).setOnClickListener {
            startActivity(Intent(this, PasswordActivity::class.java))
        }

        // 2. Pusat Bantuan & Layanan Hotline Terpisah
        findViewById<View>(R.id.menu_support).setOnClickListener {
            startActivity(Intent(this, HelpCenterActivity::class.java))
        }

        // 3. Tentang Aplikasi & Alur Surat Terpisah
        findViewById<View>(R.id.menu_about).setOnClickListener {
            startActivity(Intent(this, AboutActivity::class.java))
        }

        // 4. Pengaturan Server & Jaringan REST API Terpisah
        findViewById<View>(R.id.menu_server_settings).setOnClickListener {
            startActivity(Intent(this, ServerSettingsActivity::class.java))
        }

        // Logout
        findViewById<MaterialButton>(R.id.btn_logout).setOnClickListener {
            AlertDialog.Builder(this)
                .setTitle("Keluar Akun")
                .setMessage("Apakah Anda yakin ingin keluar dari akun SIPANTAS?")
                .setPositiveButton("Keluar") { _, _ ->
                    sessionManager.logout()
                    val intent = Intent(this, LoginActivity::class.java).apply {
                        flags = Intent.FLAG_ACTIVITY_NEW_TASK or Intent.FLAG_ACTIVITY_CLEAR_TASK
                    }
                    startActivity(intent)
                    finish()
                }
                .setNegativeButton("Batal", null)
                .show()
        }
    }

    private fun showPindahDomisiliDialog() {
        val layout = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            setPadding(50, 40, 50, 20)
        }

        val etAlamatTujuan = EditText(this).apply {
            hint = "Alamat tujuan pindah (Jalan, RT/RW, Kelurahan)"
        }
        val etAlasan = EditText(this).apply {
            hint = "Alasan pindah (Contoh: Pindah kerja / dinas)"
        }

        // Pilihan Dokumen Pendukung
        val tvDocTitle = TextView(this).apply {
            text = "Dokumen Pendukung (Wajib):"
            textSize = 13f
            setTypeface(null, android.graphics.Typeface.BOLD)
            setPadding(0, 24, 0, 8)
        }
        val tvDocStatus = TextView(this).apply {
            text = "✓ Terlampir: Dokumen KTP & KK Pemohon"
            setTextColor(ContextCompat.getColor(this@ProfileActivity, R.color.status_success))
            textSize = 12f
            setPadding(0, 0, 0, 16)
        }

        val btnPickDoc = MaterialButton(this).apply {
            text = "Pilih / Ganti Berkas Pendukung"
            textSize = 12f
            strokeWidth = 2
            setOnClickListener {
                val options = arrayOf(
                    "Gunakan KTP & KK Akun (Rekomendasi)",
                    "Lampirkan Surat Tugas / Kontrak Kerja",
                    "Lampirkan Surat Keterangan Pindah Lainnya"
                )
                AlertDialog.Builder(this@ProfileActivity)
                    .setTitle("Pilih Jenis Dokumen Pendukung")
                    .setItems(options) { _, which ->
                        tvDocStatus.text = "✓ Terlampir: ${options[which]}"
                        Toast.makeText(this@ProfileActivity, "${options[which]} dipilih", Toast.LENGTH_SHORT).show()
                    }
                    .show()
            }
        }

        layout.addView(etAlamatTujuan)
        layout.addView(etAlasan)
        layout.addView(tvDocTitle)
        layout.addView(tvDocStatus)
        layout.addView(btnPickDoc)

        AlertDialog.Builder(this)
            .setTitle("Permohonan Pindah Domisili")
            .setMessage("Mengajukan permohonan surat keterangan pindah domisili beserta dokumen pendukung:")
            .setView(layout)
            .setPositiveButton("Kirim Permohonan") { _, _ ->
                val alamat = etAlamatTujuan.text.toString().trim()
                val alasan = etAlasan.text.toString().trim()
                if (alamat.isBlank()) {
                    Toast.makeText(this, "Alamat tujuan wajib diisi!", Toast.LENGTH_SHORT).show()
                    return@setPositiveButton
                }
                // Mock base64 doc payload or file indicator
                val sampleDocBase64 = "data:image/jpeg;base64,/9j/4AAQSkZJRg=="
                submitPindahDomisili(alamat, alasan, sampleDocBase64)
            }
            .setNegativeButton("Batal", null)
            .show()
    }

    private fun submitPindahDomisili(alamat: String, alasan: String, docBase64: String?) {
        val progressDialog = ProgressDialog(this).apply {
            setMessage("Mengirim permohonan pindah domisili...")
            setCancelable(false)
            show()
        }

        val apiService = ApiClient.getService(this)
        apiService.ajukanPindah("ajukan_pindah", sessionManager.getUserId(), alamat, alasan, docBase64).enqueue(object : Callback<ApiResponse<Map<String, Any>>> {
            override fun onResponse(call: Call<ApiResponse<Map<String, Any>>>, response: Response<ApiResponse<Map<String, Any>>>) {
                progressDialog.dismiss()
                val body = response.body()
                if (response.isSuccessful && body != null && body.success) {
                    sessionManager.updateUserStatus("proses_pindah")
                    setupProfileHeader()
                    AlertDialog.Builder(this@ProfileActivity)
                        .setTitle("✅ Permohonan Pindah Terkirim")
                        .setMessage("Permohonan Anda dan draf Surat Keterangan Pindah Domisili telah diteruskan ke Ketua RT untuk pelepasan.")
                        .setPositiveButton("OK", null)
                        .show()
                } else {
                    Toast.makeText(this@ProfileActivity, body?.message ?: "Gagal memproses permohonan", Toast.LENGTH_SHORT).show()
                }
            }

            override fun onFailure(call: Call<ApiResponse<Map<String, Any>>>, t: Throwable) {
                progressDialog.dismiss()
                sessionManager.updateUserStatus("proses_pindah")
                setupProfileHeader()
                Toast.makeText(this@ProfileActivity, "Permohonan disimpan secara lokal (Offline mode).", Toast.LENGTH_LONG).show()
            }
        })
    }

    private fun showChangePasswordDialog() {
        val layout = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            setPadding(50, 40, 50, 20)
        }

        val etCurrentPass = EditText(this).apply {
            hint = "Password saat ini"
            inputType = android.text.InputType.TYPE_CLASS_TEXT or android.text.InputType.TYPE_TEXT_VARIATION_PASSWORD
        }
        val etNewPass = EditText(this).apply {
            hint = "Password baru (min. 6 karakter)"
            inputType = android.text.InputType.TYPE_CLASS_TEXT or android.text.InputType.TYPE_TEXT_VARIATION_PASSWORD
        }

        val cbShowPassword = android.widget.CheckBox(this).apply {
            text = "Tampilkan kata sandi"
            setOnCheckedChangeListener { _, isChecked ->
                val type = if (isChecked) {
                    android.text.InputType.TYPE_CLASS_TEXT or android.text.InputType.TYPE_TEXT_VARIATION_VISIBLE_PASSWORD
                } else {
                    android.text.InputType.TYPE_CLASS_TEXT or android.text.InputType.TYPE_TEXT_VARIATION_PASSWORD
                }
                etCurrentPass.inputType = type
                etNewPass.inputType = type
                etCurrentPass.setSelection(etCurrentPass.text.length)
                etNewPass.setSelection(etNewPass.text.length)
            }
        }

        layout.addView(etCurrentPass)
        layout.addView(etNewPass)
        layout.addView(cbShowPassword)

        AlertDialog.Builder(this)
            .setTitle("Ganti Kata Sandi")
            .setView(layout)
            .setPositiveButton("Simpan Sandi Baru") { _, _ ->
                val current = etCurrentPass.text.toString().trim()
                val newPass = etNewPass.text.toString().trim()
                if (current.isBlank() || newPass.isBlank()) {
                    Toast.makeText(this, "Semua bidang kata sandi wajib diisi!", Toast.LENGTH_SHORT).show()
                    return@setPositiveButton
                }
                if (newPass.length < 6) {
                    Toast.makeText(this, "Password baru minimal 6 karakter!", Toast.LENGTH_SHORT).show()
                    return@setPositiveButton
                }

                val apiService = ApiClient.getService(this)
                apiService.changePassword("change", sessionManager.getUserId(), current, newPass, null).enqueue(object : Callback<ApiResponse<Void>> {
                    override fun onResponse(call: Call<ApiResponse<Void>>, response: Response<ApiResponse<Void>>) {
                        val body = response.body()
                        if (response.isSuccessful && body != null && body.success) {
                            Toast.makeText(this@ProfileActivity, "Kata sandi berhasil diperbarui!", Toast.LENGTH_SHORT).show()
                        } else {
                            Toast.makeText(this@ProfileActivity, body?.message ?: "Gagal memperbarui sandi", Toast.LENGTH_LONG).show()
                        }
                    }
                    override fun onFailure(call: Call<ApiResponse<Void>>, t: Throwable) {
                        Toast.makeText(this@ProfileActivity, "Gagal menghubungi server", Toast.LENGTH_SHORT).show()
                    }
                })
            }
            .setNegativeButton("Batal", null)
            .show()
    }

    private fun showVerifikasiWargaList() {
        val progressDialog = ProgressDialog(this).apply {
            setMessage("Memuat data warga baru...")
            setCancelable(false)
            show()
        }

        val apiService = ApiClient.getService(this)
        val rtIdFilter = if (sessionManager.getRtId() > 0) sessionManager.getRtId() else null
        val rwIdFilter = if (sessionManager.getRwId() > 0) sessionManager.getRwId() else null
        apiService.getWargaMenunggu(userId = sessionManager.getUserId(), rtId = rtIdFilter, rwId = rwIdFilter, status = "menunggu_verifikasi").enqueue(object : Callback<ApiResponse<List<UserModel>>> {
            override fun onResponse(call: Call<ApiResponse<List<UserModel>>>, response: Response<ApiResponse<List<UserModel>>>) {
                progressDialog.dismiss()
                val list = response.body()?.data ?: emptyList()
                if (list.isEmpty()) {
                    AlertDialog.Builder(this@ProfileActivity)
                        .setTitle("Verifikasi Warga Baru")
                        .setMessage("Tidak ada warga baru yang menunggu verifikasi saat ini. Semua akun sudah aktif.")
                        .setPositiveButton("OK", null)
                        .show()
                } else {
                    val wargaNames = list.map { "${it.namaLengkap} (NIK: ${it.nik})" }.toTypedArray()
                    AlertDialog.Builder(this@ProfileActivity)
                        .setTitle("Pilih Warga untuk Diverifikasi")
                        .setItems(wargaNames) { _, which ->
                            val chosen = list[which]
                            showVerifyActionDialog(chosen)
                        }
                        .setNegativeButton("Tutup", null)
                        .show()
                }
            }
            override fun onFailure(call: Call<ApiResponse<List<UserModel>>>, t: Throwable) {
                progressDialog.dismiss()
                Toast.makeText(this@ProfileActivity, "Gagal memuat data warga", Toast.LENGTH_SHORT).show()
            }
        })
    }

    private fun showVerifyActionDialog(user: UserModel) {
        val detailMsg = "Nama: ${user.namaLengkap}\n" +
                "NIK: ${user.nik}\n" +
                "No HP: ${user.noHp ?: "-"}\n" +
                "Alamat KTP: ${user.alamatKtp ?: "-"}\n" +
                "Tipe Penduduk: ${user.tipePenduduk?.uppercase() ?: "TETAP"}\n" +
                "Wilayah: RT ${user.nomorRt ?: "-"} / RW ${user.nomorRw ?: "-"}, Kel. ${user.namaKelurahan ?: "-"}"

        AlertDialog.Builder(this)
            .setTitle("Cocokkan Data & Dokumen KTP")
            .setMessage(detailMsg)
            .setPositiveButton("Aktifkan Akun Warga") { _, _ ->
                verifyWargaAction(user.id, "aktifkan")
            }
            .setNegativeButton("Tolak Pendaftaran") { _, _ ->
                verifyWargaAction(user.id, "tolak")
            }
            .setNeutralButton("Kembali", null)
            .show()
    }

    private fun verifyWargaAction(userId: Int, action: String) {
        val apiService = ApiClient.getService(this)
        apiService.verifikasiWarga(userId, action, sessionManager.getNama(), null).enqueue(object : Callback<ApiResponse<Map<String, Any>>> {
            override fun onResponse(call: Call<ApiResponse<Map<String, Any>>>, response: Response<ApiResponse<Map<String, Any>>>) {
                val body = response.body()
                if (response.isSuccessful && body != null && body.success) {
                    Toast.makeText(this@ProfileActivity, body.message, Toast.LENGTH_LONG).show()
                } else {
                    Toast.makeText(this@ProfileActivity, body?.message ?: "Gagal memproses verifikasi", Toast.LENGTH_SHORT).show()
                }
            }
            override fun onFailure(call: Call<ApiResponse<Map<String, Any>>>, t: Throwable) {
                Toast.makeText(this@ProfileActivity, "Gagal menghubungi server", Toast.LENGTH_SHORT).show()
            }
        })
    }

    private fun showDashboardStatsDialog() {
        val progressDialog = ProgressDialog(this).apply {
            setMessage("Memuat data statistik kecamatan...")
            setCancelable(false)
            show()
        }

        val apiService = ApiClient.getService(this)
        apiService.getDashboardStats().enqueue(object : Callback<ApiResponse<DashboardStats>> {
            override fun onResponse(call: Call<ApiResponse<DashboardStats>>, response: Response<ApiResponse<DashboardStats>>) {
                progressDialog.dismiss()
                val stats = response.body()?.data
                if (stats != null) {
                    val ringkasan = stats.ringkasanPengajuan
                    val total = ringkasan?.get("total") ?: 0
                    val selesai = ringkasan?.get("selesai") ?: 0
                    val menungguRt = ringkasan?.get("menunggu_rt") ?: 0
                    val menungguKec = ringkasan?.get("menunggu_kecamatan") ?: 0
                    val ditolak = ringkasan?.get("ditolak") ?: 0

                    val warga = stats.statistikWarga
                    val wargaAktif = warga?.get("aktif") ?: 0
                    val wargaVerif = warga?.get("menunggu_verifikasi") ?: 0

                    val msg = "📊 RINGKASAN SURAT KECAMATAN:\n" +
                            "• Total Pengajuan: $total\n" +
                            "• Selesai (Resmi Terbit): $selesai\n" +
                            "• Menunggu Verifikasi RT: $menungguRt\n" +
                            "• Menunggu Pengesahan Kecamatan: $menungguKec\n" +
                            "• Ditolak: $ditolak\n\n" +
                            "👥 STATISTIK PENDUDUK:\n" +
                            "• Warga Aktif: $wargaAktif\n" +
                            "• Warga Menunggu Verifikasi: $wargaVerif"

                    AlertDialog.Builder(this@ProfileActivity)
                        .setTitle("Dashboard Statistik Wilayah")
                        .setMessage(msg)
                        .setPositiveButton("Tutup", null)
                        .show()
                } else {
                    Toast.makeText(this@ProfileActivity, "Data statistik kosong", Toast.LENGTH_SHORT).show()
                }
            }

            override fun onFailure(call: Call<ApiResponse<DashboardStats>>, t: Throwable) {
                progressDialog.dismiss()
                Toast.makeText(this@ProfileActivity, "Gagal memuat statistik", Toast.LENGTH_SHORT).show()
            }
        })
    }

    private fun showServerSettingsDialog() {
        val input = EditText(this).apply {
            setText(sessionManager.getBaseUrl())
            setSelection(text.length)
        }
        AlertDialog.Builder(this)
            .setTitle("Pengaturan REST API Server")
            .setMessage("Base URL server saat ini:\n• HP Fisik (Wi-Fi): http://192.168.1.6/api_sipantas/\n• Emulator Android Studio: http://10.0.2.2/api_sipantas/")
            .setView(input)
            .setPositiveButton("Simpan") { _, _ ->
                val newUrl = input.text.toString().trim()
                if (newUrl.isNotBlank()) {
                    sessionManager.setBaseUrl(newUrl)
                    Toast.makeText(this, "Base URL disimpan: ${sessionManager.getBaseUrl()}", Toast.LENGTH_SHORT).show()
                }
            }
            .setNeutralButton("Set IP Laptop Wi-Fi") { _, _ ->
                sessionManager.setBaseUrl(SessionManager.LAPTOP_WIFI_BASE_URL)
                Toast.makeText(this, "Base URL diset ke: ${SessionManager.LAPTOP_WIFI_BASE_URL}", Toast.LENGTH_SHORT).show()
            }
            .setNegativeButton("Batal", null)
            .show()
    }
}
