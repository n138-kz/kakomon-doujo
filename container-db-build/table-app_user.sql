BEGIN;

-- FUNCTION
CREATE OR REPLACE FUNCTION update_updated_at_column()
RETURNS TRIGGER AS $$
BEGIN
    NEW.updated_at = CURRENT_TIMESTAMP;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

-- FUNCTION uuidv7
CREATE OR REPLACE FUNCTION uuid_generate_v7()
RETURNS uuid
AS $$
DECLARE
  unix_ts_ms bytea;
  uuid_bytes bytea;
BEGIN
  -- 48ビット(6バイト)のミリ秒タイムスタンプを取得
  unix_ts_ms = substring(int8send(floor(extract(epoch FROM clock_timestamp()) * 1000)::bigint) FROM 3);

  -- タイムスタンプ(6バイト) + ランダム値(先頭10バイト) を結合して16バイトにする
  uuid_bytes = unix_ts_ms || substring(decode(replace(gen_random_uuid()::text, '-', ''), 'hex') FROM 1 FOR 10);

  -- バージョン7 (0x70) とバリアント (0x80) のビットを設定
  uuid_bytes = set_byte(uuid_bytes, 6, (get_byte(uuid_bytes, 6) & 15) | 112);
  uuid_bytes = set_byte(uuid_bytes, 8, (get_byte(uuid_bytes, 8) & 63) | 128);

  RETURN encode(uuid_bytes, 'hex')::uuid;
END
$$
LANGUAGE plpgsql
VOLATILE;

-- TABLE
DROP TABLE IF EXISTS app_user_role CASCADE;
CREATE TABLE IF NOT EXISTS IF NOT EXISTS app_user_role (
    id INT PRIMARY KEY,
    description TEXT NOT NULL
);

DROP TABLE IF EXISTS app_user CASCADE;
CREATE TABLE IF NOT EXISTS app_user (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    email TEXT,
    app_username TEXT,
    created_at TIMESTAMPTZ DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMPTZ DEFAULT CURRENT_TIMESTAMP,
    rawjson JSONB NOT NULL DEFAULT '{}',
    deleted BOOLEAN DEFAULT false,
    role INT NOT NULL DEFAULT 0,
    CONSTRAINT chk_role_range
        CHECK (role >= 0 AND role <= 63)
);

DROP TABLE IF EXISTS app_user_connections_discord CASCADE;
CREATE TABLE IF NOT EXISTS app_user_connections_discord (
    id UUID PRIMARY KEY,
    created_at TIMESTAMPTZ DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMPTZ DEFAULT CURRENT_TIMESTAMP,
    rawjson JSONB NOT NULL DEFAULT '{}',
    CONSTRAINT fk_userid
        FOREIGN KEY (id)
        REFERENCES app_user(id)
        ON DELETE CASCADE
        ON UPDATE CASCADE
);

DROP TABLE IF EXISTS app_user_connections_discord_guilds CASCADE;
CREATE TABLE IF NOT EXISTS app_user_connections_discord_guilds (
    idx UUID PRIMARY KEY DEFAULT uuid_generate_v7(),
    id UUID NOT NULL,
    discord_uid BIGINT NOT NULL,
    rawjson JSONB NOT NULL DEFAULT '{}',
    created_at TIMESTAMPTZ DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMPTZ DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_userid
        FOREIGN KEY (id)
        REFERENCES app_user(id)
        ON DELETE CASCADE
        ON UPDATE CASCADE
);

DROP TABLE IF EXISTS app_user_connections_discord_connections CASCADE;
CREATE TABLE IF NOT EXISTS app_user_connections_discord_connections (
    idx UUID PRIMARY KEY DEFAULT uuid_generate_v7(),
    id UUID NOT NULL,
    discord_uid BIGINT NOT NULL,
    rawjson JSONB NOT NULL DEFAULT '{}',
    created_at TIMESTAMPTZ DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMPTZ DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_userid
        FOREIGN KEY (id)
        REFERENCES app_user(id)
        ON DELETE CASCADE
        ON UPDATE CASCADE
);

