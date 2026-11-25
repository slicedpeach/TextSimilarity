"""API and validation tests."""

import pytest
from fastapi.testclient import TestClient

from app.extraction import ExtractionError, validate_url
from app.main import app

client = TestClient(app)


def test_health():
    response = client.get("/health")
    assert response.status_code == 200
    assert response.json()["status"] == "ok"


def test_compare_demo_same_event():
    response = client.post(
        "/compare",
        json={
            "demo_id": "same_event",
            "options": {"remove_stopwords": True, "stemming": False},
        },
    )
    assert response.status_code == 200
    data = response.json()
    assert "metrics" in data
    assert 0 <= data["metrics"]["cosine_similarity"] <= 1
    assert data["metrics"]["euclidean_distance"] >= 0
    assert data["bag_of_words"]["vocabulary_size"] > 0


def test_compare_manual_text():
    response = client.post(
        "/compare",
        json={
            "article_a": {
                "text": "گوشی هوشمند جدید با دوربین پیشرفته و پردازنده قدرتمند معرفی شد.",
                "title": "A",
                "source": "zoomit",
            },
            "article_b": {
                "text": "گوشی جدید با دوربین و پردازنده قدرتمند در بازار عرضه شد.",
                "title": "B",
                "source": "digiato",
            },
            "options": {"remove_stopwords": True, "stemming": False},
        },
    )
    assert response.status_code == 200
    data = response.json()
    assert data["metrics"]["cosine_similarity"] > 0


def test_empty_text_validation_error():
    response = client.post(
        "/compare",
        json={
            "article_a": {"text": ""},
            "article_b": {"text": "متن کافی برای آزمایش پیش‌پردازش فارسی"},
        },
    )
    assert response.status_code == 422


def test_unsafe_url_rejected():
    with pytest.raises(ExtractionError):
        validate_url("https://evil.example.com/article")

    response = client.post(
        "/compare",
        json={
            "article_a": {"url": "https://evil.example.com/x"},
            "article_b": {
                "text": "متن نمونه برای مقایسه مقالات فارسی فناوری و گوشی هوشمند"
            },
        },
    )
    assert response.status_code == 422


def test_demos_list():
    response = client.get("/demos")
    assert response.status_code == 200
    demos = response.json()["demos"]
    ids = {d["id"] for d in demos}
    assert "same_event" in ids
    assert "unrelated" in ids
    assert "similar_distribution_different_length" in ids


def test_length_scaling_demo_behavior():
    """Scenario 3: high cosine, larger Euclidean than identical short texts."""
    response = client.post(
        "/compare",
        json={
            "demo_id": "similar_distribution_different_length",
            "options": {"remove_stopwords": True, "stemming": False},
        },
    )
    assert response.status_code == 200
    metrics = response.json()["metrics"]
    assert metrics["cosine_similarity"] >= 0.9
    assert metrics["euclidean_distance"] > 0
