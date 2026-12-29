package com.nexaquare.societyhub

import android.Manifest
import android.annotation.SuppressLint
import android.content.ActivityNotFoundException
import android.content.ContentValues
import android.content.Context
import android.content.Intent
import android.content.pm.PackageManager
import android.net.ConnectivityManager
import android.net.NetworkCapabilities
import android.net.Uri
import android.os.Build
import android.os.Bundle
import android.os.Environment
import android.os.PowerManager
import android.provider.MediaStore
import android.provider.Settings
import android.util.Log
import android.webkit.CookieManager
import android.webkit.JavascriptInterface
import android.webkit.URLUtil
import android.webkit.ValueCallback
import android.webkit.WebChromeClient
import android.webkit.WebResourceError
import android.webkit.WebResourceRequest
import android.webkit.WebResourceResponse
import android.webkit.WebSettings
import android.webkit.WebView
import android.webkit.WebViewClient
import android.widget.Toast
import androidx.activity.ComponentActivity
import androidx.activity.OnBackPressedCallback
import androidx.activity.compose.setContent
import androidx.activity.result.PickVisualMediaRequest
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.statusBarsPadding
import androidx.compose.runtime.Composable
import androidx.compose.runtime.DisposableEffect
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.platform.LocalConfiguration
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.viewinterop.AndroidView
import androidx.core.content.ContextCompat
import androidx.core.view.WindowCompat
import com.google.android.gms.ads.AdRequest
import com.google.android.gms.ads.AdSize
import com.google.android.gms.ads.AdView
import com.google.android.gms.ads.MobileAds
import com.razorpay.Checkout
import com.razorpay.PaymentData
import com.razorpay.PaymentResultWithDataListener
import org.json.JSONObject

class MainActivity : ComponentActivity(), PaymentResultWithDataListener {

    companion object {
        var instance: MainActivity? = null
            private set
    }

    var webView: WebView? = null
        private set
    private var lastFailedUrl: String? = null
    private var showingErrorPage: Boolean = false
    private val adMobEnabledState = mutableStateOf(false)
    private val adMobUnitIdState = mutableStateOf("")
    private val showSplashState = mutableStateOf(true)
    private var adMobInitialized: Boolean = false
    private val adMobUnitRegex = Regex("^ca-app-pub-\\d{16}/\\d{10}$")
    private val testBannerAdUnitId = "ca-app-pub-3940256099942544/9214589741"
    private var fileUploadCallback: ValueCallback<Array<Uri>>? = null
    private var cameraPhotoUri: Uri? = null
    private var pendingCameraUri: Uri? = null
    private var pendingWebPermissionRequest: android.webkit.PermissionRequest? = null

    // Direct camera photo launcher (bypasses any gallery/file chooser and scales photo safely)
    private val takePictureLauncher = registerForActivityResult(
        ActivityResultContracts.TakePicture()
    ) { success ->
        if (success && pendingCameraUri != null) {
            try {
                contentResolver.openInputStream(pendingCameraUri!!)?.use { inputStream ->
                    val originalBitmap = android.graphics.BitmapFactory.decodeStream(inputStream)
                    if (originalBitmap != null) {
                        val maxDim = 800
                        val width = originalBitmap.width
                        val height = originalBitmap.height
                        val scale = if (width > maxDim || height > maxDim) {
                            maxDim.toFloat() / Math.max(width, height)
                        } else 1.0f

                        val scaledBitmap = if (scale < 1.0f) {
                            android.graphics.Bitmap.createScaledBitmap(
                                originalBitmap,
                                (width * scale).toInt(),
                                (height * scale).toInt(),
                                true
                            )
                        } else {
                            originalBitmap
                        }

                        val outputStream = java.io.ByteArrayOutputStream()
                        scaledBitmap.compress(android.graphics.Bitmap.CompressFormat.JPEG, 80, outputStream)
                        val bytes = outputStream.toByteArray()
                        val base64 = android.util.Base64.encodeToString(bytes, android.util.Base64.NO_WRAP)
                        val dataUrl = "data:image/jpeg;base64,$base64"
                        runOnUiThread {
                            webView?.evaluateJavascript(
                                "if (typeof handleNativePhotoCaptured === 'function') { handleNativePhotoCaptured('$dataUrl'); }",
                                null
                            )
                        }
                    }
                }
            } catch (e: Exception) {
                Log.e("MainActivity", "Error reading camera capture: ${e.message}")
            }
        }
    }

    // Multi-image Photo Picker launcher (Android 11-16 native checkboxes up to 5 photos)
    private val pickMultipleMediaLauncher = registerForActivityResult(
        ActivityResultContracts.PickMultipleVisualMedia(5)
    ) { uris ->
        if (uris.isNotEmpty()) {
            fileUploadCallback?.onReceiveValue(uris.toTypedArray())
        } else {
            fileUploadCallback?.onReceiveValue(null)
        }
        fileUploadCallback = null
        cameraPhotoUri = null
    }

    // File chooser launcher for guard visitor camera photo upload
    private val fileChooserLauncher = registerForActivityResult(
        ActivityResultContracts.StartActivityForResult()
    ) { result ->
        if (result.resultCode == RESULT_OK) {
            val data = result.data
            var results: Array<Uri>? = null

            val clip = data?.clipData
            if (clip != null && clip.itemCount > 0) {
                results = Array(clip.itemCount) { i -> clip.getItemAt(i).uri }
            } else if (data?.data != null) {
                results = arrayOf(data.data!!)
            } else if (cameraPhotoUri != null) {
                results = arrayOf(cameraPhotoUri!!)
            } else {
                results = WebChromeClient.FileChooserParams.parseResult(result.resultCode, data)
            }
            fileUploadCallback?.onReceiveValue(results)
        } else {
            fileUploadCallback?.onReceiveValue(null)
        }
        fileUploadCallback = null
        cameraPhotoUri = null
    }

