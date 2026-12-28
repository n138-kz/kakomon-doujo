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
			return $res;
		} catch (\PDOException $e) {
			if ($this->conn_database->inTransaction()) { $this->conn_database->rollback(); }
			error_log('Error has occured on '.$e->getFile().'#'.$e->getLine());
			error_log('[Stack trace]'.PHP_EOL.'[0] '.$e->getMessage().PHP_EOL.'[1] '.$e->getTraceAsString());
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

if (false) {
} elseif ($_SERVER['REQUEST_METHOD']=='GET') {
    $url = 'SELECT '.implode(',', [
        'u.id as user_id',
        'u.created_at as user_created_at',
        'u.updated_at as user_updated_at',
        'u.app_username as user_app_username',
        'u.email as user_app_email',
        'u.role as user_role',
    ]).' FROM app_user u ORDER BY u.created_at ASC;';
	error_log(var_export($url, 1));

    $resource = $proc->execSQL($url);
	error_log(var_export($resource, 1));

    $content['data'] = $resource;

    $url = 'SELECT * FROM app_user_role ORDER BY id ASC;';
	error_log(var_export($url, 1));

    $resource = $proc->execSQL($url);
	error_log(var_export($resource, 1));

    $content['legend']['role'] = $resource;

    echo json_encode($content, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
}
