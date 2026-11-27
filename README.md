# Pixellize URL & Metadata Exporter

Export URLs, titles, and metadata of posts, pages, and custom post types to CSV. Live row count, rich filters, batched streaming, and WP-CLI support.

- **Requires WordPress:** 5.8+
- **Requires PHP:** 7.4+
- **License:** GPL-2.0-or-later
- **Stable tag:** 0.1

## What it does

Pick a post type, choose your columns, narrow with filters, and download a CSV that is ready for Excel, Google Sheets, SEO tools, content audits, redirect maps, or migrations. The row count shows before you export, your last settings are remembered per user, and large jobs stream in batches so memory stays flat on sites with tens of thousands of posts.

## Features

- **Post types:** any single public type, or **All Types** (pages, posts, and every public CPT).
- **Export fields:** Post ID, Title, URL, Categories, Category URLs, Tags, Tag URLs, Author, Published Date, Modified Date, Status.
- **Post statuses:** Published, Pending, Draft & Auto Draft, Future Scheduled, Private, Trashed, or All.
- **Filters:** Title Contains, Featured Image (Any / Has / No), Published Date Range, Modified Date Range, Filter by Term (any public taxonomy + searchable term list, loaded on demand via REST), By Author (searchable, multi-select).
- **Advanced:** Row Limit (or -1 for no limit).
- **Live row count** in a sticky action bar; Export Now disables when nothing matches.
- **UTF-8 BOM** output so accented characters render correctly in Excel.
- **Batched streaming** (500 posts per batch) with per-batch term cache warming to kill N+1 lookups; PHP time limit lifted during export.

## Installation

1. Copy the `pixellize-url-metadata-exporter` folder into `wp-content/plugins/`.
2. Activate it from the **Plugins** screen.
3. Open **Tools > Export URLs & Metadata**.

## WP-CLI

```bash
wp pixellize-url-exporter export --fields=title,url --out=posts.csv
wp pixellize-url-exporter export --post-type=page --statuses=publish,draft
wp pixellize-url-exporter export --tax=category --terms=1,2 --modified-from=2025-01-01
wp pixellize-url-exporter fields   # list every available field key
```

Flags: `--post-type`, `--statuses`, `--fields`, `--authors`, `--date-from`, `--date-to`, `--modified-from`, `--modified-to`, `--title-contains`, `--featured-image=yes|no`, `--tax`, `--terms`, `--limit`, `--out`.

## REST endpoints

- `POST /pixellize-url-exporter/v1/count` — live row count for the current filters.
- `GET /pixellize-url-exporter/v1/terms` — taxonomy term picker data.

## Developer hooks

| Filter | Purpose |
|---|---|
| `pixellize_url_exporter_fields` | Add, remove, or relabel export columns. |
| `pixellize_url_exporter_field_value` | Supply or override the value for any cell. |
| `pixellize_url_exporter_query_args` | Modify the underlying `WP_Query` args before fetch. |
| `pixellize_url_exporter_batch_size` | Tune the streaming chunk size (default 500). |
| `pixellize_url_exporter_terms_limit` | Raise the term list cap (default 500). |

## Security

- Capability-gated to the `export` capability (Administrators by default).
- Nonce-verified form and REST requests.
- All inputs sanitized at the boundary.

## Translations

A base `pixellize-url-metadata-exporter.pot` ships in `/languages`.

## License

GPL-2.0-or-later. See https://www.gnu.org/licenses/gpl-2.0.html
