---
key: ticket-end-customer
chapter: work-service
order: 22
title: Edit End Customer
summary: Record which end customer a ticket is really for when the customer is a group, when creating a ticket, on the ticket page, or for many tickets at once.
requires: [ticket.edit-end-customer, ui.ticket.btn-create]
updated: 2026-12-03
---
Some customers are a group: one parent customer with several end customers under it. Their requests often come from one service desk address, so the ticket is recorded under the parent. The `End Customer` tells which company in the group the ticket is really for. It decides which customer credential the team sees and how tickets are counted per company in exports and reports.

## Who uses this

- People who create tickets with `Create Ticket` choose the end customer when they create one.
- People with the `Edit End Customer` function fill in or change it on existing tickets. By default these are EC Administrator, Delivery Support Head, Helpdesk and Delivery RPMO Head. Your administrator can change this in `Menu Access`.

## Before you start

- The end customers of a group are set up in `Business Partner`, by giving each end customer the group as its parent. If a company is missing from the list, ask the person who maintains customer data.
- When the work is for the parent company itself, choose the end customer that represents the parent. It usually has the same name as the parent.

## Step by step

### When creating a ticket

1. On `Ticket`, select `Create Ticket` and choose the `Customer`.
2. If that customer has end customers, an `End Customer` field appears. Choose the company the ticket is for.
3. Fill in the rest of the form and select `Create Ticket`.

### On the ticket page

1. Open the ticket. Under `Properties`, find `For End Customer`.
2. If it is not set yet, the field is highlighted and says it is not set. Open the list and choose the end customer.
3. The choice is saved immediately. You do not need `Save All`.

### For many tickets at once

1. On `Ticket`, select `Set End Customer`.
2. Under `Customer`, choose the group. The list shows how many of its tickets have no end customer.
3. `Show` lists the tickets `Without end customer`, or `All tickets of this customer` when you want to correct ones that are already filled in. Use `Search` for a ticket number or words from the description. Select a ticket number to open it in a new tab.
4. Tick the tickets that belong to the same company. The box in the header ticks every ticket on the page. Your ticks stay when you move between pages.
5. Under `End Customer for selected tickets`, choose the company and select `Apply to ... selected`.
6. A message tells how many tickets were updated and how many were skipped. Repeat for the next company.

## Rules to know

- The `End Customer` is required for every customer that has end customers: when approving in `Ticket Validation`, when creating a ticket, and when editing. It must be one of that customer's own end customers.
- A customer without end customers never has an `End Customer`, and the field does not appear.
- Once set, the end customer can be changed to another end customer of the same group, but it cannot be emptied.
- The end customer can be changed in any status, including `Closed` and `Cancelled`, so older tickets can be corrected for reporting.
- Changing it on the ticket page or with `Set End Customer` needs the `Edit End Customer` function. Without it you only see the value. Creating a ticket needs `Create Ticket`.
- `Set End Customer` changes at most 200 tickets at a time. A ticket whose customer is not the parent of the chosen end customer is skipped. Hidden tickets are not listed.
- Every change is recorded in the ticket's history, with who changed it and when.
- If you choose an end customer directly as the `Customer` when creating a ticket, the ticket is recorded under that company and has no `End Customer`.

## What happens next

The ticket list shows the end customer under the customer name. The ticket's `Customer Credential` uses the end customer's credential when one is set, and the ticket export includes the `End Customer` column.

## Common questions

**The `End Customer` field does not appear.** The customer has no end customers in `Business Partner`, or you do not have the `Edit End Customer` function. Without the function you only see the value.

**The company I need is not in the list.** It is not registered as an end customer of this group. Ask the person who maintains customer data to add it.

**A ticket was skipped in `Set End Customer`.** Its customer is not the group you chose, for example because it was recorded under another customer. Check the ticket and correct it there.

**Can I remove an end customer that was set by mistake?** You cannot empty it, but you can change it to the right end customer.

<!-- sources: app/Services/EndCustomerService.php, app/Http/Controllers/TicketEndCustomerController.php, app/Http/Controllers/TicketController.php, app/Http/Controllers/StagingTicketController.php, resources/views/ticket/index.blade.php, resources/views/ticket/show.blade.php, database/migrations/2026_12_03_000001_add_ticket_edit_end_customer_permission.php -->
