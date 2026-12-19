# Changelog

## 1.0.0 (2026-12-19)

First release.

- Rules per role or user group, asset container and folder: *Full access*, *View only* or *Hidden*, for the folder and everything inside it. The most specific rule wins. When several of a person's roles or groups have rules for a container, the most generous result counts; a role or group without rules there adds nothing.
- Covers the folder listing, search (with or without a search index), the file picker in entries, opening, downloading and thumbnails of files, downloading whole folders, uploads (also of whole folders), the file actions *Edit*, *Rename*, *Move*, *Replace*, *Reupload*, *Duplicate*, *Crop* and *Delete*, and creating, renaming, moving and deleting folders.
- Deleting, moving, renaming or downloading a whole folder is checked against every folder it reaches, also folders whose names only differ in letter case, and a folder written with other letters than it has is refused.
- Hidden folders are left out of listings, counts and page numbers. The move dialogs only offer folders the user may use.
- `{site}` in a folder gives each person the folder of every site they have access to.
- *Tools → Folder Permissions* shows a role, a user group or one person every folder and what they may do there.
- Rules are set up in the Control Panel and saved with Statamic's addon settings.
- Super admins and people who may configure asset containers are never restricted.
- If the rules cannot be read, also when the file is empty, its list of rules is missing or a rule has a misspelled setting, every asset folder is closed to everyone else until they are fixed. *Tools → Folder Permissions* says what to fix, and the site's log gets the error at most once every ten minutes.
- The settings page refuses a rule it could not read back, a rule without a role or user group, an unknown access level, folders called `.` or `..`, and `{{` or `}}` in a folder.
