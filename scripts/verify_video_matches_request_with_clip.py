import json
import os
import re
from functools import lru_cache

import cv2
import numpy as np
import onnxruntime as ort

# Zero-API-key ONNX CLIP (ViT-B/32 quantized) relevance validator.
# Runs strictly on CPU via onnxruntime + pure-Python CLIP BPE tokenizer (no PyTorch, no Rust DLLs).
# Scores whether sampled video frames match the requested public scene tag + optional requester note,
# and rejects obvious cheat/junk clips (ceilings, floors, blank walls, bedrooms, filming a screen).

TAG_POSITIVE_PROMPTS = {
    "queue_length": "an outdoor street view of a queue or line of people waiting outside an entrance or terminal",
    "street_flood_level": "an outdoor street photo showing road surface, rainwater, gutter, or street flood water",
    "store_open_status": "an outdoor photo of a shop entrance, storefront, market stall, or gate showing if it is open or closed",
    "crowd_density": "an outdoor public street, plaza, sidewalk, or walkway showing how crowded the area is",
    "road_traffic": "an outdoor road, highway, bridge, or intersection showing vehicles, traffic flow, or empty street",
    "weather_power": "an outdoor view of the sky, street weather, rain, streetlights, or public neighborhood visibility",
}

NEGATIVE_JUNK_PROMPTS = [
    "a close up of a blank ceiling, plain wall, floor, or dark pocket",
    "a computer monitor, laptop screen, television, or smartphone displaying a picture",
    "an indoor bedroom, bed, pillow, or private bathroom",
]


@lru_cache(maxsize=1)
def build_byte_to_unicode_map() -> dict[int, str]:
    base_bytes = (
        list(range(ord("!"), ord("~") + 1))
        + list(range(ord("¡"), ord("¬") + 1))
        + list(range(ord("®"), ord("ÿ") + 1))
    )
    mapped_chars = list(base_bytes)
    extra_offset = 0
    for byte_value in range(256):
        if byte_value not in base_bytes:
            base_bytes.append(byte_value)
            mapped_chars.append(256 + extra_offset)
            extra_offset += 1
    return dict(zip(base_bytes, [chr(code) for code in mapped_chars]))


class PurePythonClipTokenizer:
    def __init__(self, vocab_json_path: str, merges_txt_path: str) -> None:
        with open(vocab_json_path, "r", encoding="utf-8") as vocab_file:
            self.token_to_id: dict[str, int] = json.load(vocab_file)

        with open(merges_txt_path, "r", encoding="utf-8") as merges_file:
            merge_lines = [line.strip() for line in merges_file.read().splitlines()[1 : 49152 - 256 - 2 + 1] if line.strip()]
        self.bpe_ranks: dict[tuple[str, str], int] = {
            tuple(line.split()[:2]): rank for rank, line in enumerate(merge_lines) if len(line.split()) >= 2
        }
        self.byte_encoder = build_byte_to_unicode_map()
        self.start_token_id = self.token_to_id.get("<|startoftext|>", 49406)
        self.end_token_id = self.token_to_id.get("<|endoftext|>", 49407)
        self.word_pattern = re.compile(
            r"<\|startoftext\|>|<\|endoftext\|>|'s|'t|'re|'ve|'m|'ll|'d|[a-zA-Z]+|[0-9]|[^\s\w]+",
            re.IGNORECASE,
        )

    def apply_bpe(self, word_text: str) -> list[str]:
        if not word_text:
            return []
        symbols = tuple(word_text[:-1]) + (word_text[-1] + "</w>",)
        if len(symbols) == 1:
            return list(symbols)

        while True:
            adjacent_pairs = {(symbols[i], symbols[i + 1]) for i in range(len(symbols) - 1)}
            best_pair = min(adjacent_pairs, key=lambda pair: self.bpe_ranks.get(pair, float("inf")))
            if best_pair not in self.bpe_ranks:
                break
            first_part, second_part = best_pair
            merged_symbols = []
            index = 0
            while index < len(symbols):
                if index < len(symbols) - 1 and symbols[index] == first_part and symbols[index + 1] == second_part:
                    merged_symbols.append(first_part + second_part)
                    index += 2
                else:
                    merged_symbols.append(symbols[index])
                    index += 1
            symbols = tuple(merged_symbols)
            if len(symbols) == 1:
                break
        return list(symbols)

    def encode_batch(self, text_prompts: list[str], max_length: int = 77) -> tuple[np.ndarray, np.ndarray]:
        batch_input_ids = np.zeros((len(text_prompts), max_length), dtype=np.int64)
        batch_attention_mask = np.zeros((len(text_prompts), max_length), dtype=np.int64)

        for row_index, raw_prompt in enumerate(text_prompts):
            cleaned_prompt = re.sub(r"\s+", " ", raw_prompt.strip().lower())
            token_ids = [self.start_token_id]
            for word_match in self.word_pattern.findall(cleaned_prompt):
                encoded_word = "".join(self.byte_encoder[b] for b in word_match.encode("utf-8"))
                for bpe_piece in self.apply_bpe(encoded_word):
                    token_id = self.token_to_id.get(bpe_piece)
                    if token_id is not None:
                        token_ids.append(token_id)
            token_ids = token_ids[: max_length - 1] + [self.end_token_id]
            batch_input_ids[row_index, : len(token_ids)] = token_ids
            batch_attention_mask[row_index, : len(token_ids)] = 1

        return batch_input_ids, batch_attention_mask


