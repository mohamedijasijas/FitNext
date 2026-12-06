# FitNext Module 06 — Member Plans API

Base: http://localhost:8000/api/v1

Use Accept: application/json, Content-Type: application/json and your existing Bearer token or first-party Sanctum cookies. The memberId in staff paths is a gym membership ID. Version IDs and template IDs are their own record IDs.

## Staff endpoints

Common prefix: `/gyms/{gym}/members/{memberId}/plan`

| Method | Suffix | Purpose |
|---|---|---|
| GET | (none) | Plan header, revision, active/draft version IDs |
| GET | `/versions` | Paginated version summaries, 20/page |
| POST | `/versions` | New draft from published template |
| GET | `/versions/{versionId}` | Editable document and published snapshot |
| PUT | `/versions/{versionId}` | Replace full draft document |
| POST | `/versions/{versionId}/publish` | Freeze approved version |
| POST | `/versions/{versionId}/activate` | Set one active version |
| POST | `/versions/{versionId}/revise` | New draft from published version |
| DELETE | `/versions/{versionId}` | Discard draft only |
| POST | `/deactivate` | Clear active pointer; preserve versions |

Owner/admin or the member's current assigned trainer may use these endpoints. Other trainers/foreign members are hidden with 404. Accounts/memberships must be active. Published source templates must belong to the gym. A template's original creator need not be the member's trainer; published templates are the gym's reusable catalogue.

## Revision convention

One member plan revision covers creation, draft edits, publication, activation, revision drafts, discard and deactivation. All mutations require the latest revision. First creation uses 0 when no plan exists. GET header returns data.revision. Version detail/write responses return meta.plan_revision. History also includes meta.plan_revision. Postman collection scripts capture these revisions after successful requests.

Stale revisions return 409 and do not overwrite content. No per-version edit counter is used.

## Create personal draft

POST `/versions`:

```json
{"revision": 0, "template_id": 1}
```

Use a real published template ID. Returns 201 with data containing id, plan_id, version_no, name, status=draft, source_template_id, document, snapshot=null, and meta.plan_revision. The plan is not active yet. At most one pending draft exists per member; edit/discard it before creating another. Repeating a stale creation does not create another draft.

Source template targets and published exercise snapshots are copied. Editing the personal plan does not edit the template. Initial historical references can require review before publishing, so trainers can replace restricted/inactive exercises in the draft.

## Customize draft

PUT `/versions/{versionId}` with the full document plus current revision:

```json
{
  "revision": 1,
  "name": "Ijas — Personal Routine",
  "description": "Member-facing trainer instructions",
  "goal": "General strength",
  "difficulty": "beginner",
  "days": [
    {
      "name": "Day 1",
      "is_rest_day": false,
      "exercises": [
        {
          "exercise_id": 1,
          "notes": "Member-facing technique note",
          "sets": [
            {
              "target_type": "reps",
              "reps_min": 8,
              "reps_max": 12,
              "weight": 5,
              "weight_unit": "kg",
              "weight_mode": "per_hand",
              "rest_seconds": 60
            }
          ]
        }
      ]
    }
  ]
}
```

These are example payload values, not a workout recommendation. Replace IDs/targets with the trainer's actual prescription.

Use document from the staff version response, edit it, then add revision. Do not submit snapshot or nested response positions/IDs. The complete tree is replaced; omitted old entries are removed. Name and difficulty are required; omitted description/goal are cleared. Arrays and prescriptions follow Module 05: reps or duration, explicit numeric weight unit/basis, rest seconds, superset keys and round rules. Structural limits remain 14 days, 30 entries/day, 20 sets/entry, 100 entries/500 sets total. Empty days list is allowed for a draft but cannot be published.

Weights are normalized to decimal strings. Published source exercise text is retained for existing IDs. New IDs receive current exercise text at publication. Clients cannot supply approval fields or exercise snapshots through this document.

## Publish, activate and revise

Each POST action takes:

```json
{"revision": 2}
```

Always use the latest response revision rather than this literal example.

Publish: validates member restrictions, complete targets/supersets, active exercises and archived/missing equipment. Returns the same version as published, snapshot populated, approval user/date recorded and plan revision incremented. It does not activate. Repeating publish on an already published authorized version is a no-op. Active access/assignment is still checked.

Activate: only a published version of this member's plan may be activated. Eligibility is rechecked using current restrictions and equipment, including frozen equipment IDs. The previous active version remains stored; one activation row selects the new version. Response is the plan header with updated data.revision. Repeating activation of the already active eligible version is a no-op. A different version needs the latest revision.

Revise: copies a published version's editable document and frozen source references into a new draft (201) with a new version number and source_version_id. Current active version stays unchanged. Only one pending draft is allowed. Resolve now-inactive entries before saving/publishing the replacement document.

Discard: DELETE with JSON revision removes only the draft, increments plan revision, and never deletes published history. Discarded draft version numbers are not reused. Published DELETE returns 409.

Deactivate: clears active pointer, increments revision and preserves all versions. Repeating when already inactive is a no-op. Future pause/rest-day scheduling is separate from deactivation.

## Plan header

```json
{
  "data": {
    "id": 1,
    "gym_id": 1,
    "member_id": 12,
    "revision": 3,
    "active_version_id": 7,
    "draft_version_id": null
  }
}
```

GET staff header returns 404 if no plan exists. Staff version summaries omit large documents/snapshots. Full detail returns both document (editable shape) and snapshot (immutable published shape). Sources/draft-slot bookkeeping are not exposed.

## Member endpoints

| Method | Path | Purpose |
|---|---|---|
| GET | `/gyms/{gym}/my-plan` | Current member's active snapshot |
| GET | `/gyms/{gym}/my-plan/media/{mediaId}/content` | Referenced private exercise media |

These use the logged-in active membership with member role. Passing another member_id does not select someone else's plan. Members cannot call staff plan/draft/history endpoints.

No active plan: `{"data": null}`. Otherwise data includes version_id, version_no, published_at, plan (the immutable snapshot), requires_review. Drafts and staff restriction reasons are not returned. All published plan header/day/exercise notes are member-facing.

If a new restriction or archive makes the active snapshot ineligible, requires_review becomes true. This does not rewrite the historical prescription. Frontend should show trainer-review guidance. Session start/substitution APIs in upcoming modules must enforce eligibility again, rather than relying on this display response.

Member media is allowed only if the current active snapshot explicitly references that active exercise's media ID in this gym. Deleted media, deactivated plans and unrelated media give 404; now-restricted/inactive exercises give 403. Original Module 04 staff media URLs remain staff-only. These endpoints do not authorize the whole exercise library or media from old inactive versions.

Content responses use private/no-store caching and nosniff. Use authenticated cookies, or fetch with Authorization then create a Blob URL. Tokens must not be put into URL parameters. A file uploaded after the source snapshot is not automatically included in that snapshot.

## Manual verification

1. Owner creates draft for an active member from a published template.
2. Customize one set target; template stays unchanged.
3. Publish: member still sees no plan until activation.
4. Activate: member sees only their own snapshot and referenced media.
5. Revise/publish: member still sees prior active version until explicit activation.
6. Try another member's version ID or an unassigned trainer token: 404.
7. Restrict an exercise after publication: activation fails 422. If already active, my-plan flags requires_review.
8. Reassign trainer: former trainer loses plan editing/history access immediately.
9. Deactivate plan: member receives data=null; published history stays available to authorized staff.
