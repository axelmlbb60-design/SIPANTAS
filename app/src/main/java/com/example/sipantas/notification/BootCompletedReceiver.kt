package com.example.sipantas.notification

import android.content.BroadcastReceiver
import android.content.Context
import android.content.Intent
import com.example.sipantas.data.SessionManager

/**
 * Mengaktifkan kembali layanan notifikasi latar belakang setelah HP selesai restart
 * atau setelah aplikasi diperbarui.
 */
class BootCompletedReceiver : BroadcastReceiver() {
    override fun onReceive(context: Context, intent: Intent) {
        val action = intent.action ?: return
        if (action == Intent.ACTION_BOOT_COMPLETED || action == Intent.ACTION_MY_PACKAGE_REPLACED) {
            val appCtx = context.applicationContext
            val session = SessionManager(appCtx)
            if (session.isLoggedIn() && session.getUserId() > 0) {
                NotificationSyncService.start(appCtx)
                NotificationSyncReceiver.scheduleWatchdog(appCtx)
            }
        }
    }
}
