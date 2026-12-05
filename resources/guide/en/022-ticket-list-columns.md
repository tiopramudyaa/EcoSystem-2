---
key: ticket-list-columns
chapter: work-service
order: 22
title: Ticket list columns
summary: Choose which columns appear in the Support Tickets list and keep your favourite combinations as templates. Everything is saved for your account only.
requires: [tickets.inbox]
updated: 2026-12-03
---
The `Support Tickets` list has many columns, from `Description` to the SLA times. With `Columns` you decide which ones you see, and you can keep a combination as a template so you can switch back to it in one step. Your choice is remembered every time you open the list, on any computer you sign in from.

## Who uses this

Everyone who can open `Support Tickets`. Each person sets their own view and templates, and it does not change what colleagues see.

## Before you start

- Open `Support Tickets`. The `Columns` button is next to `Export` above the table.
- Decide which columns you need day to day, for example only `Description`, `Customer`, `Status` and the SLA status columns.

## Step by step

### Choose your columns

1. Choose `Columns`. A window titled `Columns: Support Tickets` opens and shows every column with a checkbox.
2. Untick the columns you do not want. Type in `Search columns` to find one in a long list.
3. `Select all` ticks every column. `Unselect all` unticks every column except the two that are always shown.
4. The footer tells you how many columns are hidden, or says `Standard view (all columns)`.
5. Choose `Apply`. The table changes at once, without reloading the page.

### Save your columns as a template

1. In the `Columns` window, tick the columns you want to see.
2. Type a name under `Save these columns as a template` and choose `Save`. The name appears in the `Template` list.
3. Saving a template does not change the list. Choose `Apply` when you also want to use it now.

### Use a template

1. Choose `Columns`.
2. Pick the template in `Template`. Its columns are ticked for you.
3. Choose `Apply`.

To change a template, pick it, change the ticks and choose `Save` again under the same name. To remove it, pick it and choose `Delete`.

### Go back to the standard view

Open `Columns`, pick `Standard view (all columns)` in `Template` and choose `Apply`. Nothing is stored for you after that, so you see every column again, including any column that is added to the list in the future.

## Rules to know

- The settings and the templates belong to your account. Nobody else sees them and they follow you to other computers and browsers. There are no shared templates.
- `Last Update` and `Tiket` are always shown. They stay fixed on the left of the table and cannot be hidden.
- `SLA Report` and `Actions` only exist for people whose role has them. If you do not see them in the window, your role does not have them.
- A column that was added to the list after you saved your choice appears automatically. Only the columns you hid are remembered.
- A template needs a name of up to 80 characters and must hide at least one column. For all columns, use `Standard view (all columns)`.
- A template name is unique among your own templates for this list. Saving with a name you already use replaces that template.
- Deleting a template asks you to confirm. It removes only the template, and the list keeps looking the way it does now.
- When you open `Columns`, the template that matches your current view is already selected. If your current view matches no template, the list shows `Current view (not saved as a template)`.
- If a column is removed from the list later, it simply drops out of your templates.
- Hiding a column does not remove a filter you already set on it. The filter keeps applying and the list can look shorter than you expect. Clear that filter first if you do not want it.
- Hiding a column only changes what you see on screen. It does not change the file you get from `Export`, where you choose the fields yourself in the export window.
- Hiding a column does not change which tickets you are allowed to see.
- `Cancel`, the close button or `Esc` closes the window without applying anything.

## What happens next

The table shows only your columns and keeps the same sorting, filters and page. The next time you open `Support Tickets` it is already set up, and your templates are waiting in `Template`.

## Common questions

**A column I want is missing from the window.** `SLA Report` and `Actions` depend on your role. All other columns are always listed.

**I hid a column and the list looks shorter.** A filter on that column is probably still active. Open the filter, clear it, or choose `Clear Filters`.

**Can a colleague use my template?** No. Templates are personal. A colleague can make their own.

**Why can I not save a template with every column ticked?** That is the standard view. Pick `Standard view (all columns)` in `Template` instead.

**Can I change the order of the columns?** Not yet. You can only choose which columns are shown.

**Does this change my export?** No. Choose the export fields in the window that opens from `Export`.

<!-- sources: routes/web.php, app/Http/Controllers/ListColumnController.php, app/Support/ListColumns.php, resources/views/ticket/index.blade.php, resources/views/partials/column-picker.blade.php -->
