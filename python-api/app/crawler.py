"""Discover recent Zoomit/Digiato articles via RSS / news sitemap / homepage JSON-LD."""

from __future__ import annotations

import re
import time
import xml.etree.ElementTree as ET
from dataclasses import dataclass
from html import unescape
from typing import Callable
from urllib.parse import urljoin, urlparse

from bs4 import BeautifulSoup

from app.extraction import (
    ALLOWED_HOSTS,
    ExtractionError,
    extract_article_from_url,
    fetch_html,
    validate_url,
)
from app.storage import ArticleStore


ZOOMIT_FEEDS = ("https://www.zoomit.ir/feed",)
ZOOMIT_NEWS_SITEMAP = "https://www.zoomit.ir/sitemap/google-news.xml"
DIGIATO_FEEDS = (
    "https://digiato.com/feed",
    "https://digiato.com/feed?paged=2",
    "https://digiato.com/feed?paged=3",
)
DIGIATO_HOME = "https://digiato.com/"

SKIP_PATH_FRAGMENTS = (
    "/tag/",
    "/category/",
    "/author/",
    "/search/",
    "/product/",
    "/page/",
    "/feed",
    "/login",
    "/account",
)


@dataclass
class DiscoveredLink:
    url: str
    title: str | None = None
    published_at: str | None = None
    source: str = "manual"


def _clean_text(value: str | None) -> str | None:
    if not value:
        return None
    text = unescape(re.sub(r"<[^>]+>", " ", value))
    text = re.sub(r"\s+", " ", text).strip()
    return text or None


def _normalize_article_url(url: str) -> str | None:
    try:
        url = validate_url(url)
    except ExtractionError:
        return None

    parsed = urlparse(url)
    host = (parsed.hostname or "").lower()
    if host not in ALLOWED_HOSTS:
        return None

    path = parsed.path or "/"
    lowered = path.lower()
    if any(frag in lowered for frag in SKIP_PATH_FRAGMENTS):
        return None

    # Require an article-like path (more than just "/").
    parts = [p for p in path.split("/") if p]
    if len(parts) < 2:
        return None

    # Drop query/fragment; keep canonical path.
    return f"{parsed.scheme}://{host}{path.rstrip('/')}/"


def _local_name(tag: str) -> str:
    if "}" in tag:
        return tag.rsplit("}", 1)[-1]
    return tag


def _parse_rss_items(xml_text: str, source: str) -> list[DiscoveredLink]:
    root = ET.fromstring(xml_text)
    items: list[DiscoveredLink] = []
    for node in root.iter():
        if _local_name(node.tag).lower() != "item":
            continue
        title = None
        link = None
        pub = None
        for child in list(node):
            name = _local_name(child.tag).lower()
            if name == "title":
                title = _clean_text(child.text)
            elif name == "link":
                link = (child.text or "").strip() or None
            elif name in {"pubdate", "published", "updated", "date"}:
                pub = _clean_text(child.text)
        if not link:
            continue
        normalized = _normalize_article_url(link)
        if not normalized:
            continue
        items.append(
            DiscoveredLink(
                url=normalized,
                title=title,
                published_at=pub,
                source=source,
            )
        )
    return items


def _parse_news_sitemap(xml_text: str, source: str) -> list[DiscoveredLink]:
    root = ET.fromstring(xml_text)
    items: list[DiscoveredLink] = []
    for url_node in root.iter():
        if _local_name(url_node.tag).lower() != "url":
            continue
        loc = None
        title = None
        pub = None
        for child in list(url_node):
            name = _local_name(child.tag).lower()
            if name == "loc":
                loc = (child.text or "").strip()
            elif name == "news":
                for news_child in list(child):
                    nname = _local_name(news_child.tag).lower()
                    if nname == "title":
                        title = _clean_text(news_child.text)
                    elif nname == "publication_date":
                        pub = _clean_text(news_child.text)
        if not loc:
            continue
        normalized = _normalize_article_url(loc)
        if not normalized:
            continue
        items.append(
            DiscoveredLink(
                url=normalized,
                title=title,
                published_at=pub,
                source=source,
            )
        )
    return items


