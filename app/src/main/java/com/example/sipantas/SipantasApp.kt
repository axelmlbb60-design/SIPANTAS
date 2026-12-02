package com.example.sipantas

import android.app.Activity
import android.app.Application
import android.os.Bundle
import android.os.Handler
import android.os.Looper
import com.example.sipantas.data.SessionManager
import com.example.sipantas.notification.NotificationHelper
import com.example.sipantas.notification.NotificationSyncReceiver
import com.example.sipantas.notification.NotificationSyncService
import com.example.sipantas.notification.UserNotificationSync

/**
 * Application class untuk menjalankan sinkronisasi notifikasi otomatis
 * baik saat user berada di dalam aplikasi maupun di luar aplikasi (background/terkunci)
 * sehingga warga, RT, RW, dan Kelurahan tetap menerima notifikasi & bunyi di HP.
 */
class SipantasApp : Application() {

    private val handler = Handler(Looper.getMainLooper())
    private var resumedActivities = 0

    private val syncRunnable = object : Runnable {
        override fun run() {
            if (resumedActivities > 0) {
                UserNotificationSync.sync(applicationContext)
                handler.postDelayed(this, 10_000L)
            }
        }
    }

    override fun onCreate() {
        super.onCreate()
        NotificationHelper.createNotificationChannel(applicationContext)

        val session = SessionManager(applicationContext)
        if (session.isLoggedIn() && session.getUserId() > 0) {
            NotificationSyncService.start(applicationContext)
            NotificationSyncReceiver.scheduleWatchdog(applicationContext)
        }

        registerActivityLifecycleCallbacks(object : ActivityLifecycleCallbacks {
            override fun onActivityResumed(activity: Activity) {
                val wasBackground = resumedActivities == 0
                resumedActivities++
                UserNotificationSync.sync(applicationContext)
                if (wasBackground) {
                    val activeSession = SessionManager(applicationContext)
                    if (activeSession.isLoggedIn() && activeSession.getUserId() > 0) {
                        NotificationSyncService.start(applicationContext)
                    }
                    handler.removeCallbacks(syncRunnable)
                    handler.postDelayed(syncRunnable, 10_000L)
                }
            }

            override fun onActivityPaused(activity: Activity) {
                resumedActivities = maxOf(0, resumedActivities - 1)
                if (resumedActivities == 0) {
                    handler.removeCallbacks(syncRunnable)
                    val activeSession = SessionManager(applicationContext)
                    if (activeSession.isLoggedIn() && activeSession.getUserId() > 0) {
                        NotificationSyncReceiver.scheduleWatchdog(applicationContext)
                    }
                }
            }

            override fun onActivityCreated(activity: Activity, savedInstanceState: Bundle?) {}
            override fun onActivityStarted(activity: Activity) {}
            override fun onActivityStopped(activity: Activity) {}
            override fun onActivitySaveInstanceState(activity: Activity, outState: Bundle) {}
            override fun onActivityDestroyed(activity: Activity) {}
        })
    }
}
