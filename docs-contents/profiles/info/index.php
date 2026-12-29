<?php namespace n138;
ini_set('display_errors', 0);
ini_set('error_log', 'php://stderr');
ini_set('log_errors', 1);
session_name('sessid');
session_start();

require_once('/app/define.php');

use \n138\resource_1;
$proc = new resource_user();
header('Content-Type: text/plain');
$proc->checkAuthn();
$proc->update_expires_at();

$content = [];
$content['user'] = [
	'created_at' => time(),
	'updated_at' => time(),
];
$content['data'] = [
	'configured' => [
		'name' => null ?? '',
		'email' => null ?? '',
	],
	'alignment' => [
		'discord' => [
			'name' => null ?? '',
			'email' => null ?? '',
		],
	],
	'session' => [
		'history' => null ?? [],
	],
];

error_log(__FILE__.'#'.__LINE__.': '. var_export([
	'content_type' => $_SERVER['HTTP_CONTENT_TYPE'],
	'accept' => $_SERVER['HTTP_ACCEPT'],
	'request_method' => $_SERVER['REQUEST_METHOD'],
], 1));

if (false) {
} elseif ($_SERVER['REQUEST_METHOD']=='GET') {
	$resource = $proc->execSQL('SELECT * FROM vw_app_user_contact WHERE app_userid = ?;', [$_SESSION['uid']])[0];
	error_log(var_export($resource, 1));

	$content['user'] = $resource;
	$content['data']['configured']['name'] = $resource['app_username'] ?? NULL;
	$content['data']['configured']['email'] = $resource['app_email'] ?? NULL;
	$content['data']['alignment']['discord']['name'] = $resource['discord_username'] ?? NULL;
	$content['data']['alignment']['discord']['email'] = $resource['discord_email'] ?? NULL;

	$resource = $proc->execSQL('SELECT s.userid, s.ip_address, i.rawjson ip_detail, s.user_agent, s.expires_in, s.created_at, s.updated_at FROM app_authn_session s LEFT JOIN ipinfo_history i ON s.ip_address = i.ip WHERE s.userid = ? ORDER BY s.created_at DESC LIMIT 30;', [$_SESSION['uid']]);
	$content['data']['session']['history'] = $resource ?? [];

	http_response_code(204);
	if (explode(';', $_SERVER['HTTP_ACCEPT'])[0]=='application/json') {
		header('Content-Type: application/json');
		http_response_code(200);
		echo json_encode($content);
	}
	exit;
} elseif ($_SERVER['REQUEST_METHOD']=='POST') {
	$resource = json_decode(file_get_contents('php://input'), TRUE);
	error_log(var_export($resource, 1));
	if (strlen(trim($resource['name']))==0 || strlen(trim($resource['email']))==0) {
		header('Content-Type: application/json');
		http_response_code(400);
		echo json_encode(['error'=>http_response_code(), 'message'=>'Missing name or email or both.']);
		exit();
	}
	$proc->execSQL('BEGIN;');
	error_log(var_export($proc->execSQL('UPDATE vw_app_user_contact SET app_username = ?, app_email = ? WHERE app_userid = ?;', [
		$resource['name'],
		$resource['email'],
		$_SESSION['uid'],
	]),1));
	error_log(var_export($proc->execSQL('UPDATE app_user SET role = role | 3 WHERE id = ?;', [
		$_SESSION['uid'],
	]),1));
	$proc->execSQL('COMMIT;');
	http_response_code(204);
	exit;
} elseif ($_SERVER['REQUEST_METHOD']=='DELETE') {
	$proc->execSQL('BEGIN;');
	$proc->execSQL('DELETE FROM app_user WHERE id = ?;', [
		$_SESSION['uid'],
	]);
	$_SESSION = [];
	$proc->execSQL('COMMIT;');
	http_response_code(204);
	exit;
}
header('Content-Type: application/json');
echo json_encode([]);
http_response_code(405);
