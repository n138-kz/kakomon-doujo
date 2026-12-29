<?php namespace n138;
ini_set('display_errors', 0);
ini_set('error_log', 'php://stderr');
ini_set('log_errors', 1);
session_name('sessid');
session_start();

require_once('/app/define.php');

class ar4pdwv9ztygsbqg extends local {
    private $conn_database = null;
    public function __construct () {
        parent::init();
        $this->config = parent::config('get');
        $this->conn_database = parent::connectDB($this->config['internal']['database']);
    }
    public function execSQL ($sql, $args=[]) {
        try {
            $stm = $this->conn_database->prepare($sql);
            $stm->execute($args);
            $res = $stm->fetchAll(\PDO::FETCH_ASSOC);
            return [
                'ok' => true,
                'data' => $res,
            ];
        } catch (\PDOException $e) {
            if ($this->conn_database->inTransaction()) { $this->conn_database->rollback(); }
            error_log('Error has occured on '.$e->getFile().'#'.$e->getLine());
            error_log('[Stack trace]'.PHP_EOL.'[0] '.$e->getMessage().PHP_EOL.'[1] '.$e->getTraceAsString());
            return [
                'ok' => false,
                'data' => $e->getMessage(),
            ];
        }
    }
}

use \n138\local;
$proc = new ar4pdwv9ztygsbqg();
$proc->checkAuthn();
$proc->update_expires_at();

$content = [
    'data' => [],
    'legend' => [],
];

error_log(__FILE__.'#'.__LINE__.': '. var_export([
    'content_type' => $_SERVER['HTTP_CONTENT_TYPE'],
    'accept' => $_SERVER['HTTP_ACCEPT'],
    'request_method' => $_SERVER['REQUEST_METHOD'],
], 1));

$role = $proc->role('app');
foreach ($role['role_descr'] as $k => $v) {
    define('DB_ACCESS_LEVEL_FLAG_'.$v['description'], $v['id']);
    /* * ($role['user'] & DB_ACCESS_LEVEL_FLAG_SEARCH) !== 0 * */
    /* * ($role['user'] & DB_ACCESS_LEVEL_FLAG_READ) !== 0 * */
    /* * ($role['user'] & DB_ACCESS_LEVEL_FLAG_UPDATE) !== 0 * */
    /* * ($role['user'] & DB_ACCESS_LEVEL_FLAG_REGIST) !== 0 * */
    /* * ($role['user'] & DB_ACCESS_LEVEL_FLAG_DELETE) !== 0 * */
}
if (!(($role['user'] & DB_ACCESS_LEVEL_FLAG_COMBI_MANAGE) >= DB_ACCESS_LEVEL_FLAG_COMBI_MANAGE)) {
    http_response_code(403);
    header('Content-Type: application/json');
    $m = json_encode([
        'status' => http_response_code(),
        'user' => [
            'permission' => [
                'role' => $role['user'],
                'role_catalog' => $role['role_descr'],
                'minimum_accesslevel' => DB_ACCESS_LEVEL_FLAG_COMBI_MANAGE,
                'access_approved' => (($role['user'] & DB_ACCESS_LEVEL_FLAG_COMBI_MANAGE) !== 0),
            ]
        ],
        'error' => [
            'title' => 'Forbidden.',
            'message' => 'You are NOT having permission on this resource.',
        ],
    ]);
    error_log($m); die($m);
}

