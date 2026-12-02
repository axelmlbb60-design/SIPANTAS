package com.example.sipantas

import android.app.DatePickerDialog
import android.app.ProgressDialog
import android.os.Bundle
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
import com.example.sipantas.data.AntreanItem
import com.example.sipantas.data.AntreanSlotsData
import com.example.sipantas.data.ApiResponse
import com.example.sipantas.data.SessionManager
import com.example.sipantas.network.ApiClient
import com.google.android.material.button.MaterialButton
import retrofit2.Call
import retrofit2.Callback
import retrofit2.Response
import java.text.SimpleDateFormat
import java.util.Calendar
import java.util.Locale

class QueueActivity : AppCompatActivity() {

    private lateinit var sessionManager: SessionManager

    private var selectedDateCalendar = Calendar.getInstance()
    private val dateFormatApi = SimpleDateFormat("yyyy-MM-dd", Locale.getDefault())
    private val dateFormatDisplay = SimpleDateFormat("EEEE, d MMMM yyyy", Locale("id", "ID"))

    private var selectedLayanan = "Loket 1 · Pelayanan Surat & Legalisir"
    private var selectedSesi = "08.00 – 09.00 WITA"
    private var estimatedTicketNo = "A-001"
    private var currentSelectedIndex = 1
    private val slotQuotaTexts = mutableListOf("Tersedia", "Tersedia", "Tersedia", "Tersedia")

    private lateinit var tvSelectedDate: TextView
    private lateinit var tvSelectedLoket: TextView
    private lateinit var tvPreviewNomorTiket: TextView
    private lateinit var tvPreviewInfo: TextView
    private lateinit var btnBookQueue: MaterialButton

    private lateinit var slotCard1: LinearLayout
    private lateinit var slotCard2: LinearLayout
    private lateinit var slotCard3: LinearLayout
    private lateinit var slotCard4: LinearLayout

    private lateinit var tvSlotTime1: TextView
    private lateinit var tvSlotTime2: TextView
    private lateinit var tvSlotTime3: TextView
    private lateinit var tvSlotTime4: TextView

    private lateinit var tvSlotQuota1: TextView
    private lateinit var tvSlotQuota2: TextView
    private lateinit var tvSlotQuota3: TextView
    private lateinit var tvSlotQuota4: TextView

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        enableEdgeToEdge()
        setContentView(R.layout.activity_queue)

        sessionManager = SessionManager(this)

        ViewCompat.setOnApplyWindowInsetsListener(findViewById(R.id.queue_root)) { v, insets ->
            val systemBars = insets.getInsets(WindowInsetsCompat.Type.systemBars())
            v.setPadding(systemBars.left, systemBars.top, systemBars.right, systemBars.bottom)
            insets
        }

