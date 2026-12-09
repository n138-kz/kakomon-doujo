BEGIN;

-- FUNCTION
CREATE OR REPLACE FUNCTION update_updated_at_column()
RETURNS TRIGGER AS $$
BEGIN
    NEW.updated_at = CURRENT_TIMESTAMP;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

-- 工事担任者デジタル1級
-- Installation Technician Digital Class 1

-- TABLE
DROP TABLE IF EXISTS InstallationTechnicianDigitalClass1_user CASCADE;
CREATE TABLE IF NOT EXISTS InstallationTechnicianDigitalClass1_user (
    id uuid primary key default gen_random_uuid(),
    created_at TIMESTAMPTZ DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMPTZ DEFAULT CURRENT_TIMESTAMP,
    role INT not null default 0,
    CONSTRAINT chk_role_range
        CHECK (role >= 0 AND role <= 63),
    CONSTRAINT fk_userid
        FOREIGN KEY (id)
        REFERENCES app_user(id)
        ON DELETE CASCADE
        ON UPDATE CASCADE
);

-- チェック用トリガー関数
CREATE OR REPLACE FUNCTION check_itdc1_user_role()
RETURNS TRIGGER AS $$
DECLARE
    parent_role INT;
BEGIN
    SELECT role INTO parent_role FROM app_user WHERE id = NEW.id;

    -- 親レコードが存在し、かつ自身のroleが親のrole未満の場合はエラー
    IF FOUND AND NEW.role < parent_role THEN
        RAISE EXCEPTION 'InstallationTechnicianDigitalClass1_user.role (%) must be greater than or equal to app_user.role (%)', NEW.role, parent_role;
    END IF;

    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

-- 子テーブルへのトリガー設定
CREATE TRIGGER trg_check_itdc1_user_role
BEFORE INSERT OR UPDATE OF role ON InstallationTechnicianDigitalClass1_user
FOR EACH ROW
EXECUTE FUNCTION check_itdc1_user_role();

-- 同期用トリガー関数
CREATE OR REPLACE FUNCTION sync_itdc1_user_role_from_parent()
RETURNS TRIGGER AS $$
BEGIN
    -- app_user.role が変更された場合のみ処理
    IF NEW.role IS DISTINCT FROM OLD.role THEN
        UPDATE InstallationTechnicianDigitalClass1_user
        SET
            role = NEW.role,
            updated_at = CURRENT_TIMESTAMP
        WHERE id = NEW.id
          AND role < NEW.role; -- 子側のroleが親の新しいrole未満の場合のみ更新
    END IF;

    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

-- 親テーブル（app_user）へのトリガー設定
CREATE TRIGGER trg_sync_itdc1_user_role
AFTER UPDATE OF role ON app_user
FOR EACH ROW
EXECUTE FUNCTION sync_itdc1_user_role_from_parent();

DROP TABLE IF EXISTS InstallationTechnicianDigitalClass1_category CASCADE;
CREATE TABLE IF NOT EXISTS InstallationTechnicianDigitalClass1_category (
    id integer primary key,
    name text not null
);

DROP TABLE IF EXISTS InstallationTechnicianDigitalClass1_mondaiset CASCADE;
CREATE TABLE IF NOT EXISTS InstallationTechnicianDigitalClass1_mondaiset (
    id uuid primary key default gen_random_uuid(),
    openid text unique not null default gen_random_uuid(),
    mondai jsonb not null,
    created_at TIMESTAMPTZ DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMPTZ DEFAULT CURRENT_TIMESTAMP,
    deleted BOOLEAN default false
);

