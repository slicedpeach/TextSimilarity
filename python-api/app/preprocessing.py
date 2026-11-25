"""Persian text preprocessing with Hazm."""

from __future__ import annotations

import re
from dataclasses import dataclass, field

from hazm import Normalizer, Stemmer, stopwords_list, word_tokenize


URL_PATTERN = re.compile(
    r"https?://\S+|www\.\S+",
    flags=re.IGNORECASE,
)
# Keep Persian letters, Arabic-script letters, Latin alphanumerics, and digits.
TOKEN_CLEAN_PATTERN = re.compile(
    r"[^\u0600-\u06FFa-zA-Z0-9\u06F0-\u06F9\s\u200c]+"
)
MULTI_SPACE_PATTERN = re.compile(r"[\s\u200c]+")

# Common Persian stop words; merged with Hazm when available.
EXTRA_PERSIAN_STOPWORDS = {
    "و",
    "در",
    "به",
    "از",
    "که",
    "این",
    "را",
    "با",
    "برای",
    "است",
    "آن",
    "یک",
    "شد",
    "شده",
    "می",
    "های",
    "ها",
    "بر",
    "تا",
    "یا",
    "هم",
    "نیز",
    "اما",
    "اگر",
    "چون",
    "چه",
    "بود",
    "باشد",
    "کرد",
    "کرده",
    "شود",
    "شوده",
    "خود",
    "هر",
    "او",
    "ما",
    "شما",
    "آنها",
    "ایشان",
    "وی",
}


def _load_stopwords() -> set[str]:
    words = set(EXTRA_PERSIAN_STOPWORDS)
    try:
        words.update(stopwords_list())
    except Exception:
        pass
    return words


STOPWORDS = _load_stopwords()


@dataclass
class PreprocessResult:
    original_text: str
    tokens: list[str]
    original_word_count: int
    processed_word_count: int
    removed_stopword_count: int
    token_preview: list[str] = field(default_factory=list)

    def to_dict(self, preview_limit: int = 50) -> dict:
        preview = self.tokens[:preview_limit]
        return {
            "original_word_count": self.original_word_count,
            "processed_word_count": self.processed_word_count,
            "removed_stopword_count": self.removed_stopword_count,
            "tokens": self.tokens,
            "token_preview": preview,
        }


class PersianPreprocessor:
    """Normalize, tokenize, optionally remove stop words and stem Persian text."""

    def __init__(
        self,
        remove_stopwords: bool = True,
        stemming: bool = False,
    ) -> None:
        self.remove_stopwords = remove_stopwords
        self.stemming = stemming
        self.normalizer = Normalizer()
        self.stemmer = Stemmer() if stemming else None

    def normalize_characters(self, text: str) -> str:
        """Normalize Arabic/Persian character variants and whitespace."""
        if not text:
            return ""
        text = text.replace("ي", "ی").replace("ك", "ک")
        text = text.replace("ة", "ه").replace("أ", "ا").replace("إ", "ا").replace("آ", "آ")
        text = self.normalizer.normalize(text)
        # Keep technical numbers in ASCII form after Hazm digit conversion.
        persian_digits = "۰۱۲۳۴۵۶۷۸۹"
        ascii_digits = "0123456789"
        text = text.translate(str.maketrans(persian_digits, ascii_digits))
        # Unify half-space / ZWNJ handling after Hazm normalize
        text = text.replace("\u200c", "\u200c")
        text = MULTI_SPACE_PATTERN.sub(lambda m: "\u200c" if "\u200c" in m.group(0) and " " not in m.group(0) else " ", text)
        text = re.sub(r" +", " ", text).strip()
        return text

    def clean_text(self, text: str) -> str:
        """Remove URLs and punctuation while keeping technical Latin terms and numbers."""
        text = URL_PATTERN.sub(" ", text)
        text = TOKEN_CLEAN_PATTERN.sub(" ", text)
        text = re.sub(r" +", " ", text).strip()
        return text

    def tokenize(self, text: str) -> list[str]:
        if not text.strip():
            return []
        return [t for t in word_tokenize(text) if t.strip()]

    def process(self, text: str) -> PreprocessResult:
        original = text or ""
        # Strip URLs before normalization so Hazm does not break URL patterns.
        without_urls = URL_PATTERN.sub(" ", original)
        normalized = self.normalize_characters(without_urls)
        cleaned = self.clean_text(normalized)
        tokens = self.tokenize(cleaned)

        # Rough original word count before heavy filtering
        original_tokens = self.tokenize(self.normalize_characters(original))
        original_word_count = len(original_tokens)

        removed_stopword_count = 0
        processed: list[str] = []

        for token in tokens:
            token = token.strip()
            if not token:
                continue
            # Drop isolated punctuation-like leftovers
            if re.fullmatch(r"[\W_]+", token, flags=re.UNICODE):
                continue

            if self.remove_stopwords and token in STOPWORDS:
                removed_stopword_count += 1
                continue

            if self.stemmer is not None:
                token = self.stemmer.stem(token)

            if token:
                processed.append(token)

        return PreprocessResult(
            original_text=original,
            tokens=processed,
            original_word_count=original_word_count,
            processed_word_count=len(processed),
            removed_stopword_count=removed_stopword_count,
            token_preview=processed[:50],
        )
