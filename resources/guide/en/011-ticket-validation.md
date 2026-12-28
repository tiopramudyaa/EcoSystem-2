---
key: ticket-validation
chapter: work-service
order: 11
title: Ticket Validation
summary: Review new customer requests, check the AI analysis, classify them, and approve them into tickets or reject them with a reason.
requires: [tickets.staging]
updated: 2026-12-21
---
Ticket Validation is the front door for customer requests. A request that arrives by email or from the customer portal waits here until a person decides whether it becomes a real ticket.

## Who uses this

Administrators and the roles that review incoming requests, such as Helpdesk, Delivery Support Head, Delivery RPMO Head and Delivery Support Manager. You see the page only if your role has the `Ticket Validation` menu. The number next to the menu shows how many requests are waiting.

## Before you start

- A request may contain customer credential information. Use it only for the work and never copy it into chat, notes, email or other documents.
- Approving creates a ticket and notifies people. Rejecting tells the customer. Read the request before you decide.
- The AI analysis is a help, not a requirement. If it fails, you can still approve or reject.

## Step by step

### Find a request

![The Ticket Validation list with the status cards and one pending request](images/guide/ticket-validation-list.png)

*Screenshot with sample data.*

1. Open `Ticket Validation`. The cards show `Pending`, `Approved` and `Rejected`.
2. The list shows the sender, subject, `Priority`, `Channel`, `Status` and `Submit Date`. Use the status filter (`Pending Validation`, `All Status`, `Approved`, `Rejected`) and `Refresh` to update the list.
3. Select a request to open `Incoming Ticket Details`.

A direct link to a request, such as the one in the helpdesk WhatsApp message, opens this page with that request already open. If you are not signed in, you sign in first and then land on it. If the request was already approved or rejected, the link shows its details.

### Read and check the AI analysis

![The Incoming Ticket Details window with the classification fields and the Approve and Reject buttons](images/guide/ticket-validation.png)

*Screenshot with sample data.*

1. At the top you see `From`, `Date`, `Subject`, the `Description` and any `Attachments`.
2. The `AI Ticket Analyzer` runs when you open a request that has not been analysed yet, and prepares one analysis per request. Empty classification fields are filled in from it. It suggests a module and who could take it: the `Module Lead` or a certified consultant for that module, and a `Lead` based on the customer's earlier consultants. Steps for the first response are included. Treat it as a suggestion.
3. Use `Ask a question` under the analysis to ask follow-up questions, for example what the first step should be.
4. If the analysis failed, select `Re-analyze`. You can also fill in the classification yourself and select `Approve` without an analysis.
5. If the window says the analysis is hidden from you, it refers to the customer's stored credential notes. You need `Customer Credential` view access to see it. Ask your administrator.

### Classify and approve

1. Under `Ticket Classification` choose the `Type` and `Priority`. `Scale` is optional.
2. Choose the `Delivery Support` the ticket belongs to. It is required when the customer has delivery support items, and it must belong to that customer.
3. If the customer has end customers (for example a group whose requests all come from one service desk address), a `For customer` field appears. Choose the end customer the request is really for. When the request is for the parent company itself, choose the end customer that represents it, which usually has the same name.
4. Under `Additional Info` check `Name`, `No HP`, `Module(s)` and `Client`, and correct them when needed.
5. Select `Approve`. The request becomes a ticket, the customer and the team are notified, and a shared AI research chat for the ticket is prepared from the analysis when there is one.

### Reject a request

1. Select `Reject`.
2. Write the `Reason for Rejection` (up to 1000 characters). Be specific, because the customer is told.
3. Confirm. The request moves to the rejected list.

### Look at rejected requests

![The Rejected Tickets list with the rejection reasons](images/guide/ticket-validation-rejected.png)

*Screenshot with sample data.*

Select `View Rejected` (the badge shows how many). You can search by customer or description, read the `Rejection Reason`, and open `Detail`. Use `Back to Ticket Validation` to return.

## Rules to know

