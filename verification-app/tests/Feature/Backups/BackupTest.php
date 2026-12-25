<?php

namespace Tests\Feature\Backups;

use App\Models\AuditLog;
use App\Models\VerificationDocument;
use App\Services\Backups\BackupService;
use App\Services\Backups\DatabaseDumper;
use App\Services\Verifications\DocumentStorage;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Verifications\VerificationTestCase;

/**
 * Backups are encrypted, read back complete, refuse changed or cut-short
 * files and the wrong key, and restore into another database with the same
 * data: the restore drill, automated.
 */
class BackupTest extends VerificationTestCase
{
    private string $drillDatabase;

    private string $filesTo;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('backups');
        foreach (['verification_documents', 'verification_pdfs', 'imports'] as $disk) {
            Storage::fake($disk);
        }

        $this->drillDatabase = (string) env('RESTORE_DRILL_DATABASE', 'verification_restore_drill');
        $this->filesTo = sys_get_temp_dir().'/restore-drill-'.uniqid();
        // A separate connection for creating and dropping the drill database, so the
        // test's own transaction (RefreshDatabase) is never committed by it.
        $default = (string) config('database.default');
        config([
            'database.connections.drill_admin' => config("database.connections.{$default}"),
            'database.connections.drill' => [...(array) config("database.connections.{$default}"), 'database' => $this->drillDatabase],
        ]);
    }

    protected function tearDown(): void
    {
        try {
            DB::connection('drill_admin')->statement("DROP DATABASE IF EXISTS `{$this->drillDatabase}`");
        } catch (QueryException) {
            // Not allowed to (or never created): nothing to drop.
        } finally {
            DB::disconnect('drill_admin');
            DB::disconnect('drill');
            if (is_dir($this->filesTo)) {
                exec('rm -rf '.escapeshellarg($this->filesTo));
            }
            parent::tearDown();
        }
    }

    private function withData(): VerificationDocument
    {
        $record = $this->createThroughForm($this->shortPayload(['status' => 'pending', 'eligibility_status' => null]));
        $path = tempnam(sys_get_temp_dir(), 'doc');
        file_put_contents($path, "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n");
        $this->actingAs($this->employee)->post(route('verifications.documents.store', $record), [
            'file' => new UploadedFile($path, 'card.pdf', null, null, true),
        ])->assertSessionHasNoErrors();

        return VerificationDocument::query()->sole();
    }

    private function backupName(): string
    {
        return (string) app(BackupService::class)->latest();
    }

    public function test_a_backup_is_encrypted_and_reads_back_complete(): void
    {
        $this->withData();

        $this->artisan('backup:run')->assertSuccessful();
        $name = $this->backupName();
        $this->assertMatchesRegularExpression(BackupService::PATTERN, $name);

        $raw = (string) Storage::disk('backups')->get($name);
        $this->assertStringStartsWith('LUMORABK1', $raw);
        foreach (['Testpatient', 'XZT 123-456', 'CREATE TABLE', 'verification_records', '%PDF'] as $plain) {
            $this->assertStringNotContainsString($plain, $raw);
        }

        $this->artisan('backup:verify')->expectsOutputToContain('is complete')->assertSuccessful();
        $created = AuditLog::query()->where('action', 'backup.created')->sole();
        $this->assertSame($name, $created->meta['name'] ?? null);
        $this->assertSame(1, $created->meta['files'] ?? null);
        $this->assertSame(1, AuditLog::query()->where('action', 'backup.verified')->count());
    }

    public function test_a_changed_or_cut_short_backup_fails_its_check(): void
    {
        $this->withData();
        $this->artisan('backup:run')->assertSuccessful();
        $name = $this->backupName();
        $raw = (string) Storage::disk('backups')->get($name);

        $changed = $raw;
        $middle = intdiv(strlen($raw), 2);
        $changed[$middle] = chr(ord($raw[$middle]) ^ 1);
        Storage::disk('backups')->put($name, $changed);
        $this->artisan('backup:verify', ['name' => $name])->assertFailed();

        Storage::disk('backups')->put($name, substr($raw, 0, strlen($raw) - 100));
        $this->artisan('backup:verify', ['name' => $name])->expectsOutputToContain('incomplete')->assertFailed();

        $this->assertSame(2, AuditLog::query()->where('action', 'backup.verify_failed')->count());
    }

    public function test_the_wrong_key_cant_read_a_backup(): void
    {
        $this->artisan('backup:run')->assertSuccessful();

        config(['lumora.backups.key' => 'base64:'.base64_encode(random_bytes(32))]);

        $this->artisan('backup:verify')->expectsOutputToContain('key is wrong')->assertFailed();
    }

    public function test_the_restore_drill_brings_back_the_same_data(): void
    {
        $document = $this->withData();
        $this->artisan('backup:run')->assertSuccessful();
        try {
            DB::connection('drill_admin')->statement("CREATE DATABASE `{$this->drillDatabase}`");
        } catch (QueryException $e) {
            $this->markTestSkipped("The test database user can't create {$this->drillDatabase} (see docker/db/init.sql): {$e->getMessage()}");
        }

        $this->artisan('backup:restore', [
            'name' => $this->backupName(),
            '--database' => $this->drillDatabase,
            '--files-to' => $this->filesTo,
        ])
            ->expectsOutputToContain('Rows in the copy')
            ->expectsOutputToContain("reads with this server's APP_KEY")
            ->expectsOutputToContain('Restored')
            ->assertSuccessful();

        // Every table, with the same rows.
        $live = DB::connection();
        $drill = DB::connection('drill');
        /** @var list<string> $skip */
        $skip = config('lumora.backups.skip_data');
        $tables = DatabaseDumper::tables($live);
        $this->assertSame($tables, DatabaseDumper::tables($drill));
        foreach ($tables as $table) {
            if (! in_array($table, [...$skip, 'audit_logs'], true)) {
                $this->assertSame($live->table($table)->count(), $drill->table($table)->count(), "Rows in {$table}");
            }
        }
        // The audit log as it was at the backup: "backup created" and "backup restored" came after.
        $this->assertSame($live->table('audit_logs')->count() - 2, $drill->table('audit_logs')->count());

        // Encrypted values still decrypt with the same APP_KEY.
        $memberId = (string) $drill->table('verification_records')->value('member_id_enc');
        $this->assertSame('XZT 123-456', Crypt::decryptString($memberId));

        // The attachment comes back byte for byte (still encrypted, as on disk).
        $this->assertSame(
            Storage::disk(DocumentStorage::DISK)->get((string) $document->storage_path),
            file_get_contents($this->filesTo.'/verification_documents/'.$document->storage_path),
        );
        $restored = AuditLog::query()->where('action', 'backup.restored')->sole();
        $this->assertTrue($restored->meta['app_key_matches'] ?? null);
    }

    public function test_the_drill_flags_a_backup_made_with_another_app_key(): void
    {
        $this->withData();
        $this->artisan('backup:run')->assertSuccessful();
        try {
            DB::connection('drill_admin')->statement("CREATE DATABASE `{$this->drillDatabase}`");
        } catch (QueryException $e) {
            $this->markTestSkipped("The test database user can't create {$this->drillDatabase}: {$e->getMessage()}");
        }

        // As if this server had been set up with a different APP_KEY.
        config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);
        app()->forgetInstance('encrypter');
        Crypt::clearResolvedInstance('encrypter');

        $this->artisan('backup:restore', ['name' => $this->backupName(), '--database' => $this->drillDatabase])
            ->expectsOutputToContain('does NOT read with this server')
            ->assertFailed();
    }

    public function test_restoring_over_the_live_database_is_refused(): void
    {
        $this->artisan('backup:run')->assertSuccessful();

        $this->artisan('backup:restore', ['name' => $this->backupName(), '--database' => DB::connection()->getDatabaseName()])
            ->expectsOutputToContain('refused')
            ->assertFailed();
    }

    public function test_old_backups_are_pruned(): void
    {
        $disk = Storage::disk('backups');
        $names = [];
        for ($day = now()->setDate(2026, 8, 1); $day->lessThanOrEqualTo(now()->setDate(2026, 12, 24)); $day = $day->addDay()) {
            $names[] = 'lumora-backup-'.$day->format('Y-m-d').'-070000.lbk';
        }
        for ($month = 1; $month <= 12; $month++) {
            $names[] = sprintf('lumora-backup-2025-%02d-01-070000.lbk', $month);
        }
        foreach ($names as $name) {
            $disk->put($name, 'x');
        }

        $deleted = app(BackupService::class)->prune();

        // The last 35 days, and the first backup of each of the last 12 months.
        $disk->assertExists('lumora-backup-2026-11-20-070000.lbk');
        $disk->assertMissing('lumora-backup-2026-11-19-070000.lbk');
        $disk->assertExists('lumora-backup-2026-11-01-070000.lbk');
        $disk->assertExists('lumora-backup-2025-06-01-070000.lbk');
        $disk->assertMissing('lumora-backup-2025-05-01-070000.lbk');
        $this->assertCount(46, $disk->files());
        $this->assertCount(count($names) - 46, $deleted);
    }

    public function test_a_backup_needs_its_key(): void
    {
        config(['lumora.backups.key' => null]);

        $this->artisan('backup:run')->expectsOutputToContain('BACKUP_KEY is missing')->assertFailed();
        $this->assertSame(1, AuditLog::query()->where('action', 'backup.failed')->count());
    }

    public function test_backups_are_scheduled_nightly_in_central_time(): void
    {
        $events = collect(app(Schedule::class)->events())
            ->mapWithKeys(fn (Event $event): array => [
                (string) preg_replace('/^.*artisan.? /', '', (string) $event->command) => $event,
            ]);

        foreach (['backup:run' => '0 2 * * *', 'backup:verify' => '30 2 * * *', 'imports:purge-raw' => '0 3 * * *'] as $command => $cron) {
            $this->assertTrue($events->has($command), "{$command} is not scheduled");
            $this->assertSame($cron, $events[$command]->expression);
            $this->assertSame('America/Chicago', (string) $events[$command]->timezone);
            // Output is captured (not thrown away) so a failure can be emailed to LUMORA_OPS_EMAIL.
            $this->assertNotSame($events[$command]->getDefaultOutput(), $events[$command]->output, "{$command} failures aren't emailed");
        }
        $this->assertTrue($events['backup:run']->withoutOverlapping);

        $worker = $events['queue:work --stop-when-empty --max-time=50'] ?? null;
        $this->assertNotNull($worker, 'The queue worker is not scheduled');
        $this->assertSame('* * * * *', $worker->expression);
        $this->assertTrue($worker->withoutOverlapping);
        $this->assertSame('queue:work --stop-when-empty --max-time=50', $events->keys()->last());
    }
}
