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
from app.storage import ArticleStore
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


def _resolve_stored(article_id: int, store: ArticleStore):
    article = store.get_article(article_id)
    if article is None:
        raise KeyError(f"Stored article id {article_id} was not found. Crawl first.")
    return article_from_text(
        article.text,
        title=article.title,
        source=article.source if article.source in {"zoomit", "digiato"} else "manual",
    )


def compare_articles(request: CompareRequest, store: ArticleStore | None = None) -> dict:
    options = request.options or CompareOptions()
    store = store or ArticleStore()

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
    elif request.stored_a_id is not None and request.stored_b_id is not None:
        extracted_a = _resolve_stored(request.stored_a_id, store)
        extracted_b = _resolve_stored(request.stored_b_id, store)
        # Preserve original URLs in the response payload.
        stored_a = store.get_article(request.stored_a_id)
        stored_b = store.get_article(request.stored_b_id)
        if stored_a and stored_a.url:
            extracted_a.url = stored_a.url
            extracted_a.extraction_method = "stored"
        if stored_b and stored_b.url:
            extracted_b.url = stored_b.url
            extracted_b.extraction_method = "stored"
        demo_meta = None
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
    }
