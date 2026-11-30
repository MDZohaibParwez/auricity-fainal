# Audit Decisions

- Preserve SPA routes and existing business logic; the audit changes only systemic UI behavior found in scope.
- Keep the existing Auricity blue/orange identity and custom component system.
- Use `overflow-x: clip` rather than `hidden` because the project explicitly relies on document scrolling and must avoid creating a nested scroll context.
- Do not add new dependencies for this audit; existing CSS and browser tooling cover the verified issue.
- Keep security/backend findings out of this UI/UX pass per the supplied protocol; surface them separately if found.
- Mark credential-gated admin/auth verification as ESCALATED rather than inventing evidence.
