<?php namespace n138;
ini_set('display_errors', 1);
ini_set('error_log', 'php://stderr');
ini_set('log_errors', 1);
session_name('sessid');
session_start();

require_once('/app/define.php');

use \n138\resource_1;
$proc = new resource_1();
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
];
$content['data']['configured']['name'] = 'テストユーザ';
$content['data']['configured']['email'] = 'test1@example.org';
$content['data']['alignment']['configured']['name'] = 'テストDiscordユーザ';
$content['data']['alignment']['configured']['email'] = 'test1-discord@example.org';

header('Content-Type: application/json');
echo json_encode($content);
exit;
