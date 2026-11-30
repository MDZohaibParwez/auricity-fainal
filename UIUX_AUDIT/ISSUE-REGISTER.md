# UI/UX Issue Register

| ID | Sev | Area | Where | Problem | Standard | Fix applied | Evidence | Status |
|---|---|---|---|---|---|---|---|---|
| UX-001 | S1 | Layout / scrolling | `src/index.css` global html/body rules | `overflow-x-hidden` and `max-width:100vw` duplicated a nested-scroll-prone global constraint and contradicted the recent document-scroll fix. | WCAG 1.4.10 reflow; UIUX 7.A single scroll owner | Changed both global rules to `overflow-x: clip` and `max-width: 100%`; preserved `main` `overflow-x-clip`. | `[STATIC]` source audit; `[RUN]` type/build/browser checks recorded in final report | VERIFIED |
| UX-002 | S2 | Coverage | admin/auth routes | Full credentials-based verification cannot be proven from the available session. | UIUX 5.3 / 7 | Recorded as manual coverage gap; no product behavior changed. | `[MANUAL-NEEDED]` | ESCALATED |
