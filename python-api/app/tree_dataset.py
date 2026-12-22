"""Load categorical classification datasets for Gain Ratio trees."""

from __future__ import annotations

import csv
import io
from pathlib import Path
from typing import Any


DATA_DIR = Path(__file__).resolve().parent.parent / "data"

DEFAULT_TREE_DATASET = "student_result"

TREE_DATASETS: dict[str, dict[str, Any]] = {
    "student_result": {
        "id": "student_result",
        "name": "Student Result (100 rows)",
        "file": "student_result.csv",
        "target": "result",
        "description": (
            "Categorical student records: study, attendance, assignment, and sleep "
            "predict pass/fail. All columns are discrete labels."
        ),
        "source": "Bundled 100-row teaching table for Gain Ratio trees.",
    },
    "play_tennis": {
        "id": "play_tennis",
        "name": "Play Tennis (Quinlan)",
        "file": "play_tennis.csv",
        "target": "play",
        "description": (
            "Classic categorical weather dataset used to illustrate C4.5 / Gain Ratio. "
            "All attributes are discrete."
        ),
        "source": "Quinlan Play Tennis example (14 rows, 4 attributes + class).",
    },
}


def list_tree_datasets() -> list[dict[str, Any]]:
    rows = []
    for meta in TREE_DATASETS.values():
        path = DATA_DIR / meta["file"]
        info = {
            "id": meta["id"],
            "name": meta["name"],
            "target": meta["target"],
            "description": meta["description"],
            "source": meta["source"],
            "available": path.is_file(),
        }
        if path.is_file():
            columns, records = load_csv_file(path)
            info["row_count"] = len(records)
            info["columns"] = columns
        rows.append(info)
    return rows


def get_tree_dataset_meta(dataset_id: str) -> dict[str, Any]:
    if dataset_id not in TREE_DATASETS:
        raise KeyError(f"Unknown dataset '{dataset_id}'.")
    return TREE_DATASETS[dataset_id]


def load_csv_file(path: Path) -> tuple[list[str], list[dict[str, str]]]:
    with path.open(encoding="utf-8", newline="") as handle:
        return parse_csv_text(handle.read())


def parse_csv_text(text: str) -> tuple[list[str], list[dict[str, str]]]:
    raw = (text or "").strip()
    if not raw:
        raise ValueError("CSV text is empty.")
    reader = csv.DictReader(io.StringIO(raw))
    if not reader.fieldnames:
        raise ValueError("CSV must include a header row.")
    columns = [name.strip() for name in reader.fieldnames if name and name.strip()]
    if len(columns) < 2:
        raise ValueError("CSV needs at least one feature column and one target column.")
    records: list[dict[str, str]] = []
    for line_no, row in enumerate(reader, start=2):
        cleaned = {col: (row.get(col) or "").strip() for col in columns}
        if not any(cleaned.values()):
            continue
        if any(value == "" for value in cleaned.values()):
            raise ValueError(f"Empty cell on CSV line {line_no}. Fill every column.")
        records.append(cleaned)
    if len(records) < 2:
        raise ValueError("Need at least 2 data rows to build a tree.")
    return columns, records


def load_builtin(dataset_id: str) -> tuple[dict[str, Any], list[str], list[dict[str, str]]]:
    meta = get_tree_dataset_meta(dataset_id)
    path = DATA_DIR / meta["file"]
    if not path.is_file():
        raise FileNotFoundError(f"Dataset file missing: {path}")
    columns, records = load_csv_file(path)
    return meta, columns, records


def dataset_preview(dataset_id: str = DEFAULT_TREE_DATASET) -> dict[str, Any]:
    meta, columns, records = load_builtin(dataset_id)
    target = meta["target"]
    return {
        "id": meta["id"],
        "name": meta["name"],
        "description": meta["description"],
        "source": meta["source"],
        "target": target,
        "columns": columns,
        "feature_columns": [c for c in columns if c != target],
        "row_count": len(records),
        "class_values": sorted({row[target] for row in records}),
        "sample_rows": records,
        "rows": records,
    }
