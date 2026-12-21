---
key: ticket-teams-mention
chapter: work-service
order: 17
title: Mentions and replies in the ticket Teams chat
summary: What happens on the ticket when you @mention someone or reply to a message in the ticket group chat in Microsoft Teams.
requires: [tickets.inbox]
updated: 2026-11-27
---
When you @mention a colleague or reply to a specific message in the ticket group chat in Microsoft Teams, both are carried over to the ticket in EcoSystem. The message becomes an internal note that works the same as a note written on the ticket: a mention shows as a blue `@Name` and notifies that person, and a reply shows the quoted message above it.

## Who uses this

Everyone who discusses a ticket in its Teams group chat: consultants, ticket leads, ticket members, Module Leads, the Delivery Support team and helpdesk. What the chat is for is explained in [[ticket-teams-chat]].

## Before you start

- The ticket must have a Teams group chat, which is created when the ticket is validated.
- The person you mention must be a member of that chat.
- Mentions are matched by work email. A colleague gets a notification in EcoSystem only when the email of their Teams account matches the work email in their employee data.

## Step by step

### Mention someone

1. Open the ticket group chat in Teams.
2. Type `@` followed by the name of the colleague, and pick them from the list. To address everyone in the chat, pick `Everyone`.
3. Write the rest of your message and send it.
4. Within about a minute, the message appears on the ticket as an internal note under your name. The mentioned name shows as a blue `@Name`, written with the full name from the employee data.
5. The person you mentioned sees the notification `Your Name mentioned you in Ticket` in EcoSystem. Opening it takes them to the ticket at that note.

### Reply to a message

1. In the ticket group chat, hover over the message you want to answer, open `More options` and select `Reply`. The message appears as a quote above the box.
2. Write your reply and send it.
3. Within about a minute, the reply appears on the ticket as an internal note with a quote of the original message above it, the same as a reply written with `Reply` on the ticket. Clicking the quote scrolls to the original note.
4. The writer of the original message sees the notification `Your Name replied to your message` in EcoSystem.

## Rules to know

- A mention sends a notification in EcoSystem only to people linked to an employee by work email. Anyone else still shows as a blue `@Name` on the note, without a notification.
- `@Everyone` sends a mention notification to every chat member who is linked to an employee.
- If Teams splits a name into several mentions, for example `@Rani` `@Kusuma`, they are joined into one `@Rani Kusuma` on the ticket.
- You never get a notification for mentioning yourself or replying to your own message.
- A reply is linked to the original note only when the original is already on the same ticket. Otherwise, for example a message written before the ticket was synced, the reply shows a grey quote with the original writer and the first 200 characters, without a link and without a reply notification.
- A reply to a message that EcoSystem posted in the chat, such as an internal note, a customer message, a reply to the customer or a meeting card, is linked to that message on the ticket when EcoSystem recorded the posted message in Teams. The writer gets the reply notification only when they are an employee, so a reply to a customer message is linked without a notification.
- Messages that EcoSystem posted before this recording was available have no record, so replies to them show the grey quote.
- If someone is both mentioned and the writer of the quoted message, they get one mention notification, not two.
- Forwarding a message in Teams is not a reply. The forwarded message reaches the ticket as a normal note.
- Only messages from people are copied. A mention inside a card, a bot message or a message from the EC Support account is not carried over.
- Once the ticket is `Closed` or `Cancelled`, chat messages are no longer copied, so a mention written then sends no notification in EcoSystem.
- The other direction is not carried over yet. An @mention or a reply in an internal note written in EcoSystem reaches the chat as plain text, without a Teams notification or quote.

## What happens next

The mentioned colleague follows up from the notification, either on the ticket or in the Teams chat. Both end up in the ticket history.

## Common questions

**I was mentioned in Teams but got no notification in EcoSystem.** Check that the email of your Teams account is the same as your work email in your employee data. If they differ, ask your administrator to align them. The note still appears on the ticket.

**A name on the note is blue but nobody got a notification.** That person is not linked to an employee, for example a guest whose email is not in the employee data.

**My reply on the ticket has a grey quote instead of a link.** EcoSystem could not match the original message to a message on the ticket, for example a message from before the chat was synced, or an older message that EcoSystem posted before its Teams message was recorded. Your reply is still saved in full.

**I mentioned someone on the ticket in EcoSystem but they got nothing in Teams.** That direction is not carried over yet. The person still gets the mention notification in EcoSystem.

## Related topics

- [[ticket-teams-chat]]

<!-- sources: app/Services/Teams/TeamsInboundService.php, app/Services/Teams/TeamsMentionParser.php, app/Services/Teams/TeamsReplyParser.php, app/Http/Controllers/TicketMessageController.php, app/Services/Teams/TeamsOutboxService.php, app/Services/PowerAutomateService.php, resources/views/notifications/index.blade.php -->
