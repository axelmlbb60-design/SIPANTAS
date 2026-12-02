package com.example.sipantas

import com.example.sipantas.ui.KeyboardInsetsHelper
import android.app.ProgressDialog
import android.content.Intent
import android.os.Bundle
import android.widget.EditText
import android.widget.ImageView
import android.widget.TextView
import android.widget.Toast
import androidx.activity.addCallback
import androidx.activity.enableEdgeToEdge
import androidx.appcompat.app.AlertDialog
import androidx.appcompat.app.AppCompatActivity
import androidx.core.view.ViewCompat
import androidx.core.view.WindowInsetsCompat
import com.example.sipantas.data.ApiResponse
import com.example.sipantas.data.SessionManager
import com.example.sipantas.data.UserModel
import com.example.sipantas.network.ApiClient
import com.google.android.material.button.MaterialButton
import com.google.android.material.textfield.TextInputEditText
import retrofit2.Call
import retrofit2.Callback
import retrofit2.Response

class LoginActivity : AppCompatActivity() {

    private var currentRole: String = "Warga"
    private lateinit var sessionManager: SessionManager

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        enableEdgeToEdge()
        setContentView(R.layout.activity_login)

        sessionManager = SessionManager(this)

        KeyboardInsetsHelper.apply(findViewById(R.id.login_root))

        currentRole = intent.getStringExtra("EXTRA_SELECTED_ROLE") ?: "Warga"
        val tvRoleChip = findViewById<TextView>(R.id.tv_role_chip)
        tvRoleChip.text = "Masuk sebagai $currentRole  ·  Ganti peran"

        val tvIdentifierLabel = findViewById<TextView>(R.id.tv_identifier_label)
        val etIdentifier = findViewById<TextInputEditText>(R.id.et_identifier)
        val tvRegisterLink = findViewById<TextView>(R.id.tv_register_link)

        // Penyesuaian label, hint, inputType, dan link pendaftaran berdasarkan peran
        val roleNormalized = currentRole.lowercase()
        val isUsernameOnly = roleNormalized.contains("admin") || roleNormalized.contains("kelurahan")
        val isRtRw = roleNormalized.contains("rt") || roleNormalized.contains("rw")

        if (isUsernameOnly) {
            tvIdentifierLabel.text = "Username"
            etIdentifier.hint = if (roleNormalized.contains("admin")) "Masukkan username admin" else "Masukkan username petugas kelurahan"
            etIdentifier.inputType = android.text.InputType.TYPE_CLASS_TEXT
            tvRegisterLink.visibility = android.view.View.GONE
        } else if (isRtRw) {
            tvIdentifierLabel.text = "Username / NIK"
            etIdentifier.hint = "Masukkan username atau NIK"
            etIdentifier.inputType = android.text.InputType.TYPE_CLASS_TEXT
            tvRegisterLink.visibility = android.view.View.GONE
        } else {
            tvIdentifierLabel.text = "Nomor NIK"
            etIdentifier.hint = "Masukkan 16 digit NIK"
            etIdentifier.inputType = android.text.InputType.TYPE_CLASS_NUMBER
            tvRegisterLink.visibility = android.view.View.VISIBLE
        }

        tvRoleChip.setOnClickListener {
            val intent = Intent(this, RoleSelectionActivity::class.java)
            startActivity(intent)
            finish()
        }

        val navigateBack = {
            if (isTaskRoot) {
                val intent = Intent(this, WelcomeActivity::class.java)
                startActivity(intent)
                finish()
            } else {
                finish()
            }
        }

        findViewById<ImageView>(R.id.btn_back).setOnClickListener {
            navigateBack()
        }

        onBackPressedDispatcher.addCallback(this) {
            navigateBack()
        }

        tvRegisterLink.setOnClickListener {
            val intent = Intent(this, RegisterActivity::class.java)
            startActivity(intent)
        }

        findViewById<TextView>(R.id.tv_forgot_password).setOnClickListener {
            val intent = Intent(this, ForgotPasswordActivity::class.java)
            startActivity(intent)
        }
        findViewById<TextView>(R.id.tv_forgot_password).setOnLongClickListener {
            startActivity(Intent(this, ServerSettingsActivity::class.java))
            true
        }

        findViewById<MaterialButton>(R.id.btn_server_settings_login).setOnClickListener {
            startActivity(Intent(this, ServerSettingsActivity::class.java))
        }

        val etPassword = findViewById<TextInputEditText>(R.id.et_password)

        // Form login kosong secara default
        etIdentifier.setText("")
        etPassword.setText("")

