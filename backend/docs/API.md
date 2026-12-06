# Foundation API contract

Base path: `/api/v1`. Send `Accept: application/json`, and JSON bodies with `Content-Type: application/json`.

| Method | Path | Authentication | Result |
| --- | --- | --- | --- |
| GET | `/health` | Public | 200 API status |
| POST | `/auth/register` | Public | 201 user created; not automatically logged in |
| POST | `/auth/login` | Browser CSRF/session | 200 browser login |
| POST | `/auth/token` | Credentials | 200 bearer token, expiry and user |
| POST | `/auth/forgot-password` | Public | 200 generic reset message |
| POST | `/auth/reset-password` | Valid email/token | 200 reset and session revocation |
| GET | `/me` | Cookie or bearer | 200 user and own memberships |
| POST | `/auth/logout` | Browser session + CSRF | 200 current browser logout |
| POST | `/auth/token/logout` | Bearer | 200 current bearer token revoked |
| POST | `/auth/logout-all` | Cookie or bearer | 200 all sessions/tokens revoked |
| GET | `/gyms` | Cookie or bearer | 200 paginated own active gyms |
| POST | `/gyms` | Cookie or bearer | 201 gym and owner membership created |
| GET | `/gyms/{gym}` | Active gym membership | 200 gym details |
| GET | `/gyms/{gym}/context` | Active gym membership | 200 roles and implemented permissions |
| PATCH | `/gyms/{gym}` | Owner/admin in that gym | 200 updated gym |

Registration: `name`, `email`, `password`, `password_confirmation`. Password minimum 10 characters, mixed case and numbers. Token login: `email`, `password`, optional `device_name`. Browser login also accepts `remember`.

Create gym requires `name`, `slug`, `timezone`, `country_code`; optional `address`, `contact_email`, `contact_phone`. Slug is unique lowercase letters/numbers separated by hyphens. Gym PATCH accepts these fields except slug. Status/role changes are not exposed in this module.

Validation failures: HTTP 422 with `message` and `errors`. Guest: 401. Permission/account/gym status: 403. Missing/inaccessible gym: 404. Rate limit: 429. Success data is under `data`; paginated collections also provide Laravel `links` and `meta`.

An account can own gym A and be trainer/member in gym B. Authorization always checks the membership for the route's gym. Requests cannot select privileges by providing a `gym_id` or `roles` in their body.
