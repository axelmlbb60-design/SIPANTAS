package com.example.sipantas

import com.example.sipantas.ui.KeyboardInsetsHelper
import android.content.Context
import android.graphics.Bitmap
import android.graphics.BitmapFactory
import android.graphics.Canvas
import android.graphics.Color
import android.graphics.Typeface
import android.graphics.text.LineBreaker
import android.os.Build
import android.os.Bundle
import android.print.PrintAttributes
import android.print.PrintManager
import android.text.TextUtils
import android.util.Base64
import android.view.View
import android.webkit.WebView
import android.webkit.WebViewClient
import android.widget.ImageView
import android.widget.TableRow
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
import java.io.ByteArrayOutputStream
import java.net.HttpURLConnection
import java.net.URL
import java.text.SimpleDateFormat
import java.util.Calendar
import java.util.Date
import java.util.Locale

class OfficialLetterActivity : AppCompatActivity() {

    private var pengajuanId: Int = 0
    private var pengajuanItem: PengajuanItem? = null
    private var rtSignatureBitmap: Bitmap? = null
    private var rwSignatureBitmap: Bitmap? = null
    private var qrCodeBitmap: Bitmap? = null
    private var selectedChecklistIndex: Int = 11
    private var printWebView: WebView? = null

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        enableEdgeToEdge()
        setContentView(R.layout.activity_official_letter)

        pengajuanId = intent.getIntExtra("EXTRA_PENGAJUAN_ID", 0)

        KeyboardInsetsHelper.apply(findViewById(R.id.official_root))

        findViewById<ImageView>(R.id.btn_back).setOnClickListener {
            finish()
        }

        findViewById<MaterialButton>(R.id.btn_print_pdf).setOnClickListener {
            printOfficialDocument()
        }

