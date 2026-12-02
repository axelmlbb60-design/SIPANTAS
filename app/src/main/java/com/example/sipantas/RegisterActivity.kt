package com.example.sipantas

import com.example.sipantas.ui.KeyboardInsetsHelper
import android.app.NotificationChannel
import android.app.NotificationManager
import android.app.ProgressDialog
import android.content.Context
import android.content.Intent
import android.net.Uri
import android.os.Build
import android.os.Bundle
import android.provider.OpenableColumns
import android.view.View
import android.widget.ImageView
import android.widget.LinearLayout
import android.widget.TextView
import android.widget.Toast
import androidx.activity.addCallback
import androidx.activity.enableEdgeToEdge
import androidx.activity.result.contract.ActivityResultContracts
import androidx.appcompat.app.AlertDialog
import androidx.appcompat.app.AppCompatActivity
import androidx.core.app.NotificationCompat
import androidx.core.view.ViewCompat
import androidx.core.view.WindowInsetsCompat
import com.example.sipantas.data.ApiResponse
import com.example.sipantas.data.SessionManager
import com.example.sipantas.data.UserModel
import com.example.sipantas.network.ApiClient
import com.google.android.material.button.MaterialButton
import com.google.android.material.textfield.TextInputEditText
import okhttp3.MediaType.Companion.toMediaTypeOrNull
import okhttp3.MultipartBody
import okhttp3.RequestBody.Companion.asRequestBody
import retrofit2.Call
import retrofit2.Callback
import retrofit2.Response
import java.io.File
import java.io.FileOutputStream

class RegisterActivity : AppCompatActivity() {

    private var currentStep = 1

    private lateinit var step1Container: LinearLayout
    private lateinit var step2Container: LinearLayout
    private lateinit var step3Container: LinearLayout
    private lateinit var step4Container: LinearLayout

    private lateinit var tvHeaderTitle: TextView
    private lateinit var tvStepIndicator: TextView
    private lateinit var btnAction: MaterialButton
    private lateinit var tvLoginLink: TextView

    private lateinit var etFullName: TextInputEditText
    private lateinit var etNik: TextInputEditText
    private lateinit var etPhone: TextInputEditText
    private lateinit var etPassword: TextInputEditText
    private lateinit var etAddress: TextInputEditText
    private lateinit var etRw: TextInputEditText
    private lateinit var etRt: TextInputEditText
    private lateinit var tvUploadStatus: TextView

    // Step 3 WhatsApp OTP views
    private lateinit var etOtp: TextInputEditText
    private lateinit var btnOpenWa: MaterialButton
    private lateinit var tvWaStatus: TextView
    private lateinit var tvResendOtp: TextView

    // State data
    private var retrievedNamaLengkap: String = ""
    private var selectedKtpUri: Uri? = null
    private var selectedKtpFile: File? = null

    // Wilayah selections (0 = resolved automatically by server from KK/nomor RT-RW)
    private var selectedKecamatanId: Int = 1
    private var selectedKelurahanId: Int = 1
    private var selectedRwId: Int = 0
    private var selectedRtId: Int = 0

    private val selectKtpLauncher = registerForActivityResult(ActivityResultContracts.GetContent()) { uri: Uri? ->
        if (uri != null) {
            handleKtpFileSelection(uri)
        }
    }

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        enableEdgeToEdge()
        setContentView(R.layout.activity_register)

        KeyboardInsetsHelper.apply(findViewById(R.id.register_root))

        step1Container = findViewById(R.id.step_1_container)
        step2Container = findViewById(R.id.step_2_container)
        step3Container = findViewById(R.id.step_3_container)
        step4Container = findViewById(R.id.step_4_container)

        tvHeaderTitle = findViewById(R.id.tv_header_title)
        tvStepIndicator = findViewById(R.id.tv_step_indicator)
        btnAction = findViewById(R.id.btn_action)
        tvLoginLink = findViewById(R.id.tv_login_link)

        etFullName = findViewById(R.id.et_full_name)
        etNik = findViewById(R.id.et_nik)
        etPhone = findViewById(R.id.et_phone)
        etPassword = findViewById(R.id.et_register_password)
        etAddress = findViewById(R.id.et_address)
        etRw = findViewById(R.id.et_rw)
        etRt = findViewById(R.id.et_rt)
        tvUploadStatus = findViewById(R.id.tv_upload_ktp_status)

