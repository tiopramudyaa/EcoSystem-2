---
key: internal-reference-letter
chapter: human-capital
order: 65
title: Reference Letter
summary: Issue and archive an employment reference letter for an internal employee.
requires: [general.letters.reference]
updated: 2026-12-01
---
Use **Human Capital › Reference Letter** to issue an employment reference for an internal employee.

## Who uses this

HR staff with access to **Reference Letter**. Use the **Create** permission to issue a letter.

## Before you start

Check the employee’s master data and confirm who will sign. Prepare any remarks about the employee’s work and the last working day, if applicable.

## Step by step

1. Open **Human Capital › Reference Letter**, then select **Create Document**.
2. Enter the document date and language. Leave **Reference no.** empty to use the outgoing-letter sequence.
3. Under **Recipient**, select the employee by name or ECI. Enter **Last working day** if it applies, add any remarks, and choose the signer.
4. Select **Generate & Archive PDF**. Use **View** or **PDF** in the archive to open or download the letter.

## Rules to know

- The picker includes current and former internal employees with master data. The form checks the recipient again when the letter is issued.
- The PDF uses the employee name, ECI, position, department and join date recorded when the letter was issued.
- The archive contains letters issued from this page. Menu access controls who can open the archive and its PDFs.
- The selected signer must be registered in **Document Identity › Signers**. The signing option uses that signer’s saved signature if available.

## What happens next

The letter is registered as an outgoing letter. Its archive entry shows the issued date and status.

## Common questions

**Where are reference letters for external consultants issued?** RPMO issues these from **RPMO › Reference Letter**, using the external consultant’s details.

<!-- sources: routes/hr-general.php, routes/hr-external.php, app/Http/Controllers/HR_General/ExternalDocumentController.php, app/Services/External/ExternalDocumentService.php, resources/views/rpmo/external/documents/index.blade.php -->