if (false) {
} elseif ($_SERVER['REQUEST_METHOD']=='GET') {
    $sql = 'SELECT '.implode(',', [
        'u.id as user_id',
        'u.created_at as user_created_at',
        'u.updated_at as user_updated_at',
        'u.app_username as user_app_username',
        'u.email as user_app_email',
        'u.role as user_role',
        'rs1.role as installationtechniciandigitalclass1_role',
        "cd.rawjson->>'id' discord_id",
        "cd.rawjson->>'email' discord_email",
        "cd.rawjson->>'avatar' discord_avatar",
        "cd.rawjson->>'username' discord_username",
        "cd.rawjson->>'global_name' discord_global_name",
    ]).' FROM app_user u'
    .' LEFT JOIN installationtechniciandigitalclass1_user rs1 ON u.id = rs1.id'
    .' LEFT JOIN app_user_connections_discord cd ON u.id = cd.id'
    .' ORDER BY u.created_at ASC;';
    error_log(var_export($sql, 1));

    $resource = $proc->execSQL($sql);
    error_log(var_export($resource, 1));

    $content['data'] = $resource['data'];

    $sql = 'SELECT * FROM app_user_role ORDER BY id ASC;';
    $resource = $proc->execSQL($sql);

    $content['legend']['role'] = $resource['data'];

    $sql = "SELECT n.nspname as schema, c.relname as name, CASE c.relkind WHEN 'r' THEN 'table' WHEN 'v' THEN 'view' WHEN 'm' THEN 'materialized view' WHEN 'i' THEN 'index' WHEN 'S' THEN 'sequence' WHEN 't' THEN 'TOAST table' WHEN 'f' THEN 'foreign table' WHEN 'p' THEN 'partitioned table' WHEN 'I' THEN 'partitioned index' END as type, pg_catalog.pg_get_userbyid(c.relowner) as owner FROM pg_catalog.pg_class c LEFT JOIN pg_catalog.pg_namespace n ON n.oid = c.relnamespace LEFT JOIN pg_catalog.pg_am am ON am.oid = c.relam WHERE c.relkind IN ('r','p','v','m','S','f','') AND n.nspname <> 'pg_catalog' AND n.nspname !~ '^pg_toast' AND n.nspname <> 'information_schema' AND pg_catalog.pg_table_is_visible(c.oid) ORDER BY 1,2;";
    $resource = $proc->execSQL($sql);

    $content['legend']['d'] = $resource['data'];

    $sql = "SELECT n.nspname as Schema, c.relname as Name, CASE c.relkind WHEN 'r' THEN 'table' WHEN 'v' THEN 'view' WHEN 'm' THEN 'materialized view' WHEN 'i' THEN 'index' WHEN 'S' THEN 'sequence' WHEN 't' THEN 'TOAST table' WHEN 'f' THEN 'foreign table' WHEN 'p' THEN 'partitioned table' WHEN 'I' THEN 'partitioned index' END as Type, pg_catalog.pg_get_userbyid(c.relowner) as Owner FROM pg_catalog.pg_class c LEFT JOIN pg_catalog.pg_namespace n ON n.oid = c.relnamespace LEFT JOIN pg_catalog.pg_am am ON am.oid = c.relam WHERE c.relkind IN ('r','p','') AND n.nspname <> 'pg_catalog' AND n.nspname !~ '^pg_toast' AND n.nspname <> 'information_schema' AND pg_catalog.pg_table_is_visible(c.oid) ORDER BY 1,2;";
    $resource = $proc->execSQL($sql);

    $content['legend']['dt'] = $resource['data'];

    $sql = "SELECT n.nspname as Schema, c.relname as Name, CASE c.relkind WHEN 'r' THEN 'table' WHEN 'v' THEN 'view' WHEN 'm' THEN 'materialized view' WHEN 'i' THEN 'index' WHEN 'S' THEN 'sequence' WHEN 't' THEN 'TOAST table' WHEN 'f' THEN 'foreign table' WHEN 'p' THEN 'partitioned table' WHEN 'I' THEN 'partitioned index' END as Type, pg_catalog.pg_get_userbyid(c.relowner) as Owner FROM pg_catalog.pg_class c LEFT JOIN pg_catalog.pg_namespace n ON n.oid = c.relnamespace WHERE c.relkind IN ('v','') AND n.nspname <> 'pg_catalog' AND n.nspname !~ '^pg_toast' AND n.nspname <> 'information_schema' AND pg_catalog.pg_table_is_visible(c.oid) ORDER BY 1,2;";
    $resource = $proc->execSQL($sql);

    $content['legend']['dv'] = $resource['data'];

    echo json_encode($content, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
} elseif ($_SERVER['REQUEST_METHOD']=='POST') {
    if (false) {
    } elseif (explode(';', $_SERVER['CONTENT_TYPE'])[0]==='application/json') {
        header('Content-Type: application/json; charset=UTF-8');
        $_POST = file_get_contents('php://input');
        $_POST = json_decode($_POST, true);
        $_REQUEST = array_merge($_REQUEST, $_POST);
        if (json_last_error() !== JSON_ERROR_NONE) {
            http_response_code(400);
            $m = json_encode([
                'status' => http_response_code(),
                'error' => [
                    'title' => 'Invalid JSON.',
                    'message' => 'Contains invalid JSON format.',
                ],
            ]);
            error_log($m); die($m);
        }
    } elseif (explode(';', $_SERVER['CONTENT_TYPE'])[0]==='multipart/form-data') {}
    error_log(__FILE__.'#'.__LINE__.PHP_EOL.json_encode($_POST, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));

    foreach ($_POST as $k_data => $v_data) {
        $sql = "UPDATE {$v_data['key']}_user SET role=:val WHERE id=:uid";
        error_log(var_export($sql, 1));

        $resource = $proc->execSQL($sql, [
            'uid' => $v_data['uid'],
            'val' => $v_data['value'],
        ]);
        error_log(__FILE__.'#'.__LINE__.PHP_EOL.var_export($resource, 1));
        http_response_code(204);
        if (!$resource['ok']) {
            http_response_code(500);
            $m = json_encode([
                'status' => http_response_code(),
                'error' => [
                    'title' => 'Internal Server Error',
                    'message' => 'Please check the app log.',
                ],
            ]);
            error_log($m); die($m);
        }
    }
} else {
    http_response_code(405);
}
