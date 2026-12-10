BEGIN;

-- FUNCTION
CREATE OR REPLACE FUNCTION update_updated_at_column()
RETURNS TRIGGER AS $$
BEGIN
    NEW.updated_at = CURRENT_TIMESTAMP;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

CREATE OR REPLACE FUNCTION set_default_ip_in_rawjson()
RETURNS TRIGGER AS $$
BEGIN
    -- rawjson に ip キーが存在しない場合のみ ip カラムの値をセットする
    IF NOT (NEW.rawjson ? 'ip') THEN
        NEW.rawjson = jsonb_set(NEW.rawjson, '{ip}', to_jsonb(NEW.ip::text));
    END IF;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

-- TABLE
DROP TABLE IF EXISTS ipinfo_history CASCADE;
CREATE TABLE IF NOT EXISTS ipinfo_history (
    ip inet NOT NULL,
    created_at TIMESTAMPTZ DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMPTZ DEFAULT CURRENT_TIMESTAMP,
    rawjson JSONB NOT NULL DEFAULT '{}',
    deleted BOOLEAN DEFAULT false
);

-- INSERT (127.0.0.0/8 の一括挿入)
-- INSERT INTO ipinfo_history (ip, rawjson)
--     SELECT ip::inet, jsonb_build_object('ip', ip) AS rawjson
--         FROM (
--             SELECT '127.' || (i >> 16 & 255) || '.' || (i >> 8 & 255) || '.' || (i & 255) AS ip
--                 FROM generate_series(0, 16777215) AS i
--         ) sub;
--
-- begin; delete from public.ipinfo_history where  ip << '127.0.0.0/8'::cidr; commit;
-- SELECT * FROM public.ipinfo_history WHERE ip << '127.0.0.0/8'::cidr ORDER BY ip ASC LIMIT 10;

ALTER TABLE ipinfo_history ADD CONSTRAINT ipinfo_history_pkey PRIMARY KEY (ip);

-- TRIGGER
CREATE OR REPLACE TRIGGER update_ipinfo_history_updated_at
    BEFORE UPDATE ON ipinfo_history
    FOR EACH ROW
    EXECUTE FUNCTION update_updated_at_column();

CREATE OR REPLACE TRIGGER trg_set_default_ip_in_rawjson
    BEFORE INSERT OR UPDATE ON ipinfo_history
    FOR EACH ROW
    EXECUTE FUNCTION set_default_ip_in_rawjson();

COMMIT;

BEGIN;
DROP VIEW IF EXISTS vw_ipinfo_history;
CREATE OR REPLACE VIEW vw_ipinfo_history AS
SELECT
    ip,
    COALESCE(NULLIF(rawjson->>'asn', ''), 'AS65535') AS asn,
    COALESCE(NULLIF(rawjson->>'as_name', ''), 'local') AS as_name,
    COALESCE(NULLIF(rawjson->>'as_domain', ''), 'local') AS as_domain,
    rawjson->>'timezone' AS timezone,
    rawjson->>'continent' AS continent,
    rawjson->>'country' AS country,
    rawjson->>'region' AS region,
    rawjson->>'postal' AS postal,
    rawjson->>'city' AS city,
    rawjson->>'loc' AS loc,
    rawjson->>'hostname' AS hostname
FROM
    ipinfo_history;
SELECT * FROM vw_ipinfo_history;
COMMIT;
