package com.example.sipantas

import com.example.sipantas.ui.KeyboardInsetsHelper
import android.app.ProgressDialog
import android.os.Bundle
import android.widget.ImageView
import android.widget.TextView
import android.widget.Toast
import androidx.activity.enableEdgeToEdge
import androidx.appcompat.app.AlertDialog
import androidx.appcompat.app.AppCompatActivity
import androidx.core.content.ContextCompat
import androidx.core.view.ViewCompat
import androidx.core.view.WindowInsetsCompat
import com.example.sipantas.data.ApiResponse
import com.example.sipantas.data.SessionManager
import com.example.sipantas.network.ApiClient
import com.google.android.material.button.MaterialButton
import com.google.android.material.textfield.TextInputEditText
import retrofit2.Call
import retrofit2.Callback
import retrofit2.Response
import java.net.HttpURLConnection
import java.net.URL

class SettingsActivity : AppCompatActivity() {

    private lateinit var sessionManager: SessionManager

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        enableEdgeToEdge()
        setContentView(R.layout.activity_settings)

        sessionManager = SessionManager(this)

        KeyboardInsetsHelper.apply(findViewById(R.id.settings_root))

        findViewById<ImageView>(R.id.btn_back).setOnClickListener {
            finish()
        }

        setupServerSettings()
        setupPasswordChange()
    }

    private fun setupServerSettings() {
        val etServerUrl = findViewById<TextInputEditText>(R.id.et_server_url)
        val tvStatus = findViewById<TextView>(R.id.tv_server_status)
        val btnTest = findViewById<MaterialButton>(R.id.btn_test_connection)
        val btnSave = findViewById<MaterialButton>(R.id.btn_save_server)

        etServerUrl.setText(sessionManager.getBaseUrl())

        btnTest.setOnClickListener {
            val urlStr = etServerUrl.text.toString().trim()
            if (urlStr.isBlank()) {
                Toast.makeText(this, "URL server tidak boleh kosong!", Toast.LENGTH_SHORT).show()
                return@setOnClickListener
            }

            tvStatus.text = "Menguji koneksi ke server..."
            tvStatus.setTextColor(ContextCompat.getColor(this, R.color.text_secondary))

            Thread {
                var success = false
                var message = ""
                try {
                    val pingUrl = if (urlStr.endsWith("/")) "${urlStr}ping.php" else "$urlStr/ping.php"
                    val connection = URL(pingUrl).openConnection() as HttpURLConnection
                    connection.setRequestProperty("ngrok-skip-browser-warning", "true")
                    connection.setRequestProperty("Bypass-Tunnel-Reminder", "true")
                    connection.setRequestProperty("Accept", "application/json")
                    connection.connectTimeout = 10000
                    connection.readTimeout = 10000
                    connection.requestMethod = "GET"
                    val code = connection.responseCode
                    success = (code in 200..399)
                    message = "Respon HTTP $code"
                } catch (e: Exception) {
                    message = e.localizedMessage ?: "Gagal terhubung"
                }

                runOnUiThread {
                    if (success) {
                        tvStatus.text = "✅ Server Terhubung ($message)"
                        tvStatus.setTextColor(ContextCompat.getColor(this@SettingsActivity, R.color.status_success))
                    } else {
                        tvStatus.text = "❌ Gagal Terhubung: $message"
                        tvStatus.setTextColor(ContextCompat.getColor(this@SettingsActivity, R.color.status_danger))
                    }
                }
            }.start()
        }

        btnSave.setOnClickListener {
            val newUrl = etServerUrl.text.toString().trim()
            if (newUrl.isBlank()) {
                Toast.makeText(this, "URL tidak boleh kosong!", Toast.LENGTH_SHORT).show()
                return@setOnClickListener
            }
            ApiClient.setBaseUrl(this, newUrl)
            Toast.makeText(this, "URL Server REST API berhasil disimpan!", Toast.LENGTH_SHORT).show()
        }
    }

    private fun setupPasswordChange() {
        val etOld = findViewById<TextInputEditText>(R.id.et_old_password)
        val etNew = findViewById<TextInputEditText>(R.id.et_new_password)
        val etConfirm = findViewById<TextInputEditText>(R.id.et_confirm_password)
        val btnSave = findViewById<MaterialButton>(R.id.btn_save_password)

        btnSave.setOnClickListener {
            val oldPass = etOld.text.toString().trim()
            val newPass = etNew.text.toString().trim()
            val confirmPass = etConfirm.text.toString().trim()

            if (oldPass.isBlank() || newPass.isBlank() || confirmPass.isBlank()) {
                Toast.makeText(this, "Semua bidang kata sandi wajib diisi!", Toast.LENGTH_SHORT).show()
                return@setOnClickListener
            }

            if (newPass != confirmPass) {
                Toast.makeText(this, "Konfirmasi kata sandi baru tidak cocok!", Toast.LENGTH_SHORT).show()
                return@setOnClickListener
            }

            if (newPass.length < 4) {
                Toast.makeText(this, "Kata sandi baru minimal 4 karakter!", Toast.LENGTH_SHORT).show()
                return@setOnClickListener
            }

            val progress = ProgressDialog(this).apply {
                setMessage("Mengubah kata sandi secara aman (Bcrypt Hash)...")
                setCancelable(false)
                show()
            }

            val api = ApiClient.getService(this)
            api.changePassword(
                action = "change",
                userId = sessionManager.getUserId(),
                current = oldPass,
                newPass = newPass
            ).enqueue(object : Callback<ApiResponse<Void>> {
                override fun onResponse(call: Call<ApiResponse<Void>>, response: Response<ApiResponse<Void>>) {
                    progress.dismiss()
                    val body = response.body()
                    if (response.isSuccessful && body != null && body.success) {
                        etOld.text?.clear()
                        etNew.text?.clear()
                        etConfirm.text?.clear()
                        AlertDialog.Builder(this@SettingsActivity)
                            .setTitle("✅ Kata Sandi Diperbarui")
                            .setMessage("Kata sandi baru Anda telah berhasil disimpan dan diamankan.")
                            .setPositiveButton("OK", null)
                            .show()
                    } else {
                        Toast.makeText(this@SettingsActivity, body?.message ?: "Gagal memperbarui kata sandi", Toast.LENGTH_LONG).show()
                    }
                }

                override fun onFailure(call: Call<ApiResponse<Void>>, t: Throwable) {
                    progress.dismiss()
                    Toast.makeText(this@SettingsActivity, "Gagal menghubungi server", Toast.LENGTH_SHORT).show()
                }
            })
        }
    }
}
