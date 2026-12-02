package com.example.sipantas

import com.example.sipantas.ui.KeyboardInsetsHelper
import android.content.Intent
import android.net.Uri
import android.os.Bundle
import android.widget.ImageView
import android.widget.Toast
import androidx.activity.enableEdgeToEdge
import androidx.appcompat.app.AppCompatActivity
import androidx.core.view.ViewCompat
import androidx.core.view.WindowInsetsCompat
import com.google.android.material.button.MaterialButton

class HelpCenterActivity : AppCompatActivity() {

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        enableEdgeToEdge()
        setContentView(R.layout.activity_help_center)

        KeyboardInsetsHelper.apply(findViewById(R.id.help_center_root))

        findViewById<ImageView>(R.id.btn_back).setOnClickListener {
            finish()
        }

        // Action WhatsApp Hotline
        findViewById<MaterialButton>(R.id.btn_contact_wa).setOnClickListener {
            try {
                val phoneNumber = "6281245678901"
                val message = "Halo Petugas Kelurahan Laikang, saya membutuhkan bantuan terkait aplikasi SIPANTAS."
                val uri = Uri.parse("https://api.whatsapp.com/send?phone=$phoneNumber&text=" + Uri.encode(message))
                val intent = Intent(Intent.ACTION_VIEW, uri)
                startActivity(intent)
            } catch (e: Exception) {
                Toast.makeText(this, "Aplikasi WhatsApp tidak terpasang di perangkat ini", Toast.LENGTH_SHORT).show()
            }
        }

        // Action Phone Call
        findViewById<MaterialButton>(R.id.btn_contact_call).setOnClickListener {
            try {
                val intent = Intent(Intent.ACTION_DIAL).apply {
                    data = Uri.parse("tel:081245678901")
                }
                startActivity(intent)
            } catch (e: Exception) {
                Toast.makeText(this, "Tidak dapat membuka dialer telepon", Toast.LENGTH_SHORT).show()
            }
        }
    }
}