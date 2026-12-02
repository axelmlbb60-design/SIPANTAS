package com.example.sipantas

import android.app.ProgressDialog
import android.os.Bundle
import android.widget.ImageView
import android.widget.Toast
import androidx.activity.enableEdgeToEdge
import androidx.appcompat.app.AlertDialog
import androidx.appcompat.app.AppCompatActivity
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

class PasswordActivity : AppCompatActivity() {

    private lateinit var sessionManager: SessionManager

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        enableEdgeToEdge()
        setContentView(R.layout.activity_password)

        sessionManager = SessionManager(this)

        ViewCompat.setOnApplyWindowInsetsListener(findViewById(R.id.password_root)) { v, insets ->
            val systemBars = insets.getInsets(WindowInsetsCompat.Type.systemBars())
            v.setPadding(systemBars.left, systemBars.top, systemBars.right, systemBars.bottom)
            insets
        }

        findViewById<ImageView>(R.id.btn_back).setOnClickListener {
            finish()
        }

        val etCurrentPass = findViewById<TextInputEditText>(R.id.et_current_password)
        val etNewPass = findViewById<TextInputEditText>(R.id.et_new_password)
        val etConfirmPass = findViewById<TextInputEditText>(R.id.et_confirm_password)
        val btnSave = findViewById<MaterialButton>(R.id.btn_save_password)

        btnSave.setOnClickListener {
            val currentPass = etCurrentPass.text?.toString()?.trim() ?: ""
            val newPass = etNewPass.text?.toString()?.trim() ?: ""
            val confirmPass = etConfirmPass.text?.toString()?.trim() ?: ""

            if (currentPass.isEmpty()) {
                etCurrentPass.error = "Kata sandi saat ini wajib diisi"
                etCurrentPass.requestFocus()
                return@setOnClickListener
            }

            if (newPass.length < 6) {
                etNewPass.error = "Kata sandi baru minimal 6 karakter"
                etNewPass.requestFocus()
                return@setOnClickListener
            }

            if (newPass != confirmPass) {
                etConfirmPass.error = "Konfirmasi kata sandi tidak cocok"
                etConfirmPass.requestFocus()
                return@setOnClickListener
            }

            changePassword(currentPass, newPass)
        }
    }

    private fun changePassword(currentPass: String, newPass: String) {
        val progress = ProgressDialog(this).apply {
            setMessage("Memperbarui kata sandi dengan keamanan Bcrypt...")
            setCancelable(false)
            show()
        }

        val apiService = ApiClient.getService(this)
        val userId = sessionManager.getUserId()

        apiService.changePassword(
            action = "change",
            userId = userId,
            current = currentPass,
            newPass = newPass
        ).enqueue(object : Callback<ApiResponse<Void>> {
            override fun onResponse(call: Call<ApiResponse<Void>>, response: Response<ApiResponse<Void>>) {
                progress.dismiss()
                val body = response.body()
                if (response.isSuccessful && body != null && body.success) {
                    AlertDialog.Builder(this@PasswordActivity)
                        .setTitle("✅ Kata Sandi Berhasil Diperbarui")
                        .setMessage("Kata sandi akun Anda telah berhasil diubah dan diamankan menggunakan enkripsi Bcrypt.")
                        .setPositiveButton("Selesai") { _, _ -> finish() }
                        .setCancelable(false)
                        .show()
                } else {
                    val msg = body?.message ?: "Gagal memperbarui kata sandi. Periksa kata sandi saat ini."
                    AlertDialog.Builder(this@PasswordActivity)
                        .setTitle("Gagal Mengubah Kata Sandi")
                        .setMessage(msg)
                        .setPositiveButton("Coba Lagi", null)
                        .show()
                }
            }

            override fun onFailure(call: Call<ApiResponse<Void>>, t: Throwable) {
                progress.dismiss()
                Toast.makeText(this@PasswordActivity, "Koneksi terputus: ${t.localizedMessage}", Toast.LENGTH_SHORT).show()
            }
        })
    }
}