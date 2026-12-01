<?php
// beta.24: read-only Xiaoman customer tags for synced inquiries. No WordPress, no network: every call below is a fixture.
define('ABSPATH', __DIR__ . '/'); define('ARRAY_A', 'ARRAY_A'); define('XI_QUEUE_PREFIX', 'xi_native_xm_');
define('DAY_IN_SECONDS', 86400); define('HOUR_IN_SECONDS', 3600);
class WP_Error { function __construct(public $code = '', public $message = '') {} function get_error_code() { return $this->code; } function get_error_message() { return $this->message; } }
function is_wp_error($v) { return $v instanceof WP_Error; }
$GLOBALS['opt'] = array(); $GLOBALS['tr'] = array('xi_lead_token_v1' => 'tok');
function get_option($k, $d = false) { return array_key_exists($k, $GLOBALS['opt']) ? $GLOBALS['opt'][$k] : $d; }
function update_option($k, $v, $a = null) { $GLOBALS['opt'][$k] = $v; return true; }
function add_option($k, $v, $x = '', $a = null) { if (array_key_exists($k, $GLOBALS['opt'])) return false; $GLOBALS['opt'][$k] = $v; return true; }
function delete_option($k) { unset($GLOBALS['opt'][$k]); return true; }
function delete_transient($k) { unset($GLOBALS['tr'][$k]); return true; }
function apply_filters($h, $v) { return $v; } function add_action() {} function absint($v) { return abs((int) $v); }
function sanitize_text_field($v) { return trim(strip_tags((string) $v)); } function maybe_unserialize($v) { return is_string($v) ? unserialize($v) : $v; }
function esc_sql($v) { return addslashes($v); } function wp_date($f, $t) { return gmdate($f, $t); }
$GLOBALS['http'] = array(); $GLOBALS['answers'] = array();
function wp_remote_get($url, $args) {
 $GLOBALS['http'][] = array('url' => $url, 'auth' => $args['headers']['Authorization'] ?? '');
 $path = parse_url($url, PHP_URL_PATH); $a = array_shift($GLOBALS['answers'][$path]);
 return $a === null ? new WP_Error('http', 'no answer') : $a;
}
function wp_remote_retrieve_response_code($r) { return $r['code']; } function wp_remote_retrieve_body($r) { return $r['body']; }
function answer($path, $code, $data, $api = 200) { $GLOBALS['answers'][$path][] = array('code' => $code, 'body' => json_encode(array('code' => $api, 'data' => $data))); }
final class XI_Config { static function credential($n) { return 'x'; } }
final class XI_Xiaoman_Queue_V1 { const API = 'https://api.fixture.invalid'; const TOKEN = 'xi_lead_token_v1'; static function token() { return $GLOBALS['tr']['xi_lead_token_v1'] ?? 'tok2'; } }
final class XI_Native_Xiaoman_Sync { static function crm_enabled() { return true; } static function row($id) { return $GLOBALS['sync'][$id] ?? array(); } }
final class XI_Native_Inquiry_Center {
 static function row($id) { return isset($GLOBALS['subs'][$id]) ? array('id' => $id, 'created_at' => $GLOBALS['subs'][$id]['created_at']) : null; }
 static function record($row) { return $GLOBALS['subs'][$row['id']]['record'] ?? array(); }
 static function table() { return 'wp_subs'; } static function base_where() { return '1=1'; } static function exists() { return true; }
 static function url($a) { return 'admin.php'; }
}
final class FixtureDb { public $options = 'wp_options';
 function prepare($sql, ...$a) { $i = 0; return preg_replace_callback('/%[sd]/', function ($m) use (&$i, $a) { $v = $a[$i++]; return $m[0] === '%d' ? (string) (int) $v : "'" . addslashes((string) $v) . "'"; }, $sql); }
 function esc_like($v) { return addcslashes($v, '_%\\'); }
 function get_var($sql) {
  if (preg_match("/MIN\(id\).*created_at>='([^']+)'/", $sql, $m)) { $ids = array(); foreach ($GLOBALS['subs'] as $id => $s) if ($s['created_at'] >= $m[1]) $ids[] = $id; return $ids ? min($ids) : null; }
  if (strpos($sql, 'MAX(id)') !== false) return max(array_keys($GLOBALS['subs'])); return null;
 }
 function get_results($sql, $mode = null) {
  preg_match('/id>(\d+)/', $sql, $m); $out = array();
  foreach ($GLOBALS['subs'] as $id => $s) if ($id > (int) $m[1]) $out[] = array('id' => $id, 'created_at' => $s['created_at']);
  return $out;
 }
 function get_col($sql) { $out = array(); foreach ($GLOBALS['opt'] as $k => $v) if (strpos($k, 'xi_native_xm_tags_v1_') === 0) $out[] = serialize($v); return $out; }
}
$wpdb = new FixtureDb();
require __DIR__ . '/../xiaoman-inquiry-center/xiaoman-tags.php';
$T = 'XI_Xiaoman_Tags_V1';
$failures = 0; function check($name, $ok) { global $failures; echo ($ok ? 'ok   ' : 'FAIL ') . $name . "\n"; if (!$ok) $failures++; }
$now = 1764590400; $T::$now = $now; $d = DAY_IN_SECONDS; $at = function ($t) { return gmdate('Y-m-d H:i:s', $t); };

