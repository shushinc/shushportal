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
tests/src/                           Unit and Functional tests (see Tests)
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

## Tests

Automated tests live in `tests/src` (PANTHER2-148):

| Test | Type | What it checks |
|---|---|---|
| `Unit/AnalyticsViewsConfigTest` | Unit, no database | The shipped Views in `config/sync`: paths, cookie auth, role access, no contextual filters, 1,000 per page, sort `field_date` DESC then `nid` DESC, the exposed `ts_min`/`ts_max` filters, exactly the 12 keys, config dependencies, the `/mine` membership relationships and "User: Current" filter, and that `server_page_size` matches the pager. |
| `Functional/AnalyticsAccessTest` | Functional (BrowserTestBase) | Imports the Analytics type, fields, Partner group type and both Views from `config/sync`, creates records for two partners, then checks: anonymous gets 403 on `/all`, `/mine` and `/analytics-dashboard`; Administrator and Carrier Admin get every published record from `/all` with the 12 keys; a client in partner A gets 403 on `/all` and only A's records from `/mine` (also on `/mine/all` and `/mine/<uid>`); a user in no group gets `[]`; `ts_min`/`ts_max` filter by date; pages never repeat a record and stay sorted. The test uses 3 records per page instead of 1,000 so a few records span several pages. |

The project has no `require-dev` yet, so install Drupal's test tools in your
local DDEV first (don't commit the `composer.json`/`composer.lock` change unless
the team decides to):

```
ddev composer require --dev drupal/core-dev:10.6.17 --update-with-all-dependencies
```

Run the tests from the project root:

```
# Unit test (seconds, no database).
ddev exec vendor/bin/phpunit -c web/core web/modules/custom/moriarty_analytics/tests/src/Unit

# Functional test (installs a throwaway site in SQLite; a minute or two).
ddev exec "mkdir -p web/sites/simpletest/browser_output && \
  SIMPLETEST_BASE_URL=http://localhost \
  SIMPLETEST_DB=sqlite://localhost//tmp/moriarty-test.sqlite \
  BROWSERTEST_OUTPUT_DIRECTORY=/var/www/html/web/sites/simpletest/browser_output \
  vendor/bin/phpunit -c web/core web/modules/custom/moriarty_analytics/tests/src/Functional"
```

Or everything at once: `vendor/bin/phpunit -c web/core --group moriarty_analytics`
with the same environment variables. Expected result: `OK` with no failures.

## Verifying a deployment

Automated tests use test data. After each new deployment, also compare the
dashboard with the database (Setup Guide step 8). This read-only query (MySQL)
returns the same totals as the dashboard's KPI strip: latency is
volume-weighted, and records with no partner or with a test partner whose name
starts with `shush` are dropped, as the dashboard does. It assumes the default
settings (`timezone` UTC, `currency` GBP, `exclude_partner` `^shush`).

1. Open `/analytics-dashboard` as an administrator, choose **Last 24 hours**,
   and note the KPIs.
2. In the same hour, run the query below (e.g. `drush sql:cli`, or any
   read-only MySQL client) and compare.
3. Repeat for **Last 7 days** (swap the period lines as the comment says).
4. Repeat steps 1-3 logged in as a client user, with the `grp.label` line
   uncommented and set to that user's Partner group name.

