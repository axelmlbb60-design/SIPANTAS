package com.example.sipantas.ui

import android.graphics.Rect
import android.view.View
import androidx.core.view.ViewCompat
import androidx.core.view.WindowInsetsCompat

/**
 * Helper terpusat untuk Keyboard Avoiding View dan Automatic Scroll Adjustment
 * pada seluruh halaman yang menggunakan enableEdgeToEdge().
 */
object KeyboardInsetsHelper {

    fun apply(rootView: View?, includeBottomSystemBar: Boolean = true) {
        val target = rootView ?: return
        ViewCompat.setOnApplyWindowInsetsListener(target) { v, insets ->
            val systemBars = insets.getInsets(WindowInsetsCompat.Type.systemBars())
            val ime = insets.getInsets(WindowInsetsCompat.Type.ime())
            val baseBottom = if (includeBottomSystemBar) systemBars.bottom else 0
            val bottomPadding = maxOf(baseBottom, ime.bottom)

            v.setPadding(systemBars.left, systemBars.top, systemBars.right, bottomPadding)

            if (ime.bottom > 0) {
                v.post {
                    val focused = v.findFocus()
                    if (focused != null) {
                        val rect = Rect(0, 0, focused.width, focused.height)
                        focused.requestRectangleOnScreen(rect, false)
                    }
                }
            }
            insets
        }
        ViewCompat.requestApplyInsets(target)
    }
}
