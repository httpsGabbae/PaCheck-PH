plugins {
  alias(libs.plugins.android.application)
  alias(libs.plugins.compose.compiler)
  alias(libs.plugins.kotlin.serialization)
}

val debugApiBaseUrl: String =
  (project.findProperty("PCPH_DEBUG_API_BASE_URL") as? String)?.trim()?.takeIf { it.isNotEmpty() }
    ?: "http://10.0.2.2:8080"

val releaseApiBaseUrl: String =
  (project.findProperty("PCPH_RELEASE_API_BASE_URL") as? String)?.trim()?.takeIf { it.isNotEmpty() }
    ?: "https://pacheck.ph"

val playIntegrityCloudProjectNumber: String =
  (project.findProperty("PCPH_PLAY_INTEGRITY_CLOUD_PROJECT_NUMBER") as? String)?.trim()
    ?: ""

android {
  namespace = "ph.pacheck.app"
  compileSdk = 36

  defaultConfig {
    applicationId = "ph.pacheck.app"
    minSdk = 26
    targetSdk = 36
    versionCode = 1
    versionName = "1.0.0"

    buildConfigField("String", "PLAY_INTEGRITY_CLOUD_PROJECT_NUMBER", "\"$playIntegrityCloudProjectNumber\"")
    testInstrumentationRunner = "androidx.test.runner.AndroidJUnitRunner"
  }

  buildTypes {
    debug {
      buildConfigField("String", "API_BASE_URL", "\"$debugApiBaseUrl\"")
      buildConfigField("Boolean", "IS_LOCAL_DEBUG_BUILD", "true")
    }
    release {
      isMinifyEnabled = true
      isShrinkResources = true
      buildConfigField("String", "API_BASE_URL", "\"$releaseApiBaseUrl\"")
      buildConfigField("Boolean", "IS_LOCAL_DEBUG_BUILD", "false")
      proguardFiles(getDefaultProguardFile("proguard-android-optimize.txt"), "proguard-rules.pro")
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
    shaders = false
  }

  packaging {
    jniLibs {
      useLegacyPackaging = false
    }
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

  implementation(libs.androidx.core.ktx)
  implementation(libs.androidx.lifecycle.runtime.ktx)
  implementation(libs.androidx.activity.compose)
  implementation(libs.androidx.lifecycle.runtime.compose)
  implementation(libs.androidx.lifecycle.viewmodel.compose)

  implementation(libs.androidx.compose.ui)
  implementation(libs.androidx.compose.ui.tooling.preview)
  implementation(libs.androidx.compose.material3)
  implementation(libs.androidx.compose.material.icons.extended)
  debugImplementation(libs.androidx.compose.ui.tooling)

  // MapLibre Native Android (16 KB aligned, zero secret Maven token, zero MAU billing cap)
  implementation(libs.maplibre.android.sdk)

  // CameraX + ML Kit Face Detection (16 KB aligned on 64-bit ABIs) + Media3 Transformer & ExoPlayer
  implementation(libs.androidx.camera.core)
  implementation(libs.androidx.camera.camera2)
  implementation(libs.androidx.camera.lifecycle)
  implementation(libs.androidx.camera.video)
  implementation(libs.androidx.camera.view)
  implementation(libs.androidx.camera.mlkit.vision)
  implementation(libs.mlkit.face.detection)

  implementation(libs.androidx.media3.exoplayer)
  implementation(libs.androidx.media3.datasource.okhttp)
  implementation(libs.androidx.media3.transformer)
  implementation(libs.androidx.media3.effect)
  implementation(libs.androidx.media3.ui)

  // Encrypted local storage (Jetpack DataStore + Google Tink AEAD backed by Android Keystore)
  implementation(libs.androidx.datastore.preferences)
  implementation(libs.tink.android)

  // Networking & JSON serialization
  implementation(libs.okhttp)
  implementation(libs.kotlinx.serialization.json)

  // Play Services (SMS Retriever without READ_SMS, foreground FusedLocation, Play Integrity)
  implementation(libs.play.services.auth.api.phone)
  implementation(libs.play.services.location)
  implementation(libs.play.integrity)

  testImplementation(libs.junit)
  testImplementation(libs.kotlinx.coroutines.test)

  androidTestImplementation(libs.androidx.compose.ui.test.junit4)
  debugImplementation(libs.androidx.compose.ui.test.manifest)
  androidTestImplementation(libs.androidx.test.core)
  androidTestImplementation(libs.androidx.test.ext.junit)
  androidTestImplementation(libs.androidx.test.runner)
  androidTestImplementation(libs.androidx.test.espresso.core)
}
