# Module 13 API

Prefix `/api/v1/gyms/{gym}/members/{memberId}/schedule-patterns`. Active authenticated account/gym/membership required. Owner/admin or currently assigned trainer may operate on an active member account/membership in the same gym.

| Method | Path | Purpose |
|---|---|---|
| POST | /preview | Read-only generated dates/conflicts |
| POST | / | Atomically create all mapped schedule dates |

Both accept:

```json
{"from":"2026-10-26","to":"2026-11-01","version_id":1,"pattern":[{"weekday":1,"day_position":1},{"weekday":3,"day_position":1},{"weekday":5,"day_position":1}],"notes":"Bring water"}
```

from/to required exact valid YYYY-MM-DD, ordered, maximum31 inclusive dates; from cannot be before gym-local today. version_id must be member’s currently active published version. Pattern is a list of1–7 objects; each permits only weekday/day_position. weekday integer1–7 (ISO Monday1/Sunday7), unique across pattern. day_position integer1–14 and must exist in frozen plan. Multiple weekdays may reference the same day. Rest day_position is accepted. Optional notes nullable string max2000; shared with member on every created date. No matched weekday in range returns422 rather than a silent empty batch.

Preview 200 data:version_id/from/to/timezone/dates/count/conflicts/can_create. dates ascending, each date/weekday/day_position/day_name/is_rest_day. conflicts ascending, each date/schedule_id/revision/status. Only matched dates are considered. Existing cancelled rows also conflict. Preview does not write, reserve dates or issue an authorization token.

Create success201 data:version_id/timezone/from/to/created_count/schedules. schedules use existing Module07 summaries: id/date/version_id/day_position/status/revision/notes. Initial revision1, status scheduled; source plan/template remains unchanged. Request cannot inject a member/gym/status/revision into generated rows. Top-level extra fields ignored; nested pattern extras rejected.

Create is all-or-none, using one DB transaction and existing gym lock. All date conflicts, current version, day references, member eligibility, trainer assignment, account/gym states and restrictions are rechecked. New conflicts after preview return409; none of the other dates are created. Duplicate create returns409. This API never overwrites/cancels/reopens any existing date. To change an existing row use Module07 PUT/DELETE with its current schedule revision.

Auth401; wrong role/suspended gym403; foreign/member without trainer assignment404; inactive member/account or invalid structure/range/pattern/plan restrictions422; past start date/current active-version mismatch/existing-row conflict409. The supplied from/to/version_id/pattern are fully revalidated on create; changing a request after preview is allowed only if it independently satisfies the same rules.

Generated schedules are ordinary Module07 rows and therefore appear in calendars, today’s workout, session start and dashboard counts. Plan activation changes do not rewrite those rows; existing needs_reschedule/requires_review rules continue. No permanent recurrence record, auto-extension, email/push, timer or scheduler is added.
