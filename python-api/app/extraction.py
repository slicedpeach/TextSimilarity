"""Safe article extraction from allowed Persian tech news domains."""

from __future__ import annotations

from dataclasses import dataclass
from urllib.parse import urlparse

import httpx
import trafilatura
from bs4 import BeautifulSoup


ALLOWED_HOSTS = {
    "zoomit.ir",
    "www.zoomit.ir",
    "digiato.com",
    "www.digiato.com",
}

USER_AGENT = (
    "PersianNewsSimilarityBot/1.0 "
    "(academic data-mining coursework; respectful fetch)"
)


class ExtractionError(Exception):
    """Raised when article extraction fails or URL is rejected."""


@dataclass
class ExtractedArticle:
    title: str
    text: str
    source: str
    url: str | None = None
    extraction_method: str = "manual"

    def to_dict(self) -> dict:
        return {
            "title": self.title,
            "source": self.source,
            "url": self.url,
            "extraction_method": self.extraction_method,
            "char_count": len(self.text),
        }


def validate_url(url: str) -> str:
    """Validate that URL is http(s) and belongs to an allowed host."""
    if not url or not isinstance(url, str):
        raise ExtractionError("URL is not valid.")

    url = url.strip()
    parsed = urlparse(url)

    if parsed.scheme not in {"http", "https"}:
        raise ExtractionError("Only http and https URLs are allowed.")

    host = (parsed.hostname or "").lower()
    if host not in ALLOWED_HOSTS:
        raise ExtractionError(
            "Only direct article URLs from zoomit.ir and digiato.com are allowed."
        )

    if parsed.username or parsed.password:
        raise ExtractionError("URLs with embedded credentials are not allowed.")

    return url


def detect_source(url: str | None, fallback: str = "manual") -> str:
    if not url:
        return fallback
    host = (urlparse(url).hostname or "").lower()
    if "zoomit" in host:
        return "zoomit"
    if "digiato" in host:
        return "digiato"
    return fallback


def fetch_html(url: str, timeout: float = 20.0) -> str:
    """Fetch HTML without bypassing anti-bot protections."""
    url = validate_url(url)
    headers = {
        "User-Agent": USER_AGENT,
        "Accept": "text/html,application/xhtml+xml",
        "Accept-Language": "fa,en;q=0.8",
    }
    try:
        with httpx.Client(follow_redirects=True, timeout=timeout, headers=headers) as client:
            response = client.get(url)
            if response.status_code in {401, 403, 429}:
                raise ExtractionError(
                    "Article access is restricted (anti-bot protection or rate limit). "
                    "Please paste the article text manually."
                )
            response.raise_for_status()
            return response.text
    except ExtractionError:
        raise
    except httpx.TimeoutException as exc:
        raise ExtractionError(
            "Fetching the article timed out. Please paste the text manually."
        ) from exc
    except httpx.HTTPError as exc:
        raise ExtractionError(
            f"Failed to fetch article: {exc}. You can paste the text manually."
        ) from exc


def extract_with_trafilatura(html: str, url: str) -> tuple[str, str]:
    downloaded = trafilatura.extract(
        html,
        include_comments=False,
        include_tables=False,
        url=url,
        favor_precision=True,
    )
    metadata = trafilatura.extract_metadata(html, default_url=url)
    title = (metadata.title if metadata and metadata.title else "") or ""
    text = (downloaded or "").strip()
    return title, text


def extract_with_beautifulsoup(html: str, source: str) -> tuple[str, str]:
    soup = BeautifulSoup(html, "html.parser")

    for tag in soup(["script", "style", "noscript", "iframe", "nav", "footer", "aside", "form"]):
        tag.decompose()

    title = ""
    if soup.title and soup.title.string:
        title = soup.title.string.strip()
    h1 = soup.find("h1")
    if h1 and h1.get_text(strip=True):
        title = h1.get_text(strip=True)

    article = soup.find("article")
    candidates = []
    if article:
        candidates.append(article)

    selectors = [
        {"name": "div", "attrs": {"class": lambda c: c and any(k in " ".join(c).lower() for k in ("content", "article", "post", "body", "entry"))}},
        {"name": "main"},
    ]
    for selector in selectors:
        found = soup.find_all(selector["name"], attrs=selector.get("attrs"))
        candidates.extend(found)

    best_text = ""
    for node in candidates:
        text = node.get_text(separator=" ", strip=True)
        if len(text) > len(best_text):
            best_text = text

    if not best_text:
        best_text = soup.get_text(separator=" ", strip=True)

    best_text = " ".join(best_text.split())
    return title, best_text


def extract_article_from_url(url: str) -> ExtractedArticle:
    """Extract main article body from an allowed Zoomit/Digiato URL."""
    url = validate_url(url)
    source = detect_source(url)
    html = fetch_html(url)

    title, text = extract_with_trafilatura(html, url)
    method = "trafilatura"

    if len(text) < 200:
        bs_title, bs_text = extract_with_beautifulsoup(html, source)
        if len(bs_text) > len(text):
            text = bs_text
            title = title or bs_title
            method = "beautifulsoup"

    if len(text.strip()) < 80:
        raise ExtractionError(
            "Could not extract the main article body. Please paste the text manually."
        )

    if not title:
        title = f"{source} article"

    return ExtractedArticle(
        title=title,
        text=text,
        source=source,
        url=url,
        extraction_method=method,
    )


def article_from_text(text: str, title: str | None = None, source: str = "manual") -> ExtractedArticle:
    cleaned = (text or "").strip()
    if len(cleaned) < 20:
        raise ExtractionError("Pasted text is too short.")
    return ExtractedArticle(
        title=(title or "Manual text").strip(),
        text=cleaned,
        source=source,
        url=None,
        extraction_method="manual",
    )
