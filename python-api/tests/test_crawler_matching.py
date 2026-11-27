"""Unit tests for discovery parsing, storage, and cross-site matching."""

from __future__ import annotations

from pathlib import Path

from fastapi.testclient import TestClient

from app.crawler import _parse_digiato_homepage, _parse_news_sitemap, _parse_rss_items
from app.main import app
from app.matching import find_cross_site_matches
from app.models import CompareOptions
from app.storage import ArticleStore

client = TestClient(app)


ZOOMIT_RSS = """<?xml version="1.0" encoding="utf-8"?>
<rss version="2.0"><channel>
<item>
  <title>گوشی جدید با دوربین پیشرفته</title>
  <link>https://www.zoomit.ir/mobile/123-new-phone/</link>
  <pubDate>Wed, 25 Nov 2026 10:00:00 +0000</pubDate>
</item>
<item>
  <title>صفحه دسته</title>
  <link>https://www.zoomit.ir/category/mobile/</link>
</item>
</channel></rss>
"""

DIGIATO_RSS = """<?xml version="1.0" encoding="UTF-8"?>
<rss version="2.0"><channel>
<item>
  <title>رونمایی گوشی جدید دیجیاتو</title>
  <link>https://digiato.com/mobile/new-phone-launch</link>
  <pubDate>Wed, 25 Nov 2026 11:00:00 +0000</pubDate>
</item>
</channel></rss>
"""

NEWS_SITEMAP = """<?xml version="1.0" encoding="utf-8"?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"
        xmlns:news="http://www.google.com/schemas/sitemap-news/0.9">
  <url>
    <loc>https://www.zoomit.ir/tech/999-ai-news/</loc>
    <news:news>
      <news:title>خبر هوش مصنوعی</news:title>
      <news:publication_date>2026-11-25T12:00:00+03:30</news:publication_date>
    </news:news>
  </url>
</urlset>
"""

DIGIATO_HOME_HTML = """
<html><body>
<script type="application/ld+json">
{"@type":"ItemList","itemListElement":[{"url":"https://digiato.com/ai/sample-story"}]}
</script>
<a href="/mobile/another-story">عنوان دیگر</a>
<a href="/tag/phone">برچسب</a>
</body></html>
"""


def test_parse_rss_and_sitemap_filters_non_articles():
    zoomit = _parse_rss_items(ZOOMIT_RSS, "zoomit")
    assert len(zoomit) == 1
    assert zoomit[0].url.endswith("/mobile/123-new-phone/")
    assert "دوربین" in (zoomit[0].title or "")

    digiato = _parse_rss_items(DIGIATO_RSS, "digiato")
    assert len(digiato) == 1
    assert "digiato.com/mobile/new-phone-launch" in digiato[0].url

    news = _parse_news_sitemap(NEWS_SITEMAP, "zoomit")
    assert len(news) == 1
    assert news[0].title == "خبر هوش مصنوعی"


def test_parse_digiato_homepage_json_ld_and_anchors():
    links = _parse_digiato_homepage(DIGIATO_HOME_HTML)
    urls = {link.url for link in links}
    assert any("sample-story" in url for url in urls)
    assert any("another-story" in url for url in urls)
    assert not any("/tag/" in url for url in urls)


def test_store_and_match(tmp_path: Path):
    store = ArticleStore(tmp_path / "test.db")
    store.upsert_article(
        source="zoomit",
        url="https://www.zoomit.ir/mobile/a/",
        title="گوشی هوشمند جدید",
        text=(
            "شرکت سازنده گوشی هوشمند جدیدی با دوربین پیشرفته و پردازنده قدرتمند معرفی کرد. "
            "باتری دستگاه و شارژ سریع نیز بهبود یافته است."
        ),
        extraction_method="manual",
    )
    store.upsert_article(
        source="digiato",
        url="https://digiato.com/mobile/b",
        title="رونمایی گوشی جدید",
        text=(
            "گوشی جدید با دوربین پیشرفته و پردازنده قدرتمند رونمایی شد. "
            "شارژ سریع و باتری از ویژگی‌های مهم این گوشی هوشمند است."
        ),
        extraction_method="manual",
    )
    store.upsert_article(
        source="digiato",
        url="https://digiato.com/cloud/c",
        title="بازی ابری",
        text=(
            "بازار بازی‌های ابری رشد کرده و سرویس استریم گیمینگ بدون سخت‌افزار گران ممکن شده است. "
            "تأخیر شبکه هنوز محدودیت اصلی تجربه بازی ابری است."
        ),
        extraction_method="manual",
    )

    result = find_cross_site_matches(
        store,
        top_k=1,
        min_cosine=0.0,
        options=CompareOptions(remove_stopwords=True, stemming=False),
    )
    assert result["pairs_evaluated"] == 2
    assert len(result["matches"]) == 1
    best = result["matches"][0]
    assert best["cosine_similarity"] > 0.2
    # Best match should be the phone article, not cloud gaming.
    assert "گوشی" in best["digiato_title"] or "رونمایی" in best["digiato_title"]
    assert "ابری" not in best["digiato_title"]

    stored = store.list_matches()
    assert len(stored) == 1


def test_articles_and_async_match_job(tmp_path: Path, monkeypatch):
    import time

    from app.jobs import JobRunner

    db_path = tmp_path / "api.db"
    store = ArticleStore(db_path)
    store.upsert_article(
        source="zoomit",
        url="https://www.zoomit.ir/tech/1/",
        title="A",
        text="متن کافی برای ذخیره مقاله آزمایشی زومیت درباره فناوری و گوشی",
        extraction_method="manual",
    )
    store.upsert_article(
        source="digiato",
        url="https://digiato.com/tech/2",
        title="B",
        text="متن کافی برای ذخیره مقاله آزمایشی دیجیاتو درباره فناوری و گوشی",
        extraction_method="manual",
    )

    runner = JobRunner(store)
    monkeypatch.setattr("app.main.get_store", lambda: store)
    monkeypatch.setattr("app.main.get_runner", lambda: runner)

    response = client.get("/articles")
    assert response.status_code == 200
    data = response.json()
    assert data["counts"]["total"] == 2

    match_response = client.post(
        "/match",
        json={"top_k": 1, "options": {"remove_stopwords": True, "stemming": False}},
    )
    assert match_response.status_code == 200
    started = match_response.json()
    assert "job_id" in started
    assert started["status"] == "queued"

    job = None
    for _ in range(50):
        job = client.get(f"/jobs/{started['job_id']}").json()
        if job.get("done"):
            break
        time.sleep(0.05)
    assert job is not None
    assert job["status"] == "completed"
    assert job["result"]["stored_match_count"] == 1

    compare_response = client.post(
        "/compare",
        json={
            "stored_a_id": 1,
            "stored_b_id": 2,
            "options": {"remove_stopwords": True, "stemming": False},
        },
    )
    assert compare_response.status_code == 200
    assert "metrics" in compare_response.json()
