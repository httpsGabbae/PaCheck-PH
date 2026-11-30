import sys

import cv2
import numpy as np


def main() -> None:
    if len(sys.argv) != 2:
        sys.exit(1)

    output_avi_path = sys.argv[1]
    video_writer = cv2.VideoWriter(
        output_avi_path, cv2.VideoWriter_fourcc(*"MJPG"), 15.0, (640, 480)
    )

    for frame_index in range(45):
        frame = np.zeros((480, 640, 3), dtype=np.uint8)
        cv2.rectangle(frame, (0, 0), (640, 220), (235, 190, 130), -1)
        cv2.circle(frame, (120 + frame_index * 2, 70), 28, (255, 255, 255), -1)
        cv2.circle(frame, (155 + frame_index * 2, 75), 22, (255, 255, 255), -1)
        cv2.rectangle(frame, (0, 220), (640, 480), (75, 78, 82), -1)
        cv2.rectangle(frame, (0, 210), (640, 245), (185, 185, 180), -1)
        for building_x in range(10, 600, 110):
            cv2.rectangle(frame, (building_x, 110), (building_x + 85, 220), (195, 205, 215), -1)
            cv2.rectangle(frame, (building_x + 15, 130), (building_x + 45, 175), (110, 135, 160), -1)
        for dash_x in range(0, 640, 120):
            shifted_x = (dash_x + frame_index * 8) % 640
            cv2.rectangle(frame, (shifted_x, 340), (shifted_x + 50, 352), (245, 245, 245), -1)
        cv2.rectangle(frame, (80 + frame_index * 7, 270), (190 + frame_index * 7, 325), (45, 60, 180), -1)
        cv2.rectangle(frame, (360 - frame_index * 5, 365), (480 - frame_index * 5, 425), (170, 170, 175), -1)
        video_writer.write(frame)

    video_writer.release()


if __name__ == "__main__":
    main()