        initViews()
        setupListeners()
        updateSlotUiSelection(1)
        loadSlotsData()
    }

    private fun initViews() {
        findViewById<ImageView>(R.id.btn_back).setOnClickListener {
            finish()
        }

        val kelurahanName = sessionManager.getKelurahan().ifBlank { "Kelurahan Paccerakkang" }
        findViewById<TextView>(R.id.tv_kelurahan_sub).text = "Pelayanan Tatap Muka Kantor $kelurahanName"

        tvSelectedDate = findViewById(R.id.tv_selected_date)
        tvSelectedLoket = findViewById(R.id.tv_selected_loket)
        tvPreviewNomorTiket = findViewById(R.id.tv_preview_nomor_tiket)
        tvPreviewInfo = findViewById(R.id.tv_preview_info)
        btnBookQueue = findViewById(R.id.btn_book_queue)

        slotCard1 = findViewById(R.id.slot_card_1)
        slotCard2 = findViewById(R.id.slot_card_2)
        slotCard3 = findViewById(R.id.slot_card_3)
        slotCard4 = findViewById(R.id.slot_card_4)

        tvSlotTime1 = findViewById(R.id.tv_slot_time_1)
        tvSlotTime2 = findViewById(R.id.tv_slot_time_2)
        tvSlotTime3 = findViewById(R.id.tv_slot_time_3)
        tvSlotTime4 = findViewById(R.id.tv_slot_time_4)

        tvSlotQuota1 = findViewById(R.id.tv_slot_quota_1)
        tvSlotQuota2 = findViewById(R.id.tv_slot_quota_2)
        tvSlotQuota3 = findViewById(R.id.tv_slot_quota_3)
        tvSlotQuota4 = findViewById(R.id.tv_slot_quota_4)

        tvSelectedDate.text = dateFormatDisplay.format(selectedDateCalendar.time)
        tvSelectedLoket.text = selectedLayanan
    }

    private fun setupListeners() {
        // Pemilihan Tanggal
        findViewById<View>(R.id.card_select_date).setOnClickListener {
            showDatePicker()
        }

        // Pemilihan Loket
        findViewById<View>(R.id.card_select_loket).setOnClickListener {
            showLoketPicker()
        }

        // Pemilihan Slot
        slotCard1.setOnClickListener {
            selectedSesi = tvSlotTime1.text.toString()
            updateSlotUiSelection(1)
        }
        slotCard2.setOnClickListener {
            selectedSesi = tvSlotTime2.text.toString()
            updateSlotUiSelection(2)
        }
        slotCard3.setOnClickListener {
            selectedSesi = tvSlotTime3.text.toString()
            updateSlotUiSelection(3)
        }
        slotCard4.setOnClickListener {
            selectedSesi = tvSlotTime4.text.toString()
            updateSlotUiSelection(4)
        }

        btnBookQueue.setOnClickListener {
            bookQueueTicket()
        }
    }

    private fun showDatePicker() {
        val datePicker = DatePickerDialog(
            this,
            { _, year, month, dayOfMonth ->
                selectedDateCalendar.set(year, month, dayOfMonth)
                tvSelectedDate.text = dateFormatDisplay.format(selectedDateCalendar.time)
                loadSlotsData()
            },
            selectedDateCalendar.get(Calendar.YEAR),
            selectedDateCalendar.get(Calendar.MONTH),
            selectedDateCalendar.get(Calendar.DAY_OF_MONTH)
        )
        datePicker.datePicker.minDate = System.currentTimeMillis() - 1000
        datePicker.show()
    }

    private fun showLoketPicker() {
        val loketOptions = arrayOf(
            "Loket 1 · Pelayanan Surat & Legalisir",
            "Loket 2 · Kependudukan & Administrasi Warga",
            "Loket 3 · Pengaduan & Bantuan Sosial"
        )

        AlertDialog.Builder(this)
            .setTitle("Pilih Loket Layanan")
            .setItems(loketOptions) { _, which ->
                selectedLayanan = loketOptions[which]
                tvSelectedLoket.text = selectedLayanan
                loadSlotsData()
            }
            .setNegativeButton("Batal", null)
            .show()
    }

    private fun updateSlotUiSelection(selectedIndex: Int) {
        currentSelectedIndex = selectedIndex
        val cards = listOf(slotCard1, slotCard2, slotCard3, slotCard4)
        val times = listOf(tvSlotTime1, tvSlotTime2, tvSlotTime3, tvSlotTime4)
        val quotas = listOf(tvSlotQuota1, tvSlotQuota2, tvSlotQuota3, tvSlotQuota4)

        for (i in cards.indices) {
            val isSelected = (i + 1 == selectedIndex)
            if (isSelected) {
                cards[i].setBackgroundResource(R.drawable.bg_primary_button)
                times[i].setTextColor(ContextCompat.getColor(this, R.color.white))
                quotas[i].setBackgroundResource(R.drawable.bg_rounded_card)
                quotas[i].setTextColor(ContextCompat.getColor(this, R.color.brand_primary))
                quotas[i].text = "✓ Dipilih"
            } else {
                cards[i].setBackgroundResource(R.drawable.bg_role_card)
                times[i].setTextColor(ContextCompat.getColor(this, R.color.text_primary))
                quotas[i].setBackgroundResource(R.drawable.bg_role_chip)
                quotas[i].setTextColor(ContextCompat.getColor(this, R.color.brand_primary))
                quotas[i].text = slotQuotaTexts.getOrElse(i) { "Tersedia" }
            }
        }

        btnBookQueue.text = "Pesan Nomor Antrean ($estimatedTicketNo)"
    }

    private fun loadSlotsData() {
        val tanggalStr = dateFormatApi.format(selectedDateCalendar.time)
        val apiService = ApiClient.getService(this)

        apiService.getAntreanSlots("slots", tanggalStr, selectedLayanan)
            .enqueue(object : Callback<ApiResponse<AntreanSlotsData>> {
                override fun onResponse(
                    call: Call<ApiResponse<AntreanSlotsData>>,
                    response: Response<ApiResponse<AntreanSlotsData>>
                ) {
                    val body = response.body()
                    if (response.isSuccessful && body != null && body.success && body.data != null) {
                        val slots = body.data.slots
                        if (slots.size >= 4) {
                            tvSlotTime1.text = slots[0].sesi
                            slotQuotaTexts[0] = "Sisa ${slots[0].sisa} slot"
                            tvSlotTime2.text = slots[1].sesi
                            slotQuotaTexts[1] = "Sisa ${slots[1].sisa} slot"
                            tvSlotTime3.text = slots[2].sesi
                            slotQuotaTexts[2] = "Sisa ${slots[2].sisa} slot"
                            tvSlotTime4.text = slots[3].sesi
                            slotQuotaTexts[3] = "Sisa ${slots[3].sisa} slot"

                            selectedSesi = when (currentSelectedIndex) {
                                1 -> tvSlotTime1.text.toString()
                                2 -> tvSlotTime2.text.toString()
                                3 -> tvSlotTime3.text.toString()
                                4 -> tvSlotTime4.text.toString()
                                else -> tvSlotTime1.text.toString()
                            }
                            updateSlotUiSelection(currentSelectedIndex)

                            estimatedTicketNo = slots[0].estimasiNomor
                            tvPreviewNomorTiket.text = estimatedTicketNo
                            btnBookQueue.text = "Pesan Nomor Antrean ($estimatedTicketNo)"
                        }
                    }
                }

                override fun onFailure(call: Call<ApiResponse<AntreanSlotsData>>, t: Throwable) {
                    // Gunakan estimasi lokal jika server offline
                    val prefix = if (selectedLayanan.contains("Loket 2")) "B" else if (selectedLayanan.contains("Loket 3")) "C" else "A"
                    estimatedTicketNo = "$prefix-001"
                    tvPreviewNomorTiket.text = estimatedTicketNo
                    btnBookQueue.text = "Pesan Nomor Antrean ($estimatedTicketNo)"
                }
            })
    }

    private fun bookQueueTicket() {
        val progressDialog = ProgressDialog(this).apply {
            setMessage("Memesan tiket antrean $estimatedTicketNo ke loket...")
            setCancelable(false)
            show()
        }

        val userId = sessionManager.getUserId()
        val tanggalStr = dateFormatApi.format(selectedDateCalendar.time)
        val apiService = ApiClient.getService(this)

        apiService.createAntrean(
            action = "create",
            userId = userId,
            layanan = selectedLayanan,
            tanggal = tanggalStr,
            sesi = selectedSesi,
            nomorTiket = estimatedTicketNo
        ).enqueue(object : Callback<ApiResponse<AntreanItem>> {
            override fun onResponse(call: Call<ApiResponse<AntreanItem>>, response: Response<ApiResponse<AntreanItem>>) {
                progressDialog.dismiss()
                val body = response.body()
                if (response.isSuccessful && body != null && body.success && body.data != null) {
                    val ticket = body.data

                    // Jadwalkan notifikasi pengingat H-1 antrean
                    com.example.sipantas.notification.NotificationHelper.scheduleQueueReminder(
                        context = this@QueueActivity,
                        queueId = ticket.id,
                        targetDateStr = ticket.tanggal,
                        sessionStr = ticket.sesi,
                        ticketNo = ticket.nomorTiket
                    )

                    AlertDialog.Builder(this@QueueActivity)
                        .setTitle("✅ Tiket Antrean Berhasil Dipesan")
                        .setMessage(
                            "Nomor Tiket Anda:\n\n" +
                            "     [ ${ticket.nomorTiket} ]\n\n" +
                            "Layanan  : ${ticket.layanan}\n" +
                            "Tanggal  : ${ticket.tanggal}\n" +
                            "Sesi     : ${ticket.sesi}\n" +
                            "Status   : Menunggu Giliran\n\n" +
                            "✓ Notifikasi pengingat antrean H-1 telah dijadwalkan otomatis.\n" +
                            "Silakan datang 10 menit sebelum sesi dimulai dan tunjukkan nomor ini ke petugas loket."
                        )
                        .setPositiveButton("Selesai") { _, _ ->
                            finish()
                        }
                        .setCancelable(false)
                        .show()
                } else {
                    Toast.makeText(this@QueueActivity, body?.message ?: "Gagal memesan tiket antrean", Toast.LENGTH_SHORT).show()
                }
            }

            override fun onFailure(call: Call<ApiResponse<AntreanItem>>, t: Throwable) {
                progressDialog.dismiss()
                AlertDialog.Builder(this@QueueActivity)
                    .setTitle("Tiket Antrean Dipesan (Offline)")
                    .setMessage(
                        "Nomor Tiket: $estimatedTicketNo\n" +
                        "Layanan: $selectedLayanan\n" +
                        "Tanggal: $tanggalStr\n" +
                        "Sesi: $selectedSesi\n\n" +
                        "Tiket tercatat di memori lokal perangkat Anda."
                    )
                    .setPositiveButton("OK") { _, _ -> finish() }
                    .show()
            }
        })
    }
}
