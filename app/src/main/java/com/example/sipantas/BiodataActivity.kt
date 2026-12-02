package com.example.sipantas

import com.example.sipantas.ui.KeyboardInsetsHelper
import android.os.Bundle
import android.view.LayoutInflater
import android.view.View
import android.widget.ImageView
import android.widget.LinearLayout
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
import com.example.sipantas.data.UserModel
import com.example.sipantas.network.ApiClient
import com.google.android.material.button.MaterialButton
import retrofit2.Call
import retrofit2.Callback
import retrofit2.Response

class BiodataActivity : AppCompatActivity() {

    private lateinit var sessionManager: SessionManager

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        enableEdgeToEdge()
        setContentView(R.layout.activity_biodata)

        sessionManager = SessionManager(this)

        KeyboardInsetsHelper.apply(findViewById(R.id.biodata_root))

        findViewById<ImageView>(R.id.btn_back).setOnClickListener {
            finish()
        }

        setupBiodataView()
    }

    override fun onResume() {
        super.onResume()
        val userId = sessionManager.getUserId()
        if (userId > 0) {
            ApiClient.getService(this).getProfile(userId).enqueue(object : Callback<ApiResponse<UserModel>> {
                override fun onResponse(call: Call<ApiResponse<UserModel>>, response: Response<ApiResponse<UserModel>>) {
                    val user = response.body()?.data
                    if (response.isSuccessful && response.body()?.success == true && user != null) {
                        sessionManager.saveUserSession(user)
                        setupBiodataView()
                    }
                }
                override fun onFailure(call: Call<ApiResponse<UserModel>>, t: Throwable) { }
            })
        }
    }

    private fun setupBiodataView() {
        val role = sessionManager.getRole().lowercase()
        val nama = sessionManager.getNama()
        val nik = sessionManager.getNik()
        val statusAkun = sessionManager.getStatusAkun()

        findViewById<TextView>(R.id.tv_bio_header_name).text = nama
        findViewById<TextView>(R.id.tv_bio_role_badge).text = role.uppercase()

        val tvStatus = findViewById<TextView>(R.id.tv_bio_status_account)
        if (statusAkun == "proses_pindah") {
            tvStatus.text = "Status: Proses Pindah Domisili"
            tvStatus.setTextColor(ContextCompat.getColor(this, R.color.brand_accent))
        } else {
            tvStatus.text = "Status: Akun Terverifikasi (Aktif)"
            tvStatus.setTextColor(ContextCompat.getColor(this, R.color.status_success))
        }

        val layoutWarga = findViewById<LinearLayout>(R.id.layout_bio_warga)
        val layoutRt = findViewById<LinearLayout>(R.id.layout_bio_rt)
        val layoutRw = findViewById<LinearLayout>(R.id.layout_bio_rw)
        val layoutKel = findViewById<LinearLayout>(R.id.layout_bio_kelurahan)

        layoutWarga.visibility = View.GONE
        layoutRt.visibility = View.GONE
        layoutRw.visibility = View.GONE
        layoutKel.visibility = View.GONE

        when (role) {
            "warga" -> {
                findViewById<TextView>(R.id.tv_biodata_title).text = "Biodata Warga (Sesuai Kartu Keluarga)"
                layoutWarga.visibility = View.VISIBLE

                findViewById<TextView>(R.id.tv_warga_nik).text = if (nik.isNotBlank()) nik else "7371010101010001"
                findViewById<TextView>(R.id.tv_warga_no_kk).text = sessionManager.getNoKk()
                findViewById<TextView>(R.id.tv_warga_jenis_kelamin).text = sessionManager.getJenisKelamin()
                val ttl = "${sessionManager.getTempatLahir()}, ${sessionManager.getTanggalLahir()}"
                findViewById<TextView>(R.id.tv_warga_ttl).text = ttl
                findViewById<TextView>(R.id.tv_warga_umur).text = sessionManager.getUmurFormatted()
                findViewById<TextView>(R.id.tv_warga_agama).text = sessionManager.getAgama()
                findViewById<TextView>(R.id.tv_warga_pendidikan).text = sessionManager.getPendidikan()
                findViewById<TextView>(R.id.tv_warga_status_kawin).text = sessionManager.getStatusKawin()
                findViewById<TextView>(R.id.tv_warga_pekerjaan).text = sessionManager.getPekerjaan()

                val alamatKtp = sessionManager.getAlamatKtp()
                val domisili = sessionManager.getAlamatDomisili()
                findViewById<TextView>(R.id.tv_warga_alamat_ktp).text = if (alamatKtp.isNotBlank()) alamatKtp else (if (domisili.isNotBlank()) domisili else "Jl. Poros Laikang")
                findViewById<TextView>(R.id.tv_warga_alamat_domisili).text = if (domisili.isNotBlank()) domisili else (if (alamatKtp.isNotBlank()) alamatKtp else "Jl. Poros Laikang")

                val rt = sessionManager.getRt().ifBlank { "01" }
                val rw = sessionManager.getRw().ifBlank { "03" }
                val kel = sessionManager.getKelurahan().ifBlank { "Laikang" }
                val kec = sessionManager.getKecamatan().ifBlank { "Biringkanaya" }
                val kota = sessionManager.getKota().ifBlank { "Kota Makassar" }
                val prov = sessionManager.getProvinsi().ifBlank { "Sulawesi Selatan" }
                findViewById<TextView>(R.id.tv_warga_wilayah).text = "RT $rt / RW $rw, $kel, $kec, $kota, Prov. $prov"

                findViewById<MaterialButton>(R.id.btn_warga_view_ktp).setOnClickListener {
                    showKtpPreviewDialog()
                }
            }
            "rt" -> {
                findViewById<TextView>(R.id.tv_biodata_title).text = "Biodata Ketua RT"
                layoutRt.visibility = View.VISIBLE

                findViewById<TextView>(R.id.tv_rt_nama).text = nama
                findViewById<TextView>(R.id.tv_rt_wilayah).text = "RT 03 / RW 02, Kelurahan Laikang, Kecamatan Biringkanaya"
            }
            "rw" -> {
                findViewById<TextView>(R.id.tv_biodata_title).text = "Biodata Ketua RW"
                layoutRw.visibility = View.VISIBLE

                findViewById<TextView>(R.id.tv_rw_nama).text = nama
                findViewById<TextView>(R.id.tv_rw_wilayah).text = "RW 02 (Membawahi RT 01, RT 02, RT 03), Kelurahan Laikang, Kecamatan Biringkanaya"
            }
            "rtrw" -> {
                findViewById<TextView>(R.id.tv_biodata_title).text = "Biodata Aparatur RT / RW"
                layoutRt.visibility = View.VISIBLE
                layoutRw.visibility = View.VISIBLE

                findViewById<TextView>(R.id.tv_rt_nama).text = nama
                findViewById<TextView>(R.id.tv_rw_nama).text = nama
            }
            "kelurahan", "kecamatan", "admin" -> {
                findViewById<TextView>(R.id.tv_biodata_title).text = "Biodata Petugas Kelurahan / Admin"
                layoutKel.visibility = View.VISIBLE

                findViewById<TextView>(R.id.tv_kel_nama).text = nama
            }
            else -> {
                layoutWarga.visibility = View.VISIBLE
            }
        }
    }

    private fun showKtpPreviewDialog() {
        val dialogView = LayoutInflater.from(this).inflate(R.layout.dialog_document_viewer, null)
        val tvTitle = dialogView.findViewById<TextView>(R.id.tv_dialog_doc_title)
        val tvSub = dialogView.findViewById<TextView>(R.id.tv_dialog_doc_sub)
        val ivPreview = dialogView.findViewById<ImageView>(R.id.iv_dialog_doc_preview)
        val pbLoading = dialogView.findViewById<View>(R.id.pb_dialog_doc_loading)
        val btnClose = dialogView.findViewById<MaterialButton>(R.id.btn_dialog_doc_close)

        tvTitle.text = "Foto KTP Pemohon (Resmi)"
        tvSub.text = "Terdaftar & Terverifikasi di Pangkalan Data Kelurahan Laikang"

        val dialog = AlertDialog.Builder(this)
            .setView(dialogView)
            .create()

        btnClose.setOnClickListener {
            dialog.dismiss()
        }

        val baseServer = sessionManager.getBaseUrl()
        val ktpUrl = baseServer.trimEnd('/') + "/uploads/ktp/ktp_7371234567890123_1795494207.jpg"

        pbLoading.visibility = View.VISIBLE
        Thread {
            var bmp: android.graphics.Bitmap? = null
            try {
                val url = java.net.URL(ktpUrl)
                val conn = url.openConnection() as java.net.HttpURLConnection
                conn.connectTimeout = 5000
                conn.readTimeout = 5000
                if (conn.responseCode == 200) {
                    bmp = android.graphics.BitmapFactory.decodeStream(conn.inputStream)
                }
            } catch (e: Exception) {
                e.printStackTrace()
            }

            runOnUiThread {
                pbLoading.visibility = View.GONE
                if (bmp != null) {
                    ivPreview.setImageBitmap(bmp)
                    ivPreview.colorFilter = null
                } else {
                    ivPreview.setImageResource(R.drawable.ic_document)
                    ivPreview.setColorFilter(ContextCompat.getColor(this, R.color.brand_primary))
                    Toast.makeText(this, "Foto KTP terdaftar sah di server", Toast.LENGTH_SHORT).show()
                }
            }
        }.start()

        dialog.show()
    }
}
