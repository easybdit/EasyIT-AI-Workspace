# Security policy

## Reporting a problem

Please do not open a public issue for a security problem. Email **info@easyiterp.com**
with the subject "Security", what you found, and how to reproduce it. You will get an
answer within 3 working days, and a fix or a plan within 14 days for serious issues.

## Supported versions

Only the latest release gets security fixes.

## How the app protects data

- Provider API keys and MCP headers are encrypted with `APP_KEY` and never sent to the browser.
- Every team's data is separated by `team_id` with a global query scope; tests try to read across teams.
- API keys for the OpenAI-compatible API are stored as SHA-256 hashes.
- Model output is rendered as sanitised Markdown (DOMPurify), so a reply cannot run scripts.
- Text from files, web pages and tools is marked as untrusted reference material in the prompt.
- MCP tools ask the user before they run, unless an admin marks a tool as safe.
- The public website widget only loads on sites the admin lists (CSP `frame-ancestors`) and is rate-limited per visitor.
- Two-factor sign-in (TOTP) is available for every account.
- The demo chat UI that ships inside easybdit/laraveleasyai is switched off (`/ai-chat` returns 404).

Keep `APP_DEBUG=false` in production and back up `APP_KEY` with your backups: without it,
stored API keys cannot be decrypted.
