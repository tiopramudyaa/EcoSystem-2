---
key: offering-letter
chapter: human-capital
order: 40
title: Offering Letter
summary: Write, sign and send an offering letter, then create the employee when it is accepted.
requires: [general.offering-letter, general.recruitment.offers, general.recruitment.offers.settings]
updated: 2026-12-01
---
`Offering Letter` turns a candidate at the offer stage into a signed letter, sends it, and records the decision. Accepting creates the employee account.

## Who uses this

HR staff who prepare offers and manage compensation components.

## Before you start

- Open `Human Capital` › `Offering Letter`. It has two tabs: `Offering Letter Table` and `Offering Settings`.
- The signatory must be an employee whose signature is saved in their profile. Without it the letter cannot be signed.
- Set up the numbering and compensation components first in `Offering Settings` (see below).

## Step by step

### Write a letter

1. In `Offering Letter Table`, select `Add Offering Letter`.
2. Choose the `Letter Language` and check `Offer Date` and `Letter No.`.
3. Pick the candidate under `Candidate Data`. Only candidates at the `Offer` stage are listed, and picking one fills in name, email, phone and position. You can also enter the details by hand.
4. Fill in `Job Description`, `Benefits` and `Start Date`. The start date becomes the join date when the offer is accepted.
5. Under `Compensation`, choose the `Salary Type` (gross or nett) and enter an amount for each component. `Total Compensation` and the `Base Salary Percentage` update as you type.
6. Pick the `Signatory`, add `Notes` and select `Save`.

> [!NOTE]
> A base salary below the minimum percentage is flagged while you write, but it does not block saving.

### Sign, send and record the decision

1. Select the sign action on the row to sign with the signatory's saved signature. Status becomes `Signed`.
2. Download the PDF to check it.
3. Select `Send to candidate`, review the `Subject` and `Message`, tick the confirmation and send. Status becomes `Sent`.
4. When the candidate answers, select `Candidate accepted` or `Candidate rejected`.

The statuses are `Draft`, `Signed`, `Sent`, `Accepted` and `Rejected`. Only a letter that is signed can be sent.

### Accept and create the employee

1. Select `Candidate accepted` on the row. The `Offer Accepted - Create Employee` window opens. On a small screen, scroll inside the window; its title and the `Cancel` and `Accept & Create Employee` buttons stay in view.
2. Enter the `Employee ID (ECI)`, `Full Name`, `Login Email`, `Home Base` and `Default Password` (at least 8 characters, or select `Generate`).
3. Check the `Join Date`, filled from the letter's start date.
4. Select `Accept & Create Employee`.

The default password is emailed to the candidate with their username; it works only until they set their own.

### Export to Excel

1. In `Offering Letter Table`, open the `Excel` button.
2. Select `Export to Excel` and open the downloaded file.

### Offering Settings

Set the `Letter Number Format`, digits of the running number, `Signing City`, `Days to Respond` and the minimum base salary percentage. Add compensation components with their English names, whether they count as base salary or allowance, and an optional default.

## What happens next

The new employee appears in [[employee-data]] and in [[onboarding]], and the candidate becomes `Hired`.

## Rules to know

**Access**

- Viewing the menu lets you see the list, open the PDF and export to Excel. `Create` adds letters and imports from Excel. `Edit` is needed to edit, sign, send, accept and reject.

**Writing and sending**

- A letter needs a language, offer date, candidate name, position, start date, salary type, signatory name and signatory position, and a base salary above 0. A letter number can be used only once; leave it empty to take the next number.
- Only a letter without a decision can be edited. If a signed letter changes, its signature is removed and it must be signed again.
- Signing needs a signatory picked from the employee list who has a saved signature. Sending needs a signed letter that has a candidate email.

**Decision**

- `Candidate accepted` and `Candidate rejected` are available on any letter without a decision, including a `Draft` that was never signed or sent. Check the status before you choose.
- A decision is final. A rejection also sets the linked candidate to `Rejected`.

**Accepting**

- `Employee ID (ECI)` is required, at most 50 characters, and must not be used by another employee or username. It becomes the username.
- `Full Name` is required (at most 150 characters). `Login Email` must be a valid address that no other account uses.
- `Default Password` is required, 8 to 100 characters. `Home Base` and `Join Date` are required.
- The new employee is saved in the Internal employee group whatever `Home Base` you choose, including `Others`, although the note under the field says otherwise. Check the group in the employee master data.
- At the first sign-in with the default password, the person is emailed a link to set their own password.
- The amounts on the letter are copied to the employee's salary components. If that copy or the email fails, the account is still created and a warning tells you what to do by hand.

**Excel**

- `Excel` › `Export to Excel` downloads all letters. The filters in the table header are not applied to the file.
- An allowance column that no exported letter uses is left out. `Gaji Pokok` is always included. In a column that is included, `-` means 0.
- The first four columns, up to `Candidate Name`, stay visible while you scroll sideways.
- Only active compensation components are exported.
- `Import from Excel` updates a letter without a decision when its number matches, and leaves accepted or rejected letters unchanged. Download the import template when you need every component column.

**Settings**

- The `Letter Number Format` must contain `{seq}`. The base salary component cannot be deleted. A component used on a saved letter cannot be deleted; deactivate it instead.

## Common questions

**Why can't I sign?** Pick the signatory from the employee list and make sure they have a signature in their profile.

**What if the signatory has no signature?** The system tells you the signature is missing. Ask that person to add it in their profile, then sign the letter.

**Why is an allowance column missing from the Excel file?** None of the exported letters offers it. The import template still has every active component.

## Related topics

- [[recruitment]]
- [[onboarding]]
- [[contracts]]

<!-- sources: routes/hr-general.php, resources/views/hr-general/offering/index.blade.php, resources/views/hr-general/offering/components/offer-modal.blade.php, resources/views/hr-general/offering/settings.blade.php, app/Http/Controllers/HR_General/RecruitmentOfferController.php, app/Models/Recruitment/Offer.php -->
