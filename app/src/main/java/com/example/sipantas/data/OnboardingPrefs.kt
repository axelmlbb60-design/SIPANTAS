package com.example.sipantas.data

import android.content.Context

/**
 * Menyimpan status panduan pertama kali masuk secara terpisah dari sesi login.
 * Tidak ikut terhapus saat logout; hanya tereset jika aplikasi dihapus (uninstall) atau data aplikasi dibersihkan.
 */
object OnboardingPrefs {
    private const val PREF_NAME = "sipantas_onboarding_pref"
    private const val KEY_GUIDE_SHOWN = "first_time_guide_shown"

    fun isGuideShown(context: Context): Boolean {
        val prefs = context.getSharedPreferences(PREF_NAME, Context.MODE_PRIVATE)
        return prefs.getBoolean(KEY_GUIDE_SHOWN, false)
    }

    fun markGuideShown(context: Context) {
        val prefs = context.getSharedPreferences(PREF_NAME, Context.MODE_PRIVATE)
        prefs.edit().putBoolean(KEY_GUIDE_SHOWN, true).apply()
    }
}
