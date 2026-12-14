#!/usr/bin/env python3
"""
Velvet Drop - supplier feed importer.

Downloads (or reads) your supplier's XML product feed and writes products.json,
which index.html loads automatically when both files sit in the same folder
on your web host.

Sex Toy Distributing example (use YOUR login/password from your account's Data Feed page):
  python3 import_feed.py \
     --feed  "http://www.sextoydistributing.com/feeds/LOGIN/PASSWORD/xrproducts4.xml" \
     --images "https://www.sextoydistributing.com/feeds/LOGIN/PASSWORD/XML_ALL_IMAGES.xml" \
     --markup 90

Local files work too:  python3 import_feed.py --feed xrproducts4.xml
Run it on a schedule (e.g. a daily cron job) to keep prices and stock current.
"""
import argparse, json, math, re, sys, urllib.request
import xml.etree.ElementTree as ET
from collections import Counter

KEYS = {
    "name": ["name", "title", "productname", "product_name", "itemname", "item_name", "description_short"],
    "sku": ["sku", "model", "itemnumber", "item_number", "itemno", "productid", "product_id", "code", "id", "partnumber", "upc"],
    "retail": ["retail", "retailprice", "retail_price", "msrp", "listprice", "list_price", "map", "mapprice", "srp"],
    "cost": ["wholesale", "wholesaleprice", "wholesale_price", "cost", "yourprice", "your_price", "dealerprice", "dealer_price", "price"],
    "sale": ["saleprice", "sale_price", "specialprice", "special_price"],
    "cat": ["category", "categories", "categoryname", "category_name", "cat", "type", "producttype", "department"],
    "brand": ["brand", "manufacturer", "vendor", "mfg", "maker"],
    "desc": ["description", "longdescription", "long_description", "details", "desc", "body"],
    "stock": ["stock", "qty", "quantity", "qtyavailable", "qty_available", "inventory", "instock", "available", "onhand"],
}


def load(src):
    if re.match(r"https?://", src):
        req = urllib.request.Request(src, headers={"User-Agent": "VelvetDrop-Importer/1.0"})
        with urllib.request.urlopen(req, timeout=120) as r:
            return r.read()
    return open(src, "rb").read()


def local(tag):
    return tag.rsplit("}", 1)[-1].lower()


def num(v):
    try:
        return float(re.sub(r"[^0-9.]", "", str(v or "")) or 0)
    except ValueError:
        return 0.0


def parse(raw, products, markup):
    root = ET.fromstring(raw)
    counts = Counter(local(e.tag) for e in root.iter() if len(e) >= 2)
    if not counts:
        print("  no product records found", file=sys.stderr)
        return
    tag = counts.most_common(1)[0][0]
    recs = [e for e in root.iter() if local(e.tag) == tag]
    print(f"  {len(recs)} <{tag}> records; fields: {sorted({local(c.tag) for c in recs[0]})}")
    for r in recs:
        f, imgs = {k.lower(): v.strip() for k, v in r.attrib.items()}, []
        for c in r.iter():
            if c is r or len(c):
                continue
            k, v = local(c.tag), (c.text or "").strip()
            if not v:
                continue
            if re.search(r"image|img|picture|photo", k) and re.match(r"https?://", v, re.I):
                imgs.append(re.sub(r"^http://", "https://", v, flags=re.I))
            else:
                f.setdefault(k, v)
        pick = lambda g: next((f[k] for k in KEYS[g] if f.get(k)), None)
        sku = pick("sku") or pick("name")
        if not sku:
            continue
        p = products.setdefault(sku, {"sku": sku, "images": []})
        p.setdefault("name", pick("name"))
        p.setdefault("brand", pick("brand") or "")
        if not p.get("cat"):
            p["cat"] = re.split(r"[>|/,;]", pick("cat") or "")[0].strip() or "Other"
        if not p.get("desc"):
            p["desc"] = re.sub(r"\s+", " ", re.sub(r"<[^>]+>", " ", pick("desc") or "")).strip()
        retail, cost, sale = num(pick("retail")), num(pick("cost")), num(pick("sale"))
        if retail or cost:
            price = sale or (math.ceil(cost * (1 + markup / 100)) - 0.01 if cost and cost != retail else retail)
            if retail and price > retail:
                price = retail
            p["price"], p["compare"] = round(price, 2), (retail if retail > price else 0)
        s = pick("stock")
        if s is not None:
            p["stock"] = 99 if re.match(r"(y|yes|true|in)", s, re.I) else 0 if re.match(r"(n|no|false|out)", s, re.I) else int(num(s))
        for i in imgs:
            if i not in p["images"]:
                p["images"].append(i)


def main():
    ap = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    ap.add_argument("--feed", required=True, help="product feed URL or file")
    ap.add_argument("--images", action="append", default=[], help="optional extra image feed URL or file (repeatable)")
    ap.add_argument("--markup", type=float, default=90, help="%% markup over wholesale cost (default 90)")
    ap.add_argument("--out", default="products.json")
    ap.add_argument("--in-stock-only", action="store_true")
    ap.add_argument("--exclude", default=r"\bdvds?\b|blu-?ray|\bvideos?\b|\bmovies?\b|magazine",
                    help="regex of categories/names to leave out (default: adult videos and magazines, which Stripe prohibits)")
    a = ap.parse_args()
    products = {}
    for src in [a.feed, *a.images]:
        print(f"Reading {re.sub(r'/feeds/[^/]+/[^/]+/', '/feeds/***/***/', src)}")
        parse(load(src), products, a.markup)
    out = [p for p in products.values() if p.get("name") and p.get("price", 0) > 0]
    if a.exclude:
        rx = re.compile(a.exclude, re.I)
        before = len(out)
        out = [p for p in out if not rx.search(f"{p.get('cat', '')} {p.get('name', '')}")]
        print(f"Excluded {before - len(out)} adult video/magazine items")
    if a.in_stock_only:
        out = [p for p in out if p.get("stock") != 0]
    with open(a.out, "w", encoding="utf-8") as fh:
        json.dump(out, fh, ensure_ascii=False, separators=(",", ":"))
    print(f"Wrote {len(out)} products to {a.out} ({len(products) - len(out)} skipped: no name or price)")


if __name__ == "__main__":
    main()
