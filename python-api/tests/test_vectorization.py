"""Tests for Bag of Words vectorization."""

import pytest

from app.vectorization import build_bow_vectors


def test_shared_vocabulary_same_dimensions():
    tokens_a = ["گوشی", "هوشمند", "دوربین", "گوشی"]
    tokens_b = ["گوشی", "باتری", "شارژ"]
    bow = build_bow_vectors(tokens_a, tokens_b)
    assert bow.vocabulary_size == len(bow.vocabulary)
    assert len(bow.vector_a) == len(bow.vector_b) == bow.vocabulary_size
    assert "گوشی" in bow.shared_words
    assert "دوربین" in bow.unique_to_a
    assert "باتری" in bow.unique_to_b


def test_raw_word_frequency_vectors():
    tokens_a = ["a", "a", "b"]
    tokens_b = ["a", "c", "c", "c"]
    bow = build_bow_vectors(tokens_a, tokens_b)
    idx = {term: i for i, term in enumerate(bow.vocabulary)}
    assert bow.vector_a[idx["a"]] == 2
    assert bow.vector_a[idx["b"]] == 1
    assert bow.vector_a[idx["c"]] == 0
    assert bow.vector_b[idx["a"]] == 1
    assert bow.vector_b[idx["c"]] == 3
    # Ensure integers (raw counts), not normalized floats
    assert all(isinstance(v, int) for v in bow.vector_a)
    assert all(isinstance(v, int) for v in bow.vector_b)


def test_both_empty_raises():
    with pytest.raises(ValueError):
        build_bow_vectors([], [])
