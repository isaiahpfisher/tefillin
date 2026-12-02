# Scripture data

Public-domain translation text, imported into the `verses` table by `php artisan db:seed` (or `php artisan bible:import`).

| File          | Translation              | Source                                                                                        |
| ------------- | ------------------------ | --------------------------------------------------------------------------------------------- |
| `kjv.json.gz` | King James Version (KJV) | [thiagobodruk/bible](https://github.com/thiagobodruk/bible) `json/en_kjv.json`, gzipped as-is |

Format: a JSON array of the 66 books in canonical order, each `{"name": "...", "chapters": [["verse 1", "verse 2", ...], ...]}`. The importer rejects files whose book, chapter, or verse counts don't match `App\Bible\Book`.

Text from the ESV API is never stored here or in the library, and ESV text is never imported into the `verses` table (spec §4.3). The one ESV file here is below.

## demo-esv.json

Psalm 1 and Galatians 1 from the ESV, which `DemoSeeder` adds as custom texts.
**This text isn't public domain.** It's © Crossway, and its copyright notice is
in the file. Keep the notice with the text. The titles don't say "ESV", so the
app doesn't detect these as ESV text (`is_esv` is false). It's separate from the
app's own ESV option, which never stores text (spec §4.3). Don't import it into
the `verses` table.
