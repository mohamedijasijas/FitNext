# FitNext Module 05 — Workout Template API

Base: `http://localhost:8000/api/v1`

Send `Accept: application/json`, `Content-Type: application/json`, and an existing staff `Authorization: Bearer TOKEN`. Existing Sanctum first-party cookie authentication also works. Active user, active gym and active owner/admin/trainer membership are required. Members do not have builder access.

## Endpoints

| Method | Path | Action |
|---|---|---|
| GET | `/gyms/{gym}/workout-templates` | Filtered summaries |
| POST | `/gyms/{gym}/workout-templates` | Create empty draft |
| GET | `/gyms/{gym}/workout-templates/{templateId}` | Full detail / preview |
| PATCH | `/gyms/{gym}/workout-templates/{templateId}` | Edit draft header |
| PUT | `/gyms/{gym}/workout-templates/{templateId}/structure` | Replace draft tree atomically |
| POST | `/gyms/{gym}/workout-templates/{templateId}/publish` | Validate and freeze |
| POST | `/gyms/{gym}/workout-templates/{templateId}/duplicate` | Deep-copy to new draft |
| POST | `/gyms/{gym}/workout-templates/{templateId}/archive` | Archive without deleting content |

Templates are scoped to the gym in the URL. Owner/admin can read/manage all gym templates. Trainer can read own templates in any state plus shared published templates, and can edit/publish/archive only their own. Trainer can duplicate any visible template to create an independent own draft. Another trainer's draft/archive returns 404. Editing another trainer's visible published template returns 403.

## 1. Create a draft

POST collection:

```json
{
  "name": "Chest and Triceps Routine",
  "description": "Trainer-managed reusable routine",
  "goal": "General strength",
  "difficulty": "beginner"
}
```

Only name is required (max 150). Description max 5000, goal max 200, both nullable. Difficulty: beginner/intermediate/advanced, default beginner. Name is trimmed and repeated whitespace collapsed. Template names need not be unique. Status, gym/creator IDs, initial revision and publication date are server controlled. Supply the tree separately, not in this request.

Response 201, `data.status=draft`, `data.revision=1`, `data.days=[]`.

## 2. Save the ordered structure

PUT detail `/structure`:

```json
{
  "revision": 1,
  "days": [
    {
      "name": "Day 1 — Chest",
      "is_rest_day": false,
      "notes": "Follow trainer instructions",
      "exercises": [
        {
          "exercise_id": 1,
          "notes": "Trainer technique note",
          "superset_key": null,
          "sets": [
            {
              "set_type": "working",
              "target_type": "reps",
              "reps_min": 8,
              "reps_max": 12,
              "weight": 5,
              "weight_unit": "kg",
              "weight_mode": "per_hand",
              "weight_note": "Each dumbbell",
              "rest_seconds": 60
            }
          ]
        }
      ]
    },
    {"name": "Rest Day", "is_rest_day": true, "exercises": []}
  ]
}
```

Replace exercise_id with an active exercise from this gym. This is an API shape example, not a recommended workout.

This PUT replaces the entire draft tree, not a partial day. Omitted old days/entries/sets are removed in the transaction. The JSON array order defines 1-based positions. Do not submit child IDs, positions, snapshots or foreign keys other than exercise_id. These nested objects use allowed-key validation. Returned child IDs may change on every structure save.

Every day needs a name (max 100) and an exercises list. is_rest_day defaults false; notes are nullable/max 2000. Rest day exercises must be empty. Non-rest days may be incomplete in a draft. `days: []` clears the draft tree. All arrays must be lists.

Every entry needs exercise_id and a nonempty sets list. Entry notes max 2000. The same exercise may appear more than once, e.g. separate blocks; ordering is by entry, not unique exercise ID.

Success 200 with the full detail and incremented revision. Invalid/stale saves leave the previous tree/revision intact.

### Per-set fields

| Field | Allowed values / rules |
|---|---|
| set_type | warmup / working; defaults working |
| target_type | Required: reps / time |
| reps_min, reps_max | Both required for reps, 1–1000, min ≤ max; otherwise omitted/null |
| duration_seconds | Required for time, 1–7200; otherwise omitted/null |
| weight | Optional/null; 0–2000, at most 2 decimal places |
| weight_unit | kg / lb; required with numeric weight |
| weight_mode | total / per_hand / assistance with numeric weight; bodyweight with no numeric weight/unit |
| weight_note | Optional/null, max 100 characters |
| rest_seconds | Required integer 0–1800 |

Omitting all weight fields means no fixed load prescription. Do not imply bodyweight simply because weight is null. For bodyweight, use weight_mode=bodyweight and omit/null weight and unit. Numeric zero is a value and still needs unit/mode. The application does not convert kg/lb automatically.