    // Permission launcher for Camera and Notifications
    private val permissionLauncher = registerForActivityResult(
        ActivityResultContracts.RequestMultiplePermissions()
    ) { permissions ->
        val notifGranted = permissions[Manifest.permission.POST_NOTIFICATIONS] ?: true
        val cameraGranted = permissions[Manifest.permission.CAMERA] ?: false

        if (!notifGranted) {
            Toast.makeText(this, "Enable notifications to receive urgent gate visitor alerts.", Toast.LENGTH_LONG).show()
        }

        if (cameraGranted && pendingWebPermissionRequest != null) {
            try {
                pendingWebPermissionRequest?.grant(arrayOf(android.webkit.PermissionRequest.RESOURCE_VIDEO_CAPTURE))
            } catch (e: Exception) {
                Log.e("MainActivity", "Error granting web permission after request: ${e.message}")
            }
            pendingWebPermissionRequest = null
        } else if (pendingWebPermissionRequest != null) {
            try {
                pendingWebPermissionRequest?.deny()
            } catch (_: Exception) {}
            pendingWebPermissionRequest = null
        }
    }

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        instance = this
        WindowCompat.setDecorFitsSystemWindows(window, false)
        window.statusBarColor = android.graphics.Color.parseColor("#0F172A")
        window.navigationBarColor = android.graphics.Color.parseColor("#FFFFFF")

        // 1. Create the persistent loud alert channel
        GateAlertManager.createNotificationChannel(this)
        // 2. Preload native Razorpay Checkout SDK for instant UPI Intent launches
        try {
            Checkout.preload(applicationContext)
        } catch (e: Exception) {
            Log.w("MainActivity", "Razorpay preload warning: ${e.message}")
        }
        // 2b. Initialize Google Mobile Ads SDK off main thread
        Thread {
            try {
                MobileAds.initialize(this) {
                    adMobInitialized = true
                }
            } catch (e: Exception) {
                Log.w("MainActivity", "AdMob init warning: ${e.message}")
            }
        }.start()

        // 2. Request runtime permissions on Android 13+
        requestAppPermissions()

        // 3. Request battery/overlay permissions once (alerts delivered via FCM Push)
        val prefs = getSharedPreferences("securegate_prefs", Context.MODE_PRIVATE)
        if (!prefs.getBoolean("battery_prompted", false)) {
            prefs.edit().putBoolean("battery_prompted", true).apply()
            requestBatteryOptimizationExemption()
        }
        if (!prefs.getBoolean("overlay_prompted", false) && !hasOverlayPermission()) {
            prefs.edit().putBoolean("overlay_prompted", true).apply()
            checkOverlayPermission()
        }

        // 5. Handle device Back button in WebView
        onBackPressedDispatcher.addCallback(this, object : OnBackPressedCallback(true) {
            override fun handleOnBackPressed() {
                if (webView?.canGoBack() == true) {
                    webView?.goBack()
                } else {
                    finish()
                }
            }
        })

