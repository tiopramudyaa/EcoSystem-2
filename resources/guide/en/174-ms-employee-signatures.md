---
key: ms-employee-signatures
chapter: master
order: 25
title: Employee Signatures
summary: See who has a signature image, upload one for an employee, upload many at once by Eclectic ID, and remove a wrong one.
requires: [master.employee-signature, master.employee-signature.upload, master.employee-signature.bulk, master.employee-signature.delete]
updated: 2026-12-18
---
`Master` › `Employee Signatures` lists the active employees and the signature image each one has. The image is used when a timesheet is signed.

## Who uses this

Administrators, and any role given `Employee Signatures` in Menu Access. Each action has its own right: `Employee Signatures - Upload` for one employee, `Employee Signatures - Bulk Upload` for many files, and `Employee Signatures - Delete` for removing.

## Before you start

- Prepare PNG or JPG images of at most 1 MB each.
- For bulk upload, name every file after the Eclectic ID of its owner, for example `K22013.png`.
- Get the consent of each employee before you upload a signature for them.

## Step by step

### Upload one signature

1. Search the employee by name or Eclectic ID, or choose `Without signature` in the filter.
2. Select `Upload` (or `Replace`) and pick the image.
3. A window shows `Original` next to `Will be saved`. `Remove background` is ticked. Move `Sensitivity` until the background is gone and the whole signature is still there. If the automatic color is wrong, click the background on the `Original` image.
4. Select `Upload`, or `Cancel` to leave the current signature as it is. The button shows `Saving...` until the server answers. A notice at the top right says `Signature saved`, or gives the reason it failed.

### Upload many signatures

1. Select `Bulk upload` and pick up to 200 files.
2. Check the list. `New` and `Will replace` are uploaded. Files with an unknown Eclectic ID, an inactive employee, a size over 1 MB, or a second file for the same employee are skipped.
3. Leave `Remove background` ticked to clear the background of every file, or untick it to keep the images as they are.
4. Select `Upload`. Each row shows `Saved` or the reason it failed.

### Remove a signature

Select `Remove` on the row. The window shows the current signature. Select `Remove` to confirm.

## What happens next

The image appears on the employee's `My Profile` and in `Master` › `Employee`. On a timesheet form it is placed with `Generate signature` on `Timesheet Review`.

## Rules to know

- Uploading an image never signs a timesheet. Only the employee can sign `Prepared By`, and only the project approver can sign `Approved By`.
- Only PNG or JPG files are accepted, at most 1 MB. The file is checked and redrawn before it is saved.
- `Remove background` works best for dark ink on plain light paper. Lined paper, stamps and colored backgrounds do not come out clean; photograph the signature again on plain paper.
- An image that already has a transparent background is saved as it is.
- If the removal would erase almost the whole image, the file is not saved.
- Bulk upload has no preview for each file and uses `Sensitivity` 50. Check the pictures in the list afterwards.
- Only the result is kept. To get the background back, upload the original file again with `Remove background` unticked.
- A file that is not PNG or JPG, or is larger than 1 MB, is refused with a notice that names the file and the limit. If the server cannot process an image, the notice says nothing was saved.
- The list shows active employees only.
- Every upload and removal is recorded in the employee history with the person who did it. An upload for someone else is recorded as uploaded by an administrator.
- Replacing or removing an image does not change timesheets that were already signed.
- Images are kept in private storage and cannot be opened through a public link.
- At most 60 single uploads and 240 bulk files can be sent per minute.

## Common questions

**Can I import signatures from an Excel file?** No. Save each signature as an image named after the Eclectic ID and use `Bulk upload`.

**The button I expect is missing.** Your role does not have that right. Ask an administrator to tick it in Menu Access.

<!-- sources: routes/web.php, app/Http/Controllers/EmployeeSignatureController.php, app/Services/MasterSignatureService.php, app/Services/HrProfile/ImageSanitizer.php, resources/views/master/signature/index.blade.php, resources/views/master/employee/sections/signature.blade.php -->
