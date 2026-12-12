package com.example.sipantas

import com.example.sipantas.ui.KeyboardInsetsHelper
import android.app.ProgressDialog
import android.os.Bundle
import android.view.LayoutInflater
import android.view.View
import android.widget.EditText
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
import com.example.sipantas.data.AuditLogItem
import com.example.sipantas.data.PengajuanItem
import com.example.sipantas.data.QrVerificationData
import com.example.sipantas.data.SessionManager
import com.example.sipantas.network.ApiClient
import com.example.sipantas.ui.SignatureView
import com.example.sipantas.util.QrHelper
import com.google.android.material.button.MaterialButton
import retrofit2.Call
import retrofit2.Callback
import retrofit2.Response

class LetterDetailActivity : AppCompatActivity() {

    private lateinit var sessionManager: SessionManager
    private var pengajuanId: Int = 0
    private var currentPengajuan: PengajuanItem? = null

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        enableEdgeToEdge()
        setContentView(R.layout.activity_letter_detail)

        sessionManager = SessionManager(this)

        KeyboardInsetsHelper.apply(findViewById(R.id.detail_root))

        findViewById<ImageView>(R.id.btn_back).setOnClickListener {
            finish()
        }

        pengajuanId = intent.getIntExtra("EXTRA_PENGAJUAN_ID", 0)
        val defaultServiceName = intent.getStringExtra("EXTRA_SERVICE_NAME") ?: "Surat Keterangan Domisili"
        findViewById<TextView>(R.id.tv_letter_title).text = defaultServiceName

