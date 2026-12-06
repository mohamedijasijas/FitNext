# Module 11 API

Prefix `/api/v1/gyms/{gym}`. Authenticated active account/gym/membership required. Member routes require member role; staff routes require owner/admin or currently assigned trainer for the target active member.

| Method | Path | Purpose |
|---|---|---|
| GET | /my-sessions/{sessionId}/feedback | Own session feedback, or data:null |
| PUT | /my-sessions/{sessionId}/feedback | Create/update own pending feedback |
| GET | /session-feedback | Staff review queue |
| GET | /members/{memberId}/sessions/{sessionId}/feedback | Staff member/session detail |
| PUT | /members/{memberId}/sessions/{sessionId}/feedback/review | Final review reply |

Member PUT body:

```json
{"revision":0,"difficulty":"about_right","effort":7,"needs_help":false,"comment":"Good session"}
```

Session must be completed or abandoned. Feedback revision0 creates, revision1 updates first pending submission, etc. Required difficulty easy/about_right/hard; effort integer1–10; needs_help boolean; comment nullable string max3000. needs_help=true requires nonblank comment. Update replaces all feedback inputs; omitted comment becomes null. Identity/status/reviewer/reply/timestamps are server-controlled; extra fields are ignored. No change to session revision, closed status, targets or actual results.

Review PUT body:

```json
{"revision":1,"reply":"We will discuss this routine next session."}
```

Reply required nonblank string max3000. Current pending feedback revision required. Reviewer and reviewed_at are assigned server-side. On success status=reviewed and revision increments. Member updates and all further reviews then return409, even with a fresh revision. One feedback row per session; stale or duplicate requests cannot create another.

Detail data fields: id/session_id/member_id/difficulty/effort/needs_help/status/revision/created_at/updated_at/reviewed_at/comment/reply/reviewed_by. Before feedback exists, own/staff GET returns data:null for an authorized existing session; unknown session404. Review without feedback404.

Queue GET optional status=pending/reviewed (default pending), needs_help=0/1 and page>=1. Returns 20 rows/page, needs_help first, then oldest created_at/ID first. Queue data omits comment/reply/reviewed_by; detail authorization applies before revealing free text. meta has current_page/last_page/total/per_page. Trainers see only current assignments; owner/admin see active member accounts in their gym. Inactive member/account feedback remains stored but is omitted from queue; staff detail/review uses existing active-member access checks (422).

Wrong role403; unauthenticated401; missing/foreign member/session404; stale revision/in-progress submission/already-reviewed409; invalid fields/help without comment422. Suspended gym403. Member identity query/body fields never select another member. Reassignment changes access immediately, including after review; member’s own historical reply remains readable while their membership/account remains active.

No email/push sending, chat thread, private staff notes, automatic restriction/plan change or health assessment is performed. needs_help is a follow-up flag only. Replies are visible to the member and authorized current staff.
