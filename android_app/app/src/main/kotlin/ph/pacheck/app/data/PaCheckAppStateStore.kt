package ph.pacheck.app.data

import android.annotation.SuppressLint
import android.app.Application
import android.location.Location
import androidx.lifecycle.AndroidViewModel
import androidx.lifecycle.viewModelScope
import com.google.android.gms.location.LocationServices
import com.google.android.gms.location.Priority
import com.google.android.gms.tasks.CancellationTokenSource
import kotlinx.coroutines.Job
import kotlinx.coroutines.delay
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.flow.update
import kotlinx.coroutines.isActive
import kotlinx.coroutines.launch
import kotlinx.coroutines.suspendCancellableCoroutine
import java.io.File
import kotlin.coroutines.resume

enum class MainNavTab {
  CHECK,
  EARN,
  REWARDS,
  ACCOUNT,
}

data class CameraRecordingTarget(
  val assignment: ScoutAssignmentRecord,
  val recordingSessionToken: String,
)

data class PaCheckUiState(
  val isBootstrapping: Boolean = true,
  val isAuthenticated: Boolean = false,
  val isBusy: Boolean = false,
  val statusBannerMessage: String? = null,
  val errorBannerMessage: String? = null,

  val activeTab: MainNavTab = MainNavTab.CHECK,
  val isDarkTheme: Boolean = false,
  val isTaglishLanguage: Boolean = false,
  val isSatelliteMap: Boolean = false,
  val hasAcceptedLocationDisclosure: Boolean = false,
  val hasAcceptedCommunityGuidelines: Boolean = false,

  val activeOtpChallenge: SmsOtpRequestResponse? = null,
  val otpResendCooldownSeconds: Int = 0,

  val currentUser: UserAccountSnapshot? = null,
  val safetyStatus: SafetyStatusSnapshot = SafetyStatusSnapshot(),
  val pointsOfInterest: List<ApprovedPointOfInterest> = emptyList(),
  val restrictedZones: List<RestrictedZoneBox> = emptyList(),
  val activeScoutHeatZones: List<ActiveScoutHeatZoneCell> = emptyList(),
  val requesterRequests: List<RequesterCheckRecord> = emptyList(),
  val scoutAssignments: List<ScoutAssignmentRecord> = emptyList(),
  val availableEgcCatalog: List<AvailableVoucherCatalogItem> = emptyList(),
  val rewardRedemptions: List<RewardRedemptionRecord> = emptyList(),
  val accountLedgerEntries: List<AccountLedgerEntry> = emptyList(),
  val blockedContributors: List<BlockedContributorRecord> = emptyList(),

  val selectedSpot: SelectedSpotSummary? = null,
  val mapSearchQuery: String = "",
  val cameraFlyToTarget: Pair<Double, Double>? = null,
  val activeDirectionsRoute: DirectionsRouteResponse? = null,

  val isScoutOnDuty: Boolean = false,
  val latestGpsSnapshot: GpsLocationFix? = null,
  val nearbyOpenRequests: List<NearbyOpenReconRequest> = emptyList(),

  val activeCameraTarget: CameraRecordingTarget? = null,
  val activeClipReviewRequest: RequesterCheckRecord? = null,
)

class PaCheckAppStateStore(application: Application) : AndroidViewModel(application) {

  private val sessionStorage = EncryptedMobileSessionStorage(application)
  val apiClient = PaCheckBackendApiClient(sessionStorage)
  private val playIntegrityProvider = PlayIntegrityTokenProvider(application)
  private val radarNotifier = ScoutForegroundRadarNotifier(application)
  private val fusedLocationClient = LocationServices.getFusedLocationProviderClient(application)

  private val mutableUiState = MutableStateFlow(PaCheckUiState())
  val uiState: StateFlow<PaCheckUiState> = mutableUiState.asStateFlow()

  private var foregroundRadarPollingJob: Job? = null
  private var otpCooldownTimerJob: Job? = null

  init {
    bootstrapSavedMobileSession()
  }

