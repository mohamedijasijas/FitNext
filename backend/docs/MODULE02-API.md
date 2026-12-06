# FitNext Module 02 API

Base: `http://localhost:8000/api/v1`

Headers: `Authorization: Bearer YOUR_TOKEN`, `Accept: application/json`, `Content-Type: application/json`.

Use your owner/admin account's token from `POST /auth/token`. Tokens and gym onboarding are Module 01 endpoints. Cookie authentication remains supported through the existing first-party Sanctum flow.

Every ID below means a `gym_memberships.id`. The response also provides a separate `user_id`. Never substitute a user ID for a membership ID.

## Endpoints

| Method | Path | Access |
|---|---|---|
| GET | `/gyms/{gym}/members` | Owner/admin, or trainer's assigned members |
| POST | `/gyms/{gym}/members` | Owner/admin |
| GET | `/gyms/{gym}/members/{id}` | Owner/admin, or assigned trainer |
| PATCH | `/gyms/{gym}/members/{id}` | Owner/admin |
| PATCH | `/gyms/{gym}/members/{id}/status` | Owner/admin |
| GET | `/gyms/{gym}/trainers` | Owner/admin |
| POST | `/gyms/{gym}/trainers` | Owner/admin |
| GET | `/gyms/{gym}/trainers/{id}` | Owner/admin |
| PATCH | `/gyms/{gym}/trainers/{id}` | Owner/admin |
| PATCH | `/gyms/{gym}/trainers/{id}/status` | Owner/admin |
| PUT | `/gyms/{gym}/members/{id}/trainer` | Owner/admin |
| GET | `/gyms/{gym}/members/{id}/trainer-history` | Owner/admin |

All endpoints require an active user, active membership and active gym. Cross-gym targets return 404. Forbidden operations return 403; invalid data returns 422.

## Create new member or trainer

POST to the relevant collection. The endpoint selects the role; clients cannot supply roles or gym/user IDs.

```json
{
  "name": "Ijas",
  "email": "ijas.member@example.com",
  "password": "ChangeMe12345",
  "password_confirmation": "ChangeMe12345",
  "phone": "0776127991",
  "staff_notes": "Prefers evening sessions"
}
```

Password: at least 10 characters, mixed-case letters and a number, confirmed. Use a unique password for each real account and arrange password reset before regular use. Creating an account does not send an invitation email.

Email is trimmed/lowercased. An existing global email is rejected without changing the account or attaching it to this gym. Success returns 201 with a `data` object.

## Add another role inside this gym

For an existing member becoming a trainer, POST `/gyms/{gym}/trainers` with:

```json
{"existing_membership_id": 12}
```

For an existing trainer becoming a member, use the members endpoint. Send no credentials/profile fields in this mode. Membership must already be active in the same gym. Protected owner/admin memberships cannot be altered here. A repeated role addition returns 422.

## Edit gym-local profile

PATCH either member/trainer detail endpoint:

```json
{"name": "Mohamed Ijas", "phone": "0776127991", "staff_notes": "Evening sessions"}
```

All fields are optional. Phone and staff notes can be cleared with `null`. Email, password, status, roles and identity fields cannot be changed through this endpoint.

## Activate/deactivate

PATCH the status endpoint:

```json
{"status": "inactive"}
```

Use `active` to reactivate. This changes the gym membership, including both roles if present; it does not globally disable the login account. Deactivation releases relevant assignments and records events.

## Assign, reassign or remove trainer

PUT `/gyms/{gym}/members/{member_id}/trainer`:

```json
{"trainer_id": 15}
```

Use `{"trainer_id": null}` to unassign. Both accounts and memberships must be active for assignment. Trainer must have the trainer role in this gym. A person cannot train themselves. A repeated request with the same current trainer is a no-op.

All assignment/status writes use a transaction and serialize on the gym row. History records changes, not repeated no-ops.

## List filters

`?search=ijas&status=active&per_page=20&page=1`

Members also support `trainer_id=15`. Trainer readers always remain restricted to their own active assignments, regardless of filters. Search checks profile name/phone and login name/email. `per_page` is 1–100. Sorting: newest membership first. Standard Laravel resource pagination provides `data`, `links`, `meta`.

## Person response

```json
{
  "data": {
    "id": 12,
    "gym_id": 1,
    "user_id": 8,
    "name": "Mohamed Ijas",
    "email": "ijas.member@example.com",
    "phone": "0776127991",
    "staff_notes": "Evening sessions",
    "roles": ["member"],
    "status": "active",
    "account_active": true,
    "joined_at": "2026-10-22T06:00:00+00:00",
    "trainer": {"id": 15, "name": "Ahmed"}
  }
}
```

Existing Module 01 memberships without a profile display the shared user's name until a gym-local profile is saved. No password, token or auth_version is exposed.

Assignment history uses a paginated envelope with `data`, `total`, `current_page`, `per_page` and Laravel paginator links. Events include `member_id`, `previous_trainer_id`, `trainer_id`, `actor_id`, `reason` and `created_at`. Only owner/admin can read history.

## Quick manual check

1. With owner token, create one trainer and two members. Record membership IDs.
2. Assign member A to the trainer; leave member B unassigned.
3. Login as trainer using `/auth/token`. Member list must contain A only; opening B must return 404.
4. Trainer PATCH/POST/status/assignment operations must return 403.
5. With owner token, reassign A; former trainer must lose access immediately.
6. Deactivate the new trainer; owner sees `trainer: null` on A. History includes the release event.
7. Try using another gym's trainer ID; expect 404 and unchanged assignment.
