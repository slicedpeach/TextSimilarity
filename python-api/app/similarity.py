"""Cosine similarity/distance and Euclidean distance on raw BoW count vectors."""

from __future__ import annotations

from dataclasses import dataclass, field

import numpy as np


@dataclass
class SimilarityResult:
    cosine_similarity: float
    cosine_distance: float
    euclidean_distance: float
    relative_euclidean_distance: float
    euclidean_similarity: float
    interpretation: str
    calculation: dict = field(default_factory=dict)

    def to_dict(self) -> dict:
        return {
            "cosine_similarity": self.cosine_similarity,
            "cosine_similarity_percent": round(self.cosine_similarity * 100, 2),
            "cosine_distance": self.cosine_distance,
            "euclidean_distance": self.euclidean_distance,
            # Comparable companions on a shared 0–1 style scale (raw Euclidean stays absolute).
            "relative_euclidean_distance": self.relative_euclidean_distance,
            "euclidean_similarity": self.euclidean_similarity,
            "euclidean_similarity_percent": round(self.euclidean_similarity * 100, 2),
            "comparable": {
                "as_similarity": {
                    "cosine_similarity": self.cosine_similarity,
                    "euclidean_similarity": self.euclidean_similarity,
                    "note": (
                        "Both values are in (0, 1]: higher means more similar. "
                        "Euclidean similarity uses 1 / (1 + raw Euclidean) so the "
                        "unbounded distance can be compared with cosine similarity."
                    ),
                },
                "as_distance": {
                    "cosine_distance": self.cosine_distance,
                    "relative_euclidean_distance": self.relative_euclidean_distance,
                    "note": (
                        "Both values are in [0, 1]: lower means more similar. "
                        "Relative Euclidean = raw Euclidean / (||A|| + ||B||)."
                    ),
                },
            },
            "calculation": self.calculation,
            "interpretation": self.interpretation,
        }


