package ph.pacheck.app.ui.screens

import android.Manifest
import android.content.Context
import android.content.pm.PackageManager
import android.graphics.RectF
import android.hardware.Sensor
import android.hardware.SensorEvent
import android.hardware.SensorEventListener
import android.hardware.SensorManager
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.camera.core.CameraSelector
import androidx.camera.core.ImageAnalysis
import androidx.camera.core.Preview
import androidx.camera.lifecycle.ProcessCameraProvider
import androidx.camera.video.FileOutputOptions
import androidx.camera.video.Quality
import androidx.camera.video.QualitySelector
import androidx.camera.video.Recorder
import androidx.camera.video.Recording
import androidx.camera.video.VideoCapture
import androidx.camera.video.VideoRecordEvent
import androidx.camera.view.PreviewView
import androidx.compose.foundation.Canvas
import androidx.compose.foundation.background
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.safeDrawingPadding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.Close
import androidx.compose.material.icons.filled.FiberManualRecord
import androidx.compose.material.icons.filled.Shield
import androidx.compose.material3.Button
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.FilterChip
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.DisposableEffect
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableFloatStateOf
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateListOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.geometry.CornerRadius
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.geometry.Size
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.unit.dp
import androidx.compose.ui.viewinterop.AndroidView
import androidx.core.content.ContextCompat
import androidx.lifecycle.compose.LocalLifecycleOwner
import com.google.mlkit.vision.common.InputImage
import com.google.mlkit.vision.face.FaceDetection
import com.google.mlkit.vision.face.FaceDetectorOptions
import kotlinx.coroutines.delay
import kotlinx.coroutines.launch
import ph.pacheck.app.data.CameraRecordingTarget
import ph.pacheck.app.data.OnDeviceFaceBlurMp4Processor
import ph.pacheck.app.data.PaCheckDomainHelpers
import ph.pacheck.app.data.TimestampedNormalizedFaces
import java.io.File
import java.util.concurrent.Executors
import kotlin.math.abs
import kotlin.math.roundToInt

/**
 * Live-only 3.5-second silent CameraX studio:
 * - Zero audio capture (RECORD_AUDIO omitted from manifest and audio never enabled on Recorder)
 * - No gallery picker
 * - Live ML Kit face tracking + Media3 Transformer on-device face blur baked into MP4 before upload
 * - Gyroscope pan delta + low-light check + 1-tap "Guard asked me to stop" zero-penalty cancel
 */
