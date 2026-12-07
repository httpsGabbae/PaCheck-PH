package ph.pacheck.app.data

import android.os.Build
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.sync.Mutex
import kotlinx.coroutines.sync.withLock
import kotlinx.coroutines.withContext
import kotlinx.serialization.json.Json
import kotlinx.serialization.json.JsonObject
import kotlinx.serialization.json.buildJsonObject
import kotlinx.serialization.json.jsonPrimitive
import kotlinx.serialization.json.put
import okhttp3.MediaType.Companion.toMediaType
import okhttp3.MultipartBody
import okhttp3.OkHttpClient
import okhttp3.Request
import okhttp3.RequestBody.Companion.asRequestBody
import okhttp3.RequestBody.Companion.toRequestBody
import ph.pacheck.app.BuildConfig
import java.io.File
import java.io.IOException
import java.util.concurrent.TimeUnit

class BackendApiException(
  val httpStatusCode: Int,
  override val message: String,
) : IOException(message)

class PaCheckBackendApiClient(
  private val sessionStorage: EncryptedMobileSessionStorage,
  private val baseUrl: String = BuildConfig.API_BASE_URL.trimEnd('/'),
) {
  private val jsonParser = Json {
    ignoreUnknownKeys = true
    isLenient = true
    coerceInputValues = true
  }

  private val jsonMediaType = "application/json; charset=utf-8".toMediaType()
  private val mp4MediaType = "video/mp4".toMediaType()
  private val tokenRefreshMutex = Mutex()

  @Volatile
  private var cachedAccessToken: String = ""

  @Volatile
  private var cachedRefreshToken: String = ""

  private val baseHttpClient: OkHttpClient = OkHttpClient.Builder()
    .connectTimeout(12, TimeUnit.SECONDS)
    .readTimeout(45, TimeUnit.SECONDS)
    .writeTimeout(45, TimeUnit.SECONDS)
    .build()

  fun setInMemoryTokens(tokens: MobileAuthTokenPair) {
    cachedAccessToken = tokens.accessToken
    cachedRefreshToken = tokens.refreshToken
  }

  fun clearInMemoryTokens() {
    cachedAccessToken = ""
    cachedRefreshToken = ""
  }

  fun currentDeviceLabel(): String = "${Build.MANUFACTURER} ${Build.MODEL}".trim().take(70)

  fun buildClipStreamUrl(reconRequestId: Int): String =
    "$baseUrl/api/stream_blurred_recon_video.php?recon_request_id=$reconRequestId"

  fun createAuthenticatedPlaybackHttpClient(): OkHttpClient {
    return baseHttpClient.newBuilder()
      .addInterceptor { chain ->
        val token = cachedAccessToken
        val requestBuilder = chain.request().newBuilder()
        if (token.isNotEmpty()) {
          requestBuilder.header("Authorization", "Bearer $token")
        }
        chain.proceed(requestBuilder.build())
      }
      .build()
  }

  suspend fun requestSmsOtp(
    mobileNumber: String,
    playIntegrityToken: String,
    smsRetrieverHash: String = "",
  ): SmsOtpRequestResponse {
    val body = buildJsonObject {
      put("mobile_number", mobileNumber)
      if (playIntegrityToken.isNotEmpty()) put("play_integrity_token", playIntegrityToken)
      if (smsRetrieverHash.isNotEmpty()) put("sms_retriever_hash", smsRetrieverHash)
    }
    return executeJsonPost("/api/request_sms_otp.php", body, requireAuth = false)
  }

  suspend fun verifySmsOtp(
    challengeId: Int,
    mobileNumber: String,
    otpCode: String,
    displayName: String,
  ): MobileAuthResponse {
    val body = buildJsonObject {
      put("challenge_id", challengeId)
      put("mobile_number", mobileNumber)
      put("otp_code", otpCode)
      if (displayName.isNotBlank()) put("display_name", displayName.trim())
      put("device_label", currentDeviceLabel())
    }
    val response: MobileAuthResponse = executeJsonPost("/api/verify_sms_otp.php", body, requireAuth = false)
    persistTokenPair(response.mobileTokens)
    return response
  }

  suspend fun signInOrRegisterWithPassword(
    isRegister: Boolean,
    mobileNumber: String,
    password: String,
    displayName: String = "",
  ): MobileAuthResponse {
    val body = buildJsonObject {
      put("action", if (isRegister) "register" else "login")
      put("mobile_number", mobileNumber)
      put("password", password)
      if (isRegister && displayName.isNotBlank()) put("display_name", displayName.trim())
      put("client_type", "android_mobile")
      put("device_label", currentDeviceLabel())
    }
    val response: MobileAuthResponse = executeJsonPost("/api/register_or_login_user_account.php", body, requireAuth = false)
    persistTokenPair(response.mobileTokens)
    return response
  }

  suspend fun signOutMobileSession() {
    try {
      val body = buildJsonObject { put("action", "logout") }
      executeJsonPost<GenericActionMessageResponse>("/api/register_or_login_user_account.php", body, requireAuth = true)
    } catch (_: Exception) {
      // Always finish clearing local encrypted session even if offline.
    } finally {
      clearInMemoryTokens()
      sessionStorage.clearAuthTokens()
    }
  }

  suspend fun fetchAccountAndActivity(): AccountActivityResponse {
    return executeJsonGet("/api/get_current_user_account_and_activity.php", requireAuth = true)
  }

  suspend fun fetchPointsOfInterestAndZones(): PointsOfInterestResponse {
    return executeJsonGet("/api/list_active_points_of_interest.php", requireAuth = true)
  }

  suspend fun validateCustomPinnedLocation(latitude: Double, longitude: Double): CustomPinValidationResponse {
    val body = buildJsonObject {
      put("latitude", latitude)
      put("longitude", longitude)
    }
    return executeJsonPost("/api/resolve_and_validate_custom_pin.php", body, requireAuth = true)
  }

  suspend fun requestCappedDirectionsRoute(
    originLat: Double,
    originLng: Double,
    destinationLat: Double,
    destinationLng: Double,
    travelMode: String,
  ): DirectionsRouteResponse {
    val body = buildJsonObject {
      put("origin_latitude", originLat)
      put("origin_longitude", originLng)
      put("destination_latitude", destinationLat)
      put("destination_longitude", destinationLng)
      put("travel_mode", travelMode)
    }
    return executeJsonPost("/api/get_capped_directions_route.php", body, requireAuth = true)
  }

  suspend fun createLiveCheckRequest(
    pointOfInterestId: Int?,
    customLatitude: Double?,
    customLongitude: Double?,
    reconTag: String,
    requesterNote: String,
  ): CreateCheckResponse {
    val body = buildJsonObject {
      if (pointOfInterestId != null && pointOfInterestId > 0) {
        put("point_of_interest_id", pointOfInterestId)
      } else if (customLatitude != null && customLongitude != null) {
        put("custom_latitude", customLatitude)
        put("custom_longitude", customLongitude)
      }
      put("recon_tag", reconTag)
      put("requester_note", requesterNote.trim())
    }
    return executeJsonPost("/api/create_recon_request.php", body, requireAuth = true)
  }

  suspend fun pollNearbyOpenRequests(
    isScoutOnDuty: Boolean,
    gpsFix: GpsLocationFix?,
  ): NearbyRadarPollResponse {
    val body = buildJsonObject {
      put("is_scout_on_duty", isScoutOnDuty)
      if (gpsFix != null) {
        put("scout_latitude", gpsFix.latitude)
        put("scout_longitude", gpsFix.longitude)
      }
    }
    return executeJsonPost("/api/poll_nearby_open_recon_requests.php", body, requireAuth = true)
  }

  suspend fun claimOpenReconRequest(
    reconRequestId: Int,
    gpsFix: GpsLocationFix,
  ): GenericActionMessageResponse {
    val body = buildJsonObject {
      put("recon_request_id", reconRequestId)
      put("scout_latitude", gpsFix.latitude)
      put("scout_longitude", gpsFix.longitude)
      put("gps_accuracy_meters", gpsFix.accuracyMeters)
    }
    return executeJsonPost("/api/claim_open_recon_request.php", body, requireAuth = true)
  }

  suspend fun startLiveRecordingSession(reconRequestId: Int): RecordingSessionResponse {
    val body = buildJsonObject {
      put("recon_request_id", reconRequestId)
    }
    return executeJsonPost("/api/start_live_recording_session.php", body, requireAuth = true)
  }

  suspend fun uploadPreBlurredSilentVideo(
    reconRequestId: Int,
    recordingSessionToken: String,
    gpsFix: GpsLocationFix,
    orientationDeltaDegrees: Int,
    scoutQuickVerdict: String,
    blurredMp4File: File,
  ): UploadVideoResponse = withContext(Dispatchers.IO) {
    val multipartBody = MultipartBody.Builder()
      .setType(MultipartBody.FORM)
      .addFormDataPart("recon_request_id", reconRequestId.toString())
      .addFormDataPart("recording_session_token", recordingSessionToken)
      .addFormDataPart("scout_latitude", gpsFix.latitude.toString())
      .addFormDataPart("scout_longitude", gpsFix.longitude.toString())
      .addFormDataPart("gps_accuracy_meters", gpsFix.accuracyMeters.toString())
      .addFormDataPart("device_orientation_delta_degrees", orientationDeltaDegrees.toString())
      .addFormDataPart("scout_quick_verdict", scoutQuickVerdict)
      .addFormDataPart(
        "live_video",
        "silent_check_${reconRequestId}.mp4",
        blurredMp4File.asRequestBody(mp4MediaType),
      )
      .build()

    val rawJson = executeWithSingleRefreshRetry(requireAuth = true) { activeToken ->
      val requestBuilder = Request.Builder()
        .url("$baseUrl/api/upload_and_blur_recon_video.php")
        .header("Accept", "application/json")
        .post(multipartBody)
      if (activeToken.isNotEmpty()) {
        requestBuilder.header("Authorization", "Bearer $activeToken")
      }
      requestBuilder.build()
    }
    jsonParser.decodeFromString(UploadVideoResponse.serializer(), rawJson)
  }

  suspend fun reportUnsafeOrGuardBlock(reconRequestId: Int, reason: String): GenericActionMessageResponse {
    val body = buildJsonObject {
      put("recon_request_id", reconRequestId)
      put("reason", reason)
    }
    return executeJsonPost("/api/report_unsafe_or_guard_block.php", body, requireAuth = true)
  }

  suspend fun approveOrDisputeClip(
    reconRequestId: Int,
    decision: String,
    disputeReason: String? = null,
  ): GenericActionMessageResponse {
    val body = buildJsonObject {
      put("recon_request_id", reconRequestId)
      put("decision", decision)
      if (!disputeReason.isNullOrBlank()) put("dispute_reason", disputeReason)
    }
    return executeJsonPost("/api/approve_or_dispute_recon_video.php", body, requireAuth = true)
  }

  suspend fun blockOrUnblockContributor(
    action: String,
    targetUserId: Int,
    reasonNote: String = "",
  ): BlockContributorResponse {
    val body = buildJsonObject {
      put("action", action)
      put("target_user_id", targetUserId)
      if (reasonNote.isNotBlank()) put("reason_note", reasonNote)
    }
    return executeJsonPost("/api/block_or_unblock_contributor.php", body, requireAuth = true)
  }

  suspend fun convertScoutPointsToCheckPasses(passCount: Int): GenericActionMessageResponse {
    val body = buildJsonObject { put("pass_count", passCount) }
    return executeJsonPost("/api/convert_scout_points_to_check_passes.php", body, requireAuth = true)
  }

  suspend fun redeemScoutPointsForReward(
    redemptionType: String,
    rewardLabel: String,
    recipientMobileNumber: String,
  ): GenericActionMessageResponse {
    val body = buildJsonObject {
      put("redemption_type", redemptionType)
      put("reward_label", rewardLabel)
      put("recipient_mobile_number", recipientMobileNumber)
    }
    return executeJsonPost("/api/redeem_scout_points_for_voucher.php", body, requireAuth = true)
  }

  suspend fun updateDisplayName(newDisplayName: String): GenericActionMessageResponse {
    val body = buildJsonObject {
      put("action", "update_display_name")
      put("display_name", newDisplayName.trim())
    }
    return executeJsonPost("/api/update_user_profile_and_password.php", body, requireAuth = true)
  }

  suspend fun changeAccountPassword(currentPassword: String, newPassword: String): GenericActionMessageResponse {
    val body = buildJsonObject {
      put("action", "change_password")
      put("current_password", currentPassword)
      put("new_password", newPassword)
    }
    return executeJsonPost("/api/update_user_profile_and_password.php", body, requireAuth = true)
  }

  suspend fun updateHeatPresencePreference(shareCoarseHeatPresence: Boolean): GenericActionMessageResponse {
    val body = buildJsonObject {
      put("action", "update_heat_presence_preference")
      put("share_coarse_heat_presence", shareCoarseHeatPresence)
    }
    return executeJsonPost("/api/update_user_profile_and_password.php", body, requireAuth = true)
  }

  suspend fun suggestPublicOutdoorSpot(
    locationName: String,
    districtLabel: String,
    exteriorVantageNote: String,
    latitude: Double,
    longitude: Double,
  ): GenericActionMessageResponse {
    val body = buildJsonObject {
      put("location_name", locationName.trim())
      put("district_label", districtLabel.trim())
      put("exterior_vantage_note", exteriorVantageNote.trim())
      put("latitude", latitude)
      put("longitude", longitude)
    }
    return executeJsonPost("/api/submit_community_outdoor_spot_suggestion.php", body, requireAuth = true)
  }

  private suspend fun persistTokenPair(tokens: MobileAuthTokenPair?) {
    if (tokens != null && tokens.accessToken.isNotEmpty() && tokens.refreshToken.isNotEmpty()) {
      setInMemoryTokens(tokens)
      sessionStorage.saveAuthTokens(tokens)
    }
  }

  private suspend inline fun <reified T> executeJsonGet(path: String, requireAuth: Boolean): T {
    val rawJson = executeWithSingleRefreshRetry(requireAuth) { activeToken ->
      val builder = Request.Builder()
        .url("$baseUrl$path")
        .header("Accept", "application/json")
        .get()
      if (requireAuth && activeToken.isNotEmpty()) {
        builder.header("Authorization", "Bearer $activeToken")
      }
      builder.build()
    }
    return jsonParser.decodeFromString(rawJson)
  }

  private suspend inline fun <reified T> executeJsonPost(
    path: String,
    payload: JsonObject,
    requireAuth: Boolean,
  ): T {
    val serializedPayload = payload.toString()
    val rawJson = executeWithSingleRefreshRetry(requireAuth) { activeToken ->
      val builder = Request.Builder()
        .url("$baseUrl$path")
        .header("Accept", "application/json")
        .post(serializedPayload.toRequestBody(jsonMediaType))
      if (requireAuth && activeToken.isNotEmpty()) {
        builder.header("Authorization", "Bearer $activeToken")
      }
      builder.build()
    }
    return jsonParser.decodeFromString(rawJson)
  }

  private suspend fun executeWithSingleRefreshRetry(
    requireAuth: Boolean,
    requestFactory: (activeAccessToken: String) -> Request,
  ): String = withContext(Dispatchers.IO) {
    val firstToken = if (requireAuth) cachedAccessToken else ""
    val firstAttempt = executeRawRequest(requestFactory(firstToken))
    if (firstAttempt.statusCode in 200..299) {
      return@withContext firstAttempt.bodyText
    }
    if (requireAuth && firstAttempt.statusCode == 401 && cachedRefreshToken.isNotEmpty()) {
      val refreshed = tryRotateRefreshToken(failedAccessToken = firstToken)
      if (refreshed) {
        val retryAttempt = executeRawRequest(requestFactory(cachedAccessToken))
        if (retryAttempt.statusCode in 200..299) {
          return@withContext retryAttempt.bodyText
        }
        throw BackendApiException(retryAttempt.statusCode, extractFriendlyErrorMessage(retryAttempt.bodyText, retryAttempt.statusCode))
      }
    }
    throw BackendApiException(firstAttempt.statusCode, extractFriendlyErrorMessage(firstAttempt.bodyText, firstAttempt.statusCode))
  }

  private suspend fun tryRotateRefreshToken(failedAccessToken: String): Boolean = tokenRefreshMutex.withLock {
    if (cachedAccessToken.isNotEmpty() && cachedAccessToken != failedAccessToken) {
      return true
    }
    val currentRefresh = cachedRefreshToken
    if (currentRefresh.isEmpty()) return false

    val refreshBody = buildJsonObject {
      put("refresh_token", currentRefresh)
      put("device_label", currentDeviceLabel())
    }.toString()

    val refreshRequest = Request.Builder()
      .url("$baseUrl/api/refresh_mobile_auth_token.php")
      .header("Accept", "application/json")
      .post(refreshBody.toRequestBody(jsonMediaType))
      .build()

    val result = executeRawRequest(refreshRequest)
    if (result.statusCode !in 200..299) {
      clearInMemoryTokens()
      sessionStorage.clearAuthTokens()
      return false
    }
    val parsed = jsonParser.decodeFromString(RefreshTokenResponse.serializer(), result.bodyText)
    val rotated = parsed.mobileTokens ?: return false
    persistTokenPair(rotated)
    return true
  }

  private data class RawHttpResult(val statusCode: Int, val bodyText: String)

  private fun executeRawRequest(request: Request): RawHttpResult {
    try {
      baseHttpClient.newCall(request).execute().use { response ->
        val bodyText = response.body?.string().orEmpty()
        return RawHttpResult(response.code, bodyText)
      }
    } catch (networkError: IOException) {
      android.util.Log.w("PaCheckApi", "Request failed to ${request.url}: ${networkError.message}")
      throw BackendApiException(0, "Cannot reach PaCheck PH right now. Check your connection and try again.")
    }
  }

  private fun extractFriendlyErrorMessage(rawBody: String, statusCode: Int): String {
    val parsedMessage = try {
      jsonParser.parseToJsonElement(rawBody).let { element ->
        (element as? JsonObject)?.get("error")?.jsonPrimitive?.content
      }
    } catch (_: Exception) {
      null
    }
    val cleanServerMessage = parsedMessage?.trim().orEmpty()
    if (cleanServerMessage.isNotEmpty()) {
      // Keep UI plain-language by stripping any statute labels if returned by older API strings.
      return cleanServerMessage
        .replace(Regex("""\s*\(RA\s*\d+[^)]*\)""", RegexOption.IGNORE_CASE), "")
        .replace(Regex("""\bRA\s*\d+\b""", RegexOption.IGNORE_CASE), "")
        .trim()
    }
    return when (statusCode) {
      401 -> "Please sign in again."
      403 -> "That action is not available here."
      404 -> "That item is no longer available."
      429 -> "Too many requests. Please wait a moment."
      else -> "Something went wrong (error $statusCode). Please try again."
    }
  }
}
