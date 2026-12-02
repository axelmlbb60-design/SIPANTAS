package com.example.sipantas

import android.app.DatePickerDialog
import android.os.Bundle
import android.view.LayoutInflater
import android.view.View
import android.view.ViewGroup
import android.widget.ImageView
import android.widget.TextView
import android.widget.Toast
import androidx.activity.enableEdgeToEdge
import androidx.appcompat.app.AppCompatActivity
import androidx.core.content.ContextCompat
import androidx.core.view.ViewCompat
import androidx.core.view.WindowInsetsCompat
import androidx.recyclerview.widget.LinearLayoutManager
import androidx.recyclerview.widget.RecyclerView
import com.example.sipantas.data.AntreanItem
import com.example.sipantas.data.ApiResponse
import com.example.sipantas.data.SessionManager
import com.example.sipantas.network.ApiClient
import retrofit2.Call
import retrofit2.Callback
import retrofit2.Response
import java.text.SimpleDateFormat
import java.util.Calendar
import java.util.Locale

class JadwalAntreanActivity : AppCompatActivity() {

    private lateinit var sessionManager: SessionManager
    private lateinit var rvJadwal: RecyclerView
    private lateinit var containerEmpty: View
    private lateinit var tvSelectedDate: TextView
    private lateinit var tvTotalBadge: TextView

    private val selectedDateCalendar = Calendar.getInstance()
    private val dateFormatApi = SimpleDateFormat("yyyy-MM-dd", Locale.getDefault())
    private val dateFormatDisplay = SimpleDateFormat("EEEE, d MMMM yyyy", Locale("id", "ID"))

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        enableEdgeToEdge()
        setContentView(R.layout.activity_jadwal_antrean)

        sessionManager = SessionManager(this)

        ViewCompat.setOnApplyWindowInsetsListener(findViewById(R.id.jadwal_antrean_root)) { v, insets ->
            val systemBars = insets.getInsets(WindowInsetsCompat.Type.systemBars())
            v.setPadding(systemBars.left, systemBars.top, systemBars.right, systemBars.bottom)
            insets
        }

        findViewById<ImageView>(R.id.btn_back).setOnClickListener {
            finish()
        }

        val kelurahan = sessionManager.getKelurahan().ifBlank { "Kelurahan Laikang" }
        findViewById<TextView>(R.id.tv_kelurahan_sub).text = "Pelayanan Kantor $kelurahan"

        rvJadwal = findViewById(R.id.rv_jadwal_antrean)
        containerEmpty = findViewById(R.id.container_empty)
        tvSelectedDate = findViewById(R.id.tv_selected_date)
        tvTotalBadge = findViewById(R.id.tv_total_antrean_badge)

        rvJadwal.layoutManager = LinearLayoutManager(this)

        updateDateDisplay()

        findViewById<View>(R.id.card_date_filter).setOnClickListener {
            showDatePicker()
        }

        loadQueueSchedule()
    }

    private fun updateDateDisplay() {
        tvSelectedDate.text = dateFormatDisplay.format(selectedDateCalendar.time)
    }

    private fun showDatePicker() {
        DatePickerDialog(
            this,
            { _, year, month, dayOfMonth ->
                selectedDateCalendar.set(year, month, dayOfMonth)
                updateDateDisplay()
                loadQueueSchedule()
            },
            selectedDateCalendar.get(Calendar.YEAR),
            selectedDateCalendar.get(Calendar.MONTH),
            selectedDateCalendar.get(Calendar.DAY_OF_MONTH)
        ).show()
    }

    private fun loadQueueSchedule() {
        val tanggalStr = dateFormatApi.format(selectedDateCalendar.time)
        val apiService = ApiClient.getService(this)

        // Kelurahan gets all queues for the selected date
        apiService.getAntreanList(userId = null, tanggal = tanggalStr)
            .enqueue(object : Callback<ApiResponse<List<AntreanItem>>> {
                override fun onResponse(
                    call: Call<ApiResponse<List<AntreanItem>>>,
                    response: Response<ApiResponse<List<AntreanItem>>>
                ) {
                    val list = response.body()?.data ?: emptyList()
                    tvTotalBadge.text = "${list.size} Antrean"

                    if (list.isEmpty()) {
                        containerEmpty.visibility = View.VISIBLE
                        rvJadwal.visibility = View.GONE
                    } else {
                        containerEmpty.visibility = View.GONE
                        rvJadwal.visibility = View.VISIBLE
                        rvJadwal.adapter = JadwalAntreanAdapter(list)
                    }
                }

                override fun onFailure(call: Call<ApiResponse<List<AntreanItem>>>, t: Throwable) {
                    Toast.makeText(this@JadwalAntreanActivity, "Gagal memuat jadwal antrean: ${t.localizedMessage}", Toast.LENGTH_SHORT).show()
                }
            })
    }

    inner class JadwalAntreanAdapter(private val list: List<AntreanItem>) :
        RecyclerView.Adapter<JadwalAntreanAdapter.ViewHolder>() {

        inner class ViewHolder(view: View) : RecyclerView.ViewHolder(view) {
            val tvNomorTiket: TextView = view.findViewById(R.id.tv_nomor_tiket)
            val tvNamaWarga: TextView = view.findViewById(R.id.tv_nama_warga)
            val tvNikWarga: TextView = view.findViewById(R.id.tv_nik_warga)
            val tvLayanan: TextView = view.findViewById(R.id.tv_layanan_loket)
            val tvSesi: TextView = view.findViewById(R.id.tv_sesi_waktu)
            val tvStatus: TextView = view.findViewById(R.id.tv_status_antrean)
        }

        override fun onCreateViewHolder(parent: ViewGroup, viewType: Int): ViewHolder {
            val view = LayoutInflater.from(parent.context).inflate(R.layout.item_jadwal_antrean, parent, false)
            return ViewHolder(view)
        }

        override fun onBindViewHolder(holder: ViewHolder, position: Int) {
            val item = list[position]
            holder.tvNomorTiket.text = item.nomorTiket
            holder.tvNamaWarga.text = item.namaLengkap ?: "Warga Pemohon"
            holder.tvNikWarga.text = if (!item.nik.isNullOrBlank()) "NIK: ${item.nik}" else "NIK: Terdaftar"
            holder.tvLayanan.text = item.layanan
            holder.tvSesi.text = "🕒 Sesi: ${item.sesi}"

            when (item.status.lowercase()) {
                "selesai" -> {
                    holder.tvStatus.text = "Selesai"
                    holder.tvStatus.setTextColor(ContextCompat.getColor(this@JadwalAntreanActivity, R.color.status_success))
                }
                "dipanggil" -> {
                    holder.tvStatus.text = "Dipanggil"
                    holder.tvStatus.setTextColor(ContextCompat.getColor(this@JadwalAntreanActivity, R.color.brand_primary))
                }
                else -> {
                    holder.tvStatus.text = "Menunggu"
                    holder.tvStatus.setTextColor(ContextCompat.getColor(this@JadwalAntreanActivity, R.color.status_pending))
                }
            }
        }

        override fun getItemCount() = list.size
    }
}