package ph.pacheck.app.ui.screens

import android.Manifest
import android.content.pm.PackageManager
import android.os.Build
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.statusBarsPadding
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.LocationOn
import androidx.compose.material.icons.filled.Videocam
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Button
import androidx.compose.material3.Card
import androidx.compose.material3.CardDefaults
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.Surface
import androidx.compose.material3.Switch
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.core.content.ContextCompat
import ph.pacheck.app.data.NearbyOpenReconRequest
import ph.pacheck.app.data.PaCheckDomainHelpers
import ph.pacheck.app.data.PaCheckUiState
import ph.pacheck.app.data.ScoutAssignmentRecord

@Composable
fun ScoutEarnRadarScreen(
  uiState: PaCheckUiState,
  onAcceptLocationDisclosure: () -> Unit,
  onToggleScoutDuty: (Boolean) -> Unit,
  onClaimRequest: (NearbyOpenReconRequest) -> Unit,
  onStartCameraRecording: (ScoutAssignmentRecord) -> Unit,
  onGuardAskedToStop: (Int) -> Unit,
) {
  val context = LocalContext.current
  var showLocationDisclosureDialog by remember { mutableStateOf(false) }

  val permissionLauncher = rememberLauncherForActivityResult(
    contract = ActivityResultContracts.RequestMultiplePermissions(),
  ) { grants ->
    val fineGranted = grants[Manifest.permission.ACCESS_FINE_LOCATION] == true
    val coarseGranted = grants[Manifest.permission.ACCESS_COARSE_LOCATION] == true
    if (fineGranted || coarseGranted) {
      onToggleScoutDuty(true)
    }
  }

  fun requestPermissionsAndStartRadar() {
    val hasLocation = ContextCompat.checkSelfPermission(context, Manifest.permission.ACCESS_FINE_LOCATION) == PackageManager.PERMISSION_GRANTED
    if (hasLocation) {
      onToggleScoutDuty(true)
      return
    }
    val permissions = buildList {
      add(Manifest.permission.ACCESS_FINE_LOCATION)
      add(Manifest.permission.ACCESS_COARSE_LOCATION)
      if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU) {
        add(Manifest.permission.POST_NOTIFICATIONS)
      }
    }.toTypedArray()
    permissionLauncher.launch(permissions)
  }

  if (showLocationDisclosureDialog) {
    AlertDialog(
      onDismissRequest = { showLocationDisclosureDialog = false },
      icon = { Icon(Icons.Default.LocationOn, contentDescription = null, tint = MaterialTheme.colorScheme.primary) },
      title = { Text("Foreground Location Only") },
      text = {
        Text(
          "PaCheck PH checks your GPS only while Scout Radar is turned On Duty with the app open, so we can show nearby street checks within 500 meters. Your location is never tracked in the background.",
        )
      },
      confirmButton = {
        Button(onClick = {
          showLocationDisclosureDialog = false
          onAcceptLocationDisclosure()
          requestPermissionsAndStartRadar()
        }) {
          Text("Continue")
        }
      },
      dismissButton = {
        TextButton(onClick = { showLocationDisclosureDialog = false }) {
          Text("Not now")
        }
      },
    )
  }

  Column(
    modifier = Modifier
      .fillMaxSize()
      .statusBarsPadding()
      .verticalScroll(rememberScrollState())
      .padding(horizontal = 16.dp, vertical = 14.dp),
    verticalArrangement = Arrangement.spacedBy(14.dp),
  ) {
    Text(
      text = if (uiState.isTaglishLanguage) "Scout Radar — Kumita ng Points" else "Scout Radar — Earn Points",
      style = MaterialTheme.typography.headlineSmall,
    )

    // On-Duty foreground radar switch card
    Card(
      shape = RoundedCornerShape(18.dp),
      colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surfaceVariant),
      modifier = Modifier.fillMaxWidth(),
    ) {
      Column(modifier = Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
        Row(verticalAlignment = Alignment.CenterVertically, modifier = Modifier.fillMaxWidth()) {
          Column(modifier = Modifier.weight(1f)) {
            Text(
              text = if (uiState.isScoutOnDuty) "On Duty (Foreground Radar Active)" else "Off Duty",
              style = MaterialTheme.typography.titleMedium,
            )
            Text(
              text = if (uiState.latestGpsSnapshot != null) {
                "GPS accuracy: ~${uiState.latestGpsSnapshot.accuracyMeters}m"
              } else {
                "Turn On Duty to spot street check requests nearby."
              },
              style = MaterialTheme.typography.bodySmall,
              color = MaterialTheme.colorScheme.onSurfaceVariant,
            )
          }
          Switch(
            checked = uiState.isScoutOnDuty,
            onCheckedChange = { wantOn ->
              if (!wantOn) {
                onToggleScoutDuty(false)
              } else if (!uiState.hasAcceptedLocationDisclosure) {
                showLocationDisclosureDialog = true
              } else {
                requestPermissionsAndStartRadar()
              }
            },
          )
        }
        val user = uiState.currentUser
        if (user != null) {
          Text(
            text = "Approved clips: ${user.totalApprovedClips} • Streak: ${user.scoutApprovedStreakCount} (+5 bonus every 3rd clip)",
            style = MaterialTheme.typography.bodySmall,
            color = MaterialTheme.colorScheme.primary,
          )
        }
      }
    }

    if (!uiState.errorBannerMessage.isNullOrBlank()) {
      Surface(color = MaterialTheme.colorScheme.error.copy(alpha = 0.14f), shape = RoundedCornerShape(12.dp), modifier = Modifier.fillMaxWidth()) {
        Text(uiState.errorBannerMessage, color = MaterialTheme.colorScheme.error, style = MaterialTheme.typography.bodySmall, modifier = Modifier.padding(12.dp))
      }
    }
    if (!uiState.statusBannerMessage.isNullOrBlank()) {
      Surface(color = MaterialTheme.colorScheme.primaryContainer, shape = RoundedCornerShape(12.dp), modifier = Modifier.fillMaxWidth()) {
        Text(uiState.statusBannerMessage, color = MaterialTheme.colorScheme.onPrimaryContainer, style = MaterialTheme.typography.bodySmall, modifier = Modifier.padding(12.dp))
      }
    }

    // Active claimed assignments ready for 3-second silent recording
    val activeClaims = uiState.scoutAssignments.filter { it.requestStatus == "claimed" }
    if (activeClaims.isNotEmpty()) {
      Text("Your Claimed Checks", style = MaterialTheme.typography.titleLarge)
      activeClaims.forEach { assignment ->
        Card(
          shape = RoundedCornerShape(16.dp),
          colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.primaryContainer),
          modifier = Modifier.fillMaxWidth(),
        ) {
          Column(modifier = Modifier.padding(14.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
            Text(assignment.locationName, style = MaterialTheme.typography.titleMedium, color = MaterialTheme.colorScheme.onPrimaryContainer)
            Text(
              text = "${PaCheckDomainHelpers.formatCheckCategoryLabel(assignment.reconTag, uiState.isTaglishLanguage)} • +${assignment.scoutRewardPoints} pts",
              style = MaterialTheme.typography.bodySmall,
              color = MaterialTheme.colorScheme.onPrimaryContainer,
            )
            if (!assignment.requesterNote.isNullOrBlank()) {
              Text(
                text = "Note: ${assignment.requesterNote}",
                style = MaterialTheme.typography.bodySmall,
                color = MaterialTheme.colorScheme.onPrimaryContainer,
              )
            }
            Text(
              text = assignment.exteriorVantageNote,
              style = MaterialTheme.typography.bodySmall,
              color = MaterialTheme.colorScheme.onPrimaryContainer,
            )
            Button(
              onClick = { onStartCameraRecording(assignment) },
              enabled = !uiState.isBusy,
              modifier = Modifier.fillMaxWidth(),
            ) {
              Icon(Icons.Default.Videocam, contentDescription = null)
              Spacer(modifier = Modifier.padding(4.dp))
              Text("Open 3-Second Silent Camera")
            }
            OutlinedButton(
              onClick = { onGuardAskedToStop(assignment.reconRequestId) },
              enabled = !uiState.isBusy,
              modifier = Modifier.fillMaxWidth(),
            ) {
              Text("Guard asked me to stop (no penalty)")
            }
          }
        }
      }
    }

    // Nearby open requests within radar range
    Text("Nearby Open Checks", style = MaterialTheme.typography.titleLarge)
    if (!uiState.isScoutOnDuty) {
      Card(
        shape = RoundedCornerShape(16.dp),
        colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surfaceVariant),
        modifier = Modifier.fillMaxWidth(),
      ) {
        Text(
          text = "Switch On Duty above to see live street check requests around you and earn +15 points per approved clip.",
          style = MaterialTheme.typography.bodyMedium,
          color = MaterialTheme.colorScheme.onSurfaceVariant,
          modifier = Modifier.padding(16.dp),
        )
      }
    } else if (uiState.nearbyOpenRequests.isEmpty()) {
      Card(
        shape = RoundedCornerShape(16.dp),
        colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surfaceVariant),
        modifier = Modifier.fillMaxWidth(),
      ) {
        Text(
          text = "Scanning nearby streets… We'll notify you as soon as someone requests a check nearby.",
          style = MaterialTheme.typography.bodyMedium,
          color = MaterialTheme.colorScheme.onSurfaceVariant,
          modifier = Modifier.padding(16.dp),
        )
      }
    } else {
      uiState.nearbyOpenRequests.forEach { request ->
        Card(
          shape = RoundedCornerShape(16.dp),
          colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surfaceVariant),
          modifier = Modifier.fillMaxWidth(),
        ) {
          Column(modifier = Modifier.padding(14.dp), verticalArrangement = Arrangement.spacedBy(6.dp)) {
            Row(modifier = Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween) {
              Text(request.locationName, style = MaterialTheme.typography.titleMedium, modifier = Modifier.weight(1f))
              Text("+${request.scoutRewardPoints} pts", style = MaterialTheme.typography.labelLarge, color = MaterialTheme.colorScheme.primary, fontWeight = FontWeight.Bold)
            }
            Text(
              text = "${PaCheckDomainHelpers.formatCheckCategoryLabel(request.reconTag, uiState.isTaglishLanguage)} • ${request.distanceMeters}m away",
              style = MaterialTheme.typography.bodySmall,
              color = MaterialTheme.colorScheme.onSurfaceVariant,
            )
            if (!request.requesterNote.isNullOrBlank()) {
              Text("Note: ${request.requesterNote}", style = MaterialTheme.typography.bodySmall)
            }
            Spacer(modifier = Modifier.height(2.dp))
            Button(
              onClick = { onClaimRequest(request) },
              enabled = !uiState.isBusy,
              modifier = Modifier.fillMaxWidth(),
            ) {
              Text("Claim Check")
            }
          }
        }
      }
    }

    // Recent Scout submissions
    val pastSubmissions = uiState.scoutAssignments.filter { it.requestStatus != "claimed" }
    if (pastSubmissions.isNotEmpty()) {
      Text("Recent Scout Clips", style = MaterialTheme.typography.titleMedium)
      pastSubmissions.take(5).forEach { item ->
        Card(
          shape = RoundedCornerShape(14.dp),
          colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surfaceVariant),
          modifier = Modifier.fillMaxWidth(),
        ) {
          Row(modifier = Modifier.padding(12.dp), horizontalArrangement = Arrangement.SpaceBetween) {
            Column(modifier = Modifier.weight(1f)) {
              Text(item.locationName, style = MaterialTheme.typography.titleMedium, maxLines = 1)
              Text(item.requestStatus.replace('_', ' '), style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
            }
            Text("+${item.scoutRewardPoints} pts", style = MaterialTheme.typography.labelMedium, color = MaterialTheme.colorScheme.primary)
          }
        }
      }
    }
  }
}