        // 6. Render the Full-Screen Hybrid Web Portal + Optional Free-Plan Resident AdMob Banner
        setContent {
            val showAdMob by adMobEnabledState
            val activeAdUnitId by adMobUnitIdState
            val showSplash by showSplashState
            LaunchedEffect(Unit) {
                kotlinx.coroutines.delay(2500L)
                showSplashState.value = false
            }
            SocietyPortalView(
                url = BuildConfig.BASE_URL,
                showAdMob = showAdMob,
                adMobUnitId = activeAdUnitId,
                showSplash = showSplash,
                onWebViewCreated = { wv ->
                    webView = wv
                    setupWebView(wv)
                }
            )
        }
    }

    override fun onPause() {
        super.onPause()
        try {
            CookieManager.getInstance().flush()
        } catch (_: Exception) {}
    }

    override fun onStop() {
        super.onStop()
        try {
            CookieManager.getInstance().flush()
        } catch (_: Exception) {}
    }

    override fun onDestroy() {
        super.onDestroy()
        if (instance == this) {
            instance = null
        }
    }

    fun hasOverlayPermission(): Boolean {
        return if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.M) {
            Settings.canDrawOverlays(this)
        } else {
            true
        }
    }

    fun checkOverlayPermission() {
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.M && !Settings.canDrawOverlays(this)) {
            Toast.makeText(this, "Please enable 'Display over other apps' so gate call alerts can pop up immediately.", Toast.LENGTH_LONG).show()
            try {
                val intent = Intent(
                    Settings.ACTION_MANAGE_OVERLAY_PERMISSION,
                    Uri.parse("package:$packageName")
                )
                startActivity(intent)
            } catch (e: Exception) {
                // Some OEM flavors throw ActivityNotFoundException for specific package URIs
                try {
                    val fallback = Intent(Settings.ACTION_MANAGE_OVERLAY_PERMISSION)
                    startActivity(fallback)
                } catch (_: Exception) {}
            }
        }
    }

    fun requestBatteryOptimizationExemption() {
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.M) {
            try {
                val pm = getSystemService(Context.POWER_SERVICE) as PowerManager
                if (!pm.isIgnoringBatteryOptimizations(packageName)) {
                    val intent = Intent(Settings.ACTION_REQUEST_IGNORE_BATTERY_OPTIMIZATIONS).apply {
                        data = Uri.parse("package:$packageName")
                    }
                    startActivity(intent)
                }
            } catch (_: Exception) {}
        }
    }

    fun executeApprovalInWeb(visitorId: Long, action: String) {
        runOnUiThread {
            webView?.evaluateJavascript(
                "if (typeof handleVisitorApproval === 'function') { handleVisitorApproval($visitorId, '$action'); }",
                null
            )
        }
    }

    fun launchNativeCameraDirectly() {
        if (ContextCompat.checkSelfPermission(this, Manifest.permission.CAMERA) != PackageManager.PERMISSION_GRANTED) {
            permissionLauncher.launch(arrayOf(Manifest.permission.CAMERA))
            Toast.makeText(this, "Please grant Camera permission to snap visitor photo.", Toast.LENGTH_SHORT).show()
            return
        }

        try {
            val photoFile = java.io.File(cacheDir, "visitor_${System.currentTimeMillis()}.jpg")
            val uri = androidx.core.content.FileProvider.getUriForFile(
                this,
                "${BuildConfig.APPLICATION_ID}.fileprovider",
                photoFile
            )
            pendingCameraUri = uri
            takePictureLauncher.launch(uri)
        } catch (e: Exception) {
            Log.e("MainActivity", "launchNativeCameraDirectly error: ${e.message}")
            Toast.makeText(this, "Could not open camera: ${e.message}", Toast.LENGTH_LONG).show()
        }
    }

    private fun requestAppPermissions() {
        val needed = mutableListOf<String>()
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU) {
            if (ContextCompat.checkSelfPermission(this, Manifest.permission.POST_NOTIFICATIONS) != PackageManager.PERMISSION_GRANTED) {
                needed.add(Manifest.permission.POST_NOTIFICATIONS)
            }
        }
        if (ContextCompat.checkSelfPermission(this, Manifest.permission.CAMERA) != PackageManager.PERMISSION_GRANTED) {
            needed.add(Manifest.permission.CAMERA)
        }

        if (needed.isNotEmpty()) {
            permissionLauncher.launch(needed.toTypedArray())
        }
    }

    @SuppressLint("SetJavaScriptEnabled")
    private fun setupWebView(wv: WebView) {
        wv.settings.apply {
            javaScriptEnabled = true
            domStorageEnabled = true
            useWideViewPort = true
            loadWithOverviewMode = false
            setSupportZoom(false)
            cacheMode = WebSettings.LOAD_DEFAULT
            mediaPlaybackRequiresUserGesture = false
            mixedContentMode = WebSettings.MIXED_CONTENT_NEVER_ALLOW
            allowFileAccess = false
            allowContentAccess = true
        }

        CookieManager.getInstance().apply {
            setAcceptCookie(true)
            setAcceptThirdPartyCookies(wv, false)
            flush()
        }

        wv.addJavascriptInterface(SocietyHubNativeBridge(), "SocietyHubNative")
        wv.addJavascriptInterface(SocietyHubNativeBridge(), "SecureGateNative")

        wv.setDownloadListener { url, userAgent, contentDisposition, mimeType, _ ->
            handleWebViewDownload(url, userAgent, contentDisposition, mimeType)
        }

        wv.webViewClient = object : WebViewClient() {
            override fun shouldOverrideUrlLoading(view: WebView?, request: WebResourceRequest?): Boolean {
                val uri = request?.url ?: return false
                val scheme = uri.scheme?.lowercase().orEmpty()
                val host = uri.host?.lowercase().orEmpty()

                if (scheme == "tel" || scheme == "mailto" || scheme == "sms" || scheme == "whatsapp" ||
                    scheme == "upi" || scheme == "tez" || scheme == "phonepe" || scheme == "paytmmp" ||
                    scheme == "bhim" || scheme == "credpay" ||
                    host == "api.whatsapp.com" || host == "wa.me" || host.endsWith(".whatsapp.com")
                ) {
                    try {
                        val intent = Intent(Intent.ACTION_VIEW, uri).apply {
                            addFlags(Intent.FLAG_ACTIVITY_NEW_TASK)
                        }
                        startActivity(intent)
                    } catch (_: Exception) {
                        Toast.makeText(this@MainActivity, "Required app is not installed on this device.", Toast.LENGTH_SHORT).show()
                    }
                    return true
                }

                if (scheme == "intent") {
                    try {
                        val intent = Intent.parseUri(uri.toString(), Intent.URI_INTENT_SCHEME).apply {
                            addCategory(Intent.CATEGORY_BROWSABLE)
                            component = null
                            selector = null
                            addFlags(Intent.FLAG_ACTIVITY_NEW_TASK)
                        }
                        startActivity(intent)
                    } catch (_: Exception) {
                        Toast.makeText(this@MainActivity, "Required app is not installed on this device.", Toast.LENGTH_SHORT).show()
                    }
                    return true
                }

                val baseHost = Uri.parse(BuildConfig.BASE_URL).host.orEmpty().lowercase()
                val isInternalHost = (baseHost.isNotEmpty() && (host == baseHost || host.endsWith(".$baseHost"))) ||
                    (BuildConfig.DEBUG && (host == "localhost" || host == "127.0.0.1"))

                val path = uri.path.orEmpty().lowercase()
                val query = uri.query.orEmpty().lowercase()
                if (isInternalHost && (
                        path.endsWith("/api/stream_document.php") ||
                        (path.endsWith("/api/stream_media.php") && query.contains("download=1")) ||
                        query.contains("action=receipt_pdf") ||
                        query.contains("export=income_expense_pdf") ||
                        query.contains("export=dues_csv")
                    )
                ) {
                    handleWebViewDownload(uri.toString(), view?.settings?.userAgentString, null, null)
                    return true
                }

                if ((scheme == "http" || scheme == "https") && host.isNotEmpty() && !isInternalHost) {
                    runOnUiThread {
                        android.app.AlertDialog.Builder(this@MainActivity)
                            .setTitle("Opening External Website")
                            .setMessage("You are leaving SecureGate to open an external link in your browser:\n\n$uri\n\nSecureGate is not responsible for external websites, their content, or privacy practices.")
                            .setPositiveButton("Open in Browser") { _, _ ->
                                try {
                                    startActivity(Intent(Intent.ACTION_VIEW, uri).apply {
                                        addFlags(Intent.FLAG_ACTIVITY_NEW_TASK)
                                    })
                                } catch (_: Exception) {
                                    Toast.makeText(this@MainActivity, "No browser app found to open this link.", Toast.LENGTH_SHORT).show()
                                }
                            }
                            .setNegativeButton("Cancel", null)
                            .show()
                    }
                    return true
                }

                return false
            }

            override fun onReceivedError(
                view: WebView?,
                request: WebResourceRequest?,
                error: WebResourceError?
            ) {
                super.onReceivedError(view, request, error)
                if (request?.isForMainFrame != true) return
                val failedUrl = request.url?.toString()
                if (failedUrl.isNullOrBlank() || failedUrl == "about:blank" || failedUrl.startsWith("data:")) return

                val errCode = if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.M) error?.errorCode ?: ERROR_UNKNOWN else ERROR_UNKNOWN
                val isOffline = !isNetworkAvailable() ||
                    errCode == ERROR_HOST_LOOKUP ||
                    errCode == ERROR_CONNECT ||
                    errCode == ERROR_TIMEOUT ||
                    errCode == ERROR_IO
                showFriendlyErrorPage(view, failedUrl, if (isOffline) "offline" else "error")
            }

            override fun onReceivedHttpError(
                view: WebView?,
                request: WebResourceRequest?,
                errorResponse: WebResourceResponse?
            ) {
                super.onReceivedHttpError(view, request, errorResponse)
                if (request?.isForMainFrame != true) return
                val code = errorResponse?.statusCode ?: 0
                if (code >= 500) {
                    val failedUrl = request.url?.toString()
                    showFriendlyErrorPage(view, failedUrl, "error")
                }
            }

            override fun onPageFinished(view: WebView?, url: String?) {
                super.onPageFinished(view, url)
                showSplashState.value = false
                if (url != null && url.startsWith("http", ignoreCase = true)) {
                    lastFailedUrl = url
                    showingErrorPage = false
                    if (!isResidentPortalUrl(url)) {
                        adMobEnabledState.value = false
                        adMobUnitIdState.value = ""
                    }
                }
                CookieManager.getInstance().flush()
                try {
                    com.google.firebase.messaging.FirebaseMessaging.getInstance().token
                        .addOnSuccessListener { fcmToken ->
                            if (!fcmToken.isNullOrBlank()) {
                                SecureGateMessagingService.syncTokenToServer(this@MainActivity, fcmToken)
                            }
                        }
                } catch (_: Exception) {}
            }
        }

        wv.webChromeClient = object : WebChromeClient() {
            override fun onGeolocationPermissionsShowPrompt(
                origin: String?,
                callback: android.webkit.GeolocationPermissions.Callback?
            ) {
                callback?.invoke(origin, false, false)
            }

            override fun onPermissionRequest(request: android.webkit.PermissionRequest?) {
                runOnUiThread {
                    val req = request ?: return@runOnUiThread
                    val baseHost = Uri.parse(BuildConfig.BASE_URL).host.orEmpty().lowercase()
                    val originHost = req.origin?.host?.lowercase().orEmpty()
                    val isTrustedOrigin = originHost.isNotEmpty() && originHost == baseHost
                    if (!isTrustedOrigin || !req.resources.contains(android.webkit.PermissionRequest.RESOURCE_VIDEO_CAPTURE)) {
                        req.deny()
                        return@runOnUiThread
                    }
                    val hasCam = ContextCompat.checkSelfPermission(this@MainActivity, Manifest.permission.CAMERA) == PackageManager.PERMISSION_GRANTED
                    if (hasCam) {
                        try {
                            req.grant(arrayOf(android.webkit.PermissionRequest.RESOURCE_VIDEO_CAPTURE))
                        } catch (e: Exception) {
                            Log.e("MainActivity", "WebChromeClient onPermissionRequest error: ${e.message}")
                        }
                    } else {
                        pendingWebPermissionRequest = req
                        permissionLauncher.launch(arrayOf(Manifest.permission.CAMERA))
                    }
                }
            }

            override fun onShowFileChooser(
                webView: WebView?,
                filePathCallback: ValueCallback<Array<Uri>>?,
                fileChooserParams: FileChooserParams?
            ): Boolean {
                fileUploadCallback?.onReceiveValue(null)
                fileUploadCallback = filePathCallback

                val takePictureIntent = Intent(android.provider.MediaStore.ACTION_IMAGE_CAPTURE)
                var cameraUri: Uri? = null
                try {
                    val photoFile = java.io.File(cacheDir, "visitor_pick_${System.currentTimeMillis()}.jpg")
                    cameraUri = androidx.core.content.FileProvider.getUriForFile(
                        this@MainActivity,
                        "${BuildConfig.APPLICATION_ID}.fileprovider",
                        photoFile
                    )
                    cameraPhotoUri = cameraUri
                    takePictureIntent.putExtra(android.provider.MediaStore.EXTRA_OUTPUT, cameraUri)
                    takePictureIntent.addFlags(Intent.FLAG_GRANT_WRITE_URI_PERMISSION or Intent.FLAG_GRANT_READ_URI_PERMISSION)
                } catch (e: Exception) {
                    Log.e("MainActivity", "Camera URI creation error: ${e.message}")
                }

                // If HTML capture attribute is present, launch camera directly!
                if (fileChooserParams?.isCaptureEnabled == true && cameraUri != null) {
                    try {
                        fileChooserLauncher.launch(takePictureIntent)
                        return true
                    } catch (e: Exception) {
                        Log.e("MainActivity", "Direct capture intent launch error: ${e.message}")
                    }
                }

                val allowMultiple = fileChooserParams?.mode == FileChooserParams.MODE_OPEN_MULTIPLE
                if (allowMultiple && fileChooserParams?.isCaptureEnabled != true) {
                    try {
                        pickMultipleMediaLauncher.launch(
                            PickVisualMediaRequest(ActivityResultContracts.PickVisualMedia.ImageOnly)
                        )
                        return true
                    } catch (e: Exception) {
                        Log.w("MainActivity", "PickMultipleVisualMedia fallback: ${e.message}")
                    }
                }
                val contentIntent = Intent(Intent.ACTION_GET_CONTENT).apply {
                    addCategory(Intent.CATEGORY_OPENABLE)
                    type = "image/*"
                    if (allowMultiple) {
                        putExtra(Intent.EXTRA_ALLOW_MULTIPLE, true)
                    }
                }

                val chooserIntent = Intent(Intent.ACTION_CHOOSER).apply {
                    putExtra(Intent.EXTRA_INTENT, contentIntent)
                    putExtra(Intent.EXTRA_TITLE, if (allowMultiple) "Select Photos" else "Select Photo")
                    if (cameraUri != null) {
                        putExtra(Intent.EXTRA_INITIAL_INTENTS, arrayOf(takePictureIntent))
                    }
                }

                try {
                    fileChooserLauncher.launch(chooserIntent)
                } catch (e: Exception) {
                    fileUploadCallback?.onReceiveValue(null)
                    fileUploadCallback = null
                    return false
                }
                return true
            }
        }

        wv.loadUrl(resolveInitialPortalUrl(intent))
    }

    private fun sanitizeInternalActionUrl(raw: String?): String? {
        val trimmed = raw?.trim().orEmpty()
        if (trimmed.isEmpty()) return null
        if (!trimmed.startsWith("/") || trimmed.startsWith("//") || trimmed.contains("\\") || trimmed.contains("://")) {
            return null
        }
        return trimmed
    }

    private fun resolveInitialPortalUrl(intent: Intent?): String {
        val safePath = sanitizeInternalActionUrl(
            intent?.getStringExtra("ACTION_URL") ?: intent?.getStringExtra("action_url")
        )
        return if (safePath != null) BuildConfig.BASE_URL.trimEnd('/') + safePath else BuildConfig.BASE_URL
    }

    override fun onNewIntent(intent: Intent) {
        super.onNewIntent(intent)
        setIntent(intent)
        val safePath = sanitizeInternalActionUrl(
            intent.getStringExtra("ACTION_URL") ?: intent.getStringExtra("action_url")
        )
        if (safePath != null) {
            runOnUiThread {
                webView?.loadUrl(BuildConfig.BASE_URL.trimEnd('/') + safePath)
            }
        }
    }

    override fun onResume() {
        super.onResume()
        CookieManager.getInstance().flush()
    }

    inner class SocietyHubNativeBridge {
        @JavascriptInterface
        fun triggerVisitorAlert(
            visitorId: Long,
            visitorName: String,
            purpose: String,
            unitNumber: String,
            photoUrl: String?
        ) {
            triggerVisitorAlert(visitorId, visitorName, purpose, unitNumber, photoUrl, null)
        }

        @JavascriptInterface
        fun triggerVisitorAlert(
            visitorId: Long,
            visitorName: String,
            purpose: String,
            unitNumber: String,
            photoUrl: String?,
            actionToken: String?
        ) {
            runOnUiThread {
                GateAlertManager.triggerGateAlert(
                    context = this@MainActivity,
                    visitorId = visitorId,
                    visitorName = visitorName,
                    purpose = purpose,
                    unitNumber = unitNumber,
                    photoUrl = photoUrl,
                    actionToken = actionToken
                )
            }
        }

        @JavascriptInterface
        fun stopVisitorAlert() {
            runOnUiThread {
                GateAlertManager.stopAlarm(this@MainActivity)
            }
        }

        @JavascriptInterface
        fun retryLastPage() {
            runOnUiThread {
                val target = lastFailedUrl?.takeIf { it.startsWith("http", ignoreCase = true) } ?: BuildConfig.BASE_URL
                showingErrorPage = false
                webView?.loadUrl(target)
            }
        }

        @JavascriptInterface
        fun goHome() {
            runOnUiThread {
                showingErrorPage = false
                lastFailedUrl = BuildConfig.BASE_URL
                adMobEnabledState.value = false
                adMobUnitIdState.value = ""
                webView?.loadUrl(BuildConfig.BASE_URL)
            }
        }

        @JavascriptInterface
        fun setAdMobConfig(enabled: Boolean, unitId: String?) {
            runOnUiThread {
                val curUrl = webView?.url.orEmpty()
                if (!enabled || showingErrorPage || !isResidentPortalUrl(curUrl)) {
                    adMobEnabledState.value = false
                    adMobUnitIdState.value = ""
                    return@runOnUiThread
                }
                val cleanId = unitId?.trim().orEmpty()
                val effectiveUnitId = if (BuildConfig.DEBUG) {
                    testBannerAdUnitId
                } else if (adMobUnitRegex.matches(cleanId)) {
                    cleanId
                } else {
                    ""
                }
                if (effectiveUnitId.isNotEmpty()) {
                    adMobUnitIdState.value = effectiveUnitId
                    adMobEnabledState.value = true
                } else {
                    adMobEnabledState.value = false
                    adMobUnitIdState.value = ""
                }
            }
        }

        @JavascriptInterface
        fun startBackgroundService() {
            runOnUiThread {
                GatePollingService.start(this@MainActivity)
            }
        }

        @JavascriptInterface
        fun stopBackgroundService() {
            runOnUiThread {
                GatePollingService.stop(this@MainActivity)
            }
        }

        @JavascriptInterface
        fun hasOverlayPermission(): Boolean {
            return this@MainActivity.hasOverlayPermission()
        }

        @JavascriptInterface
        fun requestOverlayPermission() {
            runOnUiThread {
                this@MainActivity.checkOverlayPermission()
            }
        }

        @JavascriptInterface
        fun requestBatteryOptimization() {
            runOnUiThread {
                this@MainActivity.requestBatteryOptimizationExemption()
            }
        }

        @JavascriptInterface
        fun shareText(text: String, title: String) {
            runOnUiThread {
                try {
                    val sendIntent = Intent().apply {
                        action = Intent.ACTION_SEND
                        putExtra(Intent.EXTRA_TEXT, text)
                        type = "text/plain"
                    }
                    val shareIntent = Intent.createChooser(sendIntent, title)
                    startActivity(shareIntent)
                } catch (e: Exception) {
                    Log.e("MainActivity", "shareText failed: ${e.message}")
                }
            }
        }

        @JavascriptInterface
        fun shareImageWithText(base64DataUrl: String, text: String, title: String) {
            runOnUiThread {
                try {
                    val b64 = base64DataUrl.substringAfter("base64,", base64DataUrl)
                    val bytes = android.util.Base64.decode(b64, android.util.Base64.DEFAULT)
                    val outFile = java.io.File(cacheDir, "share_qr_${System.currentTimeMillis()}.png")
                    outFile.writeBytes(bytes)
                    val uri = androidx.core.content.FileProvider.getUriForFile(
                        this@MainActivity,
                        "${BuildConfig.APPLICATION_ID}.fileprovider",
                        outFile
                    )
                    val sendIntent = Intent(Intent.ACTION_SEND).apply {
                        type = "image/png"
                        putExtra(Intent.EXTRA_STREAM, uri)
                        putExtra(Intent.EXTRA_TEXT, text)
                        addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION)
                    }
                    startActivity(Intent.createChooser(sendIntent, title))
                } catch (e: Exception) {
                    Log.e("MainActivity", "shareImageWithText failed: ${e.message}")
                    shareText(text, title)
                }
            }
        }

        @JavascriptInterface
        fun openNativeCamera() {
            runOnUiThread {
                this@MainActivity.launchNativeCameraDirectly()
            }
        }

        @JavascriptInterface
        fun startRazorpayCheckout(optionsJson: String) {
            runOnUiThread {
                val currentUrl = webView?.url.orEmpty()
                if (!isTrustedBaseOrigin(currentUrl)) {
                    Log.w("MainActivity", "Blocked Razorpay checkout call from untrusted origin: $currentUrl")
                    return@runOnUiThread
                }
                try {
                    val src = JSONObject(optionsJson)
                    val keyId = src.optString("key", "").trim()
                    val orderId = src.optString("order_id", "").trim()
                    if (keyId.isEmpty() || orderId.isEmpty()) {
                        dispatchNativeRazorpayError(
                            JSONObject().apply {
                                put("code", "INVALID_OPTIONS")
                                put("description", "Missing Razorpay key or order ID.")
                                put("cancelled", false)
                            }
                        )
                        return@runOnUiThread
                    }

                    val checkoutOptions = JSONObject().apply {
                        put("name", src.optString("name", "SecureGate Society"))
                        put("description", src.optString("description", "Maintenance Payment"))
                        put("order_id", orderId)
                        put("currency", src.optString("currency", "INR"))
                        val amt = src.optLong("amount", 0L)
                        if (amt > 0L) put("amount", amt)
                        src.optJSONObject("prefill")?.let { put("prefill", it) }
                        src.optJSONObject("notes")?.let { put("notes", it) }
                        val theme = src.optJSONObject("theme") ?: JSONObject().put("color", "#0F172A")
                        put("theme", theme)
                    }

                    val checkout = Checkout()
                    checkout.setKeyID(keyId)
                    checkout.open(this@MainActivity, checkoutOptions)
                } catch (e: Exception) {
                    Log.e("MainActivity", "startRazorpayCheckout error: ${e.message}")
                    dispatchNativeRazorpayError(
                        JSONObject().apply {
                            put("code", "SDK_INIT_ERROR")
                            put("description", e.message ?: "Unable to launch native Razorpay checkout.")
                            put("cancelled", false)
                        }
                    )
                }
            }
        }

        @JavascriptInterface
        fun isNativeApp(): Boolean = true

        @JavascriptInterface
        fun getAppVersion(): String = BuildConfig.VERSION_NAME
    }

    override fun onPaymentSuccess(razorpayPaymentId: String?, paymentData: PaymentData?) {
        val payload = JSONObject().apply {
            put("razorpay_order_id", paymentData?.orderId.orEmpty())
            put("razorpay_payment_id", razorpayPaymentId ?: paymentData?.paymentId.orEmpty())
            put("razorpay_signature", paymentData?.signature.orEmpty())
        }
        val escapedArg = JSONObject.quote(payload.toString())
        runOnUiThread {
            webView?.evaluateJavascript(
                "if (typeof window.handleNativeRazorpaySuccess === 'function') { window.handleNativeRazorpaySuccess(JSON.parse($escapedArg)); }",
                null
            )
        }
    }

    override fun onPaymentError(errorCode: Int, response: String?, paymentData: PaymentData?) {
        val cancelled = (errorCode == Checkout.PAYMENT_CANCELED)
        var code = if (cancelled) "PAYMENT_CANCELLED" else "PAYMENT_FAILED"
        var reason = ""
        var description = if (cancelled) "Payment cancelled." else "Payment failed."
        var orderId = paymentData?.orderId.orEmpty()
        var paymentId = paymentData?.paymentId.orEmpty()

        if (!response.isNullOrBlank()) {
            try {
                val root = JSONObject(response)
                val errObj = root.optJSONObject("error") ?: root
                if (errObj.has("code")) code = errObj.optString("code", code)
                if (errObj.has("reason")) reason = errObj.optString("reason", reason)
                if (errObj.has("description")) description = errObj.optString("description", description)
                val meta = errObj.optJSONObject("metadata")
                if (meta != null) {
                    if (orderId.isEmpty()) orderId = meta.optString("order_id", "")
                    if (paymentId.isEmpty()) paymentId = meta.optString("payment_id", "")
                }
            } catch (_: Exception) {
                if (!cancelled) {
                    description = response.take(200)
                }
            }
        }

        val payload = JSONObject().apply {
            put("cancelled", cancelled)
            put("code", code)
            put("reason", reason)
            put("description", description)
            put("metadata", JSONObject().apply {
                put("order_id", orderId)
                put("payment_id", paymentId)
            })
        }
        dispatchNativeRazorpayError(payload)
    }

    private fun dispatchNativeRazorpayError(payload: JSONObject) {
        val escapedArg = JSONObject.quote(payload.toString())
        runOnUiThread {
            webView?.evaluateJavascript(
                "if (typeof window.handleNativeRazorpayError === 'function') { window.handleNativeRazorpayError(JSON.parse($escapedArg)); }",
                null
            )
        }
    }

    private fun isTrustedBaseOrigin(targetUrl: String): Boolean {
        return try {
            val baseUri = Uri.parse(BuildConfig.BASE_URL)
            val targetUri = Uri.parse(targetUrl)
            val baseHost = baseUri.host?.lowercase().orEmpty()
            val targetHost = targetUri.host?.lowercase().orEmpty()
            val targetScheme = targetUri.scheme?.lowercase().orEmpty()
            val schemeOk = targetScheme == "https" || (BuildConfig.DEBUG && targetScheme == "http")
            schemeOk && baseHost.isNotEmpty() && targetHost == baseHost
        } catch (_: Exception) {
            false
        }
    }

    private fun handleWebViewDownload(
        url: String?,
        userAgent: String?,
        contentDisposition: String?,
        mimeType: String?
    ) {
        if (url.isNullOrBlank()) return
        val startUrl: String = url
        Toast.makeText(this, "Opening file...", Toast.LENGTH_SHORT).show()

        Thread {
            var activeConn: java.net.HttpURLConnection? = null
            try {
                var currentUrl: String = startUrl
                var redirects = 0

                while (redirects < 5) {
                    val trustedHop = isTrustedBaseOrigin(currentUrl)
                    val hopCookies = if (trustedHop) CookieManager.getInstance().getCookie(currentUrl) else null
                    val c = (java.net.URL(currentUrl).openConnection() as java.net.HttpURLConnection).apply {
                        instanceFollowRedirects = false
                        connectTimeout = 15000
                        readTimeout = 20000
                        if (!userAgent.isNullOrBlank()) setRequestProperty("User-Agent", userAgent)
                        if (trustedHop && !hopCookies.isNullOrBlank()) setRequestProperty("Cookie", hopCookies)
                    }
                    val code = c.responseCode
                    if (code in 300..399) {
                        val loc = c.getHeaderField("Location")
                        c.disconnect()
                        if (loc.isNullOrBlank()) break
                        currentUrl = java.net.URL(java.net.URL(currentUrl), loc).toString()
                        redirects++
                        continue
                    }
                    activeConn = c
                    break
                }

                val conn = activeConn ?: throw Exception("Failed to connect")
                if (conn.responseCode !in 200..299) {
                    runOnUiThread {
                        Toast.makeText(this@MainActivity, "Unable to download file (HTTP ${conn.responseCode}).", Toast.LENGTH_SHORT).show()
                    }
                    return@Thread
                }

                val serverDisp = conn.getHeaderField("Content-Disposition") ?: contentDisposition
                val serverMime = conn.contentType?.substringBefore(';')?.trim()?.takeIf { it.isNotEmpty() }
                    ?: mimeType?.takeIf { it.isNotBlank() }
                    ?: "application/pdf"

                var fileName = URLUtil.guessFileName(currentUrl, serverDisp, serverMime)
                    .replace(Regex("[^a-zA-Z0-9._-]"), "_")
                if (!fileName.contains('.')) {
                    fileName += if (serverMime.contains("pdf", true)) ".pdf" else ".bin"
                }
                val resolvedMime = if (fileName.endsWith(".pdf", true)) "application/pdf" else serverMime

                val outFile = java.io.File(cacheDir, fileName)
                val maxBytes = 25L * 1024L * 1024L
                var totalRead = 0L
                conn.inputStream.use { input ->
                    outFile.outputStream().use { output ->
                        val buf = ByteArray(8192)
                        while (true) {
                            val n = input.read(buf)
                            if (n <= 0) break
                            totalRead += n
                            if (totalRead > maxBytes) {
                                throw Exception("File exceeds 25 MB download limit")
                            }
                            output.write(buf, 0, n)
                        }
                    }
                }

                if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.Q) {
                    try {
                        val values = ContentValues().apply {
                            put(MediaStore.Downloads.DISPLAY_NAME, fileName)
                            put(MediaStore.Downloads.MIME_TYPE, resolvedMime)
                            put(MediaStore.Downloads.RELATIVE_PATH, Environment.DIRECTORY_DOWNLOADS)
                        }
                        val dlUri = contentResolver.insert(MediaStore.Downloads.EXTERNAL_CONTENT_URI, values)
                        if (dlUri != null) {
                            contentResolver.openOutputStream(dlUri)?.use { os ->
                                outFile.inputStream().use { it.copyTo(os) }
                            }
                        }
                    } catch (e: Exception) {
                        Log.w("MainActivity", "MediaStore download copy failed: ${e.message}")
                    }
                }

                val contentUri = androidx.core.content.FileProvider.getUriForFile(
                    this@MainActivity,
                    "${BuildConfig.APPLICATION_ID}.fileprovider",
                    outFile
                )

                runOnUiThread {
                    val viewIntent = Intent(Intent.ACTION_VIEW).apply {
                        setDataAndType(contentUri, resolvedMime)
                        addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION or Intent.FLAG_ACTIVITY_NEW_TASK)
                    }
                    try {
                        startActivity(Intent.createChooser(viewIntent, "Open $fileName"))
                    } catch (_: ActivityNotFoundException) {
                        val shareIntent = Intent(Intent.ACTION_SEND).apply {
                            type = resolvedMime
                            putExtra(Intent.EXTRA_STREAM, contentUri)
                            addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION)
                        }
                        try {
                            startActivity(Intent.createChooser(shareIntent, "Save or Share $fileName"))
                        } catch (_: Exception) {
                            Toast.makeText(this@MainActivity, "Downloaded $fileName to Downloads.", Toast.LENGTH_LONG).show()
                        }
                    }
                }
            } catch (e: Exception) {
                Log.e("MainActivity", "Download failed: ${e.message}")
                runOnUiThread {
                    Toast.makeText(this@MainActivity, "Download failed: ${e.message}", Toast.LENGTH_SHORT).show()
                }
            } finally {
                try { activeConn?.disconnect() } catch (_: Exception) {}
            }
        }.start()
    }

    private fun isNetworkAvailable(): Boolean {
        return try {
            val cm = getSystemService(Context.CONNECTIVITY_SERVICE) as? ConnectivityManager ?: return false
            if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.M) {
                val net = cm.activeNetwork ?: return false
                val caps = cm.getNetworkCapabilities(net) ?: return false
                caps.hasCapability(NetworkCapabilities.NET_CAPABILITY_INTERNET) &&
                    caps.hasCapability(NetworkCapabilities.NET_CAPABILITY_VALIDATED)
            } else {
                @Suppress("DEPRECATION")
                cm.activeNetworkInfo?.isConnected == true
            }
        } catch (_: Exception) {
            false
        }
    }

    private fun showFriendlyErrorPage(view: WebView?, failedUrl: String?, mode: String) {
        val targetView = view ?: webView ?: return
        if (!failedUrl.isNullOrBlank() && failedUrl.startsWith("http", ignoreCase = true)) {
            lastFailedUrl = failedUrl
        }
        showingErrorPage = true
        adMobEnabledState.value = false
        adMobUnitIdState.value = ""
        runOnUiThread {
            try {
                val template = assets.open("offline.html").bufferedReader().use { it.readText() }
                val html = template.replace("{{MODE}}", if (mode == "error") "error" else "offline")
                targetView.stopLoading()
                targetView.loadDataWithBaseURL(null, html, "text/html", "UTF-8", null)
            } catch (e: Exception) {
                Log.e("MainActivity", "Failed to load offline error view: ${e.message}")
            }
        }
    }
    private fun isResidentPortalUrl(url: String): Boolean {
        return try {
            val uri = Uri.parse(url)
            val baseHost = Uri.parse(BuildConfig.BASE_URL).host.orEmpty().lowercase()
            val host = uri.host.orEmpty().lowercase()
            val path = uri.path.orEmpty().lowercase()
            val sameHost = (baseHost.isNotEmpty() && (host == baseHost || host.endsWith(".$baseHost"))) ||
                (BuildConfig.DEBUG && (host == "localhost" || host == "127.0.0.1"))
            sameHost && path.contains("/resident/")
        } catch (_: Exception) {
            false
        }
    }
}

