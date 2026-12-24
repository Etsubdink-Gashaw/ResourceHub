# Identity component

Backend component for authentication and roles in ResourceHub.

## Responsibilities

- Register student accounts with a securely hashed password.
- Authenticate users and issue a 24-hour bearer access token.
- Expose the authenticated user and role through `me.php`.
- Revoke a token through `logout.php`.
- Support the `student` and `admin` roles. Public registration always creates a `student`; an administrator must be provisioned by an authorized database/migration process.

## Setup

1. Create the database configuration expected by the existing backend (`backend/db_config.php`), or set `RESOURCEHUB_DB_CONFIG` to another PHP config path.
2. Run `schema.sql` against the configured database.
3. Serve this directory through PHP/Apache or PHP's development server.

## API

All request and response bodies are JSON.

| Method | Endpoint | Purpose |
| --- | --- | --- |
| POST | `/register.php` | Create a student account: `username`, `email`, `password` |
| POST | `/login.php` | Authenticate with `email`, `password` |
| GET | `/me.php` | Return the current user using `Authorization: Bearer <access_token>` |
| POST | `/logout.php` | Revoke the current bearer token |

Passwords are never stored or returned in plain text. Only a SHA-256 hash of each access token is stored in the database.

For protected requests, send the token in this header:

```http
Authorization: Bearer <access_token>
```
