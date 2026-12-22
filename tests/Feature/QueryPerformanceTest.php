<?php

use App\Models\Application;
use App\Models\ApplicationStatus;
use App\Models\ApplicationStatusLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed();
    Storage::fake('local');
    Mail::fake();

    // Seeded by TestApplicationSeeder.
    $this->fatpro    = User::where('email', 'kevin25.cloudspace@gmail.com')->firstOrFail();
    $this->fatproApp = Application::where('user_id', $this->fatpro->id)->firstOrFail();
});

/** Give an application a newer status. */
function perfSetStatus(Application $application, string $name): void
{
    ApplicationStatusLog::create([
        'application_id' => $application->id,
        'status_id'      => ApplicationStatus::firstOrCreate(['name' => $name])->id,
    ]);
}

/** The SQL of every query a callback runs. */
function perfQueries(callable $run): array
{
    $queries = [];
    DB::listen(function ($query) use (&$queries) {
        $queries[] = $query->sql;
    });

    $run();

    return $queries;
}

test('filtering on the latest status matches only each application\'s newest log, as before', function () {
    perfSetStatus($this->fatproApp, 'Submitted');
    perfSetStatus($this->fatproApp, 'Under Evaluation');

    $withStatus = fn (string $name) => Application::whereKey($this->fatproApp->id)
        ->whereHas('latestStatus', fn ($q) => $q->whereHas('status', fn ($s) => $s->where('name', $name)))
        ->exists();

    // An older log no longer counts; the newest does.
    expect($withStatus('Submitted'))->toBeFalse()
        ->and($withStatus('Under Evaluation'))->toBeTrue()
        // The dotted form and doesntHave() too.
        ->and(Application::whereKey($this->fatproApp->id)->whereHas('latestStatus.status', fn ($s) => $s->where('name', 'Under Evaluation'))->exists())->toBeTrue()
        ->and(Application::whereKey($this->fatproApp->id)->doesntHave('latestStatus')->exists())->toBeFalse();

    // Loading it still gives the newest.
    expect($this->fatproApp->fresh()->load('latestStatus.status')->latestStatus->status->name)->toBe('Under Evaluation');
});

test('the latest-status filter reads each application\'s own logs, not the whole log table grouped', function () {
    $sql = Application::whereHas('latestStatus.status', fn ($s) => $s->where('name', 'Submitted'))->toSql();

    expect(strtolower($sql))->not->toContain('group by')
        ->and(strtolower($sql))->not->toContain('max(')
        ->and($sql)->toContain('not exists');
});

test('a FATPro page asks "renewal in progress?" and "latest accreditation?" once, though the sidebar asks too', function () {
    $this->actingAs($this->fatpro);

    $queries = perfQueries(fn () => $this->get(route('applicant.ntc.index'))->assertOk());

    $renewalChecks = array_filter($queries, fn ($sql) => str_contains($sql, '"application_type" in') && str_contains($sql, 'application_status_logs'));
    $latestAccreditation = array_filter($queries, fn ($sql) => preg_match('/from "accreditations" where "user_id" = \? order by "created_at" desc limit 1/', $sql));

    expect($renewalChecks)->toHaveCount(1)
        ->and($latestAccreditation)->toHaveCount(1);
});

test('the NTC page\'s reference lists come from the cache after the first visit', function () {
    $this->actingAs($this->fatpro);
    $this->get(route('applicant.ntc.index'))->assertOk();

    $queries = perfQueries(fn () => $this->get(route('applicant.ntc.index'))->assertOk());

    foreach (['ntc_training_types', 'ntc_training_modes', 'ntc_document_types', 'ptr_document_types'] as $table) {
        $fullReads = array_filter($queries, fn ($sql) => preg_match('/^select \* from "' . $table . '"( order by "sort_order" asc)?$/', $sql));
        expect($fullReads)->toBeEmpty("{$table} was read again");
    }
});
