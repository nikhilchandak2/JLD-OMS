CREATE TABLE IF NOT EXISTS crm_workspace_revisions (
    revision INT NOT NULL PRIMARY KEY
);

CREATE TABLE IF NOT EXISTS crm_workspace_entries (
    bucket VARCHAR(32) NOT NULL,
    id VARCHAR(64) NOT NULL,
    payload LONGTEXT NOT NULL,
    PRIMARY KEY (bucket, id)
);
