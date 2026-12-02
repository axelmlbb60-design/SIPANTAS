package com.example.sipantas.notification

import android.app.AlarmManager
import android.app.PendingIntent
import android.content.BroadcastReceiver
import android.content.Context
import android.content.Intent
import android.os.Build
import com.example.sipantas.data.SessionManager

/**
 * Watchdog & background sync receiver agar pengecekan notifikasi tetap berjalan
 * walaupun aplikasi ditutup atau dibersihkan dari daftar Recent Apps.
 */
class NotificationSyncReceiver : BroadcastReceiver() {

    override fun onReceive(context: Context, intent: Intent) {
        val appCtx = context.applicationContext
        val session = SessionManager(appCtx)
        if (!session.isLoggedIn() || session.getUserId() <= 0) {
            cancelWatchdog(appCtx)
            return
        }

        if (intent.action == ACTION_RESTART_SERVICE) {
            NotificationSyncService.start(appCtx)
        }

        scheduleWatchdog(appCtx)

        val pendingResult = goAsync()
        UserNotificationSync.sync(appCtx, onFinished = {
            try {
                pendingResult.finish()
            } catch (_: Exception) {
            }
        })
    }

    companion object {
        private const val REQUEST_CODE_WATCHDOG = 9101
        private const val REQUEST_CODE_RESTART = 9102
        private const val WATCHDOG_INTERVAL_MS = 30_000L
        const val ACTION_WATCHDOG_SYNC = "com.example.sipantas.ACTION_WATCHDOG_SYNC"
        const val ACTION_RESTART_SERVICE = "com.example.sipantas.ACTION_RESTART_SERVICE"

        fun scheduleWatchdog(context: Context) {
            val appCtx = context.applicationContext
            val session = SessionManager(appCtx)
            if (!session.isLoggedIn() || session.getUserId() <= 0) return

            val alarmManager = appCtx.getSystemService(Context.ALARM_SERVICE) as AlarmManager
            val intent = Intent(appCtx, NotificationSyncReceiver::class.java).apply {
                action = ACTION_WATCHDOG_SYNC
            }
            val pendingIntent = PendingIntent.getBroadcast(
                appCtx,
                REQUEST_CODE_WATCHDOG,
                intent,
                PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_IMMUTABLE
            )

            val triggerAt = System.currentTimeMillis() + WATCHDOG_INTERVAL_MS
            scheduleAlarmSafe(alarmManager, triggerAt, pendingIntent)
        }

        fun scheduleImmediateRestart(context: Context) {
            val appCtx = context.applicationContext
            val alarmManager = appCtx.getSystemService(Context.ALARM_SERVICE) as AlarmManager
            val intent = Intent(appCtx, NotificationSyncReceiver::class.java).apply {
                action = ACTION_RESTART_SERVICE
            }
            val pendingIntent = PendingIntent.getBroadcast(
                appCtx,
                REQUEST_CODE_RESTART,
                intent,
                PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_IMMUTABLE
            )

            val triggerAt = System.currentTimeMillis() + 2_000L
            scheduleAlarmSafe(alarmManager, triggerAt, pendingIntent)
        }

        fun cancelWatchdog(context: Context) {
            val appCtx = context.applicationContext
            val alarmManager = appCtx.getSystemService(Context.ALARM_SERVICE) as AlarmManager

            val watchdogIntent = Intent(appCtx, NotificationSyncReceiver::class.java).apply {
                action = ACTION_WATCHDOG_SYNC
            }
            val watchdogPending = PendingIntent.getBroadcast(
                appCtx,
                REQUEST_CODE_WATCHDOG,
                watchdogIntent,
                PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_IMMUTABLE
            )
            alarmManager.cancel(watchdogPending)

            val restartIntent = Intent(appCtx, NotificationSyncReceiver::class.java).apply {
                action = ACTION_RESTART_SERVICE
            }
            val restartPending = PendingIntent.getBroadcast(
                appCtx,
                REQUEST_CODE_RESTART,
                restartIntent,
                PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_IMMUTABLE
            )
            alarmManager.cancel(restartPending)
        }

        private fun scheduleAlarmSafe(alarmManager: AlarmManager, triggerAt: Long, pendingIntent: PendingIntent) {
            try {
                if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.S) {
                    if (alarmManager.canScheduleExactAlarms()) {
                        alarmManager.setExactAndAllowWhileIdle(AlarmManager.RTC_WAKEUP, triggerAt, pendingIntent)
                    } else {
                        alarmManager.setAndAllowWhileIdle(AlarmManager.RTC_WAKEUP, triggerAt, pendingIntent)
                    }
                } else if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.M) {
                    alarmManager.setExactAndAllowWhileIdle(AlarmManager.RTC_WAKEUP, triggerAt, pendingIntent)
                } else {
                    alarmManager.setExact(AlarmManager.RTC_WAKEUP, triggerAt, pendingIntent)
                }
            } catch (_: SecurityException) {
                if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.M) {
                    alarmManager.setAndAllowWhileIdle(AlarmManager.RTC_WAKEUP, triggerAt, pendingIntent)
                } else {
                    alarmManager.set(AlarmManager.RTC_WAKEUP, triggerAt, pendingIntent)
                }
            }
        }
    }
}
