"""Tests for cosine and Euclidean metrics on raw BoW vectors."""

import math

import numpy as np
import pytest

from app.similarity import compute_similarity


def test_identical_nonempty_vectors():
    v = [3, 1, 0, 2]
    result = compute_similarity(v, v)
    assert result.cosine_similarity == 1.0
    assert result.cosine_distance == 0.0
    assert result.euclidean_distance == 0.0


def test_disjoint_vocabulary_cosine_zero():
    a = [2, 3, 0, 0]
    b = [0, 0, 4, 1]
    result = compute_similarity(a, b)
    assert result.cosine_similarity == 0.0
    assert result.cosine_distance == 1.0


def test_cosine_and_euclidean_formulas():
    a = np.array([1.0, 2.0, 3.0])
    b = np.array([2.0, 0.0, 1.0])
    expected_cos = float(np.dot(a, b) / (np.linalg.norm(a) * np.linalg.norm(b)))
    expected_euc = float(np.sqrt(np.sum((a - b) ** 2)))
    result = compute_similarity(a.tolist(), b.tolist())
    assert math.isclose(result.cosine_similarity, expected_cos, rel_tol=1e-5)
    assert math.isclose(result.cosine_distance, 1 - expected_cos, rel_tol=1e-5)
    assert math.isclose(result.euclidean_distance, expected_euc, rel_tol=1e-5)


def test_scaling_preserves_cosine_changes_euclidean():
    a = [1, 2, 3, 0]
    b = [2, 4, 6, 0]  # b = 2 * a
    result = compute_similarity(a, b)
    assert math.isclose(result.cosine_similarity, 1.0, abs_tol=1e-6)
    assert result.euclidean_distance > 0


def test_zero_vector_raises():
    with pytest.raises(ValueError):
        compute_similarity([0, 0, 0], [1, 2, 3])


def test_empty_vector_raises():
    with pytest.raises(ValueError):
        compute_similarity([], [1, 2])


def test_comparable_transforms_and_calculation():
    a = [1, 2, 3]
    b = [2, 0, 1]
    result = compute_similarity(a, b)
    data = result.to_dict()

    assert 0 <= data["relative_euclidean_distance"] <= 1
    assert 0 < data["euclidean_similarity"] <= 1
    assert math.isclose(
        data["euclidean_similarity"],
        1 / (1 + data["euclidean_distance"]),
        rel_tol=1e-5,
    )
    assert "dot_product" in data["calculation"]["components"]
    assert "cosine_similarity" in data["calculation"]["steps"]
    assert data["comparable"]["as_similarity"]["cosine_similarity"] == data["cosine_similarity"]

