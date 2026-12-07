---
key: accommodation
chapter: my-workspace
order: 118
title: Accommodation
summary: Request plane, train and hotel for one or more employees on a support ticket or a project, get it approved, and email the request to the address you choose.
requires: [accommodation]
updated: 2026-12-07
---
`Accommodation` is where an accommodation request is made and sent. One request lists employees, each row a plane, train or hotel, for a support ticket or project. Keep it as a draft first if you like. Once an approver agrees, EcoSystem emails it, with any attachment, to the address you typed.

## Who uses this

Anyone whose role has the `Accommodation` menu in Menu Access.

- With `Create Accommodation Request` you see `Create` and can save, edit, submit and delete drafts.
- With `Approve or Reject Accommodation Request` you see every submitted request and can approve, reject and resend.
- With neither you see only your own requests.

## Before you start

- Know the address that receives the request and the ticket number or project.

## Step by step

### Make a request

1. Open `Accommodation` in the sidebar and choose `Create`.
2. `Request Number`, `Request Date`, `Request By` and `Approved By` are filled by the system. `Approved By` stays empty until a decision.
3. Choose the `Type`. For `Support`, type at least three characters of the ticket number in `Ticket` and pick the ticket. For `Project`, choose the `Project`.
4. Type a short `Description`, then `To`, and `CC` or `BCC` if needed (separate several addresses with commas).
5. Add `Notes` for the recipient if you wish, and an `Attachment`.
6. In the `Employees` table fill one row per employee and kind: `Employee`, `Start Date`, `Finish Date`, `Leave From`, `Destination`, `Accommodation Type` (`Plane`, `Train` or `Hotel`) and `Notes`. Use `Add row` for more rows: a new row copies the dates, kind and route of the row above, and the copy button duplicates a row. Picking a start date fills `Finish Date` (same day for plane and train, next day for hotel); change it if needed.
7. Choose `Save as Draft` to keep it, or `Submit Request` to send it for approval now.

A submitted request shows as `Submitted` and the approvers are notified. Nothing is emailed yet.

### Work with a draft

Click a draft in the list to open it. Choose `Edit` (rows and attachments can change), `Submit Request`, or `Delete Draft`. In the edit form, `Submit Request` saves and submits in one step.

### Approve or reject a request

1. Click a `Submitted` request to open its page and read the details, notes and attachments.
2. To agree, choose `Approve and Send Email`. The request is approved and the email is sent in the same step.
3. To refuse, choose `Reject`, write the reason and choose `Confirm Reject` (`Cancel` backs out).

### Talk about a request

Open a request that is not a draft. The middle of its page is a chat: your messages on the right, others' on the left, and grey lines recording what happened (submitted, approved, rejected, email sent or failed). Enter sends, Shift+Enter adds a line.

### Read the list

Each row shows `Type`, `Request For`, `Desc`, `Request Number`, `Date`, `Requestor`, `Approved By`, `Status` (`Draft`, `Submitted`, `Approved` or `Rejected`) and `Email` (`Sent`, `Failed` or `Not sent yet`, for approved requests). Search by number, description, request for, requestor or employee, and use the status tabs (`All`, `Draft`, `Submitted`, `Approved`, `Rejected`), which show a count each. Click a row to open its page, laid out like a support ticket: requests on the left (`Back to Accommodation` returns), the conversation in the middle, `Actions`, `Employees` and `Properties` on the right.

### Resend a failed email

Read the reason first. If an address was wrong, correct `Send email to`, `CC` or `BCC`, then choose `Resend Email`.

## Rules to know

These rules are checked on the server.

### Who may do what

- Opening the page needs the `Accommodation` menu. Creating, editing, submitting drafts and searching tickets need `Create Accommodation Request`. Approving, rejecting and seeing everyone's submitted requests need the approve function.
- A draft belongs to its maker. Nobody else can see, edit, submit or delete it, not even an approver or administrator on this page.
- Nobody can approve or reject their own request, even with the approve function.
- Without the approve function you see only your own requests; opening another's request or attachment is refused.
- `Resend Email` is for the maker and approvers, and may correct `Send email to`, `CC` and `BCC`. Nothing else on an approved request can change.

### What a request must satisfy

- Required: `Type`, `Description`, `To`, a `Ticket` (support) or `Project` (project), and at least one row, at most 30. A draft needs the same. `CC`, `BCC`, `Notes` and `Attachment` are optional.
- A ticket must exist and not be `Closed` or `Cancelled`. Ticket search uses the ticket number only, needs three characters and shows at most 20 matches. A project must exist and not be closed. 
- Every row needs an active `Employee`, a `Destination` and an `Accommodation Type`. `Start Date` cannot be in the past (today is fine). `Leave From` is required for `Plane` and `Train`, and not used for `Hotel`.
- For `Plane` and `Train`, `Finish Date` may equal `Start Date` but not be earlier. For `Hotel`, `Finish Date` must be after `Start Date`, so a stay covers at least one night. Errors name the row and mark it in the table.
- Only hotel nights are checked: one employee cannot have two hotel rows with overlapping nights, in one request or against another `Submitted` or `Approved` request. Checking out on the day another stay starts is fine. Drafts and rejected requests never block. Overlap is checked on submit, so such a draft can be saved but not submitted.
- `To` must be a valid address. `CC` and `BCC` allow up to 10 valid addresses each, in lower case, without repeats, and `BCC` never repeats `To` or `CC`.
- `Description` and each `Destination` or `Leave From` hold 200 characters, `Notes` 2000 and a row's notes 500.
- Attachments: at most 5 files, each up to 2 MB and 2.5 MB together. Files kept when editing a draft count too.

### Status

- A request starts as `Draft`, or `Submitted` if submitted right away. Submitting checks everything again.
- An approver moves `Submitted` to `Approved` or `Rejected`, and a decided request cannot change again. A rejection needs a reason of up to 1000 characters.
- A submitted request cannot be edited or deleted: ask an approver to reject it, then make a new one. A rejected request frees its hotel nights.
- The request number is given at the first save, counts up from 3000001 and is never reused.

### The email

- It is sent only on approval, from the shared support mailbox through Microsoft Graph, and kept in that mailbox's sent items.
- The subject is `[Accommodation Request]`, the request number and the description. The body has the request details, a table with every row and the notes, and says who requested and approved. `BCC` addresses get it unseen. Attachments are included.
- If sending fails, the approval stays. The request shows `Failed` with the reason and offers `Resend Email`, which works only while the status is `Failed`, so an email is never sent twice.
- Approvers are notified of a submitted request (not their own). The maker is notified of the decision and email result. Saving a draft notifies nobody.

### The conversation

- The maker and every approver can read and write at any status except `Draft`. Anyone else is refused.
- A message cannot be empty, holds up to 2000 characters, and cannot be edited or deleted. It notifies the other side, never yourself.
- Grey lines are written by the system and cannot be changed.

### Effect on other features

None. It changes no timesheet, ticket, project cost, mandays or report.

## What happens next

After a rejection, make a new request.

## Common questions

**I do not see `Accommodation` or `Create`.** Your role needs the `Accommodation` menu, and the `Create Accommodation Request` function for `Create`. Ask an administrator.

**It says the dates overlap.** That employee already has a hotel row for some of those nights.

<!-- sources: routes/web.php, routes/api.php, app/Http/Controllers/AccommodationController.php, app/Services/AccommodationService.php, app/Services/AccommodationMailer.php, app/Models/AccommodationRequest.php, resources/views/accommodation/index.blade.php, resources/views/accommodation/show.blade.php, public/js/accommodation.js, public/js/accommodation-show.js, public/css/accommodation.css -->