```sql
SELECT
  COUNT(*)                                        AS records,
  SUM(CAST(REPLACE(REPLACE(TRIM(rev.field_est_revenue_value), ',', ''), '£', '') AS DECIMAL(14,2))) AS est_revenue_gbp,
  SUM(vol.field_api_volume_in_mil_value)          AS api_volume,
  SUM(fb.field_success_api_volume_in_mil_value)   AS full_billable,
  SUM(hb.field_404_api_volume_in_mil_value)       AS half_billable,
  SUM(nb.field_error_api_volume_in_mil_value)     AS no_billable,
  ROUND(100 * SUM(fb.field_success_api_volume_in_mil_value + hb.field_404_api_volume_in_mil_value)
        / NULLIF(SUM(fb.field_success_api_volume_in_mil_value + hb.field_404_api_volume_in_mil_value
                     + nb.field_error_api_volume_in_mil_value), 0), 1) AS billable_share_pct,
  ROUND(SUM(CASE WHEN lat.field_average_api_latency_in_mil_value > 0
                 THEN lat.field_average_api_latency_in_mil_value * GREATEST(COALESCE(vol.field_api_volume_in_mil_value,0), 1) END)
      / NULLIF(SUM(CASE WHEN lat.field_average_api_latency_in_mil_value > 0
                 THEN GREATEST(COALESCE(vol.field_api_volume_in_mil_value,0), 1) END), 0)) AS avg_latency_ms
FROM node_field_data n
CROSS JOIN (
  -- Last 24 hours: from the top of the next hour back 24 hours (UTC).
  SELECT DATE_FORMAT(UTC_TIMESTAMP(), '%Y-%m-%d %H:00:00') + INTERVAL 1 HOUR  AS end_utc,
         DATE_FORMAT(UTC_TIMESTAMP(), '%Y-%m-%d %H:00:00') - INTERVAL 23 HOUR AS start_utc
  -- Last 7 days: comment out the two lines above and use these instead
  -- (from tomorrow 00:00 UTC back 7 days).
  -- SELECT TIMESTAMP(UTC_DATE()) + INTERVAL 1 DAY AS end_utc,
  --        TIMESTAMP(UTC_DATE()) - INTERVAL 6 DAY AS start_utc
) p
JOIN node__field_date d                              ON d.entity_id = n.nid AND d.deleted = 0
LEFT JOIN node__field_end_customer ec                ON ec.entity_id = n.nid AND ec.deleted = 0
LEFT JOIN taxonomy_term_field_data cust              ON cust.tid = ec.field_end_customer_target_id
LEFT JOIN node__field_partner pa                     ON pa.entity_id = n.nid AND pa.deleted = 0
LEFT JOIN groups_field_data grp                      ON grp.id = pa.field_partner_target_id
LEFT JOIN node__field_est_revenue rev                ON rev.entity_id = n.nid AND rev.deleted = 0
LEFT JOIN node__field_api_volume_in_mil vol          ON vol.entity_id = n.nid AND vol.deleted = 0
LEFT JOIN node__field_average_api_latency_in_mil lat ON lat.entity_id = n.nid AND lat.deleted = 0
LEFT JOIN node__field_success_api_volume_in_mil fb   ON fb.entity_id = n.nid AND fb.deleted = 0
LEFT JOIN node__field_404_api_volume_in_mil hb       ON hb.entity_id = n.nid AND hb.deleted = 0
LEFT JOIN node__field_error_api_volume_in_mil nb     ON nb.entity_id = n.nid AND nb.deleted = 0
WHERE n.type = 'analytics'
  AND n.status = 1
  AND d.field_date_value >= DATE_FORMAT(p.start_utc, '%Y-%m-%dT%H:%i:%s')
  AND d.field_date_value <  DATE_FORMAT(p.end_utc,   '%Y-%m-%dT%H:%i:%s')
  AND grp.label IS NOT NULL AND TRIM(grp.label) <> ''   -- no-partner records, excluded like the dashboard
  AND LOWER(grp.label) NOT LIKE 'shush%'                -- test partners, excluded like the dashboard
  -- AND grp.label = '<Client name>'     -- uncomment to match the dashboard's Client filter
  -- AND cust.name = '<Customer name>'   -- uncomment to match the dashboard's Customer filter
;
```

## Fonts

Familjen Grotesk (`@fontsource-variable/familjen-grotesk` 5.3.1) and IBM Plex
Mono 400/500/600 (`@fontsource/ibm-plex-mono` 5.3.2), Latin subsets. Both are
licensed under the SIL Open Font License 1.1; the licence texts are in
`fonts/OFL-*.txt` and must stay with the font files.
