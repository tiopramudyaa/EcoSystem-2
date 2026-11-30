---
key: organization-structure
chapter: human-capital
order: 160
title: Struktur Organisasi
summary: View the organization chart by department and, with edit access, adjust how the lines are drawn.
requires: [general.organization-structure]
updated: 2026-11-30
---
`Struktur Organisasi` shows the company organization chart. People with edit access can adjust the lines and positions shown in the chart.

## Who uses this

Anyone with **Human Capital › Struktur Organisasi** in their Menu Access can view the chart. Changing the layout needs the Edit permission on the same menu.

## Before you start

The chart is built from active employees and their reporting lines in Employee Data. Fix a wrong manager there first, because the chart follows the data.

## Step by step

1. Open **Human Capital › Struktur Organisasi**.
2. Use the **Departemen** selector to look at one department, or keep **Semua Departemen** to see everyone.
3. Cards are arranged in levels. A person's photo appears when their HR profile has one.
4. If you have edit access, click a line to select it. Click it twice to switch between solid and dashed. Click it three times to delete the relation. Use the reset button to return to the default layout.
5. The status next to the chart shows **Tersimpan** once your change is saved.

## What happens next

Layout changes are shared. Everyone who opens the same department sees the saved layout. Deleting a line hides the relation in the chart only, it does not change the reporting line in Employee Data.

## Rules to know

- Only active employees whose account is not blocked or flagged for deletion are included. External consultants are not part of the chart.
- A photo is served only for people who are in the chart, and only to users who can open this page.
- The layout is saved per department (or for the whole company). Saving checks a version number. If someone else saved first, your save is refused with a message to reload the chart, and nothing is overwritten.
- Layout offsets, custom relations, hidden lines and dashed lines are validated, and each list is limited to 10,000 entries.
- Choosing a department that does not exist sends you back to the full chart with an error.

## Common questions

**Why is someone missing from the chart?** They are not active, their account is blocked, or they are an external consultant.

**I cannot see the editing hints.** Your role has view access only.

<!-- sources: routes/hr-general.php, app/Http/Controllers/HR_General/OrganizationStructureController.php, app/Services/OrganizationStructure/OrganizationChart.php, app/Services/OrganizationStructure/ChartLayout.php, resources/views/hr-general/organization-structure/index.blade.php -->
