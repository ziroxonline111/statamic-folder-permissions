# Karelia Folder Permissions

Folder permissions for Statamic assets. **[Buy on the Statamic Marketplace](https://statamic.com/addons/karelia-labs/karelia-folder-permissions)** · [Product page](https://karelialabs.com/tools/karelia-folder-permissions) · [Documentation](https://ziroxonline111.github.io/karelia-labs/products/karelia-folder-permissions/docs/) · [Support](https://ziroxonline111.github.io/karelia-labs/products/karelia-folder-permissions/support/) · [Security](https://ziroxonline111.github.io/karelia-labs/products/karelia-folder-permissions/security/) · [Privacy](https://ziroxonline111.github.io/karelia-labs/products/karelia-folder-permissions/privacy/) · [EULA](https://ziroxonline111.github.io/karelia-labs/products/karelia-folder-permissions/eula/)

Give each role or user group its own asset folders. The north team works in `regions/north`, editors may use the brand files but not change them, and the legal folder never shows up for anyone who should not see it. The rules hold in the asset browser, in search, in the file picker of your entries, for uploads and for every file and folder action in the Control Panel.

![Tools → Folder Permissions shows every folder a role can reach, and what it may do there](docs/overview.png)

## Why

Statamic sets asset permissions per container. Anyone who may view a container sees every folder in it, and anyone who may upload can upload anywhere in it. Sites with regional teams, several languages or brand files that must not change have had two choices: split the files into many containers, or let everyone see everything.

## Features

- **Three levels per folder:** *Full access*, *View only* or *Hidden*, for any role or user group, on any folder and everything inside it.
- **The most specific rule wins.** Hide `regions` but open `regions/north`. With several roles or groups, the most generous result counts.
- **Every way into a folder is covered:** the folder listing, search (with or without a search index), the file picker in entries, opening a file by its address, downloads and thumbnails, uploads (also when a whole folder is dragged in), and the actions *Edit*, *Rename*, *Move*, *Replace*, *Reupload*, *Duplicate*, *Crop* and *Delete*.
- **Folders too.** Creating, renaming, moving and deleting folders needs full access, and the move dialogs only offer folders the person may use.
- **Hidden means hidden.** Hidden folders are left out of listings, counts and page numbers, and opening one by its address is refused.
- **One folder per site.** On a multisite install, `sites/{site}` gives each person the folder of every site they have access to.
- **See who sees what.** *Tools → Folder Permissions* shows a role, a user group or one person every folder and what they may do there.
- **Rules only take access away.** Statamic's own permissions still decide what someone may do, so a rule never gives anyone more.
- **No lock-outs.** Super admins and people who may configure asset containers always see everything.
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
- Someone with several roles or groups gets the most generous result.
- Leave **Folder** empty to cover the whole container.
- `{site}` in a folder stands for the handle of each site the person has access to, so `sites/{site}` becomes `sites/en`, `sites/de` and so on.
- Moving or deleting a folder needs full access to the folder, to the folder it is in and to every folder inside it.
- Super admins and people with *Configure asset containers* are never restricted.

## Who can change the rules

Super admins, people with *Configure addons*, and people with the addon's own permission *Karelia Folder Permissions settings* (under **Users → Roles**, in the Addons group). The **Edit rules** button only shows for them.

*Tools → Folder Permissions* is for super admins and people who may configure asset containers. Checking one person by email also needs permission to view users.

## Good to know

- **It protects the Control Panel.** The rules decide what people see and do in the Control Panel. Files in a container with public URLs can still be opened by anyone who has the link, and your templates, the REST API and GraphQL are not affected. Keep private files in a container without public URLs.
- **Files already chosen in an entry stay in it.** If an entry uses a file from a folder someone cannot see, the field still shows the file's name, so saving the entry never drops it. They cannot open that file, pick other files from the folder or upload to it.
- **Folder names are compared without regard to upper and lower case**, so a rule for `Brand` also covers `brand`. This keeps rules safe on servers where both names are the same folder.
- **The rules are saved with Statamic's addon settings**, by default in `resources/addons/statamic-folder-permissions.yaml`, so they can go into git with the rest of your site.
- **Nothing leaves your server.** The addon has no telemetry and never contacts us.

## Uninstalling

Run `composer remove karelialabs/statamic-folder-permissions`. Everyone gets their normal Statamic permissions back. The rules stay in `resources/addons/statamic-folder-permissions.yaml` until you delete that file.

## Support

Email **support@karelialabs.com** with your Statamic version and the addon version. Questions and bug reports are welcome.

## Licence

Commercial. A licence from the Statamic Marketplace covers one production site; development and staging copies are free. See [LICENSE.md](LICENSE.md) and the [end user licence agreement](https://ziroxonline111.github.io/karelia-labs/products/karelia-folder-permissions/eula/).
