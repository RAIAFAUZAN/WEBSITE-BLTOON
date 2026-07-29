import argparse
import csv
import json
import os
import re
import time
from datetime import datetime
from typing import List, Dict
from urllib.parse import quote_plus
from urllib.request import Request, urlopen

# Coba gunakan library resmi komunitas; jika gagal, siapkan fallback berbasis HTML
try:
    from google_play_scraper import search, app  # type: ignore
    HAS_GPS = True
except Exception:  # ImportError atau error varian
    search = None  # type: ignore
    app = None  # type: ignore
    HAS_GPS = False


def _fetch_fallback_list(query: str, lang: str, country: str, num: int) -> List[Dict]:
    url = f"https://play.google.com/store/search?q={quote_plus(query)}&c=apps&hl={lang}&gl={country}"
    req = Request(url, headers={"User-Agent": "Mozilla/5.0"})
    html = urlopen(req, timeout=30).read().decode("utf-8", errors="ignore")
    ids = list(dict.fromkeys(re.findall(r"/store/apps/details\\?id=([\\w\\._-]+)", html)))
    rows = []
    for app_id in ids[:num]:
        rows.append({
            "appId": app_id,
            "title": None,
            "developer": None,
            "genre": None,
            "score": None,
            "ratings": None,
            "installs": None,
            "free": None,
            "price": None,
            "currency": None,
            "description": None,
            "summary": None,
            "url": f"https://play.google.com/store/apps/details?id={app_id}&hl={lang}&gl={country}",
            "icon": None,
        })
    return rows


def fetch_apps(query: str, lang: str, country: str, num: int) -> List[Dict]:
    if HAS_GPS:
        try:
            results = search(query)  # versi berbeda punya tanda tangan berbeda
        except TypeError:
            results = search(query)  # panggil sederhana
        results = results[:num]
    else:
        results = _fetch_fallback_list(query, lang, country, num)
    data = []
    for r in results:
        app_id = r.get("appId") or r.get("app_id") or r.get("id")
        if HAS_GPS and app_id:
            try:
                try:
                    detail = app(app_id, lang=lang, country=country)
                except TypeError:
                    detail = app(app_id)
            except Exception:
                detail = r
        else:
            detail = r
        item = {
            "appId": (detail.get("appId") or detail.get("app_id") or app_id),
            "title": (detail.get("title") or r.get("title")),
            "developer": detail.get("developer") or detail.get("developerId") or r.get("developer"),
            "genre": detail.get("genre") or r.get("genre"),
            "score": detail.get("score") or r.get("score"),
            "ratings": detail.get("ratings") or r.get("ratings"),
            "installs": detail.get("installs") or detail.get("minInstalls") or r.get("installs"),
            "free": detail.get("free") if detail.get("free") is not None else r.get("free"),
            "price": detail.get("price") or r.get("price"),
            "currency": detail.get("currency") or r.get("currency"),
            "description": detail.get("description") or r.get("description"),
            "summary": detail.get("summary") or r.get("summary"),
            "url": detail.get("url") or r.get("url"),
            "icon": detail.get("icon") or r.get("icon"),
        }
        data.append(item)
        time.sleep(0.8)
    return data


def write_outputs(rows: List[Dict], out_dir: str, basename: str):
    os.makedirs(out_dir, exist_ok=True)
    ts = datetime.now().strftime("%Y%m%d_%H%M%S")
    base = os.path.join(out_dir, f"{basename}_{ts}")
    csv_path = base + ".csv"
    json_path = base + ".json"
    if rows:
        fieldnames = list(rows[0].keys())
    else:
        fieldnames = [
            "appId",
            "title",
            "developer",
            "genre",
            "score",
            "ratings",
            "installs",
            "free",
            "price",
            "currency",
            "description",
            "summary",
            "url",
            "icon",
        ]
    with open(csv_path, "w", newline="", encoding="utf-8") as f:
        writer = csv.DictWriter(f, fieldnames=fieldnames)
        writer.writeheader()
        for row in rows:
            writer.writerow(row)
    with open(json_path, "w", encoding="utf-8") as f:
        json.dump(rows, f, ensure_ascii=False, indent=2)
    return csv_path, json_path


def main():
    parser = argparse.ArgumentParser(prog="scrape_play_store")
    parser.add_argument("-q", "--query", default="novel", help="kata kunci pencarian")
    parser.add_argument("-n", "--num", type=int, default=30, help="jumlah aplikasi")
    parser.add_argument("--lang", default="id", help="kode bahasa")
    parser.add_argument("--country", default="id", help="kode negara")
    parser.add_argument("-o", "--out", default="data", help="folder output")
    args = parser.parse_args()

    rows = fetch_apps(args.query, args.lang, args.country, args.num)
    csv_path, json_path = write_outputs(rows, args.out, f"playstore_{args.query}_{args.country}")
    print(csv_path)
    print(json_path)


if __name__ == "__main__":
    main()
