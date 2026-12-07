import { start_live_recording_session, upload_live_recon_video } from './micro_recon_api_client.js';
import type { GpsCoordinateFix, UploadVideoResponse } from './micro_recon_api_types.js';

export interface LiveCameraStudioCallbacks {
  get_fresh_gps_fix: () => Promise<GpsCoordinateFix>;
  on_lighting_status_change: (status_message: string, is_warning: boolean) => void;
  on_progress_change: (progress_percent: number, label_text: string) => void;
}

export class LiveCameraCaptureStudio {
  private active_media_stream: MediaStream | null = null;
  private lighting_check_interval_id: number | null = null;
  private sampling_canvas: HTMLCanvasElement;
  private sampling_context: CanvasRenderingContext2D | null;
  private preview_video_element: HTMLVideoElement;
  private callbacks: LiveCameraStudioCallbacks;

  constructor(preview_video_element: HTMLVideoElement, callbacks: LiveCameraStudioCallbacks) {
    this.preview_video_element = preview_video_element;
    this.callbacks = callbacks;
    this.sampling_canvas = document.createElement('canvas');
    this.sampling_canvas.width = 96;
    this.sampling_canvas.height = 72;
    this.sampling_context = this.sampling_canvas.getContext('2d', { willReadFrequently: true });
  }

  public async open_live_camera_preview(): Promise<void> {
    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
      throw new Error('Live camera requires a modern browser over HTTPS or localhost.');
    }

    const media_stream = await navigator.mediaDevices.getUserMedia({
      video: {
        facingMode: { ideal: 'environment' },
        width: { ideal: 640 },
        height: { ideal: 480 },
        frameRate: { ideal: 15, max: 15 },
      },
      audio: false,
    });

    this.active_media_stream = media_stream;
    this.preview_video_element.srcObject = media_stream;
    await this.preview_video_element.play().catch(() => undefined);

