package com.example.sipantas

import com.example.sipantas.ui.KeyboardInsetsHelper
import android.os.Bundle
import android.widget.ImageView
import androidx.activity.enableEdgeToEdge
import androidx.appcompat.app.AppCompatActivity
import androidx.core.view.ViewCompat
import androidx.core.view.WindowInsetsCompat
import com.example.sipantas.ui.PindahDomisiliFragment

class PindahDomisiliActivity : AppCompatActivity() {

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        enableEdgeToEdge()
        setContentView(R.layout.activity_pindah_domisili)

        KeyboardInsetsHelper.apply(findViewById(R.id.pindah_domisili_root))

        findViewById<ImageView>(R.id.btn_back).setOnClickListener {
            finish()
        }

        if (savedInstanceState == null) {
            supportFragmentManager.beginTransaction()
                .replace(R.id.fragment_container_pindah, PindahDomisiliFragment())
                .commit()
        }
    }
}
