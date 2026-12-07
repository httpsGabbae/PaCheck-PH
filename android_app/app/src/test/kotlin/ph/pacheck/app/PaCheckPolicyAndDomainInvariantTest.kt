package ph.pacheck.app

import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Test
import ph.pacheck.app.data.PaCheckDomainHelpers
import ph.pacheck.app.data.extractSixDigitOtpFromSmsMessage
import java.io.File

class PaCheckPolicyAndDomainInvariantTest {

  @Test
  fun normalizesPhilippineMobileFormats() {
    assertEquals("09171110001", PaCheckDomainHelpers.normalizePhilippineMobileNumber("+63 917 111 0001"))
    assertEquals("09171110001", PaCheckDomainHelpers.normalizePhilippineMobileNumber("639171110001"))
    assertEquals("09171110001", PaCheckDomainHelpers.normalizePhilippineMobileNumber("0917-111-0001"))
    assertTrue(PaCheckDomainHelpers.isValidPhilippineMobileNumber("09171110001"))
    assertFalse(PaCheckDomainHelpers.isValidPhilippineMobileNumber("08171110001"))
    assertFalse(PaCheckDomainHelpers.isValidPhilippineMobileNumber("0917111"))

    // Exact website sanitizer behavior: supports "admin" (even with trailing space/caps) in Sign-in mode only.
    assertEquals("a", PaCheckDomainHelpers.sanitizeAuthMobileOrAdminInput("A", isRegisterMode = false))
    assertEquals("admin", PaCheckDomainHelpers.sanitizeAuthMobileOrAdminInput("Admin ", isRegisterMode = false))
    assertEquals("", PaCheckDomainHelpers.sanitizeAuthMobileOrAdminInput("admin", isRegisterMode = true))
    assertEquals("09171110001", PaCheckDomainHelpers.sanitizeAuthMobileOrAdminInput("0917-111-0001", isRegisterMode = false))
  }

  @Test
  fun extractsSixDigitOtpFromSmsRetrieverBody() {
    val sms = "Your PaCheck PH verification code is 482916. Valid for 5 mins. Never share this code.\nFa+9qCX9VSu"
    assertEquals("482916", extractSixDigitOtpFromSmsMessage(sms))
    assertNull(extractSixDigitOtpFromSmsMessage("No verification code here"))
  }

  @Test
  fun blocksPrivateIdentifiersInCheckNotes() {
    assertNull(PaCheckDomainHelpers.validatePublicCheckNote("Long queue outside main entrance?"))
    assertTrue(PaCheckDomainHelpers.validatePublicCheckNote("Check plate ABC 1234 outside") != null)
    assertTrue(PaCheckDomainHelpers.validatePublicCheckNote("Call me at 09171234567") != null)
    assertTrue(PaCheckDomainHelpers.validatePublicCheckNote("Look at Blk 4 Lot 12") != null)
    assertTrue(PaCheckDomainHelpers.validatePublicCheckNote("Check if my ex is there") != null)
  }

  @Test
  fun androidManifestOmitsForbiddenPermissions() {
    val manifestFile = locateAppFile("src/main/AndroidManifest.xml")
    val manifestText = manifestFile.readText()
    val forbiddenPermissions = listOf(
      "android.permission.RECORD_AUDIO",
      "android.permission.READ_SMS",
      "android.permission.RECEIVE_SMS",
      "android.permission.ACCESS_BACKGROUND_LOCATION",
      "android.permission.READ_MEDIA_VIDEO",
      "android.permission.READ_EXTERNAL_STORAGE",
    )
    for (permission in forbiddenPermissions) {
      assertFalse(
        "Forbidden permission $permission must never be declared in AndroidManifest.xml",
        manifestText.contains(permission),
      )
    }
  }

  @Test
  fun mobileUiContainsZeroLegalStatutesOrInAppCheckoutCopy() {
    val uiRoot = locateAppFile("src/main/kotlin/ph/pacheck/app/ui")
    val uiSourceFiles = uiRoot.walkTopDown().filter { it.isFile && it.extension == "kt" }.toList()
    assertTrue("Expected UI Kotlin files to verify", uiSourceFiles.size >= 6)

    val forbiddenUiTokens = listOf(
      "RA 10173",
      "RA 4200",
      "RA 10962",
      "RA 11967",
      "RA 11934",
      "NPC Circular",
      "BSP Circular",
      "Republic Act",
      "gcash_topup",
      "Buy Check Passes",
      "GCash QR",
    )
    for (sourceFile in uiSourceFiles) {
      val content = sourceFile.readText()
      for (forbidden in forbiddenUiTokens) {
        assertFalse(
          "Forbidden legal/checkout text '$forbidden' found in ${sourceFile.name}",
          content.contains(forbidden, ignoreCase = true),
        )
      }
    }
  }

  private fun locateAppFile(relativePath: String): File {
    val direct = File(relativePath)
    if (direct.exists()) return direct
    val fromRoot = File("app/$relativePath")
    if (fromRoot.exists()) return fromRoot
    throw AssertionError("Could not locate $relativePath from working dir ${File(".").absolutePath}")
  }
}
