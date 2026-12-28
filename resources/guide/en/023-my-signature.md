---
key: my-signature
chapter: my-workspace
order: 23
title: My Signature
summary: Add, replace or remove the signature used on your timesheets.
requires: [my-profile.section.basic_data.signature.view]
updated: 2026-12-18
---
`My Signature` holds the signature image used to sign your timesheets. `My Profile` shows the same image, view only.

## Who uses this

Every employee whose role has `View Signature`. Adding, replacing and removing need their own access.

## Before you start

- Open it from the menu under your name in the top-right corner, `My Signature`.
- Prepare a PNG or JPG image of at most 1 MB, or draw the signature on the page.

## Step by step

1. Open `My Signature`.
2. Select `Draw signature`, draw in the window and select `Save drawing`, or select `Upload image`.
3. Check the preview next to the original. For a photo or scan, `Remove background` is ticked; move `Sensitivity` or click the background on the `Original` image until only the signature is left.
4. Select `Save signature`. The button shows `Saving...`; wait until the window closes and the notice `Signature saved` appears at the top right. If it fails, the reason stays in the window and you can try again.
5. To delete it, select `Remove signature` and confirm with `Remove`.

## What happens next

The card `Signature` on `My Profile` shows the new image, and timesheets you sign from now on use it.

## Rules to know

- Four separate accesses, under `My Profile` then `Basic Data`: `View Signature` opens the page and shows the image, `Create Signature` adds the first one, `Update Signature` replaces it, `Delete Signature` removes it. `Update Basic Data` is not needed.
- All four are off for every role except EC Administrator until an administrator turns them on in Menu Access.
- Only PNG or JPG, at most 1 MB.
- You can only manage your own signature here.
- Timesheets already signed keep the signature used at that time.
- Uploads and removals are recorded in the employee history.

## Common questions

**I do not see `My Signature`.** Your role does not have `View Signature`. Ask your administrator.

**I see the image but no buttons.** Your role can view but not add, replace or remove.

<!-- sources: routes/web.php, app/Http/Controllers/MySignatureController.php, resources/views/my-signature/index.blade.php, resources/views/master/employee/sections/signature.blade.php -->
