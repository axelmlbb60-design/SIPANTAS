package com.example.sipantas

import android.animation.Animator
import android.animation.AnimatorListenerAdapter
import android.annotation.SuppressLint
import android.content.Intent
import android.os.Build
import android.os.Bundle
import android.os.Handler
import android.os.Looper
import androidx.activity.addCallback
import androidx.activity.enableEdgeToEdge
import androidx.appcompat.app.AppCompatActivity
import androidx.core.view.ViewCompat
import androidx.core.view.WindowInsetsCompat
import com.airbnb.lottie.LottieAnimationView

@SuppressLint("CustomSplashScreen")
class SplashActivity : AppCompatActivity() {

    private var hasNavigated = false
    private val fallbackHandler = Handler(Looper.getMainLooper())
    private val fallbackRunnable = Runnable { navigateToMain() }

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        enableEdgeToEdge()
        setContentView(R.layout.activity_splash)

        ViewCompat.setOnApplyWindowInsetsListener(findViewById(R.id.splash_root)) { v, insets ->
            val systemBars = insets.getInsets(WindowInsetsCompat.Type.systemBars())
            v.setPadding(systemBars.left, systemBars.top, systemBars.right, systemBars.bottom)
            insets
        }

        // ATURAN REVISI: Splashscreen TIDAK BOLEH DISKIP & DURASI SAMPAI SELESAI
        // 1. Blokir tombol kembali (Back Button) selama splash screen berjalan
        onBackPressedDispatcher.addCallback(this) {
            // Splashscreen tidak dapat dilewati atau dibatalkan dengan menekan tombol back
        }

        // 2. Animasi Lottie berputar utuh sampai selesai (repeatCount = 0)
        try {
            val lottieView = findViewById<LottieAnimationView>(R.id.lottieAnimationView)
            lottieView.speed = 1.0f
            lottieView.repeatCount = 0

            lottieView.addAnimatorListener(object : AnimatorListenerAdapter() {
                override fun onAnimationEnd(animation: Animator) {
                    navigateToMain()
                }
            })

            // Mulai animasi
            lottieView.playAnimation()

            // Batas pengaman keselamatan (8.5 detik) agar animasi 6.6 detik berputar tuntas tanpa terpotong
            fallbackHandler.postDelayed(fallbackRunnable, 8500)
        } catch (e: Exception) {
            // Fallback durasi standar jika Lottie mengalami kendala internal
            fallbackHandler.postDelayed(fallbackRunnable, 3500)
        }
    }

    private fun navigateToMain() {
        if (hasNavigated) return
        hasNavigated = true
        fallbackHandler.removeCallbacks(fallbackRunnable)

        val sessionManager = com.example.sipantas.data.SessionManager(this)
        val targetClass = if (sessionManager.isLoggedIn()) {
            MainActivity::class.java
        } else {
            WelcomeActivity::class.java
        }

        val intent = Intent(this, targetClass)
        startActivity(intent)

        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.UPSIDE_DOWN_CAKE) {
            overrideActivityTransition(
                android.app.Activity.OVERRIDE_TRANSITION_OPEN,
                R.anim.fade_in,
                R.anim.fade_out
            )
        } else {
            @Suppress("DEPRECATION")
            overridePendingTransition(R.anim.fade_in, R.anim.fade_out)
        }

        finish()
    }

    override fun onDestroy() {
        super.onDestroy()
        fallbackHandler.removeCallbacks(fallbackRunnable)
    }
}