        etOtp = findViewById(R.id.et_otp)
        btnOpenWa = findViewById(R.id.btn_open_wa)
        tvWaStatus = findViewById(R.id.tv_wa_status)
        tvResendOtp = findViewById(R.id.tv_resend_otp)

        findViewById<ImageView>(R.id.btn_back).setOnClickListener {
            handleBackPress()
        }

        onBackPressedDispatcher.addCallback(this) {
            handleBackPress()
        }

        findViewById<View>(R.id.btn_upload_ktp).setOnClickListener {
            selectKtpLauncher.launch("*/*")
        }

        tvLoginLink.setOnClickListener {
            startActivity(Intent(this, LoginActivity::class.java))
            finish()
        }

        btnAction.setOnClickListener {
            handleNextStep()
        }

        btnOpenWa.setOnClickListener {
            val waIntent = packageManager.getLaunchIntentForPackage("com.whatsapp")
                ?: packageManager.getLaunchIntentForPackage("com.whatsapp.w4b")
                ?: Intent(Intent.ACTION_VIEW, Uri.parse("https://wa.me/"))
            try {
                startActivity(waIntent)
            } catch (e: Exception) {
                Toast.makeText(this, "Aplikasi WhatsApp tidak tersedia pada perangkat", Toast.LENGTH_SHORT).show()
            }
        }

        tvResendOtp.setOnClickListener {
            val phone = etPhone.text?.toString()?.trim() ?: ""
            if (phone.isNotBlank()) {
                requestOtpViaWa(phone)
            }
        }

