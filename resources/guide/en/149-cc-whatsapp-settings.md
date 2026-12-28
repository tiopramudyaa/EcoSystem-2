---
key: cc-whatsapp-settings
chapter: control-center
order: 28
title: WhatsApp Settings
summary: Connect Fonnte so WhatsApp groups are told about new requests waiting for validation and about customer email replies, each group with its own customers.
requires: [control-center.whatsapp]
updated: 2026-12-28
---
WhatsApp Settings connects EcoSystem to Fonnte, a WhatsApp gateway, which writes to one or more groups with a direct link to what needs follow up.

## Who uses this

Administrators, and any role given the `Control Center` › `WhatsApp Settings` menu in Menu Access. Group members only receive messages.

## Before you start

- Create a device in Fonnte and connect a WhatsApp number by scanning the QR code there. Fonnte is not an official WhatsApp service, so use a dedicated number.
- Add that number to every group that should receive messages, and have the device token ready. Treat it like a password.
- Links require signing in with permission to see the page; afterwards, even with the two-step code, you land there.

## Step by step

The top card has the switch `Send WhatsApp messages` and the marks `Token`, `Group`, `Customers` and `Message`.

1. Open `Control Center` › `WhatsApp Settings`.
2. In `Fonnte connection`, paste the token into `Fonnte token` and select `Save settings` on the bar at the bottom. A working device shows `Device connected`, with number, package, quota and expiry date.
3. In `Groups and customers`, select `Add group`, then `Choose from my groups`. If the group is missing, select `Sync from WhatsApp` once, or `Enter the group ID manually`.
4. Under `Customers for this group`, choose `Only these customers` or `All customers except these`, then tick the customers. A label such as `+6 end customers` shows how many come along.
5. Under `Messages this group receives`, tick `New requests`, `Customer replies`, or both. To get notified only about new emails, untick `Customer replies`.
6. Under `Message used by this group`, choose `Standard` (the `New ticket` and `Customer reply` messages) or `Caption Sinergi`.
7. To also send a picture of the email, tick `Attach a summary image of the email`. `Preview` shows a sample.
8. Repeat for each group. `Who gets what` shows what each group receives.
9. In `Messages`, edit `New ticket`, `Customer reply` and `Caption Sinergi`. You can use `Emoji`, `Insert {link}`, `Insert {ticket_number}`, `Insert {sinergi_link}`, `Insert {subject}`, `Reset to default` and `Preview`. To send Sinergi's Freshdesk link instead of the EcoSystem link, put `{sinergi_link}` where `{link}` was.
10. Optionally, in `Admin group (optional)`, choose or type a group for administrators; the trash button removes it.
11. Select `Save settings`, then `Send test` on each group, including the admin group, and check it.
12. Turn on `Send WhatsApp messages` and select `Save settings` again.

For example, groups A and B each take one customer, and group C uses `All customers except these` with both ticked (`Tick customers of other groups` does that).

Nothing changes until you select `Save settings`; `Discard` undoes your edits. `Recent messages` lists the latest 20 messages plus the `Failed` ones, with `Open`, `Refresh`, `Retry` and, when something failed, `Retry all failed`.

## Request details in the message

Besides `{link}` and `{ticket_number}`, a message can use `{subject}`, `{customer}`, `{sender}` and `{received_at}`. A line whose value is empty is left out. The subject and sender name are visible to everyone in the group and are cut at 150 characters (the subject in `Caption Sinergi` at 300). To send text only, clear `Attach a summary image of the email` on the group.

## What happens next

EcoSystem checks about once a minute and sends a message to each matching group, for the kinds that group has ticked:

- A new request waiting in `Ticket Validation`. If the message has `{link}`, it opens that request.
- A customer's reply by email on an existing ticket. If the message has `{link}`, it opens that ticket.

Links are sent without a link preview card, so the message shows no logo or page title, only the text and the clickable link.

Saving the settings, test messages and retries are recorded in the `Audit Log` under `WhatsApp Settings`. The token is never recorded.

## Rules to know

**Setup**

- Nothing is sent while the switch is off. It can only be turned on with a token, at least one group and customers set for every group. Both messages must have text (`{link}`, `{ticket_number}` and `{sinergi_link}` are optional, so a message may go without a link).
- Up to 20 groups, each listed once. A group ID ends in `@g.us`.
- Each message can be up to 2000 characters, line breaks and emojis included. Some emojis count as more than one.
- The token is up to 200 characters, stored encrypted and never shown again. Leave the field empty to keep it. Turn the integration off before using `Remove token`.

- `{ticket_number}` becomes the customer's ticket number, for example `35640`. It is read from the email title first (`[#35640]` or `#35640`), then from the email text (a line like `35640:2955722`, the number before the colon). If neither has one, the whole line that holds `{ticket_number}` is left out of the message. Test messages use the sample number 35640.
- `{subject}` becomes the ticket title (the email subject) on one line, up to 150 characters (300 in `Caption Sinergi`), with values near words such as password masked. If there is no title, the whole line that holds `{subject}` is left out. Test messages use a sample title.
- `Caption Sinergi` is one message for both new requests and customer replies, used only by groups that choose it under `Message used by this group`. It starts as `Dear Tim AMS,`, a request to check and follow up the ticket, the `{subject}` line, the `{sinergi_link}` line and thanks. Edit it in `Messages` and save; it cannot be empty and has the same 2000 character limit. Other groups keep `New ticket` and `Customer reply`, and so do groups saved before this choice existed. `Send test` sends the caption once for such a group.
- `{sinergi_link}` becomes `sinergilestari.freshdesk.com/a/tickets/` followed by that ticket number, only when the customer or end customer is Sinergi (customer code `SML`) or one of its end customers. For other customers, or when no number is found, it becomes the EcoSystem link instead; if the message also has `{link}`, the line with `{sinergi_link}` is left out. `Preview` and `Send test` always show the Sinergi form. Opening the link needs a Freshdesk account.

