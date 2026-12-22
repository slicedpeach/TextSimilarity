"""C4.5-style decision tree using Gain Ratio on categorical attributes."""

from __future__ import annotations

import math
from collections import Counter, defaultdict
from typing import Any

from app.tree_dataset import dataset_preview, load_builtin, parse_csv_text


PIPELINE_STEPS = [
    "Load a categorical table (no continuous numeric columns)",
    "Compute class entropy of the current subset",
    "For each unused attribute: Information Gain, Split Info, Gain Ratio",
    "Split on the attribute with the highest Gain Ratio",
    "Recurse on each attribute value (multi-way split)",
    "Stop at pure leaves, empty subsets, or when no attributes remain",
    "Render the tree and score training accuracy",
]


def _is_number(value: str) -> bool:
    try:
        float(value)
        return True
    except ValueError:
        return False


def is_continuous_column(values: list[str]) -> bool:
    """Reject columns that look like continuous numeric measurements."""
    if not values or not all(_is_number(v) for v in values):
        return False
    unique = {float(v) for v in values}
    has_fraction = any(("." in v) or ("e" in v.lower()) for v in values)
    n = len(values)
    if has_fraction and len(unique) > 5:
        return True
    if len(unique) > 12 and (len(unique) / max(n, 1)) > 0.4:
        return True
    return False


def validate_categorical_table(
    columns: list[str],
    records: list[dict[str, str]],
    target: str,
) -> list[str]:
    if target not in columns:
        raise ValueError(f"Target column '{target}' is not in the CSV header.")
    features = [c for c in columns if c != target]
    if not features:
        raise ValueError("Need at least one feature column besides the target.")

    class_values = [row[target] for row in records]
    if is_continuous_column(class_values):
        raise ValueError(
            f"Target '{target}' looks continuous. Use a discrete class label."
        )

    for col in features:
        values = [row[col] for row in records]
        if is_continuous_column(values):
            raise ValueError(
                f"Column '{col}' looks like continuous numeric data. "
                "This assignment accepts categorical / discrete values only. "
                "Discretize the column (for example low/medium/high) and try again."
            )
    return features


def entropy(labels: list[str]) -> float:
    n = len(labels)
    if n == 0:
        return 0.0
    total = 0.0
    for count in Counter(labels).values():
        p = count / n
        if p > 0:
            total -= p * math.log2(p)
    return total


def majority_class(labels: list[str]) -> str:
    counts = Counter(labels)
    return sorted(counts.items(), key=lambda kv: (-kv[1], kv[0]))[0][0]


def class_counts(labels: list[str]) -> dict[str, int]:
    return dict(sorted(Counter(labels).items()))


def attribute_scores(
    records: list[dict[str, str]],
    attribute: str,
    target: str,
) -> dict[str, Any]:
    labels = [row[target] for row in records]
    n = len(records)
    parent_entropy = entropy(labels)
    groups: dict[str, list[str]] = defaultdict(list)
    for row in records:
        groups[row[attribute]].append(row[target])

    remainder = 0.0
    split_info = 0.0
    partitions = []
    for value, part_labels in sorted(groups.items()):
        weight = len(part_labels) / n
        part_entropy = entropy(part_labels)
        remainder += weight * part_entropy
        if weight > 0:
            split_info -= weight * math.log2(weight)
        partitions.append(
            {
                "value": value,
                "count": len(part_labels),
                "entropy": round(part_entropy, 6),
                "class_counts": class_counts(part_labels),
            }
        )

    info_gain = parent_entropy - remainder
    gain_ratio = info_gain / split_info if split_info > 1e-12 else 0.0
    return {
        "attribute": attribute,
        "entropy": round(parent_entropy, 6),
        "info_gain": round(info_gain, 6),
        "split_info": round(split_info, 6),
        "gain_ratio": round(gain_ratio, 6),
        "partitions": partitions,
    }


def _leaf(records: list[dict[str, str]], target: str, reason: str) -> dict[str, Any]:
    labels = [row[target] for row in records]
    predicted = majority_class(labels) if labels else None
    return {
        "type": "leaf",
        "reason": reason,
        "samples": len(records),
        "class_counts": class_counts(labels),
        "entropy": round(entropy(labels), 6),
        "prediction": predicted,
    }


