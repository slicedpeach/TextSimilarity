"""Load bundled public categorical / market-basket datasets."""

from __future__ import annotations

from pathlib import Path
from typing import Any


DATA_DIR = Path(__file__).resolve().parent.parent / "data"

DATASETS: dict[str, dict[str, Any]] = {
    "groceries": {
        "id": "groceries",
        "name": "Groceries (Market Basket)",
        "source": (
            "Public groceries transactions dataset commonly used for association "
            "rule mining (Hahsler / Machine-Learning-with-R-datasets)."
        ),
        "source_url": (
            "https://github.com/stedy/Machine-Learning-with-R-datasets/blob/master/groceries.csv"
        ),
        "file": "groceries.csv",
        "format": "one transaction per line, comma-separated items",
        "description": (
            "Categorical market-basket data: each row is a customer basket "
            "(set of grocery product names)."
        ),
    }
}


def list_datasets() -> list[dict[str, Any]]:
    rows = []
    for meta in DATASETS.values():
        path = DATA_DIR / meta["file"]
        info = {
            "id": meta["id"],
            "name": meta["name"],
            "source": meta["source"],
            "source_url": meta["source_url"],
            "format": meta["format"],
            "description": meta["description"],
            "available": path.is_file(),
        }
        if path.is_file():
            transactions = load_transactions(meta["id"])
            items = {item for basket in transactions for item in basket}
            info["transaction_count"] = len(transactions)
            info["unique_item_count"] = len(items)
        rows.append(info)
    return rows


def get_dataset_meta(dataset_id: str) -> dict[str, Any]:
    if dataset_id not in DATASETS:
        raise KeyError(f"Unknown dataset '{dataset_id}'.")
    return DATASETS[dataset_id]


def load_transactions(
    dataset_id: str = "groceries",
    *,
    max_transactions: int | None = None,
) -> list[frozenset[str]]:
    meta = get_dataset_meta(dataset_id)
    path = DATA_DIR / meta["file"]
    if not path.is_file():
        raise FileNotFoundError(f"Dataset file missing: {path}")

    transactions: list[frozenset[str]] = []
    with path.open(encoding="utf-8") as handle:
        for line in handle:
            raw = line.strip()
            if not raw:
                continue
            items = [part.strip() for part in raw.split(",") if part.strip()]
            if items:
                transactions.append(frozenset(items))
            if max_transactions is not None and len(transactions) >= max_transactions:
                break

    if not transactions:
        raise ValueError(f"Dataset '{dataset_id}' contained no transactions.")
    return transactions


def dataset_preview(
    dataset_id: str = "groceries",
    *,
    sample_size: int = 12,
    max_transactions: int | None = None,
) -> dict[str, Any]:
    meta = get_dataset_meta(dataset_id)
    transactions = load_transactions(dataset_id, max_transactions=max_transactions)
    items = {item for basket in transactions for item in basket}
    sample = [
        {"index": idx, "items": sorted(basket), "size": len(basket)}
        for idx, basket in enumerate(transactions[:sample_size])
    ]
    return {
        "id": meta["id"],
        "name": meta["name"],
        "source": meta["source"],
        "source_url": meta["source_url"],
        "description": meta["description"],
        "format": meta["format"],
        "transaction_count": len(transactions),
        "unique_item_count": len(items),
        "avg_basket_size": round(
            sum(len(t) for t in transactions) / len(transactions), 3
        ),
        "sample_transactions": sample,
    }
