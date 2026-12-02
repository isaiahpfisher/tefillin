# Tefillin

Memorize Scripture, catechisms, and creeds by saying them out loud. Tefillin listens, marks every word, and uses spaced repetition (FSRS) to bring each card back right before you'd forget it.

It's built with Laravel, Inertia, React, and Tailwind.

- [spec.md](spec.md): what the app does and why
- [PLAN.md](PLAN.md): what's built and what's next
- [DESIGN.md](DESIGN.md): the Index Card design system

## Set up

You need PHP 8.4 or later, Composer, and Node 22 or later.

```sh
composer setup
php artisan db:seed --class=TranslationSeeder
composer dev
```

The seeder adds the King James Version. The Westminster Shorter Catechism and the creeds need no seeding. Recording needs HTTPS or `localhost`.

## Services

Without any keys, the app uses stand-ins, and the header shows which ones. On the recite screen, type what the transcriber should "hear". The stand-ins don't run in production.

| Service       | Used for                                       | Set up                                                        |
| ------------- | ---------------------------------------------- | ------------------------------------------------------------- |
| Transcription | Turning recitations into text                  | `WHISPER_API_KEY`; live feedback needs the `whisperai` driver |
| Meaning check | Meaning mode                                   | [meaning-service/README.md](meaning-service/README.md)        |
| ESV           | ESV text, off until there's an ESV API account | `ESV_ENABLED=true` and `ESV_API_KEY`                          |

The settings are explained in [.env.example](.env.example).

## Demo

To start over with a new database, including the demo account:

```sh
php artisan migrate:fresh --seed   # erases everything in the database first
```

To add or reset only the demo account, and keep everything else:

```sh
php artisan db:seed --class=DemoSeeder
```

Log in as `demo@tefillin.test` with the password `password`. The account has three months of history, and the seeder prints a link to example results. It tells the same story each time, and never uses a real transcription or meaning service. Before each demo, run the second command again, as it resets only that account. If you made your own `demo@tefillin.test` account, it stops rather than replace it. It won't run in production, because the password is public.

A good order to show things:

1. **Today:** all of Psalm 1 is due, and three catechism questions are due as one review.
2. **Catechism:** answer the three questions, one card at a time. Read one aloud first, as it doesn't count against you. Press "I don't know" on another: only that card is missed.
3. **Example results:** open the link the seeder prints to see the Apostles' Creed with wrong, missed, added, and hinted words. It works even if the microphone or connection fails.
4. **Progress:** there's history from the last three months. Psalm 1 goes from a partial recitation to 100%, after "scoffers" was wrong again and again. Galatians 1 is still being learned, and gets a little better each time.

Psalm 1 and Galatians 1 are in the ESV, as custom texts. The KJV isn't in the demo account's own texts, but it can still be browsed and added.

Reciting live uses whichever transcription service is set up. With none, type what you'd say.

## Test

```sh
composer ci:check                # everything CI checks, except the browser tests
php artisan test                 # PHP
npm run test                     # frontend logic
npx playwright install chromium  # once, before the first browser tests
npm run test:browser             # recitation in a real browser
```

The browser tests use their own database and stand-in services, whatever `.env` says.

## Deploy

- **Uploads:** recordings can be up to 25 MB. Set PHP's `upload_max_filesize` to at least `26M` and `post_max_size` to at least `28M`, and allow the same size in the web server.
- **Timeouts:** transcription can take up to `WHISPER_TIMEOUT` seconds (90 by default), and Meaning mode adds up to two checks of `MEANING_TIMEOUT` seconds each (more for a recitation with over 50 clauses to check). Allow at least 150 seconds in the web server and PHP-FPM.
- **Scheduler:** run `php artisan schedule:run` every minute. It deletes old recitation sessions.
- **Privacy:** check that the privacy page matches what your transcription provider does with recordings.
