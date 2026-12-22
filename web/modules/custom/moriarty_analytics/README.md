# Moriarty Analytics

Serves the analytics dashboard at **`/analytics-dashboard`** (page title "Analytics").
It replaces the dashboard that used to be pasted into a Basic page with an
unfiltered text format.

The page itself holds no data. Its JavaScript reads the two Views REST exports
shipped in `config/sync` (PANTHER2-145, see `docs/moriarty-analytics-api.md`):

| Endpoint | Who gets data |
|---|---|
| `/api/moriarty/analytics/all` | Administrator, Carrier Admin: every client |
| `/api/moriarty/analytics/mine` | Any logged-in user: only the partner groups they belong to |

The dashboard tries `/all` first and falls back to `/mine` on 401/403/404. In
`/mine` mode the Client filter is locked to the user's own client. **Access to
data is enforced by the Views, not by this page.**

## Permissions

| Permission | Granted in config to |
|---|---|
| `view moriarty analytics dashboard` | Carrier Admin, Client Admin (Administrator has every permission) |
| `administer moriarty analytics` | Administrator only (restricted) |

Anonymous users get Drupal's normal access-denied handling on `/analytics-dashboard`.

## Settings

**Configuration » Web services » Moriarty analytics**
(`/admin/config/services/moriarty-analytics`), stored in
`moriarty_analytics.settings` and exported to `config/sync`.

| Key | Default | Notes |
|---|---|---|
| `endpoint_all` / `endpoint_mine` | `/api/moriarty/analytics/all` / `/mine` | Site-relative paths |
| `currency` | `GBP` | ISO 4217 code for Est. revenue |
| `timezone` | `UTC` | IANA name; empty = each viewer's own zone. Records are stored in UTC |
| `exclude_partner` | `^shush` | Case-insensitive regex of test partners to drop everywhere |
| `exclude_no_partner` | `true` | Drop records with no partner |
| `server_page_size` | `1000` | **Must equal the Views' pager "Items per page"** |
| `max_pages` | `200` | Safety cap per request chunk |
| `chunk_days` | `7` | Days per request; a chunk that fills a page is split in half |
| `default_period` | `7d` | `24h`, `7d` or `30d` |
| `theme` | `auto` | `auto` follows `<html data-theme>`, then the device; or `light` / `dark` |
| `page_size` | `25` | Records per table page |

From the command line, for example:

```
drush cset -y moriarty_analytics.settings currency USD
drush cr
```

Then `drush cex` if the change should be kept in `config/sync`.

## Files

```
moriarty_analytics.routing.yml       /analytics-dashboard + settings form
moriarty_analytics.permissions.yml
moriarty_analytics.libraries.yml     moriarty_analytics/dashboard
moriarty_analytics.module            hook_theme, hides the page title block on the dashboard route
src/Controller/DashboardController.php   render array + drupalSettings.moriartyAnalytics
src/Form/SettingsForm.php
templates/moriarty-analytics-dashboard.html.twig   page markup
css/dashboard.css
js/dashboard.js                      Drupal.behaviors.moriartyAnalytics, once()
fonts/                               Familjen Grotesk + IBM Plex Mono (Latin woff2) and their OFL 1.1 licences
```

## Updating the dashboard

1. Change the markup in the Twig template, styles in `css/dashboard.css`,
   behaviour in `js/dashboard.js`. Keep every rule scoped under `#mx-analytics`.
2. Settings that differ per site belong in `moriarty_analytics.settings` and
   reach the script through `drupalSettings.moriartyAnalytics`; don't hard-code them.
3. If the Views' field aliases change, update `CFG.keys` in `js/dashboard.js`.
4. Open a PR to `development`. After deploy: `drush cim -y && drush cr`.

There is no demo / example-data mode: the page always shows real data from the
endpoints.

## Fonts

Familjen Grotesk (`@fontsource-variable/familjen-grotesk` 5.3.1) and IBM Plex
Mono 400/500/600 (`@fontsource/ibm-plex-mono` 5.3.2), Latin subsets. Both are
licensed under the SIL Open Font License 1.1; the licence texts are in
`fonts/OFL-*.txt` and must stay with the font files.