  private fun bootstrapSavedMobileSession() {
    viewModelScope.launch {
      val storedPrefs = sessionStorage.loadPreferences()
      val storedTokens = sessionStorage.loadAuthTokens()
      mutableUiState.update {
        it.copy(
          isDarkTheme = storedPrefs.isDarkTheme,
          isTaglishLanguage = storedPrefs.isTaglishLanguage,
          isSatelliteMap = storedPrefs.isSatelliteMap,
          hasAcceptedLocationDisclosure = storedPrefs.hasAcceptedLocationDisclosure,
          hasAcceptedCommunityGuidelines = storedPrefs.hasAcceptedCommunityGuidelines,
        )
      }
      if (storedTokens != null) {
        apiClient.setInMemoryTokens(storedTokens)
        refreshWorkspaceData(isInitialBootstrap = true)
      } else {
        mutableUiState.update { it.copy(isBootstrapping = false, isAuthenticated = false) }
      }
    }
  }

  fun selectMainTab(tab: MainNavTab) {
    mutableUiState.update { it.copy(activeTab = tab, errorBannerMessage = null) }
  }

  fun updateSearchQuery(query: String) {
    mutableUiState.update { it.copy(mapSearchQuery = query) }
  }

  fun flyToDistrictCoordinate(latitude: Double, longitude: Double) {
    mutableUiState.update { it.copy(cameraFlyToTarget = latitude to longitude) }
  }

  fun toggleDarkTheme(enabled: Boolean) {
    mutableUiState.update { it.copy(isDarkTheme = enabled) }
    persistPreferences()
  }

  fun toggleTaglishLanguage(enabled: Boolean) {
    mutableUiState.update { it.copy(isTaglishLanguage = enabled) }
    persistPreferences()
  }

  fun toggleSatelliteMap(enabled: Boolean) {
    mutableUiState.update { it.copy(isSatelliteMap = enabled) }
    persistPreferences()
  }

  fun acceptForegroundLocationDisclosure() {
    mutableUiState.update { it.copy(hasAcceptedLocationDisclosure = true) }
    persistPreferences()
  }

  private fun persistPreferences() {
    val state = mutableUiState.value
    viewModelScope.launch {
      sessionStorage.savePreferences(
        StoredAppPreferences(
          isDarkTheme = state.isDarkTheme,
          isTaglishLanguage = state.isTaglishLanguage,
          isSatelliteMap = state.isSatelliteMap,
          hasAcceptedLocationDisclosure = state.hasAcceptedLocationDisclosure,
          hasAcceptedCommunityGuidelines = state.hasAcceptedCommunityGuidelines,
        ),
      )
    }
  }

  fun requestSmsOtpCode(rawMobileInput: String) {
    val normalizedMobile = PaCheckDomainHelpers.normalizePhilippineMobileNumber(rawMobileInput)
    if (!PaCheckDomainHelpers.isValidPhilippineMobileNumber(normalizedMobile)) {
      mutableUiState.update { it.copy(errorBannerMessage = "Enter a valid 11-digit mobile number starting with 09.") }
      return
    }
    viewModelScope.launch {
      mutableUiState.update { it.copy(isBusy = true, errorBannerMessage = null, statusBannerMessage = null) }
      try {
        val integrityToken = playIntegrityProvider.requestIntegrityTokenOrEmpty()
        val challenge = apiClient.requestSmsOtp(normalizedMobile, integrityToken)
        mutableUiState.update {
          it.copy(
            isBusy = false,
            activeOtpChallenge = challenge,
            otpResendCooldownSeconds = challenge.resendCooldownSeconds,
            statusBannerMessage = if (challenge.devPreviewOtpCode != null) {
              "Code ready (local preview): ${challenge.devPreviewOtpCode}"
            } else {
              "6-digit code sent to $normalizedMobile"
            },
          )
        }
        startOtpCooldownCountdown(challenge.resendCooldownSeconds)
      } catch (error: Exception) {
        mutableUiState.update { it.copy(isBusy = false, errorBannerMessage = error.message) }
      }
    }
  }

  private fun startOtpCooldownCountdown(seconds: Int) {
    otpCooldownTimerJob?.cancel()
    otpCooldownTimerJob = viewModelScope.launch {
      var remaining = seconds
      while (remaining > 0 && isActive) {
        delay(1000)
        remaining--
        mutableUiState.update { it.copy(otpResendCooldownSeconds = remaining) }
      }
    }
  }

