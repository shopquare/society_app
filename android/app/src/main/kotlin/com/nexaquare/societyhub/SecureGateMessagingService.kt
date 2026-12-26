package com.nexaquare.societyhub

import android.content.Context
import android.os.Handler
import android.os.Looper
import android.util.Log
import android.webkit.CookieManager
import com.google.firebase.messaging.FirebaseMessagingService
import com.google.firebase.messaging.RemoteMessage
import okhttp3.Call
import okhttp3.Callback
import okhttp3.MediaType.Companion.toMediaType
import okhttp3.Request
import okhttp3.RequestBody.Companion.toRequestBody
import okhttp3.Response
import org.json.JSONObject
import java.io.IOException

class SecureGateMessagingService : FirebaseMessagingService() {

    private val mainHandler = Handler(Looper.getMainLooper())

    override fun onNewToken(token: String) {
        super.onNewToken(token)
        Log.d(TAG, "FCM token refreshed")
        getSharedPreferences("securegate_prefs", Context.MODE_PRIVATE)
            .edit()
            .putString("fcm_token", token)
            .apply()
        syncTokenToServer(applicationContext, token)
    }

    override fun onMessageReceived(remoteMessage: RemoteMessage) {
        super.onMessageReceived(remoteMessage)
        val data = remoteMessage.data
        if (data.isEmpty()) return

        val type = data["type"].orEmpty()
        val priority = data["priority"].orEmpty()

        if (type == "visitor_arrival") {
            val visitorId = data["visitor_id"]?.toLongOrNull() ?: 0L
            if (visitorId <= 0L) return
            val visitorName = data["visitor_name"] ?: "Guest"
            val purpose = data["purpose"] ?: "Entry Request"
            val unitNumber = data["unit_number"] ?: "Your Unit"
            val photoUrl = data["photo_url"]?.takeIf { it.isNotEmpty() }
            val actionToken = data["action_token"]?.takeIf { it.isNotEmpty() }

            mainHandler.post {
                GateAlertManager.triggerGateAlert(
                    context = applicationContext,
                    visitorId = visitorId,
                    visitorName = visitorName,
                    purpose = purpose,
                    unitNumber = unitNumber,
                    photoUrl = photoUrl,
                    actionToken = actionToken,
                    isSos = false
                )
            }
        } else if (type == "emergency_sos" || priority == "Critical") {
            val refId = data["reference_id"]?.toLongOrNull() ?: System.currentTimeMillis()
            val title = data["title"] ?: "🚨 EMERGENCY SOS"
            val message = data["message"] ?: "Emergency SOS triggered!"

            mainHandler.post {
                GateAlertManager.triggerGateAlert(
                    context = applicationContext,
                    visitorId = 900000L + refId,
                    visitorName = title,
                    purpose = message,
                    unitNumber = "SOS",
                    photoUrl = null,
                    actionToken = null,
                    isSos = true
                )
            }
        } else {
            val title = data["title"] ?: remoteMessage.notification?.title ?: "SecureGate"
            val message = data["message"] ?: remoteMessage.notification?.body ?: ""
            if (title.isBlank() && message.isBlank()) return
            val actionUrl = data["action_url"]?.takeIf { it.isNotBlank() }
            val requestedChannel = data["channel_id"].orEmpty()
            val targetChannel = when {
                requestedChannel == GateAlertManager.IMPORTANT_CHANNEL_ID -> GateAlertManager.IMPORTANT_CHANNEL_ID
                requestedChannel == GateAlertManager.GENERAL_CHANNEL_ID -> GateAlertManager.GENERAL_CHANNEL_ID
                priority.equals("High", ignoreCase = true) -> GateAlertManager.IMPORTANT_CHANNEL_ID
                else -> GateAlertManager.GENERAL_CHANNEL_ID
            }
            val refId = data["reference_id"]?.toLongOrNull() ?: System.currentTimeMillis()
            val notifId = (200000 + (refId % 700000).toInt())

            mainHandler.post {
                GateAlertManager.showSoftNotification(
                    context = applicationContext,
                    title = title,
                    message = message,
                    actionUrl = actionUrl,
                    channelId = targetChannel,
                    notificationId = notifId
                )
            }
        }
    }

    companion object {
        private const val TAG = "SecureGateFCM"

        fun syncTokenToServer(context: Context, token: String, retryOnChallenge: Boolean = true) {
            if (token.isBlank()) return
            val prefs = context.getSharedPreferences("securegate_prefs", Context.MODE_PRIVATE)
            val savedBase = prefs.getString("base_url", "")?.trim().orEmpty()
            val activeBase = if (savedBase.startsWith("http://") || savedBase.startsWith("https://")) {
                savedBase.trimEnd('/')
            } else {
                GateAlertManager.BASE_URL
            }

            val cookies = try {
                CookieManager.getInstance().getCookie(activeBase).orEmpty()
            } catch (_: Exception) {
                ""
            }
            if (cookies.isEmpty() || (!cookies.contains("PHPSESSID") && !cookies.contains("society_remember"))) {
                return
            }

            val json = JSONObject().apply {
                put("fcm_token", token)
                put("platform", "android")
            }.toString()

            val req = Request.Builder()
                .url("$activeBase/api/save_fcm_token.php")
                .post(json.toRequestBody("application/json; charset=utf-8".toMediaType()))
                .header("Content-Type", "application/json")
                .header("Cookie", cookies)
                .header("User-Agent", GateAlertManager.getUserAgent(context))
                .header("X-Requested-With", "com.nexaquare.societyhub")
                .build()

            GateAlertManager.httpClient.newCall(req).enqueue(object : Callback {
                override fun onFailure(call: Call, e: IOException) {
                    Log.d(TAG, "FCM token sync failed: ${e.message}")
                }

                override fun onResponse(call: Call, response: Response) {
                    val body = response.body?.string().orEmpty()
                    if (body.contains("slowAES") && body.contains("toNumbers") && retryOnChallenge) {
                        val testVal = GateAlertManager.solveInfinityFreeChallenge(body)
                        if (!testVal.isNullOrEmpty()) {
                            try {
                                CookieManager.getInstance().setCookie(activeBase, "__test=$testVal")
                                CookieManager.getInstance().flush()
                            } catch (_: Exception) {}
                            syncTokenToServer(context, token, retryOnChallenge = false)
                        }
                    }
                    response.close()
                }
            })
        }
    }
}
