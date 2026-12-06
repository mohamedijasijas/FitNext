# Module 10 API

Prefix `/api/v1/gyms/{gym}`. Active authenticated account/gym/membership required. Member routes require member role; staff routes require owner/admin/currently assigned trainer and an active member account/membership.

| Method | Path | Purpose |
|---|---|---|
| GET | /my-progress | Own session summary + daily chart series |
| GET | /my-progress/exercises | Own completed exercise list |
| GET | /my-progress/exercises/{exerciseId} | Own exercise aggregate + session series |
| GET | /members/{memberId}/progress | Staff member summary |
| GET | /members/{memberId}/progress/exercises | Staff member exercise list |
| GET | /members/{memberId}/progress/exercises/{exerciseId} | Staff member exercise detail |

Optional query: `from=2026-10-01&to=2026-10-22&page=1`. Exact valid YYYY-MM-DD, ordered, at most366 inclusive dates, ending no later than gym-local today. Defaults: today−29 days through today; omitted bound keeps its default. page integer1–1000000; applied to exercise list and detail series, 20/page. Both paginate after matching records, so unrelated sessions do not create empty gaps.

All responses include meta.from/to/timezone/performance_scope=completed_sessions. Summary data.sessions contains completed, abandoned, in_progress counts; started_sessions is their sum. data.performance has completed_sets/skipped_sets/total_reps/total_duration_seconds/bodyweight_sets/unrecorded_load_sets from completed sessions only. data.daily is ascending and includes zero-filled dates with completed_sessions/abandoned_sessions/in_progress_sessions/completed_sets/skipped_sets. Counts group by stored workout_date, not ended_at date or request-user timezone. This is not a scheduled attendance percentage.

Exercise list data rows: exercise_id, name (latest matching completed-set snapshot), last_workout_date, completed_sets. List meta adds current_page/last_page/total/per_page. It does not browse the staff catalogue or expose exercises never completed by the member in range.

Exercise detail data: exercise_id, name (latest matching completed-session snapshot), performance, series. Each series row: session_id, date, performance; newest workout_date first, then ID. meta adds pagination. Overall performance covers all matching sessions in range, independent of requested page. A position replaced in Module09 belongs to the selected alternative ID, never the original source ID. Repeated positions of the same exercise in one session are aggregated into one series row. Missing exercise record in range returns404 without using catalogue existence as an oracle.

Exercise performance includes loads buckets, each unit/mode/sets/rep_sets/max_recorded_weight/load_reps. Numeric strings use two decimals. unit and mode remain distinct, without conversion or per-hand doubling. rep_sets counts completed repetition sets in the bucket. load_reps sums weight×reps for total/per_hand only; null for assistance or buckets with no repetition sets. Time sets contribute duration; skipped/pending values do not contribute actuals. Bodyweight/missing load never invent an external weight. max_recorded_weight is a descriptive raw maximum, not an estimated 1RM, matched-rep PR or training recommendation. Summary omits load buckets across different exercises.

Completed-session history is read from frozen snapshots/results. Later archival, catalogue edits or deactivation do not rewrite it. Session notes, set notes, media metadata, restriction reasons and full snapshots are omitted. Reports are read-only; no migrations/jobs/scheduler required.

Auth failures401; forbidden role/inactive gym403; foreign member/exercise outside own history404; inactive staff target422 under existing member-access rules; invalid date/page422. Staff lose report access immediately on trainer reassignment. Member-provided member_id/gym_id query fields never select a different identity.
