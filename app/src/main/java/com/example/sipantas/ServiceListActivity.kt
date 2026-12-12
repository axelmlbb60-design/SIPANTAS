package com.example.sipantas

import com.example.sipantas.ui.KeyboardInsetsHelper
import android.content.Intent
import android.os.Bundle
import android.view.View
import android.widget.LinearLayout
import android.widget.TextView
import android.widget.Toast
import androidx.activity.enableEdgeToEdge
import androidx.appcompat.app.AppCompatActivity
import androidx.core.content.ContextCompat
import androidx.core.view.ViewCompat
import androidx.core.view.WindowInsetsCompat
import androidx.recyclerview.widget.LinearLayoutManager
import androidx.recyclerview.widget.RecyclerView
import com.example.sipantas.data.ApiResponse
import com.example.sipantas.data.PengajuanItem
import com.example.sipantas.data.SessionManager
import com.example.sipantas.network.ApiClient
import com.example.sipantas.ui.BottomNavHelper
import com.google.android.material.button.MaterialButton
import retrofit2.Call
import retrofit2.Callback
import retrofit2.Response

class ServiceListActivity : AppCompatActivity() {

    private lateinit var sessionManager: SessionManager
    private lateinit var adapter: SubmissionAdapter
    private val allSubmissions = mutableListOf<PengajuanItem>()
    private val displayedSubmissions = mutableListOf<PengajuanItem>()

    // Filter tab: 0 = Belum Ditandatangani / Perlu Tindakan, 1 = Sudah Ditandatangani / Riwayat
    private var selectedTab: Int = 0

    private lateinit var tvHeaderTitle: TextView
    private lateinit var bannerOfficer: LinearLayout
    private lateinit var tvOfficerBannerTitle: TextView
    private lateinit var tvOfficerBannerDesc: TextView
    private lateinit var containerWargaActions: LinearLayout
    private lateinit var btnToggleApplyNew: MaterialButton
    private lateinit var containerServiceCatalog: LinearLayout
    private lateinit var tvSubmissionsTitle: TextView
    private lateinit var containerOfficerTabs: LinearLayout
    private lateinit var tabPendingAction: TextView
    private lateinit var tabCompletedAction: TextView
    private lateinit var containerEmpty: LinearLayout
    private lateinit var tvEmptyMsg: TextView
    private lateinit var rvSubmissions: RecyclerView

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        enableEdgeToEdge()
        setContentView(R.layout.activity_service_list)

        sessionManager = SessionManager(this)

        KeyboardInsetsHelper.apply(findViewById(R.id.service_root), includeBottomSystemBar = false)

