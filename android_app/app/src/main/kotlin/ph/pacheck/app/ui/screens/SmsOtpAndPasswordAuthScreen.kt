package ph.pacheck.app.ui.screens

import androidx.compose.animation.AnimatedVisibility
import androidx.compose.animation.core.animateDpAsState
import androidx.compose.animation.core.animateFloatAsState
import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.offset
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.safeDrawingPadding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.BasicTextField
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.DarkMode
import androidx.compose.material.icons.filled.ExpandLess
import androidx.compose.material.icons.filled.ExpandMore
import androidx.compose.material.icons.filled.LightMode
import androidx.compose.material3.Button
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.Checkbox
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.DisposableEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.focus.onFocusChanged
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.SolidColor
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.text.TextStyle
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.input.PasswordVisualTransformation
import androidx.compose.ui.text.input.VisualTransformation
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import ph.pacheck.app.R
import ph.pacheck.app.data.AndroidSmsRetrieverBroadcastListener
import ph.pacheck.app.data.PaCheckDomainHelpers
import ph.pacheck.app.data.PaCheckUiState

/**
 * Matches the PaCheck PH website auth modal style:
 * centered card, morphing floating labels inside 13dp rounded fields, trailing Show/Hide
 * password toggle, "or" divider, outlined Create account switcher, "Need password help?",
 * full support for fixed "admin" + 09XXXXXXXXX login, plus optional 6-digit SMS code sign-in.
 */