--
-- 払い出した問題のリスト: SID を外部キーにする
-- 答案提出後にリセットする
DROP TABLE IF EXISTS InstallationTechnicianDigitalClass1_assigns CASCADE;
CREATE TABLE IF NOT EXISTS InstallationTechnicianDigitalClass1_assigns (
    id serial primary key,
    created_at TIMESTAMPTZ DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMPTZ DEFAULT CURRENT_TIMESTAMP,
    user_id uuid not null,
    session_id uuid not null,
    mondai_id uuid not null,
    user_selected varchar(4),
    correct_mondai BOOLEAN DEFAULT false,
    CONSTRAINT fk_userid
        FOREIGN KEY (user_id)
        REFERENCES app_user(id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    CONSTRAINT fk_session_id
        FOREIGN KEY (session_id)
        REFERENCES app_authn_session(session_id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    CONSTRAINT fk_session_id
        FOREIGN KEY (mondai_id)
        REFERENCES InstallationTechnicianDigitalClass1_mondaiset(id)
        ON DELETE CASCADE
        ON UPDATE CASCADE
);

-- 過去に解いた問題のリスト:
DROP TABLE IF EXISTS InstallationTechnicianDigitalClass1_log CASCADE;
CREATE TABLE IF NOT EXISTS InstallationTechnicianDigitalClass1_log (
    id uuid primary key default gen_random_uuid(),
    created_at TIMESTAMPTZ DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMPTZ DEFAULT CURRENT_TIMESTAMP,
    user_id uuid not null,
    mondai_id uuid not null,
    user_selected varchar(4),
    correct_mondai BOOLEAN DEFAULT false,
    CONSTRAINT fk_userid
        FOREIGN KEY (user_id)
        REFERENCES app_user(id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    CONSTRAINT fk_mondai_id
        FOREIGN KEY (mondai_id)
        REFERENCES InstallationTechnicianDigitalClass1_mondaiset(id)
        ON DELETE CASCADE
        ON UPDATE CASCADE
);

DROP TABLE IF EXISTS InstallationTechnicianDigitalClass1_s3storage_key CASCADE;
CREATE TABLE IF NOT EXISTS InstallationTechnicianDigitalClass1_s3storage_key (
    id serial primary key,
    created_at TIMESTAMPTZ DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMPTZ DEFAULT CURRENT_TIMESTAMP,
    Bucket text not null,
    ObjectURL text unique not null,
    ProxiedObjectURL text unique not null,
    Key text not null,
    ETag text not null,
    MIMEType text not null default 'text/plain'
);

INSERT INTO InstallationTechnicianDigitalClass1_category (id, name) VALUES
   (1, '電気通信技術の基礎'),
   (2, '端末設備の接続のための技術及び理論'),
   (3, '端末設備の接続に関する法規');

-- TRIGGER
CREATE OR REPLACE TRIGGER InstallationTechnicianDigitalClass1_mondaiset_updated_at
    BEFORE UPDATE ON InstallationTechnicianDigitalClass1_mondaiset
    FOR EACH ROW
    EXECUTE FUNCTION update_updated_at_column();

CREATE OR REPLACE TRIGGER InstallationTechnicianDigitalClass1_assigns_updated_at
    BEFORE UPDATE ON InstallationTechnicianDigitalClass1_assigns
    FOR EACH ROW
    EXECUTE FUNCTION update_updated_at_column();

CREATE OR REPLACE TRIGGER InstallationTechnicianDigitalClass1_log_updated_at
    BEFORE UPDATE ON InstallationTechnicianDigitalClass1_log
    FOR EACH ROW
    EXECUTE FUNCTION update_updated_at_column();

CREATE OR REPLACE TRIGGER InstallationTechnicianDigitalClass1_s3storage_key_updated_at
    BEFORE UPDATE ON InstallationTechnicianDigitalClass1_s3storage_key
    FOR EACH ROW
    EXECUTE FUNCTION update_updated_at_column();

-- VIEW
DROP VIEW IF EXISTS vw_InstallationTechnicianDigitalClass1_mondaiset_ramdom_mondais;
CREATE OR REPLACE VIEW vw_InstallationTechnicianDigitalClass1_mondaiset_ramdom_mondais AS
    SELECT m.id internal_id, m.openid id, m.mondai, c.name
    FROM InstallationTechnicianDigitalClass1_mondaiset m
    JOIN installationtechniciandigitalclass1_category c
    ON m.mondai->>'category' = c.id::text
    WHERE deleted = false
    ORDER BY random();

DROP VIEW IF EXISTS vw_InstallationTechnicianDigitalClass1_mondaiset_category1_ramdom_mondais;
CREATE OR REPLACE VIEW vw_InstallationTechnicianDigitalClass1_mondaiset_category1_ramdom_mondais AS
    SELECT m.id internal_id, m.openid id, m.mondai, c.name
    FROM InstallationTechnicianDigitalClass1_mondaiset m
    JOIN installationtechniciandigitalclass1_category c
    ON m.mondai->>'category' = c.id::text
    WHERE deleted = false AND m.mondai->>'category' = '1'
    ORDER BY random();

DROP VIEW IF EXISTS vw_InstallationTechnicianDigitalClass1_mondaiset_category2_ramdom_mondais;
CREATE OR REPLACE VIEW vw_InstallationTechnicianDigitalClass1_mondaiset_category2_ramdom_mondais AS
    SELECT m.id internal_id, m.openid id, m.mondai, c.name
    FROM InstallationTechnicianDigitalClass1_mondaiset m
    JOIN installationtechniciandigitalclass1_category c
    ON m.mondai->>'category' = c.id::text
    WHERE deleted = false AND m.mondai->>'category' = '2'
    ORDER BY random();

DROP VIEW IF EXISTS vw_InstallationTechnicianDigitalClass1_mondaiset_category3_ramdom_mondais;
CREATE OR REPLACE VIEW vw_InstallationTechnicianDigitalClass1_mondaiset_category3_ramdom_mondais AS
    SELECT m.id internal_id, m.openid id, m.mondai, c.name
    FROM InstallationTechnicianDigitalClass1_mondaiset m
    JOIN installationtechniciandigitalclass1_category c
    ON m.mondai->>'category' = c.id::text
    WHERE deleted = false AND m.mondai->>'category' = '3'
    ORDER BY random();

DROP VIEW IF EXISTS vw_InstallationTechnicianDigitalClass1_mset_rnd_mondais;
CREATE OR REPLACE VIEW vw_InstallationTechnicianDigitalClass1_mset_rnd_mondais AS
    SELECT m.id internal_id, m.openid id, m.mondai, c.name
    FROM InstallationTechnicianDigitalClass1_mondaiset m
    JOIN installationtechniciandigitalclass1_category c
    ON m.mondai->>'category' = c.id::text
    WHERE deleted = false
    ORDER BY random();

DROP VIEW IF EXISTS vw_InstallationTechnicianDigitalClass1_mset_category1_rnd_mondais;
CREATE OR REPLACE VIEW vw_InstallationTechnicianDigitalClass1_mset_cat1_rnd_mondais AS
    SELECT m.id internal_id, m.openid id, m.mondai, c.name
    FROM InstallationTechnicianDigitalClass1_mondaiset m
    JOIN installationtechniciandigitalclass1_category c
    ON m.mondai->>'category' = c.id::text
    WHERE deleted = false AND m.mondai->>'category' = '1'
    ORDER BY random();

DROP VIEW IF EXISTS vw_InstallationTechnicianDigitalClass1_mset_category2_rnd_mondais;
CREATE OR REPLACE VIEW vw_InstallationTechnicianDigitalClass1_mset_cat2_rnd_mondais AS
    SELECT m.id internal_id, m.openid id, m.mondai, c.name
    FROM InstallationTechnicianDigitalClass1_mondaiset m
    JOIN installationtechniciandigitalclass1_category c
    ON m.mondai->>'category' = c.id::text
    WHERE deleted = false AND m.mondai->>'category' = '2'
    ORDER BY random();

DROP VIEW IF EXISTS vw_InstallationTechnicianDigitalClass1_mset_category3_rnd_mondais;
CREATE OR REPLACE VIEW vw_InstallationTechnicianDigitalClass1_mset_cat3_rnd_mondais AS
    SELECT m.id internal_id, m.openid id, m.mondai, c.name
    FROM InstallationTechnicianDigitalClass1_mondaiset m
    JOIN installationtechniciandigitalclass1_category c
    ON m.mondai->>'category' = c.id::text
    WHERE deleted = false AND m.mondai->>'category' = '3'
    ORDER BY random();

DROP VIEW IF EXISTS vw_InstallationTechnicianDigitalClass1_mondaiset_count;
CREATE OR REPLACE VIEW vw_InstallationTechnicianDigitalClass1_mondaiset_count AS
    SELECT (SELECT COUNT(OPENID) FROM INSTALLATIONTECHNICIANDIGITALCLASS1_MONDAISET) count_all,
    (
        SELECT COUNT(OPENID)
        FROM INSTALLATIONTECHNICIANDIGITALCLASS1_MONDAISET
        WHERE MONDAI ->> 'category' = '1'
    ) count_category_1,
    (
        SELECT COUNT(OPENID)
        FROM INSTALLATIONTECHNICIANDIGITALCLASS1_MONDAISET
        WHERE MONDAI ->> 'category' = '2'
    ) count_category_2,
    (
        SELECT COUNT(OPENID)
        FROM INSTALLATIONTECHNICIANDIGITALCLASS1_MONDAISET
        WHERE MONDAI ->> 'category' = '3'
    ) count_category_3;

DROP VIEW IF EXISTS vw_InstallationTechnicianDigitalClass1_mondaiset_recentadd;
CREATE OR REPLACE VIEW vw_InstallationTechnicianDigitalClass1_mondaiset_recentadd AS
    SELECT id,openid,created_at,updated_at
    FROM installationtechniciandigitalclass1_mondaiset
    WHERE created_at > CURRENT_TIMESTAMP - INTERVAL '12 hours' OR mondai->'kaisetsu'->'text' IS NULL OR mondai->'kaisetsu'->>'text' <> ''
    ORDER BY created_at ASC;

DROP VIEW IF EXISTS vw_InstallationTechnicianDigitalClass1_exam_rounds;
CREATE OR REPLACE VIEW vw_InstallationTechnicianDigitalClass1_exam_rounds AS
    WITH extracted AS (
        SELECT DISTINCT
            SUBSTRING(mondai->>'kakosyutsudai' FROM '(?:平成|令和)(?:元|[0-9]+)年度?第[0-9]+回') AS o
        FROM installationtechniciandigitalclass1_mondaiset
    )
    SELECT o
    FROM extracted
    WHERE o IS NOT NULL -- 万が一マッチしない行があっても除外する安全策
    ORDER BY
    -- 1. 西暦に変換して年度順に並べる
        (CASE
            WHEN o LIKE '平成%' THEN 1988
            WHEN o LIKE '令和%' THEN 2018
            ELSE 0
        END) +
        (CASE
            WHEN SUBSTRING(o FROM '(?:平成|令和)(元|[0-9]+)年度?') = '元' THEN 1
            ELSE CAST(SUBSTRING(o FROM '(?:平成|令和)([0-9]+)年度?') AS INTEGER)
        END) ASC,

        -- 2. 「第◯回」を数値にして並べる
        CAST(SUBSTRING(o FROM '第([0-9]+)回') AS INTEGER) ASC;

DROP VIEW IF EXISTS vw_InstallationTechnicianDigitalClass1_category1_exam_rounds;
CREATE OR REPLACE VIEW vw_InstallationTechnicianDigitalClass1_category1_exam_rounds AS
    WITH extracted AS (
        SELECT DISTINCT
            SUBSTRING(mondai->>'kakosyutsudai' FROM '(?:平成|令和)(?:元|[0-9]+)年度?第[0-9]+回') AS o
        FROM installationtechniciandigitalclass1_mondaiset m
        WHERE m.mondai->>'category' = '1'
    )
    SELECT o
    FROM extracted
    WHERE o IS NOT NULL -- 万が一マッチしない行があっても除外する安全策
    ORDER BY
    -- 1. 西暦に変換して年度順に並べる
        (CASE
            WHEN o LIKE '平成%' THEN 1988
            WHEN o LIKE '令和%' THEN 2018
            ELSE 0
        END) +
        (CASE
            WHEN SUBSTRING(o FROM '(?:平成|令和)(元|[0-9]+)年度?') = '元' THEN 1
            ELSE CAST(SUBSTRING(o FROM '(?:平成|令和)([0-9]+)年度?') AS INTEGER)
        END) ASC,

        -- 2. 「第◯回」を数値にして並べる
        CAST(SUBSTRING(o FROM '第([0-9]+)回') AS INTEGER) ASC;

DROP VIEW IF EXISTS vw_InstallationTechnicianDigitalClass1_category2_exam_rounds;
CREATE OR REPLACE VIEW vw_InstallationTechnicianDigitalClass1_category2_exam_rounds AS
    WITH extracted AS (
        SELECT DISTINCT
            SUBSTRING(mondai->>'kakosyutsudai' FROM '(?:平成|令和)(?:元|[0-9]+)年度?第[0-9]+回') AS o
        FROM installationtechniciandigitalclass1_mondaiset m
        WHERE m.mondai->>'category' = '2'
    )
    SELECT o
    FROM extracted
    WHERE o IS NOT NULL -- 万が一マッチしない行があっても除外する安全策
    ORDER BY
    -- 1. 西暦に変換して年度順に並べる
        (CASE
            WHEN o LIKE '平成%' THEN 1988
            WHEN o LIKE '令和%' THEN 2018
            ELSE 0
        END) +
        (CASE
            WHEN SUBSTRING(o FROM '(?:平成|令和)(元|[0-9]+)年度?') = '元' THEN 1
            ELSE CAST(SUBSTRING(o FROM '(?:平成|令和)([0-9]+)年度?') AS INTEGER)
        END) ASC,

        -- 2. 「第◯回」を数値にして並べる
        CAST(SUBSTRING(o FROM '第([0-9]+)回') AS INTEGER) ASC;

DROP VIEW IF EXISTS vw_InstallationTechnicianDigitalClass1_category3_exam_rounds;
CREATE OR REPLACE VIEW vw_InstallationTechnicianDigitalClass1_category3_exam_rounds AS
    WITH extracted AS (
        SELECT DISTINCT
            SUBSTRING(mondai->>'kakosyutsudai' FROM '(?:平成|令和)(?:元|[0-9]+)年度?第[0-9]+回') AS o
        FROM installationtechniciandigitalclass1_mondaiset m
        WHERE m.mondai->>'category' = '3'
    )
    SELECT o
    FROM extracted
    WHERE o IS NOT NULL -- 万が一マッチしない行があっても除外する安全策
    ORDER BY
    -- 1. 西暦に変換して年度順に並べる
        (CASE
            WHEN o LIKE '平成%' THEN 1988
            WHEN o LIKE '令和%' THEN 2018
            ELSE 0
        END) +
        (CASE
            WHEN SUBSTRING(o FROM '(?:平成|令和)(元|[0-9]+)年度?') = '元' THEN 1
            ELSE CAST(SUBSTRING(o FROM '(?:平成|令和)([0-9]+)年度?') AS INTEGER)
        END) ASC,

        -- 2. 「第◯回」を数値にして並べる
        CAST(SUBSTRING(o FROM '第([0-9]+)回') AS INTEGER) ASC;

COMMIT;
