---
key: home-dashboard
chapter: getting-started
order: 10
title: Home dashboard
summary: Your starting page: pinned shortcuts, key numbers, recent tickets and quick links.
updated: 2026-11-24
---
`Home` is the first page you see after you sign in. It gives you shortcuts to what you use most and a quick look at the numbers around you.

## Who uses this

Everyone who signs in. What you see depends on your role, so some cards or shortcuts may differ for you. The EC Administrator role, which runs the system, sees a system dashboard instead (see `System dashboard for EC Administrator` below), with no attendance, no `Command Center` and no ticket or company numbers.

## Before you start

The numbers on `Home` show only what your role may see. If a number looks low, it is not a fault: other data is outside your access.

## Step by step

![The Home dashboard with the greeting, Command Center, cards and ticket overview](images/guide/home-dashboard.png)

*Screenshot with sample data.*

1. Read the greeting at the top. It shows your name, your role, the date and the time.
2. Use `Command Center` for shortcuts. It has two tabs: `Pinned` shows the menus you pinned, and `All Menu` shows every menu you may open.
3. To pin a menu, hover over it in the sidebar and select the pin icon. It then appears under `Pinned`. To remove it, use the small button in the corner of its card.
4. Read the cards: `Employees`, `Customers`, `Active Projects`, `Total Tickets`, `Active Tickets` and `SLA Compliance`.
5. Under `Recent Tickets`, open a ticket directly, or select `View all` to go to the full list.
6. Some roles also see `Ticket Status Breakdown`, `Ticket Submissions` (the last 30 days) and `Agent Workload` (active tickets per agent). Use them to spot a build-up early.
7. Use `Quick Navigation` for one-click access to pages such as `Tickets`, `My Tasks` and `Reporting`.
8. On a desktop screen, select the small arrow on the edge of the sidebar to shrink it to icons only. The page gets more room. Select the arrow again to open it. Hover over an icon to see the menu name, or select a menu group to open the full sidebar.

## System dashboard for EC Administrator

Under the greeting, from top to bottom:

- **Header.** `System overview` with your greeting and the date. There is no greeting card for this role.
- **Status strip.** It says `All systems normal`, `Needs attention` or `Needs action now`, and lists every cause as a link: critical or high security events (a critical event left open for more than 7 days is listed as `open for over a week` and does not turn the strip red), failing or late scheduled tasks, queues backed up, failed jobs, locked accounts, system lock on, disk 80% full or more, no backup or a backup older than 48 hours, 20 or more failed sign-ins in 24 hours, and any block that could not be read. 
- **Seven cells in one card**: `Open security events`, `Locked accounts`, `Failed jobs`, `Failed sign-ins (24h)`, `Accounts without 2FA`, `System lock` and `Signed in now` (people active in the last 15 minutes, each counted once; it is information only, with no status). The other six say `Action needed` (red), `Attention` (amber) or `OK` (with a check mark) in words, not only colour.
- `Open security events` (most severe first) on the left, with `Failed jobs`, `Locked accounts` (name, email and when each unlocks) and `Recent failed sign-ins` stacked on the right.
- `Scheduled tasks` (failed, never run or late first, with the last error) next to `Infrastructure` (each queue's backlog, disk use with its warning and critical levels, and the age of the last backup).
- `System tools`: a row of shortcuts to the monitoring and log pages. Cards, rows and links appear as links only if the role may open that page.

The page shows what was true when it opened. Reload the page to read it again. If a block cannot be read, it says so and the strip lists it, instead of showing an empty block that looks healthy.

## What happens next

Pinned menus are remembered for your account, so they are there the next time you sign in.

## Common questions

**`Pinned` is empty.** You have not pinned anything yet. Pin the menus you use every day.

**A menu I need is not in `All Menu`.** It is not part of your role. Ask your administrator.

**The sidebar looks different from a colleague's.** Menus follow each person's role.

**The sidebar shows only icons.** You shrank it earlier. Select the small arrow on its edge to open it again. The choice is remembered on this browser only.

<!-- sources: resources/views/home, resources/views/dashboard.blade.php, app/Services/AdminDashboardService.php, routes/web.php -->
