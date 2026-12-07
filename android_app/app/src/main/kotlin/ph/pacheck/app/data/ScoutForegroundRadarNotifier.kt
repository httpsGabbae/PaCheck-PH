package ph.pacheck.app.data

import android.Manifest
import android.app.NotificationChannel
import android.app.NotificationManager
import android.app.PendingIntent
import android.content.Context
import android.content.Intent
import android.content.pm.PackageManager
import android.os.Build
import androidx.core.app.NotificationCompat
import androidx.core.app.NotificationManagerCompat
import androidx.core.content.ContextCompat
import ph.pacheck.app.PaCheckMobileActivity
import ph.pacheck.app.R

/**
 * Shows foreground On-Duty local notifications when a new street check opens nearby.
 */
class ScoutForegroundRadarNotifier(private val context: Context) {

  private val alertedRequestIds = mutableSetOf<Int>()

  private fun ensureNotificationChannel() {
    val channel = NotificationChannel(
      CHANNEL_ID,
      "Nearby Scout Checks",
      NotificationManager.IMPORTANCE_HIGH,
    ).apply {
      description = "Alerts while you are On Duty when a nearby street check opens."
    }
    val manager = context.getSystemService(Context.NOTIFICATION_SERVICE) as NotificationManager
    manager.createNotificationChannel(channel)
  }

  fun notifyNewNearbyChecks(nearbyRequests: List<NearbyOpenReconRequest>) {
    if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU) {
      val granted = ContextCompat.checkSelfPermission(
        context,
        Manifest.permission.POST_NOTIFICATIONS,
      ) == PackageManager.PERMISSION_GRANTED
      if (!granted) return
    }

    ensureNotificationChannel()
    val topRequest = nearbyRequests.firstOrNull { alertedRequestIds.add(it.reconRequestId) } ?: return

    val launchIntent = Intent(context, PaCheckMobileActivity::class.java).apply {
      flags = Intent.FLAG_ACTIVITY_SINGLE_TOP or Intent.FLAG_ACTIVITY_CLEAR_TOP
    }
    val pendingIntent = PendingIntent.getActivity(
      context,
      topRequest.reconRequestId,
      launchIntent,
      PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_IMMUTABLE,
    )

    val notification = NotificationCompat.Builder(context, CHANNEL_ID)
      .setSmallIcon(R.drawable.pacheck_pin_mark)
      .setContentTitle("Nearby street check (+${topRequest.scoutRewardPoints} pts)")
      .setContentText("${topRequest.locationName} • ${topRequest.distanceMeters}m away")
      .setPriority(NotificationCompat.PRIORITY_HIGH)
      .setAutoCancel(true)
      .setContentIntent(pendingIntent)
      .build()

    NotificationManagerCompat.from(context).notify(topRequest.reconRequestId, notification)
  }

  fun resetAlertedRequests() {
    alertedRequestIds.clear()
  }

  companion object {
    private const val CHANNEL_ID = "pacheck_scout_nearby_checks"
  }
}
