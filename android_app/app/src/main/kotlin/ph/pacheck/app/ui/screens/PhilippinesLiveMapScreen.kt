package ph.pacheck.app.ui.screens

import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.statusBarsPadding
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.Layers
import androidx.compose.material.icons.filled.Refresh
import androidx.compose.material.icons.filled.Search
import androidx.compose.material3.AssistChip
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.DisposableEffect
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.unit.dp
import androidx.compose.ui.viewinterop.AndroidView
import androidx.lifecycle.Lifecycle
import androidx.lifecycle.LifecycleEventObserver
import androidx.lifecycle.compose.LocalLifecycleOwner
import org.maplibre.android.MapLibre
import org.maplibre.android.camera.CameraPosition
import org.maplibre.android.camera.CameraUpdateFactory
import org.maplibre.android.geometry.LatLng
import org.maplibre.android.geometry.LatLngBounds
import org.maplibre.android.maps.MapLibreMap
import org.maplibre.android.maps.MapView
import org.maplibre.android.maps.Style
import org.maplibre.android.style.layers.CircleLayer
import org.maplibre.android.style.layers.FillLayer
import org.maplibre.android.style.layers.LineLayer
import org.maplibre.android.style.layers.PropertyFactory.circleColor
import org.maplibre.android.style.layers.PropertyFactory.circleOpacity
import org.maplibre.android.style.layers.PropertyFactory.circleRadius
import org.maplibre.android.style.layers.PropertyFactory.circleStrokeColor
import org.maplibre.android.style.layers.PropertyFactory.circleStrokeWidth
import org.maplibre.android.style.layers.PropertyFactory.fillColor
import org.maplibre.android.style.layers.PropertyFactory.fillOpacity
import org.maplibre.android.style.layers.PropertyFactory.lineColor
import org.maplibre.android.style.layers.PropertyFactory.lineOpacity
import org.maplibre.android.style.layers.PropertyFactory.lineWidth
import org.maplibre.android.style.sources.GeoJsonSource
import org.maplibre.geojson.Feature
import org.maplibre.geojson.FeatureCollection
import org.maplibre.geojson.LineString
import org.maplibre.geojson.Point
import org.maplibre.geojson.Polygon
import ph.pacheck.app.data.ApprovedPointOfInterest
import ph.pacheck.app.data.PaCheckDomainHelpers
import ph.pacheck.app.data.PaCheckUiState
import ph.pacheck.app.data.RequesterCheckRecord

private const val OPENFREEMAP_LIGHT_STYLE_URI = "https://tiles.openfreemap.org/styles/liberty"
private const val OPENFREEMAP_DARK_STYLE_URI = "https://tiles.openfreemap.org/styles/dark"
private const val ESRI_SATELLITE_INLINE_STYLE_JSON = """
{
  "version": 8,
  "sources": {
    "esri-satellite": {
      "type": "raster",
      "tiles": ["https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}"],
      "tileSize": 256,
      "attribution": "Esri World Imagery"
    }
  },
  "layers": [
    {
      "id": "esri-satellite-layer",
      "type": "raster",
      "source": "esri-satellite"
    }
  ]
}
"""

private const val SOURCE_HEAT_ZONES = "pcph_heat_zones_source"
private const val SOURCE_PRIVATE_ZONES = "pcph_private_zones_source"
private const val SOURCE_RESTRICTED_ZONES = "pcph_restricted_zones_source"
private const val SOURCE_ROUTE_LINE = "pcph_route_line_source"
private const val SOURCE_POI_PINS = "pcph_poi_pins_source"
private const val SOURCE_CUSTOM_PIN = "pcph_custom_pin_source"

private val PHILIPPINES_BOUNDS = LatLngBounds.from(21.35, 127.4, 4.45, 116.2)

