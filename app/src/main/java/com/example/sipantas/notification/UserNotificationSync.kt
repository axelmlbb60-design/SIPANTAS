package com.example.sipantas.notification

import android.content.Context
import android.content.Intent
import com.example.sipantas.JadwalAntreanActivity
import com.example.sipantas.LaporanListActivity
import com.example.sipantas.LetterDetailActivity
import com.example.sipantas.NotificationActivity
import com.example.sipantas.ProfileActivity
import com.example.sipantas.QueueActivity
import com.example.sipantas.ReportActivity
import com.example.sipantas.VerifikasiWargaActivity
import com.example.sipantas.data.ApiResponse
import com.example.sipantas.data.NotificationItem
import com.example.sipantas.data.SessionManager
import com.example.sipantas.network.ApiClient
import retrofit2.Call
import retrofit2.Callback
import retrofit2.Response

/**
 * Sinkronisasi notifikasi per-user dari server sehingga setiap pengguna
 * (Warga, Ketua RT, Ketua RW, maupun Petugas Kelurahan) menerima system notification
 * langsung di perangkat HP masing-masing tanpa ketergantungan Google Services JSON.
 */
object UserNotificationSync {

    @Volatile
    private var isSyncing = false

    fun sync(
        context: Context,
        onSynced: ((unreadCount: Int) -> Unit)? = null,
        onFinished: (() -> Unit)? = null
    ) {
        val appCtx = context.applicationContext
        val sessionManager = SessionManager(appCtx)
        val userId = sessionManager.getUserId()
        if (!sessionManager.isLoggedIn() || userId <= 0) {
            onFinished?.invoke()
            return
        }
        if (isSyncing) {
            onFinished?.invoke()
            return
        }

        isSyncing = true
        val role = sessionManager.getRole().lowercase()
        val apiService = ApiClient.getService(appCtx)

        apiService.getNotifications(userId = userId).enqueue(object : Callback<ApiResponse<List<NotificationItem>>> {
            override fun onResponse(
                call: Call<ApiResponse<List<NotificationItem>>>,
                response: Response<ApiResponse<List<NotificationItem>>>
            ) {
                isSyncing = false
                try {
                    if (!response.isSuccessful || response.body()?.success != true) return

                    val items = response.body()?.data ?: emptyList()
                    val unreadItems = items.filter { it.isRead == 0 }
                    onSynced?.invoke(unreadItems.size)

                    if (items.isEmpty()) return
                    val maxId = items.maxOf { it.id }
                    val lastNotifiedId = sessionManager.getLastNotifiedId(userId)

                    val toNotify = if (lastNotifiedId == 0) {
                        // Pertama kali sinkronisasi untuk akun ini: tampilkan maks 3 notifikasi belum dibaca terbaru
                        unreadItems.sortedByDescending { it.id }.take(3).reversed()
                    } else {
                        unreadItems.filter { it.id > lastNotifiedId }.sortedBy { it.id }
                    }

                    for (notif in toNotify) {
                        val targetIntent = buildTargetIntent(appCtx, role, notif)
                        NotificationHelper.showSystemNotification(
                            context = appCtx,
                            title = notif.judul,
                            message = notif.pesan,
                            notificationId = (userId * 100000) + notif.id,
                            intent = targetIntent
                        )
                    }

                    if (maxId > lastNotifiedId) {
                        sessionManager.setLastNotifiedId(userId, maxId)
                    }
                } finally {
                    onFinished?.invoke()
                }
            }

            override fun onFailure(call: Call<ApiResponse<List<NotificationItem>>>, t: Throwable) {
                isSyncing = false
                onFinished?.invoke()
            }
        })
    }

    private fun buildTargetIntent(context: Context, role: String, notif: NotificationItem): Intent {
        val tipe = notif.tipe?.lowercase().orEmpty()
        val dataId = notif.dataId ?: 0
        val intent = when {
            tipe == "antrean" -> {
                if (role in listOf("kelurahan", "kecamatan", "petugas kelurahan", "admin")) {
                    Intent(context, JadwalAntreanActivity::class.java)
                } else {
                    Intent(context, QueueActivity::class.java)
                }
            }
            tipe == "laporan" -> {
                if (role in listOf("rt", "rw", "rtrw", "kelurahan", "kecamatan", "petugas kelurahan", "admin")) {
                    Intent(context, LaporanListActivity::class.java)
                } else {
                    Intent(context, ReportActivity::class.java)
                }
            }
            tipe == "warga_verifikasi" -> {
                if (role in listOf("rt", "rw", "rtrw", "kelurahan", "kecamatan", "petugas kelurahan", "admin")) {
                    Intent(context, VerifikasiWargaActivity::class.java)
                } else {
                    Intent(context, NotificationActivity::class.java)
                }
            }
            dataId > 0 && (tipe == "surat" || tipe.startsWith("pengajuan")) -> {
                Intent(context, LetterDetailActivity::class.java).apply {
                    putExtra("EXTRA_PENGAJUAN_ID", dataId)
                    putExtra("EXTRA_SERVICE_NAME", notif.judul)
                }
            }
            else -> Intent(context, NotificationActivity::class.java)
        }
        intent.flags = Intent.FLAG_ACTIVITY_NEW_TASK or Intent.FLAG_ACTIVITY_CLEAR_TOP
        return intent
    }
}
