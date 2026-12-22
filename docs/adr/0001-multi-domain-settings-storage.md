# Multi-domain settings: the default setup stays in today's options, listed domains live in one host-keyed array, and their loaders in a second

Single-domain sites must keep their stored settings and their output exactly as before, so the default setup stays in today's options (Web GTM ID, Server GTM container URL, Stape container identifier, Cookie Keeper, and the custom loader with its error) and no migration runs. Every other listed domain gets a row in one autoloaded option, `gtm_server_side_domains`, keyed by its normalised host; the custom loaders of those rows live in a second autoloaded option, `gtm_server_side_domain_loaders`, keyed by the same host. Decided in DEV-14567. While Same Origin is on, a row also has a loader under the other spelling of its host (`www.` added or removed), since Stape builds the loader for one domain and a visitor on each spelling loads it through its own address (DEV-15599).

## Considered Options

- **One option per domain**: as many option rows to read on every page as there are domains, and no single place that lists them.
- **One array for rows and loaders together**: the loaders are the large part, a few KB each, and the loader fetch and its cron write them while the settings form writes the rows, so one array would mix two writers.

## Consequences

- The main domain is never a key in `gtm_server_side_domains`. Code that loops over every domain adds the default setup itself.
- A site that never turns multiple domains on stores nothing new but the toggle.
