# Module 08 API

Prefix `/api/v1/gyms/{gym}`. Active authenticated account, gym and membership required. Member routes require member role; staff history requires owner/admin or currently assigned trainer. A member cannot select another identity through query/body fields.

| Method | Path | Body / purpose |
|---|---|---|
| POST | /my-sessions | schedule_id, schedule_revision; start today’s workout or return existing session |
| GET | /my-sessions | Own history; optional status and page |
| GET | /my-sessions/{sessionId} | Own snapshot and actuals |
| PUT | /my-sessions/{sessionId}/exercises/{exercisePosition}/sets/{setPosition} | Record/replace actual result, positions 1-based |
| POST | /my-sessions/{sessionId}/complete | revision, optional notes |
| POST | /my-sessions/{sessionId}/abandon | revision, optional notes |
| GET | /members/{memberId}/sessions | Staff read history |
| GET | /members/{memberId}/sessions/{sessionId} | Staff read detail |

Start body: `{"schedule_id":1,"schedule_revision":1}`. No date/version/identity is accepted from the client. Returns 200 for first start and retries. One session per schedule; an existing closed session is returned without reopening. Initial session revision is 1. Another in-progress session blocks a new schedule. Starting only works on gym-local today and state workout (Module 07 delivery).

Completed reps body: `{"revision":1,"status":"completed","reps":10,"weight":7.5,"weight_unit":"kg","weight_mode":"per_hand"}`.
Time body: `{"revision":1,"status":"completed","duration_seconds":35}`.
Bodyweight body: `{"revision":1,"status":"completed","reps":12,"weight_mode":"bodyweight"}`.
Skipped body: `{"revision":1,"status":"skipped","notes":"Stopped this set"}`.

Do not send performance values with skipped status. Notes maximum 1000 per set, 2000 at close. Numeric load is optional; when supplied it needs kg/lb and total/per_hand/assistance. Actual weight is returned as a two-decimal string. Bodyweight excludes numeric load and unit. Target reps/time determine which actual field is required; performance may differ from prescribed values. Identity, target snapshot, timestamps and terminal status are never mass-assigned from request fields.

All mutation responses return data: id, schedule_id, version_id, date, timezone, status, revision, started_at, ended_at, schedule_revision, workout, sets, notes. workout contains the frozen Module 07 workout structure. sets contain exercise_position, set_position, status pending/completed/skipped and nullable actuals. Repeated PUT needs the latest revision and replaces that set’s actuals. Use the response revision for the next action.

Complete/abandon body: `{"revision":2,"notes":"Finished"}`. Complete requires every set resolved and at least one completed set. Abandon permits unresolved sets, including when a new restriction blocks progress. Closed sessions immutable. Retrying same terminal action returns existing result; no revision bump or timestamp rewrite. Changing terminal state returns 409.

History uses 20 rows/page, newest ID first; meta current_page/last_page/total/per_page. Optional status: in_progress/completed/abandoned. Lists omit snapshots and set results; detail exposes the member’s stored record. Other-tenant/member IDs return 404, forbidden role 403, stale/conflicting lifecycle 409, invalid actuals/review restrictions 422. No endpoint deletes or reopens sessions. Active-session state does not rewrite the Module 07 schedule; fetch session history to display completion badges. No private media URLs are granted beyond the Module 06 current-plan media endpoint.