        initViews()
        setupBottomNav()
        setupRoleUi()
        setupServiceCatalog()
        setupOfficerTabs()
    }

    override fun onResume() {
        super.onResume()
        BottomNavHelper.setupBottomNav(this, BottomNavHelper.TAB_PENGAJUAN)
        com.example.sipantas.notification.UserNotificationSync.sync(this)
        loadSubmissions()
    }

    private fun initViews() {
        tvHeaderTitle = findViewById(R.id.tv_service_header_title)
        bannerOfficer = findViewById(R.id.banner_officer)
        tvOfficerBannerTitle = findViewById(R.id.tv_officer_banner_title)
        tvOfficerBannerDesc = findViewById(R.id.tv_officer_banner_desc)
        containerWargaActions = findViewById(R.id.container_warga_actions)
        btnToggleApplyNew = findViewById(R.id.btn_toggle_apply_new)
        containerServiceCatalog = findViewById(R.id.container_service_catalog)
        tvSubmissionsTitle = findViewById(R.id.tv_submissions_title)
        containerOfficerTabs = findViewById(R.id.container_officer_tabs)
        tabPendingAction = findViewById(R.id.tab_pending_action)
        tabCompletedAction = findViewById(R.id.tab_completed_action)
        containerEmpty = findViewById(R.id.container_empty_submissions)
        tvEmptyMsg = findViewById(R.id.tv_empty_submissions_msg)
        rvSubmissions = findViewById(R.id.rv_submissions_list)

        rvSubmissions.layoutManager = LinearLayoutManager(this)
        adapter = SubmissionAdapter(displayedSubmissions) { item ->
            val intent = Intent(this, LetterDetailActivity::class.java).apply {
                putExtra("EXTRA_PENGAJUAN_ID", item.id)
                putExtra("EXTRA_SERVICE_NAME", item.jenisSurat)
            }
            startActivity(intent)
        }
        rvSubmissions.adapter = adapter
    }

    private fun setupBottomNav() {
        BottomNavHelper.setupBottomNav(this, BottomNavHelper.TAB_PENGAJUAN)
    }

    private fun setupRoleUi() {
        val role = sessionManager.getRole().lowercase()

        when (role) {
            "rt" -> {
                tvHeaderTitle.text = "Verifikasi Surat (Ketua RT)"
                bannerOfficer.visibility = View.VISIBLE
                tvOfficerBannerTitle.text = "Verifikasi Surat Warga Tingkat RT"
                tvOfficerBannerDesc.text = "Periksa data warga dan bubuhkan tanda tangan digital (TTD) untuk meneruskan permohonan ke Ketua RW."
                containerWargaActions.visibility = View.GONE
                containerOfficerTabs.visibility = View.VISIBLE
                tvSubmissionsTitle.text = "Daftar Pengajuan Surat Warga RT"
            }
            "rw" -> {
                tvHeaderTitle.text = "Verifikasi Surat (Ketua RW)"
                bannerOfficer.visibility = View.VISIBLE
                tvOfficerBannerTitle.text = "Verifikasi Surat Warga Tingkat RW"
                tvOfficerBannerDesc.text = "Surat yang telah disetujui RT menunggu tanda tangan digital (TTD) Ketua RW untuk diteruskan ke Kelurahan."
                containerWargaActions.visibility = View.GONE
                containerOfficerTabs.visibility = View.VISIBLE
                tvSubmissionsTitle.text = "Daftar Pengajuan Surat Warga RW"
            }
            "rtrw" -> {
                tvHeaderTitle.text = "Verifikasi Surat (RT / RW)"
                bannerOfficer.visibility = View.VISIBLE
                tvOfficerBannerTitle.text = "Verifikasi Surat Warga RT & RW"
                tvOfficerBannerDesc.text = "Pemeriksaan dan tanda tangan digital permohonan surat warga."
                containerWargaActions.visibility = View.GONE
                containerOfficerTabs.visibility = View.VISIBLE
                tvSubmissionsTitle.text = "Daftar Pengajuan Surat"
            }
            "kelurahan", "kecamatan" -> {
                tvHeaderTitle.text = "Pengesahan Surat Kelurahan"
                bannerOfficer.visibility = View.VISIBLE
                tvOfficerBannerTitle.text = "Pengesahan Surat Kelurahan"
                tvOfficerBannerDesc.text = "Surat yang telah lengkap disetujui RT & RW siap disahkan dengan QR Code resmi dan stempel digital Kelurahan."
                containerWargaActions.visibility = View.GONE
                containerOfficerTabs.visibility = View.VISIBLE
                tvSubmissionsTitle.text = "Daftar Pengesahan Surat Kelurahan"
            }
            else -> { // warga
                tvHeaderTitle.text = "Pengajuan Surat Saya"
                bannerOfficer.visibility = View.GONE
                containerWargaActions.visibility = View.VISIBLE
                containerOfficerTabs.visibility = View.GONE
                tvSubmissionsTitle.text = "Riwayat & Status Surat Anda"
                tvEmptyMsg.text = "Anda belum memiliki pengajuan surat. Klik tombol di atas untuk membuat permohonan baru."

                btnToggleApplyNew.setOnClickListener {
                    if (containerServiceCatalog.visibility == View.VISIBLE) {
                        containerServiceCatalog.visibility = View.GONE
                        btnToggleApplyNew.text = "+ Ajukan Permohonan Surat Baru"
                    } else {
                        containerServiceCatalog.visibility = View.VISIBLE
                        btnToggleApplyNew.text = "▲ Sembunyikan Pilihan Surat"
                    }
                }
            }
        }
    }

    private fun setupOfficerTabs() {
        tabPendingAction.setOnClickListener {
            selectedTab = 0
            updateTabUi()
            applyFilter()
        }

        tabCompletedAction.setOnClickListener {
            selectedTab = 1
            updateTabUi()
            applyFilter()
        }
    }

    private fun updateTabUi() {
        if (selectedTab == 0) {
            tabPendingAction.setBackgroundResource(R.drawable.bg_primary_button)
            tabPendingAction.setTextColor(ContextCompat.getColor(this, R.color.white))

            tabCompletedAction.setBackgroundResource(R.drawable.bg_role_card)
            tabCompletedAction.setTextColor(ContextCompat.getColor(this, R.color.text_primary))
        } else {
            tabCompletedAction.setBackgroundResource(R.drawable.bg_primary_button)
            tabCompletedAction.setTextColor(ContextCompat.getColor(this, R.color.white))

            tabPendingAction.setBackgroundResource(R.drawable.bg_role_card)
            tabPendingAction.setTextColor(ContextCompat.getColor(this, R.color.text_primary))
        }
    }

    private fun isPendingItem(role: String, status: String): Boolean {
        return when (role) {
            "rt" -> status == "menunggu_rt"
            "rw" -> status == "menunggu_rw"
            "kelurahan", "kecamatan" -> status == "menunggu_kelurahan" || status == "menunggu_kecamatan"
            else -> status.startsWith("menunggu")
        }
    }

    private fun applyFilter() {
        val role = sessionManager.getRole().lowercase()
        displayedSubmissions.clear()

        if (role == "warga") {
            displayedSubmissions.addAll(allSubmissions)
        } else {
            val pendingList = allSubmissions.filter { isPendingItem(role, it.status) }
            val completedList = allSubmissions.filter { !isPendingItem(role, it.status) }

            val pendingLabel = when (role) {
                "kelurahan", "kecamatan" -> "⏳ Butuh Pengesahan (${pendingList.size})"
                else -> "⏳ Belum Ditandatangani (${pendingList.size})"
            }
            val completedLabel = when (role) {
                "kelurahan", "kecamatan" -> "✓ Sudah Disahkan (${completedList.size})"
                else -> "✓ Sudah Ditandatangani (${completedList.size})"
            }

            tabPendingAction.text = pendingLabel
            tabCompletedAction.text = completedLabel

            if (selectedTab == 0) {
                displayedSubmissions.addAll(pendingList)
                tvEmptyMsg.text = "Tidak ada surat yang belum ditandatangani / butuh tindakan saat ini."
            } else {
                displayedSubmissions.addAll(completedList)
                tvEmptyMsg.text = "Belum ada riwayat surat yang telah ditandatangani."
            }
        }

        adapter.updateData(displayedSubmissions)

        if (displayedSubmissions.isEmpty()) {
            containerEmpty.visibility = View.VISIBLE
            rvSubmissions.visibility = View.GONE
        } else {
            containerEmpty.visibility = View.GONE
            rvSubmissions.visibility = View.VISIBLE
        }
    }

    private fun setupServiceCatalog() {
        val letterMap = mapOf(
            R.id.item_surat_1 to "Surat Keterangan Berdomisili/KTP Sementara",
            R.id.item_surat_pindah_domisili to "Surat Keterangan Pindah Domisili",
            R.id.item_surat_4 to "Surat Pengantar Penerbitan Keterangan Berkelakuan Baik (SKCK)",
            R.id.item_surat_5 to "Surat Pengantar Belum Pernah Menikah",
            R.id.item_surat_6 to "Surat Pengantar untuk Menikah",
            R.id.item_surat_7 to "Surat Keterangan Kurang Mampu/Tidak Mampu",
            R.id.item_surat_8 to "Surat Keterangan Belum Berpenghasilan Tetap",
            R.id.item_surat_9 to "Surat Pengantar untuk Penerbitan Surat Izin Keramaian",
            R.id.item_surat_13 to "Surat Pengantar untuk Penerbitan SPPT-PBB",
            R.id.item_surat_16 to "Surat Keterangan Ahli Waris",
            R.id.item_surat_17 to "Surat Keterangan Kepemilikan Tanah/rumah",
            R.id.item_surat_18 to "Tambahkan sendiri"
        )

        val onSelectService = View.OnClickListener { v ->
            val isCustom = (v.id == R.id.item_surat_18)
            val serviceTitle = letterMap[v.id] ?: "Surat Keterangan Berdomisili/KTP Sementara"
            val intent = Intent(this, ApplyLetterActivity::class.java).apply {
                putExtra("EXTRA_LETTER_TYPE", if (isCustom) "" else serviceTitle)
                putExtra("EXTRA_IS_CUSTOM", isCustom)
            }
            startActivity(intent)
        }

        letterMap.keys.forEach { viewId ->
            findViewById<View>(viewId)?.setOnClickListener(onSelectService)
        }
    }

    private fun loadSubmissions() {
        val role = sessionManager.getRole().lowercase()
        val userId = sessionManager.getUserId()
        val rtId = if (sessionManager.getRtId() > 0) sessionManager.getRtId() else null
        val rwId = if (sessionManager.getRwId() > 0) sessionManager.getRwId() else null
        val apiService = ApiClient.getService(this)

        val call: Call<ApiResponse<List<PengajuanItem>>> = when (role) {
            "rt" -> apiService.getPengajuanList(userId = userId, role = "rt", rtId = rtId)
            "rw" -> apiService.getPengajuanList(userId = userId, role = "rw", rwId = rwId)
            "rtrw" -> apiService.getPengajuanList(userId = userId, role = "rtrw", rtId = rtId, rwId = rwId)
            "kelurahan", "kecamatan" -> apiService.getPengajuanList(role = "kelurahan")
            else -> apiService.getPengajuanList(userId = userId)
        }

        call.enqueue(object : Callback<ApiResponse<List<PengajuanItem>>> {
            override fun onResponse(
                call: Call<ApiResponse<List<PengajuanItem>>>,
                response: Response<ApiResponse<List<PengajuanItem>>>
            ) {
                if (response.isSuccessful && response.body()?.success == true) {
                    val list = response.body()?.data ?: emptyList()
                    allSubmissions.clear()
                    allSubmissions.addAll(list)
                    applyFilter()
                } else {
                    Toast.makeText(this@ServiceListActivity, "Gagal memuat surat: ${response.body()?.message ?: "Terjadi kesalahan"}", Toast.LENGTH_SHORT).show()
                }
            }

            override fun onFailure(call: Call<ApiResponse<List<PengajuanItem>>>, t: Throwable) {
                Toast.makeText(this@ServiceListActivity, "Koneksi gagal: ${t.localizedMessage}", Toast.LENGTH_SHORT).show()
            }
        })
    }
}