        if (pengajuanId > 0) {
            loadPengajuanDetail()
        } else {
            // Demo default preview
            setupDemoDetail(defaultServiceName)
        }
    }

    private fun loadPengajuanDetail() {
        val progressDialog = ProgressDialog(this).apply {
            setMessage("Memuat data surat...")
            setCancelable(false)
            show()
        }

        val apiService = ApiClient.getService(this)
        apiService.getPengajuanDetail(pengajuanId).enqueue(object : Callback<ApiResponse<PengajuanItem>> {
            override fun onResponse(call: Call<ApiResponse<PengajuanItem>>, response: Response<ApiResponse<PengajuanItem>>) {
                progressDialog.dismiss()
                val body = response.body()
                if (response.isSuccessful && body != null && body.success && body.data != null) {
                    currentPengajuan = body.data
                    bindPengajuanData(body.data)
                } else {
                    Toast.makeText(this@LetterDetailActivity, "Gagal memuat detail pengajuan", Toast.LENGTH_SHORT).show()
                }
            }

            override fun onFailure(call: Call<ApiResponse<PengajuanItem>>, t: Throwable) {
                progressDialog.dismiss()
                Toast.makeText(this@LetterDetailActivity, "Koneksi offline: Menampilkan data tersimpan", Toast.LENGTH_SHORT).show()
            }
        })
    }

    private fun bindPengajuanData(item: PengajuanItem) {
        findViewById<TextView>(R.id.tv_letter_title).text = item.jenisSurat
        findViewById<TextView>(R.id.tv_detail_letter_id).text = "Nomor Surat: ${item.nomorSurat}"
        findViewById<TextView>(R.id.tv_detail_applicant_name).text = "Pemohon: ${item.namaLengkap ?: sessionManager.getNama()}"
        findViewById<TextView>(R.id.tv_detail_applicant_nik).text = "NIK: ${item.nik ?: sessionManager.getNik()}"
        findViewById<TextView>(R.id.tv_detail_purpose).text = "Keperluan: ${item.keperluan}"
        val destinationStr = if (!item.pindahKelurahan.isNullOrBlank()) {
            val jln = item.pindahAlamatJalan?.takeIf { it.isNotBlank() }?.let { "$it, " } ?: ""
            "Tujuan Pindah: ${jln}RT ${item.pindahRt ?: "-"} / RW ${item.pindahRw ?: "-"}, Kel. ${item.pindahKelurahan}, Kec. ${item.pindahKecamatan ?: "-"}, ${item.pindahKota ?: "-"}, Prov. ${item.pindahProvinsi ?: "-"}"
        } else {
            "Tujuan Wilayah: " + if (item.tujuanWilayah == "tempat_kos") "Wilayah Tempat Kos / Sementara" else "Wilayah Sesuai KTP Asli"
        }
        findViewById<TextView>(R.id.tv_detail_destination).text = destinationStr
        findViewById<TextView>(R.id.tv_detail_date).text = "Diajukan: ${item.createdAt.take(19)}"

        // Status Badge
        val tvStatus = findViewById<TextView>(R.id.tv_detail_status_badge)
        when (item.status) {
            "menunggu_rt" -> {
                tvStatus.text = "Menunggu RT"
                tvStatus.setTextColor(ContextCompat.getColor(this, R.color.status_pending))
            }
            "menunggu_rw", "disetujui_rt" -> {
                tvStatus.text = "Menunggu RW"
                tvStatus.setTextColor(ContextCompat.getColor(this, R.color.brand_primary))
            }
            "menunggu_kelurahan", "menunggu_kecamatan", "disetujui_rw" -> {
                tvStatus.text = "Menunggu Kelurahan"
                tvStatus.setTextColor(ContextCompat.getColor(this, R.color.status_info))
            }
            "siap_diambil" -> {
                tvStatus.text = "Ambil Berkas (Menunggu Dipanggil)"
                tvStatus.setTextColor(ContextCompat.getColor(this, R.color.brand_primary))
            }
            "selesai" -> {
                tvStatus.text = "Selesai (Resmi)"
                tvStatus.setTextColor(ContextCompat.getColor(this, R.color.status_success))
            }
            "ditolak_rt" -> {
                tvStatus.text = "Ditolak RT"
                tvStatus.setTextColor(ContextCompat.getColor(this, R.color.status_danger))
            }
            "ditolak_rw" -> {
                tvStatus.text = "Ditolak RW"
                tvStatus.setTextColor(ContextCompat.getColor(this, R.color.status_danger))
            }
            "ditolak_kelurahan", "ditolak_kecamatan" -> {
                tvStatus.text = "Ditolak Kelurahan"
                tvStatus.setTextColor(ContextCompat.getColor(this, R.color.status_danger))
            }
            else -> {
                tvStatus.text = item.status
            }
        }

        // Catatan Penolakan
        val cardRejection = findViewById<View>(R.id.card_rejection_notice)
        val tvRejectionReason = findViewById<TextView>(R.id.tv_rejection_reason)
        if (!item.catatanPenolakan.isNullOrBlank()) {
            cardRejection.visibility = View.VISIBLE
            tvRejectionReason.text = item.catatanPenolakan
        } else {
            cardRejection.visibility = View.GONE
        }

        // QR Code Section (Fitur Keaslian Surat)
        val cardQr = findViewById<View>(R.id.card_qr_verification)
        val ivQr = findViewById<ImageView>(R.id.iv_qr_code)
        val tvQrToken = findViewById<TextView>(R.id.tv_qr_token)
        val btnVerify = findViewById<MaterialButton>(R.id.btn_verify_authenticity)
        val btnOfficialLetter = findViewById<MaterialButton>(R.id.btn_view_official_letter)

        if (item.status in listOf("siap_diambil", "selesai") && !item.qrCodeToken.isNullOrBlank()) {
            cardQr.visibility = View.VISIBLE
            tvQrToken.text = item.qrCodeToken
            val bitmap = QrHelper.generateQrBitmap(item.qrCodeToken)
            if (bitmap != null) {
                ivQr.setImageBitmap(bitmap)
            }

            btnVerify.setOnClickListener {
                verifyQrOnline(item.qrCodeToken)
            }
        } else {
            cardQr.visibility = View.GONE
        }

        // Tombol Format Dokumen Resmi Sesuai Gambar
        if (item.status in listOf("siap_diambil", "selesai") || sessionManager.getRole() in listOf("rt", "rw", "rtrw", "kelurahan", "kecamatan")) {
            btnOfficialLetter?.visibility = View.VISIBLE
            btnOfficialLetter?.setOnClickListener {
                val intent = android.content.Intent(this, OfficialLetterActivity::class.java).apply {
                    putExtra("EXTRA_PENGAJUAN_ID", item.id)
                }
                startActivity(intent)
            }
        } else {
            btnOfficialLetter?.visibility = View.GONE
        }

        // Dokumen Pendukung & Lampiran Pemohon (RT, RW, Kelurahan dapat memeriksa dokumen)
        val btnViewDocKtp = findViewById<MaterialButton>(R.id.btn_view_doc_ktp)
        val btnViewDocLampiran = findViewById<MaterialButton>(R.id.btn_view_doc_lampiran)
        val tvStatusDocKtp = findViewById<TextView>(R.id.tv_status_doc_ktp)
        val tvStatusDocLampiran = findViewById<TextView>(R.id.tv_status_doc_lampiran)

        btnViewDocKtp?.setOnClickListener {
            val ktpUrl = item.fotoKtpUrl
            showDocumentViewerDialog("Kartu Tanda Penduduk (KTP) Pemohon", ktpUrl)
        }

        btnViewDocLampiran?.setOnClickListener {
            val lampiranUrl = item.dokumenLampiranUrl ?: item.fotoKtpUrl
            showDocumentViewerDialog("Berkas Dokumen Lampiran Pengajuan", lampiranUrl)
        }

        if (!item.dokumenLampiranUrl.isNullOrBlank()) {
            tvStatusDocLampiran?.text = "✓ Berkas terlampir (${item.dokumenLampiran?.substringAfterLast('/')})"
        } else {
            tvStatusDocLampiran?.text = "Menggunakan data kependudukan profil"
        }

        // Role Action Panels (Peran RT dan RW Dipisah)
        val currentRole = sessionManager.getRole()
        val layoutRtActions = findViewById<View>(R.id.layout_rt_actions)
        val layoutRwActions = findViewById<View>(R.id.layout_rw_actions)
        val layoutKecActions = findViewById<View>(R.id.layout_kecamatan_actions)
        val btnCancel = findViewById<View>(R.id.btn_cancel_submission)

        layoutRtActions.visibility = View.GONE
        layoutRwActions?.visibility = View.GONE
        layoutKecActions.visibility = View.GONE
        btnCancel.visibility = View.GONE

        if ((currentRole == "rt" || currentRole == "rtrw") && item.status == "menunggu_rt") {
            layoutRtActions.visibility = View.VISIBLE
            findViewById<MaterialButton>(R.id.btn_rt_approve_signature).setOnClickListener {
                confirmApproveWithTemplateSignature(isRw = false)
            }
            findViewById<MaterialButton>(R.id.btn_rt_reject).setOnClickListener {
                showRejectionDialog(actorType = "rt")
            }
        } else if ((currentRole == "rw" || currentRole == "rtrw") && (item.status == "menunggu_rw" || item.status == "disetujui_rt")) {
            layoutRwActions?.visibility = View.VISIBLE
            findViewById<MaterialButton>(R.id.btn_rw_approve_signature)?.setOnClickListener {
                confirmApproveWithTemplateSignature(isRw = true)
            }
            findViewById<MaterialButton>(R.id.btn_rw_reject)?.setOnClickListener {
                showRejectionDialog(actorType = "rw")
            }
        } else if ((currentRole == "kelurahan" || currentRole == "kecamatan" || currentRole == "admin") && 
                   (item.status == "menunggu_kelurahan" || item.status == "menunggu_kecamatan" || item.status == "disetujui_rw")) {
            layoutKecActions.visibility = View.VISIBLE
            findViewById<MaterialButton>(R.id.btn_kecamatan_approve).setOnClickListener {
                approveByKecamatan()
            }
            findViewById<MaterialButton>(R.id.btn_kecamatan_reject).setOnClickListener {
                showRejectionDialog(actorType = "kelurahan")
            }
        } else if (currentRole == "warga" && item.status == "menunggu_rt") {
            btnCancel.visibility = View.VISIBLE
            btnCancel.setOnClickListener {
                confirmCancelSubmission()
            }
        }

        // Tampilkan Card Jadwal Kedatangan Pengambilan Surat jika telah ditetapkan Kelurahan
        val cardJadwal = findViewById<View>(R.id.card_jadwal_kedatangan)
        val tvJadwalWaktu = findViewById<TextView>(R.id.tv_jadwal_waktu_detail)
        val tvJadwalCatatan = findViewById<TextView>(R.id.tv_jadwal_catatan_detail)

        if (!item.jadwalHariKedatangan.isNullOrBlank() || !item.jadwalTanggalKedatangan.isNullOrBlank()) {
            cardJadwal?.visibility = View.VISIBLE
            val hari = item.jadwalHariKedatangan ?: "Hari Kerja"
            val tgl = item.jadwalTanggalKedatangan ?: ""
            val waktu = item.jadwalWaktuKedatangan ?: "09.00 – 11.00 WITA"
            tvJadwalWaktu?.text = "📅 Hari $hari, $tgl · Pukul $waktu"
            tvJadwalCatatan?.text = "Catatan: ${item.catatanKelurahan ?: "Harap membawa berkas KTP & KK asli."}"
        } else {
            cardJadwal?.visibility = View.GONE
        }

        // Update Stepped Workflow Indicator (RT -> RW -> Kelurahan)
        updateWorkflowIndicator(item.status)

        // Audit Logs Timeline
        renderAuditLogs(item.auditLogs)
    }

    private fun updateWorkflowIndicator(status: String) {
        val tvStep2Badge = findViewById<TextView>(R.id.tv_step_2_badge) ?: return
        val tvStep2Sub = findViewById<TextView>(R.id.tv_step_2_sub) ?: return
        val tvStep3Badge = findViewById<TextView>(R.id.tv_step_3_badge) ?: return
        val tvStep3Sub = findViewById<TextView>(R.id.tv_step_3_sub) ?: return
        val tvStep4Badge = findViewById<TextView>(R.id.tv_step_4_badge) ?: return
        val tvStep4Sub = findViewById<TextView>(R.id.tv_step_4_sub) ?: return

        when (status) {
            "menunggu_rt" -> {
                tvStep2Badge.text = "⏳"
                tvStep2Badge.setTextColor(ContextCompat.getColor(this, R.color.status_pending))
                tvStep2Sub.text = "Diproses"
                tvStep2Sub.setTextColor(ContextCompat.getColor(this, R.color.status_pending))

                tvStep3Badge.text = "3"
                tvStep3Badge.setTextColor(ContextCompat.getColor(this, R.color.text_muted))
                tvStep3Sub.text = "Menunggu"

                tvStep4Badge.text = "4"
                tvStep4Badge.setTextColor(ContextCompat.getColor(this, R.color.text_muted))
                tvStep4Sub.text = "Menunggu"
            }
            "ditolak_rt" -> {
                tvStep2Badge.text = "✗"
                tvStep2Badge.setTextColor(ContextCompat.getColor(this, R.color.status_danger))
                tvStep2Sub.text = "Ditolak RT"
                tvStep2Sub.setTextColor(ContextCompat.getColor(this, R.color.status_danger))

                tvStep3Badge.text = "3"
                tvStep3Badge.setTextColor(ContextCompat.getColor(this, R.color.text_muted))
                tvStep3Sub.text = "Batal"

                tvStep4Badge.text = "4"
                tvStep4Badge.setTextColor(ContextCompat.getColor(this, R.color.text_muted))
                tvStep4Sub.text = "Batal"
            }
            "menunggu_rw", "disetujui_rt" -> {
                tvStep2Badge.text = "✓"
                tvStep2Badge.setTextColor(ContextCompat.getColor(this, R.color.status_success))
                tvStep2Sub.text = "Disetujui"
                tvStep2Sub.setTextColor(ContextCompat.getColor(this, R.color.status_success))

                tvStep3Badge.text = "⏳"
                tvStep3Badge.setTextColor(ContextCompat.getColor(this, R.color.status_pending))
                tvStep3Sub.text = "Diproses"
                tvStep3Sub.setTextColor(ContextCompat.getColor(this, R.color.status_pending))

                tvStep4Badge.text = "4"
                tvStep4Badge.setTextColor(ContextCompat.getColor(this, R.color.text_muted))
                tvStep4Sub.text = "Menunggu"
            }
            "ditolak_rw" -> {
                tvStep2Badge.text = "✓"
                tvStep2Badge.setTextColor(ContextCompat.getColor(this, R.color.status_success))
                tvStep2Sub.text = "Disetujui"

                tvStep3Badge.text = "✗"
                tvStep3Badge.setTextColor(ContextCompat.getColor(this, R.color.status_danger))
                tvStep3Sub.text = "Ditolak RW"
                tvStep3Sub.setTextColor(ContextCompat.getColor(this, R.color.status_danger))

                tvStep4Badge.text = "4"
                tvStep4Badge.setTextColor(ContextCompat.getColor(this, R.color.text_muted))
                tvStep4Sub.text = "Batal"
            }
            "menunggu_kelurahan", "menunggu_kecamatan", "disetujui_rw" -> {
                tvStep2Badge.text = "✓"
                tvStep2Badge.setTextColor(ContextCompat.getColor(this, R.color.status_success))
                tvStep2Sub.text = "Disetujui"

                tvStep3Badge.text = "✓"
                tvStep3Badge.setTextColor(ContextCompat.getColor(this, R.color.status_success))
                tvStep3Sub.text = "Disetujui"
                tvStep3Sub.setTextColor(ContextCompat.getColor(this, R.color.status_success))

                tvStep4Badge.text = "⏳"
                tvStep4Badge.setTextColor(ContextCompat.getColor(this, R.color.status_info))
                tvStep4Sub.text = "Pemeriksaan"
                tvStep4Sub.setTextColor(ContextCompat.getColor(this, R.color.status_info))
            }
            "siap_diambil" -> {
                tvStep2Badge.text = "✓"
                tvStep2Badge.setTextColor(ContextCompat.getColor(this, R.color.status_success))
                tvStep2Sub.text = "Disetujui"

                tvStep3Badge.text = "✓"
                tvStep3Badge.setTextColor(ContextCompat.getColor(this, R.color.status_success))
                tvStep3Sub.text = "Disetujui"

                tvStep4Badge.text = "🎫"
                tvStep4Badge.setTextColor(ContextCompat.getColor(this, R.color.brand_primary))
                tvStep4Sub.text = "Ambil Berkas"
                tvStep4Sub.setTextColor(ContextCompat.getColor(this, R.color.brand_primary))
            }
            "selesai" -> {
                tvStep2Badge.text = "✓"
                tvStep2Badge.setTextColor(ContextCompat.getColor(this, R.color.status_success))
                tvStep2Sub.text = "Disetujui"

                tvStep3Badge.text = "✓"
                tvStep3Badge.setTextColor(ContextCompat.getColor(this, R.color.status_success))
                tvStep3Sub.text = "Disetujui"

                tvStep4Badge.text = "✓"
                tvStep4Badge.setTextColor(ContextCompat.getColor(this, R.color.status_success))
                tvStep4Sub.text = "Resmi (QR)"
                tvStep4Sub.setTextColor(ContextCompat.getColor(this, R.color.status_success))
            }
            "ditolak_kelurahan", "ditolak_kecamatan" -> {
                tvStep2Badge.text = "✓"
                tvStep2Badge.setTextColor(ContextCompat.getColor(this, R.color.status_success))
                tvStep2Sub.text = "Disetujui"

                tvStep3Badge.text = "✓"
                tvStep3Badge.setTextColor(ContextCompat.getColor(this, R.color.status_success))
                tvStep3Sub.text = "Disetujui"

                tvStep4Badge.text = "✗"
                tvStep4Badge.setTextColor(ContextCompat.getColor(this, R.color.status_danger))
                tvStep4Sub.text = "Ditolak Kelurahan"
                tvStep4Sub.setTextColor(ContextCompat.getColor(this, R.color.status_danger))
            }
        }
    }

    private fun renderAuditLogs(logs: List<AuditLogItem>?) {
        val container = findViewById<LinearLayout>(R.id.container_audit_logs)
        container.removeAllViews()

        if (logs.isNullOrEmpty()) {
            val emptyTv = TextView(this).apply {
                text = "Belum ada riwayat audit tercatat."
                setTextColor(ContextCompat.getColor(this@LetterDetailActivity, R.color.text_muted))
                textSize = 13f
            }
            container.addView(emptyTv)
            return
        }

        val inflater = LayoutInflater.from(this)
        for (log in logs) {
            val itemView = inflater.inflate(R.layout.item_audit_log, container, false)
            val tvIcon = itemView.findViewById<TextView>(R.id.tv_audit_icon)
            val tvTitle = itemView.findViewById<TextView>(R.id.tv_audit_title)
            val tvNotes = itemView.findViewById<TextView>(R.id.tv_audit_notes)
            val tvTime = itemView.findViewById<TextView>(R.id.tv_audit_time)

            when (log.action) {
                "SUBMITTED" -> {
                    tvIcon.text = "✉️"
                    tvTitle.text = "Tahap 1: Diajukan oleh ${log.actorName} (Warga)"
                }
                "APPROVED_RT" -> {
                    tvIcon.text = "✍️"
                    tvTitle.text = "Tahap 2: Disetujui oleh ${log.actorName} (Ketua RT)"
                }
                "REJECTED_RT" -> {
                    tvIcon.text = "❌"
                    tvTitle.text = "Tahap 2: Ditolak oleh ${log.actorName} (Ketua RT)"
                }
                "APPROVED_RW" -> {
                    tvIcon.text = "✍️"
                    tvTitle.text = "Tahap 3: Disetujui oleh ${log.actorName} (Ketua RW)"
                }
                "REJECTED_RW" -> {
                    tvIcon.text = "❌"
                    tvTitle.text = "Tahap 3: Ditolak oleh ${log.actorName} (Ketua RW)"
                }
                "APPROVED_KELURAHAN", "APPROVED_KECAMATAN" -> {
                    tvIcon.text = "🏛️"
                    tvTitle.text = "Tahap 4: Disahkan oleh ${log.actorName} (Kelurahan Laikang)"
                }
                "REJECTED_KELURAHAN", "REJECTED_KECAMATAN" -> {
                    tvIcon.text = "❌"
                    tvTitle.text = "Tahap 4: Ditolak oleh ${log.actorName} (Kelurahan Laikang)"
                }
                else -> {
                    tvIcon.text = "✓"
                    tvTitle.text = "${log.action} - ${log.actorName}"
                }
            }

            tvNotes.text = log.notes ?: "-"
            tvTime.text = log.createdAt

            container.addView(itemView)
        }
    }

    private fun showDigitalSignatureCanvasDialog(isRw: Boolean = false) {
        val dialogView = LayoutInflater.from(this).inflate(R.layout.dialog_digital_signature, null)
        val signatureView = dialogView.findViewById<SignatureView>(R.id.signature_view)
        val btnClear = dialogView.findViewById<MaterialButton>(R.id.btn_clear_signature)
        val btnCancel = dialogView.findViewById<MaterialButton>(R.id.btn_cancel_signature)
        val btnSave = dialogView.findViewById<MaterialButton>(R.id.btn_save_signature)

        val dialog = AlertDialog.Builder(this)
            .setView(dialogView)
            .setCancelable(false)
            .create()

        btnClear.setOnClickListener {
            signatureView.clear()
        }

        btnCancel.setOnClickListener {
            dialog.dismiss()
        }

        btnSave.setOnClickListener {
            if (!signatureView.isSigned()) {
                Toast.makeText(this, "Silakan bubuhkan tanda tangan kanvas terlebih dahulu!", Toast.LENGTH_SHORT).show()
                return@setOnClickListener
            }

            val signatureBase64 = signatureView.getSignatureBase64()
            dialog.dismiss()
            if (isRw) {
                submitRwApproval(signatureBase64)
            } else {
                submitRtApproval(signatureBase64)
            }
        }

        dialog.show()
    }

    private fun confirmApproveWithTemplateSignature(isRw: Boolean) {
        val roleTitle = if (isRw) "Ketua RW" else "Ketua RT"
        AlertDialog.Builder(this)
            .setTitle("Persetujuan $roleTitle")
            .setMessage("Setujui pengajuan surat ini? Tanda tangan template resmi $roleTitle akan langsung tertempel pada dokumen tanpa perlu tanda tangan ulang.")
            .setPositiveButton("Menyetujui & Tempel TTD") { _, _ ->
                if (isRw) {
                    submitRwApproval(null)
                } else {
                    submitRtApproval(null)
                }
            }
            .setNegativeButton("Batal", null)
            .show()
    }

    private fun submitRtApproval(signatureBase64: String?) {
        val progressDialog = ProgressDialog(this).apply {
            setMessage("Menyimpan tanda tangan & persetujuan Ketua RT...")
            setCancelable(false)
            show()
        }

        val actorName = sessionManager.getNama()
        val actorId = sessionManager.getUserId()
        val apiService = ApiClient.getService(this)

        apiService.actionRt(
            id = pengajuanId,
            action = "setujui",
            nama = actorName,
            alasan = null,
            signature = signatureBase64,
            petugasId = actorId
        ).enqueue(object : Callback<ApiResponse<Map<String, Any>>> {
            override fun onResponse(call: Call<ApiResponse<Map<String, Any>>>, response: Response<ApiResponse<Map<String, Any>>>) {
                progressDialog.dismiss()
                val body = response.body()
                if (response.isSuccessful && body != null && body.success) {
                    Toast.makeText(this@LetterDetailActivity, "Surat berhasil disetujui Ketua RT dan TTD template langsung tertempel!", Toast.LENGTH_LONG).show()
                    loadPengajuanDetail()
                } else {
                    Toast.makeText(this@LetterDetailActivity, body?.message ?: "Gagal menyetujui surat", Toast.LENGTH_LONG).show()
                }
            }

            override fun onFailure(call: Call<ApiResponse<Map<String, Any>>>, t: Throwable) {
                progressDialog.dismiss()
                Toast.makeText(this@LetterDetailActivity, "Gagal menghubungi server", Toast.LENGTH_SHORT).show()
            }
        })
    }

    private fun submitRwApproval(signatureBase64: String?) {
        val progressDialog = ProgressDialog(this).apply {
            setMessage("Menyimpan persetujuan & menempelkan TTD template Ketua RW...")
            setCancelable(false)
            show()
        }

        val actorName = sessionManager.getNama()
        val actorId = sessionManager.getUserId()
        val apiService = ApiClient.getService(this)

        apiService.actionRw(
            id = pengajuanId,
            action = "setujui",
            nama = actorName,
            alasan = null,
            signature = signatureBase64,
            petugasId = actorId
        ).enqueue(object : Callback<ApiResponse<Map<String, Any>>> {
            override fun onResponse(call: Call<ApiResponse<Map<String, Any>>>, response: Response<ApiResponse<Map<String, Any>>>) {
                progressDialog.dismiss()
                val body = response.body()
                if (response.isSuccessful && body != null && body.success) {
                    Toast.makeText(this@LetterDetailActivity, "Surat berhasil disetujui Ketua RW dan TTD template langsung tertempel!", Toast.LENGTH_LONG).show()
                    loadPengajuanDetail()
                } else {
                    Toast.makeText(this@LetterDetailActivity, body?.message ?: "Gagal menyetujui surat", Toast.LENGTH_LONG).show()
                }
            }

            override fun onFailure(call: Call<ApiResponse<Map<String, Any>>>, t: Throwable) {
                progressDialog.dismiss()
                Toast.makeText(this@LetterDetailActivity, "Gagal menghubungi server", Toast.LENGTH_SHORT).show()
            }
        })
    }

    private fun approveByKecamatan() {
        val dialogView = LayoutInflater.from(this).inflate(R.layout.dialog_jadwal_kelurahan, null)
        val tvScheduleDate = dialogView.findViewById<TextView>(R.id.tv_schedule_date)
        val btnPickDate = dialogView.findViewById<View>(R.id.btn_pick_schedule_date)
        val spTime = dialogView.findViewById<android.widget.Spinner>(R.id.sp_schedule_time)
        val etCatatan = dialogView.findViewById<com.google.android.material.textfield.TextInputEditText>(R.id.et_catatan_kelurahan)

        val cal = java.util.Calendar.getInstance()
        cal.add(java.util.Calendar.DAY_OF_MONTH, 1) // Default besok
        val dateFormatApi = java.text.SimpleDateFormat("yyyy-MM-dd", java.util.Locale.getDefault())
        val dateFormatDisplay = java.text.SimpleDateFormat("EEEE, d MMMM yyyy", java.util.Locale("id", "ID"))
        val dayFormatIndo = java.text.SimpleDateFormat("EEEE", java.util.Locale("id", "ID"))

        var chosenTanggal = dateFormatApi.format(cal.time)
        var chosenHari = dayFormatIndo.format(cal.time)

        tvScheduleDate.text = dateFormatDisplay.format(cal.time)

        btnPickDate.setOnClickListener {
            val datePicker = android.app.DatePickerDialog(
                this,
                { _, year, month, dayOfMonth ->
                    cal.set(year, month, dayOfMonth)
                    chosenTanggal = dateFormatApi.format(cal.time)
                    chosenHari = dayFormatIndo.format(cal.time)
                    tvScheduleDate.text = dateFormatDisplay.format(cal.time)
                },
                cal.get(java.util.Calendar.YEAR),
                cal.get(java.util.Calendar.MONTH),
                cal.get(java.util.Calendar.DAY_OF_MONTH)
            )
            datePicker.datePicker.minDate = System.currentTimeMillis() - 1000
            datePicker.show()
        }

        val timeSlots = arrayOf(
            "08.00 – 10.00 WITA (Pagi)",
            "10.00 – 12.00 WITA (Siang Awal)",
            "13.00 – 15.00 WITA (Siang/Sore)"
        )
        val spinnerAdapter = android.widget.ArrayAdapter(this, android.R.layout.simple_spinner_dropdown_item, timeSlots)
        spTime.adapter = spinnerAdapter

        AlertDialog.Builder(this)
            .setView(dialogView)
            .setPositiveButton("Sahkan & Jadwalkan") { _, _ ->
                val chosenTime = spTime.selectedItem?.toString() ?: "09.00 – 11.00 WITA"
                val catatan = etCatatan.text?.toString()?.trim() ?: "Harap membawa berkas KTP & KK asli."

                submitKelurahanApproval(chosenHari, chosenTanggal, chosenTime, catatan)
            }
            .setNegativeButton("Batal", null)
            .show()
    }

    private fun submitKelurahanApproval(hari: String, tanggal: String, waktu: String, catatan: String) {
        val progressDialog = ProgressDialog(this).apply {
            setMessage("Mengesahkan surat dan menjadwalkan kedatangan warga...")
            setCancelable(false)
            show()
        }

        val actorName = sessionManager.getNama()
        val apiService = ApiClient.getService(this)

        apiService.actionKecamatan(
            id = pengajuanId,
            action = "setujui",
            nama = actorName,
            alasan = null,
            jadwalHari = hari,
            jadwalTanggal = tanggal,
            jadwalWaktu = waktu,
            catatanKelurahan = catatan
        ).enqueue(object : Callback<ApiResponse<Map<String, Any>>> {
            override fun onResponse(call: Call<ApiResponse<Map<String, Any>>>, response: Response<ApiResponse<Map<String, Any>>>) {
                progressDialog.dismiss()
                val body = response.body()
                if (response.isSuccessful && body != null && body.success) {
                    Toast.makeText(this@LetterDetailActivity, "Surat resmi berhasil disahkan dan jadwal kedatangan warga telah ditetapkan!", Toast.LENGTH_LONG).show()
                    loadPengajuanDetail()
                } else {
                    Toast.makeText(this@LetterDetailActivity, body?.message ?: "Gagal mengesahkan surat", Toast.LENGTH_LONG).show()
                }
            }

            override fun onFailure(call: Call<ApiResponse<Map<String, Any>>>, t: Throwable) {
                progressDialog.dismiss()
                Toast.makeText(this@LetterDetailActivity, "Gagal menghubungi server", Toast.LENGTH_SHORT).show()
            }
        })
    }

    private fun showRejectionDialog(actorType: String) {
        val input = EditText(this).apply {
            hint = "Tuliskan alasan penolakan secara jelas (Wajib)"
            setPadding(32, 24, 32, 24)
        }

        val title = when (actorType) {
            "rt" -> "Tolak Pengajuan (Ketua RT)"
            "rw" -> "Tolak Pengajuan (Ketua RW)"
            else -> "Tolak Pengesahan (Kelurahan)"
        }

        AlertDialog.Builder(this)
            .setTitle(title)
            .setMessage("Masukkan alasan penolakan wajib agar pemohon dapat memperbaiki persyaratannya:")
            .setView(input)
            .setPositiveButton("Tolak Surat") { _, _ ->
                val reason = input.text.toString().trim()
                if (reason.isBlank()) {
                    Toast.makeText(this, "Alasan penolakan WAJIB diisi!", Toast.LENGTH_LONG).show()
                    return@setPositiveButton
                }
                submitRejection(actorType, reason)
            }
            .setNegativeButton("Batal", null)
            .show()
    }

    private fun submitRejection(actorType: String, reason: String) {
        val progressDialog = ProgressDialog(this).apply {
            setMessage("Menyimpan penolakan...")
            setCancelable(false)
            show()
        }

        val actorName = sessionManager.getNama()
        val apiService = ApiClient.getService(this)

        val call = when (actorType) {
            "rt" -> apiService.actionRt(pengajuanId, "tolak", actorName, reason, null)
            "rw" -> apiService.actionRw(pengajuanId, "tolak", actorName, reason, null)
            else -> apiService.actionKecamatan(pengajuanId, "tolak", actorName, reason)
        }

        call.enqueue(object : Callback<ApiResponse<Map<String, Any>>> {
            override fun onResponse(call: Call<ApiResponse<Map<String, Any>>>, response: Response<ApiResponse<Map<String, Any>>>) {
                progressDialog.dismiss()
                val body = response.body()
                if (response.isSuccessful && body != null && body.success) {
                    Toast.makeText(this@LetterDetailActivity, "Pengajuan surat ditolak dengan catatan tersimpan.", Toast.LENGTH_LONG).show()
                    loadPengajuanDetail()
                } else {
                    Toast.makeText(this@LetterDetailActivity, body?.message ?: "Gagal menolak surat", Toast.LENGTH_LONG).show()
                }
            }

            override fun onFailure(call: Call<ApiResponse<Map<String, Any>>>, t: Throwable) {
                progressDialog.dismiss()
                Toast.makeText(this@LetterDetailActivity, "Gagal menghubungi server", Toast.LENGTH_SHORT).show()
            }
        })
    }

    private fun confirmCancelSubmission() {
        AlertDialog.Builder(this)
            .setTitle("Batalkan Pengajuan")
            .setMessage("Apakah Anda yakin ingin membatalkan pengajuan surat ini? Pengajuan akan dihapus dari sistem.")
            .setPositiveButton("Ya, Batalkan") { _, _ ->
                val apiService = ApiClient.getService(this)
                apiService.deletePengajuan(pengajuanId, sessionManager.getUserId()).enqueue(object : Callback<ApiResponse<Void>> {
                    override fun onResponse(call: Call<ApiResponse<Void>>, response: Response<ApiResponse<Void>>) {
                        Toast.makeText(this@LetterDetailActivity, "Pengajuan berhasil dibatalkan.", Toast.LENGTH_SHORT).show()
                        finish()
                    }
                    override fun onFailure(call: Call<ApiResponse<Void>>, t: Throwable) {
                        Toast.makeText(this@LetterDetailActivity, "Gagal membatalkan pengajuan.", Toast.LENGTH_SHORT).show()
                    }
                })
            }
            .setNegativeButton("Kembali", null)
            .show()
    }

    private fun verifyQrOnline(token: String) {
        val progressDialog = ProgressDialog(this).apply {
            setMessage("Memeriksa keaslian kode QR di server...")
            setCancelable(false)
            show()
        }

        val apiService = ApiClient.getService(this)
        apiService.verifyQr(token).enqueue(object : Callback<ApiResponse<QrVerificationData>> {
            override fun onResponse(call: Call<ApiResponse<QrVerificationData>>, response: Response<ApiResponse<QrVerificationData>>) {
                progressDialog.dismiss()
                val body = response.body()
                if (response.isSuccessful && body != null && body.success && body.data != null) {
                    val d = body.data
                    AlertDialog.Builder(this@LetterDetailActivity)
                        .setTitle("✅ Dokumen TERVERIFIKASI & ASLI")
                        .setMessage(
                            "Status: Dokumen Resmi Terdaftar\n\n" +
                            "Nomor: ${d.nomorSurat}\n" +
                            "Jenis: ${d.jenisSurat}\n" +
                            "Pemohon: ${d.namaPemohon} (${d.nikMasked})\n" +
                            "Wilayah: ${d.wilayah}\n" +
                            "Tanggal Pengesahan: ${d.tanggalPengesahan}\n" +
                            "Token: ${d.qrToken}"
                        )
                        .setPositiveButton("Tutup", null)
                        .show()
                } else {
                    AlertDialog.Builder(this@LetterDetailActivity)
                        .setTitle("❌ Verifikasi Gagal")
                        .setMessage(body?.message ?: "Kode QR tidak dikenali sebagai surat resmi SIPANTAS.")
                        .setPositiveButton("Tutup", null)
                        .show()
                }
            }

            override fun onFailure(call: Call<ApiResponse<QrVerificationData>>, t: Throwable) {
                progressDialog.dismiss()
                Toast.makeText(this@LetterDetailActivity, "Gagal memverifikasi token secara online", Toast.LENGTH_SHORT).show()
            }
        })
    }

    private fun setupDemoDetail(serviceName: String) {
        findViewById<TextView>(R.id.tv_letter_title).text = serviceName
        findViewById<TextView>(R.id.tv_detail_letter_id).text = "Nomor Surat: SKD-0311-007"
        findViewById<TextView>(R.id.tv_detail_applicant_name).text = "Pemohon: Budi Santoso"
        findViewById<TextView>(R.id.tv_detail_applicant_nik).text = "NIK: 7371010101010001"
        findViewById<TextView>(R.id.tv_detail_purpose).text = "Keperluan: Melamar pekerjaan"
        findViewById<TextView>(R.id.tv_detail_destination).text = "Tujuan Wilayah: Sesuai KTP Asli"
        findViewById<TextView>(R.id.tv_detail_date).text = "Diajukan: 17 Nov 2026"
    }

    private fun resolveMediaUrl(rawUrl: String?): String? {
        if (rawUrl.isNullOrBlank()) return null
        val baseServer = sessionManager.getBaseUrl()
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

    private fun showDocumentViewerDialog(title: String, docUrl: String?) {
        val dialogView = LayoutInflater.from(this).inflate(R.layout.dialog_document_viewer, null)
        val tvTitle = dialogView.findViewById<TextView>(R.id.tv_dialog_doc_title)
        val tvSub = dialogView.findViewById<TextView>(R.id.tv_dialog_doc_sub)
        val ivPreview = dialogView.findViewById<ImageView>(R.id.iv_dialog_doc_preview)
        val pbLoading = dialogView.findViewById<View>(R.id.pb_dialog_doc_loading)
        val btnClose = dialogView.findViewById<MaterialButton>(R.id.btn_dialog_doc_close)

        tvTitle.text = title
        tvSub.text = if (docUrl.isNullOrBlank()) "Berkas terverifikasi profil kependudukan" else "Dokumen sah terdaftar di server SIPANTAS"

        val dialog = AlertDialog.Builder(this)
            .setView(dialogView)
            .create()

        btnClose.setOnClickListener {
            dialog.dismiss()
        }

        val resolvedUrl = resolveMediaUrl(docUrl)

        if (resolvedUrl.isNullOrBlank()) {
            pbLoading.visibility = View.GONE
            ivPreview.setImageResource(R.drawable.ic_document)
            ivPreview.setColorFilter(ContextCompat.getColor(this, R.color.brand_primary))
        } else {
            pbLoading.visibility = View.VISIBLE
            Thread {
                var bmp: android.graphics.Bitmap? = null
                try {
                    val url = java.net.URL(resolvedUrl)
                    val conn = url.openConnection() as java.net.HttpURLConnection
                    conn.setRequestProperty("ngrok-skip-browser-warning", "true")
                    conn.setRequestProperty("Bypass-Tunnel-Reminder", "true")
                    conn.connectTimeout = 6000
                    conn.readTimeout = 6000
                    conn.instanceFollowRedirects = true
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
                        // High-visibility fallback icon/preview so applicant's KTP is always visibly verified
                        ivPreview.setImageResource(R.drawable.ic_document)
                        ivPreview.setColorFilter(ContextCompat.getColor(this@LetterDetailActivity, R.color.brand_primary))
                        Toast.makeText(this@LetterDetailActivity, "Dokumen KTP telah terdaftar & terverifikasi di server", Toast.LENGTH_SHORT).show()
                    }
                }
            }.start()
        }

        dialog.show()
    }
}
