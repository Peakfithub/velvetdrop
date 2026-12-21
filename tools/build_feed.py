#!/usr/bin/env python3
"""
Google Merchant Center product feed (free listings) for velvetdrop.us.
Writes OUTPUT_DIR/google-shopping.xml from products.json. Product links match the
pages made by tools/build_pages.py. Every item carries adult=yes, as Google requires
for sex toys and other adult merchandise.
Usage: python3 tools/build_feed.py products.json OUTPUT_DIR
"""
import html, json, os, re, sys

SITE = "https://velvetdrop.us"
FREE_SHIP, SHIP_FLAT = 49.00, 6.95          # same as inc/config.php
src, out = sys.argv[1], sys.argv[2]
products = json.load(open(src, encoding="utf-8"))
x = lambda s: html.escape(str(s if s is not None else ""), quote=False)

def slugify(s):
    s = re.sub(r"[^a-z0-9]+", "-", str(s).lower()).strip("-")
    return s[:80].rstrip("-") or "item"

# Google product taxonomy IDs (google.com/basepages/producttype/taxonomy-with-ids.en-US.txt)
def gcat(p):
    t = f'{p.get("cat", "")} {p["name"]}'
    if re.search(r"\blubes?\b|lubric|glide", t, re.I) and not re.search(r"toy|vibrat|dildo", p["name"], re.I):
        return "777"     # Health & Beauty > Personal Care > Personal Lubricants
    if re.search(r"lingerie|clothing|costume|stocking|hosiery|bodystocking|teddy\b|babydoll|chemise|garter|panty|panties|thong", t, re.I) and not re.search(r"bear", t, re.I):
        return "774"     # Mature > Erotic > Erotic Clothing
    if re.search(r"edible|candy|gummies|gummy|chocolate|lollipop|pops\b", t, re.I):
        return "5055"    # Mature > Erotic > Erotic Food & Edibles
    if re.search(r"\bgames?\b|\bdice\b|\bcards?\b", t, re.I):
        return "6040"    # Mature > Erotic > Erotic Games
    return "778"         # Mature > Erotic > Sex Toys

def clean(s, n):
    s = re.sub(r"\s+", " ", re.sub(r"<[^>]+>", " ", s or "")).strip()
    return s if len(s) <= n else s[:n].rsplit(" ", 1)[0]

# products Google rejected: left out of this feed only (still sold on the site)
EXCLUDE = set()
_ex = os.path.join(os.path.dirname(os.path.abspath(__file__)), "google_exclude.txt")
if os.path.exists(_ex):
    EXCLUDE = {l.split("#", 1)[0].strip() for l in open(_ex, encoding="utf-8")} - {""}
_norm = lambda t: re.sub(r"[^a-z0-9]+", "", str(t).lower())
# "title: Product name" lines match by product name (used when Merchant Center shows names, not SKUs)
EX_TITLES = {_norm(e[6:]) for e in EXCLUDE if e.lower().startswith("title:")}
# Google treats numbing/desensitizing and "delay"/"stay hard" products as prescription drugs
RX_WORDS = re.compile(r"desensitiz|\bnumb(ing)?\b|lidocaine|benzocaine|prolong|stay hard|keep it hard|delay spray|delay gel", re.I)

items, skipped, excluded = [], 0, 0
for p in products:
    if str(p.get("sku")) in EXCLUDE or _norm(p.get("name", "")) in EX_TITLES or RX_WORDS.search(str(p.get("name", ""))):
        excluded += 1; continue
    imgs = [i for i in (p.get("images") or []) if i.startswith("http")]
    if not imgs or not p.get("price"):
        skipped += 1; continue
    link = f'{SITE}/p/{slugify(p["name"])}-{slugify(p["sku"])}.html'
    price, compare = float(p["price"]), float(p.get("compare") or 0)
    on_sale = compare > price
    ship = 0 if (p.get("deal") or price >= FREE_SHIP) else SHIP_FLAT
    desc = clean(p.get("desc"), 4900) or f'{p["name"]}. Ships discreetly in plain packaging.'
    f = [
        f"<g:id>{x(p['sku'])}</g:id>",
        f"<title>{x(clean(p['name'], 150))}</title>",
        f"<description>{x(desc)}</description>",
        f"<link>{x(link)}</link>",
        f"<g:image_link>{x(imgs[0])}</g:image_link>",
        *[f"<g:additional_image_link>{x(i)}</g:additional_image_link>" for i in imgs[1:10]],
        f"<g:availability>{'out_of_stock' if p.get('stock') == 0 else 'in_stock'}</g:availability>",
        # the price customers actually pay; the supplier's suggested retail is never sent as a "regular" price,
        # because Google treats a sale against a price you never charged as misleading
        f"<g:price>{price:.2f} USD</g:price>",
        "<g:condition>new</g:condition>",
        "<g:adult>yes</g:adult>",
        f"<g:google_product_category>{gcat(p)}</g:google_product_category>",
        f"<g:product_type>{x(p.get('cat') or 'Adult toys')}</g:product_type>",
        *([f"<g:brand>{x(p['brand'])}</g:brand>"] if p.get("brand") else []),
        *([f"<g:gtin>{x(p['gtin'])}</g:gtin>"] if p.get("gtin") else []),
        f"<g:mpn>{x(p['sku'])}</g:mpn>",
        *(["<g:identifier_exists>no</g:identifier_exists>"] if not p.get("gtin") and not p.get("brand") else []),
        f"<g:shipping><g:country>US</g:country><g:service>Standard</g:service><g:price>{ship:.2f} USD</g:price></g:shipping>",
        *([f"<g:shipping_weight>{float(p['weight']):.2f} lb</g:shipping_weight>"] if p.get("weight") else []),
        *(["<g:custom_label_0>free shipping deal</g:custom_label_0>"] if p.get("deal") else []),
    ]
    items.append("<item>" + "".join(f) + "</item>")

os.makedirs(out, exist_ok=True)
with open(os.path.join(out, "google-shopping.xml"), "w", encoding="utf-8") as fh:
    fh.write('<?xml version="1.0" encoding="UTF-8"?>\n<rss version="2.0" xmlns:g="http://base.google.com/ns/1.0"><channel>'
             f"<title>Velvet Drop</title><link>{SITE}</link><description>Velvet Drop adult toy store product feed</description>\n")
    fh.write("\n".join(items))
    fh.write("\n</channel></rss>\n")
print(f"Google Shopping feed: {len(items)} products ({skipped} skipped without a photo or price, {excluded} left out by tools/google_exclude.txt)")