  fun resetOtpChallenge() {
    otpCooldownTimerJob?.cancel()
    mutableUiState.update { it.copy(activeOtpChallenge = null, otpResendCooldownSeconds = 0, errorBannerMessage = null) }
  }

  fun verifySmsOtpCode(otpCode: String, displayName: String) {
    val challenge = mutableUiState.value.activeOtpChallenge ?: return
    val cleanCode = otpCode.filter { it.isDigit() }
    if (cleanCode.length != 6) {
      mutableUiState.update { it.copy(errorBannerMessage = "Enter the 6-digit verification code.") }
      return
    }
    if (!challenge.accountExists && displayName.trim().length < 2) {
      mutableUiState.update { it.copy(errorBannerMessage = "Enter your display name (at least 2 characters).") }
      return
    }
    viewModelScope.launch {
      mutableUiState.update { it.copy(isBusy = true, errorBannerMessage = null) }
      try {
        apiClient.verifySmsOtp(challenge.challengeId, challenge.mobileNumber, cleanCode, displayName)
        mutableUiState.update {
          it.copy(
            isBusy = false,
            isAuthenticated = true,
            activeOtpChallenge = null,
            hasAcceptedCommunityGuidelines = true,
            statusBannerMessage = "Signed in!",
          )
        }
        persistPreferences()
        refreshWorkspaceData(isInitialBootstrap = false)
      } catch (error: Exception) {
        mutableUiState.update { it.copy(isBusy = false, errorBannerMessage = error.message) }
      }
    }
  }

  fun signInOrRegisterWithPassword(
    isRegister: Boolean,
    rawMobileInput: String,
    password: String,
    displayName: String,
  ) {
    val trimmedIdentifier = rawMobileInput.trim()
    val isFixedAdmin = !isRegister && trimmedIdentifier.equals("admin", ignoreCase = true)
    val loginMobile = if (isFixedAdmin) "admin" else PaCheckDomainHelpers.normalizePhilippineMobileNumber(trimmedIdentifier)
    if (!isFixedAdmin && !PaCheckDomainHelpers.isValidPhilippineMobileNumber(loginMobile)) {
      mutableUiState.update { it.copy(errorBannerMessage = "Enter a valid 11-digit mobile number starting with 09.") }
      return
    }
    if (password.length < 6) {
      mutableUiState.update { it.copy(errorBannerMessage = "Password must be at least 6 characters.") }
      return
    }
    if (isRegister && displayName.trim().length < 2) {
      mutableUiState.update { it.copy(errorBannerMessage = "Enter a display name (at least 2 characters).") }
      return
    }

    viewModelScope.launch {
      mutableUiState.update { it.copy(isBusy = true, errorBannerMessage = null, statusBannerMessage = null) }
      try {
        apiClient.signInOrRegisterWithPassword(isRegister, loginMobile, password, displayName)
        mutableUiState.update {
          it.copy(
            isBusy = false,
            isAuthenticated = true,
            hasAcceptedCommunityGuidelines = true,
            statusBannerMessage = if (isRegister) "Account created! 3 Check Passes added." else "Welcome back!",
          )
        }
        persistPreferences()
        refreshWorkspaceData(isInitialBootstrap = false)
      } catch (error: Exception) {
        mutableUiState.update { it.copy(isBusy = false, errorBannerMessage = error.message) }
      }
    }
  }