@Composable
fun SmsOtpAndPasswordAuthScreen(
  uiState: PaCheckUiState,
  onToggleDarkTheme: (Boolean) -> Unit,
  onRequestSmsOtp: (mobileNumber: String) -> Unit,
  onVerifySmsOtp: (otpCode: String, displayName: String) -> Unit,
  onResetOtpChallenge: () -> Unit,
  onPasswordAuthSubmit: (isRegister: Boolean, mobileNumber: String, password: String, displayName: String) -> Unit,
) {
  val context = LocalContext.current

  // Default to website-style Password Sign In (so PH mobile numbers AND "admin" work immediately).
  var useSmsOtpMode by remember { mutableStateOf(false) }
  var isRegisterMode by remember { mutableStateOf(false) }
  var mobileOrAdminInput by remember { mutableStateOf("") }
  var passwordInput by remember { mutableStateOf("") }
  var confirmPasswordInput by remember { mutableStateOf("") }
  var showPasswordText by remember { mutableStateOf(false) }
  var displayNameInput by remember { mutableStateOf("") }
  var otpCodeInput by remember { mutableStateOf("") }
  var agreedToCommunityRules by remember { mutableStateOf(uiState.hasAcceptedCommunityGuidelines) }
  var showPasswordHelp by remember { mutableStateOf(false) }
  var localFormValidationError by remember { mutableStateOf<String?>(null) }

  DisposableEffect(uiState.activeOtpChallenge?.challengeId) {
    val activeChallenge = uiState.activeOtpChallenge
    if (activeChallenge != null) {
      val listener = AndroidSmsRetrieverBroadcastListener(context) { autoDetectedCode ->
        otpCodeInput = autoDetectedCode
      }
      listener.startListening()
      onDispose { listener.stopListening() }
    } else {
      onDispose { }
    }
  }

  val backdropBrush = if (uiState.isDarkTheme) {
    Brush.verticalGradient(listOf(Color(0xFF0A0E0C), Color(0xFF111815), Color(0xFF0C100E)))
  } else {
    Brush.verticalGradient(listOf(Color(0xFFEBF2EE), Color(0xFFF5F8F6), Color(0xFFE6EFEA)))
  }
  val cardSurfaceColor = if (uiState.isDarkTheme) Color(0xFF161D1A) else Color(0xFFFFFFFF)
  val cardBorderColor = if (uiState.isDarkTheme) Color(0x24FFFFFF) else Color(0x1C111513)

  val visibleErrorMessage = localFormValidationError ?: uiState.errorBannerMessage

  Box(
    modifier = Modifier
      .fillMaxSize()
      .background(backdropBrush)
      .safeDrawingPadding()
      .imePadding(),
  ) {
    Column(
      modifier = Modifier
        .fillMaxSize()
        .verticalScroll(rememberScrollState())
        .padding(horizontal = 18.dp, vertical = 22.dp),
      verticalArrangement = Arrangement.Center,
      horizontalAlignment = Alignment.CenterHorizontally,
    ) {
      Surface(
        shape = RoundedCornerShape(20.dp),
        color = cardSurfaceColor,
        border = BorderStroke(1.dp, cardBorderColor),
        shadowElevation = if (uiState.isDarkTheme) 12.dp else 8.dp,
        modifier = Modifier.fillMaxWidth(),
      ) {
        Column(
          modifier = Modifier.padding(horizontal = 22.dp, vertical = 20.dp),
          verticalArrangement = Arrangement.spacedBy(13.dp),
        ) {
          // Header row: PaCheck PH logo left + Light/Dark theme switch right
          Row(
            modifier = Modifier.fillMaxWidth(),
            verticalAlignment = Alignment.CenterVertically,
            horizontalArrangement = Arrangement.SpaceBetween,
          ) {
            Image(
              painter = painterResource(
                id = if (uiState.isDarkTheme) R.drawable.pacheck_logo_dark_surface else R.drawable.pacheck_logo_light_surface,
              ),
              contentDescription = "PaCheck PH",
              contentScale = ContentScale.Fit,
              alignment = Alignment.CenterStart,
              modifier = Modifier.height(34.dp),
            )
            Surface(
              shape = CircleShape,
              color = MaterialTheme.colorScheme.surfaceVariant,
            ) {
              IconButton(
                onClick = { onToggleDarkTheme(!uiState.isDarkTheme) },
                modifier = Modifier.size(38.dp),
              ) {
                Icon(
                  imageVector = if (uiState.isDarkTheme) Icons.Default.LightMode else Icons.Default.DarkMode,
                  contentDescription = "Switch theme",
                  tint = MaterialTheme.colorScheme.onSurfaceVariant,
                  modifier = Modifier.size(19.dp),
                )
              }
            }
          }

          // Website-style left-aligned heading + subtitle
          Column(verticalArrangement = Arrangement.spacedBy(4.dp)) {
            Text(
              text = when {
                useSmsOtpMode -> "Sign in with SMS code"
                isRegisterMode -> "Create your PaCheck PH account"
                else -> "Sign in to PaCheck PH"
              },
              style = MaterialTheme.typography.headlineSmall.copy(fontSize = 22.sp, fontWeight = FontWeight.Bold),
              color = MaterialTheme.colorScheme.onSurface,
            )
            Text(
              text = when {
                useSmsOtpMode -> "We'll send a 6-digit code to your Philippine mobile number."
                isRegisterMode -> "New accounts start with 3 free Check Passes."
                else -> "Enter your Philippine mobile number to access the live street map."
              },
              style = MaterialTheme.typography.bodyMedium,
              color = MaterialTheme.colorScheme.onSurfaceVariant,
            )
          }

          if (!uiState.statusBannerMessage.isNullOrBlank()) {
            Surface(
              color = MaterialTheme.colorScheme.primaryContainer,
              shape = RoundedCornerShape(12.dp),
              modifier = Modifier.fillMaxWidth(),
            ) {
              Text(
                text = uiState.statusBannerMessage,
                color = MaterialTheme.colorScheme.onPrimaryContainer,
                style = MaterialTheme.typography.bodySmall,
                modifier = Modifier.padding(horizontal = 12.dp, vertical = 10.dp),
              )
            }
          }

          if (!useSmsOtpMode) {
            // === WEBSITE-STYLE PASSWORD SIGN IN / CREATE ACCOUNT ===
            if (isRegisterMode) {
              WebsiteMorphTextField(
                value = displayNameInput,
                onValueChange = {
                  localFormValidationError = null
                  displayNameInput = it.take(60)
                },
                label = "Display name",
                enabled = !uiState.isBusy,
              )
            }

            WebsiteMorphTextField(
              value = mobileOrAdminInput,
              onValueChange = { raw ->
                localFormValidationError = null
                mobileOrAdminInput = PaCheckDomainHelpers.sanitizeAuthMobileOrAdminInput(raw, isRegisterMode)
              },
              label = "PH mobile number (09XXXXXXXXX)",
              keyboardType = if (isRegisterMode) KeyboardType.Number else KeyboardType.Text,
              enabled = !uiState.isBusy,
            )

            WebsiteMorphTextField(
              value = passwordInput,
              onValueChange = {
                localFormValidationError = null
                passwordInput = it
              },
              label = "Password",
              isPassword = true,
              showPassword = showPasswordText,
              trailingActionLabel = if (showPasswordText) "Hide" else "Show",
              onTrailingActionClick = { showPasswordText = !showPasswordText },
              enabled = !uiState.isBusy,
            )

            if (isRegisterMode) {
              WebsiteMorphTextField(
                value = confirmPasswordInput,
                onValueChange = {
                  localFormValidationError = null
                  confirmPasswordInput = it
                },
                label = "Confirm password",
                isPassword = true,
                showPassword = showPasswordText,
                enabled = !uiState.isBusy,
              )

              Surface(
                shape = RoundedCornerShape(12.dp),
                color = MaterialTheme.colorScheme.surfaceVariant,
                border = BorderStroke(1.dp, cardBorderColor),
                modifier = Modifier.fillMaxWidth(),
              ) {
                Row(
                  verticalAlignment = Alignment.CenterVertically,
                  modifier = Modifier
                    .fillMaxWidth()
                    .clickable { agreedToCommunityRules = !agreedToCommunityRules }
                    .padding(horizontal = 8.dp, vertical = 8.dp),
                ) {
                  Checkbox(
                    checked = agreedToCommunityRules,
                    onCheckedChange = { agreedToCommunityRules = it },
                  )
                  Text(
                    text = "I agree to public-street filming only, silent 3-second clips, automatic face blur, and 24-hour deletion.",
                    style = MaterialTheme.typography.bodySmall,
                    color = MaterialTheme.colorScheme.onSurfaceVariant,
                  )
                }
              }
            }

            if (!visibleErrorMessage.isNullOrBlank()) {
              InlineAuthErrorBanner(visibleErrorMessage)
            }

            Button(
              onClick = {
                if (isRegisterMode && passwordInput != confirmPasswordInput) {
                  localFormValidationError = "Passwords do not match."
                  return@Button
                }
                localFormValidationError = null
                onPasswordAuthSubmit(isRegisterMode, mobileOrAdminInput, passwordInput, displayNameInput)
              },
              enabled = !uiState.isBusy && (!isRegisterMode || agreedToCommunityRules),
              shape = RoundedCornerShape(13.dp),
              colors = ButtonDefaults.buttonColors(containerColor = MaterialTheme.colorScheme.primary),
              modifier = Modifier
                .fillMaxWidth()
                .height(48.dp),
            ) {
              if (uiState.isBusy) {
                CircularProgressIndicator(
                  modifier = Modifier.size(20.dp),
                  strokeWidth = 2.dp,
                  color = MaterialTheme.colorScheme.onPrimary,
                )
              } else {
                Text(
                  text = if (isRegisterMode) "Create account (3 free passes)" else "Sign in",
                  fontSize = 15.sp,
                  fontWeight = FontWeight.SemiBold,
                )
              }
            }

            // Website-style "─── or ───" divider
            Row(
              modifier = Modifier.fillMaxWidth(),
              verticalAlignment = Alignment.CenterVertically,
              horizontalArrangement = Arrangement.spacedBy(12.dp),
            ) {
              HorizontalDivider(modifier = Modifier.weight(1f), color = cardBorderColor)
              Text("or", style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
              HorizontalDivider(modifier = Modifier.weight(1f), color = cardBorderColor)
            }

            // Website-style outlined mode switch button
            OutlinedButton(
              onClick = {
                localFormValidationError = null
                isRegisterMode = !isRegisterMode
                mobileOrAdminInput = PaCheckDomainHelpers.sanitizeAuthMobileOrAdminInput(mobileOrAdminInput, isRegisterMode)
                confirmPasswordInput = ""
              },
              shape = RoundedCornerShape(13.dp),
              border = BorderStroke(1.dp, MaterialTheme.colorScheme.outline),
              modifier = Modifier
                .fillMaxWidth()
                .height(46.dp),
            ) {
              Text(
                text = if (isRegisterMode) "Back to Sign in" else "Create account",
                fontWeight = FontWeight.SemiBold,
                color = MaterialTheme.colorScheme.onSurface,
              )
            }

            // Optional SMS OTP switch + "Need password help?" disclosure (matching website)
            Row(
              modifier = Modifier.fillMaxWidth(),
              horizontalArrangement = Arrangement.SpaceBetween,
              verticalAlignment = Alignment.CenterVertically,
            ) {
              if (!isRegisterMode) {
                Row(
                  verticalAlignment = Alignment.CenterVertically,
                  modifier = Modifier
                    .clip(RoundedCornerShape(8.dp))
                    .clickable { showPasswordHelp = !showPasswordHelp }
                    .padding(vertical = 4.dp, horizontal = 2.dp),
                ) {
                  Text(
                    text = "Need password help?",
                    style = MaterialTheme.typography.bodySmall,
                    color = MaterialTheme.colorScheme.onSurfaceVariant,
                  )
                  Icon(
                    imageVector = if (showPasswordHelp) Icons.Default.ExpandLess else Icons.Default.ExpandMore,
                    contentDescription = null,
                    tint = MaterialTheme.colorScheme.onSurfaceVariant,
                    modifier = Modifier.size(16.dp),
                  )
                }
              } else {
                Spacer(modifier = Modifier.size(1.dp))
              }

              TextButton(
                onClick = {
                  localFormValidationError = null
                  useSmsOtpMode = true
                  mobileOrAdminInput = PaCheckDomainHelpers.normalizePhilippineMobileNumber(mobileOrAdminInput)
                },
              ) {
                Text("Use SMS code", style = MaterialTheme.typography.labelMedium)
              }
            }

            AnimatedVisibility(visible = !isRegisterMode && showPasswordHelp) {
              Text(
                text = "Contact your PaCheck PH Ops Admin for account recovery, or update your password anytime inside Account settings after signing in.",
                style = MaterialTheme.typography.bodySmall,
                color = MaterialTheme.colorScheme.onSurfaceVariant,
              )
            }
          } else {
            // === OPTIONAL 6-DIGIT SMS OTP SIGN IN ===
            val activeChallenge = uiState.activeOtpChallenge
            WebsiteMorphTextField(
              value = mobileOrAdminInput,
              onValueChange = {
                localFormValidationError = null
                mobileOrAdminInput = PaCheckDomainHelpers.normalizePhilippineMobileNumber(it)
              },
              label = "PH mobile number (09XXXXXXXXX)",
              keyboardType = KeyboardType.Number,
              enabled = activeChallenge == null && !uiState.isBusy,
            )

            if (activeChallenge == null) {
              Surface(
                shape = RoundedCornerShape(12.dp),
                color = MaterialTheme.colorScheme.surfaceVariant,
                border = BorderStroke(1.dp, cardBorderColor),
                modifier = Modifier.fillMaxWidth(),
              ) {
                Row(
                  verticalAlignment = Alignment.CenterVertically,
                  modifier = Modifier
                    .fillMaxWidth()
                    .clickable { agreedToCommunityRules = !agreedToCommunityRules }
                    .padding(horizontal = 8.dp, vertical = 8.dp),
                ) {
                  Checkbox(
                    checked = agreedToCommunityRules,
                    onCheckedChange = { agreedToCommunityRules = it },
                  )
                  Text(
                    text = "I agree to public-street filming only, silent 3-second clips, and automatic face blur.",
                    style = MaterialTheme.typography.bodySmall,
                    color = MaterialTheme.colorScheme.onSurfaceVariant,
                  )
                }
              }

              if (!visibleErrorMessage.isNullOrBlank()) {
                InlineAuthErrorBanner(visibleErrorMessage)
              }

              Button(
                onClick = { onRequestSmsOtp(mobileOrAdminInput) },
                enabled = !uiState.isBusy && agreedToCommunityRules && mobileOrAdminInput.length == 11,
                shape = RoundedCornerShape(13.dp),
                modifier = Modifier
                  .fillMaxWidth()
                  .height(48.dp),
              ) {
                if (uiState.isBusy) {
                  CircularProgressIndicator(modifier = Modifier.size(20.dp), strokeWidth = 2.dp, color = MaterialTheme.colorScheme.onPrimary)
                } else {
                  Text("Send 6-Digit SMS Code", fontSize = 15.sp, fontWeight = FontWeight.SemiBold)
                }
              }
            } else {
              Text(
                text = "Enter the 6-digit code sent to ${activeChallenge.mobileNumber}. SMS auto-fill is active.",
                style = MaterialTheme.typography.bodySmall,
                color = MaterialTheme.colorScheme.onSurfaceVariant,
              )

              if (!activeChallenge.devPreviewOtpCode.isNullOrBlank()) {
                OutlinedButton(
                  onClick = { otpCodeInput = activeChallenge.devPreviewOtpCode },
                  shape = RoundedCornerShape(13.dp),
                  modifier = Modifier.fillMaxWidth(),
                ) {
                  Text("Auto-fill Local Code (${activeChallenge.devPreviewOtpCode})")
                }
              }

              WebsiteMorphTextField(
                value = otpCodeInput,
                onValueChange = { otpCodeInput = it.filter(Char::isDigit).take(6) },
                label = "6-digit verification code",
                keyboardType = KeyboardType.Number,
                enabled = !uiState.isBusy,
              )

              if (!activeChallenge.accountExists) {
                WebsiteMorphTextField(
                  value = displayNameInput,
                  onValueChange = { displayNameInput = it.take(60) },
                  label = "Display name",
                  enabled = !uiState.isBusy,
                )
              }

              if (!visibleErrorMessage.isNullOrBlank()) {
                InlineAuthErrorBanner(visibleErrorMessage)
              }

              Button(
                onClick = { onVerifySmsOtp(otpCodeInput, displayNameInput) },
                enabled = !uiState.isBusy && otpCodeInput.length == 6,
                shape = RoundedCornerShape(13.dp),
                modifier = Modifier
                  .fillMaxWidth()
                  .height(48.dp),
              ) {
                if (uiState.isBusy) {
                  CircularProgressIndicator(modifier = Modifier.size(20.dp), strokeWidth = 2.dp, color = MaterialTheme.colorScheme.onPrimary)
                } else {
                  Text(if (activeChallenge.accountExists) "Verify & Sign in" else "Verify & Create account")
                }
              }

              Row(
                modifier = Modifier.fillMaxWidth(),
                horizontalArrangement = Arrangement.SpaceBetween,
              ) {
                TextButton(onClick = {
                  otpCodeInput = ""
                  onResetOtpChallenge()
                }) {
                  Text("Change number")
                }
                TextButton(
                  onClick = { onRequestSmsOtp(activeChallenge.mobileNumber) },
                  enabled = uiState.otpResendCooldownSeconds == 0 && !uiState.isBusy,
                ) {
                  Text(
                    if (uiState.otpResendCooldownSeconds > 0) "Resend in ${uiState.otpResendCooldownSeconds}s" else "Resend code",
                  )
                }
              }
            }

            Row(
              modifier = Modifier.fillMaxWidth(),
              verticalAlignment = Alignment.CenterVertically,
              horizontalArrangement = Arrangement.spacedBy(12.dp),
            ) {
              HorizontalDivider(modifier = Modifier.weight(1f), color = cardBorderColor)
              Text("or", style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
              HorizontalDivider(modifier = Modifier.weight(1f), color = cardBorderColor)
            }

            OutlinedButton(
              onClick = {
                localFormValidationError = null
                otpCodeInput = ""
                onResetOtpChallenge()
                useSmsOtpMode = false
              },
              shape = RoundedCornerShape(13.dp),
              border = BorderStroke(1.dp, MaterialTheme.colorScheme.outline),
              modifier = Modifier
                .fillMaxWidth()
                .height(46.dp),
            ) {
              Text("Back to Password Sign in", fontWeight = FontWeight.SemiBold, color = MaterialTheme.colorScheme.onSurface)
            }
          }
        }
      }

      Spacer(modifier = Modifier.height(14.dp))
      Text(
        text = "Public streets only • Silent 3-second clips • Faces blurred automatically",
        style = MaterialTheme.typography.bodySmall,
        color = MaterialTheme.colorScheme.onSurfaceVariant,
      )
    }
  }
}

@Composable
private fun InlineAuthErrorBanner(message: String) {
  Surface(
    color = MaterialTheme.colorScheme.error.copy(alpha = 0.13f),
    shape = RoundedCornerShape(12.dp),
    modifier = Modifier.fillMaxWidth(),
  ) {
    Text(
      text = message,
      color = MaterialTheme.colorScheme.error,
      style = MaterialTheme.typography.bodySmall,
      modifier = Modifier.padding(horizontal = 12.dp, vertical = 10.dp),
    )
  }
}

/**
 * Replicates the PaCheck PH website `.morph_field_group` input:
 * clean 13dp rounded field where the transparent label morphs smoothly upward inside the top
 * of the input on focus or fill (no floating border cutout box).
 */
@Composable
private fun WebsiteMorphTextField(
  value: String,
  onValueChange: (String) -> Unit,
  label: String,
  keyboardType: KeyboardType = KeyboardType.Text,
  isPassword: Boolean = false,
  showPassword: Boolean = false,
  trailingActionLabel: String? = null,
  onTrailingActionClick: (() -> Unit)? = null,
  enabled: Boolean = true,
) {
  var isFocused by remember { mutableStateOf(false) }
  val isLabelLifted = isFocused || value.isNotEmpty()
  val labelOffsetY by animateDpAsState(targetValue = if (isLabelLifted) 7.dp else 17.dp, label = "morphLabelY")
  val labelFontSize by animateFloatAsState(targetValue = if (isLabelLifted) 11f else 14.5f, label = "morphLabelSize")

  val borderColor = when {
    isFocused -> MaterialTheme.colorScheme.primary
    else -> MaterialTheme.colorScheme.outline
  }
  val borderWidth = if (isFocused) 1.8.dp else 1.2.dp

  Box(
    modifier = Modifier
      .fillMaxWidth()
      .height(54.dp)
      .clip(RoundedCornerShape(13.dp))
      .background(MaterialTheme.colorScheme.surface)
      .border(width = borderWidth, color = borderColor, shape = RoundedCornerShape(13.dp)),
  ) {
    Text(
      text = label,
      fontSize = labelFontSize.sp,
      fontWeight = if (isLabelLifted) FontWeight.SemiBold else FontWeight.Normal,
      color = if (isFocused) MaterialTheme.colorScheme.primary else MaterialTheme.colorScheme.onSurfaceVariant,
      maxLines = 1,
      modifier = Modifier
        .padding(start = 14.dp, end = if (trailingActionLabel != null) 64.dp else 14.dp)
        .offset(y = labelOffsetY),
    )

    BasicTextField(
      value = value,
      onValueChange = onValueChange,
      enabled = enabled,
      singleLine = true,
      textStyle = TextStyle(
        color = MaterialTheme.colorScheme.onSurface,
        fontSize = 15.sp,
        fontWeight = FontWeight.Medium,
      ),
      cursorBrush = SolidColor(MaterialTheme.colorScheme.primary),
      keyboardOptions = KeyboardOptions(
        keyboardType = if (isPassword && !showPassword) KeyboardType.Password else keyboardType,
        autoCorrectEnabled = false,
      ),
      visualTransformation = if (isPassword && !showPassword) PasswordVisualTransformation() else VisualTransformation.None,
      modifier = Modifier
        .fillMaxSize()
        .onFocusChanged { isFocused = it.isFocused }
        .padding(
          start = 14.dp,
          end = if (trailingActionLabel != null) 64.dp else 14.dp,
          top = 24.dp,
          bottom = 6.dp,
        ),
    )

    if (trailingActionLabel != null && onTrailingActionClick != null) {
      Text(
        text = trailingActionLabel,
        style = MaterialTheme.typography.labelMedium,
        fontWeight = FontWeight.SemiBold,
        color = MaterialTheme.colorScheme.onSurfaceVariant,
        modifier = Modifier
          .align(Alignment.CenterEnd)
          .padding(end = 10.dp)
          .clip(RoundedCornerShape(8.dp))
          .clickable(enabled = enabled, onClick = onTrailingActionClick)
          .padding(horizontal = 8.dp, vertical = 6.dp),
      )
    }
  }
}
