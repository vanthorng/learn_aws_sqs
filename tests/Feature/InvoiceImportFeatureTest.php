<?php

use App\Actions\Imports\DispatchScheduledImports;
use App\Actions\Imports\NotifyImportOutcome;
use App\Enums\InvoiceImportStatus;
use App\Enums\TeamRole;
use App\Jobs\ProcessInvoiceImport;
use App\Models\InvoiceImport;
use App\Models\QuickbooksConnection;
use App\Models\ScheduledImport;
use App\Models\Team;
use App\Models\TeamApiToken;
use App\Models\User;
use App\Notifications\InvoiceImportNotification;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

function importTestTeam(User $user, TeamRole $role = TeamRole::Owner): Team
{
    $team = Team::factory()->create();
    $team->members()->attach($user, ['role' => $role->value]);

    return $team;
}

function makeInvoiceImport(Team $team, User $user, InvoiceImportStatus $status = InvoiceImportStatus::Pending): InvoiceImport
{
    return InvoiceImport::create([
        'team_id' => $team->id,
        'uploaded_by' => $user->id,
        'status' => $status,
        'storage_disk' => 'local',
        'storage_path' => 'imports/test.xlsx',
        'original_filename' => 'Invoice.xlsx',
        'file_hash' => str_repeat('a', 64),
        'file_size' => 10,
    ]);
}

function makeScheduledImport(Team $team, User $user, array $attributes = []): ScheduledImport
{
    return ScheduledImport::create(array_merge([
        'team_id' => $team->id,
        'created_by' => $user->id,
        'status' => 'scheduled',
        'scheduled_for' => now()->addHour(),
        'storage_disk' => 'local',
        'storage_path' => 'scheduled-imports/test.xlsx',
        'original_filename' => 'Scheduled invoices.xlsx',
        'file_hash' => str_repeat('b', 64),
        'file_size' => 10,
    ], $attributes));
}

test('team members can view their team import workspace', function () {
    $user = User::factory()->create();
    $team = importTestTeam($user, TeamRole::Member);
    makeInvoiceImport($team, $user);

    $this->actingAs($user)->get(route('imports.index', $team))->assertOk();
});

test('recent imports follow the connected QuickBooks company', function () {
    $user = User::factory()->create();
    $team = importTestTeam($user);
    $legacy = makeInvoiceImport($team, $user);
    $first = makeInvoiceImport($team, $user);
    $first->update(['qbo_realm_id' => 'company-one']);
    $second = makeInvoiceImport($team, $user);
    $second->update(['qbo_realm_id' => 'company-two']);

    $connection = QuickbooksConnection::create([
        'team_id' => $team->id,
        'realm_id' => 'company-one',
        'access_token' => 'test',
        'refresh_token' => 'test',
        'access_token_expires_at' => now()->addHour(),
        'refresh_token_expires_at' => now()->addDay(),
    ]);

    $this->actingAs($user)->get(route('imports.index', $team))
        ->assertInertia(fn ($page) => $page->has('imports', 1)->where('imports.0.id', $first->id));
    $this->get(route('imports.show', [$team, $second]))->assertNotFound();
    $this->get(route('imports.show', [$team, $legacy]))->assertNotFound();

    $connection->update(['realm_id' => 'company-two']);
    $this->get(route('imports.index', $team))
        ->assertInertia(fn ($page) => $page->has('imports', 1)->where('imports.0.id', $second->id));
    $connection->update(['realm_id' => 'company-one']);
    $this->get(route('imports.index', $team))
        ->assertInertia(fn ($page) => $page->has('imports', 1)->where('imports.0.id', $first->id));
});

test('owners can delete finished imports and their workbook', function () {
    Storage::fake('local');
    $user = User::factory()->create();
    $team = importTestTeam($user);
    $import = makeInvoiceImport($team, $user, InvoiceImportStatus::Completed);
    Storage::disk('local')->put($import->storage_path, 'test');

    $this->actingAs($user)->delete(route('imports.destroy', [$team, $import]))
        ->assertRedirect(route('imports.index', $team));

    expect($import->fresh())->toBeNull();
    Storage::disk('local')->assertMissing($import->storage_path);
});

test('members cannot delete imports and active imports cannot be deleted', function () {
    $user = User::factory()->create();
    $team = importTestTeam($user, TeamRole::Member);
    $import = makeInvoiceImport($team, $user, InvoiceImportStatus::Completed);

    $this->actingAs($user)->delete(route('imports.destroy', [$team, $import]))->assertForbidden();
    $team->members()->updateExistingPivot($user->id, ['role' => TeamRole::Owner->value]);
    $import->update(['status' => InvoiceImportStatus::Processing]);
    $this->delete(route('imports.destroy', [$team, $import]))->assertStatus(422);
    expect($import->fresh())->not->toBeNull();
});

test('members cannot upload invoice imports', function () {
    $user = User::factory()->create();
    $team = importTestTeam($user, TeamRole::Member);

    $this->actingAs($user)
        ->post(route('imports.store', $team))
        ->assertForbidden();
});

test('team members cannot inspect another teams import', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $team = importTestTeam($user);
    $otherTeam = importTestTeam($other);
    $import = makeInvoiceImport($otherTeam, $other);

    $this->actingAs($user)->get(route('imports.show', [$team, $import]))->assertNotFound();
});

