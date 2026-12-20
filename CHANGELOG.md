# Changelog

All notable changes to this project are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses
[Semantic Versioning](https://semver.org/).

## [Unreleased]

First public development version; nothing is tagged yet.

### Added

- `Excel` facade: `download()`, `store()`, `raw()`, `queue()`, `import()`,
  `toArray()` and `rows()`.
- Exports to `.xlsx`, `.csv` and PDF from queries (read in chunks), collections,
  arrays and generators, with headings, mapping, titles, multiple sheets,
  column widths and formats, auto filter, sheet options and a hook after each
  sheet.
- Imports from `.xlsx` and CSV into models (optionally in batches), collections,
  arrays and per-row callbacks, with heading rows, start row, chunked reading,
  Laravel validation, failure handling and multiple sheets.
- `Exportable` and `Importable` traits, a queued export job and a publishable
  config.
