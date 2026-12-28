<?php

declare(strict_types=1);

use Phattarachai\TaskRunsLaravel\Models\TaskRun;

test('finished runs older than the retention window are pruned, active and recent ones kept', function (): void {
    config()->set('task-runs.retention_days', 7);

    $oldFinished = TaskRun::query()->create(['type' => 'a', 'status' => TaskRun::SUCCESS]);
    $oldActive = TaskRun::query()->create(['type' => 'b', 'status' => TaskRun::RUNNING]);
    $recent = TaskRun::query()->create(['type' => 'a', 'status' => TaskRun::SUCCESS]);

    TaskRun::query()->whereKey($oldFinished->id)->update(['created_at' => now()->subDays(8)]);
    TaskRun::query()->whereKey($oldActive->id)->update(['created_at' => now()->subDays(8)]);

    $this->artisan('model:prune', ['--model' => [TaskRun::class]])->assertSuccessful();

    expect(TaskRun::query()->orderBy('id')->pluck('type')->all())->toBe(['b', 'a']);
});

test('a null retention keeps everything', function (): void {
    config()->set('task-runs.retention_days', null);

    $old = TaskRun::query()->create(['type' => 'a', 'status' => TaskRun::SUCCESS]);
    TaskRun::query()->whereKey($old->id)->update(['created_at' => now()->subYears(3)]);

    $this->artisan('model:prune', ['--model' => [TaskRun::class]])->assertSuccessful();

    expect(TaskRun::query()->count())->toBe(1);
});

test('finished runs are kept for 90 days by default', function (): void {
    expect(config('task-runs.retention_days'))->toBe(90);
});

test('the last run of each type, subject and status outlives the retention window', function (): void {
    config()->set('task-runs.retention_days', 7);

    $runs = collect([
        ['type' => 'sync', 'status' => TaskRun::SUCCESS],
        ['type' => 'sync', 'status' => TaskRun::SUCCESS],
        ['type' => 'sync', 'status' => TaskRun::FAILED],
        ['type' => 'sync', 'status' => TaskRun::SUCCESS, 'subject_type' => 'library', 'subject_id' => 1],
    ])->map(fn (array $attributes): TaskRun => TaskRun::query()->create($attributes));

    TaskRun::query()->update(['created_at' => now()->subDays(8)]);

    $this->artisan('model:prune', ['--model' => [TaskRun::class]])->assertSuccessful();

    expect(TaskRun::query()->orderBy('id')->pluck('id')->all())
        ->toBe($runs->skip(1)->pluck('id')->values()->all());
});
