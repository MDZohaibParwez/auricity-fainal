# Auricity Claude connector (MCP server)

The website owner can run the whole website by chatting with Claude: add or edit
properties and projects with photos, write and schedule blog posts with SEO
fields, change any page text, footer, phone numbers or home page section, and
look at leads, bookings and messages. It uses the same database and the same
rules as the admin panel, so everything shows on the website straight away.

Client instructions (simple language): see `CLAUDE_CONNECTOR_CLIENT_GUIDE.md`.

## How it works

- Runs inside the existing PHP API on MilesWeb: no new server, no Node, no extra cost.
  Endpoint: `https://auricity.com/api/mcp/<connector-key>`
  (or `https://auricity.com/api/mcp` with header `Authorization: Bearer <connector-key>`).
- MCP "Streamable HTTP" transport, stateless, plain JSON responses (protocol
  versions 2025-06-18, 2025-03-26, 2024-11-05). Works as a Claude custom connector.
- Code: `api/lib/mcp.php` (protocol, key check, audit log, photos, upload page)
  and `api/lib/mcp_tools.php` (the tools). Route added in `api/index.php`.

Why on the same host: MilesWeb shared hosting runs PHP but not a long-running
Node process for this domain, and the connector needs the website's MySQL
database, which only accepts connections from the hosting itself. Running it
inside the existing API means one code base, the same database rules and no
second server to pay for or keep alive.

## Safety

- **Secret key**: `mcp_api_key` in `api/config.php` (32+ random characters).
  Empty key = connector switched off. Wrong keys get 401, and 20 wrong tries
  in 15 minutes from one network get blocked for a while. To cut off an old
  link, put a new key in `config.php`.
- **Delete / undo need confirm**: `delete_property`, `delete_project`,
  `delete_blog`, `delete_item` and `undo_change` only act with `confirm=true`.
  Without it they show what would happen so Claude asks the owner first.
- **Audit log**: every call is saved in table `auricity_mcp_log` (time, tool,
  arguments with long text shortened, result, IP, and the before/after value of
  everything it changed). `get_activity_log` shows it; `undo_change` puts a
  change back (and is itself logged and undoable).
- Never writes passwords or the admin PIN; cannot create broker/affiliate/user
  accounts (people do that themselves on the site).
- Photos from links: only public `http(s)` addresses (no localhost / private
  network), max 15 MB, must really be a JPG/PNG/WebP/GIF, big photos are
  resized to 2000 px and turned upright.
- Embedded images inside content are shown to Claude as short placeholders and
  can't be overwritten by mistake.

## Server setup (one time)

1. Deploy the new `api/` files and the updated root `.htaccess` (it now passes
   the `Authorization` header to PHP). `config.php` and `uploads/` stay as they are.
2. On the MilesWeb terminal, in the auricity.com folder, make a key:
   `php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'`
3. Open `api/config.php` and add a line before the last `];`:
   `'mcp_api_key' => 'PASTE-THE-KEY-HERE',`
   (Optional: `'site_url' => 'https://auricity.com',` so links in answers use the main domain.)
4. Check: open `https://auricity.com/api/mcp/PASTE-THE-KEY-HERE` in a browser.
   `"Use POST (MCP Streamable HTTP, JSON responses)."` means it works.
   `Wrong or missing connector key` means the key in the link and in config.php differ.
5. Give the owner that link privately (it works like a password) with the client guide.

## Tools (32)

| Area | Tools |
| --- | --- |
| Overview | `site_overview`, `find_text` (find any text on the site and where it lives) |
| Properties | `list_properties`, `get_property`, `create_property`, `update_property`, `delete_property` |
| Projects | `list_projects`, `get_project`, `create_project`, `update_project`, `delete_project` |
| Blogs | `list_blogs`, `get_blog`, `create_blog`, `update_blog`, `delete_blog` (public or broker-training; status published / draft / scheduled; SEO title, meta description, focus keywords, slug, cover photo) |
| Photos | `upload_photos_from_links`, `create_photo_upload_link` (48-hour private page for picking photos on the phone), `get_uploaded_photos` |
| All other content | `list_sections`, `get_section`, `update_section` (home page, pages + their SEO title/description, menu and footer, contact page, site settings, services, knowledge hub, club cards, offers page, theme) |
| Lists and inbox | `list_items`, `get_item`, `save_item`, `delete_item` (leads, bookings, contact messages, realtors, offers, banner ads, media library, broker/affiliate applications, referrals …) |
| Packages | `list_packages`, `update_package` (name / price / validity / limits / off sale / payment note), `create_package`, `set_broker_package`; property tools take `listing_package` + `valid_until`, project tools take `builder_package` + `package_valid_until` |
| Payments | `list_payments` (read only: who paid, status, GST bill link, what needs the owner) |
| Safety | `get_activity_log`, `undo_change` |