- Approving needs the `Action Validate` function and rejecting needs the `Action Reject` function in `Menu Access`. Having the page is not enough: without the function the request is refused, even if it is sent directly.
- `Type` and `Priority` are required to approve. The types are `Incident`, `Change Request`, `Service Request`, `EWA`, `RISE` and `Consult`. The priorities are `Very High`, `High`, `Medium` and `Low`. `Scale` is optional (`Simple`, `Medium` or `Complex`).
- `Approve` is refused only while an AI analysis is running, for at most 15 minutes. A failed analysis does not block it, and `Reject` never waits for it.
- Without an analysis, the shared AI research chat is created from the ticket details when someone first uses `Ask AI (Research)`.
- `Delivery Support` is required when the customer has any delivery support, and it must belong to that same customer.
- `For customer` is required when the customer has end customers, and it must be one of that customer's own end customers. There is no option to leave it empty. Customers without end customers do not show the field.
- The new ticket starts as `Open` and gets the next ticket number: the year and month (for example `2611`) followed by a running four-digit number.
- The SLA clock of an `Incident`, `Change Request` or `Consult` request starts when the customer sent it, not when you approve it. Time spent waiting in `Ticket Validation` therefore counts against the response target, so work through pending requests quickly.
- Rejecting needs a written reason of at most 1000 characters. The customer sees a portal notification that starts with the reason, and the rejection is synced to the customer portal.
- Approving also notifies the customer, the team and the Teams chat of the ticket.
- Once a request is approved or rejected it cannot be processed again, and its AI analysis and `Ask a question` are closed. A question can be at most 2000 characters.
- The content of the customer's email is cleaned before it becomes a message in the ticket. Scripts, forms, embedded frames and links that run code are removed. Fonts, colors, tables and pictures stay, and links open in a new tab. A message that was stored before this rule is cleaned again each time it is shown. A picture that cannot be retrieved shows `Image unavailable`.
- If the AI analysis mentions the customer's stored credential notes, only roles with `Customer Credential` view access can read it. Others classify the request by hand. The stored credential itself is only returned to roles that hold `View Customer Credential` (ticket page) or `View Credential` (customer page) in `Menu Access`; anyone else is refused.
- Some customers can only email addresses in their own company, so their requests reach a mailbox inside the customer's company instead of support@. Those emails are forwarded to `Ticket Validation` automatically and look like any other `Email` request. They keep their attachments (up to 25 MB per file) and the pictures inside the email. The customer does not get the automatic acknowledgement email for these requests.
- Forwarding from a customer mailbox is still being tested, so these emails are not checked for duplicates. Every forwarded email becomes its own request: the same email sent twice appears twice, and a reply to an email that is already a ticket appears as a new request instead of joining that ticket. Compare the `Subject` and `Date` with the requests and tickets you already have, and reject the extra copies with a reason such as "Duplicate of ticket 26120001".

## What happens next

An approved request appears in `Ticket` with its lead and team, and the customer is told. A rejected request stays in the rejected list with your reason, and the customer receives a notice that includes it.

## Common questions

**`Approve` says the AI analysis is still running.** Wait for it to finish or fail, then try again. If it is stuck, `Approve` works after 15 minutes.

**I cannot choose a Delivery Support.** The customer has none registered, so the field is optional, or you picked one that belongs to another customer.

**`Approve` says End Customer is required.** The customer has end customers. Choose one in `For customer`. If the field is still loading, wait a moment and try again.

**The list is empty but the number on the menu is not.** Select `Refresh` and check the status filter.

**I rejected a request by mistake.** A request that already has a decision cannot be processed again. Ask the customer to submit it again, or create the ticket from the `Ticket` page if your role allows it.

<!-- sources: routes/web.php, routes/api.php, app/Http/Controllers/StagingTicketController.php, app/Http/Controllers/InboundEmailController.php, app/Support/InboundEmailAttachments.php, app/Services/StagingTicketService.php, resources/views/staging/index.blade.php, resources/views/staging/rejected.blade.php -->
