package com.example.sipantas.ui

import android.app.ProgressDialog
import android.net.Uri
import android.os.Bundle
import android.provider.OpenableColumns
import android.view.LayoutInflater
import android.view.View
import android.view.ViewGroup
import android.widget.ArrayAdapter
import android.widget.AutoCompleteTextView
import android.widget.TextView
import android.widget.Toast
import androidx.activity.result.contract.ActivityResultContracts
import androidx.appcompat.app.AlertDialog
import androidx.core.content.ContextCompat
import androidx.fragment.app.Fragment
import com.example.sipantas.R
import com.example.sipantas.data.ApiResponse
import com.example.sipantas.data.SessionManager
import com.example.sipantas.data.WilayahItem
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

class PindahDomisiliFragment : Fragment() {

    private lateinit var sessionManager: SessionManager
    private var selectedDocFile: File? = null
    private lateinit var tvDocStatus: TextView
    private lateinit var tvWilayahInfo: TextView
    private lateinit var ddKelurahan: AutoCompleteTextView
    private lateinit var ddRw: AutoCompleteTextView
    private lateinit var ddRt: AutoCompleteTextView

    private var activeRwList: List<WilayahItem> = emptyList()
    private var activeRtList: List<WilayahItem> = emptyList()
    private var selectedRw: WilayahItem? = null
    private var selectedRt: WilayahItem? = null

    private val pickDocLauncher = registerForActivityResult(ActivityResultContracts.GetContent()) { uri: Uri? ->
        if (uri != null) {
            handleSelectedDocument(uri)
        }
    }

    override fun onCreateView(
        inflater: LayoutInflater,
        container: ViewGroup?,
        savedInstanceState: Bundle?
    ): View? {
        return inflater.inflate(R.layout.fragment_pindah_domisili, container, false)
    }

    override fun onViewCreated(view: View, savedInstanceState: Bundle?) {
        super.onViewCreated(view, savedInstanceState)
        val ctx = requireContext()
        sessionManager = SessionManager(ctx)

        val tvCurrent = view.findViewById<TextView>(R.id.tv_pindah_current_address)
        val rtNow = sessionManager.getRt().ifBlank { "-" }
        val rwNow = sessionManager.getRw().ifBlank { "-" }
        val kelNow = sessionManager.getKelurahan().ifBlank { "Kelurahan Laikang" }
        val kecNow = sessionManager.getKecamatan().ifBlank { "Kecamatan Biringkanaya" }
        tvCurrent.text = "Domisili Saat Ini: RT $rtNow / RW $rwNow, $kelNow, $kecNow (${sessionManager.getKota()})"

        ddKelurahan = view.findViewById(R.id.dd_pindah_kelurahan)
        ddRw = view.findViewById(R.id.dd_pindah_rw)
        ddRt = view.findViewById(R.id.dd_pindah_rt)
        tvWilayahInfo = view.findViewById(R.id.tv_pindah_wilayah_info)
        val etJalan = view.findViewById<TextInputEditText>(R.id.et_pindah_alamat_jalan)
        val etAlasan = view.findViewById<TextInputEditText>(R.id.et_pindah_alasan)
        tvDocStatus = view.findViewById(R.id.tv_doc_pindah_status)

        // Khusus tahap ini hanya tersedia Kelurahan Laikang
        val kelurahanOptions = listOf("Kelurahan Laikang")
        ddKelurahan.setAdapter(ArrayAdapter(ctx, android.R.layout.simple_dropdown_item_1line, kelurahanOptions))
        ddKelurahan.setText(kelurahanOptions.first(), false)

        ddRw.setOnItemClickListener { _, _, position, _ ->
            if (position in activeRwList.indices) {
                selectedRw = activeRwList[position]
                selectedRt = null
                ddRt.setText("", false)
                loadActiveRt(selectedRw!!.id)
            }
        }

        ddRt.setOnItemClickListener { _, _, position, _ ->
            if (position in activeRtList.indices) {
                selectedRt = activeRtList[position]
            }
        }

        loadActiveRw()

        view.findViewById<MaterialButton>(R.id.btn_pick_doc_pindah).setOnClickListener {
            pickDocLauncher.launch("*/*")
        }

        view.findViewById<MaterialButton>(R.id.btn_batal_pindah).setOnClickListener {
            requireActivity().finish()
        }

        view.findViewById<MaterialButton>(R.id.btn_kirim_pindah).setOnClickListener {
            val jalan = etJalan.text?.toString()?.trim() ?: ""
            val alasan = etAlasan.text?.toString()?.trim() ?: ""
            val rwNomor = selectedRw?.nomorRw?.trim() ?: ""
            val rtNomor = selectedRt?.nomorRt?.trim() ?: ""
            val kelurahan = "Laikang"
            val kecamatan = "Biringkanaya"
            val kota = "Makassar"
            val provinsi = "Sulawesi Selatan"

            if (rwNomor.isBlank()) {
                Toast.makeText(ctx, "Pilih RW tujuan yang tersedia terlebih dahulu.", Toast.LENGTH_SHORT).show()
                return@setOnClickListener
            }
            if (rtNomor.isBlank()) {
                Toast.makeText(ctx, "Pilih RT tujuan yang tersedia terlebih dahulu.", Toast.LENGTH_SHORT).show()
                return@setOnClickListener
            }
            if (jalan.isBlank()) {
                etJalan.error = "Alamat lengkap tempat tinggal baru wajib diisi"
                return@setOnClickListener
            }
            if (alasan.isBlank()) {
                etAlasan.error = "Alasan pindah wajib diisi"
                return@setOnClickListener
            }

            submitPindahDomisili(jalan, rtNomor, rwNomor, kelurahan, kecamatan, kota, provinsi, alasan)
        }
    }

