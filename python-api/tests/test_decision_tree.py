"""Tests for Gain Ratio decision trees on categorical data."""

from fastapi.testclient import TestClient

from app.decision_tree import entropy, run_decision_tree_on_input
from app.main import app
from app.tree_dataset import load_builtin

client = TestClient(app)


def test_play_tennis_root_is_outlook():
    result = run_decision_tree_on_input(dataset_id="play_tennis", max_depth=8)
    assert result["summary"]["root_attribute"] == "outlook"
    assert result["tree"]["type"] == "split"
    assert "overcast" in result["tree"]["children"]
    assert result["tree"]["children"]["overcast"]["type"] == "leaf"
    assert result["tree"]["children"]["overcast"]["prediction"] == "yes"
    assert result["summary"]["train_accuracy"] == 1.0
    assert result["summary"]["leaf_count"] >= 3
    outlook = next(row for row in result["root_scores"] if row["attribute"] == "outlook")
    temperature = next(
        row for row in result["root_scores"] if row["attribute"] == "temperature"
    )
    assert outlook["gain_ratio"] > temperature["gain_ratio"]


def test_entropy_pure_and_balanced():
    assert entropy(["yes", "yes", "yes"]) == 0.0
    assert abs(entropy(["yes", "no"]) - 1.0) < 1e-9


def test_rejects_continuous_numeric_column():
    csv_text = "age,label\n21.5,yes\n33.2,no\n41.8,yes\n19.1,no\n55.0,yes\n62.4,no\n"
    try:
        run_decision_tree_on_input(csv_text=csv_text, target="label")
        raise AssertionError("continuous column should be rejected")
    except ValueError as exc:
        assert "continuous" in str(exc).lower()


def test_custom_categorical_csv():
    csv_text = (
        "color,shape,class\n"
        "red,round,apple\n"
        "red,round,apple\n"
        "yellow,long,banana\n"
        "yellow,long,banana\n"
        "green,round,apple\n"
    )
    result = run_decision_tree_on_input(csv_text=csv_text, target="class")
    assert result["dataset"]["id"] == "custom"
    assert result["summary"]["row_count"] == 5
    assert result["tree"]["type"] in {"split", "leaf"}


def test_tree_endpoints():
    datasets = client.get("/tree/datasets")
    assert datasets.status_code == 200
    ids = {d["id"] for d in datasets.json()["datasets"]}
    assert "student_result" in ids
    assert "play_tennis" in ids

    preview = client.get("/tree/dataset")
    assert preview.status_code == 200
    body = preview.json()
    assert body["id"] == "student_result"
    assert body["row_count"] == 100
    assert len(body["sample_rows"]) == 100

    run = client.post("/tree/run", json={"dataset_id": "student_result", "max_depth": 6})
    assert run.status_code == 200
    result = run.json()
    assert result["summary"]["row_count"] == 100
    assert result["summary"]["root_attribute"]
    assert result["rules"]


def test_builtin_file_has_header():
    columns, records = load_builtin("student_result")[1:]
    assert columns[-1] == "result"
    assert len(records) == 100
