# Moriarty analytics REST endpoints

The Analytics dashboard reads Analytics records from two Views REST exports.
Both are shipped as config in `config/sync`, so `drush cim` creates them on
every deployment. No manual Views setup is needed.

| Endpoint | View (config file) | Who can reach it | Records returned |
|---|---|---|---|
| `/api/moriarty/analytics/all` | `views.view.moriarty_analytics_api.yml` | Roles **Administrator** and **Carrier Admin** | Every published Analytics record |
| `/api/moriarty/analytics/mine` | `views.view.moriarty_analytics_client.yml` | Any logged-in user | Only records whose Partner group the user is a member of. A user in no group gets `[]`. |

Anonymous users get 403 on both. Both use cookie authentication (the normal
Drupal login session) and need the core `rest` and `serialization` modules,
which `config/sync/core.extension.yml` enables.

Carrier Admins see every client through `/all` (decision by Wesam, Dec 16 2026,
PANTHER2-145). Users with neither role fall back to `/mine`.

## Query parameters

| Parameter | Meaning |
|---|---|
| `_format=json` | Required. |
| `ts_min` | Records with Timestamp (`field_date`) `>=` this value. Any date PHP can parse, e.g. `2026-11-01` or `2026-11-01T00:00:00Z`. Values stored in the database are UTC; a value without a timezone is read in the logged-in user's timezone, so add `Z` (or an offset) to query exact UTC hours. |
| `ts_max` | Records with Timestamp `<` this value (exclusive). Same format as `ts_min`. |
| `page` | 0-based page. Each page holds 1,000 records. |

Results are sorted by Timestamp descending, then node ID descending, so
consecutive pages never repeat or skip a record. Keep requesting `page=N+1`
until a page returns fewer than 1,000 records.

Example:

```
/api/moriarty/analytics/all?_format=json&ts_min=2026-11-01&ts_max=2026-12-01&page=0
```

## Response keys

Each record has exactly these 12 keys:

| Key | Source field | Notes |
|---|---|---|
| `nid` | node ID | |
| `timestamp` | `field_date` | Unix seconds (formatter `U`) |
| `client` | `field_end_customer` | Analytics Customer term label |
| `carrier` | `field_carrier` | Analytics Carrier term label |
| `partner` | `field_partner` | Partner group label |
| `attribute` | `field_attribute` | Analytics Attributes term label |
| `api_volume` | `field_api_volume_in_mil` | integer |
| `avg_latency` | `field_average_api_latency_in_mil` | integer, ms |
| `full_billable` | `field_success_api_volume_in_mil` | decimal |
| `half_billable` | `field_404_api_volume_in_mil` | decimal |
| `no_billable` | `field_error_api_volume_in_mil` | decimal |
| `est_revenue` | `field_est_revenue` | string as stored (may include a currency sign) |

## Changing the endpoints

Edit the View in the UI on a local site, then `drush cex` and commit the two
`views.view.moriarty_analytics_*.yml` files. Keep the role access on `/all`
and the Partner-group relationships plus the "User: Current" (`uid_current`)
filter on `/mine`: they are what keeps one client from reading another
client's billing data. Do not replace that filter with a contextual filter
(e.g. "User ID from logged in user"): Views adds an optional path argument for
every contextual filter, so `/mine/all` or `/mine/<uid>` would override it.

## Verifying totals against the database

The read-only verification query (Setup Guide step 8) is in the module README:
`web/modules/custom/moriarty_analytics/README.md`, section "Verifying a
deployment". Run it after each new deployment.
