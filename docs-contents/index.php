<?php namespace n138;
ini_set('display_errors', 0);
ini_set('error_log', 'php://stderr');
ini_set('log_errors', 1);
session_name('sessid');
session_start();

require_once('/app/define.php');
use \n138\local;
$proc = new local();
if ($proc->clientIsInternal($proc->clientinf_get()['REMOTE_ADDR'])) {
	if(false) {
	} elseif(isset($_REQUEST['q']) && $_REQUEST['q']=='phpinfo'){
		phpinfo();
		exit();
	} elseif(isset($_REQUEST['q']) && $_REQUEST['q']=='ini_get_all'){
		header('Content-Type: application/json');
		echo json_encode(ini_get_all()).PHP_EOL;
		exit();
	} elseif(isset($_REQUEST['q']) && $_REQUEST['q']=='_server'){
		header('Content-Type: application/json');
		echo json_encode($_SERVER).PHP_EOL;
		exit();
	}
}
$htmlentity_params = [
	'meta' => [
		'refresh' => [
			'time_remain' => 0,
			'redirect_to' => './auth/',
		],
	],
];
if ($proc->clientIsInternal($proc->clientinf_get()['REMOTE_ADDR'])) {
	$htmlentity_params['meta']['refresh']['time_remain'] = 3;
}
if (!isset($_SERVER['HTTP_X_FORWARDED_FOR'])) {
	$htmlentity_params['meta']['refresh']['redirect_to'] = 'https://appwww1.n138.jp/'.$htmlentity_params['meta']['refresh']['redirect_to'];
}

echo '<!DOCTYPE html><html lang="ja"><head>';
echo "<meta http-equiv=\"refresh\" content=\"{$htmlentity_params['meta']['refresh']['time_remain']};{$htmlentity_params['meta']['refresh']['redirect_to']}\">";
echo '<style>p{font-size: xx-large;}</style>';
echo '<script>';
echo 'window.addEventListener(`DOMContentLoaded`, ()=>{';
echo 'const t=(Date.now()/10**3)+(1*document.querySelector(`meta[http-equiv="refresh"]`).content.split(`;`)[0]);';
echo 'const d1=document.createElement(\'p\');';
echo 'const d2=document.createElement(\'a\');';
echo 'const m=document.querySelector(`meta[http-equiv="refresh"]`).content.split(`;`);';
echo 'd2.href=m[1];';
echo 'd2.textContent=`Redirecting in ${m[0]}s`;';
echo 'd1.appendChild(d2);document.body.appendChild(d1);';
echo 'const s=setInterval(()=>{';
echo 'const r=Math.ceil(t-(Date.now()/10**3));';
echo 'd2.textContent = `Redirecting in ${r}s`;';
echo 'if(r<=0) {';
echo 'clearInterval(s);';
echo 'location.replace(m[1]);';
echo '}';
echo '}, 500);';
echo '});';
echo '</script>';
echo '</head><body>';
if ($proc->clientIsInternal($proc->clientinf_get()['REMOTE_ADDR'])) {
	foreach(['phpinfo', 'ini_get_all', '_server'] as $v) {
		echo '<a href="'.$_SERVER['REQUEST_SCHEME'].'://'.$_SERVER['HTTP_HOST'].explode('?', $_SERVER['REQUEST_URI'])[0].'?q='.$v.'">'.$_SERVER['REQUEST_SCHEME'].'://'.$_SERVER['HTTP_HOST'].explode('?', $_SERVER['REQUEST_URI'])[0].'?q='.$v.'</a><br>';
	}
}
echo '</body></html>';
