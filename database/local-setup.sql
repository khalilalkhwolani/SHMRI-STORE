-- Run once in pgAdmin Query Tool connected to the default postgres database.
-- Replace the placeholder with a strong local-only password before execution.
-- Run each statement separately in pgAdmin Query Tool.
-- CREATE DATABASE statements must be run outside a transaction block.

CREATE ROLE shmri_app WITH LOGIN PASSWORD 'REPLACE_WITH_A_STRONG_LOCAL_PASSWORD';
CREATE DATABASE shmri_store OWNER shmri_app;
CREATE DATABASE shmri_test OWNER shmri_app;
