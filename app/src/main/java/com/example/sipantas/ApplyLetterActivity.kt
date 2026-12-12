package com.example.sipantas

import com.example.sipantas.ui.KeyboardInsetsHelper
import android.app.ProgressDialog
import android.content.Intent
import android.net.Uri
import android.os.Bundle
import android.provider.OpenableColumns
import android.view.View
import android.widget.*
import androidx.activity.enableEdgeToEdge
import androidx.activity.result.contract.ActivityResultContracts
import androidx.appcompat.app.AlertDialog
import androidx.appcompat.app.AppCompatActivity
import androidx.core.content.ContextCompat
import androidx.core.view.ViewCompat
import androidx.core.view.WindowInsetsCompat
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

class ApplyLetterActivity : AppCompatActivity() {

    private lateinit var sessionManager: SessionManager
    private var letterType: String = "Surat Keterangan Berdomisili/KTP Sementara"
    private var isCustomLetter: Boolean = false
    private var isPindahDomisili: Boolean = false
    private var currentStep: Int = 1

    private var attachmentFile: File? = null
    private var attachmentFileName: String = ""

    private var activeRwList: List<WilayahItem> = emptyList()
    private var activeRtList: List<WilayahItem> = emptyList()
    private var selectedRw: WilayahItem? = null
    private var selectedRt: WilayahItem? = null

    // Views
    private lateinit var layoutStep1: View
    private lateinit var layoutStepPindah: View
    private lateinit var layoutStep2: View
    private lateinit var layoutStep3: View

    private lateinit var stepInd1: TextView
    private lateinit var stepInd2: TextView
    private lateinit var stepInd3: TextView
    private lateinit var stepInd4: TextView
    private lateinit var stepLabel1: TextView
    private lateinit var stepLabel2: TextView
    private lateinit var stepLabel3: TextView
    private lateinit var stepLabel4: TextView
    private lateinit var stepLine1: View
    private lateinit var stepLine2: View
    private lateinit var stepLine3: View

    private lateinit var ddPindahKelurahan: AutoCompleteTextView
    private lateinit var ddPindahRw: AutoCompleteTextView
    private lateinit var ddPindahRt: AutoCompleteTextView
    private lateinit var tvPindahWilayahInfo: TextView
    private lateinit var etPindahAlamat: TextInputEditText

    private lateinit var containerCustomLetterType: View
    private lateinit var etCustomLetterType: TextInputEditText
    private lateinit var tvLetterTypeTitle: TextView
    private lateinit var etPurpose: TextInputEditText
    private lateinit var rgDestination: RadioGroup
    private lateinit var rbKtpAsli: RadioButton

    private lateinit var containerFileSelected: View
    private lateinit var tvSelectedFilename: TextView
    private lateinit var tvSelectedFilesize: TextView

    private lateinit var tvReviewService: TextView
    private lateinit var tvReviewApplicant: TextView
    private lateinit var tvReviewDestination: TextView
    private lateinit var tvReviewPurpose: TextView
    private lateinit var tvReviewAttachment: TextView
    private lateinit var cbAgreement: CheckBox

    private lateinit var btnPrimaryAction: MaterialButton
    private lateinit var btnSecondaryAction: MaterialButton

    private val selectAttachmentLauncher = registerForActivityResult(ActivityResultContracts.GetContent()) { uri: Uri? ->
        if (uri != null) {
            handleSelectedAttachment(uri)
        }
    }

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        enableEdgeToEdge()
        setContentView(R.layout.activity_apply_letter)

        sessionManager = SessionManager(this)
        isCustomLetter = intent.getBooleanExtra("EXTRA_IS_CUSTOM", false)
        letterType = intent.getStringExtra("EXTRA_LETTER_TYPE")
            ?: if (isCustomLetter) "" else "Surat Keterangan Berdomisili/KTP Sementara"
        isPindahDomisili = !isCustomLetter && letterType.contains("pindah", ignoreCase = true)

