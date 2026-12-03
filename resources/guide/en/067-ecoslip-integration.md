---
key: ecoslip-integration
chapter: administration
order: 67
title: EcoSlip Integration
summary: Connect EcoSystem to EcoSlip, choose which datasets EcoSlip may receive, and watch delivery.
requires: ["@role:EC Administrator"]
updated: 2026-12-03
---
`EcoSlip Integration` controls how EcoSlip reads data from EcoSystem. You set the EcoSlip address, the secrets that protect the connection, and which datasets are shared. You can switch each dataset off on its own.

## Who uses this

Only people with the EC Administrator role. The page is `Settings` › `EcoSlip Integration`. Other roles do not see the link, and opening the address directly returns a "403" message.

## Before you start

- Get the `EcoSlip base URL` from the EcoSlip team. It must be a secure (HTTPS) address with no path, and it must resolve to a public address.
- Prepare one API token for each dataset and a webhook secret of at least 32 characters. Enter the same values in EcoSlip Settings.

## Step by step

1. Open `Settings` › `EcoSlip Integration`. The title bar shows whether delivery is on and how many datasets are shared.
2. Check `EcoSlip base URL` and enter the `Webhook secret` if you are setting it for the first time.
3. Under `Data shared with EcoSlip`, use the switch on each row (`Employee data`, `Attendance`, `Internal timesheets`) to share or stop sharing that dataset. Enter its `API token` only when you want to set or replace it. Leave it blank to keep the saved one.
4. Turn on `Automatic delivery` if EcoSlip should be notified when shared data changes.
5. Click `Save changes`.
6. Use `Send test webhook` to check that EcoSlip accepts the callback. Use `Copy` to copy the callback address.

## Rules to know

- Only the EC Administrator role can open, save, test or retry. Every other role gets "403".
- A dataset that is switched off is refused for EcoSlip with "This dataset is turned off in HCM." EcoSlip must still send a valid token to receive that message; a wrong token gets the normal "Invalid or missing service token." answer.
- A dataset that is switched off is skipped by the automatic delivery too, so EcoSlip is not notified about it.
- Datasets are shared by default. Settings saved before the switches existed keep sharing everything until you change them.
- Payroll, reimbursement and cash advance amounts are not shared with EcoSlip. The three datasets above are the only ones that can be turned on.
- `Automatic delivery` cannot be turned on until a webhook secret is saved.
- The webhook secret must be at least 32 characters. If you change the domain, the saved secret is dropped unless you tick `Reuse the saved webhook secret when changing the domain`. API tokens always stay.
- Every save creates a new settings version. If someone else saved first, you see "Settings were changed. Reload the page and try again." Reload and enter your changes again.
- Saving is limited to 10 times a minute and `Send test webhook` to 5 times a minute.
- Every save is written to the `Audit Log` with the old and new address, delivery state and dataset switches.

## What happens next

EcoSlip reads only the datasets that are on. The `Delivery history` table lists each notification with its `Status`: `Queued`, `Waiting to retry`, `Accepted by EcoSlip`, `Failed`, or `Superseded` (replaced because settings were saved again). A failed notification is tried again automatically up to 6 times. After that, `Retry` appears on the row if `Automatic delivery` is on.

## Common questions

**EcoSlip says the dataset is turned off.** Switch it on in the dataset row and click `Save changes`.

**Does switching a dataset off delete anything in EcoSlip?** No. HCM only stops serving and announcing it. Data EcoSlip already holds stays there.

**Why is `Send test webhook` greyed out?** No webhook secret is saved yet.

<!-- sources: routes/web.php, routes/api.php, app/Http/Controllers/EcoSlipIntegrationController.php, app/Support/EcoSlipIntegration.php, app/Console/Commands/SyncEcoSlipWebhook.php, resources/views/settings/ecoslip-integration.blade.php, resources/views/settings/index.blade.php -->
