---
key: calendar-claim-mandays
chapter: my-workspace
order: 117
title: Claim Mandays
summary: Turn your Support timesheets into a Mandays claim against a ticket's quota, filter and export the claims, and approve or reject them as a Head.
requires: [calendar.claim-mandays]
updated: 2026-12-14
---
`Calendar` › `Claim Mandays` is where Support work becomes mandays. You log your hours in `Timesheets`, then claim them here against the quota Head approved on the ticket. The Head approves the claim, not the individual timesheets.

## Who uses this

Employees who log Support timesheets and hold `Claim Mandays` in `Menu Access`, and the Heads who approve Support timesheets. A Head with the `Approve or Reject Support Timesheet` function sees every claim and the `Approve` and `Reject` buttons. Everyone else sees only their own claims.

## Before you start

- Log your Support work first in `Calendar` › `Timesheets`. Only entries with the status `Not claimed` can be claimed.
- Head must have approved mandays for you on the ticket (see the mandays proposal on the ticket). Without a quota there is nothing to claim against.
- Decide how many MD you consumed. It may be more than the days of the timesheets you select, but never more than `Remaining`.

## Step by step

### Make a claim

1. Open `Calendar` › `Claim Mandays` and select `New Claim`. The button is shown only if your role may create claims. To return to your Support entries, select `Back` at the top left of the page. It is shown if you may open `Timesheets`.
2. `Submit Date` is today and cannot be changed.
3. Choose the `Ticket`. Only tickets where you have unclaimed Support timesheets are listed. `Customer`, `Quota MD` and `Remaining` fill in from it.
4. Tick the timesheets this claim covers. Each row shows the `Activity Date`, `Time`, `Duration` and `Days`, which is the duration divided by 8 hours. `Total Days Selected` adds them up.
5. Enter `MD Consumed`. `Notes` is optional.
6. Select `Submit Claim`. The claim is `Submitted` straight away and the timesheets in it become `Submitted` too.

### Review a claim (Heads)

1. Open `Calendar` › `Claim Mandays`. The `Pending Review` card counts the claims that wait for you.
2. Select a row to open the claim. You see the employee, ticket, quota, remaining, `MD Consumed`, `Total Days Selected`, the notes and every timesheet in it.
3. Select `Approve`, or select `Reject`, write the reason and select `Confirm Reject`.

### Follow your claims

The cards count claims per status. Select a card to filter the list. In `Timesheets`, the `Claim` column of a Support entry links to its claim.

### Filter the list

1. Filter and sort from the table header, the same way as in the Ticket list. Select a column title to open its panel. `Claim` and `Ticket` take text. `Submit Date` takes a `From` and `To` date. `Customer` and `Name` (Heads only) are dropdowns with a search box: type a few letters to find the customer or person, then pick one. `Period` and `Status` are dropdowns too. `Period` is the reporting period of the claim. A funnel icon on a title means that column is filtered.
2. Each panel also has `Sort Ascending` and `Sort Descending`. The list starts with the newest claim first. Claims with an empty value in the sorted column go to the end.
3. The status cards work together with these filters. To remove a filter, select `Clear` in its panel or choose `All` in its dropdown.

### Select several claims

Only Heads see the boxes. A box appears only on a claim that is still `Submitted`. Once a claim is `Approved` or `Rejected` it shows a lock instead and cannot be ticked.

1. Tick the box at the start of a row, or tick the box in the header to select every `Submitted` claim the filters show. A bar appears with the number selected.
2. Select `Approve` or `Reject` in that bar to decide all the selected claims in one go. For `Reject`, write one reason. It is sent to every employee whose claim is rejected.
3. The bar says how many of the selected claims are waiting for a decision.
4. If some claims cannot be decided, for example one no longer fits its quota, the window stays open and lists each of them with the reason. The others have already been decided.
5. Select `Clear` to untick everything.

### Export claims

1. Select `Export Claims` above the list. If a Head ticked rows it reads `Export Selected` with the number, and only those rows are exported. Otherwise every claim the filters show is exported, whatever its status.
2. A window titled `Export Claim Mandays` opens. Choose the `Template` and tick the `Fields` you want, the same way as in the timesheet export. See [[calendar-timesheet]].
3. Choose `Export`. The file has one row per claim, with the `Quota MD`, `Remaining` and `MD Consumed` of that claim.

