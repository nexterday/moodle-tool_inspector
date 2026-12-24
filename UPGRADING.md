# Upgrading

## General procedure

1. Read the entries in [CHANGELOG.md](CHANGELOG.md) between the installed and the new version.
2. Back up the database and the Moodle data directory.
3. Replace the plugin folder with the new version. Do not copy it over the old folder, because removed files would stay.
4. Run *Site administration > Notifications*, or `php admin/cli/upgrade.php`.

Inspector has no database tables of its own, so there is no data to convert.

## For developers

Changes to the hook `\tool_inspector\hook\collect_checks`, the interface `\tool_inspector\local\check` and the class
`\tool_inspector\local\finding` are listed here by version.
