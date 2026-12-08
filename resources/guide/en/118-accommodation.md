---
key: accommodation
chapter: my-workspace
order: 118
title: Accommodation
summary: Request plane, train and hotel for employees on a support ticket or project. The email goes out at once and the recipient approves or rejects from it.
requires: [accommodation]
updated: 2026-12-07
---
`Accommodation` is where an accommodation request is made and sent. One request lists employees, each row a plane, train or hotel, for a support ticket or project. On submit it is emailed at once. The email has `Approve` and `Reject` buttons, so the recipient can decide without logging in, or on the request page.

## Who uses this

Anyone whose role has the `Accommodation` menu. You see requests you made, with your name on a row, or emailed to you.
- With `Create Accommodation Request` you see `Create` and can save, edit, submit and delete drafts.
- With `Manage All Accommodation Requests` you see every request and can cancel, resend and delete any note.

## Before you start

- Know who decides, and the ticket or project.

## Step by step

### Make a request

1. Open `Accommodation` in the sidebar and choose `Create`.
2. `Request Number`, `Request Date`, `Request By` and `Approved By` are filled by the system.
3. Choose the `Type`. For `Support`, open the `Ticket` list and pick one. For `Project`, choose the `Project`.
4. Type a short `Description`. In `To`, and `CC` or `BCC` if needed, type an address and press Enter: it becomes a chip. Drag a chip to move it.
5. Add `Notes` and an `Attachment` if needed.
6. In `Employees` fill one row per employee and kind: `Employee` (type to search), `Start Date`, `Finish Date`, `Leave From`, `Destination`, `Accommodation Type` (`Plane`, `Train` or `Hotel`) and `Notes`. `Add row` copies the row above. People on the rows are added to `CC` with their work email, except you.
7. Choose `Save as Draft` to keep it private, or `Submit and Send Email` to send it now.

The request shows as `Submitted`, with `Sent` or `Failed` in `Email`. A draft offers `Edit`, `Submit and Send Email` and `Delete Draft`.

### What the recipient does

Each address in `To` gets its own email and link. Either button opens the details; the recipient picks `Approve` or `Reject` (a reason is required), then `Send reply`. Only `Send reply` decides.

### Approve or reject on the page

If the email was sent to you, or you have `Manage All Accommodation Requests`, open the request while it is `Submitted` and choose `Approve`, or `Reject` with a reason and `Confirm Reject`.

### Follow a request

The conversation shows the email as sent. The page shows `Waiting for a reply` or why a send failed. `Properties` shows the `Ticket Description` and who decided, with the time. Everyone involved is notified of a submit, message or decision, except who did it. A decision also emails the maker and the people on the rows, copying `To` and `CC`.

### Cancel a request

While it is `Submitted`, the maker or someone with `Manage All Accommodation Requests` can choose `Cancel Request`, write a reason and choose `Confirm Cancel`. It shows as `Cancelled`, not `Rejected`, with `Cancelled By`.

### Resend an email

While a request is `Submitted`, `Resend Email` is available. Correct the addresses above the message box, then choose it. If the old link still works you must confirm.

### Talk about a request

Open a request that is not a draft. It has a chat, with grey lines for events. Above the message box are `To`, `CC` and `BCC`, which you can change at any time. Write, then choose `Send via Email` to email those addresses, or `Internal Note` to keep it in EcoSystem. Choose `Reply` on a message to quote it.

### From a ticket

On a ticket page, `View Requests` in the `Accommodation` panel opens a table of that ticket's support requests (search and status tabs from four; click a row to open it). `New Request` there opens the form with the ticket picked (an open ticket that is yours, any if you manage all).

### Read the list

Search the list and use the status tabs. A support row shows the ticket description under the ticket number. Each column header opens a panel to sort and filter: type a word, tick values, or pick `From` and `To` in `Date`. A coloured header is in use, and `Clear filters` resets all.

## Rules to know

### Who may do what

- Opening the page needs `Accommodation`. Drafts need `Create Accommodation Request`. Seeing everyone's requests, cancelling, resending and deleting any note need `Manage All Accommodation Requests`.
- A draft belongs to its maker; nobody else can see or change it. A submitted request is seen by its maker, people on its rows, people in `To`, `CC` or `BCC` (matched to their login or work email) and managers.
- Approving or rejecting is for people in `To` and managers, never the maker, even a manager. An email link decides as the address it was sent to, so do not forward it.

### What a request must satisfy

- Required: `Type`, `Description`, `To`, a `Ticket` (support) or `Project`, and 1 to 30 rows, also for a draft.
- A ticket must exist and not be `Closed` or `Cancelled`. The list offers your open tickets; `Manage All Accommodation Requests` sees all. A project must exist and not be closed.
- Every row needs an active `Employee`, a `Destination` and an `Accommodation Type`. `Start Date` cannot be in the past. `Leave From` is required for `Plane` and `Train`, not for `Hotel`.
- For `Plane` and `Train`, `Finish Date` may equal `Start Date` but not be earlier. For `Hotel` it must be later, so a stay covers at least one night.
- Only hotel nights are checked: one employee cannot have overlapping nights in one request or another `Submitted` or `Approved` request. Checking out the day another stay starts is fine. Drafts, rejected and cancelled requests never block.
- `To` needs 1 to 10 valid addresses. `CC` and `BCC` allow 10 each, and people on the rows join `CC` while there is room. An address sits in one row only.
- `Description`, `Destination` and `Leave From` hold 200 characters, `Notes` 2000, row notes 500.
- Attachments: at most 5 files, each up to 2 MB and 2.5 MB together.

### Status

- A request starts as `Draft`, or `Submitted` if submitted at once, which re-checks everything and emails it.
- A recipient or manager moves `Submitted` to `Approved` or `Rejected`. The first reply is final. A rejection needs a reason (up to 1000 characters).
- A submitted request cannot be edited or deleted: cancel it and make a new one. Rejected and cancelled requests free their hotel nights.
- The request number is `YYXXXXX`, the year and a five digit sequence that restarts each year (`2600001`), never reused.

### The email and its link

- It comes from the shared support mailbox, signed with the sender's name. The subject is `[Accommodation Request]`, the number and the description; replies use `Re:`. `CC` and `BCC` get one copy without the buttons.
- Each link works for 14 days and for one decision for the whole request. It stops after a reply, cancel, resend or the expiry.
- If sending fails, the request stays `Submitted` with `Failed`. Use `Resend Email`.

### The conversation

- Everyone who can open a request can read and write at any status except `Draft`. A message holds up to 2000 characters, no pictures.
- `Send via Email` needs at least one valid `To` address. It is added to the chat only if the email was accepted, and the addresses apply to that message only. `Internal Note` sends nothing.
- Only a note can be edited or deleted, by its writer within 10 minutes. A manager can delete any note at any time. A deleted note leaves a grey line.
- A reply quotes a message of the same request, never a deleted note.

### Effect on other features

None. No timesheet, ticket, cost, mandays or report changes.

## What happens next

Make a new request after a rejection or cancel.

## Common questions

**I do not see `Accommodation` or `Create`.** Your role needs that menu or function.

**The link is not valid.** It expired or was replaced: use `Resend Email`.

<!-- sources: routes/web.php, routes/api.php, app/Http/Controllers/AccommodationController.php, app/Http/Controllers/AccommodationDecisionController.php, app/Services/AccommodationService.php, app/Services/AccommodationMailer.php, app/Models/AccommodationRequest.php, resources/views/accommodation/index.blade.php, resources/views/accommodation/show.blade.php, resources/views/accommodation/decision.blade.php, public/js/accommodation.js, public/js/accommodation-show.js -->
