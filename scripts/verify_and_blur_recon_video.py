import json
import os
import shutil
import subprocess
import sys
import tempfile

os.environ.setdefault("OPENCV_LOG_LEVEL", "ERROR")

import cv2
import numpy as np

from verify_video_matches_request_with_clip import evaluate_video_relevance_with_clip

# Zero-API-key local vision safety, privacy, and relevance gate for PaCheck PH (PCPH):
# 1. Validates video duration (1.5s - 6.5s) via ffprobe.
# 2. Rejects pitch-black, heavily blurred, or motionless clips via OpenCV math.
# 3. Checks keyframes for explicit NSFW content via NudeNet ONNX.
# 4. Verifies clip matches the requested outdoor scene & note via pure-ONNX CLIP ViT-B/32
#    so junk/screen/bedroom uploads are rejected immediately and honest scouts get AI Verified protection.
# 5. Detects faces via OpenCV YuNet ONNX: rejects close-up person portraits (>25% frame area)
#    and blurs all remaining faces across every frame (RA 10173).
# 6. Strips all audio tracks (-an) and encodes H.264 MP4 for cross-browser playback (RA 4200).

EXPLICIT_NUDENET_CLASSES = {
    "FEMALE_GENITALIA_EXPOSED",
    "MALE_GENITALIA_EXPOSED",
    "FEMALE_BREAST_EXPOSED",
    "ANUS_EXPOSED",
    "BUTTOCKS_EXPOSED",
}


def output_result_and_exit(result_payload: dict, exit_code: int = 0) -> None:
    print(json.dumps(result_payload))
    sys.exit(exit_code)


def probe_video_duration_seconds(video_file_path: str) -> float:
    ffprobe_executable = shutil.which("ffprobe") or "ffprobe"
    probe_command = [
        ffprobe_executable,
        "-v",
        "error",
        "-show_entries",
        "format=duration:stream=duration",
        "-of",
        "default=noprint_wrappers=1:nokey=1",
        video_file_path,
    ]
    probe_process = subprocess.run(probe_command, capture_output=True, text=True, timeout=10)
    if probe_process.returncode != 0:
        return 0.0
    for raw_line in probe_process.stdout.splitlines():
        cleaned_value = raw_line.strip()
        if not cleaned_value or cleaned_value.upper() == "N/A":
            continue
        try:
            parsed_duration = float(cleaned_value)
            if parsed_duration > 0.0:
                return parsed_duration
        except ValueError:
            continue
    return 0.0


def run_explicit_content_check(sampled_frames: list) -> tuple[bool, str]:
    try:
        from nudenet import NudeDetector
    except Exception:
        return False, "safety_filter_unavailable"

    try:
        detector = NudeDetector()
        for frame_image in sampled_frames:
            with tempfile.NamedTemporaryFile(suffix=".jpg", delete=False) as temp_image_file:
                temp_image_path = temp_image_file.name
            try:
                cv2.imwrite(temp_image_path, frame_image)
                detections = detector.detect(temp_image_path)
                for detection in detections:
                    detected_class = detection.get("class", "")
                    confidence_score = float(detection.get("score", 0.0))
                    if detected_class in EXPLICIT_NUDENET_CLASSES and confidence_score >= 0.55:
                        return False, f"explicit_content_detected:{detected_class}"
            finally:
                if os.path.exists(temp_image_path):
                    os.remove(temp_image_path)
    except Exception:
        return False, "safety_filter_unavailable"

    return True, "passed"


def run_clip_relevance_validation(
    sampled_frames: list, recon_tag: str, requester_note: str, models_directory: str
) -> dict:
    try:
        return evaluate_video_relevance_with_clip(
            sampled_frames=sampled_frames,
            recon_tag=recon_tag,
            requester_note=requester_note,
            models_directory=models_directory,
        )
    except Exception:
        return {
            "passed": True,
            "ai_match_status": "borderline",
            "ai_match_score": 0.5,
            "ai_match_summary": "Scene validator skipped; routed to standard review.",
        }


