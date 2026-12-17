---
title: Background jobs
category: Administration
order: 50
staff: true
routes: jobs.*, operations.*
heratio: jobs-user-guide.md
---

# Background jobs

Some work takes too long to do while you wait: a large import, the viewing copies of a big upload, reading the text of a long PDF, reading the embedded metadata of a batch of images. The Workspace hands these to background jobs, run by its queue, and you carry on.

## The list

**Jobs** (`/jobs`) lists the institution's jobs, newest first, with their kind, their status (pending, running, completed, failed or cancelled), who started them, when, and how far they got. Open one for its detail and, if it failed, why. **Export as CSV** gives the list as a spreadsheet; **Clear finished jobs older than 30 days** tidies it.

A failed job is listed on **Operations** with why it failed; **Try again** starts it again once whatever stopped it is put right, and **Forget** removes it from the list.

## Operations

**Operations** (`/operations`, for those who administer the institution) is the health of the installation:

- whether the scheduler is running, from the time it last reported in;
- the queue: how many jobs are waiting and how many failed;
- the tools on the server, such as Siegfried, ClamAV, ImageMagick and FFmpeg, and their versions;
- fixity schedules and their last runs; see [Fixity](/help/article/dp-fixity-and-checksums).

An installation can also give its figures to Prometheus at `/metrics`, for monitoring alongside its other systems.

## Error log

**Operations, Error log** (`/operations/errors`, for the installation's operators) lists the faults the Workspace met: an error page someone was shown, a background job or a scheduled command that failed. Each row gives when it was last seen, how many times, where (the page's route or the command), and the error; open the error to see where in the code it happened.

A fault that comes back while its row is open adds to that row's count, so one recurring fault stays one row. **Resolve** it once it is fixed; if it comes back after that, it opens a new row. **Mark all read** clears the bold of unread rows, **Resolve all open** resolves every open row, and **Clear** removes those not seen for the number of days you give. Errors not seen for 90 days are removed each night (set `WORKSPACE_ERROR_LOG_DAYS` to change it).

The count of open errors is on **Operations**, which notes it as needing attention, and in `/metrics` as `openric_workspace_errors_open`, so a monitor can alert on it. The log keeps no query strings, addresses or browser details. The server's log file still holds every error as well.

## For operators

The queue is worked by the scheduler, which the server runs every minute (`php artisan schedule:run`). If jobs stay pending, check that the scheduler is running, from **Operations** or the server's cron.
