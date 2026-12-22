# EduCoach database

MySQL or a MySQL-compatible server (TiDB works too). The app reads its connection from environment variables, so no login details belong in this repository.

## Files

- `schema.sql`: tables, relationships and indexes
- `initial_data.sql`: sample data for a demo or local copy
- `database_design.md`: notes on the design

## Set up a local copy

With Docker, `docker compose up` in the project root creates the database and imports both files.

With XAMPP:

1. Start Apache and MySQL in the XAMPP Control Panel.
2. Create a database named `educoach`.
3. Import `schema.sql`, then `initial_data.sql`, in phpMyAdmin or from a terminal:

```bash
mysql -u root educoach < schema.sql
mysql -u root educoach < initial_data.sql
```

4. Copy `.env.example` to `.env` in the project root and fill in your own values. Git ignores `.env`.

## Common problems

- **Port 3306 is in use:** change the MySQL port in XAMPP and set `DB_PORT` to match.
- **Access denied:** check `DB_USER` and `DB_PASS` in your `.env`.
- **Import fails:** import `schema.sql` before `initial_data.sql`, into an empty database.
