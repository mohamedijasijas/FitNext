<?php

namespace App\Services;

use App\Models\Gym;
use App\Models\WorkoutSession;
use Carbon\CarbonImmutable;

class WorkoutProgressService
{
    public function range(Gym $gym, array $input): array
    {
        $today = CarbonImmutable::now($gym->timezone);
        $from = $input['from'] ?? $today->subDays(29)->toDateString();
        $to = $input['to'] ?? $today->toDateString();
        $days = CarbonImmutable::parse($from)->diffInDays(CarbonImmutable::parse($to), false);
        if ($days < 0 || $days > 365 || $to > $today->toDateString()) {
            throw \Illuminate\Validation\ValidationException::withMessages(['to' => ['Use an ordered range of at most 366 days ending no later than gym-local today.']]);
        }
        return [$from, $to];
    }

    private function sessions(Gym $gym, int $memberId, string $from, string $to)
    {
        return WorkoutSession::where('gym_id', $gym->id)->where('member_id', $memberId)->whereDate('workout_date', '>=', $from)
->whereDate('workout_date', '<=', $to)->select(['id', 'status', 'workout_date', 'workout_snapshot', 'set_results'])->orderByDesc('workout_date')->orderByDesc('id')->cursor();
    }

    private function emptyStats(): array
    {
        return ['completed_sets' => 0, 'skipped_sets' => 0, 'total_reps' => 0, 'total_duration_seconds' => 0,
            'bodyweight_sets' => 0, 'unrecorded_load_sets' => 0, 'loads' => []];
    }

    private function add(array &$stats, array $row): void
    {
        if ($row['status'] === 'skipped') { $stats['skipped_sets']++; return; }
        if ($row['status'] !== 'completed') { return; }
        $stats['completed_sets']++;
        $stats['total_reps'] += (int) ($row['reps'] ?? 0);
        $stats['total_duration_seconds'] += (int) ($row['duration_seconds'] ?? 0);
        if (($row['weight_mode'] ?? null) === 'bodyweight') { $stats['bodyweight_sets']++; }
        elseif (! isset($row['weight'])) { $stats['unrecorded_load_sets']++; }
        if (! isset($row['weight'], $row['weight_unit'], $row['weight_mode'])) { return; }
        $key = $row['weight_unit'].':'.$row['weight_mode'];
        $stats['loads'][$key] ??= ['unit' => $row['weight_unit'], 'mode' => $row['weight_mode'], 'sets' => 0, 'rep_sets' => 0, 'max_cents' => 0, 'load_reps_cents' => 0];
        $bucket = &$stats['loads'][$key]; $cents = (int) round((float) $row['weight'] * 100);
        $bucket['sets']++; $bucket['max_cents'] = max($bucket['max_cents'], $cents);
        if (isset($row['reps'])) { $bucket['rep_sets']++; if ($row['weight_mode'] !== 'assistance') { $bucket['load_reps_cents'] += $cents * (int) $row['reps']; } }
        unset($bucket);
    }

    private function finish(array $stats): array
    {
        ksort($stats['loads']); $buckets = [];
        foreach ($stats['loads'] as $bucket) {
            $buckets[] = ['unit' => $bucket['unit'], 'mode' => $bucket['mode'], 'sets' => $bucket['sets'], 'rep_sets' => $bucket['rep_sets'],
                'max_recorded_weight' => number_format($bucket['max_cents'] / 100, 2, '.', ''),
                'load_reps' => $bucket['mode'] === 'assistance' || $bucket['rep_sets'] === 0 ? null : number_format($bucket['load_reps_cents'] / 100, 2, '.', '')];
        }
        $stats['loads'] = $buckets; return $stats;
    }

    public function summary(Gym $gym, int $memberId, string $from, string $to): array
    {
        $counts = ['completed' => 0, 'abandoned' => 0, 'in_progress' => 0]; $daily = [];
        for ($day = CarbonImmutable::parse($from); $day->toDateString() <= $to; $day = $day->addDay()) {
            $daily[$day->toDateString()] = ['date' => $day->toDateString(), 'completed_sessions' => 0, 'abandoned_sessions' => 0, 'in_progress_sessions' => 0, 'completed_sets' => 0, 'skipped_sets' => 0];
        }
        $stats = $this->emptyStats();
        foreach ($this->sessions($gym, $memberId, $from, $to) as $session) {
            $counts[$session->status]++; $date = $session->workout_date->format('Y-m-d');
            $daily[$date][$session->status.'_sessions']++;
            if ($session->status !== 'completed') { continue; }
            foreach ($session->set_results as $row) {
                $this->add($stats, $row);
                if ($row['status'] === 'completed') { $daily[$date]['completed_sets']++; }
                elseif ($row['status'] === 'skipped') { $daily[$date]['skipped_sets']++; }
            }
        }
        // Loads across different exercises are deliberately not combined in the summary.
        unset($stats['loads']);
        return ['sessions' => $counts, 'started_sessions' => array_sum($counts), 'performance' => $stats, 'daily' => array_values($daily)];
    }

    public function exercises(Gym $gym, int $memberId, string $from, string $to): array
    {
        $items = [];
        foreach ($this->sessions($gym, $memberId, $from, $to) as $session) {
            if ($session->status !== 'completed') { continue; }
            foreach ($session->set_results as $row) {
                if ($row['status'] !== 'completed') { continue; }
                $entry = $session->workout_snapshot['day']['exercises'][(int) $row['exercise_position'] - 1] ?? null;
                if (! $entry) { continue; }
                $id = (int) $entry['exercise_id'];
                $items[$id] ??= ['exercise_id' => $id, 'name' => $entry['exercise']['name'], 'last_workout_date' => $session->workout_date->format('Y-m-d'), 'completed_sets' => 0];
                $items[$id]['completed_sets']++;
            }
        }
        return array_values($items);
    }

    public function exercise(Gym $gym, int $memberId, int $exerciseId, string $from, string $to, int $page): array
    {
        $overall = $this->emptyStats(); $series = []; $name = null;
        foreach ($this->sessions($gym, $memberId, $from, $to) as $session) {
            if ($session->status !== 'completed') { continue; }
            $stats = $this->emptyStats(); $matched = false;
            foreach ($session->set_results as $row) {
                $entry = $session->workout_snapshot['day']['exercises'][(int) $row['exercise_position'] - 1] ?? null;
                if (! $entry || (int) $entry['exercise_id'] !== $exerciseId) { continue; }
                $matched = true; $name ??= $entry['exercise']['name']; $this->add($stats, $row); $this->add($overall, $row);
            }
            if ($matched) { $series[] = ['session_id' => $session->id, 'date' => $session->workout_date->format('Y-m-d'), 'performance' => $this->finish($stats)]; }
        }
        abort_unless($name !== null, 404, 'No completed-session record for this exercise in the selected range.');
        return ['data' => ['exercise_id' => $exerciseId, 'name' => $name, 'performance' => $this->finish($overall), 'series' => array_slice($series, ($page - 1) * 20, 20)],
            'pagination' => ['current_page' => $page, 'last_page' => max(1, (int) ceil(count($series) / 20)), 'total' => count($series), 'per_page' => 20]];
    }
}
