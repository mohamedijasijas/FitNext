# FitNext Web — Frontend Module03

React19 + Vite7. Requires Frontend01/02 and backend Modules01–13. Read ../START-HERE-Frontend03.md for source-overlay installation and workflow.

npm run build; npm run dev. Keep existing .env and PHP/MySQL servers. No dependencies or migrations added.

src/Library.jsx adds gym-scoped exercises/equipment, filters, forms, native dialogs, explicit equipment-link replacement, archive/restore and trainer permissions. App.jsx adds staff library navigation. Existing auth and People.jsx workflows are retained. api.js propagates cancelled JSON reads; shared Field labels now remain accessible after validation errors.

See docs/MODULE03-LIBRARY.md for contracts and docs/VERIFICATION-MODULE03.md for validation scope. No demo accounts or test fixtures ship in production.
