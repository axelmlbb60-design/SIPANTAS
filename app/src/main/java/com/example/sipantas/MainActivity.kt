package com.example.sipantas

import android.content.Intent
import android.os.Bundle
import android.view.View
import android.widget.ImageView
import android.widget.LinearLayout
import android.widget.TextView
import android.widget.Toast
import androidx.activity.enableEdgeToEdge
import androidx.appcompat.app.AppCompatActivity
import androidx.core.content.ContextCompat
import androidx.core.view.ViewCompat
import androidx.core.view.WindowInsetsCompat
import com.example.sipantas.data.ApiResponse
import com.example.sipantas.data.PengajuanItem
import com.example.sipantas.data.SessionManager
import com.example.sipantas.network.ApiClient
import com.google.android.material.button.MaterialButton
import retrofit2.Call
import retrofit2.Callback
import retrofit2.Response

class MainActivity : AppCompatActivity() {

    private lateinit var sessionManager: SessionManager
    private var activePengajuan: PengajuanItem? = null

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        enableEdgeToEdge()
        setContentView(R.layout.activity_main)

        sessionManager = SessionManager(this)

        ViewCompat.setOnApplyWindowInsetsListener(findViewById(R.id.main)) { v, insets ->
            val systemBars = insets.getInsets(WindowInsetsCompat.Type.systemBars())
            v.setPadding(systemBars.left, systemBars.top, systemBars.right, 0)
            insets
        }

        setupUserHeader()
        setupAccountBanner()
        setupNavigation()

