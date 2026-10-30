# Scripture data

Public-domain translation text, imported into the `verses` table by `php artisan db:seed` (or `php artisan bible:import`).

| File          | Translation              | Source                                                                                        |
| ------------- | ------------------------ | --------------------------------------------------------------------------------------------- |
| `kjv.json.gz` | King James Version (KJV) | [thiagobodruk/bible](https://github.com/thiagobodruk/bible) `json/en_kjv.json`, gzipped as-is |

Format: a JSON array of the 66 books in canonical order, each `{"name": "...", "chapters": [["verse 1", "verse 2", ...], ...]}`. The importer rejects files whose book, chapter, or verse counts don't match `App\Bible\Book`.

ESV text is never stored here or in the database (spec §4.3).