@Composable
fun PhilippinesLiveMapScreen(
  uiState: PaCheckUiState,
  onSearchQueryChange: (String) -> Unit,
  onToggleSatellite: (Boolean) -> Unit,
  onRefreshMap: () -> Unit,
  onSelectPoi: (ApprovedPointOfInterest) -> Unit,
  onClearSelectedSpot: () -> Unit,
  onTapMapCoordinate: (latitude: Double, longitude: Double) -> Unit,
  onFlyToDistrict: (latitude: Double, longitude: Double) -> Unit,
  onLoadDirections: (travelMode: String) -> Unit,
  onSubmitCheckRequest: (reconTag: String, requesterNote: String) -> Unit,
  onOpenClipReview: (RequesterCheckRecord) -> Unit,
) {
  val context = LocalContext.current
  val lifecycleOwner = LocalLifecycleOwner.current

  remember(context) {
    MapLibre.getInstance(context)
    true
  }

  val mapView = remember { MapView(context) }
  var activeMap by remember { mutableStateOf<MapLibreMap?>(null) }
  var loadedStyleKey by remember { mutableStateOf("") }

  DisposableEffect(lifecycleOwner, mapView) {
    val observer = LifecycleEventObserver { _, event ->
      when (event) {
        Lifecycle.Event.ON_START -> mapView.onStart()
        Lifecycle.Event.ON_RESUME -> mapView.onResume()
        Lifecycle.Event.ON_PAUSE -> mapView.onPause()
        Lifecycle.Event.ON_STOP -> mapView.onStop()
        Lifecycle.Event.ON_DESTROY -> mapView.onDestroy()
        else -> Unit
      }
    }
    lifecycleOwner.lifecycle.addObserver(observer)
    onDispose {
      lifecycleOwner.lifecycle.removeObserver(observer)
      mapView.onStop()
      mapView.onDestroy()
    }
  }

  val desiredStyleKey = when {
    uiState.isSatelliteMap -> "satellite"
    uiState.isDarkTheme -> "dark"
    else -> "light"
  }

  LaunchedEffect(activeMap, desiredStyleKey) {
    val map = activeMap ?: return@LaunchedEffect
    if (loadedStyleKey == desiredStyleKey) return@LaunchedEffect
    val styleBuilder = if (uiState.isSatelliteMap) {
      Style.Builder().fromJson(ESRI_SATELLITE_INLINE_STYLE_JSON)
    } else if (uiState.isDarkTheme) {
      Style.Builder().fromUri(OPENFREEMAP_DARK_STYLE_URI)
    } else {
      Style.Builder().fromUri(OPENFREEMAP_LIGHT_STYLE_URI)
    }
    map.setStyle(styleBuilder) { loadedStyle ->
      loadedStyleKey = desiredStyleKey
      installPaCheckOverlayLayers(loadedStyle)
      syncPaCheckOverlayGeoJson(loadedStyle, uiState)
    }
  }

  LaunchedEffect(uiState.cameraFlyToTarget) {
    val target = uiState.cameraFlyToTarget ?: return@LaunchedEffect
    activeMap?.animateCamera(
      CameraUpdateFactory.newLatLngZoom(LatLng(target.first, target.second), 15.0),
    )
  }

  LaunchedEffect(
    activeMap,
    uiState.pointsOfInterest,
    uiState.restrictedZones,
    uiState.activeScoutHeatZones,
    uiState.selectedSpot,
    uiState.activeDirectionsRoute,
  ) {
    val loadedStyle = activeMap?.style
    if (loadedStyle != null && loadedStyle.isFullyLoaded) {
      syncPaCheckOverlayGeoJson(loadedStyle, uiState)
    }
  }

  val searchMatches = remember(uiState.mapSearchQuery, uiState.pointsOfInterest) {
    val q = uiState.mapSearchQuery.trim().lowercase()
    if (q.length < 2) emptyList()
    else uiState.pointsOfInterest.filter {
      it.locationName.lowercase().contains(q) || it.districtLabel.lowercase().contains(q)
    }.take(4)
  }

  Box(modifier = Modifier.fillMaxSize()) {
    AndroidView(
      modifier = Modifier.fillMaxSize(),
      factory = {
        mapView.onCreate(null)
        mapView.getMapAsync { mapLibreMap ->
          activeMap = mapLibreMap
          mapLibreMap.setLatLngBoundsForCameraTarget(PHILIPPINES_BOUNDS)
          mapLibreMap.setMinZoomPreference(5.2)
          mapLibreMap.setMaxZoomPreference(18.5)
          mapLibreMap.cameraPosition = CameraPosition.Builder()
            .target(LatLng(14.5547, 121.0244))
            .zoom(12.2)
            .build()

          mapLibreMap.addOnMapClickListener { clickedLatLng ->
            val screenPoint = mapLibreMap.projection.toScreenLocation(clickedLatLng)
            val hitFeatures = mapLibreMap.queryRenderedFeatures(screenPoint, "pcph_poi_circle_layer")
            val hitPoiId = hitFeatures.firstOrNull()?.getNumberProperty("poi_id")?.toInt()
            val matchedPoi = hitPoiId?.let { id ->
              uiState.pointsOfInterest.firstOrNull { it.pointOfInterestId == id }
            }
            if (matchedPoi != null) {
              onSelectPoi(matchedPoi)
            } else {
              onTapMapCoordinate(clickedLatLng.latitude, clickedLatLng.longitude)
            }
            true
          }
        }
        mapView
      },
    )

    Column(
      modifier = Modifier
        .fillMaxWidth()
        .statusBarsPadding()
        .padding(horizontal = 12.dp, vertical = 10.dp),
      verticalArrangement = Arrangement.spacedBy(8.dp),
    ) {
      Row(
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.spacedBy(8.dp),
        modifier = Modifier.fillMaxWidth(),
      ) {
        Surface(
          shape = RoundedCornerShape(18.dp),
          color = MaterialTheme.colorScheme.surface.copy(alpha = 0.94f),
          shadowElevation = 4.dp,
          modifier = Modifier.weight(1f),
        ) {
          OutlinedTextField(
            value = uiState.mapSearchQuery,
            onValueChange = onSearchQueryChange,
            placeholder = { Text("Search PH street or spot…") },
            leadingIcon = { Icon(Icons.Default.Search, contentDescription = null) },
            singleLine = true,
            shape = RoundedCornerShape(18.dp),
            modifier = Modifier.fillMaxWidth(),
          )
        }

        Surface(shape = CircleShape, color = MaterialTheme.colorScheme.surface.copy(alpha = 0.94f), shadowElevation = 4.dp) {
          IconButton(onClick = { onToggleSatellite(!uiState.isSatelliteMap) }) {
            Icon(
              Icons.Default.Layers,
              contentDescription = "Toggle satellite",
              tint = if (uiState.isSatelliteMap) MaterialTheme.colorScheme.primary else MaterialTheme.colorScheme.onSurface,
            )
          }
        }

        Surface(shape = CircleShape, color = MaterialTheme.colorScheme.surface.copy(alpha = 0.94f), shadowElevation = 4.dp) {
          IconButton(onClick = onRefreshMap) {
            Icon(Icons.Default.Refresh, contentDescription = "Refresh map")
          }
        }
      }

      if (searchMatches.isNotEmpty()) {
        Surface(
          shape = RoundedCornerShape(14.dp),
          color = MaterialTheme.colorScheme.surface.copy(alpha = 0.96f),
          shadowElevation = 4.dp,
          modifier = Modifier.fillMaxWidth(),
        ) {
          Column(modifier = Modifier.padding(8.dp), verticalArrangement = Arrangement.spacedBy(4.dp)) {
            searchMatches.forEach { spot ->
              AssistChip(
                onClick = {
                  onSearchQueryChange("")
                  onSelectPoi(spot)
                },
                label = { Text("${spot.locationName} (${spot.districtLabel})") },
              )
            }
          }
        }
      }

      Row(
        modifier = Modifier
          .fillMaxWidth()
          .horizontalScroll(rememberScrollState()),
        horizontalArrangement = Arrangement.spacedBy(6.dp),
      ) {
        PaCheckDomainHelpers.DISTRICT_SHORTCUTS.forEach { shortcut ->
          Surface(
            onClick = { onFlyToDistrict(shortcut.latitude, shortcut.longitude) },
            shape = RoundedCornerShape(50),
            color = MaterialTheme.colorScheme.surface.copy(alpha = 0.92f),
            shadowElevation = 2.dp,
          ) {
            Text(
              text = shortcut.label,
              style = MaterialTheme.typography.labelMedium,
              modifier = Modifier.padding(horizontal = 12.dp, vertical = 6.dp),
            )
          }
        }
      }
    }

    Surface(
      shape = RoundedCornerShape(topStart = 24.dp, topEnd = 24.dp),
      color = MaterialTheme.colorScheme.surface.copy(alpha = 0.97f),
      shadowElevation = 10.dp,
      modifier = Modifier
        .align(Alignment.BottomCenter)
        .fillMaxWidth()
        .heightIn(max = if (uiState.selectedSpot != null) 410.dp else 210.dp),
    ) {
      CheckSpotBottomSheetContent(
        uiState = uiState,
        onClearSelectedSpot = onClearSelectedSpot,
        onSubmitLiveCheck = onSubmitCheckRequest,
        onRequestDirections = onLoadDirections,
        onOpenClipReview = onOpenClipReview,
      )
    }
  }
}

