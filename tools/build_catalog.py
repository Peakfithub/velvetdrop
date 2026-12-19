#!/usr/bin/env python3
"""
Members-only PDF catalog for velvetdrop.us.

Picks in-stock products from each store section that sell below their suggested
retail price, and lays them out with photo, short description and the suggested
retail price. The cover carries the logo and the call to action
"Get Discount from Retail Price Online". Every product links to its page on the site.

Usage:
  python3 tools/build_catalog.py products.json OUT.pdf [--per-section 12] [--placeholder-images]
--placeholder-images draws grey boxes instead of downloading photos (for offline testing).
"""
import argparse, concurrent.futures as cf, html, io, json, os, re, sys, urllib.request
from datetime import date

from PIL import Image
from reportlab.lib.colors import HexColor, white
from reportlab.lib.pagesizes import letter
from reportlab.lib.utils import ImageReader
from reportlab.pdfbase.pdfmetrics import stringWidth
from reportlab.pdfgen import canvas

SITE = "https://velvetdrop.us"
HERE = os.path.dirname(os.path.abspath(__file__))
ROOT = os.path.dirname(HERE)
W, H = letter
INK, PINK, PLUM, MUTE, PAPER, SOFT = (HexColor(c) for c in ("#14070d", "#e8336d", "#2a1420", "#7a5a6a", "#fffafc", "#fbe9f0"))
CTA = "Get Discount from Retail Price Online"

# same sections, in the same order, as the store's category menu (index.html GROUPS)
GROUPS = [
    ("Vibrators", r"vibrat|vibe\b|wand|bullet|rabbit|massager|personal massag|egg\b|g-?spot|clit|suction|remote"),
    ("For her", r"female|kegel|ben ?wa|vaginal|breast|pussy pump|clitoral and pussy"),
    ("For him", r"scrot|testic|masturbat|stroker|sleeve|pussy|vagina|cock ring|c-ring|penis|extender|enlarg|pump|sexflesh|loadz"),
    ("Dildos & strap-ons", r"dildo|dong|strap-?on|strap u|harness|creature|cockstar|realistic penis|curve toys|phallic"),
    ("Anal toys", r"anal|butt|plug|prostat|beads|rimmer|ass\b|booty|thumper"),
    ("Bondage & fetish", r"electro-?(sex|stim)|e-?stim|bondage|restrain|cuff|collar|gag|whip|paddle|flogger|crop|blindfold|hood|mask|kink|fetish|bdsm|nipple|clamp|leather|spreader|tether"),
    ("Lingerie & wear", r"lingerie|clothing|costume|pant(y|ies)|bra\b|stocking|hosiery|bodystocking|teddy|babydoll|garter|chemise|robe|dress|thong"),
    ("Lubes & wellness", r"\blubes?\b|lubric|toy clean|cleaner|condom|massage (oil|candle|lotion)|lotion|wellness|bath"),
    ("Couples, games & gifts", r"couple|kit\b|game|gift|party|novelt|bachelor|candy|edible|dice|cards?\b"),
]
# the store's own priority order for assigning a product to one section
ASSIGN = ["Lubes & wellness", "Bondage & fetish", "For her", "Dildos & strap-ons", "For him", "Vibrators", "Anal toys", "Lingerie & wear", "Couples, games & gifts"]
RX = {g: re.compile(r, re.I) for g, r in GROUPS}
SKIP = re.compile(r"\bsound(s|ing)?\b|urethra|launcher|applicator|injector|display|key ?chain|sampler|bulk|\b(2[4-9]|[3-9]\d|\d{3,}) ?(pack|count|pc|pcs|ct)\b|numb|desensitiz|delay|enhancement|pill|capsule|gumm", re.I)


def slugify(s):
    s = re.sub(r"[^a-z0-9]+", "-", str(s).lower()).strip("-")
    return s[:80].rstrip("-") or "item"


def group_of(p):
    for g in ASSIGN:
        if RX[g].search(p["name"]):
            return g
    for g in ASSIGN:
        if RX[g].search(p.get("cat", "")):
            return g
    return None


def txt(s):
    """Plain text the built-in PDF fonts can draw."""
    s = html.unescape(re.sub(r"<[^>]+>", " ", str(s or "")))
    s = s.translate(str.maketrans({"\u2018": "'", "\u2019": "'", "\u201c": '"', "\u201d": '"', "\u2013": "-", "\u2014": " - ", "\u2026": "...", "\u00a0": " ", "\u2122": "(TM)", "\u00ae": "(R)"}))
    s = s.encode("cp1252", "ignore").decode("cp1252")
    return re.sub(r"\s+", " ", s).strip()


