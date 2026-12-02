package com.example.sipantas

import android.app.ProgressDialog
import android.content.Intent
import android.net.Uri
import android.os.Bundle
import android.provider.OpenableColumns
import android.view.LayoutInflater
import android.view.View
import android.view.ViewGroup
import android.widget.ImageView
import android.widget.TextView
import android.widget.Toast
import androidx.activity.enableEdgeToEdge
import androidx.activity.result.contract.ActivityResultContracts
import androidx.appcompat.app.AlertDialog
import androidx.appcompat.app.AppCompatActivity
import androidx.core.content.ContextCompat
import androidx.core.view.ViewCompat
import androidx.core.view.WindowInsetsCompat
import androidx.recyclerview.widget.LinearLayoutManager
import androidx.recyclerview.widget.RecyclerView
import com.example.sipantas.data.ApiResponse
import com.example.sipantas.data.LaporanItem
import com.example.sipantas.data.SessionManager
import com.example.sipantas.network.ApiClient
import com.google.android.material.button.MaterialButton
import com.google.android.material.textfield.TextInputEditText
import okhttp3.MediaType.Companion.toMediaTypeOrNull
import okhttp3.MultipartBody
import okhttp3.RequestBody.Companion.asRequestBody
import okhttp3.RequestBody.Companion.toRequestBody
import retrofit2.Call
import retrofit2.Callback
import retrofit2.Response
import java.io.File
import java.io.FileOutputStream

class LaporanListActivity : AppCompatActivity() {

    private lateinit var sessionManager: SessionManager
    private lateinit var rvLaporan: RecyclerView
    private lateinit var containerEmpty: View
    private lateinit var filterSemua: TextView
    private lateinit var filterMenunggu: TextView
    private lateinit var filterSelesai: TextView

    private var allLaporan: List<LaporanItem> = emptyList()
    private var currentFilter: String = "semua"

    // Dialog state for handling photo
    private var pendingReportItem: LaporanItem? = null
    private var selectedHandlingFile: File? = null
    private var tvDialogFileName: TextView? = null

    private val selectHandlingPhotoLauncher = registerForActivityResult(ActivityResultContracts.GetContent()) { uri: Uri? ->
        if (uri != null) {
            handleSelectedHandlingPhoto(uri)
        }
    }

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        enableEdgeToEdge()
        setContentView(R.layout.activity_laporan_list)

        sessionManager = SessionManager(this)

        ViewCompat.setOnApplyWindowInsetsListener(findViewById(R.id.laporan_list_root)) { v, insets ->
            val systemBars = insets.getInsets(WindowInsetsCompat.Type.systemBars())
            v.setPadding(systemBars.left, systemBars.top, systemBars.right, systemBars.bottom)
            insets
        }

        findViewById<ImageView>(R.id.btn_back).setOnClickListener {
            finish()
        }

        val role = sessionManager.getRole()
        val rt = sessionManager.getRt().ifBlank { "01" }
        val rw = sessionManager.getRw().ifBlank { "03" }
        val titleText = when (role.lowercase()) {
            "rt" -> "Daftar Laporan Warga RT $rt"
            "rw" -> "Daftar Laporan Warga RW $rw"
            else -> "Daftar Laporan Warga Wilayah"
        }
        findViewById<TextView>(R.id.tv_title_laporan_list).text = titleText

        rvLaporan = findViewById(R.id.rv_laporan)
        containerEmpty = findViewById(R.id.container_empty)
        filterSemua = findViewById(R.id.filter_semua)
        filterMenunggu = findViewById(R.id.filter_menunggu)
        filterSelesai = findViewById(R.id.filter_selesai)

        rvLaporan.layoutManager = LinearLayoutManager(this)

        filterSemua.setOnClickListener { applyFilter("semua") }
        filterMenunggu.setOnClickListener { applyFilter("menunggu") }
        filterSelesai.setOnClickListener { applyFilter("selesai") }