  fun refreshWorkspaceData(isInitialBootstrap: Boolean = false) {
    viewModelScope.launch {
      try {
        val account = apiClient.fetchAccountAndActivity()
        if (!account.authenticated || account.user == null) {
          stopScoutDutyLoop()
          apiClient.clearInMemoryTokens()
          sessionStorage.clearAuthTokens()
          mutableUiState.update {
            it.copy(isBootstrapping = false, isAuthenticated = false, currentUser = null)
          }
          return@launch
        }
        val mapData = apiClient.fetchPointsOfInterestAndZones()
        val blockedIds = account.blockedContributors.map { it.blockedUserId }.toSet()
        val filteredRequesterClips = account.requesterRequests.filter { clip ->
          clip.claimedByScoutId == null || clip.claimedByScoutId !in blockedIds
        }

        mutableUiState.update {
          it.copy(
            isBootstrapping = false,
            isAuthenticated = true,
            currentUser = account.user,
            safetyStatus = account.safetyStatus,
            availableEgcCatalog = account.availableEgcCatalog,
            requesterRequests = filteredRequesterClips,
            scoutAssignments = account.scoutAssignments,
            rewardRedemptions = account.rewardRedemptions,
            accountLedgerEntries = account.accountLedgerEntries,
            blockedContributors = account.blockedContributors,
            pointsOfInterest = mapData.pointsOfInterest,
            restrictedZones = mapData.restrictedZones,
            activeScoutHeatZones = mapData.activeScoutHeatZones,
          )
        }
      } catch (error: Exception) {
        mutableUiState.update {
          it.copy(
            isBootstrapping = false,
            errorBannerMessage = if (isInitialBootstrap) null else error.message,
          )
        }
      }
    }
  }

  fun selectApprovedSpot(spot: ApprovedPointOfInterest) {
    mutableUiState.update {
      it.copy(
        selectedSpot = SelectedSpotSummary(
          pointOfInterestId = spot.pointOfInterestId,
          locationName = spot.locationName,
          districtLabel = spot.districtLabel,
          exteriorVantageNote = spot.exteriorVantageNote,
          latitude = spot.latitude,
          longitude = spot.longitude,
          nearbyScoutCount = spot.nearbyScoutCount,
          openRequestCount = spot.openRequestCount,
          latestSighting = spot.latestSighting,
          isCustomPin = false,
        ),
        cameraFlyToTarget = spot.latitude to spot.longitude,
        activeDirectionsRoute = null,
        errorBannerMessage = null,
      )
    }
  }

  fun clearSelectedSpot() {
    mutableUiState.update { it.copy(selectedSpot = null, activeDirectionsRoute = null) }
  }

  fun validateMapTapPin(latitude: Double, longitude: Double) {
    viewModelScope.launch {
      mutableUiState.update { it.copy(isBusy = true, errorBannerMessage = null, statusBannerMessage = null) }
      try {
        val validation = apiClient.validateCustomPinnedLocation(latitude, longitude)
        if (validation.allowed) {
          mutableUiState.update {
            it.copy(
              isBusy = false,
              selectedSpot = SelectedSpotSummary(
                pointOfInterestId = null,
                locationName = validation.locationName.ifBlank { "Public Street Spot" },
                districtLabel = validation.districtLabel.ifBlank { "Philippines" },
                exteriorVantageNote = validation.exteriorVantageNote,
                latitude = validation.latitude,
                longitude = validation.longitude,
                isCustomPin = true,
              ),
              activeDirectionsRoute = null,
              statusBannerMessage = "Public spot ready: ${validation.locationName}",
            )
          }
        } else {
          val refreshedZones = runCatching { apiClient.fetchPointsOfInterestAndZones().restrictedZones }.getOrNull()
          mutableUiState.update {
            it.copy(
              isBusy = false,
              restrictedZones = refreshedZones ?: it.restrictedZones,
              errorBannerMessage = validation.error ?: "That area cannot be pinned. Choose a public street instead.",
            )
          }
        }
      } catch (error: Exception) {
        mutableUiState.update { it.copy(isBusy = false, errorBannerMessage = error.message) }
      }
    }
  }

  fun loadDirectionsToSelectedSpot(travelMode: String) {
    val selectedSpot = mutableUiState.value.selectedSpot ?: return
    viewModelScope.launch {
      mutableUiState.update { it.copy(isBusy = true, errorBannerMessage = null) }
      val originGps = mutableUiState.value.latestGpsSnapshot ?: fetchSingleForegroundGpsFix()
      if (originGps == null) {
        mutableUiState.update {
          it.copy(isBusy = false, errorBannerMessage = "Enable location permission to preview turn-by-turn routes.")
        }
        return@launch
      }
      try {
        val route = apiClient.requestCappedDirectionsRoute(
          originLat = originGps.latitude,
          originLng = originGps.longitude,
          destinationLat = selectedSpot.latitude,
          destinationLng = selectedSpot.longitude,
          travelMode = travelMode,
        )
        mutableUiState.update { it.copy(isBusy = false, activeDirectionsRoute = route, latestGpsSnapshot = originGps) }
      } catch (error: Exception) {
        mutableUiState.update { it.copy(isBusy = false, errorBannerMessage = error.message) }
      }
    }
  }

