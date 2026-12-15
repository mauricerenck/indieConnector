CREATE TABLE IF NOT EXISTS migrations (
    version NUMBER UNIQUE
);

CREATE TABLE IF NOT EXISTS webmentions_sent (
    id TEXT NOT NULL,
    page_uuid TEXT NOT NULL,
    target_url TEXT NOT NULL,
    target_name TEXT,
    target_avatar TEXT,
    source_url TEXT,
    status TEXT,
    updates INT DEFAULT '1',
    created_at TEXT DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id)
);

CREATE TABLE IF NOT EXISTS webmentions_received (
    id TEXT NOT NULL,
    page_uuid TEXT,
    target_url TEXT NOT NULL,
    target_language TEXT,
    source_url TEXT NOT NULL,
    source_name TEXT,
    source_avatar TEXT,
    source_profile_url TEXT,
    mention_type TEXT,
    mention_content TEXT,
    mention_service TEXT,
    mention_parent TEXT,
    status TEXT NOT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    blocked INT,
    PRIMARY KEY (id)
    );

CREATE TABLE IF NOT EXISTS webmentions_blocked_urls (
    url TEXT NOT NULL,
    direction TEXT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE UNIQUE INDEX IF NOT EXISTS idx_webmentions_blocked_urls_url_direction
    ON webmentions_blocked_urls (url, direction);


CREATE TABLE IF NOT EXISTS posts_sent (
id TEXT,
page_uuid TEXT NOT NULL,
external_id TEXT,
post_url TEXT NOT NULL,
post_service TEXT NOT NULL,
post_content TEXT,
active BOOLEAN NOT NULL CHECK (TRUE),
status TEXT,
sent_date TEXT DEFAULT CURRENT_TIMESTAMP,
schedule_date TEXT,
last_fetched TEXT NOT NULL DEFAULT '0',
fetch_retries INT DEFAULT '0',
created_at TEXT DEFAULT CURRENT_TIMESTAMP,
updated_at TEXT DEFAULT CURRENT_TIMESTAMP,
PRIMARY KEY ("id"));

CREATE TABLE IF NOT EXISTS mastodon_sync_state (
    post_id TEXT NOT NULL,
    like_of TEXT NOT NULL DEFAULT 0,
    repost_of TEXT NOT NULL DEFAULT 0,
    mention_of TEXT NOT NULL DEFAULT 0,
    in_reply_to TEXT NOT NULL DEFAULT 0,
    last_full_sync INTEGER NOT NULL DEFAULT 0,
    PRIMARY KEY (post_id)
)

CREATE TABLE IF NOT EXISTS responses_blocked_profiles (
    url TEXT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE UNIQUE INDEX IF NOT EXISTS idx_responses_blocked_profiles
    ON responses_blocked_profiles (url);

CREATE TRIGGER wm_sent_increment_updates_after_update
AFTER UPDATE ON webmentions_sent
FOR EACH ROW
WHEN NEW.updates = OLD.updates
BEGIN
    UPDATE webmentions_sent
    SET updates = updates + 1
    WHERE id = NEW.id;
END;
