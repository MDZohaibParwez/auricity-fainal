# AURICITY — 0% Brokerage Real Estate Platform (auricity.in)

React + Vite frontend, PHP API (`api/`), MySQL. Runs on normal shared hosting
(MilesWeb MyMPanel) — no Node.js needed on the server.

- **Deploy:** see [`DEPLOY_MILESWEB.md`](./DEPLOY_MILESWEB.md). The `production`
  branch (built by GitHub Actions) is the ready-to-upload site.
- **Local development:** `npm install`, copy `api/config.example.php` to
  `api/config.php` (local MySQL), then run `npm run dev:api` (PHP on :8080) and
  `npm run dev` (Vite; proxies `/api` and `/uploads`).
- **Checks:** `npm run lint` (TypeScript + PHP syntax), `npm run build`,
  `npm run test:api -- http://127.0.0.1:8080 <ADMIN_PIN>` (API contract tests, fresh DB).

## How data is stored
| What | Where |
|---|---|
| Site content (pages, menu, banners, theme, projects, offers, blogs, settings) | MySQL `auricity_kv` / `auricity_records` — everyone reads, only admin writes |
| Visitor submissions (leads, bookings, claims, contact messages, posted properties) | MySQL `auricity_records` — linked to the user's account |
| Admin PIN, broker / affiliate / owner passwords | MySQL `auricity_accounts` — PBKDF2 hashes, never sent to browsers |
| Broker KYC documents | MySQL `auricity_files` — admin only |
| Banner videos / uploaded media | `uploads/` folder on the server |

Access rules per data key live in `api/lib/policy.php`.

## Payments

Razorpay for listing packages, with a GST bill for every payment. Off until the keys
are on the server and the admin switches it on. See [PAYMENTS_NOTE.md](PAYMENTS_NOTE.md).
Tests: `scripts/payments-test.sh` (fresh local MySQL, no real keys).
