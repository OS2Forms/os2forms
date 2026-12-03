# OS2Forms Metadata

Tracks Webform creation, modification, creator/editor UID and username snapshots,
and the latest completed submission date. Displays the data in the webform overview
and under each webform's **Settings > OS2Forms**.

**Download CSV** exports all accessible forms using semicolons, regardless of
filters or pagination. Dates use Drupal's site timezone and existing permissions
apply throughout.

All five metadata columns support ascending and descending sorting. Dates start
with the newest first; usernames sort alphabetically without case sensitivity.
Unknown values stay last, and sorting applies across all pages. CSV export keeps
its existing ordering.

## Installation

```sh
drush en os2forms_metadata -y
drush cr
```

Existing forms use their current owner as the initial creator/editor. Unknown
historical dates remain empty; the latest submission date comes from surviving
completed submissions. Previously deleted submissions cannot be recovered.

## Compatibility

This module replaces Webform's list builder with `WebformMetadataListBuilder` to
add metadata columns, sorting, and the CSV download link to the webform overview.

Drupal uses one list builder per entity type. Sites that already override the
Webform list builder must integrate the two implementations, for example by
extending `WebformMetadataListBuilder` in their custom list builder. Otherwise,
whichever override runs last takes effect. 

Metadata tracking and the per-webform
metadata display under **Settings > OS2Forms** work independently of this override.

## Behavior

- Every form save updates its modification date and editor.
- Username snapshots survive account renaming and deletion.
- Completed submissions, including tests and completed drafts, update the latest
  submission date. Draft saves and later submission edits do not.
- Deleting submissions or clearing results preserves the latest submission date.
- Duplicated forms receive fresh metadata. Deleting a form removes its metadata.
- Uninstalling the module deletes its metadata table.
