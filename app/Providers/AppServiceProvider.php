<?php

namespace App\Providers;

use App\Grading\Meaning\FakeSimilarityScorer;
use App\Grading\Meaning\HttpSimilarityScorer;
use App\Grading\Meaning\SimilarityScorer;
use App\Models\Document;
use App\Models\Passage;
use App\Models\Unit;
use App\Models\User;
use App\Services\Esv\EsvClient;
use App\Services\Esv\FakeEsvClient;
use App\Services\Esv\HttpEsvClient;
use App\Services\Transcription\FakeTranscriber;
use App\Services\Transcription\Transcriber;
use App\Services\Transcription\WhisperAiTranscriber;
use App\Services\Transcription\WhisperTranscriber;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Foundation\DevCommands;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use InvalidArgumentException;
use RuntimeException;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->registerExternalServices();
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureRateLimiting();

        Relation::enforceMorphMap([
            'user' => User::class,
            'unit' => Unit::class,
            'passage' => Passage::class,
            'document' => Document::class,
        ]);

        $this->registerDevCommands();
    }

    /**
     * Start the meaning service with `composer dev` when Meaning mode uses it and
     * its virtual environment is set up (meaning-service/README.md).
     */
    protected function registerDevCommands(): void
    {
        if (! $this->app->runningInConsole() || config('services.meaning.driver') !== 'http') {
            return;
        }

        $python = PHP_OS_FAMILY === 'Windows'
            ? 'meaning-service\\.venv\\Scripts\\python.exe'
            : 'meaning-service/.venv/bin/python';

        if (! is_file(base_path($python))) {
            return;
        }

        $url = parse_url(config()->string('services.meaning.base_url'));
        $host = $url['host'] ?? '127.0.0.1';
        $port = $url['port'] ?? 8765;

        // Relative paths, as the dev runner quotes each command and the project path may contain spaces.
        DevCommands::register("{$python} -m uvicorn app:app --app-dir meaning-service --host {$host} --port {$port}", 'meaning')->green();
    }

    /**
     * Protect our transcription key from abuse, per user (§5.9). Live requests
     * carry only text, sent at most every quarter second while words arrive,
     * so this allows a little more than that.
     */
    protected function configureRateLimiting(): void
    {
        RateLimiter::for('recitation-live', fn (Request $request) => Limit::perMinute(300)->by((string) $request->user()?->id));
        // Short answers can be a few seconds apart.
        RateLimiter::for('recitation-answers', fn (Request $request) => Limit::perMinute(60)->by((string) $request->user()?->id));
        RateLimiter::for('recitation', fn (Request $request) => Limit::perMinute(30)->by((string) $request->user()?->id));
    }

    /**
     * Bind the speech and scripture APIs to the driver chosen in config.
     *
     * Fakes are singletons so tests can queue responses on the same instance
     * the app resolves.
     */
    protected function registerExternalServices(): void
    {
        $this->app->singleton(Transcriber::class, fn (): Transcriber => match (config('services.whisper.driver')) {
            'openai' => new WhisperTranscriber(
                $this->requireKey('whisper'),
                config()->string('services.whisper.base_url'),
                config()->string('services.whisper.model'),
                config()->integer('services.whisper.timeout'),
            ),
            'whisperai' => new WhisperAiTranscriber(
                $this->requireKey('whisper'),
                config()->string('services.whisper.base_url'),
                config()->integer('services.whisper.timeout'),
                realtimeModel: config()->string('services.whisper.realtime_model'),
            ),
            'fake' => $this->guardFake('whisper', new FakeTranscriber),
            default => throw new InvalidArgumentException('Unsupported Whisper driver ['.config('services.whisper.driver').'].'),
        });

        $this->app->singleton(EsvClient::class, fn (): EsvClient => match (config('services.esv.driver')) {
            'api' => new HttpEsvClient(
                $this->requireKey('esv'),
                config()->string('services.esv.base_url'),
                config()->integer('services.esv.timeout'),
            ),
            'fake' => $this->guardFake('esv', new FakeEsvClient),
            default => throw new InvalidArgumentException('Unsupported ESV driver ['.config('services.esv.driver').'].'),
        });

        $this->app->singleton(SimilarityScorer::class, fn (): SimilarityScorer => match (config('services.meaning.driver')) {
            'http' => new HttpSimilarityScorer(
                config()->string('services.meaning.base_url'),
                config()->integer('services.meaning.timeout'),
            ),
            'fake' => $this->guardFake('meaning', new FakeSimilarityScorer),
            default => throw new InvalidArgumentException('Unsupported meaning driver ['.config('services.meaning.driver').'].'),
        });
    }

    protected function requireKey(string $service): string
    {
        $key = config("services.{$service}.key");

        if (! is_string($key) || $key === '') {
            throw new RuntimeException("services.{$service}.key must be set to use the real {$service} driver.");
        }

        return $key;
    }

    /**
     * @template T of object
     *
     * @param  T  $fake
     * @return T
     */
    protected function guardFake(string $service, object $fake): object
    {
        if (app()->isProduction()) {
            throw new RuntimeException("The fake {$service} driver cannot be used in production. Set its API key.");
        }

        return $fake;
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        $hotFile = config('tefillin.hot_file');

        if (is_string($hotFile) && $hotFile !== '') {
            Vite::useHotFile($hotFile);
        }

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