**Which events are sent**

- Each group chooses its kinds in `Messages this group receives`: `New requests` (a request waiting in `Ticket Validation`, from email or from the portal) and `Customer replies`. Both are ticked for a new group and for groups saved before this choice existed. At least one kind must stay ticked. A kind that is unticked is never queued for that group, and a message of that kind that was already waiting shows `Skipped` once you save.
- `Only these customers` needs at least one ticked customer. An event counts when its customer or end customer is ticked, or is an end customer of a ticked one.
- `All customers except these` takes everything else, including new customers and requests without a customer. With nothing ticked, the group receives everything.
- An event goes once to every matching group. If no group matches, nothing is sent.
- Only events after the integration is on, or after you save a new group or customer, are sent.
- An event older than 24 hours (by the date of the email or request) is never picked up, so imports or a long server stop cannot send old messages.
- An email reply counts only when the sender is recognised as a customer by company email, login, contact email or email domain. Portal replies without an email, replies by your team, internal notes, the first email of an approved ticket and deleted tickets send nothing.
- The group rule is checked again when sending, also after `Retry`. A message no longer covered, for a removed group, or for a request already approved or rejected shows `Skipped`.
- Messages that were waiting before the integration was turned off are skipped when it is turned on again.

**Summary image**

- Off for each group until ticked. It shows subject, sender, date, Cc, customer and about 24 lines of email text, without attachments or pictures.
- When quoted older messages are recognised and there is text above them, the rest is left out, so a forwarded email with a note shows only the note.
- Values near words such as password, PIN, OTP or token are masked, sometimes hiding harmless words. Masking is not a guarantee. The whole group can read the image without signing in and it passes through Fonnte, so do not tick it for a group that should not read the email.
- It needs a Fonnte Super, Advanced or Ultra package. If it cannot be created or sending fails twice, the text goes without it and the `Note` column says so.

**Sending and alerts**

- A refused message is retried after 1, 5, 15 and 60 minutes, then every 2 hours. After the fifteenth attempt (about 21 hours) it shows `Failed`.
- `Retry` and `Retry all failed` work only while the integration is on, also for old messages. `Retry all failed` asks first and leaves out admin alerts and `Interrupted while sending` ones, which you retry one by one. The list shows up to 200 failed messages. About 20 are sent per minute.
- Every EC Administrator is notified in the bell (and by push, if enabled) when a message has failed three times and is still waiting, when a message stops retrying (each at most every 6 hours), when the stored token cannot be read (daily), and about the package expiry below.
- The admin group, if set, also gets these alerts in Indonesian, except the unreadable token one. They use the same Fonnte device, so after an outage only the newest of each kind arrives; the bell does not wait. They show as `Admin alert` in `Recent messages`. A failing admin group raises no alert of its own, so check it with `Send test`.
- A reminder is sent one day before the Fonnte package expires (checked hourly from 08:00), or on the expiry day if missed, and another once it has expired. Nothing is checked while the integration is off.
- `Sent` means Fonnte accepted the message, not that WhatsApp delivered it.
- `Send test` sends the saved messages of the kinds that group receives (one or two) with `[TEST]` in front and example links (the admin group gets one fixed message), even while the integration is off. Save your changes first. `Send test` allows 5 uses per minute per person; past that you return to the page with a message to wait. `Sync from WhatsApp` (6 per minute) and the connection check (20 per minute) each have their own limit, so one does not use up another.
- Links start with the server's application address (`APP_URL`). The page warns you when that address only works on the server itself.
- The scheduled task `whatsapp:notify-helpdesk` appears in `Control Center` › `Schedule Monitor` as `WhatsApp Helpdesk Messages`, which alerts administrators after 15 minutes without a run. The expiry check appears as `WhatsApp Package Expiry Check`. No alert is possible if the whole scheduler has stopped.

## Common questions

**Nothing arrives.** Check the switch, `Device connected`, the note in `Recent messages`, `Who gets what` and the scheduled task.

**`Failed` with `Interrupted while sending`.** The server stopped mid send. Select `Retry` only if the message is not in the group.

<!-- sources: routes/web.php, routes/console.php, app/Http/Controllers/WhatsappSettingsController.php, app/Services/Whatsapp/HelpdeskWhatsappService.php, app/Services/Whatsapp/AdminAlert.php, app/Services/Whatsapp/AccountExpiryReminder.php, app/Services/Whatsapp/EmailCard.php, app/Services/Whatsapp/FonnteClient.php, app/Support/FonnteSettings.php, resources/views/admin/whatsapp-settings.blade.php -->
