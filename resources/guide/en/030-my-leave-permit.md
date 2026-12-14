---
key: my-leave-permit
chapter: my-workspace
order: 30
title: My Leave & Permit
summary: Check your leave and permit quotas, apply for leave, and follow or edit your applications.
requires: [ess.my_leave_permit]
updated: 2026-12-14
---
`My Leave & Permit` shows how much leave and permit quota you have, lets you apply for it, and keeps the history of your applications.

## Who uses this

Every employee who has the `My Leave & Permit` menu. HR reviews the applications.

## Before you start

- Know the leave type, the dates and the reason.
- Some types need an attachment, such as a doctor's note. Prepare a PDF, JPG, PNG or DOC file of up to 1 MB.
- For annual, marriage, unpaid and sick leave and the family permits (CAS, CIM, CKM, CKA, CMA), agree with a colleague first on who will cover your work. You name that person in the form.
- Plan ahead: these types should be requested at least 30 days before they start. When that is not possible, for example sickness or a death in the family, send it as short notice or an urgent case.

## Step by step

### Check your quota

1. Open `My Leave & Permit` from the sidebar.
2. Pick the `Year` at the top if you need another year.
3. Read the cards `Total Quota Allocated`, `Quota Used (Approved)`, `Pending Approvals` and `Remaining Quota`.
4. Read the table. For each `Leave / Permit Type` it shows the `Category`, the `Quota Rule` (`Annual Quota`, `Resets Monthly` or `Event-based`), and `Allocated`, `Used`, `Pending` and `Remaining`.

You see only the leave types available to you, for example types that apply to your gender.

### Apply for leave or permit

1. Select `Apply Leave / Permit`.
2. Choose the `Leave / Permit Type`. A hint shows your remaining quota for that type.
3. Choose `Full Day` or `Half-Day Leave (0.5 Day)`. For a half day, state whether you will continue working via WFH or not for the rest of the day.
4. Pick the `Start Date` and `End Date`. You cannot pick a date in the past.
5. If the form shows a notice box, read it. It tells you whether the request is on time, short notice or an urgent exception. For the last two, write the `Justification`.
6. If the form shows `Backup`, open the dropdown, search for your colleague by name or employee ID and choose them, then write the `Handover notes`. If no backup is needed and your supervisor agreed, choose `- No backup needed` at the top of the list instead; the handover notes are then not asked.
7. Write the `Reason`.
8. Upload an `Attachment` if the type requires it. The form marks it as required.
9. Select the submit button.

> [!IMPORTANT]
> The form blocks the application when the requested days are more than your remaining quota for that type.

### Advance notice and urgent cases

These types ask for notice, counted in calendar days from today to the first day of leave. The defaults are 30 and 14 days; HR can change them.

| When you start | What the form does |
| --- | --- |
| 30 days or more ahead | Goes through as normal. |
| 14 to 29 days ahead | Short notice. You can still send it, but you must write a justification. HR sees it. |
| Less than 14 days ahead | Greyed out in the calendar. To use these days, tick `This is an urgent case` (shown only when HR allows exceptions). Urgent exception. You must write a justification, and HR checks it on purpose before your supervisor sees the request. If HR has switched exceptions off, the form refuses it and you ask HR to log it for you. |

By default the notice and backup rules apply to CTH, CMN, CTU, CSK, CAS, CIM, CKM, CKA and CMA. Menstrual leave (CHD), maternity leave (CML) and miscarriage leave (CGK) have neither. HR can change this per type, so follow what the form asks for.

Sick leave and a death in the family usually start within 14 days. Tick `This is an urgent case` to open those dates, then write the justification.

### Follow your applications

1. Scroll to your application history.
2. Filter by status with the `All Statuses` list.
3. Read the `Status`: `Pending`, `Approved`, `Ask for Edit` or `Rejected`. A `Pending` request also shows which step it is at, and a flag when it was short notice or an urgent exception.
4. Select `View Details` to see the reason, HR notes and the activity log.

### Edit an application

1. Find an application that is `Pending` or `Ask for Edit`.
2. Select `Edit`, change the details and save. The title shows the application number.

## What happens next

Your request goes through two steps by default. First HR checks your leave balance and that the request is complete. Then your direct supervisor approves or declines it based on operational needs. You get a notification at each step. When the last step approves, you, your supervisor and your backup are notified, and the leave is recorded. Before the leave begins, hand your work over to your backup. `Approved` uses your quota. `Ask for Edit` means HR needs a change: read the `HR Notes / Feedback`, edit and resend it. `Rejected` closes the application; apply again if needed. `Cancelled / Dibatalkan` marks an application cancelled in HRM. It cannot be edited and uses no quota. See [[statuses-and-approvals]].

## Rules to know

- A backup is required for the types marked `Requires a backup`, unless the employee chooses `- No backup needed`, which tells the approvers that this was agreed with the supervisor. The backup must be an active colleague, not yourself, and not on a pending or approved leave in the same dates. Handover notes need at least 10 characters.
- Advance notice applies to the types marked `Requires advance notice`: 30 days or more is on time, 14 to 29 days is short notice, under 14 days is an urgent exception. Short notice and urgent exceptions need a justification (20 characters by default). Urgent exceptions can be switched off by HR.
- HR logging a request for an employee is never blocked by the notice or backup rules. The notice level is still recorded.
- Nobody can decide their own request. The approval steps are copied onto the request when it is sent, so a later change to the workflow does not affect it.
- An edit by the employee restarts the approval from the first step.

## Common questions

**A leave type I expect is not in the list.** It may be inactive or not available for your profile. Ask HR.

**Why can't I submit?** Check the dates, that the reason is filled, that the attachment is under 1 MB and that your quota is enough. For types with notice and backup rules also check the backup, the handover notes and, when the notice is short, the justification.

**The form says my backup is on leave.** A colleague who has a pending or approved leave in your dates cannot be your backup. Choose someone else.

**The form says my supervisor is not set.** The supervisor step needs your Direct Supervision in your employee data. Ask HR to fill it in.

**Can I change my request after sending it?** While it is `Pending` or `Ask for Edit`, yes. Saving an edit starts the approval again from the first step.

## Related topics

- [[statuses-and-approvals]]
- [[my-attendance]]
- [[my-calendar-timesheet]]

<!-- sources: routes/web.php, app/Http/Controllers/HR/LeavePermitController.php, resources/views/hr-general/leave-permit/my-leave-permit.blade.php, resources/views/hr-general/leave-permit/components/modal-apply.blade.php, resources/views/hr-general/leave-permit/components/modal-review.blade.php -->