// 1. When to look.
check('first look one day after submission', $T::next_after($now - 3600, $now) === $now - 3600 + $d);
check('then 3, 7, 14, 30 days, then never', $T::next_after($now - 2 * $d, $now) === $now + $d && $T::next_after($now - 20 * $d, $now) === $now + 10 * $d && $T::next_after($now - 31 * $d, $now) === 0);

// 2. One inquiry at a time.
$GLOBALS['subs'] = array(
 10 => array('created_at' => $at($now - 2 * $d), 'record' => array()),
 11 => array('created_at' => $at($now - 2 * $d), 'record' => array('import' => array('source' => 'old'))),
 12 => array('created_at' => $at($now - 2 * $d), 'record' => array()),
 13 => array('created_at' => $at($now - 2 * $d), 'record' => array()),
 14 => array('created_at' => $at($now - 2 * $d), 'record' => array()),
 15 => array('created_at' => $at($now - 5 * $d), 'record' => array()),
);
$GLOBALS['sync'] = array(10 => array('status' => 'success', 'lead_id' => '900'), 12 => array('status' => 'queued'), 13 => array('status' => 'uncertain'),
 14 => array('status' => 'success', 'lead_id' => '901'), 15 => array('status' => 'success', 'lead_id' => '902'));
check('imported old inquiries are never looked up', $T::check(11, $now) === 0 && $T::row(11)['state'] === 'imported' && !$GLOBALS['http']);
check('not in Xiaoman yet, still syncing: look again in an hour', $T::check(12, $now) === $now + HOUR_IN_SECONDS && $T::row(12)['state'] === 'no_lead');
check('not in Xiaoman (sync uncertain): wait for the next planned look', $T::check(13, $now) === $now + $d && !$GLOBALS['http']);
answer('/v1/lead/info', 200, array('company_id' => '0', 'name' => 'Buyer Ltd', 'main_customer_email' => 'buyer@example.com'));
check('lead not converted yet: 未转客户', $T::check(14, $now) === $now + $d && $T::row(14)['state'] === 'not_converted');
answer('/v1/lead/info', 200, array('company_id' => '555', 'main_customer_email' => 'buyer@example.com'));
answer('/v1/company/info', 200, array('company_id' => '555', 'remark' => 'FW-N10 secret', 'customers' => array(array('email' => 'buyer@example.com')),
 'tag' => array(array('tag_id' => 1, 'tag_name' => 'D类客户', 'tag_color' => '#f00'), array('tag_id' => 2, 'tag_name' => '<b>背调-查无记录</b>'), array('tag_id' => 1, 'tag_name' => 'D类客户'), array('tag_id' => 9))));
check('converted: tag names, deduplicated and cleaned', $T::check(10, $now) === $now + $d && $T::row(10)['tags'] === array('D类客户', '背调-查无记录') && $T::row(10)['state'] === 'tagged');
check('only the tag names, state, customer id and times are stored', array_keys($T::row(10)) === array('state', 'tags', 'company', 'checked', 'errors') && strpos(serialize($T::row(10)), 'example.com') === false && strpos(serialize($T::row(10)), 'secret') === false);
$last = end($GLOBALS['http']);
check('the shared token is sent and only read endpoints are used', $last['auth'] === 'tok' && strpos($last['url'], '/v1/company/info?company_id=555') !== false);
$calls = count($GLOBALS['http']); answer('/v1/company/info', 200, array('tag' => array()));
check('next look uses the stored customer id; no tags: 无', $T::check(10, $now + $d) > 0 && count($GLOBALS['http']) === $calls + 1 && $T::row(10)['state'] === 'none' && $T::row(10)['tags'] === array());
check('other endpoints are refused', $T::get('/v1/company/list', array()) instanceof WP_Error && $T::get('/v1/company/list', array())->get_error_code() === 'endpoint');

