# Velvet Drop

Adult-boutique storefront (18+) with an age gate, deal of the day, deals row, searchable catalog and cart. Products come from your supplier's XML feed.

Live site: https://peakfithub.github.io/velvetdrop/

## Load your real products

1. In this repo go to **Settings → Secrets and variables → Actions → New repository secret**.
2. Add `STD_FEED_URL` with your Sex Toy Distributing feed link, e.g.
   `http://www.sextoydistributing.com/feeds/LOGIN/PASSWORD/xrproducts4.xml`
3. Optional: add `STD_IMAGES_URL` (`.../XML_ALL_IMAGES.xml`) for extra product photos.
4. Optional: under the **Variables** tab add `MARKUP` (percent over wholesale cost, default `90`).
5. Go to **Actions → Update catalog and deploy → Run workflow**.

The workflow then runs every day, rebuilding `products.json` from the feed and redeploying. Your login stays in GitHub secrets and is never published; the published catalog holds only your selling prices, not wholesale costs.

To run the importer yourself: `python3 import_feed.py --feed xrproducts4.xml --markup 90`

## Still to connect before taking orders

- **Checkout**: the Checkout button shows a notice. Connect an adult-friendly payment processor.
- **Email signup**: signups are saved on velvetdrop.us and listed under **Admin → Email list**. Copy them into your email platform so subscribers get their 15% code (checkout does not apply a welcome code yet).
- **Store settings** (free-shipping threshold, markup, currency): the `CONFIG` line at the top of the script in `index.html`.

## Files

- `index.html` – the whole store
- `import_feed.py` – feed → `products.json` converter
- `logo/` – logo (light and dark) and app icon, SVG and PNG
- `.github/workflows/deploy.yml` – daily import + GitHub Pages deploy

## Accounts, orders and admin (velvetdrop.us only)

These run on the PHP hosting at velvetdrop.us (not on the GitHub Pages preview). Data is stored in `data/velvetdrop.sqlite` on the server, which the web server refuses to serve.

- `/account/` – customers sign up, see orders with tracking, chat with support, change password
- `/account/checkout.php` – turns the shopping bag into an order (prices are checked on the server)
- `/admin/` – orders (status, carrier, tracking number, private notes), support chat inbox, customers
- `/admin/setup.php` – one-time creation of the first admin account with the setup code; switched off once an admin exists

Adding a tracking number marks the order Shipped and (optionally) emails the customer and posts the tracking link in their chat.

## Stripe payments

1. In Stripe: **Developers → API keys**, copy the **Secret key** (start with `sk_test_...` to try it out, switch to `sk_live_...` when ready).
2. In GitHub: **Settings → Secrets and variables → Actions → New repository secret** `STRIPE_SECRET_KEY`.
3. In Stripe: **Developers → Webhooks → Add endpoint** `https://velvetdrop.us/api/stripe-webhook.php`, events `checkout.session.completed` and `checkout.session.async_payment_succeeded`. Copy its **Signing secret** (`whsec_...`) into a GitHub secret `STRIPE_WEBHOOK_SECRET`.
4. Run the **Update catalog and deploy** workflow.

Checkout then sends shoppers to Stripe's hosted payment page; paid orders move to Processing automatically. Unpaid orders get a **Pay now** button in the customer's account. Keys are written only to `inc/secrets.php` on the server, never to this repository.

Stripe prohibits pornography and other adult media, so the feed importer leaves out DVDs, videos and magazines by default (`--exclude`).
