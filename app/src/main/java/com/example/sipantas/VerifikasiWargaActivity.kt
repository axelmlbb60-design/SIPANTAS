package com.example.sipantas

import android.os.Bundle
import android.widget.ImageView
import androidx.activity.enableEdgeToEdge
import androidx.appcompat.app.AppCompatActivity
import com.example.sipantas.ui.KeyboardInsetsHelper
import com.example.sipantas.ui.VerifikasiWargaFragment

class VerifikasiWargaActivity : AppCompatActivity() {

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        enableEdgeToEdge()
        setContentView(R.layout.activity_verifikasi_warga)

        KeyboardInsetsHelper.apply(findViewById(R.id.verifikasi_warga_root))

        findViewById<ImageView>(R.id.btn_back).setOnClickListener {
            finish()
        }

        if (savedInstanceState == null) {
            supportFragmentManager.beginTransaction()
                .replace(R.id.fragment_container_verifikasi, VerifikasiWargaFragment())
                .commit()
        }
    }
}
