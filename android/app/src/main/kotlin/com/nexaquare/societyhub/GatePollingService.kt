package com.nexaquare.societyhub

import android.app.AlarmManager
import android.app.Notification
import android.app.NotificationChannel
import android.app.NotificationManager
import android.app.PendingIntent
import android.app.Service
import android.content.Context
import android.content.Intent
import android.content.pm.ServiceInfo
import android.os.Build
import android.os.Handler
import android.os.IBinder
import android.os.Looper
import android.os.SystemClock
import android.util.Log
import android.webkit.CookieManager
import androidx.core.app.NotificationCompat
import androidx.core.app.ServiceCompat
import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.Job
import kotlinx.coroutines.delay
import kotlinx.coroutines.isActive
import kotlinx.coroutines.launch
import okhttp3.OkHttpClient
import okhttp3.Request
import org.json.JSONObject
import java.util.concurrent.TimeUnit

class GatePollingService : Service() {

    private val serviceJob = Job()
    private val scope = CoroutineScope(Dispatchers.IO + serviceJob)
    private val handler = Handler(Looper.getMainLooper())
    private val httpClient = OkHttpClient.Builder()
        .connectTimeout(8, TimeUnit.SECONDS)
        .readTimeout(10, TimeUnit.SECONDS)
        .build()

    private var lastAlertedVisitorId: Long = 0L
    private var lastAlertedNotifId: Long = 0L
    private var lastAlertedSosId: Long = 0L

    private fun resolveActiveBaseUrl(): String {
        val prefs = getSharedPreferences("securegate_prefs", Context.MODE_PRIVATE)
        val saved = prefs.getString("base_url", "")?.trim().orEmpty()
        return if (saved.startsWith("http://") || saved.startsWith("https://")) saved.trimEnd('/') else BASE_URL
    }

    companion object {
        private const val TAG = "GatePollingService"
        private const val CHANNEL_ID = "societyhub_background_service"
        private const val SERVICE_NOTIFICATION_ID = 8001
        private const val BASE_URL = "https://society.infy.click"

        fun start(context: Context) {
            val intent = Intent(context, GatePollingService::class.java)
            try {
                if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O) {
                    context.startForegroundService(intent)
                } else {
                    context.startService(intent)
                }
            } catch (e: Exception) {
                Log.e(TAG, "Service start error: ${e.message}")
            }
        }