## Rules to know

These rules are checked on the server when you submit, approve or reject.

### Who may do what

- Creating a claim needs the `Create Claim Mandays` function in `Menu Access` and the right to log Support timesheets. Without both the request is refused, even if it is sent directly.
- Approving or rejecting needs the `Approve or Reject Support Timesheet` function. There is no extra rule that stops a person who holds both functions from approving their own claim.
- Without the approve function you see only your own claims, and opening somebody else's claim is refused.
- Bulk `Approve` and `Reject` need the same function as deciding one claim, and each claim is checked on its own: the same quota and status rules apply, and one refused claim does not stop the others.
- Everyone who can open the page may export, but a file only ever holds the claims you are allowed to see. Without the approve function that means your own claims, even if the request is sent directly.
- Support timesheets are never submitted, approved or rejected one by one any more. All of that happens on the claim.

### What a claim must satisfy

- At least one timesheet must be selected. All of them must be yours, must be Support entries of the chosen ticket, and must be `Not claimed`. An entry that is already in a waiting or approved claim cannot be claimed again.
- `MD Consumed` must be more than 0 and at most 9999, and not more than `Remaining` for you on that ticket. It may be higher than `Total Days Selected`. Use `Notes` to explain when it is.
- `Quota MD` is the days Head approved for you on the ticket, including approved additional days. `Remaining` is the quota minus your claims that are `Submitted` or `Approved`. A rejected claim gives its MD back.
- You need an approved quota on the ticket, otherwise the claim is refused and you are told to contact your Head.
- If your personnel subarea is `Project`, one claim can be at most 1 MD. Split bigger amounts into several claims.
- `Submit Date` is always today. If your role belongs to the Project or Support domain, it must fall in a period that is open: the current period, or the previous one while it is still open. Otherwise the claim is refused and you can ask for `Closed Period` access. The EC Administrator and the RPMO Head are not held to this.
- Notes can be up to 1000 characters.

### What a decision does

- Only a `Submitted` claim can be approved or rejected.
- `Approve` checks the quota once more, without counting the claim itself. If the quota was lowered after you submitted and the claim no longer fits, approval is refused. Approving makes the claim and all its timesheets `Approved` and records the approver and the time. An approved claim is final.
- `Reject` needs a written reason, up to 1000 characters. The claim becomes `Rejected`, its MD goes back to `Remaining`, and its timesheets become `Not claimed` again and show `Returned from` this claim in `Timesheets`. A rejected claim cannot be edited: select the timesheets again in a new claim.
- The employee gets a notification about the decision, and the approvers get one when a claim is submitted.

### Effects on other pages

- The `MD Validation` report, `MD Recap` and the timesheet exports count the days of claims that are `Submitted` or `Approved`. When a claim covers several timesheets, its MD is shared over them in proportion to their duration.
- A timesheet in a waiting or approved claim cannot be edited or deleted, not even with `Delete Timesheet in Any Status`.

## What happens next

An approved claim uses up its MD on the ticket for good. A rejected claim shows the reason: correct what was asked and claim the same timesheets again. Notifications about claims open this page.

## Common questions

**Why is a ticket missing in the list?** It has no unclaimed Support timesheet of yours, or you have no approved quota on it.

**Can I claim more MD than the hours I logged?** Yes, up to `Remaining`. The days of the selected timesheets are only a guide, shown as `Total Days Selected`.

**Can I change a claim after I submitted it?** No. Ask the approver to reject it, then claim the timesheets again.

**Why was my claim refused for the period?** The period of today is not open for your domain. Ask RPMO or request `Closed Period` access.

<!-- sources: routes/web.php, routes/api.php, app/Http/Controllers/CalendarController.php, app/Http/Controllers/MandaysClaimController.php, app/Services/MandaysClaimService.php, app/Models/MandaysClaim.php, resources/views/calendar/claim-mandays.blade.php, public/js/calendar-claim-mandays.js -->
