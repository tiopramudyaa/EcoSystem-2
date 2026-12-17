---
key: accommodation
chapter: my-workspace
order: 118
title: Accommodation
summary: Request plane, train and hotel for employees on a support ticket or project. The email goes out at once and the recipient approves or rejects from it.
requires: [accommodation]
updated: 2026-12-16
---
`Accommodation` is where an accommodation request is made and sent. One request lists employees, each row a plane, train or hotel, for a support ticket or project. On submit it is emailed at once. The email has `Approve` and `Reject` buttons, so the recipient can decide without logging in, or on the request page.

## Who uses this

Anyone whose role has the `Accommodation` menu. You see requests you made, with your name on a row, or emailed to you.
- With `Create Accommodation Request` you see `Create Accommodation` and can save, edit, submit and delete drafts.
- With `Manage All Accommodation Requests` you see every request and can cancel, resend and delete any note.

## Before you start

- Know who decides (a person with `Manage All Accommodation Requests`), and the ticket or project.

## Step by step

### Make a request

1. Open `Accommodation` in the sidebar and choose `Create Accommodation`.
2. Choose the `Type`. For `Support`, open the `Ticket` list and pick one. For `Project`, choose the `Project`.
3. Type a short `Description`. In `To`, and `CC` or `BCC` if needed, type an address and press Enter: it becomes a chip.
4. Add `Notes` and an `Attachment` if needed.
5. In `Employees` fill one row per employee and kind: `Employee` (type to search), `Start Date` and `Finish Date` (calendar, day first), `Leave From`, `Destination`, `Accommodation Type` (`Plane`, `Train` or `Hotel`) and `Notes`. `Add row` copies the row above.
6. Choose `Save as Draft` to keep it private, or `Submit and Send Email` to send it now.

The request shows as `Submitted`. The email goes out after the page answers: `Email` shows `Sending`, then `Sent` or `Failed` without reloading.

### What the recipient does

Each address in `To` gets its own email and link. Either button opens the details; the recipient picks `Approve` (a note is optional) or `Reject` (a reason is required), then `Send reply`. Only `Send reply` decides. On a phone the page scrolls to the reply when you came from a button in the email.

### Approve or reject on the page

If the email was sent to you, or you have `Manage All Accommodation Requests`, and the trip is not for you, open the request while it is `Submitted`. `Approve` opens a window for an optional note, ending with `Confirm Approve`; `Reject` asks for a reason, ending with `Confirm Reject`.

### Follow a request

The conversation shows the request email as sent, and later the decision email (approved, rejected or cancelled) as its own email bubble with its `To` and `CC`, the same as in the ticket chat. A bubble keeps what was sent: cancelling an approved request adds a `Cancelled` bubble and leaves the approval one. Everyone involved is notified of a submit, message, decision or cancellation (also by the maker), except who did it. A decision also emails the maker and the people on the rows, copying `To` and `CC`.

### Cancel a request

While it is `Submitted` or `Approved` (the trip is off), the maker or someone with `Manage All Accommodation Requests` can choose `Cancel Request`, write a reason in the window and choose `Confirm Cancel` (`Keep Request` backs out). It shows as `Cancelled`, not `Rejected`, with `Cancelled By`.

### Resend an email

While a request is `Submitted`, `Resend Email` is available. Correct the addresses above the message box, then choose it. If the old link still works you must confirm. After a send that failed halfway, the resend goes only to the addresses that did not get the email, and the links of the others keep working. If the mail system reports an address as unreachable, the request shows `Failed` with that address, so you can fix it and resend to it alone.

### Reminders

When nobody has answered for 3 days, the addresses in `To` are emailed once more, and again 2 days before the links expire. They are also notified in EcoSystem, and the maker hears about the second one. Reminders go out each day at 08:00, only for requests whose email shows `Sent`.

After a decision, `Resend Email` appears only when the decision email failed or was reported unreachable. It sends that email again, to the maker and the people on the rows, copying `To` and `CC`. The addresses of the maker and the people on the rows come from their employee data, so correct a wrong one there first.

### Talk about a request