    private fun loadActiveRw() {
        val ctx = context ?: return
        tvWilayahInfo.text = "Memuat daftar RW yang sudah memiliki akun aktif..."
        ApiClient.getService(ctx).getWilayah(type = "rw", onlyActiveAccounts = 1)
            .enqueue(object : Callback<ApiResponse<List<WilayahItem>>> {
                override fun onResponse(
                    call: Call<ApiResponse<List<WilayahItem>>>,
                    response: Response<ApiResponse<List<WilayahItem>>>
                ) {
                    if (!isAdded) return
                    val items = response.body()?.data.orEmpty()
                    activeRwList = items
                    if (items.isEmpty()) {
                        selectedRw = null
                        ddRw.setAdapter(ArrayAdapter(ctx, android.R.layout.simple_dropdown_item_1line, emptyList<String>()))
                        ddRw.setText("", false)
                        tvWilayahInfo.text = "Belum ada akun RW aktif di Kelurahan Laikang."
                        return
                    }
                    val labels = items.map { "RW ${it.nomorRw ?: it.id}" }
                    ddRw.setAdapter(ArrayAdapter(ctx, android.R.layout.simple_dropdown_item_1line, labels))
                    selectedRw = items.first()
                    ddRw.setText(labels.first(), false)
                    loadActiveRt(selectedRw!!.id)
                }

                override fun onFailure(call: Call<ApiResponse<List<WilayahItem>>>, t: Throwable) {
                    if (!isAdded) return
                    tvWilayahInfo.text = "Gagal memuat daftar RW aktif: ${t.localizedMessage}"
                }
            })
    }

    private fun loadActiveRt(rwId: Int) {
        val ctx = context ?: return
        tvWilayahInfo.text = "Memuat daftar RT aktif..."
        ApiClient.getService(ctx).getWilayah(type = "rt", rwId = rwId, onlyActiveAccounts = 1)
            .enqueue(object : Callback<ApiResponse<List<WilayahItem>>> {
                override fun onResponse(
                    call: Call<ApiResponse<List<WilayahItem>>>,
                    response: Response<ApiResponse<List<WilayahItem>>>
                ) {
                    if (!isAdded) return
                    val items = response.body()?.data.orEmpty()
                    activeRtList = items
                    if (items.isEmpty()) {
                        selectedRt = null
                        ddRt.setAdapter(ArrayAdapter(ctx, android.R.layout.simple_dropdown_item_1line, emptyList<String>()))
                        ddRt.setText("", false)
                        tvWilayahInfo.text = "Belum ada akun RT aktif di RW ini."
                        return
                    }
                    val labels = items.map { "RT ${it.nomorRt ?: it.id}" }
                    ddRt.setAdapter(ArrayAdapter(ctx, android.R.layout.simple_dropdown_item_1line, labels))
                    selectedRt = items.first()
                    ddRt.setText(labels.first(), false)
                    tvWilayahInfo.text = "Hanya menampilkan RW & RT yang sudah memiliki akun aktif."
                }

                override fun onFailure(call: Call<ApiResponse<List<WilayahItem>>>, t: Throwable) {
                    if (!isAdded) return
                    tvWilayahInfo.text = "Gagal memuat daftar RT aktif: ${t.localizedMessage}"
                }
            })
    }

    private fun handleSelectedDocument(uri: Uri) {
        val ctx = requireContext()
        var fileName = "dokumen_pindah"
        var fileSize = 0L

        ctx.contentResolver.query(uri, null, null, null, null)?.use { cursor ->
            if (cursor.moveToFirst()) {
                val nameIdx = cursor.getColumnIndex(OpenableColumns.DISPLAY_NAME)
                val sizeIdx = cursor.getColumnIndex(OpenableColumns.SIZE)
                if (nameIdx != -1) fileName = cursor.getString(nameIdx)
                if (sizeIdx != -1) fileSize = cursor.getLong(sizeIdx)
            }
        }

        val ext = fileName.substringAfterLast('.', "").lowercase()
        if (ext.isNotEmpty() && ext !in listOf("pdf", "jpg", "jpeg", "png")) {
            Toast.makeText(ctx, "Format file harus PDF, JPG, JPEG, atau PNG!", Toast.LENGTH_SHORT).show()
            return
        }

        if (fileSize > 5 * 1024 * 1024) {
            Toast.makeText(ctx, "Ukuran file maksimal 5MB!", Toast.LENGTH_SHORT).show()
            return
        }

        try {
            val inputStream = ctx.contentResolver.openInputStream(uri)
            val file = File(ctx.cacheDir, "pindah_${System.currentTimeMillis()}_$fileName")
            val outputStream = FileOutputStream(file)
            inputStream?.copyTo(outputStream)
            inputStream?.close()
            outputStream.close()

            val actualSize = if (fileSize > 0) fileSize else file.length()
            if (actualSize > 5 * 1024 * 1024) {
                file.delete()
                Toast.makeText(ctx, "Ukuran file maksimal 5MB!", Toast.LENGTH_SHORT).show()
                return
            }

            selectedDocFile = file
            tvDocStatus.text = "✓ Berkas terpilih: $fileName (${actualSize / 1024} KB)"
            tvDocStatus.setTextColor(ContextCompat.getColor(ctx, R.color.status_success))
        } catch (e: Exception) {
            Toast.makeText(ctx, "Gagal membaca berkas: ${e.localizedMessage}", Toast.LENGTH_SHORT).show()
        }
    }

