#!/usr/bin/env python3
"""
Builds search-engine-friendly pages for velvetdrop.us from products.json:
  /p/<slug>.html      one page per product (title, description, price, photo, Product schema)
  /c/<section>.html   one page per store section (paginated)
  /shop/<cat>.html    one page per supplier category (paginated)
  /sitemap.xml, /robots.txt
Usage: python3 tools/build_pages.py products.json OUTPUT_DIR
"""
import html, json, os, re, sys, datetime

SITE = "https://velvetdrop.us"
PER_PAGE = 60
ROOT = os.path.dirname(os.path.abspath(__file__)) + "/.."

src, out = sys.argv[1], sys.argv[2]
products = json.load(open(src, encoding="utf-8"))
today = datetime.date.today().isoformat()
e = lambda s: html.escape(str(s if s is not None else ""), quote=True)

def slugify(s):
    s = re.sub(r"[^a-z0-9]+", "-", str(s).lower()).strip("-")
    return s[:80].rstrip("-") or "item"

# store sections: same rules as the store page (read from index.html so they never drift)
idx = open(os.path.join(ROOT, "index.html"), encoding="utf-8").read()
blk = idx[idx.index("const GROUPS=["):idx.index("const groupOf")]
GROUPS = [(n, re.compile(p, re.I)) for n, p in re.findall(r"\['([^']+)',/(.*?)/i\]", blk)]
def group(p):
    for n, r in GROUPS:
        if r.search(p["name"]): return n
    for n, r in GROUPS:
        if r.search(p.get("cat", "")): return n
    return "More"
SECTION_ORDER = ["Vibrators", "Dildos & strap-ons", "Anal toys", "For her", "For him", "Bondage & fetish",
                 "Lingerie & wear", "Couples, games & gifts", "Lubes & wellness", "More"]

for p in products:
    p["_g"] = group(p)
    p["_slug"] = f'{slugify(p["name"])}-{slugify(p["sku"])}'
    p["_url"] = f'/p/{p["_slug"]}.html'
sec_slug = {g: slugify(g.replace("&", "and")) for g in SECTION_ORDER}
cats = sorted({p.get("cat") or "Other" for p in products})
cat_slug = {c: slugify(c) for c in cats}

def money(n): return f"${n:,.2f}"
def strip_desc(d, n=155):
    d = re.sub(r"\s+", " ", d or "").strip()
    return d if len(d) <= n else d[:n].rsplit(" ", 1)[0] + "…"

HEAD = """<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{title}</title>
<meta name="description" content="{desc}">
<link rel="canonical" href="{canon}">
<meta property="og:type" content="{ogtype}"><meta property="og:title" content="{title}"><meta property="og:description" content="{desc}"><meta property="og:url" content="{canon}"><meta property="og:site_name" content="Velvet Drop">{ogimg}
<meta name="rating" content="adult">
<link rel="icon" href="/logo/velvet-drop-icon.svg" type="image/svg+xml">
<link rel="preconnect" href="https://fonts.googleapis.com"><link href="https://fonts.googleapis.com/css2?family=DM+Serif+Display&family=Manrope:wght@400;600;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="/assets/app.css"><link rel="stylesheet" href="/assets/pages.css">
<script src="/assets/i18n.js" defer></script>
{schema}
</head>
<body class="account">
<div id="gate" hidden><div class="auth card"><h2>Are you 18 or older?</h2><p class="muted">This store sells adult products. You must be of legal age in your location to enter.</p><button class="btn" id="gate-yes">Yes, I'm 18+</button> <a class="btn ghost" href="https://www.google.com">No, take me back</a></div></div>
<header><div class="wrap"><a class="logo" href="/"><img src="/logo/velvet-drop-logo-dark.svg" alt="Velvet Drop"></a><nav><a href="/">Shop</a><a href="/#freeship">Free shipping</a><a href="/#bundles">Bundles</a><a href="/account/">My account</a><a href="/#bag" class="bagl">Bag <b id="bagn"></b></a><span class="lang-switch"></span></nav></div></header>
<main class="wrap">
"""
FOOT = """</main>
<footer class="wrap"><nav class="seclinks">{links}</nav>© 2026 Velvet Drop · Adults 18+ only · Discreet shipping · All payments are securely processed by Pinservs LLC. · <a href="/about.html">About us</a> · <a href="/shipping-returns.html">Shipping &amp; Returns</a> · <a href="/contact.html">Contact</a> · <a href="/privacy.html">Privacy Policy</a> · <a href="/terms.html">Terms of Use</a></footer>
<script src="/assets/pages.js" defer></script>
<script async src="https://pinservs.com/ads.js" data-site="velvetdrop"></script>
</body>
</html>
"""
SEC_LINKS = "".join(f'<a href="/c/{sec_slug[g]}.html">{e(g)}</a>' for g in SECTION_ORDER)

