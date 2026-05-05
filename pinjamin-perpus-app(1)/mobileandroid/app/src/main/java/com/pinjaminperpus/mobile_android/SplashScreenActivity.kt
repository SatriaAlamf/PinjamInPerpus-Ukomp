package com.pinjaminperpus.mobile_android

import android.content.Intent
import android.os.Bundle
import android.os.Handler
import android.os.Looper
import android.view.animation.AnimationUtils
import android.widget.ImageView
import android.widget.TextView
import androidx.appcompat.app.AppCompatActivity
import com.pinjaminperpus.mobile_android.data.local.AuthPreferences

class SplashScreenActivity : AppCompatActivity() {
    private val SPLASH_SCREEN_DELAY = 3000L // 3 detik

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        setContentView(R.layout.activity_splash_screen)

        // Get UI elements
        val logoImageView: ImageView = findViewById(R.id.logoImageView)
        val appNameTextView: TextView = findViewById(R.id.appNameTextView)
        val taglineTextView: TextView = findViewById(R.id.taglineTextView)

        // Apply animations
        val fadeInAnimation = AnimationUtils.loadAnimation(this, R.anim.splash_fade_in)
        val slideUpAnimation = AnimationUtils.loadAnimation(this, R.anim.splash_slide_up)
        val scaleAnimation = AnimationUtils.loadAnimation(this, R.anim.splash_scale)

        logoImageView.startAnimation(scaleAnimation)
        appNameTextView.startAnimation(slideUpAnimation)
        taglineTextView.startAnimation(fadeInAnimation)

        // Delay and navigate to MainActivity
        Handler(Looper.getMainLooper()).postDelayed({
            navigateToMainActivity()
        }, SPLASH_SCREEN_DELAY)
    }

    private fun navigateToMainActivity() {
        val intent = Intent(this, MainActivity::class.java)
        startActivity(intent)
        
        // Transition animation
        overridePendingTransition(android.R.anim.fade_in, android.R.anim.fade_out)
        
        finish()
    }

    override fun onBackPressed() {
        // Prevent back button press during splash screen
        super.onBackPressed()
    }
}