DROP TABLE IF EXISTS app_authn_session CASCADE;
CREATE TABLE IF NOT EXISTS app_authn_session (
    id serial PRIMARY KEY,
    userid UUID NOT NULL,
    ip_address inet NOT NULL DEFAULT '::1'::inet,
    user_agent TEXT NOT NULL,
    payload JSONB NOT NULL DEFAULT '{}',
    session_id UUID NOT NULL UNIQUE DEFAULT gen_random_uuid(),
    expires_in INT NOT NULL DEFAULT (1::int4 << 31),
    created_at TIMESTAMPTZ DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMPTZ DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_userid
        FOREIGN KEY (userid)
        REFERENCES app_user(id)
        ON DELETE CASCADE
        ON UPDATE CASCADE
);

DROP TABLE IF EXISTS app_s3storage_key CASCADE;
CREATE TABLE IF NOT EXISTS app_s3storage_key (
    id serial PRIMARY KEY,
    created_at TIMESTAMPTZ DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMPTZ DEFAULT CURRENT_TIMESTAMP,
    Bucket TEXT NOT NULL,
    ObjectURL TEXT UNIQUE NOT NULL,
    ProxiedObjectURL TEXT UNIQUE NOT NULL,
    Key TEXT NOT NULL,
    ETag TEXT NOT NULL,
    MIMEType TEXT NOT NULL DEFAULT 'text/plain'
);

-- INITIAL DATA
INSERT INTO app_user_role VALUES
(0,  'NONE'),
(1,  'SEARCH'),
(2,  'READ'),
(4,  'UPDATE'),
(8,  'REGIST'),
(16, 'DELETE'),
(32, 'MANAGE'),
(3,  'COMBI_READ'),
(7,  'COMBI_UPDATE'),
(15, 'COMBI_REGIST'),
(31, 'COMBI_DELETE'),
(63, 'COMBI_MANAGE');

-- TRIGGER
CREATE OR REPLACE TRIGGER update_app_user_updated_at
    BEFORE UPDATE ON app_user
    FOR EACH ROW
    EXECUTE FUNCTION update_updated_at_column();

CREATE OR REPLACE TRIGGER update_app_user_connections_discord_updated_at
    BEFORE UPDATE ON app_user_connections_discord
    FOR EACH ROW
    EXECUTE FUNCTION update_updated_at_column();

CREATE OR REPLACE TRIGGER update_app_authn_session_updated_at
    BEFORE UPDATE ON app_authn_session
    FOR EACH ROW
    EXECUTE FUNCTION update_updated_at_column();

CREATE OR REPLACE TRIGGER update_app_s3storage_key_updated_at
    BEFORE UPDATE ON app_s3storage_key
    FOR EACH ROW
    EXECUTE FUNCTION update_updated_at_column();

CREATE OR REPLACE TRIGGER update_app_user_connections_discord_guilds_updated_at
    BEFORE UPDATE ON app_user_connections_discord_guilds
    FOR EACH ROW
    EXECUTE FUNCTION update_updated_at_column();

CREATE OR REPLACE TRIGGER update_app_user_connections_discord_connections_updated_at
    BEFORE UPDATE ON app_user_connections_discord_connections
    FOR EACH ROW
    EXECUTE FUNCTION update_updated_at_column();

-- VIEW
DROP VIEW IF EXISTS vw_app_authn_session_expired;
CREATE OR REPLACE VIEW vw_app_authn_session_expired AS
    SELECT *
    FROM app_authn_session
    WHERE updated_at + make_interval(secs => expires_in) <= CURRENT_TIMESTAMP;

DROP VIEW IF EXISTS vw_app_authn_session_active;
CREATE OR REPLACE VIEW vw_app_authn_session_active AS
    SELECT *
    FROM app_authn_session
    WHERE updated_at + make_interval(secs => expires_in) > CURRENT_TIMESTAMP;

DROP VIEW IF EXISTS vw_app_user_contact;
CREATE OR REPLACE VIEW vw_app_user_contact AS
    SELECT
        id app_userid,
        created_at,
        updated_at,
        app_username,
        email app_email,
        rawjson->>'global_name' discord_username,
        rawjson->>'email' discord_email
    FROM app_user;

COMMIT;

BEGIN;
    DROP VIEW IF EXISTS vw_app_user_connections_discord;
    CREATE OR REPLACE VIEW vw_app_user_connections_discord AS
        SELECT
            u.id
            , u.email
            , u.app_username
            , u.created_at
            , u.updated_at
            , c.rawjson
            , u.deleted
            , u.role
        FROM app_user u
        JOIN app_user_connections_discord c
            ON u.id=c.id
    ;
COMMIT;
