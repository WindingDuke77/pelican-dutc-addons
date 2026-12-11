# DUTC Metrics

Fleet metrics and usage history for [Pelican](https://pelican.dev). Part of
[DUTC add-ons by WindingDuke77](https://github.com/WindingDuke77/pelican-dutc-addons). GPL-3.0, credit kept (see
`LICENSE` and `NOTICE.md`).

Full guide: [DOCS.md](DOCS.md).

## What it adds
- **Admin, Metrics**: CPU and memory across all servers now, their peaks over the last hour, day, week or month,
  headroom against node limits (over-allocation included), network in and out, and tables by node, location (with
  DUTC Admin), egg and tag. Admins only see the nodes their role allows.
- **Node health** on Admin, Metrics: free disk, memory, Wings version (marked when older than your newest) and days
  left on each node's TLS certificate. Nodes that do not reply show as Not answering.
- **Usage history** on every server: charts of its CPU, memory, disk and network over the same ranges. The admin
  page has the same four charts for the whole fleet.
- **Monthly usage report**: on the 1st, each server owner gets an email per server with last month's CPU and memory
  (average and peak), disk and its change, network in and out, and the busiest hour. Users turn it off on their
  profile. Admins can preview it and send a test from Admin, Metrics.

A job on Pelican's scheduler asks each node once a minute for all its servers' usage. One node being down does not stop
the others. Readings are kept per minute for a day, per 5 minutes for a week and per hour for 90 days; change this with
`DUTC_METRICS_KEEP_1M`, `DUTC_METRICS_KEEP_5M` and `DUTC_METRICS_KEEP_1H` (hours).

## Permissions
The admin page needs the `dutc_metrics` View permission in Admin, Roles (Root Admins always have it). Usage history
follows the server's console permission.

## Settings
Admin, Plugins, DUTC Metrics, Settings turns the Metrics page, each server's Usage History, the location breakdown, Node health and the
monthly report on or off, and sets how long readings are kept. With both pages off, no readings are taken.

## Install
Admin, Plugins, Import, pick `dutc-metrics.zip`, then Install. Pelican's scheduler must be running (the cron entry
from Pelican's install guide).

## Works with
Pelican 1.0.0-rc.4 or a later 1.x, any theme. Works on its own.
