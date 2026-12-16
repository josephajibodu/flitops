---
paths:
  - '**'
---

# General

## Call sites "apps" in anything users see
In all user-facing text (React pages, flash/validation/exception messages shown in the UI, notifications, emails, marketing pages) and in URLs, a deployable project is an "App" / "Apps" ("an app", "the app's"), never "site". URLs use /servers/{server}/apps/{site}.
Internal names stay "site": the Site model, sites table, $site variables, route names (servers.sites.*), permissions (manage_sites), log messages and artisan commands.
Keep "site" only where it is the right technical or visitor-facing word: "static sites", Nginx's "site block" / sites-enabled, and the placeholder pages a visitor of the customer's domain sees.
Write the word out in each string; do not route it through a shared label/config.
