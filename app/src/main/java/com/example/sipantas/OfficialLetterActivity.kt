package com.example.sipantas

import android.graphics.Bitmap
import android.graphics.BitmapFactory
import android.graphics.Canvas
import android.graphics.Color
import android.graphics.Typeface
import android.os.Bundle
import android.view.View
import android.widget.ImageView
import android.widget.TextView
import android.widget.Toast
import androidx.activity.enableEdgeToEdge
import androidx.appcompat.app.AppCompatActivity
import androidx.core.content.ContextCompat
import androidx.core.view.ViewCompat
import androidx.core.view.WindowInsetsCompat
import androidx.print.PrintHelper
import com.example.sipantas.data.ApiResponse
import com.example.sipantas.data.PengajuanItem
import com.example.sipantas.network.ApiClient
import com.example.sipantas.util.QrHelper
import com.google.android.material.button.MaterialButton
import retrofit2.Call
import retrofit2.Callback
import retrofit2.Response
import java.net.URL
import java.util.Calendar

class OfficialLetterActivity : AppCompatActivity() {

    private var pengajuanId: Int = 0
    private var pengajuanItem: PengajuanItem? = null

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        enableEdgeToEdge()
        setContentView(R.layout.activity_official_letter)

        pengajuanId = intent.getIntExtra("EXTRA_PENGAJUAN_ID", 0)

        ViewCompat.setOnApplyWindowInsetsListener(findViewById(R.id.official_root)) { v, insets ->
            val systemBars = insets.getInsets(WindowInsetsCompat.Type.systemBars())
            v.setPadding(systemBars.left, systemBars.top, systemBars.right, systemBars.bottom)
            insets
        }

        findViewById<ImageView>(R.id.btn_back).setOnClickListener {
            finish()
        }

        findViewById<MaterialButton>(R.id.btn_print_pdf).setOnClickListener {
            printOfficialDocument()
        }

