---
key: mg-menu-management
chapter: management
order: 16
title: Menu Management
summary: Hide a menu from the sidebar or disable it completely for everyone, protect important menus, and manage the ESS menu items in one place.
requires: [management.menu-settings]
updated: 2026-12-17
---
`Management` › `Menu Management` has two tabs. `Menu Settings` lets you hide a menu from the sidebar, or disable it so its pages and API stop working, for the whole company. `ESS Settings` is the page for the employee self-service items, shown as the second tab. The sidebar has one `Menu Management` entry and no separate `ESS Settings` link.

## Who uses this

Administrators, and any role given the `Management` › `Menu Management` menu in Menu Access. By default only the EC Administrator role has it. The `Menu Management` entry in the sidebar shows when you may open at least one tab. Access stays separate per tab: `Menu Settings` needs `Menu Management`, and `ESS Settings` needs `ESS Settings` (or `Menu Access`). If you may see only one tab, you see only that tab and cannot load or change the other. The old address of `ESS Settings` still opens its tab.

> [!WARNING]
> These settings are global. They apply to every role. To control who may open a page, use [[roles-and-menu-access]] instead.

## Before you start

- Decide whether you only want to tidy the sidebar (`Hidden`) or also stop people from using the page (`Disabled`). `Hidden` keeps the page working for anyone who has the link and access.
- Have a reason ready. The system asks for one every time you hide or disable a menu.
- Setting a group applies to everything inside it. A group that contains a protected page cannot be hidden or disabled. Remove that page's protection first (locked protection cannot be removed).

## Step by step

1. Open `Management` › `Menu Management` and stay on the `Menu Settings` tab.
2. Find the menu. Type part of its name or code in the search box (press `/` to jump to it). Narrow the list with the status chips (each with a count), the `Group` list, the type buttons and `Recently changed`. Filters combine, `Showing X of Y` counts the matches, `Reset filters` clears them, and a refresh keeps them.
3. Menus sit under their top level group. Choose a group name to open or close it, or use `Expand all` and `Collapse all`. Groups start closed, except those that match your search or filter. Long groups show 200 rows, then `Show more`.
4. In a row, choose `Visible`, `Hidden` or `Disabled`. When a row cannot be changed, the buttons are dimmed and a tooltip says why.
5. For `Hidden` and `Disabled`, a box opens. Type the reason. For `Disabled` it also reminds you that the page URL and API are blocked. Choose `Apply`. For `Visible`, a box asks you to confirm; choose `Show`, with no reason to type. `Cancel` or `Esc` leaves the menu as it was.
6. To change several menus, tick their boxes (ticking a group ticks everything inside it) or choose `Select all ... matching`. In the bar at the bottom choose the state, type the reason and choose `Apply`, or `Cancel` to clear.
7. To protect a menu, open the three dots menu of its row and choose `Protect this menu`. To remove protection, choose `Remove protection` and confirm. A protected menu shows a lock icon.
8. Choose `History` to open the last 50 changes. Choose `Restore` on a line to put that menu back to how it was before.
9. Choose `Clean orphan slugs` to remove status rows whose menu no longer exists.

Menus that belong to the employee self-service list show an `ESS` label. Choose it to go to the `ESS Settings` tab, where they are managed.

## Rules to know

- **Three states.** `Visible` (the default), `Hidden` and `Disabled`. `Hidden` removes the menu from the sidebar only. `Disabled` removes it from the sidebar and also blocks its pages and API for everyone, whatever their role.
- **Reason and confirmation.** `Hidden` and `Disabled` need a reason (up to 255 characters) and a confirmation. `Visible` needs a confirmation but no reason. This applies to a single row, a group, the bulk bar and `Restore`.
- **Protected menus.** A protected menu can never be hidden or disabled, directly or through its group. A group that contains a protected menu cannot be hidden or disabled either; the message names the protected menu. Protecting a menu that is already hidden or disabled shows it again. Some menus (such as this page and `Menu Access`) are locked: their protection cannot be removed, so the way back always stays open.
- **What a disabled page does.** A person who opens a disabled page is sent to the dashboard with the message "Halaman ini dinonaktifkan." Calls to its API get an error with the same message and status 403.
- **Only pages with a menu check can be blocked.** A page or API that has no menu check behind it (for example the dashboard, `My Profile` or login) cannot be disabled, even if its menu entry says `Disabled`.
- **Groups cascade.** The state of a group also applies to every page inside it, except protected ones. Only groups and pages can be set, not buttons.
- **Global and separate from access.** The state is the same for every role. It does not change role access or the `Active` flag of a menu, which is shown for information only.
- **ESS items.** Items of the employee self-service list are changed only in the `ESS Settings` tab. If the menu behind an ESS item is hidden or disabled here, the item disappears from the sidebar as well.
- **What each permission allows.** Set in `Menu Access` on the `Menu Management` row. `View` opens the page, shows the menu tree and the `History`. `Edit` changes the state of a menu (`Visible`, `Hidden`, `Disabled`), applies a state to many menus at once, and restores a `History` line. `Create` adds protection to a menu (`Protect this menu`). `Delete` removes protection (`Remove protection`) and cleans orphan slugs (`Clean orphan slugs`). The server checks each one. `Edit` alone cannot protect or unprotect.
- **Controls you cannot use are off or hidden.** With only `View`, state buttons are dimmed (a tooltip says why), and tick boxes, protection actions, `Restore` and `Clean orphan slugs` are not shown. State buttons are also dimmed for protected and ESS managed menus.
- **Restoring a protection line.** `Restore` there needs `Edit` plus `Create` (protection back) or `Delete` (taken away).
- **Default.** Only the EC Administrator role has all four permissions. Other roles get nothing until you tick them in `Menu Access`.
- **Limits.** Changes are limited to 20 requests per minute, and the screen sends large selections in batches of 100 menus. Protected menus in a bulk change are skipped. Menus kept protected by default are `Home`, `My Profile` and `Role`, besides the locked ones.
- **Audit and restore.** Every change is written to the audit log and shown in `History`. `Restore` puts the menu back as it was, and fails with a message if the menu is now protected.

## What happens next

The sidebar of every person updates the next time they load a page. A disabled page stops working at once. Nothing is deleted: set the menu to `Visible` to bring it back.

## Common questions

**I hid a menu and people can still open it.** `Hidden` only removes the sidebar entry. Use `Disabled` to block the page, and note that a page without a menu check cannot be blocked.

**I cannot set a menu to Hidden or Disabled.** The menu is protected, or the reason is empty. Protected menus must have their protection removed first, and locked ones cannot.

**A menu I never set is hidden.** One of its groups is hidden or disabled. Change the group, or protect the page.

**Can I lock myself out?** The pages needed to undo changes (`Menu Management`, `Menu Access`, `ESS Settings`) are protected and locked, and the `Management` group that holds them cannot be hidden or disabled either, so the way back always stays open.
## Related topics

- [[ess-settings]]
- [[roles-and-menu-access]]

<!-- sources: routes/web.php, app/Http/Controllers/Management/MenuSettingsController.php, app/Services/MenuVisibilityService.php, app/Http/Middleware/BlockDisabledMenus.php, resources/views/management/menu-management/index.blade.php, resources/views/management/menu-management/_menu-settings.blade.php, resources/views/partials/sidebar.blade.php -->
