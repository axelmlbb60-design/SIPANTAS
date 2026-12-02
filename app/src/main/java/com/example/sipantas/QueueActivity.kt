package com.example.sipantas

import com.example.sipantas.ui.KeyboardInsetsHelper
import android.app.DatePickerDialog
import android.app.ProgressDialog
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
import androidx.core.widget.NestedScrollView
import com.example.sipantas.data.AntreanItem
import com.example.sipantas.data.AntreanSlotsData
import com.example.sipantas.data.ApiResponse
import com.example.sipantas.data.SessionManager
import com.example.sipantas.network.ApiClient
import com.example.sipantas.notification.NotificationHelper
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
    private var editingQueueItem: AntreanItem? = null
    private val slotQuotaTexts = mutableListOf("Tersedia", "Tersedia", "Tersedia", "Tersedia")
    private val slotEstimatedNumbers = mutableListOf("A-001", "A-001", "A-001", "A-001")

    private lateinit var scrollQueue: NestedScrollView
    private lateinit var containerMyQueues: LinearLayout
    private lateinit var containerMyQueueItems: LinearLayout
    private lateinit var cardEditModeBanner: LinearLayout
    private lateinit var tvEditModeTitle: TextView
    private lateinit var btnCancelEditMode: MaterialButton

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

        KeyboardInsetsHelper.apply(findViewById(R.id.queue_root))

        initViews()
        setupListeners()
        updateSlotUiSelection(1)
        loadMyQueues()
        loadSlotsData()
    }

    override fun onResume() {
        super.onResume()
        loadMyQueues()
    }

    private fun initViews() {
        findViewById<ImageView>(R.id.btn_back).setOnClickListener {
            finish()
        }

        val kelurahanName = sessionManager.getKelurahan().ifBlank { "Kelurahan Laikang" }
        findViewById<TextView>(R.id.tv_kelurahan_sub).text = "Pelayanan Tatap Muka Kantor $kelurahanName"

        scrollQueue = findViewById(R.id.scroll_queue)
        containerMyQueues = findViewById(R.id.container_my_queues)
        containerMyQueueItems = findViewById(R.id.container_my_queue_items)
        cardEditModeBanner = findViewById(R.id.card_edit_mode_banner)
        tvEditModeTitle = findViewById(R.id.tv_edit_mode_title)
        btnCancelEditMode = findViewById(R.id.btn_cancel_edit_mode)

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
        findViewById<View>(R.id.card_select_date).setOnClickListener {
            showDatePicker()
        }

        findViewById<View>(R.id.card_select_loket).setOnClickListener {
            showLoketPicker()
        }

        btnCancelEditMode.setOnClickListener {
            exitEditMode()
        }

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
            submitBookingOrUpdate()
        }
    }

    private fun getLoketPrefix(layanan: String): String {
        return when {
            layanan.contains("Loket 2", ignoreCase = true) || layanan.contains("Kependudukan", ignoreCase = true) -> "B"
            layanan.contains("Loket 3", ignoreCase = true) || layanan.contains("Pengaduan", ignoreCase = true) -> "C"
            else -> "A"
        }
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

        estimatedTicketNo = slotEstimatedNumbers.getOrElse(selectedIndex - 1) { estimatedTicketNo }

        val editing = editingQueueItem
        if (editing != null) {
            val selectedDateStr = dateFormatApi.format(selectedDateCalendar.time)
            val sameDateAndPrefix = (selectedDateStr == editing.tanggal &&
                getLoketPrefix(selectedLayanan) == editing.nomorTiket.take(1).uppercase())
            val displayTicket = if (sameDateAndPrefix) editing.nomorTiket else estimatedTicketNo
            tvPreviewNomorTiket.text = displayTicket
            tvPreviewInfo.text = if (sameDateAndPrefix) {
                "Nomor tiket tetap (${editing.nomorTiket}) karena tanggal & loket sama."
            } else {
                "Nomor antrean baru otomatis menyesuaikan tanggal/loket tujuan."
            }
            btnBookQueue.text = "Simpan Perubahan Jadwal ($displayTicket)"
        } else {
            tvPreviewNomorTiket.text = estimatedTicketNo
            tvPreviewInfo.text = "Nomor antrean otomatis diberikan sesuai urutan kedatangan loket."
            btnBookQueue.text = "Pesan Nomor Antrean ($estimatedTicketNo)"
        }
    }

    private fun loadMyQueues() {
        val userId = sessionManager.getUserId()
        if (userId <= 0) return

        ApiClient.getService(this).getAntreanList(userId = userId)
            .enqueue(object : Callback<ApiResponse<List<AntreanItem>>> {
                override fun onResponse(
                    call: Call<ApiResponse<List<AntreanItem>>>,
                    response: Response<ApiResponse<List<AntreanItem>>>
                ) {
                    val rawList = response.body()?.data ?: emptyList()
                    val sorted = rawList.sortedWith(
                        compareBy<AntreanItem> {
                            when (it.status) {
                                "dipanggil" -> 0
                                "menunggu" -> 1
                                "selesai" -> 2
                                else -> 3
                            }
                        }.thenByDescending { it.id }
                    ).take(5)

                    renderMyQueues(sorted)
                }

                override fun onFailure(call: Call<ApiResponse<List<AntreanItem>>>, t: Throwable) {
                    // Abaikan jika offline
                }
            })
    }

    private fun renderMyQueues(list: List<AntreanItem>) {
        containerMyQueueItems.removeAllViews()
        if (list.isEmpty()) {
            containerMyQueues.visibility = View.GONE
            return
        }

        containerMyQueues.visibility = View.VISIBLE
        val inflater = LayoutInflater.from(this)

        for (item in list) {
            val view = inflater.inflate(R.layout.item_antrean_warga, containerMyQueueItems, false)
            val tvTicket = view.findViewById<TextView>(R.id.tv_my_queue_ticket)
            val tvLoket = view.findViewById<TextView>(R.id.tv_my_queue_loket)
            val tvDateSession = view.findViewById<TextView>(R.id.tv_my_queue_date_session)
            val tvStatus = view.findViewById<TextView>(R.id.tv_my_queue_status)
            val layoutActions = view.findViewById<View>(R.id.layout_my_queue_actions)
            val btnEdit = view.findViewById<MaterialButton>(R.id.btn_edit_my_queue)
            val btnCancel = view.findViewById<MaterialButton>(R.id.btn_cancel_my_queue)

            tvTicket.text = item.nomorTiket
            tvLoket.text = item.layanan
            tvDateSession.text = "📅 ${item.tanggal} · ${item.sesi}"

            when (item.status) {
                "menunggu" -> {
                    tvStatus.text = "Menunggu"
                    tvStatus.setTextColor(ContextCompat.getColor(this, R.color.status_pending))
                    layoutActions.visibility = View.VISIBLE
                }
                "dipanggil" -> {
                    tvStatus.text = "Dipanggil"
                    tvStatus.setTextColor(ContextCompat.getColor(this, R.color.brand_primary))
                    layoutActions.visibility = View.GONE
                }
                "selesai" -> {
                    tvStatus.text = "Selesai"
                    tvStatus.setTextColor(ContextCompat.getColor(this, R.color.status_success))
                    layoutActions.visibility = View.GONE
                }
                else -> {
                    tvStatus.text = "Dibatalkan"
                    tvStatus.setTextColor(ContextCompat.getColor(this, R.color.status_danger))
                    layoutActions.visibility = View.GONE
                }
            }

            btnEdit.setOnClickListener {
                enterEditMode(item)
            }
            btnCancel.setOnClickListener {
                confirmCancelQueue(item)
            }

            containerMyQueueItems.addView(view)
        }
    }

    private fun enterEditMode(item: AntreanItem) {
        editingQueueItem = item
        try {
            val parsedDate = dateFormatApi.parse(item.tanggal)
            if (parsedDate != null) {
                selectedDateCalendar.time = parsedDate
                tvSelectedDate.text = dateFormatDisplay.format(selectedDateCalendar.time)
            }
        } catch (_: Exception) {
        }

        selectedLayanan = item.layanan
        tvSelectedLoket.text = selectedLayanan

        val matchedIndex = when {
            item.sesi.contains("08.00") -> 1
            item.sesi.contains("09.00") -> 2
            item.sesi.contains("10.00") -> 3
            item.sesi.contains("13.00") -> 4
            else -> 1
        }
        selectedSesi = item.sesi
        updateSlotUiSelection(matchedIndex)

        cardEditModeBanner.visibility = View.VISIBLE
        tvEditModeTitle.text = "Mode Ubah Jadwal · Tiket ${item.nomorTiket}"

        loadSlotsData()
        scrollQueue.post {
            scrollQueue.smoothScrollTo(0, cardEditModeBanner.top)
        }
    }

    private fun exitEditMode() {
        editingQueueItem = null
        cardEditModeBanner.visibility = View.GONE
        updateSlotUiSelection(currentSelectedIndex)
    }

    private fun confirmCancelQueue(item: AntreanItem) {
        AlertDialog.Builder(this)
            .setTitle("Batalkan Antrean ${item.nomorTiket}?")
            .setMessage("Antrean pada ${item.tanggal} (${item.sesi}) akan dibatalkan. Setelah dibatalkan, Anda dapat langsung memesan nomor atau jadwal baru.")
            .setPositiveButton("Ya, Batalkan") { _, _ ->
                performCancelQueue(item)
            }
            .setNegativeButton("Tidak", null)
            .show()
    }

    private fun performCancelQueue(item: AntreanItem) {
        val progressDialog = ProgressDialog(this).apply {
            setMessage("Membatalkan antrean ${item.nomorTiket}...")
            setCancelable(false)
            show()
        }

        ApiClient.getService(this).cancelAntrean(
            action = "cancel",
            id = item.id,
            userId = sessionManager.getUserId()
        ).enqueue(object : Callback<ApiResponse<Void>> {
            override fun onResponse(call: Call<ApiResponse<Void>>, response: Response<ApiResponse<Void>>) {
                progressDialog.dismiss()
                val body = response.body()
                if (response.isSuccessful && body != null && body.success) {
                    NotificationHelper.cancelQueueReminder(this@QueueActivity, item.id)
                    if (editingQueueItem?.id == item.id) {
                        exitEditMode()
                    }
                    loadMyQueues()
                    loadSlotsData()
                    Toast.makeText(
                        this@QueueActivity,
                        "Antrean ${item.nomorTiket} dibatalkan. Silakan pilih jadwal baru untuk memesan ulang.",
                        Toast.LENGTH_LONG
                    ).show()
                } else {
                    val errRaw = try { response.errorBody()?.string() } catch (_: Exception) { null }
                    val msg = extractErrorMessage(body?.message, errRaw, "Gagal membatalkan antrean")
                    Toast.makeText(this@QueueActivity, msg, Toast.LENGTH_LONG).show()
                }
            }

            override fun onFailure(call: Call<ApiResponse<Void>>, t: Throwable) {
                progressDialog.dismiss()
                Toast.makeText(this@QueueActivity, "Koneksi gagal: ${t.localizedMessage}", Toast.LENGTH_SHORT).show()
            }
        })
    }

    private fun extractErrorMessage(bodyMsg: String?, rawErrorBody: String?, fallback: String): String {
        val parsedErr = try {
            if (!rawErrorBody.isNullOrBlank()) org.json.JSONObject(rawErrorBody).optString("message") else null
        } catch (_: Exception) { null }
        return bodyMsg?.takeIf { it.isNotBlank() }
            ?: parsedErr?.takeIf { it.isNotBlank() }
            ?: fallback
    }

    private fun submitBookingOrUpdate() {
        val editing = editingQueueItem
        if (editing != null) {
            updateExistingQueue(editing)
        } else {
            bookQueueTicket()
        }
    }

    private fun updateExistingQueue(editing: AntreanItem) {
        val progressDialog = ProgressDialog(this).apply {
            setMessage("Memperbarui jadwal antrean ${editing.nomorTiket}...")
            setCancelable(false)
            show()
        }

        val userId = sessionManager.getUserId()
        val tanggalStr = dateFormatApi.format(selectedDateCalendar.time)
        ApiClient.getService(this).updateAntrean(
            action = "update",
            id = editing.id,
            userId = userId,
            layanan = selectedLayanan,
            tanggal = tanggalStr,
            sesi = selectedSesi
        ).enqueue(object : Callback<ApiResponse<AntreanItem>> {
            override fun onResponse(call: Call<ApiResponse<AntreanItem>>, response: Response<ApiResponse<AntreanItem>>) {
                progressDialog.dismiss()
                val body = response.body()
                if (response.isSuccessful && body != null && body.success && body.data != null) {
                    val ticket = body.data
                    NotificationHelper.scheduleQueueReminder(
                        context = this@QueueActivity,
                        queueId = ticket.id,
                        targetDateStr = ticket.tanggal,
                        sessionStr = ticket.sesi,
                        ticketNo = ticket.nomorTiket
                    )
                    exitEditMode()
                    loadMyQueues()
                    loadSlotsData()

                    AlertDialog.Builder(this@QueueActivity)
                        .setTitle("✅ Jadwal Antrean Diperbarui")
                        .setMessage(
                            "Nomor Tiket Anda:\n\n" +
                            "     [ ${ticket.nomorTiket} ]\n\n" +
                            "Layanan  : ${ticket.layanan}\n" +
                            "Tanggal  : ${ticket.tanggal}\n" +
                            "Sesi     : ${ticket.sesi}\n\n" +
                            "✓ Pengingat antrean H-1 otomatis diperbarui."
                        )
                        .setPositiveButton("OK", null)
                        .show()
                } else {
                    val rawErr = try { response.errorBody()?.string() } catch (_: Exception) { null }
                    val msg = extractErrorMessage(body?.message, rawErr, "Gagal memperbarui jadwal antrean")
                    AlertDialog.Builder(this@QueueActivity)
                        .setTitle("Gagal Mengubah Antrean")
                        .setMessage(msg)
                        .setPositiveButton("Tutup", null)
                        .show()
                }
            }

            override fun onFailure(call: Call<ApiResponse<AntreanItem>>, t: Throwable) {
                progressDialog.dismiss()
                AlertDialog.Builder(this@QueueActivity)
                    .setTitle("Koneksi Gagal")
                    .setMessage("Tidak dapat menghubungi server.\n\nDetail: ${t.localizedMessage}")
                    .setPositiveButton("Tutup", null)
                    .show()
            }
        })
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
                            slotEstimatedNumbers[0] = slots[0].estimasiNomor
                            tvSlotTime2.text = slots[1].sesi
                            slotQuotaTexts[1] = "Sisa ${slots[1].sisa} slot"
                            slotEstimatedNumbers[1] = slots[1].estimasiNomor
                            tvSlotTime3.text = slots[2].sesi
                            slotQuotaTexts[2] = "Sisa ${slots[2].sisa} slot"
                            slotEstimatedNumbers[2] = slots[2].estimasiNomor
                            tvSlotTime4.text = slots[3].sesi
                            slotQuotaTexts[3] = "Sisa ${slots[3].sisa} slot"
                            slotEstimatedNumbers[3] = slots[3].estimasiNomor

                            selectedSesi = when (currentSelectedIndex) {
                                1 -> tvSlotTime1.text.toString()
                                2 -> tvSlotTime2.text.toString()
                                3 -> tvSlotTime3.text.toString()
                                4 -> tvSlotTime4.text.toString()
                                else -> tvSlotTime1.text.toString()
                            }
                            updateSlotUiSelection(currentSelectedIndex)
                        }
                    }
                }

                override fun onFailure(call: Call<ApiResponse<AntreanSlotsData>>, t: Throwable) {
                    // Gunakan estimasi lokal jika server offline
                    val prefix = getLoketPrefix(selectedLayanan)
                    for (i in 0..3) {
                        slotEstimatedNumbers[i] = "$prefix-001"
                    }
                    updateSlotUiSelection(currentSelectedIndex)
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
                    NotificationHelper.scheduleQueueReminder(
                        context = this@QueueActivity,
                        queueId = ticket.id,
                        targetDateStr = ticket.tanggal,
                        sessionStr = ticket.sesi,
                        ticketNo = ticket.nomorTiket
                    )

                    loadMyQueues()
                    loadSlotsData()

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
                        .setPositiveButton("Lihat Tiket Saya", null)
                        .setNeutralButton("Kembali ke Beranda") { _, _ ->
                            finish()
                        }
                        .setCancelable(false)
                        .show()
                } else {
                    val rawErr = try { response.errorBody()?.string() } catch (_: Exception) { null }
                    val msg = extractErrorMessage(body?.message, rawErr, "Gagal memesan tiket antrean")
                    AlertDialog.Builder(this@QueueActivity)
                        .setTitle("Gagal Memesan Antrean")
                        .setMessage(msg)
                        .setPositiveButton("Tutup", null)
                        .show()
                }
            }

            override fun onFailure(call: Call<ApiResponse<AntreanItem>>, t: Throwable) {
                progressDialog.dismiss()
                AlertDialog.Builder(this@QueueActivity)
                    .setTitle("Koneksi Gagal")
                    .setMessage("Tidak dapat terhubung ke server untuk memesan antrean.\n\nDetail: ${t.localizedMessage}")
                    .setPositiveButton("Tutup", null)
                    .show()
            }
        })
    }
}
