# Payments: note for the future payment gateway

Status (24 Dec 2026): **no payment gateway is built yet.** Packages on `/packages`
show "Online payment not available yet"; the admin activates a package by hand.

Owner's rule for when the payment gateway is built:

- **Every payment must come with a GST bill / tax invoice that shows Auricity's GST number (GSTIN).**
- The invoice should be created automatically for each successful payment and kept
  in the admin panel (and emailed / downloadable for the customer).
- Invoice fields to include: invoice number (sequential), date, Auricity's GSTIN,
  legal name and address, customer name (and customer GSTIN if they give one),
  package / service description, SAC code, taxable amount, CGST + SGST
  (or IGST for another state) and the total.

Do not take any online payment on the site until this invoice step is in place.
