# UI/UX Audit Baseline

- Capability tier: A — shell and headless browser available.
- Framework: Vite + React 19 SPA with Express/tsx server.
- Styling: Tailwind CSS v4 plus `src/index.css` design tokens and utility CSS.
- Routing: central `AppContext`/`App.tsx` view routing, SPA navigation.
- Components: custom React components, lucide-react icons.
- Product: Auricity real-estate portal for buyers, renters, owners, brokers, affiliates, and admins.
- Primary jobs: browse property/projects; contact/enquire; post/list property; partner workflows.
- Primary conversions: property enquiry, post property, broker/affiliate registration, contact submission.
- Devices: mobile-first Android/iOS browsers through desktop; required audit includes 280–1920px.
- Languages: English UI observed; no separate i18n system found.

## Baseline observations

- Existing `npm run lint` is the project's TypeScript check.
- Existing `scripts/audit-site.mjs` provides targeted regression checks.
- Global overflow guard duplicated `overflow-x-hidden` on html/body, conflicting with the documented single document scroll architecture. Fixed to `overflow-x: clip` in this pass.
- Full route/state coverage remains documented in `COVERAGE-MATRIX.md`; auth/admin states require manual credentials.
