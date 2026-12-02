package com.example.sipantas.notification

import android.app.Notification
import android.app.PendingIntent
import android.app.Service
import android.content.Context
import android.content.Intent
import android.content.pm.ServiceInfo
import android.os.Build
import android.os.Handler
import android.os.IBinder
import android.os.Looper
import androidx.core.app.NotificationCompat
import androidx.core.content.ContextCompat
import com.example.sipantas.MainActivity
import com.example.sipantas.R
import com.example.sipantas.data.SessionManager

/**
 * Foreground Service latar belakang agar notifikasi surat masuk, verifikasi,
 * dan pengesahan tetap masuk dan berbunyi di HP user meskipun user sedang
 * berada di luar aplikasi SIPANTAS atau layar HP terkunci.
 */
class NotificationSyncService : Service() {

    private val handler = Handler(Looper.getMainLooper())
    private var isRunning = false

    private val pollRunnable = object : Runnable {
        override fun run() {
            if (!isRunning) return
            val session = SessionManager(applicationContext)
            if (!session.isLoggedIn() || session.getUserId() <= 0) {
                stopSelf()
                return
            }
            UserNotificationSync.sync(applicationContext)
            handler.postDelayed(this, POLL_INTERVAL_MS)
        }
    }

    override fun onCreate() {
        super.onCreate()
        NotificationHelper.createNotificationChannel(applicationContext)
    }

    override fun onStartCommand(intent: Intent?, flags: Int, startId: Int): Int {
        val session = SessionManager(applicationContext)
        if (!session.isLoggedIn() || session.getUserId() <= 0) {
            stopSelf()
            return START_NOT_STICKY
        }

        try {
            val notification = buildServiceNotification()
            if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.UPSIDE_DOWN_CAKE) {
                startForeground(
                    FOREGROUND_NOTIF_ID,
                    notification,
                    ServiceInfo.FOREGROUND_SERVICE_TYPE_REMOTE_MESSAGING
                )
            } else {
                startForeground(FOREGROUND_NOTIF_ID, notification)
            }
        } catch (_: Exception) {
            // Tetap lanjutkan watchdog apabila startForeground dibatasi oleh OS
        }

        if (!isRunning) {
            isRunning = true
            handler.removeCallbacks(pollRunnable)
            handler.post(pollRunnable)
        } else {
            UserNotificationSync.sync(applicationContext)
        }

        NotificationSyncReceiver.scheduleWatchdog(applicationContext)
        return START_STICKY
    }

    override fun onTaskRemoved(rootIntent: Intent?) {
        super.onTaskRemoved(rootIntent)
        val session = SessionManager(applicationContext)
        if (session.isLoggedIn() && session.getUserId() > 0) {
            NotificationSyncReceiver.scheduleImmediateRestart(applicationContext)
        }
    }

    override fun onDestroy() {
        isRunning = false
        handler.removeCallbacks(pollRunnable)
        super.onDestroy()
    }

    override fun onBind(intent: Intent?): IBinder? = null

    private fun buildServiceNotification(): Notification {
        val openAppIntent = Intent(this, MainActivity::class.java).apply {
            flags = Intent.FLAG_ACTIVITY_NEW_TASK or Intent.FLAG_ACTIVITY_CLEAR_TOP
        }
        val pendingIntent = PendingIntent.getActivity(
            this,
            FOREGROUND_NOTIF_ID,
            openAppIntent,
            PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_IMMUTABLE
        )

        return NotificationCompat.Builder(this, NotificationHelper.BG_SERVICE_CHANNEL_ID)
            .setSmallIcon(R.mipmap.ic_launcher)
            .setContentTitle("SIPANTAS Aktif")
            .setContentText("Siap menerima notifikasi layanan secara real-time")
            .setPriority(NotificationCompat.PRIORITY_MIN)
            .setCategory(NotificationCompat.CATEGORY_SERVICE)
            .setOngoing(true)
            .setSilent(true)
            .setShowWhen(false)
            .setContentIntent(pendingIntent)
            .build()
    }

    companion object {
        private const val FOREGROUND_NOTIF_ID = 9001
        private const val POLL_INTERVAL_MS = 10_000L

        fun start(context: Context) {
            val appCtx = context.applicationContext
            val session = SessionManager(appCtx)
            if (!session.isLoggedIn() || session.getUserId() <= 0) return

            val serviceIntent = Intent(appCtx, NotificationSyncService::class.java)
            try {
                if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O) {
                    ContextCompat.startForegroundService(appCtx, serviceIntent)
                } else {
                    appCtx.startService(serviceIntent)
                }
            } catch (_: Exception) {
                // Jika ditolak saat berada di latar belakang (Android 12+), andalkan watchdog AlarmManager
                NotificationSyncReceiver.scheduleWatchdog(appCtx)
            }
        }

        fun stop(context: Context) {
            val appCtx = context.applicationContext
            appCtx.stopService(Intent(appCtx, NotificationSyncService::class.java))
        }
    }
}