  fun submitLiveCheckRequest(reconTag: String, requesterNote: String) {
    val noteError = PaCheckDomainHelpers.validatePublicCheckNote(requesterNote)
    if (noteError != null) {
      mutableUiState.update { it.copy(errorBannerMessage = noteError) }
      return
    }
    val selectedSpot = mutableUiState.value.selectedSpot
    if (selectedSpot == null) {
      mutableUiState.update { it.copy(errorBannerMessage = "Tap any public street or spot on the map first.") }
      return
    }

    viewModelScope.launch {
      mutableUiState.update { it.copy(isBusy = true, errorBannerMessage = null, statusBannerMessage = null) }
      try {
        apiClient.createLiveCheckRequest(
          pointOfInterestId = selectedSpot.pointOfInterestId,
          customLatitude = if (selectedSpot.isCustomPin) selectedSpot.latitude else null,
          customLongitude = if (selectedSpot.isCustomPin) selectedSpot.longitude else null,
          reconTag = reconTag,
          requesterNote = requesterNote,
        )
        mutableUiState.update {
          it.copy(
            isBusy = false,
            statusBannerMessage = "Live check sent! Nearby Scouts are being alerted.",
          )
        }
        refreshWorkspaceData()
      } catch (error: Exception) {
        mutableUiState.update { it.copy(isBusy = false, errorBannerMessage = error.message) }
      }
    }
  }

  fun setScoutOnDuty(turnOn: Boolean) {
    if (!turnOn) {
      stopScoutDutyLoop()
      viewModelScope.launch {
        runCatching { apiClient.pollNearbyOpenRequests(isScoutOnDuty = false, gpsFix = null) }
        mutableUiState.update {
          it.copy(isScoutOnDuty = false, nearbyOpenRequests = emptyList(), statusBannerMessage = "Scout Radar paused.")
        }
      }
      return
    }

    mutableUiState.update { it.copy(isScoutOnDuty = true, errorBannerMessage = null) }
    radarNotifier.resetAlertedRequests()
    foregroundRadarPollingJob?.cancel()
    foregroundRadarPollingJob = viewModelScope.launch {
      while (isActive && mutableUiState.value.isScoutOnDuty) {
        val gpsFix = fetchSingleForegroundGpsFix()
        if (gpsFix != null) {
          mutableUiState.update { it.copy(latestGpsSnapshot = gpsFix) }
          try {
            val pollResult = apiClient.pollNearbyOpenRequests(isScoutOnDuty = true, gpsFix = gpsFix)
            radarNotifier.notifyNewNearbyChecks(pollResult.nearbyOpenRequests)
            mutableUiState.update {
              it.copy(nearbyOpenRequests = pollResult.nearbyOpenRequests, errorBannerMessage = null)
            }
          } catch (error: Exception) {
            mutableUiState.update { it.copy(errorBannerMessage = error.message) }
          }
        } else {
          mutableUiState.update {
            it.copy(errorBannerMessage = "Waiting for GPS fix. Make sure location is turned on.")
          }
        }
        delay(10_000)
      }
    }
  }

  fun stopScoutDutyLoop() {
    foregroundRadarPollingJob?.cancel()
    foregroundRadarPollingJob = null
  }

  fun claimNearbyCheck(request: NearbyOpenReconRequest) {
    viewModelScope.launch {
      mutableUiState.update { it.copy(isBusy = true, errorBannerMessage = null) }
      val gpsFix = fetchSingleForegroundGpsFix() ?: mutableUiState.value.latestGpsSnapshot
      if (gpsFix == null) {
        mutableUiState.update { it.copy(isBusy = false, errorBannerMessage = "Fresh GPS location is needed to claim a check.") }
        return@launch
      }
      try {
        apiClient.claimOpenReconRequest(request.reconRequestId, gpsFix)
        mutableUiState.update {
          it.copy(isBusy = false, statusBannerMessage = "Check claimed! You have 5 minutes to record a 3-second silent clip.")
        }
        refreshWorkspaceData()
      } catch (error: Exception) {
        mutableUiState.update { it.copy(isBusy = false, errorBannerMessage = error.message) }
      }
    }
  }