        loadReports()
    }

    private fun applyFilter(filter: String) {
        currentFilter = filter
        val activeBg = ContextCompat.getDrawable(this, R.drawable.bg_primary_button)
        val inactiveBg = ContextCompat.getDrawable(this, R.drawable.bg_role_card)
        val whiteColor = ContextCompat.getColor(this, R.color.white)
        val blueColor = ContextCompat.getColor(this, R.color.brand_primary)

        filterSemua.background = if (filter == "semua") activeBg else inactiveBg
        filterSemua.setTextColor(if (filter == "semua") whiteColor else blueColor)

        filterMenunggu.background = if (filter == "menunggu") activeBg else inactiveBg
        filterMenunggu.setTextColor(if (filter == "menunggu") whiteColor else blueColor)

        filterSelesai.background = if (filter == "selesai") activeBg else inactiveBg
        filterSelesai.setTextColor(if (filter == "selesai") whiteColor else blueColor)

        val filtered = when (filter) {
            "menunggu" -> allLaporan.filter { it.status.lowercase() != "selesai" }
            "selesai" -> allLaporan.filter { it.status.lowercase() == "selesai" }
            else -> allLaporan
        }

        if (filtered.isEmpty()) {
            containerEmpty.visibility = View.VISIBLE
            rvLaporan.visibility = View.GONE
        } else {
            containerEmpty.visibility = View.GONE
            rvLaporan.visibility = View.VISIBLE
            rvLaporan.adapter = LaporanAdapter(filtered)
        }
    }

    private fun loadReports() {
        val apiService = ApiClient.getService(this)
        val role = sessionManager.getRole().lowercase()
        val rtId = if (role == "rt") sessionManager.getRt().toIntOrNull() else null
        val rwId = if (role == "rw") sessionManager.getRw().toIntOrNull() else null

        apiService.getLaporanList(rtId = rtId, rwId = rwId)
            .enqueue(object : Callback<ApiResponse<List<LaporanItem>>> {
                override fun onResponse(
                    call: Call<ApiResponse<List<LaporanItem>>>,
                    response: Response<ApiResponse<List<LaporanItem>>>
                ) {
                    val body = response.body()
                    allLaporan = body?.data ?: emptyList()
                    applyFilter(currentFilter)
                }

                override fun onFailure(call: Call<ApiResponse<List<LaporanItem>>>, t: Throwable) {
                    Toast.makeText(this@LaporanListActivity, "Gagal memuat laporan warga: ${t.localizedMessage}", Toast.LENGTH_SHORT).show()
                }
            })
    }

    private fun handleSelectedHandlingPhoto(uri: Uri) {
        val cursor = contentResolver.query(uri, null, null, null, null)
        var fileName = "penanganan.jpg"
        var fileSize = 0L

        cursor?.use {
            if (it.moveToFirst()) {
                val nameIndex = it.getColumnIndex(OpenableColumns.DISPLAY_NAME)
                val sizeIndex = it.getColumnIndex(OpenableColumns.SIZE)
                if (nameIndex != -1) fileName = it.getString(nameIndex)
                if (sizeIndex != -1) fileSize = it.getLong(sizeIndex)
            }
        }

        val ext = fileName.substringAfterLast('.', "").lowercase()
        val allowed = listOf("pdf", "jpg", "jpeg", "png")
        if (ext.isNotEmpty() && ext !in allowed) {
            Toast.makeText(this, "Format file tidak didukung! Harap unggah PDF, JPG, JPEG, atau PNG.", Toast.LENGTH_SHORT).show()
            return
        }

        if (fileSize > 5 * 1024 * 1024) {
            Toast.makeText(this, "Ukuran file melebihi 5MB! Harap pilih berkas lebih kecil.", Toast.LENGTH_SHORT).show()
            return
        }

        try {
            val inputStream = contentResolver.openInputStream(uri)
            val file = File(cacheDir, "penanganan_" + System.currentTimeMillis() + "_" + fileName)
            val outputStream = FileOutputStream(file)
            inputStream?.copyTo(outputStream)
            inputStream?.close()
            outputStream.close()

            selectedHandlingFile = file
            val sizeKb = if (fileSize > 0) fileSize / 1024 else file.length() / 1024
            tvDialogFileName?.text = "✓ Terlampir: $fileName ($sizeKb KB)"
            tvDialogFileName?.setTextColor(ContextCompat.getColor(this, R.color.brand_primary))
        } catch (e: Exception) {
            Toast.makeText(this, "Gagal memuat foto: ${e.message}", Toast.LENGTH_SHORT).show()
        }
    }

    private fun showTindakLanjutDialog(item: LaporanItem) {
        pendingReportItem = item
        selectedHandlingFile = null

        val dialogView = LayoutInflater.from(this).inflate(R.layout.dialog_penanganan_laporan, null)
        val etCatatan = dialogView.findViewById<TextInputEditText>(R.id.et_catatan_penanganan)
        tvDialogFileName = dialogView.findViewById(R.id.tv_nama_file_penanganan)

        dialogView.findViewById<View>(R.id.btn_pilih_foto_penanganan).setOnClickListener {
            selectHandlingPhotoLauncher.launch("*/*")
        }

        AlertDialog.Builder(this)
            .setView(dialogView)
            .setPositiveButton("Kirim & Selesaikan") { _, _ ->
                val catatan = etCatatan.text?.toString()?.trim() ?: ""
                if (catatan.isBlank()) {
                    Toast.makeText(this, "Harap isi catatan hasil penanganan!", Toast.LENGTH_SHORT).show()
                    return@setPositiveButton
                }
                submitPenanganan(item.id, catatan, selectedHandlingFile)
            }
            .setNegativeButton("Batal", null)
            .show()
    }

    private fun submitPenanganan(laporanId: Int, catatan: String, photoFile: File?) {
        val progress = ProgressDialog(this).apply {
            setMessage("Menyimpan hasil penanganan dan memperbarui status...")
            setCancelable(false)
            show()
        }

        val apiService = ApiClient.getService(this)
        val actionBody = "selesai_penanganan".toRequestBody("text/plain".toMediaTypeOrNull())
        val idBody = laporanId.toString().toRequestBody("text/plain".toMediaTypeOrNull())
        val statusBody = "selesai".toRequestBody("text/plain".toMediaTypeOrNull())
        val catatanBody = catatan.toRequestBody("text/plain".toMediaTypeOrNull())

        var partPhoto: MultipartBody.Part? = null
        photoFile?.let { file ->
            val reqBody = file.asRequestBody("application/octet-stream".toMediaTypeOrNull())
            partPhoto = MultipartBody.Part.createFormData("foto_penanganan", file.name, reqBody)
        }

        apiService.selesaikanLaporan(
            action = actionBody,
            id = idBody,
            status = statusBody,
            tanggapan = catatanBody,
            fotoPenanganan = partPhoto
        ).enqueue(object : Callback<ApiResponse<Map<String, Any>>> {
            override fun onResponse(
                call: Call<ApiResponse<Map<String, Any>>>,
                response: Response<ApiResponse<Map<String, Any>>>
            ) {
                progress.dismiss()
                val body = response.body()
                if (response.isSuccessful && body != null && body.success) {
                    AlertDialog.Builder(this@LaporanListActivity)
                        .setTitle("✅ Laporan Berhasil Ditangani!")
                        .setMessage("Laporan warga telah ditandai 'Selesai' beserta foto bukti penanganan berhasil diunggah.")
                        .setPositiveButton("OK") { _, _ -> loadReports() }
                        .show()
                } else {
                    Toast.makeText(this@LaporanListActivity, body?.message ?: "Gagal memperbarui laporan", Toast.LENGTH_SHORT).show()
                }
            }

            override fun onFailure(call: Call<ApiResponse<Map<String, Any>>>, t: Throwable) {
                progress.dismiss()
                Toast.makeText(this@LaporanListActivity, "Koneksi terputus: ${t.localizedMessage}", Toast.LENGTH_SHORT).show()
            }
        })
    }

    private fun showPhotoDialog(title: String, photoUrl: String?) {
        if (photoUrl.isNullOrBlank()) {
            Toast.makeText(this, "Foto tidak tersedia", Toast.LENGTH_SHORT).show()
            return
        }
        val dialogView = LayoutInflater.from(this).inflate(R.layout.dialog_document_viewer, null)
        val ivPhoto = dialogView.findViewById<ImageView>(R.id.iv_dialog_doc_preview)
        val tvTitle = dialogView.findViewById<TextView>(R.id.tv_dialog_doc_title)
        val pbLoading = dialogView.findViewById<View>(R.id.pb_dialog_doc_loading)
        val btnClose = dialogView.findViewById<View>(R.id.btn_dialog_doc_close)
        tvTitle.text = title

        val dialog = AlertDialog.Builder(this)
            .setView(dialogView)
            .create()

        btnClose.setOnClickListener { dialog.dismiss() }

        val resolvedUrl = if (photoUrl.startsWith("http://") || photoUrl.startsWith("https://")) {
            photoUrl
        } else {
            ApiClient.getBaseUrl(this) + photoUrl.removePrefix("/")
        }

        pbLoading.visibility = View.VISIBLE
        Thread {
            try {
                val url = java.net.URL(resolvedUrl)
                val conn = url.openConnection() as java.net.HttpURLConnection
                conn.connectTimeout = 6000
                conn.readTimeout = 6000
                conn.instanceFollowRedirects = true
                if (conn.responseCode == 200) {
                    val bmp = android.graphics.BitmapFactory.decodeStream(conn.inputStream)
                    runOnUiThread {
                        pbLoading.visibility = View.GONE
                        ivPhoto.setImageBitmap(bmp)
                    }
                } else {
                    runOnUiThread { pbLoading.visibility = View.GONE }
                }
            } catch (e: Exception) {
                runOnUiThread { pbLoading.visibility = View.GONE }
            }
        }.start()

        dialog.show()
    }

    // Inner Adapter Class
    inner class LaporanAdapter(private val list: List<LaporanItem>) :
        RecyclerView.Adapter<LaporanAdapter.ViewHolder>() {

        inner class ViewHolder(view: View) : RecyclerView.ViewHolder(view) {
            val tvKategori: TextView = view.findViewById(R.id.tv_kategori_badge)
            val tvTanggal: TextView = view.findViewById(R.id.tv_tanggal_laporan)
            val tvStatus: TextView = view.findViewById(R.id.tv_status_badge)
            val tvJudul: TextView = view.findViewById(R.id.tv_judul_laporan)
            val tvPelapor: TextView = view.findViewById(R.id.tv_pelapor_info)
            val tvLokasi: TextView = view.findViewById(R.id.tv_lokasi_laporan)
            val tvDeskripsi: TextView = view.findViewById(R.id.tv_deskripsi_laporan)
            val containerBuktiWarga: View = view.findViewById(R.id.container_bukti_warga)
            val tvBtnLihatFotoBukti: View = view.findViewById(R.id.tv_btn_lihat_foto_bukti)
            val containerHasilPenanganan: View = view.findViewById(R.id.container_hasil_penanganan)
            val tvCatatanPenanganan: TextView = view.findViewById(R.id.tv_catatan_penanganan)
            val tvBtnLihatFotoPenanganan: View = view.findViewById(R.id.tv_btn_lihat_foto_penanganan)
            val btnActionTindakLanjuti: MaterialButton = view.findViewById(R.id.btn_action_tindak_lanjuti)
        }

        override fun onCreateViewHolder(parent: ViewGroup, viewType: Int): ViewHolder {
            val view = LayoutInflater.from(parent.context).inflate(R.layout.item_laporan_petugas, parent, false)
            return ViewHolder(view)
        }

        override fun onBindViewHolder(holder: ViewHolder, position: Int) {
            val item = list[position]
            holder.tvKategori.text = item.kategori
            holder.tvTanggal.text = item.createdAt
            holder.tvJudul.text = item.judul
            holder.tvPelapor.text = "Pelapor: ${item.namaLengkap ?: "Warga"} (NIK: ${item.nik ?: "-"})"
            holder.tvLokasi.text = "📍 Lokasi: ${item.lokasi ?: "Wilayah RT"}"
            holder.tvDeskripsi.text = item.deskripsi

            val isSelesai = item.status.lowercase() == "selesai"
            if (isSelesai) {
                holder.tvStatus.text = "Selesai"
                holder.tvStatus.setTextColor(ContextCompat.getColor(this@LaporanListActivity, R.color.status_success))
                holder.btnActionTindakLanjuti.visibility = View.GONE
                holder.containerHasilPenanganan.visibility = View.VISIBLE
                holder.tvCatatanPenanganan.text = item.tanggapanPetugas ?: "Laporan telah selesai ditangani oleh petugas setempat."

                if (!item.fotoPenangananUrl.isNullOrBlank()) {
                    holder.tvBtnLihatFotoPenanganan.visibility = View.VISIBLE
                    holder.tvBtnLihatFotoPenanganan.setOnClickListener {
                        showPhotoDialog("Foto Penanganan Petugas", item.fotoPenangananUrl)
                    }
                } else {
                    holder.tvBtnLihatFotoPenanganan.visibility = View.GONE
                }
            } else {
                holder.tvStatus.text = "Perlu Tindakan"
                holder.tvStatus.setTextColor(ContextCompat.getColor(this@LaporanListActivity, R.color.status_pending))
                holder.btnActionTindakLanjuti.visibility = View.VISIBLE
                holder.containerHasilPenanganan.visibility = View.GONE

                holder.btnActionTindakLanjuti.setOnClickListener {
                    showTindakLanjutDialog(item)
                }
            }

            if (!item.fotoBuktiUrl.isNullOrBlank()) {
                holder.containerBuktiWarga.visibility = View.VISIBLE
                holder.tvBtnLihatFotoBukti.setOnClickListener {
                    showPhotoDialog("Foto Bukti Masalah Warga", item.fotoBuktiUrl)
                }
            } else {
                holder.containerBuktiWarga.visibility = View.GONE
            }
        }

        override fun getItemCount() = list.size
    }
}