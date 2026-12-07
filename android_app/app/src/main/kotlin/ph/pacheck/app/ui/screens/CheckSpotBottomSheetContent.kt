package ph.pacheck.app.ui.screens

import android.content.Intent
import android.net.Uri
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.Close
import androidx.compose.material.icons.filled.Directions
import androidx.compose.material.icons.filled.PlayArrow
import androidx.compose.material3.Button
import androidx.compose.material3.Card
import androidx.compose.material3.CardDefaults
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.FilterChip
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.unit.dp
import ph.pacheck.app.data.PaCheckDomainHelpers
import ph.pacheck.app.data.PaCheckUiState
import ph.pacheck.app.data.RequesterCheckRecord
import kotlin.math.roundToInt

@Composable
fun CheckSpotBottomSheetContent(
  uiState: PaCheckUiState,
  onClearSelectedSpot: () -> Unit,
  onSubmitLiveCheck: (reconTag: String, requesterNote: String) -> Unit,
  onRequestDirections: (travelMode: String) -> Unit,
  onOpenClipReview: (RequesterCheckRecord) -> Unit,
) {
  val context = LocalContext.current
  var selectedTagKey by remember { mutableStateOf("queue_length") }
  var requesterNoteInput by remember { mutableStateOf("") }
  var selectedTravelMode by remember { mutableStateOf("walking") }

  val selectedSpot = uiState.selectedSpot
  val passBalance = uiState.currentUser?.checkPassBalance ?: 0

  Column(
    modifier = Modifier
      .fillMaxWidth()
      .verticalScroll(rememberScrollState())
      .padding(horizontal = 16.dp, vertical = 12.dp),
    verticalArrangement = Arrangement.spacedBy(12.dp),
  ) {
    if (!uiState.errorBannerMessage.isNullOrBlank()) {
      Surface(color = MaterialTheme.colorScheme.error.copy(alpha = 0.14f), shape = RoundedCornerShape(12.dp), modifier = Modifier.fillMaxWidth()) {
        Text(uiState.errorBannerMessage, color = MaterialTheme.colorScheme.error, style = MaterialTheme.typography.bodySmall, modifier = Modifier.padding(10.dp))
      }
    }
    if (!uiState.statusBannerMessage.isNullOrBlank()) {
      Surface(color = MaterialTheme.colorScheme.primaryContainer, shape = RoundedCornerShape(12.dp), modifier = Modifier.fillMaxWidth()) {
        Text(uiState.statusBannerMessage, color = MaterialTheme.colorScheme.onPrimaryContainer, style = MaterialTheme.typography.bodySmall, modifier = Modifier.padding(10.dp))
      }
    }

    if (selectedSpot != null) {
      Row(verticalAlignment = Alignment.CenterVertically, modifier = Modifier.fillMaxWidth()) {
        Column(modifier = Modifier.weight(1f)) {
          Text(selectedSpot.locationName, style = MaterialTheme.typography.titleLarge)
          Text(
            text = buildString {
              append(selectedSpot.districtLabel)
              if (!selectedSpot.isCustomPin) {
                append(" • ${selectedSpot.nearbyScoutCount} Scout(s) nearby")
              } else {
                append(" • Verified public street")
              }
            },
            style = MaterialTheme.typography.bodySmall,
            color = MaterialTheme.colorScheme.onSurfaceVariant,
          )
        }
        IconButton(onClick = onClearSelectedSpot) {
          Icon(Icons.Default.Close, contentDescription = "Clear spot")
        }
      }

      val freshSighting = selectedSpot.latestSighting
      if (freshSighting != null) {
        Surface(color = MaterialTheme.colorScheme.primaryContainer, shape = RoundedCornerShape(12.dp), modifier = Modifier.fillMaxWidth()) {
          Text(
            text = "Recent check (${freshSighting.minutesAgo ?: 1}m ago): ${freshSighting.scoutQuickVerdict}",
            style = MaterialTheme.typography.bodySmall,
            color = MaterialTheme.colorScheme.onPrimaryContainer,
            modifier = Modifier.padding(10.dp),
          )
        }
      }

      Row(
        modifier = Modifier.fillMaxWidth(),
        horizontalArrangement = Arrangement.spacedBy(8.dp),
        verticalAlignment = Alignment.CenterVertically,
      ) {
        listOf("walking" to "Walk", "motorcycle" to "Moto", "driving" to "Drive").forEach { (modeKey, modeLabel) ->
          FilterChip(
            selected = selectedTravelMode == modeKey && uiState.activeDirectionsRoute != null,
            onClick = {
              selectedTravelMode = modeKey
              onRequestDirections(modeKey)
            },
            label = { Text(modeLabel) },
          )
        }
        Spacer(modifier = Modifier.weight(1f))
        OutlinedButton(
          onClick = {
            val geoUri = Uri.parse(
              "geo:${selectedSpot.latitude},${selectedSpot.longitude}?q=${selectedSpot.latitude},${selectedSpot.longitude}(${Uri.encode(selectedSpot.locationName)})",
            )
            context.startActivity(Intent(Intent.ACTION_VIEW, geoUri))
          },
        ) {
          Icon(Icons.Default.Directions, contentDescription = null, modifier = Modifier.size(16.dp))
          Spacer(modifier = Modifier.size(4.dp))
          Text("Maps")
        }
      }

      val route = uiState.activeDirectionsRoute
      if (route != null) {
        Card(
          shape = RoundedCornerShape(12.dp),
          colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surfaceVariant),
          modifier = Modifier.fillMaxWidth(),
        ) {
          Column(modifier = Modifier.padding(10.dp), verticalArrangement = Arrangement.spacedBy(3.dp)) {
            val kmText = String.format("%.1f km", route.distanceMeters / 1000.0)
            val mins = (route.durationSeconds / 60.0).roundToInt().coerceAtLeast(1)
            Text("Route preview: $kmText • ~$mins min", style = MaterialTheme.typography.labelLarge, color = MaterialTheme.colorScheme.primary)
            if (route.firstStepInstruction.isNotBlank()) {
              Text(route.firstStepInstruction, style = MaterialTheme.typography.bodySmall)
            }
          }
        }
      }

      Text(
        text = if (uiState.isTaglishLanguage) "Anong gusto mong ipa-check?" else "What do you want to check?",
        style = MaterialTheme.typography.titleMedium,
      )

      Row(
        modifier = Modifier
          .fillMaxWidth()
          .horizontalScroll(rememberScrollState()),
        horizontalArrangement = Arrangement.spacedBy(8.dp),
      ) {
        PaCheckDomainHelpers.CHECK_CATEGORIES.forEach { category ->
          FilterChip(
            selected = selectedTagKey == category.tagKey,
            onClick = { selectedTagKey = category.tagKey },
            label = { Text(if (uiState.isTaglishLanguage) category.taglishLabel else category.englishLabel) },
          )
        }
      }

      OutlinedTextField(
        value = requesterNoteInput,
        onValueChange = { requesterNoteInput = it.take(120) },
        label = { Text("Optional note (public scenes only, max 120 chars)") },
        singleLine = true,
        modifier = Modifier.fillMaxWidth(),
      )

      if (passBalance <= 0) {
        Surface(color = MaterialTheme.colorScheme.surfaceVariant, shape = RoundedCornerShape(12.dp), modifier = Modifier.fillMaxWidth()) {
          Text(
            text = "0 Check Passes available. Earn Scout Points to convert passes in Rewards, or sync passes from your web account.",
            style = MaterialTheme.typography.bodySmall,
            color = MaterialTheme.colorScheme.onSurfaceVariant,
            modifier = Modifier.padding(10.dp),
          )
        }
      }

      Button(
        onClick = {
          onSubmitLiveCheck(selectedTagKey, requesterNoteInput)
          requesterNoteInput = ""
        },
        enabled = !uiState.isBusy && passBalance > 0 && !uiState.safetyStatus.isTyphoonPauseEnabled && !uiState.safetyStatus.isCurfewActive,
        modifier = Modifier
          .fillMaxWidth()
          .height(48.dp),
      ) {
        if (uiState.isBusy) {
          CircularProgressIndicator(modifier = Modifier.size(20.dp), strokeWidth = 2.dp)
        } else {
          Text("Request Live 3s Check (1 Pass • $passBalance left)")
        }
      }
    } else {
      Text(
        text = if (uiState.isTaglishLanguage) {
          "Mag-tap ng kahit anong public street sa mapa para magpa-check"
        } else {
          "Tap any green pin or public street on the map to request a live check"
        },
        style = MaterialTheme.typography.titleMedium,
      )
      Text(
        text = "You have $passBalance Check Pass(es) ready. Clips stay silent, blur faces automatically, and auto-delete after 24 hours.",
        style = MaterialTheme.typography.bodySmall,
        color = MaterialTheme.colorScheme.onSurfaceVariant,
      )
    }

    if (uiState.requesterRequests.isNotEmpty()) {
      HorizontalDivider()
      Text("Your Recent Checks", style = MaterialTheme.typography.titleMedium)
      uiState.requesterRequests.take(5).forEach { checkRecord ->
        Card(
          shape = RoundedCornerShape(14.dp),
          colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surfaceVariant),
          modifier = Modifier.fillMaxWidth(),
        ) {
          Row(
            verticalAlignment = Alignment.CenterVertically,
            modifier = Modifier.padding(12.dp),
          ) {
            Column(modifier = Modifier.weight(1f)) {
              Text(checkRecord.locationName, style = MaterialTheme.typography.titleMedium, maxLines = 1)
              Text(
                text = "${PaCheckDomainHelpers.formatCheckCategoryLabel(checkRecord.reconTag, uiState.isTaglishLanguage)} • ${checkRecord.requestStatus.replace('_', ' ')}",
                style = MaterialTheme.typography.bodySmall,
                color = MaterialTheme.colorScheme.onSurfaceVariant,
              )
            }
            if (checkRecord.hasPlayableVideo == 1) {
              Button(onClick = { onOpenClipReview(checkRecord) }) {
                Icon(Icons.Default.PlayArrow, contentDescription = null, modifier = Modifier.size(18.dp))
                Spacer(modifier = Modifier.size(4.dp))
                Text("Watch")
              }
            }
          }
        }
      }
    }
  }
}
