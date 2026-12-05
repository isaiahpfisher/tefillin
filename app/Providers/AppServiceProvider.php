<?php

namespace App\Providers;

use Anthropic\Client;
use App\Finding\ClaudeVerseFinder;
use App\Finding\FakeVerseFinder;
use App\Finding\NoVerseFinder;
use App\Finding\VerseFinder;
use App\Grading\Judge\ClaudeJudge;
use App\Grading\Judge\CohereJudge;
use App\Grading\Judge\FakeJudge;
use App\Grading\Judge\RecitationJudge;
use App\Learning\ClaudeMemoryAidWriter;
use App\Learning\FakeMemoryAidWriter;
use App\Learning\MemoryAidWriter;
use App\Learning\NoMemoryAidWriter;
use App\Models\Document;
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
            'document' => Document::class,
        ]);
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

        $this->app->singleton(RecitationJudge::class, fn (): RecitationJudge => match (config('services.claude.driver')) {
            'claude' => new ClaudeJudge(
                new Client(apiKey: $this->requireKey('claude')),
                config()->string('services.claude.model'),
                config()->string('services.claude.effort'),
                config()->float('services.claude.timeout'),
            ),
            'cohere' => new CohereJudge(
                $this->requireKey('cohere'),
                config()->string('services.cohere.model'),
                config()->float('services.cohere.timeout'),
            ),
            'fake' => $this->guardFake('claude', new FakeJudge),
            default => throw new InvalidArgumentException('Unsupported Claude driver ['.config('services.claude.driver').'].'),
        });

        // Memory aids for learning (§6.6) come from the same Claude account.
        // Cohere only grades, so learning goes on without them there.
        $this->app->singleton(MemoryAidWriter::class, fn (): MemoryAidWriter => match (config('services.claude.driver')) {
            'claude' => new ClaudeMemoryAidWriter(
                new Client(apiKey: $this->requireKey('claude')),
                config()->string('services.claude.model'),
                config()->string('services.claude.effort'),
                config()->float('services.claude.timeout'),
            ),
            'cohere' => new NoMemoryAidWriter,
            'fake' => $this->guardFake('claude', new FakeMemoryAidWriter),
            default => throw new InvalidArgumentException('Unsupported Claude driver ['.config('services.claude.driver').'].'),
        });

        // Finding verses by description (§4.4) uses the same Claude account.
        // Under Cohere, typed references still work.
        $this->app->singleton(VerseFinder::class, fn (): VerseFinder => match (config('services.claude.driver')) {
            'claude' => new ClaudeVerseFinder(
                new Client(apiKey: $this->requireKey('claude')),
                config()->string('services.claude.model'),
                config()->string('services.claude.effort'),
                config()->float('services.claude.timeout'),
            ),
            'cohere' => new NoVerseFinder,
            'fake' => $this->guardFake('claude', new FakeVerseFinder),
            default => throw new InvalidArgumentException('Unsupported Claude driver ['.config('services.claude.driver').'].'),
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
