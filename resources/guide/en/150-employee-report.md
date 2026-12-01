---
key: employee-report
chapter: human-capital
order: 150
title: Laporan Karyawan
summary: Filter current and past employees and download the result as an Excel file.
requires: [general.employee-report, general.employee-report.export]
updated: 2026-12-01
---
`Laporan Karyawan` is an employee list report. Filter it, read the result on screen, and export the same result to Excel.

## Who uses this

HR roles that have **Human Capital › Laporan Karyawan** in their Menu Access and can also view the Basic Data section of Employee Data. Downloading needs the separate **Export XLSX** permission.

## Before you start

Know which people you need (current, past or both) and the period you care about. The columns you see depend on what your role may view, so two people can see different columns for the same filter.

## Step by step

1. Open **Human Capital › Laporan Karyawan**.
2. Choose **Status Karyawan**: Current Employee, Past Employee, or Keduanya (both).
3. Narrow the list with the other filters: search text, month joined, join date range, end of service period, location (home base), position, and division or department.
4. Select **Tampilkan** to show the result under **Hasil Laporan**. Select **Reset** to clear the filters.
5. To download, select **Export XLSX**. The first sheet shows the same summary as the screen. Open the other sheets to see employee profile records for the same selection.

## What happens next

The result is only displayed, nothing is changed. The downloaded file is named `laporan_karyawan_` followed by the date and time. The page and the file are marked private and are never cached.

## Rules to know

- **Columns follow permissions.** Basic columns (status, employee ID, name, gender, birth, join date, leave date, division and department, position, home base) need Basic Data view. NIK / KTP, BPJS Ketenagakerjaan and BPJS Kesehatan need Identification view. Phone, work email, personal email and address need Address view. Account number needs Bank view. Status Kepegawaian needs HR Profile view. Alasan Keluar needs access to the Offboarding list. A column you may not view is left out of both the screen and the file.
- **Detail sheets follow section permissions.** Use ECI to match records to the summary. Sheets can include Basic Data, addresses, identification, family, education, qualifications, contracts, bank details, payments, HR Profile, compensation, salary components and attachment details. Contract salary and salary components are shown under their corresponding profile permissions. Attachments are listed by document details and filename. External consultants use their own section permissions, and engagement rates require separate access.
- **Export is its own permission.** Without it the **Export XLSX** button is hidden and the export request is refused.
- **Filter limits:** search text up to 150 characters, location and position up to 255 characters, up to 200 division or department choices. Dates must be real dates. Month joined is entered as year and month.
- If a date range is entered backwards (from later than until), the two dates are swapped automatically.
- A filter that fails these checks shows an error list instead of results. The export refuses invalid filters as well.
- When a former employee is shown, the leave date and reason come from the offboarding record.
- If the data cannot be read, the page shows an unavailable message.

## Common questions

**Why is a column I expected missing?** Your role does not have the permission for that section. Ask an administrator to adjust Menu Access.

**Does the export include more than what I see?** Yes. The summary matches the screen and the detail sheets include the profile sections your role can view.

<!-- sources: routes/hr-general.php, app/Http/Controllers/HR_General/EmployeeReportController.php, app/Services/EmployeeReport.php, app/Services/EmployeeReportDetails.php, app/Exports/EmployeeReportExport.php, resources/views/hr-general/employee-report/index.blade.php -->
