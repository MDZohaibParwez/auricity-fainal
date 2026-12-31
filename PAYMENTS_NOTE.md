# Online payment and GST bills

Built on 29 Dec 2026 with Razorpay. **Off by default:** it opens only when the
keys are in `api/config.php` on the server **and** the admin switches it on.
Until then paid packages keep showing "Online payment abhi available nahi".

## Chalu kaise karna hai

1. **Keys:** website update hone ke baad MyMPanel → Terminal mein ye chalao aur
   Razorpay ki Key ID aur Key Secret khud paste karo. Keys Razorpay se check
   hoti hain, phir sirf `api/config.php` mein lagti hain.

   ```
   curl -fsSL https://raw.githubusercontent.com/MDZohaibParwez/auricity-fainal/main/scripts/razorpay-keys.sh | bash
   ```
2. **Webhook:** Razorpay Dashboard → Account & Settings → Webhooks → Add New.
   URL `https://auricity.com/api/payments/webhook`, Secret wahi jo upar wali
   command ne dikhaya, events `payment.captured`, `payment.failed`,
   `order.paid`, `refund.processed`.
3. **Admin → Payments & GST Bills:** CA se pooch kar GST rate aur SAC code
   bharo, "Sample bill dekhein" se bill dekho, phir **Chalu karein**.

`rzp_test_...` keys ke saath sirf login kiya hua admin payment try kar sakta
hai, visitors ke liye band rehta hai. Test bills ka number `TEST/...` hota hai.

Razorpay mein "Customer fee bearer" aur Offers band rakhna: unse mili rakam package
ke price se alag ho jati hai aur payment jaanch ke liye ruk jata hai.

**Keys kabhi GitHub, chat ya screenshot mein mat daalna.**

## What happens on a payment

- The price comes from the server's own package list, never from the browser.
- A package starts only after Razorpay's signature is right **and** Razorpay's
  API says the money is captured, with the same order, amount and currency.
  The browser, the webhook and the "check" button all end in the same function
  (`pay_settle`), which runs once per payment however often it is called.
- **Owner's rule: every payment comes with a GST bill that shows the GSTIN.**
  The bill is made in the same database transaction as the payment, so there is
  no paid payment without a bill. Numbers run without gaps per financial year
  (`AUR/26-27/00001`). Bills are never changed later; new settings apply to new
  bills only. Same state: CGST + SGST, another state: IGST.
- **GST comes on top of the package price** (client's word, 31 Dec 2026): ₹2,999 is
  the taxable value, + 18% = ₹3,538.82 to pay. The server works out the tax when
  the order is made (`gst_add`) and the bill shows exactly that. `gstOn` in
  `src/utils/packages.ts` does the same sums for the page; the order is refused
  if the total the customer saw is not the server's. Orders made before that day
  had the GST inside the price and keep it (`gst_split`).
- Broker: package on the account. Owner: package on the chosen listing (days
  start when it is approved). Builder: admin links the project to the payment.
- Renewing adds days after the current end date. Upgrading starts at once.
- Refunds are made in Razorpay; the website notes them. The package is not
  taken back by itself, and a credit note is for the CA to issue.
- Something odd (wrong amount, paid twice, listing deleted) is shown with its
  reason in Admin → Payments & GST Bills and never starts a package by itself.

Code: `api/lib/payments.php`. Tables: `auricity_payments`, `auricity_invoices`,
`auricity_invoice_counters`, `auricity_payment_events` (made on first use, part
of the backup download).

## Broker rates (30 Dec 2026)

Moved to the rates in the client's Terms and Refund policy: Professional ₹2,999
for 6 months (180 days, 10 listings), Enterprise ₹5,999 for 1 year (25 listings).
Brokers who already have a package keep their end date; the new rate applies when
they renew. If a rate changes again, the documents name it too.

## Changing packages: Admin → Packages & Price

Name, price, validity, limits, label, extra lines and order of every package, new
packages, and taking a package off sale. Shown on the site at once.

- Prices and validity count for new buyers. Whoever has the package keeps the
  date, and a payment window that was already open is charged what it showed.
- Lower limits (listings, photos, video, badge) do not touch people who have the
  package: they keep the old limits until it ends (`_package_terms`).
- "Band karein" = off sale. It keeps running for those who have it. Only a package
  that was added in the admin and that nobody ever took can be deleted.
- Free packages stay free and visible: everybody starts there and falls back to them.
- The Refund and Terms documents name ₹2,999 / ₹5,999 as examples. They do not
  change by themselves.

Code: `api/lib/packages.php` (checks and rules), `PackagesManager.tsx`. API, admin
only: `GET /api/packages/admin`, `PUT` / `POST /api/packages`, `DELETE /api/packages/{id}`.

## Policy pages

`/privacy-policy`, `/terms-and-conditions`, `/refund-policy`. The client's three
documents of 29 Dec 2026 are in `api/content/policies.json`, word for word.
**Client's rule: do not change, shorten or reorder them.** Only text he sends or
saves himself (Admin → Pages Content → Legal) replaces them. The pages do not
depend on online payment being on.

## Tests

`scripts/payments-test.sh` on a fresh local database, with a stand-in for
Razorpay (`scripts/mock-razorpay.py`). No real keys or money.
