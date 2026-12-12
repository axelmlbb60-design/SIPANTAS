package com.example.sipantas

import android.content.Intent
import android.os.Bundle
import android.view.View
import android.widget.ImageView
import android.widget.TextView
import androidx.activity.addCallback
import androidx.activity.enableEdgeToEdge
import androidx.appcompat.app.AppCompatActivity
import androidx.core.content.ContextCompat
import com.example.sipantas.data.OnboardingPrefs
import com.example.sipantas.data.SessionManager
import com.example.sipantas.ui.KeyboardInsetsHelper
import com.google.android.material.button.MaterialButton

class OnboardingActivity : AppCompatActivity() {

    private data class GuideStep(
        val iconRes: Int,
        val title: String,
        val description: String,
        val point1: String,
        val point2: String,
        val point3: String
    )

    private val steps = listOf(
        GuideStep(
            iconRes = android.R.drawable.ic_dialog_info,
            title = "Selamat Datang di SIPANTAS",
            description = "Aplikasi pelayanan administrasi dan persuratan digital Kelurahan Laikang yang cepat, transparan, dan mudah digunakan.",
            point1 = "• Daftar akun sesuai peran Anda: Warga, Ketua RT, Ketua RW, atau Petugas Kelurahan.",
            point2 = "• Pantau status pengajuan surat secara langsung dari HP tanpa harus bolak-balik ke kantor.",
            point3 = "• Terima notifikasi otomatis setiap kali ada pembaruan status atau jadwal kedatangan."
        ),
        GuideStep(
            iconRes = android.R.drawable.ic_menu_edit,
            title = "Pengajuan & Persetujuan Berjenjang",
            description = "Semua pengajuan surat diproses secara berurutan dan resmi dengan tanda tangan digital serta QR Code verifikasi.",
            point1 = "• Pilih jenis surat (Domisili, SKTM, SKU, Pengantar, dan lainnya) lalu unggah berkas pendukung.",
            point2 = "• Surat diverifikasi berjenjang mulai dari Ketua RT → Ketua RW → Kelurahan.",
            point3 = "• Setelah disahkan Kelurahan, surat resmi beserta jadwal pengambilan siap diunduh."
        ),
        GuideStep(
            iconRes = android.R.drawable.ic_menu_directions,
            title = "Antrean, Laporan & Pindah Domisili",
            description = "Nikmati layanan tambahan untuk kebutuhan administrasi warga sehari-hari dalam satu aplikasi.",
            point1 = "• Antrean Layanan: Ambil nomor antrean kunjungan ke kantor kelurahan secara online.",
            point2 = "• Laporan Warga: Laporkan kendala lingkungan atau fasilitas umum dengan foto bukti.",
            point3 = "• Pindah Domisili Otomatis: Ajukan pindah di menu Profil; setelah disahkan Kelurahan, alamat & wilayah akun otomatis berpindah ke alamat baru."
        )
    )

    private var currentIndex = 0

    private lateinit var tvStepCounter: TextView
    private lateinit var ivIcon: ImageView
    private lateinit var tvTitle: TextView
    private lateinit var tvDesc: TextView
    private lateinit var tvPoint1: TextView
    private lateinit var tvPoint2: TextView
    private lateinit var tvPoint3: TextView
    private lateinit var btnPrev: MaterialButton
    private lateinit var btnNext: MaterialButton
    private lateinit var dots: List<View>

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        enableEdgeToEdge()
        setContentView(R.layout.activity_onboarding)

        KeyboardInsetsHelper.apply(findViewById(R.id.onboarding_root))

        tvStepCounter = findViewById(R.id.tv_step_counter)
        ivIcon = findViewById(R.id.iv_guide_icon)
        tvTitle = findViewById(R.id.tv_guide_title)
        tvDesc = findViewById(R.id.tv_guide_desc)
        tvPoint1 = findViewById(R.id.tv_guide_point_1)
        tvPoint2 = findViewById(R.id.tv_guide_point_2)
        tvPoint3 = findViewById(R.id.tv_guide_point_3)
        btnPrev = findViewById(R.id.btn_prev)
        btnNext = findViewById(R.id.btn_next)
        dots = listOf(
            findViewById(R.id.dot_1),
            findViewById(R.id.dot_2),
            findViewById(R.id.dot_3)
        )

        findViewById<TextView>(R.id.btn_skip).setOnClickListener {
            completeOnboarding()
        }

        btnPrev.setOnClickListener {
            if (currentIndex > 0) {
                currentIndex--
                renderStep()
            }
        }

        btnNext.setOnClickListener {
            if (currentIndex < steps.lastIndex) {
                currentIndex++
                renderStep()
            } else {
                completeOnboarding()
            }
        }

        onBackPressedDispatcher.addCallback(this) {
            if (currentIndex > 0) {
                currentIndex--
                renderStep()
            } else {
                finish()
            }
        }

        renderStep()
    }

    private fun renderStep() {
        val step = steps[currentIndex]
        tvStepCounter.text = "Langkah ${currentIndex + 1} dari ${steps.size}"
        ivIcon.setImageResource(step.iconRes)
        tvTitle.text = step.title
        tvDesc.text = step.description
        tvPoint1.text = step.point1
        tvPoint2.text = step.point2
        tvPoint3.text = step.point3

        btnPrev.visibility = if (currentIndex > 0) View.VISIBLE else View.GONE
        btnNext.text = if (currentIndex == steps.lastIndex) "Mulai Sekarang" else "Lanjut"

        val activeColor = ContextCompat.getColor(this, R.color.brand_primary)
        val inactiveColor = ContextCompat.getColor(this, R.color.card_border)
        val density = resources.displayMetrics.density

        dots.forEachIndexed { index, dot ->
            val isActive = index == currentIndex
            dot.setBackgroundColor(if (isActive) activeColor else inactiveColor)
            val params = dot.layoutParams
            params.width = ((if (isActive) 24 else 8) * density).toInt()
            dot.layoutParams = params
        }
    }

    private fun completeOnboarding() {
        OnboardingPrefs.markGuideShown(this)
        val sessionManager = SessionManager(this)
        val target = if (sessionManager.isLoggedIn()) {
            MainActivity::class.java
        } else {
            WelcomeActivity::class.java
        }
        startActivity(Intent(this, target))
        finish()
    }
}
