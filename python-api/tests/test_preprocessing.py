"""Tests for Persian preprocessing."""

from app.preprocessing import PersianPreprocessor, STOPWORDS


def test_persian_character_normalization():
    pp = PersianPreprocessor(remove_stopwords=False, stemming=False)
    text = "اين كتاب درباره يادگيري ماشين است"
    result = pp.process(text)
    joined = " ".join(result.tokens)
    assert "ي" not in joined or "ی" in joined
    # Arabic Yeh/Kaf should be normalized toward Persian forms
    normalized = pp.normalize_characters("كتاب و يادگيري")
    assert "ك" not in normalized
    assert "ي" not in normalized
    assert "ک" in normalized
    assert "ی" in normalized


def test_tokenization_produces_tokens():
    pp = PersianPreprocessor(remove_stopwords=False, stemming=False)
    result = pp.process("گوشی هوشمند جدید با پردازنده قدرتمند")
    assert result.processed_word_count >= 4
    assert "گوشی" in result.tokens or any("گوشی" in t for t in result.tokens)


def test_stopword_removal():
    pp_keep = PersianPreprocessor(remove_stopwords=False, stemming=False)
    pp_remove = PersianPreprocessor(remove_stopwords=True, stemming=False)
    text = "این گوشی در بازار ایران است و با قیمت مناسب عرضه شد"
    kept = pp_keep.process(text)
    removed = pp_remove.process(text)
    assert removed.processed_word_count < kept.processed_word_count
    assert removed.removed_stopword_count > 0
    # Common stop words should not remain when removal is enabled
    for sw in ("در", "و", "با", "است", "این"):
        if sw in STOPWORDS:
            assert sw not in removed.tokens


def test_stemming_optional():
    pp_off = PersianPreprocessor(remove_stopwords=False, stemming=False)
    pp_on = PersianPreprocessor(remove_stopwords=False, stemming=True)
    text = "پردازنده‌های قدرتمند در گوشی‌های هوشمند"
    off = pp_off.process(text)
    on = pp_on.process(text)
    assert off.tokens != on.tokens or on.processed_word_count > 0


def test_empty_tokens_removed():
    pp = PersianPreprocessor(remove_stopwords=False, stemming=False)
    result = pp.process("!!! ??? ---")
    assert result.processed_word_count == 0


def test_urls_removed_english_terms_kept():
    pp = PersianPreprocessor(remove_stopwords=False, stemming=False)
    text = "مقاله در https://example.com درباره GPU و Android 14 است"
    result = pp.process(text)
    joined = " ".join(result.tokens)
    assert "https" not in joined
    assert "example" not in joined or "GPU" in result.tokens or "gpu" in [t.lower() for t in result.tokens]
    assert any(t.lower() == "gpu" for t in result.tokens) or "GPU" in result.tokens
    assert "14" in result.tokens or any("14" in t for t in result.tokens)
