---
key: reimbursement-management
chapter: finance
order: 40
title: Reimbursement Management
summary: Review, approve and pay employee reimbursements, and set the rules and approval steps for them.
requires: [general.reimbursement, general.settings.reimbursement, general.approval-workflow.reimbursement, general.reimbursement.from-timesheet]
updated: 2026-12-21
---
Reimbursement Management is where HR, Finance and approvers handle the reimbursement requests that employees submit. It has three tabs: `Dashboard`, `Reimbursement Management` and `Settings`.

## Who uses this

Approvers, HR and Finance. You only see the tabs and buttons your access allows. If something is missing, ask an administrator. Creating reimbursements from timesheets needs its own permission, `Reimbursement - Create from timesheets`.

## Before you start

- Before creating from timesheets: set a `Daily rate` under `Timesheet to Reimbursement`, make sure the entries are `Approved`, and check that each receiver has a bank account in the employee data.
- Employees submit their own requests in `My Workspace` › `Reimbursement` (see [[my-reimbursement]]).
- The approval steps must exist in `Settings` › `Approval Workflow`. See [[approval-workflows]].

## Step by step

### Find documents

1. Open `Reimbursement Management` › `Reimbursement Management`.
2. Read the cards. Click `Waiting for You` or `Awaiting Payment` to filter the list; click again to clear.
3. Choose a `Month`, or use the filter icons in the table header. Click `Reset Filter` to start again.
4. The list is brief: `Document` (number and request date), `Description`, `Requester`, `Amount`, `Status`, `Log Date` and `Actions`. `Log Date` shows when the document was created, and the date, time and person of its latest approval (`Not yet` if nobody has approved it). Open the document for its items, `IO`, approvers and approval trail.

### Approve or reject

1. Open the document.
2. Check the items, receipts and supporting link under `Reimbursement Item Details`.
3. If it is your turn, click `Approve & Sign` (`Approve` if your step is `Approve, not printed`, or `Mark as reviewed` if it is `Review only`), or click `Reject`, write the reason (at least 5 characters) and click `Confirm Rejection`.
4. The `Approval Trail` shows every step, who acted and when, including review steps.

### Confirm the transfer (Accounting, Cashier)

1. When a reimbursement is fully approved and your step is `Mark transfer done`, it appears in `My Approvals` and you get a notification.
2. Open the document and send the money.
3. Under `Transfer`, add a note or transfer reference if you like and click `Mark transfer as done`.
4. If another person has a `Mark transfer done` step after yours, it is their turn now. When the last one confirms, the document becomes `Paid` and the requester is told.

### Record the payment

1. Open an approved document that shows `Awaiting payment`.
2. Under `Record payment`, enter `Paid on` and a `Transfer reference`. Add a note if needed.
3. Click `Mark as paid`. The document shows `Paid` with the date.

> [!WARNING]
> If the reimbursement is already in a payroll period, it is paid with salary. Record a payment here only if it was also paid separately.

### Create, import and export

- `New RB` creates a document on behalf of an employee. You can choose any `Request Date`, in the past or in the future.
- `Import RB` loads many documents from a file template.
- `Monthly Export` downloads the filtered list (current month without a date range). A document can be printed with `Print Form`.

### Delete a document

Open the document and click `Delete`, then give a reason. Deleted documents stay visible under the `Deleted` status filter. Deleting needs special access.

### Set up reimbursement (Settings)

Each item is charged to an Object: `Office`, `Project` or `Support` ticket. The Object decides who approves, which fund is checked and which `IO` the money comes from. Reimbursement always uses Objects; there is no switch to turn this off.

The `Settings` tab is split into six sections, listed in a small sidebar on the left. Click the `?` icon beside a section for an explanation and a recommended value. `Use recommended` only fills fields; nothing is saved until you save.

