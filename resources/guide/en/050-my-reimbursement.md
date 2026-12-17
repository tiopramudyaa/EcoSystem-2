---
key: my-reimbursement
chapter: my-workspace
order: 50
title: My Reimbursement
summary: Claim expenses you already paid, attach a supporting link, and follow the claim until it is approved.
requires: [general.my-reimbursement]
updated: 2026-12-17
---
Use `My Reimbursement` to claim expenses you already paid with your own money. The claim is verified by the approvers before it is paid.

## Who uses this

Every employee who has the `My Reimbursement` menu.

## Before you start

- Collect your receipts and put them in a shared folder or file, then copy the link. The link must be readable by whoever verifies the claim; the system cannot check that for you.
- Know the branch each expense belongs to, the receipt date and the amount.

## Step by step

### Submit a reimbursement

1. Open `My Reimbursement` from the sidebar and select `Submit Reimbursement`.
2. If a red message says no approval step is configured, stop. HR must set one up first.
3. `Request Date` is filled with today and cannot be changed. The document number is generated when you submit.
4. Choose the `Currency` (IDR is the default).
5. Enter a `Reimbursement Title`: one line that summarises the whole claim, for example operational expenses for this month.
6. Paste the `Supporting Document` link. If the field is marked required, you cannot submit without it, and the page may list the accepted link hosts.
7. Fill in the item table. For each item enter the `Description`, the receipt date, the `Object`, the `Receipt No.` and the `Amount`. If the receipt covers more than one day, click `+ End date` and pick the last day. After you choose the office, project or ticket, the `IO` column fills in by itself.
8. Select `Add More Reimbursement` to add another item, or the remove icon to delete one.
9. Check `Signatures`. It shows who will sign, based on the Objects of your items. If a box has a dropdown, choose the person who signs it.
10. `Submit Request` becomes active once every required field is filled in, including the receipt date of every item.
11. Select `Submit Request`.

> [!NOTE]
> Going over the maximum total is either refused or flagged for the reviewer, depending on the rules your company has set.

### Follow your claims

1. In the table `Reimbursement Requests`, read `Document No.`, `Date`, `Summary`, `Item`, `Amount` and `Status`.
2. Click the document number or the details icon to open the document with its items.
3. On that page, read the approval trail: who signs, who approved and when, and whether the transfer is done. Use the print icon to print the document.

## Rules to know

- Each item has an `Object` column. First choose what the expense is for: `Office (branch)`, `Project` or `Support (ticket)`. Then choose the office, the project or the ticket. One document can mix all three.
- `Office (branch)` is open to everyone. By default `Project` and `Support (ticket)` offer only the projects and tickets you work on: lead, member, or for tickets the Delivery Support team and activity assignees. Administrators with the matching permission see all of them.
- The request date is always the day you submit. If a claim needs another date, ask HR to create it with `New RB`.
- A receipt for one day shows a single date. Picking the same day as start and end, or clicking the `x` next to the end date, goes back to a single date. A receipt date (the start date) cannot be after today; later days cannot be picked in the calendar. The end date cannot be before the start date.
- `IO` shows where the money for the item comes from. It follows the Object and you cannot change it. If it says `No IO set`, you can still submit.
- `Reviewed by (assigned automatically)` shows the steps the document will go through, based on the Objects of your items. It does not show what each step does, and internal review steps are not listed. You only choose a person when a signature box offers more than one, and you cannot submit until you do.
- While an internal review step is waiting, your claim reads `Being reviewed`. Internal review steps are not listed in your approval trail, unless one rejects the claim.
- `Paid` appears after Finance has confirmed the transfer. Until then an approved claim shows `Awaiting payment`.
- `Fund category` appears only when the project or ticket you chose has categories. It is required when the fund is split only into named categories, and optional when there is also a general fund.
- A project must still be running. For `Support`, click the ticket box to see the latest tickets, or type a ticket number or a word from its description, then pick the ticket from the list. The list comes from the Ticket menu. Text typed without picking a ticket is not accepted.
- If the amount is above the fund set for an Object, a `Reason for exceeding the fund` box appears. Write at least 10 characters to submit, or the document is refused. Under the `Block` policy the document cannot be submitted until you reduce the amount.
- If submitting is refused because a project, ticket, or office has no approver, the message names it. Ask Finance to set one.
- Funds are not shown to you. A fund only matters when the amount is above it.
- A voided document shows `Void` with the reason, and cannot be paid.
## What happens next

The claim moves from `Submitted` to `In review`, and the status text names the step it is waiting for. A rejection ends the claim and the reason is in the approval trail. See [[statuses-and-approvals]].

> [!IMPORTANT]
> You cannot cancel or edit a submitted claim. Only HR can change it. If you made a mistake, contact HR before the claim is approved.

## Common questions

**I cannot submit.** Check that every item has an Object, an amount and a description, and that any required receipt number or link is filled.

**The link was refused.** The company allows links from specific sites only. The accepted sites are listed under the field.

## Related topics

- [[statuses-and-approvals]]
- [[my-cash-advance]]
- [[my-approvals]]

<!-- sources: routes/hr-general.php, app/Http/Controllers/HR_General/MyReimbursementController.php, resources/views/hr-general/reimbursement/my-reimbursement.blade.php, resources/views/hr-general/reimbursement/submit.blade.php, resources/views/hr-general/reimbursement/show.blade.php, resources/views/hr-general/reimbursement/components/item-rows.blade.php, app/Models/Reimbursement/ReimbursementRequest.php -->
