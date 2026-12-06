# FitNext Module 03 API

Base URL: `http://localhost:8000/api/v1`

Send `Accept: application/json`, `Content-Type: application/json`, and `Authorization: Bearer YOUR_TOKEN`. Existing first-party Sanctum cookie authentication is also supported. All routes require active gym membership, active user and active gym.

Use gym IDs from Module 01. Equipment and exercise IDs below are their own record IDs, not membership/user IDs.

## Endpoints

| Method | Path | Permission |
|---|---|---|
| GET | `/gyms/{gym}/exercise-options` | Owner/admin/trainer |
| GET | `/gyms/{gym}/equipment` | Owner/admin/trainer |
| POST | `/gyms/{gym}/equipment` | Owner/admin |
| GET | `/gyms/{gym}/equipment/{equipmentId}` | Owner/admin/trainer |
| PATCH | `/gyms/{gym}/equipment/{equipmentId}` | Owner/admin |
| PATCH | `/gyms/{gym}/equipment/{equipmentId}/status` | Owner/admin |
| GET | `/gyms/{gym}/exercises` | Owner/admin/trainer |
| POST | `/gyms/{gym}/exercises` | Owner/admin/trainer |
| GET | `/gyms/{gym}/exercises/{exerciseId}` | Owner/admin/trainer |
| PATCH | `/gyms/{gym}/exercises/{exerciseId}` | Owner/admin/trainer |
| PATCH | `/gyms/{gym}/exercises/{exerciseId}/status` | Owner/admin |

Ordinary members cannot access these staff catalogue endpoints. Cross-gym records return 404. Archived detail/list access is limited to owner/admin. A trainer can see archived equipment metadata within an existing exercise's equipment links, so availability remains explicit.

## Create equipment

POST `/gyms/{gym}/equipment`

```json
{
  "name": "Adjustable Bench",
  "code": "BENCH-01",
  "location": "Ground floor",
  "description": "Adjustable bench near the dumbbell rack",
  "image_url": "https://example.com/bench.jpg"
}
```

Required: name (max 150), code (max 50). Code permits ASCII letters/digits/underscore/hyphen and must start with a letter/digit. Lowercase is normalized to uppercase. Name is trimmed and repeated whitespace collapsed. Optional location max 150, description max 5000. Optional image URL must be HTTPS and at most 2048 characters; use a real approved image URL in actual use.

Response: 201 with `data`. Default status is `available`.

PATCH detail accepts any subset of those fields; nullable fields can be cleared with `null`. Status, gym/user IDs, attribution and timestamps cannot be injected through this endpoint.

## Equipment status

PATCH `/gyms/{gym}/equipment/{equipmentId}/status`

```json
{"status": "maintenance"}
```

Allowed: `available`, `unavailable`, `maintenance`, `archived`. Restore archived equipment by setting an appropriate non-archived status. Existing exercise links are retained during status changes.

Equipment code remains reserved after archiving; this prevents confusing historical references. No hard-delete endpoint is exposed.

## Create exercise

POST `/gyms/{gym}/exercises`

```json
{
  "name": "Incline Dumbbell Press",
  "primary_muscle": "chest",
  "secondary_muscles": ["triceps", "shoulders"],
  "exercise_type": "strength",
  "difficulty": "beginner",
  "instructions": "Follow the trainer-approved demonstration and instructions.",
  "coaching_cues": ["Use controlled movement."],
  "equipment_ids": [1, 2],
  "image_url": null,
  "demo_url": null
}
```

Replace equipment IDs with IDs created in this gym. These are example content fields; the trainer supplies actual demonstrations/instructions and determines suitability for each member.

Required: name, primary_muscle, exercise_type, difficulty, instructions. Instructions max 10000 characters.

Optional arrays: secondary_muscles (max 11, distinct), coaching_cues (max 10 strings, max 500 characters each), equipment_ids (max 20, distinct positive integer IDs). Arrays must be JSON lists; null is not an empty list. Missing arrays default to empty on creation. URLs may be null or HTTPS links. Links are stored without making server-side network requests.

The primary muscle cannot also be secondary. Exercise names are unique within a gym after case/whitespace normalization, including archived entries.

Response: 201 with `data`. Default status is `active`. Response includes linked equipment and `equipment_available` (true only when all linked items are available; true for equipment-free exercises).

## Exercise options

GET `/gyms/{gym}/exercise-options` returns labelled options and permission flags:

- Muscles: chest, back, shoulders, biceps, triceps, forearms, core, glutes, quadriceps, hamstrings, calves, full_body.
- Types: strength, cardio, mobility, balance.
- Difficulties: beginner, intermediate, advanced.
- Equipment and exercise statuses.
- `permissions.manage_equipment`, `permissions.edit_exercises`, `permissions.archive_exercises`.

These are classification labels, not trainer prescriptions.

## Edit exercise / equipment links

PATCH `/gyms/{gym}/exercises/{exerciseId}` with any subset of exercise fields.

```json
{"instructions": "Revised trainer instructions", "equipment_ids": [3]}
```

Omit equipment_ids to retain links; send `[]` to clear all; send a list to replace. Every linked item must belong to this gym and not be archived. Unavailable/maintenance items are allowed, but the response indicates their current availability. Invalid link updates roll back all changes, including name/instructions.

If a linked item is later archived, an unrelated exercise PATCH can still preserve it by omitting equipment_ids. Sending a replacement list must exclude archived equipment. Existing links are never silently removed.

Trainer edits apply to the shared current exercise catalogue, including entries created by other trainers. `created_by` remains unchanged and `updated_by` records the latest editor.

## Archive/restore exercise

PATCH `/gyms/{gym}/exercises/{exerciseId}/status`

```json
{"status": "archived"}
```

Owner/admin only. Use `active` to restore. Archived items are omitted from normal lists; owner/admin can request `status=archived`. Content and links remain stored. Editing an archived exercise returns 409; restore first.

## Filters and pagination

Equipment: `?search=bench&status=maintenance&per_page=20&page=1`

Exercises: `?search=press&muscle=chest&exercise_type=strength&difficulty=beginner&equipment_id=1&per_page=20&page=1`

Muscle filter matches primary or secondary muscles. `bodyweight_only=1` selects exercises with no equipment links. Filters combine with AND; specifying equipment_id and bodyweight_only=1 together produces no matches. A foreign/nonexistent equipment_id returns 404. Booleans use `1`/`0` in query strings.

Default lists omit archived equipment and show active exercises. Trainer requests for archived status return 403. Lists sort by name, then ID, with resource pagination (`data`, `links`, `meta`). Per-page range: 1–100.

## Error responses

- 401: missing/invalid login.
- 403: inactive account/gym or insufficient role.
- 404: another gym, unavailable membership access, wrong record ID, or trainer reading archived detail.
- 409: editing an archived exercise before restoring it.
- 422: invalid fields, duplicate code/name, unsupported values or invalid equipment links.

## Manual verification

1. As owner/admin, create bench and dumbbell equipment records.
2. Create an exercise linked to both IDs. Read it and check equipment_available=true.
3. Set one equipment item to maintenance. Re-read exercise: equipment_available=false.
4. Login as trainer. Read equipment and create/edit exercise; equipment writes and exercise archive must return 403.
5. Try linking equipment from a different gym: expect 422 without creating/changing the exercise.
6. Archive an exercise as owner. Normal list excludes it; archived filter returns it; editing gives 409. Restore and verify content/links.
7. Login as member: catalogue endpoints return 403.