Open a request that is not a draft to use its chat. Above the message box are `To`, `CC` and `BCC`, which you can change at any time. Write, then choose `Send via Email` to email those addresses, or `Internal Note` to keep it in EcoSystem. On a `Support` request an `Internal Note` also appears in the ticket chat.

### From a ticket

On a ticket page, `View Requests` in the `Accommodation` panel opens a table of that ticket's support requests. `New Request` there opens the form with the ticket picked.

### Read the list

Search the list, use the status tabs, and sort or filter from each column header. On a phone the list shows `Request For`, `Desc` and `Status` (long project names, ticket descriptions and descriptions wrap to two lines), and the other columns are sorted or filtered from the `Sort or filter by...` menu above the search box; open a request for the rest, and the form shows each employee row as a card.

## Rules to know

### Who may do what

- Opening the page needs `Accommodation`. Drafts need `Create Accommodation Request`. Seeing everyone's requests, cancelling, resending and deleting any note need `Manage All Accommodation Requests`.
- A draft belongs to its maker; nobody else can see or change it. A submitted request is seen by its maker, people on its rows, people in `To`, `CC` or `BCC` (matched to their login or work email) and managers.
- Approving or rejecting is for people in `To` and managers, never the maker and never a person the trip is for (a row), even a manager or via a link to their own address. A link decides as the address it was sent to, so do not forward it.
- A `Support` request can only point to a ticket assigned to you; `Manage All Accommodation Requests` can pick any open ticket.
- `BCC` addresses are shown only to the maker and managers.

### What a request must satisfy

- Required: `Type`, `Description`, `To`, a `Ticket` (support) or `Project`, and 1 to 30 rows, also for a draft.
- A ticket must exist and not be `Closed` or `Cancelled`. The list offers your open tickets; `Manage All Accommodation Requests` sees all. A project must exist and not be closed.
- Every row needs an active `Employee`, a `Destination` and an `Accommodation Type`. `Start Date` cannot be in the past or more than 2 years ahead, and a stay cannot be longer than one year. `Leave From` is required for `Plane` and `Train`, not for `Hotel`.
- For `Plane` and `Train`, `Finish Date` may equal `Start Date` but not be earlier. For `Hotel` it must be later, so a stay covers at least one night.
- Only hotel nights are checked: one employee cannot have overlapping nights in one request or another `Submitted` or `Approved` request. Checking out the day another stay starts is fine. Drafts, rejected and cancelled requests do not block.
- `To` needs 1 to 10 valid addresses, and each must belong to an active employee who can approve accommodation requests (holds `Manage All Accommodation Requests`). It decides, so an outside address is refused there; put others in `CC` or `BCC`. A request already sent with another address keeps working; the rule applies when you submit or change `To`. `CC` and `BCC` allow 10 each, and people on the rows join `CC` while there is room. An address sits in one row only.
- `Description`, `Destination` and `Leave From` hold 200 characters, `Notes` 2000, row notes 500.
- Attachments: at most 5 files, each up to 2 MB and 2.5 MB together. A file whose real content is a web page or a program is refused even with an allowed extension.

### Status

- A request starts as `Draft`, or `Submitted` if sent at once, which re-checks and emails it.
- A recipient or manager moves `Submitted` to `Approved` or `Rejected`. The first reply is final. A rejection needs a reason; an approval note is optional. Both hold up to 1000 characters. The approval note shows as `Approval Note`, in the chat, the notification and the decision email, and stays if the request is cancelled later.
- A submitted request cannot be edited or deleted: cancel it and make a new one.
- The request number is `RA-YYMMXXXX`: year, month and a four digit sequence that restarts monthly (`RA-26120001`), never reused. Older requests were renumbered.

### The email and its link