1. `Branch`: for each office fill in the `IO` and the responsible role or person. Turn `Fund active` on and enter a monthly amount only for offices that have a fund. Click `Save offices`. `Setup checklist` below the table shows what is still missing.
2. `Project`: choose who approves (`Project Admin`, `Project Manager`), the order, and `Who can charge to a project`. Set `Project Admin replacement` and `Project Manager replacement`: a named person, or anyone with a role. Click `Save`.
3. `Support`: choose whether the `Ticket Lead` and the `Support Manager` approve, `Who can charge to a ticket`, and the `Ticket Lead replacement`. Click `Save`.
4. `Funds & Exceptions`: choose `Warn` or `Block` for each Object and click `Save`. Below that, add allocations for a project, a `Support contract` or a single ticket with `Add allocation`, and set a different access rule for one project or ticket with `Save exception`. For a project or contract, `Amount comes from` can be `Plan Cost (read only)`: pick a cost line and the amount follows that Plan Cost.
5. `Approval Workflow`: at the top choose what the reviewers from each Object do (`Approve & sign`, `Approve, not printed` or `Review only`). Below, add or arrange your steps and set `Signs as`, `Can do`, `Employee` and `Used for` on each. For example: GA Approver and Direksi with `Approve & sign` used for `Branch`, then Accounting and Cashier with `Mark transfer done`. Click `Save Workflow`.
6. `Rules`: set the limits, receipt age, closed period behaviour and required fields, then click `Save Settings`. A rule set to flag only highlights the document; block refuses it. A value of 0 means no limit.

The `Rules` tab also has `Timesheet to Reimbursement`. It stores who receives the money and how paid days are counted: `Pay to`, `Coordinator`, `Daily rate` for Project, Non Project and Office, `Paid presence`, `Minimum hours for one day` and `Count non-working days`. These values are saved with `Save Settings`. See `Create reimbursements from timesheets` below.

`Project`, `Support` and the fund policies in `Funds & Exceptions` are saved together: `Save` on any of the three saves all three. After a save the page opens on the tab you were using. Every save asks for confirmation first; cancelling changes nothing.

### Create reimbursements from timesheets

1. On `Calendar` › `Timesheets`, choose `Create RB`. The button appears only for people with the `Reimbursement - Create from timesheets` permission (by default only the EC Administrator).
2. Step 1 of 2: the list shows the entries that can be paid, newest first, from all dates. Narrow it with `Search`, `Employee`, `Project`, `Type`, `Show` and `Period` (the last twelve reporting periods, 21 to 20, or `Custom range` with `From` and `To`). The list changes as soon as you change a filter. `Reset filters` clears them.
3. Tick the entries to pay. The box in the table header ticks every entry that matches the filters, including those on other pages. The bar below shows the number of entries, the paid days and an estimate. Entries you ticked stay ticked when you change filters, and the bar says how many are hidden.
4. Choose `Review and create`.
5. Step 2 of 2: check each row: `Employee`, `Charged to`, `Paid to` with the masked account, `Receipt No.`, `Days`, `Rate` and `Total`. Point at the number of days to see the dates. Clear the rows you do not want to pay now, or choose `Back to the entry list`; your selection is kept.
6. Fill in what is asked below the table: `Office (branch) to charge`, `Supporting document link`, `Fund category`, the person for an approval step, and a reason if the amount exceeds the remaining fund.
7. Tick `I have checked the days, amounts and receivers`, then `Create Reimbursement`. The new document numbers are shown, and the documents follow the normal approval steps.

### Void an approved document

1. Open an approved document that is not paid. If it was paid, click `Reverse payment` first.
2. Under `Void`, write the reason (at least 10 characters) and click `Void document`.
3. The document shows `Void` and the fund it used goes back.

## Rules to know

