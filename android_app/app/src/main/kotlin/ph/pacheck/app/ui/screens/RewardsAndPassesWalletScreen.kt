package ph.pacheck.app.ui.screens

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
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.Button
import androidx.compose.material3.Card
import androidx.compose.material3.CardDefaults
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
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.unit.dp
import ph.pacheck.app.data.PaCheckDomainHelpers
import ph.pacheck.app.data.PaCheckUiState

/**
 * Strict two-bucket wallet:
 * 1) Check Passes: balance-only + web-account sync status (zero buy buttons, zero QR codes, zero checkout URLs).
 * 2) Scout Points: convert points to Check Passes (25 pts = 1 pass) or redeem prepaid load & merchant eGCs.
 */
@Composable
fun RewardsAndPassesWalletScreen(
  uiState: PaCheckUiState,
  onConvertPointsToPasses: (Int) -> Unit,
  onRedeemReward: (redemptionType: String, rewardLabel: String, recipientMobile: String) -> Unit,
) {
  val user = uiState.currentUser
  var recipientMobileInput by remember(user?.mobileNumber) {
    mutableStateOf(
      if (user != null && user.mobileNumber.startsWith("09")) user.mobileNumber else "",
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
      text = if (uiState.isTaglishLanguage) "Passes at Scout Rewards" else "Passes & Scout Rewards",
      style = MaterialTheme.typography.headlineSmall,
    )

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

    // Bucket 1: Check Passes (Balance-only, zero checkout UI)
    Card(
      shape = RoundedCornerShape(20.dp),
      colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.primaryContainer),
      modifier = Modifier.fillMaxWidth(),
    ) {
      Column(modifier = Modifier.padding(18.dp), verticalArrangement = Arrangement.spacedBy(6.dp)) {
        Row(modifier = Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween, verticalAlignment = Alignment.CenterVertically) {
          Text("Check Passes", style = MaterialTheme.typography.titleMedium, color = MaterialTheme.colorScheme.onPrimaryContainer)
          Surface(color = MaterialTheme.colorScheme.primary, shape = RoundedCornerShape(50)) {
            Text(
              text = "Never expires",
              style = MaterialTheme.typography.labelMedium,
              color = MaterialTheme.colorScheme.onPrimary,
              modifier = Modifier.padding(horizontal = 10.dp, vertical = 4.dp),
            )
          }
        }
        Text(
          text = "${user?.checkPassBalance ?: 0}",
          style = MaterialTheme.typography.headlineSmall,
          fontWeight = FontWeight.ExtraBold,
          color = MaterialTheme.colorScheme.onPrimaryContainer,
        )
        Text(
          text = "Check Passes on your PaCheck PH web account sync automatically.",
          style = MaterialTheme.typography.bodySmall,
          color = MaterialTheme.colorScheme.onPrimaryContainer,
        )
      }
    }

    // Bucket 2: Scout Points + Closed-Loop Conversion to Check Passes
    val pointsBalance = user?.earnedRewardPoints ?: 0
    Card(
      shape = RoundedCornerShape(20.dp),
      colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surfaceVariant),
      modifier = Modifier.fillMaxWidth(),
    ) {
      Column(modifier = Modifier.padding(18.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
        Text("Scout Reward Points", style = MaterialTheme.typography.titleMedium)
        Text(
          text = "$pointsBalance pts",
          style = MaterialTheme.typography.headlineSmall,
          fontWeight = FontWeight.ExtraBold,
          color = MaterialTheme.colorScheme.primary,
        )
        Text(
          text = "Earn +15 points per approved street check (+5 bonus every 3-clip streak).",
          style = MaterialTheme.typography.bodySmall,
          color = MaterialTheme.colorScheme.onSurfaceVariant,
        )

        OutlinedButton(
          onClick = { onConvertPointsToPasses(1) },
          enabled = !uiState.isBusy && pointsBalance >= 25,
          modifier = Modifier.fillMaxWidth(),
        ) {
          Text("Convert 25 Points → 1 Check Pass")
        }
      }
    }

    // Prepaid Load & eGC Redemptions
    Text("Redeem Scout Points", style = MaterialTheme.typography.titleLarge)

    OutlinedTextField(
      value = recipientMobileInput,
      onValueChange = { recipientMobileInput = PaCheckDomainHelpers.normalizePhilippineMobileNumber(it) },
      label = { Text("Recipient PH Mobile Number (Globe / Smart / DITO)") },
      singleLine = true,
      keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Number),
      modifier = Modifier.fillMaxWidth(),
    )

    listOf(
      "Globe/Smart/DITO 50 PHP Load" to 50,
      "Globe/Smart/DITO 100 PHP Load" to 100,
    ).forEach { (loadLabel, pointCost) ->
      Card(
        shape = RoundedCornerShape(14.dp),
        colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surfaceVariant),
        modifier = Modifier.fillMaxWidth(),
      ) {
        Row(
          verticalAlignment = Alignment.CenterVertically,
          modifier = Modifier.padding(14.dp),
        ) {
          Column(modifier = Modifier.weight(1f)) {
            Text(loadLabel, style = MaterialTheme.typography.titleMedium)
            Text("$pointCost pts • Prepaid Mobile Load", style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
          }
          Button(
            onClick = { onRedeemReward("prepaid_mobile_load", loadLabel, recipientMobileInput) },
            enabled = !uiState.isBusy && pointsBalance >= pointCost,
          ) {
            Text("Redeem")
          }
        }
      }
    }

    if (uiState.availableEgcCatalog.isNotEmpty()) {
      Text("Merchant eGC Vouchers", style = MaterialTheme.typography.titleMedium)
      uiState.availableEgcCatalog.forEach { voucher ->
        Card(
          shape = RoundedCornerShape(14.dp),
          colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surfaceVariant),
          modifier = Modifier.fillMaxWidth(),
        ) {
          Row(
            verticalAlignment = Alignment.CenterVertically,
            modifier = Modifier.padding(14.dp),
          ) {
            Column(modifier = Modifier.weight(1f)) {
              Text(voucher.rewardLabel, style = MaterialTheme.typography.titleMedium)
              Text(
                "${voucher.pointCost} pts • ${voucher.availableCodeCount} in stock",
                style = MaterialTheme.typography.bodySmall,
                color = MaterialTheme.colorScheme.onSurfaceVariant,
              )
            }
            Button(
              onClick = { onRedeemReward("merchant_egc_voucher", voucher.rewardLabel, recipientMobileInput) },
              enabled = !uiState.isBusy && pointsBalance >= voucher.pointCost && voucher.availableCodeCount > 0,
            ) {
              Text("Claim")
            }
          }
        }
      }
    }

    if (uiState.rewardRedemptions.isNotEmpty()) {
      Spacer(modifier = Modifier.height(4.dp))
      Text("Recent Redemptions", style = MaterialTheme.typography.titleMedium)
      uiState.rewardRedemptions.take(6).forEach { row ->
        Card(
          shape = RoundedCornerShape(14.dp),
          colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surfaceVariant),
          modifier = Modifier.fillMaxWidth(),
        ) {
          Column(modifier = Modifier.padding(12.dp), verticalArrangement = Arrangement.spacedBy(2.dp)) {
            Text("${row.rewardLabel} (${row.fulfillmentStatus})", style = MaterialTheme.typography.titleMedium)
            if (!row.voucherCode.isNullOrBlank()) {
              Text("Code: ${row.voucherCode}", style = MaterialTheme.typography.bodyMedium, color = MaterialTheme.colorScheme.primary)
            }
            Text("To ${row.recipientMobileNumber} • ${row.createdAt}", style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
          }
        }
      }
    }
  }
}