        KeyboardInsetsHelper.apply(findViewById(R.id.apply_letter_root))

        initViews()
        setupListeners()
        if (isPindahDomisili) {
            setupPindahDomisiliStepper()
        }
        updateStepUI(1)
    }

    private fun initViews() {
        findViewById<ImageView>(R.id.btn_back).setOnClickListener {
            handleBackNavigation()
        }

        tvLetterTypeTitle = findViewById(R.id.tv_letter_type_title)
        tvLetterTypeTitle.text = if (isCustomLetter) "Tambahkan Sendiri (Jenis Surat Lainnya)" else letterType
        containerCustomLetterType = findViewById(R.id.container_custom_letter_type)
        etCustomLetterType = findViewById(R.id.et_custom_letter_type)
        if (isCustomLetter) {
            containerCustomLetterType.visibility = View.VISIBLE
        } else {
            containerCustomLetterType.visibility = View.GONE
        }

        findViewById<TextView>(R.id.tv_applicant_name).text = "Nama: ${sessionManager.getNama()}"
        findViewById<TextView>(R.id.tv_applicant_nik).text = "NIK: ${sessionManager.getNik()}"
        findViewById<TextView>(R.id.tv_applicant_address).text = "Domisili: ${sessionManager.getAlamatDomisili().ifBlank { "RT " + sessionManager.getRt() + " / RW " + sessionManager.getRw() }}"

        layoutStep1 = findViewById(R.id.layout_step_1)
        layoutStepPindah = findViewById(R.id.layout_step_pindah)
        layoutStep2 = findViewById(R.id.layout_step_2)
        layoutStep3 = findViewById(R.id.layout_step_3)

        stepInd1 = findViewById(R.id.step_indicator_1)
        stepInd2 = findViewById(R.id.step_indicator_2)
        stepInd3 = findViewById(R.id.step_indicator_3)
        stepInd4 = findViewById(R.id.step_indicator_4)
        stepLabel1 = findViewById(R.id.tv_step_1_label)
        stepLabel2 = findViewById(R.id.tv_step_2_label)
        stepLabel3 = findViewById(R.id.tv_step_3_label)
        stepLabel4 = findViewById(R.id.tv_step_4_label)
        stepLine1 = findViewById(R.id.step_line_1)
        stepLine2 = findViewById(R.id.step_line_2)
        stepLine3 = findViewById(R.id.step_line_3)

        ddPindahKelurahan = findViewById(R.id.dd_apply_pindah_kelurahan)
        ddPindahRw = findViewById(R.id.dd_apply_pindah_rw)
        ddPindahRt = findViewById(R.id.dd_apply_pindah_rt)
        tvPindahWilayahInfo = findViewById(R.id.tv_apply_pindah_wilayah_info)
        etPindahAlamat = findViewById(R.id.et_apply_pindah_alamat)

        etPurpose = findViewById(R.id.et_purpose)
        rgDestination = findViewById(R.id.rg_destination)
        rbKtpAsli = findViewById(R.id.rb_ktp_asli)

        containerFileSelected = findViewById(R.id.container_file_selected)
        tvSelectedFilename = findViewById(R.id.tv_selected_filename)
        tvSelectedFilesize = findViewById(R.id.tv_selected_filesize)

        tvReviewService = findViewById(R.id.tv_review_service)
        tvReviewApplicant = findViewById(R.id.tv_review_applicant)
        tvReviewDestination = findViewById(R.id.tv_review_destination)
        tvReviewPurpose = findViewById(R.id.tv_review_purpose)
        tvReviewAttachment = findViewById(R.id.tv_review_attachment)
        cbAgreement = findViewById(R.id.cb_agreement)

        btnPrimaryAction = findViewById(R.id.btn_primary_action)
        btnSecondaryAction = findViewById(R.id.btn_secondary_action)
    }

    private fun setupListeners() {
        findViewById<View>(R.id.btn_select_attachment).setOnClickListener {
            selectAttachmentLauncher.launch("*/*")
        }

        findViewById<View>(R.id.btn_change_attachment).setOnClickListener {
            selectAttachmentLauncher.launch("*/*")
        }

        btnPrimaryAction.setOnClickListener {
            if (isPindahDomisili) {
                when (currentStep) {
                    1 -> {
                        val purpose = etPurpose.text.toString().trim()
                        if (purpose.isEmpty()) {
                            Toast.makeText(this, "Harap isi alasan/keperluan pindah domisili!", Toast.LENGTH_SHORT).show()
                            return@setOnClickListener
                        }
                        updateStepUI(2)
                    }
                    2 -> {
                        val rwNomor = selectedRw?.nomorRw?.trim() ?: ""
                        val rtNomor = selectedRt?.nomorRt?.trim() ?: ""
                        val alamatBaru = etPindahAlamat.text?.toString()?.trim() ?: ""
                        if (rwNomor.isBlank()) {
                            Toast.makeText(this, "Pilih RW tujuan yang tersedia terlebih dahulu.", Toast.LENGTH_SHORT).show()
                            return@setOnClickListener
                        }
                        if (rtNomor.isBlank()) {
                            Toast.makeText(this, "Pilih RT tujuan yang tersedia terlebih dahulu.", Toast.LENGTH_SHORT).show()
                            return@setOnClickListener
                        }
                        if (alamatBaru.isBlank()) {
                            etPindahAlamat.error = "Alamat lengkap tempat tinggal baru wajib diisi"
                            return@setOnClickListener
                        }
                        updateStepUI(3)
                    }
                    3 -> updateStepUI(4)
                    4 -> {
                        if (!cbAgreement.isChecked) {
                            Toast.makeText(this, "Harap centang persetujuan kebenaran data!", Toast.LENGTH_SHORT).show()
                            return@setOnClickListener
                        }
                        submitPindahApplication()
                    }
                }
            } else {
                when (currentStep) {
                    1 -> {
                        if (isCustomLetter) {
                            val customName = etCustomLetterType.text?.toString()?.trim() ?: ""
                            if (customName.isEmpty()) {
                                etCustomLetterType.error = "Harap tuliskan nama/jenis surat yang Anda ajukan!"
                                Toast.makeText(this, "Harap tulis jenis surat yang ingin diajukan!", Toast.LENGTH_SHORT).show()
                                return@setOnClickListener
                            }
                            letterType = customName
                            tvLetterTypeTitle.text = letterType
                            if (!isPindahDomisili && letterType.contains("pindah", ignoreCase = true)) {
                                isPindahDomisili = true
                                setupPindahDomisiliStepper()
                            }
                        }
                        val purpose = etPurpose.text.toString().trim()
                        if (purpose.isEmpty()) {
                            Toast.makeText(this, "Harap isi keperluan pengajuan surat!", Toast.LENGTH_SHORT).show()
                            return@setOnClickListener
                        }
                        updateStepUI(2)
                    }
                    2 -> updateStepUI(3)
                    3 -> {
                        if (!cbAgreement.isChecked) {
                            Toast.makeText(this, "Harap centang persetujuan kebenaran data!", Toast.LENGTH_SHORT).show()
                            return@setOnClickListener
                        }
                        submitApplication()
                    }
                }
            }
        }

        btnSecondaryAction.setOnClickListener {
            handleBackNavigation()
        }
    }

    private fun setupPindahDomisiliStepper() {
        stepLabel2.text = "Tujuan"
        stepLabel3.text = "Berkas"
        stepLabel4.text = "Tinjau"
        stepLine3.visibility = View.VISIBLE
        stepInd4.visibility = View.VISIBLE
        stepLabel4.visibility = View.VISIBLE

        val kelurahanOptions = listOf("Kelurahan Laikang")
        ddPindahKelurahan.setAdapter(ArrayAdapter(this, android.R.layout.simple_dropdown_item_1line, kelurahanOptions))
        ddPindahKelurahan.setText(kelurahanOptions.first(), false)

        ddPindahRw.setOnItemClickListener { _, _, position, _ ->
            if (position in activeRwList.indices) {
                selectedRw = activeRwList[position]
                selectedRt = null
                ddPindahRt.setText("", false)
                loadActiveRt(selectedRw!!.id)
            }
        }

        ddPindahRt.setOnItemClickListener { _, _, position, _ ->
            if (position in activeRtList.indices) {
                selectedRt = activeRtList[position]
            }
        }

        loadActiveRw()
    }

    private fun loadActiveRw() {
        tvPindahWilayahInfo.text = "Memuat daftar RW yang sudah memiliki akun aktif..."
        ApiClient.getService(this).getWilayah(type = "rw", onlyActiveAccounts = 1)
            .enqueue(object : Callback<ApiResponse<List<WilayahItem>>> {
                override fun onResponse(
                    call: Call<ApiResponse<List<WilayahItem>>>,
                    response: Response<ApiResponse<List<WilayahItem>>>
                ) {
                    val items = response.body()?.data.orEmpty()
                    activeRwList = items
                    if (items.isEmpty()) {
                        selectedRw = null
                        ddPindahRw.setAdapter(ArrayAdapter(this@ApplyLetterActivity, android.R.layout.simple_dropdown_item_1line, emptyList<String>()))
                        ddPindahRw.setText("", false)
                        tvPindahWilayahInfo.text = "Belum ada akun RW aktif di Kelurahan Laikang."
                        return
                    }
                    val labels = items.map { "RW ${it.nomorRw ?: it.id}" }
                    ddPindahRw.setAdapter(ArrayAdapter(this@ApplyLetterActivity, android.R.layout.simple_dropdown_item_1line, labels))
                    selectedRw = items.first()
                    ddPindahRw.setText(labels.first(), false)
                    loadActiveRt(selectedRw!!.id)
                }

                override fun onFailure(call: Call<ApiResponse<List<WilayahItem>>>, t: Throwable) {
                    tvPindahWilayahInfo.text = "Gagal memuat daftar RW aktif: ${t.localizedMessage}"
                }
            })
    }

    private fun loadActiveRt(rwId: Int) {
        tvPindahWilayahInfo.text = "Memuat daftar RT aktif..."
        ApiClient.getService(this).getWilayah(type = "rt", rwId = rwId, onlyActiveAccounts = 1)
            .enqueue(object : Callback<ApiResponse<List<WilayahItem>>> {
                override fun onResponse(
                    call: Call<ApiResponse<List<WilayahItem>>>,
                    response: Response<ApiResponse<List<WilayahItem>>>
                ) {
                    val items = response.body()?.data.orEmpty()
                    activeRtList = items
                    if (items.isEmpty()) {
                        selectedRt = null
                        ddPindahRt.setAdapter(ArrayAdapter(this@ApplyLetterActivity, android.R.layout.simple_dropdown_item_1line, emptyList<String>()))
                        ddPindahRt.setText("", false)
                        tvPindahWilayahInfo.text = "Belum ada akun RT aktif di RW ini."
                        return
                    }
                    val labels = items.map { "RT ${it.nomorRt ?: it.id}" }
                    ddPindahRt.setAdapter(ArrayAdapter(this@ApplyLetterActivity, android.R.layout.simple_dropdown_item_1line, labels))
                    selectedRt = items.first()
                    ddPindahRt.setText(labels.first(), false)
                    tvPindahWilayahInfo.text = "Hanya menampilkan RW & RT yang sudah memiliki akun aktif."
                }

                override fun onFailure(call: Call<ApiResponse<List<WilayahItem>>>, t: Throwable) {
                    tvPindahWilayahInfo.text = "Gagal memuat daftar RT aktif: ${t.localizedMessage}"
                }
            })
    }

    private fun updateStepUI(step: Int) {
        currentStep = step

        val activeBg = ContextCompat.getDrawable(this, R.drawable.bg_primary_button)
        val inactiveBg = ContextCompat.getDrawable(this, R.drawable.bg_role_chip)
        val whiteColor = ContextCompat.getColor(this, R.color.white)
        val blueColor = ContextCompat.getColor(this, R.color.brand_primary)
        val mutedColor = ContextCompat.getColor(this, R.color.text_secondary)
        val activeLine = ContextCompat.getColor(this, R.color.brand_primary)
        val inactiveLine = ContextCompat.getColor(this, R.color.card_border)

        if (isPindahDomisili) {
            layoutStep1.visibility = if (step == 1) View.VISIBLE else View.GONE
            layoutStepPindah.visibility = if (step == 2) View.VISIBLE else View.GONE
            layoutStep2.visibility = if (step == 3) View.VISIBLE else View.GONE
            layoutStep3.visibility = if (step == 4) View.VISIBLE else View.GONE

            stepInd1.background = if (step >= 1) activeBg else inactiveBg
            stepInd1.setTextColor(if (step >= 1) whiteColor else blueColor)
            stepLabel1.setTextColor(if (step >= 1) blueColor else mutedColor)

            stepInd2.background = if (step >= 2) activeBg else inactiveBg
            stepInd2.setTextColor(if (step >= 2) whiteColor else blueColor)
            stepLabel2.setTextColor(if (step >= 2) blueColor else mutedColor)

            stepInd3.background = if (step >= 3) activeBg else inactiveBg
            stepInd3.setTextColor(if (step >= 3) whiteColor else blueColor)
            stepLabel3.setTextColor(if (step >= 3) blueColor else mutedColor)

            stepInd4.background = if (step >= 4) activeBg else inactiveBg
            stepInd4.setTextColor(if (step >= 4) whiteColor else blueColor)
            stepLabel4.setTextColor(if (step >= 4) blueColor else mutedColor)

            stepLine1.setBackgroundColor(if (step >= 2) activeLine else inactiveLine)
            stepLine2.setBackgroundColor(if (step >= 3) activeLine else inactiveLine)
            stepLine3.setBackgroundColor(if (step >= 4) activeLine else inactiveLine)

            when (step) {
                1 -> {
                    btnPrimaryAction.text = "Lanjut Alamat Tujuan"
                    btnSecondaryAction.visibility = View.GONE
                }
                2 -> {
                    btnPrimaryAction.text = "Lanjut ke Berkas"
                    btnSecondaryAction.visibility = View.VISIBLE
                    btnSecondaryAction.text = "Kembali"
                }
                3 -> {
                    btnPrimaryAction.text = "Lanjut Tinjau"
                    btnSecondaryAction.visibility = View.VISIBLE
                    btnSecondaryAction.text = "Kembali"
                }
                4 -> {
                    val rwNomor = selectedRw?.nomorRw ?: "-"
                    val rtNomor = selectedRt?.nomorRt ?: "-"
                    val alamatBaru = etPindahAlamat.text?.toString()?.trim() ?: "-"
                    tvReviewService.text = "Layanan: $letterType"
                    tvReviewApplicant.text = "Pemohon: ${sessionManager.getNama()} (NIK: ${sessionManager.getNik()})"
                    tvReviewDestination.text = "Tujuan Pindah: $alamatBaru, RT $rtNomor / RW $rwNomor, Kelurahan Laikang, Kec. Biringkanaya, Makassar"
                    tvReviewPurpose.text = "Alasan / Keperluan: ${etPurpose.text.toString().trim()}"
                    tvReviewAttachment.text = if (attachmentFile != null) {
                        "Lampiran: $attachmentFileName (Siap)"
                    } else {
                        "Lampiran: Menggunakan data dokumen profil terverifikasi"
                    }
                    btnPrimaryAction.text = "Kirim Pengajuan"
                    btnSecondaryAction.visibility = View.VISIBLE
                    btnSecondaryAction.text = "Ubah Data"
                }
            }
            return
        }

        layoutStepPindah.visibility = View.GONE
        when (step) {
            1 -> {
                layoutStep1.visibility = View.VISIBLE
                layoutStep2.visibility = View.GONE
                layoutStep3.visibility = View.GONE

                stepInd1.background = activeBg
                stepInd1.setTextColor(whiteColor)
                stepLabel1.setTextColor(blueColor)

                stepInd2.background = inactiveBg
                stepInd2.setTextColor(blueColor)
                stepLabel2.setTextColor(mutedColor)

                stepInd3.background = inactiveBg
                stepInd3.setTextColor(blueColor)
                stepLabel3.setTextColor(mutedColor)

                stepLine1.setBackgroundColor(inactiveLine)
                stepLine2.setBackgroundColor(inactiveLine)

                btnPrimaryAction.text = "Lanjut ke Berkas"
                btnSecondaryAction.visibility = View.GONE
            }
            2 -> {
                layoutStep1.visibility = View.GONE
                layoutStep2.visibility = View.VISIBLE
                layoutStep3.visibility = View.GONE

                stepInd1.background = activeBg
                stepInd1.setTextColor(whiteColor)
                stepLabel1.setTextColor(blueColor)

                stepInd2.background = activeBg
                stepInd2.setTextColor(whiteColor)
                stepLabel2.setTextColor(blueColor)

                stepInd3.background = inactiveBg
                stepInd3.setTextColor(blueColor)
                stepLabel3.setTextColor(mutedColor)

                stepLine1.setBackgroundColor(activeLine)
                stepLine2.setBackgroundColor(inactiveLine)

                btnPrimaryAction.text = "Lanjut Tinjau"
                btnSecondaryAction.visibility = View.VISIBLE
                btnSecondaryAction.text = "Kembali"
            }
            3 -> {
                layoutStep1.visibility = View.GONE
                layoutStep2.visibility = View.GONE
                layoutStep3.visibility = View.VISIBLE

                stepInd1.background = activeBg
                stepInd1.setTextColor(whiteColor)
                stepLabel1.setTextColor(blueColor)

                stepInd2.background = activeBg
                stepInd2.setTextColor(whiteColor)
                stepLabel2.setTextColor(blueColor)

                stepInd3.background = activeBg
                stepInd3.setTextColor(whiteColor)
                stepLabel3.setTextColor(blueColor)

                stepLine1.setBackgroundColor(activeLine)
                stepLine2.setBackgroundColor(activeLine)

                // Populate Summary
                val destinationText = if (rbKtpAsli.isChecked) "Alamat KTP Tetap" else "Tempat Tinggal Sementara"
                tvReviewService.text = "Layanan: $letterType"
                tvReviewApplicant.text = "Pemohon: ${sessionManager.getNama()} (NIK: ${sessionManager.getNik()})"
                tvReviewDestination.text = "Tujuan Wilayah: $destinationText"
                tvReviewPurpose.text = "Keperluan: ${etPurpose.text.toString().trim()}"
                tvReviewAttachment.text = if (attachmentFile != null) {
                    "Lampiran: $attachmentFileName (Siap)"
                } else {
                    "Lampiran: Menggunakan data dokumen profil terverifikasi"
                }

                btnPrimaryAction.text = "Kirim Pengajuan"
                btnSecondaryAction.visibility = View.VISIBLE
                btnSecondaryAction.text = "Ubah Data"
            }
        }
    }

    private fun handleBackNavigation() {
        when (currentStep) {
            1 -> finish()
            2 -> updateStepUI(1)
            3 -> updateStepUI(2)
            4 -> updateStepUI(3)
        }
    }

    private fun handleSelectedAttachment(uri: Uri) {
        val cursor = contentResolver.query(uri, null, null, null, null)
        var fileName = "lampiran_dokumen"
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
        val allowedExtensions = listOf("pdf", "jpg", "jpeg", "png")
        if (ext.isNotEmpty() && ext !in allowedExtensions) {
            Toast.makeText(this, "Format file tidak didukung! Harap unggah format PDF, JPG, JPEG, atau PNG.", Toast.LENGTH_SHORT).show()
            return
        }

        if (fileSize > 5 * 1024 * 1024) {
            Toast.makeText(this, "Ukuran file melebihi 5MB! Pilih file lain.", Toast.LENGTH_SHORT).show()
            return
        }

        try {
            val inputStream = contentResolver.openInputStream(uri)
            val file = File(cacheDir, "doc_" + System.currentTimeMillis() + "_" + fileName)
            val outputStream = FileOutputStream(file)
            inputStream?.copyTo(outputStream)
            inputStream?.close()
            outputStream.close()

            attachmentFile = file
            attachmentFileName = fileName

            containerFileSelected.visibility = View.VISIBLE
            tvSelectedFilename.text = fileName
            val sizeKb = fileSize / 1024
            tvSelectedFilesize.text = "✓ Berkas terverifikasi ($sizeKb KB)"
        } catch (e: Exception) {
            Toast.makeText(this, "Gagal memproses file: ${e.message}", Toast.LENGTH_SHORT).show()
        }
    }

    private fun submitPindahApplication() {
        val progress = ProgressDialog(this).apply {
            setMessage("Mengirim permohonan pindah domisili ke Ketua RT...")
            setCancelable(false)
            show()
        }

        val textMedia = "text/plain".toMediaTypeOrNull()
        val userId = sessionManager.getUserId().toString().toRequestBody(textMedia)
        val rwNomor = selectedRw?.nomorRw?.trim() ?: ""
        val rtNomor = selectedRt?.nomorRt?.trim() ?: ""
        val alamatBaru = etPindahAlamat.text?.toString()?.trim() ?: ""
        val alasan = etPurpose.text?.toString()?.trim() ?: ""

        var partDoc: MultipartBody.Part? = null
        attachmentFile?.let { file ->
            val reqBody = file.asRequestBody("application/octet-stream".toMediaTypeOrNull())
            partDoc = MultipartBody.Part.createFormData("dokumen_pendukung", file.name, reqBody)
        }

        ApiClient.getService(this).ajukanPindahMultipart(
            action = "ajukan_pindah".toRequestBody(textMedia),
            userId = userId,
            alamatJalan = alamatBaru.toRequestBody(textMedia),
            rtTujuan = rtNomor.toRequestBody(textMedia),
            rwTujuan = rwNomor.toRequestBody(textMedia),
            kelurahanTujuan = "Laikang".toRequestBody(textMedia),
            kecamatanTujuan = "Biringkanaya".toRequestBody(textMedia),
            kotaTujuan = "Makassar".toRequestBody(textMedia),
            provinsiTujuan = "Sulawesi Selatan".toRequestBody(textMedia),
            alasanPindah = alasan.toRequestBody(textMedia),
            dokumenPendukung = partDoc
        ).enqueue(object : Callback<ApiResponse<Map<String, Any>>> {
            override fun onResponse(
                call: Call<ApiResponse<Map<String, Any>>>,
                response: Response<ApiResponse<Map<String, Any>>>
            ) {
                progress.dismiss()
                val body = response.body()
                if (response.isSuccessful && body != null && body.success) {
                    sessionManager.updateUserStatus("proses_pindah")
                    AlertDialog.Builder(this@ApplyLetterActivity)
                        .setTitle("Pengajuan Pindah Domisili Terkirim!")
                        .setMessage("Permohonan pindah domisili ke $alamatBaru, RT $rtNomor / RW $rwNomor, Kelurahan Laikang telah diteruskan ke Ketua RT untuk verifikasi tanda tangan digital.")
                        .setPositiveButton("Lihat Status Surat") { _, _ ->
                            val intent = Intent(this@ApplyLetterActivity, MainActivity::class.java).apply {
                                flags = Intent.FLAG_ACTIVITY_CLEAR_TOP or Intent.FLAG_ACTIVITY_SINGLE_TOP
                            }
                            startActivity(intent)
                            finish()
                        }
                        .setCancelable(false)
                        .show()
                } else {
                    val errMsg = body?.message ?: "Gagal mengirimkan permohonan pindah domisili."
                    AlertDialog.Builder(this@ApplyLetterActivity)
                        .setTitle("Pengajuan Gagal")
                        .setMessage(errMsg)
                        .setPositiveButton("Coba Lagi", null)
                        .show()
                }
            }

            override fun onFailure(call: Call<ApiResponse<Map<String, Any>>>, t: Throwable) {
                progress.dismiss()
                AlertDialog.Builder(this@ApplyLetterActivity)
                    .setTitle("Koneksi Terputus")
                    .setMessage("Tidak dapat menghubungi server SIPANTAS.\n\nDetail: ${t.localizedMessage}")
                    .setPositiveButton("Tutup", null)
                    .show()
            }
        })
    }

    private fun submitApplication() {
        val progress = ProgressDialog(this).apply {
            setMessage("Mengirim pengajuan surat ke Ketua RT...")
            setCancelable(false)
            show()
        }

        val apiService = ApiClient.getService(this)
        val userIdBody = sessionManager.getUserId().toString().toRequestBody("text/plain".toMediaTypeOrNull())
        val jenisSuratBody = letterType.toRequestBody("text/plain".toMediaTypeOrNull())
        val keperluanBody = etPurpose.text.toString().trim().toRequestBody("text/plain".toMediaTypeOrNull())
        val tujuanWilayahStr = if (rbKtpAsli.isChecked) "ktp_asli" else "tempat_kos"
        val tujuanBody = tujuanWilayahStr.toRequestBody("text/plain".toMediaTypeOrNull())

        var partLampiran: MultipartBody.Part? = null
        attachmentFile?.let { file ->
            val reqBody = file.asRequestBody("application/octet-stream".toMediaTypeOrNull())
            partLampiran = MultipartBody.Part.createFormData("dokumen_lampiran", file.name, reqBody)
        }

        apiService.createPengajuan(
            userId = userIdBody,
            jenisSurat = jenisSuratBody,
            keperluan = keperluanBody,
            tujuanWilayah = tujuanBody,
            lampiran = partLampiran
        ).enqueue(object : Callback<ApiResponse<Map<String, Any>>> {
            override fun onResponse(
                call: Call<ApiResponse<Map<String, Any>>>,
                response: Response<ApiResponse<Map<String, Any>>>
            ) {
                progress.dismiss()
                val body = response.body()
                if (response.isSuccessful && body != null && body.success) {
                    AlertDialog.Builder(this@ApplyLetterActivity)
                        .setTitle("Pengajuan Berhasil Dikirim!")
                        .setMessage("Permohonan Anda telah tercatat dalam sistem SIPANTAS dan langsung diteruskan ke Ketua RT untuk verifikasi tanda tangan digital.")
                        .setPositiveButton("Lihat Status Surat") { _, _ ->
                            val intent = Intent(this@ApplyLetterActivity, MainActivity::class.java).apply {
                                flags = Intent.FLAG_ACTIVITY_CLEAR_TOP or Intent.FLAG_ACTIVITY_SINGLE_TOP
                            }
                            startActivity(intent)
                            finish()
                        }
                        .setCancelable(false)
                        .show()
                } else {
                    val errMsg = body?.message ?: "Gagal mengirimkan pengajuan surat."
                    AlertDialog.Builder(this@ApplyLetterActivity)
                        .setTitle("Pengajuan Gagal")
                        .setMessage(errMsg)
                        .setPositiveButton("Coba Lagi", null)
                        .show()
                }
            }

            override fun onFailure(call: Call<ApiResponse<Map<String, Any>>>, t: Throwable) {
                progress.dismiss()
                AlertDialog.Builder(this@ApplyLetterActivity)
                    .setTitle("Koneksi Terputus")
                    .setMessage("Tidak dapat menghubungi server SIPANTAS.\n\nDetail: ${t.localizedMessage}")
                    .setPositiveButton("Tutup", null)
                    .show()
            }
        })
    }
}