        loadLetterDetails()
    }

    private fun loadLetterDetails() {
        if (pengajuanId <= 0) {
            Toast.makeText(this, "ID surat tidak valid", Toast.LENGTH_SHORT).show()
            finish()
            return
        }

        val apiService = ApiClient.getService(this)
        apiService.getPengajuanDetail(pengajuanId).enqueue(object : Callback<ApiResponse<PengajuanItem>> {
            override fun onResponse(call: Call<ApiResponse<PengajuanItem>>, response: Response<ApiResponse<PengajuanItem>>) {
                val body = response.body()
                if (response.isSuccessful && body != null && body.success && body.data != null) {
                    pengajuanItem = body.data
                    populateDocumentView(body.data)
                } else {
                    Toast.makeText(this@OfficialLetterActivity, "Gagal memuat dokumen resmi", Toast.LENGTH_SHORT).show()
                }
            }

            override fun onFailure(call: Call<ApiResponse<PengajuanItem>>, t: Throwable) {
                Toast.makeText(this@OfficialLetterActivity, "Gagal terhubung: ${t.localizedMessage}", Toast.LENGTH_SHORT).show()
            }
        })
    }

    private fun populateDocumentView(p: PengajuanItem) {
        val rt = p.nomorRt ?: "01"
        val rw = p.nomorRw ?: "03"
        val kel = if (!p.namaKelurahan.isNullOrBlank() && !p.namaKelurahan.equals("tamalanrea", ignoreCase = true)) p.namaKelurahan else "Laikang"
        val kec = if (!p.namaKecamatan.isNullOrBlank() && !p.namaKecamatan.equals("tamalanrea", ignoreCase = true)) p.namaKecamatan else "Biringkanaya"
        val year = Calendar.getInstance().get(Calendar.YEAR)

        // Kop Resmi Kelurahan Laikang Kecamatan Biringkanaya
        findViewById<TextView>(R.id.tv_kop_ort).text = "ORGANISASI RUKUN TETANGGA (ORT) $rt"
        findViewById<TextView>(R.id.tv_kop_orw).text = "ORGANISASI RUKUN WARGA (ORW) $rw"
        findViewById<TextView>(R.id.tv_kop_kel_kec).text = "KELURAHAN ${kel.uppercase()} KECAMATAN ${kec.uppercase()}"

        // Nomor Surat
        findViewById<TextView>(R.id.tv_nomor_surat_resmi).text = "No: ${p.nomorSurat} /ORT $rt / ORW $rw / XI / $year"

        // Biodata
        findViewById<TextView>(R.id.tv_bio_nama).text = ": ${p.namaLengkap ?: "-"}"
        val ttl = "${p.tempatLahir ?: "Makassar"}, ${p.tanggalLahir ?: "12-05-1995"}"
        findViewById<TextView>(R.id.tv_bio_ttl).text = ": $ttl"
        findViewById<TextView>(R.id.tv_bio_nik).text = ": ${p.nik ?: "-"}"
        findViewById<TextView>(R.id.tv_bio_kk).text = ": ${p.noKk ?: "7371012345670001"}"
        findViewById<TextView>(R.id.tv_bio_agama).text = ": ${p.agama ?: "Islam"}"
        findViewById<TextView>(R.id.tv_bio_kawin).text = ": ${p.statusKawin ?: "Belum Kawin"}"
        findViewById<TextView>(R.id.tv_bio_pekerjaan).text = ": ${p.pekerjaan ?: "Karyawan Swasta"}"
        val alamat = p.alamatDomisili ?: p.alamatKtp ?: "Jl. Paccerakkang No. 12"
        findViewById<TextView>(R.id.tv_bio_alamat).text = ": $alamat"

        // Pernyataan Warga
        findViewById<TextView>(R.id.tv_pernyataan_warga).text =
            "Benar adalah warga ORT $rt ORW $rw Kelurahan $kel Kecamatan $kec Kota Makassar dan telah memenuhi persyaratan untuk diberikan :"

        // Checklist 1-18: Centang jenis surat yang diajukan
        highlightSelectedLetterChecklist(p.jenisSurat, p.keperluan)

        // Tanda Tangan RW
        findViewById<TextView>(R.id.tv_ttd_reg_rw).text = "Reg No : ${p.nomorSurat}/RW $rw/XI/$year"
        findViewById<TextView>(R.id.tv_ttd_title_rw).text = "Ketua ORW $rw,"
        findViewById<TextView>(R.id.tv_ttd_nama_rw).text = (p.namaKetuaRw ?: "IR. MUH TAMRIN").uppercase()

        // Tanda Tangan RT
        val tglStr = p.tanggalSelesai?.substringBefore(" ") ?: "24 November $year"
        findViewById<TextView>(R.id.tv_ttd_tanggal_rt).text = "Makassar, $tglStr"
        findViewById<TextView>(R.id.tv_ttd_title_rt).text = "Ketua ORT $rt,"
        findViewById<TextView>(R.id.tv_ttd_nama_rt).text = (p.namaKetuaRt ?: "DAHLIA").uppercase()

        // Pengesahan Kelurahan
        findViewById<TextView>(R.id.tv_pengesahan_title).text = "PENGESAHAN ELEKTRONIK KELURAHAN ${kel.uppercase()}"
        findViewById<TextView>(R.id.tv_qr_token_resmi).text = p.qrCodeToken ?: "SIPANTAS-$year-VERIFIKASI-RESMI"
        findViewById<TextView>(R.id.tv_nama_lurah).text = "Lurah: ${p.namaLurah ?: "Drs. H. Mulyadi"}"

        // Generate QR Code Pengesahan
        p.qrCodeToken?.let { token ->
            val qrBitmap = QrHelper.generateQrBitmap(token, 250)
            if (qrBitmap != null) {
                findViewById<ImageView>(R.id.iv_qr_pengesahan).setImageBitmap(qrBitmap)
            }
        }

        // Load Signature Images Asynchronously
        loadSignatureBitmaps(p)
    }

    private fun highlightSelectedLetterChecklist(jenisSurat: String, keperluan: String) {
        val textViews = mapOf(
            1 to findViewById<TextView>(R.id.item_check_1),
            2 to findViewById<TextView>(R.id.item_check_2),
            3 to findViewById<TextView>(R.id.item_check_3),
            4 to findViewById<TextView>(R.id.item_check_4),
            5 to findViewById<TextView>(R.id.item_check_5),
            6 to findViewById<TextView>(R.id.item_check_6),
            7 to findViewById<TextView>(R.id.item_check_7),
            8 to findViewById<TextView>(R.id.item_check_8),
            9 to findViewById<TextView>(R.id.item_check_9),
            10 to findViewById<TextView>(R.id.item_check_10),
            11 to findViewById<TextView>(R.id.item_check_11),
            12 to findViewById<TextView>(R.id.item_check_12),
            13 to findViewById<TextView>(R.id.item_check_13),
            14 to findViewById<TextView>(R.id.item_check_14),
            15 to findViewById<TextView>(R.id.item_check_15),
            16 to findViewById<TextView>(R.id.item_check_16),
            17 to findViewById<TextView>(R.id.item_check_17),
            18 to findViewById<TextView>(R.id.item_check_18)
        )

        val j = jenisSurat.lowercase()
        val targetIndex = when {
            j.contains("domisili") -> 1
            j.contains("ktp") && !j.contains("sktm") -> 2
            j.contains("kk") || j.contains("keluarga") -> 3
            j.contains("skck") || j.contains("berkelakuan") -> 4
            j.contains("belum pernah menikah") -> 5
            j.contains("menikah") -> 6
            j.contains("tidak mampu") || j.contains("sktm") -> 7
            j.contains("belum berpenghasilan") -> 8
            j.contains("keramaian") -> 9
            j.contains("imb") || j.contains("mendirikan bangunan") -> 10
            j.contains("usaha") || j.contains("sku") || j.contains("situ") -> 11
            j.contains("akte") || j.contains("kelahiran") -> 12
            j.contains("pbb") || j.contains("sppt") -> 13
            j.contains("kematian") -> 14
            j.contains("pindah") -> 15
            j.contains("waris") -> 16
            j.contains("tanah") || j.contains("rumah") -> 17
            else -> 18
        }

        val checkedTextView = textViews[targetIndex]
        if (checkedTextView != null) {
            val originalText = checkedTextView.text.toString()
            if (targetIndex == 18) {
                checkedTextView.text = " 18.  [✓] $jenisSurat ($keperluan)"
            } else {
                checkedTextView.text = originalText.replace("[  ]", "[✓]")
            }
            checkedTextView.setTypeface(null, Typeface.BOLD)
            checkedTextView.setTextColor(ContextCompat.getColor(this, R.color.brand_primary))
        }
    }

    private fun resolveUrl(rawUrl: String?): String? {
        if (rawUrl.isNullOrBlank()) return null
        val baseServer = com.example.sipantas.data.SessionManager(this).getBaseUrl()
        return try {
            val serverUri = java.net.URI(baseServer)
            val targetUri = java.net.URI(rawUrl)
            if (targetUri.host == "localhost" || targetUri.host == "127.0.0.1") {
                java.net.URI(
                    serverUri.scheme,
                    null,
                    serverUri.host,
                    serverUri.port,
                    targetUri.path,
                    targetUri.query,
                    targetUri.fragment
                ).toString()
            } else {
                rawUrl
            }
        } catch (e: Exception) {
            rawUrl
        }
    }

    private fun loadSignatureBitmaps(p: PengajuanItem) {
        val ivRt = findViewById<ImageView>(R.id.iv_ttd_rt)
        val ivRw = findViewById<ImageView>(R.id.iv_ttd_rw)

        Thread {
            p.tandaTanganRtUrl?.let { urlStr ->
                try {
                    val resolved = resolveUrl(urlStr) ?: urlStr
                    val url = URL(resolved)
                    val conn = url.openConnection() as java.net.HttpURLConnection
                    conn.connectTimeout = 5000
                    conn.readTimeout = 5000
                    val bmp = BitmapFactory.decodeStream(conn.inputStream)
                    if (bmp != null) {
                        runOnUiThread { ivRt.setImageBitmap(bmp) }
                    }
                } catch (e: Exception) {
                    e.printStackTrace()
                }
            }

            p.tandaTanganRwUrl?.let { urlStr ->
                try {
                    val resolved = resolveUrl(urlStr) ?: urlStr
                    val url = URL(resolved)
                    val conn = url.openConnection() as java.net.HttpURLConnection
                    conn.connectTimeout = 5000
                    conn.readTimeout = 5000
                    val bmp = BitmapFactory.decodeStream(conn.inputStream)
                    if (bmp != null) {
                        runOnUiThread { ivRw.setImageBitmap(bmp) }
                    }
                } catch (e: Exception) {
                    e.printStackTrace()
                }
            }
        }.start()
    }

    private fun printOfficialDocument() {
        val documentView = findViewById<View>(R.id.layout_document_paper)
        if (documentView == null) {
            Toast.makeText(this, "Dokumen belum selesai dimuat", Toast.LENGTH_SHORT).show()
            return
        }

        val printHelper = PrintHelper(this).apply {
            scaleMode = PrintHelper.SCALE_MODE_FIT
        }

        val bitmap = getBitmapFromView(documentView)
        val docName = "Surat_Resmi_${pengajuanItem?.nomorSurat ?: "SIPANTAS"}"
        printHelper.printBitmap(docName, bitmap)
    }

    private fun getBitmapFromView(view: View): Bitmap {
        val bitmap = Bitmap.createBitmap(view.width, view.height, Bitmap.Config.ARGB_8888)
        val canvas = Canvas(bitmap)
        val bgDrawable = view.background
        if (bgDrawable != null) {
            bgDrawable.draw(canvas)
        } else {
            canvas.drawColor(Color.WHITE)
        }
        view.draw(canvas)
        return bitmap
    }
}
