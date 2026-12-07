package ph.pacheck.app

import android.graphics.Color as AndroidColor
import android.os.Bundle
import androidx.activity.ComponentActivity
import androidx.activity.SystemBarStyle
import androidx.activity.compose.setContent
import androidx.activity.enableEdgeToEdge
import androidx.compose.runtime.SideEffect
import androidx.compose.ui.platform.LocalView
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.padding
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.AccountCircle
import androidx.compose.material.icons.filled.CardGiftcard
import androidx.compose.material.icons.filled.Map
import androidx.compose.material.icons.filled.Radar
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Icon
import androidx.compose.material3.NavigationBar
import androidx.compose.material3.NavigationBarItem
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import androidx.lifecycle.viewmodel.compose.viewModel
import ph.pacheck.app.data.MainNavTab
import ph.pacheck.app.data.PaCheckAppStateStore
import ph.pacheck.app.ui.screens.AccountAndSettingsScreen
import ph.pacheck.app.ui.screens.MutedClipPlayerAndSafetySheet
import ph.pacheck.app.ui.screens.PhilippinesLiveMapScreen
import ph.pacheck.app.ui.screens.RewardsAndPassesWalletScreen
import ph.pacheck.app.ui.screens.ScoutEarnRadarScreen
import ph.pacheck.app.ui.screens.SilentThreeSecondCameraScreen
import ph.pacheck.app.ui.screens.SmsOtpAndPasswordAuthScreen
import ph.pacheck.app.ui.theme.PaCheckMaterialTheme

class PaCheckMobileActivity : ComponentActivity() {
  override fun onCreate(savedInstanceState: Bundle?) {
    super.onCreate(savedInstanceState)
    enableEdgeToEdge()
    setContent {
      PaCheckMobileAppRoot()
    }
  }
}