        findViewById<MaterialButton>(R.id.btn_login).setOnClickListener {
            val identifier = etIdentifier.text?.toString()?.trim() ?: ""
            val password = etPassword.text?.toString()?.trim() ?: ""

            if (identifier.isBlank()) {
                etIdentifier.error = when {
                    isUsernameOnly -> "Username wajib diisi"
                    isRtRw -> "Username atau NIK wajib diisi"
                    else -> "Nomor NIK wajib diisi"
                }
                return@setOnClickListener
            }
            if (password.isBlank()) {
                etPassword.error = "Kata sandi wajib diisi"
                return@setOnClickListener
            }

            performLogin(identifier, password)
        }
    }

    private fun performLogin(nik: String, pass: String) {
        val progressDialog = ProgressDialog(this).apply {
            setMessage("Menghubungkan ke server SIPANTAS...")
            setCancelable(false)
            show()
        }

        val apiService = ApiClient.getService(this)
        apiService.login(nik, pass).enqueue(object : Callback<ApiResponse<UserModel>> {
            override fun onResponse(
                call: Call<ApiResponse<UserModel>>,
                response: Response<ApiResponse<UserModel>>
            ) {
                progressDialog.dismiss()
                val body = response.body()

                if (response.isSuccessful && body != null && body.success && body.data != null) {
                    val user = body.data

                    // Validasi: Warga yang berstatus 'menunggu_verifikasi' belum bisa masuk ke aplikasi
                    if (user.role.equals("warga", ignoreCase = true) && user.statusAkun.equals("menunggu_verifikasi", ignoreCase = true)) {
                        showErrorDialog(
                            "Akun Menunggu Verifikasi RT",
                            "Akun Anda belum dapat masuk ke aplikasi SIPANTAS karena masih dalam proses verifikasi oleh Ketua RT setempat. Silakan tunggu hingga Ketua RT menyetujui akun Anda."
                        )
                        return
                    }

                    if (user.role.equals("warga", ignoreCase = true) && user.statusAkun.equals("ditolak", ignoreCase = true)) {
                        showErrorDialog(
                            "Pendaftaran Akun Ditolak",
                            "Pendaftaran akun Anda ditolak oleh Ketua RT setempat. Harap hubungi pengurus RT/RW untuk konfirmasi dokumen."
                        )
                        return
                    }

                    sessionManager.saveUserSession(user)
                    com.example.sipantas.notification.NotificationHelper.createNotificationChannel(this@LoginActivity)
                    com.example.sipantas.notification.NotificationSyncService.start(this@LoginActivity)
                    com.example.sipantas.notification.NotificationSyncReceiver.scheduleWatchdog(this@LoginActivity)

                    Toast.makeText(this@LoginActivity, "Selamat datang, ${user.namaLengkap}!", Toast.LENGTH_SHORT).show()

                    val intent = Intent(this@LoginActivity, MainActivity::class.java).apply {
                        putExtra("EXTRA_USER_NAME", user.namaLengkap)
                        putExtra("EXTRA_ROLE", user.role.replaceFirstChar { it.uppercase() })
                        flags = Intent.FLAG_ACTIVITY_NEW_TASK or Intent.FLAG_ACTIVITY_CLEAR_TASK
                    }
                    startActivity(intent)
                    finish()
                } else {
                    val errMsg = body?.message ?: "Gagal masuk. Periksa kembali NIK dan password Anda."
                    showErrorDialog("Gagal Masuk", errMsg)
                }
            }

            override fun onFailure(call: Call<ApiResponse<UserModel>>, t: Throwable) {
                progressDialog.dismiss()
                showOfflineOptionsDialog(t.localizedMessage ?: "Tidak dapat menghubungi server.")
            }
        })
    }

    private fun showErrorDialog(title: String, message: String) {
        AlertDialog.Builder(this)
            .setTitle(title)
            .setMessage(message)
            .setPositiveButton("OK", null)
            .show()
    }

    private fun showOfflineOptionsDialog(errorDetail: String) {
        AlertDialog.Builder(this)
            .setTitle("Koneksi Server Terputus")
            .setMessage("Aplikasi tidak dapat terhubung ke REST API di:\n${sessionManager.getBaseUrl()}\n\nDetail: $errorDetail\n\nJika HP dan laptop berada di jaringan berbeda, jalankan start_public_tunnel.bat di laptop lalu masukkan URL HTTPS Tunnel di Pengaturan Server.")
            .setPositiveButton("Atur URL Server") { _, _ ->
                startActivity(Intent(this, ServerSettingsActivity::class.java))
            }
            .setNegativeButton("Tutup", null)
            .show()
    }

    private fun showServerIpDialog() {
        val input = EditText(this).apply {
            setText(sessionManager.getBaseUrl())
            setSelection(text.length)
        }

        AlertDialog.Builder(this)
            .setTitle("Pengaturan REST API Server")
            .setMessage("Pilih atau ketik Base URL server SIPANTAS:\n• HP Fisik (Wi-Fi): http://192.168.1.6/api_sipantas/\n• Emulator Android Studio: http://10.0.2.2/api_sipantas/")
            .setView(input)
            .setPositiveButton("Simpan") { _, _ ->
                val newUrl = input.text.toString().trim()
                if (newUrl.isNotBlank()) {
                    sessionManager.setBaseUrl(newUrl)
                    Toast.makeText(this, "Base URL tersimpan: ${sessionManager.getBaseUrl()}", Toast.LENGTH_SHORT).show()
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