        // Inisialisasi Channel Notifikasi Android
        com.example.sipantas.notification.NotificationHelper.createNotificationChannel(this)
    }

    override fun onResume() {
        super.onResume()
        com.example.sipantas.ui.BottomNavHelper.setupBottomNav(this, com.example.sipantas.ui.BottomNavHelper.TAB_BERANDA)
        loadSubmissions()
    }

    private fun setupUserHeader() {
        val userName = intent.getStringExtra("EXTRA_USER_NAME") ?: sessionManager.getNama()
        val userRole = intent.getStringExtra("EXTRA_ROLE") ?: sessionManager.getRole()

        findViewById<TextView>(R.id.tv_greeting).text = "Halo, $userName"

        val rt = sessionManager.getRt().ifBlank { "03" }
        val rw = sessionManager.getRw().ifBlank { "02" }
        val kel = sessionManager.getKelurahan().ifBlank { "Kelurahan Daya" }

        val displayRole = when (userRole.lowercase()) {
            "rt" -> "Ketua RT"
            "rw" -> "Ketua RW"
            "rtrw", "rt / rw" -> "Ketua RT / RW"
            "kelurahan", "kecamatan", "petugas kelurahan" -> "Petugas Kelurahan"
            "admin", "admin sistem" -> "Admin Sistem"
            else -> "Warga"
        }

        val wilayahInfo = when (userRole.lowercase()) {
            "rw" -> "RW $rw · $kel"
            "kelurahan", "kecamatan" -> kel
            else -> "RT $rt / RW $rw · $kel"
        }

        findViewById<TextView>(R.id.tv_sub_badge).text = "$displayRole · $wilayahInfo"

        findViewById<ImageView>(R.id.btn_header_profile).setOnClickListener {
            val intent = Intent(this, ProfileActivity::class.java).apply {
                putExtra("EXTRA_USER_NAME", userName)
                putExtra("EXTRA_ROLE", displayRole)
            }
            startActivity(intent)
        }
    }

    private fun setupAccountBanner() {
        val bannerStatus = findViewById<LinearLayout>(R.id.banner_account_status)
        val tvBannerIcon = findViewById<TextView>(R.id.tv_banner_icon)
        val tvBannerTitle = findViewById<TextView>(R.id.tv_banner_title)
        val tvBannerDesc = findViewById<TextView>(R.id.tv_banner_desc)

        val statusAkun = sessionManager.getStatusAkun()

        when (statusAkun) {
            "menunggu_verifikasi" -> {
                bannerStatus.visibility = View.VISIBLE
                tvBannerIcon.text = "⏳"
                tvBannerTitle.text = "Status Akun: Menunggu Verifikasi RT"
                tvBannerTitle.setTextColor(ContextCompat.getColor(this, R.color.status_pending))
                tvBannerDesc.text = "Data pendaftaran & KTP Anda sedang dicocokkan oleh Ketua RT setempat."
            }
            "proses_pindah" -> {
                bannerStatus.visibility = View.VISIBLE
                tvBannerIcon.text = "📦"
                tvBannerTitle.text = "Status Akun: Proses Pindah Domisili"
                tvBannerTitle.setTextColor(ContextCompat.getColor(this, R.color.status_info))
                tvBannerDesc.text = "Permohonan pindah telah diajukan. Menunggu konfirmasi penerimaan oleh RT baru."
            }
            else -> {
                bannerStatus.visibility = View.GONE
            }
        }
    }

    private fun setupNavigation() {
        val role = sessionManager.getRole()
        val btnHero = findViewById<MaterialButton>(R.id.btn_hero_apply)
        val containerActionsWarga = findViewById<View>(R.id.container_actions_warga)
        val containerActionsRtrw = findViewById<View>(R.id.container_actions_rtrw)
        val containerActionsKelurahan = findViewById<View>(R.id.container_actions_kelurahan)
        val tvHeroTitle = findViewById<TextView>(R.id.tv_hero_title)
        val tvHeroSubtitle = findViewById<TextView>(R.id.tv_hero_subtitle)

        when (role.lowercase()) {
            "rt" -> {
                tvHeroTitle.text = "Portal Kerja Ketua RT"
                tvHeroSubtitle.text = "Verifikasi pengajuan surat & tangani laporan warga RT ${sessionManager.getRt().ifBlank { "01" }}"
                btnHero.text = "Buka Pengajuan Warga"
                btnHero.setOnClickListener {
                    startActivity(Intent(this, ServiceListActivity::class.java))
                }

                containerActionsWarga.visibility = View.GONE
                containerActionsRtrw.visibility = View.VISIBLE
                containerActionsKelurahan.visibility = View.GONE

                findViewById<View>(R.id.action_surat_rtrw).setOnClickListener {
                    startActivity(Intent(this, ServiceListActivity::class.java))
                }
                findViewById<View>(R.id.action_laporan_rtrw).setOnClickListener {
                    startActivity(Intent(this, LaporanListActivity::class.java))
                }
            }
            "rw" -> {
                tvHeroTitle.text = "Portal Kerja Ketua RW"
                tvHeroSubtitle.text = "Verifikasi pengajuan surat & tindak lanjut warga RW ${sessionManager.getRw().ifBlank { "03" }}"
                btnHero.text = "Buka Pengajuan Warga"
                btnHero.setOnClickListener {
                    startActivity(Intent(this, ServiceListActivity::class.java))
                }

                containerActionsWarga.visibility = View.GONE
                containerActionsRtrw.visibility = View.VISIBLE
                containerActionsKelurahan.visibility = View.GONE

                findViewById<View>(R.id.action_surat_rtrw).setOnClickListener {
                    startActivity(Intent(this, ServiceListActivity::class.java))
                }
                findViewById<View>(R.id.action_laporan_rtrw).setOnClickListener {
                    startActivity(Intent(this, LaporanListActivity::class.java))
                }
            }
            "kelurahan", "kecamatan", "petugas kelurahan" -> {
                tvHeroTitle.text = "Portal Petugas Kelurahan"
                tvHeroSubtitle.text = "Pengesahan dokumen resmi & pemantauan antrean loket pelayanan"
                btnHero.text = "Buka Pengesahan Surat"
                btnHero.setOnClickListener {
                    startActivity(Intent(this, ServiceListActivity::class.java))
                }

                containerActionsWarga.visibility = View.GONE
                containerActionsRtrw.visibility = View.GONE
                containerActionsKelurahan.visibility = View.VISIBLE

                findViewById<View>(R.id.action_surat_kelurahan).setOnClickListener {
                    startActivity(Intent(this, ServiceListActivity::class.java))
                }
                findViewById<View>(R.id.action_jadwal_kelurahan).setOnClickListener {
                    startActivity(Intent(this, JadwalAntreanActivity::class.java))
                }
            }
            else -> {
                // Warga
                tvHeroTitle.text = "Ada yang bisa\nkami bantu?"
                tvHeroSubtitle.text = "Layanan kelurahan lebih dekat."
                btnHero.text = "Ajukan surat"
                btnHero.setOnClickListener {
                    startActivity(Intent(this, ServiceListActivity::class.java))
                }

                containerActionsWarga.visibility = View.VISIBLE
                containerActionsRtrw.visibility = View.GONE
                containerActionsKelurahan.visibility = View.GONE

                findViewById<View>(R.id.action_antrean).setOnClickListener {
                    startActivity(Intent(this, QueueActivity::class.java))
                }
                findViewById<View>(R.id.action_lapor).setOnClickListener {
                    startActivity(Intent(this, ReportActivity::class.java))
                }
            }
        }

        // Click on recent application card -> LetterDetailActivity
        findViewById<View>(R.id.card_active_letter).setOnClickListener {
            val intent = Intent(this, LetterDetailActivity::class.java)
            if (activePengajuan != null) {
                intent.putExtra("EXTRA_PENGAJUAN_ID", activePengajuan!!.id)
                intent.putExtra("EXTRA_SERVICE_NAME", activePengajuan!!.jenisSurat)
            } else {
                intent.putExtra("EXTRA_SERVICE_NAME", "Surat Keterangan Domisili")
            }
            startActivity(intent)
        }

        findViewById<View>(R.id.btn_notification_bell)?.setOnClickListener {
            val userRole = sessionManager.getRole().lowercase()
            if (userRole in listOf("rt", "rw", "rtrw", "kelurahan", "kecamatan", "petugas kelurahan")) {
                startActivity(Intent(this, ServiceListActivity::class.java))
            } else {
                startActivity(Intent(this, NotificationActivity::class.java))
            }
        }

        // Bottom Navigation Bar
        com.example.sipantas.ui.BottomNavHelper.setupBottomNav(this, com.example.sipantas.ui.BottomNavHelper.TAB_BERANDA)
    }

    private fun loadSubmissions() {
        val role = sessionManager.getRole()
        val userId = sessionManager.getUserId()
        val apiService = ApiClient.getService(this)

        val bannerRtrw = findViewById<LinearLayout>(R.id.banner_rtrw_badge)
        val tvRtrwCount = findViewById<TextView>(R.id.tv_rtrw_badge_count)
        val tvRtrwDesc = findViewById<TextView>(R.id.tv_rtrw_badge_desc)

        // For RT: fetch pending submissions for badge (hanya di wilayah RT bersangkutan)
        if (role == "rt" || role == "rtrw") {
            val rtIdFilter = if (sessionManager.getRtId() > 0) sessionManager.getRtId() else null
            apiService.getPengajuanList(userId = sessionManager.getUserId(), role = "rt", status = "menunggu_rt", rtId = rtIdFilter).enqueue(object : Callback<ApiResponse<List<PengajuanItem>>> {
                override fun onResponse(call: Call<ApiResponse<List<PengajuanItem>>>, response: Response<ApiResponse<List<PengajuanItem>>>) {
                    val list = response.body()?.data ?: emptyList()
                    val count = list.size
                    if (count > 0) {
                        bannerRtrw.visibility = View.VISIBLE
                        tvRtrwCount.text = count.toString()
                        tvRtrwDesc.text = "Ada $count permohonan surat warga menunggu tanda tangan digital Ketua RT."
                        
                        // Tampilkan System Notification di perangkat RT
                        com.example.sipantas.notification.NotificationHelper.showSystemNotification(
                            context = this@MainActivity,
                            title = "📬 Permohonan Surat Baru Masuk!",
                            message = "Ada $count surat pengantar baru dari warga menunggu tanda tangan digital Ketua RT.",
                            notificationId = 777,
                            intent = Intent(this@MainActivity, ServiceListActivity::class.java)
                        )

                        bannerRtrw.setOnClickListener {
                            startActivity(Intent(this@MainActivity, ServiceListActivity::class.java))
                        }
                    } else {
                        bannerRtrw.visibility = View.GONE
                    }
                }
                override fun onFailure(call: Call<ApiResponse<List<PengajuanItem>>>, t: Throwable) {
                    bannerRtrw.visibility = View.GONE
                }
            })
        } else if (role == "rw") {
            val rwIdFilter = if (sessionManager.getRwId() > 0) sessionManager.getRwId() else null
            apiService.getPengajuanList(userId = sessionManager.getUserId(), role = "rw", status = "menunggu_rw", rwId = rwIdFilter).enqueue(object : Callback<ApiResponse<List<PengajuanItem>>> {
                override fun onResponse(call: Call<ApiResponse<List<PengajuanItem>>>, response: Response<ApiResponse<List<PengajuanItem>>>) {
                    val list = response.body()?.data ?: emptyList()
                    val count = list.size
                    if (count > 0) {
                        bannerRtrw.visibility = View.VISIBLE
                        tvRtrwCount.text = count.toString()
                        tvRtrwDesc.text = "Ada $count surat warga telah disetujui RT dan menunggu tanda tangan Ketua RW."
                        
                        // Tampilkan System Notification di perangkat RW
                        com.example.sipantas.notification.NotificationHelper.showSystemNotification(
                            context = this@MainActivity,
                            title = "✍️ Surat Menunggu TTD Ketua RW!",
                            message = "Ada $count surat warga telah disetujui RT menunggu tanda tangan digital Ketua RW.",
                            notificationId = 778,
                            intent = Intent(this@MainActivity, ServiceListActivity::class.java)
                        )

                        bannerRtrw.setOnClickListener {
                            startActivity(Intent(this@MainActivity, ServiceListActivity::class.java))
                        }
                    } else {
                        bannerRtrw.visibility = View.GONE
                    }
                }
                override fun onFailure(call: Call<ApiResponse<List<PengajuanItem>>>, t: Throwable) {
                    bannerRtrw.visibility = View.GONE
                }
            })
        } else if (role == "kelurahan" || role == "kecamatan") {
            apiService.getPengajuanList(status = "menunggu_kelurahan").enqueue(object : Callback<ApiResponse<List<PengajuanItem>>> {
                override fun onResponse(call: Call<ApiResponse<List<PengajuanItem>>>, response: Response<ApiResponse<List<PengajuanItem>>>) {
                    val list = response.body()?.data ?: emptyList()
                    val count = list.size
                    if (count > 0) {
                        bannerRtrw.visibility = View.VISIBLE
                        tvRtrwCount.text = count.toString()
                        tvRtrwDesc.text = "Ada $count surat warga siap disahkan & diterbitkan QR Code resmi Kelurahan."
                        bannerRtrw.setOnClickListener {
                            startActivity(Intent(this@MainActivity, ServiceListActivity::class.java))
                        }
                    } else {
                        bannerRtrw.visibility = View.GONE
                    }
                }
                override fun onFailure(call: Call<ApiResponse<List<PengajuanItem>>>, t: Throwable) {
                    bannerRtrw.visibility = View.GONE
                }
            })
        } else {
            bannerRtrw.visibility = View.GONE
        }

        // Load recent submission for user
        val userFilter = if (role == "warga") userId else null
        apiService.getPengajuanList(userId = userFilter).enqueue(object : Callback<ApiResponse<List<PengajuanItem>>> {
            override fun onResponse(call: Call<ApiResponse<List<PengajuanItem>>>, response: Response<ApiResponse<List<PengajuanItem>>>) {
                val list = response.body()?.data
                val cardActive = findViewById<View>(R.id.card_active_letter)
                val tvEmpty = findViewById<View>(R.id.tv_empty_submissions)
                val tvActiveCount = findViewById<TextView>(R.id.tv_active_count)

                if (!list.isNullOrEmpty()) {
                    activePengajuan = list[0]
                    cardActive.visibility = View.VISIBLE
                    tvEmpty.visibility = View.GONE
                    tvActiveCount.text = "${list.size} pengajuan aktif"

                    findViewById<TextView>(R.id.tv_main_letter_title).text = activePengajuan!!.jenisSurat
                    findViewById<TextView>(R.id.tv_main_letter_sub).text = "${activePengajuan!!.nomorSurat} · Pemohon: ${activePengajuan!!.namaLengkap ?: sessionManager.getNama()}"

                    val badge = findViewById<TextView>(R.id.tv_main_letter_badge)
                    when (activePengajuan!!.status) {
                        "menunggu_rt" -> {
                            badge.text = "Menunggu RT"
                            badge.setTextColor(ContextCompat.getColor(this@MainActivity, R.color.status_pending))
                        }
                        "menunggu_rw" -> {
                            badge.text = "Menunggu RW"
                            badge.setTextColor(ContextCompat.getColor(this@MainActivity, R.color.brand_primary))
                        }
                        "menunggu_kelurahan", "menunggu_kecamatan" -> {
                            badge.text = "Menunggu Kelurahan"
                            badge.setTextColor(ContextCompat.getColor(this@MainActivity, R.color.status_info))
                        }
                        "selesai" -> {
                            badge.text = "Selesai (Resmi)"
                            badge.setTextColor(ContextCompat.getColor(this@MainActivity, R.color.status_success))
                        }
                        "ditolak_rt" -> {
                            badge.text = "Ditolak RT"
                            badge.setTextColor(ContextCompat.getColor(this@MainActivity, R.color.status_danger))
                        }
                        "ditolak_rw" -> {
                            badge.text = "Ditolak RW"
                            badge.setTextColor(ContextCompat.getColor(this@MainActivity, R.color.status_danger))
                        }
                        "ditolak_kelurahan", "ditolak_kecamatan" -> {
                            badge.text = "Ditolak Kelurahan"
                            badge.setTextColor(ContextCompat.getColor(this@MainActivity, R.color.status_danger))
                        }
                        else -> {
                            badge.text = activePengajuan!!.status
                        }
                    }

                    findViewById<TextView>(R.id.tv_main_letter_date).text = "Diajukan: ${activePengajuan!!.createdAt.take(10)}"
                } else {
                    cardActive.visibility = View.GONE
                    tvEmpty.visibility = View.VISIBLE
                    tvActiveCount.text = "0 pengajuan"
                }
            }

            override fun onFailure(call: Call<ApiResponse<List<PengajuanItem>>>, t: Throwable) {
                // Keep default preview card on failure
            }
        })
    }
}
