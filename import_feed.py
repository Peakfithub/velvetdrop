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
import argparse, html, json, math, re, sys, urllib.request
import xml.etree.ElementTree as ET
from collections import Counter

KEYS = {
    "name": ["name", "title", "productname", "product_name", "itemname", "item_name", "description_short"],
    "sku": ["sku", "model", "itemnumber", "item_number", "itemno", "productid", "product_id", "code", "id", "partnumber", "upc"],
    "retail": ["suggested_retail", "retail", "retailprice", "retail_price", "msrp", "listprice", "list_price", "srp"],
    "map": ["map", "mapprice", "map_price", "minimum_advertised_price"],
    "cost": ["wholesale", "wholesaleprice", "wholesale_price", "cost", "yourprice", "your_price", "dealerprice", "dealer_price", "price"],
    "sale": ["saleprice", "sale_price", "specialprice", "special_price"],
    "cat": ["category", "categories", "categoryname", "category_name", "cat", "type", "producttype", "department"],
    "brand": ["brand", "manufacturer", "vendor", "mfg", "maker"],
    "desc": ["description", "longdescription", "long_description", "details", "desc", "body"],
    "stock": ["in_stock", "stock", "qty", "quantity", "qtyavailable", "qty_available", "inventory", "instock", "available", "onhand"],
    "upc": ["upc", "gtin", "ean", "barcode", "upc_code"],
    "weight": ["weight", "ship_weight", "shipping_weight", "item_weight"],
    "active": ["active", "status"],
    "discontinued": ["discontinued"],
}


RATIOS = []
STATS = {"n": 0, "map_eq_retail": 0, "map_lt_retail": 0, "markup_over_retail": 0}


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


def gtin_ok(g):
    d = [int(c) for c in g]
    total = sum(x * (3 if i % 2 == 0 else 1) for i, x in enumerate(reversed(d[:-1])))
    return (10 - total % 10) % 10 == d[-1]


def repair(raw):
    """Fix the usual supplier-feed glitches: bare '&', control characters, junk before the XML."""
    t = raw.decode("utf-8", "replace") if isinstance(raw, bytes) else raw
    t = t[t.find("<"):] if "<" in t else t
    t = re.sub(r"[\x00-\x08\x0b\x0c\x0e-\x1f]", "", t)
    t = re.sub(r"&(?!#\d+;|#x[0-9a-fA-F]+;|[A-Za-z][A-Za-z0-9]{1,31};)", "&amp;", t)
    return t.encode("utf-8")