// 3. Failures.
answer('/v1/lead/info', 200, array('company_id' => '777')); answer('/v1/company/info', 200, array('tag' => array(array('tag_name' => 'C类客户'))));
$T::check(15, $now);
answer('/v1/company/info', 500, null, 500);
check('a failed read keeps the last tags and retries in two hours', $T::check(15, $now) === $now + 2 * HOUR_IN_SECONDS && $T::row(15)['tags'] === array('C类客户') && !empty($T::row(15)['error']));
answer('/v1/company/info', 500, null, 500); $T::check(15, $now); answer('/v1/company/info', 500, null, 500);
check('after three failures the next planned look takes over', $T::check(15, $now) === $now + 2 * $d && $T::row(15)['errors'] === 3);
answer('/v1/company/info', 200, array('tag' => array(array('tag_name' => 'C类客户'))));
check('a good read clears the error', $T::check(15, $now) > 0 && !isset($T::row(15)['error']) && $T::row(15)['errors'] === 0);
answer('/v1/company/info', 401, null, 401);
check('token rejected: stop this run and drop the cached token', $T::check(15, $now) === false && !isset($GLOBALS['tr']['xi_lead_token_v1']));
$GLOBALS['tr']['xi_lead_token_v1'] = 'lead-only'; answer('/v1/company/info', 403, null, 403);
check('no customer permission (old lead-only token): stop and drop the cached token', $T::check(15, $now) === false && !isset($GLOBALS['tr']['xi_lead_token_v1']));
answer('/v1/company/info', 429, null, 429);
check('rate limited: stop this run and pause tag reading for an hour', $T::check(15, $now) === false && get_option($T::PAUSE) === $now + HOUR_IN_SECONDS);
$before = $T::row(15); $T::tick();
check('while paused the background run does nothing', $T::row(15) === $before && get_option($T::LAST, null) === null);
delete_option($T::PAUSE);

// 4. What the list shows.
check('labels', $T::label(10) === '小满标签：无' && $T::label(15) === '小满标签：C类客户' && $T::label(14) === '小满：未转客户' && $T::label(12) === '小满：未进小满' && $T::label(11) === '');
update_option($T::INDEX, array(99 => $now)); check('planned but not looked at yet: 待查', $T::label(99) === '小满标签：待查' && $T::label(98) === '');
check('checked text', strpos($T::checked_text(15), '核对于 ') === 0 && $T::checked_text(98) === '还没核对');

// 5. Planning and the background run.
$GLOBALS['opt'] = array(); $GLOBALS['http'] = array(); $GLOBALS['answers'] = array(); $GLOBALS['tr'] = array('xi_lead_token_v1' => 'tok');
$GLOBALS['subs'] = array(20 => array('created_at' => $at($now - 100 * $d), 'record' => array()), 21 => array('created_at' => $at($now - 40 * $d), 'record' => array()),
 22 => array('created_at' => $at($now - 3600), 'record' => array()), 23 => array('created_at' => $at($now - 2 * $d), 'record' => array()));
$GLOBALS['sync'] = array(21 => array('status' => 'success', 'lead_id' => '1'), 23 => array('status' => 'success', 'lead_id' => '3'));
$T::discover(); $i = $T::index();
check('first run plans the last 90 days only', !isset($i[20]) && $i[21] === $now && $i[22] === $now - 3600 + $d && $i[23] === $now && get_option($T::CURSOR) === 23);
$GLOBALS['subs'][24] = array('created_at' => $at($now), 'record' => array()); $T::discover();
check('later runs add new inquiries only', $T::index()[24] === $now + $d && get_option($T::CURSOR) === 24);
answer('/v1/lead/info', 200, array('company_id' => '0')); answer('/v1/lead/info', 200, array('company_id' => '0'));
$T::tick(); $i = $T::index();
check('the run looks at what is due; older than 30 days leaves the plan, newer stays planned', !isset($i[21]) && $i[23] === $now + $d && isset($i[22]) && isset($i[24]) && get_option($T::LOCK, null) === null && get_option($T::LAST)['checked'] === 2);

// 6. Filter and counts.
$GLOBALS['opt'] = array(); update_option($T::key(1), array('state' => 'tagged', 'tags' => array('D类客户', '背调-有效客户'))); update_option($T::key(2), array('state' => 'tagged', 'tags' => array('D类客户')));
update_option($T::key(3), array('state' => 'not_converted', 'tags' => array())); update_option($T::key(4), array('state' => 'none', 'tags' => array()));
check('counts per tag, 未转客户, 无标签', $T::counts() === array('D类客户' => 2, '背调-有效客户' => 1, '未转客户' => 1, '无标签' => 1));
$sql = $T::clause(array('D类客户', '未转客户'), 'wp_subs');
check('filter: EXISTS on this inquiry\'s tag row, any ticked tag', strpos($sql, "xi_tag.option_name=CONCAT('xi_native_xm_tags_v1_', wp_subs.id)") !== false && strpos($sql, ':\\"D类客户\\";') !== false && strpos($sql, 'not\\\\_converted') !== false && substr_count($sql, ' OR ') === 1);
check('nothing ticked adds nothing', $T::clause(array(), 'wp_subs') === '');
$stored = serialize(array('state' => 'tagged', 'tags' => array('D类客户')));
check('the LIKE pattern matches how a tag is stored', strpos($stored, ':"D类客户";') !== false && strpos(serialize(array('state' => 'not_converted')), 's:5:"state";s:13:"not_converted";') !== false);

echo $failures ? "$failures failure(s)\n" : "all passed\n"; exit($failures ? 1 : 0);
