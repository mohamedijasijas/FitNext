# FitNext Module 04 API

Base: `http://localhost:8000/api/v1`

Use `Accept: application/json` and your existing `Authorization: Bearer TOKEN`. JSON requests also use `Content-Type: application/json`. Uploads use multipart/form-data; let your client generate its boundary rather than manually setting Content-Type. First-party Sanctum cookie authentication remains supported.

All routes require an active user, active gym and active staff membership (owner/admin/trainer). Members currently cannot use these staff APIs.

## Media endpoints

| Method | Path | Purpose |
|---|---|---|
| GET | `/gyms/{gym}/exercises/{exerciseId}/media` | List exercise media |
| POST | `/gyms/{gym}/exercises/{exerciseId}/media` | Upload exercise image/video |
| GET | `/gyms/{gym}/equipment/{equipmentId}/media` | List equipment images |
| POST | `/gyms/{gym}/equipment/{equipmentId}/media` | Upload equipment image (owner/admin) |
| GET | `/gyms/{gym}/media/{mediaId}/content` | Authenticated file response |
| PUT | `/gyms/{gym}/media/{mediaId}/primary` | Select primary for its target and kind |
| DELETE | `/gyms/{gym}/media/{mediaId}` | Delete media |

Trainer may upload/delete/select primary for exercise media, but only read equipment media. Owner/admin can manage both. Upload/primary selection requires a non-archived target. Owner/admin may read/delete archived-target media; trainers receive 404 for archived content.

### Upload fields

Multipart fields:

| Field | Type | Rule |
|---|---|---|
| `file` | File | Required; exercise accepts images/video; equipment accepts images |
| `label` | Text | Optional, nullable, maximum 150 characters |

JPEG/PNG/WebP images: max 5120 KiB and max width/height 6000 px. MP4/WebM video: max 51200 KiB. At most 10 active media files per target. SVG, executable/text files disguised as images, and other MIME types are rejected. The MIME comes from file content. Video container type is checked; codec/browser playability is not guaranteed by MIME validation.

Upload success returns 201:

```json
{
  "data": {
    "id": 7,
    "gym_id": 1,
    "target_type": "exercise",
    "target_id": 3,
    "kind": "image",
    "label": "Starting position",
    "mime_type": "image/png",
    "size_bytes": 50000,
    "is_primary": true,
    "uploaded_by": 1,
    "content_url": "http://localhost:8000/api/v1/gyms/1/media/7/content",
    "created_at": "2026-10-22T06:00:00+00:00"
  }
}
```

No storage path or original filename is exposed. File type, target, gym and uploader are assigned by the server. Upload requests cannot supply storage paths or identity/attribution fields.

The first file of each kind becomes primary. PUT primary accepts an empty JSON object. To replace an image/video: upload its replacement, select it as primary, then delete the old file. At the 10-file limit, delete an unneeded file before uploading another.

DELETE returns 204 after API visibility is removed. The file is deleted immediately when possible; filesystem failures leave a hidden record for `php artisan fitnext:purge-deleted-media`. A repeated delete after deletion returns 404.

### Reading files

Content is served only after current authorization checks. Responses include correct MIME, inline content disposition, `X-Content-Type-Options: nosniff`, and private/no-store caching. Missing files, deleted media and foreign-gym IDs return 404.

For token authentication, a direct `<img src>` or `<video src>` cannot add a Bearer header by itself. Fetch the file with Authorization and use a Blob URL, or use the first-party cookie flow. Do not put tokens into URL query strings. Uploaded files do not replace the existing external image_url/demo_url fields; query the media endpoints separately.

## Alternative endpoints

| Method | Path | Purpose |
|---|---|---|
| GET | `/gyms/{gym}/exercises/{exerciseId}/alternatives` | List eligible approved alternatives |
| PUT | `/gyms/{gym}/exercises/{exerciseId}/alternatives/{alternativeId}` | Approve or update directional mapping |
| DELETE | `/gyms/{gym}/exercises/{exerciseId}/alternatives/{alternativeId}` | Remove approval |