def page(path, title, desc, canon, body, schema="", ogtype="website", ogimg=""):
    full = os.path.join(out, path.lstrip("/"))
    os.makedirs(os.path.dirname(full), exist_ok=True)
    og = f'<meta property="og:image" content="{e(ogimg)}">' if ogimg else ""
    sc = "".join(f'<script type="application/ld+json">{json.dumps(s, ensure_ascii=False).replace("</", "<\\/")}</script>' for s in schema) if schema else ""
    with open(full, "w", encoding="utf-8") as f:
        f.write(HEAD.format(title=e(title), desc=e(desc), canon=e(canon), schema=sc, ogtype=ogtype, ogimg=og) + body + FOOT.format(links=SEC_LINKS))

def tile(p):
    img = (p.get("images") or [""])[0]
    off = round((1 - p["price"] / p["compare"]) * 100) if p.get("compare") and p["compare"] > p["price"] else 0
    return (f'<a class="tile" href="{p["_url"]}"><span class="ti">' + (f'<img src="{e(img)}" alt="{e(p["name"])}" loading="lazy">' if img else "") +
            (f'<span class="off">{off}% below retail</span>' if off else "") + (f'<span class="fsb">Free shipping</span>' if p.get("deal") else "") +
            f'</span><span class="tn" data-nt>{e(p["name"])}</span><span class="tp"><b>{money(p["price"])}</b>' +
            (f' <small class="msrp">Retail {money(p["compare"])}</small>' if off else "") + (' <span class="so">Sold out</span>' if p.get("stock") == 0 else "") + "</span></a>")

def crumbs(items):
    html_ = '<nav class="crumbs" aria-label="Breadcrumb">' + " / ".join(f'<a href="{u}">{e(n)}</a>' if u else f'<span data-nt>{e(n)}</span>' for n, u in items) + "</nav>"
    ld = {"@context": "https://schema.org", "@type": "BreadcrumbList", "itemListElement": [
        {"@type": "ListItem", "position": i + 1, "name": n, **({"item": SITE + u} if u else {})} for i, (n, u) in enumerate(items)]}
    return html_, ld

urls = [(SITE + "/", "daily", "1.0"), (SITE + "/shipping-returns.html", "monthly", "0.4"), (SITE + "/contact.html", "monthly", "0.4"), (SITE + "/about.html", "monthly", "0.5"),
        (SITE + "/privacy.html", "yearly", "0.2"), (SITE + "/terms.html", "yearly", "0.2")]

# ---------- product pages ----------
by_group = {}
for p in products: by_group.setdefault(p["_g"], []).append(p)
for p in products:
    imgs = [i for i in (p.get("images") or []) if i][:6]
    instock = p.get("stock") != 0
    off = round((1 - p["price"] / p["compare"]) * 100) if p.get("compare") and p["compare"] > p["price"] else 0
    title = f'{p["name"]} | {p.get("brand") + " | " if p.get("brand") else ""}Velvet Drop'
    desc = strip_desc(p.get("desc")) or f'Buy {p["name"]} at Velvet Drop. Discreet shipping in plain packaging.'
    rel = sorted((q for q in by_group[p["_g"]] if q is not p and q.get("stock") != 0), key=lambda q: abs(q["price"] - p["price"]))[:8]
    bc_html, bc_ld = crumbs([("Home", "/"), (p["_g"], f'/c/{sec_slug[p["_g"]]}.html'), (p.get("cat") or "Other", f'/shop/{cat_slug[p.get("cat") or "Other"]}.html'), (p["name"], "")])
    ld = {"@context": "https://schema.org", "@type": "Product", "name": p["name"], "sku": p["sku"], "image": imgs,
          "description": strip_desc(p.get("desc"), 500), "category": p.get("cat") or "",
          **({"brand": {"@type": "Brand", "name": p["brand"]}} if p.get("brand") else {}),
          "offers": {"@type": "Offer", "url": SITE + p["_url"], "priceCurrency": "USD", "price": f'{p["price"]:.2f}',
                     "availability": "https://schema.org/InStock" if instock else "https://schema.org/OutOfStock",
                     "itemCondition": "https://schema.org/NewCondition",
                     **({"shippingDetails": {"@type": "OfferShippingDetails", "shippingRate": {"@type": "MonetaryAmount", "value": "0", "currency": "USD"},
                                             "shippingDestination": {"@type": "DefinedRegion", "addressCountry": "US"}}} if p.get("deal") or p["price"] >= 49 else {})}}
    gallery = "".join(f'<img src="{e(i)}" alt="{e(p["name"])} photo {n + 1}" loading="{"eager" if n == 0 else "lazy"}"{"" if n == 0 else " class=thumb"}>' for n, i in enumerate(imgs))
    body = (bc_html + f'<article class="pdp"><div class="gal">{gallery or "<div class=noimg></div>"}</div><div>'
            + (f'<div class="small muted" data-nt>{e(p.get("brand"))}</div>' if p.get("brand") else "")
            + f'<h1 data-nt>{e(p["name"])}</h1><div class="pp"><b>{money(p["price"])}</b>' + (f' <span class="msrp">Suggested retail {money(p["compare"])} · you pay {off}% less</span>' if off else "") + "</div>"
            + ('<p class="dealnote"><b>Free shipping deal:</b> <span>discount and free shipping already applied.</span></p>' if p.get("deal") else "")
            + (f'<button class="btn" data-add="{e(p["sku"])}">Add to bag</button>' if instock else '<p><span class="st cancelled">Sold out</span></p>')
            + f' <button class="btn ghost" data-fav="{e(p["sku"])}" aria-pressed="false"><span data-nt>🔥</span> <span>Add to Favorite fire</span></button>'
            + '<ul class="perks"><li>Plain, unmarked packaging</li><li>Free shipping on orders over $49</li><li>Secure, private checkout</li></ul>'
            + (f'<h2>Description</h2><div class="desc" data-nt>{e(p.get("desc"))}</div>' if p.get("desc") else "")
            + f'<p class="small muted">SKU <span data-nt>{e(p["sku"])}</span> · <a href="/shop/{cat_slug[p.get("cat") or "Other"]}.html" data-nt>{e(p.get("cat") or "Other")}</a></p></div></article>'
            + (f'<h2>You may also like</h2><div class="tiles">{"".join(tile(q) for q in rel)}</div>' if rel else ""))
    page(p["_url"], title, desc, SITE + p["_url"], body, [ld, bc_ld], "product", imgs[0] if imgs else "")
    urls.append((SITE + p["_url"], "daily", "0.6"))