@Composable
private fun PaCheckMobileAppRoot(stateStore: PaCheckAppStateStore = viewModel()) {
  val uiState by stateStore.uiState.collectAsStateWithLifecycle()
  val hostActivity = LocalView.current.context as? ComponentActivity

  SideEffect {
    hostActivity?.enableEdgeToEdge(
      statusBarStyle = if (uiState.isDarkTheme) {
        SystemBarStyle.dark(AndroidColor.TRANSPARENT)
      } else {
        SystemBarStyle.light(AndroidColor.TRANSPARENT, AndroidColor.TRANSPARENT)
      },
      navigationBarStyle = if (uiState.isDarkTheme) {
        SystemBarStyle.dark(AndroidColor.TRANSPARENT)
      } else {
        SystemBarStyle.light(AndroidColor.TRANSPARENT, AndroidColor.TRANSPARENT)
      },
    )
  }

  PaCheckMaterialTheme(isDarkTheme = uiState.isDarkTheme) {
    when {
      uiState.isBootstrapping -> {
        Box(modifier = Modifier.fillMaxSize(), contentAlignment = Alignment.Center) {
          CircularProgressIndicator()
        }
      }

      !uiState.isAuthenticated -> {
        SmsOtpAndPasswordAuthScreen(
          uiState = uiState,
          onToggleDarkTheme = stateStore::toggleDarkTheme,
          onRequestSmsOtp = stateStore::requestSmsOtpCode,
          onVerifySmsOtp = stateStore::verifySmsOtpCode,
          onResetOtpChallenge = stateStore::resetOtpChallenge,
          onPasswordAuthSubmit = stateStore::signInOrRegisterWithPassword,
        )
      }

      uiState.activeCameraTarget != null -> {
        val target = uiState.activeCameraTarget!!
        SilentThreeSecondCameraScreen(
          target = target,
          isUploading = uiState.isBusy,
          onUploadReadyBlurredMp4 = { deltaDeg, verdict, blurredFile ->
            stateStore.uploadBakedBlurredClip(target, deltaDeg, verdict, blurredFile)
          },
          onGuardAskedToStop = { stateStore.reportGuardAskedToStop(target.assignment.reconRequestId) },
          onClose = stateStore::closeCameraStudio,
        )
      }

      uiState.activeClipReviewRequest != null -> {
        val clip = uiState.activeClipReviewRequest!!
        MutedClipPlayerAndSafetySheet(
          clipRecord = clip,
          isTaglishLanguage = uiState.isTaglishLanguage,
          isBusy = uiState.isBusy,
          apiClient = stateStore.apiClient,
          onApproveClip = stateStore::approveReviewedClip,
          onReportClip = stateStore::disputeReviewedClip,
          onBlockContributor = { scoutId -> stateStore.blockContributor(scoutId) },
          onClose = stateStore::closeClipReview,
        )
      }

      else -> {
        // Strictly 4 consumer tabs (Admin stays web-only).
        Scaffold(
          bottomBar = {
            NavigationBar {
              NavigationBarItem(
                selected = uiState.activeTab == MainNavTab.CHECK,
                onClick = { stateStore.selectMainTab(MainNavTab.CHECK) },
                icon = { Icon(Icons.Default.Map, contentDescription = "Check") },
                label = { Text("Check") },
              )
              NavigationBarItem(
                selected = uiState.activeTab == MainNavTab.EARN,
                onClick = { stateStore.selectMainTab(MainNavTab.EARN) },
                icon = { Icon(Icons.Default.Radar, contentDescription = "Earn") },
                label = { Text("Earn") },
              )
              NavigationBarItem(
                selected = uiState.activeTab == MainNavTab.REWARDS,
                onClick = { stateStore.selectMainTab(MainNavTab.REWARDS) },
                icon = { Icon(Icons.Default.CardGiftcard, contentDescription = "Rewards") },
                label = { Text("Rewards") },
              )
              NavigationBarItem(
                selected = uiState.activeTab == MainNavTab.ACCOUNT,
                onClick = { stateStore.selectMainTab(MainNavTab.ACCOUNT) },
                icon = { Icon(Icons.Default.AccountCircle, contentDescription = "Account") },
                label = { Text("Account") },
              )
            }
          },
        ) { innerPadding ->
          Box(
            modifier = Modifier
              .fillMaxSize()
              .padding(bottom = innerPadding.calculateBottomPadding()),
          ) {
            when (uiState.activeTab) {
              MainNavTab.CHECK -> PhilippinesLiveMapScreen(
                uiState = uiState,
                onSearchQueryChange = stateStore::updateSearchQuery,
                onToggleSatellite = stateStore::toggleSatelliteMap,
                onRefreshMap = { stateStore.refreshWorkspaceData() },
                onSelectPoi = stateStore::selectApprovedSpot,
                onClearSelectedSpot = stateStore::clearSelectedSpot,
                onTapMapCoordinate = stateStore::validateMapTapPin,
                onFlyToDistrict = stateStore::flyToDistrictCoordinate,
                onLoadDirections = stateStore::loadDirectionsToSelectedSpot,
                onSubmitCheckRequest = stateStore::submitLiveCheckRequest,
                onOpenClipReview = stateStore::openClipReview,
              )

              MainNavTab.EARN -> ScoutEarnRadarScreen(
                uiState = uiState,
                onAcceptLocationDisclosure = stateStore::acceptForegroundLocationDisclosure,
                onToggleScoutDuty = stateStore::setScoutOnDuty,
                onClaimRequest = stateStore::claimNearbyCheck,
                onStartCameraRecording = stateStore::openCameraStudioForAssignment,
                onGuardAskedToStop = stateStore::reportGuardAskedToStop,
              )

              MainNavTab.REWARDS -> RewardsAndPassesWalletScreen(
                uiState = uiState,
                onConvertPointsToPasses = stateStore::convertPointsToCheckPasses,
                onRedeemReward = stateStore::redeemScoutReward,
              )

              MainNavTab.ACCOUNT -> AccountAndSettingsScreen(
                uiState = uiState,
                onToggleDarkTheme = stateStore::toggleDarkTheme,
                onToggleTaglish = stateStore::toggleTaglishLanguage,
                onToggleSatelliteDefault = stateStore::toggleSatelliteMap,
                onToggleCoarseHeatPresence = stateStore::toggleCoarseHeatPresence,
                onUpdateDisplayName = stateStore::updateDisplayName,
                onChangePassword = stateStore::changePassword,
                onSuggestOutdoorSpot = stateStore::suggestPermanentOutdoorSpot,
                onUnblockContributor = stateStore::unblockContributor,
                onSignOut = stateStore::signOut,
              )
            }
          }
        }
      }
    }
  }
}
