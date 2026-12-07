---
key: dl-project-manager-access
chapter: delivery
order: 10
title: "Project: Project Manager access"
summary: What the Project Manager of a delivery project can see and change on their own projects, even without the Project menu in their role.
requires: [delivery.project]
updated: 2026-12-08
---
The person who has the role `Project Manager` in `Team Members` of a project gets access to that project in `Delivery` › `Project`, even when their own role in Menu Access does not include the menu. This topic explains what that access covers.

## Who uses this

Project managers of delivery projects, and the project heads and administrators who add them to `Team Members`.

## Before you start

- Access comes only from `Team Members` of the project. Someone with a project role such as `Lead` or `Co Project Manager` does not get it.
- If your role in Menu Access already gives you `Delivery` › `Project`, nothing is taken away: this access only adds.

## Step by step

### Make someone the project manager

1. A person who may manage `Team Members` opens the project and chooses `Add Team Member`, or changes the role of an existing row.
2. Choose the role `Project Manager` and save. Leave the end date empty, or set it to the last day of their assignment. The person can open the project on their next page load once the start date is reached.

### Work as project manager

1. Open `Delivery` › `Project`. Without the menu in your role, the list shows only the projects you manage.
2. Click a project. Every section is shown.
3. Edit the sections you are allowed to change, listed below. Sections you may only view show no pencil icon and no `Add` button.

## Rules to know

- The access counts only on the projects where you are `Project Manager`. Other projects do not appear in your list and cannot be opened from a link.
- A project manager saved on older projects before `Team Members` existed counts too, unless that person already has another row in `Team Members` of the project.
- View only: `General Information`, `Delivery Data`, `Delivery Information` (including `Term Of Payment`), `Team Members` and `Plan Cost`.
- View and change: `Location Information`, `Project Documents` (including `Create Folder`), `Stakeholders`, `Issues`, `Risks`, `WRICEF` and `Project Planning` (phases, activities, import and reset).
- Not included: `Add New`, `Import Excel`, `Close Project`, `Reopen Project` and `Delete Project`.
- `Export Excel` offers only `Project List`, and the file holds only your projects. `Project Revenue` and `Invoiced Terms of Payment` cover every project, so they are not offered.
- The `Issues` and `Planning` tabs are limited in the same way: you see only the issues and plannings of your projects.
- The access follows `Team Members` at once. When the role is changed or the row is removed, it ends on the next page load.
- The `Period` of the row must be running: its start date is empty or today or earlier, and its end date is empty (`Present`) or today or later. The access starts on the start date and ends after the end date.
- A closed project stays read only for everyone, project managers included.

## What happens next

Changes you make are saved to the project like any other edit and refresh its `Last Update`.

## Common questions

**I am the project manager but cannot open the project.** Check that you have the role `Project Manager` in `Team Members` of that project. `Co Project Manager` does not count. Also check that today is inside the `Period` of that row.

**I cannot change `Team Members` or `Plan Cost`.** That is intended. These sections are view only for project managers. Ask the project head.

**I cannot change anything on the project.** It is probably closed. Only people with `Close / Reopen Project` in their role can reopen it.

<!-- sources: app/Support/ProjectManagerAccess.php, app/Http/Middleware/CheckMenuAccess.php, app/Http/Middleware/CheckMenuOrProjectOwner.php, app/Http/Middleware/ShareMenuPermissions.php, app/Http/Middleware/EnsureProjectNotClosed.php, app/Http/Controllers/DeliveryProjectController.php (index, export, listableProjectIds), app/Http/Controllers/DeliveryProjectIssueController.php (index), app/Http/Controllers/DeliveryProjectPlanningController.php (index), routes/web.php, resources/views/delivery/project/projects/show.blade.php, resources/views/delivery/project/projects/index.blade.php -->
