---
key: recruitment-performance
chapter: human-capital
order: 35
title: Kinerja Rekrutmen
summary: Read hiring, retention and turnover figures for the workforce in the Recruitment hub.
requires: [general.recruitment.performance]
updated: 2026-11-30
---
`Kinerja Rekrutmen` (Recruitment Performance) is a read-only report tab in the Recruitment hub. It reports hires, retention, turnover, resignations and tenure, using the same reporting rules as the ADM Kinerja Rekrutmen report.

## Who uses this

HR roles that have **Human Capital › Recruitment › Kinerja Rekrutmen** in their Menu Access.

## Before you start

The figures are read from the connected ADM headcount source. If that source is not set up for your installation, the page shows an unavailable message.

## Step by step

1. Open **Human Capital › Recruitment** and select the **Kinerja Rekrutmen** tab.
2. Read the sections: total workforce and recruitment performance, **Retention Ratio**, **Turnover**, the **Resignation List**, and **Tenure until today**.
3. To read the page in English, add `?rk_lang=en` to the address. The default language is Indonesian.

## What happens next

Nothing is saved or changed. The page is never cached, so reloading it reads the source again.

## Rules to know

- The report is read only. It cannot create or change candidates, jobs or employees.
- Interns are not counted. A few employee records and one termination record are excluded on purpose, following the ADM report.
- The reported years are fixed to 2023 until 2026 by the report itself.
- Only the English and Indonesian wording is supported. Any other `rk_lang` value falls back to Indonesian.
- If the ADM source cannot be reached, the page opens with an unavailable message and no figures.

## Common questions

**Why do these figures differ from Employee Data?** The report follows the ADM rules and source, not the live Employee Data list.

<!-- sources: routes/hr-general.php, app/Http/Controllers/HR_General/RecruitmentPerformanceController.php, app/Services/RecruitmentPerformanceReport.php, resources/views/hr-general/recruitment/performance.blade.php -->
