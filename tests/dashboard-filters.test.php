<?php
// beta.23 inquiry-centre filters: quick dates, tickable source / series lists (exact match), product, Xiaoman sync state.
define('ABSPATH', __DIR__ . '/'); define('XI_VERSION', 'test'); define('XI_QUEUE_PREFIX', 'xi_native_xm_'); define('MINUTE_IN_SECONDS', 60); define('ARRAY_N', 'ARRAY_N');
function add_action() {} function sanitize_text_field($v) { return trim(strip_tags((string) $v)); }
function wp_timezone() { return new DateTimeZone('Asia/Shanghai'); }
function esc_sql($v) { return addslashes($v); } function esc_attr($v) { return htmlspecialchars((string) $v, ENT_QUOTES); } function esc_html($v) { return htmlspecialchars((string) $v, ENT_QUOTES); }
function checked($a, $b, $echo = true) { return $a === $b ? 'checked="checked"' : ''; } function current_user_can($c) { return true; }
$GLOBALS['transients'] = array(); function get_transient($k) { return $GLOBALS['transients'][$k] ?? false; } function set_transient($k, $v, $t) { $GLOBALS['transients'][$k] = $v; return true; }
final class FixtureDb { public $options = 'wp_options'; public $queries = 0; public $rows = array();
 function prepare($sql, ...$a) { $i = 0; return preg_replace_callback('/%[sd]/', function ($m) use (&$i, $a) { $v = $a[$i++]; return $m[0] === '%d' ? (string) (int) $v : "'" . addslashes((string) $v) . "'"; }, $sql); }
 function esc_like($v) { return addcslashes($v, '_%\\'); } function get_results($sql, $mode = null) { $this->queries++; return $this->rows; } }
$wpdb = new FixtureDb();
final class XI_Native_Inquiry_Center { const META = 'xi_record'; static function base_where() { return '1=1'; } static function table() { return 'wp_subs'; }
 static function url($args) { return 'admin.php?' . http_build_query(array_merge(array('page' => 'x'), $args)); } }
final class XI_Native_Inquiry_Trash { static function clause($t = false) { return ' AND notrash'; } }
require __DIR__ . '/../xiaoman-inquiry-center/dashboard/dashboard.php';
XI_Dashboard::$center = 'XI_Native_Inquiry_Center'; XI_Dashboard::$trash = 'XI_Native_Inquiry_Trash';
$failures = 0; function check($name, $ok) { global $failures; echo ($ok ? 'ok   ' : 'FAIL ') . $name . "\n"; if (!$ok) $failures++; }
$D = 'XI_Dashboard';

$f = $D::filters(array('source' => array('Google Ads', ' <b>Google 自然搜索</b> ', '', array('x')), 'campaign' => array('sefk-gn-eu', 'sefk-gn-eu'), 'product' => 'Mini Excavators', 'xm' => 'uncertain', 'country' => array('x')));
check('ticked sources become a clean list', $f['source'] === array('Google Ads', 'Google 自然搜索'));
check('ticked series are de-duplicated', $f['campaign'] === array('sefk-gn-eu'));
check('product and Xiaoman state kept; a list where text is expected is dropped', $f['product'] === 'Mini Excavators' && $f['xm'] === 'uncertain' && $f['country'] === '');
check('unknown Xiaoman state is dropped', $D::filters(array('xm' => 'x'))['xm'] === '' && $D::filters(array('xm' => 'none'))['xm'] === 'none');
check('a typed source stays text (old links)', $D::filters(array('source' => 'Google'))['source'] === 'Google');
$w = $D::where($f);
check('sources match exactly with IN', strpos($w, "IN ('Google Ads','Google 自然搜索')") !== false && strpos($w, '$.source') !== false);
check('series match exactly on the series column', strpos($w, "IN ('sefk-gn-eu')") !== false && strpos($w, '$.hd.A1') !== false);
check('product matches the equipment', strpos($w, '$.values.F1') !== false && strpos($w, "='Mini Excavators'") !== false);
check('Xiaoman state looks at the sync task', strpos($w, "EXISTS (SELECT 1 FROM wp_options xi_job WHERE xi_job.option_name=CONCAT('xi_native_xm_job_v1_', wp_subs.id)") !== false && strpos($w, 's:6:\\"status\\";s:9:\\"uncertain\\";') !== false);
$wf = $D::where($D::filters(array('xm' => 'failed')));
check('failed covers failed / rejected / invalid', substr_count($wf, 'option_value LIKE') === 3 && strpos($wf, 's:8:\\"rejected\\";') !== false);
check('not synced = no task', strpos($D::where($D::filters(array('xm' => 'none'))), 'NOT EXISTS (SELECT 1 FROM wp_options xi_job') !== false);
check('typed source keeps the contains match', strpos($D::where($D::filters(array('source' => 'Google'))), "LIKE '%Google%'") !== false);
check('no filter adds nothing', strpos($D::where($D::filters(array())), 'IN (') === false && strpos($D::where($D::filters(array())), 'xi_job') === false);
$r = $D::ranges(); $today = (new DateTimeImmutable('today', wp_timezone()))->format('Y-m-d');
check('quick dates: today, last 7 days, last month', $r['今天'] === array($today, $today) && $r['近 7 天'][0] === (new DateTimeImmutable('today', wp_timezone()))->modify('-6 days')->format('Y-m-d')
 && $r['上月'][1] === (new DateTimeImmutable('first day of this month', wp_timezone()))->modify('-1 day')->format('Y-m-d') && substr($r['上月'][0], -2) === '01');
ob_start(); $D::hidden(array('source' => array('A', 'B'), 'kind' => 'quick')); $h = ob_get_clean();
check('hidden fields carry the lists', substr_count($h, 'name="source[]"') === 2 && strpos($h, 'name="kind" value="quick"') !== false);
check('links drop empty lists', strpos($D::url(array('source' => array(), 'kind' => '', 'xm' => 'none')), 'source') === false);
$wpdb->rows = array(array('Google Ads', 'sefk-gn-eu', 'Mini Excavators'), array('Google Ads', '', 'Electric Forklifts'), array('Google 自然搜索', null, 'Mini Excavators'));
$c = $D::choices(); $c2 = $D::choices();
check('lists with counts, most first, cached', $c['source'] === array('Google Ads' => 2, 'Google 自然搜索' => 1) && $c['campaign'] === array('sefk-gn-eu' => 1) && $c['product']['Mini Excavators'] === 2 && $wpdb->queries === 1 && $c2 === $c);
ob_start(); $D::multi('source', '询盘来源', $c['source'], array('Google Ads')); $m = ob_get_clean();
check('the list shows ticks and counts', strpos($m, 'value="Google Ads" checked="checked"') !== false && strpos($m, '<em>1</em>') !== false && strpos($m, '<summary>Google Ads</summary>') !== false);
echo $failures ? "$failures failure(s)\n" : "all passed\n"; exit($failures ? 1 : 0);
