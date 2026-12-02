package com.example.sipantas

import com.example.sipantas.ui.KeyboardInsetsHelper
import android.os.Bundle
import android.widget.ImageView
import androidx.activity.enableEdgeToEdge
import androidx.appcompat.app.AppCompatActivity
import androidx.core.view.ViewCompat
import androidx.core.view.WindowInsetsCompat

class AboutActivity : AppCompatActivity() {

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        enableEdgeToEdge()
        setContentView(R.layout.activity_about)

        KeyboardInsetsHelper.apply(findViewById(R.id.about_root))

        findViewById<ImageView>(R.id.btn_back).setOnClickListener {
            finish()
        }
    }
}