def preprocess_frames_for_clip(bgr_frames: list[np.ndarray]) -> np.ndarray:
    mean_rgb = np.array([0.48145466, 0.4578275, 0.40821073], dtype=np.float32)
    std_rgb = np.array([0.26862954, 0.26130258, 0.27577711], dtype=np.float32)
    processed_batch = []

    for bgr_image in bgr_frames:
        rgb_image = cv2.cvtColor(bgr_image, cv2.COLOR_BGR2RGB)
        height, width = rgb_image.shape[:2]
        short_side = min(height, width)
        top = (height - short_side) // 2
        left = (width - short_side) // 2
        center_crop = rgb_image[top : top + short_side, left : left + short_side]
        resized_224 = cv2.resize(center_crop, (224, 224), interpolation=cv2.INTER_CUBIC).astype(np.float32) / 255.0
        normalized = (resized_224 - mean_rgb) / std_rgb
        chw_tensor = np.transpose(normalized, (2, 0, 1))
        processed_batch.append(chw_tensor)

    return np.stack(processed_batch, axis=0).astype(np.float32)


def extract_embedding_matrix(session: ort.InferenceSession, feed_dict: dict) -> np.ndarray:
    output_names = [output_meta.name for output_meta in session.get_outputs()]
    preferred_index = 0
    for index, name in enumerate(output_names):
        if "embed" in name.lower():
            preferred_index = index
            break
    raw_outputs = session.run(None, feed_dict)
    embedding_matrix = np.asarray(raw_outputs[preferred_index], dtype=np.float32)
    if embedding_matrix.ndim == 3:
        embedding_matrix = embedding_matrix[:, 0, :]
    norms = np.linalg.norm(embedding_matrix, axis=-1, keepdims=True)
    return embedding_matrix / np.maximum(norms, 1e-8)


def evaluate_video_relevance_with_clip(
    sampled_frames: list[np.ndarray],
    recon_tag: str,
    requester_note: str,
    models_directory: str,
) -> dict:
    clip_dir = os.path.join(models_directory, "clip")
    vision_model_path = os.path.join(clip_dir, "vision_model_quantized.onnx")
    text_model_path = os.path.join(clip_dir, "text_model_quantized.onnx")
    vocab_path = os.path.join(clip_dir, "vocab.json")
    merges_path = os.path.join(clip_dir, "merges.txt")

    if not all(os.path.isfile(p) for p in [vision_model_path, text_model_path, vocab_path, merges_path]):
        return {
            "passed": True,
            "ai_match_status": "clip_model_unavailable",
            "ai_match_score": None,
            "ai_match_summary": "Scene validator skipped (CLIP model not downloaded yet).",
        }

    if not sampled_frames:
        return {
            "passed": False,
            "ai_match_status": "rejected_mismatch",
            "ai_match_score": 0.0,
            "ai_match_summary": "No frames available for scene validation.",
        }

    base_positive = TAG_POSITIVE_PROMPTS.get(
        recon_tag, "an outdoor public street, road, entrance, or crowd view"
    )
    cleaned_note = requester_note.strip()
    positive_prompts = [base_positive]
    if cleaned_note:
        positive_prompts.append(f"an outdoor public scene showing {cleaned_note}")
    positive_prompts.append("a real outdoor public street, sidewalk, road, or building exterior")

    all_prompts = positive_prompts + NEGATIVE_JUNK_PROMPTS
    tokenizer = PurePythonClipTokenizer(vocab_path, merges_path)
    input_ids, attention_mask = tokenizer.encode_batch(all_prompts)

    session_options = ort.SessionOptions()
    session_options.intra_op_num_threads = 2
    vision_session = ort.InferenceSession(vision_model_path, sess_options=session_options, providers=["CPUExecutionProvider"])
    text_session = ort.InferenceSession(text_model_path, sess_options=session_options, providers=["CPUExecutionProvider"])

    pixel_tensor = preprocess_frames_for_clip(sampled_frames[:3])
    vision_input_name = vision_session.get_inputs()[0].name
    image_embeddings = extract_embedding_matrix(vision_session, {vision_input_name: pixel_tensor})
    average_image_embedding = np.mean(image_embeddings, axis=0, keepdims=True)
    average_image_embedding = average_image_embedding / np.maximum(np.linalg.norm(average_image_embedding), 1e-8)

    text_input_names = {inp.name for inp in text_session.get_inputs()}
    text_feed = {"input_ids": input_ids}
    if "attention_mask" in text_input_names:
        text_feed["attention_mask"] = attention_mask
    text_embeddings = extract_embedding_matrix(text_session, text_feed)

    cosine_scores = (average_image_embedding @ text_embeddings.T)[0]
    positive_count = len(positive_prompts)
    best_positive_score = float(np.max(cosine_scores[:positive_count]))
    best_negative_score = float(np.max(cosine_scores[positive_count:]))

    # Softmax margin between best positive outdoor/task prompt vs best negative junk/screen/bedroom prompt.
    temperature = 22.0
    exp_pos = float(np.exp(best_positive_score * temperature))
    exp_neg = float(np.exp(best_negative_score * temperature))
    match_probability = round(exp_pos / (exp_pos + exp_neg), 3)

    if match_probability < 0.42:
        return {
            "passed": False,
            "ai_match_status": "rejected_mismatch",
            "ai_match_score": match_probability,
            "ai_match_summary": "Clip looks like an indoor ceiling, blank surface, or screen instead of the requested outdoor spot.",
        }

    if match_probability >= 0.62:
        return {
            "passed": True,
            "ai_match_status": "ai_verified",
            "ai_match_score": match_probability,
            "ai_match_summary": f"AI verified outdoor scene match ({int(round(match_probability * 100))}% confidence).",
        }

    return {
        "passed": True,
        "ai_match_status": "borderline",
        "ai_match_score": match_probability,
        "ai_match_summary": f"Clip accepted for requester review ({int(round(match_probability * 100))}% match).",
    }
