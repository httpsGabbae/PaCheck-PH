package ph.pacheck.app.ui.theme

import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Typography
import androidx.compose.material3.darkColorScheme
import androidx.compose.material3.lightColorScheme
import androidx.compose.runtime.Composable
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.TextStyle
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.sp

val PaCheckEmerald = Color(0xFF068457)
val PaCheckEmeraldDarkInk = Color(0xFF046844)
val PaCheckEmeraldLightContainer = Color(0xFFDDF3EA)
val PaCheckEmeraldOnLightContainer = Color(0xFF03452D)
val PaCheckEmeraldDarkContainer = Color(0xFF103929)
val PaCheckEmeraldOnDarkContainer = Color(0xFFA7F3D0)

val PaCheckObsidian = Color(0xFF111513)
val PaCheckCrispWhite = Color(0xFFFFFFFF)
val PaCheckLightSurfaceContainer = Color(0xFFF4F7F5)
val PaCheckLightSurfaceHigh = Color(0xFFE8EEEC)
val PaCheckDarkSurfaceContainer = Color(0xFF181F1C)
val PaCheckDarkSurfaceHigh = Color(0xFF222B27)

val PaCheckPrivateZoneAmber = Color(0xFFD97706)
val PaCheckRestrictedZoneRed = Color(0xFFC81E1E)

private val PaCheckLightColors = lightColorScheme(
  primary = PaCheckEmerald,
  onPrimary = PaCheckCrispWhite,
  primaryContainer = PaCheckEmeraldLightContainer,
  onPrimaryContainer = PaCheckEmeraldOnLightContainer,
  secondary = PaCheckObsidian,
  onSecondary = PaCheckCrispWhite,
  secondaryContainer = PaCheckLightSurfaceHigh,
  onSecondaryContainer = PaCheckObsidian,
  background = PaCheckCrispWhite,
  onBackground = PaCheckObsidian,
  surface = PaCheckCrispWhite,
  onSurface = PaCheckObsidian,
  surfaceVariant = PaCheckLightSurfaceContainer,
  onSurfaceVariant = Color(0xFF343D38),
  outline = Color(0x33111513),
  error = PaCheckRestrictedZoneRed,
  onError = PaCheckCrispWhite,
)

private val PaCheckDarkColors = darkColorScheme(
  primary = PaCheckEmerald,
  onPrimary = PaCheckCrispWhite,
  primaryContainer = PaCheckEmeraldDarkContainer,
  onPrimaryContainer = PaCheckEmeraldOnDarkContainer,
  secondary = PaCheckCrispWhite,
  onSecondary = PaCheckObsidian,
  secondaryContainer = PaCheckDarkSurfaceHigh,
  onSecondaryContainer = PaCheckCrispWhite,
  background = PaCheckObsidian,
  onBackground = PaCheckCrispWhite,
  surface = PaCheckObsidian,
  onSurface = PaCheckCrispWhite,
  surfaceVariant = PaCheckDarkSurfaceContainer,
  onSurfaceVariant = Color(0xFFD4DFD9),
  outline = Color(0x38FFFFFF),
  error = Color(0xFFEF4444),
  onError = PaCheckCrispWhite,
)

private val PaCheckTypography = Typography(
  headlineSmall = TextStyle(fontSize = 22.sp, lineHeight = 28.sp, fontWeight = FontWeight.Bold),
  titleLarge = TextStyle(fontSize = 18.sp, lineHeight = 24.sp, fontWeight = FontWeight.Bold),
  titleMedium = TextStyle(fontSize = 15.sp, lineHeight = 21.sp, fontWeight = FontWeight.SemiBold),
  bodyMedium = TextStyle(fontSize = 14.sp, lineHeight = 20.sp, fontWeight = FontWeight.Normal),
  bodySmall = TextStyle(fontSize = 12.sp, lineHeight = 17.sp, fontWeight = FontWeight.Normal),
  labelLarge = TextStyle(fontSize = 14.sp, lineHeight = 18.sp, fontWeight = FontWeight.SemiBold),
  labelMedium = TextStyle(fontSize = 12.sp, lineHeight = 16.sp, fontWeight = FontWeight.Medium),
)

@Composable
fun PaCheckMaterialTheme(
  isDarkTheme: Boolean,
  content: @Composable () -> Unit,
) {
  MaterialTheme(
    colorScheme = if (isDarkTheme) PaCheckDarkColors else PaCheckLightColors,
    typography = PaCheckTypography,
    content = content,
  )
}
