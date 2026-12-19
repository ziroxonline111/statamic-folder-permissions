# Karelia Folder Permissions

Folder permissions for Statamic assets. **[Product page](https://ziroxonline111.github.io/karelia-labs/products/karelia-folder-permissions/)** · [Documentation](https://ziroxonline111.github.io/karelia-labs/products/karelia-folder-permissions/docs/) · [Support](https://ziroxonline111.github.io/karelia-labs/products/karelia-folder-permissions/support/) · [Security](https://ziroxonline111.github.io/karelia-labs/products/karelia-folder-permissions/security/) · [Privacy](https://ziroxonline111.github.io/karelia-labs/products/karelia-folder-permissions/privacy/) · [EULA](https://ziroxonline111.github.io/karelia-labs/products/karelia-folder-permissions/eula/)

Give each role or user group its own asset folders. The north team works in `regions/north`, editors may use the brand files but not change them, and the legal folder never shows up for anyone who should not see it. The rules hold in the asset browser, in search, in the file picker of your entries, for uploads and for every file and folder action on Statamic's own Control Panel screens.

![Tools → Folder Permissions shows every folder a role can reach, and what it may do there](https://raw.githubusercontent.com/ziroxonline111/statamic-folder-permissions/main/docs/overview.png)

## Why

Statamic sets asset permissions per container. Anyone who may view a container sees every folder in it, and anyone who may upload can upload anywhere in it. Sites with regional teams, several languages or brand files that must not change have had two choices: split the files into many containers, or let everyone see everything.

## Features

- **Three levels per folder:** *Full access*, *View only* or *Hidden*, for any role or user group, on any folder and everything inside it.
- **The most specific rule wins.** Hide `regions` but open `regions/north`. When several of a person's roles or groups have rules for a container, the most generous result counts.
- **Every way into a folder on Statamic's own screens is covered:** the folder listing, search (with or without a search index), the file picker in entries, opening a file's Control Panel page, downloads and thumbnails, uploads (also when a whole folder is dragged in), and the actions *Edit*, *Rename*, *Move*, *Replace*, *Reupload*, *Duplicate*, *Crop* and *Delete*.
- **Folders too.** Creating, renaming, moving and deleting folders needs full access, and the move dialogs only offer folders the person may use. Deleting, moving, renaming or downloading a whole folder is checked against every folder it reaches.
- **Hidden means hidden.** Hidden folders are left out of listings, counts and page numbers, and opening one by its Control Panel address is refused.
- **One folder per site.** On a multisite install, `sites/{site}` gives each person the folder of every site they have access to.
- **See who sees what.** *Tools → Folder Permissions* shows a role, a user group or one person every folder and what they may do there.
- **Rules only take access away.** Statamic's own permissions still decide what someone may do, so a rule never gives anyone more.
- **No lock-outs.** Super admins and people who may configure asset containers always see everything.
- **Safe when something is wrong.** If the rules cannot be read, for example because the file is empty or has a merge conflict in it, every folder closes for everyone else until they are fixed, so a broken file never opens everything.
- **Set up in the Control Panel.** No code and no config file.

## Requirements

- Statamic 6.30 or later, **Pro edition**: roles and user groups are a Pro feature
- PHP 8.3 or later

## Installation

```bash
composer require karelialabs/statamic-folder-permissions
```

**Folder Permissions** appears under **Tools** in the Control Panel. Nothing changes for anyone until you add a rule.

## Setting up

1. Give the role or user group Statamic's usual permissions for the container under **Users → Roles**, such as *View*, *Upload* and *Edit*. The rules decide in which folders those permissions apply.
2. Open **Tools → Folder Permissions** and click **Edit rules**.
3. Add a rule per folder: the roles or user groups it is for, the asset container, the folder and the access.
4. Back on **Tools → Folder Permissions**, choose the role to see the result.

An example for a role called *North team*:

| Folder | Access | What the north team gets |
|---|---|---|
| `regions/north` | Full access | Works in `regions/north` and every folder inside it |
| `brand` | View only | Sees and uses the brand files, but cannot upload, change or delete them |
| `regions/north/contracts` | Hidden | Never sees the contracts folder, although `regions/north` is open |

Everything else in that container is hidden from the north team. The folders on the way to `regions/north` are listed, so they can click their way there, but the files in them stay hidden.

## How rules combine

- A role or user group with at least one rule for a container only sees what its rules allow there. Containers without a rule for it are not affected.
- For each role or group, the most specific rule wins: `regions/north` before `regions`.
- When several of a person's roles or groups have rules for a container, the most generous result counts. A role or group without rules for that container adds nothing there: once any of a person's roles or groups has a rule for it, only the rules decide what that person sees.
- Leave **Folder** empty to cover the whole container.
- To hide just one folder, add a rule with **Full access** and **Folder** left empty, then a **Hidden** rule for that folder. A Hidden rule on its own leaves nothing open in that container.
- `{site}` in a folder stands for the handle of each site the person has access to, so `sites/{site}` becomes `sites/en`, `sites/de` and so on.
- Moving or deleting a folder needs full access to the folder, to the folder it is in and to every folder inside it.
- Super admins and people with *Configure asset containers* are never restricted.

## Who can change the rules

Super admins, people with *Configure addons*, and people with the addon's own permission *Karelia Folder Permissions settings* (under **Users → Roles**, in the Addons group). The **Edit rules** button only shows for them.

*Tools → Folder Permissions* is for super admins and people who may configure asset containers. Checking one person by email also needs permission to view users.

## Good to know

- **It protects the Control Panel.** The rules decide what people see and do in the Control Panel. Files in a container with public URLs can still be opened by anyone who has the link, and your templates, the REST API and GraphQL are not affected. Keep private files in a container without public URLs.
- **Files already chosen in an entry stay in it.** If an entry uses a file from a folder someone cannot see, the field still shows the file's name, so saving the entry never drops it. They cannot open that file, pick other files from the folder or upload to it.
- **If the rules cannot be read**, for example because a merge conflict was left in the settings file, the file is empty, its `rules:` line is missing or misspelled, or a rule has a misspelled setting, every asset folder is closed to everyone except super admins and people who may configure asset containers until the file is fixed. *Tools → Folder Permissions* shows the error, and it is also written to your site's log, at most once every ten minutes. Fix the file by hand: Statamic's settings page cannot open a file that does not parse. To have no rules at all, delete the file, or write `rules: []` in it.
- **Upload and Create Folder stay visible.** Statamic shows these buttons for the whole container, so they also appear in view-only folders and in folders that are only the way to another. Using them there is refused with a message.
- **Other addons' own pages are not covered.** An addon that shows files on its own Control Panel pages without asking Statamic's permissions is outside the rules. Statamic's asset browser, fields and actions are covered.
- **It builds on Statamic's own asset screens.** To leave out what someone may not see, it replaces Statamic's asset browser controller and its two move actions with extended versions, so another addon that replaces the same classes cannot be used alongside it. If a Statamic update changes what those screens send, Folder Permissions refuses the request rather than show too much.
- **Folder names are compared without regard to upper and lower case**, so a rule for `Brand` also covers `brand`. This keeps rules safe on servers where both names are the same folder. Statamic finds the files of a folder in the same way, so before a whole folder is deleted, moved, renamed or downloaded, every folder that would reach is checked, and a folder written with other letters than it has is refused.
- **The rules are saved with Statamic's addon settings**, by default in `resources/addons/statamic-folder-permissions.yaml`, so they can go into git with the rest of your site.
- **Nothing leaves your server.** The addon has no telemetry and never contacts us. It writes to your site's log only when its rules cannot be read.

## Uninstalling

Run `composer remove karelialabs/statamic-folder-permissions`. Everyone gets their normal Statamic permissions back. The rules stay in `resources/addons/statamic-folder-permissions.yaml` until you delete that file.

## Support

Email **support@karelialabs.com** with your Statamic version and the addon version. Questions and bug reports are welcome.

## Licence

Commercial. A licence from the Statamic Marketplace covers one production site; development and staging copies are free. See [LICENSE.md](LICENSE.md) and the [end user licence agreement](https://ziroxonline111.github.io/karelia-labs/products/karelia-folder-permissions/eula/).
