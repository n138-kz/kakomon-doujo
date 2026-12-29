# table-app_user

```mermaid

erDiagram
  APP_USER {
    UUID id
    TEXT email
    TEXT app_username
    TIMESTAMPTZ created_at
    TIMESTAMPTZ updated_at
    JSONB rawjson
    BOOLEAN deleted
    INT role
  }
  APP_USER_ROLE {
    INT id
    TEXT description
  }
  app_user_connections_discord {
    UUID id
    TIMESTAMPTZ created_at
    TIMESTAMPTZ updated_at
    JSONB rawjson
  }
  app_user_connections_discord_guilds {
    UUID idx
    UUID id
    BIGINT discord_uid
    JSONB rawjson
    TIMESTAMPTZ created_at
    TIMESTAMPTZ updated_at
  }
  app_user_connections_discord_connections {
    UUID idx
    UUID id
    BIGINT discord_uid
    JSONB rawjson
    TIMESTAMPTZ created_at
    TIMESTAMPTZ updated_at
  }
  app_authn_session {
    serial id
    UUID userid
    inet ip_address
    TEXT user_agent
    JSONB payload
    UUID session_id
    INT expires_in
    TIMESTAMPTZ created_at
    TIMESTAMPTZ updated_at
  }

  APP_USER ||--|| APP_USER_ROLE : 権限
  APP_USER ||--|{ app_user_connections_discord : 連携情報
  APP_USER ||--o{ app_authn_session : セッション情報
  app_user_connections_discord ||--o{ app_user_connections_discord_guilds : 連携
  app_user_connections_discord ||--o{ app_user_connections_discord_connections : 連携
  app_user_connections_discord_guilds ||--}| APP_USER : 連携
  app_user_connections_discord_connections ||--}| APP_USER : 連携
```