@Composable
fun SocietyPortalView(
    url: String,
    showAdMob: Boolean,
    adMobUnitId: String,
    showSplash: Boolean,
    onWebViewCreated: (WebView) -> Unit
) {
    Box(
        modifier = Modifier
            .fillMaxSize()
            .background(androidx.compose.ui.graphics.Color(0xFF0F172A))
            .statusBarsPadding()
            .navigationBarsPadding()
    ) {
        Column(modifier = Modifier.fillMaxSize()) {
            AndroidView(
                modifier = Modifier
                    .fillMaxWidth()
                    .weight(1f),
                factory = { context ->
                    WebView(context).apply {
                        layoutParams = android.view.ViewGroup.LayoutParams(
                            android.view.ViewGroup.LayoutParams.MATCH_PARENT,
                            android.view.ViewGroup.LayoutParams.MATCH_PARENT
                        )
                        onWebViewCreated(this)
                    }
                }
            )
            if (showAdMob && adMobUnitId.isNotBlank()) {
                AdMobAdaptiveBanner(adUnitId = adMobUnitId)
            }
        }
        if (showSplash) {
            Image(
                painter = painterResource(id = R.drawable.splash_screen_bg),
                contentDescription = "SecureGate Splash",
                contentScale = ContentScale.Crop,
                modifier = Modifier.fillMaxSize()
            )
        }
    }
}

@Composable
private fun AdMobAdaptiveBanner(adUnitId: String) {
    val context = LocalContext.current
    val configuration = LocalConfiguration.current
    val adWidthDp = configuration.screenWidthDp.coerceAtLeast(320)
    val adView = remember(adUnitId, adWidthDp) {
        AdView(context).apply {
            this.adUnitId = adUnitId
            setAdSize(AdSize.getCurrentOrientationAnchoredAdaptiveBannerAdSize(context, adWidthDp))
            loadAd(AdRequest.Builder().build())
        }
    }
    DisposableEffect(adView) {
        onDispose {
            try { adView.destroy() } catch (_: Exception) {}
        }
    }
    Box(
        modifier = Modifier
            .fillMaxWidth()
            .background(androidx.compose.ui.graphics.Color(0xFFFFFFFF)),
        contentAlignment = Alignment.Center
    ) {
        AndroidView(
            factory = { adView },
            modifier = Modifier.fillMaxWidth()
        )
    }
}
