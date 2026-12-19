# Changelog

## 1.0.0 (2026-12-19)

First release.

- Rules per role or user group, asset container and folder: *Full access*, *View only* or *Hidden*, for the folder and everything inside it. The most specific rule wins, and with several roles or groups the most generous result counts.
- Covers the folder listing, search (with or without a search index), the file picker in entries, opening, downloading and thumbnails of files, uploads (also of whole folders), the file actions *Edit*, *Rename*, *Move*, *Replace*, *Reupload*, *Duplicate*, *Crop* and *Delete*, and creating, renaming, moving and deleting folders.
- Hidden folders are left out of listings, counts and page numbers. The move dialogs only offer folders the user may use.
- `{site}` in a folder gives each person the folder of every site they have access to.
- *Tools → Folder Permissions* shows a role, a user group or one person every folder and what they may do there.
- Rules are set up in the Control Panel and saved with Statamic's addon settings.
- Super admins and people who may configure asset containers are never restricted.
