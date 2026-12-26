plugins {
  alias(libs.plugins.android.application)
  alias(libs.plugins.compose.compiler)
  alias(libs.plugins.kotlin.serialization)
  alias(libs.plugins.google.services)
}

android {
  namespace = "com.nexaquare.societyhub"
  compileSdk = 36
  defaultConfig {
    applicationId = "com.nexaquare.societyhub"
    minSdk = 24
    targetSdk = 36
    versionCode = 20
    versionName = "2.0.0"
  }

  signingConfigs {
    create("release") {
      val ksFile = System.getenv("ANDROID_KEYSTORE_FILE")
      val ksPass = System.getenv("ANDROID_KEYSTORE_PASSWORD")
      val kAlias = System.getenv("ANDROID_KEY_ALIAS")
      val kPass = System.getenv("ANDROID_KEY_PASSWORD")
      if (!ksFile.isNullOrBlank() && !ksPass.isNullOrBlank() && !kAlias.isNullOrBlank() && !kPass.isNullOrBlank()) {
        storeFile = file(ksFile)
        storePassword = ksPass
        keyAlias = kAlias
        keyPassword = kPass
      }
    }
  }

  buildTypes {
    release {
      val relSigning = signingConfigs.findByName("release")
      if (relSigning?.storeFile != null) {
        signingConfig = relSigning
      }
      isMinifyEnabled = false
      proguardFiles(getDefaultProguardFile("proguard-android-optimize.txt"), "proguard-rules.pro")
    }
  }

  flavorDimensions += "env"
  productFlavors {
    create("securegate") {
      dimension = "env"
      applicationId = "com.nexaquare.societyhub"
      buildConfigField("String", "BASE_URL", "\"https://society.nexaquare.com\"")
      resValue("string", "app_name", "SecureGate")
    }
    create("societyhub") {
      dimension = "env"
      applicationId = "com.nexaquare.societyhub"
      applicationIdSuffix = ".infy"
      buildConfigField("String", "BASE_URL", "\"https://society.infy.click\"")
      resValue("string", "app_name", "SocietyHub")
    }
  }
  compileOptions {
    sourceCompatibility = JavaVersion.VERSION_17
    targetCompatibility = JavaVersion.VERSION_17
  }
  buildFeatures {
    compose = true
    aidl = false
    buildConfig = true
    resValues = true
    shaders = false
  }

  packaging {
    resources {
      excludes += "/META-INF/{AL2.0,LGPL2.1}"
    }
  }
}

kotlin {
  jvmToolchain(17)
}

dependencies {
  val composeBom = platform(libs.androidx.compose.bom)
  implementation(composeBom)
  androidTestImplementation(composeBom)

  // Core Android dependencies
  implementation(libs.androidx.core.ktx)
  implementation(libs.androidx.lifecycle.runtime.ktx)
  implementation(libs.androidx.activity.compose)
  implementation(libs.androidx.webkit)
  implementation(libs.okhttp)
  implementation(libs.coil.compose)
  implementation(libs.firebase.messaging)
  implementation("androidx.fragment:fragment-ktx:1.8.6")
  implementation("com.razorpay:checkout:1.6.41")
  implementation("com.google.android.gms:play-services-ads:23.6.0")

  // Arch Components
  implementation(libs.androidx.lifecycle.runtime.compose)
  implementation(libs.androidx.lifecycle.viewmodel.compose)

  // Compose
  implementation(libs.androidx.compose.ui)
  implementation(libs.androidx.compose.ui.tooling.preview)
  implementation(libs.androidx.compose.material3)
  // Tooling
  debugImplementation(libs.androidx.compose.ui.tooling)
  // Instrumented tests
  androidTestImplementation(libs.androidx.compose.ui.test.junit4)
  debugImplementation(libs.androidx.compose.ui.test.manifest)

  // Local tests: jUnit, coroutines, Android runner
  testImplementation(libs.junit)
  testImplementation(libs.kotlinx.coroutines.test)

  // Instrumented tests: jUnit rules and runners
  androidTestImplementation(libs.androidx.test.core)
  androidTestImplementation(libs.androidx.test.ext.junit)
  androidTestImplementation(libs.androidx.test.runner)
  androidTestImplementation(libs.androidx.test.espresso.core)
}
