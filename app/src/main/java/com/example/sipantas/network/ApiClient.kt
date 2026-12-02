package com.example.sipantas.network

import android.content.Context
import com.example.sipantas.data.SessionManager
import okhttp3.Interceptor
import okhttp3.MediaType.Companion.toMediaTypeOrNull
import okhttp3.OkHttpClient
import okhttp3.RequestBody
import okhttp3.RequestBody.Companion.toRequestBody
import okhttp3.logging.HttpLoggingInterceptor
import retrofit2.Retrofit
import retrofit2.converter.gson.GsonConverterFactory
import java.util.concurrent.TimeUnit

object ApiClient {
    private var currentBaseUrl: String? = null
    private var apiService: ApiService? = null

    fun getService(context: Context): ApiService {
        val sessionManager = SessionManager(context)
        val baseUrl = sessionManager.getBaseUrl()

        if (apiService == null || currentBaseUrl != baseUrl) {
            currentBaseUrl = baseUrl

            val loggingInterceptor = HttpLoggingInterceptor().apply {
                level = HttpLoggingInterceptor.Level.BODY
            }

            // Header agar HTTPS tunnel (ngrok / localtunnel / cloudflared) tidak diblokir interstitial HTML
            val tunnelHeaderInterceptor = Interceptor { chain ->
                val req = chain.request().newBuilder()
                    .header("ngrok-skip-browser-warning", "true")
                    .header("Bypass-Tunnel-Reminder", "true")
                    .header("Accept", "application/json")
                    .build()
                chain.proceed(req)
            }

            val okHttpClient = OkHttpClient.Builder()
                .connectTimeout(30, TimeUnit.SECONDS)
                .readTimeout(30, TimeUnit.SECONDS)
                .writeTimeout(30, TimeUnit.SECONDS)
                .addInterceptor(tunnelHeaderInterceptor)
                .addInterceptor(loggingInterceptor)
                .build()

            val retrofit = Retrofit.Builder()
                .baseUrl(baseUrl)
                .client(okHttpClient)
                .addConverterFactory(GsonConverterFactory.create())
                .build()

            apiService = retrofit.create(ApiService::class.java)
        }

        return apiService!!
    }

    fun getBaseUrl(context: Context): String {
        return SessionManager(context).getBaseUrl()
    }

    fun setBaseUrl(context: Context, url: String) {
        SessionManager(context).setBaseUrl(url)
        currentBaseUrl = null
        apiService = null
    }

    fun createPartFromString(value: String): RequestBody {
        return value.toRequestBody("text/plain".toMediaTypeOrNull())
    }
}