- It comes from the shared support mailbox, signed with the sender's name, and groups the rows by person: one short card per employee with one line per trip or hotel stay (a `Plane`, `Train` or `Hotel` label with the same coloured icon square as the request list (blue plane, amber train, purple hotel), the route, the dates and, for a hotel, the number of nights), so a long list of travellers stays short and reads well on a phone. The subject of a `Support` request is `Accommodation Ticket`, the ticket number, the ticket description and the request number; of a `Project` one `[Accommodation Request]`, the number and the description. Replies use `Re:`. `CC`, `BCC` and the maker get one copy without the buttons.
- The customer portal does not copy these emails into the ticket chat the customer sees.
- A `Support` request whose ticket has an email conversation is emailed inside it, as one more email of that ticket (for example ticket A): the subject stays the ticket's, earlier ticket emails are not quoted, and the ticket keeps one email thread. This applies to the request, `Resend Email`, `Send via Email` and the decision email. A ticket with no email conversation (for example one made in the app), and a `Project` request, goes out alone.
- Each link works for 14 days and for one decision for the whole request. It stops after a reply, a cancel or the expiry, and when a resend to that address has succeeded; a failed resend leaves the old link working. An address removed from `To` loses its link at once. A reminder adds a new link and keeps the earlier one.
- If sending fails, the request stays `Submitted` with `Failed`. Use `Resend Email`. A failed decision email also shows `Failed`; the decision stands.

### The conversation

- Everyone who can open a request can read and write at any status except `Draft`. A message holds up to 2000 characters.
- Replying by email to an accommodation email adds the reply to the conversation under the sender's name and notifies the others. It is matched by the email it answers, the `RA-` number in the subject, or the `Reference: RA-` line (older emails say `ACC-`). Only people on the request count; others and empty replies are ignored. A reply does not approve or reject. Replies are read from the support mailbox and from the email relay. A quoted decision link is removed.
- A colleague's reply to an email of a `Support` request stays `Staff only` on the ticket: the customer does not see it and its `CC` is not added to the ticket.
- A bounced chat message does not mark the request `Failed` when the system can tell it was a chat message (sent in a ticket conversation).
- `Send via Email` needs at least one valid `To` address, and every address must already be on the request or belong to a user of the system. It is limited to 30 messages a minute, and `Resend Email` to 10. It is added to the chat only if the email was accepted, and the addresses apply to that message only. `Internal Note` sends nothing. On a `Support` request it is copied to the ticket as a staff only internal note, and editing or deleting it here changes that copy too. Changes made on the ticket side do not come back.
- Only a note can be edited or deleted, by its writer within 10 minutes. A manager can delete any note.
- A reply quotes a message of the same request, never a deleted note.

### Effect on other features

A `Support` request adds an internal note to its ticket when submitted, approved, rejected or cancelled, with the request number, description, rows, status and who acted. The emails of the request show in the same chat: who got the request (also on `Resend Email`), the decision email and each message sent with `Send via Email`, with the words that were sent. Every email of a `Support` request is shown in the ticket chat as a green email bubble with the `Email`, `Accommodation` and `Staff only` marks, its `To` and `Cc`, and the email as it was sent, in the same style as in Accommodation (a request sent to several people is still one bubble). The green colour tells it apart from a customer's email. It sits on the right when you sent it and on the left when someone else did. When it went out inside the ticket's email conversation, the next email of the ticket continues from it. A step whose email failed leaves a plain internal note instead. BCC addresses and decision links are not written down. Customers never see any of it. No timesheet, cost, mandays or report changes.

## What happens next

After a rejection or cancel, open the request and choose `Copy as New Request`, which only its maker sees. The form opens with the same ticket or project, rows, addresses and notes. Past dates are cleared and attachments are not copied.

## Common questions

**I do not see `Accommodation` or `Create Accommodation`.** Your role needs that menu or function.

**The link is not valid.** It expired or was replaced: use `Resend Email`.

<!-- sources: routes/web.php, routes/api.php, app/Http/Controllers/AccommodationController.php, app/Http/Controllers/AccommodationDecisionController.php, app/Services/AccommodationService.php, app/Services/AccommodationMailer.php, app/Models/AccommodationRequest.php, resources/views/accommodation/index.blade.php, resources/views/accommodation/show.blade.php, resources/views/accommodation/decision.blade.php, public/js/accommodation.js, public/js/accommodation-show.js -->
