---
key: hr-kpi
chapter: human-capital
order: 130
title: HR KPI
summary: Read the workforce indicators for today: age, turnover, absenteeism, departments, status and gender.
requires: [general.hr-kpi]
updated: 2026-11-30
---
`HR KPI` is a read-only dashboard of workforce indicators calculated from HCM data as of today. It is not the same page as `KPI Evaluation`, which is where individual KPI scores are created and reviewed.

## Who uses this

HR and management roles that have **Human Capital › HR KPI** in their Menu Access. The page has no buttons that change data.

## Before you start

Nothing to prepare. The numbers come from Employee Data, the HR profile, Offboarding and approved Leave Permit applications, so they are only as complete as those records.

## Step by step

1. Open **Human Capital › HR KPI**.
2. Read the cards: **Employee Age Breakdown**, **Workforce Movement**, **Employee Turnover Rate**, **Employee Absenteeism Rate**, **Employee Department Breakdown**, **Employee Status** and **Employee Gender Split**.
3. Reload the page to see the latest figures. The page is never cached.

## What happens next

Nothing is saved or sent. If the data cannot be read, the page shows an unavailable message instead of numbers. Reload the page later, or ask an administrator to check the database connection.

## Rules to know

- **Who is counted as active:** employees whose account is not blocked or flagged for deletion, whose start date is today or earlier (or empty), and who are not departed. Interns, the System subgroup, and the positions Intern, Internship, Superadmin and Commissioner are left out.
- **Age:** worked out from the birth date. Records without a valid birth date are skipped. Ages are grouped by decade, with everyone under 30 in the first group and everyone 60 or older in the last.
- **Turnover rate:** departures from 1 January until today, divided by active employees plus those departures. A departure counts when its offboarding is completed, or when it is in progress and access has already been turned off.
- **Absenteeism rate:** approved leave and permit days from the 1st of the month until today, divided by active employees times the weekdays (Monday to Friday) so far this month. Leave that spans the month boundary is counted only for the part inside this month.
- **Departments:** every active employee is placed in one of three groups: Finance, HR & General, Business Development, or Project & Operations. Anyone whose division, department or position cannot be matched appears as **Belum Dipetakan**.
- **Employee Status** comes from the HR profile. Missing values appear as **Belum Diisi**.
- **Gender** is read from the employee record. Anything other than male or female is shown as **Lainnya**.

## Common questions

**Why does the headcount here differ from Master Employee?** HR KPI leaves out interns, system accounts and the positions listed above, and only counts people who have already started.

**Can I export these numbers?** Not from this page. Use `Laporan Karyawan` for a downloadable list.

<!-- sources: routes/hr-general.php, app/Http/Controllers/HR_General/HrKpiController.php, app/Services/HrKpiReport.php, app/Services/WorkforceData.php, resources/views/hr-general/hr-kpi/index.blade.php -->
