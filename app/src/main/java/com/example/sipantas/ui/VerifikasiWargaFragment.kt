package com.example.sipantas.ui

import android.app.ProgressDialog
import android.os.Bundle
import android.view.LayoutInflater
import android.view.View
import android.view.ViewGroup
import android.widget.EditText
import android.widget.ImageView
import android.widget.LinearLayout
import android.widget.ProgressBar
import android.widget.TextView
import android.widget.Toast
import androidx.appcompat.app.AlertDialog
import androidx.core.content.ContextCompat
import androidx.fragment.app.Fragment
import com.example.sipantas.R
import com.example.sipantas.data.ApiResponse
import com.example.sipantas.data.SessionManager
import com.example.sipantas.data.UserModel
import com.example.sipantas.network.ApiClient
import com.google.android.material.button.MaterialButton
import retrofit2.Call
import retrofit2.Callback
import retrofit2.Response

class VerifikasiWargaFragment : Fragment() {

    private lateinit var sessionManager: SessionManager
    private lateinit var pbLoading: ProgressBar
    private lateinit var layoutEmpty: LinearLayout
    private lateinit var containerList: LinearLayout
    private lateinit var tvSubtitle: TextView

    override fun onCreateView(
        inflater: LayoutInflater,
        container: ViewGroup?,
        savedInstanceState: Bundle?
    ): View? {
        return inflater.inflate(R.layout.fragment_verifikasi_warga, container, false)
    }

    override fun onViewCreated(view: View, savedInstanceState: Bundle?) {
        super.onViewCreated(view, savedInstanceState)
        sessionManager = SessionManager(requireContext())

        pbLoading = view.findViewById(R.id.pb_verifikasi_loading)
        layoutEmpty = view.findViewById(R.id.layout_verifikasi_empty)
        containerList = view.findViewById(R.id.container_verifikasi_list)
        tvSubtitle = view.findViewById(R.id.tv_verifikasi_subtitle)

        view.findViewById<MaterialButton>(R.id.btn_refresh_verifikasi).setOnClickListener {
            loadPendingCitizens()
        }

        loadPendingCitizens()
    }

    private fun loadPendingCitizens() {
        val ctx = context ?: return
        pbLoading.visibility = View.VISIBLE
        layoutEmpty.visibility = View.GONE
        containerList.removeAllViews()

        val rtIdFilter = if (sessionManager.getRtId() > 0) sessionManager.getRtId() else null
        val rwIdFilter = if (sessionManager.getRwId() > 0) sessionManager.getRwId() else null

        ApiClient.getService(ctx).getWargaMenunggu(
            userId = sessionManager.getUserId(),
            rtId = rtIdFilter,
            rwId = rwIdFilter,
            status = "menunggu_verifikasi"
        ).enqueue(object : Callback<ApiResponse<List<UserModel>>> {
            override fun onResponse(
                call: Call<ApiResponse<List<UserModel>>>,
                response: Response<ApiResponse<List<UserModel>>>
            ) {
                if (!isAdded) return
                pbLoading.visibility = View.GONE
                val list = response.body()?.data ?: emptyList()
                tvSubtitle.text = "${list.size} warga menunggu verifikasi di wilayah Anda"

                if (list.isEmpty()) {
                    layoutEmpty.visibility = View.VISIBLE
                } else {
                    layoutEmpty.visibility = View.GONE
                    list.forEach { user ->
                        containerList.addView(createCitizenCard(user))
                    }
                }
            }

            override fun onFailure(call: Call<ApiResponse<List<UserModel>>>, t: Throwable) {
                if (!isAdded) return
                pbLoading.visibility = View.GONE
                layoutEmpty.visibility = View.VISIBLE
                Toast.makeText(requireContext(), "Gagal memuat data warga: ${t.localizedMessage}", Toast.LENGTH_SHORT).show()
            }
        })
    }

