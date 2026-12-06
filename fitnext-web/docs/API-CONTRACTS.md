# Frontend Module 01 API contracts

Base /api/v1 through Vite proxy. All fetch calls include credentials, Accept:application/json and X-Requested-With:XMLHttpRequest. Mutation requests send X-XSRF-TOKEN from Laravel XSRF-TOKEN cookie, after GET /sanctum/csrf-cookie. A419 triggers one CSRF refresh/retry. Browser-session endpoints are used; /auth/token is not called. /me401 during initial boot means signed out; authenticated API401 clears context and returns to sign-in.

| Action | Endpoint | Expected payload |
|---|---|---|
| Register | POST /auth/register | name/email/password/password_confirmation; success does not auto-login |
| Login | POST /auth/login | email/password/remember; uses web session + CSRF |
| Restore | GET /me | data.user and data.memberships |
| Sign out | POST /auth/logout | browser-session logout |
| Sign out all | POST /auth/logout-all | clears sessions/tokens through existing service |
| Forgot | POST /auth/forgot-password | email; generic result message |
| Reset | POST /auth/reset-password | token/email/password/password_confirmation |
| Create gym | POST /gyms | name/slug/timezone/country_code and optional contacts/address |
| Gym context | GET /gyms/{id}/context | data.gym/roles/membership_id/permissions |
| Staff dashboard | GET /gyms/{id}/staff-dashboard | Module12 staff data |
| Member dashboard | GET /gyms/{id}/my-dashboard | Module12 member data |

Active memberships are filtered from /me using membership.status and gym_status. Gym preference is sessionStorage keyed by user ID; every selected gym requires a server context request and roles before a dashboard is fetched. In-flight old gym requests are aborted on switch. Tab focus rechecks /me and role context to handle logout/reassignment/shared-cookie changes. Dashboard values are never client-invented demo data.

Dashboard previews only render summaries. UI does not yet execute session start/record, edit templates/schedules, or submit/review feedback. Use next frontend modules for those screens. Backend validation errors are displayed near auth/onboarding fields; role/network/dashboard errors have retry or workspace selection paths.

The frontend never writes roles, membership IDs, session targets or identity privileges. Backend remains authoritative; hidden navigation is only presentation. Server-safe rendering uses React escaping without dangerouslySetInnerHTML. Passwords and reset tokens are not written to persistent browser storage. Reset link query is cleared on successful reset.
