package com.example.sipantas

import com.example.sipantas.ui.KeyboardInsetsHelper
import android.Manifest
import android.annotation.SuppressLint
import android.content.Intent
import android.content.pm.PackageManager
import android.net.Uri
import android.os.Build
import android.os.Bundle
import android.os.Handler
import android.os.Looper
import android.os.PowerManager
import android.provider.Settings
import android.view.View
import android.widget.ImageView
import android.widget.LinearLayout
import android.widget.TextView
import androidx.activity.enableEdgeToEdge
import androidx.appcompat.app.AlertDialog
import androidx.appcompat.app.AppCompatActivity
import androidx.core.app.ActivityCompat
import androidx.core.content.ContextCompat
import androidx.core.view.ViewCompat
import androidx.core.view.WindowInsetsCompat
import com.example.sipantas.data.ApiResponse
import com.example.sipantas.data.PengajuanItem
import com.example.sipantas.data.SessionManager
import com.example.sipantas.data.UserModel
import com.example.sipantas.network.ApiClient
import com.example.sipantas.notification.NotificationHelper
import com.example.sipantas.notification.NotificationSyncReceiver
import com.example.sipantas.notification.NotificationSyncService
import com.example.sipantas.notification.UserNotificationSync
import com.example.sipantas.ui.BottomNavHelper
import com.google.android.material.button.MaterialButton
import retrofit2.Call
import retrofit2.Callback
import retrofit2.Response

class MainActivity : AppCompatActivity() {

    private lateinit var sessionManager: SessionManager
    private var activePengajuan: PengajuanItem? = null

    private val notifHandler = Handler(Looper.getMainLooper())
    private val notifPollRunnable = object : Runnable {
        override fun run() {
            UserNotificationSync.sync(this@MainActivity)
            notifHandler.postDelayed(this, 15_000L)
        }
    }

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        enableEdgeToEdge()
        setContentView(R.layout.activity_main)

        sessionManager = SessionManager(this)

        KeyboardInsetsHelper.apply(findViewById(R.id.main), includeBottomSystemBar = false)

        setupUserHeader()
        setupAccountBanner()
        setupNavigation()

