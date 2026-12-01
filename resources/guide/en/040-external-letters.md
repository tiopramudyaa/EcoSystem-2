---
key: external-letters
chapter: rpmo
order: 40
title: Consultant Letters
summary: Issue assignment letters for employees or consultants, and certificates and references for consultants.
requires: [general.external.assignment-letters, general.external.employment-certificates, general.external.reference-letters]
updated: 2026-12-01
---
The `RPMO` group contains `Assignment Letter`, `Employment Certificate` and `Reference Letter`. Use Assignment Letter for an internal employee or an external consultant. Each letter is archived as it was issued.

## Who uses this

HR and RPMO staff issue assignment letters. RPMO issues reference letters for external consultants. Each page has its own access, so you may see only some of them. The `Create Document` button appears only with the Create permission.

## Before you start

- Open `RPMO` and choose `Assignment Letter`, `Employment Certificate` or `Reference Letter`.
- The consultant should already exist, see [[external-consultants]]. If the letter refers to an engagement, create the contract first, see [[external-contracts]].
- The signer must be registered as a signer. Only the designated signers are offered; if one is not available the page shows a warning. Ask your administrator to register that person.

## Step by step

### Read the list

1. Open one of the three pages. The cards count `Available documents` and the letters of each type.
2. Search by consultant, consultant ID, letter number or contract.
3. Read the table: `Document`, `Recipient`, `External contract`, `Issued` and `Status`.
4. Use the PDF buttons to open or download a letter.

The list notes that each generated letter is automatically archived and registered as an outgoing letter. You can also find it in the register, see [[letter-templates]].

### Create a letter

1. Select `Create Document`.
2. Under `Document info`, choose the `Document type` (it is preselected from the page you opened), the `Document date` and the `Language`.
3. Leave `Reference no.` blank for automatic numbering from the outgoing-letter sequence, or type one.
4. Enter who the letter is `Addressed to` and the purpose. The purpose field changes per type: `Assignment / purpose`, `Purpose` or `Reference summary`.
5. Under `Recipient`, pick an employee or consultant by name or ECI. For an external consultant, choose `Related EXT contract` if you want to reference an engagement.
6. Under `Assignment & authorization`, enter the `Assignment location`, the `Assignment start` and `Assignment end`.
7. Choose the `Signer`. The signer position is filled in, and you can change what is printed under the signature.
8. Add an optional `Archive note`.
9. Select `Generate & Archive PDF`.

The PDF is generated and added to the list with a letter number and a status.

> [!IMPORTANT]
> Check the details before you generate. A letter that has been issued is archived as issued.

## What happens next

The letter appears in the list of its type and in the `Letter Register` as an outgoing letter. Open the PDF to print or send it.

## Rules to know

- Assignment Letter accepts active internal employees and external consultants. It needs an assignment, location, and valid start and end dates.
- Employment Certificate and Reference Letter in this group use external consultants. A related contract must belong to the selected consultant.
- Archive and PDF access follow the permission for each letter type.

## Common questions

**Where does HR issue an internal reference letter?** Open **Human Capital › Reference Letter**.

**Why is the signer list short?** Only designated signers can sign consultant letters.

## Related topics

- [[external-consultants]]
- [[external-contracts]]
- [[letter-templates]]

<!-- sources: routes/hr-external.php, app/Support/External/ExternalRules.php, config/hc_external.php, resources/views/rpmo/external/documents/index.blade.php, resources/views/rpmo/external/documents/components/list-table.blade.php, resources/views/rpmo/external/components/signer-warning.blade.php -->
