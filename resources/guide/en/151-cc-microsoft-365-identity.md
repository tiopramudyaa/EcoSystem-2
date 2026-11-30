---
key: cc-microsoft-365-identity
chapter: control-center
order: 28
title: Microsoft 365 Identity
summary: Connect the Microsoft 365 App Registration once, then keep HCM accounts in step with one Microsoft 365 security group.
requires: [control-center.microsoft-365]
updated: 2026-11-30
---
Use `Microsoft 365 Identity` to save the company App Registration and to keep HCM accounts in step with a Microsoft 365 security group. The same App Registration also drives `Sign in with Microsoft` on the sign-in page. How people use the sign-in button is described in the sign-in topic.

## Who uses this

EC Administrators, and roles that have **Control Center › Microsoft 365 Identity** in their Menu Access.

## Before you start

- An App Registration in Microsoft Entra with the delegated permission **User.Read** and the application permissions **User.Read.All** and **GroupMember.Read.All**, with admin consent granted.
- The `Web redirect URI` shown on the page added to that App Registration.
- The security group whose members are the people allowed to use HCM.
- At least one EC Administrator account that has a local password. It stays outside the sync and is your way back in.

## Step by step

1. Open **Control Center › Microsoft 365 Identity**.
2. Under **App Registration**, fill in **Directory (tenant) ID**, **Application (client) ID** and **Client secret value**. Tick **Enable Microsoft login and directory connection**, then select **Save App Registration**.
3. Select **Test connection**. It should show **Passed** next to **Last connection test**.
4. Under **Organization scope**, choose the **Entra security group** and the **Break-glass local administrator**, then select **Save scope**.
5. Select **Preview sync**. When the run finishes, reload the page and read the summary: how many people match, how many would be disabled or reactivated, and any conflicts.
6. When the preview looks right, select **Activate enforcement** under **Safe activation**.
7. After that HCM syncs by itself every 15 minutes. Select **Sync now** to run it at once, or **Pause** to stop enforcing.

## What happens next

Each sync reads the full membership of the group, including nested groups, and matches people to HCM accounts by their Microsoft ID, then by email. Matched people are linked to their Microsoft account. Active HCM accounts that are not enabled members of the group are switched off and their sessions and tokens are removed. A person switched off by the sync who comes back into the group is switched on again. The result of every run is listed under **Sync history**.

## Rules to know

- **One set of credentials.** Settings saved here are the same ones used by `Sign in with Microsoft`. Settings saved earlier under Settings › Security are carried over once, and either page now edits the same values. Empty tenant or client values use the company Graph App Registration.
- **Preview before enforcement.** The sync changes nothing until you activate a preview, and activation only succeeds when Microsoft 365 still matches that preview exactly. Otherwise the run is marked stale and you must preview again.
- **Changing the tenant or client ID** clears the chosen group and pauses enforcement. Switching the enable option off also pauses it.
- **Break-glass administrator.** It must be active, hold the EC Administrator role and have a local password. It is never switched off by the sync. Enforcement stops with an error if this account stops qualifying.
- **Who counts as a member:** enabled accounts of type Member. Guests and disabled Microsoft accounts are not treated as members.
- **Conflicts block enforcement.** If one Microsoft identity matches several HCM accounts, or the other way round, the run is refused until the conflict is fixed. The page lists the first 50.
- **Only one run at a time.** A new preview, activation or sync is refused while another is queued or running.
- **Former employees stay off.** Someone who has already left is not switched back on by the sync.
- The client secret is stored encrypted and is never shown again. Leave **Client secret value** empty to keep the stored one. The first save needs a secret.
- Runs are processed by the queue worker. If nothing happens after you queue a run, ask your administrator to check that the worker is running.
- Changes of the credentials are written to the Audit Log. The secret itself never is.

## Common questions

**Someone cannot sign in after the sync.** They are probably not an enabled member of the group. Add them in Microsoft 365, then select **Sync now**.

**Can I undo what the sync did?** Select **Pause** to stop it. Accounts it switched off stay off until the person returns to the group or an administrator switches them on again.

**The preview never finishes.** The run waits for the queue worker. Reload after a minute, and check **Sync history** for an error message.

<!-- sources: routes/web.php, routes/console.php, app/Http/Controllers/Microsoft365IdentityController.php, app/Services/Microsoft365/M365DirectorySyncService.php, app/Services/Microsoft365/M365DirectoryClient.php, app/Support/MicrosoftLoginSettings.php, resources/views/admin/microsoft-365.blade.php -->
