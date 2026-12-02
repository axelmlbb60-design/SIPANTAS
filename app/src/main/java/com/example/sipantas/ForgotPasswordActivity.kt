package com.example.sipantas

import com.example.sipantas.ui.KeyboardInsetsHelper
import android.app.ProgressDialog
import android.content.Intent
import android.net.Uri
import android.os.Bundle
import android.widget.EditText
import android.widget.ImageView
import android.widget.TextView
import android.widget.Toast
import androidx.activity.enableEdgeToEdge
import androidx.appcompat.app.AlertDialog
import androidx.appcompat.app.AppCompatActivity
import com.example.sipantas.data.ApiResponse
import com.example.sipantas.network.ApiClient
import com.google.android.material.button.MaterialButton
import retrofit2.Call
import retrofit2.Callback
import retrofit2.Response

class ForgotPasswordActivity : AppCompatActivity() {

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        enableEdgeToEdge()
        setContentView(R.layout.activity_forgot_password)

        KeyboardInsetsHelper.apply(findViewById(R.id.forgot_root))

        findViewById<ImageView>(R.id.btn_back).setOnClickListener {
            finish()
        }

        findViewById<TextView>(R.id.btn_back_to_login).setOnClickListener {
            finish()
        }

        val etIdentifier = findViewById<EditText>(R.id.et_identifier)
        val btnSendRecovery = findViewById<MaterialButton>(R.id.btn_send_recovery)

        btnSendRecovery.setOnClickListener {
            val nik = etIdentifier.text.toString().trim()
            if (nik.isEmpty()) {
                Toast.makeText(this, "Harap masukkan nomor NIK Anda!", Toast.LENGTH_SHORT).show()
                return@setOnClickListener
            }
            if (nik.length != 16 || !nik.all { it.isDigit() }) {
                Toast.makeText(this, "Nomor NIK harus terdiri dari 16 digit angka!", Toast.LENGTH_SHORT).show()
                return@setOnClickListener
            }

            val progress = ProgressDialog(this).apply {
                setMessage("Mengirim link ubah kata sandi ke WhatsApp...")
                setCancelable(false)
                show()
            }

            val apiService = ApiClient.getService(this)
            apiService.forgotPassword(nik).enqueue(object : Callback<ApiResponse<Map<String, Any>>> {
                override fun onResponse(
                    call: Call<ApiResponse<Map<String, Any>>>,
                    response: Response<ApiResponse<Map<String, Any>>>
                ) {
                    progress.dismiss()
                    val body = response.body()
                    if (response.isSuccessful && body != null && body.success) {
                        val data = body.data
                        val fonnteSent = (data?.get("fonnte_sent") as? Boolean) ?: false
                        val maskedPhone = data?.get("masked_phone")?.toString() ?: ""
                        val resetLink = data?.get("reset_link")?.toString() ?: ""

                        val dialogBuilder = AlertDialog.Builder(this@ForgotPasswordActivity)
                        if (fonnteSent) {
                            dialogBuilder
                                .setTitle("✅ Link Terkirim ke WhatsApp")
                                .setMessage(
                                    "Link untuk mengubah kata sandi telah dikirim otomatis via WhatsApp ke nomor $maskedPhone yang terhubung dengan NIK Anda.\n\n" +
                                    "Silakan buka pesan WhatsApp Anda dan klik link tersebut (berlaku 15 menit)."
                                )
                                .setPositiveButton("Kembali ke Login") { _, _ ->
                                    finish()
                                }
                        } else {
                            dialogBuilder
                                .setTitle("Token Fonnte Belum Terisi")
                                .setMessage(body.message)
                                .setPositiveButton("Tutup", null)
                            if (resetLink.isNotBlank()) {
                                dialogBuilder.setNeutralButton("Buka Link Reset") { _, _ ->
                                    try {
                                        startActivity(Intent(Intent.ACTION_VIEW, Uri.parse(resetLink)))
                                    } catch (_: Exception) {
                                    }
                                }
                            }
                        }
                        dialogBuilder.setCancelable(false).show()
                    } else {
                        var errMsg = body?.message ?: ""
                        if (errMsg.isBlank()) {
                            try {
                                val errStr = response.errorBody()?.string()
                                if (!errStr.isNullOrBlank()) {
                                    errMsg = org.json.JSONObject(errStr).optString("message", "")
                                }
                            } catch (_: Exception) {
                            }
                        }
                        if (errMsg.isBlank()) {
                            errMsg = "Gagal memproses pemulihan kata sandi (HTTP ${response.code()})."
                        }
                        val displayMsg = if (errMsg.contains("disconnected", ignoreCase = true)) {
                            "Perangkat WhatsApp pada akun Fonnte.com sedang terputus (disconnected).\n\nSilakan hubungkan kembali perangkat di fonnte.com -> Device -> Connect, lalu coba lagi.\n\nDetail: $errMsg"
                        } else {
                            errMsg
                        }
                        AlertDialog.Builder(this@ForgotPasswordActivity)
                            .setTitle("Pemulihan Gagal")
                            .setMessage(displayMsg)
                            .setPositiveButton("Coba Lagi", null)
                            .show()
                    }
                }

                override fun onFailure(call: Call<ApiResponse<Map<String, Any>>>, t: Throwable) {
                    progress.dismiss()
                    AlertDialog.Builder(this@ForgotPasswordActivity)
                        .setTitle("Koneksi Server Terputus")
                        .setMessage("Tidak dapat menghubungi server SIPANTAS.\n\nDetail: ${t.localizedMessage}")
                        .setPositiveButton("Tutup", null)
                        .show()
                }
            })
        }
    }
}