def compute_similarity(vector_a: list[int] | np.ndarray, vector_b: list[int] | np.ndarray) -> SimilarityResult:
    """
    Compute cosine similarity, cosine distance, and Euclidean distance.

    Uses raw integer frequencies. Does NOT L2-normalize before Euclidean distance.
    Also returns comparable transforms so cosine and Euclidean can be read side by side.
    """
    a = np.asarray(vector_a, dtype=float)
    b = np.asarray(vector_b, dtype=float)

    if a.size == 0 or b.size == 0:
        raise ValueError("Empty vectors cannot be compared.")

    if a.shape != b.shape:
        raise ValueError("Vector dimensions do not match.")

    norm_a = float(np.linalg.norm(a))
    norm_b = float(np.linalg.norm(b))

    if norm_a == 0.0 or norm_b == 0.0:
        raise ValueError(
            "At least one word-frequency vector is zero "
            "(text became empty after preprocessing)."
        )

    dot = float(np.dot(a, b))
    # Cosine similarity = dot(A, B) / (||A|| * ||B||)
    cosine_sim = float(dot / (norm_a * norm_b))
    # Clamp tiny floating-point noise into [0, 1] for nonnegative BoW vectors
    cosine_sim = max(0.0, min(1.0, cosine_sim))

    cosine_dist = 1.0 - cosine_sim

    squared_diffs = (a - b) ** 2
    squared_diff_sum = float(np.sum(squared_diffs))
    euclidean = float(np.sqrt(squared_diff_sum))

    # Comparable transforms (raw Euclidean remains the primary absolute distance).
    denom = norm_a + norm_b
    relative_euclidean = float(euclidean / denom) if denom > 0 else 0.0
    relative_euclidean = max(0.0, min(1.0, relative_euclidean))
    euclidean_similarity = float(1.0 / (1.0 + euclidean))

    # Per-dimension contributions for educational display (non-zero diffs only, capped).
    term_contributions: list[dict] = []
    for i, (ai, bi, sq) in enumerate(zip(a.tolist(), b.tolist(), squared_diffs.tolist())):
        if sq == 0 and ai == 0 and bi == 0:
            continue
        if ai == 0 and bi == 0:
            continue
        term_contributions.append(
            {
                "index": i,
                "a": int(ai),
                "b": int(bi),
                "diff": float(ai - bi),
                "squared_diff": float(sq),
            }
        )
    term_contributions.sort(key=lambda row: abs(row["diff"]), reverse=True)

    calculation = {
        "formulas": {
            "cosine_similarity": "dot(A, B) / (||A|| * ||B||)",
            "cosine_distance": "1 - cosine_similarity",
            "euclidean_distance": "sqrt(sum_i (A_i - B_i)^2)",
            "relative_euclidean_distance": "euclidean_distance / (||A|| + ||B||)",
            "euclidean_similarity": "1 / (1 + euclidean_distance)",
        },
        "components": {
            "dot_product": round(dot, 6),
            "norm_a": round(norm_a, 6),
            "norm_b": round(norm_b, 6),
            "squared_diff_sum": round(squared_diff_sum, 6),
            "dimension": int(a.size),
        },
        "steps": {
            "cosine_similarity": (
                f"{dot:.6f} / ({norm_a:.6f} * {norm_b:.6f}) = {cosine_sim:.6f}"
            ),
            "cosine_distance": f"1 - {cosine_sim:.6f} = {cosine_dist:.6f}",
            "euclidean_distance": f"sqrt({squared_diff_sum:.6f}) = {euclidean:.6f}",
            "relative_euclidean_distance": (
                f"{euclidean:.6f} / ({norm_a:.6f} + {norm_b:.6f}) = {relative_euclidean:.6f}"
            ),
            "euclidean_similarity": (
                f"1 / (1 + {euclidean:.6f}) = {euclidean_similarity:.6f}"
            ),
        },
        "top_dimension_diffs": term_contributions[:30],
    }

    interpretation = interpret_metrics(
        cosine_sim, cosine_dist, euclidean, euclidean_similarity, relative_euclidean, a, b
    )

    return SimilarityResult(
        cosine_similarity=round(cosine_sim, 6),
        cosine_distance=round(cosine_dist, 6),
        euclidean_distance=round(euclidean, 6),
        relative_euclidean_distance=round(relative_euclidean, 6),
        euclidean_similarity=round(euclidean_similarity, 6),
        interpretation=interpretation,
        calculation=calculation,
    )


def interpret_metrics(
    cosine_sim: float,
    cosine_dist: float,
    euclidean: float,
    euclidean_sim: float,
    relative_euclidean: float,
    a: np.ndarray,
    b: np.ndarray,
) -> str:
    """Educational interpretation in English based on measured values."""
    parts: list[str] = []

    if cosine_sim >= 0.75:
        parts.append(
            f"Cosine similarity is {cosine_sim:.4f}: relative word distributions are very close."
        )
    elif cosine_sim >= 0.4:
        parts.append(
            f"Cosine similarity is {cosine_sim:.4f}: moderate lexical overlap."
        )
    elif cosine_sim > 0:
        parts.append(
            f"Cosine similarity is {cosine_sim:.4f}: only limited shared vocabulary."
        )
    else:
        parts.append(
            "Cosine similarity is 0: no meaningful shared vocabulary."
        )

    parts.append(
        f"Comparable view — cosine similarity {cosine_sim:.4f} vs Euclidean similarity "
        f"{euclidean_sim:.4f} (both higher = more similar)."
    )
    parts.append(
        f"Comparable distances — cosine distance {cosine_dist:.4f} vs relative Euclidean "
        f"{relative_euclidean:.4f} (both lower = more similar). Raw Euclidean remains {euclidean:.4f}."
    )

    sum_a = float(np.sum(a))
    sum_b = float(np.sum(b))
    if sum_a > 0 and sum_b > 0:
        ratio = max(sum_a, sum_b) / min(sum_a, sum_b)
        if cosine_sim >= 0.6 and ratio >= 1.5:
            parts.append(
                "Teaching note: cosine can stay high while raw Euclidean grows when documents "
                "share direction but differ in length/magnitude."
            )

    return " ".join(parts)
