package com.pinjaminperpus.mobile_android

import android.content.Intent
import android.os.Bundle
import android.os.Handler
import android.os.Looper
import android.view.animation.AnimationUtils
import android.widget.ImageView
import android.widget.ProgressBar
import android.widget.TextView
import androidx.appcompat.app.AppCompatActivity

class SplashScreenActivity : AppCompatActivity() {
    private val SPLASH_SCREEN_DELAY = 2400L

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        setContentView(R.layout.activity_splash_screen)

        val logoImageView: ImageView = findViewById(R.id.logoImageView)
        val taglineTextView: TextView = findViewById(R.id.taglineTextView)
        val splashProgress: ProgressBar = findViewById(R.id.splashProgress)

        // Animasi sederhana berurutan: logo membesar-lunak, tagline naik,
        // lalu indikator memuat muncul paling akhir.
        logoImageView.startAnimation(AnimationUtils.loadAnimation(this, R.anim.splash_scale))
        taglineTextView.startAnimation(AnimationUtils.loadAnimation(this, R.anim.splash_slide_up))
        splashProgress.startAnimation(AnimationUtils.loadAnimation(this, R.anim.splash_fade_in_late))

        Handler(Looper.getMainLooper()).postDelayed({
            navigateToMainActivity()
        }, SPLASH_SCREEN_DELAY)
    }

    private fun navigateToMainActivity() {
        val intent = Intent(this, MainActivity::class.java)
        startActivity(intent)

        // Transisi halus ke layar utama
        overridePendingTransition(android.R.anim.fade_in, android.R.anim.fade_out)

        finish()
    }

    override fun onBackPressed() {
        // Cegah tombol kembali saat splash tampil
        super.onBackPressed()
    }
}