  fun openCameraStudioForAssignment(assignment: ScoutAssignmentRecord) {
    viewModelScope.launch {
      mutableUiState.update { it.copy(isBusy = true, errorBannerMessage = null) }
      try {
        val session = apiClient.startLiveRecordingSession(assignment.reconRequestId)
        mutableUiState.update {
          it.copy(
            isBusy = false,
            activeCameraTarget = CameraRecordingTarget(assignment, session.recordingSessionToken),
          )
        }
      } catch (error: Exception) {
        mutableUiState.update { it.copy(isBusy = false, errorBannerMessage = error.message) }
      }
    }
  }

  fun closeCameraStudio() {
    mutableUiState.update { it.copy(activeCameraTarget = null) }
  }

  fun uploadBakedBlurredClip(
    target: CameraRecordingTarget,
    orientationDeltaDegrees: Int,
    scoutQuickVerdict: String,
    blurredMp4File: File,
  ) {
    viewModelScope.launch {
      mutableUiState.update { it.copy(isBusy = true, errorBannerMessage = null) }
      val gpsFix = fetchSingleForegroundGpsFix() ?: mutableUiState.value.latestGpsSnapshot
      if (gpsFix == null) {
        blurredMp4File.delete()
        mutableUiState.update { it.copy(isBusy = false, errorBannerMessage = "Fresh GPS fix is required during upload.") }
        return@launch
      }
      try {
        apiClient.uploadPreBlurredSilentVideo(
          reconRequestId = target.assignment.reconRequestId,
          recordingSessionToken = target.recordingSessionToken,
          gpsFix = gpsFix,
          orientationDeltaDegrees = orientationDeltaDegrees,
          scoutQuickVerdict = scoutQuickVerdict,
          blurredMp4File = blurredMp4File,
        )
        mutableUiState.update {
          it.copy(
            isBusy = false,
            activeCameraTarget = null,
            statusBannerMessage = "Clip uploaded! Points arrive once approved.",
          )
        }
        refreshWorkspaceData()
      } catch (error: Exception) {
        mutableUiState.update { it.copy(isBusy = false, errorBannerMessage = error.message) }
      } finally {
        blurredMp4File.delete()
      }
    }
  }

  fun reportGuardAskedToStop(reconRequestId: Int) {
    viewModelScope.launch {
      mutableUiState.update { it.copy(isBusy = true, errorBannerMessage = null) }
      try {
        apiClient.reportUnsafeOrGuardBlock(reconRequestId, "guard_asked_to_stop")
        mutableUiState.update {
          it.copy(
            isBusy = false,
            activeCameraTarget = null,
            statusBannerMessage = "Check cancelled safely with zero penalty.",
          )
        }
        refreshWorkspaceData()
      } catch (error: Exception) {
        mutableUiState.update { it.copy(isBusy = false, errorBannerMessage = error.message) }
      }
    }
  }

  fun openClipReview(request: RequesterCheckRecord) {
    mutableUiState.update { it.copy(activeClipReviewRequest = request, errorBannerMessage = null) }
  }

  fun closeClipReview() {
    mutableUiState.update { it.copy(activeClipReviewRequest = null) }
  }

  fun approveReviewedClip(reconRequestId: Int) {
    viewModelScope.launch {
      mutableUiState.update { it.copy(isBusy = true, errorBannerMessage = null) }
      try {
        apiClient.approveOrDisputeClip(reconRequestId, "approve")
        mutableUiState.update {
          it.copy(isBusy = false, activeClipReviewRequest = null, statusBannerMessage = "Clip approved! Scout awarded +15 pts.")
        }
        refreshWorkspaceData()
      } catch (error: Exception) {
        mutableUiState.update { it.copy(isBusy = false, errorBannerMessage = error.message) }
      }
    }
  }

