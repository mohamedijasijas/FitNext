# Verification record

The production Vite build passed. Dependencies are locked; npm audit reported0 vulnerabilities during preparation. Browser tests used a headless Chromium engine and intercepted API fixtures following actual recovered backend Module01 + Module12 response contracts. These fixtures are outside the delivered application; no mock mode or demo credentials ship in the app.

Verified browser scenarios:

1. Login page and backend422 field errors.
2. Cookie-session login, XSRF header and single419 refresh/retry.
3. /me restore and active gym selection.
4. Staff dashboard then gym switch to member dashboard, clearing old data.
5. 390px mobile layout without horizontal overflow; persistent bottom navigation.
6. Reload retains server session and user-scoped gym preference.
7.401 dashboard response expires local auth state and redirects to login.
8. Forgot-password generic response.
9. Registration redirects to sign-in.
10. Direct backend reset-password email URL; token removed after successful reset.
11. Gym create request, slug generation, refreshed memberships and selected context.
12. Logout and protected-page redirect; no browser runtime errors in the suite.

Desktop and mobile renders were visually reviewed. A password toggle/input-label accessibility issue discovered during checks was fixed. Fonts are local and licensed; no external asset request is required for those screens.

Still requires live Windows/Laravel verification: actual session cookie lifecycle, real role/membership data, real dashboards, SMTP/reset-link delivery and invalidation across independent browser tabs. PHP/Laravel was not run in this build environment. Start both local servers as described in the setup guide and perform the first real workflow.
