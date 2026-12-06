# Module 12 API

Prefix `/api/v1/gyms/{gym}`. Active account, gym membership and gym required. No date/page/member selector parameters: dates and identity come from server gym/auth context.

| Method | Path | Role |
|---|---|---|
| GET | /my-dashboard | member |
| GET | /staff-dashboard | owner/admin/trainer |

Both responses wrap data. Common data.gym: id/name/timezone; data.today is gym-local YYYY-MM-DD. These are dashboard summaries, not replacement mutation APIs.

## Member data

- plan:null or version_id/version_no/name/requires_review. Only current active published plan; no draft/source map/full days.
- today_workout:date/state/schedule/day. schedule is existing Module 07 metadata or null; day is null when blocked/unscheduled/cancelled, otherwise name/is_rest_day/exercise_count. No exercise tree/sets. States follow Module 07 exactly: unscheduled/cancelled/needs_reschedule/requires_review/rest_day/workout.
- active_session:null or Module 08 session summary: id/schedule_id/version_id/date/timezone/status/revision/started_at/ended_at. Can be older than today; use session detail to resume/abandon. No hidden restart or finalization.
- progress_last_7_days:from/to/data, where data is Module 10 summary for seven inclusive gym-local dates ending today. Sessions group by stored workout_date, not ended_at; performance only completed sessions. Includes seven ascending zero-filled daily rows.
- feedback:pending_count/reviewed_count/recent (up to five summaries, updated_at then ID descending). Counts are all-time, not unread. No comment/reply/reviewer identities in preview; use own feedback endpoint to read full authorized detail.

## Staff data

scope is gym_members for owner/admin, assigned_members for trainer. Scope includes active member roles/memberships with active user accounts; assignment must be current and same gym.

members:active_count/with_active_plan/without_active_plan. Active-plan count is activation coverage and includes plans that now need review. It does not infer prescription eligibility.

today_activity:scheduled_dates; sessions object with in_progress/completed/abandoned counts; recent_sessions up to five newest session IDs for today, each Module 08 summary plus member_id. Only scoped active members, stored workout_date equal to gym-local today. scheduled_dates is noncancelled rows including rest days/stale plan rows, not executed-workout count. Historical in-progress sessions are excluded from today’s staff counters; own member dashboard still exposes its older active session.

feedback:pending_count/needs_help_count/next_to_review. Counts cover all pending feedback for scoped members. Preview up to five, help first then oldest created_at/ID; same ordering as Module 11 review queue. Feedback summaries omit free-text comment/reply/reviewer identities. Reviewed records do not count as pending. Reassignment/inactivation immediately changes scope.

## Access and integration

Auth401, wrong role/suspended gym403, missing/foreign gym or inactive membership404. A trainer with no assignments gets zero counts/empty lists. Staff-only and member-only roles cannot use each other’s route. Query/body member_id/user_id/gym_id never override context. No full people directory/account emails/private media/restriction reasons are exposed.

Use existing routes for drill-down: my-plan, my-workouts/today, my-sessions/{id}, my-progress, my-sessions/{id}/feedback, session-feedback and members/{id}/... staff endpoints. Continue applying revision and eligibility rules on mutations; dashboard data can become stale during concurrent updates. Dashboard GET requests do not mutate records or notification read state.