  fun disputeReviewedClip(reconRequestId: Int, disputeReason: String) {
    viewModelScope.launch {
      mutableUiState.update { it.copy(isBusy = true, errorBannerMessage = null) }
      try {
        apiClient.approveOrDisputeClip(reconRequestId, "dispute", disputeReason)
        mutableUiState.update {
          it.copy(isBusy = false, activeClipReviewRequest = null, statusBannerMessage = "Report submitted for review.")
        }
        refreshWorkspaceData()
      } catch (error: Exception) {
        mutableUiState.update { it.copy(isBusy = false, errorBannerMessage = error.message) }
      }
    }
  }

  fun blockContributor(targetUserId: Int, reasonNote: String = "Blocked from clip review") {
    viewModelScope.launch {
      mutableUiState.update { it.copy(isBusy = true, errorBannerMessage = null) }
      try {
        val response = apiClient.blockOrUnblockContributor("block", targetUserId, reasonNote)
        val remainingClips = mutableUiState.value.requesterRequests.filter { it.claimedByScoutId != targetUserId }
        mutableUiState.update {
          it.copy(
            isBusy = false,
            activeClipReviewRequest = null,
            blockedContributors = response.blockedContributors,
            requesterRequests = remainingClips,
            statusBannerMessage = "Contributor blocked. Their clips are hidden for you.",
          )
        }
        refreshWorkspaceData()
      } catch (error: Exception) {
        mutableUiState.update { it.copy(isBusy = false, errorBannerMessage = error.message) }
      }
    }
  }

  fun unblockContributor(targetUserId: Int) {
    viewModelScope.launch {
      mutableUiState.update { it.copy(isBusy = true, errorBannerMessage = null) }
      try {
        val response = apiClient.blockOrUnblockContributor("unblock", targetUserId)
        mutableUiState.update {
          it.copy(
            isBusy = false,
            blockedContributors = response.blockedContributors,
            statusBannerMessage = "Contributor unblocked.",
          )
        }
        refreshWorkspaceData()
      } catch (error: Exception) {
        mutableUiState.update { it.copy(isBusy = false, errorBannerMessage = error.message) }
      }
    }
  }

  fun convertPointsToCheckPasses(passCount: Int) {
    viewModelScope.launch {
      mutableUiState.update { it.copy(isBusy = true, errorBannerMessage = null) }
      try {
        val result = apiClient.convertScoutPointsToCheckPasses(passCount)
        mutableUiState.update {
          it.copy(
            isBusy = false,
            statusBannerMessage = result.message ?: "Converted Scout Points into Check Pass.",
          )
        }
        refreshWorkspaceData()
      } catch (error: Exception) {
        mutableUiState.update { it.copy(isBusy = false, errorBannerMessage = error.message) }
      }
    }
  }

  fun redeemScoutReward(redemptionType: String, rewardLabel: String, recipientMobile: String) {
    val cleanMobile = PaCheckDomainHelpers.normalizePhilippineMobileNumber(recipientMobile)
    if (!PaCheckDomainHelpers.isValidPhilippineMobileNumber(cleanMobile)) {
      mutableUiState.update { it.copy(errorBannerMessage = "Enter a valid 11-digit recipient mobile number (09XXXXXXXXX).") }
      return
    }
    viewModelScope.launch {
      mutableUiState.update { it.copy(isBusy = true, errorBannerMessage = null) }
      try {
        apiClient.redeemScoutPointsForReward(redemptionType, rewardLabel, cleanMobile)
        mutableUiState.update { it.copy(isBusy = false, statusBannerMessage = "Reward requested: $rewardLabel") }
        refreshWorkspaceData()
      } catch (error: Exception) {
        mutableUiState.update { it.copy(isBusy = false, errorBannerMessage = error.message) }
      }
    }
  }

  fun updateDisplayName(newName: String) {
    viewModelScope.launch {
      mutableUiState.update { it.copy(isBusy = true, errorBannerMessage = null) }
      try {
        apiClient.updateDisplayName(newName)
        mutableUiState.update { it.copy(isBusy = false, statusBannerMessage = "Display name updated.") }
        refreshWorkspaceData()
      } catch (error: Exception) {
        mutableUiState.update { it.copy(isBusy = false, errorBannerMessage = error.message) }
      }
    }
  }

