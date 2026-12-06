# Module 07 API

Prefix `/api/v1/gyms/{gym}`; authenticated bearer token, active user/membership/gym required.

| Method | Path | Purpose |
|---|---|---|
| GET | /members/{memberId}/schedule?from=YYYY-MM-DD&to=YYYY-MM-DD | Staff calendar, at most 31 days |
| GET | /members/{memberId}/schedule/{date} | Staff resolved date |
| PUT | /members/{memberId}/schedule/{date} | Create/update/reschedule |
| DELETE | /members/{memberId}/schedule/{date} | Cancel, JSON revision required |
| GET | /my-workouts/calendar?from=YYYY-MM-DD&to=YYYY-MM-DD | Own calendar |
| GET | /my-workouts/today | Today in gym timezone |
| GET | /my-workouts/{date} | Own resolved date |

PUT body: `{"revision":0,"version_id":1,"day_position":1,"notes":"Bring water"}`. Select actual active version ID from Module 06, not a template ID. Revision 0 creates a missing date; updates need the returned schedule revision. The version must be the member’s currently active published version. day_position is 1-based within frozen days. Maximum notes length 2000. Identity/status/attribution are assigned by the server; extra fields are ignored.

DELETE body: `{"revision":1}`. Stale revisions return 409. Repeated cancellation is idempotent after current authorization. Cancelled rows may be rescheduled with PUT and their latest revision. PUT retries with an old revision return 409 and cannot create duplicate dates.

Date must be exact valid YYYY-MM-DD. Writes to a date before today in the gym timezone return 409. Missing cancellation target returns 404. Invalid fields/ranges/plan restrictions return 422. No active/current version returns 409 on PUT. No active plan or version mismatch during delivery returns state needs_reschedule. The API does not automatically move scheduled days when plans change.

Date response data contains date, timezone, state, schedule and workout. Workout is null for blocked/unscheduled/cancelled states; otherwise version_id, version_no, plan_name and frozen day (exercises/sets/rest markers). Restriction reasons and internal source maps are never exposed. Calendars include cancelled dates as metadata and meta.timezone/today/from/to. Dates without rows are absent.

Use my-plan/media/{mediaId}/content for referenced private media; existing Module 06 authorization still applies. This module does not record attendance, start sessions, mark completion, advance cycles, add recurrence or send reminders.