Here `alternativeId` is the replacement exercise's ID, not the mapping's ID. Owner/admin/trainer can manage the shared gym catalogue. Approval does not automatically apply to an individual member's workout.

PUT body:

```json
{"priority": 1, "notes": "Trainer-approved alternative when the original machine is busy."}
```

Both fields are optional: priority 1–100, default 10 on creation; notes nullable, max 5000 characters. Existing values remain when omitted during an update. The server records approved_by and approved_at. PUT returns 200 for create/update and never duplicates the source/target pair. Self-replacements and cross-gym pairs are rejected. Both exercises must be active. Removing a mapping returns 204; it does not delete exercises.

GET filters:

- `available_only=1`: exclude targets with unavailable, maintenance or archived linked equipment. Equipment-free targets remain eligible.
- `member_id=12`: use gym membership ID to exclude that member's restricted target exercises. Trainer must be assigned to that member; owner/admin may select an active member in the gym.

Response: `data` array, sorted by priority then mapping ID. Each entry contains mapping IDs, notes, approval attribution and nested `exercise` with Module 03 exercise/equipment details. There are at most 20 mappings per source, so this list is not paginated.

`meta` contains `member_id`, `source_restricted` and `source_archived`. Archived targets are hidden; archived source gives an empty list for owner/admin and is inaccessible to trainers. Restrictions are only applied when member_id is supplied. The list is a review aid, not an assertion of medical suitability or a command to change the workout.

## Member exercise restrictions

| Method | Path | Purpose |
|---|---|---|
| GET | `/gyms/{gym}/members/{memberId}/exercise-restrictions` | Paginated restrictions |
| PUT | `/gyms/{gym}/members/{memberId}/exercise-restrictions/{exerciseId}` | Add/update restriction |
| DELETE | `/gyms/{gym}/members/{memberId}/exercise-restrictions/{exerciseId}` | Remove restriction |

`memberId` is a membership ID. Only owner/admin or the currently assigned trainer can manage/read restrictions. The member account and membership must be active. Foreign-gym members/exercises are rejected. Restriction reasons are visible to those authorized staff, not ordinary members.

PUT body:

```json
{"reason": "Trainer review required before this exercise is used."}
```

Reason is required and max 2000 characters. Repeating the PUT updates the same record (200). Restriction list uses a paginator envelope with data/total/current_page, 20 per page. `recorded_by` is the most recent staff user who saved the restriction. GET includes the restricted exercise details, including retained archived references.

Reassignment immediately removes a former trainer's access. Restrictions do not disappear on reassignment. These records are consumed by member-aware alternatives now; plan assignment/session enforcement will be added with the plan/session engine.

## Error codes and checks

401: no login. 403: inactive account/gym or forbidden role. 404: foreign/missing target, unauthorized member scope or inaccessible archived content. 409: upload/primary/approval requires target restoration. 422: invalid file/data, limits or inactive member. Uploads are rate limited to 30 requests/minute per authenticated user under Laravel's route throttling.

Manual checks:

1. Owner uploads an exercise image and small video; read them using the same authenticated client.
2. Open a content URL signed out: 401. Try another gym's media ID: 404.
3. Trainer manages exercise media; equipment uploads/deletion/primary return 403.
4. Upload a second image; select primary; delete the first and check the list/file access.
5. Approve A → B and confirm B → A is absent until separately approved.
6. Add B as a restriction for member M. Alternatives with member_id=M exclude B; the unfiltered shared catalogue still includes it.
7. Reassign M to another trainer and check the former trainer can no longer read/change M's restrictions.
8. Set B's equipment to maintenance; available_only=1 excludes B.
9. Verify actual video playback/seeking in an authenticated browser and PHP upload limits separately from PHPUnit.