        applyInterWordJustification()
        loadLetterDetails()
    }

    private fun applyInterWordJustification() {
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O) {
            val ids = listOf(
                R.id.tv_kalimat_pembuka,
                R.id.tv_pernyataan_warga,
                R.id.tv_penutup_warga,
                R.id.tv_bio_alamat,
                R.id.tv_bio_tujuan_pindah
            )
            ids.forEach { id ->
                findViewById<TextView>(id)?.justificationMode = LineBreaker.JUSTIFICATION_MODE_INTER_WORD
            }
        }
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

    private fun normalizeWilayahDisplay(raw: String?, prefix: String, fallback: String): String {
        val base = raw?.trim().orEmpty().ifBlank { fallback }
        return if (base.contains(prefix, ignoreCase = true)) base else "$prefix $base"
    }

    private fun toRomanMonth(monthOneBased: Int): String {
        val list = arrayOf("I", "II", "III", "IV", "V", "VI", "VII", "VIII", "IX", "X", "XI", "XII")
        return list.getOrElse(monthOneBased - 1) { "XI" }
    }

    private fun populateDocumentView(p: PengajuanItem) {
        val rt = p.asalRt?.takeIf { it.isNotBlank() } ?: p.nomorRt ?: "01"
        val rw = p.asalRw?.takeIf { it.isNotBlank() } ?: p.nomorRw ?: "03"
        val kelCandidate = p.asalKelurahan?.takeIf { it.isNotBlank() } ?: p.namaKelurahan
        val kecCandidate = p.asalKecamatan?.takeIf { it.isNotBlank() } ?: p.namaKecamatan
        val rawKel = if (!kelCandidate.isNullOrBlank() && !kelCandidate.equals("tamalanrea", ignoreCase = true)) kelCandidate else "Laikang"
        val rawKec = if (!kecCandidate.isNullOrBlank() && !kecCandidate.equals("tamalanrea", ignoreCase = true)) kecCandidate else "Biringkanaya"
        val kelFull = normalizeWilayahDisplay(rawKel, "Kelurahan", "Laikang")
        val kecFull = normalizeWilayahDisplay(rawKec, "Kecamatan", "Biringkanaya")
        val kotaDisplay = p.asalKota?.takeIf { it.isNotBlank() } ?: p.kota?.takeIf { it.isNotBlank() } ?: "Kota Makassar"
        val kotaSingkat = kotaDisplay.replace(Regex("^(kota|kabupaten|kab\\.?)\\s+", RegexOption.IGNORE_CASE), "").trim().ifBlank { "Makassar" }

        val cal = Calendar.getInstance()
        val year = cal.get(Calendar.YEAR)
        val romanMonth = toRomanMonth(cal.get(Calendar.MONTH) + 1)

        // Kop Resmi (Center)
        findViewById<TextView>(R.id.tv_kop_ort).text = "ORGANISASI RUKUN TETANGGA (ORT) $rt"
        findViewById<TextView>(R.id.tv_kop_orw).text = "ORGANISASI RUKUN WARGA (ORW) $rw"
        findViewById<TextView>(R.id.tv_kop_kel_kec).text = "${kelFull.uppercase()} ${kecFull.uppercase()}"
        findViewById<TextView>(R.id.tv_kop_kota).text = kotaDisplay.uppercase()

        // Nomor Surat
        findViewById<TextView>(R.id.tv_nomor_surat_resmi).text = "No: ${p.nomorSurat ?: "-"} / ORT $rt / ORW $rw / $romanMonth / $year"

        // Pembuka
        findViewById<TextView>(R.id.tv_kalimat_pembuka).text =
            "Yang bertanda tangan di bawah ini, Ketua ORT $rt dan Ketua ORW $rw $kelFull $kecFull $kotaDisplay, menerangkan dengan sebenarnya bahwa :"

        // Biodata
        findViewById<TextView>(R.id.tv_bio_nama).text = ": ${p.namaLengkap ?: "-"}"
        val ttl = "${p.tempatLahir ?: "Makassar"}, ${p.tanggalLahir ?: "1995-05-12"}"
        findViewById<TextView>(R.id.tv_bio_ttl).text = ": $ttl"
        findViewById<TextView>(R.id.tv_bio_nik).text = ": ${p.nik ?: "-"}"
        findViewById<TextView>(R.id.tv_bio_kk).text = ": ${p.noKk ?: "7371012345670001"}"
        findViewById<TextView>(R.id.tv_bio_agama).text = ": ${p.agama ?: "Islam"}"
        findViewById<TextView>(R.id.tv_bio_kawin).text = ": ${p.statusKawin ?: "Belum Kawin"}"
        findViewById<TextView>(R.id.tv_bio_pekerjaan).text = ": ${p.pekerjaan ?: "Karyawan Swasta"}"
        val alamat = p.asalAlamat?.takeIf { it.isNotBlank() } ?: p.alamatDomisili ?: p.alamatKtp ?: "Jl. Paccerakkang No. 12"
        findViewById<TextView>(R.id.tv_bio_alamat).text = ": $alamat"

        val rowPindah = findViewById<TableRow>(R.id.row_bio_tujuan_pindah)
        if (!p.pindahKelurahan.isNullOrBlank() || !p.pindahAlamatJalan.isNullOrBlank()) {
            rowPindah.visibility = View.VISIBLE
            findViewById<TextView>(R.id.tv_bio_tujuan_pindah).text = ": ${formatPindahDestination(p)}"
        } else {
            rowPindah.visibility = View.GONE
        }

        // Pernyataan Warga
        findViewById<TextView>(R.id.tv_pernyataan_warga).text =
            "Benar adalah warga ORT $rt ORW $rw $kelFull $kecFull $kotaDisplay dan telah memenuhi persyaratan administrasi kependudukan untuk diberikan pelayanan berupa :"

        // Checklist 1-18
        selectedChecklistIndex = highlightSelectedLetterChecklist(p.jenisSurat, p.keperluan)

        // Tanda Tangan RW (Kiri) & RT (Kanan)
        val cleanRwName = (p.namaKetuaRw ?: "IR. MUH TAMRIN").replace(Regex("\\s*\\(.*?\\)\\s*"), "").trim().uppercase()
        val cleanRtName = (p.namaKetuaRt ?: "DAHLIA").replace(Regex("\\s*\\(.*?\\)\\s*"), "").trim().uppercase()
        val cleanLurahName = (p.namaLurah ?: "Drs. H. Mulyadi").replace(Regex("\\s*\\(.*?\\)\\s*"), "").trim()

        findViewById<TextView>(R.id.tv_ttd_reg_rw).text = "Reg No : ${p.nomorSurat ?: "-"}/RW $rw/$romanMonth/$year"
        findViewById<TextView>(R.id.tv_ttd_title_rw).text = "KETUA RW $rw"
        findViewById<TextView>(R.id.tv_ttd_nama_rw).text = cleanRwName

        val dateFormatter = SimpleDateFormat("dd MMMM yyyy", Locale("id", "ID"))
        val tglFormatted = p.tanggalSelesai?.substringBefore(" ") ?: dateFormatter.format(Date())
        findViewById<TextView>(R.id.tv_ttd_tanggal_rt).text = "$kotaSingkat, $tglFormatted"
        findViewById<TextView>(R.id.tv_ttd_title_rt).text = "KETUA RT $rt"
        findViewById<TextView>(R.id.tv_ttd_nama_rt).text = cleanRtName

        // Pengesahan Kelurahan
        findViewById<TextView>(R.id.tv_pengesahan_title).text = "PENGESAHAN ELEKTRONIK ${kelFull.uppercase()}"
        val tokenStr = p.qrCodeToken ?: "SIPANTAS-$year-VERIFIKASI-RESMI"
        findViewById<TextView>(R.id.tv_qr_token_resmi).text = tokenStr
        findViewById<TextView>(R.id.tv_nama_lurah).text = "Lurah / Pejabat Berwenang: $cleanLurahName"

        qrCodeBitmap = QrHelper.generateQrBitmap(tokenStr, 260)
        qrCodeBitmap?.let {
            findViewById<ImageView>(R.id.iv_qr_pengesahan).setImageBitmap(it)
        }

        // Load Signature Images Asynchronously
        loadSignatureBitmaps(p)
    }

    private fun formatPindahDestination(p: PengajuanItem): String {
        val parts = mutableListOf<String>()
        if (!p.pindahAlamatJalan.isNullOrBlank()) parts.add(p.pindahAlamatJalan)
        parts.add("RT ${p.pindahRt ?: "-"} / RW ${p.pindahRw ?: "-"}")
        parts.add("Kel. ${p.pindahKelurahan ?: "-"}")
        if (!p.pindahKecamatan.isNullOrBlank()) parts.add("Kec. ${p.pindahKecamatan}")
        if (!p.pindahKota.isNullOrBlank()) parts.add(p.pindahKota)
        if (!p.pindahProvinsi.isNullOrBlank()) parts.add("Prov. ${p.pindahProvinsi}")
        return parts.joinToString(", ")
    }

    private fun resolveChecklistIndex(jenisSurat: String): Int {
        val j = jenisSurat.lowercase()
        return when {
            j.contains("domisili") || j.contains("ktp sementara") -> 1
            j.contains("skck") || j.contains("berkelakuan") || j.contains("kelakuan") -> 2
            j.contains("belum pernah menikah") || j.contains("belum menikah") -> 3
            j.contains("menikah") -> 4
            j.contains("tidak mampu") || j.contains("kurang mampu") || j.contains("sktm") -> 5
            j.contains("penghasilan") -> 6
            j.contains("keramaian") -> 7
            j.contains("pbb") || j.contains("sppt") -> 8
            j.contains("waris") -> 9
            j.contains("tanah") || j.contains("rumah") -> 10
            else -> 11
        }
    }

    private fun highlightSelectedLetterChecklist(jenisSurat: String, keperluan: String): Int {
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
            11 to findViewById<TextView>(R.id.item_check_11)
        )

        val targetIndex = resolveChecklistIndex(jenisSurat)
        if (targetIndex != 11) {
            textViews[11]?.text = "[  ]"
        }
        val checkedTextView = textViews[targetIndex]
        if (checkedTextView != null) {
            val originalText = checkedTextView.text.toString()
            if (targetIndex == 11) {
                checkedTextView.text = "[✓] $jenisSurat ($keperluan)"
            } else {
                checkedTextView.text = originalText.replace("[  ]", "[✓]")
            }
            checkedTextView.setTypeface(Typeface.SERIF, Typeface.BOLD)
            checkedTextView.setTextColor(ContextCompat.getColor(this, R.color.brand_primary))
        }
        return targetIndex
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
                    val conn = URL(resolved).openConnection() as HttpURLConnection
                    conn.setRequestProperty("ngrok-skip-browser-warning", "true")
                    conn.setRequestProperty("Bypass-Tunnel-Reminder", "true")
                    conn.connectTimeout = 6000
                    conn.readTimeout = 6000
                    val bmp = BitmapFactory.decodeStream(conn.inputStream)
                    if (bmp != null) {
                        rtSignatureBitmap = bmp
                        runOnUiThread { ivRt.setImageBitmap(bmp) }
                    }
                } catch (e: Exception) {
                    e.printStackTrace()
                }
            }

            p.tandaTanganRwUrl?.let { urlStr ->
                try {
                    val resolved = resolveUrl(urlStr) ?: urlStr
                    val conn = URL(resolved).openConnection() as HttpURLConnection
                    conn.setRequestProperty("ngrok-skip-browser-warning", "true")
                    conn.setRequestProperty("Bypass-Tunnel-Reminder", "true")
                    conn.connectTimeout = 6000
                    conn.readTimeout = 6000
                    val bmp = BitmapFactory.decodeStream(conn.inputStream)
                    if (bmp != null) {
                        rwSignatureBitmap = bmp
                        runOnUiThread { ivRw.setImageBitmap(bmp) }
                    }
                } catch (e: Exception) {
                    e.printStackTrace()
                }
            }
        }.start()
    }

    private fun bitmapToDataUri(bmp: Bitmap?): String {
        if (bmp == null) return ""
        return try {
            val stream = ByteArrayOutputStream()
            bmp.compress(Bitmap.CompressFormat.PNG, 100, stream)
            val b64 = Base64.encodeToString(stream.toByteArray(), Base64.NO_WRAP)
            "data:image/png;base64,$b64"
        } catch (_: Exception) {
            ""
        }
    }

    private fun drawableToDataUri(resId: Int): String {
        return try {
            val drawable = ContextCompat.getDrawable(this, resId) ?: return ""
            val w = if (drawable.intrinsicWidth > 0) drawable.intrinsicWidth else 140
            val h = if (drawable.intrinsicHeight > 0) drawable.intrinsicHeight else 140
            val bmp = Bitmap.createBitmap(w, h, Bitmap.Config.ARGB_8888)
            val canvas = Canvas(bmp)
            drawable.setBounds(0, 0, canvas.width, canvas.height)
            drawable.draw(canvas)
            bitmapToDataUri(bmp)
        } catch (_: Exception) {
            ""
        }
    }

    private fun esc(value: String?): String = TextUtils.htmlEncode(value ?: "")

    private fun buildOfficialF4Html(p: PengajuanItem): String {
        val rt = p.asalRt?.takeIf { it.isNotBlank() } ?: p.nomorRt ?: "01"
        val rw = p.asalRw?.takeIf { it.isNotBlank() } ?: p.nomorRw ?: "03"
        val kelCandidate = p.asalKelurahan?.takeIf { it.isNotBlank() } ?: p.namaKelurahan
        val kecCandidate = p.asalKecamatan?.takeIf { it.isNotBlank() } ?: p.namaKecamatan
        val rawKel = if (!kelCandidate.isNullOrBlank() && !kelCandidate.equals("tamalanrea", ignoreCase = true)) kelCandidate else "Laikang"
        val rawKec = if (!kecCandidate.isNullOrBlank() && !kecCandidate.equals("tamalanrea", ignoreCase = true)) kecCandidate else "Biringkanaya"
        val kelurahan = normalizeWilayahDisplay(rawKel, "Kelurahan", "Laikang")
        val kecamatan = normalizeWilayahDisplay(rawKec, "Kecamatan", "Biringkanaya")
        val kota = p.asalKota?.takeIf { it.isNotBlank() } ?: p.kota?.takeIf { it.isNotBlank() } ?: "Kota Makassar"
        val kotaSingkat = kota.replace(Regex("^(kota|kabupaten|kab\\.?)\\s+", RegexOption.IGNORE_CASE), "").trim().ifBlank { "Makassar" }
        val alamatAsal = p.asalAlamat?.takeIf { it.isNotBlank() } ?: p.alamatDomisili ?: p.alamatKtp ?: "Jl. Paccerakkang No. 12"

        val cal = Calendar.getInstance()
        val tahun = cal.get(Calendar.YEAR)
        val bulanRomawi = toRomanMonth(cal.get(Calendar.MONTH) + 1)
        val tglFormatted = p.tanggalSelesai?.substringBefore(" ")
            ?: SimpleDateFormat("dd MMMM yyyy", Locale("id", "ID")).format(Date())

        val namaRt = (p.namaKetuaRt ?: "DAHLIA").replace(Regex("\\s*\\(.*?\\)\\s*"), "").trim().uppercase()
        val namaRw = (p.namaKetuaRw ?: "IR. MUH TAMRIN").replace(Regex("\\s*\\(.*?\\)\\s*"), "").trim().uppercase()
        val namaLurah = (p.namaLurah ?: "Drs. H. Mulyadi").replace(Regex("\\s*\\(.*?\\)\\s*"), "").trim()
        val qrToken = p.qrCodeToken ?: "SIP-LK-$tahun-RESMI-VERIFIKASI"
        val sel = selectedChecklistIndex

        val logoDataUri = drawableToDataUri(R.drawable.ic_makassar_logo)
        val rwSigDataUri = bitmapToDataUri(rwSignatureBitmap)
        val rtSigDataUri = bitmapToDataUri(rtSignatureBitmap)
        val qrDataUri = bitmapToDataUri(qrCodeBitmap ?: QrHelper.generateQrBitmap(qrToken, 240))

        fun cb(idx: Int): String = if (sel == idx) "✓" else ""

        val rowTujuanPindahHtml = if (!p.pindahKelurahan.isNullOrBlank() || !p.pindahAlamatJalan.isNullOrBlank()) {
            """
            <tr>
                <td>Tujuan Pindah</td>
                <td>:</td>
                <td style="text-align: justify;">${esc(formatPindahDestination(p))}</td>
            </tr>
            """.trimIndent()
        } else ""

        val no11Label = if (sel == 11) {
            esc("${p.jenisSurat} — ${p.keperluan}")
        } else {
            ""
        }

        val rwTtdImgHtml = if (rwSigDataUri.isNotBlank()) {
            """<img src="$rwSigDataUri" alt="TTD RW" style="max-height: 54px;">"""
        } else {
            """<div style="font-style: italic; font-size: 11px; color: #555;">[ Tanda Tangan Digital ]</div>"""
        }

        val rtTtdImgHtml = if (rtSigDataUri.isNotBlank()) {
            """<img src="$rtSigDataUri" alt="TTD RT" style="max-height: 54px;">"""
        } else {
            """<div style="font-style: italic; font-size: 11px; color: #555;">[ Tanda Tangan Digital ]</div>"""
        }

        return """
        <!DOCTYPE html>
        <html lang="id">
        <head>
            <meta charset="UTF-8">
            <style>
                @page {
                    size: 215mm 330mm;
                    margin: 12mm 16mm;
                }
                body {
                    font-family: 'Times New Roman', Times, serif;
                    font-size: 13px;
                    line-height: 1.4;
                    color: #000;
                    margin: 0;
                    padding: 0;
                    background: #fff;
                }
                .header-table {
                    width: 100%;
                    border-bottom: 3px double #000;
                    padding-bottom: 8px;
                    margin-bottom: 12px;
                    border-collapse: collapse;
                }
                .header-title {
                    text-align: center;
                }
                .header-title h4 {
                    margin: 1px 0;
                    font-size: 14px;
                    font-weight: bold;
                    letter-spacing: 0.4px;
                    text-transform: uppercase;
                }
                .header-title h3 {
                    margin: 2px 0;
                    font-size: 15px;
                    font-weight: bold;
                    text-transform: uppercase;
                }
                .header-title p {
                    margin: 2px 0 0 0;
                    font-size: 11px;
                }
                .doc-title {
                    text-align: center;
                    margin: 12px 0 14px 0;
                }
                .doc-title h3 {
                    margin: 0;
                    text-decoration: underline;
                    font-size: 16px;
                    font-weight: bold;
                }
                .doc-title p {
                    margin: 3px 0 0 0;
                    font-size: 13px;
                }
                .prose-justify {
                    text-align: justify;
                    margin: 0 0 8px 0;
                }
                .bio-table {
                    width: 100%;
                    padding-left: 16px;
                    margin-bottom: 10px;
                    border-collapse: collapse;
                }
                .bio-table td {
                    padding: 2px 4px;
                    vertical-align: top;
                }
                .checklist-table {
                    width: 100%;
                    margin-top: 6px;
                    margin-bottom: 12px;
                    border-collapse: collapse;
                }
                .checklist-table td {
                    vertical-align: top;
                    padding: 2px 4px;
                    font-size: 12px;
                    line-height: 1.5;
                }
                .check-box {
                    display: inline-block;
                    width: 13px;
                    height: 13px;
                    border: 1px solid #000;
                    text-align: center;
                    line-height: 13px;
                    font-size: 10.5px;
                    font-weight: bold;
                    margin-right: 4px;
                    vertical-align: middle;
                }
                .ttd-table {
                    width: 100%;
                    margin-top: 16px;
                    border-collapse: collapse;
                    table-layout: fixed;
                }
                .ttd-table td {
                    text-align: center;
                    vertical-align: top;
                    width: 50%;
                    padding: 0 10px;
                }
                .sig-box {
                    height: 60px;
                    margin: 4px 0;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                }
                .pengesahan-kelurahan {
                    margin-top: 16px;
                    border: 1px dashed #444;
                    padding: 10px 14px;
                    text-align: center;
                    border-radius: 6px;
                    background: #fafafa;
                }
                .footer-notes {
                    margin-top: 14px;
                    font-size: 11.5px;
                    line-height: 1.45;
                    text-align: justify;
                }
            </style>
        </head>
        <body>
            <table class="header-table">
                <tr>
                    <td style="width: 72px; text-align: center; vertical-align: middle;">
                        ${if (logoDataUri.isNotBlank()) """<img src="$logoDataUri" style="width: 60px; height: auto;" alt="Logo Makassar">""" else ""}
                    </td>
                    <td class="header-title">
                        <h4>ORGANISASI RUKUN TETANGGA (ORT) ${esc(rt)}</h4>
                        <h4>ORGANISASI RUKUN WARGA (ORW) ${esc(rw)}</h4>
                        <h3>${esc(kelurahan.uppercase())} ${esc(kecamatan.uppercase())}</h3>
                        <h3>${esc(kota.uppercase())}</h3>
                        <p>Sekretariat : Jl. P. Kemerdekaan KM. 11 Lr. 9 Makassar 90245</p>
                    </td>
                    <td style="width: 72px;"></td>
                </tr>
            </table>

            <div class="doc-title">
                <h3>SURAT PENGANTAR</h3>
                <p>No: ${esc(p.nomorSurat ?: "-")} / ORT ${esc(rt)} / ORW ${esc(rw)} / $bulanRomawi / $tahun</p>
            </div>

            <p class="prose-justify">
                Yang bertanda tangan di bawah ini, Ketua ORT ${esc(rt)} dan Ketua ORW ${esc(rw)} ${esc(kelurahan)} ${esc(kecamatan)} ${esc(kota)}, menerangkan dengan sebenarnya bahwa :
            </p>

            <table class="bio-table">
                <tr><td style="width: 165px;">Nama</td><td style="width: 14px;">:</td><td><strong>${esc(p.namaLengkap ?: "-")}</strong></td></tr>
                <tr><td>Tempat / Tgl. Lahir</td><td>:</td><td>${esc(p.tempatLahir ?: "Makassar")}, ${esc(p.tanggalLahir ?: "1995-05-12")}</td></tr>
                <tr><td>NIK</td><td>:</td><td>${esc(p.nik ?: "-")}</td></tr>
                <tr><td>No. Kartu Keluarga</td><td>:</td><td>${esc(p.noKk ?: "7371012345670001")}</td></tr>
                <tr><td>Agama</td><td>:</td><td>${esc(p.agama ?: "Islam")}</td></tr>
                <tr><td>Status Kawin</td><td>:</td><td>${esc(p.statusKawin ?: "Belum Kawin")}</td></tr>
                <tr><td>Pekerjaan</td><td>:</td><td>${esc(p.pekerjaan ?: "Karyawan Swasta")}</td></tr>
                <tr><td>Alamat</td><td>:</td><td style="text-align: justify;">${esc(alamatAsal)}</td></tr>
                $rowTujuanPindahHtml
            </table>

            <p class="prose-justify" style="margin-top: 8px;">
                Benar adalah warga ORT ${esc(rt)} ORW ${esc(rw)} ${esc(kelurahan)} ${esc(kecamatan)} ${esc(kota)} dan telah memenuhi persyaratan administrasi kependudukan untuk diberikan pelayanan berupa :
            </p>

            <table class="checklist-table">
                <tr>
                    <td style="width: 50%;">
                        <span class="check-box">${cb(1)}</span> Surat Keterangan Berdomisili/KTP Sementara<br>
                        <span class="check-box">${cb(2)}</span> Surat Pengantar Penerbitan Keterangan Berkelakuan Baik (SKCK)<br>
                        <span class="check-box">${cb(3)}</span> Surat Pengantar Belum Pernah Menikah<br>
                        <span class="check-box">${cb(4)}</span> Surat Pengantar untuk Menikah<br>
                        <span class="check-box">${cb(5)}</span> Surat Keterangan Kurang Mampu/Tidak Mampu<br>
                        <span class="check-box">${cb(6)}</span> Surat Keterangan Belum Berpenghasilan Tetap
                    </td>
                    <td style="width: 50%;">
                        <span class="check-box">${cb(7)}</span> Surat Pengantar untuk Penerbitan Surat Izin Keramaian<br>
                        <span class="check-box">${cb(8)}</span> Surat Pengantar untuk Penerbitan SPPT-PBB<br>
                        <span class="check-box">${cb(9)}</span> Surat Keterangan Ahli Waris<br>
                        <span class="check-box">${cb(10)}</span> Surat Keterangan Kepemilikan Tanah/rumah<br>
                        <span class="check-box">${cb(11)}</span> $no11Label
                    </td>
                </tr>
            </table>

            <p class="prose-justify">
                Demikian surat pengantar ini dibuat dengan penuh tanggung jawab untuk dipergunakan sebagaimana mestinya sesuai ketentuan peraturan yang berlaku.
            </p>

            <table class="ttd-table">
                <tr>
                    <td>
                        Reg No : ${esc(p.nomorSurat ?: "-")}/RW ${esc(rw)}/$bulanRomawi/$tahun<br>
                        <strong>KETUA RW ${esc(rw)}</strong>
                        <div class="sig-box">$rwTtdImgHtml</div>
                        <strong>${esc(namaRw)}</strong>
                    </td>
                    <td>
                        ${esc(kotaSingkat)}, ${esc(tglFormatted)}<br>
                        <strong>KETUA RT ${esc(rt)}</strong>
                        <div class="sig-box">$rtTtdImgHtml</div>
                        <strong>${esc(namaRt)}</strong>
                    </td>
                </tr>
            </table>

            <div class="pengesahan-kelurahan">
                <table style="width: 100%; border-collapse: collapse;">
                    <tr>
                        <td style="width: 90px; text-align: center; vertical-align: middle;">
                            ${if (qrDataUri.isNotBlank()) """<img src="$qrDataUri" style="width: 76px; height: 76px; border: 1px solid #ccc; padding: 2px; background: #fff;">""" else ""}
                        </td>
                        <td style="text-align: left; vertical-align: middle; padding-left: 10px;">
                            <div style="font-weight: bold; font-size: 13px; text-transform: uppercase;">PENGESAHAN ELEKTRONIK ${esc(kelurahan.uppercase())}</div>
                            <div style="font-size: 11px; color: #333;">Dokumen Resmi Terverifikasi Sistem Informasi Pelayanan SIPANTAS</div>
                            <div style="font-size: 11px; font-weight: bold; color: #000; margin-top: 2px;">Token Keaslian: ${esc(qrToken)}</div>
                            <div style="font-size: 11px; margin-top: 2px;">Lurah / Pejabat Berwenang: <strong>${esc(namaLurah)}</strong></div>
                        </td>
                    </tr>
                </table>
            </div>

            <div class="footer-notes">
                Keterangan :<br>
                # PBB, Lunas / Belum Lunas<br>
                # Retribusi Sampah, Lunas / Belum Lunas<br>
                # KK / KTP Terlampir
            </div>
        </body>
        </html>
        """.trimIndent()
    }

    private fun printOfficialDocument() {
        val item = pengajuanItem
        if (item == null) {
            Toast.makeText(this, "Dokumen belum selesai dimuat", Toast.LENGTH_SHORT).show()
            return
        }

        val docName = "Surat_Resmi_${item.nomorSurat ?: "SIPANTAS"}_F4"
        try {
            val webView = WebView(this)
            webView.settings.javaScriptEnabled = false
            webView.webViewClient = object : WebViewClient() {
                override fun onPageFinished(view: WebView, url: String) {
                    val printManager = getSystemService(Context.PRINT_SERVICE) as PrintManager
                    val printAdapter = view.createPrintDocumentAdapter(docName)
                    // Standar Kertas F4 / Folio Pemerintahan: 215mm x 330mm (8465 x 12992 mils)
                    val mediaF4 = PrintAttributes.MediaSize("FOLIO_F4", "F4 (215 x 330 mm)", 8465, 12992)
                    val attributes = PrintAttributes.Builder()
                        .setMediaSize(mediaF4)
                        .setResolution(PrintAttributes.Resolution("pdf", "PDF", 300, 300))
                        .setMinMargins(PrintAttributes.Margins.NO_MARGINS)
                        .build()
                    printManager.print(docName, printAdapter, attributes)
                    printWebView = null
                }
            }
            printWebView = webView
            webView.loadDataWithBaseURL(null, buildOfficialF4Html(item), "text/html", "UTF-8", null)
        } catch (_: Exception) {
            // Fallback bitmap print bila WebView Print gagal
            val documentView = findViewById<View>(R.id.layout_document_paper) ?: return
            val printHelper = PrintHelper(this).apply {
                scaleMode = PrintHelper.SCALE_MODE_FIT
            }
            printHelper.printBitmap(docName, getBitmapFromView(documentView))
        }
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
