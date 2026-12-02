# Built-in catechisms and creeds

The words of each `App\Library\BuiltInText` (spec §4.5). The app reads these files directly, so they need no seeding.

All are public domain. They follow Philip Schaff, _The Creeds of Christendom_ (Harper & Brothers, 1877), from [CCEL](https://www.ccel.org/ccel/schaff/creeds1.html).

| File                                 | Source                                                                              |
| ------------------------------------ | ----------------------------------------------------------------------------------- |
| `westminster-shorter-catechism.json` | See below                                                                           |
| `apostles-creed.json`                | Vol. III, as printed with the Shorter Catechism, with "Almighty, Maker" capitalized |
| `nicene-creed.json`                  | Vol. II, "The Received Text of the Protestant Churches"                             |
| `athanasian-creed.json`              | Vol. II, the old translation, with Schaff's verse numbers                           |
| `chalcedonian-definition.json`       | Vol. II                                                                             |

Schaff prints other wordings in brackets. These are left out, except words the received text includes: "God of God", "and the Son", "I believe", and "have declared". The Apostles', Nicene, and Chalcedonian texts are split into items at natural breaks. Schaff doesn't number them.

**Shorter Catechism:** the 1647 text as transcribed in [Creeds.json](https://github.com/NonlinearFruit/Creeds.json). It was compared word for word with the [Free Church of Scotland (Continuing)](https://www.westminsterconfession.org/resources/confessional-standards/the-westminster-shorter-catechism/) and [Westminster Standard](https://thewestminsterstandard.org/westminster-shorter-catechism/) copies, and with Schaff, vol. III. Two words were changed to match Schaff: "reverent" (54) and "to the worthy receiving" (97, in the question). Some punctuation also follows Schaff.

Don't use the Creeds.json creeds without checking them. Its Apostles' Creed is a modern translation, though it's labelled public domain.

## Editing

- **Never add, remove, or reorder items.** They're numbered from 1, and users' schedules and history depend on those numbers. Correcting words is safe.
- **Use the spelling a transcriber would write**, such as "forever", "neighbor", and "cannot". For other spellings of one word, add a pair to `../homophones.php`. It can't match one word with two.

Format: `{"title", "items": [{"prompt", "text"}]}`. Only the catechism's items have prompts. The rest are null.