# ---------- listing pages (paginated) ----------
def listing(base, heading, intro, items, crumb):
    items = sorted(items, key=lambda q: (q.get("stock") == 0, q["price"]))
    pages = max(1, -(-len(items) // PER_PAGE))
    for n in range(pages):
        path = f"{base}.html" if n == 0 else f"{base}-{n + 1}.html"
        chunk = items[n * PER_PAGE:(n + 1) * PER_PAGE]
        pager = "" if pages == 1 else '<nav class="pager">' + "".join(
            f'<a href="{base}{"" if k == 0 else "-" + str(k + 1)}.html"' + (' aria-current="page"' if k == n else "") + f">{k + 1}</a>" for k in range(pages)) + "</nav>"
        bc_html, bc_ld = crumbs(crumb)
        title = f"{heading} | Velvet Drop" + (f" (page {n + 1})" if n else "")
        desc = f"Shop {len(items)} {heading.lower()} at Velvet Drop: discreet shipping, secure checkout, free shipping over $49."
        lst = {"@context": "https://schema.org", "@type": "ItemList", "itemListElement": [
            {"@type": "ListItem", "position": i + 1 + n * PER_PAGE, "url": SITE + q["_url"]} for i, q in enumerate(chunk)]}
        body = bc_html + f'<h1>{e(heading)}</h1><p class="muted">{e(intro)}</p><div class="tiles">{"".join(tile(q) for q in chunk)}</div>{pager}'
        page(path, title, desc, SITE + path, body, [lst, bc_ld])
        urls.append((SITE + path, "daily", "0.8" if n == 0 else "0.5"))

for g in SECTION_ORDER:
    items = by_group.get(g, [])
    if not items: continue
    subs = sorted({q.get("cat") or "Other" for q in items})
    listing(f'/c/{sec_slug[g]}', g, f"{len(items)} products. Every order ships discreetly in plain packaging.", items, [("Home", "/"), (g, "")])
for c in cats:
    items = [q for q in products if (q.get("cat") or "Other") == c]
    listing(f'/shop/{cat_slug[c]}', c, f"{len(items)} products in {c}. Discreet shipping and secure checkout.", items, [("Home", "/"), (items[0]["_g"], f'/c/{sec_slug[items[0]["_g"]]}.html'), (c, "")])

# ---------- sitemap & robots ----------
with open(os.path.join(out, "sitemap.xml"), "w", encoding="utf-8") as f:
    f.write('<?xml version="1.0" encoding="UTF-8"?>\n<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">\n')
    for u, freq, pri in urls:
        f.write(f"<url><loc>{e(u)}</loc><lastmod>{today}</lastmod><changefreq>{freq}</changefreq><priority>{pri}</priority></url>\n")
    f.write("</urlset>\n")
with open(os.path.join(out, "robots.txt"), "w", encoding="utf-8") as f:
    f.write(f"User-agent: *\nDisallow: /account/\nDisallow: /admin/\nDisallow: /api/\nDisallow: /inc/\nDisallow: /data/\nAllow: /\n\nSitemap: {SITE}/sitemap.xml\n")
print(f"Built {len(products)} product pages, {len(urls) - len(products) - 5} listing pages, sitemap with {len(urls)} URLs")
