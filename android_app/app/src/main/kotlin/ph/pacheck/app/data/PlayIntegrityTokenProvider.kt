package ph.pacheck.app.data

import android.content.Context
import com.google.android.play.core.integrity.IntegrityManagerFactory
import com.google.android.play.core.integrity.StandardIntegrityManager
import kotlinx.coroutines.suspendCancellableCoroutine
import ph.pacheck.app.BuildConfig
import java.security.MessageDigest
import kotlin.coroutines.resume

/**
 * Fetches a Google Play Integrity token before SMS OTP dispatch when configured with
 * a Play Console cloud project number. Fails open to empty string in local debug builds.
 */
class PlayIntegrityTokenProvider(private val context: Context) {

  suspend fun requestIntegrityTokenOrEmpty(): String {
    val cloudProjectNumber = BuildConfig.PLAY_INTEGRITY_CLOUD_PROJECT_NUMBER.toLongOrNull()
      ?: return ""

    return try {
      val standardManager = IntegrityManagerFactory.createStandard(context)
      val tokenProvider = suspendCancellableCoroutine<StandardIntegrityManager.StandardIntegrityTokenProvider?> { continuation ->
        val prepareRequest = StandardIntegrityManager.PrepareIntegrityTokenRequest.builder()
          .setCloudProjectNumber(cloudProjectNumber)
          .build()
        standardManager.prepareIntegrityToken(prepareRequest)
          .addOnSuccessListener { provider -> if (continuation.isActive) continuation.resume(provider) }
          .addOnFailureListener { if (continuation.isActive) continuation.resume(null) }
      } ?: return ""

      val requestHashBytes = MessageDigest.getInstance("SHA-256")
        .digest("pacheck_otp:${System.currentTimeMillis() / 60000}".toByteArray())
      val requestHashHex = requestHashBytes.joinToString("") { "%02x".format(it) }

      suspendCancellableCoroutine { continuation ->
        val tokenRequest = StandardIntegrityManager.StandardIntegrityTokenRequest.builder()
          .setRequestHash(requestHashHex)
          .build()
        tokenProvider.request(tokenRequest)
          .addOnSuccessListener { response -> if (continuation.isActive) continuation.resume(response.token()) }
          .addOnFailureListener { if (continuation.isActive) continuation.resume("") }
      }
    } catch (_: Exception) {
      ""
    }
  }
}
