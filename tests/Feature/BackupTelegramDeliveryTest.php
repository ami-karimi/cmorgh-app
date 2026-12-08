<?php

namespace Tests\Feature;

use App\Jobs\BackupDatabaseJob;
use App\Jobs\SendBackupToTelegramJob;
use App\Livewire\Admin\BackupManager;
use App\Models\Backup;
use App\Models\BackupSetting;
use App\Models\BackupTelegramDelivery;
use App\Models\TelegramBotSetting;
use App\Models\TelegramNotificationSetting;
use App\Models\TelegramRecipient;
use App\Models\User;
use App\Services\Backup\BackupFileDeliveryService;
use App\Services\Backup\BackupStorageService;
use App\Services\Backup\DatabaseBackupService;
use App\Services\Telegram\TelegramApiException;
use App\Support\TelegramNotificationEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

class BackupTelegramDeliveryTest extends TestCase
{
    use RefreshDatabase;

    private string $token = '123456789:AAH_test_token_abcdefghijklmnopqrstu';

    private string $tmpDir;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'telegram-notifications.enabled' => true,
            'telegram-notifications.token' => $this->token,
            'telegram-notifications.api_url' => 'https://api.telegram.org',
            'telegram-notifications.backup_enabled' => true,
            'telegram-notifications.backup_max_size_mb' => 45,
            'telegram-notifications.backup_caption_length' => 1000,
        ]);

        TelegramBotSetting::current()->update(['bot_token' => null, 'enabled' => true]);
        TelegramRecipient::create(['name' => 'مدیر اصلی', 'chat_id' => '100000001', 'is_active' => true]);

        TelegramNotificationSetting::forEvent(TelegramNotificationEvent::BackupFile)
            ->update(['enabled' => true, 'parse_mode' => 'HTML']);

        BackupSetting::current()->update([
            'telegram_backup_types' => null,
            'telegram_backup_max_size_mb' => 45,
            'telegram_backup_notify_status' => true,
        ]);

        $this->tmpDir = storage_path('app/private/backup-test-' . Str::random(8));
        File::ensureDirectoryExists($this->tmpDir, 0700);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->tmpDir);
        File::deleteDirectory(storage_path('app/private/backup-delivery'));

        parent::tearDown();
    }

    /* ------------------------------------------------------------------ */
    /* Producer side                                                       */
    /* ------------------------------------------------------------------ */

    public function test_enabled_channel_stages_file_and_queues_one_delivery(): void
    {
        Queue::fake();

        $backup = $this->backup();
        $path = $this->file();

        $queued = app(BackupFileDeliveryService::class)->stageAndQueue($backup, $path);

        $this->assertTrue($queued);
        $this->assertFileDoesNotExist($path);
        $this->assertDatabaseCount('backup_telegram_deliveries', 1);

        $delivery = BackupTelegramDelivery::first();
        $this->assertSame('pending', $delivery->status);
        $this->assertSame('100000001', $delivery->chat_id);
        $this->assertFileExists($delivery->staged_path);

        Queue::assertPushed(SendBackupToTelegramJob::class, 1);
    }

    public function test_disabled_channel_keeps_existing_behaviour(): void
    {
        Queue::fake();

        TelegramNotificationSetting::forEvent(TelegramNotificationEvent::BackupFile)
            ->update(['enabled' => false]);

        $backup = $this->backup();
        $path = $this->file();

        $this->assertFalse(app(BackupFileDeliveryService::class)->stageAndQueue($backup, $path));

        $this->assertFileExists($path);
        $this->assertDatabaseCount('backup_telegram_deliveries', 0);
        Queue::assertNothingPushed();
    }

    public function test_backup_type_filter_is_respected(): void
    {
        Queue::fake();

        BackupSetting::current()->update(['telegram_backup_types' => ['mikrotik_binary']]);

        $backup = $this->backup(['type' => 'database']);
        $path = $this->file();

        $this->assertFalse(app(BackupFileDeliveryService::class)->stageAndQueue($backup, $path));
        $this->assertFileExists($path);
        $this->assertDatabaseCount('backup_telegram_deliveries', 0);
    }

    public function test_stage_and_queue_is_idempotent_for_the_same_backup(): void
    {
        Queue::fake();

        $backup = $this->backup();
        $service = app(BackupFileDeliveryService::class);

        $this->assertTrue($service->stageAndQueue($backup, $this->file('first.sql.gz')));
        $this->assertFalse($service->stageAndQueue($backup, $this->file('second.sql.gz')));

        $this->assertDatabaseCount('backup_telegram_deliveries', 1);
        Queue::assertPushed(SendBackupToTelegramJob::class, 1);
    }

    public function test_run_key_prevents_duplicate_send_when_backup_job_retries(): void
    {
        Queue::fake();

        $service = app(BackupFileDeliveryService::class);
        $runKey = 'database:2026-12-07 03:00:00';

        $this->assertTrue($service->stageAndQueue($this->backup(), $this->file('a.sql.gz'), $runKey));

        $secondFile = $this->file('b.sql.gz');
        $this->assertFalse($service->stageAndQueue($this->backup(), $secondFile, $runKey));

        $this->assertFileExists($secondFile);
        $this->assertDatabaseCount('backup_telegram_deliveries', 1);
        Queue::assertPushed(SendBackupToTelegramJob::class, 1);
    }

    /* ------------------------------------------------------------------ */
    /* Upload failure isolation                                            */
    /* ------------------------------------------------------------------ */

    public function test_upload_failure_is_recorded_but_telegram_channel_still_runs(): void
    {
        Queue::fake();

        $localPath = $this->file();

        $this->mock(DatabaseBackupService::class, function ($mock) use ($localPath) {
            $mock->shouldReceive('create')->once()->andReturn($localPath);
        });

        $this->mock(BackupStorageService::class, function ($mock) {
            $mock->shouldReceive('diskName')->andReturn('download-host');
            $mock->shouldReceive('buildPath')->andReturn('cmorgh-backups/database/x.sql.gz');
            $mock->shouldReceive('upload')->once()->andThrow(new RuntimeException('sftp down'));
        });

        $job = new BackupDatabaseJob('2026-12-07 03:00:00');

        try {
            $job->handle(
                app(DatabaseBackupService::class),
                app(BackupStorageService::class),
                app(BackupFileDeliveryService::class)
            );
            $this->fail('آپلود ناموفق باید مثل قبل استثنا پرتاب کند.');
        } catch (RuntimeException $e) {
            $this->assertSame('sftp down', $e->getMessage());
        }

        $record = Backup::firstOrFail();
        $this->assertSame('failed', $record->status);
        $this->assertStringContainsString('sftp down', (string) $record->error_message);

        $this->assertDatabaseHas('backup_telegram_deliveries', [
            'backup_id' => $record->id,
            'status' => 'pending',
        ]);
        Queue::assertPushed(SendBackupToTelegramJob::class, 1);
    }

    public function test_successful_upload_and_telegram_send_reach_both_destinations(): void
    {
        Queue::fake();

        $localPath = $this->file();

        $this->mock(DatabaseBackupService::class, function ($mock) use ($localPath) {
            $mock->shouldReceive('create')->once()->andReturn($localPath);
        });

        $this->mock(BackupStorageService::class, function ($mock) {
            $mock->shouldReceive('diskName')->andReturn('download-host');
            $mock->shouldReceive('buildPath')->andReturn('cmorgh-backups/database/x.sql.gz');
            $mock->shouldReceive('upload')->once()->andReturn([
                'folder' => 'cmorgh-backups/database',
                'filename' => 'database-2026-12-07.sql.gz',
                'path' => 'cmorgh-backups/database/x.sql.gz',
                'size' => 123,
                'checksum' => str_repeat('a', 64),
                'encrypted' => false,
            ]);
        });

        (new BackupDatabaseJob('2026-12-07 03:00:00'))->handle(
            app(DatabaseBackupService::class),
            app(BackupStorageService::class),
            app(BackupFileDeliveryService::class)
        );

        $record = Backup::firstOrFail();
        $this->assertSame('success', $record->status);
        $this->assertSame('cmorgh-backups/database/x.sql.gz', $record->path);

        $delivery = BackupTelegramDelivery::firstOrFail();
        $this->assertSame('pending', $delivery->status);
        $this->assertFileExists($delivery->staged_path);
        Queue::assertPushed(SendBackupToTelegramJob::class, 1);

        Http::fake([
            'api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 12]], 200),
        ]);

        (new SendBackupToTelegramJob($delivery->id))->handle(app(BackupFileDeliveryService::class));

        $this->assertSame('sent', $delivery->fresh()->status);
        $this->assertFalse(is_file($delivery->fresh()->staged_path ?? ''));
    }

    public function test_failed_backup_creation_never_queues_telegram(): void
    {
        Queue::fake();

        $this->mock(DatabaseBackupService::class, function ($mock) {
            $mock->shouldReceive('create')->once()->andThrow(new RuntimeException('mysqldump failed'));
        });

        $this->mock(BackupStorageService::class, function ($mock) {
            $mock->shouldReceive('diskName')->andReturn('download-host');
        });

        try {
            (new BackupDatabaseJob())->handle(
                app(DatabaseBackupService::class),
                app(BackupStorageService::class),
                app(BackupFileDeliveryService::class)
            );
            $this->fail('ساخت ناموفق بکاپ باید استثنا پرتاب کند.');
        } catch (RuntimeException $e) {
            $this->assertSame('mysqldump failed', $e->getMessage());
        }

        $this->assertSame('failed', Backup::firstOrFail()->status);
        $this->assertDatabaseCount('backup_telegram_deliveries', 0);
        // The existing "backup failed" text alert may still fire; no FILE may be queued.
        Queue::assertNotPushed(SendBackupToTelegramJob::class);
    }

    public function test_disabled_channel_does_not_change_successful_upload(): void
    {
        Queue::fake();

        TelegramNotificationSetting::forEvent(TelegramNotificationEvent::BackupFile)
            ->update(['enabled' => false]);

        $localPath = $this->file();

        $this->mock(DatabaseBackupService::class, function ($mock) use ($localPath) {
            $mock->shouldReceive('create')->once()->andReturn($localPath);
        });

        $this->mock(BackupStorageService::class, function ($mock) {
            $mock->shouldReceive('diskName')->andReturn('download-host');
            $mock->shouldReceive('buildPath')->andReturn('cmorgh-backups/database/x.sql.gz');
            $mock->shouldReceive('upload')->once()->andReturn([
                'folder' => 'cmorgh-backups/database',
                'filename' => 'database-2026-12-07.sql.gz',
                'path' => 'cmorgh-backups/database/x.sql.gz',
                'size' => 123,
                'checksum' => str_repeat('a', 64),
                'encrypted' => false,
            ]);
        });

        (new BackupDatabaseJob('2026-12-07 03:00:00'))->handle(
            app(DatabaseBackupService::class),
            app(BackupStorageService::class),
            app(BackupFileDeliveryService::class)
        );

        $record = Backup::firstOrFail();
        $this->assertSame('success', $record->status);
        $this->assertFileDoesNotExist($localPath);
        $this->assertDatabaseCount('backup_telegram_deliveries', 0);
        $this->assertFalse(is_dir(storage_path('app/private/backup-delivery'))
            && count(File::files(storage_path('app/private/backup-delivery'))) > 0);
        Queue::assertNothingPushed();
    }

    /* ------------------------------------------------------------------ */
    /* Delivery                                                            */
    /* ------------------------------------------------------------------ */

    public function test_delivery_streams_document_and_marks_sent(): void
    {
        $multipart = null;

        Http::fake(function ($request) use (&$multipart) {
            $multipart = $request->body();

            return Http::response(['ok' => true, 'result' => ['message_id' => 77]], 200);
        });

        $backup = $this->backup();
        $delivery = $this->delivery($backup, $this->file());

        (new SendBackupToTelegramJob($delivery->id))->handle(app(BackupFileDeliveryService::class));

        $delivery->refresh();
        $this->assertSame('sent', $delivery->status);
        $this->assertNotNull($delivery->sent_at);
        $this->assertSame(77, $delivery->telegram_message_id);
        $this->assertSame(1, $delivery->attempts);
        $this->assertFalse(is_file($delivery->staged_path));
        $this->assertStringContainsString('بکاپ', (string) $delivery->message);

        Http::assertSent(fn ($request) => str_contains($request->url(), '/sendDocument')
            && $request->method() === 'POST'
            && $request->isMultipart());

        // The payload must travel as multipart fields next to the file.
        $this->assertStringContainsString('name="chat_id"', (string) $multipart);
        $this->assertStringContainsString('100000001', (string) $multipart);
        $this->assertStringContainsString('name="caption"', (string) $multipart);
        $this->assertStringContainsString('name="document"', (string) $multipart);
    }

    public function test_staged_file_is_kept_until_every_recipient_finishes(): void
    {
        Http::fake([
            'api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 78]], 200),
        ]);

        TelegramRecipient::create(['name' => 'مدیر دوم', 'chat_id' => '100000002', 'is_active' => true]);

        Queue::fake();
        $backup = $this->backup();
        app(BackupFileDeliveryService::class)->stageAndQueue($backup, $this->file());

        $rows = BackupTelegramDelivery::orderBy('id')->get();
        $this->assertCount(2, $rows);

        (new SendBackupToTelegramJob($rows[0]->id))->handle(app(BackupFileDeliveryService::class));
        $this->assertFileExists($rows[0]->fresh()->staged_path);

        (new SendBackupToTelegramJob($rows[1]->id))->handle(app(BackupFileDeliveryService::class));
        $this->assertNull($rows[0]->fresh()->staged_path);
        $this->assertNull($rows[1]->fresh()->staged_path);
    }

    public function test_telegram_failure_does_not_change_a_successful_upload_status(): void
    {
        Http::fake([
            'api.telegram.org/*' => Http::response(['ok' => false, 'description' => 'Bad Gateway', 'error_code' => 502], 502),
        ]);

        $backup = $this->backup(['status' => 'success']);
        $delivery = $this->delivery($backup, $this->file());

        $job = new SendBackupToTelegramJob($delivery->id);

        try {
            $job->handle(app(BackupFileDeliveryService::class));
            $this->fail('خطای موقت شبکه باید برای Retry پرتاب شود.');
        } catch (TelegramApiException $e) {
            $this->assertStringNotContainsString($this->token, $e->getMessage());
        }

        $this->assertSame('success', $backup->fresh()->status);
        $this->assertSame('sending', $delivery->fresh()->status);
        $this->assertNotNull($delivery->fresh()->error);

        $job->failed(new RuntimeException('network down'));

        $delivery->refresh();
        $this->assertSame('failed', $delivery->status);
        $this->assertStringContainsString('network down', (string) $delivery->error);
        $this->assertSame('success', $backup->fresh()->status);
        // The file is kept so the failure can be retried without a new backup.
        $this->assertFileExists($delivery->staged_path);
    }

    public function test_permanent_api_error_is_not_retried(): void
    {
        Http::fake([
            'api.telegram.org/*' => Http::response(['ok' => false, 'description' => 'Unauthorized', 'error_code' => 401], 401),
        ]);

        $backup = $this->backup();
        $delivery = $this->delivery($backup, $this->file());

        (new SendBackupToTelegramJob($delivery->id))->handle(app(BackupFileDeliveryService::class));

        $delivery->refresh();
        $this->assertSame('failed', $delivery->status);
        $this->assertStringContainsString('Unauthorized', (string) $delivery->error);
        $this->assertStringNotContainsString($this->token, (string) $delivery->error);
    }

    public function test_missing_staged_file_fails_without_creating_a_backup(): void
    {
        $backup = $this->backup();
        $delivery = $this->delivery($backup, $this->tmpDir . '/does-not-exist.sql.gz');

        $before = Backup::count();

        (new SendBackupToTelegramJob($delivery->id))->handle(app(BackupFileDeliveryService::class));

        $delivery->refresh();
        $this->assertSame('failed', $delivery->status);
        $this->assertStringContainsString('پیدا نشد', (string) $delivery->error);
        $this->assertSame($before, Backup::count());
    }

    public function test_oversized_file_is_reported_and_never_uploaded_to_telegram(): void
    {
        Http::fake([
            'api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 5]], 200),
        ]);

        BackupSetting::current()->update(['telegram_backup_max_size_mb' => 1]);

        $backup = $this->backup(['size' => 2 * 1024 * 1024]);
        $delivery = $this->delivery($backup, $this->file('big.sql.gz', 2 * 1024 * 1024));

        (new SendBackupToTelegramJob($delivery->id))->handle(app(BackupFileDeliveryService::class));

        $delivery->refresh();
        $this->assertSame('too_large', $delivery->status);
        $this->assertStringContainsString('بیشتر', (string) $delivery->error);

        Http::assertSent(fn ($request) => str_contains($request->url(), '/sendMessage'));
        Http::assertNotSent(fn ($request) => str_contains($request->url(), '/sendDocument'));
    }

    public function test_retry_resets_failed_delivery_only_when_file_exists(): void
    {
        Queue::fake();

        $backup = $this->backup();
        $delivery = $this->delivery($backup, $this->file(), ['status' => 'failed', 'error' => 'boom']);

        $service = app(BackupFileDeliveryService::class);

        $this->assertTrue($service->retryDelivery($delivery->id));
        $this->assertSame('pending', $delivery->fresh()->status);
        $this->assertNull($delivery->fresh()->error);
        Queue::assertPushed(SendBackupToTelegramJob::class, 1);

        @unlink($delivery->fresh()->staged_path);
        $this->assertFalse($service->retryDelivery($delivery->id));
    }

    public function test_caption_reports_real_upload_failure(): void
    {
        $backup = $this->backup([
            'status' => 'failed',
            'error_message' => 'sftp down',
        ]);

        $delivery = $this->delivery($backup, $this->file());

        $caption = app(BackupFileDeliveryService::class)->caption($backup, $delivery);

        $this->assertStringContainsString('ناموفق', $caption);
        $this->assertStringContainsString('sftp down', $caption);
        $this->assertStringContainsString('تلگرام', $caption);
        $this->assertStringContainsString($backup->filename, $caption);
    }

    public function test_status_message_can_be_disabled(): void
    {
        BackupSetting::current()->update(['telegram_backup_notify_status' => false]);

        $backup = $this->backup();
        $delivery = $this->delivery($backup, $this->file());

        $caption = app(BackupFileDeliveryService::class)->caption($backup, $delivery);

        $this->assertStringNotContainsString('وضعیت آپلود', $caption);
        $this->assertStringContainsString($delivery->file_name, $caption);
    }

    public function test_test_file_send_uses_the_document_endpoint(): void
    {
        Http::fake([
            'api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 9]], 200),
        ]);

        $result = app(BackupFileDeliveryService::class)->sendTestFile('100000001');

        $this->assertTrue($result['ok']);
        Http::assertSent(fn ($request) => str_contains($request->url(), '/sendDocument'));
    }

    /* ------------------------------------------------------------------ */
    /* Staging hygiene                                                     */
    /* ------------------------------------------------------------------ */

    public function test_prune_removes_stale_files_and_closes_abandoned_deliveries(): void
    {
        $backup = $this->backup();

        $stagingDir = app(BackupFileDeliveryService::class)->stagingDirectory();
        File::ensureDirectoryExists($stagingDir, 0700);
        $path = $stagingDir . DIRECTORY_SEPARATOR . 'stale.sql.gz';
        file_put_contents($path, 'stale');

        $delivery = $this->delivery($backup, $path);
        touch($path, now()->subDays(2)->getTimestamp());
        $delivery->forceFill(['created_at' => now()->subDays(2)])->save();

        $result = app(BackupFileDeliveryService::class)->pruneStaging(24);

        $this->assertGreaterThanOrEqual(1, $result['files']);
        $this->assertSame(1, $result['deliveries']);
        $this->assertFalse(is_file($path));
        $this->assertSame('failed', $delivery->fresh()->status);
        $this->assertNull($delivery->fresh()->staged_path);
    }

    /* ------------------------------------------------------------------ */
    /* Admin panel                                                         */
    /* ------------------------------------------------------------------ */

    public function test_admin_can_enable_and_configure_backup_file_delivery(): void
    {
        $admin = User::withoutEvents(fn () => User::create([
            'name' => 'مدیر',
            'phone' => '0912' . random_int(1000000, 9999999),
            'role' => 'admin',
            'password' => 'secret123',
            'is_active' => 1,
        ]));

        Livewire::actingAs($admin)
            ->test(BackupManager::class)
            ->call('openTelegramSettings')
            ->set('telegramEnabled', true)
            ->set('telegramTypes', ['database'])
            ->set('telegramMaxSizeMb', 40)
            ->set('telegramNotifyStatus', false)
            ->call('saveTelegramSettings')
            ->assertHasNoErrors();

        $this->assertTrue(
            TelegramNotificationSetting::forEvent(TelegramNotificationEvent::BackupFile)->fresh()->enabled
        );

        $settings = BackupSetting::current()->fresh();
        $this->assertSame(['database'], $settings->telegram_backup_types);
        $this->assertSame(40, $settings->telegram_backup_max_size_mb);
        $this->assertFalse($settings->telegram_backup_notify_status);
    }

    /* ------------------------------------------------------------------ */
    /* Helpers                                                             */
    /* ------------------------------------------------------------------ */

    private function backup(array $overrides = []): Backup
    {
        return Backup::create(array_merge([
            'type' => 'database',
            'device_id' => null,
            'device_name' => null,
            'disk' => 'download-host',
            'folder' => 'cmorgh-backups/database/2026-12-07',
            'filename' => 'database-2026-12-07_03-00-00.sql.gz',
            'path' => 'cmorgh-backups/database/2026-12-07/database-2026-12-07_03-00-00.sql.gz',
            'size' => 1024,
            'status' => 'success',
            'started_at' => now()->subMinute(),
            'finished_at' => now(),
        ], $overrides));
    }

    private function file(string $name = 'database-2026-12-07_03-00-00.sql.gz', int $bytes = 1024): string
    {
        $path = $this->tmpDir . DIRECTORY_SEPARATOR . $name;
        file_put_contents($path, str_repeat('A', $bytes));

        return $path;
    }

    private function delivery(Backup $backup, string $path, array $overrides = []): BackupTelegramDelivery
    {
        return BackupTelegramDelivery::create(array_merge([
            'backup_id' => $backup->id,
            'chat_id' => '100000001',
            'recipient_name' => 'مدیر اصلی',
            'status' => 'pending',
            'attempts' => 0,
            'file_name' => basename($path),
            'file_size' => is_file($path) ? filesize($path) : 0,
            'staged_path' => $path,
            'parse_mode' => 'HTML',
        ], $overrides));
    }
}
