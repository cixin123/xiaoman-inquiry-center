<?php
// beta.24: one shared Xiaoman token asks for "company lead" (lead pushes + customer tag reads) and falls back to "lead" only,
// so pushing leads never depends on the company scope. No network: wp_remote_post is a fixture.
define('ABSPATH', __DIR__ . '/'); define('XI_API', 'https://api.fixture.invalid'); define('HOUR_IN_SECONDS', 3600);
class WP_Error { function __construct(public $code = '', public $message = '') {} function get_error_message() { return $this->message; } }
function is_wp_error($v) { return $v instanceof WP_Error; }
$GLOBALS['tr'] = array(); $GLOBALS['posts'] = array(); $GLOBALS['answers'] = array();
function get_transient($k) { return $GLOBALS['tr'][$k] ?? false; } function set_transient($k, $v, $t) { $GLOBALS['tr'][$k] = $v; return true; }
function wp_json_encode($v) { return json_encode($v); }
function wp_remote_post($url, $args) { $GLOBALS['posts'][] = json_decode($args['body'], true)['scope']; $a = array_shift($GLOBALS['answers']); return $a ?? new WP_Error('http', 'down'); }
function wp_remote_retrieve_response_code($r) { return $r['code']; } function wp_remote_retrieve_body($r) { return $r['body']; }
final class XI_Config { static function credential($n) { return 'x'; } }
require __DIR__ . '/../xiaoman-inquiry-center/provider.php';
$failures = 0; function check($name, $ok) { global $failures; echo ($ok ? 'ok   ' : 'FAIL ') . $name . "\n"; if (!$ok) $failures++; }
function ok_token($t) { return array('code' => 200, 'body' => json_encode(array('access_token' => $t, 'expires_in' => 7200))); }
$GLOBALS['answers'] = array(ok_token('both'));
check('asks for company + lead first and caches it', XI_Xiaoman_Queue_V1::token() === 'both' && $GLOBALS['posts'] === array('company lead') && $GLOBALS['tr']['xi_lead_token_v1'] === 'both');
check('the cached token is reused', XI_Xiaoman_Queue_V1::token() === 'both' && count($GLOBALS['posts']) === 1);
$GLOBALS['tr'] = array(); $GLOBALS['posts'] = array(); $GLOBALS['answers'] = array(array('code' => 400, 'body' => '{"error":"invalid_scope"}'), ok_token('lead-only'));
check('a client without the company scope falls back to lead only', XI_Xiaoman_Queue_V1::token() === 'lead-only' && $GLOBALS['posts'] === array('company lead', 'lead'));
$GLOBALS['tr'] = array(); $GLOBALS['posts'] = array(); $GLOBALS['answers'] = array(array('code' => 401, 'body' => '{}'), array('code' => 401, 'body' => '{}'));
$r = XI_Xiaoman_Queue_V1::token();
check('bad credentials still report the HTTP status', $r instanceof WP_Error && strpos($r->get_error_message(), 'HTTP 401') !== false && count($GLOBALS['posts']) === 2);
$GLOBALS['tr'] = array(); $GLOBALS['posts'] = array(); $GLOBALS['answers'] = array();
$r = XI_Xiaoman_Queue_V1::token();
check('a network failure stops at once', $r instanceof WP_Error && count($GLOBALS['posts']) === 1);
echo $failures ? "$failures failure(s)\n" : "all passed\n"; exit($failures ? 1 : 0);