## Listing packages

Owner (per listing), broker (per account) and builder (per project) packages
from the client's price list live in `api/lib/packages.php` (`GET /api/packages`,
page `/packages`). Values saved in `auricity_packages` (Admin → Packages & Price, or
the connector) override them and add new packages.
Online payment (Razorpay + GST bill, see `PAYMENTS_NOTE.md`) is off until it is set
up: paid plans then show "Online payment abhi available nahi" with a WhatsApp
button. The admin can always give packages by hand (Broker Admin → package picker,
property form → listing package, project form → builder package, or the connector).

The server enforces: owner listings Free (5 photos, 30 days from approval; video
removed), Premium only via admin; broker active-listing, photo and featured
limits, listings follow the broker's package date; expired listings and projects
are hidden from visitors but stay visible to their owner/broker and the admin.
Listings from before packages have no package and never expire.
Tests: `python3 scripts/packages-test.py http://127.0.0.1:8080 <PIN>` on a fresh DB.

## Website change that came with it

Blogs with `published: false` (drafts) or a `publishAt` time in the future
(scheduled) are now only sent to the admin; visitors see them when the time
comes (`blog_visible` in `api/lib/policy.php`). Before this, a hidden blog
still showed on the Knowledge Hub page.

## Notes

- A content block that was never saved from the admin panel is still the
  built-in default inside the website code, so it is not in the database. The
  connector refuses to edit it (it would replace the whole default with a
  fragment) and asks the owner to save it once in the admin panel. Site
  settings are the exception: the website fills missing settings with defaults.
- The first blog saved through the connector replaces the built-in sample blogs,
  the same as saving one from the admin panel.

## Testing locally

```
php -S 127.0.0.1:8080 scripts/php-dev-router.php   # with api/config.php pointing at a test MySQL and mcp_api_key set
curl -s -XPOST http://127.0.0.1:8080/api/mcp/<key> -H 'content-type: application/json' \
  -d '{"jsonrpc":"2.0","id":1,"method":"tools/list"}'
```
Or connect the MCP Inspector (`npx @modelcontextprotocol/inspector`) to the URL
with transport "Streamable HTTP".

## Screenshots and social videos (27 Dec 2026)

New tools: `check_website` (why something does not show, with the tool that repairs it),
`report_code_problem` (note for the developer; list in `check_website` → `open_code_notes`),
`list_social_videos`, `create_social_video`, `update_social_video`.

Social videos, the parts:

| Part | Where |
|---|---|
| Jobs, phone upload page, posting times, results | `api/lib/social.php`, admin → Social Videos |
| Editor (ffmpeg, no paid AI) | `scripts/video-worker/`, run by `.github/workflows/video-editor.yml` every 20 minutes |
| Posting to the four platforms | `integrations/zapier-social-publish.ts` (Zapier workflow with a Catch Hook) |

Connect once:
1. Admin → Social Videos → Settings → "Editor ki key banao"; save it as the GitHub Actions secret `AURICITY_WORKER_KEY`.
2. In Zapier connect Auricity's own Facebook Page, Instagram (business), YouTube and Google Business Profile, bind them to the workflow and publish it.
3. Put the webhook link and the three IDs into Admin → Social Videos → Settings.

Until step 3 finished videos only move on to the next free day; nothing is posted.
The editor also runs on any computer: `AURICITY_SITE=… AURICITY_WORKER_KEY=… python3 scripts/video-worker/worker.py --loop 300`.

## Google (SEO)

- Every page gets its own title, description, address and facts from the server: `api/lib/share.php`; default texts: `api/lib/page_seo.json`.
- `/sitemap.xml` and `/robots.txt` are made from the live listings and articles. Empty category pages are left out.
- A listing may have its own `seoTitle` and `metaDescription` (update_property / update_project, field `extra`). Without them the title says what it is, where and the price.
- Articles live at `/blogs/<slug>`. Text marks: `### heading`, `- point`, `**bold**`, `[words](/properties/...)`.
- Search Console: put the code of the "HTML tag" method into the section `site_settings`, field `googleSiteVerification`.