        NotificationHelper.createNotificationChannel(this)
        NotificationSyncService.start(this)
        NotificationSyncReceiver.scheduleWatchdog(this)
        requestNotificationPermissionIfNeeded()
    }

    private fun requestNotificationPermissionIfNeeded() {
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU) {
            if (ContextCompat.checkSelfPermission(this, Manifest.permission.POST_NOTIFICATIONS)
                != PackageManager.PERMISSION_GRANTED
            ) {
                ActivityCompat.requestPermissions(
                    this,
                    arrayOf(Manifest.permission.POST_NOTIFICATIONS),
                    1001
                )
                return
            }
        }
        promptBatteryOptimizationIfNeeded()
    }

    override fun onRequestPermissionsResult(
        requestCode: Int,
        permissions: Array<out String>,
        grantResults: IntArray
    ) {
        super.onRequestPermissionsResult(requestCode, permissions, grantResults)
        if (requestCode == 1001) {
            NotificationSyncService.start(this)
            promptBatteryOptimizationIfNeeded()
        }
    }

    @SuppressLint("BatteryLife")
    private fun promptBatteryOptimizationIfNeeded() {
        if (Build.VERSION.SDK_INT < Build.VERSION_CODES.M) return
        if (sessionManager.isBatteryOptimizationPromptShown()) return

        val powerManager = getSystemService(POWER_SERVICE) as? PowerManager ?: return
        if (powerManager.isIgnoringBatteryOptimizations(packageName)) {
            sessionManager.setBatteryOptimizationPromptShown()
            return
        }

        sessionManager.setBatteryOptimizationPromptShown()
        AlertDialog.Builder(this)
            .setTitle("Aktifkan Notifikasi Latar Belakang")
            .setMessage("Agar notifikasi surat masuk, persetujuan RT/RW, dan pengesahan Kelurahan tetap masuk dan berbunyi di HP meskipun aplikasi ditutup, izinkan SIPANTAS berjalan tanpa pembatasan baterai.")
            .setPositiveButton("Izinkan") { _, _ ->
                try {
                    val intent = Intent(Settings.ACTION_REQUEST_IGNORE_BATTERY_OPTIMIZATIONS).apply {
                        data = Uri.parse("package:$packageName")
                    }
                    startActivity(intent)
                } catch (_: Exception) {
                }
            }
            .setNegativeButton("Nanti", null)
            .show()
    }

    override fun onResume() {
        super.onResume()
        BottomNavHelper.setupBottomNav(this, BottomNavHelper.TAB_BERANDA)
        syncLatestProfile()
        loadSubmissions()
        notifHandler.removeCallbacks(notifPollRunnable)
        notifHandler.post(notifPollRunnable)
    }

    override fun onPause() {
        super.onPause()
        notifHandler.removeCallbacks(notifPollRunnable)
    }

    private fun syncLatestProfile() {
        val userId = sessionManager.getUserId()
        if (userId <= 0) return
        ApiClient.getService(this).getProfile(userId).enqueue(object : Callback<ApiResponse<UserModel>> {
            override fun onResponse(call: Call<ApiResponse<UserModel>>, response: Response<ApiResponse<UserModel>>) {
                val user = response.body()?.data
                if (response.isSuccessful && response.body()?.success == true && user != null) {
                    sessionManager.saveUserSession(user)
                    setupUserHeader()
                    setupAccountBanner()
                }
            }
            override fun onFailure(call: Call<ApiResponse<UserModel>>, t: Throwable) { }
        })
    }

    private fun setupUserHeader() {
        val userName = sessionManager.getNama().ifBlank {
            intent.getStringExtra("EXTRA_USER_NAME") ?: "Pengguna"
        }
        val userRole = sessionManager.getRole().ifBlank {
            intent.getStringExtra("EXTRA_ROLE") ?: "warga"
        }

        findViewById<TextView>(R.id.tv_greeting).text = "Halo, $userName"

        val rt = sessionManager.getRt().ifBlank { "01" }
        val rw = sessionManager.getRw().ifBlank { "03" }
        val kel = sessionManager.getKelurahan().ifBlank { "Kelurahan Laikang" }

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

        when (sessionManager.getStatusAkun()) {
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
                tvBannerDesc.text = "Permohonan pindah telah diajukan. Setelah disetujui RT, RW & Kelurahan, domisili Anda otomatis berpindah."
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

        findViewById<View>(R.id.card_active_letter).setOnClickListener {
            val intent = Intent(this, LetterDetailActivity::class.java)
            if (activePengajuan != null) {
                intent.putExtra("EXTRA_PENGAJUAN_ID", activePengajuan!!.id)
                intent.putExtra("EXTRA_SERVICE_NAME", activePengajuan!!.jenisSurat)
            } else {
                intent.putExtra("EXTRA_SERVICE_NAME", "Surat Keterangan Berdomisili/KTP Sementara")
            }
            startActivity(intent)
        }

        findViewById<View>(R.id.btn_notification_bell)?.setOnClickListener {
            startActivity(Intent(this, NotificationActivity::class.java))
        }

        BottomNavHelper.setupBottomNav(this, BottomNavHelper.TAB_BERANDA)
    }

    private fun loadSubmissions() {
        val role = sessionManager.getRole().lowercase()
        val userId = sessionManager.getUserId()
        val apiService = ApiClient.getService(this)

        val bannerRtrw = findViewById<LinearLayout>(R.id.banner_rtrw_badge)
        val tvRtrwCount = findViewById<TextView>(R.id.tv_rtrw_badge_count)
        val tvRtrwDesc = findViewById<TextView>(R.id.tv_rtrw_badge_desc)

        if (role == "rt" || role == "rtrw") {
            val rtIdFilter = if (sessionManager.getRtId() > 0) sessionManager.getRtId() else null
            apiService.getPengajuanList(userId = userId, role = "rt", status = "menunggu_rt", rtId = rtIdFilter).enqueue(object : Callback<ApiResponse<List<PengajuanItem>>> {
                override fun onResponse(call: Call<ApiResponse<List<PengajuanItem>>>, response: Response<ApiResponse<List<PengajuanItem>>>) {
                    val count = response.body()?.data?.size ?: 0
                    if (count > 0) {
                        bannerRtrw.visibility = View.VISIBLE
                        tvRtrwCount.text = count.toString()
                        tvRtrwDesc.text = "Ada $count permohonan surat warga menunggu tanda tangan digital Ketua RT."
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
            apiService.getPengajuanList(userId = userId, role = "rw", status = "menunggu_rw", rwId = rwIdFilter).enqueue(object : Callback<ApiResponse<List<PengajuanItem>>> {
                override fun onResponse(call: Call<ApiResponse<List<PengajuanItem>>>, response: Response<ApiResponse<List<PengajuanItem>>>) {
                    val count = response.body()?.data?.size ?: 0
                    if (count > 0) {
                        bannerRtrw.visibility = View.VISIBLE
                        tvRtrwCount.text = count.toString()
                        tvRtrwDesc.text = "Ada $count surat warga telah disetujui RT dan menunggu tanda tangan Ketua RW."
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
                    val count = response.body()?.data?.size ?: 0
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

        val rtIdFilter = if (sessionManager.getRtId() > 0) sessionManager.getRtId() else null
        val rwIdFilter = if (sessionManager.getRwId() > 0) sessionManager.getRwId() else null
        val listCall = when (role) {
            "rt" -> apiService.getPengajuanList(userId = userId, role = "rt", rtId = rtIdFilter)
            "rw" -> apiService.getPengajuanList(userId = userId, role = "rw", rwId = rwIdFilter)
            "rtrw" -> apiService.getPengajuanList(userId = userId, role = "rtrw", rtId = rtIdFilter, rwId = rwIdFilter)
            "kelurahan", "kecamatan" -> apiService.getPengajuanList(role = "kelurahan")
            else -> apiService.getPengajuanList(userId = userId)
        }
        listCall.enqueue(object : Callback<ApiResponse<List<PengajuanItem>>> {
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

            override fun onFailure(call: Call<ApiResponse<List<PengajuanItem>>>, t: Throwable) { }
        })
    }
}