  fun changePassword(currentPassword: String, newPassword: String) {
    viewModelScope.launch {
      mutableUiState.update { it.copy(isBusy = true, errorBannerMessage = null) }
      try {
        apiClient.changeAccountPassword(currentPassword, newPassword)
        mutableUiState.update { it.copy(isBusy = false, statusBannerMessage = "Password updated.") }
      } catch (error: Exception) {
        mutableUiState.update { it.copy(isBusy = false, errorBannerMessage = error.message) }
      }
    }
  }

  fun toggleCoarseHeatPresence(sharePresence: Boolean) {
    viewModelScope.launch {
      try {
        apiClient.updateHeatPresencePreference(sharePresence)
        mutableUiState.update {
          it.copy(
            currentUser = it.currentUser?.copy(shareCoarseHeatPresence = sharePresence),
            statusBannerMessage = if (sharePresence) "Area activity sharing enabled." else "Area activity sharing paused.",
          )
        }
      } catch (error: Exception) {
        mutableUiState.update { it.copy(errorBannerMessage = error.message) }
      }
    }
  }

  fun suggestPermanentOutdoorSpot(locationName: String, districtLabel: String, exteriorNote: String) {
    val gps = mutableUiState.value.latestGpsSnapshot
      ?: mutableUiState.value.selectedSpot?.let { GpsLocationFix(it.latitude, it.longitude, 25) }
      ?: GpsLocationFix(14.5547, 121.0244, 50)
    viewModelScope.launch {
      mutableUiState.update { it.copy(isBusy = true, errorBannerMessage = null) }
      try {
        apiClient.suggestPublicOutdoorSpot(locationName, districtLabel, exteriorNote, gps.latitude, gps.longitude)
        mutableUiState.update { it.copy(isBusy = false, statusBannerMessage = "Spot suggestion submitted for review.") }
      } catch (error: Exception) {
        mutableUiState.update { it.copy(isBusy = false, errorBannerMessage = error.message) }
      }
    }
  }

  fun signOut() {
    stopScoutDutyLoop()
    viewModelScope.launch {
      apiClient.signOutMobileSession()
      mutableUiState.update {
        it.copy(
          isAuthenticated = false,
          currentUser = null,
          isScoutOnDuty = false,
          nearbyOpenRequests = emptyList(),
          selectedSpot = null,
          activeDirectionsRoute = null,
          activeCameraTarget = null,
          activeClipReviewRequest = null,
          activeTab = MainNavTab.CHECK,
          statusBannerMessage = "Signed out.",
        )
      }
    }
  }

  @SuppressLint("MissingPermission")
  private suspend fun fetchSingleForegroundGpsFix(): GpsLocationFix? = suspendCancellableCoroutine { continuation ->
    val cancellationToken = CancellationTokenSource()
    continuation.invokeOnCancellation { cancellationToken.cancel() }
    fusedLocationClient.getCurrentLocation(Priority.PRIORITY_HIGH_ACCURACY, cancellationToken.token)
      .addOnSuccessListener { location: Location? ->
        if (location != null) {
          if (continuation.isActive) {
            continuation.resume(
              GpsLocationFix(
                latitude = location.latitude,
                longitude = location.longitude,
                accuracyMeters = location.accuracy.toInt().coerceAtLeast(1),
              ),
            )
          }
        } else {
          fusedLocationClient.lastLocation
            .addOnSuccessListener { lastKnown ->
              if (continuation.isActive) {
                continuation.resume(
                  lastKnown?.let {
                    GpsLocationFix(it.latitude, it.longitude, it.accuracy.toInt().coerceAtLeast(5))
                  },
                )
              }
            }
            .addOnFailureListener { if (continuation.isActive) continuation.resume(null) }
        }
      }
      .addOnFailureListener {
        if (continuation.isActive) continuation.resume(null)
      }
  }

  override fun onCleared() {
    stopScoutDutyLoop()
    super.onCleared()
  }
}