private fun installPaCheckOverlayLayers(style: Style) {
  fun ensureGeoJsonSource(sourceId: String) {
    if (style.getSource(sourceId) == null) {
      style.addSource(GeoJsonSource(sourceId))
    }
  }

  ensureGeoJsonSource(SOURCE_HEAT_ZONES)
  ensureGeoJsonSource(SOURCE_PRIVATE_ZONES)
  ensureGeoJsonSource(SOURCE_RESTRICTED_ZONES)
  ensureGeoJsonSource(SOURCE_ROUTE_LINE)
  ensureGeoJsonSource(SOURCE_POI_PINS)
  ensureGeoJsonSource(SOURCE_CUSTOM_PIN)

  if (style.getLayer("pcph_heat_circle_layer") == null) {
    style.addLayer(
      CircleLayer("pcph_heat_circle_layer", SOURCE_HEAT_ZONES).withProperties(
        circleColor("#068457"),
        circleOpacity(0.18f),
        circleRadius(28f),
        circleStrokeColor("#068457"),
        circleStrokeWidth(1.5f),
      ),
    )
  }
  if (style.getLayer("pcph_private_fill_layer") == null) {
    style.addLayer(
      FillLayer("pcph_private_fill_layer", SOURCE_PRIVATE_ZONES).withProperties(
        fillColor("#D97706"),
        fillOpacity(0.22f),
      ),
    )
  }
  if (style.getLayer("pcph_restricted_fill_layer") == null) {
    style.addLayer(
      FillLayer("pcph_restricted_fill_layer", SOURCE_RESTRICTED_ZONES).withProperties(
        fillColor("#C81E1E"),
        fillOpacity(0.22f),
      ),
    )
  }
  if (style.getLayer("pcph_route_line_layer") == null) {
    style.addLayer(
      LineLayer("pcph_route_line_layer", SOURCE_ROUTE_LINE).withProperties(
        lineColor("#068457"),
        lineWidth(4.5f),
        lineOpacity(0.92f),
      ),
    )
  }
  if (style.getLayer("pcph_poi_circle_layer") == null) {
    style.addLayer(
      CircleLayer("pcph_poi_circle_layer", SOURCE_POI_PINS).withProperties(
        circleColor("#068457"),
        circleRadius(9f),
        circleStrokeColor("#FFFFFF"),
        circleStrokeWidth(2.5f),
      ),
    )
  }
  if (style.getLayer("pcph_custom_pin_layer") == null) {
    style.addLayer(
      CircleLayer("pcph_custom_pin_layer", SOURCE_CUSTOM_PIN).withProperties(
        circleColor("#111513"),
        circleRadius(10f),
        circleStrokeColor("#34D399"),
        circleStrokeWidth(3f),
      ),
    )
  }
}

