# Frontend Module 02 — API contracts

All requests use existing src/api.js cookie-session/CSRF handling. Role and gym context come from backend. Direct hash URLs are presentation-guarded, but Laravel remains authoritative and rechecks every mutation.

| UI action | Existing API |
|---|---|
| Member directory | GET /gyms/{gym}/members?search=&status=active&page=1&per_page=20 |
| Trainer directory/picker | GET /gyms/{gym}/trainers with the same filters |
| Read profile | GET /gyms/{gym}/{members|trainers}/{membershipId} |
| New account + role | POST /gyms/{gym}/{members|trainers} |
| Add other role | POST /gyms/{gym}/{members|trainers}, only existing_membership_id |
| Edit gym profile | PATCH /gyms/{gym}/{members|trainers}/{membershipId} |
| Change membership status | PATCH /gyms/{gym}/{members|trainers}/{membershipId}/status |
| Assign/remove trainer | PUT /gyms/{gym}/members/{membershipId}/trainer |
| Assignment history | GET /gyms/{gym}/members/{membershipId}/trainer-history?page=1 |

Person IDs and trainer_id are membership IDs, never global user IDs. Person resource: id/gym_id/user_id/name/email/phone/staff_notes/roles/status/account_active/joined_at/trainer(id,name). Collection responses use data/meta/links. History is the raw paginator (data/current_page/last_page/total), not a resource collection.

Create sends name/email/password/password_confirmation/phone/staff_notes. No role/status/tenant injection; role comes from endpoint path. Names maximum150, email254, phone30, notes5000; password10+ mixed case + number. Creating an already-used global email returns backend validation error. New accounts are not invitations and no email is sent by this frontend action.

Profile edit sends only name/phone/staff_notes, with empty optional fields normalized to null. Display name is gym-local. It does not update account identity/password or touch membership roles/status. Other-role action sends only existing_membership_id and is available only for active, account-active, nonprotected memberships lacking that role.

Status sends only status active/inactive and requires confirmation. Assignment sends only trainer_id (number or explicit null). Picker searches/paginates active trainers and excludes inactive accounts and the member’s own user ID. Selection is retained across search/pages, and server validates current eligibility on save. Removing assignment immediately changes trainer authorization; duplicate links/history are controlled by backend.

Managers may read/manage both directories. Trainers only read active members currently assigned to them, with no create/edit/status/role/assignment/history actions. Member-only roles are denied directory UI. Owner/admin and own memberships have no mutation controls, matching existing GymPeopleService guards. Staff notes remain available only within backend-permitted read scope.

Readonly requests are aborted on route/gym changes. Member lists refresh after successful mutations, and out-of-range pages are clamped after a row disappears. Profile/edit/confirmation transitions remount with fresh server data so stale forms are never briefly shown. Modal dismissal clears temporary credentials. Tab focus revalidates context; same-scope manager forms retain unsaved input, while changed roles and revoked trainer assignments remove stale access/views. This is not a substitute for backend authorization.

Historical API records carry IDs only; UI shows current trainer name when known, otherwise Trainer #ID / Staff #ID. SQL-style timestamps are displayed verbatim (no invented offset). Full identity audit enrichment/invitations/account administration are outside this module.