- The request date is fixed to today for documents employees submit in `My Reimbursement`. `New RB` accepts any date, past or future. A closed reporting period can still refuse a date, depending on `Closed reporting period` in the `Rules` tab. The receipt date (the start date of an item) can never be after today or after the request date, even when the request date is in the future.
- Every new reimbursement uses Objects. Older documents that were submitted with a `Branch` keep that form and their original flow.
- The requester cannot choose or type the `IO`. It is taken from the Object of each item: the `IO` of the office in Settings, the IO Number of the project, or the IO Number of the support contract the ticket belongs to. An Object without an IO does not block submission.
- The IO of an item is fixed when the document is submitted. Changing an office IO later, or editing the document, does not change it.
- Approvers are assigned automatically at submission and do not change afterwards. Project items go to the `Project Admin` and `Project Manager`, support items to the `Ticket Lead` (and the `Support Manager` if on), office items to the office's responsible person. These steps come first, then the steps in `Approval Workflow`.
- Who can charge: with `Team`, the project lead, delivery manager and members, or the ticket lead and members. A ticket team also includes the Delivery Support team of its contract (delivery owner, support manager, co PM, support admin and additional managers) and the people assigned to its activity. Holders of `Reimbursement - Charge any project or ticket` in Menu Access (by default only the EC Administrator) can choose any project and ticket; their documents are approved like any other. With `Lead only`, just the lead. Office is not restricted. The rule applies to the document owner, also when HR creates the document. A project or ticket the requester may not use is not offered in the search. An exception replaces the default for that one project or ticket.
- The same person is asked only once.
- An approver assigned from an Object keeps access to that document after deciding, also without any reimbursement menu.
- The management list shows only documents still waiting by default. Approved and rejected documents appear through their card or the `Status` filter.
- When the requester holds a role on the Object, or the role is empty, the step goes to its replacement. Without a replacement the step is skipped and recorded, except the `Project Manager` step: it is never skipped, so the submission is refused until a `Manager replacement` is set.
- A requester can never approve an Object step of their own document, also as a holder of a replacement role.
- Only a project assignment that is valid today counts as Project Admin or Project Manager. A `Project Manager` assignment comes before a `Lead` assignment.
- After submission the Object (office, project or ticket) of a document cannot be changed by editing. Amounts and descriptions can still be corrected. To change the Object, reject or delete the document and submit a new one.
- Submitting is refused, with the reason, when a project is closed, an approver is inactive, a project or ticket has no approver and no fallback, or an office has no responsible person.
- A fund decreases only when the document is fully approved, not at submission.
- A document that uses Objects shows a `Budget check` panel, so you see what is left if you approve. Red means below zero (`Over the fund`); under `Block` the last approval is refused. The requester does not see it.
- Remaining fund = allocation minus approved documents, checked again just before the last approval.
- An Object without a fund (office with `Fund active` off, project or ticket without an allocation) is not checked but still goes through approval.
- Office funds are monthly. Project and ticket allocations have no end date. An allocation with no category covers every category without its own.
- With `Warn`, an amount above the remaining fund can still be submitted with a reason (at least 10 characters); reviewers see it and the document is marked `Over fund allocation`. With `Block`, it is refused.
- An allocation cannot be lower than what approved documents already used.
- One plan cost line can fund only one allocation.
- A new office monthly amount applies to the current month and later months. Each change is written to the application log.
- A category is only a label, such as Transport. The requester sees `Fund category` only when the project or ticket has an allocation with a category.
- Only a user who can record payments can void, and only an approved, unpaid document. Voiding needs a reason and cannot be undone here.
- An allocation that follows the project plan uses the released amount of the chosen cost line (or its budget) and updates by itself. It never changes the plan. If the line is removed, the last amount stays. A single ticket has no Plan Cost, so type its amount.
- A ticket uses its own allocation when it has one. Otherwise it uses the allocation of its Delivery Support contract, shared by all tickets of that contract. If a ticket is recorded in more than one funded contract, the newest one is used. Allocate per contract by default.
- A document gets the reviewers from its Objects first, then every active step that has at least one of its Object types ticked under `Used for`. A document that mixes `Branch` and `Project` items gets the steps of both. Do not add project, ticket or office approvers as steps: they are assigned from the Object.
- `Approve & sign` steps need the person's signature in the employee master data, and each one gets a signature box on the form, the detail page, the printed document and the Excel export. `Approve, not printed` steps approve or reject like any approver, but need no signature and get no box; the requester still sees them in the approval trail. `Review only` steps need no signature and get no box.
- `Signs as` is the title of the signature box. `Direksi` is shown as `Approver`.
- If an `Approve & sign` step has several employees, the person creating the reimbursement must choose who signs, and only that person is asked. The requester is not offered as their own signer unless self-approval is on.
- `Mark transfer done` steps always run last, after the document is fully approved. They do not delay the approval or the fund deduction. The requester cannot confirm their own transfer.
- `Mark as paid` by Finance still works and closes any transfer step that is still waiting. `Reverse payment` opens those steps again. Voiding closes them.
- The requester sees the signing steps and the transfer steps. They do not see `Review only` steps unless one rejected the document; while one is waiting they read `Being reviewed`. HR and approvers see every step.
- A step added later and applied to documents in progress goes only to documents whose Object is ticked under `Used for`. It is placed after the steps they already have and before their `Mark transfer done` steps.
- The printed document shows `No`, `Date` and `Currency` at the top, then the items in the columns `Description` (with the receipt date under it), `IO`, `Receipt No.` and `Amount`. The signature boxes fill the width of the page in equal sizes (at most four in a row), and `Last approved` shows the date of the latest approval. It does not show the supporting link or the status. The Excel export uses the same columns.
- In the `Rules` tab, under `Printed Document`, you set the `Document title`, the `Company name`, whether the `Company line shows` that name or the branch name, the `Paper size` (A4, A5, F4, Letter or Legal) and `Correct capital letters automatically`. With the correction on, the title and company name print in capitals and the claim title and item descriptions start with a capital letter; with it off, everything prints as typed.
- The requester's signature is taken from the employee master data when the document is submitted. If it was not uploaded yet, it is added the next time the document is printed after the upload.
- In `Timesheet to Reimbursement`, `Coordinator` is required when `Pay to` is `One coordinator`, and must be an active employee. A `Daily rate` is empty or at least 1; an empty rate means that type is not paid. `Minimum hours for one day` is between 0 and 16.

