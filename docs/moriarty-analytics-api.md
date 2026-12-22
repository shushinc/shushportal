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

This read-only query (MySQL) returns the same totals as the dashboard's KPI
strip for **Last 24 hours**: the window runs from the top of the next hour
back 24 hours (UTC), latency is volume-weighted, and records with no partner
or with a test partner whose name starts with `shush` are excluded, as the
dashboard does. Run it in the same hour you look at the dashboard.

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
  SELECT DATE_FORMAT(UTC_TIMESTAMP(), '%Y-%m-%d %H:00:00') + INTERVAL 1 HOUR  AS end_utc,
         DATE_FORMAT(UTC_TIMESTAMP(), '%Y-%m-%d %H:00:00') - INTERVAL 23 HOUR AS start_utc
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

To check `/mine` for a client user, uncomment the `grp.label` line with that
user's Partner group name and compare with the dashboard while logged in as
that user.