Timed example:

```json
{"target_type": "time", "duration_seconds": 45, "weight_mode": "bodyweight", "rest_seconds": 30}
```

### Superset contract

Give 2–4 consecutive entries the same superset_key, e.g. `A`. Keys are 1–20 uppercase letters/digits/underscore/hyphen, starting with a letter. A key is local to one day and cannot occur in separated blocks within that day.

Every entry in a group has the same set count. Example round sequence: A1 set 1 → A2 set 1 → rest → A1 set 2 → A2 set 2 → rest. All sets on entries before the group's last entry must use rest_seconds=0. The last entry carries each round's rest. The final session player will consume this contract in a later module; this API does not run a timer.

Incomplete/invalid groups may be saved while drafting but fail publication. Rep/time/weight validity applies on every structure save.

Limits: 14 days, 30 entries per day, 20 sets per entry, 100 entries and 500 sets total.

## 3. Edit header with revision

PATCH detail:

```json
{"revision": 2, "name": "Revised Routine", "goal": null}
```

Use the latest returned revision. At least one header field must be supplied. No days/status/identity fields are accepted here. Success increments revision; missing revision gives 422, stale revision gives 409.

## 4. Publish

POST `/publish`:

```json
{"revision": 2}
```

Use the current revision, which may differ from this example. Publication requires a training day and at least one exercise in every non-rest day. Active same-gym exercises, valid set targets and valid superset groups are rechecked. Archived linked equipment blocks publication. Temporary maintenance/unavailable equipment is allowed, so a template can remain reusable.

Success 200, status published, published_at set and revision incremented. The server snapshots exercise text, muscle/type/difficulty data, equipment metadata, external media references and active uploaded media IDs. Per-set targets and order are frozen because the tree cannot be edited after publication.

Repeating publish on an already published template by an authorized editor returns that same published template without a new snapshot/revision. The retry still requires a valid positive revision field. Archived templates cannot be published.

Published header/structure edits return 409. Create a copy for revisions.

## 5. Duplicate

POST `/duplicate`:

```json
{"name": "Chest Routine — Revision Draft"}
```

Name is optional; default is `Copy of ...`, truncated to 150 characters. Returns 201 with a new draft at revision 1, owned by the current staff user. Day/entry/set IDs are new; targets/order/notes are copied. Exercise snapshots/publication date are cleared; the copy resolves current catalogue content. Changes to the copy do not alter the source.

All referenced exercises must still be active in this gym. Duplication with an archived source exercise returns 422; resolve/restore catalogue content first. A visible archived template can be duplicated if its exercises are active. Repeated duplicate requests create separate drafts intentionally.

## 6. Archive

POST `/archive` with current revision. Returns 200 and increments revision on the first archive. Repeating archive by the same authorized editor is a no-op. Data and snapshots remain stored. There is no direct restore endpoint; duplicate to a draft when reuse is needed.

## Responses and filters

GET collection supports search, status=draft/published/archived, difficulty, per_page=1–100, and page. Default excludes archived. Visibility restrictions always remain applied even when filtering. Sort: newest template first.

Collection responses use data/links/meta and header summaries with day_count; full days are omitted. GET detail and write responses include the ordered days/exercises/sets. Each entry includes:

- uses_snapshot: true after publication (also preserved after archive).
- exercise: frozen snapshot when present; otherwise the current catalogue resource.
- source_status: current catalogue status, even when display content is a snapshot.

Set weight is a decimal string such as `"5.00"` in responses. Header dates are ISO strings. Positions are 1-based. Snapshot equipment availability is historical and must not be treated as current machine availability. Media IDs are references; deletion can make files unavailable. Member plan/session modules will add member suitability, live equipment checks and authorized media delivery.

## Error codes

401 unauthenticated; 403 role/editor/gym/account access; 404 foreign gym/template or hidden other-trainer draft/archive; 409 stale revision or incompatible lifecycle state; 422 invalid fields, prescriptions, references or incomplete publication.

## Manual checks

1. Owner/trainer creates a header, then saves a day with real exercise IDs and targets.
2. Reorder the tree using the latest revision; verify returned positions.
3. Save again with the previous revision: 409 and existing tree retained.
4. Publish, change exercise catalogue text, and re-read template: published text stays frozen.
5. Try editing published header/tree: 409. Duplicate and edit the new draft successfully.
6. As another trainer, read the shared published template; original edits are forbidden, duplication is allowed. Other drafts are hidden.
7. Archive as its creator or owner/admin. Default list hides it; appropriate archived filter returns it.
8. Try a cross-gym exercise ID in the tree: 422 without saving partial content.
