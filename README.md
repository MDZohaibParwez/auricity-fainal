# AURICITY — 0% Brokerage Real Estate Platform (auricity.in)

React + Vite frontend, Express API, MySQL database.

- **Deploy on MilesWeb:** see [`DEPLOY_MILESWEB.md`](./DEPLOY_MILESWEB.md)
- **Local development:** `npm install`, copy `.env.example` to `.env` (MySQL optional —
  without it data is kept in `./data` JSON files), then `npm run dev` → http://localhost:3000
- **Checks:** `npm run lint` (TypeScript), `npm run build`

## How data is stored
| What | Where |
|---|---|
| Site content (pages, menu, banners, theme, projects, offers, blogs, settings) | MySQL `auricity_kv` / `auricity_records` — everyone reads, only admin writes |
| Visitor submissions (leads, bookings, claims, contact messages, posted properties) | MySQL `auricity_records` — visitors can only add, admin reads |
| Admin PIN, broker / affiliate / user passwords | MySQL `auricity_accounts` — scrypt hashes, never sent to browsers |
| Broker KYC documents | MySQL `auricity_files` — admin only |

Access rules per data key live in `server/policy.ts`.
