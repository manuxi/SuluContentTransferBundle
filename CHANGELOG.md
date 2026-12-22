# Changelog

## 1.1.3 - 2026-12-22

### Fixed

- The admin build failed with 1.1.2 (`CssSyntaxError` in `contentTransfer.scss`): the stylesheet had comments with two slashes, which the PostCSS parser of the Sulu admin build does not know. They are block comments now.

## 1.1.2 - 2026-12-22

### Security

- Import: the permissions are checked per language in the group of the template that language is actually written with. Before, they were checked in the group of the template the manifest names (the template of the first language), while each language was written with the template of its content: someone with permissions in one article group only could create or publish articles in another group, or move an article of their group into another one by updating it. Packages with different templates per language stay valid; they need the permission in each group.
- Export: the package no longer describes linked articles the user may not view (title, address), and the e-mail addresses of linked contacts need the permission to view contacts (`sulu.contact.people`). Without it the package carries the name of the contact only, and the import matches the contact by its name. The console export is unchanged.

### Fixed

- A package with more than 500 articles is refused in the admin when it is checked, with the console command to use instead. Before, the analysis went through and the import failed afterwards with "The request was incomplete". The limit of 500 articles is one constant for export and import and is named in the messages.
- The import and export dialogs use the colors of the Sulu admin instead of their own fixed colors. Hints, warnings, errors and the console command keep a contrast of at least 4.5:1 on the background of the Sulu dialog.

### Changed

- `composer.json`: `keywords`, `authors` and `support` added; the packages and PHP extensions the bundle uses directly are declared (`doctrine/dbal`, `doctrine/persistence`, `symfony/filesystem`, `symfony/messenger`, `symfony/routing`, `symfony/security-core`, `symfony/uid`, `ext-ctype`, `ext-iconv`, `ext-mbstring`). They came with `sulu/sulu` before, so nothing changes for an installation.
- The version in `src/Resources/js/package.json` follows the bundle.
- Tags carry a "v" from this release on (`v1.1.2`); the older tags stay as they are.

## 1.1.1 - 2026-10-21

### Fixed

- The CSV export of Sulu does not work for articles in Sulu 3.0.x: its dialog calls `/admin/api/articles.csv`, but the article list always answers with JSON, so nothing is downloaded. The article lists no longer offer it: the entry "Export list as CSV" is gone from the dropdown and the button of Sulu is removed, with the toolbar `dropdown` and with `buttons`. Lists of other areas keep their button. If the toolbar of a list cannot be changed, the button stays and a notice is logged.

### Added

- Option `admin.article_csv_export` (default `false`). `true` brings back the behavior of 1.1.0: the dropdown entry, or the button of Sulu, controlled by `admin.merge_csv_export` as before.

## 1.1.0 - 2026-10-21

### Added

- One dropdown "Export/Import" (`sulu_content_transfer.transfer`) in the article lists of every group, in place of the three buttons "Export" (CSV of Sulu), "Export package" and "Import package". Entries: "Export list as CSV", "Export package (n)" and "Import package". An entry the user may not use does not appear; without any package entry the list stays as it is.
- The CSV export of Sulu is part of the dropdown: it opens the CSV dialog of Sulu itself (same list, same download, no CSV logic of its own).
- Option `admin.toolbar` (`dropdown`, default, or `buttons`; `buttons` is the behavior of 1.0.0) and option `admin.merge_csv_export` (default `true`; `false` leaves the CSV button of Sulu where it is and the dropdown holds the package entries only).

### Changed

- The toolbar actions `sulu_content_transfer.export` and `sulu_content_transfer.import` stay registered, but the article lists no longer get them by default.

## 1.0.0 - 2026-10-19

First release.

### Added

- Export of articles as a transfer package (`.sulu-transfer.zip`): languages, published version or draft, image files or references only, linked articles that are not selected can be added.
- Import of a package in three steps (choose the file, preview, report) in the article lists of the admin, in German and English. The preview shows per article what happens (create, update, create as copy, skip), per language, the status, images, new categories and tags, and links that could not be matched.
- Console commands `sulu:content-transfer:export` and `sulu:content-transfer:import` with `--dry-run`, `--user`, `--keep-status`, `--overwrite-media-meta`, `--action` and `--locale`.
- Exchange format version 1 (`docs/format.en.md`) and the rules of the matching (`docs/matching.en.md`), each in German and English.
- Articles keep their UUID. Images are matched by name, size and SHA-256. Links to pages, snippets, articles, categories, tags and contacts are matched on the target system; missing categories (with their parents) and tags are created, other missing targets are removed and reported.
- Conflict rule: an article that was changed on the target system after the last import is skipped unless the update is chosen. Imports are drafts by default.
- Table `ct_transfer_mapping` (which article or image of a source system belongs to which one on this system) and the system folder "Import" for new images.
- Permissions per article, language and media folder, checked in the preview and again on the server; the analysis of a package needs the permission to add or edit articles.
- Safety checks on packages: only expected paths, no encrypted or linked entries, limits for size and number of files, SHA-256 check of image files. Reports do not contain paths of the server or database statements.
- Configuration `instance_id`, `instance_label`, `limits.max_package_size`, `limits.max_files` and `work_dir`.