### Counting days from timesheets

- Only `Approved` entries of type Project, Non Project and Office with a filled `Daily rate` are counted. Support entries go through Claim Mandays.
- One date is paid once per employee, however many entries it has. When a date has several projects, it counts for the one with the most hours.
- `Paid presence`, `Minimum hours for one day` (hours of the same date are added together) and `Count non-working days` (weekends and holidays) decide which dates count.
- `Receipt No.` is `P` followed by the number of days, and the total is days times the daily rate.
- Ticking one entry ticks every payable entry of the same employee on the same date, because a date is paid once.
- The list holds the newest 5,000 entries that are `Approved` or `Submitted` and not yet in a reimbursement, and at most 2,000 can be chosen at a time. The warnings in step 2 cover a missing bank account, a receiver not allowed to charge to the project, dates older than the receipt age limit, and the item and total limits per document.
- With `Pay to` set to `Each employee` there is one document per employee per project or type. With `One coordinator` there is one document per project or type, with one row per employee, and the coordinator is the requester.
- All chosen documents are created together. If one is refused, none is created.
- An entry can be in one reimbursement only, and a date is not paid again. The entries are released when the document is rejected, voided or deleted before it is paid. A paid document that is deleted keeps them.
- When the fund of a project is split into categories, choose the `Fund category` of that project before creating. It is filled in for you when there is only one. The choice is needed only for the rows you tick.
- At most 50 documents are created at a time. A document that is on a payslip keeps its entries even after it is voided; a payroll period that is still open releases them once it is calculated again. A voided document is not added to a payslip.
- A document created from timesheets cannot be edited, including its amounts. Reject or delete it and create it again.
- A `One coordinator` document that lists other employees is never added to a payslip. Pay it by transfer with `Record payment`.

## What happens next

Approved documents wait for payment. If [[payroll]] includes approved reimbursements, they are paid with salary.

## Common questions

**Why can't I approve a document?** Only the person whose step is current can act. The page shows the current step.

**Do rule changes affect existing documents?** Rule changes apply to new requests. Documents already in progress keep their steps.

**Why is a timesheet entry missing from `Create RB`?** Entries already in a reimbursement, and `Draft` or `Rejected` entries, are not listed. For any other entry set `Show` to `Cannot be paid`: each one says why, for example `Not approved yet` or `Support: use Claim Mandays`.

**A timesheet reimbursement has a wrong amount. Can I change it?** No. Reject or delete the document, fix the timesheet data or the rate, then create it again.

## Related topics

- [[my-reimbursement]]
- [[approval-workflows]]
- [[payroll]]
- [[my-approvals]]

<!-- sources: routes/hr-general.php, app/Http/Controllers/HR_General/ReimbursementController.php, app/Http/Controllers/HR_General/ReimbursementSettingController.php, resources/views/hr-general/reimbursement/*.blade.php, app/Models/Reimbursement/ReimbursementRequest.php, app/Http/Controllers/HR_General/TimesheetReimbursementController.php, app/Services/Reimbursement/TimesheetReimbursementService.php, app/Services/Payroll/PayrollEngine.php -->