    private fun submitPindahDomisili(
        jalan: String,
        rt: String,
        rw: String,
        kelurahan: String,
        kecamatan: String,
        kota: String,
        provinsi: String,
        alasan: String
    ) {
        val ctx = requireContext()
        val userId = sessionManager.getUserId()
        if (userId <= 0) {
            Toast.makeText(ctx, "Sesi akun tidak valid, silakan login ulang.", Toast.LENGTH_LONG).show()
            return
        }

        val progressDialog = ProgressDialog(ctx).apply {
            setMessage("Mengirim laporan pindah domisili ke Ketua RT...")
            setCancelable(false)
            show()
        }

        val textMedia = "text/plain".toMediaTypeOrNull()
        var partDoc: MultipartBody.Part? = null
        selectedDocFile?.let { file ->
            val reqBody = file.asRequestBody("application/octet-stream".toMediaTypeOrNull())
            partDoc = MultipartBody.Part.createFormData("dokumen_pendukung", file.name, reqBody)
        }

        val apiService = ApiClient.getService(ctx)
        apiService.ajukanPindahMultipart(
            action = "ajukan_pindah".toRequestBody(textMedia),
            userId = userId.toString().toRequestBody(textMedia),
            alamatJalan = jalan.toRequestBody(textMedia),
            rtTujuan = rt.toRequestBody(textMedia),
            rwTujuan = rw.toRequestBody(textMedia),
            kelurahanTujuan = kelurahan.toRequestBody(textMedia),
            kecamatanTujuan = kecamatan.toRequestBody(textMedia),
            kotaTujuan = kota.toRequestBody(textMedia),
            provinsiTujuan = provinsi.toRequestBody(textMedia),
            alasanPindah = alasan.toRequestBody(textMedia),
            dokumenPendukung = partDoc
        ).enqueue(object : Callback<ApiResponse<Map<String, Any>>> {
            override fun onResponse(
                call: Call<ApiResponse<Map<String, Any>>>,
                response: Response<ApiResponse<Map<String, Any>>>
            ) {
                if (!isAdded) return
                progressDialog.dismiss()
                val body = response.body()
                if (response.isSuccessful && body != null && body.success) {
                    sessionManager.updateUserStatus("proses_pindah")
                    AlertDialog.Builder(ctx)
                        .setTitle("✅ Laporan Pindah Domisili Terkirim")
                        .setMessage("Permohonan pindah domisili ke RT $rt / RW $rw, Kel. $kelurahan, Kec. $kecamatan, $kota, Prov. $provinsi telah dikirim ke Ketua RT.\n\nSetelah disetujui hingga Kelurahan, alamat dan wilayah akun Anda akan otomatis berpindah tanpa perlu mendaftar ulang.")
                        .setPositiveButton("Selesai") { _, _ ->
                            activity?.finish()
                        }
                        .setCancelable(false)
                        .show()
                } else {
                    val rawErr = try {
                        response.errorBody()?.string()
                    } catch (_: Exception) {
                        null
                    }
                    val parsedErr = try {
                        if (!rawErr.isNullOrBlank()) {
                            org.json.JSONObject(rawErr).optString("message")
                        } else null
                    } catch (_: Exception) {
                        null
                    }
                    val errMsg = body?.message
                        ?: parsedErr?.takeIf { it.isNotBlank() }
                        ?: "Gagal mengirim permohonan pindah domisili (HTTP ${response.code()})"
                    AlertDialog.Builder(ctx)
                        .setTitle("Gagal Mengirim")
                        .setMessage(errMsg)
                        .setPositiveButton("Tutup", null)
                        .show()
                }
            }

            override fun onFailure(call: Call<ApiResponse<Map<String, Any>>>, t: Throwable) {
                if (!isAdded) return
                progressDialog.dismiss()
                AlertDialog.Builder(ctx)
                    .setTitle("Koneksi Gagal")
                    .setMessage("Tidak dapat terhubung ke server.\n\nDetail: ${t.localizedMessage}")
                    .setPositiveButton("Tutup", null)
                    .show()
            }
        })
    }
}
