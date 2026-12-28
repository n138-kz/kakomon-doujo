<?php namespace n138;
ini_set('display_errors', 1);
ini_set('error_log', 'php://stderr');
ini_set('log_errors', 1);
session_name('sessid');
session_start();

require_once('/app/define.php');
use \n138\local;
$proc = new local();
$config = $proc->config();

$publish_config = [];
$publish_config['internal'] = [];
$publish_config['internal']['public-key-cryptography'] = [];
$publish_config['internal']['public-key-cryptography']['publish-key'] = $config['internal']['public-key-cryptography']['publish-key'];
$publish_config['external']['discord'] = [];
$publish_config['external']['discord']['bot'] = [];
$publish_config['external']['discord']['bot']['client_id'] = $config['external']['discord']['bot']['client_id'];
$publish_config['external']['discord']['bot']['console-uri'] = $config['external']['discord']['bot']['console-uri'];

header('Content-Type: application/json');
echo json_encode($publish_config);
