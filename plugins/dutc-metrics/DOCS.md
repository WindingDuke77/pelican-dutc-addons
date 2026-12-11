# DUTC Metrics guide

DUTC Metrics reads the CPU, memory, disk and network use of every server once a minute. Admins get a Metrics page for
the whole fleet, and every server gets a Usage history page.

Needs Pelican 1.0.0-rc.4 or a later 1.x. It works on its own, with any theme. With DUTC Admin enabled and its
Locations on, the Metrics page also has a table by location.

## Install, update and uninstall

1. Go to Admin, Plugins and press Import.
2. Pick `dutc-metrics.zip`, then press Install.

Pelican's scheduler must be running (the cron entry from Pelican's install guide). Without it no readings are taken.

To update, import the newer zip in the same way.

Uninstall drops the add-on's tables, `dutc_metrics_samples` and `dutc_metrics_report_optout`, so every saved reading
and every user's choice about the monthly report is lost.

## Settings

Open Admin, Plugins, DUTC Metrics, Settings. Values are written to `.env`. Pages turned on or off show from the next
page load. The three keep settings are typed in hours or days, and saved to `.env` in hours.

| Setting | .env name | Default | What it does |
| --- | --- | --- | --- |
| Admin, Metrics | `DUTC_METRICS_FLEET` | On | Shows the Metrics page in the admin area. |
| Usage History on each server | `DUTC_METRICS_USAGE_HISTORY` | On | Shows the Usage history page on every server. |
| Breakdown by location | `DUTC_METRICS_LOCATIONS` | On | Adds the table by location. Only works with DUTC Admin's Locations. |
| Node health | `DUTC_METRICS_NODE_HEALTH` | On | Adds the Node health table to Admin, Metrics. |
| Monthly usage report | `DUTC_METRICS_MONTHLY_REPORT` | On | Emails each server owner last month's usage on the 1st. Off sends nothing and hides Preview report and the profile tab. |
| Every minute (hours) | `DUTC_METRICS_KEEP_1M` | 24 hours | How long the readings per minute are kept. 1 to 168 hours. |
| Every 5 minutes (days) | `DUTC_METRICS_KEEP_5M` | 7 days (`168`) | How long the readings per 5 minutes are kept. 1 to 90 days. |
| Every hour (days) | `DUTC_METRICS_KEEP_1H` | 90 days (`2160`) | How long the readings per hour are kept. 7 to 730 days. |

With both pages off, no readings are taken. Keeping readings for longer keeps more rows in the database.

## Permissions

| Permission | What it allows |
| --- | --- |
| `view dutc_metrics` | See Admin, Metrics. |

Give it in Admin, Roles: edit a role and tick the single View box for `dutc_metrics`. Root Admins always have it.

Usage history has no permission of its own. It follows the server's console permission, so anyone who may see the
server's console can see it.

## The Admin Metrics page

Find it in Admin, Metrics, in the same menu group as Nodes. You need `view dutc_metrics`. You only see servers on the
nodes your role allows.

1. Open Admin, Metrics.
2. Pick a Range: 1 hour, 24 hours, 7 days or 30 days. It starts on 24 hours.
3. Read the page from top to bottom. It refreshes every 60 seconds.

What is on it:

- Six figures: CPU now, Memory now and Disk now, CPU headroom at peak, Memory headroom at peak, and Network. CPU and
  memory show their peak over the range. Network shows what was received and sent over the range.
- The Node health table, one row per node. See Node health below.
- Four charts, two to a row, for all servers together: CPU, Memory, Disk and Network. The CPU, Memory and Disk
  headings show the peak. The Network chart has two lines, In and Out, and its heading shows what was received and
  sent over the range. A gap in a line means nothing was read then, because the node was down or the scheduler was
  not running.
- Tables By node, By location, By egg and By tag. Each row shows the number of servers, CPU now, CPU peak, Memory now,
  Memory peak, Disk now and Network in, out.

How to read it:

- Now is each server's latest reading from the last few minutes.
- A peak is the highest combined use in one sample period of the range.
- Headroom is the node limit, with over-allocation, minus the peak. It reads "free of" when there is room and "over"
  when the peak is above the limit. "No limit" means the node's limit is 0 or its over-allocation is -1. Only the top
  figures and the node and location tables show headroom.
- CPU is a percentage of one core, so it can go above 100 %.
- By tag counts a server under the tags of its node and of its egg.
- By location only shows when DUTC Admin is enabled with its Locations on, and Breakdown by location is on here. Nodes
  in no location are listed as "No location".

## Node health

The Node health table is on Admin, Metrics, under the six figures. It has one row per node your role allows. Turn it
off with the Node health setting.

Each row shows:

- **Wings**: Answering, or Not answering when the node did not reply within a second. A node that is not answering
  shows Unknown for its version, disk and memory. The rest of the page still works.
- **Version**: the Wings version. It is marked in orange, with the newest version, when it is older than the newest
  on your nodes. Nothing is looked up online.
- **Disk**: free space of the total on the node.
- **Memory**: memory in use of the total on the node.
- **Certificate**: days until the TLS certificate of the node's address runs out, with the date below. Orange under
  14 days, red once it has expired. "No TLS" means the node uses http. "Not read" means no certificate could be read
  in 5 seconds.