test('owners can requeue a failed import from its stored file', function () {
    Queue::fake();
    Storage::fake('local');
    $user = User::factory()->create();
    $team = importTestTeam($user);
    $import = makeInvoiceImport($team, $user, InvoiceImportStatus::Failed);
    Storage::disk('local')->put($import->storage_path, 'test');

    $this->actingAs($user)->post(route('imports.retry', [$team, $import]))->assertRedirect(route('imports.index', $team));

    expect($import->fresh()->status)->toBe(InvoiceImportStatus::Pending);
    Queue::assertPushed(ProcessInvoiceImport::class, fn (ProcessInvoiceImport $job) => $job->importId === $import->id);
});

test('owners can requeue a completed import with row errors', function () {
    Queue::fake();
    Storage::fake('local');
    $user = User::factory()->create();
    $team = importTestTeam($user);
    $import = makeInvoiceImport($team, $user, InvoiceImportStatus::Completed);
    $import->update(['failed_count' => 1]);
    Storage::disk('local')->put($import->storage_path, 'test');

    $this->actingAs($user)->post(route('imports.retry', [$team, $import]))->assertRedirect(route('imports.index', $team));

    expect($import->fresh()->status)->toBe(InvoiceImportStatus::Pending);
});

test('team members can view their team schedule but not another team schedule', function () {
    $user = User::factory()->create();
    $team = importTestTeam($user, TeamRole::Member);
    $other = User::factory()->create();
    $otherTeam = importTestTeam($other);
    makeScheduledImport($team, $user);
    makeScheduledImport($otherTeam, $other);

    $this->actingAs($user)
        ->get(route('schedules.index', $team))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('schedules', 1));
});

test('owners can cancel an upcoming scheduled import', function () {
    $user = User::factory()->create();
    $team = importTestTeam($user);
    $schedule = makeScheduledImport($team, $user);

    $this->actingAs($user)
        ->delete(route('schedules.cancel', [$team, $schedule]))
        ->assertRedirect(route('schedules.index', $team));

    expect($schedule->fresh()->status)->toBe('cancelled')
        ->and($schedule->fresh()->cancelled_at)->not->toBeNull();
});

test('due scheduled imports are converted into queued imports exactly once', function () {
    Queue::fake();
    $user = User::factory()->create();
    $team = importTestTeam($user);
    $schedule = makeScheduledImport($team, $user, ['scheduled_for' => now()->subMinute(), 'auto_sync_qbo' => true]);

    expect(app(DispatchScheduledImports::class)->handle())->toBe(1);

    $schedule->refresh();
    $import = InvoiceImport::find($schedule->invoice_import_id);

    expect($schedule->status)->toBe('dispatched')
        ->and($schedule->dispatched_at)->not->toBeNull()
        ->and($import)->not->toBeNull()
        ->and($import->auto_sync_qbo)->toBeTrue();
    Queue::assertPushed(ProcessInvoiceImport::class, fn (ProcessInvoiceImport $job) => $job->importId === $import->id);
    expect(app(DispatchScheduledImports::class)->handle())->toBe(0);
});

test('team API key can only inspect imports belonging to its team', function () {
    $user = User::factory()->create();
    $team = importTestTeam($user);
    $other = User::factory()->create();
    $otherTeam = importTestTeam($other);
    $import = makeInvoiceImport($team, $user);
    $otherImport = makeInvoiceImport($otherTeam, $other);
    $plainToken = 'imp_test_token';

    TeamApiToken::create([
        'team_id' => $team->id,
        'created_by' => $user->id,
        'name' => 'Test integration',
        'token_hash' => hash('sha256', $plainToken),
    ]);

    $this->withHeader('Authorization', "Bearer {$plainToken}")
        ->getJson("/api/v1/teams/{$team->slug}/imports/{$import->id}")
        ->assertOk()
        ->assertJsonPath('data.id', $import->id);

    $this->withHeader('Authorization', "Bearer {$plainToken}")
        ->getJson("/api/v1/teams/{$team->slug}/imports/{$otherImport->id}")
        ->assertNotFound();
});

test('API import endpoints reject a missing or revoked API key', function () {
    $user = User::factory()->create();
    $team = importTestTeam($user);
    $import = makeInvoiceImport($team, $user);

    $this->getJson("/api/v1/teams/{$team->slug}/imports/{$import->id}")->assertUnauthorized();

    TeamApiToken::create([
        'team_id' => $team->id,
        'created_by' => $user->id,
        'name' => 'Revoked key',
        'token_hash' => hash('sha256', 'imp_revoked_token'),
        'revoked_at' => now(),
    ]);

    $this->withHeader('Authorization', 'Bearer imp_revoked_token')
        ->getJson("/api/v1/teams/{$team->slug}/imports/{$import->id}")
        ->assertUnauthorized();
});

test('import outcomes notify both the uploader and import managers', function () {
    Notification::fake();
    $uploader = User::factory()->create();
    $team = importTestTeam($uploader, TeamRole::Member);
    $manager = User::factory()->create();
    $team->members()->attach($manager, ['role' => TeamRole::Owner->value]);
    $import = makeInvoiceImport($team, $uploader, InvoiceImportStatus::Completed);

    app(NotifyImportOutcome::class)->handle($import, 'import_completed');

    Notification::assertSentTo($uploader, InvoiceImportNotification::class);
    Notification::assertSentTo($manager, InvoiceImportNotification::class);
});
