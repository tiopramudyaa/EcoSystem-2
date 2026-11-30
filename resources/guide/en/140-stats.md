---
key: stats
chapter: human-capital
order: 140
title: Stats
summary: See how the active workforce splits by division, grade, module and location.
requires: [general.stats]
updated: 2026-11-30
---
`Stats` shows the headcount of active employees as of today, split by division, grade, module and home base. It is read only.

## Who uses this

HR and management roles that have **Human Capital › Stats** in their Menu Access.

## Before you start

Nothing to prepare. The charts rely on the division, position and home base in Employee Data, the grade in the HR profile, and the module qualifications of each employee.

## Step by step

1. Open **Human Capital › Stats**.
2. **Stats 3 Divisi** shows how many people work in each of the three divisions, with the largest and smallest division highlighted.
3. **Grade per Divisi** lists the grades and the positions inside each division.
4. **Divisi Project & Operational per Module** shows how many people in Project & Operations hold each module qualification.
5. **Distribusi Lokasi** shows the home bases with the most people. Select a location to see who is in it.

## What happens next

Nothing is saved. Figures follow the data on the day you open the page.

## Rules to know

- The same rule as `HR KPI` decides who is counted: active, not blocked, started on or before today, and not an intern, system account, Superadmin or Commissioner.
- Each person is placed in one division group: Finance, HR & General, Business Development, or Project & Operations. Official divisions such as Business Support, Human Capital, Sales & Business Development, Operations and IT & Security map directly. Other values are matched by keywords in the division, department and position. People who match nothing are listed as **Belum Dipetakan**.
- A missing grade appears as **Belum Diisi**, and a missing home base as **Belum Diatur**.
- The module chart only covers Project & Operations. People in that division with no module qualification are reported separately as unmapped.
- **Distribusi Lokasi** shows at most the 12 largest home bases.

## Common questions

**Why is someone missing from a division?** Check their division, department and position in Employee Data. If none of them matches a known group, they appear under **Belum Dipetakan**.

<!-- sources: routes/hr-general.php, app/Http/Controllers/HR_General/WorkforceStatsController.php, app/Services/WorkforceStatsReport.php, app/Services/WorkforceData.php, resources/views/hr-general/stats/index.blade.php -->