def wrap(t, font, size, width, max_lines):
    words, lines, cur = t.split(), [], ""
    for w in words:
        test = (cur + " " + w).strip()
        if stringWidth(test, font, size) <= width:
            cur = test
            continue
        if cur:
            lines.append(cur)
        cur = w
        if len(lines) == max_lines:
            break
    if cur and len(lines) < max_lines:
        lines.append(cur)
    if len(lines) == max_lines and " ".join(lines) != t:
        last = lines[-1]
        while last and stringWidth(last + "...", font, size) > width:
            last = last.rsplit(" ", 1)[0] if " " in last else last[:-1]
        lines[-1] = last.rstrip(",.;:- ") + "..."
    return lines


def excluded_skus():
    f = os.path.join(HERE, "google_exclude.txt")
    if not os.path.exists(f):
        return set()
    return {l.split("#", 1)[0].strip() for l in open(f, encoding="utf-8")} - {""}


def pick(products, per_section):
    skip = excluded_skus()  # products Google flagged as too explicit stay out of the catalog too
    pools = {g: [] for g, _ in GROUPS}
    for p in products:
        price = float(p.get("price") or 0)
        retail = max(price, float(p.get("compare") or 0))  # suggested retail (MSRP)
        imgs = [i for i in (p.get("images") or []) if str(i).startswith(("http", "file://"))]
        if p.get("stock") == 0 or not imgs or price < 8 or SKIP.search(p["name"]) or str(p.get("sku")) in skip:
            continue
        g = group_of(p)
        if g:
            pools[g].append(dict(p, compare=retail, _img=imgs[0], _save=round((1 - price / retail) * 100), _deal=p.get("deal") == "freeship"))
    chosen = {}
    for g, pool in pools.items():
        # spread across price points and brands: best savings first within each price band
        pool.sort(key=lambda p: (-p["_save"], -len(p.get("desc") or "") // 200, str(p.get("sku"))))
        bands = [[p for p in pool if lo <= float(p["compare"]) < hi] for lo, hi in ((0, 30), (30, 60), (60, 120), (120, 1e9))]
        out, brands, names = [], {}, set()
        while len(out) < per_section and any(bands):
            for b in bands:
                while b:
                    p = b.pop(0)
                    base = re.sub(r"\s*-\s*[^-]+$", "", p["name"]).lower()  # skip colour variants of the same item
                    if base in names or brands.get(p.get("brand"), 0) >= 3:
                        continue
                    names.add(base); brands[p.get("brand")] = brands.get(p.get("brand"), 0) + 1
                    out.append(p)
                    break
                if len(out) >= per_section:
                    break
        if out:
            chosen[g] = sorted(out, key=lambda p: float(p["compare"]))
    return chosen


def fetch_image(url):
    try:
        req = urllib.request.Request(url, headers={"User-Agent": "VelvetDropCatalog/1.0"})
        with urllib.request.urlopen(req, timeout=20) as r:
            im = Image.open(io.BytesIO(r.read()))
            im.load()
        if im.mode in ("RGBA", "LA", "P"):
            im = im.convert("RGBA")
            bg = Image.new("RGB", im.size, (255, 255, 255))
            bg.paste(im, mask=im.split()[-1])
            im = bg
        im = im.convert("RGB")
        im.thumbnail((640, 640))
        b = io.BytesIO()
        im.save(b, "JPEG", quality=80)
        b.seek(0)
        return ImageReader(b)
    except Exception:
        return None


class Catalog:
    def __init__(self, path, n_products):
        self.c = canvas.Canvas(path, pagesize=letter, pageCompression=1)
        self.c.setTitle("Velvet Drop Catalog")
        self.c.setAuthor("Velvet Drop (Pinservs LLC)")
        self.c.setSubject(CTA)
        self.n = n_products
        self.page = 0

    def link(self, url, x, y, w, h):
        self.c.linkURL(url, (x, y, x + w, y + h), relative=0, thickness=0)

    def footer(self):
        c = self.c
        c.setFillColor(MUTE); c.setFont("Helvetica", 8)
        c.drawString(40, 24, "velvetdrop.us  |  " + CTA)
        c.drawRightString(W - 40, 24, f"Adults 18+ only  |  {self.page}")
        self.link(SITE, 40, 20, 200, 12)

    def cta_button(self, x, y, w, h, label, url, size=15):
        c = self.c
        c.setFillColor(PINK); c.roundRect(x, y, w, h, h / 2, fill=1, stroke=0)
        c.setFillColor(white); c.setFont("Helvetica-Bold", size)
        c.drawCentredString(x + w / 2, y + h / 2 - size * 0.35, label)
        self.link(url, x, y, w, h)

    def cover(self):
        c = self.c; self.page += 1
        c.setFillColor(INK); c.rect(0, 0, W, H, fill=1, stroke=0)
        logo = os.path.join(ROOT, "logo", "velvet-drop-logo-dark.png")
        lw = 430; lh = lw * 305 / 1200
        c.drawImage(logo, (W - lw) / 2, H - 70 - lh, lw, lh, mask="auto")
        c.setFillColor(HexColor("#f3c9d8")); c.setFont("Helvetica", 11)
        c.drawCentredString(W / 2, H - 70 - lh - 28, f"THE MEMBERS' CATALOG  |  {date.today():%B %Y}".upper())
        c.setFillColor(white); c.setFont("Times-BoldItalic", 40)
        c.drawCentredString(W / 2, H / 2 + 70, "Pleasure, hand-picked")
        c.setFont("Helvetica", 13); c.setFillColor(HexColor("#e7cfd9"))
        c.drawCentredString(W / 2, H / 2 + 42, f"{self.n} favorites, shown at their suggested retail price.")
        # call to action panel
        px, pw, ph = 60, W - 120, 170
        py = H / 2 - 175
        c.setFillColor(PLUM); c.roundRect(px, py, pw, ph, 18, fill=1, stroke=0)
        c.setStrokeColor(PINK); c.setLineWidth(2); c.roundRect(px, py, pw, ph, 18, fill=0, stroke=1)
        c.setFillColor(PINK); c.setFont("Times-BoldItalic", 30)
        c.drawCentredString(W / 2, py + ph - 52, CTA)
        c.setFillColor(white); c.setFont("Helvetica", 12)
        c.drawCentredString(W / 2, py + ph - 78, "Every price in this catalog is the suggested retail price.")
        c.drawCentredString(W / 2, py + ph - 95, "Online: lower prices on many items, plus bundle savings of 10% on 3+ and 15% on 5+.")
        self.cta_button(W / 2 - 150, py + 22, 300, 40, "Shop now at velvetdrop.us", SITE)
        c.setFillColor(HexColor("#b99aa9")); c.setFont("Helvetica", 9)
        c.drawCentredString(W / 2, 58, "Discreet shipping in plain packaging  |  Free shipping on orders $49+  |  Adults 18+ only")
        c.drawCentredString(W / 2, 44, "All payments are securely processed by Pinservs LLC  |  17350 State Hwy 249, Ste 220, Houston, TX 77064")
        c.showPage()

    def savings_page(self, sections):
        c = self.c; self.page += 1
        c.setFillColor(PAPER); c.rect(0, 0, W, H, fill=1, stroke=0)
        c.setFillColor(INK); c.setFont("Times-BoldItalic", 34)
        c.drawString(56, H - 96, "How you save online")
        c.setFillColor(MUTE); c.setFont("Helvetica", 12)
        c.drawString(56, H - 120, "This catalog shows suggested retail prices. Shop on velvetdrop.us to get these discounts:")
        perks = [
            ("Bundle & save", "Mix any 3 different products for 10% off, or 5 or more for 15% off. The discount comes off the retail price automatically in your bag."),
            ("Online prices below retail", "Many products sell online for less than suggested retail. Look for the pink 'Save %' tag in this catalog, plus free-shipping deals at 30% off."),
            ("Free shipping at $49", "Orders of $49 or more ship free, in plain packaging with no product names on the outside."),
            ("Big order bonus", "Orders of $265 or more at retail price get an extra 5% off on top of bundle savings."),
            ("Members-only newsletter", "Tick the newsletter box in your account to get new arrivals and members-only deals. Unsubscribe any time."),
        ]
        y = H - 170
        for i, (t, d) in enumerate(perks, 1):
            c.setFillColor(PINK); c.circle(74, y + 4, 14, fill=1, stroke=0)
            c.setFillColor(white); c.setFont("Helvetica-Bold", 13); c.drawCentredString(74, y, str(i))
            c.setFillColor(INK); c.setFont("Helvetica-Bold", 14); c.drawString(100, y + 2, t)
            c.setFillColor(MUTE); c.setFont("Helvetica", 11)
            for j, line in enumerate(wrap(d, "Helvetica", 11, W - 160, 2)):
                c.drawString(100, y - 15 - j * 14, line)
            y -= 64
        # contents
        y -= 6
        c.setFillColor(INK); c.setFont("Times-BoldItalic", 20); c.drawString(56, y, "Inside")
        y -= 22; c.setFont("Helvetica", 12)
        for g, pg in sections:
            c.setFillColor(INK); c.drawString(70, y, g)
            c.setFillColor(MUTE); c.drawRightString(W - 70, y, f"page {pg}")
            c.setStrokeColor(HexColor("#ead6df")); c.setLineWidth(0.5); c.line(70 + stringWidth(g, "Helvetica", 12) + 8, y + 3, W - 70 - stringWidth(f"page {pg}", "Helvetica", 12) - 8, y + 3)
            y -= 18
        self.footer(); c.showPage()

    def product_pages(self, title, items, images, per=4):
        for start in range(0, len(items), per):
            c = self.c; self.page += 1
            c.setFillColor(PAPER); c.rect(0, 0, W, H, fill=1, stroke=0)
            c.setFillColor(INK); c.rect(0, H - 64, W, 64, fill=1, stroke=0)
            c.setFillColor(white); c.setFont("Times-BoldItalic", 26); c.drawString(40, H - 44, title)
            c.setFillColor(PINK); c.setFont("Helvetica-Bold", 10)
            c.drawRightString(W - 40, H - 40, CTA.upper())
            self.link(SITE, W - 260, H - 50, 220, 20)
            gx, top, bottom, gap = 40, H - 64 - 18, 44, 12
            cw = W - 2 * gx
            ch = (top - bottom - (per - 1) * gap) / per
            for k, p in enumerate(items[start:start + per]):
                x, y = gx, top - (k + 1) * ch - k * gap
                url = f'{SITE}/p/{slugify(p["name"])}-{slugify(p["sku"])}.html'
                c.setFillColor(white); c.setStrokeColor(HexColor("#efdce5")); c.setLineWidth(0.8)
                c.roundRect(x, y, cw, ch, 12, fill=1, stroke=1)
                # photo
                isz = ch - 20
                ix, iy = x + 10, y + 10
                img = images.get(p["sku"])
                c.setFillColor(HexColor("#ffffff")); c.roundRect(ix, iy, isz, isz, 8, fill=1, stroke=0)
                if img:
                    iw, ih = img.getSize()
                    sc = min(isz / iw, isz / ih)
                    c.drawImage(img, ix + (isz - iw * sc) / 2, iy + (isz - ih * sc) / 2, iw * sc, ih * sc)
                else:
                    c.setFillColor(SOFT); c.roundRect(ix, iy, isz, isz, 8, fill=1, stroke=0)
                # price column on the right
                pw = 128
                px = x + cw - pw - 14
                c.setFillColor(SOFT); c.roundRect(px - 6, y + 10, pw + 10, ch - 20, 8, fill=1, stroke=0)
                c.setFillColor(MUTE); c.setFont("Helvetica-Bold", 7.5)
                c.drawCentredString(px + pw / 2 - 1, y + ch / 2 + 22, "SUGGESTED RETAIL")
                c.setFillColor(INK); c.setFont("Helvetica-Bold", 22)
                c.drawCentredString(px + pw / 2 - 1, y + ch / 2 - 2, f'${float(p["compare"]):,.2f}')
                label = f'Save {p["_save"]}% online' if p["_save"] >= 5 else "Bundle & save online"
                c.setFillColor(PINK); c.roundRect(px + 2, y + ch / 2 - 34, pw - 6, 20, 10, fill=1, stroke=0)
                c.setFillColor(white); c.setFont("Helvetica-Bold", 9)
                c.drawCentredString(px + pw / 2 - 1, y + ch / 2 - 27, label)
                # name, brand and description in the middle
                tx = ix + isz + 16; tw = px - 18 - tx
                ty = y + ch - 24
                c.setFillColor(PINK); c.setFont("Helvetica-Bold", 7.5)
                c.drawString(tx, ty, txt(p.get("brand", ""))[:48].upper())
                ty -= 16
                c.setFillColor(INK); c.setFont("Helvetica-Bold", 13)
                for line in wrap(txt(p["name"]), "Helvetica-Bold", 13, tw, 2):
                    c.drawString(tx, ty, line); ty -= 15
                ty -= 3
                c.setFillColor(HexColor("#5e4653")); c.setFont("Helvetica", 9)
                desc = txt(p.get("desc")) or "Ships discreetly in plain packaging."
                n = max(1, int((ty - (y + 30)) // 11.5))
                for line in wrap(desc, "Helvetica", 9, tw, n):
                    c.drawString(tx, ty, line); ty -= 11.5
                c.setFillColor(PINK); c.setFont("Helvetica-Bold", 8.5)
                c.drawString(tx, y + 16, "View online at velvetdrop.us  >")
                self.link(url, x, y, cw, ch)
            self.footer(); c.showPage()

    def back_cover(self):
        c = self.c; self.page += 1
        c.setFillColor(INK); c.rect(0, 0, W, H, fill=1, stroke=0)
        icon = os.path.join(ROOT, "logo", "velvet-drop-icon.png")
        c.drawImage(icon, W / 2 - 45, H - 230, 90, 90, mask="auto")
        c.setFillColor(white); c.setFont("Times-BoldItalic", 34)
        c.drawCentredString(W / 2, H - 290, "Ready when you are.")
        c.setFillColor(PINK); c.setFont("Times-BoldItalic", 26)
        c.drawCentredString(W / 2, H - 335, CTA)
        c.setFillColor(HexColor("#e7cfd9")); c.setFont("Helvetica", 13)
        for i, line in enumerate(["Thousands more products online, with bundle savings and 30%-off deals.",
                                  "Sign in to track orders, save Favorite fire picks and chat with our team.",
                                  "Discreet shipping. Plain box. No product names on the label."]):
            c.drawCentredString(W / 2, H - 375 - i * 20, line)
        self.cta_button(W / 2 - 160, H - 490, 320, 46, "Shop velvetdrop.us", SITE, 17)
        c.setFillColor(HexColor("#b99aa9")); c.setFont("Helvetica", 9)
        c.drawCentredString(W / 2, 74, "Prices shown are suggested retail and can change. Online prices and stock are updated daily.")
        c.drawCentredString(W / 2, 60, "For adults 18+ only. Velvet Drop is operated by Pinservs LLC, 17350 State Hwy 249, Ste 220, Houston, TX 77064.")
        c.drawCentredString(W / 2, 46, "You received this catalog as a registered member. Newsletter emails are optional and managed in your account.")
        c.showPage()

    def save(self):
        self.c.save()


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("products"); ap.add_argument("out")
    ap.add_argument("--per-section", type=int, default=12)
    ap.add_argument("--placeholder-images", action="store_true")
    a = ap.parse_args()
    products = json.load(open(a.products, encoding="utf-8"))
    chosen = pick(products, a.per_section)
    allp = [p for g in chosen.values() for p in g]
    images = {}
    if not a.placeholder_images:
        with cf.ThreadPoolExecutor(8) as ex:
            for p, img in zip(allp, ex.map(lambda p: fetch_image(p["_img"]), allp)):
                if img:
                    images[p["sku"]] = img
        # leave out products whose photo could not be loaded, so every card has a picture
        chosen = {g: [p for p in items if p["sku"] in images] for g, items in chosen.items()}
        chosen = {g: items for g, items in chosen.items() if items}
        allp = [p for g in chosen.values() for p in g]
    if not allp:
        sys.exit("No products qualified for the catalog")
    # page numbers for the contents list: cover=1, savings=2, then 4 products per page
    sections, pg = [], 3
    for g, items in chosen.items():
        sections.append((g, pg)); pg += -(-len(items) // 4)
    os.makedirs(os.path.dirname(os.path.abspath(a.out)), exist_ok=True)
    cat = Catalog(a.out, len(allp))
    cat.cover(); cat.savings_page(sections)
    for g, items in chosen.items():
        cat.product_pages(g, items, images)
    cat.back_cover(); cat.save()
    print(f"Catalog: {len(allp)} products in {len(chosen)} sections, {cat.page} pages, "
          f"{os.path.getsize(a.out) / 1e6:.1f} MB, photos {len(images)}/{len(allp) if a.placeholder_images is False else 0}")


if __name__ == "__main__":
    main()