        fun stop(context: Context) {
            val intent = Intent(context, GatePollingService::class.java)
            context.stopService(intent)
        }
    }

    override fun onCreate() {
        super.onCreate()
        createServiceNotificationChannel()
        startForegroundWithNotification()
        startPollingLoop()
    }

    override fun onStartCommand(intent: Intent?, flags: Int, startId: Int): Int {
        return START_STICKY
    }

    override fun onTaskRemoved(rootIntent: Intent?) {
        super.onTaskRemoved(rootIntent)
        Log.d(TAG, "Task removed, scheduling foreground service restart...")
        val restartIntent = Intent(applicationContext, GatePollingService::class.java).apply {
            setPackage(packageName)
        }
        val flags = PendingIntent.FLAG_ONE_SHOT or (if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.M) PendingIntent.FLAG_IMMUTABLE else 0)
        val restartPendingIntent = if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O) {
            PendingIntent.getForegroundService(applicationContext, 101, restartIntent, flags)
        } else {
            PendingIntent.getService(applicationContext, 101, restartIntent, flags)
        }
        val alarmManager = applicationContext.getSystemService(Context.ALARM_SERVICE) as? AlarmManager
        alarmManager?.set(
            AlarmManager.ELAPSED_REALTIME_WAKEUP,
            SystemClock.elapsedRealtime() + 1000,
            restartPendingIntent
        )
    }

    override fun onBind(intent: Intent?): IBinder? = null

    override fun onDestroy() {
        super.onDestroy()
        serviceJob.cancel()
    }

    private fun createServiceNotificationChannel() {
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O) {
            val channel = NotificationChannel(
                CHANNEL_ID,
                "SecureGate Gate Monitor",
                NotificationManager.IMPORTANCE_LOW
            ).apply {
                description = "Monitors security gate for incoming visitor approvals"
                setShowBadge(false)
            }
            val manager = getSystemService(Context.NOTIFICATION_SERVICE) as NotificationManager
            manager.createNotificationChannel(channel)
        }
    }

    private fun startForegroundWithNotification() {
        val notification: Notification = NotificationCompat.Builder(this, CHANNEL_ID)
            .setSmallIcon(android.R.drawable.ic_dialog_info)
            .setContentTitle("Gate Alert Active")
            .setContentText("Listening for incoming visitor approvals at gate...")
            .setPriority(NotificationCompat.PRIORITY_LOW)
            .setOngoing(true)
            .build()

        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.UPSIDE_DOWN_CAKE) {
            ServiceCompat.startForeground(
                this,
                SERVICE_NOTIFICATION_ID,
                notification,
                ServiceInfo.FOREGROUND_SERVICE_TYPE_DATA_SYNC
            )
        } else {
            startForeground(SERVICE_NOTIFICATION_ID, notification)
        }
    }

    private fun startPollingLoop() {
        scope.launch {
            while (isActive) {
                try {
                    pollPendingVisitors()
                    pollGuardEmergencyAlerts()
                    pollCriticalNotifications()
                } catch (e: Exception) {
                    Log.d(TAG, "Polling loop error: ${e.message}")
                }
                delay(30000)
            }
        }
    }

    private fun pollPendingVisitors(retryAfterChallenge: Boolean = true) {
        val activeBase = resolveActiveBaseUrl()
        val cookies = try {
            CookieManager.getInstance().getCookie(activeBase).orEmpty()
        } catch (e: Exception) {
            ""
        }

        if (cookies.isEmpty() || (!cookies.contains("PHPSESSID") && !cookies.contains("society_remember"))) {
            return
        }

        val userAgent = GateAlertManager.getUserAgent(this)

        val request = Request.Builder()
            .url("$activeBase/api/resident_get_pending_visitors.php")
            .header("User-Agent", userAgent)
            .header("Cookie", cookies)
            .header("X-Requested-With", "com.nexaquare.societyhub")
            .build()

        try {
            httpClient.newCall(request).execute().use { response ->
                val setCookies = response.headers("Set-Cookie")
                if (setCookies.isNotEmpty()) {
                    try {
                        val cm = CookieManager.getInstance()
                        for (sc in setCookies) {
                            cm.setCookie(activeBase, sc)
                        }
                        cm.flush()
                    } catch (_: Exception) {}
                }

                if (!response.isSuccessful) return

                val bodyStr = response.body?.string().orEmpty()

                // If hit by InfinityFree challenge, solve, sync cookie, and retry once immediately
                if (bodyStr.contains("slowAES") && bodyStr.contains("toNumbers")) {
                    val testVal = GateAlertManager.solveInfinityFreeChallenge(bodyStr)
                    if (!testVal.isNullOrEmpty()) {
                        try {
                            CookieManager.getInstance().setCookie(activeBase, "__test=$testVal")
                            CookieManager.getInstance().flush()
                        } catch (e: Exception) {}
                        if (retryAfterChallenge) {
                            pollPendingVisitors(retryAfterChallenge = false)
                        }
                    }
                    return
                }

                val json = JSONObject(bodyStr)
                if (json.optString("status") == "success") {
                    val dataArray = json.optJSONArray("data")
                    if (dataArray != null && dataArray.length() > 0) {
                        val vis = dataArray.getJSONObject(0)
                        val visitorId = vis.optLong("id", 0L)
                        val name = vis.optString("visitor_name", "Guest")
                        val purpose = vis.optString("purpose", "Entry Request")
                        val unitNumber = vis.optString("unit_number", "Flat")
                        val photoUrl = vis.optString("photo_url", "")
                        val actionToken = vis.optString("action_token", "")

                        if (visitorId > 0L && visitorId != lastAlertedVisitorId) {
                            lastAlertedVisitorId = visitorId
                            handler.post {
                                GateAlertManager.triggerGateAlert(
                                    context = this@GatePollingService,
                                    visitorId = visitorId,
                                    visitorName = name,
                                    purpose = purpose,
                                    unitNumber = unitNumber,
                                    photoUrl = if (photoUrl.isNotEmpty()) photoUrl else null,
                                    actionToken = if (actionToken.isNotEmpty()) actionToken else null
                                )
                            }
                        }
                    } else {
                        if (lastAlertedVisitorId != 0L) {
                            lastAlertedVisitorId = 0L
                            handler.post {
                                GateAlertManager.stopAlarm(this@GatePollingService)
                            }
                        }
                    }
                }
            }
        } catch (e: Exception) {
            Log.d(TAG, "Poll error: ${e.message}")
        }
    }

    private fun pollGuardEmergencyAlerts(retryAfterChallenge: Boolean = true) {
        val activeBase = resolveActiveBaseUrl()
        val cookies = try {
            CookieManager.getInstance().getCookie(activeBase).orEmpty()
        } catch (e: Exception) {
            ""
        }
        if (cookies.isEmpty() || (!cookies.contains("PHPSESSID") && !cookies.contains("society_remember"))) return

        val request = Request.Builder()
            .url("$activeBase/api/guard_get_emergency_alerts.php")
            .header("User-Agent", GateAlertManager.getUserAgent(this))
            .header("Cookie", cookies)
            .header("X-Requested-With", "com.nexaquare.societyhub")
            .build()

        try {
            httpClient.newCall(request).execute().use { response ->
                val setCookies = response.headers("Set-Cookie")
                if (setCookies.isNotEmpty()) {
                    try {
                        val cm = CookieManager.getInstance()
                        for (sc in setCookies) cm.setCookie(activeBase, sc)
                        cm.flush()
                    } catch (_: Exception) {}
                }
                if (!response.isSuccessful) return
                val body = response.body?.string().orEmpty()
                if (body.contains("slowAES") && body.contains("toNumbers")) {
                    val testVal = GateAlertManager.solveInfinityFreeChallenge(body)
                    if (!testVal.isNullOrEmpty()) {
                        try {
                            CookieManager.getInstance().setCookie(activeBase, "__test=$testVal")
                            CookieManager.getInstance().flush()
                        } catch (_: Exception) {}
                        if (retryAfterChallenge) pollGuardEmergencyAlerts(retryAfterChallenge = false)
                    }
                    return
                }
                if (!body.trimStart().startsWith("{")) return
                val json = JSONObject(body)
                if (json.optString("status") != "success") return
                val alerts = json.optJSONArray("alerts")
                    ?: json.optJSONObject("data")?.optJSONArray("alerts")
                    ?: return
                var activeSos: JSONObject? = null
                for (i in 0 until alerts.length()) {
                    val a = alerts.optJSONObject(i) ?: continue
                    if (a.optString("status") == "Active") {
                        activeSos = a
                        break
                    }
                }
                if (activeSos != null) {
                    val sosId = activeSos.optLong("id", 0L)
                    if (sosId > 0L && sosId != lastAlertedSosId) {
                        lastAlertedSosId = sosId
                        val alertType = activeSos.optString("alert_type", "Emergency SOS")
                        val unit = activeSos.optString("unit_number", "SOS")
                        val resName = (activeSos.optString("first_name", "") + " " + activeSos.optString("last_name", "")).trim().ifEmpty { "Resident" }
                        val notes = activeSos.optString("description", activeSos.optString("notes", "")).trim()
                        val detail = if (notes.isNotEmpty()) "$alertType ($resName): $notes" else "$alertType triggered by $resName"
                        handler.post {
                            GateAlertManager.triggerGateAlert(
                                context = this@GatePollingService,
                                visitorId = 900000L + sosId,
                                visitorName = "🚨 $alertType — Flat $unit",
                                purpose = detail,
                                unitNumber = unit,
                                photoUrl = null,
                                actionToken = null,
                                isSos = true
                            )
                        }
                    }
                } else if (lastAlertedSosId != 0L) {
                    lastAlertedSosId = 0L
                    handler.post { GateAlertManager.stopAlarm(this@GatePollingService) }
                }
            }
        } catch (e: Exception) {
            Log.d(TAG, "Guard SOS poll notice: ${e.message}")
        }
    }

    private fun pollCriticalNotifications(retryAfterChallenge: Boolean = true) {
        val activeBase = resolveActiveBaseUrl()
        val cookies = try {
            CookieManager.getInstance().getCookie(activeBase).orEmpty()
        } catch (e: Exception) {
            ""
        }
        if (cookies.isEmpty() || (!cookies.contains("PHPSESSID") && !cookies.contains("society_remember"))) return

        val request = Request.Builder()
            .url("$activeBase/api/notifications.php?limit=5")
            .header("User-Agent", GateAlertManager.getUserAgent(this))
            .header("Cookie", cookies)
            .header("X-Requested-With", "com.nexaquare.societyhub")
            .build()

        try {
            httpClient.newCall(request).execute().use { response ->
                val setCookies = response.headers("Set-Cookie")
                if (setCookies.isNotEmpty()) {
                    try {
                        val cm = CookieManager.getInstance()
                        for (sc in setCookies) cm.setCookie(activeBase, sc)
                        cm.flush()
                    } catch (_: Exception) {}
                }
                if (!response.isSuccessful) return
                val body = response.body?.string().orEmpty()
                if (body.contains("slowAES") && body.contains("toNumbers")) {
                    val testVal = GateAlertManager.solveInfinityFreeChallenge(body)
                    if (!testVal.isNullOrEmpty()) {
                        try {
                            CookieManager.getInstance().setCookie(activeBase, "__test=$testVal")
                            CookieManager.getInstance().flush()
                        } catch (_: Exception) {}
                        if (retryAfterChallenge) pollCriticalNotifications(retryAfterChallenge = false)
                    }
                    return
                }
                if (!body.trimStart().startsWith("{")) return
                val json = JSONObject(body)
                if (json.optString("status") != "success") return
                val dataObj = json.optJSONObject("data") ?: json
                val list = dataObj.optJSONArray("notifications") ?: return
                for (i in 0 until list.length()) {
                    val item = list.optJSONObject(i) ?: continue
                    val id = item.optLong("id", 0L)
                    val isRead = item.optInt("is_read", 0)
                    val priority = item.optString("priority", "Normal")
                    val category = item.optString("category", "")
                    if (id > lastAlertedNotifId && isRead == 0 && (priority == "Critical" || priority == "High")) {
                        lastAlertedNotifId = id
                        val title = item.optString("title", "SecureGate Alert")
                        val message = item.optString("message", "")
                        handler.post {
                            if (priority == "Critical" || category == "emergency_sos") {
                                GateAlertManager.triggerGateAlert(
                                    context = this@GatePollingService,
                                    visitorId = 900000L + id,
                                    visitorName = title,
                                    purpose = message,
                                    unitNumber = "SOS",
                                    photoUrl = null,
                                    actionToken = null,
                                    isSos = true
                                )
                                return@post
                            }
                            val nm = getSystemService(Context.NOTIFICATION_SERVICE) as NotificationManager
                            val openIntent = Intent(this, MainActivity::class.java).apply {
                                flags = Intent.FLAG_ACTIVITY_NEW_TASK or Intent.FLAG_ACTIVITY_CLEAR_TOP
                            }
                            val pi = PendingIntent.getActivity(
                                this, (9100 + (id % 500)).toInt(), openIntent,
                                PendingIntent.FLAG_UPDATE_CURRENT or (if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.M) PendingIntent.FLAG_IMMUTABLE else 0)
                            )
                            val n = NotificationCompat.Builder(this, GateAlertManager.CHANNEL_ID)
                                .setSmallIcon(android.R.drawable.ic_dialog_alert)
                                .setContentTitle(title)
                                .setContentText(message)
                                .setStyle(NotificationCompat.BigTextStyle().bigText(message))
                                .setPriority(NotificationCompat.PRIORITY_HIGH)
                                .setAutoCancel(true)
                                .setContentIntent(pi)
                                .build()
                            nm.notify((9100 + (id % 500)).toInt(), n)
                        }
                        break
                    }
                }
            }
        } catch (e: Exception) {
            Log.d(TAG, "Notification poll notice: ${e.message}")
        }
    }
}