def blur_detected_face_region(
    frame_image: np.ndarray, box_x: int, box_y: int, box_width: int, box_height: int
) -> None:
    frame_height, frame_width = frame_image.shape[:2]
    padding_x = int(box_width * 0.18)
    padding_y = int(box_height * 0.18)

    left = max(0, box_x - padding_x)
    top = max(0, box_y - padding_y)
    right = min(frame_width, box_x + box_width + padding_x)
    bottom = min(frame_height, box_y + box_height + padding_y)

    if right <= left or bottom <= top:
        return

    face_region = frame_image[top:bottom, left:right]
    blur_kernel_size = max(31, (min(right - left, bottom - top) // 2) | 1)
    frame_image[top:bottom, left:right] = cv2.GaussianBlur(
        face_region, (blur_kernel_size, blur_kernel_size), 0
    )


def main() -> None:
    if len(sys.argv) < 3:
        output_result_and_exit({"status": "rejected", "reason": "invalid_script_arguments"}, 1)

    raw_input_video_path = sys.argv[1]
    blurred_output_mp4_path = sys.argv[2]
    recon_tag = sys.argv[3] if len(sys.argv) >= 4 else "road_traffic"
    requester_note = sys.argv[4] if len(sys.argv) >= 5 else ""

    if not os.path.isfile(raw_input_video_path):
        output_result_and_exit({"status": "rejected", "reason": "input_video_missing"}, 1)

    script_directory = os.path.dirname(os.path.abspath(__file__))
    yunet_model_path = os.path.join(script_directory, "models", "face_detection_yunet_2023mar.onnx")
    if not os.path.isfile(yunet_model_path):
        output_result_and_exit({"status": "rejected", "reason": "face_blur_model_missing"}, 1)

    try:
        clip_duration_seconds = probe_video_duration_seconds(raw_input_video_path)
    except Exception:
        clip_duration_seconds = 0.0

    if clip_duration_seconds > 0.0 and (clip_duration_seconds < 1.5 or clip_duration_seconds > 6.5):
        output_result_and_exit(
            {
                "status": "rejected",
                "reason": "video_duration_out_of_bounds",
                "duration_seconds": round(clip_duration_seconds, 2),
            },
            0,
        )

    video_reader = cv2.VideoCapture(raw_input_video_path)
    if not video_reader.isOpened():
        output_result_and_exit({"status": "rejected", "reason": "cannot_open_video_stream"}, 0)

    source_fps = video_reader.get(cv2.CAP_PROP_FPS)
    if 30.0 < source_fps <= 65.0:
        frame_stride = 2
        target_fps = source_fps / 2.0
    elif 5.0 <= source_fps <= 30.0:
        frame_stride = 1
        target_fps = source_fps
    else:
        frame_stride = 1
        target_fps = 15.0

    temporary_uncompressed_path = blurred_output_mp4_path + ".processing.avi"
    video_writer = None

    raw_frames_read = 0
    total_frame_count = 0
    last_frame_pos_msec = 0.0
    brightness_samples = []
    sharpness_samples = []
    motion_deltas = []
    previous_gray_frame = None
    last_captured_frame = None
    sampled_keyframes = []
    closeup_portrait_frame_count = 0
    total_blurred_face_boxes = 0
    face_detector = None
    output_frame_size = None

    try:
        while True:
            read_ok, current_frame = video_reader.read()
            if not read_ok or current_frame is None:
                break

            pos_msec = float(video_reader.get(cv2.CAP_PROP_POS_MSEC) or 0.0)
            if pos_msec > last_frame_pos_msec:
                last_frame_pos_msec = pos_msec

            raw_frames_read += 1
            if frame_stride > 1 and ((raw_frames_read - 1) % frame_stride != 0):
                continue

            frame_height, frame_width = current_frame.shape[:2]
            if frame_width > 640:
                scale_ratio = 640.0 / float(frame_width)
                resized_height = max(2, int(frame_height * scale_ratio) & ~1)
                current_frame = cv2.resize(current_frame, (640, resized_height), interpolation=cv2.INTER_AREA)
                frame_height, frame_width = current_frame.shape[:2]
            else:
                even_width = max(2, frame_width & ~1)
                even_height = max(2, frame_height & ~1)
                if even_width != frame_width or even_height != frame_height:
                    current_frame = cv2.resize(current_frame, (even_width, even_height), interpolation=cv2.INTER_AREA)
                    frame_height, frame_width = current_frame.shape[:2]

            if video_writer is None:
                output_frame_size = (frame_width, frame_height)
                video_writer = cv2.VideoWriter(
                    temporary_uncompressed_path,
                    cv2.VideoWriter_fourcc(*"MJPG"),
                    target_fps,
                    output_frame_size,
                )
                face_detector = cv2.FaceDetectorYN.create(
                    model=yunet_model_path,
                    config="",
                    input_size=output_frame_size,
                    score_threshold=0.55,
                    nms_threshold=0.3,
                    top_k=50,
                )

            grayscale_frame = cv2.cvtColor(current_frame, cv2.COLOR_BGR2GRAY)
            brightness_samples.append(float(np.mean(grayscale_frame)))
            sharpness_samples.append(float(cv2.Laplacian(grayscale_frame, cv2.CV_64F).var()))

            if previous_gray_frame is not None:
                frame_difference = float(np.mean(cv2.absdiff(grayscale_frame, previous_gray_frame)))
                motion_deltas.append(frame_difference)
            previous_gray_frame = grayscale_frame

            frame_snapshot = current_frame.copy()
            if total_frame_count % 6 == 0:
                sampled_keyframes.append(frame_snapshot)
            last_captured_frame = frame_snapshot

            _, detected_faces = face_detector.detect(current_frame)
            if detected_faces is not None and len(detected_faces) > 0:
                total_frame_area = float(frame_width * frame_height)
                frame_has_closeup_portrait = False
                for face_record in detected_faces:
                    box_x, box_y, box_width, box_height = [int(value) for value in face_record[:4]]
                    face_area_ratio = (max(0, box_width) * max(0, box_height)) / total_frame_area
                    if face_area_ratio > 0.25:
                        frame_has_closeup_portrait = True
                    blur_detected_face_region(current_frame, box_x, box_y, box_width, box_height)
                    total_blurred_face_boxes += 1

                if frame_has_closeup_portrait:
                    closeup_portrait_frame_count += 1

            video_writer.write(current_frame)
            total_frame_count += 1

            if total_frame_count >= 180:
                break

        video_reader.release()
        if video_writer is not None:
            video_writer.release()

        if total_frame_count < 8:
            output_result_and_exit({"status": "rejected", "reason": "too_few_video_frames"}, 0)

        if clip_duration_seconds <= 0.0:
            if last_frame_pos_msec > 100.0:
                clip_duration_seconds = last_frame_pos_msec / 1000.0
            else:
                clip_duration_seconds = float(total_frame_count) / max(5.0, float(target_fps))
        if clip_duration_seconds < 1.5 or clip_duration_seconds > 6.5:
            output_result_and_exit(
                {
                    "status": "rejected",
                    "reason": "video_duration_out_of_bounds",
                    "duration_seconds": round(clip_duration_seconds, 2),
                },
                0,
            )

        average_brightness = float(np.mean(brightness_samples))
        average_sharpness = float(np.mean(sharpness_samples))
        average_motion = float(np.mean(motion_deltas)) if motion_deltas else 0.0

        if average_brightness < 18.0:
            output_result_and_exit({"status": "rejected", "reason": "video_too_dark_or_covered"}, 0)

        if average_sharpness < 10.0:
            output_result_and_exit({"status": "rejected", "reason": "video_too_blurry"}, 0)

        if len(motion_deltas) >= 8 and average_motion < 0.25:
            output_result_and_exit({"status": "rejected", "reason": "video_appears_static_or_frozen"}, 0)

        if closeup_portrait_frame_count >= 3:
            output_result_and_exit({"status": "rejected", "reason": "closeup_person_portrait_not_allowed"}, 0)

        # Evaluate up to 8 evenly spaced keyframes across the entire clip duration (including end) so late frames cannot evade moderation.
        if last_captured_frame is not None and (not sampled_keyframes or (total_frame_count - 1) % 6 != 0):
            sampled_keyframes.append(last_captured_frame)
        if len(sampled_keyframes) > 8:
            evenly_spaced_indices = [
                int(round(slot * (len(sampled_keyframes) - 1) / 7.0)) for slot in range(8)
            ]
            sampled_keyframes = [sampled_keyframes[index] for index in dict.fromkeys(evenly_spaced_indices)]

        nsfw_passed, nsfw_status = run_explicit_content_check(sampled_keyframes)
        if not nsfw_passed:
            output_result_and_exit({"status": "rejected", "reason": nsfw_status}, 0)

        models_directory = os.path.join(script_directory, "models")
        clip_result = run_clip_relevance_validation(
            sampled_keyframes, recon_tag, requester_note, models_directory
        )
        if not clip_result.get("passed", True):
            output_result_and_exit(
                {
                    "status": "rejected",
                    "reason": "ai_scene_mismatch",
                    "ai_match_status": "rejected",
                    "ai_match_score": clip_result.get("ai_match_score", 0.0),
                    "ai_match_summary": clip_result.get("ai_match_summary", ""),
                },
                0,
            )

        ffmpeg_executable = shutil.which("ffmpeg") or "ffmpeg"
        encode_command = [
            ffmpeg_executable,
            "-y",
            "-i",
            temporary_uncompressed_path,
            "-an",
            "-c:v",
            "libx264",
            "-profile:v",
            "baseline",
            "-level",
            "3.0",
            "-pix_fmt",
            "yuv420p",
            "-crf",
            "26",
            "-movflags",
            "+faststart",
            blurred_output_mp4_path,
        ]
        encode_process = subprocess.run(encode_command, capture_output=True, text=True, timeout=25)
        if encode_process.returncode != 0 or not os.path.isfile(blurred_output_mp4_path):
            output_result_and_exit({"status": "rejected", "reason": "ffmpeg_transcode_failed"}, 0)

        output_result_and_exit(
            {
                "status": "approved",
                "frame_count": total_frame_count,
                "duration_seconds": round(clip_duration_seconds, 2),
                "blurred_face_boxes": total_blurred_face_boxes,
                "nsfw_check": nsfw_status,
                "ai_match_status": clip_result.get("ai_match_status", "borderline"),
                "ai_match_score": clip_result.get("ai_match_score", 0.5),
                "ai_match_summary": clip_result.get("ai_match_summary", ""),
                "average_brightness": round(average_brightness, 1),
                "average_sharpness": round(average_sharpness, 1),
            },
            0,
        )
    finally:
        if os.path.exists(temporary_uncompressed_path):
            os.remove(temporary_uncompressed_path)


if __name__ == "__main__":
    try:
        main()
    except SystemExit:
        raise
    except Exception:
        output_result_and_exit({"status": "rejected", "reason": "worker_runtime_error"}, 1)