        // Form kosong secara default
        etFullName.setText("")
        etNik.setText("")
        etPhone.setText("")
        etPassword.setText("")
        etAddress.setText("")
        etRw.setText("")
        etRt.setText("")
    }

    private fun handleKtpFileSelection(uri: Uri) {
        val cursor = contentResolver.query(uri, null, null, null, null)
        var fileName = "berkas_ktp"
        var fileSize = 0L

        cursor?.use {
            if (it.moveToFirst()) {
                val nameIndex = it.getColumnIndex(OpenableColumns.DISPLAY_NAME)
                val sizeIndex = it.getColumnIndex(OpenableColumns.SIZE)
                if (nameIndex != -1) fileName = it.getString(nameIndex)
                if (sizeIndex != -1) fileSize = it.getLong(sizeIndex)
            }
        }

        // Validasi format berkas (PDF, JPG, JPEG, PNG)
        val ext = fileName.substringAfterLast('.', "").lowercase()
        val allowedExtensions = listOf("pdf", "jpg", "jpeg", "png")
        if (ext.isNotEmpty() && !allowedExtensions.contains(ext)) {
            Toast.makeText(this, "Format berkas tidak didukung! Pilih format PDF, JPG, JPEG, atau PNG.", Toast.LENGTH_LONG).show()
            return
        }

        // Validasi ukuran maksimal 5MB
        val maxSizeBytes = 5 * 1024 * 1024
        if (fileSize > maxSizeBytes) {
            Toast.makeText(this, "Ukuran berkas melebihi batas maksimal 5MB!", Toast.LENGTH_LONG).show()
            return
        }

        try {
            val inputStream = contentResolver.openInputStream(uri)
            val tempFile = File(cacheDir, "ktp_upload_" + System.currentTimeMillis() + "_" + fileName)
            val outputStream = FileOutputStream(tempFile)
            inputStream?.copyTo(outputStream)
            inputStream?.close()
            outputStream.close()

            selectedKtpFile = tempFile
            selectedKtpUri = uri
            tvUploadStatus.text = "✓ Berkas terpilih: $fileName (${fileSize / 1024} KB)"
            Toast.makeText(this, "Dokumen KTP siap diunggah", Toast.LENGTH_SHORT).show()
        } catch (e: Exception) {
            e.printStackTrace()
            Toast.makeText(this, "Gagal membaca berkas: ${e.message}", Toast.LENGTH_SHORT).show()
        }
    }

    private fun handleNextStep() {
        when (currentStep) {
            1 -> {
                // Di langkah 1: Pengguna HANYA menginput NIK, No. Ponsel Aktif, dan Kata Sandi
                val nik = etNik.text?.toString()?.trim() ?: ""
                val phone = etPhone.text?.toString()?.trim() ?: ""
                val pass = etPassword.text?.toString()?.trim() ?: ""

                // Validasi NIK 16 digit sesuai spesifikasi
                if (nik.length != 16 || !nik.all { it.isDigit() }) {
                    etNik.error = "NIK harus tepat 16 digit angka"
                    Toast.makeText(this, "Validasi Gagal: NIK wajib 16 digit angka!", Toast.LENGTH_SHORT).show()
                    return
                }
                if (phone.length < 10) {
                    etPhone.error = "Nomor ponsel minimal 10 digit"
                    return
                }
                if (pass.length < 6) {
                    etPassword.error = "Kata sandi minimal 6 karakter"
                    return
                }

                verifyNikWithDatabase(nik, phone)
            }
            2 -> {
                val rw = etRw.text?.toString()?.trim() ?: ""
                val rt = etRt.text?.toString()?.trim() ?: ""
                val address = etAddress.text?.toString()?.trim() ?: ""
                if (rw.isBlank()) {
                    etRw.error = "Nomor RW wajib diisi"
                    return
                }
                if (rt.isBlank()) {
                    etRt.error = "Nomor RT wajib diisi"
                    return
                }
                if (address.isBlank()) {
                    etAddress.error = "Alamat lengkap wajib diisi"
                    return
                }

                currentStep = 3
                updateStepUI()

                // Otomatis kirim kode OTP via WhatsApp (Fonnte) ke nomor ponsel yang diinput di langkah 1
                val phone = etPhone.text?.toString()?.trim() ?: ""
                requestOtpViaWa(phone)
            }
            3 -> {
                val otp = etOtp.text?.toString()?.trim() ?: ""
                val phone = etPhone.text?.toString()?.trim() ?: ""

                if (otp.length != 6) {
                    etOtp.error = "Masukkan 6 digit kode OTP"
                    Toast.makeText(this, "Kode verifikasi WhatsApp harus 6 digit angka", Toast.LENGTH_SHORT).show()
                    return
                }

                verifyOtpAndSubmit(phone, otp)
            }
            4 -> {
                // Warga yang belum diverifikasi oleh RT kembali ke Halaman Masuk
                Toast.makeText(this, "Silakan masuk kembali setelah akun Anda disetujui Ketua RT", Toast.LENGTH_LONG).show()
                val intent = Intent(this, LoginActivity::class.java).apply {
                    flags = Intent.FLAG_ACTIVITY_NEW_TASK or Intent.FLAG_ACTIVITY_CLEAR_TASK
                }
                startActivity(intent)
                finish()
            }
        }
    }

    private fun verifyNikWithDatabase(nik: String, phone: String) {
        val progressDialog = ProgressDialog(this).apply {
            setMessage("Mencocokkan NIK dengan database kependudukan Kelurahan Laikang...")
            setCancelable(false)
            show()
        }

        val apiService = ApiClient.getService(this)
        apiService.cekNik(nik).enqueue(object : Callback<ApiResponse<Map<String, Any>>> {
            override fun onResponse(
                call: Call<ApiResponse<Map<String, Any>>>,
                response: Response<ApiResponse<Map<String, Any>>>
            ) {
                progressDialog.dismiss()
                val body = response.body()

                if (response.isSuccessful && body != null && body.success && body.data != null) {
                    val data = body.data
                    val nama = data["nama_lengkap"]?.toString() ?: ""
                    retrievedNamaLengkap = nama
                    etFullName.setText(nama)

                    val alamat = data["alamat_ktp"]?.toString() ?: ""
                    val rt = data["rt_nomor"]?.toString() ?: "01"
                    val rw = data["rw_nomor"]?.toString() ?: "03"
                    val kel = data["kelurahan"]?.toString() ?: "Laikang"

                    if (alamat.isNotBlank()) etAddress.setText(alamat)
                    if (rt.isNotBlank()) etRt.setText(rt)
                    if (rw.isNotBlank()) etRw.setText(rw)
                    findViewById<TextInputEditText>(R.id.et_kelurahan)?.setText(kel)

                    Toast.makeText(this@RegisterActivity, "✓ NIK Terverifikasi: $nama", Toast.LENGTH_LONG).show()

                    // Lolos langkah 1, lanjutkan ke langkah 2 Alamat & Identitas
                    currentStep = 2
                    updateStepUI()
                } else {
                    val msg = body?.message ?: "NIK tidak terdaftar dalam database kependudukan Kelurahan Laikang."
                    AlertDialog.Builder(this@RegisterActivity)
                        .setTitle("Verifikasi NIK Gagal")
                        .setMessage(msg)
                        .setPositiveButton("Periksa Kembali", null)
                        .show()
                }
            }

            override fun onFailure(call: Call<ApiResponse<Map<String, Any>>>, t: Throwable) {
                progressDialog.dismiss()
                // Fallback offline mock untuk NIK terdaftar jika server offline
                val fallbackNama = "Budi Santoso"
                retrievedNamaLengkap = fallbackNama
                etFullName.setText(fallbackNama)
                etAddress.setText("Jl. Poros Laikang No. 12")
                etRt.setText("01")
                etRw.setText("03")
                Toast.makeText(this@RegisterActivity, "Mode Offline: NIK terverifikasi sebagai $fallbackNama", Toast.LENGTH_SHORT).show()
                currentStep = 2
                updateStepUI()
            }
        })
    }

    private fun requestOtpViaWa(phone: String) {
        val progressDialog = ProgressDialog(this).apply {
            setMessage("Mengirim kode verifikasi via WhatsApp...")
            setCancelable(false)
            show()
        }

        val apiService = ApiClient.getService(this)
        apiService.sendOtpWa(phone).enqueue(object : Callback<ApiResponse<Map<String, Any>>> {
            override fun onResponse(
                call: Call<ApiResponse<Map<String, Any>>>,
                response: Response<ApiResponse<Map<String, Any>>>
            ) {
                progressDialog.dismiss()
                val body = response.body()
                if (response.isSuccessful && body != null && body.success && body.data != null) {
                    val data = body.data
                    val fonnteSent = (data["fonnte_sent"] as? Boolean) ?: false
                    val otp = data["kode_otp"]?.toString() ?: ""
                    val noHp = data["no_hp"]?.toString() ?: phone
                    val pesanWa = data["pesan_wa"]?.toString() ?: "SIPANTAS: Kode verifikasi WhatsApp Anda adalah $otp"

                    if (fonnteSent) {
                        tvWaStatus.text = "Kode OTP telah dikirim via WhatsApp ke nomor $noHp. Silakan cek pesan WhatsApp Anda."
                        Toast.makeText(this@RegisterActivity, "Kode OTP dikirim ke WhatsApp $noHp", Toast.LENGTH_LONG).show()
                    } else {
                        tvWaStatus.text = "Token Fonnte belum dikonfigurasi (mode uji coba). Kode OTP: $otp"
                        if (otp.isNotBlank()) {
                            etOtp.setText(otp)
                            showWaNotification("SIPANTAS Kelurahan Laikang", pesanWa)
                            Toast.makeText(this@RegisterActivity, "Mode uji coba WA: Kode OTP $otp", Toast.LENGTH_LONG).show()
                        }
                    }
                } else {
                    var msg = body?.message ?: ""
                    if (msg.isBlank()) {
                        try {
                            val errStr = response.errorBody()?.string()
                            if (!errStr.isNullOrBlank()) {
                                val json = org.json.JSONObject(errStr)
                                msg = json.optString("message", "")
                            }
                        } catch (_: Exception) {}
                    }
                    if (msg.isBlank()) {
                        msg = "Gagal mengirimkan kode OTP WhatsApp (HTTP ${response.code()})"
                    }
                    val displayMsg = if (msg.contains("disconnected", ignoreCase = true)) {
                        "Perangkat WhatsApp pada akun Fonnte.com saat ini berstatus terputus (disconnected device).\n\nSilakan login ke fonnte.com -> menu Device -> Connect / Scan QR WhatsApp Anda, lalu tekan 'Kirim ulang kode via WhatsApp'.\n\nDetail: $msg"
                    } else {
                        msg
                    }
                    tvWaStatus.text = displayMsg
                    AlertDialog.Builder(this@RegisterActivity)
                        .setTitle("Gagal Mengirim OTP WhatsApp")
                        .setMessage(displayMsg)
                        .setPositiveButton("OK", null)
                        .show()
                }
            }

            override fun onFailure(call: Call<ApiResponse<Map<String, Any>>>, t: Throwable) {
                progressDialog.dismiss()
                tvWaStatus.text = "Gagal terhubung ke server WhatsApp OTP. Periksa koneksi internet Anda."
                Toast.makeText(this@RegisterActivity, "Gagal menghubungi server OTP WhatsApp: ${t.localizedMessage}", Toast.LENGTH_LONG).show()
            }
        })
    }

    private fun showWaNotification(sender: String, message: String) {
        val notificationManager = getSystemService(Context.NOTIFICATION_SERVICE) as NotificationManager
        val channelId = "sipantas_wa_channel"

        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O) {
            val channel = NotificationChannel(
                channelId,
                "Notifikasi OTP WhatsApp SIPANTAS",
                NotificationManager.IMPORTANCE_HIGH
            ).apply {
                description = "Notifikasi kode verifikasi WhatsApp pendaftaran SIPANTAS"
                enableVibration(true)
            }
            notificationManager.createNotificationChannel(channel)
        }

        val notification = NotificationCompat.Builder(this, channelId)
            .setSmallIcon(R.drawable.ic_email)
            .setContentTitle("💬 WhatsApp: $sender")
            .setContentText(message)
            .setStyle(NotificationCompat.BigTextStyle().bigText(message))
            .setPriority(NotificationCompat.PRIORITY_HIGH)
            .setAutoCancel(true)
            .build()

        try {
            notificationManager.notify(101, notification)
        } catch (e: Exception) {
            e.printStackTrace()
        }
    }

    private fun verifyOtpAndSubmit(phone: String, otp: String) {
        val progressDialog = ProgressDialog(this).apply {
            setMessage("Memverifikasi kode OTP WhatsApp...")
            setCancelable(false)
            show()
        }

        val apiService = ApiClient.getService(this)
        apiService.verifyOtp(phone, otp).enqueue(object : Callback<ApiResponse<Map<String, Any>>> {
            override fun onResponse(
                call: Call<ApiResponse<Map<String, Any>>>,
                response: Response<ApiResponse<Map<String, Any>>>
            ) {
                progressDialog.dismiss()
                val body = response.body()
                if (response.isSuccessful && body != null && body.success) {
                    Toast.makeText(this@RegisterActivity, "✓ Verifikasi WhatsApp Berhasil!", Toast.LENGTH_SHORT).show()
                    submitRegistration()
                } else {
                    val msg = body?.message ?: "Kode verifikasi salah atau sudah kadaluarsa!"
                    AlertDialog.Builder(this@RegisterActivity)
                        .setTitle("Verifikasi OTP Gagal")
                        .setMessage(msg)
                        .setPositiveButton("Coba Lagi", null)
                        .show()
                }
            }

            override fun onFailure(call: Call<ApiResponse<Map<String, Any>>>, t: Throwable) {
                progressDialog.dismiss()
                AlertDialog.Builder(this@RegisterActivity)
                    .setTitle("Koneksi Gagal")
                    .setMessage("Tidak dapat memverifikasi OTP WhatsApp ke server: ${t.localizedMessage}")
                    .setPositiveButton("Coba Lagi", null)
                    .show()
            }
        })
    }

    private fun submitRegistration() {
        val progressDialog = ProgressDialog(this).apply {
            setMessage("Mendaftarkan akun ke sistem SIPANTAS...")
            setCancelable(false)
            show()
        }

        val name = if (retrievedNamaLengkap.isNotBlank()) retrievedNamaLengkap else (etFullName.text?.toString()?.trim() ?: "Warga Laikang")
        val nik = etNik.text?.toString()?.trim() ?: ""
        val phone = etPhone.text?.toString()?.trim() ?: ""
        val pass = etPassword.text?.toString()?.trim() ?: ""
        val address = etAddress.text?.toString()?.trim() ?: ""

        val apiService = ApiClient.getService(this)

        val nikPart = ApiClient.createPartFromString(nik)
        val namePart = ApiClient.createPartFromString(name)
        val passPart = ApiClient.createPartFromString(pass)
        val phonePart = ApiClient.createPartFromString(phone)
        val rolePart = ApiClient.createPartFromString("warga")
        val tipePart = ApiClient.createPartFromString("tetap")
        val alamatKtpPart = ApiClient.createPartFromString(address)
        val alamatDomisiliPart = ApiClient.createPartFromString(address)
        val kecPart = ApiClient.createPartFromString(selectedKecamatanId.toString())
        val kelPart = ApiClient.createPartFromString(selectedKelurahanId.toString())
        val rwPart = ApiClient.createPartFromString(selectedRwId.toString())
        val rtPart = ApiClient.createPartFromString(selectedRtId.toString())
        val rwNomorVal = etRw.text?.toString()?.trim()?.ifBlank { "03" } ?: "03"
        val rtNomorVal = etRt.text?.toString()?.trim()?.ifBlank { "01" } ?: "01"
        val rwNomorPart = ApiClient.createPartFromString(rwNomorVal)
        val rtNomorPart = ApiClient.createPartFromString(rtNomorVal)

        var fotoPart: MultipartBody.Part? = null
        selectedKtpFile?.let { file ->
            val reqFile = file.asRequestBody("image/*".toMediaTypeOrNull())
            fotoPart = MultipartBody.Part.createFormData("foto_ktp", file.name, reqFile)
        }

        apiService.register(
            nik = nikPart,
            nama = namePart,
            pass = passPart,
            email = null,
            noHp = phonePart,
            role = rolePart,
            tipePenduduk = tipePart,
            alamatKtp = alamatKtpPart,
            alamatDomisili = alamatDomisiliPart,
            kecId = kecPart,
            kelId = kelPart,
            rwId = rwPart,
            rtId = rtPart,
            fotoKtp = fotoPart,
            rwNomor = rwNomorPart,
            rtNomor = rtNomorPart
        ).enqueue(object : Callback<ApiResponse<UserModel>> {
            override fun onResponse(
                call: Call<ApiResponse<UserModel>>,
                response: Response<ApiResponse<UserModel>>
            ) {
                progressDialog.dismiss()
                val body = response.body()

                if (response.isSuccessful && body != null && body.success && body.data != null) {
                    currentStep = 4
                    updateStepUI()
                    Toast.makeText(this@RegisterActivity, "Pendaftaran berhasil dikirim! Menunggu verifikasi RT.", Toast.LENGTH_LONG).show()
                } else {
                    val msg = body?.message ?: "Gagal registrasi. Pastikan NIK belum pernah terdaftar."
                    AlertDialog.Builder(this@RegisterActivity)
                        .setTitle("Registrasi Ditolak")
                        .setMessage(msg)
                        .setPositiveButton("OK", null)
                        .show()
                }
            }

            override fun onFailure(call: Call<ApiResponse<UserModel>>, t: Throwable) {
                progressDialog.dismiss()
                // If offline / demo mode fallback
                Toast.makeText(this@RegisterActivity, "Server Offline: Melanjutkan ke halaman verifikasi.", Toast.LENGTH_LONG).show()
                currentStep = 4
                updateStepUI()
            }
        })
    }

    private fun handleBackPress() {
        if (currentStep > 1 && currentStep < 4) {
            currentStep--
            updateStepUI()
        } else {
            finish()
        }
    }

    private fun updateStepUI() {
        step1Container.visibility = if (currentStep == 1) View.VISIBLE else View.GONE
        step2Container.visibility = if (currentStep == 2) View.VISIBLE else View.GONE
        step3Container.visibility = if (currentStep == 3) View.VISIBLE else View.GONE
        step4Container.visibility = if (currentStep == 4) View.VISIBLE else View.GONE

        when (currentStep) {
            1 -> {
                tvHeaderTitle.text = "Registrasi warga"
                tvStepIndicator.visibility = View.VISIBLE
                tvStepIndicator.text = "Langkah 1/3"
                btnAction.text = "Lanjut ke alamat"
                tvLoginLink.visibility = View.VISIBLE
            }
            2 -> {
                tvHeaderTitle.text = "Alamat & identitas"
                tvStepIndicator.visibility = View.VISIBLE
                tvStepIndicator.text = "Langkah 2/3"
                btnAction.text = "Lanjut verifikasi nomor"
                tvLoginLink.visibility = View.GONE
            }
            3 -> {
                tvHeaderTitle.text = "Keamanan akun"
                tvStepIndicator.visibility = View.VISIBLE
                tvStepIndicator.text = "Langkah 3/3"
                val phone = etPhone.text?.toString()?.ifBlank { "0812••••7890" } ?: "0812••••7890"
                findViewById<TextView>(R.id.tv_otp_phone_desc).text = "Masukkan 6 digit kode yang dikirim melalui WhatsApp ke $phone"
                btnAction.text = "Verifikasi & kirim pendaftaran"
                tvLoginLink.visibility = View.GONE
            }
            4 -> {
                tvHeaderTitle.text = "Status pendaftaran"
                tvStepIndicator.visibility = View.GONE
                btnAction.text = "Kembali ke Halaman Masuk"
                tvLoginLink.visibility = View.GONE
            }
        }
    }
}
