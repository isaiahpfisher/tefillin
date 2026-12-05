import { writeFileSync } from 'node:fs';
import path from 'node:path';
import { defineConfig } from '@playwright/test';

const port = 8124;
const database = path.resolve('database/e2e.sqlite');

// The browser's own fake microphone beeps every second, which sounds like
// speech, so silence that ends a recitation would be down to luck.
const silence = path.resolve('storage/framework/testing/e2e-silence.wav');
writeFileSync(silence, silentWav(16000, 1));

function silentWav(sampleRate: number, seconds: number): Buffer {
    const size = sampleRate * seconds * 2;
    const header = Buffer.alloc(44);

    header.write('RIFF', 0);
    header.writeUInt32LE(36 + size, 4);
    header.write('WAVEfmt ', 8);
    header.writeUInt32LE(16, 16);
    header.writeUInt16LE(1, 20); // PCM
    header.writeUInt16LE(1, 22); // Mono
    header.writeUInt32LE(sampleRate, 24);
    header.writeUInt32LE(sampleRate * 2, 28);
    header.writeUInt16LE(2, 32);
    header.writeUInt16LE(16, 34);
    header.write('data', 36);
    header.writeUInt32LE(size, 40);

    return Buffer.concat([header, Buffer.alloc(size)]);
}

// Real environment variables win over .env, so these tests never touch the
// development database or a real service, whatever .env says.
const env = {
    APP_ENV: 'local',
    APP_KEY: `base64:${Buffer.alloc(32, 'e2e').toString('base64')}`,
    APP_URL: `http://127.0.0.1:${port}`,
    APP_CONFIG_CACHE: path.resolve('storage/framework/e2e-config.php'),
    DB_CONNECTION: 'sqlite',
    DB_DATABASE: database,
    DB_URL: '',
    CACHE_STORE: 'database',
    SESSION_DRIVER: 'database',
    SESSION_DOMAIN: '',
    QUEUE_CONNECTION: 'sync',
    MAIL_MAILER: 'array',
    WHISPER_DRIVER: 'fake',
    WHISPER_API_KEY: '',
    // Grading for meaning, memory aids, and finding verses all use Claude.
    CLAUDE_DRIVER: 'fake',
    CLAUDE_API_KEY: '',
    ESV_ENABLED: 'false',
    // Use the built assets even while the dev server is running.
    TEFILLIN_HOT_FILE: path.resolve('storage/framework/e2e-hot'),
};

export default defineConfig({
    testDir: 'e2e',
    workers: 1,
    forbidOnly: Boolean(process.env.CI),
    reporter: 'list',
    use: {
        baseURL: env.APP_URL,
        browserName: 'chromium',
        permissions: ['microphone'],
        trace: 'retain-on-failure',
        launchOptions: {
            args: [
                '--use-fake-device-for-media-stream',
                '--use-fake-ui-for-media-stream',
                `--use-file-for-fake-audio-capture=${silence}`,
            ],
        },
    },
    webServer: {
        command: [
            'php e2e/new-database.php',
            'php artisan migrate --seed --seeder=TranslationSeeder --force',
            `php artisan serve --host=127.0.0.1 --port=${port} --no-reload`,
        ].join(' && '),
        url: `${env.APP_URL}/up`,
        env,
        reuseExistingServer: false,
    },
});