Each node is asked at most once every 5 minutes. The answer is kept for 5 minutes, so a node that comes back can
show Not answering for up to 5 minutes. The certificate is read even when Wings does not answer, since an expired
certificate is a common reason.

## Usage history on a server

On a server, open Usage history. Anyone who may see the server's console can use it.

1. Pick a Range: 1 hour, 24 hours, 7 days or 30 days.
2. Read the four charts: CPU (in %), Memory, Disk and Network. The CPU, Memory and Disk headings show the peak over
   the range. Network has two lines, In and Out, and its heading shows what was received and sent over the range.

The charts refresh every 60 seconds. Times are shown in your own time zone. Memory, disk and network are shown in the
unit that suits the largest value, in KiB, MiB and so on, or KB, MB and so on when the panel uses decimal units. Each
point on the Network chart is the traffic in that sample period: a minute, 5 minutes or an hour.

## Monthly usage report

On the 1st of each month at 08:00, panel time, every server owner gets one email per server about last month. It
shows:

- CPU and memory, on average and at peak.
- Disk at the end of the month, and how much it went up or down over the month.
- Network in and out, added up.
- The busiest hour of the day: the hour, in panel time, with the highest average CPU.

The owner also gets a panel notification, "Your usage report for November 2026 is ready", with a link to the
server's Usage history when that page is on. The email works without any other add-on. With DUTC Panel, it shows in
its email log.

A server with no readings last month gets no email. So does a server whose owner turned the report off.

To turn it off for yourself: open your profile, go to the Usage report tab, and turn off Monthly usage report. It is
saved straight away. The link to that tab is at the end of every report.

To see a report first: open Admin, Metrics and press Preview report. Pick a server to see last month's email, line
by line. Press Send a test to me to get it in your own inbox. The test is sent straight away, so a mail problem shows
there. Preview report is only shown while the Monthly usage report setting is on.

How it is sent:

- The scheduler starts a queued job at 08:00 on the 1st, so Pelican's queue worker must be running too. The job
  works through the servers 100 at a time and queues one email per server.
- Each month is sent once. The first run for a month notes it in the panel's cache for 62 days, and a second run
  that month finds the note and stops. A job that fails part way is not retried, so nobody gets the email twice.
- It uses the readings per hour. With the Every hour setting below a month, a report covers only the part still kept.

## How sampling and keeping work

- A job on Pelican's scheduler runs every minute. It asks each node once for the usage of all its servers.
- A node that is down or gives a bad answer is skipped. Only its own servers get a gap. The other nodes are still read.
- Each reading is added to three rows for that server: one per minute, one per 5 minutes and one per hour. A row holds
  the average and the peak of CPU and memory, the latest disk use, and the network traffic added up.
- Network traffic is the change since the last reading. A server's first reading counts as no traffic.
- On every run, rows older than the keep settings are deleted. By default that is a day of readings per minute, a
  week per 5 minutes and 90 days per hour.
- A chart uses the finest readings that are kept for its whole range, with at most 750 points. With the defaults,
  1 hour uses the readings per minute, 24 hours uses those per 5 minutes, and 7 days and 30 days use those per hour.
- When a server is deleted, its readings are deleted too.

## Troubleshooting

| What you see | What to do |
| --- | --- |
| Charts are empty, or have gaps | Check that Pelican's scheduler is running and that the node is up. Readings start after install. |
| Metrics or Usage history is not in the menu | Turn the page on in the settings, then reload. For Metrics, give the role `view dutc_metrics`. |
| An admin sees fewer servers than there are | The page only counts servers on nodes that admin's role allows. |
| There is no By location table | Enable DUTC Admin with its Locations, and turn on Breakdown by location. |
| "Set by the server environment, so not changed here" after saving | Those values are set outside `.env`, for example by Docker. Change them there. |
| A long range shows only part of the time | The readings were not kept that long, or the add-on was installed later. Raise the keep settings. |
| Headroom says "over" | The peak was above the node's limit with over-allocation. |
| No monthly report arrived | Check that the setting is on, the queue worker runs and the panel's mail works. Send a test from Preview report. A server with no readings last month gets none. |
| Preview report says there are no readings | The server had no readings last month, for example because the add-on was installed this month. |

## Known limits

- The ranges are fixed: 1 hour, 24 hours, 7 days and 30 days.
- Disk is the latest reading in each sample period, not its peak. Network points are added up per sample period, so
  their height depends on the range picked.
- Nodes are asked one after another, with 2 seconds to connect and 5 seconds in all for each node.
- On longer ranges a peak adds up each server's own highest reading in the period. It can be a little above what was
  in use at one moment.
- While both pages are off, nothing is read and old readings are not cleaned up. No monthly report is sent either.
- Preview report only shows last month. A report missed while the panel was down on the 1st is not sent later.
- A server moved to another owner during the month: the report goes to whoever owns it on the 1st.
- The last traffic counters are kept in the panel's cache. If the cache is cleared, the next reading counts no traffic.
