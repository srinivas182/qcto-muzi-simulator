#!/bin/sh
# First start only: the application gets its own role. It owns its database but is NOT a superuser and
# cannot bypass row-level security, so PostgreSQL keeps training providers apart (checked by ops:check).
set -eu
psql -v ON_ERROR_STOP=1 --username "$POSTGRES_USER" <<SQL
CREATE ROLE "$APP_DB_USER" LOGIN PASSWORD '$APP_DB_PASSWORD' NOSUPERUSER NOBYPASSRLS NOCREATEROLE NOCREATEDB;
CREATE DATABASE "$APP_DB" OWNER "$APP_DB_USER";
SQL