def parse(raw, products, markup):
    try:
        root = ET.fromstring(raw)
    except ET.ParseError as e:
        print(f"  feed is not valid XML ({e}); repairing and retrying", file=sys.stderr)
        root = ET.fromstring(repair(raw))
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
            d = re.sub(r"\s+", " ", re.sub(r"<[^>]+>", " ", html.unescape(pick("desc") or ""))).strip()
            p["desc"] = d if len(d) <= 900 else d[:900].rsplit(" ", 1)[0] + "…"
        retail, cost, sale, mapp = num(pick("retail")), num(pick("cost")), num(pick("sale")), num(pick("map"))
        STATS["n"] += 1
        if mapp and retail:
            STATS["map_eq_retail"] += abs(mapp - retail) < 0.01
            STATS["map_lt_retail"] += mapp < retail - 0.01
        if cost and retail:
            RATIOS.append(cost / retail)
            STATS["markup_over_retail"] += math.ceil(cost * (1 + markup / 100)) - 0.01 >= retail
        if retail or cost:
            price = sale or (math.ceil(cost * (1 + markup / 100)) - 0.01 if cost and cost != retail else retail)
            if retail and price > retail:
                price = retail
            if mapp and price < mapp:
                price = mapp  # never advertise below the supplier's minimum advertised price
            p["price"], p["compare"] = round(price, 2), (retail if retail > price else 0)
        if pick("active") is not None and re.match(r"(0|n|no|false|inactive)$", pick("active"), re.I):
            p["_skip"] = True
        if re.match(r"(1|y|yes|true)$", pick("discontinued") or "", re.I):
            p["_disc"] = True
        g = re.sub(r"\D", "", pick("upc") or "")
        if len(g) in (8, 12, 13, 14) and gtin_ok(g):
            p["gtin"] = g
        w = num(pick("weight"))
        if w:
            p["weight"] = round(w, 2)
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
    ap.add_argument("--deal-discount", type=float, default=30, help="%% off for free-shipping deals (0 turns them off)")
    ap.add_argument("--wholesale-pct", type=float, default=37.5, help="your cost as %% of retail, used to spot free-shipping items")
    ap.add_argument("--freeship-cost", type=float, default=99, help="supplier ships free when your cost is over this")
    ap.add_argument("--deal-max-weight", type=float, default=30, help="skip heavier items (may ship freight)")
    ap.add_argument("--exclude", default=r"\bdvds?\b|blu-?ray|\bvideos?\b|\bmovies?\b|magazine|promotional material|store display|\bcatalogs?\b|display sign|pop display|(?<!with )(?<!digital )(?<!built-in )\bdisplay(\s*\(|\s+\d+ ?ct\b|$)|case of \d+",
                    help="regex of categories/names to leave out (default: adult videos and magazines, which Stripe prohibits, and store supplies)")
    a = ap.parse_args()
    products = {}
    for src in [a.feed, *a.images]:
        print(f"Reading {re.sub(r'/feeds/[^/]+/[^/]+/', '/feeds/***/***/', src)}")
        parse(load(src), products, a.markup)
    out = [p for p in products.values() if p.get("name") and p.get("price", 0) > 0 and not p.get("_skip")
           and not (p.get("_disc") and p.get("stock") == 0)
           and not re.search(r"\btest\b", f"{p['sku']} {p['name']}", re.I)]
    if a.exclude:
        rx = re.compile(a.exclude, re.I)
        before = len(out)
        out = [p for p in out if not rx.search(f"{p.get('cat', '')} {p.get('name', '')}")]
        print(f"Excluded {before - len(out)} adult video/magazine items and store supplies")
    if a.in_stock_only:
        out = [p for p in out if p.get("stock") != 0]
    # Free-shipping deals: items whose cost alone earns the supplier's free shipping get a discount
    deals = 0
    if a.deal_discount > 0:
        for p in out:
            cost = p["price"] * a.wholesale_pct / 100
            if p.get("stock") != 0 and cost >= a.freeship_cost and 0 < p.get("weight", 0) < a.deal_max_weight:
                msrp = max(p["price"], p.get("compare") or 0)
                p["compare"] = msrp
                p["price"] = round(p["price"] * (100 - a.deal_discount) / 100, 2)
                p["deal"] = "freeship"
                deals += 1
    print(f"Free-shipping deals: {deals} products at {a.deal_discount:g}% off")
    for p in out:
        p.pop("_skip", None); p.pop("_disc", None)
    print(f"Pricing check: {STATS}")
    if RATIOS:
        r = sorted(RATIOS)
        q = lambda f: round(r[int(f * (len(r) - 1))] * 100)
        print(f"Wholesale cost as % of suggested retail: 10th pct {q(.1)}%, median {q(.5)}%, 90th pct {q(.9)}%")
        for m in (20, 30, 40, 50, 60):
            below = sum(1 for x in r if x * (1 + m / 100) < 0.97)
            print(f"  markup {m}%: {below} of {len(r)} items priced at least 3% below suggested retail")
    print(f"In stock: {sum(1 for p in out if p.get('stock') != 0)}; with a discount: {sum(1 for p in out if p.get('compare'))}; categories: {len({p['cat'] for p in out})}")
    from collections import Counter as _C
    print("Categories: " + " | ".join(f"{c}={n}" for c, n in sorted(_C(p["cat"] for p in out).items())))
    with open(a.out, "w", encoding="utf-8") as fh:
        json.dump(out, fh, ensure_ascii=False, separators=(",", ":"))
    print(f"Wrote {len(out)} products to {a.out} ({len(products) - len(out)} skipped: no name or price)")


if __name__ == "__main__":
    main()
