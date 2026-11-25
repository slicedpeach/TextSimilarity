"""Orchestrate extraction, preprocessing, BoW, and similarity."""

from __future__ import annotations

from app.demo_articles import get_demo
from app.extraction import (
    ExtractionError,
    article_from_text,
    extract_article_from_url,
)
from app.models import ArticleInput, CompareOptions, CompareRequest
from app.preprocessing import PersianPreprocessor
from app.similarity import compute_similarity
from app.vectorization import build_bow_vectors


PIPELINE_STEPS = [
    "Extract main article body",
    "Normalize Persian characters (ي→ی, ك→ک)",
    "Normalize spaces and half-spaces",
    "Remove URLs and unwanted symbols (keep English technical terms and numbers)",
    "Tokenize with Hazm",
    "Remove stop words (if enabled)",
    "Stem tokens (if enabled)",
    "Drop empty tokens",
    "Build shared vocabulary with CountVectorizer (raw counts)",
    "Compute cosine similarity/distance and Euclidean distance",
]


def _resolve_article(article: ArticleInput, default_source: str):
    # Prefer explicit text when both are present (manual override / fallback).
    if article.text and article.text.strip():
        source = article.source or default_source
        return article_from_text(article.text, title=article.title, source=source)

    if article.url and article.url.strip():
        try:
            return extract_article_from_url(article.url)
        except ExtractionError as exc:
            raise ExtractionError(
                f"{exc} You can paste the article text instead."
            ) from exc

    raise ExtractionError("Invalid article input.")


def compare_articles(request: CompareRequest) -> dict:
    options = request.options or CompareOptions()

    if request.demo_id:
        demo = get_demo(request.demo_id)
        extracted_a = article_from_text(
            demo["article_a"]["text"],
            title=demo["article_a"]["title"],
            source=demo["article_a"]["source"],
        )
        extracted_b = article_from_text(
            demo["article_b"]["text"],
            title=demo["article_b"]["title"],
            source=demo["article_b"]["source"],
        )
        demo_meta = {
            "id": demo["id"],
            "label": demo["label"],
            "description": demo["description"],
        }
    else:
        assert request.article_a is not None and request.article_b is not None
        extracted_a = _resolve_article(request.article_a, "zoomit")
        extracted_b = _resolve_article(request.article_b, "digiato")
        demo_meta = None

    preprocessor = PersianPreprocessor(
        remove_stopwords=options.remove_stopwords,
        stemming=options.stemming,
    )
    prep_a = preprocessor.process(extracted_a.text)
    prep_b = preprocessor.process(extracted_b.text)

    if prep_a.processed_word_count == 0 or prep_b.processed_word_count == 0:
        raise ValueError(
            "At least one article became empty after preprocessing; "
            "disable stop-word removal or provide longer text."
        )

    bow = build_bow_vectors(prep_a.tokens, prep_b.tokens)
    metrics = compute_similarity(bow.vector_a, bow.vector_b)

    # Attach vocabulary terms to dimension diffs for the calculation panel.
    calc = metrics.calculation
    vocab = bow.vocabulary
    for row in calc.get("top_dimension_diffs", []):
        idx = row["index"]
        row["term"] = vocab[idx] if 0 <= idx < len(vocab) else f"dim_{idx}"

    # Full aligned vectors for optional display.
    vector_table = [
        {
            "term": term,
            "index": i,
            "a": bow.vector_a[i],
            "b": bow.vector_b[i],
            "diff": bow.vector_a[i] - bow.vector_b[i],
            "squared_diff": (bow.vector_a[i] - bow.vector_b[i]) ** 2,
        }
        for i, term in enumerate(vocab)
    ]

    educational_note = (
        "Cosine similarity measures the angle between frequency vectors and is less "
        "sensitive to document length. Raw Euclidean distance measures absolute count "
        "differences and can grow with length even when relative word distributions match. "
        "Use the comparable similarity/distance pair to read both metrics on a shared scale; "
        "raw Euclidean stays the absolute geometric distance."
    )

    return {
        "articles": {
            "a": extracted_a.to_dict(),
            "b": extracted_b.to_dict(),
            "demo": demo_meta,
        },
        "preprocessing": {
            "a": prep_a.to_dict(),
            "b": prep_b.to_dict(),
        },
        "bag_of_words": {
            **bow.to_dict(),
            "vector_table": vector_table,
        },
        "metrics": metrics.to_dict(),
        "pipeline": PIPELINE_STEPS,
        "options": {
            "remove_stopwords": options.remove_stopwords,
            "stemming": options.stemming,
        },
        "educational_note": educational_note,
    }
