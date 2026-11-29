"""Tests for Apriori frequent itemsets and association rules."""

from fastapi.testclient import TestClient

from app.apriori import run_apriori
from app.main import app

client = TestClient(app)


def test_apriori_toy_example():
    transactions = [
        frozenset(["milk", "bread", "butter"]),
        frozenset(["milk", "bread"]),
        frozenset(["milk", "diaper", "beer"]),
        frozenset(["bread", "butter"]),
        frozenset(["milk", "bread", "butter", "beer"]),
    ]
    result = run_apriori(transactions, min_support=0.4, min_confidence=0.6)
    assert result["frequent_itemset_count"] >= 3
    assert result["levels"][0]["k"] == 1
    assert any(row["itemset"] == ["milk"] for row in result["frequent_itemsets"])
    assert result["rule_count"] >= 1
    top = result["rules"][0]
    assert 0 < top["confidence"] <= 1
    assert top["lift"] > 0


def test_apriori_datasets_endpoint():
    response = client.get("/apriori/datasets")
    assert response.status_code == 200
    datasets = response.json()["datasets"]
    assert any(d["id"] == "groceries" and d["available"] for d in datasets)


def test_apriori_run_groceries():
    response = client.post(
        "/apriori/run",
        json={
            "dataset_id": "groceries",
            "min_support": 0.05,
            "min_confidence": 0.3,
            "max_length": 3,
            "max_transactions": 2000,
        },
    )
    assert response.status_code == 200
    data = response.json()
    assert data["dataset"]["id"] == "groceries"
    assert data["summary"]["frequent_itemset_count"] > 0
    assert len(data["levels"]) >= 1
    assert data["pipeline"]
    assert "min_support_count" in data["params"]