def build_tree(
    records: list[dict[str, str]],
    attributes: list[str],
    target: str,
    *,
    max_depth: int,
    depth: int = 0,
) -> dict[str, Any]:
    labels = [row[target] for row in records]
    if not records:
        return _leaf(records, target, "empty")
    if len(set(labels)) == 1:
        return _leaf(records, target, "pure")
    if not attributes or depth >= max_depth:
        return _leaf(records, target, "stop")

    scored = [attribute_scores(records, attr, target) for attr in attributes]
    scored.sort(key=lambda row: (-row["gain_ratio"], -row["info_gain"], row["attribute"]))
    best = scored[0]
    if best["gain_ratio"] <= 1e-12:
        return _leaf(records, target, "no_gain")

    attr = best["attribute"]
    remaining = [a for a in attributes if a != attr]
    children: dict[str, Any] = {}
    groups: dict[str, list[dict[str, str]]] = defaultdict(list)
    for row in records:
        groups[row[attr]].append(row)
    for value, subset in sorted(groups.items()):
        children[value] = build_tree(
            subset,
            remaining,
            target,
            max_depth=max_depth,
            depth=depth + 1,
        )

    return {
        "type": "split",
        "attribute": attr,
        "samples": len(records),
        "class_counts": class_counts(labels),
        "entropy": round(entropy(labels), 6),
        "info_gain": best["info_gain"],
        "split_info": best["split_info"],
        "gain_ratio": best["gain_ratio"],
        "candidates": scored,
        "children": children,
        "majority": majority_class(labels),
    }


def predict_row(tree: dict[str, Any], row: dict[str, str]) -> str | None:
    node = tree
    while node.get("type") == "split":
        value = row.get(node["attribute"])
        child = node["children"].get(value)
        if child is None:
            return node.get("majority")
        node = child
    return node.get("prediction")


def tree_stats(node: dict[str, Any], depth: int = 0) -> dict[str, int]:
    if node.get("type") == "leaf":
        return {"nodes": 1, "leaves": 1, "depth": depth}
    nodes = 1
    leaves = 0
    max_depth = depth
    for child in node.get("children", {}).values():
        stats = tree_stats(child, depth + 1)
        nodes += stats["nodes"]
        leaves += stats["leaves"]
        max_depth = max(max_depth, stats["depth"])
    return {"nodes": nodes, "leaves": leaves, "depth": max_depth}


def rules_from_tree(node: dict[str, Any], prefix: list[str] | None = None) -> list[str]:
    prefix = prefix or []
    if node.get("type") == "leaf":
        condition = " AND ".join(prefix) if prefix else "TRUE"
        return [f"IF {condition} THEN {node.get('prediction')}"]
    rules: list[str] = []
    attr = node["attribute"]
    for value, child in node.get("children", {}).items():
        rules.extend(rules_from_tree(child, prefix + [f"{attr}={value}"]))
    return rules


def run_decision_tree(
    records: list[dict[str, str]],
    columns: list[str],
    *,
    target: str,
    max_depth: int = 4,
) -> dict[str, Any]:
    if not 1 <= max_depth <= 16:
        raise ValueError("max_depth must be between 1 and 16.")
    features = validate_categorical_table(columns, records, target)
    tree = build_tree(records, features, target, max_depth=max_depth)
    predictions = [predict_row(tree, row) for row in records]
    correct = sum(1 for row, pred in zip(records, predictions) if pred == row[target])
    stats = tree_stats(tree)
    root_scores = []
    if tree.get("type") == "split":
        root_scores = tree.get("candidates", [])
    elif records:
        root_scores = sorted(
            [attribute_scores(records, attr, target) for attr in features],
            key=lambda row: (-row["gain_ratio"], row["attribute"]),
        )

    return {
        "pipeline": PIPELINE_STEPS,
        "params": {"target": target, "max_depth": max_depth},
        "columns": columns,
        "features": features,
        "row_count": len(records),
        "class_values": sorted({row[target] for row in records}),
        "sample_rows": records[:12],
        "root_scores": root_scores,
        "tree": tree,
        "rules": rules_from_tree(tree),
        "summary": {
            "row_count": len(records),
            "feature_count": len(features),
            "class_count": len({row[target] for row in records}),
            "tree_depth": stats["depth"],
            "node_count": stats["nodes"],
            "leaf_count": stats["leaves"],
            "train_accuracy": round(correct / len(records), 6) if records else 0.0,
            "root_attribute": tree.get("attribute") if tree.get("type") == "split" else None,
        },
    }


def run_decision_tree_on_input(
    *,
    dataset_id: str | None = "student_result",
    csv_text: str | None = None,
    target: str | None = None,
    max_depth: int = 4,
) -> dict[str, Any]:
    dataset_info: dict[str, Any]
    if csv_text and csv_text.strip():
        columns, records = parse_csv_text(csv_text)
        chosen_target = target or columns[-1]
        dataset_info = {
            "id": "custom",
            "name": "Custom CSV",
            "description": "User-supplied categorical table.",
            "target": chosen_target,
            "columns": columns,
            "row_count": len(records),
            "sample_rows": records[:12],
        }
    else:
        dataset_id = dataset_id or "student_result"
        preview = dataset_preview(dataset_id)
        meta, columns, records = load_builtin(dataset_id)
        chosen_target = target or meta["target"]
        dataset_info = preview

    result = run_decision_tree(
        records,
        columns,
        target=chosen_target,
        max_depth=max_depth,
    )
    return {"dataset": dataset_info, **result}
