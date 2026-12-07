package ph.pacheck.app.data

import android.content.BroadcastReceiver
import android.content.Context
import android.content.Intent
import android.content.IntentFilter
import androidx.core.content.ContextCompat
import com.google.android.gms.auth.api.phone.SmsRetriever
import com.google.android.gms.common.api.CommonStatusCodes
import com.google.android.gms.common.api.Status

fun extractSixDigitOtpFromSmsMessage(smsMessageBody: String?): String? {
  if (smsMessageBody.isNullOrBlank()) return null
  val match = Regex("""\b(\d{6})\b""").find(smsMessageBody)
  return match?.groupValues?.getOrNull(1)
}

/**
 * Listens for a single incoming verification SMS via Android SMS Retriever API
 * without declaring READ_SMS or RECEIVE_SMS permissions.
 */
class AndroidSmsRetrieverBroadcastListener(
  private val context: Context,
  private val onSixDigitCodeReceived: (String) -> Unit,
) {
  private var isRegistered = false

  private val smsBroadcastReceiver = object : BroadcastReceiver() {
    override fun onReceive(receiverContext: Context?, intent: Intent?) {
      if (intent?.action != SmsRetriever.SMS_RETRIEVED_ACTION) return
      val extras = intent.extras ?: return
      @Suppress("DEPRECATION")
      val status = extras.get(SmsRetriever.EXTRA_STATUS) as? Status ?: return
      if (status.statusCode == CommonStatusCodes.SUCCESS) {
        @Suppress("DEPRECATION")
        val smsBody = extras.get(SmsRetriever.EXTRA_SMS_MESSAGE) as? String
        val otpCode = extractSixDigitOtpFromSmsMessage(smsBody)
        if (otpCode != null) {
          onSixDigitCodeReceived(otpCode)
        }
      }
    }
  }

  fun startListening() {
    if (!isRegistered) {
      val intentFilter = IntentFilter(SmsRetriever.SMS_RETRIEVED_ACTION)
      ContextCompat.registerReceiver(
        context,
        smsBroadcastReceiver,
        intentFilter,
        SmsRetriever.SEND_PERMISSION,
        null,
        ContextCompat.RECEIVER_EXPORTED,
      )
      isRegistered = true
    }
    SmsRetriever.getClient(context).startSmsRetriever()
  }

  fun stopListening() {
    if (isRegistered) {
      try {
        context.unregisterReceiver(smsBroadcastReceiver)
      } catch (_: IllegalArgumentException) {
        // Already unregistered.
      }
      isRegistered = false
    }
  }
}
