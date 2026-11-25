"""Bag of Words vectorization with scikit-learn CountVectorizer."""

from __future__ import annotations

from dataclasses import dataclass

import numpy as np
from sklearn.feature_extraction.text import CountVectorizer


@dataclass
class BowResult:
    vocabulary: list[str]
    vocabulary_size: int
    vector_a: list[int]
    vector_b: list[int]
    top_terms_a: list[dict]
    top_terms_b: list[dict]
    shared_words: list[str]
    unique_to_a: list[str]
    unique_to_b: list[str]
    comparison_table: list[dict]

    def to_dict(self) -> dict:
        return {
            "vocabulary": self.vocabulary,
            "vocabulary_size": self.vocabulary_size,
            "vector_a": self.vector_a,
            "vector_b": self.vector_b,
            "top_terms_a": self.top_terms_a,
            "top_terms_b": self.top_terms_b,
            "shared_words": self.shared_words,
            "unique_to_a": self.unique_to_a,
            "unique_to_b": self.unique_to_b,
            "comparison_table": self.comparison_table,
        }


def _identity_tokenizer(tokens: list[str]) -> list[str]:
    return tokens


def build_bow_vectors(
    tokens_a: list[str],
    tokens_b: list[str],
    top_n: int = 15,
    comparison_terms: int = 20,
) -> BowResult:
    """
    Build shared-vocabulary raw integer count vectors from pre-tokenized texts.

    CountVectorizer is configured to accept pre-tokenized lists without a second
    tokenization/preprocessing pass.
    """
    if not tokens_a and not tokens_b:
        raise ValueError("Both documents are empty; cannot build vectors.")

    vectorizer = CountVectorizer(
        analyzer=_identity_tokenizer,
        lowercase=False,
        preprocessor=None,
        token_pattern=None,
    )

    # Fit on both documents so vocabulary is shared and dimensions match.
    matrix = vectorizer.fit_transform([tokens_a, tokens_b])
    vocabulary = list(vectorizer.get_feature_names_out())
    counts = matrix.toarray().astype(int)

    vector_a = counts[0].tolist()
    vector_b = counts[1].tolist()

    freq_a = dict(zip(vocabulary, vector_a))
    freq_b = dict(zip(vocabulary, vector_b))

    shared_words = sorted(
        [w for w in vocabulary if freq_a[w] > 0 and freq_b[w] > 0]
    )
    unique_to_a = sorted(
        [w for w in vocabulary if freq_a[w] > 0 and freq_b[w] == 0]
    )
    unique_to_b = sorted(
        [w for w in vocabulary if freq_b[w] > 0 and freq_a[w] == 0]
    )

    top_terms_a = _top_terms(freq_a, top_n)
    top_terms_b = _top_terms(freq_b, top_n)

    # Most relevant terms: union of tops, ranked by combined frequency
    candidate_terms = set(t["term"] for t in top_terms_a) | set(
        t["term"] for t in top_terms_b
    )
    if not candidate_terms:
        candidate_terms = set(vocabulary)

    ranked = sorted(
        candidate_terms,
        key=lambda t: (freq_a.get(t, 0) + freq_b.get(t, 0), t),
        reverse=True,
    )[:comparison_terms]

    comparison_table = [
        {
            "term": term,
            "freq_a": int(freq_a.get(term, 0)),
            "freq_b": int(freq_b.get(term, 0)),
        }
        for term in ranked
    ]

    return BowResult(
        vocabulary=vocabulary,
        vocabulary_size=len(vocabulary),
        vector_a=vector_a,
        vector_b=vector_b,
        top_terms_a=top_terms_a,
        top_terms_b=top_terms_b,
        shared_words=shared_words,
        unique_to_a=unique_to_a,
        unique_to_b=unique_to_b,
        comparison_table=comparison_table,
    )


def _top_terms(freq: dict[str, int], n: int) -> list[dict]:
    items = sorted(freq.items(), key=lambda x: (-x[1], x[0]))
    return [{"term": term, "count": int(count)} for term, count in items[:n] if count > 0]


def vectors_as_numpy(vector_a: list[int], vector_b: list[int]) -> tuple[np.ndarray, np.ndarray]:
    return np.asarray(vector_a, dtype=float), np.asarray(vector_b, dtype=float)
