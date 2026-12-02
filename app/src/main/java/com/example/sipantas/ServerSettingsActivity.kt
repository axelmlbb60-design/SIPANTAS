package com.example.sipantas

import android.app.ProgressDialog
import android.os.Bundle
import android.widget.ImageView
import android.widget.TextView
import android.widget.Toast
import androidx.activity.enableEdgeToEdge
import androidx.appcompat.app.AppCompatActivity
import androidx.core.content.ContextCompat
import androidx.core.view.ViewCompat
import androidx.core.view.WindowInsetsCompat
import com.example.sipantas.network.ApiClient
import com.google.android.material.button.MaterialButton
import com.google.android.material.textfield.TextInputEditText
import okhttp3.Call
import okhttp3.Callback
import okhttp3.OkHttpClient
import okhttp3.Request
import okhttp3.Response
import java.io.IOException
import java.util.concurrent.TimeUnit

class ServerSettingsActivity : AppCompatActivity() {

    private lateinit var etBaseUrl: TextInputEditText
    private lateinit var tvStatus: TextView

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        enableEdgeToEdge()
        setContentView(R.layout.activity_server_settings)

        ViewCompat.setOnApplyWindowInsetsListener(findViewById(R.id.server_settings_root)) { v, insets ->
            val systemBars = insets.getInsets(WindowInsetsCompat.Type.systemBars())
            v.setPadding(systemBars.left, systemBars.top, systemBars.right, systemBars.bottom)
            insets
        }

        findViewById<ImageView>(R.id.btn_back).setOnClickListener {
            finish()
        }

        etBaseUrl = findViewById(R.id.et_base_url)
        tvStatus = findViewById(R.id.tv_connection_status)

        val currentUrl = ApiClient.getBaseUrl(this)
        etBaseUrl.setText(currentUrl)

        findViewById<MaterialButton>(R.id.btn_test_connection).setOnClickListener {
            testServerConnection()
        }

        findViewById<MaterialButton>(R.id.btn_reset_default_url).setOnClickListener {
            etBaseUrl.setText("http://10.0.2.2/api_sipantas/")
        }

        findViewById<MaterialButton>(R.id.btn_save_server).setOnClickListener {
            var url = etBaseUrl.text?.toString()?.trim() ?: ""
            if (url.isBlank()) {
                etBaseUrl.error = "Alamat server tidak boleh kosong"
                return@setOnClickListener
            }
            if (!url.endsWith("/")) {
                url += "/"
            }
            ApiClient.setBaseUrl(this, url)
            Toast.makeText(this, "Alamat server berhasil disimpan: $url", Toast.LENGTH_LONG).show()
            finish()
        }
    }

    private fun testServerConnection() {
        var url = etBaseUrl.text?.toString()?.trim() ?: ""
        if (url.isBlank()) {
            Toast.makeText(this, "Masukkan alamat server terlebih dahulu", Toast.LENGTH_SHORT).show()
            return
        }
        if (!url.endsWith("/")) url += "/"

        val testUrl = url + "dashboard_stats.php"
        tvStatus.text = "Menguji koneksi ke $testUrl..."
        tvStatus.setTextColor(ContextCompat.getColor(this, R.color.brand_primary))

        val client = OkHttpClient.Builder()
            .connectTimeout(4, TimeUnit.SECONDS)
            .readTimeout(4, TimeUnit.SECONDS)
            .build()

        val request = Request.Builder().url(testUrl).build()

        client.newCall(request).enqueue(object : Callback {
            override fun onFailure(call: Call, e: IOException) {
                runOnUiThread {
                    tvStatus.text = "❌ Gagal terhubung: ${e.message}"
                    tvStatus.setTextColor(ContextCompat.getColor(this@ServerSettingsActivity, R.color.status_danger))
                }
            }

            override fun onResponse(call: Call, response: Response) {
                val successful = response.isSuccessful
                runOnUiThread {
                    if (successful) {
                        tvStatus.text = "✅ Berhasil terhubung ke Server REST API (HTTP 200 OK)"
                        tvStatus.setTextColor(ContextCompat.getColor(this@ServerSettingsActivity, R.color.status_success))
                    } else {
                        tvStatus.text = "⚠️ Server merespon dengan status code: ${response.code}"
                        tvStatus.setTextColor(ContextCompat.getColor(this@ServerSettingsActivity, R.color.status_pending))
                    }
                }
            }
        })
    }
}