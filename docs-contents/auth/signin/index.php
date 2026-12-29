<?php namespace n138;
ini_set('display_errors', 1);
ini_set('error_log', 'php://stderr');
ini_set('log_errors', 1);
session_name('sessid');
session_start();

require_once('/app/define.php');
use function imagecreatefromstring;
use function imagepalettetotruecolor;
use function imagealphablending;
use function imagesavealpha;
use function imagewebp;
use function imagedestroy;
use function ob_start;
use function ob_get_clean;

class auth extends local {
	const FILE_CONFIG = '/app'.'/config.json';
	public $config = [];
	private $conn_database = null;
	public function __construct () {
		local::init();
	}
	private function binaryToString ($str) {
		$binaryStr = base64_decode($str);
		if ($binaryStr === false || empty($binaryStr)) {
			return '';
		}

		$binaryArray = str_split($binaryStr, 8);
		$hexString = '';

		foreach ($binaryArray as $bin) {
			if (strlen($bin) < 8) continue;
			$hexString .= str_pad(base_convert($bin, 2, 16), 2, '0', STR_PAD_LEFT);
		}
		return pack('H*', $hexString);
	}
	public function main () {
		$proc_local = new local();
		$config = $proc_local->config();
		$this->conn_database = $conn_database = $proc_local->connectDB($config['internal']['database']);
		$proc_exapi = new exapi($config, $conn_database);
		$ipinfo_inquiry = $proc_exapi->ipinfo_inquiry(parent::clientinf_get()['REMOTE_ADDR']);

		if (!isset($_SERVER['REQUEST_METHOD']) || ( $_SERVER['REQUEST_METHOD'] != 'GET' && $_SERVER['REQUEST_METHOD'] != 'POST' )){
			http_response_code(405);
			header('Content-Type: application/json');
			echo json_encode([
				'status'=>405,
				'error'=>[
					'title'=>'Method NOT Allowed',
					'message'=>'Only GET or POST methods are allowed.',
				],
			]);
			exit;
		}

		try {
			if (!$this->conn_database->inTransaction()) { $this->conn_database->beginTransaction(); }
			if ($this->conn_database->inTransaction()) {
				$sql = "DELETE FROM app_user WHERE created_at < CURRENT_TIMESTAMP - INTERVAL '1 hours' AND role = 0 RETURNING *;";
				$stm = $this->conn_database->prepare($sql);
				$res = $stm->execute();
				$this->conn_database->commit();
				$res = $stm->fetchAll(\PDO::FETCH_ASSOC);
			}

			$client = self::clientinf_get();
			$s3Client = $proc_local->s3_connect('connect');
			$s3Bucket = 'app-user';
			$mimeType = 'application/json';
			foreach ($res as $v1) {
				$v1['issued_at'] = date('c');
				$v1['rawdata'] = json_decode($v1['rawjson']);
				ksort($v1);
				$s3Key = 'revoke.app-user.'.$v1['id'].'.'.hash("md5", $v1['id']).'.json';
				$s3Result = $s3Client->putObject([
					'Bucket' => $s3Bucket,
					'Key'    => $s3Key,
					'Body'   => json_encode($v1, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),
					'ContentType' => $mimeType,
				]);
				error_log(__FILE__.'#'.__LINE__.PHP_EOL.str_replace($config['internal']['s3-object-storage']['endpoint'], "{$client['REQUEST_SCHEME']}://{$client['HTTP_HOST']}/@lib/object/?q=", $s3Result->get('ObjectURL')));
			}
		} catch (\PDOException $e) {
			if ($this->conn_database->inTransaction()) { $this->conn_database->rollback(); }
			error_log('Error has occured on '.$e->getFile().'#'.$e->getLine().': '.$e->getMessage());
			error_log('[Stack trace]'.PHP_EOL.$e->getTraceAsString());
		}

		if (false) {
		} elseif (isset($_REQUEST['logout'])) {
			$client = self::clientinf_get();
			error_log(__FILE__.'#'.__LINE__.PHP_EOL.var_export($_SESSION, 1));
			error_log(__FILE__.'#'.__LINE__.PHP_EOL.var_export($_REQUEST, 1));
			if (!isset($_SESSION['sid'])) {
				// error_log(__FILE__.'#'.__LINE__.PHP_EOL.json_encode($curl_res, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
				error_log(__FILE__.'#'.__LINE__.': Already logouted.');
				if ($_REQUEST['logout']=='true') {
					die(json_encode([
						'status'=>http_response_code(),
						'message'=>'Logout.',
					]));
				}
				http_response_code(204);
				return;
			}
			try {
				if (!$this->conn_database->inTransaction()) { $this->conn_database->beginTransaction(); }
				$sql = 'UPDATE app_authn_session SET expires_in = -1 WHERE session_id = ?';
				if ($this->conn_database->inTransaction()) {
					$stm = $this->conn_database->prepare($sql);
					$res = $stm->execute([$_SESSION['sid']]);
				}
				if ($this->conn_database->inTransaction()) { $this->conn_database->commit(); }
			} catch (\PDOException $e) {
				if ($this->conn_database->inTransaction()) { $this->conn_database->rollback(); }
				error_log('Error has occured on '.$e->getFile().'#'.$e->getLine().': '.$e->getMessage());
				error_log('[Stack trace]'.PHP_EOL.$e->getTraceAsString());
			}

			$_SESSION=[];

			if ($_REQUEST['logout']=='true') {
				die(json_encode([
					'status'=>http_response_code(),
					'message'=>'Logout.',
				]));
			}
			http_response_code(204);
			return;
		} elseif (isset($_REQUEST['credential']) && isset($_REQUEST['iss']) && $_REQUEST['iss']=='https://discord.com') {
			$discord_user = [];
			$discord_push_item = [];
			$client = self::clientinf_get();

			$api_result = [];

			try {
				/* * OAuth --> authn * */
				$url = 'https://discord.com/api/v10/oauth2/token';
				$data = [
					'client_id'=>$config['external']['discord']['bot']['client_id'],
					'grant_type'=>'authorization_code',
					'code'=>self::binaryToString($_REQUEST['credential']),
					'redirect_uri'=>$client['REQUEST_SCHEME'].'://'.$client['HTTP_HOST'].'/'.basename(dirname(__DIR__)).'/',
				];
				$data['client_secret'] = $config['external']['discord']['bot']['client_secret'];
				$options = [ 'content-type: application/x-www-form-urlencoded' ];
				$curl_req = curl_init();
				curl_setopt($curl_req, CURLOPT_URL, $url);
				curl_setopt($curl_req, CURLOPT_POST, TRUE);
				curl_setopt($curl_req, CURLOPT_POSTFIELDS, http_build_query($data));
				curl_setopt($curl_req, CURLOPT_HTTPHEADER, $options);
				curl_setopt($curl_req, CURLOPT_RETURNTRANSFER, TRUE);
				curl_setopt($curl_req, CURLOPT_FOLLOWLOCATION, TRUE);
				$curl_res=curl_exec($curl_req);
				$curl_res=json_decode($curl_res, TRUE);
				$curl_resinfo = curl_getinfo($curl_req);
				$curl_req=null;
				if ($curl_resinfo['http_code']!==200) {
					error_log(__FILE__.'#'.__LINE__.PHP_EOL.json_encode(['response_body'=>$curl_res, 'response_info'=>$curl_resinfo], JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
				}
				if (isset($curl_res['id_token'])) { $curl_res['id_token'] = null; }
				if (isset($curl_res['error']) || isset($curl_res['error_description'])) {
					throw new \Exception(trim("{$curl_res['error']}: {$curl_res['error_description']}"));
				}
				$curl_res['issued_at'] = time();
				$curl_res['expires_in'] = $curl_res['expires_in'] ?? 0;
				$curl_res['expires_at'] = $curl_res['issued_at'] + $curl_res['expires_in'];

				$curl_res['token_type'] = $curl_res['token_type'] ?? null;
				$curl_res['access_token'] = $curl_res['access_token'] ?? null;
				$credential = "{$curl_res['token_type']} {$curl_res['access_token']}";
				$api_result[$url][] = $curl_res;

				/* * OAuth --> authz * */
				$url = 'https://discord.com/api/v10/users/@me';
				$options = [ "Authorization: {$credential}" ];
				$curl_req = curl_init();
				curl_setopt($curl_req, CURLOPT_URL, $url);
				curl_setopt($curl_req, CURLOPT_HTTPHEADER, $options);
				curl_setopt($curl_req, CURLOPT_RETURNTRANSFER, TRUE);
				curl_setopt($curl_req, CURLOPT_FOLLOWLOCATION, TRUE);
				$curl_res=curl_exec($curl_req);
				$curl_res=json_decode($curl_res, TRUE);
				$curl_resinfo = curl_getinfo($curl_req);
				$curl_req=null;
				if ($curl_resinfo['http_code']!==200) {
					error_log(__FILE__.'#'.__LINE__.PHP_EOL.json_encode(['response_body'=>$curl_res, 'response_info'=>$curl_resinfo], JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
				}
				error_log(__FILE__.'#'.__LINE__.PHP_EOL.json_encode([
					'id'          => $curl_res['id'],
					'email'       => $curl_res['email'],
					'username'    => $curl_res['username'],
					'global_name' => $curl_res['global_name'],
					'avatar'      => $curl_res['avatar'],
					'locale'      => $curl_res['locale'],
					'verified'    => $curl_res['verified'],
					'mfa_enabled' => $curl_res['mfa_enabled'],
				], JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
				if (isset($curl_res['error']) || isset($curl_res['error_description'])) {
					throw new \Exception(trim("{$curl_res['error']}: {$curl_res['error_description']}"));
				}

				$discord_isStatus = [
					'verified'=>$curl_res['verified'] ?? false,
					'mfa_enabled'=>$curl_res['mfa_enabled'] ?? false,
				];
				if (isset($curl_res['id']) && $discord_isStatus['verified'] && $discord_isStatus['mfa_enabled']) {
					$discord_user = $curl_res;
				} else {
					throw new \Exception('[AUTHORIZATION REJECT] The security of your account could not be verified. Please try again after completing Discord email address verification and setting up two-factor authentication (2FA).');
				}
				$curl_res['avatar_url'] = "https://cdn.discordapp.com/avatars/{$discord_user['id']}/{$discord_user['avatar']}.png";
				ksort($curl_res);
				$api_result[$url][] = $curl_res;

				/* * OAuth --> authz * */
				if (str_contains($api_result['https://discord.com/api/v10/oauth2/token'][0]['scope'], 'guilds')) {
					$url = 'https://discord.com/api/v10/users/@me/guilds';
					$options = [ "Authorization: {$credential}" ];
					$curl_req = curl_init();
					curl_setopt($curl_req, CURLOPT_URL, $url);
					curl_setopt($curl_req, CURLOPT_HTTPHEADER, $options);
					curl_setopt($curl_req, CURLOPT_RETURNTRANSFER, TRUE);
					curl_setopt($curl_req, CURLOPT_FOLLOWLOCATION, TRUE);
					$curl_res=curl_exec($curl_req);
					$curl_res=json_decode($curl_res, TRUE);
					$curl_resinfo = curl_getinfo($curl_req);
					$curl_req=null;
					if ($curl_resinfo['http_code']!==200) {
						error_log(__FILE__.'#'.__LINE__.PHP_EOL.json_encode(['response_body'=>$curl_res, 'response_info'=>$curl_resinfo], JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
					}
					if (isset($curl_res['error']) || isset($curl_res['error_description'])) {
						throw new \Exception(trim("{$curl_res['error']}: {$curl_res['error_description']}"));
					}
					foreach ($curl_res as $curl_res_k => $curl_res_v) {
						if (is_null($curl_res_v['icon'])) {
							$curl_res[$curl_res_k]['icon_url'] = null;
							continue;
						}
						$ext = str_starts_with($curl_res_v['icon'], 'a_') ? 'gif' : 'png';
						$curl_res[$curl_res_k]['icon_url'] = "https://cdn.discordapp.com/icons/{$curl_res_v['id']}/{$curl_res_v['icon']}.{$ext}";
					}
					foreach ($curl_res as $curl_res_k => $curl_res_v) {
						if (is_null($curl_res_v['banner'])) {
							$curl_res[$curl_res_k]['banner_url'] = null;
							continue;
						}
						$ext = str_starts_with($curl_res_v['banner'], 'a_') ? 'gif' : 'png';
						$curl_res[$curl_res_k]['banner_url'] = "https://cdn.discordapp.com/banners/{$curl_res_v['id']}/{$curl_res_v['banner']}.{$ext}";
					}
					foreach ($curl_res as $curl_res_k => $curl_res_v) {
						ksort($curl_res[$curl_res_k]);
					}
					$api_result[$url][] = $curl_res;
				}

				/* * OAuth --> authz * */
				if (str_contains($api_result['https://discord.com/api/v10/oauth2/token'][0]['scope'], 'connections')) {
					$url = 'https://discord.com/api/v10/users/@me/connections';
					$options = [ "Authorization: {$credential}" ];
					$curl_req = curl_init();
					curl_setopt($curl_req, CURLOPT_URL, $url);
					curl_setopt($curl_req, CURLOPT_HTTPHEADER, $options);
					curl_setopt($curl_req, CURLOPT_RETURNTRANSFER, TRUE);
					curl_setopt($curl_req, CURLOPT_FOLLOWLOCATION, TRUE);
					$curl_res=curl_exec($curl_req);
					$curl_res=json_decode($curl_res, TRUE);
					$curl_resinfo = curl_getinfo($curl_req);
					$curl_req=null;
					if ($curl_resinfo['http_code']!==200) {
						error_log(__FILE__.'#'.__LINE__.PHP_EOL.json_encode(['response_body'=>$curl_res, 'response_info'=>$curl_resinfo], JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
					}
					if (isset($curl_res['error']) || isset($curl_res['error_description'])) {
						throw new \Exception(trim("{$curl_res['error']}: {$curl_res['error_description']}"));
					}
					$api_result[$url][] = $curl_res;
				}

				/* * OAuth --> authn * */
				$url = 'https://discord.com/api/v10/oauth2/token/revoke';
				$data = [
					'client_id' => $config['external']['discord']['bot']['client_id'],
					'client_secret' => $config['external']['discord']['bot']['client_secret'],
					'token' => explode(' ', $credential)[1],
					'token_type_hint' => 'access_token',
				];
				$options = [ 'content-type: application/x-www-form-urlencoded' ];
				$curl_req = curl_init();
				curl_setopt($curl_req, CURLOPT_URL, $url);
				curl_setopt($curl_req, CURLOPT_POST, TRUE);
				curl_setopt($curl_req, CURLOPT_POSTFIELDS, http_build_query($data));
				curl_setopt($curl_req, CURLOPT_HTTPHEADER, $options);
				curl_setopt($curl_req, CURLOPT_RETURNTRANSFER, TRUE);
				curl_setopt($curl_req, CURLOPT_FOLLOWLOCATION, TRUE);
				$curl_res=curl_exec($curl_req);
				$curl_res=json_decode($curl_res, TRUE);
				$curl_resinfo = curl_getinfo($curl_req);
				$curl_req=null;
				if ($curl_resinfo['http_code']!==200) {
					error_log(__FILE__.'#'.__LINE__.PHP_EOL.json_encode(['response_body'=>$curl_res, 'response_info'=>$curl_resinfo], JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
				}
				$api_result[$url][] = $curl_res;
			} catch (\Exception $e) {
				error_log('Error has occured on '.$e->getFile().'#'.$e->getLine().': '.$e->getMessage());
				error_log('[Stack trace]'.PHP_EOL.$e->getTraceAsString());
				http_response_code(401);
				echo json_encode([
					'status'=>401,
					'error'=>[
						'title'=>'Authentication Failure.',
						'message'=>$e->getMessage(),
					],
				]);
				exit;
			} finally {
				$tmpPath[] = 'text/plain;utf-8:'.tempnam(sys_get_temp_dir(), 'myapp.log_');
				if ($tmpPath[count($tmpPath)-1] === false) {
					throw new RuntimeException('一時ファイルの作成に失敗しました');
				}
				$bytes = file_put_contents(explode(':', $tmpPath[count($tmpPath)-1])[1], mb_convert_encoding(var_export($api_result, 1), 'UTF-8', 'auto'));
				if ($bytes === false) {
					unlink(explode(':', $tmpPath[count($tmpPath)-1])[1]);
					throw new RuntimeException('一時ファイルへの書き込みに失敗しました');
				}

				$tmpPath[] = 'application/json;utf-8:'.tempnam(sys_get_temp_dir(), 'myapp.log_');
				if ($tmpPath[count($tmpPath)-1] === false) {
					throw new RuntimeException('一時ファイルの作成に失敗しました');
				}
				$bytes = file_put_contents(explode(':', $tmpPath[count($tmpPath)-1])[1], mb_convert_encoding(json_encode($api_result, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES), 'UTF-8', 'auto'));
				if ($bytes === false) {
					unlink(explode(':', $tmpPath[count($tmpPath)-1])[1]);
					throw new RuntimeException('一時ファイルへの書き込みに失敗しました');
				}

				error_log(__FILE__.'#'.__LINE__.PHP_EOL.json_encode($tmpPath, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
			}
			try {
				$discord_push_item['embeds'] = [];
				$discord_push_item['embed'] = [];
				$discord_push_item['embed']['color'] = parent::color('get', false, 'success_green');
				$discord_push_item['embed']['timestamp'] = 'OAuth Test PASS: #'.($discord_user['id']??'unknown');
				$discord_push_item['embed']['title'] = 'OAuth Test PASS: #'.($discord_user['id']??'unknown');
				$discord_push_item['embed']['url'] = $_SERVER['HTTP_REFERER'] ?? "{$client['REQUEST_SCHEME']}://{$client['HTTP_HOST']}{$_SERVER['REQUEST_URI']}";
				$discord_push_item['embed']['timestamp'] = gmdate('Y-m-d\TH:i:s\Z');
				$discord_push_item['embed']['thumbnail'] = [];
				$discord_push_item['embed']['thumbnail']['url'] = 'https://cdn.discordapp.com/avatars/'.$discord_user['id'].'/'.$discord_user['avatar'].'.png';
				$discord_push_item['embed']['description'] = '';
				$discord_push_item['embed']['description'] .= 'Discord OAuth Test has Passed.'.PHP_EOL;
				$discord_push_item['embed']['description'] .= 'OAuth ISS(Issuer): '.$_REQUEST['iss'].PHP_EOL;
				$discord_push_item['embed']['description'] .= 'Discord UID: '.$discord_user['id'].PHP_EOL;
				$discord_push_item['embed']['description'] .= 'Discord Username: '.($discord_user['username']??'').PHP_EOL;
				$discord_push_item['embed']['description'] .= 'Discord Global Name: '.($discord_user['global_name']??'').PHP_EOL;
				$discord_push_item['embed']['description'] .= 'Discord User Locale: '.($discord_user['locale']??'').PHP_EOL;
				array_push($discord_push_item['embeds'], $discord_push_item['embed']);
				unset($discord_push_item['embed']);

				$curl_res = [];
				{
					$curl_opt = [ 'Content-Type: application/json', 'Content-Length: '.strlen(json_encode($discord_push_item)), ];
					$curl_req = curl_init();
					curl_setopt($curl_req, CURLOPT_POST, TRUE);
					curl_setopt($curl_req, CURLOPT_POSTFIELDS, json_encode($discord_push_item));
					curl_setopt($curl_req, CURLOPT_HTTPHEADER, $curl_opt);
					curl_setopt($curl_req, CURLOPT_RETURNTRANSFER, TRUE);
					curl_setopt($curl_req, CURLOPT_FOLLOWLOCATION, TRUE);
					foreach ($config['external']['discord']['trap'] as $k => $v) {
						curl_setopt($curl_req, CURLOPT_URL, explode('?', $v)[0].'?wait=true');
						$c = curl_exec($curl_req);
						$curl_res[] = [
							'POST' => [
								'url' => curl_getinfo($curl_req)['url'],
								'response' => [
									json_decode($c, TRUE),
								],
							],
							'PATCH' => [
								'url' => explode('?', curl_getinfo($curl_req)['url'])[0].'/messages/'.json_decode($c, TRUE)['id'],
								'response' => [],
							],
						];
					}

					curl_setopt($curl_req, CURLOPT_CUSTOMREQUEST, 'PATCH');
					foreach ($curl_res as $k => $v) {
						curl_setopt($curl_req, CURLOPT_URL, $v['PATCH']['url']);
						$c = curl_exec($curl_req);
						$curl_res[$k]['PATCH']['response'][] = json_decode($c, TRUE);
					}
					unset($curl_req);
				}
			} catch (\Exception $e) {
				error_log('Error has occured on '.$e->getFile().'#'.$e->getLine().': '.$e->getMessage());
				error_log('[Stack trace]'.PHP_EOL.$e->getTraceAsString());
			}
			try {
				$session_user = [];
				if (!$this->conn_database->inTransaction()) {
					$this->conn_database->beginTransaction();
					for ($i=0;$i<2;$i++) {
						$sql = "SELECT id, rawjson FROM vw_app_user_connections_discord WHERE rawjson->>'id' = ?";
						$stm = $this->conn_database->prepare($sql);
						$res = $stm->execute([$discord_user['id']]);
						if ($stm->rowCount()>0) {
							$res = $stm->fetch(\PDO::FETCH_ASSOC);
							$res['id'] = $res['id'] ?? '_';
							$res['rawjson'] = json_decode($res['rawjson'], true) ?? [];
							$session_user = $res;

							$sql = 'UPDATE app_user SET rawjson=? WHERE id=?';
							$stm = $this->conn_database->prepare($sql);
							$res = $stm->execute([
								json_encode($discord_user),
								$res['id'],
							]);
						} else {
							$sql = "INSERT INTO app_user (role) VALUES (0) RETURNING id;";
							$stm = $this->conn_database->prepare($sql);
							$res = $stm->execute();
							$res = $stm->fetch(\PDO::FETCH_ASSOC);
							$newuser_id = $res['id'];
							if (is_null($newuser_id)) {
								if ($this->conn_database->inTransaction()) { $this->conn_database->rollback(); }
								throw new \Exception('Unable get id');
							}

							$sql = 'INSERT INTO app_user_connections_discord (id, rawjson) VALUES (?, ?)';
							$stm = $this->conn_database->prepare($sql);
							$res = $stm->execute([
								$newuser_id,
								json_encode($discord_user),
							]);
						}
					}

					if (!(isset($session_user) && isset($session_user['id']))) {
						if ($this->conn_database->inTransaction()) { $this->conn_database->rollback(); }
						throw new \Exception('Unable get id');
					}

					{
						$url = 'https://discord.com/api/v10/users/@me/guilds';

						$sql = "DELETE FROM app_user_connections_discord_guilds WHERE id = ?;";
						$stm = $this->conn_database->prepare($sql);
						$res = $stm->execute([
							$session_user['id'],
						]);

						$sql = "INSERT INTO app_user_connections_discord_guilds (id, rawjson, discord_uid) VALUES (?, ?, ?);";
						$stm = $this->conn_database->prepare($sql);

						foreach ($api_result[$url][count($api_result[$url])-1] as $api_result_k => $api_result_v) {
							$res = $stm->execute([
								$session_user['id'],
								json_encode($api_result_v, JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_IGNORE),
								(int)$discord_user['id'],
							]);
						}
					}

					{
						$url = 'https://discord.com/api/v10/users/@me/connections';

						$sql = "DELETE FROM app_user_connections_discord_connections WHERE id = ?;";
						$stm = $this->conn_database->prepare($sql);
						$res = $stm->execute([
							$session_user['id'],
						]);

						$sql = "INSERT INTO app_user_connections_discord_connections (id, rawjson, discord_uid) VALUES (?, ?, ?);";
						$stm = $this->conn_database->prepare($sql);

						foreach ($api_result[$url][count($api_result[$url])-1] as $api_result_k => $api_result_v) {
							$res = $stm->execute([
								$session_user['id'],
								json_encode($api_result_v, JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_IGNORE),
								(int)$discord_user['id'],
							]);
						}
					}

					if ($this->conn_database->inTransaction()) { $this->conn_database->commit(); }
				}

				if (!$this->conn_database->inTransaction()) { $this->conn_database->beginTransaction(); }
				$sql = 'INSERT INTO app_authn_session (userid, ip_address, user_agent, expires_in, payload) VALUES (?,?,?,?,?)';
				$stm = $this->conn_database->prepare($sql);
				$res = $stm->execute([
					$session_user['id'],
					parent::clientinf_get()['REMOTE_ADDR'],
					$_SERVER['HTTP_USER_AGENT'],
					3600,
					json_encode([
						'_SERVER' => $_SERVER,
						'_SESSION' => $_SESSION,
						'_POST' => $_POST,
						'_GET' => $_GET,
						'client' => parent::clientinf_get(),
						'public-key-cryptography' => $config['internal']['public-key-cryptography']['publish-key'],
					], JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR),
				]);

				$sql = 'SELECT userid uid, session_id sid, expires_in, created_at, updated_at, FLOOR(EXTRACT(EPOCH FROM (updated_at + make_interval(secs => expires_in))))::BIGINT expires_at FROM app_authn_session WHERE userid = ? AND user_agent = ? AND ip_address = ? ORDER BY updated_at DESC LIMIT 1;';
				$stm = $this->conn_database->prepare($sql);
				$res = $stm->execute([
					$session_user['id'],
					$_SERVER['HTTP_USER_AGENT'],
					parent::clientinf_get()['REMOTE_ADDR'],
				]);
				if ($stm->rowCount()>0) {
					$res = $stm->fetch(\PDO::FETCH_ASSOC);

					session_regenerate_id(true);
					$_SESSION['uid'] = $res['uid'];
					$_SESSION['sid'] = $res['sid'];
					$_SESSION['expires_at'] = $res['expires_at'];
					error_log(__FILE__.'#'.__LINE__.PHP_EOL.json_encode($_SESSION, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_INVALID_UTF8_SUBSTITUTE));

					$sql = "UPDATE app_authn_session SET payload = jsonb_set(payload, '{_SESSION}', ?::jsonb, true) WHERE session_id = ?";
					$stm = $this->conn_database->prepare($sql);
					$stm->execute([
						json_encode($_SESSION),
						$_SESSION['sid'],
					]);
					if ($this->conn_database->inTransaction()) { $this->conn_database->commit(); }
				} else {
					if ($this->conn_database->inTransaction()) { $this->conn_database->rollback(); }
				}
			} catch (\PDOException $e) {
				if ($this->conn_database->inTransaction()) { $this->conn_database->rollback(); }
				error_log('Error has occured on '.$e->getFile().'#'.$e->getLine().': '.$e->getMessage());
				error_log('[Stack trace]'.PHP_EOL.$e->getTraceAsString());

				http_response_code(500);
				echo json_encode([
					'status' => http_response_code(),
					'message' => 'Error has occured.',
				], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
				exit;
			} catch (\Throwable $e) {
				error_log('Error has occured on '.$e->getFile().'#'.$e->getLine().': '.$e->getMessage());
				error_log('[Stack trace]'.PHP_EOL.$e->getTraceAsString());

				http_response_code(500);
				echo json_encode([
					'status' => http_response_code(),
					'message' => 'Error has occured.',
				], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
				exit;
			}

			$discord_push_item['embeds'][0]['description'] .= "Internal userid: `{$_SESSION['uid']}`".PHP_EOL;
			$discord_push_item['embeds'][0]['description'] .= "Internal sessionid: `{$_SESSION['sid']}`".PHP_EOL;
			if (isset($ipinfo_inquiry['bogon'])&&$ipinfo_inquiry['bogon']) {
				$discord_push_item['embeds'][0]['description'] .= "Client IPaddress: `{$client['REMOTE_ADDR']}` (bogon)".PHP_EOL;
			} else {
				$discord_push_item['embeds'][0]['description'] .= "Client IPaddress: `{$client['REMOTE_ADDR']}`".PHP_EOL;
				$ipinfo_inquiry['continent'] = $ipinfo_inquiry['continent'] ?? '';
				$ipinfo_inquiry['country'] = $ipinfo_inquiry['country'] ?? '';
				$ipinfo_inquiry['asn'] = $ipinfo_inquiry['asn'] ?? '';
				$ipinfo_inquiry['as_name'] = $ipinfo_inquiry['as_name'] ?? '';
				$ipinfo_inquiry['as_domain'] = $ipinfo_inquiry['as_domain'] ?? '';
				$discord_push_item['embeds'][0]['description'] .= "Client Country: {$ipinfo_inquiry['continent']}/{$ipinfo_inquiry['country']}".PHP_EOL;
				$discord_push_item['embeds'][0]['description'] .= "Client AS: [{$ipinfo_inquiry['asn']}/{$ipinfo_inquiry['as_name']} ({$ipinfo_inquiry['as_domain']})](https://ipinfo.io/{$client['REMOTE_ADDR']})".PHP_EOL;
			}
			error_log(__FILE__.'#'.__LINE__.PHP_EOL.json_encode($ipinfo_inquiry, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE));
			{
				$curl_opt = [ 'Content-Type: application/json', 'Content-Length: '.strlen(json_encode($discord_push_item)), ];
				$curl_req = curl_init();
				curl_setopt($curl_req, CURLOPT_CUSTOMREQUEST, 'PATCH');
				curl_setopt($curl_req, CURLOPT_POSTFIELDS, json_encode($discord_push_item));
				curl_setopt($curl_req, CURLOPT_HTTPHEADER, $curl_opt);
				curl_setopt($curl_req, CURLOPT_RETURNTRANSFER, TRUE);
				curl_setopt($curl_req, CURLOPT_FOLLOWLOCATION, TRUE);
				foreach ($curl_res as $k => $v) {
					curl_setopt($curl_req, CURLOPT_URL, $v['PATCH']['url']);
					$c = curl_exec($curl_req);
					$curl_res[$k]['PATCH']['response'][] = json_decode($c, TRUE);
				}
				unset($curl_req);
			}
			{
				$postFields = [];
				foreach ($tmpPath as $tmpPath_k => $tmpPath_v) {
					$fileExten = '.dat';
					if (false) {
					} elseif (explode(';', explode(':', $tmpPath_v)[0])[0]=='text/plain') {
						$fileExten = '.txt';
					} elseif (explode(';', explode(':', $tmpPath_v)[0])[0]=='application/json') {
						$fileExten = '.json';
					}

					$postFields['files['.$tmpPath_k.']'] = new \CURLFile(explode(':', $tmpPath_v)[1], explode(':', $tmpPath_v)[0], basename(explode(':', $tmpPath_v)[1]).$fileExten);
				}
				$curl_req = curl_init();
				curl_setopt($curl_req, CURLOPT_CUSTOMREQUEST, 'PATCH');
				curl_setopt($curl_req, CURLOPT_POSTFIELDS, $postFields);
				curl_setopt($curl_req, CURLOPT_RETURNTRANSFER, TRUE);
				curl_setopt($curl_req, CURLOPT_FOLLOWLOCATION, TRUE);
				foreach ($curl_res as $k => $v) {
					curl_setopt($curl_req, CURLOPT_URL, $v['PATCH']['url']);
					$c = curl_exec($curl_req);
					$curl_res[$k]['PATCH']['response'][] = json_decode($c, TRUE);
				}
			}

			try {
				$s3Client = $proc_local->s3_connect('connect');
				$s3Bucket = 'app-user';
				foreach ($tmpPath as $tmpPath_k => $tmpPath_v) {
					$sourcePath = explode(':', $tmpPath_v)[1];
					$s3Key = basename(explode(':', $tmpPath_v)[1]);
					$mimeType = explode(':', $tmpPath_v)[0];
					if (!$s3Client->doesBucketExistV2($s3Bucket)) {
						$s3Client->createBucket(['Bucket' => $s3Bucket]);
						$s3Client->putBucketVersioning([
							'Bucket'     => $s3Bucket,
							'VersioningConfiguration' => [
								'Status' => 'Enabled',
							],
						]);
						$policy = json_encode([
							'Version' => '2012-10-17',
							'Statement' => [
								[
									'Effect'    => 'Allow',
									'Principal' => ['AWS' => ['*']],
									'Action'    => ['s3:GetObject'],
									'Resource'  => ["arn:aws:s3:::{$s3Bucket}/*"],
								],
							],
						], JSON_UNESCAPED_SLASHES);
						$s3Client->putBucketPolicy([
							'Bucket' => $s3Bucket,
							'Policy' => $policy,
						]);
					}
					$s3result = $s3Client->putObject([
						'Bucket'      => $s3Bucket,
						'Key'         => $s3Key,
						'SourceFile'  => $sourcePath,
						'ContentType' => $mimeType,
					]);
					error_log('Upload Completed. URL: ' . $s3result->get('ObjectURL'));
				}
			} catch (\Aws\Exception\AwsException $e) {
				error_log('Error has occured on '.$e->getFile().'#'.$e->getLine().': '.$e->getMessage());
				error_log('[Stack trace]'.PHP_EOL.$e->getTraceAsString());
				error_log('S3 Error has occured: '.$e->getAwsErrorMessage());
			} catch (\Throwable $e) {
				error_log('Error has occured on '.$e->getFile().'#'.$e->getLine().': '.$e->getMessage());
				error_log('[Stack trace]'.PHP_EOL.$e->getTraceAsString());
			}

			try {
				$s3Client = $proc_local->s3_connect('connect');
				$sourcePath = 'https://cdn.discordapp.com/avatars/'.$discord_user['id'].'/'.$discord_user['avatar'].'.png';

				$imageBinary = @file_get_contents($sourcePath);
				if ($imageBinary === false) {
					throw new \RuntimeException("Unable to fetch image: " . $sourcePath);
				}

				$s3Bucket = 'app-user';
				$s3Key = 'discord.usericon.' . $discord_user['id'];
				$mimeType = 'image/png';
				if (!$s3Client->doesBucketExistV2($s3Bucket)) {
					$s3Client->createBucket(['Bucket' => $s3Bucket]);
					$s3Client->putBucketVersioning([
						'Bucket'     => $s3Bucket,
						'VersioningConfiguration' => [
							'Status' => 'Enabled',
						],
					]);
					$policy = json_encode([
						'Version' => '2012-10-17',
						'Statement' => [
							[
								'Effect'    => 'Allow',
								'Principal' => ['AWS' => ['*']],
								'Action'    => ['s3:GetObject'],
								'Resource'  => ["arn:aws:s3:::{$s3Bucket}/*"],
							],
						],
					], JSON_UNESCAPED_SLASHES);
					$s3Client->putBucketPolicy([
						'Bucket' => $s3Bucket,
						'Policy' => $policy,
					]);
				}
				$s3result = $s3Client->putObject([
					'Bucket'      => $s3Bucket,
					'Key'         => $s3Key,
					'Body'        => $imageBinary,
					'ContentType' => $mimeType,
				]);

				{
					$image = imagecreatefromstring($imageBinary);
					if ($image === false) {
						throw new \RuntimeException("Unable to create image from binary string.");
					}
					imagepalettetotruecolor($image);
					imagealphablending($image, true);
					imagesavealpha($image, true);
					ob_start();
					imagewebp($image, null, 80);
					$webpBinary = ob_get_clean();

					$mimeType = 'image/webp';
					$s3result = $s3Client->putObject([
						'Bucket'      => $s3Bucket,
						'Key'         => $s3Key,
						'Body'        => $webpBinary,
						'ContentType' => $mimeType,
					]);
				}

				error_log('Upload Completed. URL: ' . $s3result->get('ObjectURL'));
				try {
					if (!$this->conn_database->inTransaction()) { $this->conn_database->beginTransaction(); }
					$sql = 'SELECT key FROM app_s3storage_key WHERE key = ?';
					$stm = $this->conn_database->prepare($sql);
					$res = $stm->execute([$s3Key]);
					error_log(__FILE__.'#'.__LINE__.PHP_EOL.json_encode([
						$sql, $s3Key,
					], JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
					if ($stm->rowCount()==0) {
						$sql = 'INSERT INTO app_s3storage_key (bucket, key, objecturl, proxiedobjecturl, etag, mimetype) VALUES (?,?,?,?,?,?)';
						$stm = $this->conn_database->prepare($sql);
						$res = $stm->execute([
							$s3Bucket,
							$s3Key,
							$s3result->get('ObjectURL'),
							str_replace($config['internal']['s3-object-storage']['endpoint'], "{$client['REQUEST_SCHEME']}://{$client['HTTP_HOST']}/@lib/object/?q=", $s3result->get('ObjectURL')),
							trim($s3result->get('ETag'), '"'),
							$mimeType,
						]);
					} else {
						$sql = 'UPDATE app_s3storage_key SET bucket = :item WHERE key = :key';
						$stm = $this->conn_database->prepare($sql);
						$res = $stm->execute(['key'=>$s3Key, 'item'=>$s3Bucket,]);

						$sql = 'UPDATE app_s3storage_key SET objecturl = :item WHERE key = :key';
						$stm = $this->conn_database->prepare($sql);
						$res = $stm->execute(['key'=>$s3Key, 'item'=>$s3result->get('ObjectURL'),]);

						$sql = 'UPDATE app_s3storage_key SET proxiedobjecturl = :item WHERE key = :key';
						$stm = $this->conn_database->prepare($sql);
						$res = $stm->execute(['key'=>$s3Key, 'item'=>str_replace($config['internal']['s3-object-storage']['endpoint'], "{$client['REQUEST_SCHEME']}://{$client['HTTP_HOST']}/@lib/object/?q=", $s3result->get('ObjectURL')),]);

						$sql = 'UPDATE app_s3storage_key SET etag = :item WHERE key = :key';
						$stm = $this->conn_database->prepare($sql);
						$res = $stm->execute(['key'=>$s3Key, 'item'=>trim($s3result->get('ETag'), '"'),]);

						$sql = 'UPDATE app_s3storage_key SET mimetype = :item WHERE key = :key';
						$stm = $this->conn_database->prepare($sql);
						$res = $stm->execute(['key'=>$s3Key, 'item'=>$mimeType,]);
					}
					if ($this->conn_database->inTransaction()) { $this->conn_database->commit(); }
				} catch (\PDOException $e) {
					if ($this->conn_database->inTransaction()) { $this->conn_database->rollback(); }
					error_log('Error has occured on '.$e->getFile().'#'.$e->getLine().': '.$e->getMessage());
					error_log('[Stack trace]'.PHP_EOL.$e->getTraceAsString());
				}
			} catch (\Aws\Exception\AwsException $e) {
				error_log('Error has occured on '.$e->getFile().'#'.$e->getLine().': '.$e->getMessage());
				error_log('[Stack trace]'.PHP_EOL.$e->getTraceAsString());
				error_log('S3 Error has occured: '.$e->getAwsErrorMessage());
			} catch (\Throwable $e) {
				error_log('Error has occured on '.$e->getFile().'#'.$e->getLine().': '.$e->getMessage());
				error_log('[Stack trace]'.PHP_EOL.$e->getTraceAsString());
			}

			http_response_code(200);
			echo json_encode([
				'status' => 200,
				'location' => '../../0/',
				'message' => 'Authentication Success',
			], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
			exit;
		}







		header('Content-Type: application/json');
		http_response_code(401);
		exit(10401);
	}
}

header('Content-Type: application/json');
use \n138\auth;
$proc = new auth();
$proc->main();