def _parse_digiato_homepage(html: str) -> list[DiscoveredLink]:
    items: list[DiscoveredLink] = []
    # Prefer ItemList JSON-LD when present.
    for match in re.finditer(
        r'<script[^>]*type=["\']application/ld\+json["\'][^>]*>(.*?)</script>',
        html,
        flags=re.IGNORECASE | re.DOTALL,
    ):
        blob = match.group(1)
        for url in re.findall(r'https://digiato\.com/[a-z0-9\-/]+', blob):
            normalized = _normalize_article_url(url)
            if normalized:
                items.append(DiscoveredLink(url=normalized, source="digiato"))

    soup = BeautifulSoup(html, "html.parser")
    for anchor in soup.find_all("a", href=True):
        href = urljoin(DIGIATO_HOME, anchor["href"])
        normalized = _normalize_article_url(href)
        if not normalized:
            continue
        title = _clean_text(anchor.get_text(" ", strip=True))
        items.append(DiscoveredLink(url=normalized, title=title, source="digiato"))
    return items


def _dedupe(links: list[DiscoveredLink], limit: int) -> list[DiscoveredLink]:
    seen: set[str] = set()
    out: list[DiscoveredLink] = []
    for link in links:
        if link.url in seen:
            continue
        seen.add(link.url)
        out.append(link)
        if len(out) >= limit:
            break
    return out


def discover_zoomit(limit: int) -> list[DiscoveredLink]:
    links: list[DiscoveredLink] = []
    try:
        links.extend(_parse_news_sitemap(fetch_html(ZOOMIT_NEWS_SITEMAP), "zoomit"))
    except ExtractionError:
        pass
    for feed in ZOOMIT_FEEDS:
        try:
            links.extend(_parse_rss_items(fetch_html(feed), "zoomit"))
        except ExtractionError:
            continue
    return _dedupe(links, limit)


def discover_digiato(limit: int) -> list[DiscoveredLink]:
    links: list[DiscoveredLink] = []
    for feed in DIGIATO_FEEDS:
        try:
            links.extend(_parse_rss_items(fetch_html(feed), "digiato"))
        except ExtractionError:
            continue
    try:
        links.extend(_parse_digiato_homepage(fetch_html(DIGIATO_HOME)))
    except ExtractionError:
        pass
    return _dedupe(links, limit)


def crawl_listings(
    store: ArticleStore,
    *,
    limit_per_source: int = 8,
    delay_seconds: float = 0.75,
    skip_existing: bool = True,
    progress: Callable[[str], None] | None = None,
) -> dict:
    """
    Discover recent article URLs from both sites, extract bodies, and store them.
    """
    limit_per_source = max(1, min(int(limit_per_source), 20))
    delay_seconds = max(0.0, min(float(delay_seconds), 5.0))

    run_id = store.start_crawl_run(limit_per_source)
    notes: list[str] = []
    fetched_ok = 0
    fetched_failed = 0
    skipped_existing = 0
    stored: list[dict] = []

    def log(message: str) -> None:
        notes.append(message)
        if progress:
            progress(message)

    zoomit_links = discover_zoomit(limit_per_source)
    digiato_links = discover_digiato(limit_per_source)
    log(f"Discovered {len(zoomit_links)} Zoomit and {len(digiato_links)} Digiato URLs.")

    queue: list[DiscoveredLink] = []
    # Interleave sources so a slow/blocked site does not starve the other.
    for i in range(max(len(zoomit_links), len(digiato_links))):
        if i < len(zoomit_links):
            queue.append(zoomit_links[i])
        if i < len(digiato_links):
            queue.append(digiato_links[i])

    for index, link in enumerate(queue):
        if skip_existing and store.has_url(link.url):
            skipped_existing += 1
            continue

        try:
            article = extract_article_from_url(link.url)
            stored_article, created = store.upsert_article(
                source=link.source,
                url=article.url or link.url,
                title=article.title or link.title or f"{link.source} article",
                text=article.text,
                extraction_method=article.extraction_method,
                published_at=link.published_at,
            )
            fetched_ok += 1
            stored.append(
                {
                    **stored_article.to_summary(),
                    "created": created,
                }
            )
            log(
                f"[{index + 1}/{len(queue)}] stored {link.source}: "
                f"{stored_article.title[:60]}"
            )
        except ExtractionError as exc:
            fetched_failed += 1
            log(f"[{index + 1}/{len(queue)}] failed {link.url}: {exc}")

        if delay_seconds and index < len(queue) - 1:
            time.sleep(delay_seconds)

    stats = {
        "run_id": run_id,
        "discovered_zoomit": len(zoomit_links),
        "discovered_digiato": len(digiato_links),
        "fetched_ok": fetched_ok,
        "fetched_failed": fetched_failed,
        "skipped_existing": skipped_existing,
        "notes": notes[-40:],
        "articles": stored,
        "counts": store.counts(),
    }
    store.finish_crawl_run(run_id, stats)
    return stats
