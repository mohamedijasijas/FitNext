# Module 09 API

Prefix `/api/v1/gyms/{gym}`. Authenticated active member account, membership and gym required. Member may act only on own in-progress sessions. Existing staff history/detail endpoints show substitution history after the usual owner/admin/current-assigned-trainer authorization.

| Method | Path | Purpose |
|---|---|---|
| GET | /my-sessions/{sessionId}/exercises/{exercisePosition}/alternatives | Eligible direct approved options |
| PUT | /my-sessions/{sessionId}/exercises/{exercisePosition}/alternative | Select one alternative |
| GET | /my-sessions/{sessionId}/media/{mediaId}/content | Private file referenced in current in-progress snapshot |

Positions are 1-based. GET returns data array of alternative_id/name/primary_muscle/exercise_type/difficulty/priority/equipment (id,name,status) and meta.session_revision. Does not expose restriction reasons, private file metadata or another member’s information. Choices are ordered by priority then alternative ID. Option listing is a preview; selection rechecks current approval/availability/restrictions and revision.

PUT body:

```json
{"revision":1,"alternative_id":2,"reason":"equipment_busy","notes":"Machine occupied"}
```

revision is session revision, not plan/schedule revision. reason is equipment_busy/equipment_unavailable/trainer_approved_change; notes nullable, max1000. Server assigns identity, timestamp, snapshot and target sets; extra client fields are ignored. Bodyweight choices need no equipment. Target must be a direct directional approval from the original source, same exercise_type, active in this gym, unrestricted for member and have available equipment. Reverse links/chains/self-selection are not accepted.

Success 200: the Module 08 session detail with revision incremented, selected exercise in workout.day.exercises, unchanged pending result rows, and substitutions array. Each substitution exposes exercise_position/source_exercise_id/alternative_exercise_id/reason/notes/changed_at/original_entry/replacement_entry. Original entry includes original prescription; replacement includes fresh exercise content and referenced media IDs frozen at selection.

Target positions, reps/time, rest, set types and superset group remain fixed. Source-specific entry notes and all prescribed load fields are cleared. Actual load is entered later with Module 08 rules; no equivalent weight is calculated. Only one substitution per position and all that position’s sets must be pending. Replacement never rewrites member plan/template or schedule.

Missing/foreign session or position:404; wrong role:403; stale revision/closed/already-replaced/logged exercise:409; invalid/unapproved/restricted/unavailable target or malformed fields:422. A duplicate PUT with old revision returns409. New restrictions/revoked approvals/archival on selected alternatives block Module 08 record/complete, but not abandonment. Baseline whole-plan review checks still apply. Alternative deletion does not delete historical substitution records.

Media response requires own session in_progress, all original-plan and selected-alternative eligibility checks, referenced exercise target+media ID, undeleted metadata and physical file. Private no-store/nosniff response. No access to unselected alternatives or arbitrary media; soft-deleted/missing files404, closed sessions403. History retains snapshots after closure but private playback uses existing current-plan rules or this active-session endpoint.
