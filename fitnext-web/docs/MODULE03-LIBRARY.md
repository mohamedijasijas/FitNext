# Frontend03 API contract

Uses the existing Sanctum browser-session api.js client. Base /api/v1; all routes gym-scoped. Options and permission flags come from GET /gyms/{gym}/exercise-options (data.muscle_groups, exercise_types, difficulties, equipment_statuses, exercise_statuses, permissions). No invented option values or hardcoded data ship.

| Operation | Route | Role |
| --- | --- | --- |
| Read options | GET /gyms/{gym}/exercise-options | owner/admin/trainer |
| List/create exercises | GET/POST /gyms/{gym}/exercises | owner/admin/trainer |
| Detail/edit exercise | GET/PATCH /gyms/{gym}/exercises/{id} | owner/admin/trainer; active edits only |
| Archive/restore exercise | PATCH /gyms/{gym}/exercises/{id}/status | owner/admin |
| Equipment list/detail | GET /gyms/{gym}/equipment[/{id}] | owner/admin/trainer |
| Equipment create/edit | POST collection, PATCH detail | owner/admin |
| Equipment status | PATCH /gyms/{gym}/equipment/{id}/status | owner/admin |

Resource detail uses data; collection uses data/meta/links. Query per_page=20, page, search. Exercises also muscle, exercise_type, difficulty, equipment_id (equipment record ID), bodyweight_only=1, status. Equipment supports status. Trainer requests never send archived filters.

Exercise writes contain name, primary_muscle, secondary_muscles (list), exercise_type, difficulty, instructions, coaching_cues (list), nullable HTTPS image_url/demo_url. Create sends equipment_ids as a list; edit omits equipment_ids unless explicit replacement is selected. Replacement removes archived candidates and may send [] to clear. No attribution/identity/status fields are sent with content edits. Equipment writes contain name, uppercase code, nullable location/description/image_url. Status writes contain only status.

Backend remains authoritative for uniqueness, ownership, role, archived record access, transactional link validation and all constraints. 401 follows existing expiry handler, 403/404/409/422 are displayed without invented success. Field and array validation errors remain visible. Failed detail never falls back to stale card data; retry refetches. In-flight list/options/detail/picker reads abort on scope/unmount changes. Lists hide old results during fetch/error. Role/gym changes remount the catalogue; tab focus uses existing /me + gym context refresh. No new backend concurrency/version guarantees are claimed.

Native modal dialogs trap keyboard focus, Escape closes when not saving and focus returns to the previous connected element. Create/edit forms clear on closing. Links are rendered only for parsed HTTPS URLs with noopener/noreferrer and no-referrer; instructions render as escaped text. Auth and people workflows are retained. Shared Field labels are separate from validation messages. api.js now rethrows AbortError during JSON reads so cancelled responses do not produce false list errors; cookie/CSRF/expiry behavior is retained.