private fun syncPaCheckOverlayGeoJson(style: Style, uiState: PaCheckUiState) {
  val heatFeatures = uiState.activeScoutHeatZones.map { cell ->
    Feature.fromGeometry(Point.fromLngLat(cell.centerLongitude, cell.centerLatitude))
  }
  style.getSourceAs<GeoJsonSource>(SOURCE_HEAT_ZONES)?.setGeoJson(FeatureCollection.fromFeatures(heatFeatures))

  val privateFeatures = mutableListOf<Feature>()
  val restrictedFeatures = mutableListOf<Feature>()
  for (zone in uiState.restrictedZones) {
    if (zone.bounds.size == 4) {
      val south = zone.bounds[0]
      val north = zone.bounds[1]
      val west = zone.bounds[2]
      val east = zone.bounds[3]
      val ring = listOf(
        Point.fromLngLat(west, south),
        Point.fromLngLat(east, south),
        Point.fromLngLat(east, north),
        Point.fromLngLat(west, north),
        Point.fromLngLat(west, south),
      )
      val feature = Feature.fromGeometry(Polygon.fromLngLats(listOf(ring)))
      if (zone.zoneKind == "private") privateFeatures.add(feature) else restrictedFeatures.add(feature)
    }
  }
  style.getSourceAs<GeoJsonSource>(SOURCE_PRIVATE_ZONES)?.setGeoJson(FeatureCollection.fromFeatures(privateFeatures))
  style.getSourceAs<GeoJsonSource>(SOURCE_RESTRICTED_ZONES)?.setGeoJson(FeatureCollection.fromFeatures(restrictedFeatures))

  val routePoints = uiState.activeDirectionsRoute?.geometryLatLng.orEmpty()
    .filter { it.size >= 2 }
    .map { Point.fromLngLat(it[1], it[0]) }
  val routeFeatures = if (routePoints.size >= 2) {
    listOf(Feature.fromGeometry(LineString.fromLngLats(routePoints)))
  } else {
    emptyList()
  }
  style.getSourceAs<GeoJsonSource>(SOURCE_ROUTE_LINE)?.setGeoJson(FeatureCollection.fromFeatures(routeFeatures))

  val poiFeatures = uiState.pointsOfInterest.map { spot ->
    Feature.fromGeometry(Point.fromLngLat(spot.longitude, spot.latitude)).apply {
      addNumberProperty("poi_id", spot.pointOfInterestId)
      addStringProperty("location_name", spot.locationName)
    }
  }
  style.getSourceAs<GeoJsonSource>(SOURCE_POI_PINS)?.setGeoJson(FeatureCollection.fromFeatures(poiFeatures))

  val customPinFeatures = uiState.selectedSpot?.takeIf { it.isCustomPin }?.let { pin ->
    listOf(Feature.fromGeometry(Point.fromLngLat(pin.longitude, pin.latitude)))
  } ?: emptyList()
  style.getSourceAs<GeoJsonSource>(SOURCE_CUSTOM_PIN)?.setGeoJson(FeatureCollection.fromFeatures(customPinFeatures))
}