@Composable
fun SilentThreeSecondCameraScreen(
  target: CameraRecordingTarget,
  isUploading: Boolean,
  onUploadReadyBlurredMp4: (orientationDeltaDegrees: Int, quickVerdict: String, blurredMp4File: File) -> Unit,
  onGuardAskedToStop: () -> Unit,
  onClose: () -> Unit,
) {
  val context = LocalContext.current
  val lifecycleOwner = LocalLifecycleOwner.current
  val coroutineScope = rememberCoroutineScope()

  var hasCameraPermission by remember {
    mutableStateOf(ContextCompat.checkSelfPermission(context, Manifest.permission.CAMERA) == PackageManager.PERMISSION_GRANTED)
  }
  val cameraPermissionLauncher = rememberLauncherForActivityResult(
    contract = ActivityResultContracts.RequestPermission(),
  ) { granted ->
    hasCameraPermission = granted
  }

  LaunchedEffect(Unit) {
    if (!hasCameraPermission) {
      cameraPermissionLauncher.launch(Manifest.permission.CAMERA)
    }
  }

  val categoryVerdicts = remember(target.assignment.reconTag) {
    PaCheckDomainHelpers.quickVerdictsForTag(target.assignment.reconTag)
  }
  var selectedQuickVerdict by remember(target.assignment.reconRequestId) {
    mutableStateOf(categoryVerdicts.first())
  }

  var isRecording by remember { mutableStateOf(false) }
  var isBakingBlur by remember { mutableStateOf(false) }
  var secondsRemaining by remember { mutableFloatStateOf(3.5f) }
  var isLensTooDark by remember { mutableStateOf(false) }
  var cameraErrorMessage by remember { mutableStateOf<String?>(null) }
  var liveFaceBoxes by remember { mutableStateOf<List<RectF>>(emptyList()) }
  var recordedHeadingDeltaDegrees by remember { mutableIntStateOf(0) }

  val recordedFaceTimeline = remember { mutableStateListOf<TimestampedNormalizedFaces>() }
  var recordingStartedAtMs by remember { mutableStateOf(0L) }
  var activeRecording by remember { mutableStateOf<Recording?>(null) }
  var boundVideoCapture by remember { mutableStateOf<VideoCapture<Recorder>?>(null) }

  // Track subtle phone pan rotation via gyroscope/rotation vector while recording.
  DisposableEffect(isRecording) {
    if (!isRecording) {
      onDispose { }
    } else {
      val sensorManager = context.getSystemService(Context.SENSOR_SERVICE) as SensorManager
      val rotationSensor = sensorManager.getDefaultSensor(Sensor.TYPE_ROTATION_VECTOR)
      var baselineAzimuthDeg: Float? = null
      var maxDeltaDeg = 0f
      val rotationMatrix = FloatArray(9)
      val orientationAngles = FloatArray(3)

      val listener = object : SensorEventListener {
        override fun onSensorChanged(event: SensorEvent) {
          SensorManager.getRotationMatrixFromVector(rotationMatrix, event.values)
          SensorManager.getOrientation(rotationMatrix, orientationAngles)
          val azimuthDeg = Math.toDegrees(orientationAngles[0].toDouble()).toFloat()
          val base = baselineAzimuthDeg ?: azimuthDeg.also { baselineAzimuthDeg = it }
          val delta = abs(azimuthDeg - base).let { raw -> if (raw > 180f) 360f - raw else raw }
          if (delta > maxDeltaDeg) {
            maxDeltaDeg = delta
            recordedHeadingDeltaDegrees = maxDeltaDeg.roundToInt()
          }
        }
        override fun onAccuracyChanged(sensor: Sensor?, accuracy: Int) = Unit
      }

      if (rotationSensor != null) {
        sensorManager.registerListener(listener, rotationSensor, SensorManager.SENSOR_DELAY_UI)
      }
      onDispose {
        if (rotationSensor != null) {
          sensorManager.unregisterListener(listener)
        }
      }
    }
  }

  val blurProcessor = remember(context) { OnDeviceFaceBlurMp4Processor(context) }

  Box(
    modifier = Modifier
      .fillMaxSize()
      .background(Color(0xFF0C0F0E))
      .safeDrawingPadding(),
  ) {
    if (!hasCameraPermission) {
      Column(
        modifier = Modifier
          .align(Alignment.Center)
          .padding(24.dp),
        horizontalAlignment = Alignment.CenterHorizontally,
        verticalArrangement = Arrangement.spacedBy(12.dp),
      ) {
        Text("Camera access needed", style = MaterialTheme.typography.titleLarge, color = Color.White)
        Text(
          "PaCheck PH uses your camera only for live 3-second silent street clips. Audio is never recorded.",
          style = MaterialTheme.typography.bodyMedium,
          color = Color(0xFFD4DFD9),
        )
        Button(onClick = { cameraPermissionLauncher.launch(Manifest.permission.CAMERA) }) {
          Text("Allow Camera")
        }
        OutlinedButton(onClick = onClose) {
          Text("Go Back", color = Color.White)
        }
      }
      return@Box
    }

    val analyzerExecutor = remember { Executors.newSingleThreadExecutor() }
    val faceDetector = remember {
      FaceDetection.getClient(
        FaceDetectorOptions.Builder()
          .setPerformanceMode(FaceDetectorOptions.PERFORMANCE_MODE_FAST)
          .build(),
      )
    }

    DisposableEffect(Unit) {
      onDispose {
        activeRecording?.stop()
        faceDetector.close()
        analyzerExecutor.shutdown()
      }
    }

    AndroidView(
      modifier = Modifier.fillMaxSize(),
      factory = { ctx ->
        val previewView = PreviewView(ctx).apply {
          scaleType = PreviewView.ScaleType.FILL_CENTER
        }
        val cameraProviderFuture = ProcessCameraProvider.getInstance(ctx)
        cameraProviderFuture.addListener({
          try {
            val cameraProvider = cameraProviderFuture.get()
            val preview = Preview.Builder().build().also {
              it.surfaceProvider = previewView.surfaceProvider
            }

            val recorder = Recorder.Builder()
              .setQualitySelector(QualitySelector.from(Quality.SD))
              .build()
            val videoCapture = VideoCapture.withOutput(recorder)
            boundVideoCapture = videoCapture

            val imageAnalysis = ImageAnalysis.Builder()
              .setBackpressureStrategy(ImageAnalysis.STRATEGY_KEEP_ONLY_LATEST)
              .build()

            imageAnalysis.setAnalyzer(analyzerExecutor) { imageProxy ->
              val mediaImage = imageProxy.image
              if (mediaImage != null) {
                // Quick average Y-plane luminance check to catch covered lenses.
                val yBuffer = imageProxy.planes[0].buffer
                val sampleStep = (yBuffer.remaining() / 64).coerceAtLeast(1)
                var totalLuma = 0L
                var sampleCount = 0
                var index = 0
                while (index < yBuffer.remaining()) {
                  totalLuma += (yBuffer.get(index).toInt() and 0xFF)
                  sampleCount++
                  index += sampleStep
                }
                val avgLuma = if (sampleCount > 0) totalLuma / sampleCount else 128L
                isLensTooDark = avgLuma < 18L

                val rotation = imageProxy.imageInfo.rotationDegrees
                val inputImage = InputImage.fromMediaImage(mediaImage, rotation)
                val frameW = if (rotation == 90 || rotation == 270) imageProxy.height.toFloat() else imageProxy.width.toFloat()
                val frameH = if (rotation == 90 || rotation == 270) imageProxy.width.toFloat() else imageProxy.height.toFloat()

                faceDetector.process(inputImage)
                  .addOnSuccessListener { faces ->
                    val normalized = faces.map { face ->
                      val b = face.boundingBox
                      RectF(
                        (b.left / frameW).coerceIn(0f, 1f),
                        (b.top / frameH).coerceIn(0f, 1f),
                        (b.right / frameW).coerceIn(0f, 1f),
                        (b.bottom / frameH).coerceIn(0f, 1f),
                      )
                    }
                    liveFaceBoxes = normalized
                    if (isRecording && recordingStartedAtMs > 0L) {
                      recordedFaceTimeline.add(
                        TimestampedNormalizedFaces(
                          elapsedMs = System.currentTimeMillis() - recordingStartedAtMs,
                          normalizedBoxes = normalized,
                        ),
                      )
                    }
                  }
                  .addOnCompleteListener { imageProxy.close() }
              } else {
                imageProxy.close()
              }
            }

            cameraProvider.unbindAll()
            cameraProvider.bindToLifecycle(
              lifecycleOwner,
              CameraSelector.DEFAULT_BACK_CAMERA,
              preview,
              videoCapture,
              imageAnalysis,
            )
          } catch (bindError: Exception) {
            cameraErrorMessage = "Could not start camera preview: ${bindError.message}"
          }
        }, ContextCompat.getMainExecutor(ctx))
        previewView
      },
    )

    // Live frosted face privacy boxes overlaid on the viewfinder
    Canvas(modifier = Modifier.fillMaxSize()) {
      for (box in liveFaceBoxes) {
        val left = box.left * size.width
        val top = box.top * size.height
        val width = (box.right - box.left) * size.width
        val height = (box.bottom - box.top) * size.height
        drawRoundRect(
          color = Color(0xCC111513),
          topLeft = Offset(left, top),
          size = Size(width, height),
          cornerRadius = CornerRadius(20f, 20f),
        )
      }
    }

    // Top studio bar
    Column(
      modifier = Modifier
        .fillMaxWidth()
        .padding(14.dp),
      verticalArrangement = Arrangement.spacedBy(8.dp),
    ) {
      Row(
        verticalAlignment = Alignment.CenterVertically,
        modifier = Modifier.fillMaxWidth(),
      ) {
        Surface(
          color = Color(0xCC111513),
          shape = RoundedCornerShape(14.dp),
          modifier = Modifier.weight(1f),
        ) {
          Column(modifier = Modifier.padding(horizontal = 12.dp, vertical = 8.dp)) {
            Text(
              text = target.assignment.locationName,
              style = MaterialTheme.typography.titleMedium,
              color = Color.White,
              maxLines = 1,
            )
            Text(
              text = "Silent 3s video • Faces blurred on your phone",
              style = MaterialTheme.typography.bodySmall,
              color = Color(0xFFA7F3D0),
            )
          }
        }
        Spacer(modifier = Modifier.size(8.dp))
        Surface(color = Color(0xCC111513), shape = CircleShape) {
          IconButton(onClick = onClose, enabled = !isRecording && !isBakingBlur && !isUploading) {
            Icon(Icons.Default.Close, contentDescription = "Close camera", tint = Color.White)
          }
        }
      }

      if (isLensTooDark) {
        Surface(color = Color(0xDDC81E1E), shape = RoundedCornerShape(12.dp)) {
          Text(
            text = "Scene looks too dark or covered — aim toward the open street.",
            color = Color.White,
            style = MaterialTheme.typography.bodySmall,
            modifier = Modifier.padding(horizontal = 12.dp, vertical = 8.dp),
          )
        }
      }

      if (cameraErrorMessage != null) {
        Surface(color = Color(0xDDC81E1E), shape = RoundedCornerShape(12.dp)) {
          Text(
            text = cameraErrorMessage ?: "",
            color = Color.White,
            style = MaterialTheme.typography.bodySmall,
            modifier = Modifier.padding(horizontal = 12.dp, vertical = 8.dp),
          )
        }
      }
    }

    // Bottom verdict selector, 3.5s record shutter, and zero-penalty guard safety button
    Surface(
      color = Color(0xE6111513),
      shape = RoundedCornerShape(topStart = 24.dp, topEnd = 24.dp),
      modifier = Modifier
        .align(Alignment.BottomCenter)
        .fillMaxWidth(),
    ) {
      Column(
        modifier = Modifier.padding(horizontal = 16.dp, vertical = 14.dp),
        verticalArrangement = Arrangement.spacedBy(10.dp),
        horizontalAlignment = Alignment.CenterHorizontally,
      ) {
        Text(
          text = "Pick quick status before filming (pan gently across the spot):",
          style = MaterialTheme.typography.bodySmall,
          color = Color(0xFFD4DFD9),
        )
        Row(
          modifier = Modifier
            .fillMaxWidth()
            .horizontalScroll(rememberScrollState()),
          horizontalArrangement = Arrangement.spacedBy(8.dp),
        ) {
          categoryVerdicts.forEach { verdict ->
            FilterChip(
              selected = selectedQuickVerdict == verdict,
              onClick = { selectedQuickVerdict = verdict },
              enabled = !isRecording && !isBakingBlur && !isUploading,
              label = { Text(verdict) },
            )
          }
        }

        if (isBakingBlur || isUploading) {
          Row(
            verticalAlignment = Alignment.CenterVertically,
            horizontalArrangement = Arrangement.spacedBy(10.dp),
            modifier = Modifier.padding(vertical = 8.dp),
          ) {
            CircularProgressIndicator(modifier = Modifier.size(22.dp), color = Color(0xFF34D399), strokeWidth = 2.5.dp)
            Text(
              text = if (isBakingBlur) "Blurring faces on your phone..." else "Uploading silent clip...",
              color = Color.White,
              style = MaterialTheme.typography.titleMedium,
            )
          }
        } else {
          Button(
            onClick = {
              val capture = boundVideoCapture ?: return@Button
              cameraErrorMessage = null
              recordedFaceTimeline.clear()
              recordedHeadingDeltaDegrees = 0
              val rawFile = File(context.cacheDir, "raw_silent_${System.currentTimeMillis()}.mp4")
              val outputOptions = FileOutputOptions.Builder(rawFile).build()

              isRecording = true
              recordingStartedAtMs = System.currentTimeMillis()
              secondsRemaining = 3.5f

              // Strictly video-only: NEVER call .withAudioEnabled().
              activeRecording = capture.output
                .prepareRecording(context, outputOptions)
                .start(ContextCompat.getMainExecutor(context)) { event ->
                  if (event is VideoRecordEvent.Finalize) {
                    isRecording = false
                    activeRecording = null
                    if (event.hasError()) {
                      rawFile.delete()
                      cameraErrorMessage = "Recording did not finish cleanly. Please try again."
                    } else {
                      coroutineScope.launch {
                        isBakingBlur = true
                        try {
                          val bakedMp4 = blurProcessor.bakeFaceBlurAndStripAudio(
                            rawSilentMp4File = rawFile,
                            liveDetectedTimeline = recordedFaceTimeline.toList(),
                          )
                          isBakingBlur = false
                          onUploadReadyBlurredMp4(recordedHeadingDeltaDegrees, selectedQuickVerdict, bakedMp4)
                        } catch (exportErr: Exception) {
                          isBakingBlur = false
                          rawFile.delete()
                          cameraErrorMessage = "Could not process face blur on video: ${exportErr.message}"
                        }
                      }
                    }
                  }
                }

              coroutineScope.launch {
                val totalSteps = 35
                for (step in totalSteps downTo 1) {
                  if (!isRecording) break
                  secondsRemaining = step / 10f
                  delay(100)
                }
                activeRecording?.stop()
              }
            },
            enabled = !isRecording && !isLensTooDark && boundVideoCapture != null,
            colors = ButtonDefaults.buttonColors(containerColor = Color(0xFF068457)),
            modifier = Modifier
              .fillMaxWidth()
              .height(50.dp),
          ) {
            Icon(Icons.Default.FiberManualRecord, contentDescription = null)
            Spacer(modifier = Modifier.size(8.dp))
            Text(
              if (isRecording) String.format("Recording silent clip… %.1fs", secondsRemaining) else "Record 3-Second Silent Clip",
            )
          }
        }

        OutlinedButton(
          onClick = {
            activeRecording?.stop()
            onGuardAskedToStop()
          },
          enabled = !isUploading,
          modifier = Modifier.fillMaxWidth(),
        ) {
          Icon(Icons.Default.Shield, contentDescription = null, tint = Color(0xFFFCD34D))
          Spacer(modifier = Modifier.size(8.dp))
          Text("Guard asked me to stop (no penalty)", color = Color(0xFFFCD34D))
        }
      }
    }
  }
}
