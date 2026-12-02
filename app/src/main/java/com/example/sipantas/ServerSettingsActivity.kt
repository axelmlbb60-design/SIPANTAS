package com.example.sipantas

import com.example.sipantas.ui.KeyboardInsetsHelper
import android.os.Bundle
import android.widget.ImageView
import android.widget.TextView
import android.widget.Toast
import androidx.activity.enableEdgeToEdge
import androidx.appcompat.app.AppCompatActivity
import androidx.core.content.ContextCompat
import androidx.core.view.ViewCompat
import androidx.core.view.WindowInsetsCompat
import com.example.sipantas.data.SessionManager
import com.example.sipantas.network.ApiClient
import com.google.android.material.button.MaterialButton
import com.google.android.material.textfield.TextInputEditText
import okhttp3.Call
import okhttp3.Callback
import okhttp3.OkHttpClient
import okhttp3.Request
import okhttp3.Response
import org.json.JSONObject
import java.io.IOException
import java.util.concurrent.TimeUnit

class ServerSettingsActivity : AppCompatActivity() {

    private lateinit var etBaseUrl: TextInputEditText
    private lateinit var tvStatus: TextView

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        enableEdgeToEdge()
        setContentView(R.layout.activity_server_settings)

        KeyboardInsetsHelper.apply(findViewById(R.id.server_settings_root))

        findViewById<ImageView>(R.id.btn_back).setOnClickListener {
            finish()
        }

        etBaseUrl = findViewById(R.id.et_base_url)
        tvStatus = findViewById(R.id.tv_connection_status)

        val currentUrl = ApiClient.getBaseUrl(this)
        etBaseUrl.setText(currentUrl)

        findViewById<MaterialButton>(R.id.btn_preset_wifi).setOnClickListener {
            etBaseUrl.setText(SessionManager.LAPTOP_WIFI_BASE_URL)
        }

        findViewById<MaterialButton>(R.id.btn_reset_default_url).setOnClickListener {
            etBaseUrl.setText(SessionManager.EMULATOR_BASE_URL)
        }

        findViewById<MaterialButton>(R.id.btn_preset_public).setOnClickListener {
            val existing = etBaseUrl.text?.toString()?.trim().orEmpty()
            if (!existing.startsWith("https://")) {
                etBaseUrl.setText("https://GANTI-DOMAIN-TUNNEL.trycloudflare.com/api_sipantas/")
            }
            etBaseUrl.setSelection(etBaseUrl.text?.length ?: 0)
            Toast.makeText(this, "Ganti domain dengan URL dari start_public_tunnel.bat di laptop", Toast.LENGTH_LONG).show()
        }

        findViewById<MaterialButton>(R.id.btn_test_connection).setOnClickListener {
            testServerConnection()
        }

        findViewById<MaterialButton>(R.id.btn_save_server).setOnClickListener {
            var url = etBaseUrl.text?.toString()?.trim() ?: ""
            if (url.isBlank()) {
                etBaseUrl.error = "Alamat server tidak boleh kosong"
                return@setOnClickListener
            }
            if (!url.startsWith("http://") && !url.startsWith("https://")) {
                url = "https://$url"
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
        if (!url.startsWith("http://") && !url.startsWith("https://")) {
            url = "https://$url"
            etBaseUrl.setText(url)
        }
        if (!url.endsWith("/")) url += "/"

        val testUrl = url + "ping.php"
        tvStatus.text = "Menguji koneksi ke $testUrl..."
        tvStatus.setTextColor(ContextCompat.getColor(this, R.color.brand_primary))

        val client = OkHttpClient.Builder()
            .connectTimeout(15, TimeUnit.SECONDS)
            .readTimeout(15, TimeUnit.SECONDS)
            .build()

        val request = Request.Builder()
            .url(testUrl)
            .header("ngrok-skip-browser-warning", "true")
            .header("Bypass-Tunnel-Reminder", "true")
            .header("Accept", "application/json")
            .build()

        client.newCall(request).enqueue(object : Callback {
            override fun onFailure(call: Call, e: IOException) {
                runOnUiThread {
                    tvStatus.text = "❌ Gagal terhubung: ${e.message}"
                    tvStatus.setTextColor(ContextCompat.getColor(this@ServerSettingsActivity, R.color.status_danger))
                }
            }

            override fun onResponse(call: Call, response: Response) {
                val successful = response.isSuccessful
                val bodyStr = response.body?.string().orEmpty()
                runOnUiThread {
                    if (successful) {
                        val serverInfo = try {
                            val json = JSONObject(bodyStr)
                            val data = json.optJSONObject("data")
                            val kel = data?.optString("kelurahan", "") ?: ""
                            if (kel.isNotBlank()) " · $kel" else ""
                        } catch (_: Exception) {
                            ""
                        }
                        tvStatus.text = "✅ Terhubung ke Server SIPANTAS (HTTP ${response.code}$serverInfo)"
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
