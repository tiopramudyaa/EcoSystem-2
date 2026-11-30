---
key: cc-announcements
chapter: control-center
order: 30
title: Announcements
summary: Publish announcements in the employee popup and notification bell.
requires: [control-center.announcements]
updated: 2026-11-29
---
Use Announcements to share company notices with active HCM employees.

## Who uses this

EC Administrators and roles granted access to **Control Center › Announcements**. The role needs the corresponding Create, Edit or Delete permission to make changes.

## Before you start

Prepare the title, message and display period in Jakarta time.

## Step by step

1. Open **Control Center › Announcements**.
2. Select **Create announcement**. Fill in **Title** and **Message**.
3. Choose the display period and enter the popup duration in seconds. To keep the popup open for manual closing, enter **0**.
4. Select **Active** to enable publishing, then select **Save**.
5. To change a notice, select **Edit announcement**. Clear **Active** to pause it. Select **Delete** and confirm to remove it.

## What happens next

Employees see the notice in a popup when they open HCM during the display period. The bell and Notifications page record one notification per employee. Several pending notices share one popup, and the longest duration controls the timer.

## Rules to know

- The title and plain-text message are required. They can contain up to 255 and 16,000 characters respectively.
- The start and end are optional. A blank start enables immediate publishing, and a blank end leaves the notice open indefinitely. The end must be at or after the start.
- Popup duration must be a whole number between 0 and 2,147,483 seconds.
- Recipients need both an active employee record and an active HCM account. Customer accounts are excluded.
- Closing the popup saves that choice separately from the notification's read status.

## Common questions

**Will editing the announcement open it again for people who closed it?** Their dismissal is saved. Create a new notice when employees need to see an update as a new popup.

**What happens to the notification after a notice expires or is deleted?** The notification remains in the employee's history.

<!-- sources: routes/web.php, app/Http/Controllers/Admin/AnnouncementController.php, app/Services/AnnouncementDeliveryService.php, resources/views/admin/announcements/index.blade.php -->