    this.start_realtime_brightness_monitor();
  }

  public stop_and_release_camera(): void {
    if (this.lighting_check_interval_id !== null) {
      window.clearInterval(this.lighting_check_interval_id);
      this.lighting_check_interval_id = null;
    }
    if (this.active_media_stream !== null) {
      this.active_media_stream.getTracks().forEach((media_track) => media_track.stop());
      this.active_media_stream = null;
    }
    this.preview_video_element.srcObject = null;
  }

  private start_realtime_brightness_monitor(): void {
    if (this.lighting_check_interval_id !== null) {
      window.clearInterval(this.lighting_check_interval_id);
    }

    this.lighting_check_interval_id = window.setInterval(() => {
      if (!this.sampling_context || this.preview_video_element.readyState < 2) {
        return;
      }
      this.sampling_context.drawImage(
        this.preview_video_element,
        0,
        0,
        this.sampling_canvas.width,
        this.sampling_canvas.height
      );
      const pixel_data = this.sampling_context.getImageData(
        0,
        0,
        this.sampling_canvas.width,
        this.sampling_canvas.height
      ).data;

      let luminance_total = 0;
      const total_pixels = pixel_data.length / 4;
      for (let index = 0; index < pixel_data.length; index += 4) {
        luminance_total += 0.299 * pixel_data[index] + 0.587 * pixel_data[index + 1] + 0.114 * pixel_data[index + 2];
      }
      const average_luminance = luminance_total / Math.max(1, total_pixels);

      if (average_luminance < 26) {
        this.callbacks.on_lighting_status_change(
          'Too dark or lens covered — step into better light before recording.',
          true
        );
      } else {
        this.callbacks.on_lighting_status_change(
          'Lighting looks clear. Pan gently across the public spot during the 3-second capture.',
          false
        );
      }
    }, 600);
  }

  public async record_and_upload_live_clip(
    recon_request_id: number,
    scout_quick_verdict = ''
  ): Promise<UploadVideoResponse> {
    if (!this.active_media_stream) {
      throw new Error('Camera is not open yet.');
    }

    this.callbacks.on_progress_change(5, 'Requesting 60-second capture token...');
    const session_token_response = await start_live_recording_session(recon_request_id);

    const candidate_mime_types = ['video/mp4', 'video/webm;codecs=vp8', 'video/webm'];
    const selected_mime_type =
      candidate_mime_types.find((mime) => typeof MediaRecorder !== 'undefined' && MediaRecorder.isTypeSupported(mime)) ??
      '';

    const media_recorder = selected_mime_type
      ? new MediaRecorder(this.active_media_stream, { mimeType: selected_mime_type })
      : new MediaRecorder(this.active_media_stream);

    const recorded_chunks: Blob[] = [];
    media_recorder.ondataavailable = (chunk_event) => {
      if (chunk_event.data && chunk_event.data.size > 0) {
        recorded_chunks.push(chunk_event.data);
      }
    };

    let starting_heading: number | null = null;
    let peak_heading_delta = 0;
    const handle_device_orientation = (orientation_event: DeviceOrientationEvent) => {
      if (typeof orientation_event.alpha !== 'number') {
        return;
      }
      if (starting_heading === null) {
        starting_heading = orientation_event.alpha;
      }
      const current_delta = Math.round(Math.abs(orientation_event.alpha - starting_heading));
      if (current_delta > peak_heading_delta) {
        peak_heading_delta = current_delta;
      }
    };
    window.addEventListener('deviceorientation', handle_device_orientation);

    const capture_duration_ms = 3500;
    const recording_started_at = Date.now();
    const progress_timer_id = window.setInterval(() => {
      const elapsed_ms = Date.now() - recording_started_at;
      const ratio = Math.min(1, elapsed_ms / capture_duration_ms);
      const remaining_seconds = Math.max(0, (capture_duration_ms - elapsed_ms) / 1000).toFixed(1);
      this.callbacks.on_progress_change(Math.round(10 + ratio * 60), `Recording muted clip... ${remaining_seconds}s left`);
    }, 100);

    let recorded_video_blob: Blob;
    try {
      recorded_video_blob = await new Promise<Blob>((resolve, reject) => {
        media_recorder.onstop = () => {
          resolve(new Blob(recorded_chunks, { type: selected_mime_type || 'video/webm' }));
        };
        media_recorder.onerror = () => {
          reject(new Error('Camera recording was interrupted. Please try recording again.'));
        };
        media_recorder.start(250);
        window.setTimeout(() => {
          if (media_recorder.state !== 'inactive') {
            media_recorder.stop();
          }
        }, capture_duration_ms);
      });
    } finally {
      window.clearInterval(progress_timer_id);
      window.removeEventListener('deviceorientation', handle_device_orientation);
    }

    if (recorded_video_blob.size <= 1024) {
      throw new Error('Recorded clip was empty. Allow camera access and hold steady for 3 seconds.');
    }

    this.callbacks.on_progress_change(78, 'Uploading to privacy gate (blurring faces & stripping audio)...');
    const fresh_gps_fix = await this.callbacks.get_fresh_gps_fix();

    const upload_form_data = new FormData();
    upload_form_data.append('recon_request_id', String(recon_request_id));
    upload_form_data.append('recording_session_token', session_token_response.recording_session_token);
    upload_form_data.append('scout_latitude', String(fresh_gps_fix.latitude));
    upload_form_data.append('scout_longitude', String(fresh_gps_fix.longitude));
    upload_form_data.append('gps_accuracy_meters', String(fresh_gps_fix.accuracy_meters));
    upload_form_data.append('device_orientation_delta_degrees', String(peak_heading_delta));
    if (scout_quick_verdict.trim() !== '') {
      upload_form_data.append('scout_quick_verdict', scout_quick_verdict.trim());
    }
    upload_form_data.append('live_video', recorded_video_blob, 'live_capture.webm');

    const upload_result = await upload_live_recon_video(upload_form_data);
    this.callbacks.on_progress_change(100, 'Verified & submitted.');
    return upload_result;
  }
}