    private fun createCitizenCard(user: UserModel): View {
        val ctx = requireContext()
        val density = resources.displayMetrics.density
        val pad = (16 * density).toInt()
        val marginBot = (12 * density).toInt()

        val card = LinearLayout(ctx).apply {
            orientation = LinearLayout.VERTICAL
            background = ContextCompat.getDrawable(ctx, R.drawable.bg_rounded_card)
            setPadding(pad, pad, pad, pad)
            layoutParams = LinearLayout.LayoutParams(
                LinearLayout.LayoutParams.MATCH_PARENT,
                LinearLayout.LayoutParams.WRAP_CONTENT
            ).apply {
                bottomMargin = marginBot
            }
        }

        val tvName = TextView(ctx).apply {
            text = user.namaLengkap
            textSize = 15f
            setTypeface(null, android.graphics.Typeface.BOLD)
            setTextColor(ContextCompat.getColor(ctx, R.color.text_primary))
        }

        val tvDetails = TextView(ctx).apply {
            text = "NIK: ${user.nik}\n" +
                "No. HP / WA: ${user.noHp ?: "-"}\n" +
                "Alamat KTP: ${user.alamatKtp ?: "-"}\n" +
                "Wilayah: RT ${user.nomorRt ?: "-"} / RW ${user.nomorRw ?: "-"}, Kel. ${user.namaKelurahan ?: "-"}\n" +
                "Tipe Penduduk: ${user.tipePenduduk?.uppercase() ?: "TETAP"}"
            textSize = 12.5f
            setTextColor(ContextCompat.getColor(ctx, R.color.text_secondary))
            setPadding(0, (6 * density).toInt(), 0, (12 * density).toInt())
        }

        val actionsRow = LinearLayout(ctx).apply {
            orientation = LinearLayout.HORIZONTAL
            layoutParams = LinearLayout.LayoutParams(
                LinearLayout.LayoutParams.MATCH_PARENT,
                LinearLayout.LayoutParams.WRAP_CONTENT
            )
        }

        val btnKtp = MaterialButton(ctx, null, com.google.android.material.R.attr.materialButtonOutlinedStyle).apply {
            text = "KTP"
            textSize = 12f
            isAllCaps = false
            layoutParams = LinearLayout.LayoutParams(0, LinearLayout.LayoutParams.WRAP_CONTENT, 1f).apply {
                marginEnd = (6 * density).toInt()
            }
            setOnClickListener { showKtpDialog(user) }
        }

        val btnApprove = MaterialButton(ctx).apply {
            text = "Aktifkan"
            textSize = 12f
            isAllCaps = false
            setBackgroundColor(ContextCompat.getColor(ctx, R.color.status_success))
            setTextColor(ContextCompat.getColor(ctx, android.R.color.white))
            layoutParams = LinearLayout.LayoutParams(0, LinearLayout.LayoutParams.WRAP_CONTENT, 1.3f).apply {
                marginEnd = (6 * density).toInt()
            }
            setOnClickListener {
                AlertDialog.Builder(ctx)
                    .setTitle("Aktifkan Akun Warga")
                    .setMessage("Verifikasi dan aktifkan akun ${user.namaLengkap} (NIK: ${user.nik})?")
                    .setPositiveButton("Aktifkan") { _, _ ->
                        processVerification(user.id, "aktifkan", null)
                    }
                    .setNegativeButton("Batal", null)
                    .show()
            }
        }

        val btnReject = MaterialButton(ctx, null, com.google.android.material.R.attr.materialButtonOutlinedStyle).apply {
            text = "Tolak"
            textSize = 12f
            isAllCaps = false
            setTextColor(ContextCompat.getColor(ctx, R.color.status_danger))
            layoutParams = LinearLayout.LayoutParams(0, LinearLayout.LayoutParams.WRAP_CONTENT, 1f)
            setOnClickListener { showRejectDialog(user) }
        }

        actionsRow.addView(btnKtp)
        actionsRow.addView(btnApprove)
        actionsRow.addView(btnReject)

        card.addView(tvName)
        card.addView(tvDetails)
        card.addView(actionsRow)
        return card
    }

    private fun showKtpDialog(user: UserModel) {
        val ctx = requireContext()
        val url = user.fotoKtpUrl
        if (url.isNullOrBlank()) {
            Toast.makeText(ctx, "Foto KTP belum tersedia", Toast.LENGTH_SHORT).show()
            return
        }
        val iv = ImageView(ctx).apply {
            adjustViewBounds = true
            setPadding(24, 24, 24, 24)
        }
        Thread {
            try {
                val bmp = android.graphics.BitmapFactory.decodeStream(java.net.URL(url).openStream())
                iv.post {
                    if (bmp != null) {
                        iv.setImageBitmap(bmp)
                    }
                }
            } catch (_: Exception) {
                iv.post {
                    Toast.makeText(ctx, "Gagal memuat foto KTP", Toast.LENGTH_SHORT).show()
                }
            }
        }.start()
        AlertDialog.Builder(ctx)
            .setTitle("Berkas KTP - ${user.namaLengkap}")
            .setView(iv)
            .setPositiveButton("Tutup", null)
            .show()
    }

    private fun showRejectDialog(user: UserModel) {
        val ctx = requireContext()
        val etNote = EditText(ctx).apply {
            hint = "Alasan penolakan (opsional)"
        }
        AlertDialog.Builder(ctx)
            .setTitle("Tolak Pendaftaran ${user.namaLengkap}")
            .setView(etNote)
            .setPositiveButton("Tolak Akun") { _, _ ->
                processVerification(user.id, "tolak", etNote.text?.toString()?.trim())
            }
            .setNegativeButton("Batal", null)
            .show()
    }

    private fun processVerification(userId: Int, action: String, catatan: String?) {
        val ctx = context ?: return
        val pd = ProgressDialog(ctx).apply {
            setMessage("Memproses verifikasi warga...")
            setCancelable(false)
            show()
        }
        ApiClient.getService(ctx).verifikasiWarga(
            userId = userId,
            action = action,
            nama = sessionManager.getNama(),
            catatan = catatan
        ).enqueue(object : Callback<ApiResponse<Map<String, Any>>> {
            override fun onResponse(
                call: Call<ApiResponse<Map<String, Any>>>,
                response: Response<ApiResponse<Map<String, Any>>>
            ) {
                pd.dismiss()
                if (!isAdded) return
                val body = response.body()
                if (response.isSuccessful && body != null && body.success) {
                    Toast.makeText(requireContext(), body.message, Toast.LENGTH_LONG).show()
                    loadPendingCitizens()
                } else {
                    Toast.makeText(requireContext(), body?.message ?: "Gagal memproses verifikasi", Toast.LENGTH_SHORT).show()
                }
            }

            override fun onFailure(call: Call<ApiResponse<Map<String, Any>>>, t: Throwable) {
                pd.dismiss()
                if (!isAdded) return
                Toast.makeText(requireContext(), "Gagal menghubungi server", Toast.LENGTH_SHORT).show()
            }
        })
    }
}
